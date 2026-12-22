<?php
/**
 * t184, NFR-05 (spec 070 slice 2, FR-001, FR-013, SC-003): Turnstile on the shopper forms.
 *
 * In the WordPress process, with Cloudflare's published test keys set as the store's setting: with no keys the forms
 * carry no slot and every token holds; with keys the sign-in form prints its slot in the page's language and queues
 * our script, never Cloudflare's own. Cloudflare's always-pass secret lets a token through and its always-fail secret
 * refuses it, as does an empty token; each refusal is kept in the refusal record, hashed. When Cloudflare cannot be
 * reached the token holds, the operations role is told and the record keeps a `turnstile_open` row (the Edge Case).
 * The sign-in, registration and lost-password checks add the "Please try again" error; guest checkout through the
 * Store API is refused with 403, while a signed-in shopper and paying an existing order are not challenged. The review
 * form prints SignupCheck's hidden token and trap beside its slot (FR-013), and a review token is good for reviews only.
 *
 * Two checks ask Cloudflare's siteverify with the test secrets, so they need the network. Nothing is left behind: the
 * setting, the record's rows and the monitoring quiet hour are restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Security\Monitoring;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\Turnstile;
use MizzeySite\Security\TurnstileSettings;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't184-turnstile', 'NFR-05 FR-001: Turnstile on the six forms, test keys, failing open with an alert' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$pass   = array( 'site' => '1x00000000000000000000AA', 'secret' => '1x0000000000000000000000000000000AA' );
		$fail   = array( 'site' => '2x00000000000000000000AB', 'secret' => '2x0000000000000000000000000000000AA' );
		$stored = get_option( TurnstileSettings::OPTION, null );
		$quiet  = 'mizzey_monitor_' . md5( 'integration|Cloudflare Turnstile' );
		$since  = gmdate( 'Y-m-d H:i:s', time() - 1 );
		$sink   = Monitoring::$sink;
		$told   = array();
		$post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$s->on_finish(
			static function () use ( $stored, $quiet, $since, $sink, $post, $wpdb ): void {
				null === $stored ? delete_option( TurnstileSettings::OPTION ) : update_option( TurnstileSettings::OPTION, $stored, false );
				delete_transient( $quiet );
				Monitoring::$sink = $sink;
				$_POST            = $post;
				wp_set_current_user( 0 );
				if ( RefusalLog::ready() ) {
					$table = RefusalLog::table();
					$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE limit_name IN (%s, %s) AND refused_at >= %s", Turnstile::REFUSED, Turnstile::OPENED, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				}
			}
		);
		$rows = static function ( string $name ) use ( $wpdb, $since ): array {
			if ( ! RefusalLog::ready() ) {
				return array();
			}
			$table = RefusalLog::table();
			return $wpdb->get_col( $wpdb->prepare( "SELECT key_hash FROM {$table} WHERE limit_name = %s AND refused_at >= %s", $name, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};
		$login = static function (): string {
			ob_start();
			do_action( 'woocommerce_login_form' );
			return (string) ob_get_clean();
		};
		$token = static fn ( string $n ): string => 'XXXX.DUMMY.TOKEN.XXXX.t184.' . $n . '.' . wp_rand();

		// ---- No keys: off ---------------------------------------------------------------------------------------------
		delete_option( TurnstileSettings::OPTION );
		$check( ! TurnstileSettings::ready( 'managed' ) && ! str_contains( $login(), 'data-mizzey-turnstile' ), 'FR-001 with no keys the sign-in form carries no slot' );
		$check( Turnstile::verify( 'sign-in', '' ), 'FR-001 with no keys every token holds, the empty one too' );

		// ---- The slot ---------------------------------------------------------------------------------------------------
		update_option( TurnstileSettings::OPTION, $pass, false );
		$slot = $login();
		$check( str_contains( $slot, 'data-mizzey-turnstile="sign-in"' ) && str_contains( $slot, 'data-sitekey="' . $pass['site'] . '"' ), 'FR-001 with keys the sign-in form prints its slot with the site key' );
		$check( wp_script_is( Turnstile::SCRIPT, 'enqueued' ) && ! str_contains( $slot, 'challenges.cloudflare.com' ), 'FR-001 our script is queued and Cloudflare\'s is not in the page until the shopper starts' );
		$check( 'ar-eg' === Turnstile::language( 'ar' ) && 'en' === Turnstile::language( 'en_US' ), 'K-2 the widget speaks the page\'s language' );

		// ---- Cloudflare's test secrets (network) ------------------------------------------------------------------------
		$check( Turnstile::verify( 'sign-in', $token( 'pass' ) ), 'FR-001 the always-pass test secret lets a token through' );
		update_option( TurnstileSettings::OPTION, $fail, false );
		$check( ! Turnstile::verify( 'sign-in', $token( 'fail' ) ), 'FR-001 the always-fail test secret refuses a token' );
		$check( ! Turnstile::verify( 'sign-in', '' ), 'FR-001 an empty token is refused' );
		$kept = $rows( Turnstile::REFUSED );
		$address = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$check( count( $kept ) >= 2 && array() === array_filter( $kept, static fn ( $k ) => '' !== $address && str_contains( (string) $k, $address ) ), 'FR-014 SC-003 each refusal is kept in the record, the address hashed' );

		// ---- The forms' errors ------------------------------------------------------------------------------------------
		$_POST = array( Turnstile::FIELD => $token( 'form' ) );
		$errors = apply_filters( 'woocommerce_process_login_errors', new \WP_Error(), 'someone', 'secret' );
		$check( $errors instanceof \WP_Error && $errors->get_error_message( 'mizzey_turnstile' ) === Turnstile::message(), 'FR-001 a refused sign-in reads "Please try again"' );
		$_POST  = array( Turnstile::FIELD => $token( 'register' ) );
		$errors = apply_filters( 'woocommerce_process_registration_errors', new \WP_Error(), 'someone', 'secret', 'someone@example.invalid' );
		$check( $errors instanceof \WP_Error && $errors->has_errors(), 'FR-001 a refused registration has an error' );
		$_POST  = array( 'wc_reset_password' => 'true', Turnstile::FIELD => $token( 'lost' ) );
		$errors = new \WP_Error();
		Turnstile::lostPassword( $errors );
		$check( $errors->has_errors(), 'FR-001 a refused lost-password request has an error' );

		// ---- Guest checkout through the Store API -----------------------------------------------------------------------
		$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_param( 'payment_data', array( array( 'key' => Turnstile::PAYMENT_KEY, 'value' => $token( 'checkout' ) ) ) );
		$status = 0;
		try {
			Turnstile::checkout( null, $request );
		} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $e ) {
			$status = 'mizzey_turnstile' === $e->getErrorCode() ? (int) $e->getCode() : -1;
		}
		$check( 403 === $status, 'FR-001 a guest checkout with a refused token is refused with 403' );
		$existing = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout/123' );
		$open     = true;
		try {
			Turnstile::checkout( null, $existing );
		} catch ( \Throwable $e ) {
			$open = false;
		}
		$staff = get_users( array( 'number' => 1, 'fields' => 'ID' ) );
		wp_set_current_user( (int) ( $staff[0] ?? 0 ) );
		try {
			Turnstile::checkout( null, $request );
		} catch ( \Throwable $e ) {
			$open = false;
		}
		wp_set_current_user( 0 );
		$check( $open, 'FR-001 paying an existing order and a signed-in checkout are not challenged' );

		// ---- Cloudflare unreachable: open, told -------------------------------------------------------------------------
		delete_transient( $quiet );
		Monitoring::$sink = static function ( array $entry ) use ( &$told ): void {
			$told[] = $entry;
		};
		$down = static fn ( $pre, $args, $url ) => str_contains( (string) $url, 'challenges.cloudflare.com' ) ? new \WP_Error( 'http_request_failed', 't184: Cloudflare is down' ) : $pre;
		add_filter( 'pre_http_request', $down, 10, 3 );
		$held = Turnstile::verify( 'sign-in', $token( 'down' ) );
		remove_filter( 'pre_http_request', $down, 10 );
		$check( $held, 'Edge Case: with Cloudflare unreachable the form goes through' );
		$check( array() !== $told && 'integration' === ( $told[0]['kind'] ?? '' ), 'FR-001 the operations role is told that the check failed open' );
		$check( array() !== $rows( Turnstile::OPENED ), 'FR-014 the record keeps the check that failed open' );

		// ---- The review form (FR-013) -----------------------------------------------------------------------------------
		$product = get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => 1 ) );
		if ( $product ) {
			$GLOBALS['post'] = $product[0];
			setup_postdata( $product[0] );
			ob_start();
			do_action( 'comment_form_logged_in_after' );
			$form = (string) ob_get_clean();
			wp_reset_postdata();
			$check( str_contains( $form, SignupCheck::FIELD_TOKEN ) && str_contains( $form, SignupCheck::FIELD_TRAP ) && str_contains( $form, 'data-mizzey-turnstile="review"' ), 'FR-013 the review form carries the signup token, the trap and the slot' );
		} else {
			$check( false, 'FR-013 a published product to draw the review form on' );
		}
		$review = SignupCheck::issue( 'review', time() - 10 );
		$check( null !== SignupCheck::inspect( 'review', $review, '' ) && null === SignupCheck::inspect( 'account', $review, '' ), 'FR-013 a review token is good for reviews only' );

		return $ok;
	}
);
