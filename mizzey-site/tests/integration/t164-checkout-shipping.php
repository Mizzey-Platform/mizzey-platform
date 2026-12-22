<?php
/** Spec 074 slice 2: delivery, the order summary, the code and the note. Run through run.py --only t164 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartLimits;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\CheckoutShipping;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't164-checkout-shipping', '074 slice 2: the Shipping step, the order summary, the code and the note' ),
	static function ( Scenario $s ): bool {
		global $sitepress;
		do_action( 'wpml_switch_language', 'en' );
		wc_load_cart();
		$ok = true;
		$check = static function ( bool $pass, string $line ) use ( $s, &$ok ): void {
			$s->note( ( $pass ? 'ok   ' : 'FAIL ' ) . $line );
			$ok = $ok && $pass;
		};
		// The runner skips the theme; load the checkout page's parts as t159 does for the cart.
		foreach ( array( 'icons', 'components', 'header', 'footer', 'compact-footer', 'cart-page', 'checkout-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes', 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_calc_taxes' => 'no' ) );
		$tag = 't164-' . wp_rand( 100000, 999999 );
		$product = $s->simple_product( "$tag Serum", '300', null );
		$sitepress->make_duplicate( $product->get_id(), 'ar' );
		$product_ar = (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' );
		$s->track_post( $product_ar );

		// Egypt: Standard 60 with its estimate, Express 120, free from EGP 1,000; one far governorate: a zone with no method.
		$states = (array) WC()->countries->get_states( 'EG' );
		$far = (string) array_key_last( array_diff_key( $states, array( 'EG-02' => '' ) ) );
		$egypt = new \WC_Shipping_Zone();
		$egypt->set_zone_name( "$tag Egypt" );
		$egypt->set_zone_order( 1 );
		$egypt->add_location( 'EG', 'country' );
		$egypt->save();
		$aswan = new \WC_Shipping_Zone();
		$aswan->set_zone_name( "$tag Far" );
		$aswan->set_zone_order( 0 );
		$aswan->add_location( "EG:$far", 'state' );
		$aswan->save();
		$zones = array( $egypt, $aswan );
		$standard = $egypt->add_shipping_method( 'flat_rate' );
		$express = $egypt->add_shipping_method( 'flat_rate' );
		$free = $egypt->add_shipping_method( 'free_shipping' );
		$options = array(
			"woocommerce_flat_rate_{$standard}_settings" => array( 'enabled' => 'yes', 'title' => 'Standard delivery', 'cost' => '60', 'tax_status' => 'none', 'mizzey_estimate_en' => '2 to 4 days', 'mizzey_estimate_ar' => 'من 2 إلى 4 أيام' ),
			"woocommerce_flat_rate_{$express}_settings" => array( 'enabled' => 'yes', 'title' => 'Express delivery', 'cost' => '120', 'tax_status' => 'none', 'mizzey_estimate_en' => 'next working day', 'mizzey_estimate_ar' => 'يوم العمل التالي' ),
			"woocommerce_free_shipping_{$free}_settings" => array( 'enabled' => 'yes', 'title' => 'Free delivery', 'requires' => 'min_amount', 'min_amount' => '1000', 'ignore_discounts' => 'no' ),
		);
		foreach ( $options as $name => $value ) {
			update_option( $name, $value );
		}
		$s->on_finish( static function () use ( $zones, $options ) {
			foreach ( $zones as $zone ) {
				$zone->delete();
			}
			foreach ( array_keys( $options ) as $name ) {
				delete_option( $name );
			}
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		} );
		foreach ( \WC_Shipping_Zones::get_zones() as $existing ) {
			if ( ! in_array( (int) $existing['id'], array( $egypt->get_id(), $aswan->get_id() ), true ) ) {
				$moved = new \WC_Shipping_Zone( (int) $existing['id'] );
				$order = $moved->get_zone_order();
				$moved->set_zone_order( $order + 1000 );
				$moved->save();
				$s->on_finish( static function () use ( $moved, $order ) { $moved->set_zone_order( $order ); $moved->save(); } );
			}
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$customer = WC()->customer;
		$s->on_finish( static function () {
			WC()->cart->empty_cart( false );
			WC()->cart->remove_coupons();
			WC()->session->set( CheckoutShipping::NOTE, null );
		} );
		$cart = WC()->cart;
		$cart->empty_cart( false );
		$cart->add_to_cart( $product->get_id(), 1 );
		$refresh = static function () use ( $cart ): void {
			WC()->session->set( 'shipping_for_package_0', null );
			$cart->calculate_shipping();
			$cart->calculate_totals();
		};

		// Amounts are checked as read: the tags out, the no-break space a space.
		$text = static fn ( string $html ): string => (string) preg_replace( '/\s+/u', ' ', str_replace( "\u{00A0}", ' ', html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) );
		// No address yet: Shipping waits for the governorate and Delivery is not guessed.
		foreach ( array( 'state', 'city', 'address_1' ) as $part ) {
			$customer->{"set_shipping_$part"}( '' );
		}
		$customer->set_shipping_country( 'EG' );
		$refresh();
		$waiting = CheckoutShipping::options();
		$check( 'waiting' === $waiting['state'] && array() === $waiting['methods'], 'no address: the step waits for the governorate' );
		$summary = \MizzeySite\Theme\Checkout\summary( $cart );
		$check( str_contains( $summary, 'After the delivery address' ) && str_contains( $summary, 'Delivery is added once the delivery address is known.' ), 'no address: Delivery reads "After the delivery address", no guessed charge' );

		// An address: the methods for its zone, each with its cost and estimate, the cheapest chosen.
		$address = array(
			'full_name' => 'Mona Adel', 'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'place' => 'apartment', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3',
			'apartment' => '8', 'landmark' => '', 'phone' => '1001234567', 'email' => 'mona@example.com',
		);
		$placed = CheckoutAddress::submit( array( '_mizzey_checkout' => wp_create_nonce( CheckoutAddress::NONCE ) ) + $address );
		$check( 200 === $placed['status'] && 'shipping' === CheckoutAddress::step(), 'the Address step completes: ' . wp_json_encode( $placed['body']['message'] ?? '' ) );
		$refresh();
		$listed = CheckoutShipping::options();
		$names = array_column( $listed['methods'], 'name' );
		$check( 'methods' === $listed['state'] && array( 'Standard delivery', 'Express delivery' ) === $names, 'methods_listed: Standard and Express for the address: ' . implode( ', ', $names ) );
		$check( 60.0 === $listed['methods'][0]['cost'] && 120.0 === $listed['methods'][1]['cost'] && null === $listed['methods'][0]['was'], 'each method carries its cost' );
		$check( 'Estimated 2 to 4 days, free on orders over EGP 1,000' === $text( $listed['methods'][0]['estimate'] ), 'with_delivery_estimate: Standard says its estimate and the free rule: ' . $listed['methods'][0]['estimate'] );
		$check( 'Estimated next working day' === $listed['methods'][1]['estimate'], 'Express says its own estimate' );
		$check( 1 === count( array_filter( array_column( $listed['methods'], 'chosen' ) ) ), 'exactly one method is chosen' );
		$panel = \MizzeySite\Theme\Checkout\shipping( true );
		$check( str_contains( $panel, 'role="radiogroup"' ) && 2 === substr_count( $panel, 'type="radio"' ) && str_contains( $panel, 'Continue to payment' ), 'the step draws a radio card for each method and Continue to payment' );

		// The totals the server computes: lines, Subtotal, Delivery, Total, the same in the summary and the bar.
		$rate = $listed['methods'][1]['id'];
		$nonce = wp_create_nonce( CheckoutShipping::NONCE );
		$chose = CheckoutShipping::submit( array( '_mizzey_shipping' => $nonce, 'rate' => $rate, 'note' => '' ) );
		$refresh();
		$check( 200 === $chose['status'] && str_contains( (string) $chose['body']['url'], 'step=payment' ) && $rate === ( WC()->session->get( 'chosen_shipping_methods' )[0] ?? '' ), 'Continue to payment keeps the chosen method and moves to Payment' );
		$summary = \MizzeySite\Theme\Checkout\summary( $cart );
		$check( 420.0 === (float) $cart->get_total( 'edit' ) && str_contains( $text( $summary ), 'EGP 420' ) && str_contains( $text( $summary ), 'EGP 300' ) && str_contains( $text( $summary ), 'EGP 120' ), 'the summary shows Subtotal 300, Delivery 120 and Total 420 as the server works them out' );
		$check( str_contains( $summary, "$tag Serum" ) && str_contains( $summary, 'Qty 1' ), 'the summary lists each line with its quantity' );
		$bar = \MizzeySite\Theme\Checkout\bar( $cart );
		$check( str_contains( $text( $bar ), 'EGP 420' ) && str_contains( $bar, 'Finish the steps to place your order.' ), 'the phone bar shows the same total and why Place order waits' );
		$check( str_contains( $text( \MizzeySite\Theme\Checkout\disclosure( $cart ) ), 'Order summary, 1 item' ), 'the phone disclosure counts units and shows the total' );

		// The server checks match the page: a method not offered, a wrong nonce, the limit.
		$wrong = CheckoutShipping::submit( array( '_mizzey_shipping' => $nonce, 'rate' => 'flat_rate:999999' ) );
		$check( 400 === $wrong['status'] && 'Choose a delivery option.' === ( $wrong['body']['message'] ?? '' ), 'a method this address does not have is refused' );
		$forged = CheckoutShipping::submit( array( '_mizzey_shipping' => 'nope', 'rate' => $rate ) );
		$check( 403 === $forged['status'], 'a wrong nonce is refused' );
		WindowCounter::forget( CheckoutAddress::key() );
		$last = null;
		for ( $i = 0; $i <= CheckoutAddress::LIMIT; $i++ ) {
			$last = CheckoutShipping::submit( array( '_mizzey_shipping' => $nonce, 'rate' => $rate ) );
		}
		$check( 429 === $last['status'] && (int) ( $last['headers']['Retry-After'] ?? 0 ) > 0, 'Continue to payment shares the checkout limit: 429 with Retry-After' );
		WindowCounter::forget( CheckoutAddress::key() );
		WindowCounter::forget( CheckoutAddress::key( true ) );

		// The note (the owner's ruling of 14 December 2026): not on Shipping; kept, cleaned, never cut (070 FR-011), and on the order once.
		$check( ! str_contains( \MizzeySite\Theme\Checkout\shipping( true ), 'name="note"' ) && ! str_contains( \MizzeySite\Theme\Checkout\shipping( true ), 'Order notes' ), 'the Shipping step carries no note card' );
		$long = '<b>Ring twice</b> ' . str_repeat( 'a', 1200 );
		CheckoutShipping::keep( $long );
		$check( '' === CheckoutShipping::note(), 'FR-011 a note over ' . CheckoutShipping::NOTE_MAX . ' characters is not kept and not cut' );
		CheckoutShipping::keep( "Floor <3, ring\r\ntwice" );
		$check( str_contains( CheckoutShipping::note(), '3, ring' ) && str_contains( CheckoutShipping::note(), 'twice' ), 'FR-011 a note with one "<" is kept, not lost (' . CheckoutShipping::note() . ')' );
		$long = '<b>Ring twice</b> ' . str_repeat( 'a', CheckoutShipping::NOTE_MAX - 11 );
		CheckoutShipping::keep( $long );
		$note = CheckoutShipping::note();
		$check( str_starts_with( $note, 'Ring twice' ) && ! str_contains( $note, '<b>' ) && CheckoutShipping::NOTE_MAX === mb_strlen( $note ), 'the note is kept without markup, up to ' . CheckoutShipping::NOTE_MAX );
		$check( str_contains( \MizzeySite\Theme\Checkout\note(), 'Ring twice' ) && str_contains( \MizzeySite\Theme\Checkout\note(), 'Anything the courier should know?' ) && str_contains( \MizzeySite\Theme\Checkout\note(), 'for="mizzey-checkout-note"' ), 'note_entered: the drawn label and field show the kept note, with its drawn placeholder' );
		$order = wc_create_order();
		CheckoutShipping::toOrder( $order );
		$check( str_starts_with( $order->get_customer_note(), 'Ring twice' ), 'a checkout that sent no note takes the kept one' );
		$order->delete( true );
		// Place order sends customer_note: kept first (hold), then the order takes the cleaned copy, once; empty clears.
		$sent = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$sent->set_param( 'customer_note', "  <i>Leave it</i> at the door\n  " );
		$order = wc_create_order();
		$order->set_customer_note( 'raw copy' );
		CheckoutShipping::hold( $order, $sent );
		CheckoutShipping::toOrder( $order, $sent );
		$check( 'Leave it at the door' === $order->get_customer_note() && 'Leave it at the door' === CheckoutShipping::note(), 'the sent note replaces the raw copy, cleaned: "' . $order->get_customer_note() . '"' );
		$sent->set_param( 'customer_note', '' );
		CheckoutShipping::hold( $order, $sent );
		CheckoutShipping::toOrder( $order, $sent );
		$check( '' === $order->get_customer_note() && '' === CheckoutShipping::note() && str_contains( \MizzeySite\Theme\Checkout\note(), '></textarea>' ), 'an emptied note clears it, and the field is empty' );
		// Placed: the next checkout in this session starts without a note.
		CheckoutShipping::keep( 'Ring twice' );
		CheckoutShipping::placed( $order );
		$check( '' === CheckoutShipping::note() && str_contains( \MizzeySite\Theme\Checkout\note(), '></textarea>' ), 'once an order is placed the kept note is cleared, so the next checkout starts empty' );
		$order->delete( true );

		// No script: the post continues to Payment; a refused one stays with its message.
		$after = CheckoutShipping::noscript( array( '_mizzey_shipping' => $nonce, 'rate' => $rate ) );
		$check( is_string( $after ) && str_contains( $after, 'step=payment' ), 'without script Continue to payment continues to Payment' );
		$check( null === CheckoutShipping::noscript( array( '_mizzey_shipping' => $nonce, 'rate' => '' ) ), 'without script a missing method stays on Shipping' );

		// Free delivery: over EGP 1,000 Standard reads Free with its fee struck, and Delivery is Free.
		$cart->set_quantity( array_key_first( $cart->get_cart() ), 4 );
		$refresh();
		$freed = CheckoutShipping::options();
		$first = $freed['methods'][0] ?? array();
		$check( 'Standard delivery' === ( $first['name'] ?? '' ) && 0.0 === ( $first['cost'] ?? -1 ) && 60.0 === ( $first['was'] ?? null ) && str_starts_with( (string) ( $first['id'] ?? '' ), 'free_shipping:' ), 'free_shipping_applied: Standard is free with EGP 60 struck' );
		$check( 2 === count( $freed['methods'] ) && 'Free shipping applies to this order: free delivery on orders over EGP 1,000.' === $text( $freed['free'] ), 'the free rule is said once under the methods' );
		$check( true === CheckoutShipping::offered( $first['id'] ), 'the free method is one the server accepts' );
		// The summary's sentence is this zone's rule, and is left out while a paid delivery is chosen beside the free one.
		$summary = static fn (): string => $text( \MizzeySite\Theme\Checkout\delivery()[2] );
		$chosen = WC()->session->get( 'chosen_shipping_methods' );
		WC()->session->set( 'chosen_shipping_methods', array( $first['id'] ) );
		$rule = $summary();
		WC()->session->set( 'chosen_shipping_methods', array( $freed['methods'][1]['id'] ?? '' ) );
		$paid = $summary();
		WC()->session->set( 'chosen_shipping_methods', $chosen );
		$check( 'Free delivery on orders over EGP 1,000' === $rule && '' === $paid, "the summary's sentence is the zone's own rule, and is left out beside a paid delivery (\"$rule\", \"$paid\")" );

		// The code, in place through 072's Store API route, with this page's summary in the answer.
		$coupons = array();
		$coupon = static function ( string $name, array $props = array() ) use ( &$coupons, $tag ): string {
			$c = new \WC_Coupon();
			$c->set_code( strtolower( "{$tag}{$name}" ) );
			$c->set_props( $props + array( 'discount_type' => 'fixed_cart', 'amount' => 100 ) );
			$c->save();
			$coupons[] = $c->get_id();
			return $c->get_code();
		};
		$code_keys = array();
		foreach ( array( 'session' => WC()->session->get_customer_id(), 'address' => $_SERVER['REMOTE_ADDR'] ?? '' ) as $kind => $identity ) {
			foreach ( array( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ) as $window ) {
				$code_keys[] = CartLimits::key( "code_{$kind}_{$window}", (string) $identity );
			}
		}
		$s->on_finish( static function () use ( &$coupons, $code_keys ) {
			foreach ( $coupons as $id ) {
				wp_delete_post( $id, true );
			}
			foreach ( $code_keys as $key ) {
				WindowCounter::forget( $key );
			}
		} );
		$send = static function ( string $route, array $params ) {
			$r = new \WP_REST_Request( 'POST', '/wc/store/v1/cart/' . $route );
			$r->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
			$r->set_header( 'X-Mizzey-Checkout', '1' );
			$r->set_body_params( $params );
			return rest_do_request( $r );
		};
		$cart->set_quantity( array_key_first( $cart->get_cart() ), 1 );
		$refresh();
		// Back under EGP 1,000 the methods change, so WooCommerce chooses the first one again: the bar follows the cart.
		$before = (float) $cart->get_total( 'edit' );
		$good = $coupon( 'save' );
		$applied = $send( 'apply-coupon', array( 'code' => $good ) );
		$html = (string) ( $applied->get_data()['mizzey_checkout']['summary'] ?? '' );
		$check( 200 === $applied->get_status() && str_contains( $html, 'Code applied' ) && str_contains( $html, 'Remove code ' . strtoupper( $good ) ) && str_contains( $text( $html ), '−EGP 100' ), 'coupon_applied: the answer carries the chip, its named remove and the discount row' );
		$check( $before > 100.0 && str_contains( $text( (string) ( $applied->get_data()['mizzey_checkout']['bar'] ?? '' ) ), $text( CheckoutShipping::amount( $before - 100 ) ) ), 'every total changes together: the bar reads ' . $text( CheckoutShipping::amount( $before - 100 ) ) );
		$removed = $send( 'remove-coupon', array( 'code' => $good ) );
		$check( 200 === $removed->get_status() && array() === $cart->get_applied_coupons() && ! str_contains( (string) ( $removed->get_data()['mizzey_checkout']['summary'] ?? '' ), 'Code applied' ), 'Remove works in place' );
		$expired = $send( 'apply-coupon', array( 'code' => $coupon( 'old', array( 'date_expires' => time() - DAY_IN_SECONDS ) ) ) );
		$check( 400 === $expired->get_status() && 'This code has expired. Your total has not changed.' === ( $expired->get_data()['message'] ?? '' ), 'coupon_invalid: 072\'s sentence, the total unchanged' );
		foreach ( $code_keys as $key ) {
			WindowCounter::forget( $key );
		}
		$limited = null;
		for ( $i = 0; $i < 12; $i++ ) {
			$limited = $send( 'apply-coupon', array( 'code' => "{$tag}wrong{$i}" ) );
		}
		$check( 429 === $limited->get_status() && (int) ( $limited->get_headers()['Retry-After'] ?? 0 ) > 0, 'guessing codes from the checkout meets 072\'s limit' );
		// A rate change in place answers with the summary too (072's limits cover it).
		$moved = $send( 'select-shipping-rate', array( 'package_id' => 0, 'rate_id' => $listed['methods'][0]['id'] ) );
		$check( in_array( $moved->get_status(), array( 200, 429 ), true ) && ( 429 === $moved->get_status() || str_contains( $text( (string) ( $moved->get_data()['mizzey_checkout']['summary'] ?? '' ) ), 'EGP 360' ) ), 'a method change answers with the totals worked out again' );
		foreach ( $code_keys as $key ) {
			WindowCounter::forget( $key );
		}

		// No method for the zone: the notice, Delivery Not available, and Payment closed.
		$customer->set_shipping_state( $far );
		$customer->save();
		$refresh();
		$none = CheckoutShipping::options();
		$check( 'none' === $none['state'] && array() === $none['methods'], 'no_method_for_zone: the far governorate has no method' );
		$drawn = \MizzeySite\Theme\Checkout\shipping( true );
		$check( str_contains( $drawn, 'We can’t deliver to this address yet.' ) && str_contains( $drawn, 'There’s no delivery option for ' . $states[ $far ] ) && str_contains( $drawn, 'Contact us' ) && ! str_contains( $drawn, 'Continue to payment' ), 'no_method_for_zone: the notice and Contact us, no Continue' );
		$check( str_contains( \MizzeySite\Theme\Checkout\summary( $cart ), 'Not available' ), 'the summary says Delivery is not available' );
		$check( 400 === CheckoutShipping::submit( array( '_mizzey_shipping' => $nonce, 'rate' => $rate ) )['status'], 'Continue to payment is refused with no method' );

		// US2.2 and the board's summary lines (C1 terms_unticked): the options under the name, the price of one when
		// the line holds more than one ("EGP 1,750 each"), and the struck old price of a line on offer.
		$option = static function ( $data, $line ) { return array_merge( (array) $data, array( array( 'key' => 'Size', 'value' => '24 oz' ) ) ); };
		add_filter( 'woocommerce_get_item_data', $option, 10, 2 );
		$plain = \MizzeySite\Theme\Checkout\summary( $cart );
		$product->set_sale_price( '250' );
		$product->save();
		$key = (string) array_key_first( $cart->get_cart() );
		$cart->set_quantity( $key, 2, false );
		foreach ( $cart->get_cart() as $k => $item ) {
			$cart->cart_contents[ $k ]['data'] = wc_get_product( $product->get_id() );
		}
		$refresh();
		$offer = $text( \MizzeySite\Theme\Checkout\summary( $cart ) );
		remove_filter( 'woocommerce_get_item_data', $option, 10 );
		$product->set_sale_price( '' );
		$product->save();
		$cart->set_quantity( $key, 1, false );
		foreach ( $cart->get_cart() as $k => $item ) {
			$cart->cart_contents[ $k ]['data'] = wc_get_product( $product->get_id() );
		}
		$refresh();
		$check( str_contains( $plain, 'mizzey-checkout__line-options' ) && str_contains( $text( $plain ), '24 oz' ) && ! str_contains( $text( $plain ), 'each' ) && ! str_contains( $plain, '<s ' ), 'S10 a line shows its options under the name; one of a regular price: no "each", nothing struck' );
		$check( str_contains( $offer, 'EGP 500' ) && str_contains( $offer, 'EGP 250 each' ) && str_contains( $offer, 'Was EGP 600' ) && str_contains( $offer, 'Qty 2' ), 'S10 two on offer: the line total 500, "EGP 250 each", the struck old price 600 (' . $offer . ')' );

		// Arabic: the step's words.
		$customer->set_shipping_state( 'EG-02' );
		$customer->save();
		$refresh();
		switch_to_locale( 'ar' );
		$ar = \MizzeySite\Theme\Checkout\shipping( true ) . \MizzeySite\Theme\Checkout\summary( $cart );
		restore_previous_locale();
		$check( ! str_contains( $ar, 'Continue to payment' ) && ! str_contains( $ar, 'Order summary' ) && ! str_contains( $ar, 'Shipping method' ), 'Arabic: the step and the summary are translated' );

		// The browser: checkout-shipping.cjs on mizzey.local.
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$check( false, 'the browser part needs mizzey.local' );
			return false;
		}
		$plan = array( 'rest' => rest_url( 'wc/store/v1/cart' ), 'code' => $good, 'state' => 'EG-02', 'city' => 'Abu Yousef' );
		foreach ( array( 'en' => $product->get_id(), 'ar' => $product_ar ) as $lang => $id ) {
			do_action( 'wpml_switch_language', $lang );
			$plan[ $lang ] = array(
				'product'  => $id,
				'checkout' => (string) apply_filters( 'wpml_permalink', wc_get_checkout_url(), $lang ),
				'district' => (string) ( CheckoutAddress::choices( 'EG-02', 'Abu Yousef' )['district']['Abu Yousef'] ?? 'Abu Yousef' ),
			);
		}
		do_action( 'wpml_switch_language', 'en' );
		// The browser's requests come from this machine's own address, whose code and checkout counters outlive a run
		// (the hour window): each run starts the browser with them cleared, the real limits unchanged.
		$address = $_SERVER['REMOTE_ADDR'] ?? null;
		foreach ( array( '127.0.0.1', '::1' ) as $local ) {
			$_SERVER['REMOTE_ADDR'] = $local;
			WindowCounter::forget( CheckoutAddress::key( true ) );
			foreach ( array( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ) as $window ) {
				WindowCounter::forget( CartLimits::key( "code_address_{$window}", \MizzeySite\Security\RecoveryLimiter::address() ) );
			}
		}
		if ( null === $address ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $address;
		}
		$file = wp_tempnam( 't164-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/checkout-shipping.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		unlink( $file );
		foreach ( $out as $line ) {
			$s->note( $line );
		}
		$check( 0 === $code && in_array( '8 combinations passed', $out, true ), 'the browser: 8 combinations' );

		return $ok;
	}
);
