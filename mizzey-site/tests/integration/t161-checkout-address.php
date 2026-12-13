<?php
/** Spec 074 slice 1. Run through run.py --only t161 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Account\AddressBook;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't161-checkout-address', '074 slice 1: the Address step, guest and signed in, its checks and its limits' ),
	static function ( Scenario $s ): bool {
		do_action( 'wpml_switch_language', 'en' );
		wc_load_cart();
		$ok = true;
		$check = static function ( bool $pass, string $line ) use ( $s, &$ok ): void {
			$s->note( ( $pass ? 'ok   ' : 'FAIL ' ) . $line );
			$ok = $ok && $pass;
		};
		$good = array(
			'full_name' => 'Mona Adel', 'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'place' => 'apartment', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3',
			'apartment' => '8', 'landmark' => '', 'phone' => '1001234567', 'email' => 'mona@example.com',
		);

		// Dependent fields: the cities follow the governorate, the districts follow the city.
		$none = CheckoutAddress::choices( '', '' );
		$cities = CheckoutAddress::choices( 'EG-02', '' );
		$districts = CheckoutAddress::choices( 'EG-02', 'Abu Yousef' );
		$check( array() === $none['city'] && array() === $none['district'], 'no governorate, no cities and no districts' );
		$check( isset( $cities['city']['Abu Yousef'] ) && array() === $cities['district'], 'a governorate lists its cities only' );
		$check( isset( $districts['district']['Abu Yousef'] ), 'a city lists its districts' );

		// Every rule with its message.
		$empty = CheckoutAddress::check( array( 'place' => 'apartment' ), true );
		$fields = is_wp_error( $empty ) ? $empty->get_error_data()['fields'] : array();
		$want = array(
			'full_name' => 'Enter your full name.', 'state' => 'Choose a governorate.', 'city' => 'Choose a city.',
			'district' => 'Choose a district.', 'address_1' => 'Enter the street or compound name.',
			'building' => 'Enter the building number.', 'floor' => 'Enter the floor.', 'apartment' => 'Enter the apartment number.',
			'phone' => 'Enter a mobile number with 10 digits after +20.',
			'email' => 'Enter a valid email address, for example name@example.com.',
		);
		foreach ( $want as $field => $message ) {
			$check( ( $fields[ $field ] ?? '' ) === $message, "empty $field says: $message" );
		}
		$villa = CheckoutAddress::check( array( 'place' => 'villa', 'villa' => '', 'phone' => '10012' ) + $good, true );
		$vf = is_wp_error( $villa ) ? $villa->get_error_data()['fields'] : array();
		$check( array( 'building', 'phone' ) === array_keys( $vf ), 'a villa asks no floor or apartment' );
		$villa_street = CheckoutAddress::check( array( 'place' => 'villa', 'villa' => '9', 'address_1' => '' ) + $good, true );
		$check( is_wp_error( $villa_street ) && array( 'address_1' ) === array_keys( $villa_street->get_error_data()['fields'] ), 'a villa still asks the street or compound' );
		$office = CheckoutAddress::check( array( 'place' => 'office', 'apartment' => '' ) + $good, true );
		$check( is_wp_error( $office ) && 'Enter the office number.' === ( $office->get_error_data()['fields']['apartment'] ?? '' ) && 'Office number' === CheckoutAddress::label( 'apartment', 'office' ), 'an office asks its office number' );
		$typed = CheckoutAddress::check( array( 'district' => 'abu yousef' ) + $good, true );
		$check( is_array( $typed ) && 'Abu Yousef' === $typed['district'], 'a typed district that matches a choice is that choice' );
		$check( 'Enter the villa or house number.' === ( $vf['building'] ?? '' ), 'a villa asks its villa or house number' );
		$villa_good = CheckoutAddress::check( array( 'place' => 'villa', 'villa' => '9', 'floor' => '', 'apartment' => '' ) + $good, true );
		$check( is_array( $villa_good ) && '' === $villa_good['floor'], 'a complete villa passes' );
		$check(
			'Two fields need your attention: Villa or house number and Mobile number.' === CheckoutAddress::summary( array_keys( $vf ), 'villa' ),
			'the summary names every field, as drawn'
		);
		$stranger = CheckoutAddress::check( array( 'district' => 'Nowhere at all' ) + $good, true );
		$check( is_wp_error( $stranger ) && isset( $stranger->get_error_data()['fields']['district'] ), 'a district outside the city is refused' );
		$bad_mail = CheckoutAddress::check( array( 'email' => 'mona@' ) + $good, true );
		$check( is_wp_error( $bad_mail ) && array( 'email' ) === array_keys( $bad_mail->get_error_data()['fields'] ), 'a broken email is the only problem' );
		$signed = CheckoutAddress::check( array( 'email' => '' ) + $good, false );
		$check( is_array( $signed ) && '01001234567' === $signed['phone'] && 'Mona' === $signed['first_name'] && 'Adel' === $signed['last_name'], 'signed in, no email asked; the name and +20 number are split and kept' );

		// The guest page: Continue as guest chosen, the email asked, no saved addresses.
		wp_set_current_user( 0 );
		$guest = CheckoutAddress::page( array() );
		$check( $guest['guest'] && array() === $guest['book'] && '' === $guest['selected'], 'a guest sees the form and no saved addresses' );

		// Signed in: the default is chosen; with no default, nothing is.
		$user = wp_insert_user( array( 'user_login' => 't161-' . wp_rand( 1000, 9999 ), 'user_pass' => wp_generate_password(), 'user_email' => 't161-' . wp_rand( 1000, 9999 ) . '@example.com', 'first_name' => 'Mona', 'last_name' => 'Adel' ) );
		$s->track_user( $user );
		$book_input = array( 'first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '01001234567', 'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef', 'place' => 'apartment', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3', 'apartment' => '8' );
		$home = AddressBook::add( $user, $book_input + array( 'use_default' => '1' ) );
		$work = AddressBook::add( $user, array( 'address_1' => '2 Corniche' ) + $book_input );
		wp_set_current_user( $user );
		$page = CheckoutAddress::page( array() );
		$check( ! $page['guest'] && 2 === count( $page['book'] ) && $home === $page['selected'], 'signed in, the default address is chosen' );
		$check( get_userdata( $user )->user_email === $page['email'], 'the contact shows the account email' );
		$book = AddressBook::all( $user );
		foreach ( $book as &$entry ) {
			$entry['default'] = false;
		}
		unset( $entry );
		update_user_meta( $user, AddressBook::META, $book );
		$check( '' === CheckoutAddress::page( array() )['selected'], 'with no default, no address is chosen' );

		// A saved address continues to Shipping and fills the customer.
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );
		$saved = CheckoutAddress::submit( array( 'address_id' => $work, '_mizzey_checkout' => $nonce ) );
		$check( 200 === $saved['status'] && true === $saved['body']['ok'], 'a saved address is accepted' );
		$check( '2 Corniche' === WC()->customer->get_shipping_address_1() && 'Abu Yousef' === WC()->customer->get_meta( '_wc_shipping/mizzey/district' ), 'the saved address fills the checkout' );
		$missing = CheckoutAddress::submit( array( 'address_id' => 'not-mine', '_mizzey_checkout' => $nonce ) );
		$check( 400 === $missing['status'], 'an address outside the book is refused' );

		// A new address typed by a signed-in shopper joins the book, not as the default, and only once.
		$before = count( AddressBook::all( $user ) );
		$typed_new = array( 'address_id' => 'new', 'full_name' => 'Mona', 'address_1' => '7 Tahrir Street', '_mizzey_checkout' => $nonce ) + $good;
		$fresh = CheckoutAddress::submit( $typed_new );
		CheckoutAddress::submit( $typed_new );
		$after_book = AddressBook::all( $user );
		$added = end( $after_book );
		$check( 200 === $fresh['status'] && $before + 1 === count( $after_book ) && '7 Tahrir Street' === $added['address_1'] && empty( $added['default'] ), 'a new address is saved to the book once, not as the default' );
		$check( 'Mona' === $added['first_name'] && '' === $added['last_name'], 'a one-word name is saved as typed' );
		$egypt = WC()->countries->get_country_locale()['EG'] ?? array();
		$check( false === ( $egypt['last_name']['required'] ?? true ), 'ruling 5: the checkout block asks no last name, so a one-word name places an order' );
		// Egypt only (owner, 13 December 2026): no other country is offered or accepted, whatever the settings say.
		$was_allowed = get_option( 'woocommerce_allowed_countries' );
		update_option( 'woocommerce_allowed_countries', 'all' );
		$check( array_keys( WC()->countries->get_allowed_countries() ) === array( 'EG' ), 'Egypt is the only country the store sells to' );
		$check( array_keys( WC()->countries->get_shipping_countries() ) === array( 'EG' ), 'Egypt is the only country the store delivers to' );
		$check( 'EG' === apply_filters( 'default_checkout_billing_country', 'US', 'billing_country' ), 'a new checkout address starts in Egypt' );
		update_option( 'woocommerce_allowed_countries', $was_allowed );

		// The nonce: no nonce, no change.
		$refused = CheckoutAddress::submit( array( 'address_id' => $work, '_mizzey_checkout' => 'wrong' ) );
		$check( 403 === $refused['status'], 'a wrong nonce is refused' );

		// A guest continues; errors come back with the summary; no script posts and lands on Shipping.
		wp_set_current_user( 0 );
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );
		WC()->customer->set_shipping_address_1( '' );
		$check( 'address' === CheckoutAddress::step(), 'with no address yet, the Address step is open' );
		$wrong = CheckoutAddress::submit( array( 'phone' => '12', '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $wrong['status'] && 'One field needs your attention: Mobile number.' === $wrong['body']['summary'], 'a guest error answers in place with the summary' );
		$right = CheckoutAddress::submit( array( '_mizzey_checkout' => $nonce ) + $good );
		$check( 200 === $right['status'] && 'mona@example.com' === WC()->customer->get_billing_email() && '01001234567' === WC()->customer->get_billing_phone(), 'a guest address and email fill the checkout' );
		$check( str_contains( (string) $right['body']['url'], 'step=shipping' ), 'the answer moves to Shipping' );
		$store = $right['body']['customer'] ?? array();
		$check( '14 Al Nakheel Street' === ( $store['shipping_address']['address_1'] ?? '' ) && 'mona@example.com' === ( $store['billing_address']['email'] ?? '' ) && 'Abu Yousef' === ( $store['shipping_address']['mizzey/district'] ?? '' ), 'ruling 1: the answer carries the address in the Store API form for the checkout block' );
		$check( 'shipping' === CheckoutAddress::step(), 'the Address step is complete' );
		$after = CheckoutAddress::noscript( array( '_mizzey_checkout' => $nonce ) + $good );
		$check( is_string( $after ) && str_contains( $after, 'step=shipping' ), 'without script the post continues to Shipping' );

		// The limit: the shared counter answers 429 with Retry-After.
		WindowCounter::forget( CheckoutAddress::key() );
		$last = null;
		for ( $i = 0; $i <= CheckoutAddress::LIMIT; $i++ ) {
			$last = CheckoutAddress::submit( array( 'phone' => '1', '_mizzey_checkout' => $nonce ) + $good );
		}
		$check( 429 === $last['status'] && (int) ( $last['headers']['Retry-After'] ?? 0 ) > 0, 'the limit answers 429 with Retry-After' );
		WindowCounter::forget( CheckoutAddress::key() );
		WindowCounter::forget( CheckoutAddress::key( true ) );

		// The browser (owner rulings 1, 6 and 7): checkout-address.cjs on mizzey.local.
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$check( false, 'the browser part needs mizzey.local' );
			return false;
		}
		global $sitepress;
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes', 'woocommerce_enable_guest_checkout' => 'yes' ) );
		$tag = 't161-' . wp_rand( 100000, 999999 );
		$product = $s->simple_product( "$tag Serum", '300', null );
		$sitepress->make_duplicate( $product->get_id(), 'ar' );
		$product_ar = (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' );
		$s->track_post( $product_ar );
		// One zone for Egypt with a flat rate, first in order, every other zone moved behind it until the end.
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( "$tag Egypt" );
		$zone->set_zone_order( 0 );
		$zone->add_location( 'EG', 'country' );
		$zone->save();
		$flat = $zone->add_shipping_method( 'flat_rate' );
		update_option( "woocommerce_flat_rate_{$flat}_settings", array( 'enabled' => 'yes', 'title' => 'Flat', 'cost' => '50', 'tax_status' => 'none' ) );
		$s->on_finish( static function () use ( $zone, $flat ) {
			$zone->delete();
			delete_option( "woocommerce_flat_rate_{$flat}_settings" );
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		} );
		foreach ( \WC_Shipping_Zones::get_zones() as $existing ) {
			if ( (int) $existing['id'] !== $zone->get_id() ) {
				$moved = new \WC_Shipping_Zone( (int) $existing['id'] );
				$order = $moved->get_zone_order();
				$moved->set_zone_order( $order + 1000 );
				$moved->save();
				$s->on_finish( static function () use ( $moved, $order ) { $moved->set_zone_order( $order ); $moved->save(); } );
			}
		}
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$password = wp_generate_password( 20, false );
		$shopper = wp_insert_user( array( 'user_login' => "$tag-shopper", 'user_pass' => $password, 'user_email' => "$tag-shopper@example.com", 'first_name' => 'Mona', 'role' => 'customer' ) );
		$s->track_user( $shopper );
		AddressBook::add( $shopper, $book_input + array( 'use_default' => '1' ) );
		$plan = array(
			'rest' => rest_url( 'wc/store/v1/cart' ), 'signin' => wc_get_page_permalink( 'myaccount' ),
			'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'user' => array( 'login' => "$tag-shopper", 'password' => $password ),
		);
		foreach ( array( 'en' => $product->get_id(), 'ar' => $product_ar ) as $lang => $id ) {
			do_action( 'wpml_switch_language', $lang );
			$plan[ $lang ] = array(
				'product'  => $id,
				'checkout' => (string) apply_filters( 'wpml_permalink', wc_get_checkout_url(), $lang ),
				'district' => (string) ( CheckoutAddress::choices( 'EG-02', 'Abu Yousef' )['district']['Abu Yousef'] ?? 'Abu Yousef' ),
				'help'     => function_exists( '\MizzeySite\Theme\Checkout\help_url' ) ? \MizzeySite\Theme\Checkout\help_url() : '',
			);
		}
		do_action( 'wpml_switch_language', 'en' );
		$file = wp_tempnam( 't161-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/checkout-address.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		unlink( $file );
		foreach ( $out as $line ) {
			$s->note( $line );
			if ( 1 === preg_match( '/^order (\d+)$/', $line, $m ) ) {
				// The order placed in the browser goes with the scenario, and its fixture stock entries with it.
				$s->track_order( (int) $m[1] );
				$s->on_finish( static function () use ( $m ) {
					$ledger = get_option( FixtureStockSource::LEDGER, array() );
					foreach ( array_keys( (array) $ledger ) as $key ) {
						if ( str_starts_with( (string) $key, "order-{$m[1]}-" ) ) {
							unset( $ledger[ $key ] );
						}
					}
					update_option( FixtureStockSource::LEDGER, $ledger, false );
				} );
			}
		}
		$check( 0 === $code && in_array( '8 combinations passed', $out, true ) && in_array( 'Sign in returned to the checkout', $out, true ), 'the browser: 8 combinations, an order placed, sign in returns to the checkout' );

		return $ok;
	}
);
