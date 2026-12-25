<?php
/**
 * t198, specs/093-own-stock-sheet-and-returns, slice 3: items put back in the store's own stock from an order. The
 * refund and the returned parcel go over HTTP as a signed-in member of staff, as the order screen sends them. The
 * orders are paid by a card method of this file's own, so a refund of any of them is one a customer paid for.
 *
 * What must hold on every order of events: an order never gives back more of an item than it took. Every product,
 * order, user, option, ledger row and queued retry made here is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Checkout\OrderStock;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Orders\StockPutBack;
use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Roles\RefundCapability;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSource;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_workflows.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';
require_once __DIR__ . '/_fake_payment_provider.php';

/** The ERP stand-in of this process: a figure per item, each key applied once. A request over HTTP never meets it. */
final class T198Erp implements StockSource {
	/** @var array<string,int> */
	public array $applied = array();
	/** @param array<int,int> $levels */
	public function __construct( public array $levels ) {}
	public function name(): string { return 't198-erp'; }
	public function level( StockItem $item ): int { return $this->levels[ $item->id ] ?? 0; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int {
		if ( ! isset( $this->applied[ $operationKey ] ) ) {
			$this->applied[ $operationKey ] = $delta;
			$this->levels[ $item->id ]      = ( $this->levels[ $item->id ] ?? 0 ) + $delta;
		}
		return $this->levels[ $item->id ];
	}
}

/**
 * A Shop manager's cookies, enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t198_staff( Scenario $s, bool $refunds = true ): array {
	list( $user, ) = two_factor_user( $s, 'shop_manager' );
	if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
		two_factor_enrol( $user );
	}
	if ( ! $refunds ) {
		$user->add_cap( RefundCapability::CAP, false );
	}
	$expiry  = time() + HOUR_IN_SECONDS;
	$token   = \WP_Session_Tokens::get_instance( $user->ID )->create( $expiry );
	$cookies = array();
	foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $scheme ) {
		$cookies[] = new \WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $user->ID, $expiry, $scheme, $token ) ) );
	}
	return array( get_userdata( $user->ID ), $cookies );
}

/** An order as it is stored now. */
function t198_fresh( int $id ): \WC_Order {
	wp_cache_flush();
	return wc_get_order( $id );
}

/** The order's edit screen as the staff member's browser gets it. */
function t198_screen( int $id, array $cookies ): string {
	return two_factor_http( 'GET', admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), array(), $cookies )['body'];
}

/** How many pieces the refund panel of a screen offers to put back, or -1 when the screen says nothing. */
function t198_offered( string $html ): int {
	return 1 === preg_match( '/class="mizzey-put-back-refund" data-total="(\d+)"/', $html, $m ) ? (int) $m[1] : -1;
}

/** Whether a screen has the button that puts a returned parcel back. */
function t198_button( string $html ): bool {
	return str_contains( $html, 'data-action="' . StockPutBack::ACTION . '"' );
}

/** The order's notes as plain text, newest first, each with its author. */
function t198_notes( int $id ): string {
	return implode( ' | ', array_map( static fn ( $n ) => $n->added_by . ': ' . html_entity_decode( wp_strip_all_tags( (string) $n->content ), ENT_QUOTES ), wc_get_order_notes( array( 'order_id' => $id ) ) ) );
}

/**
 * The refund panel's own request. The quantities are per order item id, at 100.00 a piece.
 *
 * @param array<int,int> $qtys
 */
