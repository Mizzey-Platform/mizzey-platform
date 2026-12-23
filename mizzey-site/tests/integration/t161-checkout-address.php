<?php
/** Spec 074 slice 1. Run through run.py --only t161 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Account\AddressBook;
use MizzeySite\Address\AddressDirectory;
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
		// The theme's checkout markup is checked whether or not the theme is the active one (fix 17): its parts load here.
		foreach ( array( 'icons', 'components', 'header', 'footer', 'compact-footer', 'cart-page', 'checkout-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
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
			'phone' => 'Enter the 10 digits after +20.',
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
		// No error summary box (owner ruling, 7 December 2026): each field keeps its own sentence, no list of fields.
		$check( ! method_exists( CheckoutAddress::class, 'summary' ) && array( 'building', 'phone' ) === array_keys( $vf ), 'ruling 7 December: no summary, one sentence for each field in error' );
		if ( function_exists( '\MizzeySite\Theme\Checkout\first_error' ) ) {
			$focus = \MizzeySite\Theme\Checkout\first_error( '<input id="a"><select id="b" aria-invalid="true"></select><input id="c" aria-invalid="true">' );
			$check( '<input id="a"><select autofocus id="b" aria-invalid="true"></select><input id="c" aria-invalid="true">' === $focus, 'ruling 7 December: without script the first field in error takes the focus' );
			$group = \MizzeySite\Theme\Checkout\first_error( '<div role="radiogroup" aria-invalid="true"><input type="radio" id="p"></div>' );
			$check( str_contains( $group, '<input autofocus type="radio" id="p">' ), 'ruling 7 December: a group in error gives the focus to its first choice' );
		}
		$stranger = CheckoutAddress::check( array( 'district' => 'Nowhere at all' ) + $good, true );
		$check( is_wp_error( $stranger ) && isset( $stranger->get_error_data()['fields']['district'] ), 'a district outside the city is refused' );
		// "My area is not listed" (as in the account's form): the district is typed, kept as typed and flagged.
		$typed_area = CheckoutAddress::check( array( 'district' => 'Nowhere at all', 'district_unlisted' => '1' ) + $good, true );
		$check( is_array( $typed_area ) && 'Nowhere at all' === $typed_area['district'] && '1' === $typed_area['unlisted'], 'a district typed under "My area is not listed" is accepted as typed, with the flag' );
		$typed_blank = CheckoutAddress::check( array( 'district' => '', 'district_unlisted' => '1' ) + $good, true );
		$check( is_wp_error( $typed_blank ) && array( 'district' ) === array_keys( $typed_blank->get_error_data()['fields'] ), '"My area is not listed" with nothing typed still asks for the district' );
		$typed_match = CheckoutAddress::check( array( 'district' => 'abu yousef', 'district_unlisted' => '1' ) + $good, true );
		$check( is_array( $typed_match ) && 'Abu Yousef' === $typed_match['district'] && '' === $typed_match['unlisted'], 'a typed district that is in the list is that district, not flagged' );
		// Fix 3, FR-016: the one drawn offline line the steps put under the button when Mizzey cannot be reached.
		$offline = \MizzeySite\Theme\Components\offline_line();
		$check(
			1 === preg_match( '~^<p class="mizzey-offline" role="alert"><svg [^>]*class="[^"]*mizzey-offline__icon[^"]*"[^>]*>.*</svg><span class="mizzey-offline__text">We could not reach Mizzey\. Check your connection and try again\.</span></p>$~s', $offline )
			&& str_contains( (string) file_get_contents( dirname( __DIR__, 3 ) . '/mizzey-theme/inc/checkout-page.php' ), "element('template', ['data-checkout-offline' => ''], \\MizzeySite\\Theme\\Components\\offline_line())" ),
			'fix 3 FR-016: the offline line is the drawn one (alert, the crossed-out signal, the sentence), carried by the checkout as a template'
		);
		if ( function_exists( '\MizzeySite\Theme\Checkout\district' ) ) {
			$listed_box = \MizzeySite\Theme\Checkout\district( array( 'Abu Yousef' => 'Abu Yousef' ), array( 'district' => '' ), '' );
			$typed_box = \MizzeySite\Theme\Checkout\district( array( 'Abu Yousef' => 'Abu Yousef' ), array( 'district' => 'Nowhere at all', 'district_unlisted' => '1' ), '' );
			$check(
				str_contains( $listed_box, 'data-value="' . AddressDirectory::UNLISTED . '"' ) && str_contains( $listed_box, 'My area is not listed' ) && str_contains( $listed_box, 'name="district_unlisted" value="1">' )
				&& str_contains( $typed_box, 'value="Nowhere at all"' ) && str_contains( $typed_box, 'name="district_unlisted" value="1" checked' ) && str_contains( $typed_box, 'Not on our list: the courier reads it as you type it.' ),
				'the checkout district ends with "My area is not listed"; chosen, the typed district shows with its helper'
			);
			// The words stay on the helper (data-unlisted-label) for the script; the choice itself is not in the list.
			$check( ! str_contains( \MizzeySite\Theme\Checkout\district( array(), array( 'district' => '' ), '' ), 'mizzey-picker__option--unlisted' ), 'with no city chosen there is no "not listed" choice' );
			// "Not listed" is one box under the field, with script and without, so unticking it clears it; chosen, the
			// field is a typed box (no chevron, no list) and a status line speaks the change. The chevron and the
			// typed words do not meet: the field takes the picker's control class. The saved district is the chosen
			// option, so the list opens whole on it.
			$saved_box = \MizzeySite\Theme\Checkout\district( array( 'Abu Yousef' => 'Abu Yousef', 'Maadi' => 'Maadi' ), array( 'district' => 'Maadi' ), '' );
			$check(
				1 === substr_count( $typed_box, 'name="district_unlisted"' ) && ! str_contains( $typed_box, '<noscript>' )
				&& 1 === preg_match( '/<div class="mizzey-checkout__unlisted"><label class="mizzey-check"><input type="checkbox" class="mizzey-check__box" name="district_unlisted" value="1" checked>/', $typed_box )
				&& 1 === preg_match( '/<input type="text" class="mizzey-field__control mizzey-picker__control" id="mizzey-checkout-district"[^>]* data-picker-typed>/', $typed_box )
				&& 1 === preg_match( '/<input type="text" class="mizzey-field__control mizzey-picker__control" id="mizzey-checkout-district"[^>]* data-picker=""\s*>/', $listed_box )
				&& str_contains( $typed_box, 'role="status" data-checkout-district-status' ),
				'"not listed" is one box under the district, ticked when chosen; the typed field and its status line'
			);
			$check(
				1 === preg_match( '/<li class="mizzey-picker__option is-chosen"[^>]*data-value="Maadi"/', $saved_box )
				&& 1 === substr_count( $saved_box, 'is-chosen' ),
				'the saved district is marked chosen in the checkout list'
			);
		} else {
			$check( false, 'the theme\'s checkout functions are loaded, so the checkout markup is checked' );
		}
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
		// Fix round C4 (the owner's rule of 20 October, US1.4, spec 069): one saved address that is not the default is
		// not chosen either; no radio is drawn checked.
		update_user_meta( $user, AddressBook::META, array( $book[1] ) );
		$only = CheckoutAddress::page( array() );
		$check( '' === $only['selected'], 'one saved address and no default: none is chosen' );
		$check( 0 === preg_match( '~name="address_id" value="[^"]*" checked~', \MizzeySite\Theme\Checkout\address( $only, true ) ), 'the one saved address is drawn unchosen' );
		update_user_meta( $user, AddressBook::META, $book );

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

		// A new address with a typed district continues to Shipping; the order made from it is flagged for staff.
		$unlisted_new = array( 'address_id' => 'new', 'district' => 'Behind the old mill', 'district_unlisted' => '1', 'address_1' => '9 Mill Street', '_mizzey_checkout' => $nonce ) + $good;
		$typed_answer = CheckoutAddress::submit( $unlisted_new );
		$typed_entry = array();
		foreach ( AddressBook::all( $user ) as $entry ) {
			if ( '9 Mill Street' === $entry['address_1'] ) {
				$typed_entry = $entry;
			}
		}
		$check( 200 === $typed_answer['status'] && 'Behind the old mill' === ( $typed_entry['district'] ?? '' ) && '1' === ( $typed_entry['unlisted'] ?? '' ) && 'Behind the old mill' === WC()->customer->get_meta( '_wc_shipping/mizzey/district' ), 'a new address with a typed district is accepted, saved with the flag and fills the checkout' );
		$check( 'shipping' === CheckoutAddress::step(), 'a new address with a typed district reaches Shipping' );
		$flagged = wc_create_order();
		$s->track_order( $flagged->get_id() );
		$flagged->set_billing_country( 'EG' );
		$flagged->set_billing_state( WC()->customer->get_shipping_state() );
		$flagged->set_billing_city( WC()->customer->get_shipping_city() );
		$flagged->update_meta_data( '_wc_billing/mizzey/district', (string) WC()->customer->get_meta( '_wc_shipping/mizzey/district' ) );
		$flagged->save();
		$check( 'yes' === wc_get_order( $flagged->get_id() )->get_meta( AddressDirectory::FLAG ), 'an order to that address is flagged for staff' );

		// A saved address whose district was typed (here in the account's form) is picked at checkout and reaches Shipping.
		$typed_saved = AddressBook::add( $user, array( 'district' => 'Old Mill Lane', 'address_1' => '11 Mill Street' ) + $book_input );
		WC()->customer->set_shipping_address_1( '' );
		$check( 'address' === CheckoutAddress::step(), 'with the checkout address cleared, the Address step is open again' );
		$picked = CheckoutAddress::submit( array( 'address_id' => (string) $typed_saved, '_mizzey_checkout' => $nonce ) );
		$check( is_string( $typed_saved ) && 200 === $picked['status'] && 'Old Mill Lane' === WC()->customer->get_meta( '_wc_shipping/mizzey/district' ) && 'shipping' === CheckoutAddress::step(), 'a saved address with a typed district, picked at checkout, reaches Shipping' );
		$egypt = WC()->countries->get_country_locale()['EG'] ?? array();
		$check( false === ( $egypt['last_name']['required'] ?? true ), 'ruling 5: the checkout block asks no last name, so a one-word name places an order' );
		// Egypt only (owner, 13 December 2026): no other country is offered or accepted, whatever the settings say.
		$was_allowed = get_option( 'woocommerce_allowed_countries' );
		update_option( 'woocommerce_allowed_countries', 'all' );
		$check( array_keys( WC()->countries->get_allowed_countries() ) === array( 'EG' ), 'Egypt is the only country the store sells to' );
		$check( array_keys( WC()->countries->get_shipping_countries() ) === array( 'EG' ), 'Egypt is the only country the store delivers to' );
		$check( 'EG' === apply_filters( 'default_checkout_billing_country', 'US', 'billing_country' ), 'a new checkout address starts in Egypt' );
		// Finding 15: the Store API checkout refuses an order to another country, with every country allowed in the settings.
		$abroad = wc_create_order();
		$abroad->set_billing_country( 'FR' );
		$abroad->set_shipping_country( 'FR' );
		$refusal = '';
		try {
			$validate = new \ReflectionMethod( \Automattic\WooCommerce\StoreApi\Utilities\OrderController::class, 'validate_addresses' );
			$validate->setAccessible( true );
			$validate->invoke( new \Automattic\WooCommerce\StoreApi\Utilities\OrderController(), $abroad, true );
		} catch ( \Exception $e ) {
			$refusal = $e->getMessage();
		}
		$abroad->delete( true );
		$check( str_contains( $refusal, 'France' ), 'finding 15: the Store API checkout refuses an order to another country: ' . $refusal );
		if ( false === $was_allowed ) {
			delete_option( 'woocommerce_allowed_countries' );
		} else {
			update_option( 'woocommerce_allowed_countries', $was_allowed );
		}

		// The nonce: no nonce, no change.
		$refused = CheckoutAddress::submit( array( 'address_id' => $work, '_mizzey_checkout' => 'wrong' ) );
		$check( 403 === $refused['status'], 'a wrong nonce is refused' );

		// A guest continues; errors come back field by field, no summary; no script posts and lands on Shipping.
		wp_set_current_user( 0 );
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );
		WC()->customer->set_shipping_address_1( '' );
		$check( 'address' === CheckoutAddress::step(), 'with no address yet, the Address step is open' );
		$wrong = CheckoutAddress::submit( array( 'phone' => '12', '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $wrong['status'] && array( 'phone' => 'Enter the 10 digits after +20.' ) === $wrong['body']['errors'] && ! isset( $wrong['body']['summary'] ), 'a guest error answers in place under the field, no summary' );
		$landline = CheckoutAddress::submit( array( 'phone' => '0223456789', '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $landline['status'] && 'Enter a mobile number that starts with 10, 11, 12 or 15.' === ( $landline['body']['errors']['phone'] ?? '' ), 'ruling 14 December: a landline is refused with the mobile network sentence' );
		$thirteen = CheckoutAddress::submit( array( 'phone' => '01312345678', '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $thirteen['status'] && 'Enter a mobile number that starts with 10, 11, 12 or 15.' === ( $thirteen['body']['errors']['phone'] ?? '' ), 'ruling 14 December: a 13 prefix is refused' );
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

		// Finding 1: signed in with saved addresses, Continue with none chosen is refused with one message.
		wp_set_current_user( $user );
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );
		$unchosen = CheckoutAddress::submit( array( '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $unchosen['status'] && array( 'address_id' => 'Choose a delivery address.' ) === $unchosen['body']['errors'] && ! isset( $unchosen['body']['summary'] ), 'finding 1: no address chosen is refused with one message tied to the choice' );
		$open = CheckoutAddress::page( array() );
		$check( '' === $open['values']['full_name'] && '' === $open['values']['address_1'] && '' === $open['values']['place'], 'finding 1 and UI 19: Add a new address opens an empty form, no kind of place chosen' );

		// Finding 6: corrections in one checkout update the entry this checkout wrote.
		WC()->session->set( CheckoutAddress::SESSION . '_new', null ); // A new checkout.
		$count = count( AddressBook::all( $user ) );
		$first = CheckoutAddress::submit( array( 'address_id' => 'new', 'full_name' => 'Mona Adel', 'address_1' => '9 Shubra Street', '_mizzey_checkout' => $nonce ) + $good );
		$second = CheckoutAddress::submit( array( 'address_id' => 'new', 'full_name' => 'Mona Adel', 'address_1' => '11 Shubra Street', '_mizzey_checkout' => $nonce ) + $good );
		$streets = array_column( AddressBook::all( $user ), 'address_1' );
		$check( 200 === $first['status'] && 200 === $second['status'] && $count + 1 === count( $streets ) && in_array( '11 Shubra Street', $streets, true ) && ! in_array( '9 Shubra Street', $streets, true ), 'finding 6: a correction updates the entry this checkout saved' );
		$check( str_contains( (string) ( $second['body']['line'] ?? '' ), '11 Shubra Street' ), 'finding 9: the answer carries the line for the done step: ' . ( $second['body']['line'] ?? '' ) );

		// Finding 2: placing an order never changes the account's sign-in phone; the order keeps the address's mobile.
		update_user_meta( $user, 'billing_phone', '01111111111' );
		$order = wc_create_order( array( 'customer_id' => $user ) );
		$order->set_billing_first_name( 'Mona' );
		$order->set_billing_phone( '01001234567' );
		$order->save();
		do_action( 'woocommerce_store_api_checkout_update_customer_from_request', WC()->customer, new \WP_REST_Request() );
		( new \Automattic\WooCommerce\StoreApi\Utilities\OrderController() )->sync_customer_data_with_order( $order );
		clean_user_cache( $user );
		$check( '01111111111' === get_user_meta( $user, 'billing_phone', true ) && '01001234567' === wc_get_order( $order->get_id() )->get_billing_phone(), 'finding 2: the account phone is unchanged and the order keeps the chosen mobile' );
		$order->delete( true );

		// Finding 3: a villa completes the step, survives ?step=shipping and the no-script post, and a failed post keeps it.
		$villa_in = array( 'address_id' => 'new', 'place' => 'villa', 'villa' => '27', 'building' => '', 'floor' => '', 'apartment' => '', '_mizzey_checkout' => $nonce ) + $good;
		$villa_answer = CheckoutAddress::submit( $villa_in );
		$check( 200 === $villa_answer['status'] && 'shipping' === CheckoutAddress::step(), 'finding 3: a villa address completes the step, and a reload of ?step=shipping stays on Shipping' );
		$villa_noscript = CheckoutAddress::noscript( $villa_in );
		$check( is_string( $villa_noscript ) && str_contains( $villa_noscript, 'step=shipping' ), 'finding 3: the no-script villa post continues to Shipping, no loop' );
		$villa_failed = CheckoutAddress::page( array( 'phone' => '12' ) + $villa_in );
		$check( '27' === $villa_failed['values']['building'], 'finding 3: a failed no-script post keeps the typed villa number' );

		// Finding 5: every way of writing an Egyptian mobile is accepted.
		foreach ( array( '01001234567', '1001234567', '+201001234567', '00201001234567', '+20 100 123 4567', '٠١٠٠١٢٣٤٥٦٧' ) as $spelling ) {
			$check( '01001234567' === CheckoutAddress::mobile( $spelling ), "finding 5: $spelling is the mobile 01001234567" );
		}
		$check( null === CheckoutAddress::mobile( '0100123456' ) && null === CheckoutAddress::mobile( '02123456789' ), 'finding 5: a short number or a landline is refused' );
		$check( '+20 10 0123 4567' === CheckoutAddress::grouped( '01001234567' ), 'UI 2: the saved line shows +20 10 0123 4567' );
		// The owner's ruling of 14 December 2026: the saved line groups the mobile as the field does (CustomerKey::national).
		$check( '+20 10 1699 9700' === CheckoutAddress::grouped( '01016999700' ) && '+20 10 1699 9700' === CheckoutAddress::grouped( '+20 10 1699 9700' ), 'phone ruling: the saved line shows +20 10 1699 9700' );
		$check( '' === CheckoutAddress::grouped( '' ) && '0223456789' === CheckoutAddress::grouped( '0223456789' ), 'phone ruling: no number shows nothing, a number that is not a mobile shows as stored' );

		// The owner's ruling of 14 December 2026: the field with the +20 box holds the national number; every spelling
		// typed or pasted is corrected by the one normaliser and stored in the one canonical form.
		foreach ( array( '010 1699 9700', '+20 10 1699 9700', '0020 10 1699 9700', '+2001016999700', '10 1699 9700', '١٠ ١٦٩٩ ٩٧٠٠' ) as $spelling ) {
			$check( '01016999700' === CheckoutAddress::mobile( $spelling ) && '10 1699 9700' === \MizzeySite\Accounts\CustomerKey::national( $spelling ), "phone ruling: $spelling is stored 01016999700 and shown 10 1699 9700" );
		}
		$check( null === CheckoutAddress::mobile( '13 1699 9700' ) && null === CheckoutAddress::mobile( '+20 10 1699 970' ), 'phone ruling: what is not an Egyptian mobile after correction is refused' );
		// As a guest: a signed-in shopper with saved addresses opens Add a new address empty (finding 1), so the saved
		// number opening in the field is the guest's form, and a submit without a chosen address is refused before the phone.
		wp_set_current_user( 0 );
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );
		$pasted = CheckoutAddress::submit( array( 'phone' => '+2001016999700', '_mizzey_checkout' => $nonce ) + $good );
		$check( 200 === $pasted['status'] && '01016999700' === WC()->customer->get_billing_phone() && '01016999700' === WC()->customer->get_shipping_phone(), 'phone ruling: a pasted +2001016999700 is saved as 01016999700' );
		// A 13 prefix takes the network sentence (line above, ruling of 14 December); a short mobile takes the length one.
		$refused_phone = CheckoutAddress::submit( array( 'phone' => '10 1699 970', '_mizzey_checkout' => $nonce ) + $good );
		$check( 400 === $refused_phone['status'] && 'Enter the 10 digits after +20.' === ( $refused_phone['body']['errors']['phone'] ?? '' ), 'phone ruling: an invalid number is refused with the field\'s wording' );
		foreach ( array( 'icons', 'components', 'header', 'footer', 'compact-footer', 'cart-page', 'checkout-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		CheckoutAddress::submit( array( 'phone' => '+2001016999700', '_mizzey_checkout' => $nonce ) + $good );
		$form = \MizzeySite\Theme\Checkout\fields( CheckoutAddress::page( array() ) );
		$check( (bool) preg_match( '/<input[^>]*name="phone"[^>]*>/', $form, $phone_input ) && str_contains( $phone_input[0], 'value="10 1699 9700"' ) && str_contains( $phone_input[0], 'data-mizzey-phone' ) && ! str_contains( $phone_input[0], 'maxlength' ), 'phone ruling: the saved number opens as 10 1699 9700 in the field the shared script corrects' );
		wp_set_current_user( $user );
		$nonce = wp_create_nonce( CheckoutAddress::NONCE );

		// Finding 11: Arabic compound first names stay whole; the account form accepts a one-word name.
		$check( array( 'عبد الرحمن', 'أحمد' ) === CheckoutAddress::name( 'عبد الرحمن أحمد' ) && array( 'أبو بكر', 'سالم' ) === CheckoutAddress::name( 'أبو بكر سالم' ) && array( 'Mona', 'Adel' ) === CheckoutAddress::name( 'Mona Adel' ), 'finding 11: the name split keeps compound first names' );
		$one = AddressBook::edit( $user, $home, array( 'first_name' => 'Mona', 'last_name' => '' ) + $book_input );
		$check( ! is_wp_error( $one ), 'finding 11: the address book accepts a one-word name' );

		// Finding 14 and UI 2: the saved line names an office as an office and shows the building or villa number.
		$office_line = CheckoutAddress::street( array( 'place' => 'office', 'building' => '5', 'address_1' => 'Nile Street', 'floor' => '2', 'apartment' => '4' ) );
		$villa_line = CheckoutAddress::street( array( 'place' => 'villa', 'building' => '27', 'address_1' => 'Palm Street', 'floor' => '', 'apartment' => '' ) );
		$check( str_contains( $office_line, 'office 4' ) && str_contains( $office_line, '5 Nile Street' ) && str_starts_with( $villa_line, 'Villa 27' ), 'finding 14: the saved line says office for an office and villa for a villa, with the number: ' . $office_line . ' / ' . $villa_line );
		// Finding 14 and UI 4 (the Arabic list in the summary) went with the summary (owner ruling, 7 December 2026).

		// Finding 12: Edit on a saved address opens that address's own form and comes back to the checkout.
		$edit = CheckoutAddress::editUrl( $home );
		$check( str_contains( $edit, 'address_view=edit' ) && str_contains( $edit, 'address_id=' . rawurlencode( $home ) ) && str_contains( $edit, 'mizzey_return=checkout' ), 'finding 12: Edit opens the address\'s own edit form with a way back' );
		wp_set_current_user( 0 );

		// The browser (owner rulings 1, 6 and 7): checkout-address.cjs on mizzey.local.
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$check( false, 'the browser part needs mizzey.local' );
			return false;
		}
		global $sitepress;
		// Cash on delivery on for the place path (the browser places an order with it), put back as it was after.
		$cod_settings = array_merge( (array) get_option( 'woocommerce_cod_settings', array() ), array( 'enabled' => 'yes' ) );
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes', 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_cod_settings' => $cod_settings ) );
		$tag = 't161-' . wp_rand( 100000, 999999 );
		$product = $s->simple_product( "$tag Serum", '300', null );
		$sitepress->make_duplicate( $product->get_id(), 'ar' );
		$product_ar = (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' );
		$s->track_post( $product_ar );
		// Finding 3: the joined note keeps product records, not names: named in the page's language, only the lines still in
		// the cart, and spent only when the Address step is the open one (a ?step=shipping visit never spends it unseen).
		$balm = $s->simple_product( "$tag Joined Balm", '90', null );
		$sitepress->make_duplicate( $balm->get_id(), 'ar' );
		$balm_ar = (int) apply_filters( 'wpml_object_id', $balm->get_id(), 'product', false, 'ar' );
		$s->track_post( $balm_ar );
		wp_update_post( array( 'ID' => $balm_ar, 'post_title' => "$tag بلسم" ) );
		$gone = $s->simple_product( "$tag Gone Mask", '80', null );
		WC()->cart->empty_cart();
		// Set as the cart holds it, past the stock checks that adding would run.
		WC()->cart->set_cart_contents( array( md5( 't161-joined' ) => array( 'key' => md5( 't161-joined' ), 'product_id' => $balm->get_id(), 'variation_id' => 0, 'variation' => array(), 'quantity' => 1, 'data' => $balm ) ) );
		WC()->session->set( \MizzeySite\Cart\CartMerge::JOINED, array( $balm->get_id(), $gone->get_id() ) );
		$joined = '\MizzeySite\Theme\Checkout\joined';
		$unseen = function_exists( $joined ) ? $joined( false ) : 'missing';
		$kept_record = WC()->session->get( \MizzeySite\Cart\CartMerge::JOINED );
		do_action( 'wpml_switch_language', 'ar' );
		$said_ar = function_exists( $joined ) ? wp_strip_all_tags( $joined( true ) ) : 'missing';
		do_action( 'wpml_switch_language', 'en' );
		$spent = WC()->session->get( \MizzeySite\Cart\CartMerge::JOINED );
		$check( '' === $unseen && array( $balm->get_id(), $gone->get_id() ) === $kept_record, 'finding 3 another step open: the joined note is kept for the Address step (' . wp_json_encode( $unseen ) . ')' );
		$check( str_contains( $said_ar, "$tag بلسم" ) && ! str_contains( $said_ar, 'Joined Balm' ) && ! str_contains( $said_ar, 'Gone Mask' ) && empty( $spent ), 'finding 3 named in the page\'s language, only lines still in the cart, then spent (' . $said_ar . ')' );
		WC()->cart->empty_cart();
		WC()->session->set( \MizzeySite\Cart\CartMerge::JOINED, null );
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
		// C1-Checkout "back from Sign in, the cart joined" (19 December 2026): the account's saved cart holds an item the
		// guest cart does not, so the sign-in from the checkout joins them and the Address step names what was added.
		$kept = $s->simple_product( "$tag Saved Balm", '120', null );
		$kept_key = md5( 't161-saved-' . $kept->get_id() );
		update_user_meta( $shopper, '_woocommerce_persistent_cart_' . get_current_blog_id(), array( 'cart' => array( $kept_key => array( 'key' => $kept_key, 'product_id' => $kept->get_id(), 'variation_id' => 0, 'variation' => array(), 'quantity' => 1, 'data_hash' => wc_get_cart_item_data_hash( $kept ) ) ) ) );
		$plan = array(
			'rest' => rest_url( 'wc/store/v1/cart' ), 'signin' => wc_get_page_permalink( 'myaccount' ),
			'state' => 'EG-02', 'city' => 'Abu Yousef', 'district' => 'Abu Yousef',
			'user' => array( 'login' => "$tag-shopper", 'password' => $password ),
			'joined' => 'We added the item from your saved cart: ' . $kept->get_name() . '.',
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
