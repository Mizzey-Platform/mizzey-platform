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
use MizzeySite\Accounts\EmailCode;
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
		}
		$stamp  = gmdate( 'His' ) . wp_rand( 100, 999 );
		$emails = array(
			'script' => 't148-script-' . $stamp . '@example.test',
			'plain'  => 't148-plain-' . $stamp . '@example.test',
			'still'  => 't148-still-' . $stamp . '@example.test',
			'fold'   => 't148-fold-' . $stamp . '@example.test',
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
			}
		} );
		$phones = array();
		foreach ( $emails as $email ) {
			$phones[ $email ] = '010' . str_pad( (string) ( crc32( $email ) % 100000000 ), 8, '0', STR_PAD_LEFT );
		}

		$got = t148_browser(
			array(
				'account'  => sign_in_account_url( 'en' ),
				'accountAr' => sign_in_account_url( 'ar' ),
				'emails'   => $emails,
				'password' => 'Pw1-' . wp_generate_password( 18, false ),
				'newPassword' => 'Pw2-' . wp_generate_password( 18, false ),
				'phone'    => PhoneSignIn::FIELD,
				'phones'   => $phones,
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
			// I agree waits for the end of a text that scrolls; a text that fits is already at its end.
			2 === count( $policies ) && array_column( $policies, 'overflows' ) === array_column( $policies, 'disabledBefore' )
				&& in_array( true, array_column( $policies, 'overflows' ), true ) && true === ( $on['boxTicked'] ?? false ),
			'the terms and the privacy policy open in turn, I agree is disabled until the end of a text that scrolls, and agreeing to both ticks the box (' . wp_json_encode( $policies ) . ')'
		);
		$check( 0 === ( $on['attentionLoads'] ?? -1 ) && 'polite' === ( $on['attentionLive'] ?? '' ) && 1 === preg_match( '/\d/', (string) ( $on['attention'] ?? '' ) ) && false !== strpos( (string) ( $on['attention'] ?? '' ), 'attention' ), 'a submit with problems says once, politely, how many fields need attention, and loads nothing ("' . ( $on['attention'] ?? '' ) . '")' );
		$check(
			array( 'common' ) === ( $on['strengthShort']['met'] ?? null ) && array( 'common', 'length' ) === ( $on['strengthLetters']['met'] ?? null ) && array( 'common', 'length', 'mix' ) === ( $on['strengthFull']['met'] ?? null ) && 'strong' === ( $on['strengthFull']['level'] ?? '' ),
			'the strength list ticks each rule as it is met, and a password meeting all three reads Strong'
		);
		$check( 'Noor Hassan' === ( $on['nameTyped'] ?? '' ) && '' !== ( $on['nameDefault'] ?? '' ) && ( $on['nameDefault'] ?? '' ) === ( $on['nameOther'] ?? null ), 'the member card shows the name typed on Create an account, and "Your name" again on another tab' );
		$check( true === ( $on['headerSwapped'] ?? false ) && 0 === ( $on['headerLoads'] ?? -1 ), 'after the confirmed moment the header\'s account link turns signed in, with no load' );
		$check( true === ( $on['keyboardRing']['visible'] ?? false ) && 0 !== strpos( (string) ( $on['keyboardRing']['outline'] ?? 'none' ), 'none' ), 'the keyboard focus ring shows (' . wp_json_encode( $on['keyboardRing'] ?? null ) . ')' );
		$check( 0 === ( $after['resetLoads'] ?? -1 ) && false !== strpos( (string) ( $after['resetNotice'] ?? '' ), 'Your password has been changed' ), 'a new password is set in place, the card answering with its notice' );
		$check( true === ( $after['linkInPlace'] ?? false ) && true === ( $after['linkSignedIn'] ?? false ), 'the sign-in link\'s confirmation is sent in place and signs the shopper in, opening the page normally' );
		$check( 0 === ( $still['animations'] ?? -1 ) && 0 === ( $still['ghost'] ?? -1 ) && true === ( $still['headerSwapped'] ?? false ), 'under reduced motion nothing moves on the confirmed moment and the header turns signed in at once' );
		$check( 1 === ( $slow['loads'] ?? 0 ) && ( $slow['ms'] ?? 0 ) >= 15000 && 1 === ( $slow['posts'] ?? 0 ) && 1 === ( $slow['gets'] ?? 0 ) && 1 === ( $slow['form'] ?? 0 ), 'an answer in place that takes more than 15 seconds is never posted twice: the page is asked for again by GET (' . ( $slow['ms'] ?? 0 ) . ' ms, ' . ( $slow['posts'] ?? 0 ) . ' POST, ' . ( $slow['gets'] ?? 0 ) . ' GET)' );
		// The owner's ruling of 8 December 2026: name and phone fold under one quiet row; the card stacks the email.
		$fold  = $got['fold'] ?? array();
		$views = $fold['views'] ?? array();
		$s->note( 'fold: ' . wp_json_encode( $fold ) );
		$s->note( 'fold without script: ' . wp_json_encode( $off['fold'] ?? null ) );
		$check( 8 === count( $views ), 'the fold is checked in Chromium and WebKit with touch, at 390 and 1440, in English and Arabic (' . count( $views ) . ' views)' );
		$closed = array_filter( $views, static fn ( $v ) => 'false' === ( $v['start']['expanded'] ?? '' ) && true === ( $v['start']['fieldsHidden'] ?? null ) && true === ( $v['start']['rowShown'] ?? null ) && ( $v['start']['linkLook'] ?? false ) );
		$check( 8 === count( $closed ), 'Create an account starts with name and phone folded under one row in the link style (' . count( $closed ) . ' of 8)' );
		$words = array_filter( $views, static fn ( $v ) => ( 'ar' === ( $v['lang'] ?? '' ) ? 'أضف اسمك ورقم هاتفك (اختياري)' : 'Add your name and phone (optional)' ) === ( $v['start']['label'] ?? '' ) );
		$check( 8 === count( $words ), 'the row reads "Add your name and phone (optional)", in Arabic "أضف اسمك ورقم هاتفك (اختياري)" (' . count( $words ) . ' of 8)' );
		$keys = array_filter( $views, static fn ( $v ) => 'chromium' !== ( $v['engine'] ?? '' ) || ( 'true' === ( $v['keyboard']['expanded'] ?? '' ) && 'reg_mizzey_name' === ( $v['keyboard']['active'] ?? '' ) && 'true' === ( $v['click']['expanded'] ?? '' ) && 'toggle' === ( $v['click']['active'] ?? '' ) && false === ( $v['click']['ring'] ?? true ) ) );
		$check( 8 === count( $keys ), 'from the keyboard the row opens onto Your name; after a click the focus stays on the row with no ring (' . count( $keys ) . ' of 8)' );
		$taps2 = array_filter( $views, static fn ( $v ) => 'webkit' !== ( $v['engine'] ?? '' ) || ( 'true' === ( $v['tap']['expanded'] ?? '' ) && 'input' !== ( $v['tap']['activeTag'] ?? '' ) && false === ( $v['tap']['ring'] ?? true ) && 0 === ( $v['tap']['outline'] ?? 1 ) ) );
		$check( 8 === count( $taps2 ), 'in WebKit with touch a tap opens the row, the focus does not jump to a field and no ring shows (' . count( $taps2 ) . ' of 8)' );
		$order = array_filter( $views, static fn ( $v ) => array( 'reg_mizzey_name', 'reg_billing_phone' ) === ( $v['open']['fields'] ?? null ) );
		$check( 8 === count( $order ), 'opened, Your name then Phone number show under the row (' . count( $order ) . ' of 8)' );
		$cards = array_filter( $views, static fn ( $v ) => ! ( $v['card']['shown'] ?? false ) || ( '' === ( $v['card']['empty'] ?? null ) && ( $v['card']['typed'] ?? '' ) === ( $v['card']['email'] ?? '' ) && true === ( $v['card']['cut'] ?? false ) && 'ltr' === ( $v['card']['direction'] ?? '' ) && 'isolate' === ( $v['card']['bidi'] ?? '' ) && '12px' === ( $v['card']['size'] ?? '' ) && '18px' === ( $v['card']['line'] ?? '' ) && 'none' === ( $v['card']['otherTab'] ?? '' ) ) );
		$shown = array_filter( $views, static fn ( $v ) => (bool) ( $v['card']['shown'] ?? false ) );
		$check( 8 === count( $cards ) && count( $shown ) > 0, 'the member card stacks the email as typed under the name, 12/18, cut with an ellipsis, left to right in Arabic too, empty until typed, and not on Sign in (' . count( $cards ) . ' of 8, shown in ' . count( $shown ) . ')' );
		$check( 'true' === ( $fold['kept']['expanded'] ?? '' ) && true === ( $fold['kept']['phoneError'] ?? false ) && 'true' === ( $fold['reload']['expanded'] ?? '' ), 'the row starts open when the server refuses the phone, and when a value is kept (' . wp_json_encode( array( $fold['kept'] ?? null, $fold['reload'] ?? null ) ) . ')' );
		$check( '' === ( $fold['kept']['attention'] ?? 'x' ) || 0 === ( $fold['kept']['notices'] ?? 1 ), 'one announcement per answer: an answer with a notice says nothing more (' . wp_json_encode( $fold['kept'] ?? null ) . ')' );
		$check( true === ( $off['fold']['rowHidden'] ?? false ) && true === ( $off['fold']['fieldsShown'] ?? false ), 'without script the row is not shown and name and phone show open' );
		$taps = $touch['taps'] ?? array();
		$check( 4 === count( $taps ) && array( 0, 0, 0, 0 ) === array_column( $taps, 'outline' ), 'in WebKit with touch, a tap on a field or a button leaves no focus ring (' . wp_json_encode( $touch ) . ')' );
		return $ok;
	}
);
