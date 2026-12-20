<?php
/**
 * t139: a shopper never reads a stock number, and the shop's public data gives none, except the limit the quantity
 * steppers need. A status is shown, and a refusal asks for a lower quantity.
 *
 * Criteria: specs/066-stage-2-shop-front AC-6 (PLP-03, PDP-06), specs/018-cart AC-7 (CART-10).
 *
 * Run through the suite runner, or: wp eval-file mizzey-site/tests/integration/t139-no-stock-number.php
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\FixtureStockSource;

// Before the REST routes are made: a batch of the Store API may then hold a GET, as an extension may allow.
add_filter( '__experimental_woocommerce_store_api_batch_request_methods', static fn ( array $methods ): array => array_merge( $methods, array( 'GET' ) ) );

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_workflows.php';

/** A page or an answer that prints a stock figure. */
const T139_FIGURE = '~Only \d+ left|\d+ left in|\d+ in stock|\d+ available|بقي \d+|"left":\s*\d|&quot;left&quot;:\s*\d|max_qty(?:"|&quot;):\s*\d|low_stock_remaining(?:"|&quot;):\s*\d~u';

/**
 * Every most a stepper may ask for in a page's or an answer's script context (`data-wp-context`): the product's, the
 * simple product's and each variation's. The owner's rule (1 December 2026): none of them is the stock.
 */
function t139_maxes( string $html ): array {
	$found = array();
	$tags  = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		if ( ! is_array( $context ) ) {
			continue;
		}
		array_walk_recursive(
			$context,
			static function ( $value, $key ) use ( &$found ): void {
				if ( 'max' === $key ) {
					$found[] = (int) $value;
				}
			}
		);
	}
	return $found;
}

/** A fresh Store API session: its nonce and cookies. */
function t139_store(): array {
	$cart = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ) );
	return array( 'auth' => array( 'Nonce' => sign_in_header( $cart, 'nonce' ) ), 'cookies' => $cart['cookies'] );
}

/** What a page's steppers say at their limit, by surface, and how many empty lines wait for the words. */
function t139_limits( string $html ): array {
	$said = array();
	$line = 0;
	$tags = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$word = $tags->get_attribute( 'data-limit-word' );
		if ( is_string( $word ) ) {
			$on            = $tags->has_class( 'mizzey-buy__stepper' ) ? 'page' : ( null === $tags->get_attribute( 'data-wp-on--mizzey-hold-end' ) ? 'sheet' : 'cart' );
			$said[ $on ][] = $word;
		}
		$line += $tags->has_class( 'mizzey-limit' ) && 'status' === $tags->get_attribute( 'role' ) && null === $tags->get_attribute( 'hidden' ) ? 1 : 0;
	}
	return array( array_map( 'array_unique', $said ), $line, array_sum( array_map( 'count', $said ) ) );
}

/** The refusal of an answer, as a shopper reads it. */
function t139_said( array $answer ): string {
	return wp_strip_all_tags( html_entity_decode( (string) ( $answer['data']['message'] ?? '' ), ENT_QUOTES ) );
}

