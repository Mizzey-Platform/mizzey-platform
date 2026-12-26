<?php
/**
 * t196, specs/092-mizzey-admin-section, over HTTP as signed-in staff, as a browser does. Part A (slice 2, the page
 * Site and security): an Administrator opens each of its five tabs under the page's one title and finds the page once in the menu and
 * none of the five old lines; a Shop manager, the Marketing account and a customer are refused at every tab and at
 * every old address; each old address sends the Administrator to its tab with the rest of its query; and each tab
 * that keeps a setting shows the value kept before, saves a new one under its old option name and answers in place.
 *
 * Part B: with CoreX off for this run's own requests, the page stands under "Mizzey store" in WordPress's frame and
 * a tab opens and saves. The switch is a must-use file that acts only on a secret header. It is removed at the end.
 *
 * The options it changes are put back as they were, also when it stops half way. It sends no test message: the Email
 * delivery form is only shown to refuse a wrong nonce. The accounts made here are registered for removal as soon as
 * each exists.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Admin\StoreSection;
use MizzeySite\Emails\Transport;
use MizzeySite\SecondRelease\ReleaseSwitch;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\LimitsScreen;
use MizzeySite\Security\SecurityAlerts;
use MizzeySite\Security\SiteCredit;
use MizzeySite\Security\TurnstileSettings;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';
require_once __DIR__ . '/_local_site.php';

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

/**
 * What a browser would send from the form on a page that posts the given action, or null when the page has none.
 *
 * @return array<string,string>|null field name => value
 */
