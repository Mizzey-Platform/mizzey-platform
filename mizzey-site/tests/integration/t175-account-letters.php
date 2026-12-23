<?php
/**
 * t175, the account letters (specs/077-emails-invoice-as-drawn, slice 5; AUTH-04, AUTH-16, AUTH-12, ACCT-03, HOME-09,
 * NFR-12a, ACCT-13): the sign-in link, the password reset (WordPress's and WooCommerce's) and set-password emails, the
 * password changed and email address changed letters, the privacy letters and the Stay in touch email go out drawn in
 * the shared layout, HTML with a plain-text part, under the boards' subjects, sent by WordPress's and WooCommerce's own
 * events to their own recipients, in the account's language, and the site's language is back as it was after each send.
 * The reset link keeps WordPress's own key, which still opens the reset; the email changed letter never names the new
 * address. Mails are caught at wp_mail's own short circuit, and the one that goes on to PHPMailer (to prove its plain
 * part) loses its recipients there, so nothing leaves the machine. Every user, request and recovery count it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\SignInLink;
use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Signups\WelcomeEmail;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't175-account-letters', 'AUTH-04, AUTH-16, AUTH-12, ACCT-03, HOME-09, NFR-12a, ACCT-13: the account letters as drawn (specs/077 slice 5)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$requests = array();
		$people   = array();
		$s->on_finish( static function () use ( $trap, &$requests, &$people ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			foreach ( $requests as $id ) {
				wp_delete_post( $id, true );
			}
			// The sign-in link and the resets count against the shared recovery limit; leave it as found.
			foreach ( $people as $id ) {
				RecoveryLimiter::forget( $id, '127.0.0.1' );
				RecoveryLimiter::forget( $id, '' );
			}
		} );
		$tag     = 't175' . wp_rand( 1000, 9999 );
		$headers = static fn ( array $mail ): array => array_map( 'trim', is_array( $mail['headers'] ?? '' ) ? $mail['headers'] : explode( "\n", (string) ( $mail['headers'] ?? '' ) ) );
		// WordPress's letters go as text/html with the plain part added at PHPMailer; WooCommerce's own emails (Stay in
		// touch, its reset) write multipart/alternative themselves. Both are drawn.
		$drawn   = static fn ( array $mail ): bool => str_contains( (string) ( $mail['message'] ?? '' ), 'class="mz-card"' )
			&& (bool) preg_grep( '~^content-type:\s*(text/html|multipart/alternative)~i', $headers( $mail ) );
		$text    = static fn ( array $mail ): string => html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );
		$subject = static fn ( array $mail ): string => (string) ( $mail['subject'] ?? '' );
		$make    = static function ( string $name, string $locale = '' ) use ( $s, $tag, &$people ): \WP_User {
			$id = (int) wp_insert_user( array( 'user_login' => "{$tag}-{$name}", 'user_email' => "{$tag}-{$name}@example.invalid", 'user_pass' => 'Pw1-' . wp_generate_password( 18, false ), 'first_name' => 'Mariam', 'role' => 'customer' ) );
			$s->track_user( $id );
			$people[] = $id;
			if ( '' !== $locale ) {
				update_user_meta( $id, LanguagePreference::META, $locale );
			}
			return get_userdata( $id );
		};
		$locale = get_locale();
		$same   = static fn (): bool => get_locale() === $locale && ! is_locale_switched();

		// AUTH-12: the sign-in link, drawn, with its one-use token, and its limits unchanged.
		$keen  = $make( 'keen' );
		$mails = array();
		SignInLink::request( $keen->user_email );
		$link = preg_match( '~https?://[^\s"<]*' . SignInLink::PARAM . '=[^\s"<]+~', (string) ( $mails[0]['message'] ?? '' ), $found ) ? html_entity_decode( $found[0] ) : '';
		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $parts );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && SignInLink::redeem( $keen->ID, (string) ( $parts[ SignInLink::PARAM ] ?? '' ) ), 'AUTH-12 the sign-in link goes drawn, to the account, and its link signs in once' );

		// AUTH-04, AUTH-16: WordPress's own reset, drawn, under the board's subject, its key still opening the reset.
		$mails = array();
		retrieve_password( $keen->user_login );
		$reset = preg_match( '~https?://[^\s"<]*[?&;]key=[^\s"<]+~', (string) ( $mails[0]['message'] ?? '' ), $found ) ? html_entity_decode( $found[0] ) : '';
		parse_str( (string) wp_parse_url( $reset, PHP_URL_QUERY ), $parts );
		$opened = check_password_reset_key( (string) ( $parts['key'] ?? '' ), $keen->user_login );
		// A shopper's link is My Account's, never the staff door's (specs/070).
		$check( str_starts_with( $reset, wc_get_page_permalink( 'myaccount' ) ) && (string) $keen->ID === ( $parts['id'] ?? '' ), 'AUTH-04 the reset link opens My Account, for the account it is about' );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && 'Reset your password' === $subject( $mails[0] ) && $opened instanceof \WP_User && $opened->ID === $keen->ID, 'AUTH-04 the reset email goes drawn as "Reset your password", and its link carries WordPress\'s own working key' );

		// AUTH-04: WooCommerce's own reset (its forgotten-password form fires this action), drawn, under the board's
		// subject unless staff have written their own.
		WC()->mailer();
		$settings = (array) get_option( 'woocommerce_customer_reset_password_settings', array() );
		$staff    = trim( (string) ( $settings['subject'] ?? '' ) );
		$mails    = array();
		do_action( 'woocommerce_reset_password_notification', $keen->user_login, get_password_reset_key( $keen ) );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && str_contains( $text( $mails[0] ), 'Mariam' ) && ( '' === $staff ? 'Reset your password' === $subject( $mails[0] ) : str_contains( $subject( $mails[0] ), wp_strip_all_tags( $staff ) ) || str_contains( $staff, '{' ) ), 'AUTH-04 WooCommerce\'s reset goes drawn, under the board\'s subject when staff set none' );

		// AUTH-16: the set-password email for an account the store made, in the account's language, subject included,
		// and the site back in its own language afterwards.
		$arabic = $make( 'ar', 'ar' );
		$mails  = array();
		wp_new_user_notification( $arabic->ID, null, 'user' );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && str_contains( $text( $mails[0] ), 'كلمة المرور' ) && 'تعيين كلمة المرور' === $subject( $mails[0] ), 'AUTH-16 the set-password email goes drawn, body and subject in Arabic for an Arabic account' );
		$check( $same(), 'AUTH-16 the site\'s language is restored after the Arabic letter' );

		// ACCT-03: the password changed letter, through to PHPMailer, where its plain part is proved and its recipients
		// removed so it never leaves.
		$sent  = array();
		$catch = static function ( $mailer ) use ( &$sent ): void {
			$sent[] = array(
				'to'   => array_map( static fn ( $pair ) => (string) $pair[0], (array) $mailer->getToAddresses() ),
				'type' => (string) $mailer->ContentType,
				'body' => (string) $mailer->Body,
				'alt'  => (string) $mailer->AltBody,
			);
			$mailer->clearAllRecipients();
		};
		remove_filter( 'pre_wp_mail', $trap, 10 );
		add_action( 'phpmailer_init', $catch, 999 );
		wp_update_user( array( 'ID' => $keen->ID, 'user_pass' => 'Pw2-' . wp_generate_password( 18, false ) ) );
		remove_action( 'phpmailer_init', $catch, 999 );
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$alt = (string) ( $sent[0]['alt'] ?? '' );
		$check( 1 === count( $sent ) && array( $keen->user_email ) === $sent[0]['to'] && 'text/html' === $sent[0]['type'] && str_contains( $sent[0]['body'], 'class="mz-card"' ), 'ACCT-03 the password changed letter reaches PHPMailer drawn, to the account' );
		$check( '' !== $alt && ! str_contains( $alt, '<' ) && str_contains( $alt, 'Hello Mariam.' ), 'ACCT-03 the plain part really leaves with the send (PHPMailer AltBody)' );

		// ACCT-03: the email address changed letter, to the old address, greeting the old name, never the new address.
		$mails = array();
		$new   = "{$tag}-moved@example.invalid";
		wp_update_user( array( 'ID' => $keen->ID, 'user_email' => $new, 'first_name' => 'Someone Else' ) );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && ! str_contains( (string) $mails[0]['message'], $new ) && ! str_contains( (string) $mails[0]['message'], '###' ) && str_contains( $text( $mails[0] ), 'Hello Mariam.' ) && 'Your email address was changed' === $subject( $mails[0] ), 'ACCT-03 the email changed letter goes to the old address, drawn, greeting the old name, without the new address' );

		// NFR-12a, ACCT-13: the privacy letters, confirm, data ready (with the real expiry date) and request complete.
		$mails   = array();
		$request = wp_create_user_request( $arabic->user_email, 'export_personal_data' );
		$requests[] = (int) $request;
		wp_send_user_request( (int) $request );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && str_contains( $text( $mails[0] ), 'نسخة' ) && 'تأكيد الطلب' === $subject( $mails[0] ), 'NFR-12a the export confirmation goes drawn, body and subject in the owner\'s language' );
		$check( $same(), 'NFR-12a the site\'s language is restored after the Arabic confirmation' );
		$mails = array();
		update_post_meta( (int) $request, '_export_file_name', 'sample.zip' );
		wp_update_post( array( 'ID' => (int) $request, 'post_status' => 'request-confirmed' ) );
		$life = (int) apply_filters( 'wp_privacy_export_expiration', 3 * DAY_IN_SECONDS );
		wp_privacy_send_personal_data_export_email( (int) $request );
		switch_to_locale( 'ar' );
		$date = date_i18n( _x( 'j F Y', 'order email date format, PHP date letters', 'mizzey-site' ), time() + $life );
		restore_previous_locale();
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && $arabic->user_email === ( $mails[0]['to'] ?? '' ) && str_contains( $text( $mails[0] ), $date ) && 'بياناتك جاهزة' === $subject( $mails[0] ), 'ACCT-13 the data ready email goes drawn to the owner, with the expiry date WordPress sets (' . $date . ')' );
		$mails  = array();
		$erase  = wp_create_user_request( "{$tag}-gone@example.invalid", 'remove_personal_data', array(), 'confirmed' );
		$requests[] = (int) $erase;
		wp_update_post( array( 'ID' => (int) $erase, 'post_status' => 'request-completed' ) );
		_wp_privacy_send_erasure_fulfillment_notification( (int) $erase );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && 'Your request is complete' === $subject( $mails[0] ), 'NFR-12a the request complete email goes drawn' );
		$check( $same(), 'NFR-12a the site\'s language is as it was after every privacy letter' );

		// HOME-09: the Stay in touch email, drawn, with its unsubscribe headers kept.
		$mails = array();
		( new WelcomeEmail() )->trigger( array( 'email' => "{$tag}-list@example.invalid", 'consent' => 1 ) );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && false !== stripos( implode( "\n", $headers( $mails[0] ) ), 'List-Unsubscribe' ), 'HOME-09 the Stay in touch email goes drawn, its List-Unsubscribe kept' );

		return $ok;
	}
);
