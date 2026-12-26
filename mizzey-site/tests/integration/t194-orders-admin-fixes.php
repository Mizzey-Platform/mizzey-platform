<?php
/**
 * t194, specs/087-orders-admin-fixes, over HTTP as a signed-in Shop manager, as a browser does. Part A (slice 1, the
 * order's status rules): the cancellation reason is on a Preparing order's screen and not on a Shipped one's; a cash
 * order taken to Delivery Failed says it is closed and offers no Refund; choosing Refunded for it changes nothing,
 * says no payment was taken and leaves the stock figure alone. Part B (slice 2, the remittance and the tracking
 * address): a remittance that differs is recorded and said on the next screen, in the timeline and in the panel; an
 * emptied amount keeps the recorded one; a date alone asks for the amount; a tracking address that is not accepted
 * keeps the one on the order while the carrier and number are saved. Part C (slice 3, the PayTabs connection): with no
 * keys on the server the notice says what customers lose, what is missing and who sets it, the PayTabs settings screen
 * shows the same status, and showing them stores nothing; on a site that has the keys, that neither screen shows one.
 * Part D (slice 4, the courier plugin's leftovers), as an Administrator: the courier still prints its three buttons
 * and its "My Field" box, and our sheet, which hides one button and that box, is printed after the courier's.
 *
 * Everything made here (users, orders, one product a part) is removed when the scenario finishes, also when it stops
 * half way: each is registered for removal as soon as it exists.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\CancellationField;
use MizzeySite\Orders\NextSteps;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Shipping\CodReconciliation;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

/**
 * A signed-in member of staff's cookies (a Shop manager unless another role is named), enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t194_staff( Scenario $s, string $role = 'shop_manager' ): array {
	list( $user, ) = two_factor_user( $s, $role );
	if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
		two_factor_enrol( $user );
	}
	$expiry  = time() + HOUR_IN_SECONDS;
	$token   = \WP_Session_Tokens::get_instance( $user->ID )->create( $expiry );
	$cookies = array();
	foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $scheme ) {
		$cookies[] = new \WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $user->ID, $expiry, $scheme, $token ) ) );
	}
	return array( get_userdata( $user->ID ), $cookies );
}

/** The order's edit screen as the staff member's browser gets it. */
function t194_screen( int $id, array $cookies ): array {
	return two_factor_http( 'GET', admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), array(), $cookies );
}

/** The next-step group of an order screen, or '' when the screen has none. */
function t194_group( string $html ): string {
	return 1 === preg_match( '/<div[^>]*class="[^"]*mizzey-next-steps[^"]*"[^>]*>.*?<\/div>/s', $html, $m ) ? $m[0] : '';
}

/** The labels of the buttons in the next-step group, in order. */
function t194_buttons( string $html ): array {
	preg_match_all( '/<button[^>]*>(.*?)<\/button>/s', t194_group( $html ), $m );
	return array_map( static fn ( $label ) => trim( wp_strip_all_tags( html_entity_decode( $label ) ) ), $m[1] );
}

/**
 * What the order form on a loaded screen sends, as a browser does: every input, select and textarea of the form that
 * posts action=edit_order, by name and in order (a checkbox or radio only when ticked, no submit button).
 *
 * @return list<array{0:string,1:string}>
 */
