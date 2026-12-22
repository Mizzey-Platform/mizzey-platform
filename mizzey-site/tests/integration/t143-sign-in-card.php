<?php
/**
 * t143, the Mizzey sign-in card (specs/068 slice 3a): the signed-out account page shows the card with its two tabs,
 * Sign in and Create an account, in place of WooCommerce's two forms side by side. It keeps WooCommerce's field names,
 * nonces and hooks (so 017's mobile number and consent box are still there), opens on the tab a link names, shows the
 * provider row only when Google is configured, gives a wrong password and an unknown account the same notice, and
 * signs in and registers through its own markup. Over HTTP. Every user it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\MarketingConsent;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Accounts\SignInLink;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\SignupCheck;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** The HTML of one panel of the card, by its tab name, or an empty string. */
function t143_panel( string $body, string $tab ): string {
	return 1 === preg_match( '/<section[^>]*\bid="mizzey-auth-' . $tab . '"[^>]*>.*?<\/section>/s', $body, $m ) ? $m[0] : '';
}

/**
 * Finishes a registration the card held (specs/068 slice 4, FR-001): opens the code step it was sent to, puts a known
 * code in the hold in place of the one emailed, and confirms it as the page without script does. Answers the page the
 * confirmation shows (the confirmed moment), with its cookies; the code step's own page when nothing was held.
 */
function t143_confirm( array $held, string $email ): array {
	if ( '' === $held['location'] || null === PendingRegistration::held( $email ) ) {
		return $held;
	}
	$step = two_factor_http( 'GET', $held['location'], array(), $held['cookies'] );
	$hold = PendingRegistration::held( $email );
	[ $record, $code ] = EmailCode::issue( PendingRegistration::PURPOSE, $email );
	$hold['code']      = $record;
	( new \ReflectionMethod( PendingRegistration::class, 'write' ) )->invoke( null, $email, $hold );
	$done = two_factor_http( 'POST', $held['location'], array( CodeStep::DO => 'confirm', CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field( $step['body'], CodeStep::NONCE ) ), $step['cookies'] );
	if ( '' === $done['location'] ) {
		return $done;
	}
	return two_factor_http( 'GET', $done['location'], array(), $done['cookies'] );
}

/** Clears the code requests counted for the scenarios' network address (specs/068 FR-001: each held registration sends one). */
function t143_fresh_network(): void {
	foreach ( array( '127.0.0.1', '::1' ) as $network ) {
		EmailCode::forgetNetwork( $network );
		PasswordRules::forgetNetwork( $network );
	}
}

/** The return the Complete your profile step carries after the confirmed moment (Save and Skip lead there), or ''. */
function t143_onward( string $body ): string {
	return 1 === preg_match( '/<div class="mizzey-confirmed mizzey-confirmed--profile"[^>]*>.*?<form[^>]*data-mizzey-profile-step.*?name="' . CompleteProfile::RETURN . '" value="([^"]*)"/s', $body, $m ) ? html_entity_decode( $m[1] ) : '';
}

/** Whether a panel's opening tag is hidden. */
function t143_hidden( string $body, string $tab ): bool {
	return 1 === preg_match( '/<section[^>]*\bid="mizzey-auth-' . $tab . '"[^>]*\bhidden\b[^>]*>/', $body );
}

/** The message shown under a field (the owner's ruling of 7 December 2026: no summary, each message under its field). */
function t143_under( string $body, string $field ): string {
	// A field with no message has an empty line: the match must not run on into the next field's markup.
	if ( 1 === preg_match( '/id="' . preg_quote( $field, '/' ) . '-message"[^>]*><\/span>/', $body ) ) {
		return '';
	}
	if ( 1 !== preg_match( '/id="' . preg_quote( $field, '/' ) . '-message"[^>]*>(.*?)<\/span><\/span>/s', $body, $m ) ) {
		return '';
	}
	return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );
}

/** The text of the card's notices, tags stripped and spaces collapsed. */
/** The aria-labelledby ids on the page that name no element of it. */
function t143_dangling_labels( string $body ): array {
	preg_match_all( '/aria-labelledby="([^"]+)"/', $body, $m );
	return array_values( array_filter( array_unique( $m[1] ), static fn ( string $id ): bool => false === strpos( $body, 'id="' . $id . '"' ) ) );
}

function t143_notice( string $body ): string {
	if ( 1 !== preg_match( '/<div class="mizzey-auth__notices"[^>]*>(.*?)<\/div><!-- \/notices -->/s', $body, $m ) ) {
		return '';
	}
	return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );
}

