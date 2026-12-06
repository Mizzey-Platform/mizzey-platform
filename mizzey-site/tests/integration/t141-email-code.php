<?php
/**
 * t141, the email code service (specs/068-email-code-sign-in, slice 1; D-37): a registration held until its address is
 * confirmed by a six-digit code, the email change confirmed from the new address, and the code's limits. No screen and
 * no email: the code is read from the documented action the code email (slice 2) listens to. Time moves through the
 * service's clock filter, never by sleeping. Every user, order, hold and counter it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeOutcome;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\EmailChange;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\MarketingConsent;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\VerificationOnRegistration;
use MizzeySite\Cart\CartMerge;
use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\SignupRoutes;
use MizzeySite\Wishlist\RecentlyViewed;
use MizzeySite\Wishlist\Wishlist;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** Track whatever account exists for an email, and its welcome coupon, for removal. */
function t141_track( Scenario $s, string $email ): int {
	clean_user_cache( 0 );
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		return 0;
	}
	$s->track_user( $user->ID );
	$own = (int) get_user_meta( $user->ID, WelcomeDiscount::USER_META, true );
	if ( $own > 0 ) {
		$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
	}
	return $user->ID;
}

/** A guest's processing order under an email, tracked for removal. */
function t141_guest_order( Scenario $s, \WC_Product $product, string $email ): int {
	$order = wc_create_order();
	$order->add_product( $product, 1 );
	$order->set_billing_email( $email );
	$order->calculate_totals();
	$order->set_status( 'processing' );
	$order->save();
	$s->track_order( $order->get_id() );
	return $order->get_id();
}

/** A six-digit code that is not the given one. */
function t141_other( string $code ): string {
	return str_pad( (string) ( ( (int) $code + 1 ) % 1000000 ), 6, '0', STR_PAD_LEFT );
}

