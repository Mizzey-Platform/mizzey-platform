<?php
/**
 * t177, specs/078 slice 2: the two-step challenge, the backup code and the welcome, over HTTP.
 *
 * A staff member's right password gets WP 2FA's own challenge (its form, nonce and fields) dressed as the staff
 * door, with no name beyond what WP 2FA already prints. A wrong code is refused in place with the drawn line and no
 * session; the limits stay WP 2FA's. The backup code path is dressed the same way and refuses a wrong code. The right
 * code gives a session and the redirect WP 2FA sends; the welcome only ever follows a real session (the browser unit
 * proves the frames). Only this scenario's users and attempt rows are removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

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
		$validate = site_url( 'wp-login.php?action=validate_2fa', 'login_post' );

		list( $member, $member_pass ) = two_factor_user( $s, 'shop_manager' );
		$identities[]                 = $member->user_login;
		$backup_codes                 = two_factor_enrol( $member );
		$check( array() !== $backup_codes, 'setup: the member is enrolled with an authenticator app and backup codes' );

		// ---- The challenge is dressed; WP 2FA's form, nonce and fields stay ------------------------------------
		$challenge = sign_in_wp_login( $member->user_login, $member_pass );
		$body      = $challenge['body'];
		$check( ! sign_in_has_session( $challenge ), 'the password alone gives no session' );
		$check( false !== strpos( $body, 'mizzey-staff--challenge' ), 'the challenge carries the staff door' );
		$check(
			1 === preg_match( '/<form[^>]*id="loginform"[^>]*action="[^"]*action=validate_2fa/', $body )
				&& '' !== two_factor_field( $body, 'wp-auth-nonce' ) && '' !== two_factor_field( $body, 'wp-auth-id' )
				&& false !== strpos( $body, 'id="authcode"' ),
			"WP 2FA's own form, nonce and fields stay"
		);
		$check( false === strpos( $body, $member->display_name ) && false === strpos( $body, $member->user_email ), 'no name or email before the code' );
		$check( false !== strpos( $body, 'Enter your code' ) && false !== strpos( $body, 'Use a backup code' ), 'the drawn head and the way to a backup code' );

		// ---- A wrong code: refused in place, the drawn line, no session --------------------------------------
		$code   = two_factor_code( $member );
		$wrong  = str_pad( (string) ( ( (int) $code + 1 ) % 1000000 ), 6, '0', STR_PAD_LEFT );
		$fields = array(
			'wp-auth-id'    => two_factor_field( $body, 'wp-auth-id' ),
			'wp-auth-nonce' => two_factor_field( $body, 'wp-auth-nonce' ),
			'provider'      => two_factor_field( $body, 'provider' ),
			'redirect_to'   => two_factor_field( $body, 'redirect_to' ),
			'authcode'      => $wrong,
		);
		$refused = two_factor_http( 'POST', $validate, $fields, $challenge['cookies'] );
		$check( ! sign_in_has_session( $refused ), 'a wrong code gives no session' );
		$check( false !== strpos( $refused['body'], 'mizzey-staff--wrong' ) && false !== strpos( $refused['body'], 'mizzey-staff-alert' ), 'the wrong state and the drawn line' );
		$check( false === strpos( $refused['body'], $member->display_name ), 'the refusal names nobody' );

		// ---- The backup code path: dressed, and a wrong backup code is refused ---------------------------------
		$backup_fields = array(
			'wp-auth-id'         => two_factor_field( $refused['body'], 'wp-auth-id' ),
			'wp-auth-nonce'      => two_factor_field( $refused['body'], 'wp-auth-nonce' ),
			'provider'           => 'backup_codes',
			'redirect_to'        => $fields['redirect_to'],
			'wp-2fa-backup-code' => '0000000000000000',
		);
		$backup = two_factor_http( 'POST', $validate, $backup_fields, $challenge['cookies'] );
		$check( ! sign_in_has_session( $backup ), 'a wrong backup code gives no session' );
		$check( false !== strpos( $backup['body'], 'mizzey-staff--backup' ) && false !== strpos( $backup['body'], 'name="wp-2fa-backup-code"' ), 'the backup code path is dressed and keeps its field' );

		// ---- The right code: a real session and WP 2FA's redirect ---------------------------------------------
		$right = array_merge(
			$fields,
			array(
				'wp-auth-id'    => two_factor_field( $backup['body'], 'wp-auth-id' ),
				'wp-auth-nonce' => two_factor_field( $backup['body'], 'wp-auth-nonce' ),
				'provider'      => two_factor_field( $challenge['body'], 'provider' ),
				'authcode'      => two_factor_code( $member ),
			)
		);
		$in = two_factor_http( 'POST', $validate, $right, $challenge['cookies'] );
		$check( sign_in_has_session( $in ) && in_array( $in['status'], array( 301, 302, 303 ), true ), 'the right code gives a session and a redirect' );
		$check( two_factor_signed_in( $in['cookies'] ), 'the session is real (the profile screen answers)' );

		return $ok;
	}
);
