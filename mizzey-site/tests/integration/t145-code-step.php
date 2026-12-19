<?php
/**
 * t145, the registration's code step (specs/068 slice 4: FR-001, FR-002, FR-006, FR-010). Create an account holds the
 * registration and shows the code step instead of creating the customer; a wrong code tells the tries left; Send a
 * new code keeps the 60-second wait and answers the same when limited; an expired code and five wrong codes show
 * their states; Use a different email ends the hold and gives the form back without the password; the right code,
 * posted as a page without script posts it, creates the verified customer, signs them in and shows the confirmed
 * moment once, leading to the address they were going to. In English and Arabic, over HTTP.
 *
 * The code goes only to the email, which the server sends: the scenario puts a code of its own in the hold, in place
 * of the one sent, so no code is ever read from a page, a log or a mail. Every hold, limit and user it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils;
use MizzeySite\Accounts\CodeOutcome;
use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\InPlace;
use MizzeySite\Accounts\MarketingConsent;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Accounts\VerificationOnRegistration;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_catalogue.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** A request with the browser's cookies, each name once (the newest). */
function t145_http( string $method, string $url, array $fields, array $cookies ): array {
	return two_factor_http( $method, $url, $fields, sign_in_jar( $cookies ) );
}

/** A request, then the page it redirects to on this site, with the cookies of both. */
function t145_follow( string $method, string $url, array $fields, array $cookies ): array {
	$first = t145_http( $method, $url, $fields, $cookies );
	if ( '' === $first['location'] ) {
		return $first + array( 'went' => '' );
	}
	$then = t145_http( 'GET', $first['location'], array(), $first['cookies'] );
	return $then + array( 'went' => $first['location'] );
}

/**
 * The fields Create an account posts, with the nonce and the signup token from the form's page: first and last name
 * (the owner's ruling of 19 December 2026, `$name` split at its first space), the email, the password, the terms and
 * the news box.
 */
function t145_fields( string $account, string $body, string $email, string $name, string $return, string $password = '' ): array {
	$parts = explode( ' ', $name, 2 );
	return array(
		CompleteProfile::FIRST       => $parts[0],
		CompleteProfile::LAST        => $parts[1] ?? '',
		'email'                      => $email,
		'password'                   => '' !== $password ? $password : 'Pw1-' . wp_generate_password( 18, false ),
		RegistrationForm::TERMS      => 'yes',
		'redirect'                   => $return,
		'woocommerce-register-nonce' => two_factor_field( $body, 'woocommerce-register-nonce' ),
		'_wp_http_referer'           => wp_parse_url( $account, PHP_URL_PATH ),
		'register'                   => 'Register',
		'mizzey_signup_token'        => SignupCheck::issue( 'account', time() - 10 ),
		'mizzey_signup_extra'        => '',
		MarketingConsent::FIELD      => 'yes',
	);
}

/** Registers on the account page in a language and follows to the code step. */
function t145_register( string $lang, string $email, string $name, string $return, array $cookies = array() ): array {
	$account = sign_in_account_url( $lang );
	$form    = t145_http( 'GET', add_query_arg( 'tab', 'register', $account ), array(), $cookies );
	return t145_follow( 'POST', $account, t145_fields( $account, $form['body'], $email, $name, $return ), $form['cookies'] );
}

/** The code step's fields, with the nonce of the page or answer given. */
function t145_code_fields( string $body, string $do, string $code = '' ): array {
	return array( CodeStep::DO => $do, CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field( $body, CodeStep::NONCE ) );
}

/** Whether an answer in place is JSON that is never stored, never sniffed and carries no CORS header. */
function t145_json_headers( array $answer ): bool {
	$h = $answer['headers'];
	return 0 === strpos( $h['content-type'] ?? '', 'application/json' ) && false !== strpos( $h['cache-control'] ?? '', 'no-store' )
		&& 'nosniff' === ( $h['x-content-type-options'] ?? '' ) && '' === ( $h['access-control-allow-origin'] ?? '' ) && '' === ( $h['access-control-allow-credentials'] ?? '' );
}

/** The card an answer in place carries ('' when it carries none). */
function t145_card( array $answer ): string {
	return 'card' === ( $answer['json']['kind'] ?? '' ) && is_string( $answer['json']['html'] ?? null ) ? $answer['json']['html'] : '';
}

/** A mobile number of its own for each address, so no two registrations of the run claim the same number. */
function t145_phone( string $email ): string {
	return '010' . str_pad( (string) ( crc32( $email ) % 100000000 ), 8, '0', STR_PAD_LEFT );
}

/** Posts the code step's form (as a page without script does) and follows to the page it shows next. */
function t145_step( string $url, array $page, string $do, string $code = '' ): array {
	return t145_follow( 'POST', $url, array( CodeStep::DO => $do, CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field( $page['body'], CodeStep::NONCE ) ), $page['cookies'] );
}

/** Posts the code step's form with a nonce of the caller's choosing ('' leaves it out), and follows to the next page. */
function t145_forged( string $url, array $page, string $do, string $code, string $nonce ): array {
	$fields = array( CodeStep::DO => $do, CodeStep::FIELD => $code );
	if ( '' !== $nonce ) {
		$fields[ CodeStep::NONCE ] = $nonce;
	}
	return t145_follow( 'POST', $url, $fields, $page['cookies'] );
}

/** The WooCommerce session's customer id a browser's cookies carry, or ''. */
function t145_customer( array $cookies ): string {
	foreach ( $cookies as $cookie ) {
		if ( $cookie instanceof \WP_Http_Cookie && 0 === strpos( (string) $cookie->name, 'wp_woocommerce_session_' ) ) {
			return (string) explode( '||', rawurldecode( (string) $cookie->value ) )[0];
		}
	}
	return '';
}

/** Fills an address's request count to its hourly limit, as five codes in the hour would. */
function t145_limit_address( string $email ): void {
	$key = ( new \ReflectionMethod( EmailCode::class, 'key' ) )->invoke( null, 'address', $email );
	for ( $i = 0; $i < EmailCode::PER_ADDRESS; $i++ ) {
		WindowCounter::raise( $key, EmailCode::now(), EmailCode::ADDRESS_WINDOW );
	}
}

/** Puts a known code in an address's hold, in place of the one the server sent; answers the code. */
function t145_plant( string $email, array $change = array() ): string {
	$hold = PendingRegistration::held( $email );
	if ( null === $hold ) {
		return '';
	}
	[ $record, $code ] = EmailCode::issue( PendingRegistration::PURPOSE, $email );
	$hold['code']      = array_merge( $record, $change );
	( new \ReflectionMethod( PendingRegistration::class, 'write' ) )->invoke( null, $email, $hold );
	return $code;
}

/** The text of the code step's notice, tags stripped and spaces collapsed, or ''. */
function t145_notice( string $body ): string {
	// The validation summary kept in a template for the script is not a notice shown.
	$body = (string) preg_replace( '/<template[^>]*>.*?<\/template>/s', '', $body );
	if ( 1 !== preg_match( '/<div class="mizzey-auth__notice mizzey-auth__notice--[a-z]+"[^>]*>(.*?)<\/div><\/div>/s', $body, $m ) ) {
		return '';
	}
	return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $m[1] ) ) ) );
}

