<?php
/**
 * t189, NFR-05 (spec 070 slice 5, FR-007 to FR-010, K-1, K-2): the limits on orders.
 *
 * In the WordPress process, on the runtime's own order storage, with a fresh phone and email each run. Three open orders
 * (the third placed through the Store API checkout itself) refuse the fourth at the Store API and at the classic form,
 * before stock moves; an unpaid card order counts nothing; a second connection holding the phone's lock refuses
 * (FR-007). Two failed deliveries take cash on delivery off the Payment step and refuse it at Place order, with the
 * sentence, until staff clear it on the order screen (FR-008). The customer's own cancellations through WooCommerce's
 * own handler stop new orders after the third, staff cancellations count nothing, and staff clear it (FR-009). A
 * cancelled cash on delivery order gives its stock back once, and the hold stock setting is set once (FR-010). The
 * privacy export and erasure cover what is kept.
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
use MizzeySite\Orders\StatusModel;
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
		foreach ( array( 'icons', 'components', 'header', 'footer', 'cart-page', 'account', 'checkout-page' ) as $part ) {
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
		$was   = get_current_user_id();
		wp_set_current_user( 0 );
		$public = '__return_false';
		add_filter( 'mizzey_order_limits_exempt', $public, 99 );

		// Our own stock source, so nothing real moves.
		$source = new T189Source();
		$bind   = static fn () => $source;
		add_filter( StockGateway::SOURCE_FILTER, $bind, PHP_INT_MAX );
		$no_http = static fn ( $pre ) => new \WP_Error( 'http_request_failed', 't189 sends nothing' );
		add_filter( 'pre_http_request', $no_http, PHP_INT_MAX );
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
		$cod     = WC()->payment_gateways()->payment_gateways()[ CheckoutPayment::COD ];
		$enabled = $cod->enabled;
		$cod->enabled = 'yes';
		$methods      = $cod->enable_for_methods;
		$cod->enable_for_methods = array();
		$s->on_finish(
			static function () use ( $s, $egypt, $flat, $public, $bind, $no_http, $cod, $enabled, $methods, $who, $phone, $email, $was, $wpdb ): void {
				OrderLimits::release();
				OrderLimits::clearCancellations( $who );
				OrderLimits::forgetCod( $phone );
				foreach ( array_merge( OrderLimits::OPEN_LIMITS, OrderLimits::CANCEL_LIMITS, array( 'cod' => OrderLimits::COD_LIMIT ) ) as $name ) {
					$limit = LimitSettings::get( $name );
					foreach ( array( $phone, $email ) as $identity ) {
						$value = Limiter::identity( $limit, $identity );
						if ( '' !== $value ) {
							$wpdb->delete( RefusalLog::table(), array( 'limit_name' => $name, 'key_hash' => Limiter::counter( $limit, $value ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						}
					}
				}
				foreach ( wc_get_orders( array( 'billing_phone' => $phone, 'limit' => -1, 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'checkout-draft' ) ), 'return' => 'ids' ) ) as $id ) {
					$s->track_order( (int) $id );
				}
				$egypt->delete();
				delete_option( "woocommerce_flat_rate_{$flat}_settings" );
				\WC_Cache_Helper::get_transient_version( 'shipping', true );
				remove_filter( 'mizzey_order_limits_exempt', $public, 99 );
				remove_filter( StockGateway::SOURCE_FILTER, $bind, PHP_INT_MAX );
				remove_filter( 'pre_http_request', $no_http, PHP_INT_MAX );
				remove_filter( 'pre_wp_mail', '__return_true' );
				$cod->enabled = $enabled;
				$cod->enable_for_methods = $methods;
				WC()->cart->empty_cart( false );
				WC()->session->set( CheckoutPayment::CHOSEN, null );
				WC()->session->set( CheckoutPayment::PLACED, null );
				WC()->session->set( 'store_api_draft_order', null );
				WindowCounter::forget( CheckoutAddress::key() );
				wp_set_current_user( $was );
				unset( $_POST[ OrderLimitsPanel::NONCE . '_nonce' ], $_POST[ OrderLimitsPanel::COD ], $_POST[ OrderLimitsPanel::CANCELLATIONS ] );
				unset( $_GET['cancel_order'], $_GET['order'], $_GET['order_id'], $_GET['_wpnonce'] );
			}
		);

		$order = static function ( string $status ) use ( $s, $product, $phone, $email ): \WC_Order {
			$made = wc_create_order();
			$made->add_product( $product, 1 );
			$made->set_billing_phone( $phone );
			$made->set_billing_email( $email );
			$made->set_payment_method( 'cod' );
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
		};
		$refresh = static function (): void {
			WC()->session->set( 'shipping_for_package_0', null );
			WC()->cart->calculate_shipping();
			WC()->cart->calculate_totals();
		};
		$steps = static function () use ( $unlimit, $refresh, $address, $product ): bool {
			$unlimit();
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
		$pay = static function () use ( $unlimit ): array {
			$unlimit();
			return CheckoutPayment::submit( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => CheckoutPayment::COD ) );
		};
		$place = static function () use ( $unlimit ): array {
			$unlimit();
			$read    = rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) )->get_data();
			$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
			$request->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
			$request->set_header( 'X-Mizzey-Checkout', '1' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array(
				'billing_address'  => $read['billing_address'] ?? array(),
				'shipping_address' => $read['shipping_address'] ?? array(),
				'payment_method'   => CheckoutPayment::COD,
				'payment_data'     => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ) ),
			) ) );
			$answer = rest_do_request( $request );
			$body   = (array) $answer->get_data();
			// What the end of the request does.
			OrderLimits::release();
			return array( $answer->get_status(), (string) ( $body['message'] ?? '' ), (string) ( $body['mizzey_checkout']['state'] ?? '' ), (int) ( $body['order_id'] ?? 0 ) );
		};
		$ask = static function ( string $method = 'paytabs' ) use ( $phone, $email ): ?array {
			$answer = OrderLimits::refusal( $phone, $email, 0, $method, 0, true );
			OrderLimits::release();
			return $answer;
		};

		// ---- FR-007: three open orders ---------------------------------------------------------------------------
		$order( 'processing' );
		$last = $order( StatusModel::SHIPPED );
		$order( 'pending' );
		$order( 'failed' );
		$check( null === $ask(), 'FR-007 K-1 two open orders, one unpaid and one failed: the next is served' );
		$ready = $steps() && 200 === $pay()['status'];
		$check( $ready, 'the Address, Shipping and Payment steps complete' );
		$before = $source->level;
		list( $status, $said, , $placed ) = $place();
		$check( $status < 300 && $placed > 0 && $source->level === $before - 1, "FR-007 the third order is placed through the Store API and takes its stock ({$status} {$said})" );
		$check( $steps() && 200 === $pay()['status'], 'the steps complete again' );
		$before = $source->level;
		list( $status, $said, $frame ) = $place();
		$check( 400 === $status && 'limited' === $frame && str_starts_with( $said, 'You already have orders on the way.' ), "FR-007 K-1 the fourth is refused with the limited notice ({$status} {$frame}: {$said})" );
		$check( $before === $source->level, 'FR-007 the refusal takes no stock' );
		$errors = new \WP_Error();
		CheckoutPayment::classic( array( 'payment_method' => 'cod', 'terms' => 1, 'billing_phone' => '+2' . $phone, 'billing_email' => 'other-' . $email ), $errors );
		OrderLimits::release();
		$check( in_array( OrderLimits::LIMITED, $errors->get_error_codes(), true ), 'FR-007 the classic form is refused too, the phone typed with +20 and another email (' . implode( ',', $errors->get_error_codes() ) . ')' );
		$limit = LimitSettings::get( 'open_orders_phone' );
		$key   = Limiter::counter( $limit, Limiter::identity( $limit, $phone ) );
		$kept  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . RefusalLog::table() . ' WHERE limit_name = %s AND key_hash = %s', 'open_orders_phone', $key ) ); // phpcs:ignore WordPress.DB
		$check( $kept > 0 && ! str_contains( $key, substr( $phone, 1 ) ), 'the refusal is in the record under a hashed key' );
		$existing = static function ( string $method ) use ( $phone, $email ): ?array {
			$answer = ( new \ReflectionMethod( CheckoutPayment::class, 'orderLimits' ) )->invoke( null, $phone, $email, 0, $method, 0, true );
			OrderLimits::release();
			return $answer;
		};
		$check( null === $existing( 'paytabs' ) && 400 === ( $existing( 'cod' )['status'] ?? 0 ), 'FR-007 trying the card again on an order already made is never counted; changing it to cash is' );
		remove_filter( 'mizzey_order_limits_exempt', $public, 99 );
		$check( null === $ask(), 'K-3 the command line is not limited' );
		add_filter( 'mizzey_order_limits_exempt', $public, 99 );
		$check( null !== $ask(), 'the same question is refused for a shopper' );
		wc_get_order( $last->get_id() )->update_status( StatusModel::COD_COLLECTED, 't189' );
		$check( null === $ask(), 'FR-007 one delivered: the next is served' );
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$held  = (string) $other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', Limiter::lock( $key ) ) );
		$busy  = $ask();
		$other->query( $other->prepare( 'SELECT RELEASE_LOCK(%s)', Limiter::lock( $key ) ) );
		$check( '1' === $held && 429 === ( $busy['status'] ?? 0 ), 'FR-007 while another checkout holds this phone, a second one is refused, never counted beside it' );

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
		$check( 400 === ( $ask( 'cod' )['status'] ?? 0 ) && null === $ask(), 'FR-008 K-1 two failed deliveries, one refunded since: cash is refused, the card is not' );
		$check( $steps(), 'the Address and Shipping steps complete for the refused phone' );
		$usable = array_column( CheckoutPayment::methods(), 'usable', 'id' );
		$check( false === ( $usable[ CheckoutPayment::COD ] ?? null ), 'FR-008 the Payment step shows cash on delivery as not available once the phone is known' );
		$refused = $pay();
		$check( 400 === $refused['status'] && str_starts_with( (string) $refused['body']['message'], 'Cash on delivery is not available for this order.' ), 'FR-008 choosing it is refused with the sentence (' . $refused['body']['message'] . ')' );
		$before = $source->level;
		list( $status, $said, $frame ) = $place();
		$check( 400 === $status && 'payment' === $frame && str_starts_with( $said, 'Cash on delivery is not available for this order.' ) && $before === $source->level, "FR-008 Place order refuses it again on the server ({$status} {$frame}: {$said})" );

		$manager = (int) wp_insert_user( array( 'user_login' => "$tag-manager", 'user_email' => "$tag-manager@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'shop_manager' ) );
		$shopper = (int) wp_insert_user( array( 'user_login' => "$tag-shopper", 'user_email' => "$tag-shopper@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$s->track_user( $manager );
		$s->track_user( $shopper );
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
		$states = array( $cancel(), $cancel(), $cancel() );
		$check( array( 'cancelled' ) === array_unique( $states ) && 3 === OrderLimits::cancellations( 'cancellations_phone', $phone ) && null === $ask(), 'FR-009 K-1 three by the customer: the next order is served' );
		$cancel();
		$stopped = $ask();
		$check( 429 === ( $stopped['status'] ?? 0 ) && ( $stopped['retry_after'] ?? 0 ) > 86000, 'FR-009 K-1 the fourth stops new orders for 24 hours' );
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
		$check( $set && '30' === $value && false !== as_next_scheduled_action( 'woocommerce_cancel_unpaid_orders' ), "FR-010 the release sets 30 minutes and WooCommerce plans the next release ({$value})" );
		update_option( 'woocommerce_hold_stock_minutes', '45' );
		$check( ! SecurityCommand::holdStock() && '45' === (string) get_option( 'woocommerce_hold_stock_minutes' ), 'FR-010 a value staff chose afterwards is kept' );

		// ---- K-2: Arabic ------------------------------------------------------------------------------------------
		do_action( 'wpml_switch_language', 'ar' );
		switch_to_locale( 'ar' );
		$arabic = OrderLimits::codMessage( true );
		restore_previous_locale();
		do_action( 'wpml_switch_language', 'en' );
		$check( 1 === preg_match( '/\p{Arabic}/u', $arabic ), "K-2 the sentence is in Arabic ({$arabic})" );

		return $ok;
	}
);
