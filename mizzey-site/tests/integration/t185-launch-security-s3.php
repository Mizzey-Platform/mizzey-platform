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
 * hold one. FR-004: past the cap an email code is not sent, the sign-in link route answers 429 with Retry-After and
 * "Please try again in a few minutes", in Arabic in the Arabic store, and operations staff are alerted. FR-012: the
 * check judges the two admin constants in production only.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\EmailCode;
use MizzeySite\Security\BaselineReport;
use MizzeySite\Security\EmailCap;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\Monitoring;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\ReservedUsernames;
use MizzeySite\Security\SignInMessages;
use MizzeySite\Security\VisitorAddress;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';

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
				WindowCounter::forget( Limiter::counter( LimitSettings::get( 'email_sends' ), 'store' ) );
				if ( RefusalLog::ready() ) {
					$wpdb->delete( RefusalLog::table(), array( 'limit_name' => 'sign_in_network' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->delete( RefusalLog::table(), array( 'limit_name' => 'email_sends' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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
		update_option( LimitSettings::OPTION, array( 'sign_in_network' => array( 'number' => 3, 'window' => 120 ), 'email_sends' => array( 'number' => 2 ) ) );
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
		if ( function_exists( 'wc_create_new_username' ) ) {
			$generated = wc_create_new_username( 'support@example.invalid' );
			$check( ! ReservedUsernames::reserved( $generated ), 'WooCommerce\'s generated username steps around a reserved name (' . $generated . ')' );
		}
		$rows = array_column( BaselineReport::rows(), null, 'key' );
		$row  = $rows['reserved_usernames'] ?? array();
		$check( isset( $row['status'] ) && (string) count( ReservedUsernames::existing() ) === $row['status'], 'the security check reports the accounts that hold a reserved name (' . ( $row['detail'] ?? 'no row' ) . ')' );

		// ---- FR-004: the store-wide cap on email codes and sign-in links ---------------------------------------
		Monitoring::$sink = static function ( array $entry ) use ( &$alerts ): void {
			$alerts[] = $entry;
		};
		delete_transient( 'mizzey_monitor_' . md5( 'limit|The store reached its hourly cap on email codes and sign-in links, so new ones wait' ) );
		WindowCounter::forget( Limiter::counter( LimitSettings::get( 'email_sends' ), 'store' ) );
		$check( EmailCap::take() && EmailCap::take(), 'K-1 under the cap an email is served' );
		$check( ! EmailCap::take() && EmailCap::refused(), 'K-1 past the cap the next email is refused' );
		$check( ! EmailCode::permits( $tag . 'code@example.invalid', null ), 'past the cap no email code is sent' );
		$check( array() !== array_filter( $alerts, static fn ( array $a ): bool => 'limit' === $a['kind'] ), 'operations staff are alerted when the cap refuses' );
		$request = new \WP_REST_Request( 'POST', '/mizzey/v1/sign-in-link' );
		$request->set_param( 'email', $tag . '@example.invalid' );
		$response = rest_do_request( $request );
		$headers  = $response->get_headers();
		$data     = $response->get_data();
		$check( 429 === $response->get_status() && (int) ( $headers['Retry-After'] ?? 0 ) > 0, 'the sign-in link route answers 429 with Retry-After past the cap (status ' . $response->get_status() . ')' );
		$check( 'Please try again in a few minutes.' === ( $data['message'] ?? '' ), 'K-2 the shopper reads "Please try again in a few minutes."' );
		$arabic = '';
		if ( function_exists( 'switch_to_locale' ) && switch_to_locale( 'ar' ) ) {
			$arabic = EmailCap::message();
			restore_previous_locale();
		}
		$check( 1 === preg_match( '/\p{Arabic}/u', $arabic ), 'K-2 the sentence reads in Arabic in the Arabic store' );
		WindowCounter::forget( Limiter::counter( LimitSettings::get( 'email_sends' ), 'store' ) );
		$check( EmailCap::open(), 'K-1 once the window starts again an email is served' );

		// ---- FR-012: the admin constants in the security check ---------------------------------------------------
		$row = $rows['admin_constants'] ?? array();
		$check( in_array( 'admin_constants', BaselineReport::CONTROLS, true ) && isset( $row['status'] ), 'the security check has the admin constants row, as a control' );
		$check( 'production' === wp_get_environment_type() || 'pass' === ( $row['status'] ?? '' ), 'outside production the constants are reported, not judged' );
		$check( 'review' === BaselineReport::adminConstants( 'production', true, false ) && 'pass' === BaselineReport::adminConstants( 'production', true, true ), 'in production both constants must be set' );

		return $ok;
	}
);
