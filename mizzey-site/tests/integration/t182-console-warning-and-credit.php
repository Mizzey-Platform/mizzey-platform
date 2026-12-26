<?php
/**
 * t182, specs/085-console-warning-and-credit, over HTTP as a browser does.
 *
 * Part A (slice 1, the warning): the home page, a product page, the cart and My Account carry exactly one data tag
 * of the `mizzey-site/console` script module, in each language with that language's strings, and name the module in
 * their import map without loading it (ui.js imports it after the load event), and that address serves the module
 * as JavaScript; a wp-admin screen and wp-login.php carry no data tag and neither name nor load the module; no page
 * gained a script file or a generator mark.
 *
 * Part B (slice 2, the credit): on a fresh site /humans.txt is 404 and the script holds an empty credit; an
 * Administrator saving the setting on with a made-up line makes /humans.txt answer 200 in plain text with noindex and
 * puts the line in the script of a page fetched after the save, with the page cache on; on with empty text is 404; off
 * again is 404 and the script is back to empty; /ar/humans.txt is 404; a Shop manager and the Marketing role get no
 * menu entry and a refusal at the page, at its save and at options.php; the home page's head, structured data, the sitemap and
 * robots.txt never hold the line or the link. The scenario leaves the option deleted.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Admin\StoreSection;
use MizzeySite\Performance\RedisSettings;
use MizzeySite\Roles\MarketingRole;
use MizzeySite\Security\SiteCredit;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

const T182_LINE = 'Designed and built by Example Studio';
const T182_LINK = 'https://example.com';

/**
 * A signed-in member of staff's cookies, enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t182_staff( Scenario $s, string $role ): array {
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

/**
 * A guest answer with its headers.
 *
 * @return array{status:int,body:string,type:string,robots:string,cache:string,sniff:string}
 */
function t182_get( string $url, string $method = 'GET' ): array {
	$r = wp_remote_request( $url, array( 'method' => $method, 'timeout' => 30, 'redirection' => 0 ) ); // storefront-guard: exempt, the scenario reads the raw answer and its headers.
	if ( is_wp_error( $r ) ) {
		return array( 'status' => 0, 'body' => '', 'type' => '', 'robots' => '', 'cache' => '', 'sniff' => '' );
	}
	return array(
		'status' => (int) wp_remote_retrieve_response_code( $r ),
		'body'   => (string) wp_remote_retrieve_body( $r ),
		'type'   => (string) wp_remote_retrieve_header( $r, 'content-type' ),
		'robots' => (string) wp_remote_retrieve_header( $r, 'x-robots-tag' ),
		'cache'  => (string) wp_remote_retrieve_header( $r, 'x-mizzey-cache' ),
		'sniff'  => (string) wp_remote_retrieve_header( $r, 'x-content-type-options' ),
	);
}

/**
 * The console module's data tags on a page, each as its three values (headline, sentence, credit), or null when
 * unreadable.
 *
 * @return list<?array>
 */
function t182_scripts( string $html ): array {
	preg_match_all( '/<script[^>]*\bid=["\']wp-script-module-data-mizzey-site\/console["\'][^>]*>(.*?)<\/script>/s', $html, $m );
	$out = array();
	foreach ( $m[1] as $code ) {
		$data  = json_decode( trim( $code ), true );
		$out[] = is_array( $data ) && 3 === count( $data ) ? $data : null;
	}
	return $out;
}

/** The product's Arabic record, made as t138 makes it; its id, tracked for removal. */
function t182_arabic( Scenario $s, int $id, string $title ): int {
	global $sitepress;
	do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => 'post_product', 'trid' => apply_filters( 'wpml_element_trid', null, $id, 'post_product' ), 'language_code' => 'en' ) );
	$sitepress->make_duplicate( $id, 'ar' );
	$copy = (int) apply_filters( 'wpml_object_id', $id, 'product', false, 'ar' );
	if ( $copy > 0 ) {
		$s->track_post( $copy );
		wp_update_post( array( 'ID' => $copy, 'post_title' => $title ) );
	}
	return $copy;
}

/** The Arabic address of a page. */
function t182_ar( string $url ): string {
	return (string) apply_filters( 'wpml_permalink', $url, 'ar' );
}