function t194_form( string $html ): array {
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$xpath = new \DOMXPath( $doc );
	$form  = $xpath->query( '//form[.//input[@name="action" and @value="edit_order"]]' )->item( 0 );
	if ( ! $form instanceof \DOMElement ) {
		return array();
	}
	$pairs = array();
	foreach ( $xpath->query( './/input | .//select | .//textarea', $form ) as $field ) {
		$name = $field->getAttribute( 'name' );
		if ( '' === $name || $field->hasAttribute( 'disabled' ) ) {
			continue;
		}
		if ( 'select' === $field->nodeName ) {
			$options  = $xpath->query( './/option', $field );
			$selected = $xpath->query( './/option[@selected]', $field );
			$chosen   = $selected->length > 0 ? $selected : ( $options->length > 0 && ! $field->hasAttribute( 'multiple' ) ? array( $options->item( 0 ) ) : array() );
			foreach ( $chosen as $option ) {
				$pairs[] = array( $name, $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( $option->textContent ) );
			}
			continue;
		}
		if ( 'textarea' === $field->nodeName ) {
			$pairs[] = array( $name, $field->textContent );
			continue;
		}
		$type = strtolower( $field->getAttribute( 'type' ) );
		if ( in_array( $type, array( 'submit', 'button', 'image', 'file', 'reset' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
			continue;
		}
		$pairs[] = array( $name, $field->getAttribute( 'value' ) );
	}
	return $pairs;
}

/**
 * Save an order screen already loaded: the whole order form as the screen showed it, with the fields in $set changed
 * first. With a $step, that next-step button is the one pressed; without one it is WooCommerce's own Update.
 */
function t194_post( int $id, array $page, array $set, string $step = '' ): array {
	$pairs = t194_form( $page['body'] );
	foreach ( $pairs as $i => $pair ) {
		if ( array_key_exists( $pair[0], $set ) ) {
			$pairs[ $i ][1] = (string) $set[ $pair[0] ];
			unset( $set[ $pair[0] ] );
		}
	}
	foreach ( $set as $name => $value ) {
		$pairs[] = array( (string) $name, (string) $value );
	}
	if ( '' !== $step ) {
		$pairs[] = array( NextSteps::FIELD, $step );
	}
	$body = implode( '&', array_map( static fn ( $p ) => rawurlencode( $p[0] ) . '=' . rawurlencode( $p[1] ), $pairs ) );
	$r    = wp_remote_post( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $page['cookies'], 'body' => $body, 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ) ) ); // storefront-guard: exempt, an admin screen and not a storefront page.
	if ( is_wp_error( $r ) ) {
		return array( 'status' => 0, 'body' => '', 'location' => '', 'cookies' => array() );
	}
	return array(
		'status'   => (int) wp_remote_retrieve_response_code( $r ),
		'body'     => (string) wp_remote_retrieve_body( $r ),
		'location' => (string) wp_remote_retrieve_header( $r, 'location' ),
		'cookies'  => $page['cookies'],
	);
}

/** The page staff land on after a press: WooCommerce's redirect followed, where the notices are printed. */
function t194_landing( array $pressed, array $cookies ): string {
	return '' !== $pressed['location'] ? two_factor_http( 'GET', $pressed['location'], array(), $cookies )['body'] : $pressed['body'];
}

/** An order as it is stored now, not a copy held in memory. */
function t194_fresh( int $id ): \WC_Order {
	wp_cache_flush();
	return wc_get_order( $id );
}

/** The order's timeline as plain text. */
function t194_notes( int $id ): string {
	return implode( ' | ', array_map( static fn ( $n ) => html_entity_decode( wp_strip_all_tags( (string) $n->content ), ENT_QUOTES ), wc_get_order_notes( array( 'order_id' => $id ) ) ) );
}

/** WooCommerce's own error notices on a screen, as plain text, or '' when it shows none. */
function t194_notices( string $html ): string {
	return 1 === preg_match( '/<div id="woocommerce_errors"[^>]*>(.*?)<\/div>/s', $html, $m ) ? html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) : '';
}

/** The store's own refusals on a screen (TransitionGuard), as plain text, or '' when it shows none. */
function t194_refusals( string $html ): string {
	preg_match_all( '/<div class="notice notice-error"><p>(.*?)<\/p><\/div>/s', $html, $m );
	return html_entity_decode( wp_strip_all_tags( implode( ' ', $m[1] ) ), ENT_QUOTES );
}

/** The cash on delivery panel of a screen, as plain text. */
function t194_panel( string $html ): string {
	return 1 === preg_match( '/<div class="[^"]*mizzey-cod">(.*?)<\/div>/s', $html, $m ) ? html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES ) : '';
}

/**
 * A 1,000.00 cash order, walked to a status by the store's own moves. It is registered for removal before anything
 * else is done to it.
 */
function t194_cash_order( Scenario $s, \WC_Product $product, string $tag, array $steps ): int {
	$order = wc_create_order();
	$id    = $order->get_id();
	$s->track_order( $id );
	$order->add_product( $product, 1 );
	$order->calculate_totals();
	$order->set_status( 'processing' );
	$order->set_payment_method( 'cod' );
	$order->set_billing_email( "{$tag}@example.invalid" );
	$order->save();
	foreach ( $steps as $step ) {
		t194_fresh( $id )->update_status( $step );
	}
	return $id;
}

