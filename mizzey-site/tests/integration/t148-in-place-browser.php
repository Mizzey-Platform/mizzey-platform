<?php
/**
 * t148, the account card in place in a real browser (specs/068 slices 3 and 4, the owner's rule of 7 December 2026).
 *
 * In Chromium (mizzey-site/tests/browser/in-place.cjs): with script on, switching to Create an account, registering,
 * a wrong code (sent by the sixth digit), Send a new code and the right code load no document, the address says the
 * tab and a reload lands on it, and the confirmed moment shows on the same page with the focus on it. With script off,
 * the same steps reach the confirmed moment through full pages. The code goes only to the email: the scenario puts a
 * code of its own in each hold when the browser asks, and opens the wait so Send a new code shows. Every hold, limit
 * and user it makes is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Accounts\SignInLink;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** Puts a known code in an address's hold, with the wait for a new code over; answers the code. */
function t148_plant( string $email ): string {
	$hold = PendingRegistration::held( $email );
	if ( null === $hold ) {
		return '';
	}
	$wait              = (int) ( new \ReflectionClassConstant( EmailCode::class, 'WAIT' ) )->getValue();
	[ $record, $code ] = EmailCode::issue( PendingRegistration::PURPOSE, $email );
	$record['sent']    = time() - $wait - 1;
	$hold['code']      = $record;
	( new \ReflectionMethod( PendingRegistration::class, 'write' ) )->invoke( null, $email, $hold );
	WindowCounter::forget( (string) ( new \ReflectionMethod( EmailCode::class, 'key' ) )->invoke( null, 'sent', $email ) );
	// The card counts the wait from the step this browser keeps in its WooCommerce session (CodeStep::SESSION), so the
	// wait is opened there too; the hold alone would leave Send a new code hidden for the first minute.
	global $wpdb;
	$table = $wpdb->prefix . 'woocommerce_sessions';
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT session_key, session_value FROM {$table} WHERE session_value LIKE %s", '%' . $wpdb->esc_like( $email ) . '%' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
	foreach ( $rows as $row ) {
		$data = maybe_unserialize( $row->session_value );
		$step = is_array( $data ) ? maybe_unserialize( $data[ CodeStep::SESSION ] ?? null ) : null;
		if ( is_array( $step ) && $email === ( $step['email'] ?? '' ) ) {
			$step['at']                = time() - $wait - 1;
			$data[ CodeStep::SESSION ] = maybe_serialize( $step );
			$wpdb->update( $table, array( 'session_value' => maybe_serialize( $data ) ), array( 'session_key' => $row->session_key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
	return $code;
}

/** A reset address for an account, as the email carries it; '' when there is no account. */
function t148_reset( string $email ): string {
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		return '';
	}
	$key = get_password_reset_key( $user );
	return is_wp_error( $key ) ? '' : add_query_arg( array( 'key' => $key, 'id' => (int) $user->ID ), wc_lostpassword_url() );
}

/** A sign-in link for an account, read from the email it sends (the email is kept from going out). */
function t148_link( string $email ): string {
	$mails = array();
	$trap  = static function ( $short, $atts ) use ( &$mails ) {
		$mails[] = $atts;
		return true;
	};
	// The browser has just changed this password: drop this process's cached user, whose old password the link's
	// hash would otherwise be made from.
	$known = get_user_by( 'email', $email );
	if ( $known ) {
		clean_user_cache( $known );
	}
	add_filter( 'pre_wp_mail', $trap, 10, 2 );
	SignInLink::request( $email );
	remove_filter( 'pre_wp_mail', $trap, 10 );
	$user  = get_user_by( 'email', $email );
	$token = preg_match( '/' . SignInLink::PARAM . '=([A-Za-z0-9]+)/', (string) ( $mails[0]['message'] ?? '' ), $found ) ? $found[1] : '';
	return $user && '' !== $token ? add_query_arg( array( SignInLink::PARAM => $token, SignInLink::USER => (int) $user->ID ), wc_get_page_permalink( 'myaccount' ) ) : '';
}

/**
 * Runs the browser script, answering each `HOLD <email>` line with a planted code.
 *
 * @return array<string,mixed>
 */
function t148_browser( array $plan ): array {
	$file = wp_tempnam( 't148-plan' );
	file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$pipes   = array();
	$process = proc_open( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/in-place.cjs' ) . ' ' . escapeshellarg( $file ), array( 0 => array( 'pipe', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	if ( ! is_resource( $process ) ) {
		return array( 'error' => 'node did not start' );
	}
	$result = array( 'error' => 'no result' );
	while ( false !== ( $line = fgets( $pipes[1] ) ) ) {
		$line = trim( $line );
		if ( 1 === preg_match( '/^(HOLD|RESET|LINK) (.+)$/', $line, $asked ) ) {
			$answer = array( 'HOLD' => __NAMESPACE__ . '\t148_plant', 'RESET' => __NAMESPACE__ . '\t148_reset', 'LINK' => __NAMESPACE__ . '\t148_link' )[ $asked[1] ];
			fwrite( $pipes[0], $answer( $asked[2] ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fflush( $pipes[0] );
		} elseif ( 0 === strpos( $line, 'RESULT ' ) ) {
			$json   = json_decode( substr( $line, 7 ), true );
			$result = is_array( $json ) ? $json : array( 'error' => $line );
		}
	}
	$errors = stream_get_contents( $pipes[2] );
	foreach ( $pipes as $pipe ) {
		fclose( $pipe ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	proc_close( $process );
	wp_delete_file( $file );
	if ( isset( $result['error'] ) && '' !== trim( (string) $errors ) ) {
		$result['error'] .= "\n" . trim( (string) $errors );
	}
	return $result;
}

run(
	new Scenario( 't148-in-place-browser', 'specs/068: the card and the code step answer in place in Chromium, and work with script off' ),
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
		$networks = array( '127.0.0.1', '::1' );
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$stamp  = gmdate( 'His' ) . wp_rand( 100, 999 );
		$emails = array(
			'script' => 't148-script-' . $stamp . '@example.test',
			'plain'  => 't148-plain-' . $stamp . '@example.test',
			'still'  => 't148-still-' . $stamp . '@example.test',
			'holder' => 't148-holder-' . $stamp . '@example.test',
		);
		$s->on_finish( static function () use ( $emails, $networks ) {
			foreach ( $emails as $email ) {
				PendingRegistration::forget( $email );
				EmailCode::forgetAddress( $email );
				$user = get_user_by( 'email', $email );
				if ( $user ) {
					$own = (int) get_user_meta( (int) $user->ID, WelcomeDiscount::USER_META, true );
					if ( $own > 0 ) {
						wp_delete_post( $own, true );
					}
					require_once ABSPATH . 'wp-admin/includes/user.php';
					wp_delete_user( (int) $user->ID );
				}
				sign_in_forget( array( $email ) );
			}
			foreach ( $networks as $network ) {
				EmailCode::forgetNetwork( $network );
				PasswordRules::forgetNetwork( $network );
			}
		} );
		// An account that holds a mobile number, so Complete your profile can be refused it (ruling 2).
		$held_phone = '010' . str_pad( (string) ( crc32( $emails['holder'] ) % 100000000 ), 8, '0', STR_PAD_LEFT );
		$holder_id  = wp_insert_user( array( 'user_login' => 't148-holder-' . $stamp, 'user_email' => $emails['holder'], 'user_pass' => wp_generate_password( 24 ) ) );
		if ( is_int( $holder_id ) ) {
			$s->track_user( $holder_id );
			update_user_meta( $holder_id, 'billing_phone', $held_phone );
		}

		$got = t148_browser(
			array(
				'account'  => sign_in_account_url( 'en' ),
				'accountAr' => sign_in_account_url( 'ar' ),
				'emails'   => $emails,
				'password' => 'Pw1-' . wp_generate_password( 18, false ),
				'newPassword' => 'Pw2-' . wp_generate_password( 18, false ),
				'phone'    => PhoneSignIn::FIELD,
				'heldPhone' => $held_phone,
				'profileReturn' => CompleteProfile::RETURN,
				'terms'    => RegistrationForm::TERMS,
			)
		);
		if ( isset( $got['error'] ) ) {
			$s->note( 'browser: ' . substr( (string) $got['error'], 0, 1500 ) );
		}
		$on  = $got['script'] ?? array();
		$off = $got['plain'] ?? array();
		$s->note( 'script on: ' . wp_json_encode( $on ) );
		$s->note( 'script off: ' . wp_json_encode( $off ) );

		$check( 0 === ( $on['tabLoads'] ?? -1 ) && 'register' === ( $on['tabAddress'] ?? '' ) && true === ( $on['reloadTab'] ?? false ), 'item 1: the tab switches with no load, the address says tab=register and a reload lands on it' );
		$check( 0 === ( $on['registerLoads'] ?? -1 ) && true === ( $on['focusInStep'] ?? false ), 'item 2: Create an account answers in place with the code step, the focus inside the card' );
		$check( 0 === ( $on['wrongLoads'] ?? -1 ) && '' !== ( $on['wrongNotice'] ?? '' ), 'item 3: a wrong code, sent by the sixth digit, answers in place with its notice' );
		$check( true === ( $on['resendShown'] ?? false ) && 0 === ( $on['resendLoads'] ?? -1 ), 'item 3: Send a new code answers in place' );
		$check( 0 === ( $on['confirmLoads'] ?? -1 ) && true === ( $on['focusConfirmed'] ?? false ), 'item 3: the right code shows the confirmed moment on the same page, focused' );
		$user = get_user_by( 'email', $emails['script'] );
		$check( false !== $user && null === PendingRegistration::held( $emails['script'] ), 'item 3: the account is made and the hold is gone' );
		$check( 'register' === ( $off['tab'] ?? '' ) && 1 === ( $off['step'] ?? 0 ) && 1 === ( $off['confirmed'] ?? 0 ) && 4 === ( $off['loads'] ?? 0 ), 'script off: the tab, the code step and the confirmed moment each come by a page load' );
		$check( false !== get_user_by( 'email', $emails['plain'] ), 'script off: the account is made' );

		// The owner's sign-in rulings of 7 December 2026.
		$after = $got['after'] ?? array();
		$still = $got['still'] ?? array();
		$slow  = $got['slow'] ?? array();
		$touch = $got['touch'] ?? array();
		$s->note( 'after: ' . wp_json_encode( $after ) );
		$s->note( 'reduced motion: ' . wp_json_encode( $still ) );
		$s->note( 'slow: ' . wp_json_encode( $slow ) );
		$s->note( 'touch: ' . wp_json_encode( $touch ) );
		$policies = $on['policies'] ?? array();
		$check(
			// One window, two texts: I agree waits for the end of both (a text that fits is already at its end).
			1 === ( $on['popups'] ?? 0 ) && 2 === count( $policies ) && true === ( $on['boxTicked'] ?? false ) && in_array( true, array_column( $policies, 'overflows' ), true )
				&& ( ! ( $policies[0]['overflows'] ?? false ) || true === ( $on['agreeDisabledAfterTerms'] ?? false ) ),
			'one popup holds the terms and the privacy policy in two tabs, I agree stays disabled after the terms alone, and reading both ends ticks the box (' . wp_json_encode( $policies ) . ')'
		);
		$check( 0 === ( $on['attentionLoads'] ?? -1 ) && 'polite' === ( $on['attentionLive'] ?? '' ) && 1 === preg_match( '/\d/', (string) ( $on['attention'] ?? '' ) ) && false !== strpos( (string) ( $on['attention'] ?? '' ), 'attention' ), 'a submit with problems says once, politely, how many fields need attention, and loads nothing ("' . ( $on['attention'] ?? '' ) . '")' );
		$meter = array( $on['strengthShort'] ?? array(), $on['strengthPlain'] ?? array(), $on['strengthFull'] ?? array() );
		$check(
			0 === ( $on['zxcvbnBeforeFocus'] ?? -1 ) && ( $on['zxcvbnAfterFocus'] ?? 0 ) >= 1
				&& 'weak' === ( $meter[0]['level'] ?? '' ) && 1 === ( $meter[0]['on'] ?? 0 ) && 'Weak' === ( $meter[0]['word'] ?? '' )
				&& 'weak' === ( $meter[1]['level'] ?? '' )
				&& 'strong' === ( $meter[2]['level'] ?? '' ) && 4 === ( $meter[2]['on'] ?? 0 ) && 'Strong' === ( $meter[2]['word'] ?? '' )
				&& '' !== ( $meter[0]['hint'] ?? '' ) && '' !== ( $meter[2]['hint'] ?? '' ) && ( $meter[0]['hint'] ?? '' ) !== ( $meter[2]['hint'] ?? '' ),
			'the password meter is loaded on the first focus only, a short or plain password reads Weak and a long mixed one Strong, each with its own hint line (' . wp_json_encode( $meter ) . ')'
		);
		$check(
			0 === ( $on['noNameFields'] ?? -1 ) && '' !== ( $on['cardName'] ?? '' ) && ( $on['cardName'] ?? '' ) === ( $on['cardNameDefault'] ?? null ) && 0 === ( $on['cardEmailLine'] ?? -1 ),
			'Create an account has no name or phone field and no fold, and the member card still says "Your name" whatever is typed (ruling 1, 3)'
		);
		$check( true === ( $on['headerSwapped'] ?? false ) && 0 === ( $on['headerLoads'] ?? -1 ), 'after the confirmed moment the header\'s account link turns signed in, with no load' );
		$check( true === ( $on['keyboardRing']['visible'] ?? false ) && 0 !== strpos( (string) ( $on['keyboardRing']['outline'] ?? 'none' ), 'none' ), 'the keyboard focus ring shows (' . wp_json_encode( $on['keyboardRing'] ?? null ) . ')' );
		$check( 0 === ( $after['resetLoads'] ?? -1 ) && false !== strpos( (string) ( $after['resetNotice'] ?? '' ), 'Your password has been changed' ), 'a new password is set in place, the card answering with its notice' );
		$check( true === ( $after['linkInPlace'] ?? false ) && true === ( $after['linkSignedIn'] ?? false ), 'the sign-in link\'s confirmation is sent in place and signs the shopper in, opening the page normally' );
		$check( 0 === ( $still['animations'] ?? -1 ) && 0 === ( $still['ghost'] ?? -1 ) && true === ( $still['headerSwapped'] ?? false ), 'under reduced motion nothing moves on the confirmed moment and the header turns signed in at once' );
		$check( 1 === ( $slow['loads'] ?? 0 ) && ( $slow['ms'] ?? 0 ) >= 15000 && 1 === ( $slow['posts'] ?? 0 ) && 1 === ( $slow['gets'] ?? 0 ) && 1 === ( $slow['form'] ?? 0 ), 'an answer in place that takes more than 15 seconds is never posted twice: the page is asked for again by GET (' . ( $slow['ms'] ?? 0 ) . ' ms, ' . ( $slow['posts'] ?? 0 ) . ' POST, ' . ( $slow['gets'] ?? 0 ) . ' GET)' );
		// Complete your profile (the owner's ruling of 13 December 2026, item 2), in place.
		$refused = $on['refused'] ?? array();
		$check(
			true === ( $on['stepShown'] ?? false ) && array( 'mizzey_first_name', 'mizzey_last_name', PhoneSignIn::FIELD ) === ( $on['stepFields'] ?? null ) && 1 === ( $on['stepReturn'] ?? 0 ) && 1 === ( $on['stepSkip'] ?? 0 ),
			'after the confirmed moment Complete your profile shows first name, last name and phone, carries the return address and offers Skip for now (' . wp_json_encode( $on['stepFields'] ?? null ) . ')'
		);
		$names = $on['namesRefused'] ?? array();
		$check(
			__( 'Enter your first name.', 'mizzey-site' ) === ( $names['first'] ?? '' ) && __( 'Enter your last name.', 'mizzey-site' ) === ( $names['last'] ?? '' ) && false === ( $names['phoneInvalid'] ?? true ) && 'mizzey_first_name' === ( $names['focus'] ?? '' ) && 0 === ( $on['namesLoads'] ?? -1 ),
			'Save and continue with no name is refused in place under each name field, the first name takes the focus and the empty phone is not marked (' . wp_json_encode( $names ) . ')'
		);
		$check( 'Noor' === ( $on['cardLive'] ?? '' ), 'the member card shows the first name as it is typed on Complete your profile (' . ( $on['cardLive'] ?? '' ) . ')' );
		$check(
			true === ( $refused['invalid'] ?? false ) && CompleteProfile::takenMessage() === ( $refused['message'] ?? '' ) && 'Noor' === ( $refused['name'] ?? '' ) && CustomerKey::national( $held_phone ) === ( $refused['phone'] ?? '' ) && 0 === ( $on['refusedLoads'] ?? -1 ),
			'a phone another account holds is refused in place with the one drawn sentence under the field, and the typed name and number stay (' . wp_json_encode( $refused ) . ')'
		);
		// Error text is Ink with a red border and icon, never red text (the closed rule).
		$rgb = static function ( string $css ): array {
			return 1 === preg_match( '/rgba?\(\s*(\d+)[ ,]+(\d+)[ ,]+(\d+)/', $css, $m ) ? array( (int) $m[1], (int) $m[2], (int) $m[3] ) : array( -1, -1, -1 );
		};
		$redish = static fn ( array $c ): bool => $c[0] > 150 && $c[1] < 110 && $c[2] < 110;
		$check(
			$rgb( (string) ( $refused['messageColor'] ?? '' ) )[0] >= 0 && ! $redish( $rgb( (string) ( $refused['messageColor'] ?? '' ) ) ) && $redish( $rgb( (string) ( $refused['border'] ?? '' ) ) ),
			'the refusal draws a red border while its text is not red (text ' . ( $refused['messageColor'] ?? '' ) . ', border ' . ( $refused['border'] ?? '' ) . ')'
		);
		$kept = get_user_by( 'email', $emails['script'] );
		if ( $kept ) {
			clean_user_cache( (int) $kept->ID );
		}
		$check(
			$kept && 'Noor' === (string) get_user_meta( (int) $kept->ID, 'first_name', true ) && 'Hassan' === (string) get_user_meta( (int) $kept->ID, 'last_name', true ) && '' === (string) get_user_meta( (int) $kept->ID, 'billing_phone', true ) && 0 === strpos( (string) ( $on['skipAddress'] ?? '' ), untrailingslashit( home_url() ) ),
			'Skip for now after a refused phone saves the typed names, never the phone, and opens My account'
		);
		$check(
			true === ( $off['noscript']['box'] ?? false ) && ( $off['noscript']['links'] ?? 0 ) >= 1,
			'without script the terms box and the two links to the pages are a normal form (' . wp_json_encode( $off['noscript'] ?? null ) . ')'
		);
		$check( 0 === ( $off['noscript']['name'] ?? -1 ), 'without script Create an account still asks no name' );
		$taps = $touch['taps'] ?? array();
		$check( 5 === count( $taps ) && array( 0, 0, 0, 0, 0 ) === array_column( $taps, 'outline' ), 'in WebKit with touch, a tap on a field, a button or the Keep me signed in box leaves no focus ring (' . wp_json_encode( $touch ) . ')' );
		return $ok;
	}
);
