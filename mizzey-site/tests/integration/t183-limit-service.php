<?php
/**
 * t183, NFR-05 (spec 070 slice 1, FR-000, K-1, K-2, SC-003): the one limit service.
 *
 * In the WordPress process, with two limits the scenario declares through `mizzey_limits`: past its number a limit
 * refuses with the seconds to wait and a translated sentence, under it it serves, and the window starts again once it
 * has passed. Two visitors on two addresses have two counts (FR-000); two addresses of one IPv6 /64 have one; an
 * address that is the proxy's, the server's own or a private network's counts nothing, and a forwarding header the
 * visitor writes is never believed. Checking counts nothing and recording only counts.
 * A phone number typed two ways is one key. The store's setting replaces the declared number. Each refusal is kept in
 * the refusal record with its key hashed, never the raw address or phone. A refused REST request answers 429 with
 * Retry-After, whether the route returns the response or the error, and so does WordPress's AJAX. A counter whose lock
 * another connection holds refuses for three seconds (fail closed). Only the owner saves the Limits screen, with its
 * nonce, and only what differs from the defaults is kept.
 *
 * The staging half of FR-000 (two real visitors through Cloudflare and Caddy, K-5) is read on WooCommerce, Limits from
 * two devices on two networks.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Security\Limit;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\LimitsScreen;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\TooManyRequests;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

run(
	new Scenario( 't183-limit-service', 'NFR-05 FR-000: one limit service, counted by the real address, refusing with 429' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$declare = static function ( array $limits ): array {
			$limits['t183_address'] = new Limit( 't183_address', Limit::ADDRESS, 3, 60, 't183 by address', 'Scenario t183 refused.' );
			$limits['t183_phone']   = new Limit( 't183_phone', Limit::PHONE, 2, 60, 't183 by phone' );
			$limits['t183_lock']    = new Limit( 't183_lock', Limit::ACCOUNT, 5, 60, 't183 by account' );
			return $limits;
		};
		add_filter( 'mizzey_limits', $declare );
		$stored = get_option( LimitSettings::OPTION, null );
		$remote = $_SERVER['REMOTE_ADDR'] ?? null;
		$start  = time();
		$names  = array( 't183_address', 't183_phone', 't183_lock' );
		$server = array_intersect_key( $_SERVER, array_flip( array( 'HTTP_X_FORWARDED_FOR', 'HTTP_CF_CONNECTING_IP' ) ) );
		$keys   = array(
			array( 't183_address', '203.0.113.10' ),
			array( 't183_address', '203.0.113.11' ),
			array( 't183_address', '2001:4860:183:1::1' ),
			array( 't183_address', '2001:4860:183:2::1' ),
			array( 't183_address', '198.51.100.77' ),
			array( 't183_address', '198.51.100.78' ),
			array( 't183_phone', '01012345678' ),
			array( 't183_lock', '183183' ),
		);
		$forget = static function () use ( $keys ): void {
			foreach ( $keys as list( $name, $identity ) ) {
				Limiter::forget( $name, $identity );
			}
		};
		$s->on_finish(
			static function () use ( $forget, $declare, $stored, $remote, $names, $server, $wpdb ): void {
				$forget();
				if ( RefusalLog::ready() ) {
					$table = RefusalLog::table();
					foreach ( $names as $name ) {
						$wpdb->delete( $table, array( 'limit_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					}
				}
				null === $stored ? delete_option( LimitSettings::OPTION ) : update_option( LimitSettings::OPTION, $stored );
				if ( null === $remote ) {
					unset( $_SERVER['REMOTE_ADDR'] );
				} else {
					$_SERVER['REMOTE_ADDR'] = $remote;
				}
				unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
				$_SERVER = array_merge( $_SERVER, $server );
				remove_filter( 'mizzey_limits', $declare );
			}
		);
		$forget();
		delete_option( LimitSettings::OPTION );
		RefusalLog::install();
		$check( RefusalLog::ready(), 'the refusal record is installed' );

		// ---- K-1 and FR-000: counted by the visitor's real address -------------------------------------------------
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		$served = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$served += Limiter::attempt( 't183_address' )->allowed ? 1 : 0;
		}
		$check( 3 === $served, "K-1 under the number every request is served ({$served} of 3)" );
		$refused = Limiter::attempt( 't183_address' );
		$check( ! $refused->allowed && $refused->retryAfter > 0 && $refused->retryAfter <= 60, "K-1 past the number the request is refused, wait {$refused->retryAfter} s" );
		$check( 't183_address' === $refused->limit && 'Scenario t183 refused.' === $refused->message, 'the refusal names its limit and carries its sentence' );
		$_SERVER['REMOTE_ADDR']           = '203.0.113.10';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = '198.51.100.77';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.78';
		$forged                           = Limiter::attempt( 't183_address' );
		$check( ! $forged->allowed && $forged->counted, 'FR-000 a visitor who writes X-Forwarded-For and CF-Connecting-IP is still counted by the connection address (.10, past its number)' );
		$check( Limiter::check( 't183_address', '198.51.100.77' )->allowed && Limiter::check( 't183_address', '198.51.100.78' )->allowed, 'FR-000 the addresses the visitor wrote have no count' );
		unset( $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		$check( Limiter::attempt( 't183_address' )->allowed, 'FR-000 a second visitor on another address has a count of their own' );
		$later = Limiter::attempt( 't183_address', '203.0.113.10', time() + 61 );
		$check( $later->allowed, 'K-1 once the window has passed, the first visitor is served again' );

		$_SERVER['REMOTE_ADDR'] = '2001:4860:183:1::1';
		Limiter::attempt( 't183_address' );
		Limiter::attempt( 't183_address' );
		Limiter::attempt( 't183_address' );
		$_SERVER['REMOTE_ADDR'] = '2001:4860:183:1:ffff::9';
		$check( ! Limiter::attempt( 't183_address' )->allowed, 'FR-000 two addresses of one IPv6 /64 share one count' );
		$_SERVER['REMOTE_ADDR'] = '2001:4860:183:2::1';
		$check( Limiter::attempt( 't183_address' )->allowed, 'FR-000 another /64 has its own count' );

		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
		$open = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$open[] = Limiter::attempt( 't183_address' );
		}
		$check(
			array() === array_filter( $open, static fn ( $v ) => ! $v->allowed || $v->counted ),
			"FR-000 the server's own address counts nothing: the limits by address stay off for it"
		);
		$_SERVER['REMOTE_ADDR'] = '173.245.48.5';
		$check( ! Limiter::attempt( 't183_address' )->counted, "FR-000 a proxy's address (Cloudflare) counts nothing" );
		foreach ( array( '172.18.0.3', '10.0.0.5', '192.168.1.20', '100.64.0.1', 'fd00::1', 'fe80::1' ) as $private ) {
			$_SERVER['REMOTE_ADDR'] = $private;
			$check( ! Limiter::attempt( 't183_address' )->counted, "FR-000 a private or shared network's address ({$private}, a container network behind the proxy) counts nothing" );
		}

		// ---- Check counts nothing, record only counts; a phone typed two ways is one key --------------------------
		$check( Limiter::check( 't183_phone', '01012345678' )->allowed && Limiter::check( 't183_phone', '01012345678' )->allowed && Limiter::check( 't183_phone', '01012345678' )->allowed, 'checking a limit counts nothing' );
		Limiter::record( 't183_phone', '01012345678' );
		Limiter::record( 't183_phone', '+20 10 1234 5678' );
		$phone = Limiter::check( 't183_phone', '010 1234 5678' );
		$check( ! $phone->allowed, 'recording counts, and one phone typed three ways is one key' );
		$check( '' !== $phone->message && 'Scenario t183 refused.' !== $phone->message, 'a limit with no sentence of its own refuses with the service\'s sentence' );

		// ---- K-2: the sentence is translated --------------------------------------------------------------------
		$arabic = '';
		if ( function_exists( 'switch_to_locale' ) && switch_to_locale( 'ar' ) ) {
			$arabic = Limiter::check( 't183_phone', '01012345678' )->message;
			restore_previous_locale();
		}
		$check( 1 === preg_match( '/\p{Arabic}/u', $arabic ), 'K-2 the refusal reads in Arabic in the Arabic store' );

		// ---- Settings -------------------------------------------------------------------------------------------
		update_option( LimitSettings::OPTION, array( 't183_address' => array( 'number' => 1, 'window' => 120 ) ) );
		$setting = LimitSettings::get( 't183_address' );
		$check( null !== $setting && 1 === $setting->number && 120 === $setting->window, 'the store\'s setting replaces the declared number and window' );
		update_option( LimitSettings::OPTION, array( 't183_address' => array( 'number' => 0, 'window' => 'x' ) ) );
		$setting = LimitSettings::get( 't183_address' );
		$check( null !== $setting && 3 === $setting->number && 60 === $setting->window, 'a broken setting keeps the declared limit on' );
		delete_option( LimitSettings::OPTION );

		// ---- SC-003: the refusal record -------------------------------------------------------------------------
		$counts = RefusalLog::counts( $start - 1 );
		$check( ( $counts['t183_address'] ?? 0 ) >= 3 && ! isset( $counts['t183_phone'] ), 'each refused attempt is kept in the refusal record, a refused check is not (' . wp_json_encode( $counts ) . ')' );
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
		for ( $i = 0; $i < 8; $i++ ) {
			Limiter::attempt( 't183_address' );
		}
		$key   = Limiter::counter( LimitSettings::get( 't183_address' ), '203.0.113.10' );
		$flood = $wpdb->get_results( $wpdb->prepare( 'SELECT refusals FROM ' . RefusalLog::table() . ' WHERE limit_name = %s AND key_hash = %s', 't183_address', $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$check( count( $flood ) <= 2 && array_sum( array_map( 'intval', array_column( $flood, 'refusals' ) ) ) >= 7, 'a flood from one key is one row a minute with a count (' . wp_json_encode( $flood ) . ')' );
		$table  = RefusalLog::table();
		$rows   = $wpdb->get_col( "SELECT CONCAT(limit_name, '|', key_hash) FROM {$table} WHERE limit_name LIKE 't183\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$raw    = array_filter( $rows, static fn ( $r ) => 1 === preg_match( '/203\.0\.113|198\.51\.100|2001:4860|01012345678|1012345678/', (string) $r ) );
		$check( array() !== $rows && array() === $raw, 'SC-003 the record keeps the key hashed, never the address or the phone' );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$check( array( 'limit_name', 'key_hash', 'refused_at', 'refusals' ) === $columns, 'SC-003 the record has no column for a raw address, phone or email' );

		// ---- 429 with Retry-After ---------------------------------------------------------------------------------
		$response = TooManyRequests::response( $refused );
		$headers  = $response->get_headers();
		$check( 429 === $response->get_status() && (string) $refused->retryAfter === ( $headers['Retry-After'] ?? '' ), 'a refused REST request answers 429 with Retry-After' );
		$route = static function () use ( $refused ): void {
			register_rest_route(
				'mizzey-test/v1',
				'/t183',
				array(
					'methods'             => 'GET',
					'permission_callback' => '__return_true',
					'callback'            => static fn () => TooManyRequests::error( $refused ),
				)
			);
		};
		// rest_get_server() fires rest_api_init once; a route hooked after that would never be registered, so it is
		// registered directly once the server exists.
		$rest = rest_get_server();
		$route();
		$converted = TooManyRequests::header( rest_convert_error_to_response( TooManyRequests::error( $refused ) ) );
		$check( 429 === $converted->get_status() && (string) $refused->retryAfter === ( $converted->get_headers()['Retry-After'] ?? '' ), 'an error turned into a REST response gets Retry-After from the dispatch filter' );
		$request = new \WP_REST_Request( 'GET', '/mizzey-test/v1/t183' );
		$routed  = apply_filters( 'rest_post_dispatch', rest_ensure_response( $rest->dispatch( $request ) ), $rest, $request );
		$headers = $routed->get_headers();
		$check( 429 === $routed->get_status() && isset( $headers['Retry-After'] ) && (int) $headers['Retry-After'] > 0, 'a route that returns the error answers 429 with Retry-After too (status ' . $routed->get_status() . ', headers ' . wp_json_encode( $headers ) . ')' );

		// ---- WordPress's AJAX: 429, the code, the sentence and the wait -----------------------------------------
		$ajax = static function () use ( $refused ): string {
			$stop = static fn () => static function (): void {
				throw new \RuntimeException( 'ended' );
			};
			add_filter( 'wp_doing_ajax', '__return_true' );
			add_filter( 'wp_die_ajax_handler', $stop );
			ob_start();
			try {
				TooManyRequests::ajax( $refused );
			} catch ( \RuntimeException $e ) {
				unset( $e );
			} finally {
				remove_filter( 'wp_die_ajax_handler', $stop );
				remove_filter( 'wp_doing_ajax', '__return_true' );
			}
			return (string) ob_get_clean();
		};
		$body = json_decode( $ajax(), true );
		$check(
			is_array( $body ) && false === $body['success'] && TooManyRequests::CODE === ( $body['data']['code'] ?? '' ) && $refused->message === ( $body['data']['message'] ?? '' ) && $refused->retryAfter === ( $body['data']['retry_after'] ?? 0 ),
			'an AJAX request a limit refused answers the code, the sentence and the wait (' . wp_json_encode( $body ) . ')'
		);
		$check( array( 'Retry-After' => (string) $refused->retryAfter ) === TooManyRequests::headers( $refused ), 'the AJAX answer carries Retry-After' );
		$check( ! method_exists( TooManyRequests::class, 'page' ), 'no bare error page is offered to shoppers (a drawn 429 page comes with slice 4)' );

		// ---- Fail closed: a counter whose lock another connection holds -------------------------------------------
		$lock  = Limiter::lock( Limiter::counter( LimitSettings::get( 't183_lock' ), '183183' ) );
		$other = null;
		try {
			$host   = DB_HOST;
			$port   = null;
			$socket = null;
			if ( 1 === preg_match( '/^(.+):(\d+)$/', $host, $m ) ) {
				$host = $m[1];
				$port = (int) $m[2];
			} elseif ( false !== strpos( $host, ':' ) ) {
				list( $host, $socket ) = explode( ':', $host, 2 );
			}
			$other = mysqli_init();
			$other->real_connect( $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket );
		} catch ( \Throwable $e ) {
			$other = null;
		}
		$check( null !== $other, 'a second database connection opens for the lock check' );
		if ( null !== $other ) {
			$held = $other->query( "SELECT GET_LOCK('" . $other->real_escape_string( $lock ) . "', 0)" )->fetch_row()[0] ?? '0';
			$check( '1' === (string) $held, 'the second connection holds the counter\'s lock' );
			$before  = RefusalLog::counts( $start - 1 )['t183_lock'] ?? 0;
			$blocked = Limiter::attempt( 't183_lock', '183183' );
			$check( ! $blocked->allowed && Limiter::LOCK_WAIT === $blocked->retryAfter, "fail closed: an attempt that cannot take the lock is refused, wait {$blocked->retryAfter} s" );
			Limiter::record( 't183_lock', '183183' );
			Limiter::check( 't183_lock', '183183' );
			$after = RefusalLog::counts( $start - 1 )['t183_lock'] ?? 0;
			$check( 1 === $after - $before, "the refused attempt is kept once; the record and the check that could not take the lock keep nothing ({$before} then {$after})" );
			$other->query( "SELECT RELEASE_LOCK('" . $other->real_escape_string( $lock ) . "')" );
			$other->close();
			$free = Limiter::attempt( 't183_lock', '183183' );
			$check( $free->allowed && $free->counted, 'once the lock is released the attempt is served' );
		}

		// ---- The Limits screen: owner only, with its nonce, only what differs from the defaults ------------------
		$was     = get_current_user_id();
		$post    = $_POST;
		$request = $_REQUEST;
		$saving  = static function (): string {
			$die = static fn () => static function ( $message, $title = '', $args = array() ): void {
				$code = is_array( $args ) ? (int) ( $args['response'] ?? 0 ) : 0;
				throw new \RuntimeException( $code . ' ' . wp_strip_all_tags( is_string( $message ) ? $message : '' ) );
			};
			$go  = static function ( $location ): void {
				throw new \RuntimeException( 'redirect ' . $location );
			};
			add_filter( 'wp_die_handler', $die );
			add_filter( 'wp_redirect', $go, PHP_INT_MAX );
			ob_start();
			try {
				LimitsScreen::save();
				return 'not ended';
			} catch ( \RuntimeException $e ) {
				return $e->getMessage();
			} finally {
				ob_end_clean();
				remove_filter( 'wp_redirect', $go, PHP_INT_MAX );
				remove_filter( 'wp_die_handler', $die );
			}
		};
		list( $owner )   = two_factor_user( $s, 'administrator' );
		list( $manager ) = two_factor_user( $s, 'shop_manager' );
		$form            = array(
			't183_address' => array( 'number' => '7', 'window' => '1', 'unit' => 'minutes' ),
			't183_phone'   => array( 'number' => '2', 'window' => '90', 'unit' => 'seconds' ),
			't183_lock'    => array( 'number' => '', 'window' => '' ),
		);
		delete_option( LimitSettings::OPTION );
		wp_set_current_user( $manager->ID );
		$_POST    = array( 'action' => LimitsScreen::ACTION, '_wpnonce' => wp_create_nonce( LimitsScreen::ACTION ), 'limits' => $form );
		$_REQUEST = $_POST;
		$died     = $saving();
		$check( 0 === strpos( $died, '403' ) && false === get_option( LimitSettings::OPTION ), 'a shop manager posting the Limits form gets 403 and nothing is stored (' . $died . ')' );
		wp_set_current_user( $owner->ID );
		$_POST    = array( 'action' => LimitsScreen::ACTION, '_wpnonce' => 'not-a-nonce', 'limits' => $form );
		$_REQUEST = $_POST;
		$died     = $saving();
		$check( 0 === strpos( $died, '403' ) && false === get_option( LimitSettings::OPTION ), 'a post with a bad nonce is refused and nothing is stored (' . $died . ')' );
		$_POST    = array( 'action' => LimitsScreen::ACTION, '_wpnonce' => wp_create_nonce( LimitsScreen::ACTION ), 'limits' => $form );
		$_REQUEST = $_POST;
		$went     = $saving();
		$kept     = get_option( LimitSettings::OPTION );
		$check(
			false !== strpos( $went, 'saved=1' ) && array( 't183_address' => array( 'number' => 7 ), 't183_phone' => array( 'window' => 90 ) ) === $kept,
			'the owner\'s post is stored in seconds, only what differs from the defaults (' . wp_json_encode( $kept ) . ', ' . $went . ')'
		);
		$_POST    = array( 'action' => LimitsScreen::ACTION, '_wpnonce' => wp_create_nonce( LimitsScreen::ACTION ), 'limits' => array( 't183_address' => array( 'number' => '0', 'window' => '1.5', 'unit' => 'minutes' ) ) );
		$_REQUEST = $_POST;
		$went     = $saving();
		$check( false !== strpos( $went, 'invalid=1' ) && $kept === get_option( LimitSettings::OPTION ), 'an invalid value is reported and changes nothing (' . $went . ')' );
		wp_set_current_user( $was );
		$_POST    = $post;
		$_REQUEST = $request;
		delete_option( LimitSettings::OPTION );

		return $ok;
	}
);