$t182_part_a = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$product = $s->simple_product( 't182 ' . wp_rand( 1000, 9999 ) . ' serum', '120.00', null );
	$copy    = t182_arabic( $s, $product->get_id(), 'سيروم t182' );
	$check( $copy > 0, 'setup: the product has its Arabic record (' . $copy . ')' );
	$pages   = array(
		'home'       => array( home_url( '/' ), t182_ar( home_url( '/' ) ) ),
		// Through WPML's filter, as t112 and t133 do: a record made in this run is not yet known to WPML's in-memory
		// language cache, so get_permalink() alone can give the address without the Arabic prefix (the English page).
		'product'    => array( (string) get_permalink( $product->get_id() ), $copy > 0 ? t182_ar( (string) get_permalink( $copy ) ) : '' ),
		'cart'       => array( wc_get_cart_url(), t182_ar( wc_get_cart_url() ) ),
		'my account' => array( (string) wc_get_page_permalink( 'myaccount' ), t182_ar( (string) wc_get_page_permalink( 'myaccount' ) ) ),
	);
	$words   = array(
		'en' => array( 'Stop!', 'This is a browser feature for developers.' ),
		'ar' => array( 'توقّف!', 'هذه أداة في المتصفح مخصّصة للمطوّرين.' ),
	);
	$served = array();
	foreach ( $pages as $name => $urls ) {
		foreach ( array( 'en' => $urls[0], 'ar' => $urls[1] ) as $lang => $address ) {
			$page    = t182_get( $address );
			$scripts = t182_scripts( $page['body'] );
			$check( 200 === $page['status'], "setup: {$name} ({$lang}) answered 200 ({$page['status']}, {$address})" );
			$check( 1 === count( $scripts ), "FR-001 {$name} ({$lang}) carries exactly one console script (" . count( $scripts ) . ')' );
			$data = $scripts[0] ?? null;
			$check( is_array( $data ) && $words[ $lang ][0] === $data[0] && str_starts_with( (string) $data[1], $words[ $lang ][1] ), "AC-2 {$name} ({$lang}) holds that language's headline and sentence (" . wp_json_encode( $data, JSON_UNESCAPED_UNICODE ) . ')' );
			$mapped = 1 === preg_match( '/<script[^>]*type=["\']importmap["\'][^>]*>[^<]*"mizzey-site(?:\\\\)?\/console":"([^"]*console-warning\.js[^"]*)"/', $page['body'], $map );
			$check( $mapped, "FR-001 {$name} ({$lang}) names the module in its import map" );
			if ( $mapped && ! isset( $served[ $map[1] ] ) ) {
				// The address the browser imports, once per address: the module itself, as JavaScript.
				$url               = str_replace( '\\/', '/', html_entity_decode( $map[1], ENT_QUOTES ) );
				$file              = t182_get( $url );
				$served[ $map[1] ] = true;
				$check( 200 === $file['status'], "FR-001 the import map's address of the module answers 200 ({$file['status']}, {$url})" );
				$check( 1 === preg_match( '#^(?:text|application)/javascript\b#i', $file['type'] ), "FR-001 it is served as JavaScript ({$file['type']})" );
				$check( str_contains( $file['body'], 'wp-script-module-data-mizzey-site/console' ), 'FR-001 it is the console module, reading its own data tag' );
			}
			$check( 0 === preg_match( '/<(?:script|link)\b[^>]*console-warning\.js/', $page['body'] ), "AC-1 {$name} ({$lang}) loads no console script with the page" );
			$check( 0 === preg_match( '/<meta[^>]+name=["\']generator["\']/i', $page['body'] ), "AC-5 {$name} ({$lang}) carries no generator mark at all" );
		}
	}

	list( , $cookies ) = t182_staff( $s, 'administrator' );
	$admin = two_factor_http( 'GET', admin_url( 'index.php' ), array(), $cookies );
	$check( 200 === $admin['status'], 'setup: the dashboard answered 200 to the Administrator (' . $admin['status'] . ')' );
	$check( array() === t182_scripts( $admin['body'] ), 'AC-5 a wp-admin screen carries no console script' );
	$check( ! str_contains( $admin['body'], 'console-warning.js' ) && ! str_contains( $admin['body'], 'mizzey-site/console' ) && ! str_contains( $admin['body'], 'mizzey-site\\/console' ), 'AC-5 a wp-admin screen neither names nor loads the console module' );
	$login = two_factor_http( 'GET', wp_login_url() );
	$check( 200 === $login['status'], 'setup: wp-login.php answered 200 (' . $login['status'] . ')' );
	$check( array() === t182_scripts( $login['body'] ), 'AC-5 wp-login.php carries no console script' );
	$check( ! str_contains( $login['body'], 'console-warning.js' ) && ! str_contains( $login['body'], 'mizzey-site/console' ) && ! str_contains( $login['body'], 'mizzey-site\\/console' ), 'AC-5 wp-login.php neither names nor loads the console module' );
	return $ok;
};

