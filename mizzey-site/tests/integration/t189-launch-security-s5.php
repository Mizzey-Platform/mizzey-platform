<?php
/**
 * t189, NFR-05 (spec 070 slice 5, FR-007 to FR-010, K-1, K-2): the limits on orders.
 *
 * In the WordPress process, on the runtime's own order storage, with a fresh phone and email each run. Three open
 * cash orders (one stamped paid, the third placed through the Store API checkout itself) refuse the fourth in cash on
 * the Payment step, at the Store API, at the classic form and when an existing order is paid in cash through its own
 * address, before stock moves; a card order is never counted and never refused; a second connection holding the
 * phone's lock refuses cash only. The account that owns the orders reads its own sentence, everybody else the neutral
 * one, in English and Arabic, on the page the theme draws, with the card on and off (FR-007). Two failed deliveries take
 * cash on delivery off the Payment step and refuse it at Place order, with the sentence, until staff clear it on the
 * order screen (FR-008). The customer's own cancellations through WooCommerce's own handler stop new orders after the
 * third, staff cancellations count nothing, and staff clear it (FR-009). A
 * cancelled cash on delivery order gives its stock back once, and the hold stock setting is set once (FR-010). The
 * privacy export and erasure cover what is kept. PayTabs is answered here: nothing leaves this process.
 *
 * The scenarios run from the command line, which the limits do not count: `mizzey_order_limits_exempt` turns that off.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\CheckoutShipping;
use MizzeySite\Checkout\OrderStock;
use MizzeySite\Checkout\ReviewMark;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Payments\PayTabs\PayTabsCheckout;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\Cli\SecurityCommand;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\OrderLimits;
use MizzeySite\Security\OrderLimitsPanel;
use MizzeySite\Security\OrderLimitsPrivacy;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** A stock source that applies each change once by its key. */
final class T189Source implements StockSource {
	/** @var array<string,int> */
	public array $applied = array();
	public int $level = 50;
	public function name(): string { return 't189'; }
	public function level( StockItem $item ): int { return $this->level; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int {
		if ( ! isset( $this->applied[ $operationKey ] ) ) {
			$this->applied[ $operationKey ] = $delta;
			$this->level                   += $delta;
		}
		return $this->level;
	}
}

run(
	new Scenario( 't189-launch-security-s5', 'NFR-05 FR-007 to FR-010: open orders, failed deliveries, cancellations and held stock' ),
	static function ( Scenario $s ): bool {
		global $wpdb;
		do_action( 'wpml_switch_language', 'en' );
		wc_load_cart();
		$ok    = true;
		$check = static function ( bool $pass, string $line ) use ( $s, &$ok ): void {
			$s->note( ( $pass ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $pass;
		};
		foreach ( array( 'icons', 'components', 'header', 'footer', 'compact-footer', 'cart-page', 'account', 'checkout-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		sign_in_options( $s, array( 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_calc_taxes' => 'no', 'woocommerce_manage_stock' => 'yes' ) );
		sign_in_keep_option( $s, LimitSettings::OPTION );
		delete_option( LimitSettings::OPTION );
		RefusalLog::install();

		$tag   = 't189-' . wp_rand( 100000, 999999 );
		$phone = '010' . wp_rand( 10000000, 99999999 );
		$email = "$tag@example.invalid";
		$who   = array( 'phone' => $phone, 'email' => $email );
		// The signed-in customer whose own orders are on the way.
		$own_phone = '011' . wp_rand( 10000000, 99999999 );
		$own_email = "$tag-shopper@example.invalid";
		$was   = get_current_user_id();
		wp_set_current_user( 0 );
		$public = '__return_false';
		add_filter( 'mizzey_order_limits_exempt', $public, 99 );

		// Our own stock source, so nothing real moves.
		$source = new T189Source();
		$bind   = static fn () => $source;
		add_filter( StockGateway::SOURCE_FILTER, $bind, PHP_INT_MAX );
		// PayTabs as the test keys would make it, answered here (as t165); every other address is refused.
		$secret    = 'T189SK' . wp_generate_password( 30, false );
		$endpoint  = 'https://payments.example.invalid';
		$provider  = PayTabsProvider::with( (string) wp_rand( 100000000, 999999999 ) . '189', $secret, $endpoint );
		$providers = static fn (): array => array( $provider );
		$sales     = array();
		$http      = static function ( $pre, $args, $url ) use ( $endpoint, &$sales ) {
			if ( ! str_starts_with( (string) $url, $endpoint . '/' ) ) {
				return new \WP_Error( 'http_request_failed', 't189 sends nothing' );
			}
			$body = (array) json_decode( (string) $args['body'], true );
			if ( str_ends_with( (string) $url, '/payment/query' ) ) {
				$ref    = (string) ( $body['tran_ref'] ?? '' );
				$sale   = (array) ( $sales[ $ref ] ?? array() );
				$answer = array(
					'tran_ref' => $ref, 'cart_id' => $sale['cart_id'] ?? '', 'cart_amount' => $sale['cart_amount'] ?? '', 'cart_currency' => $sale['cart_currency'] ?? '',
					'tran_type' => 'Sale', 'payment_result' => array( 'response_status' => 'P', 'transaction_time' => gmdate( 'c' ) ),
				);
			} else {
				$ref           = 'T189' . wp_generate_password( 18, false );
				$sales[ $ref ] = $body;
				$answer        = array( 'tran_ref' => $ref, 'redirect_url' => $endpoint . '/pay/' . $ref );
			}
			return array( 'body' => wp_json_encode( $answer ), 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array() );
		};
		add_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
		add_filter( 'pre_http_request', $http, PHP_INT_MAX, 3 );
		add_filter( 'pre_wp_mail', '__return_true' );

		$product = $s->simple_product( "$tag Serum", '300', null );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 50 );
		$product->save();
		$egypt   = new \WC_Shipping_Zone();
		$egypt->set_zone_name( "$tag Egypt" );
		$egypt->set_zone_order( 0 );
		$egypt->add_location( 'EG', 'country' );
		$egypt->save();
		$flat = $egypt->add_shipping_method( 'flat_rate' );
		update_option( "woocommerce_flat_rate_{$flat}_settings", array( 'enabled' => 'yes', 'title' => 'Standard delivery', 'cost' => '60', 'tax_status' => 'none' ) );
		// The other zones move after ours for the run.
		foreach ( \WC_Shipping_Zones::get_zones() as $row ) {
			if ( (int) $row['id'] !== $egypt->get_id() ) {
				$zone = new \WC_Shipping_Zone( (int) $row['id'] );
				$at   = $zone->get_zone_order();
				$zone->set_zone_order( $at + 1000 );
				$zone->save();
				$s->on_finish( static function () use ( $zone, $at ): void { $zone->set_zone_order( $at ); $zone->save(); } );
			}
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$card    = WC()->payment_gateways()->payment_gateways()[ PayTabsProvider::ID ];
		$card_on = $card->enabled;
		$card->enabled = 'yes';
		$cod     = WC()->payment_gateways()->payment_gateways()[ CheckoutPayment::COD ];
		$enabled = $cod->enabled;
		$cod->enabled = 'yes';
		$methods      = $cod->enable_for_methods;
		$cod->enable_for_methods = array();
		$s->on_finish(
			static function () use ( $s, $egypt, $flat, $public, $bind, $http, $providers, $card, $card_on, $cod, $enabled, $methods, $who, $phone, $email, $own_phone, $own_email, $was, $wpdb ): void {
				OrderLimits::release();
				OrderLimits::clearCancellations( $who );
				OrderLimits::forgetCod( $phone );
				foreach ( array_merge( OrderLimits::OPEN_LIMITS, OrderLimits::CANCEL_LIMITS, array( 'cod' => OrderLimits::COD_LIMIT ) ) as $name ) {
					$limit = LimitSettings::get( $name );
					foreach ( array( $phone, $email, $own_phone, $own_email ) as $identity ) {
						$value = Limiter::identity( $limit, $identity );
						if ( '' !== $value ) {
							$wpdb->delete( RefusalLog::table(), array( 'limit_name' => $name, 'key_hash' => Limiter::counter( $limit, $value ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						}
					}
				}
				foreach ( array( $phone, $own_phone ) as $by ) {
					foreach ( wc_get_orders( array( 'billing_phone' => $by, 'limit' => -1, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'checkout-draft' ) ), 'return' => 'ids' ) ) as $id ) {
						$s->track_order( (int) $id );
					}
				}
				$egypt->delete();
				delete_option( "woocommerce_flat_rate_{$flat}_settings" );
				\WC_Cache_Helper::get_transient_version( 'shipping', true );
				remove_filter( 'mizzey_order_limits_exempt', $public, 99 );
				remove_filter( StockGateway::SOURCE_FILTER, $bind, PHP_INT_MAX );
				remove_filter( 'pre_http_request', $http, PHP_INT_MAX );
				remove_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
				$card->enabled = $card_on;
				remove_filter( 'pre_wp_mail', '__return_true' );
				$cod->enabled = $enabled;
				$cod->enable_for_methods = $methods;
				WC()->cart->empty_cart( false );
				WC()->session->set( CheckoutPayment::CHOSEN, null );
				WC()->session->set( CheckoutPayment::PLACED, null );
				WC()->session->set( 'store_api_draft_order', null );
				WindowCounter::forget( CheckoutAddress::key() );
				WindowCounter::forget( PayTabsCheckout::visitorCounter( 'page' ) );
				wp_set_current_user( $was );
				unset( $_POST[ OrderLimitsPanel::NONCE . '_nonce' ], $_POST[ OrderLimitsPanel::COD ], $_POST[ OrderLimitsPanel::CANCELLATIONS ] );
				unset( $_GET['cancel_order'], $_GET['order'], $_GET['order_id'], $_GET['_wpnonce'] );
			}
		);

		$order = static function ( string $status, string $method = 'cod', int $account = 0 ) use ( $s, $product, $phone, $email, $own_phone, $own_email ): \WC_Order {
			$made = wc_create_order( array( 'customer_id' => $account ) );
			$made->add_product( $product, 1 );
			$made->set_billing_phone( $account > 0 ? $own_phone : $phone );
			$made->set_billing_email( $account > 0 ? $own_email : $email );
			$made->set_payment_method( $method );
			$made->calculate_totals();
			$made->save();
			$s->track_order( $made->get_id() );
			// The status model allows no jumps (specs/010), so each fixture walks a real order's route.
			$sent  = array( 'processing', StatusModel::PREPARING, StatusModel::SHIPPED );
			$route = array(
				'pending'                    => array(),
				'failed'                     => array( 'failed' ),
				'processing'                 => array( 'processing' ),
				StatusModel::SHIPPED         => $sent,
				StatusModel::DELIVERY_FAILED => array_merge( $sent, array( StatusModel::DELIVERY_FAILED ) ),
			)[ $status ];
			foreach ( $route as $step ) {
				wc_get_order( $made->get_id() )->update_status( $step, 't189' );
			}
			$made = wc_get_order( $made->get_id() );
			if ( $status !== $made->get_status() ) {
				throw new \RuntimeException( "t189 fixture did not reach {$status}." );
			}
			return $made;
		};

		// The checkout's steps, as the page sends them; run again before each case, as an order empties the cart.
		$address = array(
			'full_name' => 'Mona Adel', 'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'place' => 'apartment', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3',
			'apartment' => '8', 'landmark' => '', 'phone' => substr( $phone, 1 ), 'email' => $email,
		);
		$unlimit = static function (): void {
			WindowCounter::forget( CheckoutAddress::key() );
			WindowCounter::forget( CheckoutAddress::key( true ) );
			WindowCounter::forget( PayTabsCheckout::visitorCounter( 'page' ) );
		};
		// In one process the Store API checkout route keeps its last order object, which a request over HTTP never sees.
		$apart = static function (): void {
			WC()->session->set( 'store_api_draft_order', null );
			foreach ( (array) ( rest_get_server()->get_routes()['/wc/store/v1/checkout'] ?? array() ) as $definition ) {
				$callback = $definition['callback'] ?? null;
				$callback = is_object( $callback ) && method_exists( $callback, 'original' ) ? $callback->original() : $callback;
				$route    = is_array( $callback ) ? $callback[0] : null;
				if ( is_object( $route ) && property_exists( $route, 'order' ) ) {
					( new \ReflectionProperty( $route, 'order' ) )->setValue( $route, null );
				}
			}
		};
		$refresh = static function (): void {
			WC()->session->set( 'shipping_for_package_0', null );
			WC()->cart->calculate_shipping();
			WC()->cart->calculate_totals();
		};
		$steps = static function () use ( $unlimit, $apart, $refresh, $address, $product ): bool {
			$unlimit();
			$apart();
			WC()->cart->empty_cart( false );
			WC()->session->set( CheckoutPayment::CHOSEN, null );
			// Nothing left over from the order placed before.
			WC()->session->set( CheckoutPayment::PLACED, null );
			WC()->cart->add_to_cart( $product->get_id(), 1 );
			$a = CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
			$refresh();
			$b = CheckoutShipping::submit( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => CheckoutShipping::options()['methods'][0]['id'] ?? '' ) );
			$refresh();
			$unlimit();
			return 200 === $a['status'] && 200 === $b['status'];
		};
		$pay = static function ( string $method = CheckoutPayment::COD ) use ( $unlimit ): array {
			$unlimit();
			return CheckoutPayment::submit( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => $method ) );
		};
		$place = static function ( string $method = CheckoutPayment::COD ) use ( $unlimit ): array {
			$unlimit();
			$read    = rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) )->get_data();
			$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
			$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
			$request->set_header( 'X-Mizzey-Checkout', '1' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array(
				'billing_address'  => $read['billing_address'] ?? array(),
				'shipping_address' => $read['shipping_address'] ?? array(),
				'payment_method'   => $method,
				'payment_data'     => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ), array( 'key' => ReviewMark::KEY, 'value' => ReviewMark::of( WC()->cart ) ) ),
			) ) );
			$answer = rest_do_request( $request );
			$body   = (array) $answer->get_data();
			// What the end of the request does.
			OrderLimits::release();
			return array( $answer->get_status(), (string) ( $body['message'] ?? '' ), (string) ( $body['mizzey_checkout']['state'] ?? '' ), (int) ( $body['order_id'] ?? 0 ) );
		};
		// Paying an order already made, at its own address in the Store API.
		$again = static function ( int $id, string $method ) use ( $unlimit ): array {
			$unlimit();
			$made    = wc_get_order( $id );
			// The address as the store reads it back: with its own parts (type of place, building), which this route asks for.
			$parts   = \Automattic\WooCommerce\Blocks\Package::container()->get( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class )->get_all_fields_from_object( $made, 'billing' );
			$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout/' . $id );
			$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array(
				'key'             => $made->get_order_key(),
				'billing_email'   => $made->get_billing_email(),
				'billing_address' => $parts + $made->get_address( 'billing' ),
				'payment_method'  => $method,
				'payment_data'    => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ) ),
			) ) );
			$answer = rest_do_request( $request );
			$body   = (array) $answer->get_data();
			OrderLimits::release();
			return array( $answer->get_status(), (string) ( $body['message'] ?? '' ), (string) ( $body['code'] ?? '' ) );
		};
		$neutral = 'Cash on delivery is not available for this order. Please pay by card.';
		$contact = 'Cash on delivery is not available for this order. Please contact us.';
		$owner   = 'You already have cash on delivery orders on the way. Please pay by card, or contact us.';
		$alone   = 'You already have cash on delivery orders on the way. Please contact us.';
		$ask = static function ( string $method = 'cod' ) use ( $phone, $email ): ?array {
			$answer = OrderLimits::refusal( $phone, $email, 0, $method, 0, true );
			OrderLimits::release();
			return $answer;
		};

		// ---- FR-007: three open cash orders -----------------------------------------------------------------------
		// A paid date changes nothing: WooCommerce can stamp a cash order paid when its gateway was not loaded.
		$first = $order( 'processing' );
		$first->set_date_paid( time() );
		$first->save();
		$last = $order( StatusModel::SHIPPED );
		$order( 'pending' );
		$order( 'failed' );
		// Never counted: card orders, however many.
		for ( $i = 0; $i < 3; $i++ ) {
			$order( 'processing', PayTabsProvider::ID );
		}
		$check( null === $ask(), 'FR-007 K-1 two open cash orders, one stamped paid, beside one unpaid, one failed and three by card: the next is served' );
		$ready = $steps() && 200 === $pay()['status'];
		$check( $ready, 'the Address, Shipping and Payment steps complete' );
		$before = $source->level;
		list( $status, $said, , $placed ) = $place();
		$check( $status < 300 && $placed > 0 && $source->level === $before - 1, "FR-007 the third cash order is placed through the Store API and takes its stock ({$status} {$said})" );

		$check( $steps(), 'the Address and Shipping steps complete again' );
		$refused = $pay();
		$check( 400 === $refused['status'] && $neutral === $refused['body']['message'], 'FR-007 K-1 the Payment step refuses the fourth in cash with the neutral sentence (' . $refused['body']['message'] . ')' );
		$html = \MizzeySite\Theme\Checkout\payment( true );
		$check( str_contains( $html, $neutral ) && ! str_contains( $html, 'Not available at the moment.' ), 'FR-007 the page prints that sentence on the dimmed method' );
		$read = new \WP_REST_Request( 'GET', '/wc/store/v1/cart' );
		$read->set_header( 'X-Mizzey-Checkout', '1' );
		$parts = (array) ( rest_do_request( $read )->get_data()['mizzey_checkout'] ?? array() );
		$check( str_contains( (string) ( $parts['payment'] ?? '' ), $neutral ), 'FR-007 the cart read after the Address step brings the Payment step with it' );
		// Chosen before the third order was placed, or sent by another client: Place order asks again.
		WC()->session->set( CheckoutPayment::CHOSEN, CheckoutPayment::COD );
		$before = $source->level;
		list( $status, $said, $frame ) = $place();
		$check( 400 === $status && 'payment' === $frame && $neutral === $said, "FR-007 K-1 Place order refuses the fourth in cash, back on the Payment step ({$status} {$frame}: {$said})" );
		$check( $before === $source->level, 'FR-007 the refusal takes no stock' );
		$errors = new \WP_Error();
		CheckoutPayment::classic( array( 'payment_method' => 'cod', 'terms' => 1, 'billing_phone' => '+2' . $phone, 'billing_email' => 'other-' . $email ), $errors );
		OrderLimits::release();
		$check( array( 'mizzey_checkout_payment' ) === $errors->get_error_codes() && array( $neutral ) === $errors->get_error_messages(), 'FR-007 the classic form is refused too, the phone typed with +20 and another email (' . implode( ',', $errors->get_error_messages() ) . ')' );
		$limit = LimitSettings::get( 'open_orders_phone' );
		$key   = Limiter::counter( $limit, Limiter::identity( $limit, $phone ) );
		$kept  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . RefusalLog::table() . ' WHERE limit_name = %s AND key_hash = %s', 'open_orders_phone', $key ) ); // phpcs:ignore WordPress.DB
		$check( $kept > 0 && ! str_contains( $key, substr( $phone, 1 ) ), 'the refusal is in the record under a hashed key' );

		// Cash the only method on: nothing to pay with instead, so the sentence says contact us.
		$card->enabled = 'no';
		$refused       = $pay();
		$html          = \MizzeySite\Theme\Checkout\payment( true );
		list( $status, $said ) = $place();
		$card->enabled = 'yes';
		$check( 400 === $refused['status'] && $contact === $refused['body']['message'] && 400 === $status && $contact === $said, "FR-007 with the card off, both steps say contact us ({$refused['body']['message']} / {$said})" );
		$check( str_contains( $html, $contact ) && ! str_contains( $html, 'try again later' ) && ! str_contains( $html, 'pay by card' ), 'FR-007 with the card off, the page prints that sentence and never "try again later"' );

		// The card is never refused by it: a new order, and paying the same order again.
		$check( $steps() && 200 === $pay( PayTabsProvider::ID )['status'], 'FR-007 three open cash orders: the Payment step takes the card' );
		list( $status, $said, $frame, $by_card ) = $place( PayTabsProvider::ID );
		$check( $status < 300 && $by_card > 0 && 1 === count( $sales ), "FR-007 the card order goes through to the payment page ({$status} {$frame} {$said})" );
		if ( $by_card > 0 ) {
			list( $status, $said, $code ) = $again( $by_card, CheckoutPayment::COD );
			$check( 400 === $status && 'mizzey_checkout_payment' === $code && $neutral === $said && PayTabsProvider::ID === wc_get_order( $by_card )->get_payment_method(), "FR-007 changing that order to cash at its own address is refused, and it stays a card order ({$status} {$code}: {$said})" );
			list( $status, $said, $code ) = $again( $by_card, PayTabsProvider::ID );
			$check( $status < 300, "FR-007 trying the card again on it is served ({$status} {$code} {$said})" );
		}

		// Whose orders they are decides the words.
		$shopper = (int) wp_insert_user( array( 'user_login' => "$tag-shopper", 'user_email' => $own_email, 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$s->track_user( $shopper );
		for ( $i = 0; $i < 3; $i++ ) {
			$order( 'processing', 'cod', $shopper );
		}
		$words = static function ( string $a_phone, string $an_email, int $account ) use ( $card ): array {
			wp_set_current_user( $account );
			WC()->customer->set_billing_phone( $a_phone );
			WC()->customer->set_billing_email( $an_email );
			$out = array( (string) ( OrderLimits::refusal( $a_phone, $an_email, $account, 'cod', 0, true )['message'] ?? '' ) );
			OrderLimits::release();
			$out[]         = \MizzeySite\Theme\Checkout\payment( true );
			$card->enabled = 'no';
			$out[]         = \MizzeySite\Theme\Checkout\payment( true );
			$card->enabled = 'yes';
			wp_set_current_user( 0 );
			return $out;
		};
		$mine = $words( $own_phone, $own_email, $shopper );
		$check( $owner === $mine[0] && str_contains( $mine[1], $owner ) && str_contains( $mine[2], $alone ) && ! str_contains( $mine[2], 'try again later' ), "FR-007 the account that has the orders is told of them, with the card on and off ({$mine[0]})" );
		$guest = $words( $own_phone, $own_email, 0 );
		$other = $words( $phone, $own_email . '.other', $shopper );
		$check( $neutral === $guest[0] && str_contains( $guest[1], $neutral ) && ! str_contains( $guest[1] . $guest[2], 'already have' ), "K-2 a visitor who types that phone and email reads the neutral sentence ({$guest[0]})" );
		$check( $neutral === $other[0] && str_contains( $other[1], $neutral ) && ! str_contains( $other[1] . $other[2], 'already have' ), "K-2 so does a signed-in customer who types somebody else's phone ({$other[0]})" );
		OrderLimits::cash( $phone, $email, 0 );
		$queries = $wpdb->num_queries;
		OrderLimits::cash( $phone, $email, 0 );
		$check( $queries === $wpdb->num_queries, 'the Payment step asks the database once a request for one phone and email' );
		remove_filter( 'mizzey_order_limits_exempt', $public, 99 );
		$check( null === $ask(), 'K-3 the command line is not limited' );
		add_filter( 'mizzey_order_limits_exempt', $public, 99 );
		$check( $neutral === ( $ask()['message'] ?? '' ) && null === $ask( PayTabsProvider::ID ), 'the same question is refused for a shopper in cash, not by card' );
		wc_get_order( $last->get_id() )->update_status( StatusModel::COD_COLLECTED, 't189' );
		$check( null === $ask(), 'FR-007 one delivered: the next is served' );
		$second_db = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$held  = (string) $second_db->get_var( $second_db->prepare( 'SELECT GET_LOCK(%s, 0)', Limiter::lock( $key ) ) );
		$busy  = $ask();
		$by    = $ask( PayTabsProvider::ID );
		$second_db->query( $second_db->prepare( 'SELECT RELEASE_LOCK(%s)', Limiter::lock( $key ) ) );
		$check( '1' === $held && 429 === ( $busy['status'] ?? 0 ) && null === $by, 'FR-007 while another cash checkout holds this phone, a second one is refused, never counted beside it; a card order waits for no lock' );

		// ---- FR-010: a cancelled cash on delivery order gives its stock back once ---------------------------------
		$before = $source->level;
		$mine   = wc_get_order( $placed );
		if ( $mine ) {
			$mine->update_status( 'cancelled', 't189' );
			$once = $source->level;
			OrderStock::statusChanged( $placed, 'processing', 'cancelled', wc_get_order( $placed ) );
			OrderStock::retryRelease( $placed );
			$check( $once === $before + 1 && $source->level === $before + 1, "FR-010 the stock comes back at once, and only once when the cancellation is told again ({$before}, {$once}, {$source->level})" );
		} else {
			$check( false, 'FR-010 the order placed above is there to cancel' );
		}

		// ---- FR-008: failed deliveries ---------------------------------------------------------------------------
		$failed = $order( StatusModel::DELIVERY_FAILED );
		$check( null === $ask( 'cod' ) && StatusModel::enteredAt( $failed, StatusModel::DELIVERY_FAILED ) > 0, 'FR-008 K-1 one failed delivery: cash on delivery is served' );
		$second = $order( StatusModel::DELIVERY_FAILED );
		$second->update_status( 'refunded', 't189' );
		$ok = $ok && 'refunded' === wc_get_order( $second->get_id() )->get_status();
		$check( $neutral === ( $ask( 'cod' )['message'] ?? '' ) && null === $ask( PayTabsProvider::ID ), 'FR-008 K-1 two failed deliveries, one refunded since: cash is refused, the card is not' );
		$check( $steps(), 'the Address and Shipping steps complete for the refused phone' );
		$usable = array_column( CheckoutPayment::methods(), 'usable', 'id' );
		$check( false === ( $usable[ CheckoutPayment::COD ] ?? null ), 'FR-008 the Payment step shows cash on delivery as not available once the phone is known' );
		$refused = $pay();
		$check( 400 === $refused['status'] && $neutral === $refused['body']['message'], 'FR-008 choosing it is refused with the sentence (' . $refused['body']['message'] . ')' );
		$before = $source->level;
		list( $status, $said, $frame ) = $place();
		$check( 400 === $status && 'payment' === $frame && $neutral === $said && $before === $source->level, "FR-008 Place order refuses it again on the server ({$status} {$frame}: {$said})" );

		$manager = (int) wp_insert_user( array( 'user_login' => "$tag-manager", 'user_email' => "$tag-manager@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'shop_manager' ) );
		$s->track_user( $manager );
		$panel = static function () use ( $failed ): string {
			ob_start();
			OrderLimitsPanel::panel( wc_get_order( $failed->get_id() ) );
			return (string) ob_get_clean();
		};
		$save = static function ( string $box, ?string $nonce = null ) use ( $failed ): void {
			$_POST[ OrderLimitsPanel::NONCE . '_nonce' ] = $nonce ?? wp_create_nonce( OrderLimitsPanel::NONCE );
			$_POST[ $box ]                               = '1';
			OrderLimitsPanel::save( $failed->get_id() );
			unset( $_POST[ OrderLimitsPanel::NONCE . '_nonce' ], $_POST[ $box ] );
		};
		wp_set_current_user( $shopper );
		$save( OrderLimitsPanel::COD );
		$check( '' === $panel() && OrderLimits::codRefused( $phone ), 'FR-008 a customer neither sees nor clears it' );
		wp_set_current_user( $manager );
		$save( OrderLimitsPanel::COD, 'nope' );
		$check( str_contains( $panel(), 'name="' . OrderLimitsPanel::COD . '"' ) && OrderLimits::codRefused( $phone ), 'FR-008 a manager sees the box, and a wrong nonce clears nothing' );
		$save( OrderLimitsPanel::COD );
		$notes = implode( "\n", array_column( array_map( 'get_object_vars', wc_get_order_notes( array( 'order_id' => $failed->get_id() ) ) ), 'content' ) );
		$check( ! OrderLimits::codRefused( $phone ) && str_contains( $notes, "$tag-manager" ) && '' === $panel(), 'FR-008 the manager clears it, and the order note says who and when' );
		wp_set_current_user( 0 );
		$check( null === $ask( 'cod' ), 'FR-008 cash on delivery is served again' );

		// ---- FR-009: the customer's own cancellations -------------------------------------------------------------
		$cancel = static function () use ( $order ): string {
			$one = $order( 'pending' );
			$_GET['cancel_order'] = 'true';
			$_GET['order']        = $one->get_order_key();
			$_GET['order_id']     = (string) $one->get_id();
			$_GET['_wpnonce']     = wp_create_nonce( 'woocommerce-cancel_order' );
			\WC_Form_Handler::cancel_order();
			unset( $_GET['cancel_order'], $_GET['order'], $_GET['order_id'], $_GET['_wpnonce'] );
			wc_clear_notices();
			return wc_get_order( $one->get_id() )->get_status();
		};
		for ( $i = 0; $i < 5; $i++ ) {
			$order( 'pending' )->update_status( 'cancelled', 't189 staff, gateway or timer' );
		}
		$check( 0 === OrderLimits::cancellations( 'cancellations_phone', $phone ), 'FR-009 five cancellations by status change (staff, the gateway, the stock timer) count nothing' );
		// WooCommerce announces the customer's cancellation even when the order refused the change (TransitionGuard).
		$stays = $order( 'processing', PayTabsProvider::ID );
		do_action( 'woocommerce_cancelled_order', $stays->get_id() );
		$check( 0 === OrderLimits::cancellations( 'cancellations_phone', $phone ), 'FR-009 a cancellation that did not happen counts nothing' );
		$states = array( $cancel(), $cancel(), $cancel() );
		$check( array( 'cancelled' ) === array_unique( $states ) && 3 === OrderLimits::cancellations( 'cancellations_phone', $phone ) && null === $ask(), 'FR-009 K-1 three by the customer: the next order is served' );
		$cancel();
		$stopped = $ask();
		$by_card = $ask( PayTabsProvider::ID );
		$check( 429 === ( $stopped['status'] ?? 0 ) && ( $stopped['retry_after'] ?? 0 ) > 86000 && 429 === ( $by_card['status'] ?? 0 ), 'FR-009 K-1 the fourth stops new orders for 24 hours, by card too' );
		$check( 'We can’t take a new order from you at the moment. Please try again later, or contact us.' === ( $stopped['message'] ?? '' ), 'FR-009 the sentence names no day, as the window is a setting (' . ( $stopped['message'] ?? '' ) . ')' );
		$check( 429 === ( OrderLimits::refusal( '01000000001', $email, 0, 'paytabs', 0, true )['status'] ?? 0 ), 'FR-009 by the email too, with another phone' );
		OrderLimits::release();

		// ---- Privacy ---------------------------------------------------------------------------------------------
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$export    = OrderLimitsPrivacy::export( $email );
		$names     = implode( ',', array_column( $export['data'][0]['data'] ?? array(), 'name' ) );
		$check( isset( $exporters[ OrderLimitsPrivacy::KEY ] ) && OrderLimitsPrivacy::KEY === array_key_first( $erasers ), 'the exporter and the eraser are registered, the eraser before WooCommerce removes the phones' );
		$check( str_contains( $names, 'New orders stopped until (phone)' ) && str_contains( $names, '(email)' ) && str_contains( $names, 'Cash on delivery allowed again' ), "the export holds the count, the stop and the clearing ({$names})" );

		wp_set_current_user( $manager );
		$check( str_contains( $panel(), 'name="' . OrderLimitsPanel::CANCELLATIONS . '"' ), 'FR-009 the manager sees the stop on the order' );
		$save( OrderLimitsPanel::CANCELLATIONS );
		wp_set_current_user( 0 );
		$check( null === $ask(), 'FR-009 the manager clears it' );
		$cancel();
		$erased = OrderLimitsPrivacy::erase( $email );
		$check( $erased['items_removed'] && $erased['done'] && array() === OrderLimitsPrivacy::export( $email )['data'], 'the erasure removes every row' );

		// ---- FR-010: the hold stock setting -----------------------------------------------------------------------
		sign_in_keep_option( $s, 'woocommerce_hold_stock_minutes' );
		sign_in_keep_option( $s, SecurityCommand::HOLD_STOCK_SET );
		$s->on_finish( static function (): void {
			// The next release of unpaid orders is planned again from the value put back.
			$minutes = (string) get_option( 'woocommerce_hold_stock_minutes' );
			wc_format_option_hold_stock_minutes( $minutes, array(), $minutes );
		} );
		delete_option( SecurityCommand::HOLD_STOCK_SET );
		update_option( 'woocommerce_hold_stock_minutes', '60' );
		$set   = SecurityCommand::holdStock();
		$value = (string) get_option( 'woocommerce_hold_stock_minutes' );
		$check( 'set' === $set && '30' === $value && false !== as_next_scheduled_action( 'woocommerce_cancel_unpaid_orders' ), "FR-010 the release sets 30 minutes and WooCommerce plans the next release ({$value})" );
		update_option( 'woocommerce_hold_stock_minutes', '45' );
		$check( 'marked' === SecurityCommand::holdStock() && '45' === (string) get_option( 'woocommerce_hold_stock_minutes' ), 'FR-010 a value staff chose afterwards is kept' );
		delete_option( SecurityCommand::HOLD_STOCK_SET );
		$check( 'kept' === SecurityCommand::holdStock() && '45' === (string) get_option( 'woocommerce_hold_stock_minutes' ) && '' !== (string) get_option( SecurityCommand::HOLD_STOCK_SET, '' ), 'FR-010 a value staff chose before the first run is kept, and the command marks itself done' );
		delete_option( SecurityCommand::HOLD_STOCK_SET );
		delete_option( 'woocommerce_hold_stock_minutes' );
		$check( 'set' === SecurityCommand::holdStock() && '30' === (string) get_option( 'woocommerce_hold_stock_minutes' ), 'FR-010 an unset value becomes 30' );

		// ---- K-2: Arabic ------------------------------------------------------------------------------------------
		do_action( 'wpml_switch_language', 'ar' );
		switch_to_locale( 'ar' );
		$arabic = array(
			$neutral => OrderLimits::codMessage( OrderLimits::NO, true ),
			$contact => OrderLimits::codMessage( OrderLimits::NO, false ),
			$owner   => OrderLimits::codMessage( OrderLimits::OWN, true ),
			$alone   => OrderLimits::codMessage( OrderLimits::OWN, false ),
		);
		$mine  = $words( $own_phone, $own_email, $shopper );
		$guest = $words( $own_phone, $own_email, 0 );
		restore_previous_locale();
		do_action( 'wpml_switch_language', 'en' );
		$check( 4 === count( array_unique( $arabic ) ) && 4 === count( preg_grep( '/\p{Arabic}/u', $arabic ) ) && array() === preg_grep( '/[A-Za-z]/', $arabic ), 'K-2 the four sentences are in Arabic (' . implode( ' / ', $arabic ) . ')' );
		$check( str_contains( $mine[1], $arabic[ $owner ] ) && str_contains( $mine[2], $arabic[ $alone ] ) && str_contains( $guest[1], $arabic[ $neutral ] ) && str_contains( $guest[2], $arabic[ $contact ] ), 'K-2 the page prints them in Arabic: the owner\'s and the neutral one, with the card on and off' );
		$check( array( $neutral, $contact, $owner, $alone ) === array( OrderLimits::codMessage( OrderLimits::NO, true ), OrderLimits::codMessage( OrderLimits::NO, false ), OrderLimits::codMessage( OrderLimits::OWN, true ), OrderLimits::codMessage( OrderLimits::OWN, false ) ), 'K-2 and in English' );

		return $ok;
	}
);
