<?php
/** Spec 076 slice 2: the cart page's saved list, its actions in place, and the mini cart link. Run through run.py --only t187. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartLimits;
use MizzeySite\Cart\SavedStore;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't187-save-for-later-page', '076 AC-1 AC-5 AC-6 AC-7 AC-8 AC-9 AC-10: the saved list on the cart page, in place' ),
	static function ( Scenario $s ): bool {
		global $sitepress, $wpdb;
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			throw new \RuntimeException( 'The browser fixtures require mizzey.local.' );
		}
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes' ) );
		$tag = 't187-' . wp_rand( 100000, 999999 );
		do_action( 'wpml_switch_language', 'en' );
		$products = array(
			'first' => array( $s->simple_product( "$tag Serum", '300', null ), 'سيروم' ),
			'next'  => array( $s->simple_product( "$tag Candle", '200', null ), 'شمعة' ),
			'oil'   => array( $s->simple_product( "$tag Oil", '150', null ), 'زيت' ),
			'vase'  => array( $s->simple_product( "$tag Vase", '120', null ), 'مزهرية' ),
			'lamp'  => array( $s->simple_product( "$tag Lamp", '90', null ), 'مصباح' ),
		);
		// Not available now: a counted product with none left.
		$vase = $products['vase'][0];
		$vase->set_manage_stock( true );
		$vase->set_stock_quantity( 0 );
		$vase->save();
		$plan = array();
		foreach ( $products as $key => [ $product, $name ] ) {
			$id = $product->get_id();
			$sitepress->make_duplicate( $id, 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $id, 'product', false, 'ar' );
			$s->track_post( $ar );
			wp_update_post( array( 'ID' => $ar, 'post_title' => "$tag $name" ) );
			$plan['en'][ $key ] = $id;
			$plan['ar'][ $key ] = $ar;
		}
		foreach ( array( 'ar', 'en' ) as $lang ) {
			do_action( 'wpml_switch_language', $lang );
			$plan[ $lang ]['cart']    = wc_get_cart_url();
			$plan[ $lang ]['rest']    = rest_url( 'wc/store/v1/cart' );
			$plan[ $lang ]['product'] = get_permalink( $plan[ $lang ]['first'] );
		}
		do_action( 'wpml_switch_language', 'en' );

		// AC-8 FR-006 (C1-Save-For-Later item states): the server-rendered row of a product no longer sold offers
		// Remove only, even to a signed-in shopper; a sold one beside it keeps Move to Wishlist.
		$reader = wp_insert_user( array( 'user_login' => "$tag-reader", 'user_email' => "$tag-reader@example.test", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$s->track_user( $reader );
		$was_user = get_current_user_id();
		wp_set_current_user( $reader );
		foreach ( array( 'icons', 'components', 'cart-page' ) as $part ) { require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php"; } // the runner skips the theme
		$row = static fn ( int $id, string $availability ): string => \MizzeySite\Theme\CartPage\saved_row( array(
			'id' => $id, 'name' => "$tag row", 'url' => '', 'product_id' => $plan['en']['lamp'], 'variation_id' => 0, 'options' => array(),
			'quantity' => 1, 'price' => '', 'price_change' => '', 'was' => '', 'price_note' => '', 'label' => '', 'availability' => $availability,
		) );
		$gone = $row( 1, 'no_longer_sold' );
		$pairs = \MizzeySite\Theme\CartPage\saved_row( array(
			'id' => 3, 'name' => "$tag row", 'url' => '', 'product_id' => $plan['en']['lamp'], 'variation_id' => 0, 'options' => array( array( 'label' => 'Colour', 'value' => 'Beige' ) ),
			'quantity' => 1, 'price' => '', 'price_change' => '', 'was' => '', 'price_note' => '', 'label' => '', 'availability' => 'available',
		) );
		$words = preg_replace( '/[\x{2066}-\x{2069}]/u', '', html_entity_decode( wp_strip_all_tags( $pairs ) ) );
		$labelled = str_contains( $words, 'Colour: Beige' );
		$s->note( ( $labelled ? 'ok' : 'FAIL' ) . ' - fix round: the options line keeps its labels' );
		$sold = $row( 2, 'available' );
		wp_set_current_user( $was_user );
		$remove_only = str_contains( $gone, 'mizzey-saved__remove' ) && ! str_contains( $gone, 'mizzey-saved__wishlist' ) && ! str_contains( $gone, 'mizzey-saved__cart' )
			&& str_contains( $sold, 'mizzey-saved__wishlist' );
		$s->note( ( $remove_only ? 'ok' : 'FAIL' ) . ' - AC-8 FR-006 No longer sold: Remove only on the server-rendered cart page row, signed in' );

		// AC-9 without script: a move refused for its quantity comes back to the cart page naming the card, which then
		// prints a plain labelled number field (1 to the saved quantity) in its form beside Move to cart, so "Choose a
		// lower quantity" can be followed; any other answer comes back to the plain cart page.
		$back    = \MizzeySite\Cart\SavedRoutes::back( 'cart', array( 'status' => 409, 'code' => 'quantity' ), 7 );
		$plain   = \MizzeySite\Cart\SavedRoutes::back( 'cart', array( 'status' => 409, 'code' => 'full' ), 7 );
		$fewer   = \MizzeySite\Theme\CartPage\saved_row( array(
			'id' => 7, 'name' => "$tag row", 'url' => '', 'product_id' => $plan['en']['lamp'], 'variation_id' => 0, 'options' => array(),
			'quantity' => 3, 'price' => '', 'price_change' => '', 'was' => '', 'price_note' => '', 'label' => '', 'availability' => 'available', 'fewer' => true,
		) );
		$field   = (bool) preg_match( '~<form[^>]*>.*<label[^>]*for="mizzey-saved-quantity-7"[^>]*>Quantity</label><input[^>]*id="mizzey-saved-quantity-7"[^>]*>.*mizzey-saved__cart.*</form>~s', $fewer )
			&& str_contains( $fewer, 'type="number"' ) && str_contains( $fewer, 'name="quantity"' ) && str_contains( $fewer, 'min="1"' ) && str_contains( $fewer, 'max="3"' ) && str_contains( $fewer, 'value="3"' );
		$without = ! str_contains( $row( 8, 'available' ), 'name="quantity"' );
		$s->note( ( str_contains( $back, 'mizzey_fewer=7' ) && ! str_contains( $plain, 'mizzey_fewer' ) && $field && $without ? 'ok' : 'FAIL' )
			. ' - AC-9 no script: a move refused for its quantity repaints the card with a labelled number field, 1 to the saved quantity, beside Move to cart' );

		// Three saves for each owner: the Oil saved at 180 (Price dropped), the Vase (Not available now), the Lamp.
		$owners = array();
		$table  = SavedStore::table();
		$put    = static function ( string $type, string $owner ) use ( $wpdb, $table, $plan, &$owners ): void {
			$owners[] = $owner;
			foreach ( array( 'oil' => 180, 'vase' => 120, 'lamp' => 90 ) as $i => $price ) {
				$wpdb->insert( $table, array(
					'owner_type' => $type, 'owner_id' => $owner, 'product_id' => $plan['en'][ $i ], 'variation_id' => 0,
					'options_hash' => hash( 'sha256', "$owner-$i" ), 'attributes' => '[]', 'line_options' => '[]', 'quantity' => 1,
					'unit_price' => $price, 'saved_at' => time() - array_search( $i, array( 'lamp', 'vase', 'oil' ), true ) - 10, 'expires_at' => time() + DAY_IN_SECONDS,
				) );
			}
		};
		foreach ( array( 'chromium', 'webkit' ) as $engine ) {
			foreach ( array( 'en', 'ar' ) as $lang ) {
				// The phone is a guest (no Wishlist action); the desktop is signed in (Move to Wishlist).
				$guest = bin2hex( random_bytes( 32 ) );
				$put( 'guest', hash( 'sha256', $guest ) );
				$plan['guests'][ "$engine-$lang-390" ] = $guest;
				$user = wp_insert_user( array( 'user_login' => "$tag-$engine-$lang", 'user_email' => "$tag-$engine-$lang@example.test", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
				$s->track_user( $user );
				$put( 'account', (string) $user );
				$plan['users'][ "$engine-$lang-1440" ] = array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $user, time() + HOUR_IN_SECONDS, 'logged_in' ) );
			}
		}
		foreach ( array( 'nojs', 'shot-en', 'shot-ar' ) as $name ) {
			$guest = bin2hex( random_bytes( 32 ) );
			$put( 'guest', hash( 'sha256', $guest ) );
			$plan['guests'][ $name ] = $guest;
		}
		$plan['shots'] = trailingslashit( getenv( 'MIZZEY_SHOTS_DIR' ) ?: get_temp_dir() );

		$file   = wp_tempnam( 't187-plan' );
		$before = array();
		foreach ( array( '127.0.0.1', '::1' ) as $address ) {
			foreach ( array( 'address', 'saved_address' ) as $kind ) {
				$key            = CartLimits::key( $kind, $address );
				$before[ $key ] = WindowCounter::read( $key, time(), 60 );
				WindowCounter::forget( $key );
			}
		}
		$s->on_finish( static function () use ( $file, &$out, $before, &$owners, $wpdb, $table ): void {
			wp_delete_file( $file );
			foreach ( $owners as $owner ) {
				$wpdb->delete( $table, array( 'owner_id' => $owner ) );
				WindowCounter::forget( CartLimits::key( 'saved_owner', ( ctype_digit( $owner ) ? 'account_' : 'guest_' ) . $owner ) );
			}
			foreach ( $out ?? array() as $line ) {
				if ( preg_match( '/^session (t_[a-zA-Z0-9]+|\d+)$/', $line, $m ) ) {
					WC()->session->delete_session( $m[1] );
					WindowCounter::forget( CartLimits::key( 'session', $m[1] ) );
				}
			}
			foreach ( $before as $key => $counter ) {
				if ( $counter['count'] && $counter['until'] > time() ) {
					WindowCounter::write( $key, $counter['count'], $counter['until'] );
				} else {
					WindowCounter::forget( $key );
				}
			}
		} );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/save-for-later.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		foreach ( $out as $line ) {
			if ( ! str_starts_with( $line, 'session ' ) ) {
				$s->note( $line );
			}
		}
		return $remove_only && $labelled && 0 === $code && in_array( '8 combinations passed', $out, true );
	}
);
