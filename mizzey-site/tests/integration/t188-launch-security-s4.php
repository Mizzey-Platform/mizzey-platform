<?php
/**
 * t188, NFR-05 (spec 070 slice 4, FR-005, FR-006, FR-011, K-1 to K-3, SC-003): request limits, page limits, the request
 * check on public writes, and the longest text each input takes.
 *
 * In the WordPress process, each limit set to a small number: past it every door of the action refuses (the Store API and
 * one sub-request inside a batch, the cart's AJAX and form doors, the wishlist, order tracking, reviews by REST and by
 * the form, checkout, product pages), under it it serves, and the window starts again. The command line, cron and staff
 * are never counted; a callback's route is counted to nothing. The counter table keeps no raw address and is swept.
 * Visitors cannot list users, orders or customers. The wishlist refuses a request without the visitor's nonce and gives
 * the one to use; the writes without a nonce refuse another site. Text over its longest length is refused, not cut.
 *
 * Not proved here: the status, headers and look of the 429 page in a browser (its headers cannot be read under the
 * command line, and the loopback address is never counted), and two real visitors through the proxy (K-5): staging.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\InPlace;
use MizzeySite\Accounts\TrackOrder;
use MizzeySite\Cart\CartLimits;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Reviews\ReviewEligibility;
use MizzeySite\Security\CatalogueLimit;
use MizzeySite\Security\InputLengths;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\RequestCounts;
use MizzeySite\Security\RequestLimits;
use MizzeySite\Wishlist\WishlistRoutes;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** A REST request answered in this process: its status, data and headers. */
function t188_rest( string $method, string $route, array $params = array(), array $headers = array() ): array {
	$request = new \WP_REST_Request( $method, $route );
	foreach ( $headers as $name => $value ) {
		$request->set_header( $name, $value );
	}
	foreach ( $params as $name => $value ) {
		$request->set_param( $name, $value );
	}
	$response = rest_do_request( $request );
	return array( 'status' => $response->get_status(), 'data' => (array) $response->get_data(), 'headers' => $response->get_headers() );
}

/** What a call that ends the request prints; the call is stopped where WordPress would end it. */
function t188_ending( callable $call ): string {
	$thrower = static fn () => static function ( $message = '' ): void {
		throw new \RuntimeException( is_string( $message ) ? $message : 'ended' );
	};
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_die_ajax_handler', $thrower );
	ob_start();
	$message = '';
	try {
		$call();
	} catch ( \RuntimeException $e ) {
		$message = $e->getMessage();
	} finally {
		$printed = (string) ob_get_clean();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_die_ajax_handler', $thrower );
	}
	return $printed . $message;
}

