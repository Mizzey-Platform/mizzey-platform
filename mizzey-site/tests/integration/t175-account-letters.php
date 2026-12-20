<?php
/**
 * t175, the account letters (specs/077-emails-invoice-as-drawn, slice 5; NOTF-01, AUTH-05, AUTH-08, AUTH-12, US4):
 * the sign-in link, the password reset and set-password emails, the password changed and email address changed letters,
 * the privacy letters and the Stay in touch email go out drawn in the shared layout, HTML with a plain-text part, sent by
 * WordPress's and WooCommerce's own events to their own recipients, in the account's language. The reset link keeps
 * WordPress's own key, which still opens the reset; the email changed letter never names the new address. Mails are
 * caught at wp_mail's own short circuit, so nothing leaves the machine. Every user and request it makes is removed when
 * it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\SignInLink;
use MizzeySite\Signups\WelcomeEmail;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't175-account-letters', 'NOTF-01, AUTH-05, AUTH-08, AUTH-12, US4: the account letters as drawn (specs/077 slice 5)' ),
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
		$s->on_finish( static function () use ( $trap, &$requests ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			foreach ( $requests as $id ) {
				wp_delete_post( $id, true );
			}
		} );
		$tag    = 't175' . wp_rand( 1000, 9999 );
		$drawn  = static fn ( array $mail ): bool => str_contains( (string) ( $mail['message'] ?? '' ), 'class="mz-card"' )
			&& (bool) preg_grep( '~^content-type:\s*text/html~i', array_map( 'trim', is_array( $mail['headers'] ?? '' ) ? $mail['headers'] : explode( "\n", (string) ( $mail['headers'] ?? '' ) ) ) );
		$text   = static fn ( array $mail ): string => html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );
		$make   = static function ( string $name, string $locale = '' ) use ( $s, $tag ): \WP_User {
			$id = (int) wp_insert_user( array( 'user_login' => "{$tag}-{$name}", 'user_email' => "{$tag}-{$name}@example.invalid", 'user_pass' => 'Pw1-' . wp_generate_password( 18, false ), 'first_name' => 'Mariam', 'role' => 'customer' ) );
			$s->track_user( $id );
			if ( '' !== $locale ) {
				update_user_meta( $id, \MizzeySite\Accounts\LanguagePreference::META, $locale );
			}
			return get_userdata( $id );
		};

		// AUTH-12: the sign-in link, drawn, with its one-use token, and its limits unchanged.
		$keen  = $make( 'keen' );
		$mails = array();
		SignInLink::request( $keen->user_email );
		$link = preg_match( '~https?://[^\s"<]*' . SignInLink::PARAM . '=[^\s"<]+~', (string) ( $mails[0]['message'] ?? '' ), $found ) ? html_entity_decode( $found[0] ) : '';
		parse_str( (string) wp_parse_url( $link, PHP_URL_QUERY ), $parts );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && SignInLink::redeem( $keen->ID, (string) ( $parts[ SignInLink::PARAM ] ?? '' ) ), 'AUTH-12 the sign-in link goes drawn, to the account, and its link signs in once' );

		// AUTH-05: WordPress's own reset, drawn, its key still opening the reset for that account only.
		$mails = array();
		retrieve_password( $keen->user_login );
		$reset = preg_match( '~https?://\S*action=rp[^\s"<]*~', (string) ( $mails[0]['message'] ?? '' ), $found ) ? html_entity_decode( $found[0] ) : '';
		parse_str( (string) wp_parse_url( $reset, PHP_URL_QUERY ), $parts );
		$opened = check_password_reset_key( (string) ( $parts['key'] ?? '' ), (string) ( $parts['login'] ?? '' ) );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && $opened instanceof \WP_User && $opened->ID === $keen->ID, 'AUTH-05 the reset email goes drawn, and its link carries WordPress\'s own working key' );

		// AUTH-08: the set-password email for an account the store made, in the account's language.
		$arabic = $make( 'ar', 'ar' );
		$mails  = array();
		wp_new_user_notification( $arabic->ID, null, 'user' );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && str_contains( $text( $mails[0] ), 'كلمة المرور' ), 'AUTH-08 the set-password email goes drawn, in Arabic for an Arabic account' );

		// NOTF-01: the password changed and email address changed letters, the second never naming the new address.
		$mails = array();
		wp_update_user( array( 'ID' => $keen->ID, 'user_pass' => 'Pw2-' . wp_generate_password( 18, false ) ) );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ), 'NOTF-01 the password changed letter goes drawn to the account' );
		$mails = array();
		$new   = "{$tag}-moved@example.invalid";
		wp_update_user( array( 'ID' => $keen->ID, 'user_email' => $new ) );
		$check( 1 === count( $mails ) && $keen->user_email === ( $mails[0]['to'] ?? '' ) && $drawn( $mails[0] ) && ! str_contains( (string) $mails[0]['message'], $new ) && ! str_contains( (string) $mails[0]['message'], '###' ), 'NOTF-01 the email changed letter goes to the old address, drawn, without the new address' );

		// US4: the privacy letters, confirm, data ready and request complete.
		$mails   = array();
		$request = wp_create_user_request( $arabic->user_email, 'export_personal_data' );
		$requests[] = (int) $request;
		wp_send_user_request( (int) $request );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && str_contains( $text( $mails[0] ), 'نسخة' ), 'US4 the export confirmation goes drawn, in the owner\'s language' );
		$mails = array();
		update_post_meta( (int) $request, '_export_file_name', 'sample.zip' );
		wp_update_post( array( 'ID' => (int) $request, 'post_status' => 'request-confirmed' ) );
		wp_privacy_send_personal_data_export_email( (int) $request );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && $arabic->user_email === ( $mails[0]['to'] ?? '' ), 'US4 the data ready email goes drawn to the owner' );
		$mails  = array();
		$erase  = wp_create_user_request( "{$tag}-gone@example.invalid", 'remove_personal_data', array(), 'confirmed' );
		$requests[] = (int) $erase;
		wp_update_post( array( 'ID' => (int) $erase, 'post_status' => 'request-completed' ) );
		_wp_privacy_send_erasure_fulfillment_notification( (int) $erase );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ), 'US4 the request complete email goes drawn' );

		// The Stay in touch email, drawn, with its unsubscribe headers kept.
		WC()->mailer();
		$mails = array();
		( new WelcomeEmail() )->trigger( array( 'email' => "{$tag}-list@example.invalid", 'consent' => 1 ) );
		$headers = implode( "\n", (array) ( $mails[0]['headers'] ?? '' ) );
		$check( 1 === count( $mails ) && $drawn( $mails[0] ) && false !== stripos( $headers, 'List-Unsubscribe' ), 'NOTF-01 the Stay in touch email goes drawn, its List-Unsubscribe kept' );

		return $ok;
	}
);