function t198_refund( int $id, array $qtys, bool $tick, \WP_User $user, array $cookies, ?string $refunded = null, int $amount = 0 ): array {
	$order  = t198_fresh( $id );
	$totals = array_map( static fn ( int $q ): string => (string) ( 100 * $q ), $qtys );
	$r      = two_factor_http(
		'POST',
		admin_url( 'admin-ajax.php' ),
		array(
			'action'                 => 'woocommerce_refund_line_items',
			'order_id'               => $id,
			'refund_amount'          => (string) ( array_sum( $totals ) + $amount ),
			'refunded_amount'        => $refunded ?? (string) $order->get_total_refunded(),
			'refund_reason'          => 't198',
			'line_item_qtys'         => wp_json_encode( $qtys, JSON_FORCE_OBJECT ),
			'line_item_totals'       => wp_json_encode( $totals, JSON_FORCE_OBJECT ),
			'line_item_tax_totals'   => '{}',
			'api_refund'             => 'false',
			'restock_refunded_items' => $tick ? 'true' : 'false',
			'security'               => two_factor_nonce( $user, $cookies, 'order-item' ),
		),
		$cookies
	);
	return array( 'status' => $r['status'], 'ok' => true === ( json_decode( $r['body'], true )['success'] ?? null ), 'body' => substr( $r['body'], 0, 200 ) );
}

/**
 * The returned parcel's request, with the nonce of the staff member's session.
 *
 * @param array<int,int> $qtys
 */
function t198_parcel( int $id, array $qtys, \WP_User $user, array $cookies ): array {
	$r = two_factor_http(
		'POST',
		admin_url( 'admin-ajax.php' ),
		array( 'action' => StockPutBack::ACTION, 'order' => $id, 'items' => $qtys, 'nonce' => two_factor_nonce( $user, $cookies, StockPutBack::ACTION . '_' . $id ) ),
		$cookies
	);
	$answer = json_decode( $r['body'], true );
	return array( 'status' => $r['status'], 'ok' => true === ( $answer['success'] ?? null ), 'message' => (string) ( $answer['data']['message'] ?? '' ) );
}