/** Leave no user signed in, and put WooCommerce's waiting notices back as they were. */
function t194_restore( Scenario $s ): void {
	$store   = 'woocommerce_meta_box_errors'; // \WC_Admin_Meta_Boxes::ERROR_STORE, a class this process may not load.
	$waiting = get_option( $store, null );
	$s->on_finish(
		static function () use ( $store, $waiting ): void {
			wp_cache_flush();
			null === $waiting ? delete_option( $store ) : update_option( $store, $waiting );
			wp_set_current_user( 0 );
		}
	);
}

$t194_part_a = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$tag = 't194' . wp_rand( 1000, 9999 );
	t194_restore( $s );
	$product = $s->simple_product( "{$tag} serum", '1000.00', null );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( 20 );
	$product->save();
	$stock             = static fn (): string => (string) Scenario::fresh_product( $product->get_id() )->get_stock_quantity();
	list( , $cookies ) = t194_staff( $s );
	$reason            = 'name="' . CancellationField::FIELD . '"';

	// ---- AC-7: the cancellation reason, only where the order can be cancelled ---------------------------------
	$preparing = t194_cash_order( $s, $product, $tag, array( StatusModel::PREPARING ) );
	$page      = t194_screen( $preparing, $cookies );
	$check( 200 === $page['status'] && t194_fresh( $preparing )->has_status( StatusModel::PREPARING ), 'setup: a Preparing order\'s screen answered 200 to the signed-in Shop manager (' . $page['status'] . ', ' . t194_fresh( $preparing )->get_status() . ')' );
	$check( str_contains( $page['body'], $reason ), 'AC-7 a Preparing order\'s screen has the cancellation reason' );
	$order = t194_cash_order( $s, $product, $tag, array( StatusModel::PREPARING, StatusModel::SHIPPED ) );
	$page  = t194_screen( $order, $cookies );
	$check( 200 === $page['status'] && t194_fresh( $order )->has_status( StatusModel::SHIPPED ), 'setup: a Shipped cash order\'s screen answered 200 (' . $page['status'] . ', ' . t194_fresh( $order )->get_status() . ')' );
	$check( array() !== t194_form( $page['body'] ) && ! str_contains( $page['body'], $reason ), 'AC-7 a Shipped order\'s screen has no cancellation reason' );

	// ---- AC-9: the button to COD Collected says what comes next -----------------------------------------------
	$buttons = t194_buttons( $page['body'] );
	$check( in_array( 'Mark as COD collected, awaiting remittance', $buttons, true ), 'AC-9 the button of a Shipped cash order names the remittance still to come (' . wp_json_encode( $buttons ) . ')' );
	$check( ! in_array( 'Refund', $buttons, true ), 'AC-8 a Shipped cash order with nothing collected offers no Refund' );

	// ---- AC-8: Delivery Failed closes a cash order nothing was collected for ----------------------------------
	t194_landing( t194_post( $order, $page, array(), StatusModel::DELIVERY_FAILED ), $cookies );
	$check( t194_fresh( $order )->has_status( StatusModel::DELIVERY_FAILED ), 'setup: the Delivery failed button saved Delivery Failed (' . t194_fresh( $order )->get_status() . ')' );
	$page  = t194_screen( $order, $cookies );
	$group = html_entity_decode( wp_strip_all_tags( t194_group( $page['body'] ) ), ENT_QUOTES );
	$check( str_contains( $group, 'This order is closed: the parcel was not delivered and no payment was taken, so there is nothing to refund.' ), 'AC-8 the Delivery Failed cash order says it is closed and why' );
	$check( str_contains( $group, 'For an item on the store\'s own stock, use Put returned items back in stock below when the parcel is with you.' ), 'AC-8 it says how an item on the store\'s own stock goes back (specs/093)' );
	$check( ! in_array( 'Refund', t194_buttons( $page['body'] ), true ), 'AC-8 it offers no Refund button (' . wp_json_encode( t194_buttons( $page['body'] ) ) . ')' );

	// Refunded chosen in WooCommerce's own dropdown, and Update pressed.
	$before = $stock();
	$after  = t194_refusals( t194_landing( t194_post( $order, $page, array( 'order_status' => 'wc-refunded' ) ), $cookies ) );
	$now    = t194_fresh( $order );
	$check( $now->has_status( StatusModel::DELIVERY_FAILED ) && array() === $now->get_refunds(), 'AC-8 Refunded chosen for it changes nothing and records no refund (' . $now->get_status() . ', ' . count( $now->get_refunds() ) . ')' );
	$check( str_contains( $after, 'no payment was taken for this cash on delivery order, so there is nothing to refund.' ) && str_contains( $after, 'The order is closed as Delivery Failed.' ), 'AC-8 the notice says no payment was taken and the order is closed (' . trim( $after ) . ')' );
	$check( '' !== $before && $before === $stock(), 'AC-8 the product\'s stock figure is the same before and after (' . $before . ', ' . $stock() . ')' );
	return $ok;
};

