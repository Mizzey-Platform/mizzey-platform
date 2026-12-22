<?php
/**
 * t135, spec 066: the small motions and the phone's feel (the owner, 30 November 2026), in a real browser.
 *
 * The runtime is prepared here and the browser part is mizzey-site/tests/browser/phone-feel.cjs: a simple product with
 * twelve in stock and five reviews (4.6), a variable product with three of one option, both in a category and in both
 * languages, and a customer whose order of the simple product was delivered, who may review it.
 *
 * The browser checks, in Chromium and WebKit, in English and Arabic, at 390 with touch and at 1440: the quantity's
 * digits, hold and limit on the product page, in the options sheet, in the cart sheet and on the cart page; the
 * reviews' score; the stars given; what is felt and when, with the browser's motor and with the iPhone's switches
 * (both stood in for); every sheet and drawer under a finger; the browser's Back; the page behind; presses; fields;
 * the screen's insets.
 *
 * Everything made here is prefixed "ph-" and removed; the options it sets are restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** The record is English, and its Arabic record. */
function t135_both( Scenario $s, \WC_Product $product, string $arabic ): int {
	global $sitepress;
	$id = $product->get_id();
	do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => 'post_product', 'trid' => apply_filters( 'wpml_element_trid', null, $id, 'post_product' ), 'language_code' => 'en' ) );
	$sitepress->make_duplicate( $id, 'ar' );
	$copy = (int) apply_filters( 'wpml_object_id', $id, 'product', false, 'ar' );
	if ( $copy > 0 ) {
		$s->track_post( $copy );
		wp_update_post( array( 'ID' => $copy, 'post_title' => $arabic ) );
		foreach ( wc_get_product( $copy )->get_children() as $child ) {
			$s->track_post( (int) $child );
		}
	}
	return $copy;
}

/** @return array<string,mixed> */
function t135_browser( array $plan ): array {
	$file = wp_tempnam( 't135-plan' );
	file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = array();
	$code = 0;
	exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/phone-feel.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	wp_delete_file( $file );
	$json = json_decode( (string) end( $out ), true );
	return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
}

