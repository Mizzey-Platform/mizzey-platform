<?php
/**
 * t184, NFR-05 (spec 070 slice 2, FR-001, FR-013, SC-003): Turnstile on the shopper forms.
 *
 * In the WordPress process, with Cloudflare's published test keys set as the store's setting: with no keys the forms
 * carry no slot and every token holds; with keys the sign-in form prints its slot in the page's language, and the page
 * names our script module without loading it, nor Cloudflare's own, with a line for a browser with script off. Cloudflare's always-pass secret lets
 * a token through, once and for its own form only (a second request with it, or the register form, is refused), and
 * its always-fail secret refuses one, as does an empty token while Cloudflare can be reached; each refusal is counted
 * in the refusal record, hashed. When Cloudflare cannot be reached a token, or no token, holds, the operations role is
 * told and the record counts a `turnstile_open` refusal (the Edge Case). The sign-in, registration and lost-password
 * checks add the "Please try again" error; guest checkout through the Store API is refused with 403 and its own
 * sentence, while a signed-in shopper and paying an existing order are not challenged. The product page's review form,
 * drawn for a customer with a delivered order, carries SignupCheck's hidden token and trap and the slot (FR-013), and
 * both doors refuse a review without the challenge's token: the REST comments route its script posts to, and the form
 * posted with script off to wp-comments-post.php, by real HTTP.
 *
 * Two checks ask Cloudflare's siteverify with the test secrets, so they need the network. Nothing is left behind: the
 * setting, the record's rows and the monitoring quiet hour are restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Reviews\ReviewEligibility;
use MizzeySite\Security\Monitoring;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\Turnstile;
use MizzeySite\Security\TurnstileSettings;
use MizzeySite\Storefront\ProductDetails;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';
require_once __DIR__ . '/_sign_in.php';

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
		$real   = array( 'site' => $pass['site'], 'secret' => 't184-not-a-published-secret' );
		$stored = get_option( TurnstileSettings::OPTION, null );
		$quiet  = 'mizzey_monitor_' . md5( 'integration|Cloudflare Turnstile' );
		// The record keeps one row per minute and key, so rows are read from this minute's start, as counts.
		$since  = gmdate( 'Y-m-d H:i:00', time() );
		// The "Cloudflare reachable" flag is kept per secret.
		$reach  = array_map( static fn ( array $keys ): string => 'mizzey_turnstile_reach_' . substr( hash( 'sha256', $keys['secret'] ), 0, 16 ), array( $pass, $fail, $real ) );
		$sink   = Monitoring::$sink;
		$told   = array();
		$post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$s->on_finish(
			static function () use ( $stored, $quiet, $since, $sink, $post, $wpdb, $reach ): void {
				null === $stored ? delete_option( TurnstileSettings::OPTION ) : update_option( TurnstileSettings::OPTION, $stored, false );
				delete_transient( $quiet );
				array_map( 'delete_transient', $reach );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'mizzey_turnstile_claim_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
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
		$counted = static function ( string $name ) use ( $wpdb, $since ): int {
			if ( ! RefusalLog::ready() ) {
				return 0;
			}
			$table = RefusalLog::table();
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(refusals), 0) FROM {$table} WHERE limit_name = %s AND refused_at >= %s", $name, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};
		// A fresh request, as far as Turnstile's memory of this one goes: only the claim stored in the database remains.
		$fresh = static function (): void {
			$taken = new \ReflectionProperty( Turnstile::class, 'taken' );
			$taken->setAccessible( true );
			$taken->setValue( null, array() );
		};
		array_map( 'delete_transient', $reach );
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
		$page  = two_factor_http( 'GET', get_permalink( wc_get_page_id( 'myaccount' ) ) )['body'];
		$named = 1 === preg_match( '#<script[^>]*type="importmap"[^>]*>(.*?)</script>#s', $page, $map ) && str_contains( $map[1], Turnstile::MODULE );
		$rest  = isset( $map[0] ) ? str_replace( $map[0], '', $page ) : $page;
		$check( $named && str_contains( $page, 'data-mizzey-turnstile="sign-in"' ), 'FR-001 the My Account page carries the slot and names our script module in its import map' );
		$check( ! str_contains( $rest, 'assets/turnstile.js' ) && ! str_contains( $page, 'challenges.cloudflare.com' ), 'FR-001 the page loads neither our script nor Cloudflare\'s until the shopper starts on the form' );
		$plain = two_factor_http( 'GET', home_url( '/' ) )['body'];
		$named = 1 === preg_match( '#<script[^>]*type="importmap"[^>]*>(.*?)</script>#s', $plain, $map ) && str_contains( $map[1], Turnstile::MODULE );
		$check( $named && ! str_contains( str_replace( $map[0] ?? '', '', $plain ), 'assets/turnstile.js' ), 'FR-001 a page with no slot names the module too and loads nothing, so a move in place to a challenged page is not refused' );
		$check( 'ar-eg' === Turnstile::language( 'ar' ) && 'en' === Turnstile::language( 'en_US' ), 'K-2 the widget speaks the page\'s language' );
		$check( str_contains( $slot, '<noscript>' ) && str_contains( $slot, 'Turn on JavaScript in your browser to continue.' ), 'FR-001 with script off the slot asks the shopper to turn it on' );

		// ---- Cloudflare's test secrets (network) ------------------------------------------------------------------------
		$before = $counted( Turnstile::REFUSED );
		$check( Turnstile::verify( 'sign-in', $token( 'pass' ) ), 'FR-001 the always-pass test secret lets a token through' );
		// One use is for real keys: with the published ones every widget makes the same token. So a secret that is not
		// one of them, and siteverify's answer to a real token.
		$answer = static fn ( $pre, $args, $url ) => str_contains( (string) $url, '/turnstile/v0/siteverify' )
			? array( 'headers' => array(), 'body' => (string) wp_json_encode( array( 'success' => true, 'action' => 'sign-in', 'hostname' => wp_parse_url( home_url(), PHP_URL_HOST ), 'error-codes' => array() ) ), 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array() )
			: $pre;
		update_option( TurnstileSettings::OPTION, $real, false );
		add_filter( 'pre_http_request', $answer, 10, 3 );
		$once = $token( 'real' );
		$check( Turnstile::verify( 'sign-in', $once ), 'FR-001 a real token passes its own form' );
		$check( ! Turnstile::verify( 'register', $once ), 'FR-001 a sign-in token never passes the register form' );
		$fresh();
		$check( ! Turnstile::verify( 'sign-in', $once ), 'FR-001 a token serves one request: a second request with it is refused' );
		remove_filter( 'pre_http_request', $answer, 10 );
		update_option( TurnstileSettings::OPTION, $fail, false );
		$check( ! Turnstile::verify( 'sign-in', $token( 'fail' ) ), 'FR-001 the always-fail test secret refuses a token' );
		$check( ! Turnstile::verify( 'sign-in', '' ), 'FR-001 an empty token is refused while Cloudflare can be reached' );
		$kept    = $rows( Turnstile::REFUSED );
		$address = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$check( $counted( Turnstile::REFUSED ) - $before >= 4 && array() !== $kept && array() === array_filter( $kept, static fn ( $k ) => '' !== $address && str_contains( (string) $k, $address ) ), 'FR-014 SC-003 each refusal is counted in the record, the address hashed (' . ( $counted( Turnstile::REFUSED ) - $before ) . ')' );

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
		$frame = CheckoutPayment::failure( 'mizzey_turnstile', Turnstile::message() );
		$check( 'challenge' === $frame['state'] && str_contains( $frame['text'], 'confirm this order came from you' ), 'FR-001 a refused guest checkout reads its own sentence, not "something went wrong"' );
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
		$opened = $counted( Turnstile::OPENED );
		add_filter( 'pre_http_request', $down, 10, 3 );
		$held  = Turnstile::verify( 'sign-in', $token( 'down' ) );
		$empty = Turnstile::verify( 'register', '' );
		array_map( 'delete_transient', $reach );
		$probed = Turnstile::verify( 'lost-password', '' );
		remove_filter( 'pre_http_request', $down, 10 );
		array_map( 'delete_transient', $reach );
		$check( $held, 'Edge Case: with Cloudflare unreachable the form goes through' );
		$check( $empty && $probed, 'Edge Case: with Cloudflare unreachable a form with no token goes through too, from the last outcome and from a probe' );
		$check( array() !== $told && 'integration' === ( $told[0]['kind'] ?? '' ), 'FR-001 the operations role is told that the check failed open' );
		$check( $counted( Turnstile::OPENED ) - $opened >= 3, 'FR-014 the record counts each check that failed open (' . ( $counted( Turnstile::OPENED ) - $opened ) . ')' );

		// ---- The review form (FR-013): the product page's own form, for a customer who may review -----------------------
		update_option( TurnstileSettings::OPTION, $pass, false );
		$product  = $s->simple_product( 't184 review fixture', '90', null );
		$customer = wp_insert_user( array( 'user_login' => 't184_' . wp_rand(), 'user_email' => 't184_' . wp_rand() . '@example.invalid', 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		if ( is_wp_error( $customer ) ) {
			$check( false, 'setup: a customer to review with (' . $customer->get_error_message() . ')' );
			return $ok;
		}
		$s->track_user( (int) $customer );
		$order = wc_create_order( array( 'customer_id' => (int) $customer ) );
		$order->add_product( $product, 1 );
		$order->calculate_totals();
		$order->save();
		$s->track_order( $order->get_id() );
		foreach ( array( 'processing', 'preparing', 'shipped', 'completed' ) as $step ) {
			$order = wc_get_order( $order->get_id() );
			if ( $order->get_status() !== $step ) {
				$order->update_status( $step );
			}
		}
		wp_set_current_user( (int) $customer );
		$form = ProductDetails::render( wc_get_product( $product->get_id() ) );
		$check( str_contains( $form, 'mizzey-review-entry__form' ) && str_contains( $form, 'name="' . SignupCheck::FIELD_TOKEN . '"' ) && str_contains( $form, 'name="' . SignupCheck::FIELD_TRAP . '"' ) && str_contains( $form, 'data-mizzey-turnstile="review"' ), 'FR-013 the product page\'s review form carries the signup token, the trap and the slot' );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', $product->get_id() );
		$request->set_param( 'content', 't184: no challenge token.' );
		$request->set_param( 'rating', 5 );
		$request->set_param( SignupCheck::FIELD_TOKEN, SignupCheck::issue( 'review', time() - 10 ) );
		$request->set_param( SignupCheck::FIELD_TRAP, '' );
		$refused = rest_do_request( $request );
		ReviewEligibility::unlock();
		wp_set_current_user( 0 );
		$check( 403 === $refused->get_status() && 'mizzey_turnstile' === ( $refused->get_data()['code'] ?? '' ), 'FR-001 the REST route the review form\'s script posts to refuses a review without the challenge\'s token (' . $refused->get_status() . ')' );

		// The same form with script off, by real HTTP: every field the page drew, and no challenge token. Then the same
		// page's fields with a token, so the refusal is the challenge's and nothing else's.
		$cookies = array( new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( (int) $customer, time() + HOUR_IN_SECONDS, 'logged_in' ) ) ) );
		$page    = two_factor_http( 'GET', get_permalink( $product->get_id() ), array(), $cookies );
		$fields  = array( 'comment_post_ID' => (string) $product->get_id(), 'comment' => 't184: with script off.', 'rating' => '5', 'comment_parent' => '0', SignupCheck::FIELD_TOKEN => two_factor_field( $page['body'], SignupCheck::FIELD_TOKEN ), SignupCheck::FIELD_TRAP => two_factor_field( $page['body'], SignupCheck::FIELD_TRAP ), ReviewEligibility::NONCE_FIELD => two_factor_field( $page['body'], ReviewEligibility::NONCE_FIELD ) );
		$kept    = static function () use ( $product ): array {
			wp_cache_set_last_changed( 'comment' ); // The review is stored by another process: this one's kept answer is stale.
			return get_comments( array( 'post_id' => $product->get_id(), 'status' => 'all', 'fields' => 'ids' ) );
		};
		$s->on_finish( static function () use ( $kept ): void { foreach ( $kept() as $id ) { wp_delete_comment( (int) $id, true ); } } );
		$check( '' !== $fields[ SignupCheck::FIELD_TOKEN ], 'setup: the product page\'s form carries the timing token' );
		sleep( SignupCheck::MIN_AGE + 1 );
		$posted = two_factor_http( 'POST', site_url( '/wp-comments-post.php' ), $fields, $cookies );
		$check( 403 === $posted['status'] && array() === $kept() && str_contains( $posted['body'], esc_html( Turnstile::message() ) ), 'FR-001 with script off the review form\'s post is refused with "Please try again." and nothing is stored (' . $posted['status'] . ')' );
		$posted = two_factor_http( 'POST', site_url( '/wp-comments-post.php' ), $fields + array( Turnstile::FIELD => $token( 'review' ) ), $cookies );
		$check( 302 === $posted['status'] && 1 === count( $kept() ), 'FR-001 the same post with a good token is stored: only the challenge refused it (' . $posted['status'] . ')' );
		// A registration the challenge refuses in place, every field right: the emptied password takes the focus.
		$account = wc_get_page_permalink( 'myaccount' );
		$page    = two_factor_http( 'GET', add_query_arg( 'tab', 'register', $account ) );
		$email   = uniqid( 't184-', false ) . '@example.invalid';
		$posted  = sign_in_in_place( 'POST', $account, array( CompleteProfile::FIRST => 'Nour', CompleteProfile::LAST => 'Hassan', 'email' => $email, 'password' => 'Pw1-' . wp_generate_password( 18, false ), RegistrationForm::TERMS => 'yes', 'woocommerce-register-nonce' => two_factor_field( $page['body'], 'woocommerce-register-nonce' ), '_wp_http_referer' => wp_parse_url( $account, PHP_URL_PATH ), 'register' => 'Register', SignupCheck::FIELD_TOKEN => SignupCheck::issue( 'account', time() - 10 ), SignupCheck::FIELD_TRAP => '' ), $page['cookies'] );
		$check( false === get_user_by( 'email', $email ) && Turnstile::message() === ( $posted['json']['notice'] ?? '' ) && '#reg_password' === ( $posted['json']['focus'] ?? '' ), 'FR-001 a registration the check refuses says "Please try again." and gives the focus to the emptied password (' . ( $posted['json']['focus'] ?? 'no answer' ) . ')' );
		$review = SignupCheck::issue( 'review', time() - 10 );
		$check( null !== SignupCheck::inspect( 'review', $review, '' ) && null === SignupCheck::inspect( 'account', $review, '' ), 'FR-013 a review token is good for reviews only' );

		return $ok;
	}
);
