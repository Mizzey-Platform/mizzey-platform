<?php
/**
 * t163, Complete your profile, the step after a new account is made (the owner's ruling of 13 December 2026, item 2;
 * specs/068 AC-4, FR-008): the first and last name are required (the ruling of 14 December 2026), so Save and
 * continue and Skip for now are refused under each empty name field, in place and without script, while an account made
 * before the rule still opens My account; Save and continue keeps the names and the mobile number; Skip for now keeps
 * the typed name and never the number; a number another account signs in with is refused with one sentence and nothing is saved;
 * the step's own limit, its nonce and the origin check hold; and the return address the shopper began on (the checkout,
 * Orders) is followed by both buttons, while an address on another site, or the shop, leads to My account. Over HTTP.
 * Every user it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\Profile;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** Clears the code requests counted for the scenario's network addresses. */
function t163_fresh_network(): void {
	foreach ( array( '127.0.0.1', '::1' ) as $network ) {
		EmailCode::forgetNetwork( $network );
		PasswordRules::forgetNetwork( $network );
	}
}

/**
 * Makes an account through Create an account and its code step, and answers the confirmed page: its cookies (signed in),
 * its body (with the step's nonce and return field) and the user. Create an account asks both names (the owner's ruling
 * of 19 December 2026); `$named = false` empties them in the hold before the code is confirmed, which stands for an
 * account with no name (made before the change, or by Google with none), the case the step still asks the names for.
 *
 * @return array{page: array, user: ?\WP_User}
 */
function t163_account( string $account, string $email, string $return, bool $named = true ): array {
	$form = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
	$held = two_factor_http(
		'POST',
		$account,
		array(
			CompleteProfile::FIRST       => 'Nour',
			CompleteProfile::LAST        => 'Hassan',
			'email'                      => $email,
			'password'                   => 'Pw1-' . wp_generate_password( 18, false ),
			RegistrationForm::TERMS      => 'yes',
			'redirect'                   => $return,
			'woocommerce-register-nonce' => two_factor_field( $form['body'], 'woocommerce-register-nonce' ),
			'_wp_http_referer'           => wp_parse_url( $account, PHP_URL_PATH ),
			'register'                   => 'Register',
			'mizzey_signup_token'        => SignupCheck::issue( 'account', time() - 10 ),
			'mizzey_signup_extra'        => '',
		),
		$form['cookies']
	);
	if ( '' === $held['location'] || null === PendingRegistration::held( $email ) ) {
		return array( 'page' => $held, 'user' => null );
	}
	$step = two_factor_http( 'GET', $held['location'], array(), $held['cookies'] );
	$hold = PendingRegistration::held( $email );
	[ $record, $code ] = EmailCode::issue( PendingRegistration::PURPOSE, $email );
	$hold['code']      = $record;
	if ( ! $named ) {
		$hold['first_name'] = '';
		$hold['last_name']  = '';
	}
	( new \ReflectionMethod( PendingRegistration::class, 'write' ) )->invoke( null, $email, $hold );
	$done = two_factor_http( 'POST', $held['location'], array( CodeStep::DO => 'confirm', CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field( $step['body'], CodeStep::NONCE ) ), $step['cookies'] );
	$page = '' !== $done['location'] ? two_factor_http( 'GET', $done['location'], array(), $done['cookies'] ) : $done;
	return array( 'page' => $page, 'user' => get_user_by( 'email', $email ) ?: null );
}

/** One post of the step, with the nonce of the page given. */
function t163_post( string $account, array $page, array $fields, array $headers = array(), bool $in_place = false ): array {
	$fields += array( CompleteProfile::NONCE => two_factor_field( $page['body'], CompleteProfile::NONCE ), CompleteProfile::CHOICE => 'save' );
	return $in_place
		? sign_in_in_place( 'POST', $account, $fields, $page['cookies'], $headers )
		: two_factor_http( 'POST', $account, $fields, $page['cookies'], $headers );
}

/** The words of the account toast a page shows on arrival (Save and continue's answer), or null. */
function t163_toast( string $body ): ?string {
	return 1 === preg_match( '/class="mizzey-account-toasts"[^>]*>\s*<div class="mizzey-notice\b.*?class="mizzey-notice__text"[^>]*>([^<]*)</s', $body, $m ) ? html_entity_decode( $m[1], ENT_QUOTES ) : null;
}

