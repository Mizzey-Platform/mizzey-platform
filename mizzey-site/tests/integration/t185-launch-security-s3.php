<?php
/**
 * t185, NFR-05 (spec 070 slice 3, FR-002, FR-003, FR-004, FR-012, K-1, K-2): the sign-in network limit, reserved
 * usernames, the store-wide cap on email codes and sign-in links, and the admin constants in the security check.
 *
 * In the WordPress process, with the store's settings lowering the two limits so the scenario stays short:
 * FR-002: failed sign-ins from one network count together (two addresses of one IPv6 /64 are one network); at the
 * number the network is locked out of sign-in, even with the right password, with CoreX's lockout code and words, for
 * one full window from the failure that reached it; another network signs in; each refusal is kept in the refusal record.
 * FR-003: an account cannot be created with, or renamed to, a reserved name or a name on the store's staff names list,
 * whatever its case; WooCommerce's generated username steps around one; the security check reports the accounts that
 * hold one. FR-004: the cap is split (sign-up codes on their own cap, links and change codes on another); staff are
 * warned once a window at 80% and alerted when a cap refuses, with a lock timeout reported as unchecked; past a cap no
 * email is sent, every refusal is kept in the refusal record, the sign-in link route answers 429 with a flat
 * Retry-After of 300 and "Please try again in a few minutes", in Arabic in the Arabic store, and the link form, the
 * sign-up code step (first send and resend) and the email change card say so instead of calling anything sent. FR-012:
 * the check judges the two admin constants everywhere but a developer's local or development site.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\EmailChange;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\LinkRequestForm;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Accounts\Profile;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Security\BaselineReport;
use MizzeySite\Security\EmailCap;
use MizzeySite\Security\Limit;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\Monitoring;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\ReservedUsernames;
use MizzeySite\Security\SignInMessages;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\VisitorAddress;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't185-launch-security-s3', 'NFR-05 FR-002 FR-003 FR-004 FR-012: sign-in network limit, reserved names, email cap, admin constants' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$stored   = get_option( LimitSettings::OPTION, null );
		$remote   = $_SERVER['REMOTE_ADDR'] ?? null;
		$sink     = Monitoring::$sink;
		$tag      = 't185' . wp_rand( 1000, 9999 );
		// A /64 of its own each run, so CoreX's own failure records from an earlier run never meet this one.
		$net      = sprintf( '2001:4860:%x:%x', wp_rand( 1, 65535 ), wp_rand( 1, 65535 ) );
		$other    = sprintf( '2001:4860:%x:%x::1', wp_rand( 1, 65535 ), wp_rand( 1, 65535 ) );
		$staff    = $tag . 'staff';
		$names    = static fn ( array $list ): array => array_merge( $list, array( $staff ) );
		$alerts   = array();
		$password = wp_generate_password( 16, false );
		$user     = wp_insert_user( array( 'user_login' => $tag . 'shopper', 'user_email' => $tag . '@example.invalid', 'user_pass' => $password, 'role' => 'customer' ) );
		$made     = array();

		$s->on_finish(
			static function () use ( $stored, $remote, $sink, $net, $other, $names, $user, &$made, $wpdb ): void {
				Limiter::forget( 'sign_in_network', $net . '::1' );
				Limiter::forget( 'sign_in_network', $other );
				foreach ( array( EmailCap::LIMIT, EmailCap::SIGNUP ) as $name ) {
					WindowCounter::forget( Limiter::counter( LimitSettings::get( $name ), 'store' ) );
					foreach ( array( 'near', 'reached', 'unchecked' ) as $state ) {
						delete_transient( Monitoring::quietKey( 'limit', EmailCap::where( $state, $name ) ) );
					}
				}
				if ( RefusalLog::ready() ) {
					foreach ( array( 'sign_in_network', 'sign_in_network_locked', EmailCap::LIMIT, EmailCap::SIGNUP ) as $name ) {
						$wpdb->delete( RefusalLog::table(), array( 'limit_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					}
				}
				null === $stored ? delete_option( LimitSettings::OPTION ) : update_option( LimitSettings::OPTION, $stored );
				if ( null === $remote ) {
					unset( $_SERVER['REMOTE_ADDR'] );
				} else {
					$_SERVER['REMOTE_ADDR'] = $remote;
				}
				Monitoring::$sink = $sink;
				remove_filter( 'mizzey_reserved_usernames', $names );
				require_once ABSPATH . 'wp-admin/includes/user.php';
				foreach ( array_merge( is_int( $user ) ? array( $user ) : array(), $made ) as $id ) {
					wp_delete_user( $id );
				}
			}
		);
		$check( is_int( $user ), 'a shopper account to sign in with' );
		update_option( LimitSettings::OPTION, array( 'sign_in_network' => array( 'number' => 3, 'window' => 120 ), 'email_sends' => array( 'number' => 5 ), 'email_sends_signup' => array( 'number' => 2 ) ) );
		RefusalLog::install();

		// ---- FR-002: the network-wide sign-in limit --------------------------------------------------------------
		$limit = LimitSettings::get( 'sign_in_network' );
		$check( null !== $limit && 3 === $limit->number && 120 === $limit->window, 'the store\'s setting replaces the declared 50 in 15 minutes' );
		$check( has_filter( 'authenticate', array( \MizzeySite\Security\SignInNetwork::class, 'refuse' ) ) === 31, 'the network check runs after CoreX\'s lockout (30) and before the one failure message (100)' );
		$start = time();
		for ( $i = 1; $i <= 3; $i++ ) {
			// Each failure from another address of the same /64 and for another account, so CoreX's per-account lock never decides.
			$_SERVER['REMOTE_ADDR'] = $net . '::' . $i;
			$failed                 = wp_authenticate( $tag . 'nobody' . $i, 'not-the-password' );
			$check( is_wp_error( $failed ) && SignInMessages::LOCKED !== $failed->get_error_code(), "K-1 failure {$i} of 3 is served as a plain failure" );
		}
		$_SERVER['REMOTE_ADDR'] = $net . '::9';
		$locked                 = wp_authenticate( $tag . 'shopper', $password );
		$check( is_wp_error( $locked ) && SignInMessages::LOCKED === $locked->get_error_code(), 'K-1 past the number the network is locked out, even with the right password (' . ( is_wp_error( $locked ) ? $locked->get_error_code() : 'signed in' ) . ')' );
		$check( is_wp_error( $locked ) && false === strpos( $locked->get_error_message(), $tag ), 'K-2 the lockout reveals nothing about the account' );
		$network = VisitorAddress::network( $net . '::9' );
		$counter = WindowCounter::read( Limiter::counter( $limit, $network ), time(), $limit->window );
		$check( 3 === $counter['count'] && $counter['until'] >= $start + $limit->window, 'the lock lasts one full window from the failure that reached the number, and the refused sign-in is not counted again (' . wp_json_encode( $counter ) . ')' );
		// The failure that reaches the number holds the lock one full window from now, however little was left of it.
		$fresh  = sprintf( '2001:4860:%x:%x', wp_rand( 1, 65535 ), wp_rand( 1, 65535 ) );
		$late   = Limiter::counter( $limit, VisitorAddress::network( $fresh . '::1' ) );
		WindowCounter::write( $late, $limit->number - 1, time() + 5 );
		Limiter::fail( 'sign_in_network', $fresh . '::1' );
		$now    = time();
		$closed = WindowCounter::read( $late, $now, $limit->window );
		WindowCounter::forget( $late );
		$check( $limit->number === $closed['count'] && $closed['until'] >= $now + $limit->window - 1, 'the failure that reaches the number, with 5 seconds of the window left, locks for one full window from now (' . wp_json_encode( $closed ) . ')' );
		$refusals = RefusalLog::ready() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . RefusalLog::table() . ' WHERE limit_name = %s', 'sign_in_network' ) ) : 0; // phpcs:ignore WordPress.DB
		$check( $refusals >= 1, 'the refused sign-in is kept in the refusal record' );
		$_SERVER['REMOTE_ADDR'] = $other;
		$signed                 = wp_authenticate( $tag . 'shopper', $password );
		$check( $signed instanceof \WP_User, 'another network signs in' );
		WindowCounter::write( Limiter::counter( $limit, $network ), 3, time() - 1 );
		$_SERVER['REMOTE_ADDR'] = $net . '::9';
		$again                  = wp_authenticate( $tag . 'shopper', $password );
		$check( $again instanceof \WP_User, 'K-1 once the window has passed the network signs in again' );

		// ---- FR-003: reserved usernames ------------------------------------------------------------------------
		add_filter( 'mizzey_reserved_usernames', $names );
		$free = array_values( array_filter( array( 'root', 'administrator', 'support', 'mizzey' ), static fn ( string $n ): bool => false === username_exists( $n ) ) );
		if ( array() !== $free ) {
			$name    = ucfirst( $free[0] );
			$created = wp_insert_user( array( 'user_login' => $name, 'user_email' => $tag . 'r@example.invalid', 'user_pass' => $password ) );
			$check( is_wp_error( $created ) && 'invalid_username' === $created->get_error_code(), "an account cannot be created as {$name}, whatever its case" );
			if ( is_int( $created ) ) {
				$made[] = $created;
			}
		} else {
			$s->note( 'note: every reserved name is held on this site; creation is proved with the staff names list only' );
		}
		$created = wp_insert_user( array( 'user_login' => $staff, 'user_email' => $tag . 's@example.invalid', 'user_pass' => $password ) );
		$check( is_wp_error( $created ) && 'invalid_username' === $created->get_error_code(), 'an account cannot be created with a name on the store\'s staff names list' );
		if ( is_int( $created ) ) {
			$made[] = $created;
		}
		if ( is_int( $user ) ) {
			$renamed = wp_insert_user( array( 'ID' => $user, 'user_login' => $staff, 'user_email' => $tag . '@example.invalid' ) );
			$check( is_wp_error( $renamed ) && 'invalid_username' === $renamed->get_error_code(), 'an account cannot be renamed to a reserved name' );
			$kept = wp_update_user( array( 'ID' => $user, 'first_name' => 'T185' ) );
			$check( $kept === $user, 'an account is still saved as before' );
		}
		$generated = wc_create_new_customer_username( 'support@example.invalid' );
		$check( '' !== $generated && ! ReservedUsernames::reserved( $generated ), 'WooCommerce\'s generated username steps around a reserved name (' . $generated . ')' );
		$rows = array_column( BaselineReport::rows(), null, 'key' );
		$row  = $rows['reserved_usernames'] ?? array();
		$check( isset( $row['status'] ) && (string) count( ReservedUsernames::existing() ) === $row['status'], 'the security check reports the accounts that hold a reserved name (' . ( $row['detail'] ?? 'no row' ) . ')' );

		// ---- FR-004: the store-wide caps on email codes and sign-in links ---------------------------------------
		// Split by who asks (22 December 2026): sign-up codes on email_sends_signup, links and change codes on email_sends.
		$caps = array( EmailCap::LIMIT => LimitSettings::get( EmailCap::LIMIT ), EmailCap::SIGNUP => LimitSettings::get( EmailCap::SIGNUP ) );
		$check( null !== $caps[ EmailCap::LIMIT ] && 5 === $caps[ EmailCap::LIMIT ]->number && null !== $caps[ EmailCap::SIGNUP ] && 2 === $caps[ EmailCap::SIGNUP ]->number && Limit::STORE === $caps[ EmailCap::SIGNUP ]->key, 'both caps are store limits the store\'s settings replace' );
		$check( isset( LimitSettings::labels()[ EmailCap::LIMIT ], LimitSettings::labels()[ EmailCap::SIGNUP ] ), 'both caps are on the Limits screen' );
		$fill  = static function ( string $name, int $count ) use ( $caps ): void {
			WindowCounter::write( Limiter::counter( $caps[ $name ], 'store' ), $count, time() + 3600 );
		};
		$empty = static function () use ( $caps ): void {
			foreach ( $caps as $cap ) {
				WindowCounter::forget( Limiter::counter( $cap, 'store' ) );
			}
		};
		$quiet = static function (): void {
			foreach ( array( EmailCap::LIMIT, EmailCap::SIGNUP ) as $name ) {
				foreach ( array( 'near', 'reached', 'unchecked' ) as $state ) {
					delete_transient( Monitoring::quietKey( 'limit', EmailCap::where( $state, $name ) ) );
				}
			}
		};
		$said  = static function ( string $state, string $name ) use ( &$alerts ): int {
			return count( array_filter( $alerts, static fn ( array $a ): bool => 'limit' === $a['kind'] && EmailCap::where( $state, $name ) === $a['where'] ) );
		};
		$kept  = static fn ( string $name ): int => RefusalLog::ready() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(refusals), 0) FROM ' . RefusalLog::table() . ' WHERE limit_name = %s', $name ) ) : 0; // phpcs:ignore WordPress.DB
		Monitoring::$sink = static function ( array $entry ) use ( &$alerts ): void {
			$alerts[] = $entry;
		};
		$empty();
		$quiet();
		$check( EmailCap::take() && EmailCap::take() && EmailCap::take() && 0 === $said( 'near', EmailCap::LIMIT ), 'K-1 under the cap an email is served, with no warning below 80%' );
		$check( EmailCap::take() && 1 === $said( 'near', EmailCap::LIMIT ), 'operations staff are warned when a cap reaches 80% (4 of 5)' );
		$quiet();
		$check( EmailCap::take() && 1 === $said( 'near', EmailCap::LIMIT ), 'the 80% warning comes once a window, even past the hourly quiet' );
		$before = $kept( EmailCap::LIMIT );
		$check( ! EmailCap::take() && EmailCap::refused() && 1 === $said( 'reached', EmailCap::LIMIT ), 'K-1 past the cap the next email is refused, and staff are alerted that the cap was reached' );
		$check( 300 === EmailCap::verdict()->retryAfter, 'a refused email waits a flat 300 seconds, whatever is left of the window' );
		$check( ! EmailCap::open() && $before + 2 === $kept( EmailCap::LIMIT ), 'a refused take and a refused check are both kept in the refusal record' );
		$check( 1 === $said( 'reached', EmailCap::LIMIT ), 'the reached alert and its log line stay quiet for the hour' );
		$check( EmailCap::open( EmailCap::SIGNUP ), 'one cap full does not close the other' );
		$fill( EmailCap::SIGNUP, 2 );
		$check( ! EmailCode::permits( $tag . 'code@example.invalid', null ), 'past the sign-up cap no sign-up code is sent' );
		$request = new \WP_REST_Request( 'POST', '/mizzey/v1/sign-in-link' );
		$request->set_param( 'email', $tag . '@example.invalid' );
		$response = rest_do_request( $request );
		$headers  = $response->get_headers();
		$data     = $response->get_data();
		$check( 429 === $response->get_status() && 300 === (int) ( $headers['Retry-After'] ?? 0 ), 'the sign-in link route answers 429 with Retry-After 300 past the cap (status ' . $response->get_status() . ', ' . ( $headers['Retry-After'] ?? 'none' ) . ')' );
		$check( 'Please try again in a few minutes.' === ( $data['message'] ?? '' ), 'K-2 the shopper reads "Please try again in a few minutes."' );
		$arabic = '';
		if ( function_exists( 'switch_to_locale' ) && switch_to_locale( 'ar' ) ) {
			$arabic = EmailCap::message();
			restore_previous_locale();
		}
		$check( 1 === preg_match( '/\p{Arabic}/u', $arabic ), 'K-2 the sentence reads in Arabic in the Arabic store' );
		// A cap whose lock another connection holds cannot be checked: it refuses, and staff read "could not check", never "reached".
		$empty();
		$other_db = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$held     = '1' === (string) $other_db->get_var( $other_db->prepare( 'SELECT GET_LOCK(%s, 0)', Limiter::lock( Limiter::counter( $caps[ EmailCap::LIMIT ], 'store' ) ) ) ); // phpcs:ignore WordPress.DB
		$reached  = $said( 'reached', EmailCap::LIMIT );
		$check( $held && ! EmailCap::take() && 1 === $said( 'unchecked', EmailCap::LIMIT ) && $reached === $said( 'reached', EmailCap::LIMIT ), 'a cap that could not be checked refuses and is reported as unchecked, not reached' );
		$other_db->query( $other_db->prepare( 'SELECT RELEASE_LOCK(%s)', Limiter::lock( Limiter::counter( $caps[ EmailCap::LIMIT ], 'store' ) ) ) ); // phpcs:ignore WordPress.DB
		$other_db->close();
		$check( EmailCap::open() && EmailCap::open( EmailCap::SIGNUP ), 'K-1 once the window starts again an email is served' );

		// A closed cap never lets one network fill the holds table: the network is counted before the cap is asked, so
		// past PER_NETWORK hold() writes nothing (second review, finding 1). The request that reaches PER_NETWORK is itself
		// refused by the cap, and the network is spent by then, so it writes none either.
		$fill( EmailCap::SIGNUP, 2 );
		$flood_net              = sprintf( '2001:4860:%x:%x', wp_rand( 1, 65535 ), wp_rand( 1, 65535 ) );
		$_SERVER['REMOTE_ADDR'] = $flood_net . '::7';
		$flooded                = array();
		$holds                  = 0;
		for ( $i = 0; $i < EmailCode::PER_NETWORK + 3; $i++ ) {
			$address   = $tag . 'flood' . $i . '@example.invalid';
			$flooded[] = $address;
			$answer    = PendingRegistration::hold( array( 'email' => $address, 'password' => 'Pw1-' . wp_generate_password( 18, false ), 'first_name' => 'Flood', 'last_name' => 'Test' ) );
			$holds    += is_string( $answer ) && null !== PendingRegistration::held( $address ) ? 1 : 0;
		}
		$check( EmailCode::PER_NETWORK - 1 === $holds && null === PendingRegistration::held( (string) end( $flooded ) ), 'with the sign-up cap closed one network writes no hold past PER_NETWORK (' . $holds . ' holds for ' . count( $flooded ) . ' requests, ' . ( EmailCode::PER_NETWORK - 1 ) . ' expected)' );
		foreach ( $flooded as $address ) {
			PendingRegistration::forget( $address );
			EmailCode::forgetAddress( $address );
		}
		EmailCode::forgetNetwork( VisitorAddress::network( $flood_net . '::7' ) );
		$empty();

		// Password reset requests are counted by network too: the addresses of one IPv6 /64 share one count (finding 2).
		$recovery = RecoveryLimiter::limits();
		$refused  = 0;
		for ( $i = 1; $i <= $recovery['address'] + 1; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = $flood_net . '::' . dechex( 100 + $i );
			$errors                 = new \WP_Error();
			RecoveryLimiter::limit( $errors, false );
			if ( $errors->has_errors() ) {
				$refused = $i;
				break;
			}
		}
		$check( $recovery['address'] + 1 === $refused, 'password reset requests from one /64, each from its own address, are refused past the address limit (refused at request ' . $refused . ', expected ' . ( $recovery['address'] + 1 ) . ')' );
		RecoveryLimiter::forget( 0, $flood_net . '::65' );
		$_SERVER['REMOTE_ADDR'] = $net . '::9';

		// Through the pages, as a shopper meets the caps (B1, N7): nothing refused is ever called sent.
		$account = sign_in_account_url( 'en' );
		$busy    = 'Please try again in a few minutes.';
		$sent    = 'If an account exists for that email, a sign-in link is on its way.';
		$fill( EmailCap::LIMIT, 5 );
		$page = two_factor_http( 'GET', add_query_arg( array( 'tab' => 'sign-in', 'mode' => 'link' ), $account ) );
		$form = two_factor_http( 'POST', add_query_arg( array( 'tab' => 'sign-in', 'mode' => 'link' ), $account ), array( LinkRequestForm::FIELD => $tag . '@example.invalid', LinkRequestForm::NONCE => two_factor_field( $page['body'], LinkRequestForm::NONCE ) ), sign_in_jar( $page['cookies'] ) );
		$check( '' === $form['location'] && str_contains( $form['body'], esc_html( $busy ) ) && ! str_contains( $form['body'], esc_html( $sent ) ), 'B1 the link form past the cap stays on the page with "Please try again in a few minutes.", never the sent page (status ' . $form['status'] . ', ' . ( '' === $form['location'] ? 'no redirect' : 'to ' . $form['location'] ) . ')' );
		$empty();
		$fill( EmailCap::SIGNUP, 2 );
		$joined   = $tag . 'join@example.invalid';
		$register = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$parts    = array(
			CompleteProfile::FIRST       => 'Test',
			CompleteProfile::LAST        => 'Shopper',
			'email'                      => $joined,
			'password'                   => 'Pw1-' . wp_generate_password( 18, false ),
			RegistrationForm::TERMS      => 'yes',
			'redirect'                   => '',
			'woocommerce-register-nonce' => two_factor_field( $register['body'], 'woocommerce-register-nonce' ),
			'_wp_http_referer'           => wp_parse_url( $account, PHP_URL_PATH ),
			'register'                   => 'Register',
			'mizzey_signup_token'        => SignupCheck::issue( 'account', time() - 10 ),
			'mizzey_signup_extra'        => '',
		);
		$posted = two_factor_http( 'POST', $account, $parts, sign_in_jar( $register['cookies'] ) );
		$step   = '' === $posted['location'] ? $posted : two_factor_http( 'GET', $posted['location'], array(), sign_in_jar( $posted['cookies'] ) );
		$check( 1 === preg_match( '/data-mizzey-code-notice="busy"/', $step['body'] ) && str_contains( $step['body'], esc_html( $busy ) ) && ! str_contains( $step['body'], esc_html( CodeStep::noticeMessage( 'sent' ) ) ), 'N7 a sign-up code refused on the first send reads busy, not sent (CodeStep first send)' );
		$again = two_factor_http( 'POST', '' === $posted['location'] ? $account : $posted['location'], array( CodeStep::DO => 'resend', CodeStep::FIELD => '', CodeStep::NONCE => two_factor_field( $step['body'], CodeStep::NONCE ) ), sign_in_jar( $step['cookies'] ) );
		$again = '' === $again['location'] ? $again : two_factor_http( 'GET', $again['location'], array(), sign_in_jar( $again['cookies'] ) );
		$check( 1 === preg_match( '/data-mizzey-code-notice="busy"/', $again['body'] ) && ! str_contains( $again['body'], esc_html( CodeStep::noticeMessage( 'sent' ) ) ), 'N7 a resend past the cap reads busy, not sent (CodeStep resend)' );
		// Past the cap an address another browser already holds reads busy too, as the fresh one above did: hold() answers
		// such an address before the cap is asked, so CodeStep reads the cap itself (finding 4).
		$empty();
		$heldmail = $tag . 'held@example.invalid';
		PendingRegistration::hold( array( 'email' => $heldmail, 'password' => 'Pw1-' . wp_generate_password( 18, false ), 'first_name' => 'Held', 'last_name' => 'Test' ) );
		$fill( EmailCap::SIGNUP, 2 );
		$register = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$posted   = two_factor_http(
			'POST',
			$account,
			array_merge(
				$parts,
				array(
					'email'                      => $heldmail,
					'woocommerce-register-nonce' => two_factor_field( $register['body'], 'woocommerce-register-nonce' ),
					'mizzey_signup_token'        => SignupCheck::issue( 'account', time() - 10 ),
				)
			),
			sign_in_jar( $register['cookies'] )
		);
		$other_step = '' === $posted['location'] ? $posted : two_factor_http( 'GET', $posted['location'], array(), sign_in_jar( $posted['cookies'] ) );
		$check( null !== PendingRegistration::held( $heldmail ) && 1 === preg_match( '/data-mizzey-code-notice="busy"/', $other_step['body'] ) && ! str_contains( $other_step['body'], esc_html( CodeStep::noticeMessage( 'sent' ) ) ), 'past the cap an address with another browser\'s live hold reads busy, the same as a fresh address' );
		PendingRegistration::forget( $heldmail );
		EmailCode::forgetAddress( $heldmail );
		// The sign-up that takes the cap's last allowance was sent its code, so it does not read busy.
		$fill( EmailCap::SIGNUP, 1 );
		$lastmail = $tag . 'last@example.invalid';
		$register = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$posted   = two_factor_http(
			'POST',
			$account,
			array_merge(
				$parts,
				array(
					'email'                      => $lastmail,
					'woocommerce-register-nonce' => two_factor_field( $register['body'], 'woocommerce-register-nonce' ),
					'mizzey_signup_token'        => SignupCheck::issue( 'account', time() - 10 ),
				)
			),
			sign_in_jar( $register['cookies'] )
		);
		$last_step = '' === $posted['location'] ? $posted : two_factor_http( 'GET', $posted['location'], array(), sign_in_jar( $posted['cookies'] ) );
		$check( EmailCap::closed( EmailCap::SIGNUP ) && null !== PendingRegistration::held( $lastmail ) && str_contains( $last_step['body'], CodeStep::NONCE ) && 0 === preg_match( '/data-mizzey-code-notice="busy"/', $last_step['body'] ), 'the sign-up that takes the last allowance of the cap does not read busy' );
		PendingRegistration::forget( $lastmail );
		EmailCode::forgetAddress( $lastmail );
		foreach ( array( 'icons', 'components', 'account' ) as $part ) { require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php"; } // the runner skips the theme
		$card = \MizzeySite\Theme\Account\code_card( array( 'view' => 'expired', 'notice' => 'busy', 'wait' => 0, 'typed' => '', 'masked' => 'x', 'locked' => 0, 'tries' => 0 ), false );
		$check( str_contains( $card, esc_html( $busy ) ) && ! str_contains( $card, esc_html( CodeStep::noticeMessage( 'expired' ) ) ), 'N7 a busy notice is not hidden behind an expired code' );
		$empty();
		if ( is_int( $user ) ) {
			$fill( EmailCap::LIMIT, 5 );
			$cookie  = static function ( int $id ): \WP_Http_Cookie {
				$token = \WP_Session_Tokens::get_instance( $id )->create( time() + HOUR_IN_SECONDS );
				return new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $id, time() + HOUR_IN_SECONDS, 'logged_in', $token ) ) );
			};
			$edit    = trailingslashit( $account ) . 'edit-account/';
			$profile = two_factor_http( 'GET', $edit, array(), array( $cookie( $user ) ) );
			$change  = array(
				'action'                     => 'save_account_details',
				'save_account_details'       => '1',
				Profile::CARD                => 'signin',
				'save-account-details-nonce' => two_factor_field( $profile['body'], 'save-account-details-nonce' ),
				'account_first_name'         => 'T185',
				'account_last_name'          => 'Shopper',
				'account_display_name'       => 'T185',
				'billing_phone'              => '',
				'account_email'              => $tag . 'moved@example.invalid',
				'password_current'           => '',
				'password_1'                 => '',
				'password_2'                 => '',
			);
			$moved = two_factor_http( 'POST', $edit, $change, sign_in_jar( $profile['cookies'] ) );
			$moved = '' === $moved['location'] ? $moved : two_factor_http( 'GET', $moved['location'], array(), sign_in_jar( $moved['cookies'] ) );
			$check( 1 === preg_match( '/data-mizzey-code-notice="busy"/', $moved['body'] ) && ! str_contains( $moved['body'], esc_html( CodeStep::noticeMessage( 'sent' ) ) ), 'N7 an email change code past the cap reads busy, not sent (Profile)' );
			EmailChange::cancel( $user );
			EmailCode::forgetAddress( $tag . 'moved@example.invalid' );
		}
		$empty();
		$joiner = get_user_by( 'email', $joined );
		if ( $joiner instanceof \WP_User ) {
			$made[] = $joiner->ID;
		}
		EmailCode::forgetAddress( $joined );
		PendingRegistration::forget( $joined );
		// The pages above came from this machine: its network's code requests are forgotten as well.
		EmailCode::forgetNetwork( VisitorAddress::network( '127.0.0.1' ) );
		EmailCode::forgetNetwork( VisitorAddress::network( '::1' ) );

		// ---- FR-012: the admin constants in the security check ---------------------------------------------------
		$row = $rows['admin_constants'] ?? array();
		$check( in_array( 'admin_constants', BaselineReport::CONTROLS, true ) && isset( $row['status'] ), 'the security check has the admin constants row, as a control' );
		$environment = wp_get_environment_type();
		$expected    = BaselineReport::adminConstants( $environment, defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT, defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
		$check( $expected === ( $row['status'] ?? '' ) && str_contains( (string) ( $row['detail'] ?? '' ), $environment ), "the row judges this {$environment} site and names it (" . ( $row['detail'] ?? 'no row' ) . ')' );
		$check( 'review' === BaselineReport::adminConstants( 'production', true, false ) && 'pass' === BaselineReport::adminConstants( 'production', true, true ), 'in production both constants must be set' );
		$check( 'review' === BaselineReport::adminConstants( 'staging', false, false ) && 'pass' === BaselineReport::adminConstants( 'local', false, false ) && 'pass' === BaselineReport::adminConstants( 'development', false, false ), 'staging is judged; only local and development are exempt' );

		return $ok;
	}
);
