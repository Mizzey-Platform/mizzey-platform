<?php
/**
 * t177, specs/078 slice 2: the two-step challenge, the backup code and the welcome, over HTTP.
 *
 * As a browser does: the staff door at the custom sign-in address, the password posted to the form's own action,
 * then WP 2FA's own challenge (its form, nonce and fields) dressed as the staff door, with no name beyond what WP 2FA
 * already prints. A wrong code is refused in place with the drawn line and no session; the limits stay WP 2FA's. The
 * backup link and the way back are followed as links (GET), the backup code path is dressed the same way and refuses
 * a wrong code. The right code gives a session and the redirect WP 2FA sends; the welcome only ever follows a real
 * session (the browser unit proves the frames). Shop manager and administrator both, and the Arabic address once.
 * Only this scenario's users and attempt rows are removed; the stored settings are put back.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/**
 * The custom sign-in address in a language: the slug with WordPress's own wp_lang (WPML cannot route /ar/ in front of
 * the slug: CoreX serves the door from the raw path, so /ar/<slug>/ is the theme's 404).
 */
function t177_door_url( string $lang ): string {
	$stored = (array) get_option( SIGN_IN_COREX_OPTION, array() );
	$slug   = '' !== (string) ( $stored['custom_slug'] ?? '' ) ? (string) $stored['custom_slug'] : 'corex-login';
	$url    = user_trailingslashit( home_url( '/' ) . $slug );
	return 'en' === $lang ? $url : add_query_arg( 'wp_lang', $lang, $url );
}

