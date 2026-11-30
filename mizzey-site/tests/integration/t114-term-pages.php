<?php
/**
 * t114, spec 066 slice 7: the collection page, the brand page and the brands index (AC-8; IA-04, IA-05, SSC-05,
 * SSC-06).
 *
 * Over a fixture named "s7-" and removed when the scenario ends: two categories; a collection with a description in
 * each language, a banner image and eight products, three of them given positions by staff (specs/061); a second
 * collection with an image and one product; an empty collection; a brand with a logo and a description in each
 * language; a brand with no logo and a long description; an empty brand; each term and product with its Arabic
 * translation.
 *
 * On the server, through the requests a browser makes:
 *
 * - the collection page is the designed listing with the collection's own content (its banner, name, text), in each
 *   language, and lists its products in the staff's order, the positioned ones first;
 * - the brand page is the designed listing with the brand's logo, name and text, in each language, lists the brand's
 *   products only, and leaves the Brand filter out; a brand with no logo shows its initials;
 * - an empty collection names itself and offers other collections; an empty brand offers similar brands and the
 *   brands index;
 * - the brands index (the brand address word alone, /brand/ and /ar/brand/) lists every brand under its letter, each
 *   leading to its page; the breadcrumbs lead there from a brand page;
 * - every word a visitor reads on these screens is translated: the Arabic pages carry the Arabic words, and the
 *   Arabic alternative text of a logo when WPML Media has one;
 * - a brand's logo is never cropped: a 1200 by 400 wordmark is offered whole, at 1x and 2x;
 * - an empty page whose list of alternatives is empty drops the line that points to them;
 * - the index is matched from its address only: a missing page asked with `?mizzey_brands=1` stays a 404;
 * - none of the three page types sets a cookie on a guest or prints anything one visitor's (the page cache, t121).
 *
 * In Chromium and WebKit (mizzey-site/tests/browser/term-pages.cjs), at 390 and 1440 wide, in English and Arabic: the
 * board's numbers (C1-Collection-Desktop, C1-Collection-Phone, C1-Brand-Desktop, C1-Brand-Phone), "Read more", the
 * brands index's search and letters, no focus ring after a touch, axe-core.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** Run the browser script on a plan. @return array<string,mixed> */
function t114_browser( array $plan ): array {
	$file = wp_tempnam( 't114-plan' );
	file_put_contents( $file, wp_json_encode( $plan, JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = array();
	$code = 0;
	exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/term-pages.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	wp_delete_file( $file );
	$json = json_decode( (string) end( $out ), true );
	return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
}

/** An image drawn here, so nothing is downloaded. */
function t114_image( Scenario $s, string $name, int $w = 400, int $h = 400 ): int {
	$image = imagecreatetruecolor( $w, $h );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 238, 241, 250 ) );
	imagefilledellipse( $image, (int) ( $w / 2 ), (int) ( $h / 2 ), (int) ( $w / 2 ), (int) ( $h / 2 ), imagecolorallocate( $image, 38, 59, 115 ) );
	ob_start();
	imagejpeg( $image, null, 80 );
	$file = wp_upload_bits( $name . '.jpg', null, (string) ob_get_clean() );
	if ( ! empty( $file['error'] ) ) {
		throw new \RuntimeException( 'The fixture image could not be written: ' . $file['error'] );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = (int) wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $file['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', $name );
	$s->on_finish( static fn () => wp_delete_attachment( $id, true ) );
	return $id;
}

/** GET a storefront address as a visitor; the status and the body. @return array{0:int,1:string} */
function t114_get( string $url ): array {
	$r    = wp_remote_get( $url, array( 'timeout' => 90, 'redirection' => 0 ) );
	$code = (int) wp_remote_retrieve_response_code( $r );
	$body = (string) wp_remote_retrieve_body( $r );
	if ( 200 === $code ) {
		storefront_refuse_shell( $url, $code, $body );
	}
	return array( $code, $body );
}

/** The page's elements a selector-like XPath finds. @return list<\DOMElement> */
function t114_find( string $body, string $xpath ): array {
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $body );
	libxml_clear_errors();
	$out = array();
	foreach ( ( new \DOMXPath( $doc ) )->query( $xpath ) ?: array() as $node ) {
		if ( $node instanceof \DOMElement ) {
			$out[] = $node;
		}
	}
	return $out;
}