run(
	new Scenario( 't139-no-stock-number', 'AC-6 PLP-03 PDP-06 CART-10: no stock number is shown or given' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$w      = new Workflows( $s );
		$before = get_option( FixtureStockSource::OPTION );
		$format = get_option( 'woocommerce_stock_format' );
		$term   = wp_insert_term( 't139 shelf ' . wp_generate_password( 5, false ), 'product_cat' );
		$cat    = is_array( $term ) ? (int) $term['term_id'] : 0;
		$s->on_finish(
			static function () use ( $before, $cat ): void {
				false === $before ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $before );
				$copy = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', false, 'ar' );
				if ( $copy > 0 && $copy !== $cat ) {
					wp_delete_term( $copy, 'product_cat' );
				}
				wp_delete_term( $cat, 'product_cat' );
				unset( $GLOBALS['current_screen'] );
			}
		);
		update_option( FixtureStockSource::OPTION, 'yes' );

		$make = static function ( string $name, int $stock ) use ( $s, $cat ): \WC_Product_Simple {
			$p = $s->simple_product( $name, '300', null );
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $stock );
			$p->set_low_stock_amount( 3 );
			$p->set_category_ids( array( $cat ) );
			$p->save();
			return $p;
		};
		$few  = $make( 't139 few', 2 );
		$many = $make( 't139 many', 7 );
		$one  = $s->simple_product( 't139 single', '300', null );
		$one->set_manage_stock( true );
		$one->set_stock_quantity( 7 );
		$one->set_sold_individually( true );
		$one->save();
		$many->set_upsell_ids( array( $few->get_id() ) );
		$many->save();
		[ $shirt, $sizes ] = $w->variable( 't139-shirt-' . wp_rand( 10000, 99999 ), array( 'S' => null, 'M' => null ) );
		$few_ar = $w->translate( 'duplicate', $few->get_id() );
		$shirt  = (int) $shirt;
		wp_set_object_terms( $shirt, array( $cat ), 'product_cat' );
		$w->translate( 'duplicate', $shirt );
		$small  = wc_get_product( (int) $sizes[0] );

		// ---- The card and the product page, as a visitor gets them ----------------------------------------------------
		$get = static function ( string $url ): string {
			$r    = wp_remote_get( $url, array( 'timeout' => 60 ) );
			$body = (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $r ), $body );
			return $body;
		};
		$shelf = $get( (string) get_term_link( $cat ) );
		$check( storefront_shows( $shelf, 't139 few' ) && storefront_shows( $shelf, 'Only a few left' ), '[HTTP] PLP-03 the card of a low product says "Only a few left"' );
		$check( 0 === preg_match( T139_FIGURE, $shelf, $hit ), '[HTTP] PLP-03 no card prints a stock figure (' . ( $hit[0] ?? '' ) . ')' );
		$pages = array(
			'few'    => (string) get_permalink( $few->get_id() ),
			'many'   => (string) get_permalink( $many->get_id() ),
			'shirt'  => (string) get_permalink( $shirt ),
			'few ar' => (string) apply_filters( 'wpml_permalink', get_permalink( $few_ar ), 'ar' ),
		);
		foreach ( $pages as $which => $url ) {
			$html = $get( $url );
			$says = array( 'few' => 'Only a few left', 'few ar' => 'باقي كمية قليلة' )[ $which ] ?? '';
			$check( '' === $says || storefront_shows( $html, $says ), "[HTTP] PDP-06 the page of '{$which}' says the status" );
			$check( strlen( $html ) > 5000 && 0 === preg_match( T139_FIGURE, $html, $hit ), "[HTTP] PDP-06 the page of '{$which}' prints no stock figure (" . ( $hit[0] ?? '' ) . ')' );
		}
		// Seven left: no stepper's most, on the card, the product page or in Quick Look, is the seven.
		$quick_many = sign_in_json( 'GET', rest_url( 'mizzey/v1/quick-look/' . $many->get_id() ) );
		foreach ( array( 'the card' => $shelf, 'the product page' => $get( $pages['many'] ), 'Quick Look' => (string) ( $quick_many['data']['html'] ?? '' ) ) as $where => $html ) {
			$maxes = t139_maxes( $html );
			$check( ( 'the card' === $where || array() !== $maxes ) && ! in_array( 7, $maxes, true ) && array() === array_diff( $maxes, array( 0, 1, 99 ) ), "[HTTP] PDP-06 {$where}: a stepper's most is never the stock, seven left (" . implode( ',', array_unique( $maxes ) ) . ')' );
		}
		$quick = sign_in_json( 'GET', rest_url( 'mizzey/v1/quick-look/' . $few->get_id() ) );
		$check( str_contains( (string) ( $quick['data']['html'] ?? '' ), 'Only a few left' ) && 0 === preg_match( T139_FIGURE, (string) $quick['data']['html'] ), '[HTTP] PDP-06 Quick Look says the status, with no figure' );

		// ---- A stepper's limit, said without its number: the product page, Quick Look, the card's sheet, the mini cart ----
		$limit  = array( 'en' => 'You have reached the limit for this item', 'ar' => 'وصلت إلى الحد المتاح لهذا المنتج' );
		$cat_ar = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', true, 'ar' );
		do_action( 'wpml_switch_language', 'ar' );
		$shelf_ar = $get( (string) apply_filters( 'wpml_permalink', get_term_link( $cat_ar, 'product_cat' ), 'ar' ) );
		do_action( 'wpml_switch_language', null );
		foreach ( array(
			array( 'en', 'page', 'the product page', $get( $pages['few'] ) ),
			array( 'ar', 'page', 'the product page', $get( $pages['few ar'] ) ),
			array( 'en', 'page', 'Quick Look', (string) ( $quick['data']['html'] ?? '' ) ),
			array( 'en', 'sheet', 'the options sheet', $shelf ),
			array( 'ar', 'sheet', 'the options sheet', $shelf_ar ),
			array( 'en', 'cart', 'the mini cart', $shelf ),
			array( 'ar', 'cart', 'the mini cart', $shelf_ar ),
		) as [ $lang, $on, $where, $html ] ) {
			[ $said, $lines, $steppers ] = t139_limits( $html );
			$check( array( $limit[ $lang ] ) === ( $said[ $on ] ?? array() ), "[HTTP] PDP-06 PLP-03 CART-10 {$where} ({$lang}) says that the limit is reached, in words alone (" . wp_json_encode( $said[ $on ] ?? null, JSON_UNESCAPED_UNICODE ) . ')' );
			$check( $steppers > 0 && $lines === $steppers, "[HTTP] {$where} ({$lang}) holds one empty line for each of its steppers ({$lines} of {$steppers})" );
			$check( 0 === preg_match( '~Maximum (?:%s|\d)|الحد الأقصى (?:%s|\d)|data-limit="\d~u', $html, $hit ), "[HTTP] {$where} ({$lang}) carries no number for it (" . ( $hit[0] ?? '' ) . ')' );
		}

		// ---- The Store API's products -------------------------------------------------------------------------------
		foreach ( array( 'wc/store/v1/products', 'wc/store/products', 'wc/store/v1/PRODUCTS', 'wc/STORE/products' ) as $route ) {
			foreach ( array( array( $few, 9999 ), array( $many, 9999 ), array( $one, 1 ), array( $small, 9999 ) ) as [ $p, $most ] ) {
				$item = sign_in_json( 'GET', rest_url( $route . '/' . $p->get_id() ) );
				$check(
					200 === $item['status'] && $most === $item['data']['add_to_cart']['maximum'] && null === $item['data']['low_stock_remaining'] && 0 === preg_match( '~\d~', wp_strip_all_tags( ( $item['data']['stock_availability']['text'] ?? '' ) ) ),
					"[HTTP] PLP-03 {$route}/" . $p->get_name() . ' gives no figure (' . wp_json_encode( array( $item['status'], $item['data']['add_to_cart']['maximum'] ?? null, $item['data']['low_stock_remaining'] ?? null, $item['data']['stock_availability'] ?? null ) ) . ')'
				);
			}
			$list = sign_in_json( 'GET', add_query_arg( array( 'include' => implode( ',', array( $few->get_id(), $many->get_id() ) ) ), rest_url( $route ) ) );
			$most = array_map( static fn ( $i ) => $i['add_to_cart']['maximum'], (array) $list['data'] );
			$check( array( 9999, 9999 ) === $most, "[HTTP] PLP-03 {$route} lists both with no figure (" . wp_json_encode( $most ) . ')' );
		}
		if ( $few_ar > 0 ) {
			$item = sign_in_json( 'GET', rest_url( 'wc/store/v1/products/' . $few_ar ) );
			$check( 9999 === ( $item['data']['add_to_cart']['maximum'] ?? null ), '[HTTP] PLP-03 the Arabic record gives no figure (' . wp_json_encode( $item['data']['add_to_cart']['maximum'] ?? null ) . ')' );
		}
		$GLOBALS['wp_rest_server'] = null; // The routes are made again, with the batch methods of this file.
		$batch = new \WP_REST_Request( 'POST', '/wc/store/v1/batch' );
		$batch->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
		$batch->set_body_params( array( 'requests' => array( array( 'method' => 'GET', 'path' => '/wc/store/v1/products/' . $many->get_id() ) ) ) );
		$answer = json_decode( (string) wp_json_encode( rest_do_request( $batch )->get_data() ), true );
		$check( 9999 === ( $answer['responses'][0]['body']['add_to_cart']['maximum'] ?? null ), 'PLP-03 a product asked inside a batch gives no figure (' . substr( (string) wp_json_encode( $answer['responses'][0]['body']['add_to_cart'] ?? $answer ), 0, 200 ) . ')' );

		// ---- A variation's data -------------------------------------------------------------------------------------
		$r    = wp_remote_post( \WC_AJAX::get_endpoint( 'get_variation' ), array( 'timeout' => 60, 'body' => array( 'product_id' => $shirt ) + $small->get_variation_attributes() ) ); // storefront-guard: exempt, an AJAX answer.
		$r    = is_wp_error( $r ) ? wp_remote_post( home_url( \WC_AJAX::get_endpoint( 'get_variation' ) ), array( 'timeout' => 60, 'body' => array( 'product_id' => $shirt ) + $small->get_variation_attributes() ) ) : $r; // storefront-guard: exempt, an AJAX answer.
		$data = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$check( is_array( $data ) && '' === $data['max_qty'] && 0 === preg_match( '~\d+ (?:in stock|left)~', (string) $data['availability_html'] ), '[HTTP] PDP-06 get_variation gives no figure (' . wp_json_encode( array( $data['max_qty'] ?? null, $data['availability_html'] ?? null ) ) . ')' );

		// ---- The cart: what is refused, and in which words ------------------------------------------------------------
		$open = t139_store();
		$add  = static fn ( int $quantity, array $cookies ): array => sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), array( 'id' => $many->get_id(), 'quantity' => $quantity ), $open['auth'], $cookies );
		$over = $add( 8, $open['cookies'] );
		$check( 400 === $over['status'] && 'We do not have that many of t139 many. Please choose a lower quantity.' === t139_said( $over ), '[HTTP] CART-10 adding 8 of 7 is refused, with no figure (' . $over['status'] . ', ' . t139_said( $over ) . ')' );
		$in = $add( 3, $open['cookies'] );
		$check( in_array( $in['status'], array( 200, 201 ), true ) && 3 === ( $in['data']['items'][0]['quantity'] ?? 0 ) && 7 === ( $in['data']['items'][0]['quantity_limits']['maximum'] ?? 0 ) && null === $in['data']['items'][0]['low_stock_remaining'], '[HTTP] CART-10 adding 3 of 7 works, and the cart keeps the limit its stepper needs (' . $in['status'] . ')' );
		$again = $add( 5, $in['cookies'] );
		$check( 400 === $again['status'] && 'We do not have that many of t139 many. Please choose a lower quantity.' === t139_said( $again ), '[HTTP] CART-10 5 more with 3 in the cart is refused, with no figure (' . t139_said( $again ) . ')' );
		$suggested = $in['data']['cross_sells'][0] ?? array();
		$check( $few->get_id() === ( $suggested['id'] ?? 0 ) && 9999 === ( $suggested['add_to_cart']['maximum'] ?? 0 ), '[HTTP] PLP-03 the product the cart suggests gives no figure (' . wp_json_encode( array( $suggested['id'] ?? null, $suggested['add_to_cart']['maximum'] ?? null ) ) . ')' );
		$update = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/update-item' ), array( 'key' => $in['data']['items'][0]['key'] ?? '', 'quantity' => 8 ), $open['auth'], $in['cookies'] );
		$check( 400 === $update['status'] && 'You have reached the limit for t139 many. Please choose a lower quantity.' === t139_said( $update ), '[HTTP] CART-10 a line raised to 8 is refused, with no figure (' . $update['status'] . ', ' . t139_said( $update ) . ')' );

		$batched = sign_in_json( 'POST', rest_url( 'wc/store/v1/batch' ), array( 'requests' => array( array( 'method' => 'POST', 'path' => '/wc/store/v1/cart/add-item', 'headers' => $open['auth'], 'body' => array( 'id' => $few->get_id(), 'quantity' => 4 ) ) ) ), $open['auth'], $in['cookies'] );
		$said    = t139_said( array( 'data' => $batched['data']['responses'][0]['body'] ?? array() ) );
		$check( 'We do not have that many of t139 few. Please choose a lower quantity.' === $said, '[HTTP] CART-10 adding 4 of 2 inside a batch is refused, with no figure (' . $said . ')' );

		// The classic address, and what the cart page then says.
		$link = add_query_arg( array( 'add-to-cart' => $many->get_id(), 'quantity' => 8 ), (string) get_permalink( $many->get_id() ) );
		$r    = wp_remote_get( $link, array( 'timeout' => 60, 'cookies' => sign_in_jar( $open['cookies'] ) ) );
		$html = (string) wp_remote_retrieve_body( $r );
		storefront_refuse_shell( $link, (int) wp_remote_retrieve_response_code( $r ), $html );
		$check( storefront_shows( $html, 'We do not have that many of t139 many. Please choose a lower quantity.' ) && 0 === preg_match( T139_FIGURE, $html, $hit ), '[HTTP] CART-10 the add-to-cart address asking for 8 of 7 is refused, with no figure (' . ( $hit[0] ?? '' ) . ')' );
		WC()->cart->empty_cart( false );
		$many->set_stock_quantity( 7 );
		$many->save();
		WC()->cart->add_to_cart( $many->get_id(), 3 );
		$many->set_stock_quantity( 1 );
		$many->save();
		foreach ( WC()->cart->cart_contents as $key => $line ) {
			WC()->cart->cart_contents[ $key ]['data'] = wc_get_product( $many->get_id() );
		}
		wc_clear_notices();
		do_action( 'woocommerce_check_cart_items' );
		$words = wp_strip_all_tags( html_entity_decode( implode( ' ', array_column( wc_get_notices( 'error' ), 'notice' ) ), ENT_QUOTES ) );
		wc_clear_notices();
		WC()->cart->empty_cart( false );
		$check( str_contains( $words, 'We do not have that many of t139 many.' ) && 0 === preg_match( '~\d~', str_replace( 't139', '', $words ) ), 'CART-10 the cart view holding more than there is says so, with no figure (' . $words . ')' );
		$many->set_stock_quantity( 7 );
		$many->save();

		// ---- WooCommerce's own words, in both languages ---------------------------------------------------------------
		$messages = static fn (): array => array(
			sprintf( esc_html__( 'You cannot add that amount of &quot;%1$s&quot; to the cart because there is not enough stock (%2$s remaining).', 'woocommerce' ), 'Lamp', '77' ), // phpcs:ignore WordPress.WP
			sprintf( esc_html__( 'You cannot add that amount to the cart &mdash; we have %1$s in stock and you already have %2$s in your cart.', 'woocommerce' ), '77', '5' ), // phpcs:ignore WordPress.WP
			sprintf( __( 'Sorry, we do not have enough "%1$s" in stock to fulfill your order (%2$s available). We apologize for any inconvenience caused.', 'woocommerce' ), 'Lamp', '77' ), // phpcs:ignore WordPress.WP
			sprintf( __( 'The maximum quantity of &quot;%1$s&quot; allowed in the cart is %2$s', 'woocommerce' ), 'Lamp', '77' ), // phpcs:ignore WordPress.WP
			sprintf( __( '%d left in stock', 'woocommerce' ), 77 ), // phpcs:ignore WordPress.WP
		);
		$en = $messages();
		switch_to_locale( 'ar' );
		$ar = $messages();
		restore_previous_locale();
		$check( array() === preg_grep( '~77~', array_merge( $en, $ar ) ) && 4 === count( preg_grep( '~choose a lower quantity~', $en ) ) && 5 === count( preg_grep( '~\p{Arabic}~u', $ar ) ), 'CART-10 FIX-04 none of WooCommerce\'s messages prints the figure, in English or Arabic (' . implode( ' | ', array_merge( $en, $ar ) ) . ')' );

		// ---- Staff keep the figures -----------------------------------------------------------------------------------
		$check( 'no_amount' === $format, 'PLP-03 the shop front shows no stock amount, whatever is stored (' . wp_json_encode( $format ) . ')' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		set_current_screen( 'edit-product' );
		global $wpdb;
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_stock_format' ) );
		$check( is_admin() && (string) $stored === (string) get_option( 'woocommerce_stock_format', '' ) && 1 === count( preg_grep( '~77 remaining~', $messages() ) ), 'PLP-03 a wp-admin screen reads the stored setting and WooCommerce\'s own words (' . wp_json_encode( $stored ) . ')' );
		// Each setting WooCommerce offers, saved as staff save it: kept for them, and no figure for a visitor.
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		foreach ( array( 'low_amount', '', 'no_amount', 'low_amount', 'no_amount' ) as $turn => $value ) {
			set_current_screen( 'edit-product' );
			$mode = 'a wp-admin screen';
			if ( $turn >= 3 ) {
				unset( $GLOBALS['current_screen'] );
				wp_set_current_user( (int) ( $admins[0] ?? 0 ) );
				$mode = 'the settings route';
				$save = new \WP_REST_Request( 'PUT', '/wc/v3/settings/products/woocommerce_stock_format' );
				$save->set_body_params( array( 'value' => $value ) );
				$read = rest_do_request( $save )->get_data()['value'] ?? null;
				wp_set_current_user( 0 );
			} else {
				update_option( 'woocommerce_stock_format', $value );
				$read = get_option( 'woocommerce_stock_format' );
			}
			unset( $GLOBALS['current_screen'] );
			$row  = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_stock_format' ) );
			$item = sign_in_json( 'GET', rest_url( 'wc/store/v1/products/' . $few->get_id() ) )['data'];
			$none = null === ( $item['low_stock_remaining'] ?? null ) && 0 === preg_match( '~\d~', (string) ( $item['stock_availability']['text'] ?? 'missing 1' ) );
			$check( $value === (string) $row && $value === $read && 'no_amount' === get_option( 'woocommerce_stock_format' ) && $none, "[HTTP] PLP-03 '{$value}' saved by {$mode} is kept and read there, and the shop front shows no figure (" . wp_json_encode( array( $row, $read, $item['stock_availability'] ?? null ) ) . ')' );
		}
		set_current_screen( 'edit-product' );
		update_option( 'woocommerce_stock_format', (string) $stored ); // Never saved and empty are the same to WooCommerce.
		unset( $GLOBALS['current_screen'] );

		return $ok;
	}
);
