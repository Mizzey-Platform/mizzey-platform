<?php
/**
 * t196, specs/092-mizzey-admin-section, over HTTP as signed-in staff, as a browser does. Part A (slice 1, the page and
 * who sees it): an Administrator, a Shop manager and the Marketing account each get the Mizzey store page with their
 * own cards and no other, and find it in the admin menu; the CoreX menu's own link opens it for the two who have no
 * CoreX Overview; a customer gets nothing; and every address a linked card opens answers a Shop manager with the
 * heading that card names.
 *
 * It only reads screens. The four accounts made here are registered for removal as soon as each exists.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

/**
 * The cookies of a new signed-in account of a role, enrolled in two-factor sign-in where it is enforced.
 *
 * @return list<\WP_Http_Cookie>
 */
function t196_staff( Scenario $s, string $role ): array {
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
	return $cookies;
}

/** The text of each element of the given tags on a page, in order. */
function t196_texts( string $html, string $tags ): array {
	preg_match_all( '/<(' . $tags . ')\b[^>]*>(.*?)<\/\1>/s', $html, $m );
	return array_map( static fn ( $text ) => trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES ) ), $m[2] );
}

/** The cards on the page: name => address. */
function t196_cards( string $html ): array {
	preg_match_all( '/<li class="mizzey-store__card">\s*<a href="([^"]*)"[^>]*>(.*?)<\/a>/s', $html, $m );
	$text = static fn ( $given ) => html_entity_decode( $given, ENT_QUOTES );
	return array_combine( array_map( $text, $m[2] ), array_map( $text, $m[1] ) );
}

/** Where the CoreX entry of the admin menu leads, or '' when the menu has none. */
function t196_corex_link( string $html ): string {
	return 1 === preg_match( '/<li[^>]*id=["\']toplevel_page_corex-settings["\'][^>]*>\s*<a href=["\']([^"\']*)["\']/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
}

$t196_part_a = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = static function ( bool $held, string $what ) use ( $s, &$ok ): void {
		$ok = $ok && $held;
		$s->note( ( $held ? 'ok' : 'FAIL' ) . ' - ' . $what );
	};
	$url      = admin_url( 'admin.php?page=mizzey-store' );
	$manager  = array(
		'Shop front'                   => array( 'Store words', 'Popular now', 'Search synonyms', 'Languages check', 'Product page', 'Shop pages', 'Store contact', 'Promotional banners' ),
		'Orders, delivery and payment' => array( 'Carrier statuses', 'Address list', 'Invoices', 'Card payments', 'Cart and promotions' ),
		'Stock'                        => array( 'Stock source and ERP' ),
		'Customers and marketing'      => array( 'Sign-ups', 'Marketing tags', 'Search engines', 'Google sign-in' ),
	);
	$expected = array(
		'administrator'    => $manager + array( 'Owner only' => array( 'Limits and bot check', 'Activity log', 'Email delivery', 'Second release', 'Site credit' ) ),
		'shop_manager'     => $manager,
		'mizzey_marketing' => array( 'Shop front' => array( 'Promotional banners' ), 'Customers and marketing' => array( 'Marketing tags' ) ),
	);

	$cookies = array();
	$cards   = array();
	foreach ( $expected as $role => $groups ) {
		$cookies[ $role ] = t196_staff( $s, $role );
		$answer           = two_factor_http( 'GET', $url, array(), $cookies[ $role ] );
		$cards[ $role ]   = t196_cards( $answer['body'] );
		$page             = (string) strstr( $answer['body'], '<div class="wrap mizzey-store">' );
		$headings         = t196_texts( $page, 'h2' );
		$check( 200 === $answer['status'] && array( 'Mizzey store' ) === t196_texts( $page, 'h1' ), "AC-1 $role: the page answers 200 under its one heading (answered {$answer['status']})" );
		$check( array_merge( ...array_values( $groups ) ) === array_keys( $cards[ $role ] ), "AC-4 $role: the page prints that role's cards and no other: " . implode( ', ', array_keys( $cards[ $role ] ) ) );
		$check( array_keys( $groups ) === $headings, "AC-4 $role: only the groups that hold a card are printed: " . implode( ', ', $headings ) );
		$check( str_contains( $answer['body'], 'assets/admin-store-section.css' ), "AC-6 $role: the page loads its sheet" );

		// CoreX's own first page is for an Administrator only, so its menu opens at our page for everyone else.
		$leads = 'administrator' === $role ? 'admin.php?page=corex-settings' : 'admin.php?page=mizzey-store';
		$found = t196_corex_link( $answer['body'] );
		$check( $leads === $found, "AC-1 $role: the CoreX menu opens at $leads (found '$found')" );
		$check( 1 === preg_match( '/<li[^>]*><a href=["\']admin\.php\?page=mizzey-store["\'][^>]*>Mizzey store<\/a>/', $answer['body'] ), "AC-1 $role: the menu lists Mizzey store" );
	}

	$answer = two_factor_http( 'GET', $url, array(), t196_staff( $s, 'customer' ) );
	$check( 200 !== $answer['status'] && ! str_contains( $answer['body'], 'mizzey-store__card' ), "AC-4 a customer is refused and sees no card (answered {$answer['status']})" );

	$linked = array(
		'Product page'         => array( 'Product page' ),
		'Shop pages'           => array( 'Shop pages' ),
		'Store contact'        => array( 'Store contact' ),
		'Promotional banners'  => array( 'Promotional banners' ),
		'Carrier statuses'     => array( 'Carrier statuses' ),
		'Address list'         => array( 'Address list' ),
		'Invoices'             => array( 'Invoices' ),
		'Card payments'        => array( 'PayTabs' ),
		'Cart and promotions'  => array( 'Taxes and coupons' ),
		'Stock source and ERP' => array( 'Stock source', 'ERP stock exchange' ),
		'Google sign-in'       => array( 'Google sign-in' ),
	);
	$seen   = array();
	foreach ( $linked as $name => $headings ) {
		$address = $cards['shop_manager'][ $name ] ?? '';
		if ( '' !== $address && ! isset( $seen[ $address ] ) ) {
			$seen[ $address ] = two_factor_http( 'GET', $address, array(), $cookies['shop_manager'] );
		}
		$status = $seen[ $address ]['status'] ?? 0;
		// WooCommerce prints its "Return to payments" link inside the heading of a payment method, after the name.
		$printed = t196_texts( $seen[ $address ]['body'] ?? '', 'h1|h2|h3' );
		$missing = array_filter( $headings, static fn ( $heading ) => array() === array_filter( $printed, static fn ( $text ) => $text === $heading || ( 'PayTabs' === $heading && str_starts_with( $text, $heading ) ) ) );
		$check( 200 === $status && array() === $missing, "AC-3 $name: its address answers a Shop manager with the heading it names (answered $status" . ( $missing ? ', missing ' . implode( ', ', $missing ) : '' ) . ')' );
	}
	return $ok;
};

run(
	new Scenario( 't196-mizzey-store-section', 'ADM-159, ROLE-09: one page leads each member of staff to the store settings they may open' ),
	static function ( Scenario $s ) use ( $t196_part_a ): bool {
		return $t196_part_a( $s );
	}
);