$t194_part_b = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$tag = 't194' . wp_rand( 1000, 9999 );
	t194_restore( $s );
	$product           = $s->simple_product( "{$tag} serum", '1000.00', null );
	list( , $cookies ) = t194_staff( $s );
	// The store itself keeps the cash collected (the order's whole total) on the move to COD Collected.
	$collected = array( StatusModel::PREPARING, StatusModel::SHIPPED, StatusModel::COD_COLLECTED );
	$today     = wp_date( 'Y-m-d' );
	$remit     = static fn ( string $amount, string $date, string $reference ): array => array(
		'mizzey_cod_remitted'    => $amount,
		'mizzey_cod_remitted_at' => $date,
		'mizzey_cod_reference'   => $reference,
	);

	// ---- AC-1: a remittance that differs from the cash collected ----------------------------------------------
	$order = t194_cash_order( $s, $product, $tag, $collected );
	$r     = CodReconciliation::of( t194_fresh( $order ) );
	$check( t194_fresh( $order )->has_status( StatusModel::COD_COLLECTED ) && '1000.00' === (string) wc_format_decimal( $r['collected'], 2 ), 'setup: a COD Collected order with 1000.00 collected (' . t194_fresh( $order )->get_status() . ', ' . $r['collected'] . ')' );
	$differs = 'The amount remitted (950.00) is 50.00 less than the amount collected (1000.00). Check it with the carrier.';
	$screen  = t194_landing( t194_post( $order, t194_screen( $order, $cookies ), $remit( '950.00', $today, "{$tag}R1" ) ), $cookies );
	$now     = t194_fresh( $order );
	$r       = CodReconciliation::of( $now );
	$check( $now->has_status( 'completed' ) && array( '950.00', $today, "{$tag}R1" ) === array( $r['remitted'], $r['remitted_at'], $r['reference'] ), 'AC-1 a remittance of 950.00 is recorded and the order is Delivered (' . $now->get_status() . ', ' . $r['remitted'] . ', ' . $r['remitted_at'] . ', ' . $r['reference'] . ')' );
	$check( str_contains( t194_notices( $screen ), 'Recorded. ' . $differs ), 'AC-1 the next screen says it is recorded and 50.00 less (' . trim( t194_notices( $screen ) ) . ')' );
	$check( str_contains( t194_notes( $order ), $differs ), 'AC-1 the timeline note says the difference' );
	$page = t194_screen( $order, $cookies );
	$check( str_contains( t194_panel( $page['body'] ), $differs ) && '' === t194_notices( $page['body'] ), 'AC-1 the panel keeps saying it on a later visit, with no notice' );

	// ---- AC-2: the amount emptied, and a date with no amount --------------------------------------------------
	$screen = t194_landing( t194_post( $order, $page, $remit( '', $today, "{$tag}R1" ) ), $cookies );
	$now    = t194_fresh( $order );
	$check( '950.00' === (string) $now->get_meta( CodReconciliation::REMITTED ) && $now->has_status( 'completed' ), 'AC-2 an emptied amount keeps the recorded 950.00 (' . $now->get_meta( CodReconciliation::REMITTED ) . ', ' . $now->get_status() . ')' );
	$check( str_contains( t194_notices( $screen ), 'The recorded remittance was not changed. To correct it, type the right amount and date.' ), 'AC-2 the notice says the remittance was not changed (' . trim( t194_notices( $screen ) ) . ')' );

	$other  = t194_cash_order( $s, $product, $tag, $collected );
	$screen = t194_landing( t194_post( $other, t194_screen( $other, $cookies ), $remit( '', $today, '' ) ), $cookies );
	$now    = t194_fresh( $other );
	$check( '' === (string) $now->get_meta( CodReconciliation::REMITTED ) && '' === (string) $now->get_meta( CodReconciliation::REMITTED_AT ) && $now->has_status( StatusModel::COD_COLLECTED ), 'AC-2 a date with no amount records nothing (' . $now->get_status() . ')' );
	$check( str_contains( t194_notices( $screen ), 'Give the amount remitted and its date.' ), 'AC-2 the notice asks for the amount and its date (' . trim( t194_notices( $screen ) ) . ')' );

	// The same amount as collected: recorded, and nothing to say.
	$screen = t194_landing( t194_post( $other, t194_screen( $other, $cookies ), $remit( '1000', $today, "{$tag}R2" ) ), $cookies );
	$now    = t194_fresh( $other );
	$check( $now->has_status( 'completed' ) && '1000.00' === (string) $now->get_meta( CodReconciliation::REMITTED ) && '' === t194_notices( $screen ) && '' !== t194_panel( $screen ) && ! str_contains( t194_panel( $screen ), 'The amount remitted' ), 'AC-1 the whole amount remitted is recorded with no notice and no line (' . $now->get_status() . ', ' . trim( t194_notices( $screen ) ) . ')' );

	// ---- AC-4: a tracking address that is not accepted --------------------------------------------------------
	$parcel = t194_cash_order( $s, $product, $tag, array( StatusModel::PREPARING ) );
	$valid  = 'https://carrier.example/track/' . $tag;
	$ship   = static fn ( string $carrier, string $number, string $url ): array => array(
		'mizzey_shipment[carrier]'  => $carrier,
		'mizzey_shipment[tracking]' => $number,
		'mizzey_shipment[url]'      => $url,
	);
	t194_landing( t194_post( $parcel, t194_screen( $parcel, $cookies ), $ship( 'Carrier one', "{$tag}N1", $valid ) ), $cookies );
	$check( $valid === Shipped::shipment( t194_fresh( $parcel ) )['url'] && str_contains( t194_notes( $parcel ), 'Tracking address: ' . $valid ), 'AC-4 a full web address is kept and named in the timeline' );
	$screen = t194_landing( t194_post( $parcel, t194_screen( $parcel, $cookies ), $ship( 'Carrier two', "{$tag}N2", 'ftp://carrier.example/1' ) ), $cookies );
	$kept   = Shipped::shipment( t194_fresh( $parcel ) );
	$check( $valid === $kept['url'], 'AC-4 an ftp address does not replace the one on the order (' . $kept['url'] . ')' );
	$check( 'Carrier two' === $kept['carrier'] && "{$tag}N2" === $kept['tracking'], 'AC-4 the carrier and number typed with it are saved (' . $kept['carrier'] . ', ' . $kept['tracking'] . ')' );
	$check( str_contains( t194_notices( $screen ), 'The tracking address was not saved: it must be a full web address that starts with http:// or https://, for example https://carrier.com/track/123. The address already on the order was kept.' ), 'AC-4 the notice says why and that the address was kept (' . trim( t194_notices( $screen ) ) . ')' );
	return $ok;
};

