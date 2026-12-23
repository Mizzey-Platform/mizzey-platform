<?php
/** Spec 074 slice 3: Payment, Review, Place order and recovery. Run through run.py --only t165 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\CheckoutShipping;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Checkout\OrderStock;
use MizzeySite\Checkout\ReviewMark;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\OrderLimits;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_storefront.php';

run(
	new Scenario( 't165-checkout-payment', '074 slice 3: the Payment and Review steps, Place order and its recovery frames' ),
	static function ( Scenario $s ): bool {
		global $sitepress;
		do_action( 'wpml_switch_language', 'en' );
		wc_load_cart();
		$ok = true;
		$check = static function ( bool $pass, string $line ) use ( $s, &$ok ): void {
			$s->note( ( $pass ? 'ok   ' : 'FAIL ' ) . $line );
			$ok = $ok && $pass;
		};
		foreach ( array( 'icons', 'components', 'header', 'footer', 'compact-footer', 'cart-page', 'account', 'checkout-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes', 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_calc_taxes' => 'no' ) );
		$tag = 't165-' . wp_rand( 100000, 999999 );
		$product = $s->simple_product( "$tag Serum", '300', null );
		$sitepress->make_duplicate( $product->get_id(), 'ar' );
		$s->track_post( (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' ) );

		// A run stopped before its finish leaves its zone first and the others 1000 back: put that right before this one.
		foreach ( \WC_Shipping_Zones::get_zones() as $left ) {
			$zone = new \WC_Shipping_Zone( (int) $left['id'] );
			if ( preg_match( '/^t165-\d+ Egypt$/', $zone->get_zone_name() ) ) {
				foreach ( $zone->get_shipping_methods() as $method ) {
					delete_option( "woocommerce_flat_rate_{$method->get_instance_id()}_settings" );
				}
				$zone->delete();
			} elseif ( $zone->get_zone_order() >= 1000 ) {
				$zone->set_zone_order( $zone->get_zone_order() - 1000 );
				$zone->save();
			}
		}

		// Egypt, one method: Standard 60. Other zones move after it for the scenario.
		$egypt = new \WC_Shipping_Zone();
		$egypt->set_zone_name( "$tag Egypt" );
		$egypt->set_zone_order( 0 );
		$egypt->add_location( 'EG', 'country' );
		$egypt->save();
		$standard = $egypt->add_shipping_method( 'flat_rate' );
		$option = "woocommerce_flat_rate_{$standard}_settings";
		update_option( $option, array( 'enabled' => 'yes', 'title' => 'Standard delivery', 'cost' => '60', 'tax_status' => 'none' ) );
		foreach ( \WC_Shipping_Zones::get_zones() as $existing ) {
			if ( (int) $existing['id'] !== $egypt->get_id() ) {
				$moved = new \WC_Shipping_Zone( (int) $existing['id'] );
				$order = $moved->get_zone_order();
				$moved->set_zone_order( $order + 1000 );
				$moved->save();
				$s->on_finish( static function () use ( $moved, $order ) { $moved->set_zone_order( $order ); $moved->save(); } );
			}
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );

		// PayTabs as the test keys would make it, every request answered here: no sandbox call leaves this process.
		$key = 'T165SK' . wp_generate_password( 30, false );
		$profile = (string) wp_rand( 100000000, 999999999 ) . '165';
		$endpoint = 'https://payments.example.invalid';
		$provider = PayTabsProvider::with( $profile, $key, $endpoint );
		$configured = true;
		$providers = static function () use ( &$configured, $provider ): array {
			return $configured ? array( $provider ) : array();
		};
		$sales = array();
		$failure = '';
		$answers = array();
		$stub = static function ( $pre, $args, $url ) use ( $endpoint, &$sales, &$failure, &$answers ) {
			if ( ! str_starts_with( (string) $url, $endpoint . '/' ) ) {
				return $pre;
			}
			$body = json_decode( (string) $args['body'], true );
			if ( 'network' === $failure ) {
				return new \WP_Error( 'http_request_failed', 'cURL error 7: refused' );
			}
			// The store's own query about a sale: the result the test set for it, as PayTabs would answer.
			if ( str_ends_with( (string) $url, '/payment/query' ) ) {
				$ref = (string) ( $body['tran_ref'] ?? '' );
				$sale = (array) ( $sales[ $ref ] ?? array() );
				$answer = array(
					'tran_ref' => $ref, 'cart_id' => $sale['cart_id'] ?? '', 'cart_amount' => $sale['cart_amount'] ?? '', 'cart_currency' => $sale['cart_currency'] ?? '',
					'tran_type' => 'Sale', 'payment_result' => array( 'response_status' => $answers[ $ref ] ?? 'P', 'transaction_time' => gmdate( 'c' ) ),
				);
				return array( 'body' => wp_json_encode( $answer ), 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array() );
			}
			$ref = 'T165' . wp_generate_password( 18, false );
			$sales[ $ref ] = $body;
			return array( 'body' => wp_json_encode( array( 'tran_ref' => $ref, 'redirect_url' => $endpoint . '/pay/' . $ref ) ), 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array() );
		};
		add_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
		add_filter( 'pre_http_request', $stub, PHP_INT_MAX, 3 );
		add_filter( 'pre_wp_mail', '__return_true' );
		$gateways = WC()->payment_gateways()->payment_gateways();
		$card = $gateways[ PayTabsProvider::ID ] ?? null;
		$cod = $gateways[ CheckoutPayment::COD ] ?? null;
		$was = array( $card ? $card->enabled : null, $cod ? $cod->enabled : null );
		$s->on_finish( static function () use ( $egypt, $option, $providers, $stub, $card, $cod, $was ) {
			$egypt->delete();
			delete_option( $option );
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
			remove_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $stub, PHP_INT_MAX );
			remove_filter( 'pre_wp_mail', '__return_true' );
			if ( $card ) {
				$card->enabled = $was[0];
			}
			if ( $cod ) {
				$cod->enabled = $was[1];
			}
			WC()->cart->empty_cart( false );
			WC()->session->set( CheckoutPayment::CHOSEN, null );
			WC()->session->set( 'store_api_draft_order', null );
			WindowCounter::forget( CheckoutAddress::key() );
		} );
		if ( ! $card || ! $cod ) {
			$check( false, 'the card and the cash on delivery gateways are registered' );
			return false;
		}

		$cart = WC()->cart;
		$cart->empty_cart( false );
		$cart->add_to_cart( $product->get_id(), 1 );
		$refresh = static function () use ( $cart ): void {
			WC()->session->set( 'shipping_for_package_0', null );
			$cart->calculate_shipping();
			$cart->calculate_totals();
		};
		// Each shopper has their own phone, as each has their own email: more than three open cash orders on one phone are
		// refused (specs/070 FR-007). The form's phone has no leading 0; the Store API's has it.
		$phone_of = static fn ( string $email ): string => '10' . sprintf( '%08d', abs( crc32( $email ) ) % 100000000 );
		$address = array(
			'full_name' => 'Mona Adel', 'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'place' => 'apartment', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3',
			'apartment' => '8', 'landmark' => '', 'phone' => $phone_of( "$tag@example.invalid" ), 'email' => "$tag@example.invalid",
		);
		$placed = CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		$rate = CheckoutShipping::options()['methods'][0]['id'] ?? '';
		$chose = CheckoutShipping::submit( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) );
		$refresh();
		$check( 200 === $placed['status'] && 200 === $chose['status'] && CheckoutShipping::ready(), 'the Address and Shipping steps complete first' );

		// Payment methods from settings: card only, then card and cash on delivery; one that cannot take a payment dimmed.
		$card->enabled = 'yes';
		$cod->enabled = 'no';
		$ids = array_column( CheckoutPayment::methods(), 'id' );
		$panel = \MizzeySite\Theme\Checkout\payment( true );
		$check( array( PayTabsProvider::ID ) === $ids && 1 === substr_count( $panel, 'type="radio"' ) && ! str_contains( $panel, 'Cash on delivery' ), 'card only: the step offers the card alone' );
		$cod->enabled = 'yes';
		$methods = CheckoutPayment::methods();
		$check( array( PayTabsProvider::ID, CheckoutPayment::COD ) === array_column( $methods, 'id' ) && $methods[0]['chosen'], 'with cash on delivery: card then cash on delivery, the card chosen first' );
		$panel = \MizzeySite\Theme\Checkout\payment( true );
		$check( str_contains( $panel, 'role="radiogroup"' ) && str_contains( $panel, 'Continue to review' ) && str_contains( $panel, 'You enter the card on the secure payment page' ), 'ck-payment-method: radio cards and Continue to review' );
		$configured = false;
		$panel = \MizzeySite\Theme\Checkout\payment( true );
		$check( ! CheckoutPayment::usable( PayTabsProvider::ID ) && str_contains( $panel, 'is-unavailable' ) && str_contains( $panel, 'Not available at the moment.' ), 'a card gateway with no keys is dimmed and cannot be chosen' );
		$cod->enabled = 'no';
		$panel = \MizzeySite\Theme\Checkout\payment( true );
		$none = CheckoutPayment::submit( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => PayTabsProvider::ID ) );
		$check( str_contains( $panel, 'Payment isn’t available at the moment.' ) && 400 === $none['status'] && ! CheckoutPayment::ready(), 'no method can take a payment: the notice, and Continue to review is refused' );
		$configured = true;
		$cod->enabled = 'yes';

		// Continue to review: nonce, method, then the Review step.
		$nonce = wp_create_nonce( CheckoutPayment::NONCE );
		$forged = CheckoutPayment::submit( array( '_mizzey_payment' => 'nope', 'method' => PayTabsProvider::ID ) );
		$empty = CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => 'bacs' ) );
		$check( 403 === $forged['status'] && 400 === $empty['status'] && 'Choose a payment method.' === ( $empty['body']['message'] ?? '' ), 'a wrong nonce and a method not offered are refused' );
		$review = CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => PayTabsProvider::ID ) );
		$check( 200 === $review['status'] && str_contains( (string) $review['body']['url'], 'step=review' ) && CheckoutPayment::ready(), 'Continue to review keeps the method and moves to Review' );
		$step = \MizzeySite\Theme\Checkout\review( true );
		$check( str_contains( $step, 'name="terms"' ) && str_contains( $step, 'I agree to the terms and conditions and the privacy policy.' ) && str_contains( \MizzeySite\Theme\Checkout\place( true ), 'data-checkout-place' ), 'ck-review-place-order: the terms box and Place order' );
		// The terms popup at checkout (the owner's ruling of 20 December 2026): both links open the sign-up popup, which
		// the page carries once; a signed-in shopper whose consent is recorded for the current versions ticks the box
		// directly; a change to either page asks for the popup again.
		$check( 2 === substr_count( $step, 'data-mizzey-policies' ) && 1 === substr_count( \MizzeySite\Theme\Checkout\policies(), 'id="mizzey-policies"' ) && ! str_contains( $step, 'data-checkout-terms-recorded' ), 'C1-Terms-Popup at checkout: the two links open the popup the page carries, and a guest is never treated as recorded' );
		$terms_page = (int) wc_terms_and_conditions_page_id();
		$privacy_page = (int) wc_privacy_policy_page_id();
		$reader = wp_insert_user( array( 'user_login' => "$tag-reader", 'user_email' => "$tag-reader@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$s->track_user( (int) $reader );
		$versions = RegistrationForm::consent();
		$no_meta = RegistrationForm::recorded( (int) $reader );
		update_user_meta( (int) $reader, RegistrationForm::CONSENT_META, $versions );
		$recorded = RegistrationForm::recorded( (int) $reader );
		global $wpdb;
		$was_modified = (string) get_post_field( 'post_modified_gmt', $terms_page );
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => gmdate( 'Y-m-d H:i:s', strtotime( $was_modified . ' UTC' ) + 60 ) ), array( 'ID' => $terms_page ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $terms_page );
		$after_change = RegistrationForm::recorded( (int) $reader );
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $was_modified ), array( 'ID' => $terms_page ) ); // phpcs:ignore WordPress.DB
		clean_post_cache( $terms_page );
		$check( $terms_page > 0 && $privacy_page > 0 && '' !== $versions['terms'] && '' !== $versions['privacy'] && ! $no_meta && $recorded && ! $after_change && RegistrationForm::recorded( (int) $reader ), 'the recorded consent: none recorded asks for the popup, the current versions skip it, a changed terms page asks again (' . wp_json_encode( array( $no_meta, $recorded, $after_change ) ) . ')' );
		// WPML (the owner's ruling of 20 December 2026): the versions name the default language's pages, so consent given
		// in one language counts in the other. Each page gets an Arabic translation for the check when it has none.
		if ( has_filter( 'wpml_object_id' ) ) {
			do_action( 'wpml_switch_language', 'en' );
			$default = (string) apply_filters( 'wpml_default_language', null );
			$arabic = array();
			foreach ( array( $terms_page, $privacy_page ) as $page_id ) {
				$base = (int) apply_filters( 'wpml_object_id', $page_id, 'page', true, $default );
				$ar_id = (int) apply_filters( 'wpml_object_id', $base, 'page', false, 'ar' );
				if ( $ar_id <= 0 || $ar_id === $base ) {
					$trid = apply_filters( 'wpml_element_trid', null, $base, 'post_page' );
					$ar_id = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "$tag Arabic policy" ) );
					$s->track_post( $ar_id );
					do_action( 'wpml_set_element_language_details', array( 'element_id' => $ar_id, 'element_type' => 'post_page', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => $default ) );
				}
				$arabic[] = $ar_id;
			}
			do_action( 'wpml_switch_language', 'ar' );
			$in_arabic = RegistrationForm::consent();
			$counts_in_arabic = RegistrationForm::recorded( (int) $reader );
			do_action( 'wpml_switch_language', 'en' );
			$check( $versions['terms'] === $in_arabic['terms'] && $versions['privacy'] === $in_arabic['privacy'] && $counts_in_arabic && ! in_array( (int) strtok( $in_arabic['terms'], '@' ), $arabic, true ), 'WPML: the consent versions name the default language\'s pages, so consent given in English counts in Arabic (' . wp_json_encode( array( $versions, $in_arabic, $arabic ) ) . ')' );
		}
		// The order note (the owner's ruling of 14 December 2026): on Review, in the Place order form, before the terms box, closed.
		$form_at = strpos( $step, 'id="mizzey-checkout-place-form"' );
		$note_at = strpos( $step, 'name="note"' );
		$check( false !== $form_at && false !== $note_at && $form_at < $note_at && $note_at < strpos( $step, 'name="terms"' ) && str_contains( $step, 'for="mizzey-checkout-note"' ) && str_contains( $step, 'Order notes' ) && str_contains( $step, '(optional)' ), 'ck-review-place-order: the drawn note, "Order notes (optional)" and its field, in the Place order form before the terms box' );
		$check( ! str_contains( $step . \MizzeySite\Theme\Checkout\shipping( true ), 'Add a note to your order' ), 'WooCommerce\'s own note never shows on the steps' );

		// The Shipping done line, as the board draws it: name, the time staff gave, the cost.
		$line_free = \MizzeySite\Theme\Checkout\method_line( array( 'name' => 'Standard', 'cost' => 0.0, 'days' => '2 to 4 days' ) );
		$line_paid = \MizzeySite\Theme\Checkout\method_line( array( 'name' => 'Standard delivery', 'cost' => 60.0, 'days' => '' ) );
		$check( 'Standard, estimated 2 to 4 days, free' === $line_free && str_starts_with( $line_paid, 'Standard delivery, ' ) && str_contains( $line_paid, '60' ) && str_contains( \MizzeySite\Theme\Checkout\shipping( true ), 'data-checkout-line="' ), 'the Shipping done line follows the board: "' . $line_free . '" and "' . $line_paid . '"' );

		// The scenario places far more orders in one session than a shopper could; each case starts with the
		// checkout limit counters cleared (the limits themselves are t161's and t164's to prove).
		// The requests over HTTP and the browser come from this machine: their address counter is cleared before them too,
		// so a run started within ten minutes of the last one starts as the first did.
		$unlimit = static function ( bool $loopback = false ): void {
			WindowCounter::forget( CheckoutAddress::key() );
			WindowCounter::forget( CheckoutAddress::key( true ) );
			// The card's own visitor limit on payment pages (10 in its window) counts this process's address too.
			WindowCounter::forget( \MizzeySite\Payments\PayTabs\PayTabsCheckout::visitorCounter( 'page' ) );
			if ( $loopback ) {
				$address = $_SERVER['REMOTE_ADDR'] ?? null;
				foreach ( array( '127.0.0.1', '::1' ) as $local ) {
					$_SERVER['REMOTE_ADDR'] = $local;
					WindowCounter::forget( CheckoutAddress::key( true ) );
				}
				if ( null === $address ) {
					unset( $_SERVER['REMOTE_ADDR'] );
				} else {
					$_SERVER['REMOTE_ADDR'] = $address;
				}
			}
		};
		// Place order through the Store API, as the page sends it.
		$place = static function ( array $change = array(), string $method = '', bool $page = true ) use ( $unlimit ) {
			$unlimit();
			$read = rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) )->get_data();
			$body = array(
				'billing_address'  => $read['billing_address'] ?? array(),
				'shipping_address' => $read['shipping_address'] ?? array(),
				'payment_method'   => '' !== $method ? $method : PayTabsProvider::ID,
				'payment_data'     => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ), array( 'key' => ReviewMark::KEY, 'value' => ReviewMark::of( WC()->cart ) ) ),
			);
			$body = array_replace_recursive( $body, $change );
			$r = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
			$r->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
			if ( $page ) {
				$r->set_header( 'X-Mizzey-Checkout', '1' );
			}
			$r->set_header( 'Content-Type', 'application/json' );
			$r->set_body( (string) wp_json_encode( $body ) );
			$answer = rest_do_request( $r );
			return array( $answer->get_status(), (array) $answer->get_data() );
		};
		// What a refusal was: its code, and the parameters WooCommerce named when it refused the request itself.
		$why = static function ( array $body ): string {
			$params = (array) ( $body['data']['params'] ?? array() );
			return (string) ( $body['code'] ?? '' ) . ( array() !== $params ? ' ' . (string) wp_json_encode( $params ) : '' );
		};
		[ $status, $body ] = $place( array( 'payment_data' => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'no' ) ) ) );
		$check( 400 === $status && 'terms' === ( $body['mizzey_checkout']['state'] ?? '' ), 'terms not ticked: refused on the server too (' . $why( $body ) . ')' );
		[ $status, $body ] = $place( array( 'shipping_address' => array( 'address_1' => '' ), 'billing_address' => array( 'address_1' => '' ) ) );
		// WooCommerce's own address check may refuse first (rest_invalid_param naming the address); either refusal sends
		// the shopper back to the Address step.
		$address_codes = array( 'mizzey_checkout_address', 'rest_invalid_param' );
		$check( 400 === $status && in_array( $body['code'] ?? '', $address_codes, true ) && 'address' === ( $body['mizzey_checkout']['state'] ?? '' ), 'Place order checks the address again on the server: an address emptied after the step is refused (' . $why( $body ) . ')' );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		[ $status, $body ] = $place( array(), 'bacs' );
		$check( 400 === $status && 'payment' === ( $body['mizzey_checkout']['state'] ?? '' ), 'a method the Payment step does not offer is refused (' . $why( $body ) . ')' );
		// S4: Place order sends only the method Review shows; one that differs from the step's choice is refused.
		[ $status, $body ] = $place( array(), CheckoutPayment::COD );
		$check( 400 === $status && 'payment' === ( $body['mizzey_checkout']['state'] ?? '' ) && ! isset( $body['order_id'] ), 'S4 a method other than the one chosen on the Payment step is refused at Place order (' . $status . ' ' . $why( $body ) . ')' );
		$check( null === CheckoutPayment::placedUrl(), 'S12 nothing placed yet in this session: no order to go to after a lost answer' );
		// S4 in the browser: the Place order request carries the method Review shows, whatever the hidden Payment form holds.

		// Every placement on this site is checked, not only the page's own: no X-Mizzey-Checkout header, a bad address.
		$bad = array( 'shipping_address' => array( 'city' => 'Nowhere Town' ), 'billing_address' => array( 'city' => 'Nowhere Town' ) );
		[ $status, $body ] = $place( $bad, '', false );
		$check( 400 === $status && in_array( $body['code'] ?? '', $address_codes, true ) && ! isset( $body['mizzey_checkout'] ), 'a Store API checkout without the page header is checked too: a bad address is refused (' . $status . ' ' . $why( $body ) . ')' );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		[ $status, $body ] = $place( array( 'payment_data' => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'no' ) ) ), '', false );
		$check( 400 === $status && 'mizzey_checkout_terms' === ( $body['code'] ?? '' ), 'without the page header the terms are required too (' . ( $body['code'] ?? '' ) . ')' );
		[ $status, $body ] = $place( array(), 'bacs', false );
		// A gateway that is not enabled at all WooCommerce refuses itself, before the guard; an enabled one the step does not offer, the guard.
		$check( 400 === $status && in_array( $body['code'] ?? '', array( 'mizzey_checkout_payment', 'woocommerce_rest_checkout_payment_method_disabled' ), true ), 'without the page header a method the Payment step does not offer is refused (' . $why( $body ) . ')' );

		// WooCommerce's classic checkout runs the same checks.
		$errors = new \WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'payment_method' => PayTabsProvider::ID, 'terms' => 1 ), $errors );
		$check( ! $errors->has_errors(), 'the classic checkout: every step holds, no error added' );
		$errors = new \WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'payment_method' => PayTabsProvider::ID, 'terms' => 0 ), $errors );
		$check( in_array( 'mizzey_checkout_terms', $errors->get_error_codes(), true ), 'the classic checkout: terms not ticked is refused' );
		WC()->customer->set_shipping_city( 'Nowhere Town' );
		WC()->customer->set_billing_city( 'Nowhere Town' );
		$errors = new \WP_Error();
		do_action( 'woocommerce_after_checkout_validation', array( 'payment_method' => PayTabsProvider::ID, 'terms' => 1 ), $errors );
		$check( in_array( 'mizzey_checkout_address', $errors->get_error_codes(), true ), 'the classic checkout: a bad address is refused' );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		$check( CheckoutShipping::ready(), 'the address put back for the placements that follow' );

		// S11: a changed address clears the chosen delivery and payment, so Review cannot open before both are confirmed again.
		$check( CheckoutPayment::ready(), 'S11 before: delivery and payment chosen, Review may open' );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + array( 'floor' => '5' ) + $address );
		$refresh();
		$check( 'shipping' === CheckoutAddress::step() && ! CheckoutShipping::ready() && ! CheckoutPayment::ready() && '' === (string) WC()->session->get( CheckoutPayment::CHOSEN ), 'S11 after the address changed: the delivery and the payment must be confirmed again (Review and Payment closed)' );
		[ $status, $body ] = $place();
		$check( 400 === $status && 'shipping' === ( $body['mizzey_checkout']['state'] ?? '' ), 'S11 Place order after the address changed is refused until the delivery is confirmed again (' . $why( $body ) . ')' );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		$chose = CheckoutShipping::submit( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) );
		$refresh();
		$check( 200 === $chose['status'] && CheckoutShipping::ready() && ! CheckoutPayment::ready(), 'S11 the delivery confirmed again opens Payment, not yet Review' );
		CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => PayTabsProvider::ID ) );
		CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$refresh();
		$check( CheckoutPayment::ready(), 'S11 the same address sent again keeps the delivery and payment chosen' );

		// The card: one order, the amount the server works out, the handoff frame.
		$sales = array();
		[ $status, $body ] = $place( array( 'customer_note' => str_repeat( 'ن', CheckoutShipping::NOTE_MAX + 1 ) ) );
		$check( 400 === $status && 'note' === ( $body['mizzey_checkout']['state'] ?? '' ) && 0 === (int) ( $body['order_id'] ?? 0 ), '070 FR-011 a note over ' . CheckoutShipping::NOTE_MAX . ' characters is refused on Review, where the note is, no order made (' . $why( $body ) . ')' );
		$check( str_repeat( 'ن', CheckoutShipping::NOTE_MAX + 1 ) === CheckoutShipping::typed(), '070 FR-011 the refused note keeps its text' );
		$sales = array();
		[ $status, $body ] = $place( array( 'customer_note' => '<b>Ring twice</b> ' . str_repeat( 'a', CheckoutShipping::NOTE_MAX - 11 ) ) );
		$first = (int) ( $body['order_id'] ?? 0 );
		if ( $first > 0 ) {
			$s->track_order( $first );
		}
		$made = wc_get_order( $first );
		$sale = (array) ( array_values( $sales )[0] ?? array() );
		$check( 200 === $status && 'handoff' === ( $body['mizzey_checkout']['state'] ?? '' ) && str_starts_with( (string) ( $body['mizzey_checkout']['url'] ?? '' ), $endpoint . '/pay/' ), 'ck-payment-handoff: the card order hands off to the secure payment page (' . $status . ' ' . ( $body['code'] ?? '' ) . ')' );
		$check( $made && 360.0 === (float) ( $sale['cart_amount'] ?? 0 ) && 360.0 === (float) $made->get_total(), 'the amount sent to the payment page is the server total, 360 (300 and 60 delivery): ' . wp_json_encode( $sale['cart_amount'] ?? null ) );
		$check( $made && str_starts_with( $made->get_customer_note(), 'Ring twice' ) && CheckoutShipping::NOTE_MAX === mb_strlen( $made->get_customer_note() ) && 1 === substr_count( $made->get_customer_note(), 'Ring twice' ), 'the note Place order sends goes on the order once, without markup, up to ' . CheckoutShipping::NOTE_MAX );
		$check( '' === CheckoutShipping::note(), 'card order placed: the kept note is cleared' );
		$check( $made && $made->get_checkout_order_received_url() === CheckoutPayment::placedUrl(), 'S12 an answer lost after the card order was made: the page is sent to that order, not offered a second placement' );
		$agreed_on = $made ? (array) $made->get_meta( CheckoutPayment::CONSENT ) : array();
		$check( $made && $versions['terms'] === ( $agreed_on['terms'] ?? '' ) && $versions['privacy'] === ( $agreed_on['privacy'] ?? '' ) && false !== strtotime( (string) ( $agreed_on['at'] ?? '' ) ), 'the order carries the consent given at Place order: both versions and the time (' . wp_json_encode( $agreed_on ) . ')' );
		[ $status2, $body2 ] = $place();
		$check( 200 === $status2 && $first > 0 && $first === (int) ( $body2['order_id'] ?? 0 ), 'Place order pressed again for the same cart makes no second order (the same order ' . $first . ' and ' . ( $body2['order_id'] ?? '' ) . '); two at the same moment make one order (the HTTP checks below)' );

		// The return page while unpaid: the frame comes from the verified result of the latest attempt; the cart kept.
		if ( $made ) {
			$latest = static function () use ( $first ): string {
				$refs = PayTabsProvider::attempts( PaymentGate::freshOrder( $first ) );
				return (string) end( $refs );
			};
			$gate = '';
			$verify = static function ( string $status ) use ( $first, $latest, $provider, &$answers, &$gate ): \WC_Order {
				$answers[ $latest() ] = $status;
				$gate = PaymentGate::handle( $provider, PayTabsProvider::QUERY, array( 'order_id' => $first, 'tran_ref' => $latest() ), '' );
				return PaymentGate::freshOrder( $first );
			};
			$check( 'unknown' === CheckoutPayment::outcome( $made ) && str_contains( \MizzeySite\Theme\Checkout\returned( $made ), 'Check again' ), 'no confirmed result yet: Check again, and no second payment' );
			// US5.1, C1 verifying_return: Confirming your payment shows the order number and its total.
			$order_box = preg_match( '~<dl class="mizzey-return__order"[^>]*>(.*?)</dl>~s', \MizzeySite\Theme\Checkout\returned( $made ), $box ) ? wp_strip_all_tags( $box[1] ) : '';
			$check( str_contains( $order_box, '#' . $made->get_order_number() ) && str_contains( $order_box, number_format( (float) $made->get_total() ) ), 'US5.1 the verifying card shows the order number and its total (' . trim( preg_replace( '~\s+~', ' ', $order_box ) ) . ')' );
			$_POST['respStatus'] = 'C';
			$check( 'unknown' === CheckoutPayment::outcome( $made ), 'S6 an unsigned respStatus in the return post decides nothing: still the verifying frame' );
			unset( $_POST['respStatus'] );
			$made = $verify( 'C' );
			$check( 'cancelled' === CheckoutPayment::outcome( $made ) && str_contains( \MizzeySite\Theme\Checkout\returned( $made ), 'Pay now' ), 'S6 cancelled only from the store\'s own query to PayTabs: Pay now and the order status (' . $gate . ')' );
			// N3: the staff payment panel names the cancelled attempt as cancelled, not pending.
			ob_start();
			\MizzeySite\Payments\PaymentRecord::panel( $made );
			$row = preg_match( '~<tr><td>[^<]*</td><td>[^<]*</td><td>([^<]*)</td><td>[^<]*</td><td>' . preg_quote( $latest(), '~' ) . '</td>~', (string) ob_get_clean(), $cells ) ? $cells[1] : '';
			$check( 'cancelled' === $row, 'N3 the staff payment panel shows the attempt the shopper cancelled as cancelled (' . $row . ')' );
			$made = $verify( 'D' );
			$page = \MizzeySite\Theme\Checkout\returned( $made );
			$check( 'failed' === CheckoutPayment::outcome( $made ) && $made->needs_payment() && str_contains( $page, 'The payment did not go through' ) && str_contains( $page, 'Try again' ) && str_contains( $page, 'Choose another method' ), 'B1 a declined card recorded through the gate shows "The payment did not go through", the order still payable (' . $made->get_status() . ')' );
			$check( $cart->get_cart_contents_count() > 0, 'the cart is kept while the card order is unpaid' );
			// S7: card only, no other method to offer.
			$cod->enabled = 'no';
			$page = \MizzeySite\Theme\Checkout\returned( $made );
			$frame = CheckoutPayment::failure( 'woocommerce_rest_payment_error', '' );
			$box = \MizzeySite\Theme\Checkout\problem( $frame );
			$check( str_contains( $page, 'Try again' ) && ! str_contains( $page, 'Choose another method' ) && ! str_contains( $page, 'pay another way' ), 'S7 card only: the failed frame offers Try again and no other method' );
			$check( ! str_contains( (string) $frame['text'], 'another' ) && ! str_contains( $box, 'data-checkout-problem-method' ), 'S7 card only: the provider frame names no other method and draws no link to one' );
			$cod->enabled = 'yes';
			$check( str_contains( (string) CheckoutPayment::failure( 'woocommerce_rest_payment_error', '' )['text'], 'another' ), 'S7 with cash on delivery on, the other method is offered again' );

			// S1: Try again and Pay now go through the same checks as Place order: the shared limit, the stock reservation.
			set_query_var( 'order-received', $first );
			$_GET['key'] = $made->get_order_key();
			$retry = array( '_mizzey_retry' => wp_create_nonce( CheckoutPayment::RETRY ) );
			$before = count( PayTabsProvider::attempts( $made ) );
			for ( $i = 0; $i < 200 && null === CheckoutAddress::limited(); $i++ ) {
				// Exhaust the shared checkout limit.
			}
			$limited = CheckoutPayment::again( $retry );
			$unlimit();
			$check( 429 === $limited['status'] && count( PayTabsProvider::attempts( PaymentGate::freshOrder( $first ) ) ) === $before, 'S1 Try again under the shared checkout limit is refused (' . $limited['status'] . '), no new payment page' );
			OrderStock::release( PaymentGate::freshOrder( $first ), StockGateway::make() );
			$one = static fn () => 1;
			$silent = static fn () => null;
			add_filter( StockGateway::ATTEMPTS_FILTER, $one, 99 );
			add_filter( StockGateway::SOURCE_FILTER, $silent, 99 );
			$short = CheckoutPayment::again( $retry );
			remove_filter( StockGateway::SOURCE_FILTER, $silent, 99 );
			remove_filter( StockGateway::ATTEMPTS_FILTER, $one, 99 );
			$check( 409 === $short['status'] && OrderStock::message() === ( $short['body']['message'] ?? '' ) && ! preg_match( '/\d/', (string) ( $short['body']['message'] ?? '' ) ) && count( PayTabsProvider::attempts( PaymentGate::freshOrder( $first ) ) ) === $before, 'S1 Try again after the stock was released and cannot be held again: refused, fail closed, no number, no payment page (' . $short['status'] . ')' );
			$unlimit();
			$again = CheckoutPayment::again( $retry );
			$made = PaymentGate::freshOrder( $first );
			$check( 200 === $again['status'] && str_starts_with( (string) ( $again['body']['url'] ?? '' ), $endpoint . '/pay/' ) && count( PayTabsProvider::attempts( $made ) ) === $before + 1 && OrderStock::active( $made ), 'S1 Try again holds the stock again, then opens a new payment page for the same order (' . $again['status'] . ' ' . count( PayTabsProvider::attempts( $made ) ) . '/' . $before . ' ' . wp_json_encode( OrderStock::active( $made ) ) . ')' );
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$_POST = array( '_mizzey_retry' => 'nope' );
			CheckoutPayment::retry();
			$check( 403 === ( CheckoutPayment::$answer['status'] ?? 0 ), 'S1 retry(): the no-script Try again answers through the same checks (a forged nonce refused)' );
			$_POST = array();
			$_SERVER['REQUEST_METHOD'] = 'GET';
			CheckoutPayment::$answer = null;
			$made = $verify( 'C' );
			$check( 'cancelled' === CheckoutPayment::outcome( $made ), 'the new attempt\'s own result decides the frame: cancelled' );
			// After a verified cancel, Pay now asks PayTabs for a fresh page; the cancelled one is never handed out again.
			$before = count( PayTabsProvider::attempts( $made ) );
			$unlimit();
			$fresh = CheckoutPayment::again( $retry );
			$made = PaymentGate::freshOrder( $first );
			$check( 200 === $fresh['status'] && count( PayTabsProvider::attempts( $made ) ) === $before + 1, 'after a verified cancel (C), Pay now opens a fresh payment page, not the cancelled one (' . $fresh['status'] . ' ' . count( PayTabsProvider::attempts( $made ) ) . '/' . $before . ')' );
			// A cancel that arrives after a pending answer on the same transaction is recorded: the page shows cancelled.
			$made = $verify( 'P' );
			$check( 'unknown' === CheckoutPayment::outcome( $made ), 'a pending answer (P) on the new page: still the verifying frame' );
			$made = $verify( 'C' );
			$check( 'cancelled' === CheckoutPayment::outcome( $made ), 'a C that arrives after a P on the same transaction is recorded as cancelled: the cancelled frame, not verifying' );
			$unlimit();

			// S5: paying the existing order elsewhere: the Store API pay route and the classic pay form run the limit and the terms.
			$pay = static function ( string $terms ) use ( $made ) {
				$r = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout/' . $made->get_id() );
				$r->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
				$r->set_header( 'Content-Type', 'application/json' );
				$r->set_body( (string) wp_json_encode( array( 'key' => $made->get_order_key(), 'billing_email' => $made->get_billing_email(), 'billing_address' => $made->get_address( 'billing' ), 'payment_method' => PayTabsProvider::ID, 'payment_data' => array( array( 'key' => CheckoutPayment::TERMS, 'value' => $terms ) ) ) ) );
				$answer = rest_do_request( $r );
				return array( $answer->get_status(), (array) $answer->get_data() );
			};
			$unlimit();
			[ $status, $body ] = $pay( 'no' );
			$check( 400 === $status && 'mizzey_checkout_terms' === ( $body['code'] ?? '' ), 'S5 the Store API pay route (checkout/{id}) refuses unticked terms (' . $status . ' ' . $why( $body ) . ')' );
			for ( $i = 0; $i < 200 && null === CheckoutAddress::limited(); $i++ ) {
				// Exhaust the shared checkout limit.
			}
			[ $status, $body ] = $pay( 'yes' );
			$classic = CheckoutPayment::payRefusal( array( 'payment_method' => PayTabsProvider::ID, 'terms-field' => '1', 'terms' => 'on' ) );
			$unlimit();
			$check( 429 === $status && 429 === ( $classic['status'] ?? 0 ), 'S5 under the shared limit both the Store API pay route and the classic pay form are refused (' . $status . ', ' . ( $classic['status'] ?? 'none' ) . ')' );
			$unticked = CheckoutPayment::payRefusal( array( 'payment_method' => PayTabsProvider::ID, 'terms-field' => '1' ) );
			$fine = CheckoutPayment::payRefusal( array( 'payment_method' => PayTabsProvider::ID, 'terms-field' => '1', 'terms' => 'on' ) );
			$check( 'mizzey_checkout_terms' === ( $unticked['code'] ?? '' ) && null === $fine && false !== has_action( 'woocommerce_before_pay_action', array( CheckoutPayment::class, 'beforePay' ) ) && has_action( 'woocommerce_before_pay_action', array( CheckoutPayment::class, 'beforePay' ) ) < has_action( 'woocommerce_before_pay_action', array( OrderStock::class, 'beforePay' ) ), 'S5 the classic pay form: terms asked and unticked refused, ticked passes, checked before the stock is held' );
			// S5 through the pay form's own action: an unticked box goes back to the order's pay page with the sentence, no stock held.
			// Rule 7 (spec 074): an order that keeps its consent from Place order pays without the box, so this one has none.
			$consented = PaymentGate::freshOrder( $made->get_id() );
			$kept_consent = $consented->get_meta( CheckoutPayment::CONSENT, true );
			$consented->delete_meta_data( CheckoutPayment::CONSENT );
			$consented->save_meta_data();
			$made = PaymentGate::freshOrder( $made->get_id() );
			$held = PaymentGate::freshOrder( $made->get_id() )->get_meta( OrderStock::RECORD, true );
			$kept_post = $_POST;
			$_POST = array( 'payment_method' => PayTabsProvider::ID, 'terms-field' => '1' );
			wc_clear_notices();
			$went = '';
			$stop = static function ( $location ) use ( &$went ) {
				$went = (string) $location;
				throw new \RuntimeException( 'redirected' );
			};
			add_filter( 'wp_redirect', $stop, PHP_INT_MAX );
			try {
				do_action( 'woocommerce_before_pay_action', $made );
			} catch ( \RuntimeException $e ) {
				unset( $e );
			}
			remove_filter( 'wp_redirect', $stop, PHP_INT_MAX );
			$_POST = $kept_post;
			$said = wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
			wc_clear_notices();
			if ( '' !== $kept_consent ) {
				$consented = PaymentGate::freshOrder( $made->get_id() );
				$consented->update_meta_data( CheckoutPayment::CONSENT, $kept_consent );
				$consented->save_meta_data();
			}
			$check( $went === $made->get_checkout_payment_url() && in_array( (string) ( $unticked['message'] ?? '-' ), $said, true ) && $held === PaymentGate::freshOrder( $made->get_id() )->get_meta( OrderStock::RECORD, true ), 'S5 the refused pay form returns to the order\'s pay page with the sentence, and no stock is held (' . $went . ')' );
			$unlimit();
			unset( $_GET['key'] );
			set_query_var( 'order-received', '' );
			// The cases below each need a new order: this one is closed.
			$made->update_status( 'cancelled' );
		}

		// A payment page that does not answer: the provider frame, nothing charged.
		WC()->session->set( 'store_api_draft_order', null );
		$failure = 'network';
		[ $status, $body ] = $place();
		$failure = '';
		$check( 400 === $status && in_array( $body['mizzey_checkout']['state'] ?? '', array( 'provider_unavailable', 'timeout' ), true ), 'ck-payment-handoff provider_unavailable: ' . ( $body['mizzey_checkout']['state'] ?? '' ) . ' (' . $status . ' ' . $why( $body ) . ' order ' . ( $body['order_id'] ?? '' ) . ' first ' . $first . ' sales ' . count( $sales ) . ')' );
		if ( isset( $body['order_id'] ) ) {
			$s->track_order( (int) $body['order_id'] );
		}

		// The frames each refusal maps to.
		$map = array(
			'mizzey_checkout_busy'                     => 'busy',
			'mizzey_checkout_limited'                  => 'limited',
			'mizzey_stock_not_reserved'                => 'cannot_validate',
			'woocommerce_rest_payment_error'           => 'provider_unavailable',
			'woocommerce_rest_checkout_process_payment_error' => 'provider_unavailable',
			'something_else'                           => 'server_error',
		);
		foreach ( $map as $code => $state ) {
			$check( $state === CheckoutPayment::failure( $code, '' )['state'], "$code shows $state" );
		}
		// WooCommerce's own refusals before the guard go back to the step that fixes them; any other bad request does not.
		$check( 'address' === CheckoutPayment::failure( 'rest_invalid_param', '', array(), array( 'params' => array( 'shipping_address' => 'x' ) ) )['state'] && 'server_error' === CheckoutPayment::failure( 'rest_invalid_param', '', array(), array( 'params' => array( 'payment_data' => 'x' ) ) )['state'], 'an address WooCommerce refuses shows the address frame, another bad parameter does not' );
		$check( 'payment' === CheckoutPayment::failure( 'woocommerce_rest_checkout_payment_method_disabled', '' )['state'], 'a payment method WooCommerce refuses shows the payment frame' );
		CheckoutPayment::$timedOut = true;
		$check( 'timeout' === CheckoutPayment::failure( 'woocommerce_rest_payment_error', '' )['state'], 'a payment page that did not open in time shows timeout' );
		CheckoutPayment::$timedOut = false;
		$product->set_stock_status( 'outofstock' );
		$product->save();
		$short = CheckoutPayment::failure( 'woocommerce_rest_product_out_of_stock', '' );
		$check( 'item_unavailable' === $short['state'] && in_array( 'unavailable', $short['lines'], true ), 'ck-stock-failure: an item out of stock marks its line (' . $short['state'] . ' ' . wp_json_encode( $short['lines'] ) . ' cart ' . $cart->get_cart_contents_count() . ')' );
		$summary = \MizzeySite\Theme\Checkout\summary( $cart, $short['lines'], true );
		$check( str_contains( $summary, 'is-gone' ) && str_contains( $summary, 'This item is out of stock.' ) && ! preg_match( '/\b\d+ (left|in stock)\b/i', wp_strip_all_tags( $summary ) ), 'the summary marks the line, and says no stock number' );
		$product->set_stock_status( 'instock' );
		$product->save();

		// Without script: the Review step's form posts, the server places through the same checkout and guard.
		$step = \MizzeySite\Theme\Checkout\review( true );
		$check( str_contains( $step, 'id="mizzey-checkout-place-form"' ) && str_contains( $step, 'method="post"' ) && str_contains( $step, 'name="_mizzey_place"' ) && str_contains( \MizzeySite\Theme\Checkout\place( true ), 'form="mizzey-checkout-place-form"' ), 'no script: Place order submits the Review form to the server' );
		$plain = array( '_mizzey_place' => wp_create_nonce( CheckoutPayment::PLACE ) );
		// What the form's hidden field carries: the mark of the order as Review shows it now.
		$shown_now = static function (): array {
			WC()->cart->calculate_totals();
			return array( ReviewMark::KEY => ReviewMark::of( WC()->cart ) );
		};
		$unlimit();
		$forged = CheckoutPayment::place( array( '_mizzey_place' => 'nope', 'terms' => 'yes' ) );
		$unlimit();
		$unticked = CheckoutPayment::place( $plain );
		$check( 403 === $forged['status'] && 400 === $unticked['status'] && 'terms' === ( $unticked['body']['frame']['state'] ?? '' ), 'no script: a wrong nonce is refused, and terms not ticked comes back as the terms frame' );
		$boxed = \MizzeySite\Theme\Checkout\review( true, (string) ( $unticked['body']['frame']['text'] ?? 'x' ) );
		$check( str_contains( $boxed, 'aria-invalid="true"' ), 'no script: the page shows the terms box in error' );
		$unlimit();
		CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => PayTabsProvider::ID ) );
		WC()->session->set( 'store_api_draft_order', null );
		$failure = 'network';
		$unlimit();
		$down = CheckoutPayment::place( $plain + $shown_now() + array( 'terms' => 'yes' ) );
		$failure = '';
		if ( (int) WC()->session->get( 'store_api_draft_order' ) > 0 ) {
			$s->track_order( (int) WC()->session->get( 'store_api_draft_order' ) );
		}
		$down_draft = (int) WC()->session->get( 'store_api_draft_order' );
		$shown = \MizzeySite\Theme\Checkout\problem( (array) ( $down['body']['frame'] ?? array() ) );
		$check( $down['status'] >= 400 && in_array( $down['body']['frame']['state'] ?? '', array( 'provider_unavailable', 'timeout' ), true ) && str_contains( $shown, esc_html( (string) ( $down['body']['frame']['title'] ?? 'missing' ) ) ) && str_contains( $shown, 'data-checkout-problem="' . ( $down['body']['frame']['state'] ?? 'x' ) . '"' ), 'no script: a refusal renders its frame as the page (' . ( $down['body']['frame']['state'] ?? '' ) . ')' );
		// The lost answer leaves that order's payment unknown, so the card never opens a second page for it; the
		// no-script card case below needs an order of its own, so this one is closed.
		if ( $down_draft > 0 && wc_get_order( $down_draft ) ) {
			wc_get_order( $down_draft )->update_status( 'cancelled' );
		}
		WC()->session->set( 'store_api_draft_order', null );
		// In one process the Store API checkout route keeps its last order object, and a POST reuses it before it
		// reads the session (Checkout::create_or_update_draft_order). Over HTTP every request starts clean, so the
		// scenario clears it the same way.
		foreach ( (array) ( rest_get_server()->get_routes()['/wc/store/v1/checkout'] ?? array() ) as $endpoint_def ) {
			$callback = $endpoint_def['callback'] ?? null;
			$callback = is_object( $callback ) && method_exists( $callback, 'original' ) ? $callback->original() : $callback;
			$route    = is_array( $callback ) ? $callback[0] : null;
			if ( is_object( $route ) && property_exists( $route, 'order' ) ) {
				( new \ReflectionProperty( $route, 'order' ) )->setValue( $route, null );
			}
		}
		$sales = array();
		$unlimit();
		$handed = CheckoutPayment::place( $plain + $shown_now() + array( 'terms' => 'yes', 'note' => 'Call on arrival' ) );
		$check( 200 === $handed['status'] && str_starts_with( (string) ( $handed['body']['url'] ?? '' ), $endpoint . '/pay/' ) && 1 === count( $sales ), 'no script, card: one order, and the redirect goes to the secure payment page (' . $handed['status'] . ' ' . wp_json_encode( $handed['body']['frame']['state'] ?? $handed['body']['url'] ?? '' ) . ', ' . count( $sales ) . ' sales)' );
		$draft = (int) WC()->session->get( 'store_api_draft_order' );
		if ( $draft > 0 ) {
			$s->track_order( $draft );
		}
		$check( $draft > 0 && 'Call on arrival' === wc_get_order( $draft )->get_customer_note() && '' === CheckoutShipping::note(), 'no script: the Review form carries the note to the order, then the kept note is cleared' );

		// Cash on delivery: placed, no payment page.
		$unlimit();
		CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => CheckoutPayment::COD ) );
		WC()->session->set( 'store_api_draft_order', null );
		[ $status, $body ] = $place( array( 'customer_note' => 'Leave with the doorman' ), CheckoutPayment::COD );
		$check( '' === CheckoutShipping::note() && str_contains( \MizzeySite\Theme\Checkout\note(), '></textarea>' ), 'cash on delivery placed: the next checkout in this session starts with an empty note' );
		if ( isset( $body['order_id'] ) ) {
			$s->track_order( (int) $body['order_id'] );
		}
		$check( 200 === $status && 'placed' === ( $body['mizzey_checkout']['state'] ?? '' ) && str_contains( (string) ( $body['mizzey_checkout']['url'] ?? '' ), 'order-received' ), 'cash on delivery: the order is placed and goes to the order received page' );
		$cod_order = wc_get_order( (int) ( $body['order_id'] ?? 0 ) );
		$check( $cod_order && $cod_order->get_checkout_order_received_url() === CheckoutPayment::placedUrl(), 'S12 cash on delivery placed and the cart emptied: a lost answer still finds the order' );
		$cart->add_to_cart( $product->get_id(), 1 );
		$check( null === CheckoutPayment::placedUrl(), 'S12 a new cart: the earlier order is not offered for it' );
		// N1: a kept id whose order was not made from the kept cart names no order, with lines in the cart or none.
		$kept_cart = $cart->get_cart_hash();
		$kept_placed = WC()->session->get( CheckoutPayment::PLACED );
		$stranger = wc_create_order( array( 'status' => 'pending' ) );
		$stranger->set_payment_method( PayTabsProvider::ID );
		$stranger->set_cart_hash( 'not-this-cart' );
		$stranger->save();
		$s->track_order( $stranger->get_id() );
		WC()->session->set( CheckoutPayment::PLACED, array( 'id' => $stranger->get_id(), 'cart' => $kept_cart, 'at' => time() ) );
		$with_lines = CheckoutPayment::placedUrl();
		$kept_lines = $cart->get_cart_for_session();
		$cart->empty_cart( false );
		$no_lines = CheckoutPayment::placedUrl();
		foreach ( $kept_lines as $line ) {
			$cart->add_to_cart( (int) $line['product_id'], (int) $line['quantity'], (int) ( $line['variation_id'] ?? 0 ) );
		}
		WC()->session->set( CheckoutPayment::PLACED, $kept_placed );
		$check( null === $with_lines && null === $no_lines && $cart->get_cart_contents_count() > 0, 'N1 an order not made from the kept cart is never offered, with lines in the cart or none' );
		$refresh();
		WC()->session->set( 'store_api_draft_order', null );
		$unlimit();
		CheckoutPayment::submit( array( '_mizzey_payment' => $nonce, 'method' => CheckoutPayment::COD ) );
		$unlimit();
		$cod_place = CheckoutPayment::place( $plain + $shown_now() + array( 'terms' => 'yes', 'note' => 'Call on arrival' ) );
		$check( '' === CheckoutShipping::note(), 'no script, cash on delivery placed: the kept note is cleared' );
		$check( 200 === $cod_place['status'] && str_contains( (string) ( $cod_place['body']['url'] ?? '' ), 'order-received' ), 'no script, cash on delivery: placed, and the redirect goes to the order received page (' . $cod_place['status'] . ')' );
		if ( preg_match( '/order-received\/(\d+)/', (string) ( $cod_place['body']['url'] ?? '' ), $m ) ) {
			$s->track_order( (int) $m[1] );
		}

		switch_to_locale( 'ar' );
		$ar = \MizzeySite\Theme\Checkout\payment( true ) . \MizzeySite\Theme\Checkout\review( true ) . \MizzeySite\Theme\Checkout\handoff();
		$frame = CheckoutPayment::failure( 'something_else', '' );
		restore_previous_locale();
		$check( ! str_contains( $ar, 'Continue to review' ) && ! str_contains( $ar, 'Taking you to the secure payment page' ) && ! str_contains( $ar, 'I agree to the terms' ) && 'We couldn’t place your order.' !== $frame['title'], 'Arabic: the steps, the handoff and the frames are translated' );

		$unlimit( true );
		// Over HTTP, as other processes send it. The site the requests reach: cash on delivery on, so a method can take a
		// payment without the card's keys (the card's stub lives only in this process).
		sign_in_options( $s, array( 'woocommerce_cod_settings' => array_merge( (array) get_option( 'woocommerce_cod_settings', array() ), array( 'enabled' => 'yes' ) ) ) );
		$orders_for = static function ( string $email ) use ( $s ): array {
			wp_cache_flush();
			$ids = wc_get_orders( array( 'billing_email' => $email, 'status' => array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) ), 'limit' => 10, 'return' => 'ids' ) );
			foreach ( $ids as $id ) {
				$s->track_order( (int) $id );
			}
			return $ids;
		};
		$at_once = static function ( array $one ): array {
			// WordPress's http_api_curl hook run for each handle, as t60 does, so a host that routes its own requests keeps doing so.
			$hooks  = new \WpOrg\Requests\Hooks();
			$bridge = static function ( &$handle ) use ( $one ): void {
				do_action_ref_array( 'http_api_curl', array( &$handle, array( 'method' => 'POST' ), $one['url'] ) );
			};
			$hooks->register( 'curl.before_multi_add', $bridge );
			$hooks->register( 'curl.before_send', $bridge );
			$presses = \WpOrg\Requests\Requests::request_multiple( array( $one, $one ), array( 'timeout' => 90, 'hooks' => $hooks, 'follow_redirects' => false ) );
			return array_map( static fn ( $r ) => $r instanceof \WpOrg\Requests\Response ? (int) $r->status_code : 0, $presses );
		};
		$jar_of = static function ( array $jar, $answer ): array {
			foreach ( (array) ( is_array( $answer ) && isset( $answer['cookies'] ) ? $answer['cookies'] : array() ) as $cookie ) {
				if ( $cookie instanceof \WP_Http_Cookie ) {
					$jar[ $cookie->name ] = $cookie->value;
				}
			}
			return $jar;
		};
		$http_address = static function ( string $email, string $city ) use ( $phone_of ): array {
			return array(
				'first_name' => 'Mona', 'last_name' => 'Adel', 'address_1' => '14 Al Nakheel Street', 'city' => $city, 'state' => 'EG-02', 'country' => 'EG', 'postcode' => '',
				'email' => $email, 'phone' => '0' . $phone_of( $email ), EgyptianAddress::DISTRICT => 'Abu Yousef', EgyptianAddress::PLACE => EgyptianAddress::APARTMENTS,
				EgyptianAddress::BUILDING => '14', EgyptianAddress::FLOOR => '3', EgyptianAddress::APARTMENT => '8', EgyptianAddress::LANDMARK => '',
			);
		};

		// A Store API client that never sends the page's header: the guard holds, and two placements at once make one order.
		$api_email = "{$tag}-api@example.invalid";
		$store = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ), null );
		$auth = array( 'Cart-Token' => sign_in_header( $store, 'cart-token' ), 'Nonce' => sign_in_header( $store, 'nonce' ) );
		$added = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), array( 'id' => $product->get_id(), 'quantity' => 1 ), $auth, $store['cookies'] );
		$good = $http_address( $api_email, 'Abu Yousef' );
		$customer = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/update-customer' ), array( 'billing_address' => $good, 'shipping_address' => $good ), $auth, $added['cookies'] );
		$rate_id = (string) ( $customer['data']['shipping_rates'][0]['shipping_rates'][0]['rate_id'] ?? $rate );
		$selected = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/select-shipping-rate' ), array( 'package_id' => 0, 'rate_id' => $rate_id ), $auth, $customer['cookies'] );
		$terms = array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ) );
		$wrong = $http_address( $api_email, 'Nowhere Town' );
		$refused = sign_in_json( 'POST', rest_url( 'wc/store/v1/checkout' ), array( 'billing_address' => $wrong, 'shipping_address' => $wrong, 'payment_method' => CheckoutPayment::COD, 'payment_data' => $terms ), $auth, $selected['cookies'] );
		$check( 400 === $refused['status'] && 'mizzey_checkout_address' === ( $refused['data']['code'] ?? '' ) && array() === $orders_for( $api_email ), '[HTTP] a Store API checkout without the page header and with a bad address is refused, no order (' . $refused['status'] . ' ' . ( $refused['data']['code'] ?? '' ) . ')' );
		$one = array(
			'url'     => rest_url( 'wc/store/v1/checkout' ),
			'type'    => 'POST',
			'headers' => $auth + array( 'Content-Type' => 'application/json' ),
			'data'    => (string) wp_json_encode( sign_in_reviewed( array( 'billing_address' => $good, 'shipping_address' => $good, 'payment_method' => CheckoutPayment::COD, 'payment_data' => $terms ), $auth, $selected['cookies'] ) ),
			'cookies' => $jar_of( array(), $selected ),
		);
		$codes = $at_once( $one );
		$made_api = $orders_for( $api_email );
		$check( 1 === count( $made_api ) && in_array( 200, $codes, true ), '[HTTP] two Store API placements sent at the same moment, without the page header, make one order (' . implode( ', ', $codes ) . '; ' . count( $made_api ) . ' order)' );

		// Without script, over HTTP: the step forms post to the checkout page, then two Place order posts at once.
		$ns_email = "{$tag}-ns@example.invalid";
		$checkout = (string) wc_get_checkout_url();
		$origin = (string) home_url();
		$jar = array();
		$visit = wp_remote_post( add_query_arg( 'add-to-cart', $product->get_id(), home_url( '/' ) ), array( 'timeout' => 60, 'redirection' => 0, 'body' => array() ) ); // storefront-guard: exempt, the add to cart handler answers with a redirect, not a page.
		$jar = $jar_of( $jar, $visit );
		$page = '';
		$form = static function ( array $fields ) use ( &$jar, &$page, $jar_of, $checkout, $origin ) {
			$r = wp_remote_post( $checkout, array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $jar, 'headers' => array( 'Origin' => $origin ), 'body' => $fields ) ); // storefront-guard: exempt, a step form post answered with a redirect.
			$jar = $jar_of( $jar, $r );
			$page = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
			return is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		};
		// The mark a drawn Review page carries: the hidden field itself, tied to the Place order form (FR-004).
		$printed_mark = static function ( string $body ) use ( $check ): string {
			preg_match_all( '~<input\b[^>]*\bname="' . ReviewMark::KEY . '"[^>]*>~', $body, $fields );
			$field = $fields[0][0] ?? '';
			preg_match( '~\bvalue="([0-9a-f]{64})"~', $field, $mark );
			if ( 1 !== count( $fields[0] ) || ! isset( $mark[1] ) || ! str_contains( $field, 'type="hidden"' ) || ! str_contains( $field, 'form="mizzey-checkout-place-form"' ) ) {
				$check( false, '[HTTP] FR-004 no script: the Review page prints the mark once, hidden, in the Place order form (' . count( $fields[0] ) . ' ' . $field . ')' );
			}
			return $mark[1] ?? '';
		};
		$page_mark = static function () use ( &$jar, $checkout, $printed_mark ): string {
			$url = add_query_arg( 'step', 'review', $checkout );
			$r = wp_remote_get( $url, array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $jar ) );
			$body = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $r ), $body );
			return $printed_mark( $body );
		};
		$steps = array(
			$form( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + array_replace( $address, array( 'email' => $ns_email, 'phone' => $phone_of( $ns_email ) ) ) ),
			$form( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) ),
			$form( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => CheckoutPayment::COD ) ),
		);
		$pairs = array();
		foreach ( $jar as $name => $value ) {
			$pairs[] = $name . '=' . $value;
		}
		$press = array(
			'url'     => $checkout,
			'type'    => 'POST',
			'headers' => array( 'Origin' => $origin, 'Content-Type' => 'application/x-www-form-urlencoded', 'Cookie' => implode( '; ', $pairs ) ),
			'data'    => array( '_mizzey_place' => wp_create_nonce( CheckoutPayment::PLACE ), 'terms' => 'yes', 'note' => 'Call on arrival', ReviewMark::KEY => $page_mark() ),
		);
		$codes = $at_once( $press );
		$made_ns = $orders_for( $ns_email );
		$ns_order = wc_get_order( (int) ( $made_ns[0] ?? 0 ) );
		$check( $ns_order && 'Call on arrival' === $ns_order->get_customer_note(), '[HTTP] no script: the posted note is on the one order, once' );
		$check( $ns_order && $versions['terms'] === ( ( (array) $ns_order->get_meta( CheckoutPayment::CONSENT ) )['terms'] ?? '' ) && 1 === count( $made_api ) && $versions['privacy'] === ( ( (array) wc_get_order( (int) $made_api[0] )->get_meta( CheckoutPayment::CONSENT ) )['privacy'] ?? '' ), '[HTTP] the consent is on the order without script and from a Store API client too' );
		$check( array() !== $jar && 1 === count( $made_ns ) && in_array( 303, $codes, true ), '[HTTP] no script: the steps post (' . implode( ', ', $steps ) . '), and two Place order posts at the same moment make one order, one redirect to the order received page (' . implode( ', ', $codes ) . '; ' . count( $made_ns ) . ' order)' );

		// S12 over HTTP: the lookup a page makes after a lost Place order answer (checkout?mizzey_placed=1).
		$lookup = static function ( array $cookies ) use ( $checkout ): array {
			$r = wp_remote_get( add_query_arg( 'mizzey_placed', '1', $checkout ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $cookies ) ); // storefront-guard: exempt, a JSON answer, not a page.
			$body = is_wp_error( $r ) ? null : json_decode( (string) wp_remote_retrieve_body( $r ), true );
			return array( is_array( $body ) && array_key_exists( 'url', $body ) ? (string) $body['url'] : null, is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'cache-control' ) );
		};
		$session_of = static function ( array $cookies ): string {
			foreach ( $cookies as $name => $value ) {
				if ( str_starts_with( (string) $name, 'wp_woocommerce_session_' ) ) {
					return (string) explode( '|', urldecode( (string) $value ) )[0];
				}
			}
			return '';
		};
		// One Place order post, as the page sends one: the session that sent it asks afterwards. (The two posts at once
		// above both write the same session when they end, so which one's session is kept is WooCommerce's race.)
		$jar = $jar_of( array(), wp_remote_post( add_query_arg( 'add-to-cart', $product->get_id(), home_url( '/' ) ), array( 'timeout' => 60, 'redirection' => 0, 'body' => array() ) ) ); // storefront-guard: exempt, the add to cart handler answers with a redirect, not a page.
		$own_email = "{$tag}-own@example.invalid";
		$form( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + array_replace( $address, array( 'email' => $own_email, 'phone' => $phone_of( $own_email ) ) ) );
		$form( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) );
		$form( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => CheckoutPayment::COD ) );
		$own_code = $form( array( '_mizzey_place' => wp_create_nonce( CheckoutPayment::PLACE ), 'terms' => 'yes', ReviewMark::KEY => $page_mark() ) );
		$own_order = wc_get_order( (int) ( $orders_for( $own_email )[0] ?? 0 ) );
		[ $own_url, $own_cache ] = $lookup( $jar );
		$check( $own_order && $own_url === $own_order->get_checkout_order_received_url() && str_contains( $own_cache, 'no-store' ), '[HTTP] S12 the session that placed the order finds it, the answer never cached (' . $own_code . '; ' . $own_url . '; ' . $own_cache . ')' );
		[ $other_url ] = $lookup( array() );
		$check( '' === $other_url, '[HTTP] S12 another visitor\'s lookup names no order (' . var_export( $other_url, true ) . ')' );
		// The same session 31 minutes later: the kept order is too old to be offered.
		global $wpdb;
		$sessions = $wpdb->prefix . 'woocommerce_sessions';
		$ns_id = $session_of( $jar );
		$stored = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( "SELECT session_value FROM {$sessions} WHERE session_key = %s", $ns_id ) ) ); // phpcs:ignore WordPress.DB
		$kept = is_array( $stored ) ? maybe_unserialize( $stored[ CheckoutPayment::PLACED ] ?? '' ) : null;
		if ( is_array( $kept ) ) {
			$kept['at'] = (int) $kept['at'] - 31 * MINUTE_IN_SECONDS;
			$stored[ CheckoutPayment::PLACED ] = maybe_serialize( $kept );
			$wpdb->update( $sessions, array( 'session_value' => maybe_serialize( $stored ) ), array( 'session_key' => $ns_id ) ); // phpcs:ignore WordPress.DB
			wp_cache_delete( \WC_Cache_Helper::get_cache_prefix( WC_SESSION_CACHE_GROUP ) . $ns_id, WC_SESSION_CACHE_GROUP );
		}
		[ $old_url ] = $lookup( $jar );
		$check( is_array( $kept ) && '' === $old_url, '[HTTP] S12 the guest who placed it, 31 minutes later: no order offered (' . var_export( $old_url, true ) . ')' );

		// 074 FR-004: the order changed after the shopper reviewed it. Over HTTP, so every request reads the store as staff
		// left it. Each change is refused with nothing placed and nothing held, then the order as shown again goes through.
		$extra = $s->simple_product( "$tag Cream", '100', null );
		$extra->set_manage_stock( true );
		$extra->set_stock_quantity( 9 );
		$extra->save();
		$rated = static function ( string $cost ) use ( $option ): void {
			update_option( $option, array( 'enabled' => 'yes', 'title' => 'Standard delivery', 'cost' => $cost, 'tax_status' => 'none' ) );
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		};
		$priced = static function ( string $price, string $status = 'publish' ) use ( $extra ): void {
			$fresh = wc_get_product( $extra->get_id() );
			$fresh->set_regular_price( $price );
			$fresh->set_status( $status );
			$fresh->save();
		};
		// A code that takes 10 percent off, until staff end it.
		$ended = new \WC_Coupon();
		$ended->set_code( strtolower( "$tag-ended" ) );
		$ended->set_discount_type( 'percent' );
		$ended->set_amount( 10 );
		$ended->save();
		$s->on_finish( static fn () => wp_delete_post( $ended->get_id(), true ) );
		$coded = static function ( ?int $ends ) use ( $ended ): void {
			$fresh = new \WC_Coupon( $ended->get_id() );
			$fresh->set_date_expires( $ends );
			$fresh->save();
		};
		// Once for each customer, and this email has used it: WooCommerce finds that only while it places the order, after
		// our own check, and takes the code off itself.
		$email = '';
		$used = static function ( bool $spent ) use ( $ended, &$email ): void {
			$fresh = new \WC_Coupon( $ended->get_id() );
			$fresh->set_usage_limit_per_user( $spent ? 1 : 0 );
			$fresh->save();
			if ( $spent ) {
				$fresh->increase_usage_count( $email );
				return;
			}
			delete_post_meta( $ended->get_id(), '_used_by' );
			$fresh->set_usage_count( 0 );
			$fresh->save();
		};
		$changes = array(
			'a price raised'          => static fn () => $priced( '130' ),
			'an item unpublished'     => static fn () => $priced( '100', 'draft' ),
			'a delivery cost changed' => static fn () => $rated( '75' ),
			'a discount gone'         => static fn () => $coded( time() - DAY_IN_SECONDS ),
			'a code already used'     => static fn () => $used( true ),
		);
		$shown_total = static fn ( array $review ): float => (int) ( $review['cart']['totals']['total_price'] ?? 0 ) / 10 ** (int) ( $review['cart']['totals']['currency_minor_unit'] ?? 0 );
		foreach ( array( 'script', 'no script' ) as $way ) {
			foreach ( $changes as $what => $change ) {
				$unlimit( true );
				$email = $tag . '-' . substr( md5( $way . $what ), 0, 8 ) . '@example.invalid';
				$jar = array();
				foreach ( array( $product, $extra ) as $item ) {
					$jar = $jar_of( $jar, wp_remote_post( add_query_arg( 'add-to-cart', $item->get_id(), home_url( '/' ) ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $jar, 'body' => array() ) ) ); // storefront-guard: exempt, the add to cart handler answers with a redirect, not a page.
				}
				$form( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + array_replace( $address, array( 'email' => $email, 'phone' => $phone_of( $email ) ) ) );
				$form( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) );
				$form( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => CheckoutPayment::COD ) );
				if ( in_array( $what, array( 'a discount gone', 'a code already used' ), true ) ) {
					$cart_now = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ), null, array(), $jar );
					$applied = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/apply-coupon' ), array( 'code' => $ended->get_code() ), array( 'Nonce' => sign_in_header( $cart_now, 'nonce' ) ), $jar );
					$jar = $jar_of( $jar, $applied );
					$check( 0 < (int) ( $applied['data']['totals']['total_discount'] ?? 0 ), "[HTTP] FR-004 $way, $what: the code took its discount before Review ({$applied['status']})" );
				}
				// What Review shows: the page's own request, and without a script the mark the page itself prints.
				$reviewed = static function () use ( &$jar, $way, $page_mark ): array {
					$printed = 'script' === $way ? array() : array( 'mark' => $page_mark() );
					return $printed + sign_in_review( array(), $jar );
				};
				// Place order with the mark of a Review: the page's request, or the form's post. The answer's status and body.
				$press = static function ( array $review ) use ( &$jar, $way, $form ): array {
					if ( 'script' !== $way ) {
						return array( $form( array( '_mizzey_place' => wp_create_nonce( CheckoutPayment::PLACE ), 'terms' => 'yes', ReviewMark::KEY => $review['mark'] ) ), array() );
					}
					$nonce_now = sign_in_header( sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ), null, array(), $jar ), 'nonce' );
					$sent = array(
						'billing_address'  => $review['cart']['billing_address'] ?? array(),
						'shipping_address' => $review['cart']['shipping_address'] ?? array(),
						'payment_method'   => CheckoutPayment::COD,
						'payment_data'     => array( array( 'key' => CheckoutPayment::TERMS, 'value' => 'yes' ), array( 'key' => ReviewMark::KEY, 'value' => $review['mark'] ) ),
					);
					$answer = sign_in_json( 'POST', rest_url( 'wc/store/v1/checkout' ), $sent, array( 'Nonce' => $nonce_now, 'X-Mizzey-Checkout' => '1' ), $jar );
					return array( $answer['status'], (array) $answer['data'] );
				};
				$before = $reviewed();
				$change();
				if ( 'script' !== $way ) {
					// Refused for the terms alone, after the change: the page it comes back as keeps the mark that was sent, so the
					// press that follows still says the order changed.
					$early = $form( array( '_mizzey_place' => wp_create_nonce( CheckoutPayment::PLACE ), ReviewMark::KEY => $before['mark'] ) );
					$check( 303 !== $early && $before['mark'] === $printed_mark( $page ), "[HTTP] FR-004 $way, $what: refused for the terms, the page keeps the mark that was sent ($early)" );
				}
				[ $status, $body ] = $press( $before );
				if ( 'script' !== $way ) {
					$new = $printed_mark( $page );
					$check( '' !== $new && $before['mark'] !== $new, "[HTTP] FR-004 $way, $what: the page that says the order changed has a new mark" );
				}
				$none = array() === $orders_for( $email );
				foreach ( sign_in_orders_for( $email ) as $id ) {
					$s->track_order( (int) $id );
					$none = $none && ! OrderStock::active( wc_get_order( $id ) );
				}
				$held = (int) wc_get_held_stock_quantity( wc_get_product( $extra->get_id() ) );
				$check( 409 === $status && ( 'script' !== $way || ( ( 'a code already used' === $what ? 'woocommerce_rest_cart_coupon_errors' : 'mizzey_checkout_changed' ) === ( $body['code'] ?? '' ) && 'changed' === ( $body['mizzey_checkout']['state'] ?? '' ) ) ), "[HTTP] FR-004 $way, $what after Review: Place order says the order changed ($status " . ( $body['code'] ?? '' ) . ')' );
				$check( $none && 0 === $held, "[HTTP] FR-004 $way, $what: no order to pay and no stock held ($held)" );
				$after = $reviewed();
				[ $status, $body ] = $press( $after );
				$ids = $orders_for( $email );
				$made_now = wc_get_order( (int) ( $ids[0] ?? 0 ) );
				$check( '' !== $before['mark'] && $before['mark'] !== $after['mark'] && ( 'script' === $way ? 200 : 303 ) === $status && 1 === count( $ids ) && $made_now && abs( (float) $made_now->get_total() - $shown_total( $after ) ) < 0.005 && $shown_total( $before ) !== $shown_total( $after ), "[HTTP] FR-004 $way, $what: placed again, one order at the total Review then showed (" . $shown_total( $before ) . ' then ' . $shown_total( $after ) . ', order ' . ( $made_now ? $made_now->get_total() : 'none' ) . ", $status " . ( $body['code'] ?? '' ) . ')' );
				$priced( '100' );
				$rated( '60' );
				$coded( null );
				$used( false );
			}
		}

		$unlimit( true );
		// The browser: checkout-payment.cjs on a local test site.
		if ( ! is_local_test_site() ) {
			$check( false, 'the browser part needs a local test site' );
			return false;
		}
		// A code the browser applies and removes in place (S8), gone again after the run.
		$coupon = new \WC_Coupon( (int) wc_get_coupon_id_by_code( 't165-focus' ) );
		$coupon->set_code( 't165-focus' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 10 );
		$coupon->save();
		// N8: a guest whose card payment failed, at the shared checkout limit, presses Try again (the browser part): the
		// refusal is said in place, and the press is sent once. Primed at the limit, the request is refused before any
		// payment page is asked for.
		$retry_jar = $jar_of( array(), wp_remote_post( add_query_arg( 'add-to-cart', $product->get_id(), home_url( '/' ) ), array( 'timeout' => 60, 'redirection' => 0, 'body' => array() ) ) ); // storefront-guard: exempt, the add to cart handler answers with a redirect, not a page.
		$retry_order = wc_create_order( array( 'status' => 'pending' ) );
		$retry_order->set_billing_email( "{$tag}-retry@example.invalid" );
		$retry_order->set_payment_method( PayTabsProvider::ID );
		$retry_order->add_product( $product, 1 );
		$retry_order->calculate_totals();
		$retry_order->save();
		$retry_order->update_status( 'failed' );
		$s->track_order( $retry_order->get_id() );
		$retry_key = 'checkout_address_' . substr( wp_hash( 'checkout|' . $session_of( $retry_jar ) ), 0, 24 );
		WindowCounter::forget( $retry_key );
		for ( $i = 0; $i < CheckoutAddress::LIMIT; $i++ ) {
			WindowCounter::raise( $retry_key, time(), 10 * MINUTE_IN_SECONDS );
		}
		$retry_cookies = array();
		foreach ( $retry_jar as $name => $value ) {
			$retry_cookies[] = array( 'name' => (string) $name, 'value' => (string) $value, 'domain' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'path' => '/' );
		}
		// The card return page at the real order received address (slice 4 draws it there): the page, the Try again post,
		// its answer and the script are the real ones.
		// Two signed-in shoppers brought to Review over HTTP, for the recorded-consent checks: one whose consent matches the
		// current versions, one whose consent names an older terms page.
		$signed = array( 'review' => add_query_arg( 'step', 'review', $checkout ) );
		$was_user = get_current_user_id();
		foreach ( array( 'recorded' => $versions, 'stale' => array( 'terms' => $terms_page . '@2000-01-01 00:00:00' ) + $versions ) as $kind => $consent ) {
			$shopper = (int) wp_insert_user( array( 'user_login' => "$tag-$kind", 'user_email' => "$tag-$kind@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer', 'first_name' => 'Mona', 'last_name' => 'Adel' ) );
			$s->track_user( $shopper );
			update_user_meta( $shopper, RegistrationForm::CONSENT_META, $consent );
			$expiry = time() + HOUR_IN_SECONDS;
			$token = \WP_Session_Tokens::get_instance( $shopper )->create( $expiry );
			$auth_jar = array();
			foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $scheme ) {
				$auth_jar[ $name ] = wp_generate_auth_cookie( $shopper, $expiry, $scheme, $token );
			}
			$jar = $jar_of( $auth_jar, wp_remote_post( add_query_arg( 'add-to-cart', $product->get_id(), home_url( '/' ) ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $auth_jar, 'body' => array() ) ) ); // storefront-guard: exempt, the add to cart handler answers with a redirect, not a page.
			// The step forms' nonces belong to the shopper and the shopper's session.
			wp_set_current_user( $shopper );
			$_COOKIE[ LOGGED_IN_COOKIE ] = $auth_jar[ LOGGED_IN_COOKIE ];
			$form( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + array_replace( $address, array( 'email' => "$tag-$kind@example.invalid", 'phone' => $phone_of( "$tag-$kind@example.invalid" ) ) ) );
			$form( array( '_mizzey_shipping' => wp_create_nonce( CheckoutShipping::NONCE ), 'rate' => $rate ) );
			$form( array( '_mizzey_payment' => wp_create_nonce( CheckoutPayment::NONCE ), 'method' => CheckoutPayment::COD ) );
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
			wp_set_current_user( $was_user );
			$signed[ $kind ] = array();
			foreach ( $jar as $name => $value ) {
				$signed[ $kind ][] = array( 'name' => (string) $name, 'value' => (string) $value, 'domain' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'path' => '/' );
			}
		}
		// 070 FR-007: a phone with three open cash orders, the recommended number. The browser gives an email of its own.
		sign_in_keep_option( $s, LimitSettings::OPTION );
		delete_option( LimitSettings::OPTION );
		$open_phone = '0' . $phone_of( "$tag-open@example.invalid" );
		for ( $i = 0; $i < 3; $i++ ) {
			$open = wc_create_order();
			$s->track_order( $open->get_id() );
			$open->set_billing_phone( $open_phone );
			$open->set_billing_email( "$tag-open@example.invalid" );
			$open->set_payment_method( CheckoutPayment::COD );
			$open->save();
			$open->update_status( 'processing' );
		}
		$plan = array( 'run' => $tag, 'open' => $open_phone, 'rest' => rest_url( 'wc/store/v1/cart' ), 'state' => 'EG-02', 'city' => 'Abu Yousef', 'coupon' => 'T165-FOCUS', 'cod' => CheckoutPayment::COD, 'retry' => array( 'url' => $retry_order->get_checkout_order_received_url(), 'cookies' => $retry_cookies ), 'signed' => $signed );
		foreach ( array( 'en', 'ar' ) as $lang ) {
			do_action( 'wpml_switch_language', $lang );
			switch_to_locale( 'ar' === $lang ? 'ar' : 'en_US' );
			$plan[ $lang ] = array(
				'refused'  => array( 'another' => OrderLimits::codMessage( OrderLimits::NO, true ), 'alone' => OrderLimits::codMessage( OrderLimits::NO, false ) ),
				'product'  => (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', true, $lang ),
				'checkout' => (string) apply_filters( 'wpml_permalink', wc_get_checkout_url(), $lang ),
				'district' => (string) ( CheckoutAddress::choices( 'EG-02', 'Abu Yousef' )['district']['Abu Yousef'] ?? 'Abu Yousef' ),
			);
			restore_previous_locale();
		}
		do_action( 'wpml_switch_language', 'en' );
		$check( $plan['en']['refused'] !== $plan['ar']['refused'], 'the refused cash sentence is translated' );
		$file = wp_tempnam( 't165-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/checkout-payment.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		unlink( $file );
		wp_delete_post( $coupon->get_id(), true );
		foreach ( $out as $line ) {
			$s->note( $line );
		}
		$check( 0 === $code && in_array( '8 combinations passed', $out, true ), 'the browser: 8 combinations' );
		$check( in_array( '2 no-script checks passed', $out, true ), 'the browser without script: a refused post comes back on its step, its sentence shown (Chromium and WebKit)' );
		$check( in_array( '2 refused retries said in place', $out, true ) && CheckoutAddress::LIMIT === WindowCounter::read( $retry_key, time(), 10 * MINUTE_IN_SECONDS )['count'], 'N8 a refused Try again is said in place, without a page load, sent once (Chromium and WebKit); the shared limit is left where it was, at its ceiling' );
		$check( in_array( '2 recorded-consent checks passed', $out, true ), 'a signed-in shopper with consent recorded for the current versions ticks the box directly, the links still open the popup; consent for an older terms page needs the popup (Chromium and WebKit)' );
		$check( in_array( '4 refused-cash checks passed', $out, true ), '070 FR-007 a phone with three open cash orders: Continue on Address brings the Payment step in place, cash dimmed with the sentence (Chromium and WebKit, English and Arabic)' );
		WindowCounter::forget( $retry_key );
		// SF1: the Place order answers lost in the browser made real cash orders; they go with the run.
		foreach ( array( 'en', 'ar' ) as $lang ) {
			foreach ( array( 390, 1440 ) as $width ) {
				$orders_for( "{$tag}-{$lang}{$width}@example.com" );
			}
		}

		return $ok;
	}
);