/** The action of the page's sign-in form, as the browser would post it. */
function t177_action( string $html ): string {
	return 1 === preg_match( '/<form[^>]*id="loginform"[^>]*action="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
}

/** The attribute class of the body tag, padded with spaces so a whole class can be matched. */
function t177_body_class( string $html ): string {
	return 1 === preg_match( '/<body[^>]*\sclass="([^"]*)"/', $html, $m ) ? ' ' . $m[1] . ' ' : '';
}

/** The address of the page's backup_2fa link for a provider (the backup link, or the way back), or an empty string. */
function t177_link( string $html, string $provider ): string {
	if ( preg_match_all( '/<a[^>]*href="([^"]*action=backup_2fa[^"]*)"/', $html, $m ) ) {
		foreach ( $m[1] as $href ) {
			$href = html_entity_decode( $href );
			if ( false !== strpos( $href, 'provider=' . $provider ) ) {
				return $href;
			}
		}
	}
	return '';
}

/** Open the door and press Sign in, as a browser does: read the page, then post to the form's own action. */
function t177_press( string $lang, string $login, string $password ): array {
	$page   = two_factor_http( 'GET', t177_door_url( $lang ) );
	$action = t177_action( $page['body'] );
	$test   = new \WP_Http_Cookie( array( 'name' => 'wordpress_test_cookie', 'value' => 'WP Cookie check' ) );
	return two_factor_http( 'POST', '' !== $action ? $action : t177_door_url( $lang ), array( 'log' => $login, 'pwd' => $password, 'testcookie' => 1, 'redirect_to' => admin_url( 'profile.php' ) ), array_merge( $page['cookies'], array( $test ) ) );
}

/** The fields of a challenge page as the browser would send them, with the code typed. */
function t177_fields( string $body, array $typed ): array {
	return array_merge(
		array(
			'wp-auth-id'    => two_factor_field( $body, 'wp-auth-id' ),
			'wp-auth-nonce' => two_factor_field( $body, 'wp-auth-nonce' ),
			'provider'      => two_factor_field( $body, 'provider' ),
			'redirect_to'   => two_factor_field( $body, 'redirect_to' ),
		),
		$typed
	);
}

run(
	new Scenario( 't177-staff-challenge', 'specs/078 slice 2: the challenge, the backup code and the welcome' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$identities = array();
		$s->on_finish( static function () use ( &$identities ) { sign_in_forget( $identities ); } );
		sign_in_baseline( $s );
		sign_in_corex_set( array( 'custom_slug' => 'corex-login', 'block_default_endpoints' => false ) );
		two_factor_baseline( $s );

		foreach ( array( array( 'shop_manager', 'en' ), array( 'administrator', 'en' ), array( 'shop_manager', 'ar' ) ) as $row ) {
			list( $role, $lang )          = $row;
			$who                          = "[$lang] $role";
			list( $member, $member_pass ) = two_factor_user( $s, $role );
			$identities[]                 = $member->user_login;
			$check( array() !== two_factor_enrol( $member ), "$who setup: enrolled with an authenticator app and backup codes" );

			// ---- The challenge is dressed; WP 2FA's form, nonce and fields stay ------------------------------
			$challenge = t177_press( $lang, $member->user_login, $member_pass );
			$body      = $challenge['body'];
			$classes   = t177_body_class( $body );
			$check( ! sign_in_has_session( $challenge ), "$who the password alone gives no session" );
			$check( false !== strpos( $classes, ' mizzey-staff--challenge ' ) && false !== strpos( $body, 'staff-challenge.css' ), "$who the challenge carries the staff door" );
			$check(
				false !== strpos( t177_action( $body ), 'action=validate_2fa' )
					&& '' !== two_factor_field( $body, 'wp-auth-nonce' ) && '' !== two_factor_field( $body, 'wp-auth-id' )
					&& false !== strpos( $body, 'id="authcode"' ),
				"$who WP 2FA's own form, nonce and fields stay"
			);
			$check( false === strpos( $body, $member->display_name ) && false === strpos( $body, $member->user_email ), "$who no name or email before the code" );
			if ( 'ar' === $lang ) {
				$check( false !== strpos( $classes, ' rtl ' ) && 1 === preg_match( '/[\x{0600}-\x{06FF}]/u', wp_strip_all_tags( $body ) ) && false === strpos( $body, 'Enter your code' ), "$who the challenge is in Arabic, right to left" );
			} else {
				$check( false !== strpos( $body, 'Enter your code' ) && false !== strpos( $body, 'Use a backup code' ), "$who the drawn head and the way to a backup code" );
			}

			// ---- A wrong code: refused in place, the drawn line, no session ----------------------------------
			$code    = two_factor_code( $member );
			$wrong   = str_pad( (string) ( ( (int) $code + 1 ) % 1000000 ), 6, '0', STR_PAD_LEFT );
			$refused = two_factor_http( 'POST', t177_action( $body ), t177_fields( $body, array( 'authcode' => $wrong ) ), $challenge['cookies'] );
			$check( ! sign_in_has_session( $refused ), "$who a wrong code gives no session" );
			$check( false !== strpos( t177_body_class( $refused['body'] ), ' mizzey-staff--wrong ' ) && false !== strpos( $refused['body'], 'mizzey-staff-alert' ), "$who the wrong state and the drawn line" );
			$check( false === strpos( $refused['body'], $member->display_name ), "$who the refusal names nobody" );

			// ---- The backup link, followed as a link: dressed, a wrong backup code is refused ----------------
			$to_backup = t177_link( $refused['body'], 'backup_codes' );
			$check( '' !== $to_backup, "$who the refused page keeps WP 2FA's backup link" );
			$backup_page = two_factor_http( 'GET', $to_backup, array(), $refused['cookies'] );
			$check( 200 === $backup_page['status'] && false !== strpos( t177_body_class( $backup_page['body'] ), ' mizzey-staff--backup ' ) && false !== strpos( $backup_page['body'], 'name="wp-2fa-backup-code"' ), "$who the backup link opens the dressed backup code page (status {$backup_page['status']})" );
			$backup = two_factor_http( 'POST', t177_action( $backup_page['body'] ), t177_fields( $backup_page['body'], array( 'wp-2fa-backup-code' => '0000000000000000' ) ), $backup_page['cookies'] );
			$check( ! sign_in_has_session( $backup ), "$who a wrong backup code gives no session" );
			$check( false !== strpos( t177_body_class( $backup['body'] ), ' mizzey-staff--backup ' ) && false !== strpos( t177_body_class( $backup['body'] ), ' mizzey-staff--wrong ' ) && false !== strpos( $backup['body'], 'name="wp-2fa-backup-code"' ), "$who the wrong backup code is refused on the dressed backup page" );

			// ---- The way back to the app code, followed as a link -------------------------------------------
			$to_app = t177_link( $backup['body'], 'totp' );
			$check( '' !== $to_app, "$who the backup page offers the way back to the app code" );
			$app_page = two_factor_http( 'GET', $to_app, array(), $backup['cookies'] );
			$check( 200 === $app_page['status'] && false !== strpos( t177_body_class( $app_page['body'] ), ' mizzey-staff--challenge ' ) && false === strpos( t177_body_class( $app_page['body'] ), ' mizzey-staff--backup ' ) && false !== strpos( $app_page['body'], 'id="authcode"' ), "$who the way back opens the dressed code page (status {$app_page['status']})" );

			// ---- The right code: a real session and WP 2FA's redirect ---------------------------------------
			$in = two_factor_http( 'POST', t177_action( $app_page['body'] ), t177_fields( $app_page['body'], array( 'authcode' => two_factor_code( $member ) ) ), $app_page['cookies'] );
			$check( sign_in_has_session( $in ) && in_array( $in['status'], array( 301, 302, 303 ), true ), "$who the right code gives a session and a redirect (status {$in['status']})" );
			$check( two_factor_signed_in( $in['cookies'] ), "$who the session is real (the profile screen answers)" );
		}

		return $ok;
	}
);
