<?php
/**
 * t180, spec 071 FR-001 and FR-007: a listing's sorting, a filter, paging and a product link change the page in place
 * for a guest and for a signed-in member of staff with the toolbar showing, whose toolbar follows the page (the
 * owner's report of 21 December 2026: with the toolbar every change loaded the page in full).
 *
 * The runtime is prepared here and the browser part is mizzey-site/tests/browser/in-place-signed-in.cjs, in Chromium
 * and in WebKit:
 *
 * - a category with two child categories and one product more than a listing page holds, the stock stand-in on;
 * - an administrator, whose sign-in cookie the browser is given.
 *
 * Everything made here is prefixed "ips-" and removed; the option it sets is restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/**
 * Run the browser script on a plan, in one engine.
 *
 * @return array<string,mixed>
 */
function t180_browser( array $plan ): array {
	$file = wp_tempnam( 't180-plan' );
	try {
		file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out  = array();
		$code = 0;
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/in-place-signed-in.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		$json = json_decode( (string) end( $out ), true );
		return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
	} finally {
		wp_delete_file( $file );
	}
}

run(
	new Scenario( 't180-in-place-signed-in', 'Spec 071 FR-001, FR-007: sorting, a filter, paging and a product link change in place for a guest and with the toolbar' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'ips-' . strtolower( wp_generate_password( 5, false, false ) );
		do_action( 'wpml_switch_language', 'en' );

		$fixture_was = get_option( FixtureStockSource::OPTION );
		$s->on_finish(
			static function () use ( $fixture_was ): void {
				false === $fixture_was ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $fixture_was );
			}
		);
		update_option( FixtureStockSource::OPTION, 'yes' );

		$parent = wp_insert_term( "{$tag} Beauty", 'product_cat' );
		if ( is_wp_error( $parent ) ) {
			throw new \RuntimeException( $parent->get_error_message() );
		}
		$children = array();
		foreach ( array( 'Skin', 'Hair' ) as $name ) {
			$child = wp_insert_term( "{$tag} {$name}", 'product_cat', array( 'parent' => (int) $parent['term_id'] ) );
			if ( is_wp_error( $child ) ) {
				throw new \RuntimeException( $child->get_error_message() );
			}
			$children[] = (int) $child['term_id'];
		}
		$s->on_finish(
			static function () use ( $parent, $children ): void {
				foreach ( $children as $child ) {
					wp_delete_term( $child, 'product_cat' );
				}
				wp_delete_term( (int) $parent['term_id'], 'product_cat' );
			}
		);
		// One product more than a listing page holds, so there is a page 2.
		for ( $i = 0; $i <= \MizzeySite\Storefront\Listing::PER_PAGE; ++$i ) {
			$product = $s->simple_product( "{$tag} Product {$i}", (string) ( 100 + $i * 10 ), null );
			$product->set_category_ids( array( $children[ $i % 2 ] ) );
			$product->set_stock_status( 'instock' );
			$product->save();
		}

		$admin = wp_insert_user( array( 'user_login' => "{$tag}-a", 'user_email' => "{$tag}-a@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'administrator' ) );
		$check( ! is_wp_error( $admin ), 'an administrator to sign in is made' );
		if ( is_wp_error( $admin ) ) {
			return false;
		}
		$s->track_user( (int) $admin );
		// Staff are enrolled in two-factor sign-in where it is enforced, and the cookie carries a real session token: a
		// cookie without one is refused by WordPress, so the browser would be a guest with no toolbar (as t103 signs in).
		if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
			require_once __DIR__ . '/_two_factor.php';
			two_factor_enrol( get_userdata( (int) $admin ) );
		}
		$expiry = time() + HOUR_IN_SECONDS;
		$token  = \WP_Session_Tokens::get_instance( (int) $admin )->create( $expiry );
		wp_set_current_user( 0 );

		$listing = (string) get_term_link( (int) $parent['term_id'], 'product_cat' );
		$answer  = wp_remote_get( $listing, array( 'timeout' => 60 ) );
		storefront_refuse_shell( $listing, (int) wp_remote_retrieve_response_code( $answer ), (string) wp_remote_retrieve_body( $answer ) );

		$visitors = array(
			'guest' => array( 'signIn' => null, 'toolbar' => false ),
			'staff' => array(
				'signIn'  => array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( (int) $admin, $expiry, 'logged_in', $token ) ),
				'toolbar' => true,
			),
		);
		foreach ( array( 'chromium', 'webkit' ) as $engine ) {
			foreach ( $visitors as $who => $visitor ) {
				$result = t180_browser( array( 'engine' => $engine, 'listing' => $listing ) + $visitor );
				if ( ! empty( $result['skipped'] ) ) {
					$check( false, "{$engine}: the required browser is installed ({$result['skipped']})" );
					continue;
				}
				$check( empty( $result['error'] ), "{$engine} {$who}: the browser ran" . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 1500 ) ) );
				foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
					$check( true === $row['ok'], "{$engine}: " . (string) $row['what'] );
				}
				$check( count( (array) ( $result['checks'] ?? array() ) ) >= ( $visitor['toolbar'] ? 11 : 10 ), "{$engine} {$who}: the browser made every check (" . count( (array) ( $result['checks'] ?? array() ) ) . ')' );
			}
		}

		return $ok;
	}
);