function t196_form( string $html, string $action ): ?array {
	$dom = new \DOMDocument();
	$dom->loadHTML( '<?xml encoding="utf-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
	$x     = new \DOMXPath( $dom );
	$forms = $x->query( '//form[.//input[@name="action" and @value="' . $action . '"]]' );
	if ( 1 !== $forms->length ) {
		return null;
	}
	$fields = array();
	foreach ( $x->query( './/input[@name] | .//select[@name]', $forms->item( 0 ) ) as $field ) {
		if ( 'select' === $field->nodeName ) {
			$chosen = $x->query( './/option[@selected]', $field )->item( 0 ) ?? $x->query( './/option', $field )->item( 0 );
			$value  = null === $chosen ? '' : $chosen->getAttribute( 'value' );
		} elseif ( in_array( $field->getAttribute( 'type' ), array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) {
			continue;
		} else {
			$value = $field->getAttribute( 'value' );
		}
		$name            = $field->getAttribute( 'name' );
		$name            = str_ends_with( $name, '[]' ) ? substr( $name, 0, -1 ) . count( $fields ) . ']' : $name;
		$fields[ $name ] = $value;
	}
	return $fields;
}

$t196_part_a = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = static function ( bool $held, string $what ) use ( $s, &$ok ): void {
		$ok = $ok && $held;
		$s->note( ( $held ? 'ok' : 'FAIL' ) . ' - ' . $what );
	};
	// Another process saves: what this one remembers of the options is dropped before it reads.
	$stored = static function ( string $option ) {
		wp_cache_flush();
		return get_option( $option, null );
	};
	foreach ( array( ReleaseSwitch::OPTION, SiteCredit::OPTION, TurnstileSettings::OPTION, LimitSettings::OPTION, SecurityAlerts::OPTION ) as $option ) {
		$before = $stored( $option );
		$s->on_finish(
			static function () use ( $option, $before ): void {
				global $wpdb;
				wp_cache_flush();
				// Written as it was found, without the cleaning rules.
				if ( null === $before ) {
					delete_option( $option );
				} else {
					$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $before ) ), array( 'option_name' => $option ) );
				}
				wp_cache_flush();
			}
		);
	}

	$page  = StoreSection::SITE;
	$list  = StoreSection::pages()[ $page ];
	$admin = t196_staff( $s, 'administrator' );
	$get   = static fn ( string $address, array $cookies ): array => two_factor_http( 'GET', $address, array(), $cookies );
	$send  = static fn ( array $fields ): array => two_factor_http( 'POST', admin_url( 'admin-post.php' ), $fields, $admin );
	$check( 5 === count( $list['tabs'] ), 'setup: the page has five tabs (' . count( $list['tabs'] ) . ')' );

	// ---- The five tabs, as Administrator --------------------------------------------------------------------------
	foreach ( $list['tabs'] as $key => $tab ) {
		$answer = $get( StoreSection::address( $page, $key ), $admin );
		$check( 200 === $answer['status'] && array( $list['title'] ) === t196_texts( $answer['body'], 'h1' ), "AC-1 {$key}: the tab answers 200 under the page's one title (answered {$answer['status']})" );
		$check( 1 === preg_match( '/<a[^>]*class="[^"]*(?:is-active|nav-tab-active)[^"]*"[^>]*>\s*' . preg_quote( esc_html( $tab['name'] ), '/' ) . '\s*</', $answer['body'] ), "AC-1 {$key}: '{$tab['name']}' is the open tab" );
		$check( str_contains( $answer['body'], 'assets/admin-store-section.css' ), "AC-1 {$key}: the page loads its sheet" );
		$check( 1 === preg_match_all( '/<a class="corex-admin__nav-item is-active" [^>]*aria-current="page"/', $answer['body'] ), "FR-004 {$key}: the CoreX side list marks one line as the current one" );
	}
	$dash = $get( admin_url( 'index.php' ), $admin )['body'];
	$check( 1 === preg_match_all( '/<a href=["\']admin\.php\?page=' . $page . '["\']/', $dash ), 'AC-1 the menu holds the page once' );
	foreach ( $list['tabs'] as $key => $tab ) {
		$slug = substr( (string) strstr( $tab['old'], 'page=' ), 5 );
		$check( ! str_contains( $dash, 'page=' . $slug ), "AC-1 {$key}: the menu no longer holds {$slug}" );
	}

	// ---- The old addresses, and those who may not open the page ---------------------------------------------------
	$staff = array();
	foreach ( array( 'shop_manager', 'mizzey_marketing', 'customer' ) as $role ) {
		if ( null === get_role( $role ) ) {
			$check( false, "setup: the role {$role} exists" );
			continue;
		}
		$staff[ $role ] = t196_staff( $s, $role );
	}
	foreach ( $list['tabs'] as $key => $tab ) {
		$old    = admin_url( $tab['old'] );
		$answer = $get( $old . '&from=2026-01-02&tab=nothing', $admin );
		$to     = StoreSection::address( $page, $key );
		$check( 302 === $answer['status'] && str_starts_with( $answer['location'], $to . '&' ) && str_contains( $answer['location'], 'from=2026-01-02' ) && ! str_contains( $answer['location'], 'tab=nothing' ), "AC-4 {$key}: {$tab['old']} goes to its tab with its query (answered {$answer['status']}, {$answer['location']})" );
		foreach ( $staff as $role => $cookies ) {
			$new = $get( $to, $cookies );
			$check( 200 !== $new['status'] && ! str_contains( $new['body'], 'mizzey-settings__card' ), "AC-5 {$key}: {$role} is refused at the tab (answered {$new['status']})" );
			$was = $get( $old, $cookies );
			$check( 200 !== $was['status'] && ! str_contains( $was['location'], $page ), "AC-5 {$key}: {$role} is not sent on from the old address (answered {$was['status']})" );
		}
	}

	// ---- One save a tab -------------------------------------------------------------------------------------------
	/** Opens the tab, posts its form with a change, and says where it went back to. */
	$save = static function ( string $key, string $action, array $change ) use ( $get, $send, $admin, $page, $check ): array {
		$form = t196_form( $get( StoreSection::address( $page, $key ), $admin )['body'], $action );
		$check( null !== $form, "AC-2 {$key}: the tab holds the form that posts {$action}" );
		$answer = $send( $change + (array) $form );
		$check( 302 === $answer['status'] && str_starts_with( $answer['location'], StoreSection::address( $page, $key ) ), "AC-2 {$key}: the save returns to its tab (answered {$answer['status']}, {$answer['location']})" );
		return array( 'form' => (array) $form, 'page' => '' === $answer['location'] ? '' : $get( $answer['location'], $admin )['body'] );
	};
	$says = static fn ( string $html, string $form ): string => 1 === preg_match( '/id="mizzey-answer-' . $form . '"[^>]*>([^<]*)</', $html, $m ) ? $m[1] : '(no answer)';

	update_option( SiteCredit::OPTION, array( 'on' => '', 'text' => 'Kept before', 'link' => '' ) );
	$done = $save( 'credit', SiteCredit::ACTION, array( SiteCredit::OPTION . '[text]' => 'Example <b>Studio</b>', SiteCredit::OPTION . '[link]' => 'javascript:alert(1)' ) );
	$check( 'Kept before' === ( $done['form'][ SiteCredit::OPTION . '[text]' ] ?? '' ), 'AC-2 credit: the value kept before is shown' );
	$kept = (array) $stored( SiteCredit::OPTION );
	$check( 'Example Studio' === ( $kept['text'] ?? null ) && '' === ( $kept['link'] ?? null ), 'AC-2 credit: the line is kept under its old name, and its cleaning rule ran (' . wp_json_encode( $kept ) . ')' );
	$check( 1 === preg_match( '/<input[^>]*id="mizzey-site-credit-link"[^>]*aria-invalid="true"/', $done['page'] ), 'AC-2 credit: the refused address is marked at its field' );

	update_option( ReleaseSwitch::OPTION, 'yes' );
	$done = $save( 'release', ReleaseSwitch::ACTION, array( ReleaseSwitch::OPTION => 'something else' ) );
	$check( 'yes' === ( $done['form'][ ReleaseSwitch::OPTION ] ?? '' ), 'AC-2 release: the value kept before is shown' );
	$check( ! in_array( $stored( ReleaseSwitch::OPTION ), array( 'yes', 'something else' ), true ), 'AC-2 release: a value the cleaning rule does not know is kept as off (' . wp_json_encode( $stored( ReleaseSwitch::OPTION ) ) . ')' );
	$check( 'Saved.' === $says( $done['page'], 'release' ), 'AC-2 release: the answer is beside the button' );
	$save( 'release', ReleaseSwitch::ACTION, array( ReleaseSwitch::OPTION => 'yes' ) );
	$check( 'yes' === $stored( ReleaseSwitch::OPTION ), 'AC-2 release: switched on again' );

	$done = $save( 'limits', TurnstileSettings::ACTION, array( 'turnstile[invisible_site]' => 't196-site-key' ) );
	$check( 't196-site-key' === ( ( (array) $stored( TurnstileSettings::OPTION ) )['invisible_site'] ?? null ), 'AC-2 limits: a bot check key is kept under its old name' );
	$check( 'Saved.' === $says( $done['page'], 'keys' ), 'AC-2 limits: the answer is beside the button of the keys' );

	$name = (string) array_key_first( LimitSettings::definitions() );
	$done = $save( 'limits', LimitsScreen::ACTION, array( "limits[{$name}][number]" => '9' ) );
	$kept = (array) $stored( LimitSettings::OPTION );
	$check( 'Saved.' === $says( $done['page'], 'limits' ) && 9 === (int) ( $kept[ $name ]['number'] ?? 0 ), "AC-2 limits: {$name} is kept as 9 (" . wp_json_encode( $kept[ $name ] ?? null ) . ')' );
	$check( '9' === ( t196_form( $done['page'], LimitsScreen::ACTION )[ "limits[{$name}][number]" ] ?? '' ), 'AC-2 limits: and shown again' );
	$done = $save( 'limits', LimitsScreen::ACTION, array( "limits[{$name}][number]" => '0' ) );
	$check( $kept === (array) $stored( LimitSettings::OPTION ), 'U-6 limits: a refused form keeps nothing' );
	$check( 1 === preg_match( '/<input[^>]*id="mizzey-limit-' . preg_quote( $name, '/' ) . '-number"[^>]*aria-invalid="true"/', $done['page'] ), 'U-6 limits: the refused row is marked' );

	foreach ( array( SiteCredit::ACTION, ReleaseSwitch::ACTION, TurnstileSettings::ACTION, LimitsScreen::ACTION, Transport::ACTION ) as $action ) {
		$answer = $send( array( 'action' => $action, '_wpnonce' => 'not-a-nonce' ) );
		$check( 403 === $answer['status'], "AC-5 {$action}: a wrong nonce is refused (answered {$answer['status']})" );
	}
	return $ok;
};

