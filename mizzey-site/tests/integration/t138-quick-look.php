<?php
/**
 * t138, spec 066 slice 11 and spec 075 slice 1 (D-26, a recorded gift): Quick Look, in a real browser and over its
 * address.
 *
 * Over the address: the answer for each product and language holds the product and nothing of any visitor's (no nonce,
 * no cookie, the same for a guest and a signed-in customer), may be kept and is asked for again each time (304 while
 * it stands), and a price change is in the next one with no stock figure anywhere; a product no visitor may see has
 * none. Since spec 075 the answer is the drawn side panel (no brand, no feature list, the three trust lines), and past
 * the limit one address is told to wait while a second address still reads (AC-10).
 *
 * In the browser (mizzey-site/tests/browser/quick-look.cjs), in Chromium and WebKit, in English and Arabic, with the
 * mouse and the keyboard: the control on the card, loading and closing while it loads, another try, the add and its
 * refusal, an old nonce, the heart, and the ways in and out (spec 075). The DB-free
 * mizzey-site/tests/browser/quick-look-unit.cjs measures the side panel against C1-Quick-Look-Options, touch included.
 *
 * Fixtures, all prefixed "ql-" and removed: a product on sale with three photos, a product with two options, photos of
 * its own for one and a combination sold out, one sold out, one with a 200 character name and no photo, one with no
 * price; in one category, in both languages.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Storefront\ProductQuickLook;
use MizzeySite\Storefront\ProductPage;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** A photo drawn here, so no file is downloaded. */
function t138_image( Scenario $s, string $name, int $width, int $height, array $rgb ): int {
	$image = imagecreatetruecolor( $width, $height );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 255, 255, 255 ) );
	imagefilledrectangle( $image, (int) ( $width * 0.1 ), (int) ( $height * 0.1 ), (int) ( $width * 0.9 ), (int) ( $height * 0.9 ), imagecolorallocate( $image, $rgb[0], $rgb[1], $rgb[2] ) );
	ob_start();
	imagepng( $image );
	$file = wp_upload_bits( $name . '.png', null, (string) ob_get_clean() );
	if ( ! empty( $file['error'] ) ) {
		throw new \RuntimeException( 'The fixture image could not be written: ' . $file['error'] );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = (int) wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $file['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $name . ' photo' );
	$s->on_finish(
		static function () use ( $id, $file ): void {
			// Its record in each language holds the one file, which goes with the last of them.
			global $wpdb;
			$records = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s", (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
			$beside  = glob( dirname( $file['file'] ) . '/' . pathinfo( $file['file'], PATHINFO_FILENAME ) . '*' );
			array_map( static fn ( $record ) => wp_delete_attachment( (int) $record, true ), $records );
			array_map( 'wp_delete_file', array_filter( (array) $beside, 'is_file' ) );
		}
	);
	return $id;
}

/** The record is English, and its Arabic record. */
function t138_both( Scenario $s, int $id, string $arabic ): int {
	global $sitepress;
	foreach ( array_merge( array( $id ), wc_get_product( $id )->get_children() ) as $i => $record ) {
		$type = 0 === $i ? 'post_product' : 'post_product_variation';
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $record, 'element_type' => $type, 'trid' => apply_filters( 'wpml_element_trid', null, $record, $type ), 'language_code' => 'en' ) );
	}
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
function t138_browser( array $plan ): array {
	$file = wp_tempnam( 't138-plan' );
	file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = array();
	$code = 0;
	exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/quick-look.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	wp_delete_file( $file );
	$json = json_decode( (string) end( $out ), true );
	return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
}