/** How often the words appear outside the account toast and its template: a WooCommerce notice would be one. */
function t163_elsewhere( string $body, string $words ): int {
	$rest = (string) preg_replace( '#<div class="mizzey-account-toasts".*?</template>#s', '', $body );
	return substr_count( $rest, esc_html( $words ) );
}

/** A saved value of the account, read fresh. */
function t163_meta( int $id, string $key ): string {
	clean_user_cache( $id );
	wp_cache_delete( $id, 'user_meta' );
	return (string) get_user_meta( $id, $key, true );
}

run(
	new Scenario( 't163-complete-profile', 'AUTH-01, AUTH-14 (specs/068 AC-4): Complete your profile, the step after Create an account' ),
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
		$tag      = 't163' . wp_rand( 1000, 9999 );
		$account  = sign_in_account_url( 'en' );
		$my       = (string) wc_get_page_permalink( 'myaccount' );
		$orders   = (string) wc_get_account_endpoint_url( 'orders' );
		$checkout = (string) wc_get_checkout_url();
		$shop     = (string) wc_get_page_permalink( 'shop' );
		$emails   = array();
		$made     = static function ( string $label, string $return = '', bool $named = true ) use ( &$emails, $account, $tag, $s ): array {
			t163_fresh_network();
			$email    = sign_in_email( $tag . '-' . $label );
			$emails[] = $email;
			$result   = t163_account( $account, $email, $return, $named );
			if ( $result['user'] ) {
				$s->track_user( (int) $result['user']->ID );
				$own = (int) get_user_meta( (int) $result['user']->ID, WelcomeDiscount::USER_META, true );
				if ( $own > 0 ) {
					$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
				}
			}
			return $result;
		};
		$s->on_finish( static function () use ( &$emails ) {
			foreach ( $emails as $email ) {
				PendingRegistration::forget( $email );
				EmailCode::forgetAddress( $email );
				sign_in_forget( array( $email ) );
			}
			t163_fresh_network();
		} );
		$phone = static fn ( string $seed ): string => '010' . str_pad( (string) ( crc32( $tag . $seed ) % 100000000 ), 8, '0', STR_PAD_LEFT );

		// The step on the confirmed moment: its fields, the nonce and the return it carries. The names came with Create an
		// account (the owner's ruling of 19 December 2026), so the step asks only the phone.
		$one  = $made( 'one', $orders );
		$user = $one['user'];
		$check(
			$user && 'Nour' === t163_meta( (int) $user->ID, 'first_name' ) && 'Hassan' === t163_meta( (int) $user->ID, 'last_name' ) && 'Nour' === t163_meta( (int) $user->ID, 'billing_first_name' ) && 'Hassan' === t163_meta( (int) $user->ID, 'billing_last_name' )
				&& '' !== two_factor_field( $one['page']['body'], CompleteProfile::NONCE ) && $orders === two_factor_field( $one['page']['body'], CompleteProfile::RETURN )
				&& false === strpos( $one['page']['body'], 'name="' . CompleteProfile::FIRST . '"' ) && false === strpos( $one['page']['body'], 'name="' . CompleteProfile::LAST . '"' ) && false !== strpos( $one['page']['body'], 'name="' . CompleteProfile::PHONE . '"' ) && false !== strpos( $one['page']['body'], 'value="skip"' )
				&& false !== strpos( $one['page']['body'], esc_html__( 'Add your phone number so the courier can reach you.', 'mizzey-site' ) ) && false === strpos( $one['page']['body'], esc_html__( 'Add your name. The phone number is optional.', 'mizzey-site' ) ),
			'a new account keeps the names typed on Create an account (account and billing), and its confirmed moment shows the step with only the phone, Skip for now and the return it began on (' . $one['page']['status'] . ')'
		);
		if ( ! $user ) {
			$s->note( 'FAIL  no account was made, the rest cannot run' );
			return false;
		}
		$id = (int) $user->ID;

		// Skip for now with nothing typed is not refused when the account has its names.
		$skip_named = t163_post( $account, $one['page'], array( CompleteProfile::CHOICE => 'skip', CompleteProfile::RETURN => $orders ), array(), true );
		$check( 'navigate' === ( $skip_named['json']['kind'] ?? '' ) && $orders === ( $skip_named['json']['address'] ?? '' ) && 'Nour' === t163_meta( $id, 'first_name' ), 'in place, Skip for now on an account with its names goes on, nothing asked (' . wp_json_encode( $skip_named['json'] ?? null ) . ')' );
		// Save and continue: a valid number is kept, and the shopper goes back to Orders. Names posted to a step that
		// does not ask them are ignored.
		$number = $phone( 'one' );
		$saved  = t163_post( $account, $one['page'], array( CompleteProfile::FIRST => 'Zed', CompleteProfile::LAST => 'Ali', CompleteProfile::PHONE => $number, CompleteProfile::RETURN => $orders ) );
		$check(
			'Nour' === t163_meta( $id, 'first_name' ) && 'Hassan' === t163_meta( $id, 'last_name' ) && PhoneSignIn::normalise( $number ) === PhoneSignIn::normalise( t163_meta( $id, 'billing_phone' ) ) && $orders === $saved['location'],
			'Save and continue keeps the number, leaves the names given at sign-up as they are, and leads back to Orders, the page the shopper began on (' . $saved['status'] . ' ' . $saved['location'] . ')'
		);
		// Item 5: on arrival the return page shows "Your profile is saved." in the store's toast, printed by the server so it
		// shows without script, once, and never as WooCommerce's notice box as well.
		$back  = two_factor_http( 'GET', $orders, array(), $one['page']['cookies'] );
		$again = two_factor_http( 'GET', $orders, array(), $one['page']['cookies'] );
		$check(
			CompleteProfile::savedMessage() === t163_toast( $back['body'] ) && 0 === t163_elsewhere( $back['body'], CompleteProfile::savedMessage() ) && null === t163_toast( $again['body'] ),
			'without script, the return page shows the saved toast once, and no WooCommerce notice with it (' . var_export( t163_toast( $back['body'] ), true ) . ', then ' . var_export( t163_toast( $again['body'] ), true ) . ')'
		);
		// The return through the step: the checkout, My account by default, never another site or the shop.
		$returns = array(
			'the checkout'         => array( $checkout, $checkout ),
			'nothing carried'      => array( '', $my ),
			'the shop'             => array( $shop, $my ),
			'another site'         => array( 'https://elsewhere.example/', $my ),
			'another site, tricky' => array( '//elsewhere.example/orders', $my ),
		);
		foreach ( $returns as $label => [ $carried, $expected ] ) {
			$go = t163_post( $account, $one['page'], array( CompleteProfile::CHOICE => 'skip', CompleteProfile::FIRST => 'Noor', CompleteProfile::LAST => 'Hassan', CompleteProfile::RETURN => $carried ) );
			$check( $expected === $go['location'], "Skip for now follows the return address: {$label} leads to {$expected} (" . $go['location'] . ')' );
		}
		$in = t163_post( $account, $one['page'], array( CompleteProfile::FIRST => 'Noor', CompleteProfile::LAST => 'Hassan', CompleteProfile::RETURN => $checkout ), array(), true );
		$check( 'navigate' === ( $in['json']['kind'] ?? '' ) && $checkout === ( $in['json']['address'] ?? '' ) && false !== strpos( $in['headers']['cache-control'] ?? '', 'no-store' ) && 'nosniff' === ( $in['headers']['x-content-type-options'] ?? '' ), 'in place, Save answers JSON with the checkout as the address to open, never stored and not sniffed' );

		// An account with no name still gets the required name fields (the owner's rulings of 14 and 19 December 2026).
		// The name is required (the owner's ruling of 14 December 2026, D-41; C1-Sign-Up-Flow 4): either button pressed with
		// a name field empty is refused with one sentence under each empty name field, the typed values kept, nothing saved,
		// and the phone not looked at yet. Skip cannot skip the name.
		$two      = $made( 'two', '', false );
		$two_id   = (int) $two['user']->ID;
		$nameless = array();
		foreach ( array( 'save', 'skip' ) as $choice ) {
			$nameless[ $choice ] = t163_post( $account, $two['page'], array( CompleteProfile::CHOICE => $choice, CompleteProfile::FIRST => '', CompleteProfile::LAST => '  ', CompleteProfile::PHONE => $phone( 'two' ) ), array(), true );
			$errors              = $nameless[ $choice ]['json']['errors'] ?? array();
			$check(
				'refused' === ( $nameless[ $choice ]['json']['kind'] ?? '' ) && array( CompleteProfile::FIRST => 'Enter your first name.', CompleteProfile::LAST => 'Enter your last name.' ) === $errors
					&& '' === t163_meta( $two_id, 'first_name' ) && '' === t163_meta( $two_id, 'last_name' ) && '' === t163_meta( $two_id, 'billing_phone' ),
				"in place, {$choice} with both names empty is refused with one sentence under each name field, no phone sentence, and nothing is saved (" . wp_json_encode( $errors ) . ')'
			);
		}
		$half = t163_post( $account, $two['page'], array( CompleteProfile::CHOICE => 'skip', CompleteProfile::FIRST => 'Zed' ), array(), true );
		$check(
			'refused' === ( $half['json']['kind'] ?? '' ) && array( CompleteProfile::LAST => 'Enter your last name.' ) === ( $half['json']['errors'] ?? array() ) && '' === t163_meta( $two_id, 'first_name' ),
			'Skip for now with only the first name is refused under the last name and saves nothing (' . wp_json_encode( $half['json']['errors'] ?? array() ) . ')'
		);
		$page_typed = $phone( 'two' );
		$page_nameless = t163_post( $account, $two['page'], array( CompleteProfile::CHOICE => 'skip', CompleteProfile::FIRST => '', CompleteProfile::LAST => '', CompleteProfile::PHONE => $page_typed ) );
		$body = $page_nameless['body'];
		$check(
			200 === $page_nameless['status'] && '' === $page_nameless['location'] && false !== strpos( $body, esc_html( 'Enter your first name.' ) ) && false !== strpos( $body, esc_html( 'Enter your last name.' ) )
				&& 1 === preg_match( '/<input[^>]*id="' . CompleteProfile::FIRST . '"[^>]*>/', $body, $first_input ) && false !== strpos( $first_input[0], 'aria-invalid="true"' ) && false !== strpos( $first_input[0], 'autofocus' ) && false !== strpos( $first_input[0], 'required' )
				&& 1 === preg_match( '/<input[^>]*id="' . CompleteProfile::LAST . '"[^>]*>/', $body, $last_input ) && false === strpos( $last_input[0], 'autofocus' ) && false !== strpos( $last_input[0], 'required' )
				&& false !== strpos( $body, 'value="' . esc_attr( \MizzeySite\Accounts\CustomerKey::national( $page_typed ) ) . '"' ) && '' === t163_meta( $two_id, 'first_name' ),
			'without script, Skip with no name prints the step again: the two sentences under the name fields, the first name marked and taking the focus, both names required, the typed phone kept, nothing saved (' . $page_nameless['status'] . ')'
		);
		$check(
			false !== strpos( $two['page']['body'], esc_html__( 'Add your name. The phone number is optional.', 'mizzey-site' ) ) && 1 === preg_match( '/<input[^>]*data-mizzey-phone[^>]*>/', $two['page']['body'] ) && false !== strpos( $two['page']['body'], 'placeholder="10 1234 5678"' ) && false !== strpos( $two['page']['body'], '>+20<' ),
			'the step reads "Add your name. The phone number is optional." and the phone is the +20 component with the drawn placeholder'
		);

		// specs/070 FR-011: a name past its longest length is refused under its field, in place and without script.
		$typed   = array( CompleteProfile::FIRST => str_repeat( 'n', RegistrationForm::NAME_MAX + 1 ), CompleteProfile::LAST => 'Ali' );
		$in      = t163_post( $account, $two['page'], $typed, array(), true );
		$without = t163_post( $account, $two['page'], $typed );
		$check(
			'refused' === ( $in['json']['kind'] ?? '' ) && array( CompleteProfile::FIRST => 'Use at most 100 characters.' ) === ( $in['json']['errors'] ?? array() )
				&& 200 === $without['status'] && false !== strpos( $without['body'], 'Use at most 100 characters.' ) && false !== strpos( $without['body'], 'value="' . $typed[ CompleteProfile::FIRST ] . '"' ) && '' === t163_meta( $two_id, 'first_name' ),
			'a first name of 101 characters is refused under its field and nothing is saved (' . wp_json_encode( $in['json']['errors'] ?? array() ) . ')'
		);

		// Skip keeps the typed name and never the number.
		$skip = t163_post( $account, $two['page'], array( CompleteProfile::CHOICE => 'skip', CompleteProfile::FIRST => '<b>Zed</b> ' . str_repeat( 'x', RegistrationForm::NAME_MAX - 4 ), CompleteProfile::LAST => 'Ali', CompleteProfile::PHONE => $phone( 'two' ) ) );
		$kept = t163_meta( (int) $two['user']->ID, 'first_name' );
		$check(
			0 === strpos( $kept, 'Zed x' ) && false === strpos( $kept, '<' ) && RegistrationForm::NAME_MAX === mb_strlen( $kept ) && '' === t163_meta( (int) $two['user']->ID, 'billing_phone' ) && $my === $skip['location'],
			'Skip for now keeps the typed name as plain text of up to ' . RegistrationForm::NAME_MAX . ' characters, never the phone, and opens My account ("' . $kept . '")'
		);

		// A number another account signs in with: one sentence under the field, the typed values kept, nothing saved.
		$three   = $made( 'three', '', false );
		$three_id = (int) $three['user']->ID;
		$refused = t163_post( $account, $three['page'], array( CompleteProfile::FIRST => 'Mona', CompleteProfile::LAST => 'Adel', CompleteProfile::PHONE => $number ) );
		$check(
			200 === $refused['status'] && '' === $refused['location'] && false !== strpos( $refused['body'], esc_html( CompleteProfile::takenMessage() ) ) && false !== strpos( $refused['body'], 'value="Mona"' )
				&& '' === t163_meta( $three_id, 'first_name' ) && '' === t163_meta( $three_id, 'billing_phone' ),
			'a number another account holds is refused with the drawn sentence, the page shows the typed name again and nothing is saved (' . $refused['status'] . ')'
		);
		$spelling = '+20' . substr( (string) PhoneSignIn::normalise( $number ), 1 );
		$other    = t163_post( $account, $three['page'], array( CompleteProfile::FIRST => 'Mona', CompleteProfile::LAST => 'Adel', CompleteProfile::PHONE => $spelling ), array(), true );
		$check( 'refused' === ( $other['json']['kind'] ?? '' ) && CompleteProfile::takenMessage() === ( $other['json']['errors'][ CompleteProfile::PHONE ] ?? '' ) && '' === t163_meta( $three_id, 'billing_phone' ), 'in place, the same number in the +20 spelling is refused as JSON with the sentence under the phone field' );
		$bad = t163_post( $account, $three['page'], array( CompleteProfile::FIRST => 'Mona', CompleteProfile::LAST => 'Adel', CompleteProfile::PHONE => '12345' ), array(), true );
		$check( 'refused' === ( $bad['json']['kind'] ?? '' ) && 'Enter the 10 digits after +20.' === ( $bad['json']['errors'][ CompleteProfile::PHONE ] ?? '' ), 'a number that is not an Egyptian mobile number is refused with the mobile number sentence' );

		// The step's own limit: past it nothing is saved and the answer says to wait (it answers 200 with the message, not 429).
		WindowCounter::write( 'profile_save_user_' . $three_id, Profile::LIMIT_ACCOUNT, time() + Profile::WINDOW );
		$s->on_finish( static function () use ( $three_id ) { WindowCounter::forget( 'profile_save_user_' . $three_id ); } );
		$limited = t163_post( $account, $three['page'], array( CompleteProfile::FIRST => 'Late', CompleteProfile::PHONE => $phone( 'three' ) ), array(), true );
		$check(
			'refused' === ( $limited['json']['kind'] ?? '' ) && CodeStep::noticeMessage( 'limited' ) === ( $limited['json']['errors']['form'] ?? '' ) && '' === t163_meta( $three_id, 'first_name' ) && '' === t163_meta( $three_id, 'billing_phone' ),
			'past the step\'s limit nothing is saved and the answer says to wait a few minutes (' . $limited['status'] . ')'
		);

		// Nonce, sign-in and origin.
		$four    = $made( 'four', '', false );
		$four_id = (int) $four['user']->ID;
		$no_nonce = two_factor_http( 'POST', $account, array( CompleteProfile::CHOICE => 'save', CompleteProfile::FIRST => 'Nope', CompleteProfile::NONCE => 'wrong' ), $four['page']['cookies'] );
		$check( '' === t163_meta( $four_id, 'first_name' ) && $my === $no_nonce['location'], 'a post with a wrong nonce saves nothing and opens My account (' . $no_nonce['status'] . ' ' . $no_nonce['location'] . ')' );
		$gone = two_factor_http( 'POST', $account, array( CompleteProfile::CHOICE => 'save', CompleteProfile::FIRST => 'Nope', CompleteProfile::NONCE => two_factor_field( $four['page']['body'], CompleteProfile::NONCE ) ) );
		$check( '' === t163_meta( $four_id, 'first_name' ), 'a post from a browser that is not signed in saves nothing (' . $gone['status'] . ')' );
		$elsewhere = t163_post( $account, $four['page'], array( CompleteProfile::FIRST => 'Nope' ), array( 'Origin' => 'https://elsewhere.example' ), true );
		$check( 403 === $elsewhere['status'] && array( 'kind' => 'refused' ) === $elsewhere['json'] && '' === t163_meta( $four_id, 'first_name' ), 'in place, a post from another site is refused with 403 and saves nothing' );
		$nonce_in_place = t163_post( $account, $four['page'], array( CompleteProfile::FIRST => 'Nope', CompleteProfile::NONCE => 'wrong' ), array(), true );
		$check( 'navigate' === ( $nonce_in_place['json']['kind'] ?? '' ) && $my === ( $nonce_in_place['json']['address'] ?? '' ) && '' === t163_meta( $four_id, 'first_name' ), 'in place, a wrong nonce opens My account and saves nothing' );

		// R2: the display name follows the saved name, and a nameless account never shows any part of its email.
		clean_user_cache( $id );
		$check( 'Nour Hassan' === get_userdata( $id )->display_name, 'the display name of an account made with its names is that name ("' . get_userdata( $id )->display_name . '")' );
		$four_user = get_userdata( $four_id );
		$local     = strtolower( (string) strtok( (string) $four_user->user_email, '@' ) );
		$home      = two_factor_http( 'GET', $my, array(), $four['page']['cookies'] );
		$named     = 1 === preg_match( '/class="mizzey-header__account-name"[^>]*>([^<]*)</', $home['body'], $head ) ? html_entity_decode( $head[1] ) : null;
		$tab       = 1 === preg_match( '/mizzey-tabbar__account\b.*?class="mizzey-tabbar__label"[^>]*>([^<]*)</s', $home['body'], $bar ) ? html_entity_decode( $bar[1] ) : null;
		$pieces    = array_filter( preg_split( '/[^a-z0-9]+/', $local ), static fn ( $p ) => strlen( $p ) >= 3 );
		$leaks     = static function ( ?string $text ) use ( $pieces ): bool {
			foreach ( $pieces as $piece ) {
				if ( null !== $text && false !== stripos( $text, $piece ) ) {
					return true;
				}
			}
			return false;
		};
		$check(
			200 === $home['status'] && 'Account' === $named && 'Account' === $tab && ! $leaks( $named ) && ! $leaks( $tab ),
			'a nameless account\'s header and tab bar read "Account" and hold no part of its email (' . var_export( $named, true ) . ', ' . var_export( $tab, true ) . ')'
		);
		$check( 'Mizzey customer' === \MizzeySite\Accounts\DisplayName::author( $four_user ), 'a nameless account\'s review author falls back to "Mizzey customer"' );

		// R8, now the required name (D-41): Save and continue with every field empty no longer goes on; it is refused under
		// the two name fields, and My account has no answer waiting for it.
		$empty = t163_post( $account, $four['page'], array( CompleteProfile::FIRST => '', CompleteProfile::LAST => '', CompleteProfile::PHONE => '' ), array(), true );
		$landed = two_factor_http( 'GET', $my, array(), $four['page']['cookies'] );
		$check(
			'refused' === ( $empty['json']['kind'] ?? '' ) && array( CompleteProfile::FIRST, CompleteProfile::LAST ) === array_keys( $empty['json']['errors'] ?? array() ) && null === t163_toast( $landed['body'] ),
			'Save and continue with every field empty is refused under the two name fields and leaves no toast for My account (' . wp_json_encode( $empty['json'] ?? null ) . ')'
		);
		// An account made before the rule, still without a name, keeps using My account: nothing locks it out.
		$check( 200 === $landed['status'] && false === strpos( $landed['body'], 'data-mizzey-profile-step' ) && '' === t163_meta( $four_id, 'first_name' ), 'a nameless account (made before the rule) opens My account as before, without the step (' . $landed['status'] . ')' );

		// R7: two new accounts post the same number at the same moment: exactly one keeps it.
		$five   = $made( 'five' );
		$six    = $made( 'six' );
		$shared = $phone( 'shared' );
		$cookie = static function ( array $jar ): string {
			$parts = array();
			foreach ( $jar as $c ) {
				$parts[] = ( $c instanceof \WP_Http_Cookie ? $c->name . '=' . $c->value : '' );
			}
			return implode( '; ', array_filter( $parts ) );
		};
		$requests = array();
		foreach ( array( $five, $six ) as $n => $made_one ) {
			$requests[ $n ] = array(
				'url'     => $account,
				'type'    => 'POST',
				'headers' => array( 'Cookie' => $cookie( $made_one['page']['cookies'] ) ),
				'data'    => array(
					CompleteProfile::NONCE  => two_factor_field( $made_one['page']['body'], CompleteProfile::NONCE ),
					CompleteProfile::CHOICE => 'save',
					CompleteProfile::FIRST  => 'Same',
					CompleteProfile::LAST   => 'Moment',
					CompleteProfile::PHONE  => $shared,
				),
			);
		}
		$answers = \WpOrg\Requests\Requests::request_multiple( $requests, array( 'timeout' => 30, 'follow_redirects' => false ) );
		$holders = 0;
		$refused = 0;
		$codes   = array();
		foreach ( array( $five, $six ) as $n => $made_one ) {
			$kept     = PhoneSignIn::normalise( $shared ) === PhoneSignIn::normalise( t163_meta( (int) $made_one['user']->ID, 'billing_phone' ) );
			$holders += $kept ? 1 : 0;
			$answer   = $answers[ $n ] ?? null;
			$codes[]  = $answer instanceof \WpOrg\Requests\Response ? (int) $answer->status_code : 0;
			$refused += ( ! $kept && $answer instanceof \WpOrg\Requests\Response && false !== strpos( (string) $answer->body, esc_html( CompleteProfile::takenMessage() ) ) ) ? 1 : 0;
		}
		$check(
			1 === $holders && 1 === $refused && ! in_array( 0, $codes, true ),
			'two new accounts posting the same number at once: exactly one keeps it and the other is answered with the taken-number sentence (' . $holders . ' kept it, ' . $refused . ' refused, statuses ' . implode( ' and ', $codes ) . ')'
		);

		// R7: the step in Arabic: an account made on the Arabic account page sees the step and its refusal in Arabic.
		$ar_account = sign_in_account_url( 'ar' );
		t163_fresh_network();
		$ar_email = sign_in_email( $tag . '-ar' );
		$emails[] = $ar_email;
		$ar       = t163_account( $ar_account, $ar_email, '', false );
		if ( $ar['user'] ) {
			$s->track_user( (int) $ar['user']->ID );
			$own = (int) get_user_meta( (int) $ar['user']->ID, WelcomeDiscount::USER_META, true );
			if ( $own > 0 ) {
				$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
			}
		}
		$ar_refused = $ar['user'] ? t163_post( $ar_account, $ar['page'], array( CompleteProfile::FIRST => 'منى', CompleteProfile::LAST => 'عادل', CompleteProfile::PHONE => $number ), array( 'Accept-Language' => 'ar' ), true ) : array();
		$check(
			null !== $ar['user'] && false !== strpos( $ar['page']['body'], 'lang="ar"' ) && false !== strpos( $ar['page']['body'], 'التخطي الآن' )
				&& 'refused' === ( $ar_refused['json']['kind'] ?? '' ) && 1 === preg_match( '/\p{Arabic}/u', (string) ( $ar_refused['json']['errors'][ CompleteProfile::PHONE ] ?? '' ) ),
			'on the Arabic page the step reads in Arabic and a taken number is refused in Arabic (' . ( $ar_refused['json']['errors'][ CompleteProfile::PHONE ] ?? '' ) . ')'
		);
		$ar_nameless = $ar['user'] ? t163_post( $ar_account, $ar['page'], array( CompleteProfile::CHOICE => 'skip' ), array( 'Accept-Language' => 'ar' ), true ) : array();
		$check(
			array( CompleteProfile::FIRST => 'أدخل اسمك الأول.', CompleteProfile::LAST => 'أدخل اسم العائلة.' ) === ( $ar_nameless['json']['errors'] ?? null ) && false !== strpos( $ar['page']['body'], 'أضف اسمك. رقم الهاتف اختياري.' ),
			'in Arabic the lead is the drawn sentence and Skip without a name is refused with the two Arabic sentences (' . wp_json_encode( $ar_nameless['json']['errors'] ?? null, JSON_UNESCAPED_UNICODE ) . ')'
		);

		return $ok;
	}
);
