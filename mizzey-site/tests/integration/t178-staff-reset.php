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
 * session. The spent link opens the dressed "This link no longer works", and so do an expired link, a forged key and a wrong rp_key post. The letter (made in this process, link followed over HTTP), an unknown address sending none, the end of an earlier session, the second step after a reset, the Arabic screens (dir and lang) and the set screen's language switch are checked too. A shopper's link keeps WordPress's plain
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

/**
 * The custom sign-in address in a language: the slug with WordPress's own wp_lang (WPML cannot route /ar/ in front of
 * the slug: CoreX serves the door from the raw path, so /ar/<slug>/ is the theme's 404).
 */
function t178_door_url( string $lang ): string {
	$stored = (array) get_option( SIGN_IN_COREX_OPTION, array() );
	$slug   = '' !== (string) ( $stored['custom_slug'] ?? '' ) ? (string) $stored['custom_slug'] : 'corex-login';
	$url    = user_trailingslashit( home_url( '/' ) . $slug );
	return 'en' === $lang ? $url : add_query_arg( 'wp_lang', $lang, $url );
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

/** Follow any link as a browser does: core moves the key into its cookie, then shows the screen (up to three hops). */
function t178_follow( string $link, array $cookies = array() ): array {
	$hop = two_factor_http( 'GET', $link, array(), $cookies );
	for ( $i = 0; $i < 3 && '' !== $hop['location']; $i++ ) {
		$hop = two_factor_http( 'GET', t178_absolute( $hop['location'] ), array(), $hop['cookies'] );
	}
	return $hop;
}

/** Open a reset link as the letter gives it: WordPress moves the key into its cookie, then shows the screen. */
function t178_open_link( string $lang, string $key, string $login ): array {
	return t178_follow( add_query_arg( array( 'action' => 'rp', 'key' => $key, 'login' => rawurlencode( $login ) ), t178_door_url( $lang ) ) );
}

/** Press Save password on the set screen with two typed values. */
function t178_save( array $page, string $pass1, string $pass2 ): array {
	$action = t178_action( $page['body'], 'resetpassform' );
	return two_factor_http( 'POST', $action, array( 'pass1' => $pass1, 'pass2' => $pass2, 'rp_key' => two_factor_field( $page['body'], 'rp_key' ), 'wp-submit' => 'Save password' ), $page['cookies'] );
}

/** The account's reset key as stored (a new letter writes a new one), read fresh from the database. */
function t178_activation( int $id ): string {
	global $wpdb;
	return (string) $wpdb->get_var( $wpdb->prepare( "SELECT user_activation_key FROM {$wpdb->users} WHERE ID = %d", $id ) );
}

/** Press Send link with no redirect_to, as a form that lost its hidden field would. */
function t178_ask_bare( string $lang, string $address ): array {
	$page   = two_factor_http( 'GET', add_query_arg( 'action', 'lostpassword', t178_door_url( $lang ) ) );
	$action = t178_action( $page['body'], 'lostpasswordform' );
	return two_factor_http( 'POST', '' !== $action ? $action : add_query_arg( 'action', 'lostpassword', t178_door_url( $lang ) ), array( 'user_login' => $address, 'wp-submit' => 'Send link' ), $page['cookies'] );
}

/** Whether a password is the account's current one, read fresh from the database. */
function t178_is_password( int $id, string $password ): bool {
	clean_user_cache( $id );
	$user = get_userdata( $id );
	return $user instanceof \WP_User && wp_check_password( $password, $user->user_pass, $id );
}

/** The opening html tag of a page. */
function t178_html_tag( string $html ): string {
	return 1 === preg_match( '/<html[^>]*>/', $html, $m ) ? $m[0] : '';
}

/** Whether a page prints the language it speaks: Arabic is dir="rtl" lang="ar", English has no rtl and an en lang. */
function t178_speaks( string $html, string $lang ): bool {
	$tag = t178_html_tag( $html );
	return 'ar' === $lang
		? ( false !== strpos( $tag, 'dir="rtl"' ) && false !== strpos( $tag, 'lang="ar"' ) )
		: ( false === strpos( $tag, 'dir="rtl"' ) && false !== strpos( $tag, 'lang="en' ) );
}

/** The page's words, with scripts, styles, tags and entities out. */
function t178_words( string $html ): string {
	return html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<(script|style)\b.*?</\1>#si', '', $html ) ) );
}

/** Whether a screen says its drawn words in the language asked for (the other language's sentence absent). */
function t178_says( string $html, string $lang, string $english, string $arabic ): bool {
	$words = t178_words( $html );
	return 'ar' === $lang
		? ( false !== strpos( $words, $arabic ) && false === strpos( $words, $english ) )
		: ( false !== strpos( $words, $english ) && false === strpos( $words, $arabic ) );
}

/** The href of the door's language link on a page, or an empty string. */
function t178_language_href( string $html ): string {
	return 1 === preg_match( '/<a class="mizzey-staff-bar__language"[^>]*href="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
}

/**
 * The reset letter for an account or an address, written by WordPress's own retrieve_password() in this process with the
 * mail trapped. The site's own request cannot be read from here (it sends its mail on its own side, and mizzey.local keeps
 * no mail store: the preview mail folder belongs to mizzey.localhost), so the letter is made here and its link is then
 * followed over HTTP as a browser would.
 *
 * @return array{sent:bool,to:string,url:string,mails:int}
 */
function t178_letter( string $who ): array {
	$mails                  = array();
	$trap                   = static function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	};
	$before                 = $_SERVER['REMOTE_ADDR'] ?? null;
	$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
	add_filter( 'pre_wp_mail', $trap, 10, 2 );
	try {
		$result = retrieve_password( $who );
	} finally {
		remove_filter( 'pre_wp_mail', $trap, 10 );
		if ( null === $before ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $before;
		}
	}
	// The letter is drawn as HTML since specs/077 slice 5, so its link sits in an href with &amp; between the fields.
	$text = html_entity_decode( (string) ( $mails[0]['message'] ?? '' ), ENT_QUOTES | ENT_HTML5 );
	$to   = $mails[0]['to'] ?? '';
	return array(
		'sent'  => true === $result && 1 === count( $mails ),
		'to'    => is_array( $to ) ? (string) reset( $to ) : (string) $to,
		'url'   => 1 === preg_match( '~https?://[^\s<>"\']+[?&]key=[^\s<>"\']+~', $text, $m ) ? $m[0] : '',
		'mails' => count( $mails ),
	);
}

/** Move an account's stored reset key back in time past the link's lifetime (it is stored as "time:hash"). */
function t178_expire( int $id ): void {
	global $wpdb;
	$parts = explode( ':', t178_activation( $id ), 2 );
	if ( 2 === count( $parts ) ) {
		$old = time() - (int) apply_filters( 'password_reset_expiration', DAY_IN_SECONDS ) - 120;
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => $old . ':' . $parts[1] ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	clean_user_cache( $id );
}

/** Open the door and press Sign in with a password, as a browser does. */
function t178_press( string $login, string $password ): array {
	$page   = two_factor_http( 'GET', t178_door_url( 'en' ) );
	$action = 1 === preg_match( '/<form name="loginform" id="loginform" action="([^"]*)"/', $page['body'], $m ) ? html_entity_decode( $m[1] ) : t178_door_url( 'en' );
	$test   = new \WP_Http_Cookie( array( 'name' => 'wordpress_test_cookie', 'value' => 'WP Cookie check' ) );
	return two_factor_http( 'POST', $action, array( 'log' => $login, 'pwd' => $password, 'testcookie' => 1, 'redirect_to' => admin_url( 'profile.php' ) ), array_merge( $page['cookies'], array( $test ) ) );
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
			$before                      = t178_activation( (int) $member->ID );
			list( $page, $staff_answer ) = t178_ask( $lang, $member->user_email );
			$check( '' !== t178_activation( (int) $member->ID ) && $before !== t178_activation( (int) $member->ID ), "AC-5 $who the staff address is sent a letter (a new reset key is stored)" );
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
			// No redirect_to posted: core's own literal for both, so the Location headers are the same bytes (B1).
			t178_forget( (int) $member->ID );
			$bare_known   = t178_ask_bare( $lang, $member->user_email );
			$bare_unknown = t178_ask_bare( $lang, $unknown );
			$check( 302 === $bare_known['status'] && $bare_known['location'] === $bare_unknown['location'] && false !== strpos( $bare_known['location'], 'checkemail=confirm' ), "B1 $who with no redirect_to, an account and none get the same Location ({$bare_known['location']} / {$bare_unknown['location']})" );
			t178_forget( (int) $member->ID );
			$sent = two_factor_http( 'GET', t178_absolute( $staff_answer['location'] ), array(), $staff_answer['cookies'] );
			$check( 200 === $sent['status'] && false !== strpos( t178_body_class( $sent['body'] ), ' mizzey-staff--sent ' ), "$who Check your email is dressed (status {$sent['status']})" );
			$check( t178_speaks( $sent['body'], $lang ) && t178_says( $sent['body'], $lang, 'Check your email', 'تحقّق من بريدك' ), "S7 $who Check your email prints its language in the html tag and says its words in it (" . t178_html_tag( $sent['body'] ) . ')' );
			$check( false === strpos( $sent['body'], $member->user_email ) && false === strpos( $sent['body'], $member->display_name ) && false === strpos( $sent['body'], $unknown ), "$who Check your email names nobody" );

			// ---- The link, opened as a link: the dressed set screen -------------------------------------------------
			$key      = get_password_reset_key( $member );
			$set_page = t178_open_link( $lang, (string) $key, $member->user_login );
			$check( 200 === $set_page['status'] && false !== strpos( t178_body_class( $set_page['body'] ), ' mizzey-staff--set ' ) && false !== strpos( $set_page['body'], 'id="resetpassform"' ) && '' !== two_factor_field( $set_page['body'], 'rp_key' ), "$who the link opens the dressed set screen with WordPress's own form and key field (status {$set_page['status']})" );
			// Core's hidden user_login field (for password managers) carries the login the link itself names; this
			// scenario's display name is that login, so the field is set aside: the screen shows no name.
			$set_shown = (string) preg_replace( '/<input type="hidden" id="user_login"[^>]*>/', '', $set_page['body'] );
			$check( false === strpos( $set_shown, $member->user_email ) && false === strpos( $set_shown, $member->display_name ) && false === strpos( $set_page['body'], 'user-profile.js' ), "$who the set screen names nobody and offers no generated password" );

			$check( t178_speaks( $set_page['body'], $lang ) && t178_says( $set_page['body'], $lang, 'Set a new password', 'تعيين كلمة مرور جديدة' ), "S7 $who the set screen prints its language in the html tag and says its words in it (" . t178_html_tag( $set_page['body'] ) . ')' );

			// ---- The set screen's language switch keeps the reset (the wp-resetpass cookie sits on the door's path) -----
			if ( 'en' === $lang && 'shop_manager' === $role ) {
				$switch_href = t178_language_href( $set_page['body'] );
				$reset_path  = '';
				foreach ( $set_page['cookies'] as $cookie ) {
					if ( 0 === strpos( (string) $cookie->name, 'wp-resetpass-' ) && '' !== trim( (string) $cookie->value ) ) {
						$reset_path = (string) $cookie->path;
					}
				}
				$switch_path = (string) wp_parse_url( $switch_href, PHP_URL_PATH );
				$switched    = '' !== $switch_href ? two_factor_http( 'GET', $switch_href, array(), $set_page['cookies'] ) : array( 'status' => 0, 'body' => '', 'location' => '', 'cookies' => array() );
				$check( '' !== $reset_path && 0 === strpos( $switch_path, rtrim( $reset_path, '/' ) ), "S7 $who the reset cookie's path ($reset_path) covers the language link's path ($switch_path), so a browser sends it" );
				$check(
					200 === $switched['status'] && t178_speaks( $switched['body'], 'ar' ) && false !== strpos( t178_body_class( $switched['body'] ), ' mizzey-staff--set ' )
						&& false !== strpos( $switched['body'], 'id="resetpassform"' ) && '' !== two_factor_field( $switched['body'], 'rp_key' ) && t178_says( $switched['body'], 'ar', 'Set a new password', 'تعيين كلمة مرور جديدة' ),
					"S7 $who the language switch on the set screen reaches the Arabic set screen with the reset kept (status {$switched['status']}, $switch_href)"
				);
			}

			// ---- A mismatch: refused in place, the password unchanged and never printed back ----------------------
			$first    = 'Mz' . wp_generate_password( 16, false ) . '7';
			$mismatch = t178_save( $set_page, $first, $first . 'x' );
			$check( t178_speaks( $mismatch['body'], $lang ) && t178_says( $mismatch['body'], $lang, 'Set a new password', 'تعيين كلمة مرور جديدة' ), "S7 $who the mismatch screen prints its language in the html tag and says its words in it (" . t178_html_tag( $mismatch['body'] ) . ')' );
			$check( 200 === $mismatch['status'] && false !== strpos( t178_body_class( $mismatch['body'] ), ' mizzey-staff--mismatch ' ) && false !== strpos( $mismatch['body'], 'mizzey-staff-correction' ), "$who a mismatch is refused on the dressed screen with the drawn line (status {$mismatch['status']})" );
			$check( false === strpos( $mismatch['body'], $first ) && t178_is_password( (int) $member->ID, $member_pass ), "$who the typed password is not printed back and the old one stands" );

			// ---- The store's password rule applies on the wp-login set screen (PasswordRules reads pass1) -------------
			foreach ( array( 'short1' => PasswordRules::message( 'length' ), 'password1234' => PasswordRules::message( 'weak' ) ) as $tried => $words ) {
				$weak = t178_save( $set_page, $tried, $tried );
				$said = 'ar' === $lang ? true : false !== strpos( html_entity_decode( $weak['body'] ), $words );
				$check( 200 === $weak['status'] && false === strpos( $weak['location'], 'password=changed' ) && false !== strpos( $weak['body'], 'mizzey-staff-alert' ) && $said && t178_is_password( (int) $member->ID, $member_pass ), "B3 $who \"$tried\" is refused by the store's rule, in the drawn alert (status {$weak['status']})" );
			}
			$check( false === strpos( $set_page['body'], 'Confirm use of weak password' ) || false !== strpos( $set_page['body'], 'staff-reset.css' ), "B3 $who no weak-password override is offered on the dressed screen (hidden by the sheet, removed by the script)" );
			$check( false !== strpos( $set_page['body'], 'password-strength-meter' ), "S7 $who WordPress's strength meter is served on the set screen" );

			// ---- Saved: the sign-in form with its notice, no session ---------------------------------------------
			$new   = 'Mz' . wp_generate_password( 18, false ) . '4';
			$saved = t178_save( $set_page, $new, $new );
			$check( in_array( $saved['status'], array( 302, 303 ), true ) && false !== strpos( $saved['location'], 'password=changed' ) && false === strpos( $saved['location'], 'wp-login.php' ), "$who a saved password goes to the door with password=changed ({$saved['status']} {$saved['location']})" );
			$check( ! sign_in_has_session( $saved ) && t178_is_password( (int) $member->ID, $new ) && ! t178_is_password( (int) $member->ID, $member_pass ), "$who the new password is saved, the old one is gone, and no session is given" );
			$door = two_factor_http( 'GET', t178_absolute( $saved['location'] ), array(), $saved['cookies'] );
			$check( t178_speaks( $door['body'], $lang ) && t178_says( $door['body'], $lang, 'Password changed. Sign in with the new one.', 'تم تغيير كلمة المرور. سجّل الدخول بالجديدة.' ), "S7 $who the changed notice prints its language in the html tag and says its words in it (" . t178_html_tag( $door['body'] ) . ')' );
			$check( 200 === $door['status'] && false !== strpos( $door['body'], 'mizzey-staff-notice--changed' ) && false === strpos( $door['body'], $new ), "$who the sign-in form says the password changed and never prints it (status {$door['status']})" );

			// ---- The spent link -----------------------------------------------------------------------------------
			$spent = t178_open_link( $lang, (string) $key, $member->user_login );
			$check( 200 === $spent['status'] && false !== strpos( t178_body_class( $spent['body'] ), ' mizzey-staff--spent ' ) && false === strpos( $spent['body'], 'id="resetpassform"' ), "$who a used link opens the dressed spent screen (status {$spent['status']})" );
			if ( 'en' === $lang ) {
				$check( false !== strpos( $spent['body'], 'This link no longer works' ) && false !== strpos( $spent['body'], 'Send a new link' ), "$who the drawn spent words and the way to a new link" );
			}
			$check( t178_speaks( $spent['body'], $lang ) && t178_says( $spent['body'], $lang, 'This link no longer works', 'هذا الرابط لم يعد يعمل' ), "S7 $who the spent screen prints its language in the html tag and says its words in it (" . t178_html_tag( $spent['body'] ) . ')' );
		}

		// ---- S3: the letter, its link at the custom address, and an unknown address sends none ----------------------------
		list( $letter_member, $letter_pass ) = two_factor_user( $s, 'shop_manager' );
		$accounts[]                          = (int) $letter_member->ID;
		$identities[]                        = $letter_member->user_email;
		$stored_door = (array) get_option( SIGN_IN_COREX_OPTION, array() );
		$slug        = trim( '' !== (string) ( $stored_door['custom_slug'] ?? '' ) ? (string) $stored_door['custom_slug'] : 'corex-login', '/' );
		t178_forget( (int) $letter_member->ID );
		$letter = t178_letter( $letter_member->user_email );
		$check( $letter['sent'] && strtolower( $letter['to'] ) === strtolower( $letter_member->user_email ) && '' !== $letter['url'], "S3 a staff address is sent one letter, to that address, carrying a link (to {$letter['to']})" );
		// CoreX points login addresses at the slug from a process's start, and only when its protection is on by then; the
		// scenario may have turned it on later. So the address is read in a process of its own, as a request gets it.
		$fresh       = sign_in_wp( 'eval "echo network_site_url( \'wp-login.php\', \'login\' );"' )['out'];
		$letter_path = (string) wp_parse_url( $letter['url'], PHP_URL_PATH );
		$check( false !== strpos( $fresh, '/' . $slug ) && false === strpos( $fresh, 'wp-login.php' ), "S3 a request makes its login links at the custom sign-in address ($fresh)" );
		$check( '' !== $letter_path && wp_parse_url( network_site_url( 'wp-login.php', 'login' ), PHP_URL_PATH ) === $letter_path, "S3 the emailed link is made from that same address ($letter_path)" );
		$letter_page = t178_follow( $letter['url'] );
		$check(
			200 === $letter_page['status'] && false !== strpos( t178_body_class( $letter_page['body'] ), ' mizzey-staff--set ' ) && false !== strpos( $letter_page['body'], 'id="resetpassform"' )
				&& '' !== two_factor_field( $letter_page['body'], 'rp_key' ) && false === strpos( $letter_page['body'], $letter_member->user_email ),
			"S3 following the emailed link, through core's cookie hop, reaches the dressed set screen (status {$letter_page['status']})"
		);
		$ghost = 'nobody-' . wp_generate_password( 8, false ) . '@example.invalid';
		t178_forget( (int) $letter_member->ID );
		$none = t178_letter( $ghost );
		$check( 0 === $none['mails'] && ! $none['sent'], 'S3 an address with no account is sent no letter (WordPress sends nothing for it)' );
		// Over HTTP: asking for an unknown address leaves every real account's stored reset key as it was.
		$keys_before = t178_activation( (int) $letter_member->ID ) . '|' . t178_activation( (int) $shopper->ID );
		t178_ask( 'en', $ghost );
		$check( $keys_before === t178_activation( (int) $letter_member->ID ) . '|' . t178_activation( (int) $shopper->ID ), 'S3 the request for an unknown address over HTTP changes no account\'s reset key' );
		$identities[] = $ghost;

		// ---- S7: a made-up link, an expired link, a forged key and a wrong rp_key all land on the spent screen --------
		list( $probe, $probe_pass ) = two_factor_user( $s, 'shop_manager' );
		$accounts[]     = (int) $probe->ID;
		$identities[]   = $probe->user_email;
		$spent_ok       = static function ( array $page ) use ( $probe ): bool {
			$body = $page['body'];
			return 200 === $page['status'] && false !== strpos( t178_body_class( $body ), ' mizzey-staff--spent ' ) && false === strpos( $body, 'id="resetpassform"' )
				&& false === strpos( $body, $probe->user_email ) && false === strpos( $body, $probe->user_login ) && false === strpos( $body, $probe->display_name ) && ! sign_in_has_session( $page );
		};
		$live = (string) get_password_reset_key( $probe );
		$page = t178_open_link( 'en', $live, $probe->user_login );
		$check( false !== strpos( t178_body_class( $page['body'] ), ' mizzey-staff--set ' ), 'S7 control: the same link, still in date, opens the set screen' );
		t178_expire( (int) $probe->ID );
		$expired = t178_open_link( 'en', $live, $probe->user_login );
		$check( $spent_ok( $expired ) && t178_says( $expired['body'], 'en', 'This link no longer works', 'هذا الرابط لم يعد يعمل' ), 'S7 an expired link (its stored time moved back past password_reset_expiration) lands on the spent screen and reveals nothing' );
		$check( t178_is_password( (int) $probe->ID, $probe_pass ), 'S7 an expired link changes no password (the old one stands)' );
		get_password_reset_key( $probe );
		$forged = t178_open_link( 'en', 'forged' . wp_generate_password( 20, false ), $probe->user_login );
		$check( $spent_ok( $forged ), 'S7 a forged key for a real account lands on the spent screen and reveals nothing' );
		$nobody = t178_open_link( 'en', 'forged' . wp_generate_password( 20, false ), 'nobody-' . wp_generate_password( 6, false ) );
		$check( 200 === $nobody['status'] && false !== strpos( t178_body_class( $nobody['body'] ), ' mizzey-staff--spent ' ) && t178_body_class( $nobody['body'] ) === t178_body_class( $forged['body'] ), 'S7 a forged key for a login that does not exist gets the same spent screen as for a real one' );
		$real_key  = (string) get_password_reset_key( $probe );
		$real_page = t178_open_link( 'en', $real_key, $probe->user_login );
		$tamper_pass = 'Zq' . wp_generate_password( 18, false ) . '5';
		$tampered  = two_factor_http( 'POST', t178_action( $real_page['body'], 'resetpassform' ), array( 'pass1' => $tamper_pass, 'pass2' => $tamper_pass, 'rp_key' => 'wrong' . wp_generate_password( 12, false ), 'wp-submit' => 'Save password' ), $real_page['cookies'] );
		$wrong_follow      = in_array( $tampered['status'], array( 302, 303 ), true ) ? t178_follow( t178_absolute( $tampered['location'] ), $tampered['cookies'] ) : $tampered;
		$check( $spent_ok( $wrong_follow ) && false === strpos( $tampered['location'], 'password=changed' ), "S7 a post with a wrong rp_key lands on the spent screen, saves nothing and reveals nothing ({$tampered['status']} {$tampered['location']})" );

		// ---- S7: after a reset, sign-in still asks the second step, and an earlier session has ended -------------------
		list( $secured, $secured_pass ) = two_factor_user( $s, 'shop_manager' );
		$accounts[]                     = (int) $secured->ID;
		$identities[]                   = $secured->user_email;
		two_factor_enrol( $secured );
		$tokens  = \WP_Session_Tokens::get_instance( (int) $secured->ID );
		$earlier = $tokens->create( time() + DAY_IN_SECONDS );
		$check( $tokens->verify( $earlier ), 'S7 control: an earlier session for the account is live before the reset' );
		$secured_key  = (string) get_password_reset_key( $secured );
		$secured_page = t178_open_link( 'en', $secured_key, $secured->user_login );
		$fresh        = 'Mz' . wp_generate_password( 18, false ) . '6';
		$secured_save = t178_save( $secured_page, $fresh, $fresh );
		$check( in_array( $secured_save['status'], array( 302, 303 ), true ) && false !== strpos( $secured_save['location'], 'password=changed' ) && t178_is_password( (int) $secured->ID, $fresh ), 'S7 the reset of the enrolled account is saved' );
		clean_user_cache( (int) $secured->ID );
		wp_cache_delete( (int) $secured->ID, 'user_meta' );
		$check( ! \WP_Session_Tokens::get_instance( (int) $secured->ID )->verify( $earlier ), 'S7 the earlier session for that account has ended after the reset (WP_Session_Tokens)' );
		$again = t178_press( $secured->user_email, $fresh );
		$check( ! sign_in_has_session( $again ) && false !== strpos( $again['body'], 'validate_2fa_form' ), 'S7 signing in with the new password still asks for the second step and gives no session' );
		t178_forget( (int) $secured->ID );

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
		// His ruling on S1: a limited request gets the same "Check your email" answer, with no letter, so no limit tells
		// an account exists. RecoveryLimiter still counts it.
		$key_then = t178_activation( (int) $limited->ID );
		list( , $again ) = t178_ask( 'en', $limited->user_email );
		$check( 302 === $answers[0]['status'] && $answers[0]['status'] === $last['status'] && $answers[0]['location'] === $last['location'] && $again['location'] === $answers[0]['location'], "S1 past {$max} requests the answer is the same Check your email ({$last['status']} {$last['location']})" );
		$check( $key_then === t178_activation( (int) $limited->ID ), "S1 a limited request sends no letter (the stored reset key is unchanged: RecoveryLimiter still stops it)" );

		return $ok;
	}
);