run(
	new Scenario( 't138-quick-look', 'spec 066 slice 11, D-26: Quick Look opens from a card by mouse and by keyboard, shows the product in every state as drawn, adds what is chosen through the store\'s own route, and gives the focus back' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'ql-' . strtolower( wp_generate_password( 5, false, false ) );
		do_action( 'wpml_switch_language', 'en' );

		// A run killed during its popup pass left the store on the popup: the look it recorded is put back first (t113's
		// pattern), so the panel's checks below run on the store's own look.
		$look_held = 't138_look_was';
		$recorded  = get_option( $look_held );
		if ( is_array( $recorded ) ) {
			false === $recorded['was'] ? delete_option( ProductQuickLook::OPTION ) : update_option( ProductQuickLook::OPTION, $recorded['was'] );
			delete_option( $look_held );
		}

		// The cart asks the stock source (specs/062): the development stand-in answers for this run.
		$fixture_was = get_option( FixtureStockSource::OPTION );
		$s->on_finish(
			static function () use ( $fixture_was ): void {
				false === $fixture_was ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $fixture_was );
			}
		);
		update_option( FixtureStockSource::OPTION, 'yes' );

		// The panel's trust lines come from the staff's statements and the free delivery threshold; a site with
		// neither shows none (round 2: no empty trust bar), so the run states its own authenticity line.
		$authentic_was = get_option( ProductPage::AUTHENTIC . 'en' );
		$s->on_finish(
			static function () use ( $authentic_was ): void {
				false === $authentic_was ? delete_option( ProductPage::AUTHENTIC . 'en' ) : update_option( ProductPage::AUTHENTIC . 'en', $authentic_was );
			}
		);
		if ( '' === trim( (string) $authentic_was ) ) {
			update_option( ProductPage::AUTHENTIC . 'en', 'Every product is authentic.' );
		}

		$term = wp_insert_term( "{$tag} category", 'product_cat' );
		$cat  = is_array( $term ) ? (int) $term['term_id'] : 0;
		$mark = wp_insert_term( "{$tag} Brand", 'product_brand' );
		$mark = is_array( $mark ) ? (int) $mark['term_id'] : 0;
		$s->on_finish(
			static function () use ( $cat, $mark ): void {
				$copy = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', false, 'ar' );
				if ( $copy > 0 && $copy !== $cat ) {
					wp_delete_term( $copy, 'product_cat' );
				}
				wp_delete_term( $cat, 'product_cat' );
				wp_delete_term( $mark, 'product_brand' );
			}
		);
		$square = t138_image( $s, "{$tag}-square", 800, 800, array( 120, 130, 150 ) );
		$tall   = t138_image( $s, "{$tag}-tall", 400, 1000, array( 180, 120, 90 ) );
		$wide   = t138_image( $s, "{$tag}-wide", 1000, 440, array( 90, 150, 110 ) );
		$points = '<ul><li>Double strength, 60 capsules</li><li>Relaxation support</li><li>Made in USA</li><li>A fourth point, which the window leaves out</li></ul>';

		$make = function ( string $name, string $price, callable $set ) use ( $s, $tag, $cat, $mark ): \WC_Product_Simple {
			$p = $s->simple_product( "{$tag} {$name}", $price, null );
			$p->set_category_ids( array( $cat ) );
			$set( $p );
			$p->save();
			wp_set_object_terms( $p->get_id(), array( $mark ), 'product_brand' );
			return $p;
		};
		$sale = $make( 'L-Theanine', '1000', static function ( \WC_Product $p ) use ( $square, $tall, $wide, $points ): void {
			$p->set_sale_price( '800' );
			$p->set_manage_stock( true );
			$p->set_stock_quantity( 5 );
			$p->set_low_stock_amount( 2 );
			$p->set_image_id( $square );
			$p->set_gallery_image_ids( array( $tall, $wide ) );
			$p->set_short_description( $points );
		} );
		foreach ( array( 5, 5, 4 ) as $i => $rating ) {
			$id = (int) wp_insert_comment( array( 'comment_post_ID' => $sale->get_id(), 'comment_author' => "{$tag} {$i}", 'comment_content' => 'Good.', 'comment_type' => 'review', 'comment_approved' => 1 ) );
			update_comment_meta( $id, 'rating', $rating );
			$s->on_finish( static fn () => wp_delete_comment( $id, true ) );
		}
		\WC_Comments::clear_transients( $sale->get_id() );
		$plain = $make( 'Plain', '5099', static function ( \WC_Product $p ) use ( $square, $points ): void {
			$p->set_image_id( $square );
			$p->set_short_description( $points );
		} );
		$out = $make( 'Sold out balm', '900', static function ( \WC_Product $p ) use ( $square, $points ): void {
			$p->set_manage_stock( true );
			$p->set_stock_quantity( 0 );
			$p->set_image_id( $square );
			$p->set_short_description( $points );
		} );
		$long   = $make( trim( substr( str_repeat( 'a long name that goes on and is not cut in what is read aloud ', 6 ), 0, 190 ) ), '450', static function ( \WC_Product $p ): void {
			$p->set_short_description( 'One plain sentence, with no list in it, which goes on for long enough to take more than the two lines that the window keeps of a key feature when it is shown in its column beside the photo.' );
		} );
		$closed = $make( 'Not for sale', '', static function ( \WC_Product $p ) use ( $square ): void {
			$p->set_image_id( $square );
		} );

		// ---- Two options; Vanilla has a photo of its own; 24 oz Chocolate is sold out; 10 oz is on sale ----------------
		$attributes = array();
		foreach ( array( 'Size' => array( '10 oz', '24 oz' ), 'Flavour' => array( 'Unflavoured', 'Vanilla', 'Chocolate' ) ) as $name => $values ) {
			$a = new \WC_Product_Attribute();
			$a->set_name( $name );
			$a->set_options( $values );
			$a->set_visible( true );
			$a->set_variation( true );
			$attributes[] = $a;
		}
		$var = new \WC_Product_Variable();
		$var->set_name( "{$tag} Collagen Peptides" );
		$var->set_status( 'publish' );
		$var->set_category_ids( array( $cat ) );
		$var->set_attributes( $attributes );
		$var->set_image_id( $square );
		$var->set_gallery_image_ids( array( $wide ) );
		$var->set_short_description( $points );
		$var->set_default_attributes( array( 'size' => '24 oz', 'flavour' => 'Unflavoured' ) );
		$var->set_upsell_ids( array( $sale->get_id(), $plain->get_id() ) );
		$var->save();
		wp_set_object_terms( $var->get_id(), array( $mark ), 'product_brand' );
		$s->track_post( $var->get_id() );
		foreach ( array( array( '10 oz', 'Unflavoured', '2600', '2200', 9, 0 ), array( '10 oz', 'Vanilla', '2600', '', 9, $tall ), array( '10 oz', 'Chocolate', '2600', '', 9, 0 ), array( '24 oz', 'Unflavoured', '5200', '', 3, 0 ), array( '24 oz', 'Vanilla', '5300', '', 9, $tall ), array( '24 oz', 'Chocolate', '5200', '', 0, 0 ) ) as list( $size, $flavour, $regular, $now, $left, $photo ) ) {
			$v = new \WC_Product_Variation();
			$v->set_parent_id( $var->get_id() );
			$v->set_attributes( array( 'size' => $size, 'flavour' => $flavour ) );
			$v->set_regular_price( $regular );
			if ( '' !== $now ) {
				$v->set_sale_price( $now );
			}
			$v->set_manage_stock( true );
			$v->set_stock_quantity( $left );
			$v->set_low_stock_amount( 4 );
			if ( $photo ) {
				$v->set_image_id( $photo );
			}
			$v->save();
			$s->track_post( $v->get_id() );
		}
		\WC_Product_Variable::sync( $var->get_id() );

		$names = array( 'sale' => 'إل ثيانين', 'plain' => 'بسيط', 'out' => 'بلسم نفد', 'long' => 'اسم طويل يستمر ولا يقطع عند القراءة بصوت عال ' . str_repeat( 'كلمات كثيرة أخرى ', 8 ), 'closed' => 'ليس للبيع', 'var' => 'كولاجين' );
		$ids    = array( 'en' => array( 'sale' => $sale->get_id(), 'plain' => $plain->get_id(), 'out' => $out->get_id(), 'long' => $long->get_id(), 'closed' => $closed->get_id(), 'var' => $var->get_id() ), 'ar' => array() );
		foreach ( $ids['en'] as $key => $id ) {
			$ids['ar'][ $key ] = t138_both( $s, $id, "{$tag} {$names[ $key ]}" );
		}
		$check( 6 === count( array_filter( $ids['ar'] ) ), 'setup: every product has its Arabic record' );
		$cat_ar = (int) apply_filters( 'wpml_object_id', $cat, 'product_cat', false, 'ar' );
		$in_ar  = static fn ( string $url ): string => (string) apply_filters( 'wpml_permalink', $url, 'ar' );

		// ---- The answer --------------------------------------------------------------------------------------------
		$api  = array( 'en' => rest_url( 'mizzey/v1/quick-look/' ), 'ar' => $in_ar( rest_url( 'mizzey/v1/quick-look/' ) ) );
		$ask  = static fn ( string $language, int $id, array $headers = array(), array $cookies = array() ) => wp_remote_get( (string) preg_replace( '~/?(\?|$)~', "/{$id}$1", $api[ $language ], 1 ), array( 'timeout' => 60, 'headers' => $headers, 'cookies' => $cookies ) ); // storefront-guard: exempt, a REST answer.
		$code = static fn ( $r ): int => (int) wp_remote_retrieve_response_code( $r );
		$body = static fn ( $r ): array => (array) json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$one  = $ask( 'en', $ids['en']['sale'] );
		$html = (string) ( $body( $one )['html'] ?? '' );
		$tags = (string) wp_remote_retrieve_header( $one, 'etag' );
		$check( 200 === $code( $one ) && str_contains( $html, "{$tag} L-Theanine" ) && str_contains( $html, 'class="mizzey-buy__stock" data-state="in"' ), 'D-26 the address answers with the product, in stock (' . $code( $one ) . ')' );
		$check( str_contains( (string) wp_remote_retrieve_header( $one, 'cache-control' ), 'public' ) && '' !== $tags && array() === wp_remote_retrieve_cookies( $one ), 'D-26 the answer may be kept, names its version, and sets no cookie (' . wp_remote_retrieve_header( $one, 'cache-control' ) . ')' );
		$check( 0 === preg_match( '/nonce/i', (string) wp_remote_retrieve_body( $one ) ) && ! str_contains( $html, '"wished"' ), 'D-26 the answer holds no nonce and no wishlist' );
		$check( 304 === $code( $ask( 'en', $ids['en']['sale'], array( 'If-None-Match' => $tags ) ) ), 'D-26 asked again while it stands, it is not sent again' );
		$buyer = (int) wp_insert_user( array( 'user_login' => "{$tag}-buyer", 'user_email' => "{$tag}-buyer@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$s->track_user( $buyer );
		$expire = time() + HOUR_IN_SECONDS;
		$theirs = $ask( 'en', $ids['en']['sale'], array(), array( new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $buyer, $expire, 'logged_in' ) ) ) ) );
		$check( wp_remote_retrieve_body( $theirs ) === wp_remote_retrieve_body( $one ), 'D-26 a customer who is signed in gets the same answer as a guest' );
		$sale = wc_get_product( $sale->get_id() );
		$sale->set_sale_price( '790' );
		$sale->set_stock_quantity( 2 );
		$sale->save();
		$next = $ask( 'en', $ids['en']['sale'], array( 'If-None-Match' => $tags ) );
		$html = (string) ( $body( $next )['html'] ?? '' );
		$check( 200 === $code( $next ) && str_contains( $html, '790' ) && str_contains( $html, 'class="mizzey-buy__stock" data-state="low"' ) && 0 === preg_match( '~Only \d|\d+ left|data-stock~', $html ), 'AC-2 AC-4 a price or stock change is in the next answer (few left), and no stock figure in any word or attribute' );
		$notice = array( 'en' => 'This product is out of stock right now. Save it to your wishlist and we will keep it there for you.', 'ar' => 'هذا المنتج غير متوفر الآن. احفظه في المفضلة وسنحتفظ به لك هناك.' );
		foreach ( $notice as $language => $words ) {
			$sold = (string) ( $body( $ask( $language, $ids[ $language ]['out'] ) )['html'] ?? '' );
			$check( str_contains( $sold, 'class="mizzey-buy__stock" data-state="out"' ) && str_contains( $sold, '<div class="mizzey-look__out" role="status">' ) && str_contains( $sold, esc_html( $words ) ), "AC-4 out of stock in '{$language}': the server's notice says it, the stock line says out" );
		}
		$sale->set_sale_price( '800' );
		$sale->set_stock_quantity( 5 );
		$sale->save();
		$arabic = $body( $ask( 'ar', $ids['ar']['sale'] ) );
		$check( str_contains( (string) ( $arabic['html'] ?? '' ), 'عرض التفاصيل الكاملة' ) && str_contains( (string) ( $arabic['html'] ?? '' ), $names['sale'] ) && 'نفدت الكمية' === ( $arabic['state']['words']['out'] ?? '' ), 'D-26 in Arabic: the Arabic product, in Arabic words' );
		$check( ! str_contains( $html, 'mizzey-look__feature' ) && ! str_contains( $html, "{$tag} Brand" ) && 1 === substr_count( $html, 'class="mizzey-overlay__body' ) && 1 === substr_count( $html, 'class="mizzey-overlay__footer' ) && str_contains( $html, 'class="mizzey-look__trust"' ) && ! str_contains( $html, 'sold by' ), 'AC-2 the drawn panel: a body and a foot, the trust lines without a seller line, no brand and no feature list' );
		$check( 404 === $code( $ask( 'en', 999999999 ) ), 'D-26 no product, no answer' );
		wp_update_post( array( 'ID' => $plain->get_id(), 'post_status' => 'draft' ) );
		$check( 404 === $code( $ask( 'en', $plain->get_id() ) ) && 404 === $code( $ask( 'en', $plain->get_id(), array(), array( new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( 1, $expire, 'logged_in' ) ) ) ) ) ), 'D-26 a draft has no answer, for anyone' );
		wp_update_post( array( 'ID' => $plain->get_id(), 'post_status' => 'publish' ) );

		// ---- The address limit (spec 075 AC-10, FR-011) -------------------------------------------------------------
		$held = $_SERVER['REMOTE_ADDR'] ?? null;
		$keys = array();
		$read = static function ( string $address ) use ( $ids ): \WP_REST_Response {
			$_SERVER['REMOTE_ADDR'] = $address;
			return rest_ensure_response( rest_do_request( new \WP_REST_Request( 'GET', '/mizzey/v1/quick-look/' . $ids['en']['sale'] ) ) );
		};
		try {
			foreach ( array( '198.51.100.138', '198.51.100.139', '2001:db8:138::1', '2001:db8:139::1' ) as $address ) {
				$_SERVER['REMOTE_ADDR'] = $address;
				$keys[]                 = ProductQuickLook::counter( RecoveryLimiter::address() );
			}
			WindowCounter::write( $keys[0], ProductQuickLook::LIMIT, time() + MINUTE_IN_SECONDS );
			WindowCounter::write( $keys[2], ProductQuickLook::LIMIT, time() + MINUTE_IN_SECONDS );
			$over  = $read( '198.51.100.138' );
			$other = $read( '198.51.100.139' );
			$check( 429 === $over->get_status() && (int) ( $over->get_headers()['Retry-After'] ?? 0 ) > 0 && 0 === preg_match( '/\d/', (string) ( $over->get_data()['message'] ?? '' ) ), 'AC-10 past the limit one address is told to wait, with no figure in the words (' . $over->get_status() . ')' );
			$check( 200 === $other->get_status(), 'AC-10 a second address still reads (' . $other->get_status() . ')' );
			$check( 429 === $read( '2001:db8:138::ffff' )->get_status() && 200 === $read( '2001:db8:139::1' )->get_status(), 'AC-10 an IPv6 visitor is counted by its /64, as the search suggestions count it' );
		} finally {
			array_map( array( WindowCounter::class, 'forget' ), $keys );
			if ( null === $held ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $held;
			}
		}

		$plan = array(
			'tag'  => $tag,
			'api'  => '/mizzey/v1/quick-look/',
			'shots' => (string) getenv( 'MIZZEY_SHOTS' ),
			'en'   => array( 'category' => (string) get_term_link( $cat, 'product_cat' ), 'product' => get_permalink( $var->get_id() ), 'ids' => $ids['en'], 'words' => array( 'open' => 'Quick look', 'loading' => 'Loading the product', 'failed' => 'This product could not be loaded.', 'again' => 'Try again', 'added' => 'Added to your cart.', 'cart' => 'Your cart', 'tick' => 'Added', 'details' => 'View full details', 'few' => 'Only a few left', 'out' => 'This product is out of stock right now. Save it to your wishlist and we will keep it there for you.', 'closed' => 'This product cannot be bought online right now.', 'limit' => 'You have reached the limit for this item' ) ),
			'ar'   => array( 'category' => $in_ar( (string) get_term_link( $cat_ar > 0 ? $cat_ar : $cat, 'product_cat' ) ), 'product' => get_permalink( $ids['ar']['var'] ), 'ids' => $ids['ar'], 'words' => array( 'open' => 'نظرة سريعة', 'loading' => 'جارٍ تحميل المنتج', 'failed' => 'تعذّر تحميل هذا المنتج.', 'again' => 'حاول مجددًا', 'added' => 'أُضيف إلى سلتك.', 'cart' => 'سلتك', 'tick' => 'أُضيف', 'details' => 'عرض التفاصيل الكاملة', 'few' => 'بقيت كمية قليلة', 'out' => 'هذا المنتج غير متوفر الآن. احفظه في المفضلة وسنحتفظ به لك هناك.', 'closed' => 'لا يمكن شراء هذا المنتج عبر الإنترنت حاليًا.', 'limit' => 'وصلت إلى الحد المتاح لهذا المنتج' ) ),
		);
		$page = wp_remote_get( $plan['en']['category'], array( 'timeout' => 60 ) );
		$html = (string) wp_remote_retrieve_body( $page );
		storefront_refuse_shell( $plan['en']['category'], (int) wp_remote_retrieve_response_code( $page ), $html );
		$check( str_contains( $html, 'mizzey-card' ) && ! str_contains( $html, 'class="mizzey-look' ) && ! str_contains( $html, 'quick-look/look.css"' ), 'D-26 the page a guest is sent carries neither the control, nor the window, nor its stylesheet' );
		if ( getenv( 'MIZZEY_PLAN' ) ) {
			file_put_contents( (string) getenv( 'MIZZEY_PLAN' ), wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( getenv( 'MIZZEY_KEEP' ) ) {
				exit( 0 );
			}
		}
		$result = t138_browser( $plan );
		$check( empty( $result['error'] ), 'the browser ran' . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 1500 ) ) );
		foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
			$check( true === $row['ok'], (string) $row['what'] );
		}
		$check( count( (array) ( $result['checks'] ?? array() ) ) >= 176, 'the browser made every check, 44 for each engine and language (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );

		// ---- The popup (spec 075, the 21 December ruling: the store picks the look, both are kept) -------------------
		$look_was = get_option( ProductQuickLook::OPTION );
		update_option( $look_held, array( 'was' => $look_was ), false );
		$s->on_finish(
			static function () use ( $look_was, $look_held ): void {
				false === $look_was ? delete_option( ProductQuickLook::OPTION ) : update_option( ProductQuickLook::OPTION, $look_was );
				delete_option( $look_held );
			}
		);
		update_option( ProductQuickLook::OPTION, 'popup' );
		$page = wp_remote_get( $plan['en']['category'], array( 'timeout' => 60 ) );
		$html = (string) wp_remote_retrieve_body( $page );
		storefront_refuse_shell( $plan['en']['category'], (int) wp_remote_retrieve_response_code( $page ), $html );
		$flat = str_replace( '\\/', '/', $html ); // The import map is JSON, its slashes escaped.
		$check( str_contains( $flat, 'quick-look/popup-open.js' ) && str_contains( $flat, 'quick-look/popup.js' ) && str_contains( $flat, 'quick-look/shared.js' ) && ! str_contains( $flat, 'quick-look/open.js' ) && ! str_contains( $flat, 'quick-look/look.js' ), 'the popup: the page is served the popup\'s scripts and the shared one, not the panel\'s' );
		$check( ! str_contains( $html, 'class="mizzey-look' ) && ! str_contains( $html, 'quick-look/popup.css"' ), 'the popup: the page a guest is sent carries neither the window nor its stylesheet' );
		$popup  = $body( $ask( 'en', $ids['en']['sale'] ) );
		$markup = (string) ( $popup['html'] ?? '' );
		$check( 'popup' === ( $popup['look'] ?? '' ) && str_contains( $markup, "{$tag} L-Theanine" ) && str_contains( $markup, 'class="mizzey-look__prices"' ) && ! str_contains( $markup, 'mizzey-overlay__footer' ), 'the popup: the answer says its look and carries the popup\'s markup, not the panel\'s (' . ( $popup['look'] ?? 'none' ) . ')' );
		$result = t138_browser( array_merge( $plan, array( 'look' => 'popup', 'parts' => array( 'ways', 'buying' ) ) ) );
		$check( empty( $result['error'] ), 'the popup: the browser ran' . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 1500 ) ) );
		$rows = (array) ( $result['checks'] ?? array() );
		foreach ( $rows as $row ) {
			$check( true === $row['ok'], 'the popup: ' . (string) $row['what'] );
		}
		$check( 4 === count( array_filter( $rows, static fn ( array $row ): bool => str_contains( (string) $row['what'], 'the window 920 in the middle' ) ) ), 'the popup: it opens, adds, and is measured at 920 with a 400 photo in each engine and language (' . count( $rows ) . ' checks)' );
		return $ok;
	}
);