/** An XPath test for an element carrying a class. */
function t114_class( string $class ): string {
	return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
}

/** The names on the product cards of a listing, in their order. @return list<string> */
function t114_cards( string $body ): array {
	return array_map( static fn ( \DOMElement $a ): string => trim( $a->textContent ), t114_find( $body, '//*[' . t114_class( 'mizzey-listing__results' ) . ']//*[' . t114_class( 'mizzey-card__name' ) . ']//a' ) );
}

/** A brand's initials as the board draws them: the first letter of its first two words. */
function t114_initials( string $name ): string {
	$words = array_values( array_filter( preg_split( '/\s+/u', trim( $name ) ) ?: array() ) );
	$out   = '';
	foreach ( array_slice( $words, 0, 2 ) as $word ) {
		$out .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
	}
	return $out;
}

run(
	new Scenario( 't114-term-pages', 'AC-8 (slice 7): the collection page, the brand page and the brands index, with their own content in both languages' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		// Every record this run makes is named s7-..., beside other builders on the same database.
		$tag   = 's7-' . strtolower( wp_generate_password( 5, false, false ) );
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		wp_set_current_user( $admin );
		do_action( 'wpml_switch_language', 'en' );

		// ---- Terms, each with its Arabic translation ------------------------------------------------------------------
		$terms = array();
		$s->on_finish( static function () use ( &$terms ): void { foreach ( array_reverse( $terms ) as $t ) { wp_delete_term( $t[0], $t[1] ); } } );
		$make_term = static function ( string $taxonomy, string $en, string $ar, string $desc_en = '', string $desc_ar = '' ) use ( &$terms ): array {
			do_action( 'wpml_switch_language', 'en' );
			$m = wp_insert_term( $en, $taxonomy, array( 'slug' => sanitize_title( $en ), 'description' => $desc_en ) );
			if ( is_wp_error( $m ) ) {
				throw new \RuntimeException( "The term {$en} could not be made: " . $m->get_error_message() );
			}
			$id   = (int) $m['term_id'];
			$trid = apply_filters( 'wpml_element_trid', null, (int) get_term( $id, $taxonomy )->term_taxonomy_id, 'tax_' . $taxonomy );
			do_action( 'wpml_switch_language', 'ar' );
			$a = wp_insert_term( $ar, $taxonomy, array( 'slug' => sanitize_title( $en ) . '-ar', 'description' => $desc_ar ) );
			if ( is_wp_error( $a ) ) {
				throw new \RuntimeException( "The term {$ar} could not be made: " . $a->get_error_message() );
			}
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( (int) $a['term_id'], $taxonomy )->term_taxonomy_id, 'element_type' => 'tax_' . $taxonomy, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			$terms[] = array( $id, $taxonomy );
			$terms[] = array( (int) $a['term_id'], $taxonomy );
			return array( 'en' => $id, 'ar' => (int) $a['term_id'], 'name' => array( 'en' => $en, 'ar' => $ar ), 'desc' => array( 'en' => $desc_en, 'ar' => $desc_ar ) );
		};
		$collections = \MizzeySite\Catalogue\Collections::TAXONOMY;
		$minerals    = $make_term( 'product_cat', "{$tag} Minerals", "{$tag} معادن" );
		$omega       = $make_term( 'product_cat', "{$tag} Omega", "{$tag} أوميغا" );
		$morning     = $make_term( $collections, "{$tag} Morning routine", "{$tag} روتين الصباح", "{$tag} A calm start: the supplements, drinks and care the team picks.", "{$tag} بداية هادئة: المكملات والمشروبات والعناية التي يختارها الفريق قبل العمل." );
		$gym         = $make_term( $collections, "{$tag} Gym bag", "{$tag} حقيبة الرياضة", "{$tag} For the gym." );
		$restock     = $make_term( $collections, "{$tag} Sun ritual", "{$tag} طقوس الشمس", "{$tag} Back soon." );
		$calmora     = $make_term( 'product_brand', "{$tag} Calmora", "{$tag} كالمورا", "{$tag} Calmora makes simple daily supplements for balance and gut health.", "{$tag} كالمورا تصنع مكملات يومية بسيطة للتوازن وصحة الأمعاء." );
		$long        = str_repeat( "{$tag} Sunbridge makes gummies and drink mixes that taste good enough to take every day, tested batch by batch. ", 4 );
		$sunbridge   = $make_term( 'product_brand', "{$tag} Sunbridge", "{$tag} صن بريدج", $long, $long );
		$verda       = $make_term( 'product_brand', "{$tag} Verda Labs", "{$tag} فيردا لابز", "{$tag} Plant-based minerals and vitamins.", "{$tag} معادن وفيتامينات نباتية." );
		$banner      = t114_image( $s, "{$tag}-banner", 732, 320 );
		// A wide wordmark, 1200 by 400: offered whole, never cut to a square.
		$logo        = t114_image( $s, "{$tag}-logo", 1200, 400 );
		$gym_image   = t114_image( $s, "{$tag}-gym" );
		update_term_meta( $morning['en'], \MizzeySite\Storefront\TermContent::BANNER, $banner );
		update_term_meta( $gym['en'], \MizzeySite\Storefront\TermContent::IMAGE, $gym_image );
		update_term_meta( $calmora['en'], \MizzeySite\Storefront\TermContent::IMAGE, $logo );
		// The logo's Arabic record (WPML Media), with its own alternative text.
		$alt_ar  = "{$tag} شعار كالمورا";
		$logo_ar = (int) wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => "{$tag}-logo-ar", 'post_mime_type' => 'image/jpeg', 'guid' => (string) wp_get_attachment_url( $logo ) ) );
		update_post_meta( $logo_ar, '_wp_attached_file', (string) get_post_meta( $logo, '_wp_attached_file', true ) );
		update_post_meta( $logo_ar, '_wp_attachment_metadata', get_post_meta( $logo, '_wp_attachment_metadata', true ) );
		update_post_meta( $logo_ar, '_wp_attachment_image_alt', $alt_ar );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $logo_ar, 'element_type' => 'post_attachment', 'trid' => apply_filters( 'wpml_element_trid', null, $logo, 'post_attachment' ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$s->on_finish( static function () use ( $logo_ar ): void { wp_delete_post( $logo_ar, true ); } );

		// ---- Products: eight in the collection (two by Calmora), one in the gym bag (by Sunbridge) -----------------------
		$rows = array(
			array( 'Alpha', 400, $minerals, $calmora, $morning ),
			array( 'Bravo', 520, $minerals, null, $morning ),
			array( 'Charlie', 640, $omega, null, $morning ),
			array( 'Delta', 760, $omega, $calmora, $morning ),
			array( 'Echo', 880, $minerals, null, $morning ),
			array( 'Foxtrot', 1000, $omega, null, $morning ),
			array( 'Golf', 1120, $minerals, null, $morning ),
			array( 'Hotel', 1240, $omega, null, $morning ),
			array( 'India', 1360, $minerals, $sunbridge, $gym ),
			array( 'Juliet', 1480, $omega, $calmora, null ),
		);
		// The staff's order for the collection (specs/061): Hotel first, then Charlie, then Echo; the rest follow.
		$positions = array( 'Hotel' => 1, 'Charlie' => 2, 'Echo' => 3 );
		$key       = \MizzeySite\Storefront\ManualOrder::PREFIX . $morning['en'];
		foreach ( $rows as $i => list( $word, $price, $category, $brand, $collection ) ) {
			do_action( 'wpml_switch_language', 'en' );
			$p = $s->simple_product( "{$tag} {$word}", number_format( $price, 2, '.', '' ), null );
			$p->set_category_ids( array( $category['en'] ) );
			$p->set_menu_order( 0 );
			$p->save();
			if ( $brand ) {
				wp_set_object_terms( $p->get_id(), array( $brand['en'] ), 'product_brand' );
			}
			if ( $collection ) {
				wp_set_object_terms( $p->get_id(), array( $collection['en'] ), $collections );
			}
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$ar_id = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $ar_id );
			do_action( 'wpml_switch_language', 'ar' );
			$q = wc_get_product( $ar_id );
			if ( $q ) {
				$q->set_category_ids( array( $category['ar'] ) );
				$q->save();
				wp_set_object_terms( $ar_id, $brand ? array( $brand['ar'] ) : array(), 'product_brand' );
				wp_set_object_terms( $ar_id, $collection ? array( $collection['ar'] ) : array(), $collections );
			}
			do_action( 'wpml_switch_language', 'en' );
			if ( isset( $positions[ $word ] ) ) {
				// As ManualOrder::save() keeps it: on each language record, under the main-language collection.
				foreach ( array( $p->get_id(), $ar_id ) as $record ) {
					update_post_meta( $record, $key, $positions[ $word ] );
				}
			}
		}
		wc_delete_product_transients();
		foreach ( array( 'product_cat', 'product_brand', $collections ) as $tx ) {
			wc_change_term_counts( get_terms( array( 'taxonomy' => $tx, 'hide_empty' => false, 'fields' => 'ids' ) ), $tx );
			wp_update_term_count_now( array_map( static fn ( $t ) => (int) get_term( $t, $tx )->term_taxonomy_id, wp_list_pluck( array_filter( $terms, static fn ( $t ) => $t[1] === $tx ), 0 ) ), $tx );
		}
		wp_cache_flush();

		// The staff's order, then the rest, the newest first (spec 066, Merchandising by staff).
		$order = array_merge( array( 'Hotel', 'Charlie', 'Echo' ), array( 'Golf', 'Foxtrot', 'Delta', 'Bravo', 'Alpha' ) );
		$order = array_map( static fn ( string $w ): string => "{$tag} {$w}", $order );

		// Each address in its own language: WPML gives a term's link in the current language.
		$link = static function ( int $term, string $taxonomy, string $lang ): string {
			do_action( 'wpml_switch_language', $lang );
			$out = (string) get_term_link( $term, $taxonomy );
			do_action( 'wpml_switch_language', 'en' );
			return $out;
		};
		$both = static fn ( array $t, string $tx ): array => array( 'en' => $link( $t['en'], $tx, 'en' ), 'ar' => $link( $t['ar'], $tx, 'ar' ) );
		$url  = array(
			'collection' => $both( $morning, $collections ),
			'gym'        => $both( $gym, $collections ),
			'restock'    => $both( $restock, $collections ),
			'calmora'    => $both( $calmora, 'product_brand' ),
			'sunbridge'  => $both( $sunbridge, 'product_brand' ),
			'verda'      => $both( $verda, 'product_brand' ),
			'index'      => array( 'en' => home_url( '/brand/' ), 'ar' => home_url( '/ar/brand/' ) ),
		);
		$s->note( '      ' . wp_json_encode( $url, JSON_UNESCAPED_UNICODE ) );

		// ---- The collection page ---------------------------------------------------------------------------------------
		foreach ( array( 'en', 'ar' ) as $l ) {
			$L = strtoupper( $l );
			list( $code, $body ) = t114_get( $url['collection'][ $l ] );
			$check( 200 === $code && array() !== t114_find( $body, '//*[' . t114_class( 'mizzey-listing' ) . ' and ' . t114_class( 'mizzey-listing--collection' ) . ']' ), "{$L} IA-04: the collection page is the designed listing (status {$code})" );
			$title = t114_find( $body, '//h1[' . t114_class( 'mizzey-term__title' ) . ']' );
			$check( 1 === count( $title ) && trim( $title[0]->textContent ) === $morning['name'][ $l ], "{$L} SSC-06: the collection's own name is its heading (" . ( $title ? trim( $title[0]->textContent ) : 'none' ) . ')' );
			$check( storefront_shows( $body, $morning['desc'][ $l ] ), "{$L} SSC-06: the collection's own text in this language" );
			$image = t114_find( $body, '//*[' . t114_class( 'mizzey-term__media' ) . ']//img' );
			$check( 1 === count( $image ) && str_contains( (string) $image[0]->getAttribute( 'src' ), "{$tag}-banner" ), "{$L} SSC-06: the collection's banner image opens its page (" . ( $image ? $image[0]->getAttribute( 'src' ) : 'none' ) . ')' );
			$check( array() !== t114_find( $body, '//*[' . t114_class( 'mizzey-term__tag' ) . ']' ), "{$L}: the tag that says the team chose these, as drawn" );
			$cards = t114_cards( $body );
			$check( $cards === $order, "{$L} SSC-06, MER-03: the products in the staff's order, the positioned ones first (" . implode( ', ', array_map( static fn ( $n ) => substr( $n, 9 ), $cards ) ) . ')' );
			$groups = array_map( static fn ( \DOMElement $d ): string => $d->getAttribute( 'data-group' ), t114_find( $body, '//*[' . t114_class( 'mizzey-filters' ) . ']//*[' . t114_class( 'mizzey-filter' ) . ']' ) );
			$check( in_array( 'categories', $groups, true ) && in_array( 'brands', $groups, true ) && in_array( 'price', $groups, true ), "{$L}: the collection keeps the same filters as a category (" . implode( ', ', $groups ) . ')' );
			$check( array() === t114_find( $body, '//*[' . t114_class( 'mizzey-listing__cats' ) . ']' ), "{$L}: no category chips on a collection, as drawn" );
			$crumbs = t114_find( $body, '//nav[' . t114_class( 'woocommerce-breadcrumb' ) . ']' );
			$check( 1 === count( $crumbs ) && str_contains( $crumbs[0]->textContent, 'en' === $l ? 'Collections' : 'المجموعات' ), "{$L}: the breadcrumb reads Home / Collections / the collection (" . ( $crumbs ? trim( preg_replace( '/\s+/u', ' ', $crumbs[0]->textContent ) ) : 'none' ) . ')' );
		}
		// A shopper's sorting is left as it is (specs/061 AC-2).
		list( , $body ) = t114_get( add_query_arg( 'orderby', 'price-desc', $url['collection']['en'] ) );
		$check( array_slice( t114_cards( $body ), 0, 2 ) === array( "{$tag} Hotel", "{$tag} Golf" ), 'MER-03: a price sorting the shopper chooses is price order, not the staff\'s' );

		// ---- The brand pages -------------------------------------------------------------------------------------------
		foreach ( array( 'en', 'ar' ) as $l ) {
			$L = strtoupper( $l );
			list( $code, $body ) = t114_get( $url['calmora'][ $l ] );
			$check( 200 === $code && array() !== t114_find( $body, '//*[' . t114_class( 'mizzey-listing' ) . ' and ' . t114_class( 'mizzey-listing--brand' ) . ']' ), "{$L} IA-05: the brand page is the designed listing (status {$code})" );
			$title = t114_find( $body, '//h1[' . t114_class( 'mizzey-term__title' ) . ']' );
			$check( 1 === count( $title ) && trim( $title[0]->textContent ) === $calmora['name'][ $l ], "{$L} SSC-05: the brand's own name is its heading" );
			$check( storefront_shows( $body, $calmora['desc'][ $l ] ), "{$L} SSC-05: the brand's own text in this language" );
			$logo_img = t114_find( $body, '//*[' . t114_class( 'mizzey-term__logo' ) . ']//img' );
			$check( 1 === count( $logo_img ) && str_contains( (string) $logo_img[0]->getAttribute( 'src' ), "{$tag}-logo" ) && ( 'en' === $l ? "{$tag}-logo" : $alt_ar ) === $logo_img[0]->getAttribute( 'alt' ), "{$L} SSC-05: the brand's logo sits in the white tile, with the alternative text of this language (" . ( $logo_img ? $logo_img[0]->getAttribute( 'alt' ) : 'none' ) . ')' );
			if ( $logo_img ) {
				// Whole: the file offered is an uncropped size, 3 to 1 like the wordmark, at 1x and 2x.
				$dirs  = wp_get_upload_dir();
				$file  = $dirs['basedir'] . substr( (string) wp_parse_url( (string) $logo_img[0]->getAttribute( 'src' ), PHP_URL_PATH ), strlen( (string) wp_parse_url( $dirs['baseurl'], PHP_URL_PATH ) ) );
				$size  = is_file( $file ) ? getimagesize( $file ) : false;
				$ratio = $size ? round( $size[0] / $size[1], 2 ) : 0;
				$check( 3.0 === $ratio && 1 === preg_match( '/ 1x, .+ 2x$/', (string) $logo_img[0]->getAttribute( 'srcset' ) ), "{$L}: a 1200 by 400 wordmark is offered whole (its file {$ratio} to 1), at 1x and 2x (" . $logo_img[0]->getAttribute( 'srcset' ) . ')' );
			}
			$cards = t114_cards( $body );
			sort( $cards );
			$check( $cards === array( "{$tag} Alpha", "{$tag} Delta", "{$tag} Juliet" ), "{$L} IA-05: the brand's products and no others (" . implode( ', ', $cards ) . ')' );
			$groups = array_map( static fn ( \DOMElement $d ): string => $d->getAttribute( 'data-group' ), t114_find( $body, '//*[' . t114_class( 'mizzey-filters' ) . ']//*[' . t114_class( 'mizzey-filter' ) . ']' ) );
			$check( ! in_array( 'brands', $groups, true ) && in_array( 'categories', $groups, true ) && in_array( 'price', $groups, true ), "{$L}: the usual filters, Brand itself left out (" . implode( ', ', $groups ) . ')' );
			$back = t114_find( $body, '//nav[' . t114_class( 'woocommerce-breadcrumb' ) . ']//a[@href="' . $url['index'][ $l ] . '"]' );
			$check( 1 === count( $back ), "{$L}: the breadcrumb's Brands leads to the brands index ({$url['index'][ $l ]})" );

			list( , $body ) = t114_get( $url['sunbridge'][ $l ] );
			$initials = t114_find( $body, '//*[' . t114_class( 'mizzey-term__initials' ) . ']' );
			$check( 1 === count( $initials ) && trim( $initials[0]->textContent ) === t114_initials( $sunbridge['name'][ $l ] ), "{$L}: a brand with no logo shows its initials on the tint, never a made-up mark (" . ( $initials ? trim( $initials[0]->textContent ) : 'none' ) . ')' );
			// The text is printed whole; the script decides "Read more" (the browser checks it).
			$more = t114_find( $body, '//button[' . t114_class( 'mizzey-term__more' ) . ' and @hidden]' );
			$check( 1 === count( $more ) && storefront_shows( $body, $sunbridge['desc'][ $l ] ), "{$L}: a long text is printed whole, its \"Read more\" hidden until the script finds it runs over two lines" );

			list( , $body ) = t114_get( $url['verda'][ $l ] );
			$check( storefront_shows( $body, 'en' === $l ? "No {$verda['name']['en']} products right now" : $verda['name']['ar'] ) && array() !== t114_find( $body, '//*[' . t114_class( 'mizzey-listing__empty--term' ) . ']' ), "{$L}: an empty brand says so plainly" );
			$similar = t114_find( $body, '//*[' . t114_class( 'mizzey-term__others' ) . ']//a' );
			$check( count( $similar ) > 0, "{$L}: an empty brand offers similar brands (" . count( $similar ) . ')' );
			$all = t114_find( $body, '//*[' . t114_class( 'mizzey-listing__empty--term' ) . ']//a[@href="' . $url['index'][ $l ] . '"]' );
			$check( 1 === count( $all ), "{$L}: an empty brand's way back is \"See all brands\", the index" );
			$check( array() === t114_find( $body, '//*[' . t114_class( 'mizzey-filters' ) . ']' ), "{$L}: no filters when there is nothing to filter" );

			list( , $body ) = t114_get( $url['restock'][ $l ] );
			$tiles = array_map( static fn ( \DOMElement $a ): string => trim( $a->textContent ), t114_find( $body, '//*[' . t114_class( 'mizzey-term__others' ) . ']//a' ) );
			// Other builders' collections share this database, so the check is that some are offered, never itself.
			$check( count( $tiles ) > 0 && count( $tiles ) <= 3 && ! in_array( $restock['name'][ $l ], $tiles, true ), "{$L}: an empty collection offers up to three other collections that have products (" . implode( ', ', $tiles ) . ')' );
			$check( array() === t114_find( $body, '//*[' . t114_class( 'mizzey-filters' ) . ']' ), "{$L}: an empty collection shows no filters" );
		}

		// ---- An empty page with nothing to offer drops the line that points to it (the theme's renderer) ---------------
		foreach ( array( 'components', 'icons', 'listing', 'term-pages' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		$view  = static fn ( array $t, string $tx ): array => array( 'term' => get_term( $t['en'], $tx ), 'name' => $t['name']['en'], 'others' => array() );
		$alone = \MizzeySite\Theme\TermPages\empty_page( $view( $verda, 'product_brand' ) );
		$check( ! str_contains( $alone, 'similar products' ) && str_contains( $alone, 'Please look again later.' ) && ! str_contains( $alone, 'sell out' ) && ! str_contains( $alone, 'mizzey-term__others' ) && 1 === substr_count( $alone, 'href="' . $url['index']['en'] . '"' ) && ! str_contains( $alone, 'mizzey-term__wide' ), 'an empty brand with no similar brand: the card without that line, and only "See all brands", at every width' );
		$alone = \MizzeySite\Theme\TermPages\empty_page( $view( $restock, $collections ) );
		$check( ! str_contains( $alone, 'collections are full' ) && str_contains( $alone, 'Please look again later.' ) && ! str_contains( $alone, 'restocking' ) && ! str_contains( $alone, 'mizzey-term__others' ), 'an empty collection with no other collection: the card without that line' );

		// ---- The index is matched from its address only ----------------------------------------------------------------
		foreach ( array( 'mizzey_brands', \MizzeySite\Storefront\BrandsIndex::VAR ) as $var ) {
			list( $code ) = t114_get( home_url( "/{$tag}-missing-page/?{$var}=1" ) );
			$check( 404 === $code, "a missing page asked with ?{$var}=1 stays a 404 ({$code})" );
		}

		// ---- Nothing one visitor's on these pages (the guest page cache, t121) ------------------------------------------
		$stamp = static fn ( string $html ): string => (string) preg_replace( array( '/"expires":"[^"]*"/', '/quantity_[0-9a-f]{13}/' ), array( '"expires":""', 'quantity_' ), $html );
		wp_set_current_user( 0 );
		$guest_nonces = array( 'storeNonce' => wp_create_nonce( 'wc_store_api' ), 'restNonce' => wp_create_nonce( 'wp_rest' ), 'nonce' => wp_create_nonce( 'wp_rest' ) );
		wp_set_current_user( $admin );
		foreach ( array( 'collection' => $url['collection']['en'], 'brand' => $url['calmora']['ar'], 'index' => $url['index']['en'] ) as $name => $address ) {
			$pages = array();
			foreach ( array( 'one', 'two' ) as $guest ) {
				$r       = wp_remote_get( $address, array( 'timeout' => 90, 'redirection' => 0, 'cookies' => array( 's7_guest' => $guest ) ) );
				storefront_refuse_shell( $address, (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_body( $r ) );
				$cookie  = wp_remote_retrieve_header( $r, 'set-cookie' );
				$pages[] = array( (string) wp_remote_retrieve_body( $r ), is_array( $cookie ) ? implode( ';', $cookie ) : (string) $cookie );
			}
			preg_match_all( '/"(storeNonce|restNonce|nonce)":"([a-f0-9]{10})"/', html_entity_decode( $pages[0][0], ENT_QUOTES ), $found, PREG_SET_ORDER );
			$wrong = array_filter( $found, static fn ( $m ) => $guest_nonces[ $m[1] ] !== $m[2] );
			$check( '' === $pages[0][1] && '' === $pages[1][1], "the {$name} page sets no cookie on a guest (" . ( $pages[0][1] ?: 'none' ) . ')' );
			$check( $stamp( $pages[0][0] ) === $stamp( $pages[1][0] ) && array() === $wrong && ! str_contains( $pages[0][0], 'signup_token' ), "the {$name} page prints nothing one visitor's: two guests get the same page, its nonces every session-less guest's" );
		}

		// ---- The brands index ------------------------------------------------------------------------------------------
		foreach ( array( 'en', 'ar' ) as $l ) {
			$L = strtoupper( $l );
			list( $code, $body ) = t114_get( $url['index'][ $l ] );
			$check( 200 === $code && array() !== t114_find( $body, '//*[' . t114_class( 'mizzey-brands-index' ) . ']' ), "{$L} IA-05: the brands index answers at the brand address word alone (status {$code})" );
			$check( storefront_shows( $body, 'en' === $l ? 'All brands' : 'كل العلامات التجارية' ), "{$L}: its heading, translated" );
			foreach ( array( $calmora, $sunbridge, $verda ) as $brand ) {
				$a = t114_find( $body, '//*[' . t114_class( 'mizzey-brands-index__group' ) . ']//a[normalize-space(.)="' . $brand['name'][ $l ] . '"]' );
				$check( 1 === count( $a ) && $a[0]->getAttribute( 'href' ) === $link( $brand[ $l ], 'product_brand', $l ), "{$L}: {$brand['name'][ $l ]} is listed and leads to its page" );
			}
			$letters = t114_find( $body, '//*[' . t114_class( 'mizzey-brands-index__letters' ) . ']//*[' . t114_class( 'mizzey-brands-index__letter' ) . ']' );
			$check( 27 === count( $letters ), "{$L}: the letters A to Z and # (" . count( $letters ) . ')' );
			$other = $url['index'][ 'en' === $l ? 'ar' : 'en' ];
			$check( array() !== t114_find( $body, '//header//a[starts-with(@href, "' . $other . '?")]' ), "{$L}: the language switcher leads to the other language's index ({$other})" );
		}

		// ---- In the browser -------------------------------------------------------------------------------------------
		$result = t114_browser(
			array(
				'tag'      => $tag,
				'url'      => $url,
				'order'    => $order,
				'names'    => array( 'collection' => $morning['name'], 'calmora' => $calmora['name'], 'sunbridge' => $sunbridge['name'], 'verda' => $verda['name'] ),
				'initials' => array( 'en' => t114_initials( $sunbridge['name']['en'] ), 'ar' => t114_initials( $sunbridge['name']['ar'] ) ),
				'shots'    => getenv( 'MIZZEY_SHOTS' ) ? (string) getenv( 'MIZZEY_SHOTS' ) : '',
			)
		);
		$check( empty( $result['error'] ), 'the browser ran' . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 2000 ) ) );
		foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
			$check( true === $row['ok'], (string) $row['what'] );
		}
		$check( count( (array) ( $result['checks'] ?? array() ) ) >= 60, 'the browser made every check (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );

		return $ok;
	}
);
