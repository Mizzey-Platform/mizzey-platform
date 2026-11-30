<?php
/**
 * t124: the owner's comments of 28 November 2026 on the product page (spec 066, slices 9 and 10; specs/018, specs/055).
 *
 * CART-14  one item is one line, whatever path and language added it: the Store API (the card and the page's Add to
 *          Cart), the form without a script and Buy Now (WooCommerce's own add), the Arabic record, the merge at sign-in;
 *          two lines already in a cart become one, its price untouched.
 * PDP-09   Buy Now with the item already in the cart goes to checkout and adds nothing; a higher quantity raises the
 *          line to it, a lower one never lowers it; another variation is another line; stock still limits; twice is once.
 * PDP-05   one variation is chosen when the page opens: the store's default, else the first in stock in the store's
 *          order; the attributes of the address are kept; sold out in all: nothing chosen; the same for every guest.
 * PDP-01   the variation's photos lead or fill the gallery; the zoom shows the whole photo and a finger changes it.
 * Slice 10 the jump bar stands right under the header, tucked or whole; a review's opening line is its title.
 * The rulings of 29 November: PDP-14, PDP-15 the delivery box of the concept, its free-delivery amount the store's own
 * rule's; PDP-05 a second press keeps the chosen option, "Clear" clears it; PDP-22 the product out of stock as drawn.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartMerge;
use MizzeySite\I18n\ProductTranslationJob;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Storefront\ProductBuy;
use MizzeySite\Storefront\ProductDetails;
use MizzeySite\Storefront\ProductPage;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

function t124_english( int $id, string $type ): void {
	$details = apply_filters( 'wpml_element_language_details', null, array( 'element_id' => $id, 'element_type' => 'post_' . $type ) );
	if ( ! $details || 'en' !== ( $details->language_code ?? null ) ) {
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => 'post_' . $type, 'trid' => false, 'language_code' => 'en' ) );
	}
}

/** A drawn photo with its frame at its very edge, so a cut photo is seen as one. */
function t124_image( Scenario $s, string $name, int $width, int $height, int $tint ): int {
	$image = imagecreatetruecolor( $width, $height );
	imagefill( $image, 0, 0, imagecolorallocate( $image, $tint, 140, 200 ) );
	imagesetthickness( $image, 16 );
	imagerectangle( $image, 8, 8, $width - 9, $height - 9, imagecolorallocate( $image, 38, 59, 115 ) );
	ob_start();
	imagepng( $image );
	$file = wp_upload_bits( $name . '.png', null, (string) ob_get_clean() );
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = (int) wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $file['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
	$s->on_finish( static fn () => wp_delete_attachment( $id, true ) );
	return $id;
}

/** @param array<string,list<string>> $options @param list<array<string,mixed>> $made @return array{0:\WC_Product_Variable,1:list<int>} */
function t124_variable( Scenario $s, string $name, array $options, array $made, array $defaults = array(), array $photos = array() ): array {
	do_action( 'wpml_switch_language', 'en' );
	$attributes = array();
	foreach ( $options as $label => $values ) {
		$a = new \WC_Product_Attribute();
		$a->set_name( $label );
		$a->set_options( $values );
		$a->set_visible( true );
		$a->set_variation( true );
		$attributes[] = $a;
	}
	$product = new \WC_Product_Variable();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_attributes( $attributes );
	$product->set_default_attributes( $defaults );
	$product->set_description( str_repeat( '<p>A long description, so the page scrolls past the buying area.</p>', 40 ) );
	if ( $photos ) {
		$product->set_image_id( array_shift( $photos ) );
		$product->set_gallery_image_ids( $photos );
	}
	$product->save();
	$s->track_post( $product->get_id() );
	t124_english( $product->get_id(), 'product' );
	$ids = array();
	foreach ( $made as $order => $row ) {
		$v = new \WC_Product_Variation();
		$v->set_parent_id( $product->get_id() );
		$v->set_attributes( $row['attrs'] );
		$v->set_regular_price( (string) $row['price'] );
		$v->set_menu_order( $row['order'] ?? $order );
		$v->set_manage_stock( true );
		$v->set_stock_quantity( $row['stock'] );
		if ( isset( $row['photo'] ) ) {
			$v->set_image_id( $row['photo'] );
		}
		$v->set_gallery_image_ids( $row['gallery'] ?? array() );
		$v->save();
		t124_english( $v->get_id(), 'product_variation' );
		$s->track_post( $v->get_id() );
		$ids[] = $v->get_id();
	}
	\WC_Product_Variable::sync( $product->get_id() );
	return array( wc_get_product( $product->get_id() ), $ids );
}

/** The Arabic record of a product, with its variations, made as staff make it. */
function t124_arabic( Scenario $s, int $id ): int {
	$ar = (int) ProductTranslationJob::save( $id, 'ar', array( 'title' => 'منتج ' . $id, 'slug' => '', 'product_content' => '', 'product_excerpt' => '' ) );
	do_action( 'wpml_switch_language', 'en' );
	wp_cache_flush();
	foreach ( array_merge( array( $ar ), ( wc_get_product( $ar ) ?: new \WC_Product_Simple() )->get_children() ) as $post ) {
		$s->track_post( (int) $post );
	}
	return $ar;
}

run(
	new Scenario( 't124-product-comments', 'CART-14, PDP-01, PDP-05, PDP-09 and the jump bar: the comments of 28 November' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'c28p-' . strtolower( wp_generate_password( 5, false, false ) );
		wp_set_current_user( 0 );
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'yes' ) );

		// ---- The fixtures -------------------------------------------------------------------------------------------
		$square = t124_image( $s, "{$tag}-square", 1200, 1200, 60 );
		$wide   = t124_image( $s, "{$tag}-wide", 2270, 1000, 110 );
		$tall   = t124_image( $s, "{$tag}-tall", 290, 1000, 160 );
		$own    = t124_image( $s, "{$tag}-own", 800, 800, 210 );
		$own2   = t124_image( $s, "{$tag}-own2", 700, 1000, 240 );
		// Size before Flavour, as the product of the owner's screenshot: the Store API sorts them the other way.
		$options = array( 'Size' => array( '10 oz', '20 oz' ), 'Flavour' => array( 'Vanilla', 'Chocolate' ) );
		list( $var, list( $v10v, $v10c, $v20v, $v20c ) ) = t124_variable(
			$s,
			"{$tag} Vital",
			$options,
			array(
				array( 'attrs' => array( 'size' => '10 oz', 'flavour' => 'Vanilla' ), 'price' => 3700, 'stock' => 0 ),
				array( 'attrs' => array( 'size' => '10 oz', 'flavour' => 'Chocolate' ), 'price' => 3800, 'stock' => 5 ),
				array( 'attrs' => array( 'size' => '20 oz', 'flavour' => 'Vanilla' ), 'price' => 3900, 'stock' => 20, 'photo' => $own, 'gallery' => array( $own2, $tall ) ),
				array( 'attrs' => array( 'size' => '20 oz', 'flavour' => 'Chocolate' ), 'price' => 4000, 'stock' => 20, 'photo' => $own2 ),
			),
			array(),
			array( $square, $wide, $tall )
		);
		$var_ar = t124_arabic( $s, $var->get_id() );
		$in_ar  = static fn ( int $id ): int => (int) apply_filters( 'wpml_object_id', $id, 'product_variation', false, 'ar' );
		list( $any, list( $any_v ) ) = t124_variable( $s, "{$tag} Any", $options, array( array( 'attrs' => array( 'size' => '20 oz', 'flavour' => '' ), 'price' => 500, 'stock' => 20 ) ) );
		$any_ar = t124_arabic( $s, $any->get_id() );
		$simple = $s->simple_product( "{$tag} Simple", '450', null );
		$simple->set_manage_stock( true );
		$simple->set_stock_quantity( 9 );
		$simple->set_image_id( $wide );
		$simple->set_gallery_image_ids( array( $tall, $square ) );
		$simple->set_description( str_repeat( '<p>A long description, so the page scrolls.</p>', 40 ) );
		$simple->save();
		t124_english( $simple->get_id(), 'product' );
		$simple_ar = t124_arabic( $s, $simple->get_id() );
		$check( $var_ar > 0 && $in_ar( $v20v ) > 0 && $simple_ar > 0 && $in_ar( $any_v ) > 0, "setup: the Arabic records ({$var_ar}, {$in_ar( $v20v )}, {$simple_ar})" );

		// ---- The cart over HTTP ---------------------------------------------------------------------------------------
		$guest = static function (): array {
			$cart = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ) );
			return array( 'auth' => array( 'Nonce' => sign_in_header( $cart, 'nonce' ) ), 'jar' => sign_in_jar( $cart['cookies'] ) );
		};
		$api = static function ( array &$g, int $id, int $qty, array $variation = array() ): int {
			$r        = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), array( 'id' => $id, 'quantity' => $qty, 'variation' => $variation ), $g['auth'], $g['jar'] );
			$g['jar'] = sign_in_jar( $r['cookies'] );
			return $r['status'];
		};
		$press = static function ( array &$g, int $id, int $variation, int $qty, array $attrs, bool $now, string $lang = 'en' ): string {
			$base = (string) get_permalink( $id );
			$base = 'ar' === $lang ? (string) apply_filters( 'wpml_permalink', $base, 'ar' ) : $base;
			$args = array( 'add-to-cart' => $id, 'quantity' => $qty ) + ( $variation ? array( 'variation_id' => $variation ) : array() ) + ( $now ? array( 'mizzey_buy_now' => 1 ) : array() );
			$r    = wp_remote_get( add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $args + $attrs ) ), $base ), array( 'redirection' => 0, 'timeout' => 60, 'cookies' => $g['jar'] ) ); // storefront-guard: exempt, the cart is what is read.
			$g['jar'] = sign_in_jar( array_merge( $g['jar'], wp_remote_retrieve_cookies( $r ) ) );
			return (string) wp_remote_retrieve_header( $r, 'location' );
		};
		$lines = static function ( array $g, string $lang = 'en' ): array {
			$r = sign_in_json( 'GET', add_query_arg( 'lang', $lang, rest_url( 'wc/store/v1/cart' ) ), null, array(), $g['jar'] );
			return array_map( static fn ( $i ) => array( (int) $i['id'], (int) $i['quantity'], (int) $i['prices']['price'] ), (array) ( $r['data']['items'] ?? array() ) );
		};
		$en    = array( 'attribute_size' => '20 oz', 'attribute_flavour' => 'Vanilla' );
		$store = array( array( 'attribute' => 'Size', 'value' => '20 oz' ), array( 'attribute' => 'Flavour', 'value' => 'Vanilla' ) );
		$ar_of = wc_get_product_variation_attributes( $in_ar( $v20v ) );
		$price = 3900 * 10 ** wc_get_price_decimals();
		$one   = static fn ( array $got, int $qty ): bool => 1 === count( $got ) && $qty === $got[0][1] && $price === $got[0][2];

		$g = $guest();
		$api( $g, $v20v, 1, $store );
		$press( $g, $var->get_id(), $v20v, 2, $en, false );
		$got = $lines( $g );
		$check( $one( $got, 3 ), 'CART-14 the card or the page adds 1, then the form without a script adds 2 of the same variation: one line of 3 (' . wp_json_encode( $got ) . ')' );
		$api( $g, $in_ar( $v20v ), 1 );
		$got = $lines( $g );
		$check( $one( $got, 4 ), 'CART-14 the Arabic record of the variation, added through the Store API: the same line, 4 (' . wp_json_encode( $got ) . ')' );
		$press( $g, $var_ar, $in_ar( $v20v ), 1, $ar_of, false, 'ar' );
		$got = $lines( $g, 'ar' );
		$check( $one( $got, 5 ), 'CART-14 an Arabic page adds it: the same line, 5, in Arabic too (' . wp_json_encode( $got ) . ')' );
		$got = $lines( $g );
		$check( $one( $got, 5 ), 'CART-14 back in English after the language switch: one line, 5 (' . wp_json_encode( $got ) . ')' );
		$api( $g, $v20c, 1, array( array( 'attribute' => 'Size', 'value' => '20 oz' ), array( 'attribute' => 'Flavour', 'value' => 'Chocolate' ) ) );
		$got = $lines( $g );
		$check( 2 === count( $got ), 'CART-14 another variation is another line (' . wp_json_encode( $got ) . ')' );

		$g = $guest();
		$api( $g, $in_ar( $v20v ), 1 );
		$api( $g, $v20v, 1, $store );
		$got = $lines( $g );
		$check( $one( $got, 2 ), 'CART-14 Arabic first, then English: one line of 2, none lost (' . wp_json_encode( $got ) . ')' );

		// The name the cart gives a line is the name it takes back, whatever the language it was asked in: the mini cart's
		// plus, minus and remove, after a language switch.
		foreach ( array( array( 'en', 'ar' ), array( 'ar', 'en' ) ) as list( $from, $to ) ) {
			$g    = $guest();
			$open = static function ( string $path, ?array $body, string $lang ) use ( &$g ): array {
				$r         = sign_in_json( null === $body ? 'GET' : 'POST', add_query_arg( 'lang', $lang, rest_url( "wc/store/v1/{$path}" ) ), $body, $g['auth'], $g['jar'] );
				$g['jar'] = sign_in_jar( $r['cookies'] );
				return array( (int) $r['status'], array_map( static fn ( $i ) => array( (string) $i['key'], (int) $i['quantity'] ), (array) ( $r['data']['items'] ?? array() ) ) );
			};
			$api( $g, 'ar' === $from ? $in_ar( $v20v ) : $v20v, 1 );
			$key    = $open( 'cart', null, $to )[1][0][0] ?? '';
			$raised = $open( 'cart/update-item', array( 'key' => $key, 'quantity' => 3 ), $to );
			$back   = $open( 'cart/update-item', array( 'key' => $key, 'quantity' => 2 ), $from );
			$gone   = $open( 'cart/remove-item', array( 'key' => $key ), $to );
			$check( '' !== $key && array( 200, array( array( $key, 3 ) ) ) === $raised && array( 200, array( array( $key, 2 ) ) ) === $back && array( 200, array() ) === $gone, "CART-14 added in {$from}, the line's key given in {$to} is taken by the quantity (in {$to} and back in {$from}) and by remove (" . wp_json_encode( array( $key, $raised, $back, $gone ) ) . ')' );
		}

		$g = $guest();
		$api( $g, $any_v, 1, $store );
		$press( $g, $any->get_id(), $any_v, 1, $en, false );
		$press( $g, $any_ar, $in_ar( $any_v ), 1, array( 'attribute_size' => '20 oz', 'attribute_flavour' => trim( (string) strtok( (string) ( get_post_meta( $any_ar, '_product_attributes', true )['flavour']['value'] ?? 'Vanilla' ), '|' ) ) ), false, 'ar' );
		$got = $lines( $g );
		$check( 1 === count( $got ) && 3 === $got[0][1], 'CART-14 a variation that leaves an option open: one line per value chosen, 3 (' . wp_json_encode( $got ) . ')' );
		$press( $g, $any->get_id(), $any_v, 1, array( 'attribute_size' => '20 oz', 'attribute_flavour' => 'Chocolate' ), false );
		$got = $lines( $g );
		$check( 2 === count( $got ) && 4 === array_sum( array_column( $got, 1 ) ), 'CART-14 its other value is another line (' . wp_json_encode( $got ) . ')' );

		// Two lines already in a cart, as WooCommerce named them before: "20 oz, Vanilla" (1) and "Vanilla, 20 oz" (6).
		$old = static function ( array $attributes, int $qty ) use ( $var, $v20v ): array {
			$key = md5( implode( '_', array( $var->get_id(), $v20v, implode( '', array_map( static fn ( $k, $v ) => $k . $v, array_keys( $attributes ), $attributes ) ) ) ) );
			return array( $key => array( 'key' => $key, 'product_id' => $var->get_id(), 'variation_id' => $v20v, 'variation' => $attributes, 'quantity' => $qty, 'data_hash' => wc_get_cart_item_data_hash( wc_get_product( $v20v ) ) ) );
		};
		$both = $old( $en, 1 ) + $old( array_reverse( $en, true ), 6 );
		$g    = $guest();
		$api( $g, $simple->get_id(), 1 );
		$sid = '';
		foreach ( $g['jar'] as $cookie ) {
			if ( str_starts_with( (string) $cookie->name, 'wp_woocommerce_session_' ) ) {
				$sid = (string) strtok( rawurldecode( (string) $cookie->value ), '|' );
			}
		}
		global $wpdb;
		$table   = $wpdb->prefix . 'woocommerce_sessions';
		$session = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( "SELECT session_value FROM {$table} WHERE session_key = %s", $sid ) ) ); // phpcs:ignore WordPress.DB
		$session = is_array( $session ) ? $session : array();
		$session['cart'] = serialize( $both ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		$wpdb->update( $table, array( 'session_value' => serialize( $session ) ), array( 'session_key' => $sid ) ); // phpcs:ignore WordPress.DB, WordPress.PHP.DiscouragedPHPFunctions
		$settled = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ), null, array(), $g['jar'] );
		$got     = $lines( $g );
		$check( 2 === count( $both ) && $one( $got, 7 ) && (int) ( $settled['data']['totals']['total_items'] ?? 0 ) === 7 * $price, 'CART-14 two lines already in a cart become one of 7, its price and total as before (' . wp_json_encode( array( $got, $settled['data']['totals']['total_items'] ?? null ) ) . ')' );
		$api( $g, $v20v, 1, $store );
		$got = $lines( $g );
		$check( $one( $got, 8 ), 'CART-14 the settled line takes the next add, 8 (' . wp_json_encode( $got ) . ')' );

		// The merge at sign-in: the saved cart with one order of the options, the guest's with the other.
		$merged = CartMerge::combine( $old( $en, 1 ), $old( array_reverse( $en, true ), 6 ), StockGateway::make() );
		$check( 1 === count( $merged['cart'] ) && 7 === (int) array_values( $merged['cart'] )[0]['quantity'], 'CART-14 the merge at sign-in: one line of 7 (' . wp_json_encode( array_column( $merged['cart'], 'quantity' ) ) . ')' );
		// An account signed in with two old lines, in its session and its saved cart: settled in both, never counted twice.
		$user = (int) wc_create_new_customer( "{$tag}@example.invalid", '', wp_generate_password( 18 ) );
		$s->track_user( $user );
		wp_set_current_user( $user );
		$meta = '_woocommerce_persistent_cart_' . get_current_blog_id();
		update_user_meta( $user, $meta, array( 'cart' => $both ) );
		if ( null === WC()->session ) {
			wc_load_cart();
		}
		$session_was = array( WC()->session->get( 'cart' ), WC()->session->get( 'cart_totals' ) );
		WC()->session->set( 'cart', $both );
		for ( $i = 0; $i < 2; $i++ ) {
			update_user_meta( $user, CartMerge::FLAG, 1 );
			( new \WC_Cart_Session( WC()->cart ) )->get_cart_from_session();
		}
		$kept  = array_column( WC()->cart->get_cart_contents(), 'quantity' );
		$saved = array_column( (array) ( get_user_meta( $user, $meta, true )['cart'] ?? array() ), 'quantity' );
		$check( array( 7 ) === $kept && array( 7 ) === $saved, 'CART-14 an account whose saved cart and session both hold the two lines: one of 7 in each, signed in again and again (' . wp_json_encode( array( $kept, $saved ) ) . ')' );
		WC()->cart->empty_cart( true );
		WC()->session->set( 'cart', $session_was[0] );
		wp_set_current_user( 0 );

		// ---- Buy Now ----------------------------------------------------------------------------------------------------
		$checkout = untrailingslashit( wc_get_checkout_url() );
		$g        = $guest();
		$to       = array();
		$to[]     = $press( $g, $simple->get_id(), 0, 2, array(), true );
		$first    = $lines( $g );
		$to[]     = $press( $g, $simple->get_id(), 0, 2, array(), true );
		$twice    = $lines( $g );
		$check( 2 === ( $first[0][1] ?? 0 ) && $first === $twice && array( $checkout, $checkout ) === array_map( 'untrailingslashit', $to ), 'PDP-09 Buy Now pressed twice: 2 in the cart, not 4, and checkout each time (' . wp_json_encode( array( $first, $twice, $to ) ) . ')' );
		$press( $g, $simple->get_id(), 0, 1, array(), true );
		$lower = $lines( $g );
		$press( $g, $simple->get_id(), 0, 5, array(), true );
		$higher = $lines( $g );
		$check( 2 === ( $lower[0][1] ?? 0 ) && 5 === ( $higher[0][1] ?? 0 ) && 1 === count( $higher ), 'PDP-09 a lower quantity never lowers the line, a higher one raises it to that quantity (' . wp_json_encode( array( $lower, $higher ) ) . ')' );
		$stop = $press( $g, $simple->get_id(), 0, 50, array(), true );
		$over = $lines( $g );
		$check( 5 === ( $over[0][1] ?? 0 ) && untrailingslashit( $stop ) !== $checkout, "PDP-09, ERP-03 more than the stock (9) is refused and the line stays at 5 ({$over[0][1]}, to \"{$stop}\")" );
		$press( $g, $simple_ar, 0, 5, array(), true, 'ar' );
		$ar = $lines( $g );
		$check( 5 === ( $ar[0][1] ?? 0 ) && 1 === count( $ar ), 'PDP-09 Buy Now on the Arabic page of an item added in English adds nothing (' . wp_json_encode( $ar ) . ')' );
		$g = $guest();
		$api( $g, $v20v, 1, $store );
		$press( $g, $var->get_id(), $v20v, 1, $en, true );
		$same = $lines( $g );
		$press( $g, $var->get_id(), $v20c, 1, array( 'attribute_flavour' => 'Chocolate' ) + $en, true );
		$other = $lines( $g );
		$check( $one( $same, 1 ) && 2 === count( $other ), 'PDP-09 the variation already in the cart is not added again; another variation is another line (' . wp_json_encode( array( $same, $other ) ) . ')' );

		// ---- What is chosen when the page opens -----------------------------------------------------------------------
		$chosen = static function ( \WC_Product $product, array $get = array() ): array {
			$kept = $_GET;
			$_GET = $get;
			$html = ProductBuy::render( $product );
			$_GET = $kept;
			preg_match_all( '/<input[^>]*name="attribute_[^"]*"[^>]*>/', $html, $m );
			return array_map( static fn ( $i ) => preg_match( '/value="([^"]*)"/', $i, $v ) ? html_entity_decode( $v[1] ) : '', $m[0] );
		};
		$check( array( '10 oz', 'Chocolate' ) === $chosen( $var ), 'PDP-05 no default: the first variation in stock, in the store order, is chosen (' . wp_json_encode( $chosen( $var ) ) . ')' );
		$check( array( '20 oz', 'Chocolate' ) === $chosen( $var, array( 'attribute_size' => '20 oz', 'attribute_flavour' => 'Chocolate' ) ), 'PDP-05 the attributes of the address are kept' );
		$check( array( '10 oz', 'Vanilla' ) === $chosen( $var, array( 'attribute_size' => '10 oz', 'attribute_flavour' => 'Vanilla' ) ), 'PDP-05 and a sold-out one named by the address is kept' );
		$check( array( '20 oz', 'Vanilla' ) === $chosen( $var, array( 'attribute_size' => '20 oz' ) ), 'PDP-05 a part named by the address: the first in stock with it' );
		$check( array( '10 oz', 'Chocolate' ) === $chosen( $var, array( 'attribute_size' => '<b>40</b>', 'attribute_flavour' => array( 'x' ) ) ), 'PDP-05 a value the product does not have is ignored' );
		$check( array( '20 oz', 'Vanilla' ) === $chosen( $any ), 'PDP-05 an open option takes its first value (' . wp_json_encode( $chosen( $any ) ) . ')' );
		list( $def ) = t124_variable( $s, "{$tag} Default", array( 'Scent' => array( 'Cedar', 'Rose' ) ), array( array( 'attrs' => array( 'scent' => 'Cedar' ), 'price' => 5, 'stock' => 5 ), array( 'attrs' => array( 'scent' => 'Rose' ), 'price' => 6, 'stock' => 5 ) ), array( 'scent' => 'Rose' ) );
		$check( array( 'Rose' ) === $chosen( $def ), 'PDP-05 the store default is chosen when set' );
		list( $turn ) = t124_variable( $s, "{$tag} Order", array( 'Scent' => array( 'Cedar', 'Rose' ) ), array( array( 'attrs' => array( 'scent' => 'Cedar' ), 'price' => 5, 'stock' => 5, 'order' => 2 ), array( 'attrs' => array( 'scent' => 'Rose' ), 'price' => 6, 'stock' => 5, 'order' => 1 ) ) );
		$check( array( 'Rose' ) === $chosen( $turn ), 'PDP-05 the order is the store\'s own, not the options\'' );
		list( $gone ) = t124_variable( $s, "{$tag} Gone", array( 'Scent' => array( 'Cedar', 'Rose' ) ), array( array( 'attrs' => array( 'scent' => 'Cedar' ), 'price' => 5, 'stock' => 0 ), array( 'attrs' => array( 'scent' => 'Rose' ), 'price' => 6, 'stock' => 0 ) ) );
		$check( array( '' ) === $chosen( $gone ), 'PDP-22 none in stock: nothing is chosen, as today' );
		$html = ProductBuy::render( wc_get_product( $var->get_id() ) );
		$check( 1 === preg_match( '/name="variation_id"[^>]*value="' . $v10c . '"/', $html ) && str_contains( $html, 'variation_id=' . $v10c ), 'PDP-08, PDP-09 without a script the form and Buy Now carry the chosen variation' );
		$name = sanitize_title( 'المقاس' );
		list( $named ) = t124_variable( $s, "{$tag} Named", array( 'المقاس' => array( '10 oz', '20 oz' ) ), array( array( 'attrs' => array( $name => '10 oz' ), 'price' => 5, 'stock' => 5 ) ) );
		$check( str_contains( ProductBuy::render( $named ), rawurlencode( 'attribute_' . $name ) . '=10%20oz' ), 'PDP-09 without a script Buy Now carries an option named in Arabic under its own key' );
		$a = (string) wp_remote_retrieve_body( wp_remote_get( get_permalink( $var->get_id() ), array( 'timeout' => 60 ) ) ); // storefront-guard: exempt, the raw markup is what is read.
		$b = (string) wp_remote_retrieve_body( wp_remote_get( get_permalink( $var->get_id() ), array( 'timeout' => 60, 'cookies' => $g['jar'] ) ) ); // storefront-guard: exempt, as above.
		$part = static fn ( string $h ): string => preg_match( '/<form class="mizzey-buy__form.*?<\/form>/s', $h, $m ) ? $m[0] : '';
		$check( '' !== $part( $a ) && $part( $a ) === $part( $b ), 'PDP-05 the choice is the same for every guest, with a cart or without: one stored page' );

		// ---- 29 November: the delivery box's words ------------------------------------------------------------------------
		$kept = array();
		foreach ( array( ProductPage::RETURNS . 'en', ProductPage::RETURNS . 'ar', ProductPage::RETURNS_PAGE ) as $option ) {
			$kept[ $option ] = get_option( $option, null );
		}
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( "{$tag} Egypt" );
		$zone->add_location( 'EG', 'country' );
		$zone->save();
		$s->on_finish(
			static function () use ( $kept, $zone ): void {
				foreach ( $kept as $option => $value ) {
					null === $value ? delete_option( $option ) : update_option( $option, $value );
				}
				$zone->delete( true );
			}
		);
		// Our zone alone delivers, with what each case gives it.
		$with = array();
		$only = static function ( $methods, $raw = array(), $allowed = array(), $in = null ) use ( &$with, $zone ) {
			return $in instanceof \WC_Shipping_Zone && $in->get_id() === $zone->get_id() ? $with : array();
		};
		add_filter( 'woocommerce_shipping_zone_shipping_methods', $only, 10, 4 );
		$free = static function ( string $requires, string $amount ): \WC_Shipping_Free_Shipping {
			$method           = new \WC_Shipping_Free_Shipping();
			$method->settings = array( 'requires' => $requires, 'min_amount' => $amount );
			return $method;
		};
		$flat  = new \WC_Shipping_Flat_Rate();
		$cases = array(
			'no method'                       => array( array(), null ),
			'a flat rate alone'               => array( array( $flat ), null ),
			'free from 1,000'                 => array( array( $flat, $free( 'min_amount', '1000' ) ), 1000.0 ),
			'free from 1,000, or with a code' => array( array( $free( 'either', '1000' ) ), 1000.0 ),
			'free with a code'                => array( array( $flat, $free( 'coupon', '1000' ) ), null ),
			'free from 1,000 and with a code' => array( array( $flat, $free( 'both', '1000' ) ), null ),
			'always free'                     => array( array( $free( '', '0' ) ), null ),
			'pickup alone'                    => array( array( new \WC_Shipping_Local_Pickup() ), null ),
		);
		foreach ( $cases as $name => list( $with, $want ) ) {
			$got = ProductBuy::freeDeliveryFrom();
			$check( $want === $got, "PDP-14, CART-07 {$name}: the amount said is " . wp_json_encode( $want ) . ' (' . wp_json_encode( $got ) . ')' );
		}
		update_option( ProductPage::RETURNS . 'en', '' );
		update_option( ProductPage::RETURNS . 'ar', '' );
		$with = array( $flat );
		// Every zone of the database delivers here: an older zone of Egypt with no method would leave the country without.
		$every = static fn (): array => array( $flat );
		add_filter( 'woocommerce_shipping_zone_shipping_methods', $every, 20 );
		$html = ProductBuy::render( wc_get_product( $var->get_id() ) );
		remove_filter( 'woocommerce_shipping_zone_shipping_methods', $every, 20 );
		$check( str_contains( $html, 'Delivery across Egypt.' ) && ! str_contains( $html, 'Fast delivery' ) && ! str_contains( $html, 'Free delivery on orders over' ), 'PDP-14, CART-07 with no free-delivery amount (or a rule that counts items) the second sentence is not printed' );
		$check( ! str_contains( $html, 'Easy returns' ) && ( str_contains( $html, 'mizzey-buy__policy' ) === str_contains( $html, 'Return &amp; refund policy' ) ), 'PDP-15 with no summary set the box claims no returns: the policy page alone, when there is one' );
		$none = static fn () => '0';
		add_filter( 'pre_option_' . ProductPage::DAYS_MAX, $none );
		$html = ProductBuy::render( wc_get_product( $var->get_id() ) );
		remove_filter( 'pre_option_' . ProductPage::DAYS_MAX, $none );
		$check( ! str_contains( $html, 'mizzey-buy__when' ), 'PDP-14 with no estimate to give, and no method that says one at checkout, no line promises one' );
		remove_filter( 'woocommerce_shipping_zone_shipping_methods', $only, 10 );
		// The real ones, for the browser: 60 a delivery, free from 1,000.
		$id = $zone->add_shipping_method( 'flat_rate' );
		update_option( "woocommerce_flat_rate_{$id}_settings", array( 'title' => 'Delivery', 'cost' => '60', 'tax_status' => 'none' ) );
		$id = $zone->add_shipping_method( 'free_shipping' );
		update_option( "woocommerce_free_shipping_{$id}_settings", array( 'title' => 'Free delivery', 'requires' => 'min_amount', 'min_amount' => '1000' ) );
		update_option( ProductPage::RETURNS . 'en', "{$tag} Easy returns." );
		update_option( ProductPage::RETURNS . 'ar', "{$tag} إرجاع سهل." );
		do_action( 'wpml_switch_language', 'en' );
		$policy = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} Policy" ) );
		t124_english( $policy, 'page' );
		$s->track_post( $policy );
		update_option( ProductPage::RETURNS_PAGE, $policy );
		$amount = ProductBuy::freeDeliveryFrom();
		list( $one_left ) = t124_variable( $s, "{$tag} Only", array( 'Scent' => array( 'Cedar' ) ), array( array( 'attrs' => array( 'scent' => 'Cedar' ), 'price' => 5, 'stock' => 0 ) ) );

		// A review has one text: its opening line is its title, as drawn.
		$titles = array(
			'Mixes well, no taste. I stir one scoop into my coffee.' => array( 'Mixes well, no taste', 'I stir one scoop into my coffee.' ),
			"My title\nThe rest. All of it."                         => array( 'My title', 'The rest. All of it.' ),
			'ممتاز جدا؟ نعم، أنصح به.'                               => array( 'ممتاز جدا؟', 'نعم، أنصح به.' ),
			'Good.'                                                  => array( '', 'Good.' ),
			'One sentence and nothing after it.'                     => array( '', 'One sentence and nothing after it.' ),
			'Great! I love it'                                       => array( '', 'Great! I love it' ),
		);
		foreach ( $titles as $text => $want ) {
			$check( $want === ProductDetails::opening( $text ), 'PDP-17 a review\'s title and text: ' . wp_json_encode( ProductDetails::opening( $text ), JSON_UNESCAPED_UNICODE ) );
		}

		// ---- The browser --------------------------------------------------------------------------------------------------
		$file = wp_tempnam( 't124-plan' );
		// What the store itself writes in Arabic: the amount, and the policy page's address there.
		do_action( 'wpml_switch_language', 'ar' );
		$amount_ar = null === $amount ? '' : html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ) );
		$policy_ar = (string) get_permalink( (int) apply_filters( 'wpml_object_id', $policy, 'page', true, 'ar' ) );
		do_action( 'wpml_switch_language', 'en' );
		$ar_url = static fn ( int $id ): string => (string) apply_filters( 'wpml_permalink', get_permalink( $id ), 'ar' );
		file_put_contents( $file, wp_json_encode( array( // phpcs:ignore WordPress.WP.AlternativeFunctions
			'tag'  => $tag,
			'shots' => get_temp_dir(),
			'urls' => array( 'var' => get_permalink( $var->get_id() ), 'var_ar' => $ar_url( $var_ar ), 'simple' => get_permalink( $simple->get_id() ), 'simple_ar' => $ar_url( $simple_ar ), 'only' => get_permalink( $one_left->get_id() ) ),
			'delivery' => array(
				'free'       => null !== $amount,
				'en'         => 'Delivery across Egypt.' . ( null === $amount ? '' : ' Free delivery on orders over ' . html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ) ) ),
				'ar'         => 'توصيل في كل مصر.' . ( null === $amount ? '' : ' توصيل مجاني للطلبات فوق ' . $amount_ar ),
				'returns_en' => "{$tag} Easy returns.",
				'returns_ar' => "{$tag} إرجاع سهل.",
				'page_en'    => get_permalink( $policy ),
				'page_ar'    => $policy_ar,
			),
			'ids'  => array( 'v10c' => $v10c, 'v20v' => $v20v, 'v20c' => $v20c ),
		) ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/product-comments.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out );
		wp_delete_file( $file );
		$result = json_decode( (string) end( $out ), true );
		$check( is_array( $result ) && empty( $result['error'] ), 'the browser ran' . ( is_array( $result ) && empty( $result['error'] ) ? '' : ': ' . substr( implode( "\n", $out ), -900 ) ) );
		foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
			$check( true === $row['ok'], (string) $row['what'] );
		}
		$check( count( (array) ( $result['checks'] ?? array() ) ) >= 110, 'the browser made every check (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );
		foreach ( (array) ( $result['shots'] ?? array() ) as $shot ) {
			$s->note( '      screenshot: ' . $shot );
		}

		return $ok;
	}
);