/** A data attribute of the code step's form, or null when the form or the attribute is not there. */
function t145_state( string $body, string $name ): ?string {
	if ( 1 !== preg_match( '/<form[^>]*data-mizzey-code[\s>][^>]*>|<form[^>]*data-mizzey-code-state[^>]*>/', $body, $form ) ) {
		return null;
	}
	return 1 === preg_match( '/\s' . preg_quote( $name, '/' ) . '="([^"]*)"/', $form[0], $m ) ? html_entity_decode( $m[1] ) : null;
}

/** The product ids in a browser's cart, read through the Store API as the page's script reads it. */
function t145_cart( array $cookies ): array {
	$cart = t145_http( 'GET', rest_url( 'wc/store/v1/cart' ), array(), $cookies );
	$data = json_decode( (string) $cart['body'], true );
	return array_map( static fn ( $item ) => (int) ( $item['id'] ?? 0 ), is_array( $data['items'] ?? null ) ? $data['items'] : array() );
}

/** Whether the code step is on the page. */
function t145_on_step( string $body ): bool {
	return 1 === preg_match( '/<form[^>]*class="[^"]*mizzey-code[^"]*"/', $body );
}

run(
	new Scenario( 't145-code-step', 'AUTH-05, AUTH-08 (specs/068 slice 4): the registration code step' ),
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
		$networks = array( '127.0.0.1', '::1', '192.0.2.145' );
		$emails   = array();
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$s->on_finish( static function () use ( &$emails, $networks ) {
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
		$tag    = 't145' . wp_rand( 1000, 9999 );
		$fresh  = static function ( string $label ) use ( &$emails, $tag ): string {
			$email    = sign_in_email( $tag . '-' . $label );
			$emails[] = $email;
			return $email;
		};
		$return = (string) wc_get_cart_url();

		// The parts the step is drawn from.
		$check( 'n***@gmail.com' === CodeStep::mask( 'nour.hassan@gmail.com' ), 'FR-006 the address is masked as drawn: the first character, three stars and the domain (' . CodeStep::mask( 'nour.hassan@gmail.com' ) . ')' );
		$check( 'That code is not right. You have 4 tries left.' === CodeStep::wrongMessage( 4 ) && 'That code is not right. You have 1 try left.' === CodeStep::wrongMessage( 1 ), 'FR-006 the wrong-code words count the tries left' );
		$check( '' === CodeStep::mask( 'no-at-sign' ) && '' === CodeStep::mask( '@example.com' ) && 'é***@example.com' === CodeStep::mask( 'élise@example.com' ), 'FR-006 an address with nothing before the @ masks to nothing, and a first letter beyond ASCII stays whole' );
		$check(
			'We sent a new code. The earlier code no longer works.' === CodeStep::noticeMessage( 'sent' ) && 'This code has expired. A code works for 10 minutes.' === CodeStep::noticeMessage( 'expired' )
			&& 'Enter the 6-digit code from the email.' === CodeStep::noticeMessage( 'malformed' ) && '' !== CodeStep::noticeMessage( 'retry' ) && '' === CodeStep::noticeMessage( 'anything else' ),
			'FR-006 each notice of the step has its words, and an unknown one has none'
		);

		// intercept(), in this process: it never lets WooCommerce create the customer, and a refused hold is WooCommerce's error.
		if ( null === WC()->session ) {
			WC()->initialize_session();
		}
		$given  = new \WP_Error( 'earlier', 'refused by an earlier check' );
		$unused = $fresh( 'unit-earlier' );
		$check( $given === CodeStep::intercept( $given, '', 'Pw1-' . wp_generate_password( 18, false ), $unused ) && array( 'earlier' ) === $given->get_error_codes() && null === PendingRegistration::held( $unused ), 'FR-001 a registration an earlier check refused is left as it was, and nothing is held' );
		$taken  = $fresh( 'unit-taken' );
		$owner  = wc_create_new_customer( $taken, '', 'Pw1-' . wp_generate_password( 18, false ) );
		if ( ! is_wp_error( $owner ) ) {
			$s->track_user( (int) $owner );
		}
		$_POST  = array();
		$answer = CodeStep::intercept( new \WP_Error(), '', 'Pw1-' . wp_generate_password( 18, false ), $taken );
		$check( $answer instanceof \WP_Error && array( 'registration-error-email-exists' ) === $answer->get_error_codes() && false !== strpos( $answer->get_error_message(), $taken ) && null === PendingRegistration::held( $taken ), 'FR-001 an address that has an account: WooCommerce\'s own error, word for word, and no hold' );
		$answer = CodeStep::intercept( new \WP_Error(), '', '', $fresh( 'unit-nopassword' ) );
		$check( $answer instanceof \WP_Error && array( 'registration-error-missing-password' ) === $answer->get_error_codes(), 'FR-001 no password: WooCommerce\'s own error, and no hold' );
		$answer = CodeStep::intercept( new \WP_Error(), '', 'Pw1-' . wp_generate_password( 18, false ), 'not-an-address' );
		$check( $answer instanceof \WP_Error && array( 'registration-error-invalid-email' ) === $answer->get_error_codes(), 'FR-001 a malformed address: WooCommerce\'s own error' );
		// The values Use a different email gives back are read once, and the password is never among them.
		WC()->session->set( CodeStep::KEPT, array( 'email' => 'kept@example.com', 'name' => 'Nour Hassan', 'phone' => '01012345678', 'consent' => true, 'sid' => (string) WC()->session->get_customer_id() ) );
		$kept = CodeStep::kept();
		$check( 'kept@example.com' === ( $kept['email'] ?? '' ) && 'Nour Hassan' === ( $kept['name'] ?? '' ) && ! isset( $kept['password'] ) && ! isset( $kept['sid'] ) && null === WC()->session->get( CodeStep::KEPT, null ), 'FR-006 the kept values are given back once and removed from the session' );
		// No WooCommerce session to keep the step in: refused, and nothing is held or created (FR-001).
		$saved   = WC()->session;
		$nothing = get_class(
			new class() extends \WC_Session_Handler {
				public function init() {
					WC()->session = null;
				}
			}
		);
		$no_session = static fn (): string => $nothing;
		add_filter( 'woocommerce_session_handler', $no_session );
		WC()->session = null;
		$alone  = $fresh( 'unit-nosession' );
		$answer = CodeStep::intercept( new \WP_Error(), '', 'Pw1-' . wp_generate_password( 18, false ), $alone );
		remove_filter( 'woocommerce_session_handler', $no_session );
		WC()->session = $saved;
		$check( $answer instanceof \WP_Error && array( 'mizzey_code_step' ) === $answer->get_error_codes() && null === PendingRegistration::held( $alone ) && ! sign_in_account_exists( $alone ), 'FR-001 with no session to keep the step in, the registration is refused: nothing held, no account' );
		// The step's card prints WooCommerce's other queued notices after its own, never drops them. The runner skips the
		// theme, so its parts the card is drawn with are loaded here.
		foreach ( array( 'icons', 'components', 'account' ) as $part ) {
			if ( ! function_exists( 'MizzeySite\Theme\Account\queued_notices' ) && is_file( get_theme_file_path( "inc/{$part}.php" ) ) ) {
				require_once get_theme_file_path( "inc/{$part}.php" );
			}
		}
		if ( function_exists( 'MizzeySite\Theme\Account\queued_notices' ) ) {
			wc_clear_notices();
			wc_add_notice( 't145 a cart message', 'notice' );
			$queued = \MizzeySite\Theme\Account\queued_notices();
			$check( false !== strpos( $queued, 't145 a cart message' ) && 0 === wc_notice_count(), 'FR-006 a notice queued for the page is printed with the code step, once, not dropped' );
		} else {
			$check( false, 'FR-006 the theme\'s queued_notices() is loaded' );
		}
		// Progressive enhancement: the plain field is the default look; the boxes show only once the script marks the form.
		$css = (string) file_get_contents( get_theme_file_path( 'assets/css/account.css' ) );
		$check(
			false === strpos( $css, '(scripting: none)' ) && 1 === preg_match( '/\n\.mizzey-code__box \{[^}]*display: none;/', $css ) && 1 === preg_match( '/\.mizzey-code\[data-mizzey-code-enhanced\] \.mizzey-code__box \{\s*display: flex;/', $css )
			&& 1 === preg_match( '/\.mizzey-code\[data-mizzey-code-enhanced\] \.mizzey-code__input \{[^}]*color: transparent;/', $css ) && 1 !== preg_match( '/\n\.mizzey-code__input \{[^}]*transparent/', $css ),
			'FR-006 without the script the field is a plain field; the boxes and the unseen field come only with the enhanced mark'
		);
		$source = (string) file_get_contents( ( new \ReflectionClass( CodeStep::class ) )->getFileName() );
		$check( 1 === preg_match( "/'kept'\\s*=>\\s*\\[([^\\]]*)\\]/", $source, $kept_keys ) && false === strpos( $kept_keys[1], 'password' ), 'FR-006 what intercept() keeps for the form never names the password' );

		// The guest's cart needs a stock answer: the staging stock fixture answers from the product's own stock fields (no
		// ERP is bound on the test site), switched back to what it was when the scenario ends.
		$fixture_before = get_option( FixtureStockSource::OPTION );
		$s->on_finish( static function () use ( $fixture_before ) {
			update_option( FixtureStockSource::OPTION, $fixture_before );
		} );
		update_option( FixtureStockSource::OPTION, 'yes' );
		$product = $s->simple_product( 't145 serum', '300', null );
		// Translated, as the store's products are: an Arabic page keeps in the cart only a product it has in Arabic.
		catalogue_as_english( $product->get_id() );
		$serum = array_values( array_filter( array( $product->get_id(), catalogue_duplicate( $s, $product->get_id() ) ) ) );

		foreach ( array( 'en', 'ar' ) as $lang ) {
			// Each language starts with the network limit clear, as a fresh shopper's would be.
			foreach ( $networks as $network ) {
				EmailCode::forgetNetwork( $network );
				PasswordRules::forgetNetwork( $network );
			}
			$words = 'en' === $lang
				? array( 'title' => 'Check your email', 'wrong' => 'That code is not right. You have 4 tries left.', 'sent' => 'We sent a new code. The earlier code no longer works.', 'expired' => 'This code has expired. A code works for 10 minutes.', 'locked' => 'Too many wrong codes. You can try again in', 'ready' => 'Your account is ready' )
				: array( 'title' => 'تحقّق من بريدك', 'wrong' => 'الرمز غير صحيح. بقيت 4 محاولات.', 'sent' => 'أرسلنا رمزًا جديدًا. لم يعد الرمز السابق صالحًا.', 'expired' => 'انتهت صلاحية هذا الرمز. يعمل الرمز لمدة 10 دقائق.', 'locked' => 'محاولات خاطئة كثيرة. يمكنك المحاولة مرة أخرى بعد', 'ready' => 'حسابك جاهز' );
			$account = sign_in_account_url( $lang );

			// FR-001: Create an account holds the registration and shows the code step; no account exists.
			$email = $fresh( $lang . '-hold' );
			$step  = t145_register( $lang, $email, 'Nour Hassan', $return );
			$url   = $step['went'];
			$check( ! sign_in_account_exists( $email ) && null !== PendingRegistration::held( $email ), "FR-001 [{$lang}] Create an account holds the registration and creates no account (" . $step['status'] . ' ' . $url . ' ' . ( 1 === preg_match( '/mizzey-auth__notice[^>]*>(.{0,200})/s', $step['body'], $why ) ? wp_strip_all_tags( $why[1] ) : '' ) . ')' );
			$check(
				t145_on_step( $step['body'] ) && false !== strpos( $step['body'], $words['title'] ) && false !== strpos( $step['body'], CodeStep::mask( $email ) ) && 1 === preg_match( '/<input[^>]*autocomplete="one-time-code"[^>]*>/', $step['body'] ) && 1 === preg_match( '/<input[^>]*inputmode="numeric"[^>]*>/', $step['body'] ),
				"FR-006 [{$lang}] the code step is shown (post, redirect, get), with the masked address and one numeric one-time-code field ({$step['status']}, {$url})"
			);
			$check( 1 === preg_match( '/<span dir="ltr"[^>]*class="mizzey-code__address"/', $step['body'] ) && 1 === preg_match( '/class="mizzey-code__boxes"[^>]*dir="ltr"|dir="ltr"[^>]*class="mizzey-code__boxes"/', $step['body'] ), "FR-010 [{$lang}] the address and the boxes stay left to right" );
			$check( false === strpos( $step['body'], (string) wp_json_encode( PendingRegistration::held( $email )['code'] ?? '' ) ), "[{$lang}] the page carries nothing of the code's record" );
			$check(
				1 === preg_match( '/<label[^>]*for="mizzey-code-input"[^>]*>[^<]+<\/label>/', $step['body'] ) && 1 === preg_match( '/<input[^>]*id="mizzey-code-input"[^>]*>/', $step['body'] ) && 1 !== preg_match( '/<input(?=[^>]*id="mizzey-code-input")(?=[^>]*\s(?:maxlength|pattern)=)[^>]*>/', $step['body'] ) && false === strpos( $step['body'], 'data-mizzey-code-enhanced' ) && 1 === preg_match_all( '/autocomplete="one-time-code"/', $step['body'] )
				&& 1 === preg_match( '/<form method="post"[^>]*data-mizzey-code/', $step['body'] ) && 1 !== preg_match( '/<form[^>]*data-mizzey-code[^>]*action=/', $step['body'] ) && 1 === preg_match( '/<button[^>]*type="submit"[^>]*value="confirm"|<button[^>]*value="confirm"[^>]*type="submit"/', $step['body'] ),
				"FR-006 [{$lang}] one labelled field, plain until the script marks it (no maxlength or pattern to cut a pasted code), and a Confirm button that posts the page work without script"
			);
			$check( 'default' === t145_state( $step['body'], 'data-mizzey-code-state' ) && (int) t145_state( $step['body'], 'data-mizzey-code-wait' ) >= 55 && (int) t145_state( $step['body'], 'data-mizzey-code-wait' ) <= 60 && '0' === t145_state( $step['body'], 'data-mizzey-code-lock' ), "FR-006 [{$lang}] the form tells the script its state and the wait before a new code" );
			$again = t145_http( 'GET', $url, array(), $step['cookies'] );
			$check( t145_on_step( $again['body'] ) && '' === t145_notice( $again['body'] ), "FR-006 [{$lang}] a refresh shows the step again and sends nothing" );
			$elsewhere = t145_http( 'GET', $url, array(), array() );
			$check( ! t145_on_step( $elsewhere['body'] ) && false === strpos( $elsewhere['body'], CodeStep::mask( $email ) ), "[{$lang}] another browser opening the step's address sees the form, not the step" );

			// A wrong code tells the tries left.
			$code  = t145_plant( $email );
			$wrong = t145_step( $url, $step, 'confirm', '000000' === $code ? '111111' : '000000' );
			$check( t145_on_step( $wrong['body'] ) && $words['wrong'] === t145_notice( $wrong['body'] ) && false !== strpos( $wrong['body'], 'mizzey-code--wrong' ) && ! sign_in_account_exists( $email ), "FR-006 [{$lang}] a wrong code shows the tries left (" . t145_notice( $wrong['body'] ) . ')' );
			$check( 'wrong' === t145_state( $wrong['body'], 'data-mizzey-code-notice' ) && 1 === preg_match( '/<input[^>]*aria-invalid="true"/', $wrong['body'] ) && false === strpos( $wrong['went'], $code ), "FR-006 [{$lang}] the wrong state is marked for the script and assistive technology, and no code is in the address" );
			$short = t145_step( $url, $wrong, 'confirm', '12' );
			$check( t145_on_step( $short['body'] ) && 'malformed' === t145_state( $short['body'], 'data-mizzey-code-notice' ) && ! sign_in_account_exists( $email ), "FR-006 [{$lang}] fewer than six digits asks for the 6-digit code" );
			// Confirm refused with the boxes short or empty turns them red, as a wrong code does (14 December finding 2).
			$empty = t145_step( $url, $short, 'confirm', '' );
			foreach ( array( 'short' => $short, 'empty' => $empty ) as $which => $answer ) {
				$check( t145_on_step( $answer['body'] ) && 'malformed' === t145_state( $answer['body'], 'data-mizzey-code-notice' ) && 1 === preg_match( '/class="mizzey-code [^"]*mizzey-code--wrong/', $answer['body'] ) && 1 === preg_match( '/<input[^>]*aria-invalid="true"/', $answer['body'] ) && '' !== t145_notice( $answer['body'] ), "FR-006 [{$lang}] Confirm with the boxes {$which} turns them red with the 6-digit sentence" );
				// The in-place answer gives the focus to the code field, the one field marked aria-invalid.
				$check( '#mizzey-code-input' === InPlace::focus( $answer['body'] ), "FR-006 [{$lang}] after Confirm with the boxes {$which} the focus goes to the code field" );
			}
			// A short code keeps its digits in the boxes, as a wrong code does (review 4 of 14 December).
			$check( 1 === preg_match( '/<input[^>]*id="mizzey-code-input"[^>]*value="12"/', $short['body'] ) && 1 === preg_match( '/<span class="mizzey-code__box"[^>]*>1<\/span><span class="mizzey-code__box"[^>]*>2<\/span>/', $short['body'] ), "FR-006 [{$lang}] a short code keeps the digits typed in the boxes" );

			// Send a new code inside the wait: the same answer, no new code.
			$before = PendingRegistration::held( $email )['code']['hash'] ?? '';
			$early  = t145_step( $url, $wrong, 'resend' );
			$check( $words['sent'] === t145_notice( $early['body'] ) && ( PendingRegistration::held( $email )['code']['hash'] ?? '' ) === $before, "FR-006 [{$lang}] Send a new code inside the 60-second wait answers as sent and sends nothing" );
			$check( 1 === preg_match( '/data-mizzey-wait="(\d+)"/', $early['body'], $w ) && (int) $w[1] >= 55 && (int) $w[1] <= 60, "FR-006 [{$lang}] the wait restarts ({$w[1]})" );
			// After the wait: a new code goes, the earlier no longer works.
			EmailCode::forgetAddress( $email );
			t145_plant( $email, array( 'sent' => EmailCode::now() - 61 ) );
			$before = PendingRegistration::held( $email )['code']['hash'] ?? '';
			$later  = t145_step( $url, $early, 'resend' );
			$check( $words['sent'] === t145_notice( $later['body'] ) && ( PendingRegistration::held( $email )['code']['hash'] ?? '' ) !== $before, "FR-006 [{$lang}] Send a new code after the wait sends a new one" );

			// An expired code: its state, and Confirm waits.
			$earlier = t145_plant( $email, array( 'until' => EmailCode::now() - 1 ) );
			$expired = t145_http( 'GET', $url, array(), $later['cookies'] );
			$check( $words['expired'] === t145_notice( $expired['body'] ) && 1 === preg_match( '/<button(?=[^>]*value="confirm")(?=[^>]*\sdisabled)[^>]*>/', $expired['body'] ) && 1 === preg_match( '/<button[^>]*value="resend"/', $expired['body'] ), "FR-006 [{$lang}] an expired code shows its state, Confirm waits and a new code can be asked for at once" );

			// Use a different email: the hold ends, the form comes back with the values, never the password.
			$back = t145_step( $url, $expired, 'cancel' );
			$check( null === PendingRegistration::held( $email ) && ! t145_on_step( $back['body'] ) && false !== strpos( $back['body'], 'value="' . esc_attr( $email ) . '"' ) && 1 !== preg_match( '/<input[^>]*type="password"[^>]*value="[^"]+"/', $back['body'] ), "FR-006 [{$lang}] Use a different email ends the hold and returns to the form with the values kept, not the password" );
			$check( false === strpos( $back['body'], 'reg_billing_phone' ) && false === strpos( $back['body'], 'reg_mizzey_name' ) && 1 === preg_match( '/<input[^>]*name="' . preg_quote( MarketingConsent::FIELD, '/' ) . '"[^>]*checked/', $back['body'] ), "FR-006 [{$lang}] Use a different email (board) returns the news box as it was typed, and the form asks no name or phone" );
			$check( 1 === preg_match( '/<input[^>]*name="' . CompleteProfile::FIRST . '"[^>]*value="Nour"|value="Nour"[^>]*name="' . CompleteProfile::FIRST . '"/', $back['body'] ) && 1 === preg_match( '/<input[^>]*name="' . CompleteProfile::LAST . '"[^>]*value="Hassan"|value="Hassan"[^>]*name="' . CompleteProfile::LAST . '"/', $back['body'] ), "FR-006 [{$lang}] Use a different email gives back the first and last name typed (the owner's ruling of 19 December 2026)" );
			$check( 1 === preg_match( '/tab=register/', $back['went'] ) && false !== strpos( $back['went'], rawurlencode( $return ) ), "[{$lang}] it returns to the Create an account tab, keeping the return address" );
			// Started again inside the wait, the new hold has no code yet: the earlier code finds nothing, shown as expired.
			$again   = t145_register( $lang, $email, 'Nour Hassan', $return, $back['cookies'] );
			$stale   = t145_step( $again['went'], $again, 'confirm', $earlier );
			$check( t145_on_step( $stale['body'] ) && $words['expired'] === t145_notice( $stale['body'] ) && 'expired' === t145_state( $stale['body'], 'data-mizzey-code-state' ) && ! sign_in_account_exists( $email ), "FR-006 [{$lang}] after Use a different email and a new start inside the wait, the earlier code shows the expired state and creates nothing (" . t145_notice( $stale['body'] ) . ')' );
			PendingRegistration::forget( $email );

			// Five wrong codes: the 15-minute lock with the time left.
			$email = $fresh( $lang . '-lock' );
			$step  = t145_register( $lang, $email, 'Nour Hassan', $return );
			$url   = $step['went'];
			$code  = t145_plant( $email );
			$page  = $step;
			for ( $i = 0; $i < EmailCode::TRIES; $i++ ) {
				$page = t145_step( $url, $page, 'confirm', '000000' === $code ? '111111' : '000000' );
			}
			$check( 'locked' === t145_state( $page['body'], 'data-mizzey-code-state' ) && (int) t145_state( $page['body'], 'data-mizzey-code-lock' ) > 840 && (int) t145_state( $page['body'], 'data-mizzey-code-lock' ) <= 900, "FR-004 [{$lang}] the locked state and its seconds are marked for the script" );
			$check( 0 === strpos( t145_notice( $page['body'] ), $words['locked'] ) && 1 === preg_match( '/<span dir="ltr"[^>]*>1[45]:\d\d<\/span>/', $page['body'] ) && 1 === preg_match( '/<button(?=[^>]*value="confirm")(?=[^>]*\sdisabled)[^>]*>/', $page['body'] ) && 1 !== preg_match( '/<button[^>]*value="resend"/', $page['body'] ), "FR-006 [{$lang}] five wrong codes lock the step for 15 minutes, with the time left and no new code (" . t145_notice( $page['body'] ) . ')' );
			$right = t145_step( $url, $page, 'confirm', $code );
			$check( ! sign_in_account_exists( $email ), "FR-006 [{$lang}] while locked, even the right code creates nothing" );

			// The right code, posted as the page without script posts it: the verified customer, signed in, then the
			// confirmed moment once, leading to the return address.
			$email = $fresh( $lang . '-ok' );
			$shop  = t145_http( 'GET', add_query_arg( array( 'add-to-cart' => $product->get_id(), 'quantity' => 1 ), home_url( '/' ) ), array(), array() );
			$check( [] !== array_intersect( $serum, t145_cart( $shop['cookies'] ) ), "[{$lang}] the guest has the serum in the cart before registering" );
			$step  = t145_register( $lang, $email, 'Nour Hassan', $return, $shop['cookies'] );
			$url   = $step['went'];
			$code  = t145_plant( $email );
			// Another browser registering the same address while it is held is shown a step too, which nothing can confirm.
			$other = t145_register( $lang, $email, 'Someone Else', $return );
			$check( t145_on_step( $other['body'] ) && false !== strpos( $other['body'], CodeStep::mask( $email ) ), "FR-001 [{$lang}] another browser registering the held address is shown the same step, which tells it nothing" );
			$theirs = t145_step( $other['went'], $other, 'confirm', $code );
			$check( ! sign_in_account_exists( $email ) && null !== PendingRegistration::held( $email ) && $words['expired'] === t145_notice( $theirs['body'] ) && ! sign_in_has_session( $theirs ), "FR-001 [{$lang}] even the right code from that browser creates nothing, signs nobody in and leaves the hold (" . t145_notice( $theirs['body'] ) . ')' );
			$done  = t145_step( $url, $step, 'confirm', $code );
			$user  = get_user_by( 'email', $email );
			if ( $user ) {
				$s->track_user( (int) $user->ID );
			}
			$check( false !== $user && VerificationOnRegistration::verified( (int) $user->ID ) && 'Nour Hassan' === trim( $user->first_name . ' ' . $user->last_name ) && 'Nour' === (string) get_user_meta( (int) $user->ID, 'billing_first_name', true ) && 'Hassan' === (string) get_user_meta( (int) $user->ID, 'billing_last_name', true ) && null === PendingRegistration::held( $email ), "FR-002 [{$lang}] the right code creates the verified customer from the held values, with the names typed on Create an account (not the other browser's) as account and billing names (the owner's ruling of 19 December 2026)" );
			$check( sign_in_has_session( $done ), "FR-002 [{$lang}] and signs them in" );
			$check( false !== $user && [] !== array_intersect( $serum, t145_cart( $done['cookies'] ) ), "FR-002 [{$lang}] the guest's cart comes into the account, as at every sign-in (" . implode( ',', t145_cart( $done['cookies'] ) ) . ' / ' . implode( ',', $serum ) . ')' );
			// The confirmed moment leads on through Complete your profile, which carries the return address (13 December 2026).
			$onward = 1 === preg_match( '/<form[^>]*data-mizzey-profile-step.*?name="' . CompleteProfile::RETURN . '" value="([^"]*)"/s', $done['body'], $carried ) ? html_entity_decode( $carried[1] ) : '';
			$check( false !== strpos( $done['body'], $words['ready'] ) && $return === $onward && false !== strpos( $done['body'], 'data-mizzey-confirmed' ), "FR-002 [{$lang}] the confirmed moment is shown, leading to the address the shopper was going to ({$onward})" );
			$after = t145_http( 'GET', $account, array(), $done['cookies'] );
			$check( false === strpos( $after['body'], 'data-mizzey-confirmed' ), "FR-002 [{$lang}] the confirmed moment is shown once" );
			$replay = t145_step( $url, $step, 'confirm', $code );
			$check( false === strpos( $replay['body'], $words['ready'] ) && ! sign_in_has_session( $replay ), "[{$lang}] the same code a second time from the first page signs nobody in" );
		}

		// The step's three buttons check the form's nonce, tied to this browser's session: a missing one or another
		// browser's changes nothing (FR-006).
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$email   = $fresh( 'en-csrf' );
		$step    = t145_register( 'en', $email, 'Nour Hassan', $return );
		$url     = $step['went'];
		$code    = t145_plant( $email );
		$other   = t145_register( 'en', $fresh( 'en-csrf-other' ), 'Someone Else', $return );
		$foreign = two_factor_field( $other['body'], CodeStep::NONCE );
		$check( t145_on_step( $step['body'] ) && t145_on_step( $other['body'] ) && '' !== $foreign && $foreign !== two_factor_field( $step['body'], CodeStep::NONCE ), 'FR-006 two browsers on the step carry nonces of their own' );
		foreach ( array( 'confirm', 'resend', 'cancel' ) as $do ) {
			foreach ( array( 'missing' => '', 'foreign' => $foreign ) as $kind => $nonce ) {
				$before = (string) wp_json_encode( PendingRegistration::held( $email ) );
				$forged = t145_forged( $url, $step, $do, $code, $nonce );
				$check( (string) wp_json_encode( PendingRegistration::held( $email ) ) === $before && ! sign_in_account_exists( $email ) && t145_on_step( $forged['body'] ), "FR-006 {$do} with a {$kind} nonce changes nothing: the hold is as it was, no account, still on the step" );
			}
		}

		// The step is kept under this browser's session id: a copy of the session opened by its cart token
		// (WooCommerce's ?session=) does not carry the step, and the first browser keeps it (FR-001).
		$token = CartTokenUtils::get_cart_token( t145_customer( $step['cookies'] ) );
		$copy  = t145_http( 'GET', add_query_arg( 'session', $token, $url ), array(), array() );
		$check( '' !== t145_customer( $step['cookies'] ) && ! t145_on_step( $copy['body'] ) && false === strpos( $copy['body'], CodeStep::mask( $email ) ), 'FR-001 a browser opening the step with the cart token of the first sees the form, not the step' );
		$mine = t145_http( 'GET', $url, array(), $step['cookies'] );
		$check( t145_on_step( $mine['body'] ) && null !== PendingRegistration::held( $email ), 'FR-001 the first browser still has its step' );

		// The address limit holds the first code back: the hold is still made, with no code, and a code can be
		// sent once the limit clears (FR-001, FR-004).
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$email = $fresh( 'en-limited' );
		t145_limit_address( $email );
		$step = t145_register( 'en', $email, 'Nour Hassan', $return );
		$hold = PendingRegistration::held( $email );
		$check( t145_on_step( $step['body'] ) && is_array( $hold ) && null === ( $hold['code'] ?? null ) && ! sign_in_account_exists( $email ), 'FR-001 a registration whose code the address limit holds back is still held, with no code, and shows the step' );
		EmailCode::forgetAddress( $email );
		t145_step( $step['went'], $step, 'resend' );
		$check( is_array( PendingRegistration::held( $email )['code'] ?? null ), 'FR-004 once the limit clears, Send a new code sends one to that hold' );

		// The same address typed with capitals in the same browser is still this browser's step.
		$email = $fresh( 'en-case' );
		$step  = t145_register( 'en', $email, 'Nour Hassan', $return );
		$caps  = t145_register( 'en', ucfirst( $email ), 'Nour Hassan', $return, $step['cookies'] );
		$code  = t145_plant( $email );
		$done  = t145_step( $caps['went'], $caps, 'confirm', $code );
		$user  = get_user_by( 'email', $email );
		if ( $user ) {
			$s->track_user( (int) $user->ID );
		}
		$check( t145_on_step( $caps['body'] ) && false !== $user && sign_in_has_session( $done ), 'FR-001 the address typed again with capitals in the same browser keeps its step, and the code creates the account (' . t145_notice( $done['body'] ) . ')' );

		// An address that has an account: WooCommerce's answer, as before (no hold).
		$email = $fresh( 'exists' );
		$made  = wc_create_new_customer( $email, '', 'Pw1-' . wp_generate_password( 18, false ) );
		if ( ! is_wp_error( $made ) ) {
			$s->track_user( (int) $made );
		}
		$taken = t145_register( 'en', $email, 'Nour Hassan', '' );
		$check( ! t145_on_step( $taken['body'] ) && null === PendingRegistration::held( $email ) && false !== strpos( $taken['body'], 'An account already uses this email address.' ), 'FR-001 an address that has an account is refused as before, with no hold' );

		// In place (specs/068 slices 3 and 4, the owner's rule of 7 December 2026): the same forms sent as account.js sends
		// them, marked in place, answer JSON with the card the full page would show; the same handlers, nonces and limits.
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$account  = sign_in_account_url( 'en' );
		$email    = $fresh( 'en-place' );
		$password = 'Pw1-' . wp_generate_password( 18, false );
		$tab      = sign_in_in_place( 'GET', add_query_arg( 'tab', 'register', $account ), array(), array() );
		$check( 200 === $tab['status'] && false !== strpos( t145_card( $tab ), 'data-mizzey-auth-form="register"' ) && t145_json_headers( $tab ) && add_query_arg( 'tab', 'register', $account ) === ( $tab['json']['address'] ?? '' ), 'In place: the account page asked for in place answers JSON {kind, html, notice, focus, address} with the card, never stored, not sniffed, no CORS header (' . ( $tab['headers']['cache-control'] ?? '' ) . ')' );
		$plain = t145_http( 'GET', add_query_arg( 'tab', 'register', $account ), array(), array() );
		$check( 200 === $plain['status'] && false !== strpos( $plain['body'], '<html' ) && null === json_decode( $plain['body'], true ), 'In place: the same address without the marks is the full page, as before' );
		$fields = t145_fields( $account, t145_card( $tab ), $email, 'Nour Hassan', $return, $password );
		$step   = sign_in_in_place( 'POST', $account, $fields, $tab['cookies'] );
		$html   = t145_card( $step );
		$check( t145_on_step( $html ) && false !== strpos( $html, 'Check your email' ) && null !== PendingRegistration::held( $email ) && ! sign_in_account_exists( $email ) && t145_json_headers( $step ), 'In place: Create an account answers the code step as JSON, the registration held and no account (' . ( $step['json']['kind'] ?? $step['status'] ) . ')' );
		$url = (string) ( $step['json']['address'] ?? '' );
		$check( '' !== $url && $url !== $account && t145_on_step( t145_http( 'GET', $url, array(), $step['cookies'] )['body'] ) && '' !== ( $step['json']['focus'] ?? '' ), "In place: the answer gives the step's own address, which the full page opens too, and what takes the focus ({$url}, " . ( $step['json']['focus'] ?? '' ) . ')' );
		$code  = t145_plant( $email );
		$wrong = sign_in_in_place( 'POST', $url, t145_code_fields( $html, 'confirm', '000000' === $code ? '111111' : '000000' ), $step['cookies'] );
		$check( 'That code is not right. You have 4 tries left.' === ( $wrong['json']['notice'] ?? '' ) && false !== strpos( t145_card( $wrong ), 'mizzey-code--wrong' ) && t145_notice( t145_card( $wrong ) ) === $wrong['json']['notice'] && ! sign_in_account_exists( $email ), 'In place: a wrong code answers the wrong state with the tries left, as the page does (' . ( $wrong['json']['notice'] ?? '' ) . ', focus ' . ( $wrong['json']['focus'] ?? '' ) . ')' );
		$hold = PendingRegistration::held( $email );
		$leak = array_filter( array( $code, $password, (string) ( $hold['code']['hash'] ?? '' ), (string) ( $hold['token'] ?? '' ), (string) ( $hold['password'] ?? '' ), $fields['mizzey_signup_token'] ) );
		$check( array() === array_filter( $leak, static fn ( $secret ) => false !== strpos( $wrong['body'] . $step['body'], $secret ) || false !== strpos( $wrong['body'] . $step['body'], (string) wp_json_encode( $secret ) ) ), 'In place: no answer carries the code, its hash, the password, its hash or a token (' . count( $leak ) . ' secrets looked for)' );
		$before = (string) wp_json_encode( PendingRegistration::held( $email ) );
		$resend = sign_in_in_place( 'POST', $url, t145_code_fields( t145_card( $wrong ), 'resend' ), $wrong['cookies'] );
		$check( 'We sent a new code. The earlier code no longer works.' === ( $resend['json']['notice'] ?? '' ) && (string) wp_json_encode( PendingRegistration::held( $email ) ) === $before, 'In place: Send a new code inside the wait answers as sent and sends nothing, as the page does' );
		// The nonce is still required, and a request from another site is refused before anything runs.
		foreach ( array( 'missing' => '', 'foreign' => $foreign ) as $kind => $nonce ) {
			$forged = t145_code_fields( t145_card( $resend ), 'confirm', $code );
			$forged[ CodeStep::NONCE ] = $nonce;
			$sent = sign_in_in_place( 'POST', $url, $forged, $resend['cookies'] );
			$check( (string) wp_json_encode( PendingRegistration::held( $email ) ) === $before && ! sign_in_account_exists( $email ) && t145_on_step( t145_card( $sent ) ), "In place: Confirm with a {$kind} nonce changes nothing and answers the step" );
		}
		foreach ( array( 'Origin' => array( 'Origin' => 'https://elsewhere.example' ), 'Sec-Fetch-Site' => array( 'Sec-Fetch-Site' => 'cross-site' ) ) as $kind => $from ) {
			$refused = sign_in_in_place( 'POST', $url, t145_code_fields( t145_card( $resend ), 'confirm', $code ), $resend['cookies'], $from );
			$check( 403 === $refused['status'] && array( 'kind' => 'refused' ) === $refused['json'] && t145_json_headers( $refused ) && ! sign_in_account_exists( $email ) && null !== PendingRegistration::held( $email ), "In place: a request from another site ({$kind}) is refused with 403 before any handler: no account, the hold kept" );
		}
		$own = sign_in_in_place( 'GET', $url, array(), $resend['cookies'], array( 'Origin' => untrailingslashit( home_url() ) ) );
		$check( t145_on_step( t145_card( $own ) ), "In place: the site's own Origin is answered" );
		// Use a different email, then the right code: the confirmed moment, in place.
		$back = sign_in_in_place( 'POST', $url, t145_code_fields( t145_card( $resend ), 'cancel' ), $resend['cookies'] );
		$check( null === PendingRegistration::held( $email ) && false !== strpos( t145_card( $back ), 'data-mizzey-auth-form="register"' ) && false !== strpos( t145_card( $back ), 'value="' . esc_attr( $email ) . '"' ) && false !== strpos( (string) ( $back['json']['address'] ?? '' ), 'tab=register' ), 'In place: Use a different email answers the form with the values kept, at the Create an account address' );
		$tab    = sign_in_in_place( 'GET', add_query_arg( 'tab', 'register', $account ), array(), $back['cookies'] );
		EmailCode::forgetAddress( $email );
		$step   = sign_in_in_place( 'POST', $account, t145_fields( $account, t145_card( $tab ), $email, 'Nour Hassan', $return ), $tab['cookies'] );
		$url    = (string) ( $step['json']['address'] ?? '' );
		$code   = t145_plant( $email );
		$done   = sign_in_in_place( 'POST', $url, t145_code_fields( t145_card( $step ), 'confirm', $code ), $step['cookies'] );
		$user   = get_user_by( 'email', $email );
		if ( $user ) {
			$s->track_user( (int) $user->ID );
		}
		$check( false !== $user && VerificationOnRegistration::verified( (int) $user->ID ) && sign_in_has_session( $done ) && false !== strpos( t145_card( $done ), 'data-mizzey-confirmed' ) && false !== strpos( t145_card( $done ), 'Your account is ready' ) && '#' . CompleteProfile::PHONE === ( $done['json']['focus'] ?? '' ), 'In place: the right code creates the verified customer, signs them in and answers the confirmed moment, the phone of Complete your profile taking the focus, the names having been given on Create an account (the owner\'s ruling of 19 December 2026; ' . ( $done['json']['kind'] ?? $done['status'] ) . ' ' . ( $done['json']['focus'] ?? '' ) . ')' );
		$next = sign_in_in_place( 'GET', $account, array(), $done['cookies'] );
		$check( 'navigate' === ( $next['json']['kind'] ?? '' ) && ! isset( $next['json']['html'] ), 'In place: once shown, a signed-in account page answers only the address to open' );
		// The owner's ruling of 7 December 2026: the header's account link swaps at the confirmed moment, from the answer.
		$header = is_array( $done['json']['header'] ?? null ) ? $done['json']['header'] : array();
		$check(
			1 === preg_match( '/^<(a|button)\b[^>]*\bmizzey-header__account\b/', (string) ( $header['account'] ?? '' ) ) && ( ! isset( $header['tabbar'] ) || 1 === preg_match( '/^<a\b[^>]*\bmizzey-tabbar__account\b/', (string) $header['tabbar'] ) ),
			'In place: the confirmed moment carries the header\'s signed-in account link (header.account) for account.js to swap in' . ( isset( $header['tabbar'] ) ? ', and the tab bar\'s Account item' : '' )
		);
		$check( ! isset( $refused['json']['header'] ) && ! isset( $step['json']['header'] ), 'In place: an answer that signs nobody in carries no header part' );
		// The consent record (the owner's ruling of 7 December 2026, item 3): when, and which version of each policy.
		$consent = $user ? get_user_meta( (int) $user->ID, RegistrationForm::CONSENT_META, true ) : null;
		$check(
			is_array( $consent ) && array( 'at', 'privacy', 'terms' ) === ( static function ( array $k ): array { sort( $k ); return $k; } )( array_keys( $consent ) )
				&& false !== strtotime( (string) $consent['at'] ) && abs( time() - (int) strtotime( (string) $consent['at'] ) ) < 3600
				&& ( '' === $consent['privacy'] || 1 === preg_match( '/^\d+@\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $consent['privacy'] ) ) && ( '' === $consent['terms'] || 1 === preg_match( '/^\d+@\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', (string) $consent['terms'] ) ),
			'The account keeps the consent given at registration (' . RegistrationForm::CONSENT_META . '): the time and each policy\'s version (' . wp_json_encode( $consent ) . ')'
		);

		// Create account asks no name and no phone (the owner's ruling of 13 December 2026, item 1): a request that posts them
		// anyway has them ignored, so the account is made without either; Complete your profile asks them (t149).
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$holder = t145_phone( 'holder-' . wp_generate_password( 8, false ) );
		if ( $user ) {
			// A number the account holds, for the lookup-limit check below.
			update_user_meta( (int) $user->ID, 'billing_phone', $holder );
		}
		$extra = $fresh( 'extras' );
		$form  = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$sent  = t145_follow( 'POST', $account, array( PhoneSignIn::FIELD => $holder, 'mizzey_name' => 'Nour Hassan' ) + t145_fields( $account, $form['body'], $extra, 'Nour Hassan', $return ), $form['cookies'] );
		$code  = t145_plant( $extra );
		$made  = '' !== $code ? t145_step( (string) $sent['went'], $sent, 'confirm', $code ) : $sent;
		$extra_user = get_user_by( 'email', $extra );
		if ( $extra_user ) {
			$s->track_user( (int) $extra_user->ID );
		}
		$check(
			false !== $extra_user && 'Nour Hassan' === trim( $extra_user->first_name . ' ' . $extra_user->last_name ) && '' === (string) get_user_meta( (int) $extra_user->ID, 'billing_phone', true ) && PhoneSignIn::holder( $holder ) !== (int) $extra_user->ID,
			'A phone number (and the old single name field) posted with Create account are ignored: the account keeps only the first and last name, and the number stays with its holder'
		);
		PendingRegistration::forget( $extra );
		// The password rule (the owner's ruling of 13 December 2026, item 6): ten characters and a zxcvbn score of 3, the
		// email and "mizzey" counted against it, no composition rule. A refusal holds nothing and makes no account.
		$refusals = array(
			'a password under ten characters'                       => array( 'Ab1!xy', 'length' ),
			'a ten-character run of digits (score under 3)'          => array( '1234567890', 'weak' ),
			'a common phrase (score under 3)'                        => array( 'password123', 'weak' ),
			// zxcvbn itself scores "mizzey2026!!" 3 with the word counted against it (1.0001e8 guesses), so the browser's
			// meter calls it Good; one character shorter it scores 2 and is refused.
			'the word mizzey with digits'                            => array( 'mizzey2026!', 'weak' ),
		);
		foreach ( $refusals as $label => [ $bad, $kind ] ) {
			$weakling = $fresh( 'weak' );
			$form     = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
			$weak     = two_factor_http( 'POST', $account, t145_fields( $account, $form['body'], $weakling, 'Nour Hassan', $return, $bad ), $form['cookies'] );
			$check(
				'' === $weak['location'] && null === PendingRegistration::held( $weakling ) && ! sign_in_account_exists( $weakling )
					&& 1 === preg_match( '/<span class="mizzey-field__message" id="reg_password-message">.*?' . preg_quote( esc_html( \MizzeySite\Accounts\PasswordRules::message( $kind ) ), '/' ) . '/s', $weak['body'] ),
				"The password rule refuses {$label} under the password field, with nothing held and no account"
			);
		}
		$own_email = $fresh( 'own-email' );
		$form      = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$own       = two_factor_http( 'POST', $account, t145_fields( $account, $form['body'], $own_email, 'Nour Hassan', $return, strstr( $own_email, '@', true ) . '2026' ), $form['cookies'] );
		$check( '' === $own['location'] && null === PendingRegistration::held( $own_email ) && ! sign_in_account_exists( $own_email ), 'The password rule counts the account\'s own email against the password: the part before the @ with a year is refused' );
		$phrase_email = $fresh( 'phrase' );
		$form         = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$phrase       = two_factor_http( 'POST', $account, t145_fields( $account, $form['body'], $phrase_email, 'Nour Hassan', $return, 'plum river sandal moon' ), $form['cookies'] );
		$check( '' !== $phrase['went'] && null !== PendingRegistration::held( $phrase_email ), 'No composition rule: a long phrase of plain lowercase words is accepted and held' );
		PendingRegistration::forget( $phrase_email );

		// The review's should-fix items (run E, 8 December 2026), in this process from a network address of the test's own.
		$was_address            = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.145';
		$net                    = (string) ( new \ReflectionMethod( EmailCode::class, 'network' ) )->invoke( null );
		EmailCode::forgetNetwork( $net );
		PasswordRules::forgetNetwork( $net );
		// Item 1: the phone-in-use answer is counted per network address, 10 in 15 minutes; the 11th reads as any invalid number.
		$answers = array();
		for ( $i = 1; $i <= EmailCode::PER_NETWORK + 1; $i++ ) {
			$probe     = PendingRegistration::hold( array( 'email' => $fresh( 'lookup-' . $i ), 'password' => 'Pw1-' . wp_generate_password( 18, false ), 'phone' => (string) $holder ) );
			$answers[] = $probe instanceof \WP_Error ? $probe->get_error_code() : 'held';
		}
		$check(
			'' !== $net && array_fill( 0, EmailCode::PER_NETWORK, 'mizzey_phone_in_use' ) === array_slice( $answers, 0, EmailCode::PER_NETWORK ) && 'mizzey_phone_invalid' === end( $answers ),
			'Review item 1: ten phone-in-use lookups from one network address are answered, the 11th gets the generic invalid-phone error (' . implode( ', ', array_unique( $answers ) ) . ')'
		);
		EmailCode::forgetNetwork( $net );
		PasswordRules::forgetNetwork( $net );
		// Item 2: past the network send limit, a refused request writes no hold row.
		$rows    = static function (): int {
			global $wpdb;
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( PendingRegistration::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};
		$network_key = ( new \ReflectionMethod( EmailCode::class, 'key' ) )->invoke( null, 'network', $net );
		for ( $i = 0; $i < EmailCode::PER_NETWORK; $i++ ) {
			WindowCounter::raise( $network_key, EmailCode::now(), EmailCode::NETWORK_WINDOW );
		}
		$before  = $rows();
		$spent   = $fresh( 'network-spent' );
		$refused = PendingRegistration::hold( array( 'email' => $spent, 'password' => 'Pw1-' . wp_generate_password( 18, false ) ) );
		$check( is_string( $refused ) && $before === $rows() && null === PendingRegistration::held( $spent ), "Review item 2: past the network send limit the request is answered as held, and the hold rows stay {$before} (now " . $rows() . ')' );
		EmailCode::forgetNetwork( $net );
		PasswordRules::forgetNetwork( $net );
		if ( null === $was_address ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $was_address;
		}

		// Item 4 (two pending sign-ups with one number) is gone with the phone field: Create account holds no number.

		// Item 6: a code step with no hold it owns never says "sent": Send a new code shows the expired state and the button.
		foreach ( $networks as $network ) {
			EmailCode::forgetNetwork( $network );
			PasswordRules::forgetNetwork( $network );
		}
		$orphan = $fresh( 'orphan' );
		$step   = t145_register( 'en', $orphan, 'Nour Hassan', $return );
		PendingRegistration::forget( $orphan );
		$again  = t145_step( (string) $step['went'], $step, 'resend' );
		$check(
			'This code has expired. A code works for 10 minutes.' === t145_notice( $again['body'] ) && false === strpos( $again['body'], 'We sent a new code' ) && 1 === preg_match( '/<button[^>]*value="resend"/', $again['body'] ),
			'Review item 6: Send a new code with no hold this browser owns shows the expired state with Send a new code, never "sent" ("' . t145_notice( $again['body'] ) . '")'
		);

		// A hold with no code (a limit held it back) lives an hour; one with a code lives 24 hours; the sweep removes them then.
		$swept = array();
		foreach ( array( 'bare-old' => array( 3700, false ), 'bare-new' => array( 60, false ), 'coded-old' => array( 3700, true ) ) as $label => [ $age, $coded ] ) {
			$address            = $fresh( 'sweep-' . $label );
			$hold               = array( 'email' => $address, 'created' => EmailCode::now() - $age, 'token' => hash( 'sha256', 'x' ), 'code' => $coded ? EmailCode::issue( PendingRegistration::PURPOSE, $address )[0] : null );
			( new \ReflectionMethod( PendingRegistration::class, 'write' ) )->invoke( null, $address, $hold );
			$swept[ $label ] = $address;
		}
		PendingRegistration::sweep();
		$check( null === PendingRegistration::held( $swept['bare-old'] ) && null !== PendingRegistration::held( $swept['bare-new'] ) && null !== PendingRegistration::held( $swept['coded-old'] ), 'A hold with no code is swept after an hour; a newer one, and one with a code, are kept' );

		return $ok;
	}
);
