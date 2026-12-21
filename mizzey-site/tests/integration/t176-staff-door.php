<?php
/**
 * t176, specs/078 slice 1 (AC-3, AC-4, AC-7; K-5, K-6): the staff door on wp-login.php.
 *
 * Over HTTP, the sign-in screen carries the staff door (its body class, bar, head and keycard) in both languages,
 * while WordPress's own form (its fields, its action and its hidden values) stays as core prints it. An unknown email
 * and a wrong password get the same notice and neither names an account. At the configured limit even the right
 * password is refused, with the staff door's lock words. A shopper signing in at the staff door is sent to My Account,
 * never to the dashboard; a staff member's sign-in still asks for the second step (008, 009). Settings are restored and
 * only this scenario's attempt rows are removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't176-staff-door', 'specs/078 slice 1: the staff door, one notice for every refusal, the lock, the wrong entrance' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$identities = array();
		$s->on_finish( static function () use ( &$identities ) { sign_in_forget( $identities ); } );
		sign_in_baseline( $s );
		$wrong_en = 'Those details do not match. Check both and try again.';

		// ---- K-5: the door is dressed, WordPress's form is WordPress's -------------------------------------------
		foreach ( array( 'en_US' => 'Staff entrance', 'ar' => 'مدخل الفريق' ) as $lang => $eyebrow ) {
			$page = two_factor_http( 'GET', add_query_arg( 'wp_lang', $lang, site_url( 'wp-login.php', 'login' ) ) );
			$body = $page['body'];
			$check( 200 === $page['status'] && false !== strpos( $body, 'mizzey-staff' ), "K-5 [$lang] the sign-in screen carries the staff door" );
			$check( false !== strpos( $body, $eyebrow ), "K-5 [$lang] the head is in the language asked for" );
			$check(
				1 === preg_match( '/<form name="loginform" id="loginform" action="[^"]*wp-login\.php"/', $body )
					&& false !== strpos( $body, 'id="user_login"' ) && false !== strpos( $body, 'id="user_pass"' )
					&& false !== strpos( $body, 'name="testcookie"' ) && false !== strpos( $body, 'id="wp-submit"' ),
				"K-5 [$lang] WordPress's own form, fields and hidden values stay"
			);
			$check( false === strpos( $body, 'shake' ), "K-5 [$lang] no shake" );
		}

		// ---- AC-3: one notice for every refusal, no account named --------------------------------------------
		list( $staff, $staff_pass ) = two_factor_user( $s, 'shop_manager' );
		$identities[]               = $staff->user_email;
		$unknown                    = 'nobody-' . wp_generate_password( 8, false ) . '@example.com';
		$identities[]               = $unknown;
		$known_wrong                = sign_in_wp_login( $staff->user_email, $staff_pass . '-wrong' );
		$unknown_wrong              = sign_in_wp_login( $unknown, 'whatever-it-is' );
		$check( false !== strpos( $known_wrong['body'], $wrong_en ) && false !== strpos( $unknown_wrong['body'], $wrong_en ), 'AC-3 a wrong password and an unknown email get the same notice' );
		$check( false === strpos( $known_wrong['body'], $staff->display_name ) && false === strpos( $known_wrong['body'], $staff->user_login ), 'AC-3 the answer names no account' );
		$check( false === strpos( $known_wrong['body'], 'value="' . $staff_pass ), 'AC-3 the password is not printed back' );
		$check( ! sign_in_has_session( $known_wrong ) && ! sign_in_has_session( $unknown_wrong ), 'AC-3 neither refusal gives a session' );

		// ---- AC-4: at the limit even the right password is refused, with the lock words ---------------------
		list( $locked, $locked_pass ) = two_factor_user( $s, 'shop_manager' );
		$identities[]                 = $locked->user_login;
		for ( $i = 0; $i < 5; $i++ ) {
			sign_in_wp_login( $locked->user_login, $locked_pass . '-wrong' );
		}
		$refused = sign_in_wp_login( $locked->user_login, $locked_pass );
		$check( ! sign_in_has_session( $refused ), 'AC-4 at the limit the right password is refused' );
		$check( 1 === preg_match( '/Too many attempts\. Try again (in \d+ minutes?|in less than a minute|later)\./', $refused['body'] ), 'AC-4 the staff door says how long, or later' );
		$check( false !== strpos( $refused['body'], 'mizzey-staff-notice--locked' ), 'AC-4 the lock notice and the faded form' );

		// ---- AC-7: the wrong entrance -------------------------------------------------------------------------
		list( $shopper, $shopper_pass ) = two_factor_user( $s, 'customer' );
		$identities[]                   = $shopper->user_login;
		$shopper_in                     = sign_in_wp_login( $shopper->user_login, $shopper_pass );
		$account                        = (string) wc_get_page_permalink( 'myaccount' );
		$check( 0 === strpos( $shopper_in['location'], untrailingslashit( $account ) ), 'AC-7 a shopper at the staff door is sent to My Account' );
		$check( false === strpos( $shopper_in['location'], '/wp-admin/' ), 'AC-7 and never to the dashboard' );

		list( $member, $member_pass ) = two_factor_user( $s, 'shop_manager' );
		$identities[]                 = $member->user_login;
		$member_in                    = sign_in_wp_login( $member->user_login, $member_pass );
		$check( ! sign_in_has_session( $member_in ), 'AC-7 a staff password alone at the staff door gives no session (the second step stays)' );

		return $ok;
	}
);