run(
	new Scenario( 't188-launch-security-s4', 'NFR-05 FR-005 FR-006 FR-011: request limits, page limits, request checks and input lengths' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$address = '203.0.113.188';
		$names   = array_keys( RequestLimits::limits() );
		$stored  = get_option( LimitSettings::OPTION, null );
		$server  = $_SERVER;
		$request = array( $_GET, $_POST, $_REQUEST ); // phpcs:ignore WordPress.Security.NonceVerification
		$user    = get_current_user_id();
		$forget  = static function () use ( $names, $address ): void {
			foreach ( $names as $name ) {
				Limiter::forget( $name, $address );
			}
		};
		$hashes = array();
		foreach ( RequestLimits::limits() as $name => $limit ) {
			$hashes[ $name ] = Limiter::counter( $limit, $address );
		}
		$comments = array();
		$s->on_finish(
			static function () use ( $forget, $stored, $server, $request, $user, $names, $hashes, $address, &$comments, $wpdb ): void {
				$_SERVER['REMOTE_ADDR'] = $address;
				$forget();
				if ( RefusalLog::ready() ) {
					// This run's refusals only: no visitor has a documentation address (203.0.113.0/24).
					foreach ( $names as $name ) {
						$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . RefusalLog::table() . ' WHERE limit_name = %s AND key_hash = %s', $name, $hashes[ $name ] ) ); // phpcs:ignore WordPress.DB
					}
				}
				foreach ( $comments as $comment ) {
					wp_delete_comment( $comment, true );
				}
				null === $stored ? delete_option( LimitSettings::OPTION ) : update_option( LimitSettings::OPTION, $stored );
				$_SERVER                       = $server;
				list( $_GET, $_POST, $_REQUEST ) = $request;
				remove_filter( 'mizzey_request_exempt', '__return_false' );
				remove_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
				wp_set_current_user( $user );
			}
		);
		/** Sets the numbers of the limits a part needs and starts their counts again. */
		$allow = static function ( array $numbers ) use ( $forget ): void {
			// The counter's windows are clock minutes: a part that starts at the end of one waits for the next.
			if ( time() % 60 > 45 ) {
				sleep( 61 - time() % 60 );
			}
			$rows = array();
			foreach ( $numbers as $name => $number ) {
				$rows[ $name ] = array( 'number' => $number, 'window' => 60 );
			}
			update_option( LimitSettings::OPTION, $rows );
			$forget();
		};

		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = $address;
		RequestCounts::install();
		RefusalLog::install();
		if ( ! defined( 'REST_REQUEST' ) ) {
			define( 'REST_REQUEST', true );
		}
		rest_get_server();
		wc_load_cart();
		add_filter( 'woocommerce_store_api_disable_nonce_check', '__return_true' );
		$check( RequestCounts::ready(), 'the request counter table is installed' );

		// ---- FR-006: lists of people and orders stay closed to visitors -------------------------------------------
		foreach ( array( '/wp/v2/users', '/wp/v2/users/1', '/wc/v3/orders', '/wc/v3/customers', '/wc/v2/orders', '/wc/v2/customers', '/wc/v1/orders', '/wc/v1/customers', '/wc-analytics/orders', '/wc-analytics/customers', '/wc-analytics/reports/customers' ) as $route ) {
			$answer = t188_rest( 'GET', $route );
			$check( in_array( $answer['status'], array( 401, 403, 404 ), true ), "FR-006 a visitor is refused {$route} ({$answer['status']})" );
		}

		// ---- K-3: who is never counted ------------------------------------------------------------------------------
		$allow( array( RequestLimits::STORE_API => 1 ) );
		$served = 0;
		for ( $i = 0; $i < 3; $i++ ) {
			$served += 429 !== t188_rest( 'GET', '/wc/store/v1/cart' )['status'] ? 1 : 0;
		}
		$check( 3 === $served, "K-3 the command line is never counted ({$served} of 3 served past a limit of 1)" );
		$check( array() === RequestLimits::doors( 'POST', '/mizzey/v1/stock', true ), 'K-3 the ERP stock route counts to no limit' );
		add_filter( 'mizzey_request_exempt', '__return_false' );

		// ---- FR-005: the Store API as a whole, and one request inside a batch ----------------------------------------
		$allow( array( RequestLimits::STORE_API => 2, RequestLimits::CART => 100 ) );
		$first  = t188_rest( 'GET', '/wc/store/v1/cart' );
		$second = t188_rest( 'GET', '/wc/store/v1/cart' );
		$third  = t188_rest( 'GET', '/wc/store/v1/cart' );
		$check( 200 === $first['status'] && 200 === $second['status'] && 429 === $third['status'], "K-1 Store API: {$first['status']}, {$second['status']}, then {$third['status']}" );
		$check( (int) ( $third['headers']['Retry-After'] ?? 0 ) > 0, 'K-1 the refusal says how long to wait' );
		$forget();
		$sub    = array( 'method' => 'POST', 'path' => '/wc/store/v1/cart/remove-item', 'body' => array( 'key' => 't188' ) );
		$batch  = t188_rest( 'POST', '/wc/store/v1/batch', array( 'requests' => array( $sub, $sub, $sub ) ) );
		$status = array_map( static fn ( $one ): int => (int) ( ( (array) $one )['status'] ?? 0 ), (array) ( $batch['data']['responses'] ?? array() ) );
		$check( 3 === count( $status ) && 429 !== $status[0] && 429 !== $status[1] && 429 === $status[2], 'FR-005 in a batch only the request past the number is refused (' . implode( ', ', $status ) . ')' );

		// ---- FR-006: product reads of the Store API -------------------------------------------------------------------
		$allow( array( RequestLimits::CATALOGUE => 1 ) );
		$reads = array( t188_rest( 'GET', '/wc/store/v1/products', array( 'per_page' => 1 ) )['status'], t188_rest( 'GET', '/wc/store/v1/products', array( 'per_page' => 1 ) )['status'] );
		$check( array( 200, 429 ) === $reads, 'FR-006 product reads: ' . implode( ', then ', $reads ) );

		// ---- FR-005: every door of the cart ----------------------------------------------------------------------------
		$product = $s->simple_product( 't188 cream', '120', null );
		$allow( array( RequestLimits::CART => 1 ) );
		$add = array( t188_rest( 'POST', '/wc/store/v1/cart/add-item', array( 'id' => $product->get_id(), 'quantity' => 1 ) )['status'], t188_rest( 'POST', '/wc/store/v1/cart/add-item', array( 'id' => $product->get_id(), 'quantity' => 1 ) )['status'] );
		$check( 429 !== $add[0] && 429 === $add[1], 'FR-005 cart, Store API: ' . implode( ', then ', $add ) );
		$check( str_contains( t188_ending( array( CartLimits::class, 'ajax' ) ), 'mizzey_cart_limit' ), 'FR-005 cart, wc-ajax and admin-ajax: refused at the same count' );
		foreach ( array( 'wc_ajax_add_to_cart', 'wp_ajax_nopriv_woocommerce_add_to_cart', 'wc_ajax_remove_from_cart' ) as $hook ) {
			$check( 0 === has_action( $hook, array( CartLimits::class, 'ajax' ) ), "FR-005 the check runs ahead of WooCommerce on {$hook}" );
		}
		foreach ( array( 'add-to-cart', 'update_cart' ) as $field ) {
			wc_clear_notices();
			$_GET[ $field ]     = (string) $product->get_id();
			$_REQUEST[ $field ] = $_GET[ $field ];
			CartLimits::form();
			$check( ! isset( $_REQUEST[ $field ], $_GET[ $field ] ) && 1 === wc_notice_count( 'error' ), "FR-005 cart, a form or link with {$field}: not run, one notice shown" );
		}
		wc_clear_notices();
		$forget();
		$_REQUEST['add-to-cart'] = (string) $product->get_id();
		CartLimits::form();
		$check( isset( $_REQUEST['add-to-cart'] ) && 0 === wc_notice_count( 'error' ), 'K-1 under the number the same link is served' );
		unset( $_REQUEST['add-to-cart'] );

		// ---- FR-005: checkout ------------------------------------------------------------------------------------------
		$allow( array( RequestLimits::CHECKOUT => 1 ) );
		$one = CheckoutPayment::refusal( 'none', true, false );
		$two = CheckoutPayment::refusal( 'none', true, false );
		$check( 'mizzey_checkout_payment' === ( $one['code'] ?? '' ) && 'mizzey_checkout_limited' === ( $two['code'] ?? '' ) && 429 === ( $two['status'] ?? 0 ) && ( $two['retry_after'] ?? 0 ) > 0, 'FR-005 checkout: the second submission is refused with 429 and a wait' );

		// ---- FR-005: order tracking ------------------------------------------------------------------------------------
		$allow( array( RequestLimits::TRACKING => 1 ) );
		$ask  = static fn (): array => TrackOrder::answer( array( TrackOrder::NONCE_FIELD => wp_create_nonce( TrackOrder::NONCE ), 'orderid' => '999999999', 'order_email' => 't188@example.invalid' ) );
		$miss = $ask();
		$over = $ask();
		$check( ! isset( $miss['refused'] ) && isset( $over['refused'] ), 'FR-005 order tracking: the second lookup is refused by its limit' );
		$check( $miss['failed'] && $over['failed'] && $miss['errors'] === $over['errors'], 'K-2 a refused lookup reads as any lookup that found nothing' );

		// ---- FR-011 and FR-005: the wishlist -----------------------------------------------------------------------------
		$allow( array( RequestLimits::WISHLIST => 100 ) );
		$id   = $product->get_id();
		$base = '/' . WishlistRoutes::NS . '/wishlist/items';
		foreach ( array( 'add' => array( 'POST', $base, array( 'id' => $id ) ), 'remove' => array( 'DELETE', "{$base}/{$id}", array() ), 'move to cart' => array( 'POST', "{$base}/{$id}/cart", array() ) ) as $what => list( $method, $route, $params ) ) {
			$none  = t188_rest( $method, $route, $params );
			$wrong = t188_rest( $method, $route, $params, array( 'X-Mizzey-Nonce' => 'not-a-nonce' ) );
			$check( 403 === $none['status'] && 403 === $wrong['status'] && 'mizzey_wishlist_bad_nonce' === ( $none['data']['code'] ?? '' ), "FR-011 wishlist {$what} for a guest: no nonce {$none['status']}, a wrong one {$wrong['status']}" );
		}
		$nonce = array( 'X-Mizzey-Nonce' => WishlistRoutes::nonce() );
		$good  = t188_rest( 'POST', $base, array( 'id' => $id ), $nonce );
		$check( $good['status'] >= 200 && $good['status'] < 300, "FR-011 wishlist add with the visitor's nonce is served ({$good['status']})" );
		$gone = t188_rest( 'DELETE', "{$base}/{$id}", array(), $nonce );
		$check( $gone['status'] >= 200 && $gone['status'] < 300, "FR-011 wishlist remove with the visitor's nonce is served ({$gone['status']})" );
		// Over HTTP: the refusal carries the nonce to use, and that nonce works for the same visitor.
		$url   = rest_url( ltrim( $base, '/' ) );
		$stale = sign_in_json( 'POST', $url, array( 'id' => $id ), array( 'X-Mizzey-Nonce' => 'stale' ) );
		$fresh = sign_in_header( $stale, 'X-Mizzey-Nonce' );
		$again = sign_in_json( 'POST', $url, array( 'id' => $id ), array( 'X-Mizzey-Nonce' => $fresh ), sign_in_jar( $stale['cookies'] ) );
		$check( 403 === $stale['status'] && '' !== $fresh && $again['status'] >= 200 && $again['status'] < 300, "FR-011 a stale page: {$stale['status']} with a fresh nonce, then {$again['status']}" );
		$allow( array( RequestLimits::WISHLIST => 1 ) );
		$writes = array( t188_rest( 'POST', $base, array( 'id' => $id ), $nonce )['status'], t188_rest( 'DELETE', "{$base}/{$id}", array(), $nonce )['status'] );
		$check( 429 !== $writes[0] && 429 === $writes[1], 'FR-005 wishlist: ' . implode( ', then ', $writes ) );

		// ---- FR-011: the public writes without a nonce refuse another site ------------------------------------------------
		$other = array( 'Origin' => 'https://other.example', 'Sec-Fetch-Site' => 'cross-site' );
		foreach ( array( 'recently-viewed' => array( 'id' => $id ), 'language' => array( 'language' => 'en' ), 'sign-in-link' => array( 'email' => 't188@example.invalid' ) ) as $route => $body ) {
			$answer = sign_in_json( 'POST', rest_url( "mizzey/v1/{$route}" ), $body, $other );
			$check( 403 === $answer['status'], "FR-011 another site's post to {$route} is refused ({$answer['status']})" );
		}
		$check( true === InPlace::fromThisSite(), 'FR-011 a request of this site passes the same check' );

		// ---- FR-005 and FR-011: reviews ------------------------------------------------------------------------------------
		$mail = static fn () => true;
		add_filter( 'pre_wp_mail', $mail );
		$s->on_finish( static function () use ( $mail ): void { remove_filter( 'pre_wp_mail', $mail ); } );
		sign_in_options( $s, array( 'woocommerce_enable_reviews' => 'yes' ) );
		$login    = 't188-' . wp_rand( 100000, 999999 );
		$customer = wp_insert_user( array( 'user_login' => $login, 'user_email' => "{$login}@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$ready    = ! is_wp_error( $customer ) && (int) $customer > 1;
		$check( $ready, 'a customer for the reviews' );
		if ( ! $ready ) {
			return false;
		}
		$s->track_user( (int) $customer );
		$balm  = $s->simple_product( 't188 balm', '60', null );
		$order = wc_create_order( array( 'customer_id' => $customer ) );
		$order->add_product( $product, 1 );
		$order->add_product( $balm, 1 );
		$order->set_billing_email( "{$login}@example.invalid" );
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
		// WordPress's own 15 seconds between comments answers 429 too; this proves the store's limit.
		add_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX );
		$s->on_finish( static function (): void { remove_filter( 'wp_is_comment_flood', '__return_false', PHP_INT_MAX ); } );
		$review = static function ( int $on, string $text ) use ( &$comments ): array {
			$answer = t188_rest( 'POST', '/wp/v2/comments', array( 'post' => $on, 'content' => $text, 'rating' => 5 ) );
			if ( 201 === $answer['status'] ) {
				$comments[] = (int) $answer['data']['id'];
			}
			return $answer;
		};
		$allow( array( RequestLimits::REVIEWS => 1 ) );
		$long = $review( $id, str_repeat( 'م', InputLengths::REVIEW + 1 ) );
		$check( 400 === $long['status'] && 'mizzey_review_long' === ( $long['data']['code'] ?? '' ), "FR-011 a review of 5,001 Arabic characters is refused ({$long['status']})" );
		$sent = $review( $id, str_repeat( 'م', InputLengths::REVIEW ) );
		$next = $review( $balm->get_id(), 'Lovely texture.' );
		$check( 201 === $sent['status'], "FR-011 one of 5,000 is taken: characters are counted, not bytes ({$sent['status']})" );
		$check( 429 === $next['status'] && 'comment_flood' !== ( $next['data']['code'] ?? '' ), "FR-005 reviews by REST: the next from the address is refused ({$next['status']})" );
		// The form without a script goes back to the product page, where the form says why.
		$to = '';
		$go = static function ( $location ) use ( &$to ): void {
			$to = (string) $location;
			throw new \RuntimeException( 'redirected' );
		};
		add_filter( 'wp_redirect', $go );
		$_POST['rating'] = '5';
		try {
			$made = wp_new_comment( array( 'comment_post_ID' => $balm->get_id(), 'comment_content' => 'Lovely texture.', 'comment_author' => 'Salma', 'comment_author_email' => "{$login}@example.invalid", 'comment_author_url' => '', 'user_id' => $customer, 'comment_type' => 'review' ), true );
			if ( is_int( $made ) ) {
				$comments[] = $made;
			}
		} catch ( \RuntimeException $e ) {
			unset( $e );
		} finally {
			remove_filter( 'wp_redirect', $go );
			unset( $_POST['rating'] );
		}
		$check( str_contains( $to, ReviewEligibility::BACK . '=' . ReviewEligibility::LIMITED ), 'FR-005 reviews by the form: the same count, back to the product page with the reason' );
		$forget();
		$comment = array( 'comment_post_ID' => $balm->get_id(), 'comment_content' => 'Lovely texture.', 'comment_type' => 'review', 'user_id' => (int) $customer );
		$_POST['rating']        = '5';
		$_SERVER['HTTP_ORIGIN'] = 'https://other.example';
		$foreign                = t188_ending( static fn () => ReviewEligibility::checkPost( $comment ) );
		unset( $_SERVER['HTTP_ORIGIN'] );
		$own = t188_ending( static fn () => ReviewEligibility::checkPost( $comment ) );
		unset( $_POST['rating'] );
		$check( '' !== $foreign && '' === $own, "FR-011 another site's review post with the customer's cookies is refused, the same post from this site is not" );
		wp_set_current_user( 0 );

		// ---- FR-011: lengths of names, address lines and notes -----------------------------------------------------------
		$allow( array( RequestLimits::STORE_API => 100, RequestLimits::CART => 100 ) );
		$name = static fn ( int $length ): array => t188_rest( 'POST', '/wc/store/v1/cart/update-customer', array( 'billing_address' => array( 'first_name' => str_repeat( 'م', $length ), 'last_name' => 'Ali', 'address_1' => '1 Street', 'city' => 'Cairo', 'country' => 'EG' ) ) );
		$fits = $name( InputLengths::NAME );
		$big  = $name( InputLengths::NAME + 1 );
		$text = (string) ( $big['data']['message'] ?? '' );
		$check( 400 === $big['status'] && InputLengths::message( InputLengths::NAME ) === $text, "FR-011 a name of 101 characters is refused with its sentence ({$big['status']}: {$text})" );
		$check( InputLengths::message( InputLengths::NAME ) !== (string) ( $fits['data']['message'] ?? '' ), "FR-011 a name of 100 is not refused for its length ({$fits['status']})" );
		$check( array( 'billing_address_1' => InputLengths::ADDRESS ) === InputLengths::over( array( 'billing_address_1' => str_repeat( 'ش', InputLengths::ADDRESS + 1 ), 'billing_city' => 'Cairo' ) ), 'FR-011 an address line of 201 is over, a short one is not' );
		$errors = new \WP_Error();
		InputLengths::classic_checkout( array( 'order_comments' => str_repeat( 'ن', InputLengths::NOTE + 1 ) ), $errors );
		$check( array( 'order_comments_length' ) === $errors->get_error_codes(), 'FR-011 a note of 501 is refused at the classic checkout' );

		// ---- SC-003 and K-1: what the counter keeps, and when it ends ----------------------------------------------------
		$table = RequestCounts::table();
		$allow( array( RequestLimits::STORE_API => 1 ) );
		$now = time();
		Limiter::attempt( RequestLimits::STORE_API, null, $now );
		$held = Limiter::attempt( RequestLimits::STORE_API, null, $now );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE key_hash = %s", $hashes[ RequestLimits::STORE_API ] ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$check( ! $held->allowed && array() !== $rows && ! str_contains( (string) wp_json_encode( $rows ), '203.0.113' ), 'SC-003 the counter has rows for the address and none of them shows it' );
		$check( Limiter::attempt( RequestLimits::STORE_API, null, $now + 61 )->allowed, 'K-1 the window over, the address is served again' );
		RequestCounts::sweep( LimitSettings::all(), 0, $now + 200 );
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE key_hash = %s", $hashes[ RequestLimits::STORE_API ] ) ); // phpcs:ignore WordPress.DB
		$check( 0 === $left, "the sweep removes finished windows and holds ({$left} left)" );

		// ---- FR-006: pages, last, as a refusal holds for the rest of the request ------------------------------------------
		$allow( array( RequestLimits::CATALOGUE => 1 ) );
		$page = static function ( array $vars ): \WP {
			$wp             = new \WP();
			$wp->query_vars = $vars;
			CatalogueLimit::count( $wp );
			return $wp;
		};
		$page( array( 'pagename' => 'about' ) );
		$page( array( 'pagename' => 'about' ) );
		$check( null === CatalogueLimit::refusal(), 'FR-006 a page that lists no products is not counted' );
		$page( array( 'product' => $product->get_slug(), 'post_type' => 'product' ) );
		$check( null === CatalogueLimit::refusal(), 'FR-006 a product page under the number is served' );
		$search = $page( array( 's' => 'cream' ) );
		$refuse = CatalogueLimit::refusal();
		$check( null !== $refuse && $refuse->retryAfter > 0 && array( 'error' => '404' ) === $search->query_vars, 'FR-006 the next, a search, is refused before any product is read' );
		$theme = dirname( __DIR__, 3 ) . '/mizzey-theme/inc/';
		foreach ( array( 'icons', 'components', 'not-found' ) as $part ) {
			if ( ! function_exists( 'MizzeySite\Theme\NotFound\render' ) && is_file( "{$theme}{$part}.php" ) ) {
				require_once "{$theme}{$part}.php";
			}
		}
		$drawn = function_exists( 'MizzeySite\Theme\NotFound\render' ) ? (string) \MizzeySite\Theme\NotFound\render() : '';
		$check( str_contains( $drawn, 'mizzey-not-found__title' ) && str_contains( $drawn, esc_html( CatalogueLimit::heading() ) ) && ! str_contains( $drawn, '<form' ), 'FR-006 the refusal is the drawn page with its own words and no search' );

		return $ok;
	}
);
