<?php
/**
 * t178, specs/078 slice 3: asking for a link and setting a new password at the staff door, over HTTP.
 *
 * As a browser does: the lost password screen at the custom sign-in address (and its Arabic twin) is dressed as the
 * staff door, with CoreX's own sign-in branding set aside, and its form posts to its own action. A staff address, a
 * shopper's address and an address with no account get the same answer (the same redirect to Check your email, which
 * is dressed and names nobody). The link WordPress makes is opened as a link (its key moved into WordPress's cookie):
 * for a staff account the set screen is dressed; a mismatch is refused in place, a password the rules refuse is
 * refused, the password is never printed back, and a saved password lands on the sign-in form with its notice and no
 * session. The spent link opens the dressed "This link no longer works". A shopper's link keeps WordPress's plain
 * screen. The recovery limit still answers at its count. Settings are restored and only this scenario's accounts,
 * attempt rows and counters are removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Security\RecoveryLimiter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** The custom sign-in address in a language, as WPML gives it (/ar/ in front of the slug). */
function t178_door_url( string $lang ): string {
	$stored = (array) get_option( SIGN_IN_COREX_OPTION, array() );
	$slug   = '' !== (string) ( $stored['custom_slug'] ?? '' ) ? (string) $stored['custom_slug'] : 'corex-login';
	$url    = user_trailingslashit( home_url( '/' ) . $slug );
	return 'en' === $lang ? $url : (string) apply_filters( 'wpml_permalink', $url, $lang, true );
}

/** The attribute class of the body tag, padded with spaces so a whole class can be matched. */
function t178_body_class( string $html ): string {
	return 1 === preg_match( '/<body[^>]*\sclass="([^"]*)"/', $html, $m ) ? ' ' . $m[1] . ' ' : '';
}