run(
	new Scenario( 't143-sign-in-card', 'AUTH-01, AUTH-03, AUTH-14 (specs/068 slice 3a): the sign-in card' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		sign_in_options(
			$s,
			array(
				'woocommerce_enable_myaccount_registration'  => 'yes',
				'woocommerce_registration_generate_username' => 'yes',
				'woocommerce_registration_generate_password' => 'no',
				GoogleSignIn::CLIENT_ID                      => '',
				GoogleSignIn::CLIENT_SECRET                  => '',
			)
		);
		$tag     = 't143' . wp_rand( 1000, 9999 );
		$account = sign_in_account_url( 'en' );

		// The card, its two tabs and both forms with WooCommerce's names and nonces.
		$page   = two_factor_http( 'GET', $account );
		$body   = $page['body'];
		$login  = t143_panel( $body, 'sign-in' );
		$create = t143_panel( $body, 'register' );
		$check(
			false !== strpos( $body, 'class="mizzey-auth' ) && 1 === preg_match( '/<a[^>]*class="mizzey-tabs__tab"[^>]*href="[^"]*tab=sign-in[^"]*"/', $body ) && 1 === preg_match( '/<a[^>]*class="mizzey-tabs__tab"[^>]*href="[^"]*tab=register[^"]*"/', $body ) && false === strpos( $body, 'u-columns col2-set' ),
			'the account page shows the card with a Sign in tab and a Create an account tab, each a link, in place of the two columns (' . $page['status'] . ')'
		);
		$check(
			false !== strpos( $login, 'woocommerce-form-login' ) && false !== strpos( $login, 'name="username"' ) && false !== strpos( $login, 'name="password"' ) && false !== strpos( $login, 'name="woocommerce-login-nonce"' ) && false !== strpos( $login, 'name="login"' ),
			'the Sign in tab holds WooCommerce\'s sign-in form: username, password, its nonce and its button'
		);
		$check(
			false !== strpos( $create, 'woocommerce-form-register' ) && false !== strpos( $create, 'name="email"' ) && false !== strpos( $create, 'name="password"' ) && false !== strpos( $create, 'name="woocommerce-register-nonce"' ) && false !== strpos( $create, 'name="register"' ) && false !== strpos( $create, 'name="mizzey_signup_token"' ),
			'the Create an account tab holds WooCommerce\'s registration form: email, password, its nonce, its button and the signup token'
		);
		$box = preg_match( '/name="' . MarketingConsent::FIELD . '"[^>]*>/', $create, $m ) ? $m[0] : '';
		$check(
			false === strpos( $create, 'name="' . PhoneSignIn::FIELD . '"' ) && false === strpos( $create, 'name="mizzey_name"' ) && false === strpos( $create, 'data-mizzey-auth-more' ) && false === strpos( $create, 'Add your name and phone' ) && '' !== $box && false === stripos( $box, 'checked' ) && false === stripos( $box, 'required' ),
			'Create an account asks no phone (no fold, no field), and keeps the unticked, optional news box (ruling 1, 13 December 2026)'
		);
		// The owner's ruling of 19 December 2026: first and last name, both required, come before the email.
		$first_at = strpos( $create, 'name="' . CompleteProfile::FIRST . '"' );
		$last_at  = strpos( $create, 'name="' . CompleteProfile::LAST . '"' );
		$check(
			false !== $first_at && false !== $last_at && $first_at < $last_at && $last_at < (int) strpos( $create, 'name="email"' )
				&& 1 === preg_match( '/<input[^>]*name="' . CompleteProfile::FIRST . '"[^>]*\srequired/', $create ) && 1 === preg_match( '/<input[^>]*name="' . CompleteProfile::LAST . '"[^>]*\srequired/', $create ),
			'Create an account asks first name and last name, both required, before the email (the owner\'s ruling of 19 December 2026)'
		);
		// The drawn terms line links WooCommerce's privacy page, so WooCommerce's own privacy text is not printed again.
		$privacy = function_exists( 'wc_privacy_policy_page_id' ) ? (int) wc_privacy_policy_page_id() : 0;
		$check(
			$privacy > 0 ? ( false !== strpos( $create, 'href="' . esc_url( (string) get_permalink( $privacy ) ) . '"' ) && false === strpos( $create, 'woocommerce-privacy-policy-text' ) ) : false !== strpos( $create, 'woocommerce-privacy-policy-text' ),
			'the terms line links the privacy page and WooCommerce\'s privacy text is gone (page ' . $privacy . ')'
		);
		$check(
			false === strpos( $body, 'data-mizzey-auth-summary' ) && false === strpos( $body, 'Please correct the following:' ) && 1 === preg_match( '/<p(?=[^>]*data-mizzey-auth-attention)(?=[^>]*aria-live="polite")[^>]*><\/p>/', $body ),
			'no error summary (the owner\'s ruling of 7 December 2026): no summary template, and one empty polite region that says how many fields need attention'
		);
		$check(
			1 === preg_match( '/<div[^>]*data-mizzey-strength="reg_password"[^>]*>.*?data-mizzey-strength-bar.*?(?:mizzey-strength__segment.*?){4}data-mizzey-strength-level.*?data-mizzey-strength-hint/s', $create ),
			'the new password on Create an account carries the strength meter: four segments, the level and the hint (C1-Sign-Up-Flow)'
		);
		$expected = count( array_filter( array( function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0, $privacy ), static fn ( int $p ): bool => $p > 0 && 'publish' === get_post_status( $p ) ) );
		$agree    = (int) preg_match_all( '/<button(?=[^>]*data-mizzey-policy-agree)(?=[^>]*\bdisabled\b)[^>]*>/', $body );
		$check(
			2 === $expected && 1 === substr_count( $body, 'id="mizzey-policies"' ) && 1 === $agree && false !== strpos( $body, 'id="mizzey-policies-tab-terms"' ) && false !== strpos( $body, 'id="mizzey-policies-tab-privacy"' ) && false !== strpos( $body, 'Read to the end of both to agree' ),
			'one terms popup with a tab for the terms and one for the privacy policy, and "I agree" disabled until the end of both is read (' . $agree . ' button, ' . $expected . ' published pages)'
		);
		// WooCommerce's strength meter binds to form.register #reg_password, draws its own meter and disables Create an
		// account until the password is "strong": not on the board, so it is not loaded on the card.
		$check( false === strpos( $body, 'password-strength-meter' ) && false === strpos( $body, 'wc_password_strength_meter_params' ), 'WooCommerce\'s password strength meter is not loaded on the card, so it cannot disable Create an account' );
		$check( false === strpos( $create, 'show-password-input' ) && false !== strpos( $create, 'mizzey-auth__show' ), 'the password has only the drawn Show button, not WooCommerce\'s eye' );
		$check( ! t143_hidden( $body, 'sign-in' ) && t143_hidden( $body, 'register' ), 'with no tab named, Sign in is open and Create an account is hidden' );
		$named = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$check( t143_hidden( $named['body'], 'sign-in' ) && ! t143_hidden( $named['body'], 'register' ) && 1 === preg_match( '/<a[^>]*class="mizzey-tabs__tab"[^>]*aria-current="page"[^>]*>\s*Create an account/', $named['body'] ), 'a link to the Create an account tab opens on it, with no script' );

		// The provider row: nothing when Google is not configured, the Google button when it is.
		$check( false === strpos( $body, 'mizzey-auth__providers' ) && false === strpos( $body, 'mizzey-auth__or' ) && false === strpos( $body, 'Continue with Google' ), 'with Google not configured there is no provider row and no "or" divider' );
		update_option( GoogleSignIn::CLIENT_ID, 't143-client.apps.googleusercontent.com' );
		update_option( GoogleSignIn::CLIENT_SECRET, 't143-secret' );
		$google = two_factor_http( 'GET', $account )['body'];
		update_option( GoogleSignIn::CLIENT_ID, '' );
		update_option( GoogleSignIn::CLIENT_SECRET, '' );
		$g_login  = t143_panel( $google, 'sign-in' );
		$g_create = t143_panel( $google, 'register' );
		$check(
			1 === substr_count( $g_login, 'Continue with Google' ) && 1 === substr_count( $g_create, 'Continue with Google' ) && false !== strpos( $g_login, 'mizzey-auth__providers' ) && false !== strpos( $g_login, 'mizzey-auth__or' ) && strpos( $g_login, 'mizzey-auth__providers' ) < strpos( $g_login, 'name="username"' ),
			'with Google configured each tab shows one Continue with Google button in the provider row above the form, then the "or" divider'
		);

		// A wrong password and an unknown account: the same notice; the email kept, the password empty and focused.
		$password = 'Pw1-' . wp_generate_password( 18, false );
		$member   = wp_insert_user( array( 'user_login' => "{$tag}-m", 'user_email' => "{$tag}-m@example.invalid", 'user_pass' => $password, 'role' => 'customer' ) );
		if ( ! is_wp_error( $member ) ) {
			$s->track_user( (int) $member );
		}
		$wrong   = sign_in_account( 'en', "{$tag}-m@example.invalid", 'Pw-whatever-1' );
		$unknown = sign_in_account( 'en', "{$tag}-nobody@example.invalid", 'Pw-whatever-1' );
		$w_text  = t143_notice( $wrong['body'] );
		$u_text  = str_replace( "{$tag}-nobody", "{$tag}-m", t143_notice( $unknown['body'] ) );
		$check( '' !== $w_text && $w_text === $u_text && ! sign_in_has_session( $wrong ) && ! sign_in_has_session( $unknown ), 'a wrong password and an unknown account get the same notice in the card ("' . $w_text . '")' );
		$check( false !== strpos( $w_text, 'The email address or password is incorrect. Check them and try again, or reset your password.' ), 'wrong_credentials: the notice uses the board\'s words' );
		// rate_limited and account_suspended, as the board words them: no time figure, one way on.
		$locked    = \MizzeySite\Security\SignInMessages::generic( new \WP_Error( \MizzeySite\Security\SignInMessages::LOCKED, 'x' ) );
		$suspended = \MizzeySite\Security\SignInMessages::generic( new \WP_Error( 'mizzey_suspended', 'x' ) );
		$l_text    = is_wp_error( $locked ) ? $locked->get_error_message() : '';
		$x_text    = is_wp_error( $suspended ) ? $suspended->get_error_message() : '';
		$check(
			false !== strpos( wp_strip_all_tags( $l_text ), 'Too many sign-in attempts. For your security, signing in is paused for a while. Try again later, or reset your password now.' ) && false !== strpos( $l_text, 'href="' . esc_url( wp_lostpassword_url() ) . '"' ) && false !== strpos( $l_text, 'Reset your password</a>' ) && 0 === preg_match( '/\d/', wp_strip_all_tags( $l_text ) ),
			'rate_limited: the board\'s words, a Reset your password link and no time figure'
		);
		$check(
			false !== strpos( wp_strip_all_tags( $x_text ), "This account can\u{2019}t be signed in to at the moment. Please contact customer care and we will help you." ) && is_wp_error( $suspended ) && 'mizzey_suspended' === $suspended->get_error_code() && 0 === preg_match( '/\d/', wp_strip_all_tags( $x_text ) ),
			'account_suspended: the board\'s words, keeping its code, with no reason given'
		);
		$w_login = t143_panel( $wrong['body'], 'sign-in' );
		$check( 1 === preg_match( '/<input(?=[^>]*name="username")(?=[^>]*dir="ltr")[^>]*>/', $w_login ), 'the sign-in email field is written left to right (dir="ltr")' );
		$check(
			1 === preg_match( '/name="username"[^>]*value="' . preg_quote( "{$tag}-m@example.invalid", '/' ) . '"|value="' . preg_quote( "{$tag}-m@example.invalid", '/' ) . '"[^>]*name="username"/', $w_login ) && 1 === preg_match( '/<input[^>]*name="password"[^>]*autofocus[^>]*>|<input[^>]*autofocus[^>]*name="password"[^>]*>/', $w_login ) && 1 !== preg_match( '/<input[^>]*name="password"[^>]*value="[^"]+"/', $w_login ),
			'after a failed sign-in the email is kept, and the password is empty and has the focus'
		);

		// Signing in and registering through the card's markup.
		$session = sign_in_account( 'en', "{$tag}-m@example.invalid", $password );
		$check( sign_in_has_session( $session ), 'signing in through the card starts a session (' . $session['status'] . ')' );
		// In place (the owner's rule of 7 December 2026): the same sign-in sent as account.js sends it answers JSON, from the
		// same handler with the same nonce: the card with the same notice when refused, the page to open when signed in.
		$card     = sign_in_in_place( 'GET', $account, array(), array() );
		$in_place = static fn ( array $answer ): string => 'card' === ( $answer['json']['kind'] ?? '' ) ? (string) ( $answer['json']['html'] ?? '' ) : '';
		$login_fields = static fn ( string $html, string $pass ): array => array( 'username' => "{$tag}-m@example.invalid", 'password' => $pass, 'woocommerce-login-nonce' => two_factor_field( $html, 'woocommerce-login-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'login' => 'Log in' );
		$refused  = sign_in_in_place( 'POST', $account, $login_fields( $in_place( $card ), 'Pw-whatever-1' ), $card['cookies'] );
		$check(
			200 === $refused['status'] && $w_text === t143_notice( $in_place( $refused ) ) && $w_text === ( $refused['json']['notice'] ?? '' ) && '#password' === ( $refused['json']['focus'] ?? '' ) && ! sign_in_has_session( $refused )
			&& false !== strpos( $refused['headers']['cache-control'] ?? '', 'no-store' ) && 'nosniff' === ( $refused['headers']['x-content-type-options'] ?? '' ) && '' === ( $refused['headers']['access-control-allow-origin'] ?? '' ) && false === strpos( $refused['body'], 'Pw-whatever-1' ),
			'in place, a refused sign-in answers the card with the same notice, the password taking the focus, as JSON never stored, not sniffed, with no CORS header and without the password (focus ' . ( $refused['json']['focus'] ?? '' ) . ')'
		);
		$no_nonce = $login_fields( $in_place( $card ), $password );
		unset( $no_nonce['woocommerce-login-nonce'] );
		$check( ! sign_in_has_session( sign_in_in_place( 'POST', $account, $no_nonce, $card['cookies'] ) ), 'in place, a sign-in without its nonce signs nobody in' );
		$elsewhere = sign_in_in_place( 'POST', $account, $login_fields( $in_place( $card ), $password ), $card['cookies'], array( 'Origin' => 'https://elsewhere.example' ) );
		$check( 403 === $elsewhere['status'] && array( 'kind' => 'refused' ) === $elsewhere['json'] && ! sign_in_has_session( $elsewhere ), 'in place, a sign-in from another site is refused with 403 and signs nobody in' );
		$opened = sign_in_in_place( 'POST', $account, $login_fields( $in_place( $card ), $password ), $card['cookies'] );
		$check( sign_in_has_session( $opened ) && 'navigate' === ( $opened['json']['kind'] ?? '' ) && 0 === strpos( (string) ( $opened['json']['address'] ?? '' ), untrailingslashit( home_url() ) ) && ! isset( $opened['json']['html'] ), 'in place, a successful sign-in answers the page to open, which the browser opens normally (' . ( $opened['json']['address'] ?? '' ) . ')' );
		// Keep me signed in (the owner's ruling of 7 December 2026, D-41; C1-Sign-In-Desktop): one box, unticked, under the
		// password and above "Forgot your password?", posted as WordPress's rememberme. Unticked, the sign-in cookies end
		// with the browser (no expiry); ticked, they are kept on the device for fourteen days.
		$card_form = t143_panel( $in_place( $card ), 'sign-in' );
		$box       = 1 === preg_match( '/<input[^>]*name="rememberme"[^>]*>/', $card_form, $box_tag ) ? $box_tag[0] : '';
		$check(
			'' !== $box && false !== strpos( $box, 'type="checkbox"' ) && false !== strpos( $box, 'value="forever"' ) && false === strpos( $box, 'checked' )
				&& strpos( $card_form, 'name="password"' ) < strpos( $card_form, 'name="rememberme"' ) && strpos( $card_form, 'name="rememberme"' ) < strpos( $card_form, 'mizzey-auth__forgot' ) && false !== strpos( $card_form, '>Keep me signed in<' ),
			'the sign-in form has the "Keep me signed in" box, unticked, between the password and "Forgot your password?"'
		);
		$logged_in = static function ( array $answer ): ?\WP_Http_Cookie {
			foreach ( sign_in_jar( $answer['cookies'] ) as $c ) {
				if ( str_starts_with( (string) $c->name, 'wordpress_logged_in_' ) && '' !== trim( (string) $c->value ) && 'deleted' !== $c->value ) {
					return $c;
				}
			}
			return null;
		};
		$short_cookie = $logged_in( $opened );
		$kept_in      = sign_in_in_place( 'POST', $account, $login_fields( $in_place( $card ), $password ) + array( 'rememberme' => 'forever' ), $card['cookies'] );
		$long_cookie  = $logged_in( $kept_in );
		$check(
			null !== $short_cookie && null === $short_cookie->expires && null !== $long_cookie && null !== $long_cookie->expires && abs( (int) $long_cookie->expires - ( time() + 14 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS ) ) < 300,
			'unticked, the sign-in cookie lasts only for the browser session; ticked, it is kept for fourteen days (' . var_export( $short_cookie ? $short_cookie->expires : 'none', true ) . ' then ' . var_export( $long_cookie ? $long_cookie->expires : 'none', true ) . ')'
		);
		$tab = sign_in_in_place( 'GET', add_query_arg( 'tab', 'register', $account ), array(), array() );
		$check( ! t143_hidden( $in_place( $tab ), 'register' ) && t143_hidden( $in_place( $tab ), 'sign-in' ), 'in place, the Create an account address answers the card on its tab (Back and a reload land on the same tab)' );
		sign_in_forget( array( "{$tag}-m@example.invalid", "{$tag}-nobody@example.invalid" ) );

		$email = "{$tag}-new@example.invalid";
		// The terms box is checked by the server: a request that skips the browser without it makes no account.
		$bare    = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$refused = two_factor_http( 'POST', $account, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), 'woocommerce-register-nonce' => two_factor_field( $bare['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $bare['cookies'] );
		$check(
			false === get_user_by( 'email', $email ) && '' === t143_notice( $refused['body'] ) && 'Tick the box to agree before you create your account.' === t143_under( $refused['body'], 'reg_mizzey_terms' ) && ! t143_hidden( $refused['body'], 'register' ),
			'a registration posted without the terms box is refused by the server with the drawn message under the box and no summary, on the Create an account tab'
		);
		// The owner's ruling of 19 December 2026: the server refuses a sign-up without both names, each sentence under its
		// own field, and keeps what was typed; nothing is held and no account is made.
		$bare      = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$no_names  = two_factor_http( 'POST', $account, array( CompleteProfile::FIRST => '', CompleteProfile::LAST => ' ', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $bare['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $bare['cookies'] );
		$only_last = two_factor_http( 'POST', $account, array( CompleteProfile::FIRST => '', CompleteProfile::LAST => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $bare['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $bare['cookies'] );
		$check(
			false === get_user_by( 'email', $email ) && null === PendingRegistration::held( $email ) && ! t143_hidden( $no_names['body'], 'register' )
				&& 'Enter your first name.' === t143_under( $no_names['body'], 'reg_mizzey_first_name' ) && 'Enter your last name.' === t143_under( $no_names['body'], 'reg_mizzey_last_name' ) && '' === t143_notice( $no_names['body'] )
				&& false !== strpos( $no_names['body'], 'value="' . esc_attr( $email ) . '"' )
				&& 'Enter your first name.' === t143_under( $only_last['body'], 'reg_mizzey_first_name' ) && '' === t143_under( $only_last['body'], 'reg_mizzey_last_name' ) && 1 === preg_match( '/name="' . CompleteProfile::LAST . '"[^>]*value="Hassan"|value="Hassan"[^>]*name="' . CompleteProfile::LAST . '"/', $only_last['body'] ),
			'a sign-up without both names is refused by the server, each sentence under its own field, the typed email and name kept, nothing held (the owner\'s ruling of 19 December 2026)'
		);
		// specs/070 FR-011: a name past its longest length is refused under its field and kept as typed, never cut.
		$typed    = str_repeat( 'n', RegistrationForm::NAME_MAX + 1 );
		$bare     = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$too_long = two_factor_http( 'POST', $account, array( CompleteProfile::FIRST => $typed, CompleteProfile::LAST => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $bare['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $bare['cookies'] );
		$check(
			'Use at most 100 characters.' === t143_under( $too_long['body'], 'reg_mizzey_first_name' ) && '' === t143_under( $too_long['body'], 'reg_mizzey_last_name' ) && false !== strpos( $too_long['body'], 'value="' . $typed . '"' )
				&& false === get_user_by( 'email', $email ) && null === PendingRegistration::held( $email ),
			'a first name of 101 characters is refused under its field, kept as typed, nothing held (070 FR-011; ' . $too_long['status'] . ' "' . t143_under( $too_long['body'], 'reg_mizzey_first_name' ) . '" "' . t143_notice( $too_long['body'] ) . '" kept ' . (int) str_contains( $too_long['body'], 'value="' . $typed . '"' ) . ')'
		);
		$bare     = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$both     = two_factor_http( 'POST', $account, array( CompleteProfile::FIRST => $typed, CompleteProfile::LAST => $typed, 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $bare['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $bare['cookies'] );
		$check(
			'Use at most 100 characters.' === t143_under( $both['body'], 'reg_mizzey_first_name' ) && 'Use at most 100 characters.' === t143_under( $both['body'], 'reg_mizzey_last_name' ) && '' === t143_notice( $both['body'] ),
			'both names too long: the sentence stands under each field, with no message above the form'
		);
		sign_in_forget( array( $email ) );
		sign_in_forget( array( $email ) );

		t143_fresh_network();
		$s->on_finish( static function (): void { t143_fresh_network(); } );
		$name  = '<b>Noor</b> Hassan ' . str_repeat( 'x', RegistrationForm::NAME_MAX - 12 );
		$form  = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$made  = two_factor_http( 'POST', $account, array( CompleteProfile::FIRST => $name, CompleteProfile::LAST => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $form['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $form['cookies'] );
		// specs/068 FR-001: the card holds the registration and sends a code; the account is made when it is confirmed.
		$s->on_finish( static function () use ( $email ) { PendingRegistration::forget( $email ); EmailCode::forgetAddress( $email ); } );
		$made  = t143_confirm( $made, $email );
		$user  = get_user_by( 'email', $email );
		$kept  = $user ? (string) get_user_meta( (int) $user->ID, 'first_name', true ) : '';
		$check(
			0 === strpos( $kept, 'Noor Hassan x' ) && false === strpos( $kept, '<' ) && RegistrationForm::NAME_MAX === mb_strlen( $kept )
				&& $user && 'Hassan' === (string) get_user_meta( (int) $user->ID, 'last_name', true ) && $kept === (string) get_user_meta( (int) $user->ID, 'billing_first_name', true ) && 'Hassan' === (string) get_user_meta( (int) $user->ID, 'billing_last_name', true ),
			'the names typed on Create an account are kept when the code is confirmed, as plain text of up to ' . RegistrationForm::NAME_MAX . ' characters, in the account and the billing names (the owner\'s ruling of 19 December 2026; "' . $kept . '")'
		);
		// Complete your profile then asks only the phone.
		$check(
			'' !== two_factor_field( $made['body'], CompleteProfile::NONCE ) && false === strpos( $made['body'], 'name="' . CompleteProfile::FIRST . '"' ) && false === strpos( $made['body'], 'name="' . CompleteProfile::LAST . '"' ) && false !== strpos( $made['body'], 'name="' . CompleteProfile::PHONE . '"' ),
			'after Create an account with both names, Complete your profile asks only the phone'
		);
		if ( $user ) {
			$s->track_user( (int) $user->ID );
			$own = (int) get_user_meta( (int) $user->ID, WelcomeDiscount::USER_META, true );
			if ( $own > 0 ) {
				$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
			}
		}
		$check( false !== $user && '' !== two_factor_field( $form['body'], 'woocommerce-register-nonce' ), 'registering through the Create an account tab makes the account (' . $made['status'] . ')' );

		// The same email again: the "already registered" notice on the Create an account tab, the field marked.
		$again = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$twice = two_factor_http( 'POST', $account, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $again['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $again['cookies'] );
		$check(
			! t143_hidden( $twice['body'], 'register' ) && false !== strpos( t143_notice( $twice['body'] ), 'An account already uses this email address.' ) && 1 === preg_match( '/mizzey-field is-error[^"]*"[^>]*>\s*<label[^>]*for="reg_email"/', $twice['body'] ),
			'registering an email that has an account shows the drawn "already registered" notice and marks the email field, on the Create an account tab'
		);

		// "Already registered" comes only from WooCommerce's own answer, after its nonce and the signup check (AUTH-15).
		$bare_post = two_factor_http( 'POST', $account, array( 'register' => '1', 'email' => $email ) );
		$check( false === strpos( $bare_post['body'], 'An account already uses this email address.' ), 'a registration posted with no nonce and no signup token does not say the email has an account (' . $bare_post['status'] . ')' );
		$again    = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$no_terms = two_factor_http( 'POST', $account, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), 'woocommerce-register-nonce' => two_factor_field( $again['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $again['cookies'] );
		$check(
			'Tick the box to agree before you create your account.' === t143_under( $no_terms['body'], 'reg_mizzey_terms' ) && false === strpos( $no_terms['body'], 'An account already uses this email address.' ),
			'an email that has an account, posted without the terms box, keeps the terms message under the box and does not say the email has an account'
		);
		$again    = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$no_token = two_factor_http( 'POST', $account, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $again['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register' ), $again['cookies'] );
		$check(
			false !== strpos( t143_notice( $no_token['body'] ), 'We could not create your account. Please reload the page and try again.' ) && false === strpos( $no_token['body'], 'An account already uses this email address.' ),
			'an email that has an account, posted without the signup check, keeps the signup check\'s message and does not say the email has an account'
		);
		$as_list = two_factor_http( 'POST', $account, array( 'register' => '1', 'email[]' => 'x' ) );
		$check( 200 === $as_list['status'] && false !== strpos( $as_list['body'], 'class="mizzey-auth"' ), 'a registration posting the email as a list does not break the page (' . $as_list['status'] . ')' );

		// The sign-in link (US3 AC2): the drawn entry under Sign in, its request panel, and 017's request behind it.
		$check(
			1 === preg_match( '/<a[^>]*class="mizzey-auth__link-entry"[^>]*href="[^"]*mode=link[^"]*"[^>]*>\s*Email me a sign-in link instead/', $login ),
			'the Sign in tab offers "Email me a sign-in link instead" under its button, as a link that works with no script'
		);
		$ask  = two_factor_http( 'GET', add_query_arg( 'mode', 'link', $account ) );
		$link = t143_panel( $ask['body'], 'link' );
		update_option( 'woocommerce_enable_myaccount_registration', 'no' );
		$closed = two_factor_http( 'GET', $account );
		update_option( 'woocommerce_enable_myaccount_registration', 'yes' );
		$check(
			array() === t143_dangling_labels( $ask['body'] ) && array() === t143_dangling_labels( $closed['body'] ) && false === strpos( $closed['body'], 'mizzey-tabs__tab' ),
			'a panel names its tab only when the tab is on the page: the sign-in link view and the card with registration off point at no missing id (' . implode( ', ', array_merge( t143_dangling_labels( $ask['body'] ), t143_dangling_labels( $closed['body'] ) ) ) . ')'
		);
		$check(
			t143_hidden( $ask['body'], 'sign-in' ) && ! t143_hidden( $ask['body'], 'link' ) && false !== strpos( $link, 'Sign in with an email link' ) && false !== strpos( $link, 'name="mizzey_link_email"' ) && false !== strpos( $link, 'Email me a link' ) && 1 === preg_match( '/<a[^>]*class="mizzey-auth__back"[^>]*href="[^"]*tab=sign-in[^"]*"[^>]*>.*?Sign in with a password instead/s', $ask['body'] ),
			'the sign-in link panel opens in place of the Sign in form, with its email field, its button and the way back to the password'
		);
		$nonce = two_factor_field( $ask['body'], 'mizzey-link-nonce' );
		$wrong = two_factor_http( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => 'not-an-email', 'mizzey-link-nonce' => $nonce ), $ask['cookies'] );
		$check(
			! t143_hidden( $wrong['body'], 'link' ) && false === strpos( $wrong['body'], 'Please correct the following:' ) && '' === t143_notice( $wrong['body'] ) && 1 === preg_match( '/mizzey-field is-error[^"]*"[^>]*>\s*<label[^>]*for="mizzey_link_email"/', $wrong['body'] ) && 1 === preg_match( '/<input(?=[^>]*id="mizzey_link_email")(?=[^>]*aria-invalid="true")[^>]*>/', $wrong['body'] ),
			'an address that is not an email gets no notice (no error summary), only its field marked (aria-invalid), and no link is asked for'
		);
		$user_id = (int) ( $user ? $user->ID : 0 );
		$stored  = static function () use ( $user_id ): string {
			wp_cache_delete( $user_id, 'user_meta' );
			return (string) get_user_meta( $user_id, SignInLink::META, true );
		};
		delete_user_meta( $user_id, SignInLink::META );
		$stale = two_factor_http( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => $email, 'mizzey-link-nonce' => 'stale' ), $ask['cookies'] );
		$check(
			200 === $stale['status'] && false !== strpos( t143_notice( $stale['body'] ), 'This page has been open a long time. Reload it and try again.' ) && false === strpos( t143_notice( $stale['body'] ), 'Please correct the following:' ) && 1 !== preg_match( '/mizzey-field is-error/', $stale['body'] ) && '' === $stored(),
			'a request whose form has expired asks to reload and try again, does not call the address invalid, and sends nothing (' . $stale['status'] . ')'
		);
		$bad = sign_in_in_place( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => 'not-an-email', 'mizzey-link-nonce' => $nonce ), $ask['cookies'] );
		$check( 'card' === ( $bad['json']['kind'] ?? '' ) && ! t143_hidden( (string) $bad['json']['html'], 'link' ) && 1 === preg_match( '/mizzey-field is-error[^"]*"[^>]*>\s*<label[^>]*for="mizzey_link_email"/', (string) $bad['json']['html'] ) && '#mizzey_link_email' === ( $bad['json']['focus'] ?? '' ), 'in place, Email me a link with an address that is not an email answers the link panel with the field marked and focused (' . ( $bad['json']['focus'] ?? '' ) . ')' );
		$old = sign_in_in_place( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => $email, 'mizzey-link-nonce' => 'stale' ), $ask['cookies'] );
		$check( false !== strpos( (string) ( $old['json']['notice'] ?? '' ), 'This page has been open a long time. Reload it and try again.' ) && '' === $stored(), 'in place, a link request with an expired nonce answers the same notice and sends nothing' );
		$sent = two_factor_http( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => $email, 'mizzey-link-nonce' => $nonce ), $ask['cookies'] );
		$check(
			in_array( $sent['status'], array( 302, 303 ), true ) && false !== strpos( $sent['location'], 'mode=link' ) && false === strpos( $sent['location'], $email ) && false === strpos( $sent['location'], rawurlencode( $email ) ),
			'a valid email is answered with a redirect to the sent page, and the address is not in its URL (' . $sent['status'] . ' ' . $sent['location'] . ')'
		);
		$shown = '' !== $sent['location'] ? two_factor_http( 'GET', $sent['location'], array(), $sent['cookies'] ) : $sent;
		$check(
			1 === preg_match( '/<h1[^>]*>Check your email<\/h1>/', $shown['body'] ) && false !== strpos( t143_panel( $shown['body'], 'link' ), esc_html( $email ) ) && '' !== $stored(),
			'the sent page shows "Check your email" with that address, and 017 sends the link (link stored: ' . ( '' !== $stored() ? 'yes' : 'no' ) . ')'
		);
		$check(
			1 === preg_match( '/<h1(?=[^>]*tabindex="-1")(?=[^>]*data-mizzey-focus)[^>]*>Check your email<\/h1>/', $shown['body'] ) && 1 === preg_match( '/<p class="mizzey-auth__lead" role="status">/', $shown['body'] ),
			'the sent page heading takes the focus (data-mizzey-focus) and its lead is announced (role="status")'
		);
		delete_user_meta( $user_id, SignInLink::META );
		$again = '' !== $sent['location'] ? two_factor_http( 'GET', $sent['location'], array(), $shown['cookies'] ) : $sent;
		$check(
			1 === preg_match( '/<h1[^>]*>Check your email<\/h1>/', $again['body'] ) && false === strpos( $again['body'], esc_html( $email ) ) && '' === $stored(),
			'refreshing the sent page sends no second link and no longer shows the address'
		);
		$stranger = 'nobody-' . $tag . '@example.com';
		$none     = two_factor_http( 'POST', add_query_arg( 'mode', 'link', $account ), array( 'mizzey_link_email' => $stranger, 'mizzey-link-nonce' => $nonce ), $ask['cookies'] );
		$none     = '' !== $none['location'] ? two_factor_http( 'GET', $none['location'], array(), $none['cookies'] ) : $none;
		$check(
			'' !== t143_panel( $none['body'], 'link' ) && str_replace( esc_html( $stranger ), '', t143_panel( $none['body'], 'link' ) ) === str_replace( esc_html( $email ), '', t143_panel( $shown['body'], 'link' ) ),
			'an email with no account gets the same "Check your email" panel, so the page does not tell who has an account'
		);
		sign_in_forget( array( $email ) );
		// The link requests above count against the shared recovery limit; leave it as found for the next test.
		RecoveryLimiter::forget( (int) ( $user ? $user->ID : 0 ), '127.0.0.1' );

		// sy-sign-in-required: a signed-out visitor at a page of the account gets the drawn screen, and comes back to it.
		$orders   = wc_get_account_endpoint_url( 'orders' );
		$required = two_factor_http( 'GET', $orders );
		$sign_url = add_query_arg( 'redirect_to', rawurlencode( $orders ), add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) );
		$check(
			200 === $required['status'] && 1 === preg_match( '/<h1[^>]*tabindex="-1"[^>]*>Sign in to see this page<\/h1>/', $required['body'] ) && false !== strpos( $required['body'], 'This page is part of your account.' )
				&& 1 === preg_match( '/<a(?=[^>]*class="mizzey-button mizzey-button--primary)(?=[^>]*href="' . preg_quote( esc_url( $sign_url ), '/' ) . '")[^>]*>.*?Sign in</s', $required['body'] )
				&& 1 === preg_match( '/<a[^>]*class="mizzey-button mizzey-button--secondary[^"]*"[^>]*>.*?Continue shopping</s', $required['body'] ) && false === strpos( $required['body'], 'name="password"' ),
			'a signed-out visitor at Orders gets "Sign in to see this page" with Sign in (carrying the page) and Continue shopping, and no form (' . $required['status'] . ')'
		);
		$back_card = two_factor_http( 'GET', $sign_url );
		$back_form = t143_panel( $back_card['body'], 'sign-in' );
		$check(
			false !== strpos( $back_card['body'], 'You’ll return to the page you asked for.' ) && two_factor_field( $back_form, 'redirect' ) === $orders,
			'Sign in opens the card with the return line and the page asked for in the form'
		);
		$returned = two_factor_http( 'POST', $sign_url, array( 'username' => "{$tag}-m@example.invalid", 'password' => $password, 'redirect' => two_factor_field( $back_form, 'redirect' ), 'woocommerce-login-nonce' => two_factor_field( $back_form, 'woocommerce-login-nonce' ), '_wp_http_referer' => wp_parse_url( $sign_url, PHP_URL_PATH ), 'login' => 'Log in' ), $back_card['cookies'] );
		$check( sign_in_has_session( $returned ) && $orders === $returned['location'], 'signing in from there goes straight back to Orders (' . $returned['location'] . ')' );
		$foreign = two_factor_http( 'GET', add_query_arg( 'redirect_to', rawurlencode( 'https://elsewhere.example/' ), add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) ) );
		$check( false === strpos( $foreign['body'], 'You’ll return to the page you asked for.' ) && '' === two_factor_field( t143_panel( $foreign['body'], 'sign-in' ), 'redirect' ), 'a return address on another site is ignored: no return line and no redirect in the form' );

		// Every other way of signing in from that card honours the same return, and none takes one on another site.
		t143_fresh_network();
		$register_url = add_query_arg( 'tab', 'register', $sign_url );
		$reg_card     = two_factor_http( 'GET', $register_url );
		$reg_form     = t143_panel( $reg_card['body'], 'register' );
		$reg_email    = "{$tag}-back@example.invalid";
		$registered   = two_factor_http( 'POST', $register_url, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $reg_email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'redirect' => two_factor_field( $reg_form, 'redirect' ), 'woocommerce-register-nonce' => two_factor_field( $reg_form, 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $register_url, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $reg_card['cookies'] );
		$far_email    = "{$tag}-far@example.invalid";
		$far_card     = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$far          = two_factor_http( 'POST', $account, array( 'mizzey_first_name' => 'Nour', 'mizzey_last_name' => 'Hassan', 'email' => $far_email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'redirect' => 'https://elsewhere.example/', 'woocommerce-register-nonce' => two_factor_field( $far_card['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', 'mizzey_signup_token' => SignupCheck::issue( 'account', time() - 10 ), 'mizzey_signup_extra' => '' ), $far_card['cookies'] );
		// specs/068 FR-001 and FR-002: both registrations are held until their code is confirmed; the confirmed moment
		// then leads to the return address.
		$s->on_finish( static function () use ( $reg_email, $far_email ) {
			foreach ( array( $reg_email, $far_email ) as $held_email ) {
				PendingRegistration::forget( $held_email );
				EmailCode::forgetAddress( $held_email );
			}
		} );
		$far_step     = $far;
		$registered   = t143_confirm( $registered, $reg_email );
		$far          = t143_confirm( $far, $far_email );
		foreach ( array( $reg_email, $far_email ) as $made_email ) {
			$made_user = get_user_by( 'email', $made_email );
			if ( $made_user ) {
				$s->track_user( (int) $made_user->ID );
				$own = (int) get_user_meta( (int) $made_user->ID, WelcomeDiscount::USER_META, true );
				if ( $own > 0 ) {
					$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
				}
			}
		}
		sign_in_forget( array( $reg_email, $far_email ) );
		$check(
			$orders === two_factor_field( $reg_form, 'redirect' ) && sign_in_has_session( $registered ) && $orders === t143_onward( $registered['body'] ),
			'creating an account from that card leads back to Orders, from the confirmed moment (' . $registered['status'] . ' ' . t143_onward( $registered['body'] ) . ')'
		);
		$check(
			'' === two_factor_field( t143_panel( $foreign['body'], 'register' ), 'redirect' ) && false !== get_user_by( 'email', $far_email ) && false === strpos( $far_step['location'], 'elsewhere.example' ) && '' !== t143_onward( $far['body'] ) && false === strpos( t143_onward( $far['body'] ), 'elsewhere.example' ),
			'a registration carries no return from a card opened with another site\'s address, and one posted with it does not leave the site (' . $far_step['location'] . ', ' . t143_onward( $far['body'] ) . ')'
		);
		$entry_of = static function ( string $body ): string {
			return 1 === preg_match( '/<a[^>]*class="mizzey-auth__link-entry"[^>]*href="([^"]*)"/', $body, $m ) ? html_entity_decode( $m[1] ) : '';
		};
		$entry    = $entry_of( t143_panel( $back_card['body'], 'sign-in' ) );
		$far_link = $entry_of( t143_panel( $foreign['body'], 'sign-in' ) );
		parse_str( (string) wp_parse_url( $entry, PHP_URL_QUERY ), $entry_query );
		$check(
			$orders === ( $entry_query['redirect_to'] ?? '' ) && false === strpos( $far_link, 'redirect_to' ),
			'"Email me a sign-in link instead" keeps the return address, and drops one on another site'
		);
		update_option( GoogleSignIn::CLIENT_ID, 't143-client.apps.googleusercontent.com' );
		update_option( GoogleSignIn::CLIENT_SECRET, 't143-secret' );
		$google_to = static function ( string $url ) use ( $s ): string {
			$href = 1 === preg_match( '/<a class="button" href="([^"]*google\/start[^"]*)"/', two_factor_http( 'GET', $url )['body'], $m ) ? html_entity_decode( $m[1] ) : '';
			$went = '' !== $href ? two_factor_http( 'GET', $href ) : array( 'location' => '' );
			parse_str( (string) wp_parse_url( (string) $went['location'], PHP_URL_QUERY ), $query );
			$key  = 'mizzey_google_' . hash( 'sha256', (string) ( $query['state'] ?? '' ) );
			$kept = get_transient( $key );
			delete_transient( $key );
			return is_array( $kept ) ? (string) ( $kept['to'] ?? '' ) : '';
		};
		$google_back = $google_to( $sign_url );
		$google_far  = $google_to( add_query_arg( 'redirect_to', rawurlencode( 'https://elsewhere.example/' ), add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) ) );
		update_option( GoogleSignIn::CLIENT_ID, '' );
		update_option( GoogleSignIn::CLIENT_SECRET, '' );
		$check(
			$orders === $google_back && '' !== $google_far && false === strpos( $google_far, 'elsewhere.example' ),
			'Continue with Google from that card returns to Orders, and never to another site (' . $google_back . ', ' . $google_far . ')'
		);

		// not_permitted: signed in, another customer's order reveals nothing.
		$owner_id = wp_insert_user( array( 'user_login' => "{$tag}-o", 'user_email' => "{$tag}-o@example.invalid", 'user_pass' => $password, 'role' => 'customer' ) );
		if ( ! is_wp_error( $owner_id ) ) {
			$s->track_user( (int) $owner_id );
		}
		$theirs = wc_create_order( array( 'customer_id' => (int) $owner_id ) );
		$mine   = wc_create_order( array( 'customer_id' => (int) $member ) );
		$s->on_finish( static function () use ( $theirs, $mine ): void {
			foreach ( array( $theirs, $mine ) as $made ) {
				if ( $made instanceof \WC_Order ) {
					$made->delete( true );
				}
			}
		} );
		$denied = two_factor_http( 'GET', wc_get_endpoint_url( 'view-order', (string) $theirs->get_id(), wc_get_page_permalink( 'myaccount' ) ), array(), $returned['cookies'] );
		$own    = two_factor_http( 'GET', wc_get_endpoint_url( 'view-order', (string) $mine->get_id(), wc_get_page_permalink( 'myaccount' ) ), array(), $returned['cookies'] );
		$check(
			200 === $denied['status'] && 1 === preg_match( '/<h1[^>]*tabindex="-1"[^>]*>This page isn’t available to your account<\/h1>/', $denied['body'] ) && false !== strpos( $denied['body'], 'It may belong to another account. Check that you are signed in with the right one.' )
				&& 1 === preg_match( '/<a(?=[^>]*class="mizzey-button mizzey-button--primary)(?=[^>]*href="' . preg_quote( esc_url( wc_get_page_permalink( 'myaccount' ) ), '/' ) . '")[^>]*>.*?Go to my account</s', $denied['body'] )
				&& false !== strpos( $denied['body'], 'Continue shopping' ) && false === strpos( $denied['body'], 'Invalid order' ) && false !== strpos( $denied['body'], 'assets/css/account.css' ),
			'another customer\'s order shows "This page isn’t available to your account" with Go to my account and Continue shopping, and nothing of the order (' . $denied['status'] . ')'
		);
		$check( false === strpos( $own['body'], 'This page isn’t available to your account' ) && false === strpos( $own['body'], 'Invalid order' ), 'the customer\'s own order still opens as WooCommerce shows it' );

		// The sign-in link (017) that is used or expired lands on the drawn page, not on a notice.
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		SignInLink::request( "{$tag}-m@example.invalid" );
		remove_filter( 'pre_wp_mail', $trap, 10 );
		$token  = preg_match( '/mizzey_sign_in=([A-Za-z0-9]+)/', (string) ( $mails[0]['message'] ?? '' ), $found ) ? $found[1] : '';
		$opened = two_factor_http( 'GET', add_query_arg( array( SignInLink::PARAM => $token, SignInLink::USER => (int) $member ), wc_get_page_permalink( 'myaccount' ) ) );
		$asked  = two_factor_http( 'GET', wc_get_page_permalink( 'myaccount' ), array(), $opened['cookies'] );
		SignInLink::redeem( (int) $member, $token );
		$spent  = two_factor_http( 'POST', wc_get_page_permalink( 'myaccount' ), array( SignInLink::CONFIRM => '1', '_wpnonce' => two_factor_field( $asked['body'], '_wpnonce' ) ), $asked['cookies'] );
		$page   = '' !== $spent['location'] ? two_factor_http( 'GET', $spent['location'], array(), $spent['cookies'] ) : $spent;
		$check(
			'' !== $token && ! sign_in_has_session( $spent ) && 1 === preg_match( '/<h1[^>]*tabindex="-1"[^>]*>This sign-in link can’t be used<\/h1>/', $page['body'] )
				&& false !== strpos( $page['body'], 'It has expired or has already been used. Ask for a new one, or sign in with your password.' )
				&& 1 === preg_match( '/<a(?=[^>]*class="mizzey-button mizzey-button--primary)(?=[^>]*href="' . preg_quote( esc_url( add_query_arg( 'mode', 'link', add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) ) ), '/' ) . '")[^>]*>.*?Send a new link</s', $page['body'] )
				&& 1 === preg_match( '/<a(?=[^>]*class="mizzey-button mizzey-button--secondary)(?=[^>]*href="' . preg_quote( esc_url( add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) ), '/' ) . '")[^>]*>.*?Sign in with a password</s', $page['body'] )
				&& false === strpos( $page['body'], 'has expired or was already used' ) && false === strpos( $page['body'], 'name="password"' ),
			'confirming a sign-in link already used lands on "This sign-in link can’t be used" with Send a new link and Sign in with a password, and no notice or form (' . $spent['location'] . ')'
		);

		// The same pages in Arabic: the drawn words, translated.
		$ar_account = (string) apply_filters( 'wpml_permalink', wc_get_page_permalink( 'myaccount' ), 'ar' );
		$ar_spent   = two_factor_http( 'GET', add_query_arg( SignInLink::FAILED, '1', $ar_account ) );
		$check(
			1 === preg_match( '/<h1[^>]*>لا يمكن استخدام رابط تسجيل الدخول هذا<\/h1>/u', $ar_spent['body'] ) && false !== strpos( $ar_spent['body'], 'انتهت صلاحيته أو سبق استخدامه. اطلب رابطًا جديدًا، أو سجّل الدخول بكلمة المرور.' )
				&& false !== strpos( $ar_spent['body'], 'تسجيل الدخول بكلمة المرور' ) && false === strpos( $ar_spent['body'], 'can’t be used' ),
			'in Arabic, a sign-in link that can\'t be used reads its title, its lead and Sign in with a password in Arabic (' . $ar_account . ')'
		);
		$ar_orders   = (string) apply_filters( 'wpml_permalink', wc_get_account_endpoint_url( 'orders' ), 'ar' );
		$ar_required = two_factor_http( 'GET', $ar_orders );
		$check(
			1 === preg_match( '/<h1[^>]*>سجّل الدخول لعرض هذه الصفحة<\/h1>/u', $ar_required['body'] ) && false !== strpos( $ar_required['body'], 'هذه الصفحة جزء من حسابك.' )
				&& false !== strpos( $ar_required['body'], 'متابعة التسوق' ) && false === strpos( $ar_required['body'], 'Sign in to see this page' ),
			'in Arabic, a signed-out visitor at Orders reads "Sign in to see this page", its lead and Continue shopping in Arabic (' . $ar_orders . ' ' . $ar_required['status'] . ')'
		);

		// A sign-in link opened by a signed-out visitor (017): the confirmation is shown in the card, as a notice (which
		// account.css never hides) with the drawn primary button, and confirming it signs the visitor in.
		$mails = array();
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		SignInLink::request( "{$tag}-m@example.invalid" );
		remove_filter( 'pre_wp_mail', $trap, 10 );
		$fresh   = preg_match( '/mizzey_sign_in=([A-Za-z0-9]+)/', (string) ( $mails[0]['message'] ?? '' ), $found ) ? $found[1] : '';
		$opened  = two_factor_http( 'GET', add_query_arg( array( SignInLink::PARAM => $fresh, SignInLink::USER => (int) $member ), wc_get_page_permalink( 'myaccount' ) ) );
		$asked   = two_factor_http( 'GET', wc_get_page_permalink( 'myaccount' ), array(), $opened['cookies'] );
		$box     = preg_match( '/<div class="mizzey-auth__notices"[^>]*>(.*?)<\/div><!-- \/notices -->/s', $asked['body'], $found ) ? $found[1] : '';
		$confirm = preg_match( '/<div class="mizzey-auth__notice mizzey-auth__notice--info"[^>]*>.*?(<form[^>]*class="mizzey-sign-in-link"[^>]*>.*?<\/form>)/s', $box, $found ) ? $found[1] : '';
		$check(
			'' !== $fresh && false !== strpos( $confirm, 'name="' . SignInLink::CONFIRM . '"' ) && false !== strpos( $confirm, 'Sign in with the link from your email?' )
				&& 1 === preg_match( '/<button[^>]*type="submit"[^>]*class="mizzey-button mizzey-button--primary mizzey-button--block"/', $confirm ) && false === strpos( $confirm, ' hidden' ),
			'an opened sign-in link shows its confirmation in the card, inside a visible notice, with the drawn primary button'
		);
		$in = two_factor_http( 'POST', wc_get_page_permalink( 'myaccount' ), array( SignInLink::CONFIRM => '1', '_wpnonce' => two_factor_field( $confirm, '_wpnonce' ) ), $asked['cookies'] );
		$check( sign_in_has_session( $in ), 'confirming the opened sign-in link signs the visitor in (' . $in['status'] . ')' );
		sign_in_forget( array( "{$tag}-m@example.invalid" ) );
		RecoveryLimiter::forget( (int) $member, '127.0.0.1' );

		return $ok;
	}
);
