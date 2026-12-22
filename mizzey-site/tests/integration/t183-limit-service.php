<?php
/**
 * t183, NFR-05 (spec 070 slice 1, FR-000, K-1, K-2, SC-003): the one limit service.
 *
 * In the WordPress process, with two limits the scenario declares through `mizzey_limits`: past its number a limit
 * refuses with the seconds to wait and a translated sentence, under it it serves, and the window starts again once it
 * has passed. Two visitors on two addresses have two counts (FR-000); two addresses of one IPv6 /64 have one; an
 * address that is the proxy's or the server's own counts nothing. Checking counts nothing and recording only counts.
 * A phone number typed two ways is one key. The store's setting replaces the declared number. Each refusal is kept in
 * the refusal record with its key hashed, never the raw address or phone. A refused REST request answers 429 with
 * Retry-After, whether the route returns the response or the error.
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
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\TooManyRequests;

require_once __DIR__ . '/_bootstrap.php';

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
			return $limits;
		};
		add_filter( 'mizzey_limits', $declare );
		$stored = get_option( LimitSettings::OPTION, null );
		$remote = $_SERVER['REMOTE_ADDR'] ?? null;
		$start  = time();
		$names  = array( 't183_address', 't183_phone' );
		$keys   = array(
			array( 't183_address', '203.0.113.10' ),
			array( 't183_address', '203.0.113.11' ),
			array( 't183_address', '2001:db8:183:1::1' ),
			array( 't183_address', '2001:db8:183:2::1' ),
			array( 't183_phone', '01012345678' ),
		);
		$forget = static function () use ( $keys ): void {
			foreach ( $keys as list( $name, $identity ) ) {
				Limiter::forget( $name, $identity );
			}
		};
		$s->on_finish(
			static function () use ( $forget, $declare, $stored, $remote, $names, $wpdb ): void {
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
		$_SERVER['REMOTE_ADDR'] = '203.0.113.11';
		$check( Limiter::attempt( 't183_address' )->allowed, 'FR-000 a second visitor on another address has a count of their own' );
		$later = Limiter::attempt( 't183_address', '203.0.113.10', time() + 61 );
		$check( $later->allowed, 'K-1 once the window has passed, the first visitor is served again' );

		$_SERVER['REMOTE_ADDR'] = '2001:db8:183:1::1';
		Limiter::attempt( 't183_address' );
		Limiter::attempt( 't183_address' );
		Limiter::attempt( 't183_address' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:183:1:ffff::9';
		$check( ! Limiter::attempt( 't183_address' )->allowed, 'FR-000 two addresses of one IPv6 /64 share one count' );
		$_SERVER['REMOTE_ADDR'] = '2001:db8:183:2::1';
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
		$check( ( $counts['t183_address'] ?? 0 ) >= 2 && ( $counts['t183_phone'] ?? 0 ) >= 1, 'each refusal is kept in the refusal record (' . wp_json_encode( $counts ) . ')' );
		$table  = RefusalLog::table();
		$rows   = $wpdb->get_col( "SELECT CONCAT(limit_name, '|', key_hash) FROM {$table} WHERE limit_name LIKE 't183\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$raw    = array_filter( $rows, static fn ( $r ) => 1 === preg_match( '/203\.0\.113|2001:db8|01012345678|1012345678/', (string) $r ) );
		$check( array() !== $rows && array() === $raw, 'SC-003 the record keeps the key hashed, never the address or the phone' );
		$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$check( array( 'id', 'limit_name', 'key_hash', 'refused_at' ) === $columns, 'SC-003 the record has no column for a raw address, phone or email' );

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
		add_action( 'rest_api_init', $route );
		$server  = rest_get_server();
		$request = new \WP_REST_Request( 'GET', '/mizzey-test/v1/t183' );
		$routed  = apply_filters( 'rest_post_dispatch', rest_ensure_response( $server->dispatch( $request ) ), $server, $request );
		$headers = $routed->get_headers();
		$check( 429 === $routed->get_status() && isset( $headers['Retry-After'] ) && (int) $headers['Retry-After'] > 0, 'a route that returns the error answers 429 with Retry-After too' );
		remove_action( 'rest_api_init', $route );

		return $ok;
	}
);