/** The action of a form on the page, by its id. */
function t178_action( string $html, string $id ): string {
	return 1 === preg_match( '/<form[^>]*id="' . preg_quote( $id, '/' ) . '"[^>]*action="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
}

/** A redirect target as an absolute address (WordPress sends the reset hop as a path). */
function t178_absolute( string $location ): string {
	if ( str_starts_with( $location, '/' ) ) {
		$home = wp_parse_url( home_url( '/' ) );
		return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $location;
	}
	return $location;
}

/** Clear the recovery counters of an account and of this machine (127.0.0.1 or ::1, as the host name resolves). */
function t178_forget( int $id ): void {
	foreach ( array( '127.0.0.1', '::1' ) as $address ) {
		RecoveryLimiter::forget( $id, $address );
		PasswordRules::forgetNetwork( $address );
	}
}

/** Open the lost password screen and press Send link with an address, as a browser does. */
function t178_ask( string $lang, string $address ): array {
	$page   = two_factor_http( 'GET', add_query_arg( 'action', 'lostpassword', t178_door_url( $lang ) ) );
	$action = t178_action( $page['body'], 'lostpasswordform' );
	$fields = array( 'user_login' => $address, 'redirect_to' => two_factor_field( $page['body'], 'redirect_to' ), 'wp-submit' => 'Send link' );
	return array( $page, two_factor_http( 'POST', '' !== $action ? $action : add_query_arg( 'action', 'lostpassword', t178_door_url( $lang ) ), $fields, $page['cookies'] ) );
}

/** Open a reset link as the letter gives it: WordPress moves the key into its cookie, then shows the screen. */
function t178_open_link( string $lang, string $key, string $login ): array {
	$link = add_query_arg( array( 'action' => 'rp', 'key' => $key, 'login' => rawurlencode( $login ) ), t178_door_url( $lang ) );
	$hop  = two_factor_http( 'GET', $link );
	for ( $i = 0; $i < 3 && '' !== $hop['location']; $i++ ) {
		$hop = two_factor_http( 'GET', t178_absolute( $hop['location'] ), array(), $hop['cookies'] );
	}
	return $hop;
}

/** Press Save password on the set screen with two typed values. */
function t178_save( array $page, string $pass1, string $pass2 ): array {
	$action = t178_action( $page['body'], 'resetpassform' );
	return two_factor_http( 'POST', $action, array( 'pass1' => $pass1, 'pass2' => $pass2, 'rp_key' => two_factor_field( $page['body'], 'rp_key' ), 'wp-submit' => 'Save password' ), $page['cookies'] );
}

/** Whether a password is the account's current one, read fresh from the database. */
function t178_is_password( int $id, string $password ): bool {
	clean_user_cache( $id );
	$user = get_userdata( $id );
	return $user instanceof \WP_User && wp_check_password( $password, $user->user_pass, $id );
}

run(
	new Scenario( 't178-staff-reset', 'specs/078 slice 3: asking for a link and setting a new password at the staff door' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$identities = array();
		$accounts   = array();
		$s->on_finish(
			static function () use ( &$identities, &$accounts ) {
				sign_in_forget( $identities );
				foreach ( $accounts as $id ) {
					t178_forget( $id );
				}
			}
		);
		sign_in_baseline( $s );
		sign_in_corex_set( array( 'custom_slug' => 'corex-login', 'block_default_endpoints' => false ) );
		two_factor_baseline( $s );

		list( $shopper, $shopper_pass ) = two_factor_user( $s, 'customer' );
		$accounts[]                     = (int) $shopper->ID;
		$identities[]                   = $shopper->user_email;

		foreach ( array( array( 'shop_manager', 'en' ), array( 'administrator', 'en' ), array( 'shop_manager', 'ar' ) ) as $row ) {
			list( $role, $lang )          = $row;
			$who                          = "[$lang] $role";
			list( $member, $member_pass ) = two_factor_user( $s, $role );
			$accounts[]                   = (int) $member->ID;
			$identities[]                 = $member->user_email;
			$unknown                      = 'nobody-' . wp_generate_password( 8, false ) . '@example.invalid';
			$identities[]                 = $unknown;
			t178_forget( (int) $member->ID );
			t178_forget( (int) $shopper->ID );

			// ---- Request: dressed by the screen, CoreX's branding set aside, the form posts to the door ------------
			list( $page, $staff_answer ) = t178_ask( $lang, $member->user_email );
			$classes                     = t178_body_class( $page['body'] );
			$check( 200 === $page['status'] && false !== strpos( $classes, ' mizzey-staff--request ' ) && false !== strpos( $page['body'], 'staff-reset.css' ), "$who the lost password screen carries the staff door (status {$page['status']})" );
			$check( false === strpos( $classes, ' corex-login ' ) && false === strpos( $page['body'], 'corex-admin-login' ), "$who CoreX's sign-in branding is set aside on the request screen" );
			$action = t178_action( $page['body'], 'lostpasswordform' );
			$check( '' !== $action && false === strpos( $action, 'wp-login.php' ) && false !== strpos( $page['body'], 'name="user_login"' ), "$who WordPress's own form and field stay, posting to the custom address ($action)" );
			if ( 'ar' === $lang ) {
				$check( false !== strpos( $classes, ' rtl ' ) && 1 === preg_match( '/[\x{0600}-\x{06FF}]/u', wp_strip_all_tags( $page['body'] ) ) && false === strpos( $page['body'], 'Reset your password' ), "$who the request screen is in Arabic, right to left" );
			} else {
				$check( false !== strpos( $page['body'], 'Reset your password' ) && false !== strpos( $page['body'], 'Type your work email.' ), "$who the drawn title and line" );
			}

			// ---- One answer whatever the address (no enumeration) -------------------------------------------------
			list( , $unknown_answer ) = t178_ask( $lang, $unknown );
			list( , $shopper_answer ) = t178_ask( $lang, $shopper->user_email );
			$check(
				302 === $staff_answer['status'] && false !== strpos( $staff_answer['location'], 'checkemail=confirm' )
					&& $staff_answer['status'] === $unknown_answer['status'] && $staff_answer['location'] === $unknown_answer['location']
					&& $staff_answer['location'] === $shopper_answer['location'],
				"$who a staff address, a shopper's and an unknown one get the same answer ({$staff_answer['status']} {$staff_answer['location']} / {$unknown_answer['location']} / {$shopper_answer['location']})"
			);
			$check( false === strpos( $staff_answer['location'], 'wp-login.php' ) && false === strpos( $staff_answer['location'], rawurlencode( $member->user_email ) ), "$who the answer stays on the door's address and carries no address" );
			$sent = two_factor_http( 'GET', t178_absolute( $staff_answer['location'] ) );
			$check( 200 === $sent['status'] && false !== strpos( t178_body_class( $sent['body'] ), ' mizzey-staff--sent ' ), "$who Check your email is dressed (status {$sent['status']})" );
			$check( false === strpos( $sent['body'], $member->user_email ) && false === strpos( $sent['body'], $member->display_name ) && false === strpos( $sent['body'], $unknown ), "$who Check your email names nobody" );

			// ---- The link, opened as a link: the dressed set screen -------------------------------------------------
			$key      = get_password_reset_key( $member );
			$set_page = t178_open_link( $lang, (string) $key, $member->user_login );
			$check( 200 === $set_page['status'] && false !== strpos( t178_body_class( $set_page['body'] ), ' mizzey-staff--set ' ) && false !== strpos( $set_page['body'], 'id="resetpassform"' ) && '' !== two_factor_field( $set_page['body'], 'rp_key' ), "$who the link opens the dressed set screen with WordPress's own form and key field (status {$set_page['status']})" );
			$check( false === strpos( $set_page['body'], $member->user_email ) && false === strpos( $set_page['body'], $member->display_name ) && false === strpos( $set_page['body'], 'user-profile.js' ), "$who the set screen names nobody and offers no generated password" );

			// ---- A mismatch: refused in place, the password unchanged and never printed back ----------------------
			$first    = 'Mz' . wp_generate_password( 16, false ) . '7';
			$mismatch = t178_save( $set_page, $first, $first . 'x' );
			$check( 200 === $mismatch['status'] && false !== strpos( t178_body_class( $mismatch['body'] ), ' mizzey-staff--mismatch ' ) && false !== strpos( $mismatch['body'], 'mizzey-staff-correction' ), "$who a mismatch is refused on the dressed screen with the drawn line (status {$mismatch['status']})" );
			$check( false === strpos( $mismatch['body'], $first ) && t178_is_password( (int) $member->ID, $member_pass ), "$who the typed password is not printed back and the old one stands" );

			// ---- The password rules are not weakened -------------------------------------------------------------
			$weak = t178_save( $set_page, 'short1', 'short1' );
			$check( 200 === $weak['status'] && false === strpos( $weak['location'], 'password=changed' ) && false !== strpos( $weak['body'], 'mizzey-staff-alert' ) && t178_is_password( (int) $member->ID, $member_pass ), "$who a password the rules refuse is refused, with the drawn alert (status {$weak['status']})" );

			// ---- Saved: the sign-in form with its notice, no session ---------------------------------------------
			$new   = 'Mz' . wp_generate_password( 18, false ) . '4';
			$saved = t178_save( $set_page, $new, $new );
			$check( in_array( $saved['status'], array( 302, 303 ), true ) && false !== strpos( $saved['location'], 'password=changed' ) && false === strpos( $saved['location'], 'wp-login.php' ), "$who a saved password goes to the door with password=changed ({$saved['status']} {$saved['location']})" );
			$check( ! sign_in_has_session( $saved ) && t178_is_password( (int) $member->ID, $new ) && ! t178_is_password( (int) $member->ID, $member_pass ), "$who the new password is saved, the old one is gone, and no session is given" );
			$door = two_factor_http( 'GET', t178_absolute( $saved['location'] ) );
			$check( 200 === $door['status'] && false !== strpos( $door['body'], 'mizzey-staff-notice--changed' ) && false === strpos( $door['body'], $new ), "$who the sign-in form says the password changed and never prints it (status {$door['status']})" );

			// ---- The spent link -----------------------------------------------------------------------------------
			$spent = t178_open_link( $lang, (string) $key, $member->user_login );
			$check( 200 === $spent['status'] && false !== strpos( t178_body_class( $spent['body'] ), ' mizzey-staff--spent ' ) && false === strpos( $spent['body'], 'id="resetpassform"' ), "$who a used link opens the dressed spent screen (status {$spent['status']})" );
			if ( 'en' === $lang ) {
				$check( false !== strpos( $spent['body'], 'This link no longer works' ) && false !== strpos( $spent['body'], 'Send a new link' ), "$who the drawn spent words and the way to a new link" );
			}
		}

		// ---- A shopper's link keeps WordPress's plain screen (the account is known only after the key) ----------------
		$shopper_key  = get_password_reset_key( $shopper );
		$shopper_page = t178_open_link( 'en', (string) $shopper_key, $shopper->user_login );
		$check( 200 === $shopper_page['status'] && false !== strpos( $shopper_page['body'], 'id="resetpassform"' ) && false === strpos( t178_body_class( $shopper_page['body'] ), 'mizzey-staff' ) && false === strpos( $shopper_page['body'], 'staff-reset.css' ), "a shopper's link keeps WordPress's own screen, with none of the staff look (status {$shopper_page['status']})" );
		$check( t178_is_password( (int) $shopper->ID, $shopper_pass ), "the shopper's password is untouched" );
		$account = two_factor_http( 'GET', wc_lostpassword_url() );
		$check( false === strpos( $account['body'], 'staff-reset.css' ) && false === strpos( t178_body_class( $account['body'] ), 'mizzey-staff' ), "the shopper's own lost password page carries none of the staff look" );

		// ---- The recovery limit still answers at its count ----------------------------------------------------------
		list( $limited, ) = two_factor_user( $s, 'shop_manager' );
		$accounts[]       = (int) $limited->ID;
		$identities[]     = $limited->user_email;
		t178_forget( (int) $limited->ID );
		$max     = (int) RecoveryLimiter::limits()['account'];
		$answers = array();
		for ( $i = 0; $i <= $max; $i++ ) {
			list( , $answers[] ) = t178_ask( 'en', $limited->user_email );
		}
		$last = end( $answers );
		$check( 302 === $answers[0]['status'] && 302 !== $last['status'] && false !== strpos( $last['body'], 'mizzey-staff-alert' ) && false !== strpos( t178_body_class( $last['body'] ), ' mizzey-staff--request ' ), "the recovery limit still refuses past {$max} requests, on the dressed screen (status {$last['status']})" );

		return $ok;
	}
);