$t196_part_b = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = static function ( bool $held, string $what ) use ( $s, &$ok ): void {
		$ok = $ok && $held;
		$s->note( ( $held ? 'ok' : 'FAIL' ) . ' - ' . $what );
	};
	if ( ! is_local_test_site() ) {
		$check( false, 'setup: this part writes a must-use file, so it runs on a local test site only' );
		return $ok;
	}
	$stored = static function ( string $option ) {
		wp_cache_flush();
		return get_option( $option, null );
	};
	$secret = wp_generate_password( 32, false );
	$file   = WPMU_PLUGIN_DIR . '/t196-without-corex.php';
	$s->on_finish(
		static function () use ( $file ): void {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
	);
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	$written = file_put_contents( $file, str_replace( 'T196-SECRET', $secret, (string) file_get_contents( __DIR__ . '/fixtures/t196-without-corex.php.txt' ) ) );
	$check( false !== $written, 'setup: the switch is in place' );

	$page    = StoreSection::SITE;
	$admin   = t196_staff( $s, 'administrator' );
	$off     = array( 'X-T196-Without-Corex' => $secret );
	$plugins = $stored( 'active_plugins' );
	$request = static fn ( string $method, string $address, array $fields = array(), array $headers = array() ): array => two_factor_http( $method, $address, $fields, $admin, $headers );

	$with = $request( 'GET', admin_url( 'index.php' ) );
	$menu = $request( 'GET', admin_url( 'index.php' ), array(), $off );
	$check( 200 === $with['status'] && 1 === preg_match( '/id=["\\\']toplevel_page_corex-settings["\\\']/', $with['body'] ), "AC-6 a request without the header still has CoreX's menu (answered {$with['status']})" );
	$check( 200 === $menu['status'] && 0 === preg_match( '/id=["\\\']toplevel_page_corex-settings["\\\']/', $menu['body'] ), "AC-6 with CoreX off its menu is gone (answered {$menu['status']})" );
	$check( 1 === preg_match( '/<div class=["\']wp-menu-name["\']>Mizzey store/', $menu['body'] ), 'AC-6 and Mizzey store is a top entry of the menu' );

	$address = StoreSection::address( $page, 'credit' );
	$tab     = $request( 'GET', $address, array(), $off );
	$check( 200 === $tab['status'] && str_contains( $tab['body'], 'nav-tab-wrapper' ) && ! str_contains( $tab['body'], 'corex-admin__' ), "AC-6 the tab opens in WordPress's own frame (answered {$tab['status']})" );
	$form   = t196_form( $tab['body'], SiteCredit::ACTION );
	$answer = $request( 'POST', admin_url( 'admin-post.php' ), array( SiteCredit::OPTION . '[text]' => 'Saved without CoreX' ) + (array) $form, $off );
	$check( null !== $form && 302 === $answer['status'] && str_starts_with( $answer['location'], $address ), "AC-6 the save returns to its tab (answered {$answer['status']}, {$answer['location']})" );
	$check( 'Saved without CoreX' === ( ( (array) $stored( SiteCredit::OPTION ) )['text'] ?? null ), 'AC-6 and the value is kept' );
	$check( $plugins === $stored( 'active_plugins' ), 'AC-6 no plugin was switched off for anyone else' );
	return $ok;
};

run(
	new Scenario( 't196-mizzey-store-section', 'ADM-159, ROLE-09: the store settings of Site and security stand on one page, and each saves as it did' ),
	static function ( Scenario $s ) use ( $t196_part_a, $t196_part_b ): bool {
		$a = $t196_part_a( $s );
		// Part A put the options down to be restored, the site credit that part B saves among them.
		return $t196_part_b( $s ) && $a;
	}
);
