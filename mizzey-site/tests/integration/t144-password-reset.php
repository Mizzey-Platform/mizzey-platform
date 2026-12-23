<?php
/**
 * t144, the password reset screens in the Mizzey card (specs/068 slice 3b): the request (Reset your password), its
 * drawn correction for an address that is not an email, the confirmation with the address asked for (Check your email),
 * the new password form with one password field (Set a new password), its drawn correction when nothing is entered,
 * and the drawn pages for an expired link and for a link already used. The reset stays WooCommerce's single-use,
 * time-limited link (AUTH-04, AUTH-16): a link works once and an old one does not. Over HTTP. Every user it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\PasswordResetForm;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Security\RecoveryLimiter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** The HTML of the reset card's panel, or an empty string. */
function t144_panel( string $body ): string {
	return 1 === preg_match( '/<section[^>]*\bid="mizzey-auth-(?:lost|reset)"[^>]*>.*?<\/section>/s', $body, $m ) ? $m[0] : '';
}

/** The text of the card's notices, tags stripped and spaces collapsed. */
function t144_notice( string $body ): string {
	if ( 1 !== preg_match( '/<div class="mizzey-auth__notices"[^>]*>(.*?)<\/div><!-- \/notices -->/s', $body, $m ) ) {
		return '';
	}
	return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );
}

/** The message drawn under a field (its `-message` element), tags stripped, or ''. */
function t144_under( string $body, string $field ): string {
	if ( 1 !== preg_match( '/<span class="mizzey-field__message" id="' . preg_quote( $field, '/' ) . '-message">(.*?)<\/span><\/span>/s', $body, $m ) ) {
		return '';
	}
	return trim( html_entity_decode( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ), ENT_QUOTES ) );
}

/**
 * Clears the recovery counters of the account and of this machine, which reaches the site as 127.0.0.1 or as ::1
 * depending on how the host name resolves.
 */
function t144_forget( int $id ): void {
	foreach ( array( '127.0.0.1', '::1' ) as $address ) {
		RecoveryLimiter::forget( $id, $address );
		PasswordRules::forgetNetwork( $address );
	}
}

/** The page a reset link opens: WooCommerce moves the key into its cookie, then shows the form. */
function t144_open_link( \WP_User $user, string $key ): array {
	$link = add_query_arg( array( 'key' => $key, 'id' => $user->ID ), wc_get_account_endpoint_url( 'lost-password' ) );
	$hop  = two_factor_http( 'GET', $link );
	if ( '' === $hop['location'] ) {
		return $hop;
	}
	return two_factor_http( 'GET', $hop['location'], array(), $hop['cookies'] );
}

