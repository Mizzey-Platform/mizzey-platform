<?php
/**
 * Spec 076 slice 5: Saved for later inside My Account (FR-011 to FR-017), on real requests and in the browser.
 * Run through run.py --only t193, after `wp mizzey languages provision` (the endpoint's address needs its rule).
 */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartLimits;
use MizzeySite\Cart\SavedStore;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_storefront.php';

/**
 * Pages asked for over one connection, so an answer kept for the connection before would show.
 *
 * @param \CurlHandle $line
 * @return array{code:int,body:string,cache:string}
 */
function t193_get( $line, string $url, string $cookie ): array {
	$cache = '';
	curl_setopt_array( $line, array(
		CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 60, CURLOPT_COOKIE => $cookie,
		CURLOPT_HEADERFUNCTION => static function ( $handle, string $header ) use ( &$cache ): int {
			if ( 0 === stripos( $header, 'cache-control:' ) ) {
				$cache .= ' ' . strtolower( trim( substr( $header, 14 ) ) );
			}
			return strlen( $header );
		},
	) );
	$body = (string) curl_exec( $line );
	$code = (int) curl_getinfo( $line, CURLINFO_RESPONSE_CODE );
	storefront_refuse_shell( $url, $code, $body );
	return array( 'code' => $code, 'body' => $body, 'cache' => $cache );
}