run(
	new Scenario( 't135-phone-feel', 'spec 066, the small motions and the phone\'s feel: the quantity, the reviews\' score, the stars given, haptics, the sheets under a finger and the browser\'s Back, in both languages and both engines' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'ph-' . strtolower( wp_generate_password( 5, false, false ) );
		do_action( 'wpml_switch_language', 'en' );

		// The cart asks the stock source (specs/062): the development stand-in answers for this run.
		$fixture_was = get_option( FixtureStockSource::OPTION );
		$s->on_finish(
			static function () use ( $fixture_was ): void {
				false === $fixture_was ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $fixture_was );
			}
		);
		update_option( FixtureStockSource::OPTION, 'yes' );

		$term = wp_insert_term( "{$tag} category", 'product_cat' );
		$cat  = is_array( $term ) ? (int) $term['term_id'] : 0;
		$s->on_finish(
			static function () use ( $cat ): void {
				$copy = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', false, 'ar' );
				if ( $copy > 0 && $copy !== $cat ) {
					wp_delete_term( $copy, 'product_cat' );
				}
				wp_delete_term( $cat, 'product_cat' );
			}
		);

		$simple = $s->simple_product( "{$tag} Serum", '300', null );
		$simple->set_manage_stock( true );
		$simple->set_stock_quantity( 12 );
		$simple->set_category_ids( array( $cat ) );
		$simple->set_description( '<p>' . str_repeat( 'A serum described at some length, so the reviews stand below the first screen. ', 30 ) . '</p>' );
		$simple->save();
		foreach ( array( 5, 5, 5, 4, 4 ) as $i => $rating ) {
			$id = (int) wp_insert_comment( array( 'comment_post_ID' => $simple->get_id(), 'comment_author' => "{$tag} {$i}", 'comment_content' => 'Good.', 'comment_type' => 'review', 'comment_approved' => 1 ) );
			update_comment_meta( $id, 'rating', $rating );
			$s->on_finish( static fn () => wp_delete_comment( $id, true ) );
		}
		\WC_Comments::clear_transients( $simple->get_id() );

		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Flavour' );
		$attr->set_options( array( 'Vanilla', 'Chocolate' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$var = new \WC_Product_Variable();
		$var->set_name( "{$tag} Protein" );
		$var->set_status( 'publish' );
		$var->set_category_ids( array( $cat ) );
		$var->set_attributes( array( $attr ) );
		$var->save();
		$s->track_post( $var->get_id() );
		foreach ( array( 'Vanilla' => 3, 'Chocolate' => 9 ) as $flavour => $left ) {
			$v = new \WC_Product_Variation();
			$v->set_parent_id( $var->get_id() );
			$v->set_attributes( array( 'flavour' => $flavour ) );
			$v->set_regular_price( '600' );
			$v->set_manage_stock( true );
			$v->set_stock_quantity( $left );
			// The variations' order, as the product editor saves it: with none they tie, and WooCommerce Multilingual may make the
			// Arabic ones in the other order, so the Arabic sheet opened on Chocolate (9), not on Vanilla (3).
			$v->set_menu_order( 'Vanilla' === $flavour ? 1 : 2 );
			$v->save();
			$s->track_post( $v->get_id() );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $v->get_id(), 'element_type' => 'post_product_variation', 'trid' => apply_filters( 'wpml_element_trid', null, $v->get_id(), 'post_product_variation' ), 'language_code' => 'en' ) );
		}
		\WC_Product_Variable::sync( $var->get_id() );

		$simple_ar = t135_both( $s, $simple, "{$tag} سيروم" );
		$var_ar    = t135_both( $s, wc_get_product( $var->get_id() ), "{$tag} بروتين" );
		$check( $simple_ar > 0 && $var_ar > 0, 'setup: both products have their Arabic record' );
		$cat_ar = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', false, 'ar' );

		// A customer whose order of it was delivered may review it (D-17).
		$buyer = (int) wp_insert_user( array( 'user_login' => "{$tag}-buyer", 'user_email' => "{$tag}-buyer@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer', 'first_name' => 'Salma' ) );
		$s->track_user( $buyer );
		$order = wc_create_order( array( 'customer_id' => $buyer ) );
		$order->add_product( wc_get_product( $simple->get_id() ), 1 );
		$order->set_billing_email( "{$tag}-buyer@example.invalid" );
		$order->calculate_totals();
		$order->save();
		$s->track_order( $order->get_id() );
		foreach ( array( 'processing', 'preparing', 'shipped', 'completed' ) as $step ) {
			$order = wc_get_order( $order->get_id() );
			$order->update_status( $step );
		}
		wc_update_product_stock( $simple->get_id(), 12 );
		$check( null === \MizzeySite\Reviews\ReviewEligibility::refusal( $buyer, $simple->get_id() ), 'setup: the customer may review the product' );
		$expire = time() + 2 * HOUR_IN_SECONDS;

		$in_ar = static fn ( string $url ): string => (string) apply_filters( 'wpml_permalink', $url, 'ar' );
		$plan  = array(
			'tag'   => $tag,
			'rest'  => rest_url( 'wc/store/v1/' ),
			'id'    => $simple->get_id(),
			'var'   => $var->get_id(),
			'stock' => 12,
			'buyer' => array(
				array( 'name' => AUTH_COOKIE, 'value' => wp_generate_auth_cookie( $buyer, $expire, 'auth' ) ),
				array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $buyer, $expire, 'logged_in' ) ),
			),
			'en'    => array( 'home' => home_url( '/' ), 'product' => get_permalink( $simple->get_id() ), 'options' => get_permalink( $var->get_id() ), 'category' => (string) get_term_link( $cat, 'product_cat' ), 'cart' => wc_get_cart_url(), 'limit' => 'You have reached the limit for this item', 'cartLimit' => 'You have reached the limit for this item', 'words' => array( 'Poor', 'Fair', 'Good', 'Very good', 'Excellent' ) ),
			'ar'    => array( 'home' => $in_ar( home_url( '/' ) ), 'product' => $in_ar( get_permalink( $simple_ar ) ), 'options' => $in_ar( get_permalink( $var_ar ) ), 'category' => $in_ar( (string) get_term_link( $cat_ar > 0 ? $cat_ar : $cat, 'product_cat' ) ), 'cart' => $in_ar( wc_get_cart_url() ), 'limit' => 'وصلت إلى الحد المتاح لهذا المنتج', 'cartLimit' => 'وصلت إلى الحد المتاح من هذا المنتج', 'words' => array( 'ضعيف', 'مقبول', 'جيد', 'جيد جدًا', 'ممتاز' ) ),
		);
		$answer = wp_remote_get( $plan['en']['product'], array( 'timeout' => 60 ) );
		$page   = (string) wp_remote_retrieve_body( $answer );
		storefront_refuse_shell( $plan['en']['product'], (int) wp_remote_retrieve_response_code( $answer ), $page );
		// What stands without any script: the server's own score, whole (its element: on a runtime where the styles are printed
		// in the page, the class's name is in them first).
		$check( str_contains( $page, 'class="mizzey-reviews__number">4.6<' ) && 5 === substr_count( (string) strstr( (string) strstr( $page, 'class="mizzey-reviews__summary"' ), 'mizzey-reviews__count', true ), 'mizzey-stars__star is-' ), 'PDP-17 the page as the server sends it holds the whole score: 4.6 and five stars' );
		$check( str_contains( $page, 'viewport-fit=cover' ) && 1 === substr_count( $page, 'name="viewport"' ), 'C1-System: one viewport tag, with viewport-fit=cover' );

		// The limit in both languages, on the product page and in the options sheet, whether the Arabic record carries its
		// stock or not: a translation made in the store does not (StockWriteGuard refuses the copy), and is the original's.
		$limits = static function ( string $url, string $holder ): array {
			$answer = wp_remote_get( $url, array( 'timeout' => 90 ) );
			$html   = (string) wp_remote_retrieve_body( $answer );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $answer ), $html );
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag() ) {
				$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
				$found   = 'card' === $holder ? ( $context['picker']['variations'] ?? array() ) : ( $context['variations'] ?? array() );
				if ( $found ) {
					$out = array();
					foreach ( $found as $v ) {
						$out[ (string) ( $v['attrs']['attribute_flavour'] ?? '' ) ] = $v['max'];
					}
					return $out;
				}
			}
			return array();
		};
		$simple_max = static function ( string $url ): int {
			$answer = wp_remote_get( $url, array( 'timeout' => 90 ) );
			$html   = (string) wp_remote_retrieve_body( $answer );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $answer ), $html );
			$tags = new \WP_HTML_Tag_Processor( $html );
			while ( $tags->next_tag( array( 'class_name' => 'mizzey-buy' ) ) ) {
				return (int) ( json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true )['max'] ?? -1 );
			}
			return -1;
		};
		$want  = array( 'Vanilla' => 3, 'Chocolate' => 9 );
		$state = static function () use ( $var_ar ): string {
			$out = array();
			foreach ( wc_get_product( $var_ar )->get_children() as $child ) {
				wp_cache_delete( $child, 'post_meta' );
				$out[] = get_post_meta( $child, '_manage_stock', true ) . ':' . (float) get_post_meta( $child, '_stock', true );
			}
			return implode( ' ', $out );
		};
		$both = static function ( string $when ) use ( $check, $limits, $simple_max, $plan, $want, $state ): void {
			foreach ( array( 'en', 'ar' ) as $lang ) {
				foreach ( array( 'options' => 'page', 'category' => 'card' ) as $url => $holder ) {
					$got = $limits( $plan[ $lang ][ $url ], $holder );
					$check( $want == $got, "1 [{$lang}] {$when}: each variation has its own stock as its limit, " . ( 'card' === $holder ? 'in the options sheet' : 'on the product page' ) . ' (' . wp_json_encode( $got ) . ", the Arabic record {$state()})" ); // phpcs:ignore Universal.Operators.StrictComparisons
				}
				$check( 12 === $simple_max( $plan[ $lang ]['product'] ), "1 [{$lang}] {$when}: a product without options too" );
			}
		};
		$both( 'the Arabic record as WooCommerce Multilingual makes it' );
		foreach ( array_merge( array( $simple_ar ), wc_get_product( $var_ar )->get_children() ) as $record ) {
			update_post_meta( $record, '_manage_stock', 'no' );
			update_post_meta( $record, '_stock', '' );
			wc_delete_product_transients( $record );
		}
		$check( 'no:0 no:0' === $state(), 'setup: the Arabic record is left without its stock (' . $state() . ')' );
		$both( 'the Arabic record without its stock' );
		// The browser's Arabic sheet is this record's.
		$result = t135_browser( $plan );
		$check( empty( $result['error'] ), 'the browser ran' . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 1500 ) ) );
		foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
			$check( true === $row['ok'], (string) $row['what'] );
		}
		$check( count( (array) ( $result['checks'] ?? array() ) ) >= 150, 'the browser made every check (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );
		return $ok;
	}
);