$t182_part_b = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$s->on_finish(
		static function (): void {
			delete_option( SiteCredit::OPTION );
			wp_set_current_user( 0 );
		}
	);
	delete_option( SiteCredit::OPTION );
	$humans = rtrim( (string) get_option( 'home' ), '/' ) . '/humans.txt';
	$home   = home_url( '/' );
	$credit = static function () use ( $home ): ?string {
		$data = t182_scripts( t182_get( $home )['body'] )[0] ?? null;
		return is_array( $data ) ? (string) $data[2] : null;
	};

	// ---- Fresh site ---------------------------------------------------------------------------------------------
	$check( 404 === t182_get( $humans )['status'], 'FR-014 on a fresh site /humans.txt is 404' );
	$check( '' === $credit(), 'FR-014 on a fresh site the console script holds an empty credit' );
	t182_get( $home ); // A second guest visit, so the home page is in the page cache before the save.
	$cached = t182_get( $home )['cache'];
	// The page cache runs only where Redis is set; there it must have answered from the cache before the save.
	$redis = null !== RedisSettings::fromEnvironment();
	if ( $redis ) {
		$check( 'hit' === $cached, 'FR-015 before the save the home page is answered from the page cache (' . $cached . ')' );
	} else {
		$s->note( 'NOTE  FR-015 no Redis on this site, so the page cache is off and only the fresh line is checked' );
	}

	// ---- Saved on by an Administrator, through the settings form --------------------------------------------------
	list( , $admin ) = t182_staff( $s, 'administrator' );
	$credit_page     = StoreSection::address( StoreSection::SITE, 'credit' );
	$save            = static function ( array $value ) use ( $admin, $credit_page ): array {
		$form = two_factor_http( 'GET', $credit_page, array(), $admin );
		// The nonce of this form: an admin notice above it (the PayTabs keys notice, for a store manager) has its own.
		preg_match( '/name="action" value="' . preg_quote( SiteCredit::ACTION, '/' ) . '".*?name="_wpnonce" value="([^"]+)/s', $form['body'], $nonce );
		$fields = array( 'action' => SiteCredit::ACTION, '_wpnonce' => $nonce[1] ?? '' );
		foreach ( $value as $key => $field ) {
			$fields[ SiteCredit::OPTION . "[{$key}]" ] = $field;
		}
		return two_factor_http( 'POST', admin_url( 'admin-post.php' ), $fields, $admin );
	};
	$page = two_factor_http( 'GET', $credit_page, array(), $admin );
	$check( 200 === $page['status'] && str_contains( $page['body'], SiteCredit::OPTION . '[text]' ), 'AC-7 the Administrator reaches the Site credit page (' . $page['status'] . ')' );
	$check( str_contains( two_factor_http( 'GET', admin_url( 'index.php' ), array(), $admin )['body'], 'page=' . StoreSection::SITE ), 'AC-4 the Administrator menu holds the page of the Site credit tab (the control for the refusals below)' );
	$forged = two_factor_http( 'POST', admin_url( 'admin-post.php' ), array( 'action' => SiteCredit::ACTION, '_wpnonce' => 'not-a-nonce', SiteCredit::OPTION . '[on]' => 'yes', SiteCredit::OPTION . '[text]' => T182_LINE ), $admin );
	wp_cache_flush();
	$check( false === get_option( SiteCredit::OPTION ), 'AC-4 an Administrator save with a bad nonce is refused (' . $forged['status'] . ') and nothing is stored' );
	$saved = $save( array( 'on' => 'yes', 'text' => T182_LINE, 'link' => T182_LINK ) );
	$check( 302 === $saved['status'], 'setup: the save is accepted and sends the screen back (' . $saved['status'] . ')' );
	wp_cache_flush();
	$file = t182_get( $humans );
	$check( 200 === $file['status'], 'FR-013 switched on with a line, /humans.txt answers 200 (' . $file['status'] . ')' );
	$check( 'text/plain; charset=utf-8' === strtolower( $file['type'] ), 'FR-013 it is plain text in UTF-8 (' . $file['type'] . ')' );
	$check( 'nosniff' === strtolower( $file['sniff'] ), 'FR-013 the browser is told not to guess another type (' . $file['sniff'] . ')' );
	$check( str_contains( strtolower( $file['robots'] ), 'noindex' ), 'AC-6 it carries noindex (' . $file['robots'] . ')' );
	$check( "/* TEAM */\n" . T182_LINE . "\n" . T182_LINK . "\n" === $file['body'], 'FR-013 it holds the line and the link and nothing more (' . wp_json_encode( $file['body'] ) . ')' );
	$check( 200 === t182_get( $humans, 'HEAD' )['status'], 'FR-013 HEAD answers too' );
	$after = t182_get( $home );
	if ( $redis ) {
		$check( 'miss' === $after['cache'], 'FR-015 the first page fetched after the save is built afresh (' . $after['cache'] . ')' );
	}
	$check( T182_LINE . ' ' . T182_LINK === ( t182_scripts( $after['body'] )[0][2] ?? null ), 'FR-011, FR-015 the line is in the console script of a page fetched after the save (cache was ' . ( '' !== $cached ? $cached : 'not reported' ) . ', now ' . ( '' !== $after['cache'] ? $after['cache'] : 'not reported' ) . ')' );
	$check( 404 === t182_get( rtrim( (string) get_option( 'home' ), '/' ) . '/ar/humans.txt' )['status'], 'FR-014 the Arabic address of the file is 404' );

	// ---- Never in what search engines read ----------------------------------------------------------------------
	$head = strstr( $after['body'], '</head>', true );
	preg_match_all( '/<script[^>]+application\/ld\+json[^>]*>(.*?)<\/script>/s', $after['body'], $ld );
	$read = array(
		'home head'       => false === $head ? $after['body'] : $head,
		'structured data' => implode( "\n", $ld[1] ),
		'robots.txt'      => t182_get( home_url( '/robots.txt' ) )['body'],
	);
	foreach ( array( '/wp-sitemap.xml', '/wp-sitemap-posts-page-1.xml' ) as $path ) {
		$map = t182_get( home_url( $path ) );
		$check( 200 === $map['status'], "setup: {$path} answered 200 ({$map['status']})" );
		$read[ "sitemap {$path}" ] = $map['body'];
	}
	foreach ( $read as $name => $body ) {
		$check( ! str_contains( $body, 'Example Studio' ) && ! str_contains( $body, 'example.com' ), "AC-6 the {$name} holds neither the line nor the link" );
	}

	// ---- Staff who are not Administrators ---------------------------------------------------------------------
	foreach ( array( 'shop_manager', MarketingRole::ROLE ) as $role ) {
		list( $staff, $cookies ) = t182_staff( $s, $role );
		$dash              = two_factor_http( 'GET', admin_url( 'index.php' ), array(), $cookies );
		$check( ! str_contains( $dash['body'], 'page=' . StoreSection::SITE ), "AC-4 the {$role} menu has no entry that leads to Site credit" );
		$open = two_factor_http( 'GET', $credit_page, array(), $cookies );
		$check( 200 !== $open['status'] || ! str_contains( $open['body'], SiteCredit::OPTION . '[text]' ), "AC-4 the {$role} is refused at the page's address ({$open['status']})" );
		$nonce = two_factor_nonce( $staff, $cookies, SiteCredit::ACTION );
		$post  = two_factor_http( 'POST', admin_url( 'admin-post.php' ), array( 'action' => SiteCredit::ACTION, '_wpnonce' => $nonce, SiteCredit::OPTION . '[on]' => 'yes', SiteCredit::OPTION . '[text]' => 'Changed by staff' ), $cookies );
		wp_cache_flush();
		$check( 403 === $post['status'] && T182_LINE === ( get_option( SiteCredit::OPTION )['text'] ?? null ), "AC-4 the {$role} is refused at the save ({$post['status']}) and the setting is unchanged" );
		$nonce = two_factor_nonce( $staff, $cookies, SiteCredit::PAGE . '-options' );
		$post  = two_factor_http( 'POST', admin_url( 'options.php' ), array( 'option_page' => SiteCredit::PAGE, 'action' => 'update', '_wpnonce' => $nonce, SiteCredit::OPTION . '[on]' => 'yes', SiteCredit::OPTION . '[text]' => 'Changed by staff' ), $cookies );
		wp_cache_flush();
		$check( T182_LINE === ( get_option( SiteCredit::OPTION )['text'] ?? null ), "AC-4 the {$role} is refused at options.php ({$post['status']}) and the setting is unchanged" );
	}

	// ---- On with empty text, then off -------------------------------------------------------------------------
	$save( array( 'on' => 'yes', 'text' => '', 'link' => T182_LINK ) );
	wp_cache_flush();
	$check( 404 === t182_get( $humans )['status'], 'FR-014 switched on with no line, /humans.txt is 404' );
	$save( array( 'text' => T182_LINE, 'link' => T182_LINK ) );
	wp_cache_flush();
	$check( 404 === t182_get( $humans )['status'], 'FR-014 switched off again, /humans.txt is 404' );
	$check( '' === $credit(), 'FR-014 switched off again, the console script holds an empty credit' );
	return $ok;
};

// One scenario, so the runner (which keeps the last verdict line) reports every part; a later part runs even when an
// earlier one fails.
run(
	new Scenario( 't182-console-warning-and-credit', 'NFR-05: the console warning on every storefront page, and the site credit behind an Administrator setting' ),
	static function ( Scenario $s ) use ( $t182_part_a, $t182_part_b ): bool {
		$a = $t182_part_a( $s );
		$b = $t182_part_b( $s );
		return $a && $b;
	}
);