run(
	new Scenario( 't198-stock-put-back', 'RET-08, ADM-73, ADM-124, ERP-06: items put back in the store\'s own stock from an order' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$before = get_current_user_id();
		$method = 't198_card';
		$secret = 't198-' . wp_generate_password( 24, false );
		$card   = new FakePaymentProvider( $method, $secret );
		$bound  = static fn ( array $providers ): array => array_merge( $providers, array( $card ) );
		$trap   = static fn () => true;
		add_filter( 'mizzey_payment_providers', $bound );
		add_filter( 'pre_wp_mail', $trap );
		$s->on_finish(
			static function () use ( $before, $bound, $trap ): void {
				remove_filter( 'mizzey_payment_providers', $bound );
				remove_filter( 'pre_wp_mail', $trap );
				PaymentGate::$finish = null;
				PaymentGate::releaseAll();
				wp_set_current_user( $before );
			}
		);
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'no', 'woocommerce_manage_stock' => 'yes', StockMode::DEFAULT_OPTION => StockMode::ERP, StockMode::ERP_OFF_OPTION => 'no' ) );
		StoreStockSource::install();

		$tag   = 't198' . wp_rand( 1000, 9999 );
		$w     = new Workflows( $s );
		$mug   = $w->simple( "{$tag}-MUG", null );
		$tray  = $w->simple( "{$tag}-TRAY", null );
		$s->on_finish(
			static function () use ( $mug, $tray, $wpdb ): void {
				foreach ( array( $mug, $tray ) as $id ) {
					$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
				}
			}
		);
		foreach ( array( $mug, $tray ) as $id ) {
			$p = wc_get_product( $id );
			$p->set_regular_price( '100' );
			$p->set_stock_quantity( 50 );
			$p->save();
		}
		StockMode::choose( StockIdentity::resolve( $mug ), StockMode::STORE );
		StockMode::choose( StockIdentity::resolve( $tray ), StockMode::ERP );
		$erp  = new T198Erp( array( $tray => 40 ) );
		$bind = static fn () => $erp;
		add_filter( StockGateway::SOURCE_FILTER, $bind, 10 );
		$s->on_finish( static function () use ( $bind ) { remove_filter( StockGateway::SOURCE_FILTER, $bind, 10 ); } );
		$figure = static fn (): int => (int) Scenario::fresh_product( $mug )->get_stock_quantity();

		list( $user, $cookies )   = t198_staff( $s );
		list( $other, $others )   = t198_staff( $s, false );
		$name                     = $user->display_name;

		// A paid order, its stock reserved, walked to a status by the store's own moves. Answers its id and its lines' ids.
		$order = static function ( array $lines, array $steps ) use ( $s, $method, $tag ): array {
			$o = wc_create_order();
			$s->track_order( $o->get_id() );
			$id = $o->get_id();
			$s->on_finish(
				static function () use ( $id ): void {
					if ( function_exists( 'as_unschedule_all_actions' ) ) {
						as_unschedule_all_actions( OrderStock::RETRY_RELEASE, array( $id ), 'mizzey' );
					}
				}
			);
			foreach ( $lines as $product => $qty ) {
				$o->add_product( wc_get_product( $product ), $qty );
			}
			$o->set_payment_method( $method );
			$o->set_billing_email( "{$tag}@example.invalid" );
			$o->set_transaction_id( $tag . '-' . $id );
			$o->calculate_totals();
			$o->save();
			$reserved = OrderStock::reserve( $o, StockGateway::make() );
			foreach ( array_merge( array( 'processing' ), $steps ) as $step ) {
				t198_fresh( $id )->update_status( $step );
			}
			$fresh = t198_fresh( $id );
			$ids   = array();
			foreach ( $fresh->get_items() as $item_id => $item ) {
				$ids[ $item->get_product_id() ] = (int) $item_id;
			}
			if ( ! $reserved || $fresh->get_status() !== ( array() === $steps ? 'processing' : end( $steps ) ) ) {
				throw new \RuntimeException( 'setup: order ' . $id . ' is ' . $fresh->get_status() . ', reserved ' . var_export( $reserved, true ) );
			}
			return array( $id, $ids );
		};
		$to_delivered = array( StatusModel::PREPARING, StatusModel::SHIPPED, 'completed' );
		$to_failed    = array( StatusModel::PREPARING, StatusModel::SHIPPED, StatusModel::DELIVERY_FAILED );

		// ---- US3 step 1 and 2: a Delivered order of 3, refunded 1 with the tick, then 1 without --------------------
		$start             = $figure();
		list( $id, $line ) = $order( array( $mug => 3 ), $to_delivered );
		$check( $start - 3 === $figure() && 3 === t198_offered( t198_screen( $id, $cookies ) ), 'setup: a Delivered order of 3 took 3 from the store\'s own stock and its refund panel offers 3 (' . $figure() . ')' );
		$check( 1 === preg_match( '/<input[^>]*id="restock_refunded_items"[^>]*>/', t198_screen( $id, $cookies ), $box ) && ! str_contains( $box[0], 'checked' ), 'AC-7 the refund panel\'s restock box is served unticked (' . ( $box[0] ?? 'no box' ) . ')' );
		$check( false === apply_filters( 'woocommerce_can_restock_refunded_items', true, t198_fresh( $id ), array() ), 'FR-019 WooCommerce\'s own restock stays off' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies );
		$check( $sent['ok'] && $start - 2 === $figure(), 'AC-8 one piece refunded with the box ticked puts one piece back (' . $figure() . ', ' . $sent['status'] . ' ' . $sent['body'] . ')' );
		$notes  = t198_notes( $id );
		$number = t198_fresh( $id )->get_refunds()[0]->get_id();
		$check( str_contains( $notes, "{$name}: Returned from order {$id}, refund {$number}. Put back in stock: 1 x " ) && str_contains( $notes, "{$tag}-MUG" ), 'AC-8 the order\'s note names the refund, the item, how many and the staff member (' . $notes . ')' );
		$row = StoreStockSource::history( $mug, 1 )[0] ?? null;
		$check( null !== $row && 1 === (int) $row->delta && StoreStockSource::STAFF === $row->origin && $user->ID === (int) $row->user_id && "Returned from order {$id}, refund {$number}" === $row->reason, 'AC-8 the item\'s stock history carries the user and the refund (' . wp_json_encode( $row ) . ')' );
		// The same request again: WooCommerce refuses it, since the amount refunded has moved on, and nothing goes back.
		$again = t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies, '0' );
		$check( ! $again['ok'] && $start - 2 === $figure() && 1 === count( t198_fresh( $id )->get_refunds() ), 'AC-10 the same refund request sent twice puts back once (' . $figure() . ')' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 1 ), false, $user, $cookies );
		$check( $sent['ok'] && $start - 2 === $figure() && 1 === t198_offered( t198_screen( $id, $cookies ) ), 'AC-7 one more refunded without the tick puts nothing back, and the panel offers the 1 left to refund, not the 2 the order holds (' . $figure() . ')' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies );
		$check( $sent['ok'] && $start - 1 === $figure() && 'refunded' === t198_fresh( $id )->get_status(), 'AC-10 the last refund, ticked, puts back only its own piece; the order turning Refunded adds nothing (' . $figure() . ')' );

		// ---- US3 step 3: the returned parcel ------------------------------------------------------------------------
		$start             = $figure();
		list( $id, $line ) = $order( array( $mug => 3 ), $to_failed );
		$check( $start - 3 === $figure() && t198_button( t198_screen( $id, $cookies ) ), 'AC-9, specs/087 AC-8 Delivery Failed puts nothing back by itself, and the screen has the button (' . $figure() . ')' );
		$sent = t198_parcel( $id, array( $line[ $mug ] => 3 ), $user, $cookies );
		$check( $sent['ok'] && $start === $figure(), 'AC-9 the button puts the three pieces back (' . $figure() . ', ' . $sent['status'] . ' ' . $sent['message'] . ')' );
		$row = StoreStockSource::history( $mug, 1 )[0] ?? null;
		$check( null !== $row && 3 === (int) $row->delta && $user->ID === (int) $row->user_id && "Returned from order {$id}, returned parcel" === $row->reason && str_contains( t198_notes( $id ), "{$name}: Returned from order {$id}, returned parcel. Put back in stock: 3 x " ), 'AC-9 the stock history and the order\'s note carry the user and the parcel (' . wp_json_encode( $row ) . ')' );
		$page = t198_screen( $id, $cookies );
		$check( ! t198_button( $page ) && 0 === t198_offered( $page ) && 1 === preg_match( '/Returned parcel handled on [^<]+ at [^<]+ by /', $page ) && ! str_contains( $page, 'use Put returned items back in stock below' ), 'AC-9 the button is gone and the note no longer points to it, the screen says who did it, and the refund panel offers nothing' );
		$twice = t198_parcel( $id, array( $line[ $mug ] => 3 ), $user, $cookies );
		$check( $start === $figure(), 'AC-9 the parcel sent twice puts back once (' . $figure() . ', ' . $twice['message'] . ')' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 3 ), true, $user, $cookies );
		$check( $sent['ok'] && $start === $figure(), 'AC-10 the parcel, then a refund with the box ticked: nothing more goes back (' . $figure() . ')' );

		// ---- A damaged piece left out of the parcel ------------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 2 ), $to_failed );
		$sent   = t198_parcel( $id, array( $line[ $mug ] => 1 ), $user, $cookies );
		$middle = $figure();
		$check( $sent['ok'] && $start - 1 === $middle && 0 === t198_offered( t198_screen( $id, $cookies ) ), 'AC-10 one of two put back from the parcel, the other damaged: the refund panel offers nothing (' . $middle . ')' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 2 ), true, $user, $cookies );
		$check( $sent['ok'] && $middle === $figure() && 'refunded' === t198_fresh( $id )->get_status() && str_contains( t198_notes( $id ), 'the returned parcel was already handled' ), 'AC-10 a ticked refund sent all the same, and the order turning Refunded, leave the damaged piece out, and the note says why (' . $figure() . ', ' . $sent['status'] . ' ' . $sent['body'] . ')' );
		$start = $figure();

		// ---- A ticked refund of an amount alone ------------------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 1 ), $to_delivered );
		$sent = t198_refund( $id, array(), true, $user, $cookies, null, 40 );
		$check( $sent['ok'] && $start - 1 === $figure() && str_contains( t198_notes( $id ), 'Nothing was put back in stock: no item quantity was refunded.' ), 'AC-8 a ticked refund of an amount with no quantity puts nothing back and says so on the order (' . $figure() . ', ' . $sent['status'] . ' ' . $sent['body'] . ')' );
		$start = $figure();

		// ---- A refund, then the parcel ------------------------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 3 ), $to_failed );
		t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies );
		$middle = $figure();
		t198_parcel( $id, array( $line[ $mug ] => 3 ), $user, $cookies );
		$check( $start - 2 === $middle && $start === $figure(), 'AC-10 a refund, then the parcel asking for all three: only the two left go back (' . $middle . ', ' . $figure() . ')' );

		// ---- Put back, then cancel; cancel, then refund ---------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 3 ), array( StatusModel::PREPARING ) );
		t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies );
		$middle = $figure();
		t198_fresh( $id )->update_status( 'cancelled' );
		$check( $start - 2 === $middle && $start === $figure(), 'AC-10 a refund put back, then a Preparing order cancelled: the cancellation gives back the rest only (' . $middle . ', ' . $figure() . ')' );
		$check( 0 === t198_offered( t198_screen( $id, $cookies ) ), 'AC-10 the cancelled order\'s refund panel offers nothing' );
		$sent = t198_refund( $id, array( $line[ $mug ] => 2 ), true, $user, $cookies );
		$check( $sent['ok'] && $start === $figure(), 'AC-10 cancelled, then refunded with the box ticked: nothing more goes back (' . $figure() . ')' );

		// ---- Refund, put back, refund again -----------------------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 3 ), $to_delivered );
		t198_refund( $id, array( $line[ $mug ] => 2 ), true, $user, $cookies );
		$middle = $figure();
		t198_refund( $id, array( $line[ $mug ] => 1 ), true, $user, $cookies );
		$check( $start - 1 === $middle && $start === $figure() && 0 === t198_offered( t198_screen( $id, $cookies ) ), 'AC-10 refunded and put back twice, the order gives back the three it took and no more (' . $middle . ', ' . $figure() . ')' );

		// ---- Who may ------------------------------------------------------------------------------------------------
		list( $id, $line ) = $order( array( $mug => 2 ), $to_delivered );
		$sent = t198_refund( $id, array( $line[ $mug ] => 1 ), true, $other, $others );
		$check( ! $sent['ok'] && $start - 2 === $figure() && array() === t198_fresh( $id )->get_refunds(), 'AC-12 staff without the refund permission put nothing back and refund nothing (' . $sent['status'] . ')' );
		$sent = t198_parcel( $id, array( $line[ $mug ] => 2 ), $user, $cookies );
		$check( ! $sent['ok'] && 409 === $sent['status'] && $start - 2 === $figure(), 'AC-12 the parcel request is refused for an order that is not closed as Delivery Failed (' . $sent['status'] . ' ' . $sent['message'] . ')' );
		$bad = two_factor_http( 'POST', admin_url( 'admin-ajax.php' ), array( 'action' => StockPutBack::ACTION, 'order' => $id, 'items' => array( $line[ $mug ] => 2 ), 'nonce' => 'wrong' ), $cookies );
		$check( 403 === $bad['status'] && $start - 2 === $figure(), 'AC-12 the parcel request is refused without its nonce (' . $bad['status'] . ')' );

		// ---- AC-11: the REST API and the provider's notice ------------------------------------------------------------
		wp_set_current_user( $user->ID );
		$rest = new \WP_REST_Request( 'POST', '/wc/v3/orders/' . $id . '/refunds' );
		$rest->set_param( 'amount', '100' );
		$rest->set_param( 'api_refund', false );
		$rest->set_param( 'api_restock', true );
		$rest->set_param( 'line_items', array( array( 'id' => $line[ $mug ], 'quantity' => 1, 'refund_total' => 100 ) ) );
		$answer = rest_get_server()->dispatch( $rest );
		wp_set_current_user( $before );
		$check( 201 === $answer->get_status() && 1 === count( t198_fresh( $id )->get_refunds() ) && $start - 2 === $figure(), 'AC-11 a refund through the REST API asking to restock puts nothing back (' . $answer->get_status() . ', ' . $figure() . ')' );

		$last                = null;
		PaymentGate::$finish = static function ( int $status, string $word, string $location ) use ( &$last ): void {
			$last = $word;
		};
		$paid = t198_fresh( $id );
		$paid->update_meta_data( PaymentGate::PROVIDER_ORDER, "{$tag}-cart" );
		$paid->save_meta_data();
		$body = (string) wp_json_encode(
			array(
				'order_id'       => $id,
				'reference'      => "{$tag}-dashboard",
				'provider_order' => "{$tag}-cart",
				'kind'           => PaymentEvent::REFUND,
				'outcome'        => PaymentEvent::SUCCESS,
				'amount_cents'   => 10000,
				'currency'       => $paid->get_currency(),
				'occurred_at'    => gmdate( 'Y-m-d\TH:i:s' ) . '.000000',
				'integration'    => FakePaymentProvider::INTEGRATION,
			)
		);
		PaymentGate::releaseAll();
		PaymentGate::handle( $card, 'POST', array( 'signature' => hash_hmac( 'sha256', $body, $secret ) ), $body );
		PaymentGate::releaseAll();
		$check( 'refund recorded' === $last && 2 === count( t198_fresh( $id )->get_refunds() ) && $start - 2 === $figure(), 'AC-11 a refund recorded from the provider\'s notice puts nothing back (' . var_export( $last, true ) . ', ' . $figure() . ')' );

		// ---- US3 step 4: items the ERP keeps --------------------------------------------------------------------------
		$start             = $figure();
		list( $id, $line ) = $order( array( $mug => 1, $tray => 2 ), $to_failed );
		$sent              = t198_parcel( $id, array( $line[ $mug ] => 1, $line[ $tray ] => 2 ), $user, $cookies );
		$check( $sent['ok'] && $start === $figure() && 38 === $erp->levels[ $tray ], 'AC-6 the parcel puts the store\'s item back and leaves the ERP\'s item out (' . $figure() . ', ' . $erp->levels[ $tray ] . ')' );
		$check( str_contains( t198_notes( $id ), 'Not put back in stock: 2 x ' ) && str_contains( t198_notes( $id ), "{$tag}-TRAY (its stock is not kept by the store)" ), 'AC-6 the order\'s note names the item left out and why (' . t198_notes( $id ) . ')' );
		list( $id, $line ) = $order( array( $tray => 2 ), $to_failed );
		$page              = t198_screen( $id, $cookies );
		$check( 0 === t198_offered( $page ) && ! t198_button( $page ), 'AC-6 an order of ERP items only has no box and no button' );
		$rows = count( StoreStockSource::history( $tray, 200 ) );
		$sent = t198_refund( $id, array( $line[ $tray ] => 1 ), true, $user, $cookies );
		$check( $sent['ok'] && $rows === count( StoreStockSource::history( $tray, 200 ) ) && 36 === $erp->levels[ $tray ], 'AC-6 its refund with the box ticked anyway stands and changes no stock' );

		return $ok;
	}
);