run(
	new Scenario( 't144-password-reset', 'AUTH-04, AUTH-16 (specs/068 slice 3b): the password reset screens' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag      = 't144' . wp_rand( 1000, 9999 );
		$email    = "{$tag}@example.invalid";
		$password = 'Pw1-' . wp_generate_password( 18, false );
		$id       = wp_insert_user( array( 'user_login' => $tag, 'user_email' => $email, 'user_pass' => $password, 'role' => 'customer' ) );
		if ( is_wp_error( $id ) ) {
			$check( false, 'the test customer could be made (' . $id->get_error_message() . ')' );
			return false;
		}
		$s->track_user( (int) $id );
		$user = get_user_by( 'id', (int) $id );
		$lost = wc_get_account_endpoint_url( 'lost-password' );

		// The request, default.
		$ask   = two_factor_http( 'GET', $lost );
		$panel = t144_panel( $ask['body'] );
		$check(
			200 === $ask['status'] && false !== strpos( $ask['body'], 'class="mizzey-auth"' ) && 1 === preg_match( '/<a[^>]*class="mizzey-auth__back"[^>]*>.*?Back to sign in/s', $ask['body'] )
				&& 1 === preg_match( '/<h1[^>]*>Reset your password<\/h1>/', $ask['body'] ) && false !== strpos( $ask['body'], 'Enter the email address of your account and we' )
				&& 1 === preg_match( '/<input[^>]*type="email"[^>]*name="user_login"|<input[^>]*name="user_login"[^>]*type="email"/', $panel )
				&& '' !== two_factor_field( $panel, 'woocommerce-lost-password-nonce' ) && false !== strpos( $panel, 'name="wc_reset_password"' ) && false !== strpos( $panel, 'Send reset link' ),
			'the lost password page is the card: Back to sign in, "Reset your password", the lead, an email field on WooCommerce\'s name and nonce, and Send reset link (' . $ask['status'] . ')'
		);
		// WooCommerce's lost-password script disabled Send reset link for good when account.js stopped a submit to draw
		// the errors: it is not loaded on the card, and the form keeps the class other code looks for.
		$check(
			false === strpos( $ask['body'], 'frontend/lost-password' ) && 1 === preg_match( '/<form[^>]*class="[^"]*\blost_reset_password\b/', $ask['body'] ),
			'the lost password page does not load WooCommerce\'s lost-password script (it left the button disabled after a drawn error); the form keeps lost_reset_password'
		);

		// The request, validation.
		$nonce = two_factor_field( $panel, 'woocommerce-lost-password-nonce' );
		// Earlier runs from this machine may have used up the address's requests: start from none.
		t144_forget( (int) $id );
		$wrong = two_factor_http( 'POST', $lost, array( 'user_login' => 'not-an-email', 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $nonce, '_wp_http_referer' => wp_parse_url( $lost, PHP_URL_PATH ) ), $ask['cookies'] );
		$text  = t144_notice( $wrong['body'] );
		$check(
			'' === $text && false === strpos( $wrong['body'], 'Please correct the following:' ) && false === strpos( $wrong['body'], 'Invalid username' )
				&& 'Enter a valid email address, for example name@example.com.' === t144_under( $wrong['body'], 'user_login' )
				&& 1 === preg_match( '/mizzey-field is-error[^"]*"[^>]*>\s*<label[^>]*for="user_login"/', $wrong['body'] ),
			'an address that is not an email gets no notice (no error summary): the message is under the field, which is marked ("' . t144_under( $wrong['body'], 'user_login' ) . '")'
		);

		// The request, sent: the confirmation names the address asked for.
		$sent = two_factor_http( 'POST', $lost, array( 'user_login' => $email, 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $nonce, '_wp_http_referer' => wp_parse_url( $lost, PHP_URL_PATH ) ), $ask['cookies'] );
		$conf = '' !== $sent['location'] ? two_factor_http( 'GET', $sent['location'], array(), $sent['cookies'] ) : $sent;
		$check(
			302 === $sent['status'] && false !== strpos( $sent['location'], 'reset-link-sent' ) && false === strpos( $sent['location'], rawurlencode( $email ) ) && false === strpos( $sent['location'], $email )
				&& false !== strpos( $conf['body'], 'mizzey-auth__envelope' ) && 1 === preg_match( '/<h1[^>]*>Check your email<\/h1>/', $conf['body'] )
				&& false !== strpos( $conf['body'], esc_html( $email ) ) && false !== strpos( $conf['body'], 'It can be used once, for a limited time.' ),
			'a known email is sent a link and the confirmation shows the envelope, "Check your email" and that address, which is not in the address bar (' . $sent['status'] . ')'
		);
		$check(
			1 === preg_match( '/<h1(?=[^>]*tabindex="-1")(?=[^>]*data-mizzey-focus)[^>]*>Check your email<\/h1>/', $conf['body'] ) && 1 === preg_match( '/<p class="mizzey-auth__lead" role="status">/', $conf['body'] ),
			'the confirmation heading takes the focus (data-mizzey-focus) and its lead is announced (role="status")'
		);
		$other = two_factor_http( 'GET', $sent['location'] ?: $lost );
		$check( false === strpos( $other['body'], esc_html( $email ) ), 'another browser opening the confirmation address does not see the email asked for' );
		t144_forget( (int) $id );

		// The request, an address with no account: the same answer as for a known one, so the form never tells.
		$ghost     = "{$tag}-nobody@example.invalid";
		$none      = two_factor_http( 'POST', $lost, array( 'user_login' => $ghost, 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $nonce, '_wp_http_referer' => wp_parse_url( $lost, PHP_URL_PATH ) ), $ask['cookies'] );
		$none_conf = '' !== $none['location'] ? two_factor_http( 'GET', $none['location'], array(), $none['cookies'] ) : $none;
		$check(
			$none['status'] === $sent['status'] && $none['location'] === $sent['location'] && 1 === preg_match( '/<h1[^>]*>Check your email<\/h1>/', $none_conf['body'] )
				&& false !== strpos( $none_conf['body'], 'If an account exists for' ) && false !== strpos( $none_conf['body'], esc_html( $ghost ) ) && false === strpos( $none_conf['body'], 'Invalid username' ),
			'an address with no account gets the same redirect and the same "Check your email" confirmation as a known one, with no "Invalid username" (' . $none['status'] . ')'
		);
		$again = two_factor_http( 'GET', $none['location'] ?: $lost, array(), $none['cookies'] );
		$check( false === strpos( $again['body'], esc_html( $ghost ) ) && 1 === preg_match( '/<h1[^>]*>Check your email<\/h1>/', $again['body'] ), 'the address asked for is shown once: opening the confirmation again in the same browser no longer names it' );
		t144_forget( (int) $id );

		// A username is refused like any other text that is not an email, whether or not an account has it.
		clean_user_cache( (int) $id );
		$stamp_before = (string) get_userdata( (int) $id )->user_activation_key;
		$by_name      = array();
		foreach ( array( $tag, "{$tag}zz" ) as $login ) {
			$r                 = two_factor_http( 'POST', $lost, array( 'user_login' => $login, 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $nonce, '_wp_http_referer' => wp_parse_url( $lost, PHP_URL_PATH ) ), $ask['cookies'] );
			$by_name[ $login ] = $r['status'] . '|' . $r['location'] . '|' . str_replace( $login, '{typed}', t144_notice( $r['body'] ) . '|' . t144_under( $r['body'], 'user_login' ) );
		}
		clean_user_cache( (int) $id );
		$check(
			$by_name[ $tag ] === $by_name[ "{$tag}zz" ] && '200||' . '|Enter a valid email address, for example name@example.com.' === $by_name[ $tag ]
				&& (string) get_userdata( (int) $id )->user_activation_key === $stamp_before,
			'a username is refused with the drawn correction under the field and no summary, the same whether an account has it or not, and no link is made (' . implode( ' / ', $by_name ) . ')'
		);
		t144_forget( (int) $id );

		// Case does not tell: a mixed-case known address and a mixed-case unknown one read the same, once the typed address is set aside.
		$leads = array();
		foreach ( array( ucfirst( $tag ) . '@Example.Invalid', ucfirst( $tag ) . '-Nobody@Example.Invalid' ) as $typed ) {
			$r       = two_factor_http( 'POST', $lost, array( 'user_login' => $typed, 'wc_reset_password' => 'true', 'woocommerce-lost-password-nonce' => $nonce, '_wp_http_referer' => wp_parse_url( $lost, PHP_URL_PATH ) ), $ask['cookies'] );
			$page    = '' !== $r['location'] ? two_factor_http( 'GET', $r['location'], array(), $r['cookies'] ) : $r;
			$leads[] = preg_match( '/<p class="mizzey-auth__lead"[^>]*>(.*?)<\/p>/s', $page['body'], $m ) ? trim( str_replace( esc_html( $typed ), '{typed}', $m[1] ) ) : 'no lead (' . $r['status'] . ')';
		}
		$check(
			$leads[0] === $leads[1] && false !== strpos( $leads[0], '{typed}' ) && false === stripos( $leads[0], $email ),
			'a mixed-case known address and a mixed-case unknown one get the same confirmation, naming only what was typed (' . implode( ' / ', $leads ) . ')'
		);
		t144_forget( (int) $id );

		// Only the real account is sent a mail: WooCommerce's own sending, run in this process with the mail trapped.
		$mails  = array();
		$trap   = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		$halt   = static function ( $location ) { throw new \RuntimeException( (string) $location ); };
		$asked  = array();
		$before = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		WC()->mailer();
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		add_filter( 'wp_redirect', $halt, 999 );
		foreach ( array( $email, $ghost ) as $who ) {
			$_POST = array( 'user_login' => $who, 'wc_reset_password' => 'true' );
			$count = count( $mails );
			try {
				$asked[ $who ] = array( 'sent' => \WC_Shortcode_My_Account::retrieve_password(), 'to' => '' );
			} catch ( \RuntimeException $e ) {
				$asked[ $who ] = array( 'sent' => false, 'to' => $e->getMessage() );
			}
			$asked[ $who ]['mails'] = array_slice( $mails, $count );
			wc_clear_notices();
		}
		remove_filter( 'pre_wp_mail', $trap, 10 );
		remove_filter( 'wp_redirect', $halt, 999 );
		$_POST = array();
		if ( null === $before ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $before;
		}
		$known_to = (array) ( $asked[ $email ]['mails'][0]['to'] ?? array() );
		$check(
			true === $asked[ $email ]['sent'] && 1 === count( $asked[ $email ]['mails'] ) && in_array( $email, $known_to, true )
				&& array() === $asked[ $ghost ]['mails'] && false !== strpos( $asked[ $ghost ]['to'], 'reset-link-sent=true' ),
			'WooCommerce still sends the real account its one mail; the address with no account gets none and is sent on to the same confirmation (' . count( $asked[ $email ]['mails'] ) . ' and ' . count( $asked[ $ghost ]['mails'] ) . ' mails)'
		);
		t144_forget( (int) $id );

		// Set a new password, valid link: one password field.
		$key   = get_password_reset_key( $user );
		$form  = t144_open_link( $user, (string) $key );
		$panel = t144_panel( $form['body'] );
		$check(
			1 === preg_match( '/<h1[^>]*>Set a new password<\/h1>/', $form['body'] ) && false !== strpos( $form['body'], 'For the account' ) && false !== strpos( $form['body'], esc_html( $email ) )
				&& 1 === substr_count( $panel, 'type="password"' ) && false !== strpos( $panel, 'name="password_1"' ) && false === strpos( $panel, 'name="password_2"' )
				&& false !== strpos( $panel, 'data-mizzey-auth-show' ) && false !== strpos( $panel, 'At least 10 characters. A few words together work well.' ) && false !== strpos( $panel, 'Save new password' )
				&& two_factor_field( $panel, 'reset_key' ) === (string) $key && '' !== two_factor_field( $panel, 'woocommerce-reset-password-nonce' ),
			'a valid link opens "Set a new password" for that account with one password field, its Show button, the helper and Save new password, on WooCommerce\'s key and nonce'
		);
		$check(
			false === strpos( $form['body'], 'frontend/lost-password' ) && 1 === preg_match( '/<form[^>]*class="[^"]*\blost_reset_password\b/', $form['body'] ),
			'Set a new password does not load WooCommerce\'s lost-password script either; the form keeps lost_reset_password'
		);

		// Set a new password, nothing entered.
		$fields = array(
			'password_1'                       => '',
			PasswordResetForm::ONE             => '1',
			'reset_key'                        => two_factor_field( $panel, 'reset_key' ),
			'reset_login'                      => two_factor_field( $panel, 'reset_login' ),
			'wc_reset_password'                => 'true',
			'woocommerce-reset-password-nonce' => two_factor_field( $panel, 'woocommerce-reset-password-nonce' ),
			'_wp_http_referer'                 => wp_parse_url( $lost, PHP_URL_PATH ),
		);
		$empty = two_factor_http( 'POST', add_query_arg( 'show-reset-form', 'true', $lost ), $fields, $form['cookies'] );
		$text  = t144_notice( $empty['body'] );
		$check(
			'' === $text && false === strpos( $empty['body'], 'Please correct the following:' ) && 'Choose a password.' === t144_under( $empty['body'], 'password_1' ) && false === strpos( $empty['body'], 'Passwords do not match' )
				&& 1 === preg_match( '/class="mizzey-field[^"]*\bis-error[^"]*"[^>]*>\s*<label[^>]*for="password_1"/', $empty['body'] ) && 1 === preg_match( '/<h1[^>]*>Set a new password<\/h1>/', $empty['body'] ),
			'saving with no password gets no notice (no error summary): "Choose a password." is under the field, which is marked, and the form stays ("' . t144_under( $empty['body'], 'password_1' ) . '")'
		);

		// A weak password (the owner's ruling of 7 December 2026, item 4) is refused by the server with the rules' message.
		$weak = two_factor_http( 'POST', add_query_arg( 'show-reset-form', 'true', $lost ), array( 'password_1' => '12345678' ) + $fields, $form['cookies'] );
		clean_user_cache( (int) $id );
		$still = get_user_by( 'id', (int) $id );
		$check(
			200 === $weak['status'] && '' === t144_notice( $weak['body'] ) && PasswordRules::message( 'length' ) === t144_under( $weak['body'], 'password_1' ) && $still && ! wp_check_password( '12345678', $still->user_pass, (int) $id ),
			'a weak new password ("12345678") is refused with the rules\' message under the field, and the password is not changed (' . $weak['status'] . ' "' . t144_under( $weak['body'], 'password_1' ) . '")'
		);

		// The reset works once, with the one field.
		$new   = 'Pw1-' . wp_generate_password( 18, false );
		$saved = two_factor_http( 'POST', add_query_arg( 'show-reset-form', 'true', $lost ), array( 'password_1' => $new ) + $fields, $form['cookies'] );
		clean_user_cache( (int) $id );
		$fresh = get_user_by( 'id', (int) $id );
		$check(
			302 === $saved['status'] && $fresh && wp_check_password( $new, $fresh->user_pass, (int) $id ),
			'Save new password with the one field changes the password (' . $saved['status'] . ')'
		);

		// WooCommerce 11.1.0 signs the shopper in after a reset; PasswordResetForm::noSession() keeps them signed out. They
		// land on the account page with password-reset=true, where the board's success card stands in place of its notice.
		$landing = '' !== $saved['location'] ? two_factor_http( 'GET', $saved['location'], array(), $saved['cookies'] ) : $saved;
		$check(
			false !== strpos( $saved['location'], 'password-reset=true' ) && ! sign_in_has_session( $saved ) && ! sign_in_has_session( $landing )
				&& 1 === preg_match( '/<h1[^>]*tabindex="-1"[^>]*>Your password has been changed<\/h1>/', $landing['body'] ) && false !== strpos( $landing['body'], 'Sign in with your new password.' )
				&& 1 === preg_match( '/<a(?=[^>]*class="mizzey-button mizzey-button--primary)(?=[^>]*href="' . preg_quote( esc_url( add_query_arg( 'tab', 'sign-in', wc_get_page_permalink( 'myaccount' ) ) ), '/' ) . '")[^>]*>.*?Sign in</s', $landing['body'] )
				&& false === strpos( $landing['body'], 'reset successfully' ) && false === strpos( $landing['body'], 'name="password"' ) && false === strpos( $landing['body'], 'mizzey-auth__back' ),
			'after the reset the shopper is not signed in and lands on "Your password has been changed", "Sign in with your new password." and a Sign in button, with no WooCommerce notice and no form (' . $saved['location'] . ')'
		);

		// The same link again: already used.
		$used = t144_open_link( $user, (string) $key );
		$check(
			1 === preg_match( '/<h1[^>]*>This link has already been used<\/h1>/', $used['body'] ) && false !== strpos( $used['body'], 'Each reset link works once.' )
				&& 1 === preg_match( '/<a[^>]*href="' . preg_quote( esc_url( $lost ), '/' ) . '"[^>]*>.*?Send a new link/s', $used['body'] ) && false !== strpos( $used['body'], '>Sign in<' )
				&& false === strpos( $used['body'], 'name="password_1"' ) && false === strpos( t144_notice( $used['body'] ), 'This key is invalid' ),
			'opening a link that was used shows "This link has already been used" with Send a new link and Sign in, and no form'
		);

		// A tampered key reads as one that no longer works.
		$bad = t144_open_link( $user, 'not-the-key' );
		$check( 1 === preg_match( '/<h1[^>]*>This link has already been used<\/h1>/', $bad['body'] ) && false === strpos( $bad['body'], 'name="password_1"' ), 'a wrong key shows the same page and no form' );

		// An expired link.
		$key2  = get_password_reset_key( $user );
		$stamp = (string) get_userdata( (int) $id )->user_activation_key;
		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => ( time() - 2 * DAY_IN_SECONDS ) . substr( $stamp, (int) strpos( $stamp, ':' ) ) ), array( 'ID' => (int) $id ) );
		clean_user_cache( (int) $id );
		$old = t144_open_link( $user, (string) $key2 );
		$check(
			1 === preg_match( '/<h1[^>]*>This link has expired<\/h1>/', $old['body'] ) && false !== strpos( $old['body'], 'Reset links work for a limited time.' )
				&& false !== strpos( $old['body'], 'Send a new link' ) && false === strpos( $old['body'], 'name="password_1"' ),
			'opening a link after its time shows "This link has expired" with Send a new link and Sign in, and no form'
		);

		// Arabic: the words are translated.
		$arabic_lost = (string) apply_filters( 'wpml_permalink', $lost, 'ar' );
		$ar = two_factor_http( 'GET', $arabic_lost );
		$check( 200 === $ar['status'] && 1 === preg_match( '/<h1[^>]*>[^<]*\p{Arabic}[^<]*<\/h1>/u', $ar['body'] ) && false === strpos( $ar['body'], 'Reset your password' ), 'the Arabic lost password page has an Arabic title and no English one (' . $arabic_lost . ')' );
		$ar_done = two_factor_http( 'GET', add_query_arg( 'password-reset', 'true', (string) apply_filters( 'wpml_permalink', wc_get_page_permalink( 'myaccount' ), 'ar' ) ) );
		$check(
			1 === preg_match( '/<h1[^>]*>تم تغيير كلمة المرور<\/h1>/u', $ar_done['body'] ) && false !== strpos( $ar_done['body'], 'سجّل الدخول بكلمة المرور الجديدة.' ) && false === strpos( $ar_done['body'], 'Your password has been changed' ),
			'in Arabic, the page after a reset reads "Your password has been changed" and "Sign in with your new password." in Arabic (' . $ar_done['status'] . ')'
		);

		t144_forget( (int) $id );

		// Review item 5 (run E, 8 December 2026): the same rule and message wherever WooCommerce sets a password.
		$weakness = static fn ( $errors ): bool => $errors instanceof \WP_Error && in_array( PasswordRules::CODE, $errors->get_error_codes(), true ) && in_array( $errors->get_error_message( PasswordRules::CODE ), PasswordRules::messages(), true );
		$was_post = $_POST;
		// Edit account: WooCommerce's account details form, with its slashed new password.
		$verdicts = array();
		foreach ( array( 'weak' => '12345678', 'strong' => 'Pw1-' . wp_generate_password( 18, false ) ) as $kind => $candidate ) {
			$_POST    = array( 'password_1' => wp_slash( $candidate ), 'password_2' => wp_slash( $candidate ) );
			$errors   = new \WP_Error();
			$editor   = get_user_by( 'id', (int) $id );
			do_action_ref_array( 'woocommerce_save_account_details_errors', array( &$errors, &$editor ) );
			$verdicts[ $kind ] = $weakness( $errors );
		}
		$check( true === $verdicts['weak'] && false === $verdicts['strong'], 'Review item 5: the edit-account new password is judged by the same rule and message (weak refused, strong kept)' );
		// The order confirmation's account (AUTH-11): its form posts create-account and the password.
		$made = array();
		foreach ( array( 'weak' => '12345678', 'strong' => 'Pw1-' . wp_generate_password( 18, false ) ) as $kind => $candidate ) {
			$_POST          = array( 'create-account' => '1', 'email' => "{$tag}-confirm-{$kind}@example.invalid", 'password' => wp_slash( $candidate ) );
			$made[ $kind ]  = wc_create_new_customer( "{$tag}-confirm-{$kind}@example.invalid", '', $candidate );
			if ( ! is_wp_error( $made[ $kind ] ) ) {
				$s->track_user( (int) $made[ $kind ] );
			}
		}
		$check( $weakness( $made['weak'] ) && ! email_exists( "{$tag}-confirm-weak@example.invalid" ) && is_int( $made['strong'] ), 'Review item 5: the order confirmation account (AUTH-11) refuses a weak password with the same message, and makes one with a strong password' );
		// Checkout account creation (the block checkout, through the Store API): the request's customer_password.
		$_POST = array();
		$made  = array();
		foreach ( array( 'weak' => '12345678', 'strong' => 'Pw1-' . wp_generate_password( 18, false ) ) as $kind => $candidate ) {
			$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
			$request->set_param( 'customer_password', $candidate );
			PasswordRules::checkout( null, $request );
			$made[ $kind ] = wc_create_new_customer( "{$tag}-checkout-{$kind}@example.invalid", '', $candidate );
			if ( ! is_wp_error( $made[ $kind ] ) ) {
				$s->track_user( (int) $made[ $kind ] );
			}
		}
		PasswordRules::checkout( null, null );
		$check( $weakness( $made['weak'] ) && ! email_exists( "{$tag}-checkout-weak@example.invalid" ) && is_int( $made['strong'] ), 'Review item 5: checkout account creation refuses a weak customer_password with the same message, and makes one with a strong password' );
		$_POST = $was_post;
		// Item 7: a password with backslashes is judged as typed, never as WooCommerce's slashed copy, and one made only of
		// slashes like any other.
		$was_generate = get_option( 'woocommerce_registration_generate_password' );
		update_option( 'woocommerce_registration_generate_password', 'no' );
		$short_slashed = $weakness( PasswordRules::registration( new \WP_Error(), '', wp_slash( 'ab1' . str_repeat( '\\', 4 ) ) ) );
		$only_slashes  = $weakness( PasswordRules::registration( new \WP_Error(), '', wp_slash( str_repeat( '\\', 12 ) ) ) ) && $weakness( PasswordRules::registration( new \WP_Error(), '', str_repeat( '/', 12 ) ) );
		$fine_slashed  = $weakness( PasswordRules::registration( new \WP_Error(), '', wp_slash( 'Pw1-' . str_repeat( '\\', 2 ) . 'kq9z' ) ) );
		update_option( 'woocommerce_registration_generate_password', $was_generate );
		$check( $short_slashed && $only_slashes && ! $fine_slashed, 'Review item 7: a 7-character password with backslashes is too short though its slashed copy is 11, slashes alone are refused, and a strong one with backslashes is kept' );

		// The owner's ruling of 13 December 2026, item 6: at least 10 characters and a zxcvbn score of 3 or more, with the
		// account's own email, name and phone and the word "mizzey" counted against it, and no composition rule.
		update_option( 'woocommerce_registration_generate_password', 'no' );
		$under = static fn ( string $password, string $email = '' ): array => PasswordRules::registration( new \WP_Error(), '', $password, $email )->get_error_messages( PasswordRules::CODE );
		$cases = array(
			'nine characters'          => array( 'kq9-zx7-w', '', array( PasswordRules::message( 'length' ) ) ),
			'ten easy characters'      => array( 'password12', '', array( PasswordRules::message( 'weak' ) ) ),
			'a phrase of plain words'  => array( 'purple lamp river', '', array() ),
			'no digit is needed'       => array( 'correct horse battery', '', array() ),
			'the word mizzey'          => array( 'Mizzey2026!', '', array( PasswordRules::message( 'weak' ) ) ),
			'the email counts against' => array( 'nour.hassan1', "{$tag}-nour.hassan@example.invalid", array( PasswordRules::message( 'weak' ) ) ),
		);
		$wrong = array();
		foreach ( $cases as $name => $case ) {
			if ( $under( $case[0], $case[1] ) !== $case[2] ) {
				$wrong[] = $name;
			}
		}
		// The same password is fine for one account and refused for the account whose name it holds (edit account).
		$named = get_user_by( 'id', (int) $id );
		$was_names = array( get_user_meta( (int) $id, 'first_name', true ), get_user_meta( (int) $id, 'last_name', true ) );
		update_user_meta( (int) $id, 'first_name', 'Zoya' );
		update_user_meta( (int) $id, 'last_name', 'Belkadi' );
		clean_user_cache( (int) $id );
		$_POST  = array( 'password_1' => 'zoyabelkadi1', 'password_2' => 'zoyabelkadi1' );
		$errors = new \WP_Error();
		$named  = get_user_by( 'id', (int) $id );
		do_action_ref_array( 'woocommerce_save_account_details_errors', array( &$errors, &$named ) );
		$own_name = $weakness( $errors ) && array() === $under( 'zoyabelkadi1' );
		update_user_meta( (int) $id, 'first_name', $was_names[0] );
		update_user_meta( (int) $id, 'last_name', $was_names[1] );
		clean_user_cache( (int) $id );
		$_POST = $was_post;
		update_option( 'woocommerce_registration_generate_password', $was_generate );
		$check( array() === $wrong, 'ruling 6: under 10 characters gets "Use at least 10 characters.", a guessable password and one built on "mizzey" or the email are refused, and plain-word phrases with no digit pass (wrong: ' . implode( ', ', $wrong ) . ')' );
		$check( $own_name, 'ruling 6: "zoyabelkadi1" passes for a stranger but is refused on edit account for the account named Zoya Belkadi' );
		// A password saved before the rule keeps working: signing in judges nothing.
		$old = wp_insert_user( array( 'user_login' => "{$tag}-oldpw", 'user_email' => "{$tag}-oldpw@example.invalid", 'user_pass' => '12345678' ) );
		if ( is_int( $old ) ) {
			$s->track_user( $old );
		}
		$signed = is_int( $old ) ? wp_authenticate( "{$tag}-oldpw@example.invalid", '12345678' ) : null;
		$check( $signed instanceof \WP_User, 'ruling 6: an account whose password was saved before the rule ("12345678") still signs in' );

		// Review of 13 December 2026, R1: scoring cost. Only the first PasswordRules::JUDGED characters are scored, so the
		// slowest string found (30 s at 100 characters before) is judged in under a second.
		update_option( 'woocommerce_registration_generate_password', 'no' );
		// Timed in a child PHP with Xdebug off, as a live server runs (Xdebug's develop mode here makes it three times slower).
		$worst = substr( str_repeat( '4@8({[<3691!|1|70$5+7%2z', 5 ), 0, 100 );
		$code  = sprintf(
			'<?php define("ABSPATH", "/"); require %s; $s = microtime(true); MizzeySite\\Accounts\\PasswordRules::failed(%s, array(%s)); echo microtime(true) - $s;',
			var_export( ( new \ReflectionClass( PasswordRules::class ) )->getFileName(), true ),
			var_export( $worst, true ),
			var_export( "{$tag}-worst@example.invalid", true )
		);
		$file = wp_tempnam( 't144-worst.php' );
		file_put_contents( $file, $code );
		$took = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -d xdebug.mode=off ' . escapeshellarg( $file ) );
		wp_delete_file( $file );
		$check( 100 === strlen( $worst ) && is_numeric( trim( $took ) ) && (float) $took < 1.0, sprintf( 'R1: the worst 100-character password from the review is scored in under 1 s (%s s, the first %d characters judged)', trim( $took ), PasswordRules::JUDGED ) );
		// A post already refused (the signup check, the terms box) is never scored.
		$refused = new \WP_Error( 'mizzey_terms', 'refused' );
		$started = microtime( true );
		PasswordRules::registration( $refused, '', 'password12', "{$tag}-refused@example.invalid" );
		PasswordRules::reset( $refused, null );
		PasswordRules::created( $refused, '', "{$tag}-refused@example.invalid" );
		$check( array() === $refused->get_error_messages( PasswordRules::CODE ), 'R1: a registration, reset or new account already refused by another check is not scored (no password message added)' );
		// Registration posts are counted per network address before scoring: 20 in 10 minutes, the 21st is refused unscored.
		$was_address              = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR']   = '198.51.100.144';
		$address                  = \MizzeySite\Security\RecoveryLimiter::address();
		PasswordRules::forgetNetwork( $address );
		$limited = array();
		for ( $i = 1; $i <= PasswordRules::ADDRESS_POSTS + 1; $i++ ) {
			$limited[ $i ] = PasswordRules::registration( new \WP_Error(), '', 'purple lamp river', "{$tag}-limit@example.invalid" )->get_error_codes();
		}
		PasswordRules::forgetNetwork( $address );
		// Pass D item 4: the count is per network (IPv6 by /64, as TrackOrder), and an account made at the checkout or
		// the order confirmation (created()) shares it before scoring.
		$posts_from = static function ( string $ip, int $times, callable $post ): array {
			$_SERVER['REMOTE_ADDR'] = $ip;
			$codes = array();
			for ( $i = 1; $i <= $times; $i++ ) {
				$codes[ $i ] = $post()->get_error_codes();
			}
			return $codes;
		};
		$register = static fn () => PasswordRules::registration( new \WP_Error(), '', 'purple lamp river', "{$tag}-net@example.invalid" );
		PasswordRules::forgetNetwork( '2001:db8:144:1::1' );
		PasswordRules::forgetNetwork( '2001:db8:144:2::1' );
		$first64  = $posts_from( '2001:db8:144:1::1', PasswordRules::ADDRESS_POSTS, $register );
		$same64   = $posts_from( '2001:db8:144:1:ffff::9', 1, $register );
		$other64  = $posts_from( '2001:db8:144:2::1', 1, $register );
		PasswordRules::forgetNetwork( '2001:db8:144:1:abcd::7' );
		$forgotten = $posts_from( '2001:db8:144:1::1', 1, $register );
		PasswordRules::forgetNetwork( '2001:db8:144:1::1' );
		PasswordRules::forgetNetwork( '2001:db8:144:2::1' );
		$net_ok = array() === $first64[ PasswordRules::ADDRESS_POSTS ] && array( PasswordRules::LIMITED ) === $same64[1] && array() === $other64[1] && array() === $forgotten[1];
		$_POST['create-account'] = '1';
		$_POST['password']       = 'purple lamp river';
		$create  = static fn () => PasswordRules::created( new \WP_Error(), '', "{$tag}-made@example.invalid" );
		PasswordRules::forgetNetwork( '198.51.100.145' );
		$made    = $posts_from( '198.51.100.145', PasswordRules::ADDRESS_POSTS + 1, $create );
		$_POST['password'] = 'password12';
		$weak_limited      = $posts_from( '198.51.100.145', 1, $create );
		PasswordRules::forgetNetwork( '198.51.100.145' );
		unset( $_POST['create-account'], $_POST['password'] );
		$made_ok = array() === $made[ PasswordRules::ADDRESS_POSTS ] && array( PasswordRules::LIMITED ) === $made[ PasswordRules::ADDRESS_POSTS + 1 ] && array( PasswordRules::LIMITED ) === $weak_limited[1];
		if ( null === $was_address ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $was_address;
		}
		update_option( 'woocommerce_registration_generate_password', $was_generate );
		$check(
			'' !== $address && array() === $limited[ PasswordRules::ADDRESS_POSTS ] && array( PasswordRules::LIMITED ) === $limited[ PasswordRules::ADDRESS_POSTS + 1 ],
			'R1: 20 registration posts from one address in 10 minutes are scored and the 21st is refused before scoring (address ' . $address . ')'
		);
		$check( $net_ok, 'item 4: IPv6 registrations count per /64: after 20 from 2001:db8:144:1::1, one from 2001:db8:144:1:ffff::9 is refused, 2001:db8:144:2::1 is not, and forgetting any address of the /64 clears it (' . wp_json_encode( array( $same64[1], $other64[1], $forgotten[1] ) ) . ')' );
		$check( $made_ok, 'item 4: an account made at the checkout or the order confirmation counts against the same per-network limit before scoring: the 21st is refused, and a weak password past the limit gets only the limit (' . wp_json_encode( array( $made[ PasswordRules::ADDRESS_POSTS + 1 ], $weak_limited[1] ) ) . ')' );
		// R3: the meter and the server agree. One list is scored by WordPress's zxcvbn.min.js (the meter, in node) and by
		// the PHP port (the server), with the same words and the same 32 characters. The agreement rate is recorded; it fails
		// only when a password the server accepts would be blocked by the meter.
		$list   = array( 'password1234', 'mizzey123456', 'noor.hassan2026', 'Tr0ub4dor&3xx', 'correct horse battery staple', 'qwertyuiop12', '1111111111', 'Abcdefgh1234', 'blue-lamp-river-77', 'n00r.h4ssan!!', 'Summer2026!!', 'kitchen window rain', 'zxcvbnm,./12', 'MizzeyShop2026', 'p@ssw0rd2026', 'ilovemymom123', 'gr33n-T3a-cup-9', 'hassan-noor-1990', '4@8({[<3691!|1|70$5+7%2z', 'سلامعليكم12345', 'قهوة الصباح جميلة', 'letmein!letmein', 'aaaaaaaaaaaaaaaaaaaa', 'Cairo-Nile-1987', 'orange tiger lamp 4', str_repeat( 'x9!K', 15 ) );
		$inputs = array( 'noor.hassan+shop@example.com', 'Noor', 'Hassan', 'NoorHassan' );
		$words  = PasswordRules::words( $inputs );
		$dir    = trailingslashit( get_temp_dir() ) . 't144-meter-' . wp_rand( 1000, 9999 );
		wp_mkdir_p( $dir );
		file_put_contents( $dir . '/list.json', wp_json_encode( array( 'list' => $list, 'words' => $words, 'judged' => PasswordRules::JUDGED ) ) );
		file_put_contents( $dir . '/meter.js', "const z = require(process.argv[2]); const d = JSON.parse(require('fs').readFileSync(process.argv[3], 'utf8'));\nprocess.stdout.write(JSON.stringify(d.list.map((p) => z([...p].slice(0, d.judged).join(''), d.words).score)));\n" );
		$zx     = ABSPATH . WPINC . '/js/zxcvbn.min.js';
		$out    = (string) shell_exec( 'node ' . escapeshellarg( $dir . '/meter.js' ) . ' ' . escapeshellarg( $zx ) . ' ' . escapeshellarg( $dir . '/list.json' ) . ' 2>&1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		@unlink( $dir . '/meter.js' );
		@unlink( $dir . '/list.json' );
		@rmdir( $dir );
		$meter  = json_decode( trim( $out ), true );
		$agree  = 0;
		$blocked = array();
		if ( is_array( $meter ) && count( $meter ) === count( $list ) ) {
			foreach ( $list as $i => $password ) {
				$server_ok = array() === PasswordRules::failed( $password, $inputs );
				$meter_ok  = mb_strlen( $password ) >= PasswordRules::MIN && (int) $meter[ $i ] >= 3;
				$agree    += $server_ok === $meter_ok ? 1 : 0;
				if ( $server_ok && ! $meter_ok ) {
					$blocked[] = $password;
				}
			}
		}
		$check(
			is_array( $meter ) && count( $meter ) === count( $list ) && array() === $blocked,
			sprintf( 'R3: meter and server agree on %d of %d passwords; none the server accepts is blocked by the meter%s', $agree, count( $list ), array() === $blocked ? '' : ' (blocked: ' . implode( ', ', $blocked ) . ')' ) . ( is_array( $meter ) ? '' : ' (node: ' . substr( $out, 0, 200 ) . ')' )
		);

		return $ok;
	}
);