/** Where the element with this id opens in a page, or -1. */
function t194_at( string $html, string $id ): int {
	return 1 === preg_match( '/\sid=["\']' . preg_quote( $id, '/' ) . '["\']/', $html, $m, PREG_OFFSET_CAPTURE ) ? (int) $m[0][1] : -1;
}

/** The PayTabs notice of an admin page as plain text, or '' when the page has none. */
function t194_paytabs_notice( string $html ): string {
	return 1 === preg_match( '/<form id="mizzey-paytabs-notice".*?<\/form>/s', $html, $m ) ? trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $m[0] ), ENT_QUOTES ) ) ) : '';
}

/** Every stored option and transient whose name holds "paytabs", name to value. */
function t194_paytabs_options(): array {
	global $wpdb;
	return array_column( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE '%paytabs%' ORDER BY option_name", ARRAY_A ), 'option_value', 'option_name' );
}

$t194_part_c = static function ( Scenario $s ): bool {
	global $wpdb;
	$ok    = true;
	$check = static function ( bool $condition, string $line ) use ( $s, &$ok ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	// The method is on, so the notice's own condition holds; a site where staff turned it off gets its choice back.
	$name    = 'woocommerce_' . PayTabsProvider::ID . '_settings';
	$earlier = get_option( $name, null );
	if ( is_array( $earlier ) && 'yes' !== ( $earlier['enabled'] ?? '' ) ) {
		$s->on_finish( static fn () => update_option( $name, $earlier ) );
		update_option( $name, array( 'enabled' => 'yes' ) + $earlier );
	}
	list( , $cookies ) = t194_staff( $s );
	$before   = t194_paytabs_options();
	$list     = two_factor_http( 'GET', admin_url( 'admin.php?page=wc-orders' ), array(), $cookies );
	$settings = 'admin.php?page=wc-settings&tab=checkout&section=' . PayTabsProvider::ID;
	$screen   = two_factor_http( 'GET', admin_url( $settings ), array(), $cookies );
	$check( 200 === $list['status'] && 200 === $screen['status'], 'setup: a Shop manager opens the orders list and the PayTabs settings (' . $list['status'] . ', ' . $screen['status'] . ')' );

	$problems = PayTabsProvider::problems();
	$notice   = t194_paytabs_notice( $list['body'] );
	$sentence = array(
		PayTabsProvider::PROFILE_MISSING    => 'The PayTabs profile ID is missing.',
		PayTabsProvider::PROFILE_INVALID    => 'The PayTabs profile ID is not a number.',
		PayTabsProvider::KEY_MISSING        => 'The PayTabs server key is missing.',
		PayTabsProvider::ADDRESS_NOT_SECURE => 'The PayTabs address is not a secure (https) address.',
	);
	if ( array() === $problems ) {
		$check( '' === $notice, 'AC-5 no notice where the server holds the PayTabs values' );
		$s->note( 'SKIP  AC-5 the words of the notice: this site defines the PayTabs values' );
	} else {
		$said = array_filter( $sentence, static fn ( $line ) => str_contains( $notice, $line ) );
		$check( array_values( $problems ) === array_keys( $said ), 'AC-5 the notice names what is missing and nothing else (' . implode( ', ', $problems ) . ')' );
		$check( str_contains( $notice, 'Customers cannot pay by card' ) && str_contains( $notice, 'kept on the server and cannot be typed in the dashboard' ) && str_contains( $notice, "Ask the person who manages the store's hosting" ), 'AC-5 it says what customers lose, that the values are on the server and who sets them (' . $notice . ')' );
		$check( str_contains( html_entity_decode( $list['body'] ), 'href="' . admin_url( $settings ) . '"' ), 'AC-5 it links to the PayTabs settings' );
		$check( '' !== $notice && ! str_contains( $notice, 'wp-config' ), 'AC-5 it does not send staff to a file they cannot open' );
	}

	// The settings screen's block: the name and state of each value, above the enable box.
	preg_match_all( '/<tr><th scope="row" class="titledesc">([^<]*)<\/th><td class="forminp">([^<]*)<\/td><\/tr>/', $screen['body'], $m );
	$rows    = array_combine( $m[1], $m[2] );
	$profile = in_array( PayTabsProvider::PROFILE_MISSING, $problems, true ) ? 'Missing' : ( in_array( PayTabsProvider::PROFILE_INVALID, $problems, true ) ? 'Not a number' : 'Set' );
	$wanted  = array(
		'Profile ID' => $profile,
		'Server key' => in_array( PayTabsProvider::KEY_MISSING, $problems, true ) ? 'Missing' : 'Set',
		'Address'    => '' !== PayTabsProvider::host() ? PayTabsProvider::host() : 'Not a secure address',
		'Mode'       => PayTabsProvider::isLive() ? 'Live' : 'Test',
	);
	$check( $wanted === $rows, 'AC-5 the settings screen states the four values (' . wp_json_encode( $rows ) . ')' );
	$box = t194_at( $screen['body'], 'woocommerce_' . PayTabsProvider::ID . '_enabled' );
	$check( $box > 0 && strpos( $screen['body'], '>Server key</th>' ) < $box, 'AC-5 the block stands above the enable box' );

	// Nothing stored, and no value on a screen. A leaked value is reported by its name only.
	$check( t194_paytabs_options() === $before, 'AC-5 showing the two screens stores nothing about PayTabs' );
	foreach ( array( 'MIZZEY_PAYTABS_PROFILE_ID', 'MIZZEY_PAYTABS_SERVER_KEY' ) as $constant ) {
		$value = defined( $constant ) ? trim( (string) constant( $constant ) ) : '';
		if ( '' === $value ) {
			continue;
		}
		// As a whole word: a short profile id can stand inside a longer number that has nothing to do with it.
		$whole  = '/(?<![0-9A-Za-z])' . preg_quote( $value, '/' ) . '(?![0-9A-Za-z])/';
		$found  = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_value LIKE %s", '%' . $wpdb->esc_like( $value ) . '%' ) );
		$stored = count( preg_grep( $whole, $found ) );
		$check( 0 === $stored && 1 !== preg_match( $whole, $list['body'] . $screen['body'] ), 'AC-5 ' . $constant . ' is on neither screen and in no option or transient' );
	}
	return $ok;
};

$t194_part_d = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = static function ( bool $condition, string $line ) use ( $s, &$ok ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$tag = 't194' . wp_rand( 1000, 9999 );
	t194_restore( $s );
	$product           = $s->simple_product( "{$tag} balm", '100.00', null );
	$order             = t194_cash_order( $s, $product, $tag, array() );
	list( , $cookies ) = t194_staff( $s, 'administrator' );

	$list = two_factor_http( 'GET', admin_url( 'admin.php?page=wc-orders&status=all' ), array(), $cookies )['body'];
	$check( str_contains( $list, 'name="create_pickup"' ) && t194_at( $list, 'send-all-orders-btn' ) > 0 && str_contains( $list, 'name="fetch_status"' ), 'AC-10 the courier still prints its three buttons on the list, under the names our sheet knows' );
	$check( t194_at( $list, 'myCSS-css' ) >= 0 && t194_at( $list, 'mizzey-admin-plugin-styles-css' ) > t194_at( $list, 'myCSS-css' ), 'AC-10 our sheet is printed after the courier\'s on the list' );

	$screen = t194_screen( $order, $cookies )['body'];
	$check( t194_at( $screen, 'wporg_box_id' ) > 0 && t194_at( $screen, 'wporg_box_id-hide' ) > 0, 'AC-10 the courier\'s box and its Screen Options tick are still on the order screen, so its warning can run' );
	$check( t194_at( $screen, 'mizzey-admin-plugin-styles-css' ) >= 0, 'AC-10 our sheet is on the order screen' );
	$served = 1 === preg_match( '/id=[\'"]mizzey-admin-plugin-styles-css[\'"][^>]*href=[\'"]([^\'"]+)/', $screen, $m ) ? two_factor_http( 'GET', html_entity_decode( $m[1] ), array(), $cookies )['body'] : '';
	$check( 1 === preg_match( '/#send-all-orders-btn\s*\{[^}]*display:\s*none/', $served ) && 1 === preg_match( '/#wporg_box_id,\s*label\[for="wporg_box_id-hide"\]\s*\{[^}]*display:\s*none/', $served ), 'AC-10 the sheet the screen loads hides the send all button, the empty box and its tick' );
	return $ok;
};

// One scenario, so the runner (which keeps the last verdict line) reports every part; a later part runs even when an
// earlier one fails.
run(
	new Scenario( 't194-orders-admin-fixes', 'ORD-08, ORD-14, ADM-87, ADM-89, ADM-91, ADM-159, SHIP-16: the order screens say what staff can do and what a save did' ),
	static function ( Scenario $s ) use ( $t194_part_a, $t194_part_b, $t194_part_c, $t194_part_d ): bool {
		$a = $t194_part_a( $s );
		$b = $t194_part_b( $s );
		$c = $t194_part_c( $s );
		$d = $t194_part_d( $s );
		return $a && $b && $c && $d;
	}
);