run(
	new Scenario( 't141-email-code', 'AUTH-05, AUTH-08, ACCT-02: the email code service (FR-001 hold, FR-002, FR-003, FR-004, FR-007 record, FR-009)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$previous = get_current_user_id();
		$address  = $_SERVER['REMOTE_ADDR'] ?? null;
		$s->on_finish( static function () use ( $previous, $address ) {
			wp_set_current_user( $previous );
			if ( null === $address ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $address;
			}
		} );
		wp_set_current_user( 0 );

		// The clock: every check reads the service's time, moved forward by $offset.
		$offset = 0;
		$clock  = static function () use ( &$offset ) { return time() + $offset; };
		add_filter( 'mizzey_email_code_now', $clock );
		// The codes, as the code email would receive them.
		$issued = array();
		$listen = static function ( $email, $code, $purpose, $language ) use ( &$issued ) {
			$issued[] = array( 'email' => (string) $email, 'code' => (string) $code, 'purpose' => (string) $purpose, 'language' => (string) $language );
		};
		add_action( EmailCode::ACTION, $listen, 10, 4 );
		$links = array();
		$link  = static function ( $user_id ) use ( &$links ) { $links[] = (int) $user_id; };
		add_action( 'woocommerce_customer_verify_email_notification', $link, 1, 1 );
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		// The code email (slice 2, t142) is switched off here: this scenario proves the service sends no mail of its own.
		add_filter( 'woocommerce_email_enabled_mizzey_email_code', '__return_false' );
		// The account is created through the same permit a real request uses, not the trust given to a command.
		add_filter( 'mizzey_signup_trust_cli', '__return_false' );
		// The log this run writes to: a file of its own, proved live, so "no code in it" means something.
		$log     = wp_tempnam( 't141-log' );
		$old_log = ini_set( 'error_log', $log );
		error_log( 't141 log is live' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		$emails   = array();
		$networks = array();
		$s->on_finish( static function () use ( $clock, $listen, $link, $trap, &$emails, &$networks, $log, $old_log ) {
			remove_filter( 'mizzey_signup_trust_cli', '__return_false' );
			ini_set( 'error_log', false === $old_log ? '' : (string) $old_log );
			wp_delete_file( $log );
			unset( $_COOKIE[ Wishlist::COOKIE ], $_COOKIE[ RecentlyViewed::COOKIE ] );
			foreach ( $emails as $email ) {
				delete_option( WelcomeDiscount::ISSUED . '_' . hash( 'sha256', CustomerKey::email( $email ) ) );
			}
			remove_filter( 'mizzey_email_code_now', $clock );
			remove_action( EmailCode::ACTION, $listen, 10 );
			remove_action( 'woocommerce_customer_verify_email_notification', $link, 1 );
			remove_filter( 'pre_wp_mail', $trap, 10 );
			remove_filter( 'woocommerce_email_enabled_mizzey_email_code', '__return_false' );
			foreach ( $emails as $email ) {
				PendingRegistration::forget( $email );
				EmailCode::forgetAddress( $email );
			}
			foreach ( $networks as $network ) {
				EmailCode::forgetNetwork( $network );
			}
		} );
		$tag     = 't141' . wp_rand( 1000, 9999 );
		$mail    = static function ( string $name ) use ( $tag, &$emails ): string {
			$email    = "{$tag}-{$name}@example.invalid";
			$emails[] = $email;
			return $email;
		};
		$from    = static function ( string $network ) use ( &$networks ): void {
			$networks[]             = $network;
			$_SERVER['REMOTE_ADDR'] = $network;
			EmailCode::forgetNetwork( $network );
		};
		$last    = static function () use ( &$issued ): array { return $issued ? $issued[ count( $issued ) - 1 ] : array( 'email' => '', 'code' => '', 'purpose' => '', 'language' => '' ); };
		$product = $s->simple_product( 't141 serum', '300', null );

		// FR-001, FR-003: the hold creates no account, keeps no plain password, and issues one six-digit code. It answers
		// with the browser's token, which every later step must show.
		$from( '198.51.100.141' );
		$e1       = $mail( 'a' );
		$guest    = t141_guest_order( $s, $product, $e1 );
		$password = 'Pw-' . wp_generate_password( 18, false );
		$phone    = '0101' . wp_rand( 1000000, 9999999 );
		$back     = wc_get_checkout_url();
		$quiet    = count( $mails );
		$t1       = PendingRegistration::hold( array( 'email' => $e1, 'password' => 'Pw-first-' . wp_generate_password( 18, false ), 'first_name' => 'Mona', 'language' => 'ar' ) );
		$first    = $last();
		$code     = $first['code'];
		$check( is_string( $t1 ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $t1 ) && 1 === count( $issued ) && $e1 === $first['email'] && 'registration' === $first['purpose'] && 'ar' === $first['language'] && 1 === preg_match( '/^[0-9]{6}$/', $code ), 'FR-001, FR-003 a held registration issues one six-digit code for its address, its purpose and its language, and answers with a random token for the browser' );
		$check( is_string( $t1 ) && false === strpos( (string) wp_json_encode( PendingRegistration::held( $e1 ) ), $t1 ), 'FR-001 the hold keeps only a hash of the browser\'s token, never the token' );

		// FR-001: the same browser submitting again inside the 60 seconds updates what is held and keeps the code.
		$again_t = PendingRegistration::hold( array( 'email' => $e1, 'password' => $password, 'first_name' => 'Mona', 'phone' => $phone, 'consent' => true, 'language' => 'ar', 'return' => $back ), (string) $t1 );
		$held    = PendingRegistration::held( $e1 );
		$stored  = (string) wp_json_encode( $held );
		$check( $again_t === $t1 && 1 === count( $issued ) && is_array( $held ) && wp_check_password( $password, (string) $held['password'] ) && $phone === $held['phone'] && true === $held['consent'] && $back === $held['return'], 'FR-001 the same browser resubmitting inside the 60 seconds updates the held password, phone, consent and return address, and keeps the code (no new email)' );
		$check( ! sign_in_account_exists( $e1 ) && is_array( $held ) && false === strpos( $stored, $password ) && wp_check_password( $password, (string) $held['password'] ) && $held['password'] !== $password, 'FR-001 the hold creates no account and keeps the password only as its hash, never in plain' );
		$digest = (string) ( $held['code']['hash'] ?? '' );
		$check( 64 === strlen( $digest ) && $digest !== $code && false === strpos( $stored, $code ) && false === strpos( $digest, $code ) && false !== strpos( (string) file_get_contents( WP_PLUGIN_DIR . '/mizzey-site/src/Accounts/EmailCode.php' ), 'hash_equals(' ), 'FR-003 the code is stored only as a keyed hash that neither equals nor contains it, and is compared with hash_equals' );
		$check( count( $mails ) === $quiet, 'FR-003 holding a registration sends no mail of its own: the code goes only to the documented action' );
		$before = (int) wc_get_order( $guest )->get_customer_id();

		// FR-001: the hold is bound to its browser. Another browser, after the 60 seconds, cannot replace it while its
		// code lives, nor confirm, resend or cancel it; it is answered as a fresh hold would be, and learns nothing.
		$offset += 61;
		$count   = count( $issued );
		$evil    = PendingRegistration::hold( array( 'email' => $e1, 'password' => 'Pw-evil-' . wp_generate_password( 18, false ), 'phone' => '0109' . wp_rand( 1000000, 9999999 ) ) );
		$kept    = PendingRegistration::held( $e1 );
		$check( is_string( $evil ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $evil ) && $evil !== $t1 && count( $issued ) === $count && is_array( $kept ) && wp_check_password( $password, (string) $kept['password'] ) && $phone === $kept['phone'] && $digest === $kept['code']['hash'], 'FR-001 another browser\'s registration for the address cannot replace a live hold: its password and phone are not taken, no code is sent, and it is answered with a token like any hold' );
		$foreign  = PendingRegistration::confirm( $e1, (string) $evil, $code );
		$f_bad    = PendingRegistration::confirm( $e1, (string) $evil, 'abc' );
		$none     = PendingRegistration::confirm( $e1, '', $code );
		PendingRegistration::resend( $e1, (string) $evil );
		PendingRegistration::cancel( $e1, (string) $evil );
		$kept_too = PendingRegistration::held( $e1 );
		$check( CodeOutcome::INVALID === $foreign->status && CodeOutcome::INVALID === $f_bad->status && CodeOutcome::INVALID === $none->status && count( $issued ) === $count && is_array( $kept_too ) && 5 === $kept_too['code']['tries'] && $digest === $kept_too['code']['hash'] && ! sign_in_account_exists( $e1 ), 'FR-001 a wrong or missing token confirms, resends and cancels nothing, costs no try, and is answered as "no hold" (invalid)' );
		$unknown = PendingRegistration::confirm( $mail( 'nobody' ), (string) $evil, 'abc' );
		$check( CodeOutcome::INVALID === $unknown->status && $f_bad->status === $unknown->status, 'FR-001 malformed text on an address with no hold and on someone else\'s hold get the same answer, so the answer does not say a hold exists' );

		// FR-004: a wrong code says how many tries are left; text that is not a code costs no try.
		$wrong     = PendingRegistration::confirm( $e1, (string) $t1, t141_other( $code ) );
		$malformed = PendingRegistration::confirm( $e1, (string) $t1, 'abc' );
		$check( CodeOutcome::WRONG === $wrong->status && 4 === $wrong->triesLeft && CodeOutcome::MALFORMED === $malformed->status && 4 === PendingRegistration::held( $e1 )['code']['tries'] && ! sign_in_account_exists( $e1 ), 'FR-004 a wrong code is refused with four tries left; text with no code in it is refused without costing a try; still no account' );
		$check( '123456' === EmailCode::normalise( 'Your code is 123456, valid for 10 minutes' ) && '123456' === EmailCode::normalise( '123 456' ) && '' === EmailCode::normalise( '123456 or 654321' ) && '' === EmailCode::normalise( 'valid for 10 minutes' ) && '' === EmailCode::normalise( '1234567' ), 'FR-003 pasted text with exactly one six-digit code reads as that code; none, two, or a longer run of digits reads as no code' );

		// FR-002: the guest's saved list and cart go with the customer into the new session.
		unset( $_COOKIE[ Wishlist::COOKIE ], $_COOKIE[ RecentlyViewed::COOKIE ] );
		$saved_id = Wishlist::add( $product->get_id() );

		// FR-002, AUTH-05, AUTH-08: the right code, typed in Arabic-Indic digits with spaces, creates the verified customer.
		$arabic    = strtr( substr( $code, 0, 3 ) . ' ' . substr( $code, 3 ), array( '0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩' ) );
		$confirmed = PendingRegistration::confirm( $e1, (string) $t1, 'Your code: ' . $arabic );
		$id        = t141_track( $s, $e1 );
		$user      = $id ? get_userdata( $id ) : false;
		$check( CodeOutcome::CONFIRMED === $confirmed->status && $id > 0 && $confirmed->userId === $id && $user && $user->user_pass === $held['password'] && wp_check_password( $password, $user->user_pass, $id ), 'FR-002 the right code creates the customer with the held hash as its password, not hashed again' );
		$check( $id > 0 && VerificationOnRegistration::verified( $id ) && MarketingConsent::given( $id ) && $phone === get_user_meta( $id, PhoneSignIn::FIELD, true ) && 'ar' === get_user_meta( $id, LanguagePreference::META, true ) && 'Mona' === get_user_meta( $id, 'first_name', true ), 'AUTH-05, FR-002 the account is verified, and keeps the consent, mobile number, language and name held with it (017\'s hooks ran)' );
		$check( $id > 0 && $id === PhoneSignIn::holder( $phone ), 'AUTH-02, FR-002 the new account holds the claim on its mobile number, so it signs in with it' );
		$check( $id > 0 && null !== $saved_id && in_array( (int) $saved_id, Wishlist::ids(), true ) && (bool) get_user_meta( $id, CartMerge::FLAG, true ), 'FR-002 the guest\'s saved list moves into the account, and its cart is marked to merge, as at every sign-in' );
		wp_cache_flush();
		$after = (int) wc_get_order( $guest )->get_customer_id();
		$check( 0 === $before && $id > 0 && $id === $after, "AUTH-08 the guest's earlier order stays unlinked while the registration is held and is linked once the code confirms it ({$before} then {$after})" );
		$check( $id > 0 && get_current_user_id() === $id && $back === $confirmed->returnTo && null === PendingRegistration::held( $e1 ), 'FR-002 confirming signs the customer in, carries the return address, and removes the hold' );
		$spent = PendingRegistration::confirm( $e1, (string) $t1, $code );
		wp_set_current_user( 0 );
		$check( CodeOutcome::INVALID === $spent->status, 'FR-003 a spent code works no second time' );
		$check( array() === $links && false === has_action( 'woocommerce_created_customer', array( VerificationOnRegistration::class, 'send' ) ), 'FR-009 no verification link is sent when the account is created' );

		// FR-004: the 60 second wait, newest only, and cancelling.
		$from( '198.51.100.142' );
		$e2     = $mail( 'b' );
		$t2     = (string) PendingRegistration::hold( array( 'email' => $e2, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$c1     = $last()['code'];
		$count  = count( $issued );
		$soon   = PendingRegistration::resend( $e2, $t2 );
		$waited = count( $issued ) === $count;
		$offset += 61;
		$later  = PendingRegistration::resend( $e2, $t2 );
		$c2     = $last()['code'];
		$check( true === $soon && true === $later && $waited && count( $issued ) === $count + 1, 'FR-004 a new code waits 60 seconds after the last one, and the answer is the same either way' );
		$older = PendingRegistration::confirm( $e2, $t2, $c1 );
		$check( $c1 === $c2 || CodeOutcome::WRONG === $older->status, 'FR-003 only the newest code works: the replaced one is refused' );
		PendingRegistration::cancel( $e2, $t2 );
		$cancelled = PendingRegistration::confirm( $e2, $t2, $c2 );
		$check( CodeOutcome::INVALID === $cancelled->status && null === PendingRegistration::held( $e2 ) && ! sign_in_account_exists( $e2 ), 'FR-004 a cancelled hold ("Use a different email") ends its code' );

		// FR-004: "Use a different email" and back to the same address inside 60 seconds sends no new code; the hold is
		// kept without one, and a resend once the 60 seconds end sends it.
		$from( '198.51.100.152' );
		$eh    = $mail( 'hc' );
		$th    = (string) PendingRegistration::hold( array( 'email' => $eh, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		PendingRegistration::cancel( $eh, $th );
		$count = count( $issued );
		$th2   = (string) PendingRegistration::hold( array( 'email' => $eh, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$kept  = PendingRegistration::held( $eh );
		$quiet = count( $issued ) === $count;
		$offset += 61;
		PendingRegistration::resend( $eh, $th2 );
		$back  = PendingRegistration::confirm( $eh, $th2, $last()['code'] );
		t141_track( $s, $eh );
		wp_set_current_user( 0 );
		$check( $quiet && is_array( $kept ) && null === ( $kept['code'] ?? null ) && count( $issued ) === $count + 1 && CodeOutcome::CONFIRMED === $back->status, 'FR-004 a hold cancelled and made again inside 60 seconds gets no new code until the 60 seconds end; then a resend sends one, and it works' );

		// FR-003, FR-004: expiry, and a new code at once after expiry.
		$from( '198.51.100.143' );
		$e3    = $mail( 'c' );
		$short = static function () { return 20; };
		add_filter( 'mizzey_email_code_lifetime', $short );
		$t3      = (string) PendingRegistration::hold( array( 'email' => $e3, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$c3      = $last()['code'];
		$offset += 25;
		$expired = PendingRegistration::confirm( $e3, $t3, $c3 );
		$count   = count( $issued );
		PendingRegistration::resend( $e3, $t3 );
		$check( CodeOutcome::EXPIRED === $expired->status && count( $issued ) === $count + 1 && ! sign_in_account_exists( $e3 ), 'FR-003, FR-004 a code past its lifetime is refused as expired, and a new one is sent at once, inside the 60 seconds' );
		// FR-001: once its code has expired, the hold is stale, and another browser's registration replaces it.
		$offset += 25;
		$t3b      = (string) PendingRegistration::hold( array( 'email' => $e3, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$c3b      = $last()['code'];
		$stale    = PendingRegistration::confirm( $e3, $t3, $c3b );
		$replaced = PendingRegistration::confirm( $e3, $t3b, $c3b );
		remove_filter( 'mizzey_email_code_lifetime', $short );
		t141_track( $s, $e3 );
		wp_set_current_user( 0 );
		$check( count( $issued ) === $count + 2 && $t3b !== $t3 && CodeOutcome::INVALID === $stale->status && CodeOutcome::CONFIRMED === $replaced->status, 'FR-001 a hold whose code has expired is replaced by a new registration from another browser, whose token alone confirms it' );
		$check( 600 === EmailCode::lifetime(), 'FR-003 the working default lifetime is 10 minutes' );

		// FR-004: five wrong codes end the code and lock the address for 15 minutes, with no new code until then.
		$from( '198.51.100.144' );
		$e4       = $mail( 'd' );
		$t4       = (string) PendingRegistration::hold( array( 'email' => $e4, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$c4       = $last()['code'];
		$statuses = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$statuses[] = PendingRegistration::confirm( $e4, $t4, t141_other( $c4 ) );
		}
		$fifth  = $statuses[4];
		$right  = PendingRegistration::confirm( $e4, $t4, $c4 );
		$count  = count( $issued );
		$offset += 61;
		PendingRegistration::resend( $e4, $t4 );
		$again  = PendingRegistration::hold( array( 'email' => $e4, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$locked = count( $issued ) === $count;
		$check( CodeOutcome::WRONG === $statuses[3]->status && 1 === $statuses[3]->triesLeft && CodeOutcome::LOCKED === $fifth->status && $fifth->retryAfter > 840 && $fifth->retryAfter <= 900 && CodeOutcome::LOCKED === $right->status && ! sign_in_account_exists( $e4 ), 'FR-004 the fifth wrong code locks the address for 15 minutes, and the right code no longer works' );
		$check( $locked && is_string( $again ) && EmailCode::lockedFor( $e4 ) > 0, 'FR-004 while locked no new code is sent, by resend or a new registration, and the answer is the same' );
		$offset += 900;
		PendingRegistration::resend( $e4, $t4 );
		$unlocked = PendingRegistration::confirm( $e4, $t4, $last()['code'] );
		t141_track( $s, $e4 );
		$check( count( $issued ) === $count + 1 && 0 === EmailCode::lockedFor( $e4 ) && CodeOutcome::CONFIRMED === $unlocked->status, 'FR-004 after the 15 minutes a new code is sent, and it works' );
		wp_set_current_user( 0 );

		// FR-004: at most 5 codes an hour for an address, and a limited request answers like a sent one.
		$from( '198.51.100.145' );
		$e5      = $mail( 'e' );
		$count   = count( $issued );
		$t5      = PendingRegistration::hold( array( 'email' => $e5, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$answers = array( is_string( $t5 ) );
		for ( $i = 0; $i < 5; $i++ ) {
			$offset   += 61;
			$answers[] = PendingRegistration::resend( $e5, (string) $t5 );
		}
		$check( count( $issued ) === $count + 5 && array( true, true, true, true, true, true ) === $answers, 'FR-004 an address gets at most 5 codes an hour; the sixth request answers exactly as a sent one' );
		$offset += 3600;
		PendingRegistration::resend( $e5, (string) $t5 );
		$check( count( $issued ) === $count + 6, 'FR-004 the hourly count for an address starts again after the hour' );

		// FR-004: at most 10 code requests from one network address in 15 minutes.
		$from( '198.51.100.146' );
		$count   = count( $issued );
		$answers = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$answers[] = PendingRegistration::hold( array( 'email' => $mail( "n{$i}" ), 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		}
		$check( count( $issued ) === $count + 10 && 11 === count( array_filter( $answers, static fn ( $a ) => is_string( $a ) && 64 === strlen( $a ) ) ) && null === PendingRegistration::held( "{$tag}-n10@example.invalid" ), 'FR-004 a network address gets at most 10 code requests in 15 minutes; the eleventh answers as a sent one and holds nothing' );

		// FR-001: an address that already has an account is refused as WooCommerce refuses it, and no code is sent.
		$count = count( $issued );
		$from( '198.51.100.147' );
		$taken = PendingRegistration::hold( array( 'email' => $e1, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$check( is_wp_error( $taken ) && 'registration-error-email-exists' === $taken->get_error_code() && count( $issued ) === $count, 'FR-001 an address with an account is refused as WooCommerce refuses it, and no code is sent' );

		// FR-007, ACCT-02: the email changes only when the code from the new address is confirmed.
		$from( '198.51.100.148' );
		$old   = $mail( 'old' );
		$new   = $mail( 'new' );
		SignupRoutes::grant( 'account', $old );
		$owner = wc_create_new_customer( $old, '', 'Pw-' . wp_generate_password( 18, false ) );
		$owner = is_wp_error( $owner ) ? 0 : (int) $owner;
		t141_track( $s, $old );
		if ( $owner ) {
			$billing = new \WC_Customer( $owner );
			$billing->set_billing_email( $old );
			$billing->save();
		}
		$moved = t141_guest_order( $s, $product, $new );
		$count = count( $issued );
		$asked = $owner ? EmailChange::request( $owner, $new ) : false;
		$cc    = $last();
		clean_user_cache( $owner );
		$check( true === $asked && count( $issued ) === $count + 1 && $new === $cc['email'] && 'email_change' === $cc['purpose'] && $old === get_userdata( $owner )->user_email && $new === EmailChange::pending( $owner ), 'FR-007 asking to change the email sends a code to the new address and leaves the account\'s email as it was' );
		$soon = EmailChange::request( $owner, $new );
		$miss = EmailChange::confirm( $owner, t141_other( $cc['code'] ) );
		clean_user_cache( $owner );
		$check( true === $soon && count( $issued ) === $count + 1 && CodeOutcome::WRONG === $miss->status && $old === get_userdata( $owner )->user_email, 'FR-007 the same limits apply: no new code inside 60 seconds, and a wrong code changes nothing' );
		$done = EmailChange::confirm( $owner, $cc['code'] );
		clean_user_cache( $owner );
		wp_cache_flush();
		$check( CodeOutcome::CONFIRMED === $done->status && $new === get_userdata( $owner )->user_email && VerificationOnRegistration::verified( $owner ) && null === EmailChange::pending( $owner ) && $owner === (int) wc_get_order( $moved )->get_customer_id(), 'FR-007, ACCT-02 the right code changes the email, which stays verified; the new address\'s guest order is linked' );
		$check( $owner > 0 && $new === ( new \WC_Customer( $owner ) )->get_billing_email(), 'FR-007 the billing email follows the new email, as WooCommerce\'s own account form keeps it in step' );
		$from( '198.51.100.151' );
		$bx    = $mail( 'bx' );
		$by    = $mail( 'by' );
		$count = count( $issued );
		EmailChange::request( $owner, $bx );
		EmailChange::request( $owner, $by );
		EmailChange::request( $owner, $bx );
		$check( count( $issued ) === $count + 2 && $bx === EmailChange::pending( $owner ), 'FR-007 moving the change to another address and back inside 60 seconds sends no third code; the first address waits again' );
		$offset += 61;
		EmailChange::resend( $owner );
		$check( count( $issued ) === $count + 3 && $bx === $last()['email'], 'FR-007 once the 60 seconds end, a resend sends the code to the address waiting' );
		EmailChange::cancel( $owner );
		SignupRoutes::grant( 'account', $mail( 'mixed' ) );
		$mixed = wc_create_new_customer( $mail( 'mixed' ), '', 'Pw-' . wp_generate_password( 18, false ) );
		$mixed = is_wp_error( $mixed ) ? 0 : (int) $mixed;
		if ( $mixed ) {
			$s->track_user( $mixed );
			( new \WP_User( $mixed ) )->add_role( 'shop_manager' );
		}
		$count     = count( $issued );
		$staff_ask = $mixed ? EmailChange::request( $mixed, $mail( 'mixed-new' ) ) : null;
		$check( is_wp_error( $staff_ask ) && 'mizzey_not_customer' === $staff_ask->get_error_code() && count( $issued ) === $count, 'FR-007 an account that is a customer and also staff is refused: staff change their email through WordPress\'s own confirmation' );
		$taken_change = EmailChange::request( $owner, $e1 );
		$check( is_wp_error( $taken_change ) && 'registration-error-email-exists' === $taken_change->get_error_code(), 'FR-007 a new email that another account uses is refused, and no code is sent' );

		// FR-007: a move to an address the limits refuse still replaces the address waiting, so the one left behind keeps
		// no live code.
		$from( '198.51.100.152' );
		$ma = $mail( 'ma' );
		$mb = $mail( 'mb' );
		$tb = (string) PendingRegistration::hold( array( 'email' => $mb, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$cb = $last()['code'];
		for ( $i = 0; $i < 5; $i++ ) {
			PendingRegistration::confirm( $mb, $tb, t141_other( $cb ) );
		}
		t141_track( $s, $mb );
		EmailChange::request( $owner, $ma );
		$ca     = $last()['code'];
		$before = get_userdata( $owner )->user_email;
		EmailChange::request( $owner, $mb );
		$left = EmailChange::confirm( $owner, $ca );
		clean_user_cache( $owner );
		$check( EmailCode::lockedFor( $mb ) > 0 && $mb === EmailChange::pending( $owner ) && CodeOutcome::CONFIRMED !== $left->status && $before === get_userdata( $owner )->user_email, 'FR-007 a move to an address that is locked replaces the address waiting: the code sent to the address left behind changes nothing' );
		EmailChange::cancel( $owner );

		// FR-007: a check under the address lock reads the change from the database, not from the request's cache, so
		// parallel checks cannot each start from the same tries.
		$from( '198.51.100.153' );
		$mc = $mail( 'mc' );
		EmailChange::request( $owner, $mc );
		$cm = $last()['code'];
		get_user_meta( $owner, EmailChange::META, true );
		global $wpdb;
		$wpdb->update( $wpdb->usermeta, array( 'meta_value' => maybe_serialize( array( 'email' => $mc, 'code' => null ) ) ), array( 'user_id' => $owner, 'meta_key' => EmailChange::META ) );
		$stale = EmailChange::confirm( $owner, $cm );
		clean_user_cache( $owner );
		$check( CodeOutcome::CONFIRMED !== $stale->status && $mc !== get_userdata( $owner )->user_email, 'FR-007 a code check reads the change as stored, not as cached earlier in the request: a code another request ended no longer works' );
		EmailChange::cancel( $owner );

		// FR-001: a held registration never confirmed is removed after 24 hours.
		$from( '198.51.100.149' );
		$e6 = $mail( 'f' );
		$e7 = $mail( 'g' );
		PendingRegistration::hold( array( 'email' => $e6, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$offset += 2 * HOUR_IN_SECONDS;
		PendingRegistration::hold( array( 'email' => $e7, 'password' => 'Pw-' . wp_generate_password( 18, false ) ) );
		$offset += DAY_IN_SECONDS - HOUR_IN_SECONDS;
		PendingRegistration::sweep();
		$check( null === PendingRegistration::held( $e6 ) && null !== PendingRegistration::held( $e7 ) && ! sign_in_account_exists( $e6 ), 'FR-001 a registration held 24 hours and never confirmed is removed; a younger one stays' );

		// FR-002, BR-001: 017's phone rule for the welcome discount holds for an account made from a hold exactly as for
		// the account page's form: judged by the number held, never by a shared browser's checkout number.
		$from( '198.51.100.150' );
		$template = new \WC_Coupon();
		$template->set_code( "{$tag}welcome" );
		$template->set_props( array( 'discount_type' => 'percent', 'amount' => '10', 'individual_use' => true ) );
		$template->update_meta_data( WelcomeDiscount::TEMPLATE, 'yes' );
		$template->update_meta_data( WelcomeDiscount::DAYS, '14' );
		$template->save();
		$s->on_finish( static function () use ( $template ) { wp_delete_post( $template->get_id(), true ); } );
		$returning = '0101' . wp_rand( 1000000, 9999999 );
		$ordered   = wc_create_order();
		$ordered->add_product( $product, 1 );
		$ordered->set_billing_email( $mail( 'ordered' ) );
		$ordered->set_billing_phone( $returning );
		$ordered->calculate_totals();
		$ordered->set_status( 'processing' );
		$ordered->save();
		$s->track_order( $ordered->get_id() );
		$session = function_exists( 'WC' ) && WC()->customer instanceof \WC_Customer ? WC()->customer : null;
		if ( $session ) {
			$session->set_billing_phone( $returning );
		}
		$welcome = array();
		foreach ( array( 'same' => $returning, 'own' => '0102' . wp_rand( 1000000, 9999999 ), 'none' => '' ) as $kind => $own_phone ) {
			$email = $mail( "w-{$kind}" );
			$token = (string) PendingRegistration::hold( array( 'email' => $email, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'phone' => $own_phone ) );
			$done  = PendingRegistration::confirm( $email, $token, $last()['code'] );
			$made  = t141_track( $s, $email );
			wp_set_current_user( 0 );
			$welcome[ $kind ] = array( 'status' => $done->status, 'coupon' => $made ? (int) get_user_meta( $made, WelcomeDiscount::USER_META, true ) : -1, 'holder' => '' === $own_phone || $made === PhoneSignIn::holder( $own_phone ) );
		}
		if ( $session ) {
			$session->set_billing_phone( '' );
		}
		$check( null !== $session && CodeOutcome::CONFIRMED === $welcome['same']['status'] && 0 === $welcome['same']['coupon'] && $welcome['same']['holder'], 'BR-001, FR-002 a customer confirming a registration held with the number of an earlier order is issued no welcome discount, and holds the number\'s claim (' . wp_json_encode( $welcome ) . ')' );
		$check( null !== $session && 0 < $welcome['own']['coupon'] && 0 < $welcome['none']['coupon'] && $welcome['own']['holder'], 'BR-001, FR-002 on a shared browser holding a returning guest\'s checkout number, a registration held with the customer\'s own number, or none, is still issued its welcome discount (' . wp_json_encode( $welcome ) . ')' );

		// FR-003: the code is never written to a log, a mail or an order note.
		$codes = array_column( $issued, 'code' );
		$text  = is_file( $log ) ? (string) file_get_contents( $log ) : '';
		$live  = false !== strpos( $text, 't141 log is live' );
		$notes = '';
		foreach ( array( $guest, $moved ) as $order_id ) {
			foreach ( wc_get_order_notes( array( 'order_id' => $order_id ) ) as $note ) {
				$notes .= $note->content . "\n";
			}
		}
		$seen = array_filter( $codes, static fn ( $c ) => false !== strpos( $text . wp_json_encode( $mails ) . $notes, (string) $c ) );
		$check( $live && count( $codes ) > 20 && array() === $seen, 'FR-003 none of the ' . count( $codes ) . ' codes issued appears in the log this run writes to (proved live), a mail or an order note' );

		return $ok;
	}
);