run(
	new Scenario( 't193-account-saved', '076 FR-011 to FR-017: Saved for later inside My Account' ),
	static function ( Scenario $s ): bool {
		global $sitepress, $wpdb;
		if ( ! is_local_test_site() ) {
			throw new \RuntimeException( 'The browser fixtures require a local test site.' );
		}
		$ok    = true;
		$check = static function ( bool $right, string $what ) use ( $s, &$ok ): void {
			$s->note( ( $right ? 'ok' : 'FAIL' ) . ' - ' . $what );
			$ok = $ok && $right;
		};
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes' ) );
		$tag = 't193-' . wp_rand( 100000, 999999 );
		do_action( 'wpml_switch_language', 'en' );
		$products = array();
		foreach ( array( 'lamp' => '90', 'oil' => '150', 'vase' => '120', 'candle' => '200', 'theirs' => '70' ) as $key => $price ) {
			$products[ $key ] = $s->simple_product( "$tag $key", $price, null );
		}
		$products['vase']->set_manage_stock( true );
		$products['vase']->set_stock_quantity( 0 );
		$products['vase']->save();
		foreach ( $products as $product ) {
			$sitepress->make_duplicate( $product->get_id(), 'ar' );
			$s->track_post( (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' ) );
		}

		$file   = wp_tempnam( 't193-plan' );
		$table  = SavedStore::table();
		$owners = array();
		$forget = static function () use ( &$owners ): void {
			foreach ( array( '127.0.0.1', '::1' ) as $address ) {
				foreach ( array( 'address', 'saved_address', 'saved_reads' ) as $kind ) {
					WindowCounter::forget( CartLimits::key( $kind, $address ) );
				}
			}
			foreach ( $owners as $owner ) {
				WindowCounter::forget( CartLimits::key( 'saved_owner', ( ctype_digit( $owner ) ? 'account_' : 'guest_' ) . $owner ) );
			}
		};
		$s->on_finish( static function () use ( $file, &$owners, $wpdb, $table, $forget ): void {
			wp_delete_file( $file );
			$forget();
			foreach ( $owners as $owner ) {
				$wpdb->delete( $table, array( 'owner_id' => $owner ) );
				WC()->session->delete_session( $owner );
			}
		} );

		/** The saves of an owner, the first named the newest. */
		$put = static function ( string $type, string $owner, array $keys ) use ( $wpdb, $table, $products, &$owners ): void {
			$owners[] = $owner;
			foreach ( $keys as $at => $key ) {
				$wpdb->insert( $table, array(
					'owner_type' => $type, 'owner_id' => $owner, 'product_id' => $products[ $key ]->get_id(), 'variation_id' => 0,
					'options_hash' => hash( 'sha256', "$owner-$at" ), 'attributes' => '[]', 'line_options' => '[]', 'quantity' => 1,
					'unit_price' => 'oil' === $key ? 180 : (float) $products[ $key ]->get_price(), 'saved_at' => time() - 10 - $at, 'expires_at' => time() + DAY_IN_SECONDS,
				) );
			}
		};
		$shopper = static function ( string $name, array $keys ) use ( $s, $tag, $put ): array {
			$user = wp_insert_user( array( 'user_login' => "$tag-$name", 'user_email' => "$tag-$name@example.test", 'user_pass' => wp_generate_password( 24 ), 'first_name' => 'Nour', 'role' => 'customer' ) );
			$s->track_user( $user );
			$put( 'account', (string) $user, $keys );
			return array( 'id' => $user, 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $user, time() + HOUR_IN_SECONDS, 'logged_in' ) );
		};
		$sent = static fn ( array $who ): string => $who['name'] . '=' . rawurlencode( $who['value'] );

		// FR-011: a WooCommerce endpoint, with the rule its address needs. The rules are made by the command every deploy runs.
		$check( 'saved' === ( WC()->query->get_query_vars()['saved'] ?? '' ), 'FR-011 saved is an account endpoint' );
		$check( array() !== preg_grep( '#saved\(/\(\.\*\)\)\?/\?\$$#', array_keys( (array) get_option( 'rewrite_rules' ) ) ), 'FR-011 the endpoint has its rewrite rule (wp mizzey languages provision has run)' );

		$first  = $shopper( 'first', array( 'lamp', 'oil' ) );
		$second = $shopper( 'second', array( 'theirs' ) );
		$bare   = $shopper( 'bare', array() );
		$guest  = bin2hex( random_bytes( 32 ) );
		$put( 'guest', hash( 'sha256', $guest ), array( 'candle' ) );
		$row_of = static fn ( array $who ): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE owner_id = %s ORDER BY id LIMIT 1", (string) $who['id'] ) ); // phpcs:ignore WordPress.DB
		$saves  = static fn ( array $who ): array => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE owner_id = %s ORDER BY id", (string) $who['id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$line   = curl_init();
		$plan   = array();
		foreach ( array( 'en' => 'Saved for later', 'ar' => 'محفوظ لوقت لاحق' ) as $lang => $title ) {
			do_action( 'wpml_switch_language', $lang );
			$account = trailingslashit( sign_in_account_url( $lang ) );
			$place   = $account . 'saved/';
			$plan['languages'][ $lang ] = array( 'account' => $account, 'saved' => $place, 'cart' => wc_get_cart_url(), 'rest' => rest_url( 'wc/store/v1/cart' ) );
			$shown = static fn ( string $body ): array => preg_match_all( '#<li\b[^>]*\sdata-saved="(\d+)"#', $body, $m ) ? $m[1] : array();

			$mine = t193_get( $line, $place, $sent( $first ) );
			$check( 200 === $mine['code'] && 2 === count( $shown( $mine['body'] ) ) && str_contains( $mine['body'], 'mizzey-saved--page' ) && ! str_contains( $mine['body'], '<details class="mizzey-saved"' ), "$lang FR-012 the page shows the account's two saves in a box that does not fold ({$mine['code']})" );
			preg_match( '#<title>(.*?)</title>#s', $mine['body'], $named );
			preg_match( '#<h1\b[^>]*id="mizzey-saved-title"[^>]*>(.*?)</h1>#s', $mine['body'], $lid );
			$check( str_contains( html_entity_decode( $named[1] ?? '' ), $title ) && str_starts_with( trim( wp_strip_all_tags( $lid[1] ?? '' ) ), $title ), "$lang FR-011 the document and the lid carry the title \"$title\" (" . trim( $named[1] ?? '' ) . ')' );
			$check( str_contains( $mine['cache'], 'no-store' ) && str_contains( $mine['cache'], 'private' ), "$lang FR-015 the page is sent no-store, private ({$mine['cache']})" );
			$check( 1 === preg_match_all( '#saved_list_viewed#', $mine['body'] ) && 1 === preg_match( '#saved_list_viewed[^}]*place[^}]*account#', $mine['body'] ), "$lang FR-017 a view of the page tells saved_list_viewed once, with place account" );

			// Right after, on the same connection: the second account's own, whatever the address asks for.
			foreach ( array( $place, add_query_arg( array( 'owner_id' => $first['id'], 'user' => $first['id'], 'id' => $row_of( $first ), 'mizzey_saved_id' => $row_of( $first ) ), $place ) ) as $at => $url ) {
				$other = t193_get( $line, $url, $sent( $second ) );
				$check( array( (string) $row_of( $second ) ) === $shown( $other['body'] ) && ! str_contains( $other['body'], "$tag lamp" ), "$lang FR-015 the second account sees its own save only" . ( $at ? ', with the first account named in the address' : ', right after the first on the same connection' ) );
			}

			// FR-013 without script: a form refused before anything is done comes back to this page with the reason, not to the cart.
			$held = $saves( $first );
			$post = wp_remote_post( $plan['languages'][ $lang ]['cart'], array( // storefront-guard: exempt, a refused form post answered by a redirect, not a page.
				'timeout' => 60, 'redirection' => 0, 'headers' => array( 'Cookie' => $sent( $first ), 'Origin' => untrailingslashit( home_url() ) ),
				'body' => array( 'mizzey_saved' => 'remove', 'mizzey_saved_id' => $row_of( $first ), 'mizzey_saved_place' => 'account', 'woocommerce-cart-nonce' => 'bad' ),
			) );
			$to   = (string) wp_remote_retrieve_header( $post, 'location' );
			$told = t193_get( $line, $place, $sent( $first ) );
			$why  = 'ar' === $lang ? 'يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى.' : 'Please reload the page and try again.';
			$check( 302 === wp_remote_retrieve_response_code( $post ) && $place === $to, "$lang FR-013 a refused form comes back to the saved page (" . rawurldecode( $to ) . ')' );
			$check( substr_count( $told['body'], $why ) > substr_count( $mine['body'], $why ), "$lang FR-013 the page says why the form was refused" );
			$check( $held === $saves( $first ) && 2 === count( $shown( $told['body'] ) ), "$lang FR-008 the refused form changed nothing" );

			// Nothing saved: the drawn card, and the way still in the pills and the menu, without a number.
			$none = t193_get( $line, $place, $sent( $bare ) );
			$ways = preg_match_all( '#<li\b[^>]*\sdata-saved-way[^>]*>.*?</li>#s', $none['body'], $m ) ? $m[0] : array();
			$plain = array_filter( $ways, static fn ( string $way ): bool => str_contains( $way, 'href="' . esc_url( $place ) . '"' ) && 1 === preg_match( '#<bdi\b[^>]*></bdi>#', $way ) );
			$check( 200 === $none['code'] && str_contains( $none['body'], 'mizzey-account-saved__picture' ) && array() === $shown( $none['body'] ), "$lang FR-012 nothing saved: the drawn card" );
			$check( 2 <= count( $ways ) && count( $ways ) === count( $plain ), "$lang FR-011 nothing saved: the pill and the menu's line are there, without a number (" . count( $plain ) . ' of ' . count( $ways ) . ')' );
			$check( ! str_contains( $none['body'], 'saved_list_viewed' ), "$lang FR-017 nothing saved is no view of a list" );

			// FR-014: signed out, the sign-in, which comes back here; a guest's own saves are never on it.
			$out = t193_get( $line, $place, 'mizzey_saved=' . $guest );
			preg_match( '#data-mizzey-required="sign-in".*?<a\b[^>]*href="([^"]*)"#s', $out['body'], $in );
			$back = (string) ( wp_parse_args( (string) wp_parse_url( html_entity_decode( $in[1] ?? '', ENT_QUOTES ), PHP_URL_QUERY ) )['redirect_to'] ?? '' );
			$check( $place === $back && array() === $shown( $out['body'] ) && ! str_contains( $out['body'], "$tag candle" ), "$lang FR-014 signed out: the sign-in, which returns to the saved page ($back), and no guest's saves" );
		}
		do_action( 'wpml_switch_language', 'en' );

		// FR-008 on this page: another account's save is not found, and an answer in place carries the asker's own list, kept nowhere.
		$body = t193_get( $line, $plan['languages']['en']['saved'], $sent( $first ) )['body'];
		curl_close( $line );
		preg_match( '#data-cart-status="([^"]*)"#', $body, $status );
		$words  = (array) json_decode( html_entity_decode( $status[1] ?? '', ENT_QUOTES ), true );
		$jar    = array( new \WP_Http_Cookie( array( 'name' => $first['name'], 'value' => $first['value'] ) ) );
		$heads  = array( 'Origin' => untrailingslashit( home_url() ), 'X-Mizzey-Cart' => 'account', 'X-WP-Nonce' => (string) ( $words['restNonce'] ?? '' ), 'X-Mizzey-Nonce' => (string) ( $words['cartNonce'] ?? '' ) );
		$theirs = $row_of( $second );
		$tried  = sign_in_json( 'POST', rest_url( "mizzey/v1/saved/$theirs/remove" ), array( 'request' => bin2hex( random_bytes( 18 ) ) ), $heads, $jar );
		$check( 404 === $tried['status'] && $theirs === $row_of( $second ), "FR-015 the first account cannot remove the second's save ({$tried['status']})" );
		$bad = sign_in_json( 'POST', rest_url( 'mizzey/v1/saved/' . $row_of( $first ) . '/remove' ), array( 'request' => bin2hex( random_bytes( 18 ) ) ), array( 'X-Mizzey-Nonce' => 'bad' ) + $heads, $jar );
		$check( $bad['status'] >= 400 && $bad['status'] < 500 && 2 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE owner_id = %s", (string) $first['id'] ) ), "FR-008 a bad nonce changes nothing ({$bad['status']})" ); // phpcs:ignore WordPress.DB
		$read = sign_in_json( 'GET', rest_url( 'mizzey/v1/saved' ), null, $heads, $jar );
		$html = (string) ( $read['data']['mizzey_page']['html'] ?? '' );
		$check( is_int( $read['data']['mizzey_page']['wished'] ?? null ), 'FR-011 the answer carries the number on the Wishlist for the header' );
		$kept = strtolower( sign_in_header( $read, 'Cache-Control' ) );
		$check( 200 === $read['status'] && str_contains( $html, "$tag lamp" ) && ! str_contains( $html, "$tag theirs" ) && str_contains( $html, 'mizzey-saved--page' ) && str_contains( $kept, 'no-store' ) && str_contains( $kept, 'private' ), "FR-013 FR-015 the list read in place is this account's page, no-store, private ({$read['status']}, $kept)" );

		// The browser: thirteen saves (folded at 12), a dropped price and one not available now among the first.
		$many = array( 'lamp', 'oil', 'vase', 'candle', 'lamp', 'candle', 'lamp', 'candle', 'lamp', 'candle', 'lamp', 'candle', 'lamp' );
		$plan['bare'] = $bare;
		$plan['seed'] = $products['candle']->get_id();
		foreach ( array( 'chromium', 'webkit' ) as $engine ) {
			foreach ( array( 'en', 'ar' ) as $lang ) {
				foreach ( array( 390, 1440 ) as $width ) {
					$plan['users'][ "$engine-$lang-$width" ] = $shopper( "$engine-$lang-$width", $many );
				}
			}
		}
		$plan['nojs'] = $shopper( 'nojs', array( 'lamp', 'candle' ) );
		foreach ( array( 'chromium', 'webkit' ) as $engine ) {
			$forget();
			file_put_contents( $file, wp_json_encode( array( 'engine' => $engine ) + $plan ) );
			$out  = array();
			$code = 0;
			exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/account-saved.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
			foreach ( $out as $said ) {
				$s->note( "$engine: $said" );
			}
			$check( 0 === $code && in_array( '4 combinations passed', $out, true ), "$engine: every combination passed" );
		}
		return $ok;
	}
);
