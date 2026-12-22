<?php
/**
 * t115, spec 066 slice 8: search, as the boards draw it (AC-10; SRCH-03, SRCH-04, SRCH-05, SRCH-06, SRCH-06a, PLP-15).
 *
 * Over a fixture named "s8-" and removed when the scenario ends: two categories and a brand, each with its Arabic
 * translation; six products with their Arabic records (one whose name holds another's SKU, one out of stock); and the
 * staff's synonym list with the specs/058 groups (an Arabic variant and a Franco-Arabic spelling of lipstick, and of
 * cream), restored afterwards.
 *
 * On the server, through the requests a browser makes:
 *
 * - the results page is the designed listing of slice 6 with the query in its title (fails on WooCommerce's native
 *   search template), keeps the result count t97 and t98 read, and carries the full filter set;
 * - a filter sent without JavaScript keeps the query; the drawer's count is the server's answer for the query and the
 *   chosen filters together;
 * - an exact SKU leads the results (PLP-15); a spelling on the staff's list reaches its products, in each language,
 *   and the page says which forms it read;
 * - a search with no result is the zero-result page with its alternatives;
 * - the page never carries the suggestions: they come from the REST route after the page loads; the header's field
 *   holds the search and its clear control (both without JavaScript);
 * - the completions (rule 1 of the coordinator's ruling of 26 November 2026, specs/058 AC-5 as widened): phrases of
 *   product names, category and brand names and list forms that start with what was typed, ranked by the products in
 *   stock each finds, five at most, never one that finds none in stock; in Arabic too;
 * - the popular searches (rule 2): the most searched terms that found results in the last 30 days, per language,
 *   never a term that found nothing or one searched before then, and only a term in the store's own words, whatever
 *   the count of any other (the coordinator's correction of 29 November 2026);
 * - the close searches (rule 3): the completions of the longest leading part of a search that found nothing, then the
 *   popular searches; a misspelling one letter away that the list does not name finds nothing, with no correction line;
 * - the suggestion route is read only, bounded and limited per visitor: past the limit it answers an empty list.
 *
 * In Chromium and WebKit (mizzey-site/tests/browser/search.cjs), at 390 and 1440, in English and Arabic: the
 * suggestion panel while typing (debounced, the i-dot loader while it waits), its keyboard use, no suggestions, the
 * phone's full-screen overlay with Cancel, the results with a filter applied, the zero-result page, an exact SKU
 * first and the listed spellings; and the board's numbers.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Search\Completions;
use MizzeySite\Search\Normalise;
use MizzeySite\Search\PopularSearches;
use MizzeySite\Search\ProductSearch;
use MizzeySite\Search\SearchIndex;
use MizzeySite\Search\Synonyms;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Storefront\SearchSuggestions;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** Run the browser script on a plan. @return array<string,mixed> */
function t115_browser( array $plan ): array {
	$file = wp_tempnam( 't115-plan' );
	file_put_contents( $file, wp_json_encode( $plan, JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = array();
	$code = 0;
	exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/search.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	wp_delete_file( $file );
	$json = json_decode( (string) end( $out ), true );
	return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
}

/** GET a storefront address as a visitor; the status, the body and the Location header. @return array{0:int,1:string,2:string} */
function t115_get( string $url ): array {
	$r    = wp_remote_get( $url, array( 'timeout' => 90, 'redirection' => 0 ) );
	$code = (int) wp_remote_retrieve_response_code( $r );
	$body = (string) wp_remote_retrieve_body( $r );
	if ( 200 === $code ) {
		storefront_refuse_shell( $url, $code, $body );
	}
	return array( $code, $body, (string) wp_remote_retrieve_header( $r, 'location' ) );
}

/** The search address of the store in a language. */
function t115_search( string $query, string $lang, array $more = array() ): string {
	$home = 'ar' === $lang ? (string) apply_filters( 'wpml_permalink', home_url( '/' ), 'ar' ) : home_url( '/' );
	return add_query_arg( array_map( 'rawurlencode', array( 's' => $query, 'post_type' => 'product' ) + $more ), $home );
}

/** The names of the product cards a results page lists, in order. @return list<string> */
function t115_cards( string $body ): array {
	preg_match_all( '#class="mizzey-card__name"[^>]*>\s*<a[^>]*>(.*?)</a>#s', $body, $m );
	return array_map( static fn ( string $n ): string => trim( html_entity_decode( wp_strip_all_tags( $n ), ENT_QUOTES, 'UTF-8' ) ), $m[1] );
}

/** Whether two lists hold the same names, in any order. */
function t115_sameset( array $a, array $b ): bool {
	sort( $a );
	sort( $b );
	return $a === $b;
}

run(
	new Scenario( 't115-search', 'AC-10 (slice 8): the search panel, the results page with the full filter set and the zero-result page, in both languages' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		// One word no other record has, so every search is narrowed to this run; the records are named s8-...
		$word = 's8' . strtolower( wp_generate_password( 5, false, false ) );
		$tag  = 's8-' . substr( $word, 2 );
		SearchIndex::install();
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		wp_set_current_user( $admin );
		do_action( 'wpml_switch_language', 'en' );

		// ---- The staff's list, as specs/058's fixture writes it -----------------------------------------------------
		$kept = get_option( Synonyms::OPTION, null );
		$s->on_finish(
			static function () use ( $kept ): void {
				null === $kept ? delete_option( Synonyms::OPTION ) : update_option( Synonyms::OPTION, $kept, false );
				Synonyms::forget();
			}
		);
		Synonyms::store( "lipstick, lip stick, روج, احمر شفاه, ahmar shafayef, lipstik\ncream, كريم, krem" );

		// ---- Terms, each with its Arabic translation ------------------------------------------------------------------
		$terms = array();
		$s->on_finish( static function () use ( &$terms ): void { foreach ( array_reverse( $terms ) as $t ) { wp_delete_term( $t[0], $t[1] ); } } );
		$make_term = static function ( string $taxonomy, string $en, string $ar ) use ( &$terms, $tag ): array {
			do_action( 'wpml_switch_language', 'en' );
			$m = wp_insert_term( $en, $taxonomy, array( 'slug' => sanitize_title( $en ) ) );
			if ( is_wp_error( $m ) ) {
				throw new \RuntimeException( "The term {$en} could not be made: " . $m->get_error_message() );
			}
			$id   = (int) $m['term_id'];
			$trid = apply_filters( 'wpml_element_trid', null, (int) get_term( $id, $taxonomy )->term_taxonomy_id, 'tax_' . $taxonomy );
			do_action( 'wpml_switch_language', 'ar' );
			$a = wp_insert_term( $ar, $taxonomy, array( 'slug' => sanitize_title( $en ) . '-ar' ) );
			if ( is_wp_error( $a ) ) {
				throw new \RuntimeException( "The term {$ar} could not be made: " . $a->get_error_message() );
			}
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( (int) $a['term_id'], $taxonomy )->term_taxonomy_id, 'element_type' => 'tax_' . $taxonomy, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			$terms[] = array( $id, $taxonomy );
			$terms[] = array( (int) $a['term_id'], $taxonomy );
			return array( 'en' => $id, 'ar' => (int) $a['term_id'], 'slug' => array( 'en' => sanitize_title( $en ), 'ar' => sanitize_title( $en ) . '-ar' ), 'name' => array( 'en' => $en, 'ar' => $ar ) );
		};
		$hair   = $make_term( 'product_cat', "{$word} Haircare", "{$word} العناية بالشعر" );
		$skin   = $make_term( 'product_cat', "{$word} Skincare", "{$word} العناية بالبشرة" );
		$brands = taxonomy_exists( 'product_brand' );
		$lumina = $brands ? $make_term( 'product_brand', "{$word} Lumina", "{$word} لومينا" ) : null;

		// ---- Six products, each with its Arabic record ----------------------------------------------------------------
		$sku  = strtoupper( $word );
		$rows = array(
			// name, Arabic name, SKU, price, category, brand, stock
			array( 'Matte Lipstick', 'أحمر شفاه مطفي', "{$sku}-LS1", 300, $skin, $lumina, 'instock' ),
			array( 'Night Serum', 'سيروم ليلي', "{$sku}-SR1", 500, $skin, null, 'instock' ),
			array( "Hair Oil {$sku}-SR1X", "زيت شعر {$sku}-SR1X", "{$sku}-SR1X", 420, $hair, $lumina, 'instock' ),
			array( 'Ionic Hair Dryer', 'مجفف شعر أيوني', "{$sku}-HD1", 900, $hair, $lumina, 'instock' ),
			array( 'Day Cream', 'كريم نهاري', "{$sku}-DC1", 250, $skin, $lumina, 'instock' ),
			array( 'Hand Cream', 'كريم يدين', "{$sku}-HC1", 150, $skin, null, 'outofstock' ),
		);
		$products = array();
		foreach ( $rows as $i => list( $name, $arabic, $code, $price, $category, $brand, $stock ) ) {
			do_action( 'wpml_switch_language', 'en' );
			$p = $s->simple_product( "{$word} {$name}", number_format( $price, 2, '.', '' ), null );
			$p->set_sku( $code );
			$p->set_category_ids( array( $category['en'] ) );
			$p->set_stock_status( $stock );
			$p->set_date_created( gmdate( 'Y-m-d H:i:s', strtotime( '2026-02-01 10:00:00' ) + $i * DAY_IN_SECONDS ) );
			$p->save();
			if ( $brand ) {
				wp_set_object_terms( $p->get_id(), array( $brand['en'] ), 'product_brand' );
			}
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $ar );
			// The Arabic record as the client writes it: its own Arabic name, no longer a duplicate.
			wp_update_post( array( 'ID' => $ar, 'post_title' => "{$word} {$arabic}" ) );
			delete_post_meta( $ar, '_icl_lang_duplicate_of' );
			do_action( 'wpml_switch_language', 'ar' );
			$q = wc_get_product( $ar );
			if ( $q ) {
				$q->set_category_ids( array( $category['ar'] ) );
				$q->set_stock_status( $stock );
				$q->save();
				wp_set_object_terms( $ar, $brand ? array( $brand['ar'] ) : array(), 'product_brand' );
				// Indexed in its own language, as a save in the Arabic admin does: WPML gives the terms of that language.
				SearchIndex::index( wc_get_product( $ar ) );
			}
			do_action( 'wpml_switch_language', 'en' );
			SearchIndex::index( wc_get_product( $p->get_id() ) );
			$products[] = array(
				'name'    => "{$word} {$name}",
				'ar'      => "{$word} {$arabic}",
				'sku'     => $code,
				'price'   => $price,
				'brand'   => null !== $brand,
				'instock' => 'instock' === $stock,
				'url'     => (string) get_permalink( $p->get_id() ),
			);
		}
		wc_delete_product_transients();
		foreach ( array( 'product_cat', 'product_brand' ) as $tx ) {
			if ( taxonomy_exists( $tx ) ) {
				wc_change_term_counts( get_terms( array( 'taxonomy' => $tx, 'hide_empty' => false, 'fields' => 'ids' ) ), $tx );
			}
		}
		_wc_term_recount( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) ), get_taxonomy( 'product_cat' ), true, false );
		wp_cache_flush();
		$s->note( '      fixture ' . $tag . ' word ' . $word );

		// ---- On the server --------------------------------------------------------------------------------------------
		list( $code, $body ) = t115_get( t115_search( "{$word} hair", 'en' ) );
		$cards = t115_cards( $body );
		$check( 200 === $code && str_contains( $body, 'mizzey-listing' ) && str_contains( $body, 'mizzey-search' ), 'SRCH-04 the results page is the designed listing (status ' . $code . ')' );
		$check( 1 === preg_match( '#<h1[^>]*class="mizzey-listing__title"[^>]*>.{0,80}' . preg_quote( esc_html( "{$word} hair" ), '#' ) . '#us', $body ), 'SRCH-04 its title carries the query' );
		$check( 1 === preg_match( '/woocommerce-result-count/', $body ) && t115_sameset( $cards, array( "{$word} Hair Oil {$sku}-SR1X", "{$word} Ionic Hair Dryer" ) ), 'SRCH-04 it keeps the result count t97 and t98 read, and lists the matches (' . wp_json_encode( $cards ) . ')' );
		$check( str_contains( $body, 'data-group="categories"' ) && ( ! $brands || str_contains( $body, 'data-group="brands"' ) ) && str_contains( $body, 'data-group="price"' ) && str_contains( $body, 'data-group="availability"' ) && str_contains( $body, 'id="mizzey-sort"' ), 'SRCH-04 the full filter set: category, brand, price, availability, and the sort' );
		$check( 1 === preg_match( '#data-value="relevance"[^>]*aria-selected="true"|aria-selected="true"[^>]*data-value="relevance"#', $body ), 'PLP-15 the sort starts at Relevance' );
		$check( ! str_contains( $body, 'mizzey/v1/search/suggest?q=' ) && ! str_contains( $body, 'mizzey-suggest__option' ), 'SRCH-03 the page carries no suggestion: they come from the REST route after it loads' );
		$check( 1 === preg_match( '#<input class="mizzey-header__search-input"[^>]*value="' . preg_quote( esc_attr( "{$word} hair" ), '#' ) . '"#', $body ) && 1 === preg_match( '#<button type="button" class="mizzey-header__search-clear" aria-label="[^"]+">#', $body ), 'C1-Search-Phone 1 the header\'s field holds the search and shows its clear control, without JavaScript' );
		list( , $home ) = t115_get( home_url( '/' ) );
		$check( 1 === preg_match( '#<button type="button" class="mizzey-header__search-clear" aria-label="[^"]+" hidden>#', $home ) && 0 === preg_match( '#<input class="mizzey-header__search-input"[^>]*value=#', $home ), 'a page that is not a search (and may be in the page cache) carries an empty field and a hidden clear control' );

		// In stock, but hidden from search: never read, never counted.
		$hidden = $s->simple_product( "{$word} Zinc Secret", '100.00', null );
		$hidden->set_catalog_visibility( 'hidden' );
		$hidden->set_stock_status( 'instock' );
		$hidden->save();
		SearchIndex::index( wc_get_product( $hidden->get_id() ) );

		// ---- Rule 1: the completions -----------------------------------------------------------------------------------
		$suggest = static function ( string $q, string $lang ): array {
			$base = 'ar' === $lang ? (string) apply_filters( 'wpml_permalink', home_url( '/' ), 'ar' ) . 'wp-json/mizzey/v1/search/suggest' : rest_url( 'mizzey/v1/search/suggest' );
			$r    = wp_remote_get( $base . '?' . http_build_query( array( 'q' => $q ) ), array( 'timeout' => 90 ) ); // storefront-guard: exempt, REST JSON.
			return (array) json_decode( (string) wp_remote_retrieve_body( $r ), true );
		};
		$completed = static fn ( array $a ): array => array_column( (array) ( $a['completions'] ?? array() ), 'term' );
		$starts = static fn ( array $list, string $typed ): bool => array() !== $list && array() === array_filter( $list, static fn ( string $t ): bool => ! str_starts_with( Normalise::text( $t ), Normalise::text( $typed ) ) );
		$hai = $completed( $suggest( "{$word} hai", 'en' ) );
		$check( t115_sameset( array_slice( $hai, 0, 2 ), array( "{$word} hair", "{$word} haircare" ) ) && "{$word} hair oil" === ( $hai[2] ?? '' ) && count( $hai ) <= 5 && $starts( $hai, "{$word} hai" ), 'SRCH-03 rule 1: "hai" completes to what finds two products in stock (a product phrase, the category) before what finds one, each starting with the words typed, five at most (' . wp_json_encode( $hai ) . ')' );
		$ion = $completed( $suggest( "{$word} ion", 'en' ) );
		$check( in_array( "{$word} ionic hair", $ion, true ) && in_array( "{$word} ionic hair dryer", $ion, true ) && $starts( $ion, "{$word} ion" ), 'SRCH-03 rule 1: a match only a product name holds completes from that name, two to four words, cut at a word (' . wp_json_encode( $ion ) . ')' );
		$han = $completed( $suggest( "{$word} han", 'en' ) );
		$check( array() === $han, 'SRCH-03 rule 1: a completion that finds nothing in stock is never offered (the hand cream is sold out) (' . wp_json_encode( $han ) . ')' );
		$list = array_merge( $completed( $suggest( 'ahmar sha', 'en' ) ), $completed( $suggest( 'lipsti', 'en' ) ) );
		$check( ! in_array( 'ahmar shafayef', $list, true ) && ! in_array( 'lipstik', $list, true ) && in_array( 'lipstick', $list, true ), 'SRCH-03, SRCH-06 rule 1: of a group on the staff\'s list the first form completes, never the others (' . wp_json_encode( $list ) . ')' );
		$ar = $completed( $suggest( "{$word} العناية بالش", 'ar' ) );
		$check( array( "{$word} العناية بالشعر" ) === array_slice( $ar, 0, 1 ) && $starts( $ar, "{$word} العناية بالش" ), 'SRCH-03, SRCH-06a rule 1: in Arabic, the store\'s own Arabic words complete (' . wp_json_encode( $ar, JSON_UNESCAPED_UNICODE ) . ')' );

		$last = $completed( $suggest( "{$sku}-SR1", 'en' ) );
		$check( array() === $last, 'SRCH-03 rule 1: the last word of a product\'s name alone is no completion, two words are the fewest (' . wp_json_encode( $last ) . ')' );
		$brand_word = $completed( $suggest( 'lumin', 'en' ) );
		$form_word  = $completed( $suggest( 'crea', 'en' ) );
		$check( ( ! $brands || in_array( 'lumina', $brand_word, true ) ) && in_array( 'cream', $form_word, true ), 'SRCH-03 rule 1: one word of a brand\'s name, and a group\'s first form of one word, stay (' . wp_json_encode( array( $brand_word, $form_word ) ) . ')' );

		$zinc = $suggest( "{$word} zin", 'en' );
		$check( array() === $completed( $zinc ), 'SRCH-03 rule 1: a product hidden from search is never completed (' . wp_json_encode( $completed( $zinc ) ) . ')' );

		// ---- SRCH-06a: the words of either language, shown in the store's (specs/058 AC-8) -------------------------------
		$both = array(
			'en' => array( "{$word} شعر", array( "{$word} Hair Oil {$sku}-SR1X", "{$word} Ionic Hair Dryer" ), "{$word} مجفف hair", "{$word} Ionic Hair Dryer", "{$word} مجفف شعر" ),
			'ar' => array( "{$word} hair", array( "{$word} زيت شعر {$sku}-SR1X", "{$word} مجفف شعر أيوني" ), "{$word} ionic شعر", "{$word} مجفف شعر أيوني", "{$word} ionic hair" ),
		);
		foreach ( $both as $l => list( $query, $names, $mixed, $one_name, $completion ) ) {
			list( $code, $body ) = t115_get( t115_search( $query, $l ) );
			$check( 200 === $code && t115_sameset( t115_cards( $body ), $names ) && str_contains( $body, 'woocommerce-result-count' ) && ! str_contains( $body, 'mizzey-search__none' ), "SRCH-06a, SRCH-04 {$l}: a word of the other language lists its products in the store's language (" . wp_json_encode( t115_cards( $body ), JSON_UNESCAPED_UNICODE ) . ')' );
			if ( $lumina ) {
				list( , $json ) = t115_get( t115_search( $query, $l, array( 'brands' => $lumina['slug'][ $l ], 'mizzey_count' => '1' ) ) );
				$check( 2 === (int) ( json_decode( $json, true )['count'] ?? -1 ), "SRCH-06a, SRCH-04 {$l}: the filters count it too (" . substr( $json, 0, 120 ) . ')' );
			}
			$names_of = static fn ( array $a, string $k ): array => array_column( (array) ( $a[ $k ] ?? array() ), 'name' );
			$asked    = $suggest( $mixed, $l );
			$check( array( $one_name ) === $names_of( $asked, 'products' ) && null === ( $asked['popular'] ?? null ), "SRCH-06a, SRCH-03 {$l}: a question in both languages suggests the record of the store's (" . wp_json_encode( $names_of( $asked, 'products' ), JSON_UNESCAPED_UNICODE ) . ')' );
			$half = 'en' === $l ? "{$word} مجف" : "{$word} ion";
			$done = $completed( $suggest( $half, $l ) );
			$check( in_array( $completion, $done, true ) && $starts( $done, $half ), "SRCH-06a, SRCH-03 {$l}: what was typed goes on in its language (" . wp_json_encode( $done, JSON_UNESCAPED_UNICODE ) . ')' );
			if ( $lumina ) {
				$check( in_array( $lumina['name'][ $l ], $names_of( $suggest( $lumina['name'][ 'en' === $l ? 'ar' : 'en' ], $l ), 'terms' ), true ), "SRCH-06a, SRCH-03 {$l}: a brand is suggested by its name in the other language, shown in the store's" );
			}
		}

		// ---- Rule 2: the popular searches ------------------------------------------------------------------------------
		global $wpdb;
		$log = static function ( string $term, string $lang, int $results, int $times, int $days_ago ) use ( $wpdb ): void {
			for ( $i = 0; $i < $times; $i++ ) {
				$wpdb->insert( ProductSearch::logTable(), array( 'term' => $term, 'normalised' => Normalise::text( $term ), 'language' => $lang, 'results' => $results, 'searched_at' => time() - $days_ago * DAY_IN_SECONDS - $i ), array( '%s', '%s', '%s', '%d', '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		};
		$s->on_finish( static function () use ( $wpdb, $word ): void {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ProductSearch::logTable() . ' WHERE normalised LIKE %s', '%' . $wpdb->esc_like( $word ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} );
		$forget = static function (): void {
			foreach ( array( 'en', 'ar' ) as $l ) {
				delete_transient( PopularSearches::CACHE . $l );
			}
		};
		$s->on_finish( $forget );
		$forget();
		// In the store's words, the first written by its guest in his own way (shown as the store writes it).
		$one = array( 'en' => "{$word} hair oil", 'ar' => "{$word} سيروم ليلي" );
		$two = "{$word} haircare";
		$log( strtoupper( $word ) . ' HAIR -- oil !!', 'en', 3, 900, 1 );
		$log( "{$word} night serum", 'en', 2, 800, 2 );
		$log( $two, 'en', 2, 700, 2 );
		$log( "{$word} day cream", 'en', 2, 990, 40 );
		$log( "{$word} matte lipstick", 'en', 0, 950, 1 );
		$log( $one['ar'], 'ar', 4, 900, 1 );
		$log( "{$word} العناية بالبشرة", 'ar', 4, 800, 1 );
		// Not in the store's words, or of products nobody may buy or find: never printed, whatever their counts.
		$private = array(
			'en' => array( "{$word} sara ahmed 01012345678", "{$word} hair oil for sara", "{$word} serum", "{$word} hair dryer", "air oil {$sku}", "{$word} zinc secret", "{$word} hand cream", "{$sku}-SR1X" ),
			'ar' => array( "{$word} سارة احمد 01012345678", "{$word} سيروم ليلي لسارة", "{$word} ليلي", "{$word} night serum", "{$word} كريم يدين" ),
		);
		foreach ( $private as $l => $private_terms ) {
			foreach ( $private_terms as $i => $term ) {
				$log( $term, $l, 5, 980 - $i, 1 );
			}
		}
		$not_printed = static function ( array $list, string $l ) use ( $private ): bool {
			return array() === array_intersect( array_map( array( Normalise::class, 'text' ), $list ), array_map( array( Normalise::class, 'text' ), $private[ $l ] ) );
		};
		$popular = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
		$check( array( $one['en'], "{$word} night serum", $two ) === array_slice( $popular, 0, 3 ) && ! in_array( "{$word} matte lipstick", $popular, true ) && ! in_array( "{$word} day cream", $popular, true ) && count( $popular ) <= 4, 'SRCH-05 rule 2: nothing matches, so the most searched terms in the store\'s own words (product phrases, a category) that found results in 30 days are offered, as the store writes them, never one that found nothing or an older one (' . wp_json_encode( $popular ) . ')' );
		$check( $not_printed( $popular, 'en' ), 'SRCH-05 rule 2, privacy: a searched term that is not in the store\'s words is never offered, whatever its count and though it found results: a name and a telephone number, words added to a product\'s, words that are not together in a name, a piece of a word, a hidden or a sold-out product' );
		$popular_ar = array_column( (array) ( $suggest( "{$word} xqzt", 'ar' )['popular'] ?? array() ), 'label' );
		$check( array( $one['ar'], "{$word} العناية بالبشرة" ) === array_slice( $popular_ar, 0, 2 ) && ! in_array( $one['en'], $popular_ar, true ), 'SRCH-05 rule 2: the Arabic store offers its own language\'s searches (' . wp_json_encode( $popular_ar, JSON_UNESCAPED_UNICODE ) . ')' );
		$check( $not_printed( $popular_ar, 'ar' ), 'SRCH-05 rule 2, privacy: in Arabic too, and a term of the other language\'s names only is not offered' );
		$staff_list = (string) get_option( Synonyms::OPTION, '' );
		Synonyms::store( $staff_list . "\n{$word} serum, {$word} night serum, {$word} سيروم" );
		$forget();
		$listed = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
		$check( "{$word} serum" === ( $listed[0] ?? '' ) && array() === array_intersect( $listed, array_diff( $private['en'], array( "{$word} serum" ) ) ), 'SRCH-05, SRCH-07 rule 2: the same term, once a form on the staff\'s list, is in the store\'s words and is offered (' . wp_json_encode( $listed ) . ')' );
		Synonyms::store( $staff_list );
		$unlisted = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
		wp_cache_flush(); // The counted terms were kept by another request.
		$check( is_array( get_transient( PopularSearches::CACHE . 'en' ) ) && ! in_array( "{$word} serum", $unlisted, true ) && $one['en'] === ( $unlisted[0] ?? '' ), 'SRCH-05 rule 2: a form taken off the staff\'s list is no longer offered at once, though the counted terms are kept (' . wp_json_encode( $unlisted ) . ')' );
		$forget();
		$suggest( "{$word} xqzt", 'en' ); // Counts the terms and keeps them.
		$serum_id = (int) url_to_postid( $products[1]['url'] );
		$status   = static function ( string $to ) use ( $wpdb, $serum_id ): void {
			$wpdb->update( $wpdb->posts, array( 'post_status' => $to ), array( 'ID' => $serum_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $serum_id );
		};
		foreach ( array( 'private', 'draft' ) as $to ) {
			$status( $to );
			$gone = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
			$check( ! in_array( "{$word} night serum", $gone, true ) && $one['en'] === ( $gone[0] ?? '' ), "SRCH-05 rule 2: the words of a product made {$to} are no longer offered at once, though the counted terms are kept (" . wp_json_encode( $gone ) . ')' );
			$status( 'publish' );
		}
		wp_set_object_terms( $serum_id, array( 'exclude-from-search' ), 'product_visibility', true );
		$gone = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
		$check( ! in_array( "{$word} night serum", $gone, true ) && $one['en'] === ( $gone[0] ?? '' ), 'SRCH-05 rule 2: nor are those of a product hidden from search (' . wp_json_encode( $gone ) . ')' );
		wp_remove_object_terms( $serum_id, array( 'exclude-from-search' ), 'product_visibility' );
		$back = array_column( (array) ( $suggest( "{$word} xqzt", 'en' )['popular'] ?? array() ), 'label' );
		$check( "{$word} night serum" === ( $back[1] ?? '' ), 'SRCH-05 rule 2: and they come back with it (' . wp_json_encode( $back ) . ')' );
		$forget();
		$quiet = $suggest( "{$word} hai", 'en' );
		$check( null === ( $quiet['popular'] ?? null ), 'SRCH-05 rule 2: popular searches only when nothing matches' );

		// ---- Rule 3: the close searches, and no typo tolerance -----------------------------------------------------------
		$closest = static function ( string $body ): array {
			preg_match( '#<ul class="mizzey-search__close-list".*?</ul>#s', $body, $ul );
			preg_match_all( '#<a [^>]*href="([^"]+)"[^>]*>(.*?)</a>#s', $ul[0] ?? '', $m, PREG_SET_ORDER );
			return array_map( static function ( array $a ): array {
				parse_str( (string) wp_parse_url( html_entity_decode( $a[1] ), PHP_URL_QUERY ), $q );
				return array( html_entity_decode( wp_strip_all_tags( $a[2] ), ENT_QUOTES ), (string) ( $q['s'] ?? '' ) );
			}, $m );
		};
		list( , $body ) = t115_get( t115_search( "{$word} haircarz", 'en' ) );
		$near = $closest( $body );
		$check( array( "{$word} haircare", "{$word} haircare" ) === ( $near[0] ?? null ) && $one['en'] === ( $near[1][0] ?? '' ) && "{$word} night serum" === ( $near[2][0] ?? '' ) && count( $near ) <= 4 && $not_printed( array_column( $near, 0 ), 'en' ) && ! str_contains( $body, '01012345678' ), 'SRCH-05 rule 3: the completions of the longest leading part that has any, each searching itself, then the popular searches, four at most (' . wp_json_encode( $near ) . ')' );
		list( , $body ) = t115_get( t115_search( "{$word} العناية بالشعق", 'ar' ) );
		$near = $closest( $body );
		$check( "{$word} العناية بالشعر" === ( $near[0][0] ?? '' ) && $one['ar'] === ( $near[1][0] ?? '' ) && $not_printed( array_column( $near, 0 ), 'ar' ) && ! str_contains( $body, '01012345678' ), 'SRCH-05, SRCH-06a rule 3: in Arabic too (' . wp_json_encode( $near, JSON_UNESCAPED_UNICODE ) . ')' );
		list( , $body ) = t115_get( t115_search( "q{$word}", 'en' ) );
		$near = $closest( $body );
		$check( array_slice( $popular, 0, 3 ) === array_slice( array_column( $near, 0 ), 0, 3 ), 'SRCH-05 rule 3: by prefix only: one letter before the words, and the store\'s own words are not guessed (' . wp_json_encode( $near ) . ')' );
		foreach ( array( array( 'en', "{$word} lipstck" ), array( 'en', "{$word} haircara" ), array( 'en', "{$word} serun" ), array( 'ar', "{$word} مجفق" ), array( 'ar', "{$word} سيروق" ) ) as list( $l, $typo ) ) {
			list( $code, $body, $location ) = t115_get( t115_search( $typo, $l ) );
			$check( 200 === $code && '' === $location && array() === t115_cards( $body ) && str_contains( $body, 'mizzey-search__none' ) && ! str_contains( $body, 'mizzey-search__also' ) && ! preg_match( '/Showing results for|Search instead for/', $body ), "SRCH-06 rule 4, specs/058 AC-3: \"{$typo}\", one letter away and not on the list, finds nothing and shows no correction line" );
		}

		// ---- The suggestion route: read only and bounded -------------------------------------------------------------------
		$route = rest_url( 'mizzey/v1/search/suggest' );
		$post  = wp_remote_post( $route, array( 'timeout' => 60, 'body' => array( 'q' => 'hair' ) ) );
		$check( 404 === (int) wp_remote_retrieve_response_code( $post ), 'SRCH-03 the suggestion route answers GET only' );
		$long = $suggest( "{$word} " . str_repeat( 'abc ', 300 ), 'en' );
		$check( mb_strlen( (string) ( $long['query'] ?? '' ) ) <= 100 && mb_strlen( (string) ( $long['query'] ?? '' ) ) > 2 && count( explode( ' ', (string) $long['query'] ) ) <= 8, 'SRCH-03 a long question is cut to 100 letters and eight words (' . mb_strlen( (string) ( $long['query'] ?? '' ) ) . ')' );
		$odd = $suggest( "zz' OR 1=1 -- %s %d %", 'en' );
		$check( array() === ( $odd['products'] ?? null ) && array() === $completed( $odd ), 'SRCH-03 a quote, a percent sign or a placeholder is only a letter of the question' );

		// The limit: a visitor past it gets the empty answer, never an error, and nothing that names him is kept.
		// This machine calls the site from either of its own addresses, so the one the question was counted under is used.
		$own     = array( '127.0.0.1' => SearchSuggestions::counter( '127.0.0.1' ), '::1' => SearchSuggestions::counter( '::1' ) );
		$counter = $own['127.0.0.1'];
		$s->on_finish( static function () use ( $own ): void {
			array_map( array( WindowCounter::class, 'forget' ), $own );
		} );
		$kept_row = static fn ( string $counter ): ?string => $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", WindowCounter::PREFIX . $counter ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		array_map( array( WindowCounter::class, 'forget' ), $own );
		$suggest( "{$word} hai", 'en' );
		$counter = null === $kept_row( $own['::1'] ) ? $own['127.0.0.1'] : $own['::1'];
		$check( 1 === preg_match( '/^1:\d+$/', (string) $kept_row( $counter ) ) && ! str_contains( $counter, '127.0.0.1' ) && ! str_contains( $counter, '::1' ) && SearchSuggestions::PER_WINDOW >= 2 * SearchSuggestions::WINDOW * 1000 / 200, 'SRCH-03 the limit: each question is counted under a keyed hash of the network address, a count and an end only; it is at least twice what the panel can ask without a pause (one each 200 ms)' );
		WindowCounter::write( $counter, SearchSuggestions::PER_WINDOW - 1, time() + SearchSuggestions::WINDOW );
		$last = $suggest( "{$word} hai", 'en' );
		$r    = wp_remote_get( $route . '?' . http_build_query( array( 'q' => "{$word} hai" ) ), array( 'timeout' => 60 ) ); // storefront-guard: exempt, REST JSON.
		$past = (array) json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$check( array() !== $completed( $last ) && 200 === (int) wp_remote_retrieve_response_code( $r ) && array() === ( $past['products'] ?? null ) && array() === ( $past['completions'] ?? null ) && array() === ( $past['terms'] ?? null ) && array_keys( $last ) === array_keys( $past ), 'SRCH-03 the limit: the last question within it is answered, the next gets an empty list with status 200 (' . wp_remote_retrieve_response_code( $r ) . ' ' . wp_json_encode( $past ) . ')' );
		WindowCounter::write( $counter, SearchSuggestions::PER_WINDOW, time() - 1 );
		$check( array() !== $completed( $suggest( "{$word} hai", 'en' ) ), 'SRCH-03 the limit: a new window answers again' );
		WindowCounter::forget( $counter );

		if ( $lumina ) {
			list( $code, $json ) = t115_get( t115_search( "{$word} cream", 'en', array( 'brands' => $lumina['slug']['en'], 'mizzey_count' => '1' ) ) );
			$count = json_decode( $json, true );
			$check( 200 === $code && 1 === (int) ( $count['count'] ?? -1 ), 'SRCH-04 the drawer\'s count is the server\'s answer for the query and the brand together: 1 (' . substr( $json, 0, 160 ) . ')' );
			$nojs = t115_search( "{$word} cream", 'en' ) . '&brands%5B%5D=' . rawurlencode( $lumina['slug']['en'] ) . '&mizzey_filters=1';
			list( $code, , $location ) = t115_get( $nojs );
			$check( in_array( $code, array( 301, 302, 303 ), true ) && str_contains( $location, 's=' ) && str_contains( $location, 'post_type=product' ) && str_contains( $location, 'brands=' . rawurlencode( $lumina['slug']['en'] ) ) && ! str_contains( $location, 'mizzey_filters' ), 'SRCH-04 a filter sent without JavaScript keeps the query (' . $code . ' ' . $location . ')' );
			if ( '' !== $location ) {
				list( $code, $body ) = t115_get( $location );
				$check( 200 === $code && array( "{$word} Day Cream" ) === t115_cards( $body ), 'SRCH-04 that address lists the query\'s products of that brand only, and a filtered list of one stays a list (' . $code . ' ' . wp_json_encode( t115_cards( $body ) ) . ')' );
			}
		}

		list( , $body ) = t115_get( t115_search( "{$sku}-SR1", 'en' ) );
		$cards = t115_cards( $body );
		$check( array( "{$word} Night Serum", "{$word} Hair Oil {$sku}-SR1X" ) === $cards, 'PLP-15 an exact SKU leads, before a name that contains it (' . wp_json_encode( $cards ) . ')' );

		// One product found: WooCommerce opens it (its own behaviour, kept); the address it opens is the product's.
		$lipstick = (int) url_to_postid( $products[0]['url'] );
		$opens    = static function ( string $lang ) use ( $lipstick ): string {
			do_action( 'wpml_switch_language', $lang );
			$out = untrailingslashit( rawurldecode( (string) get_permalink( (int) apply_filters( 'wpml_object_id', $lipstick, 'product', false, $lang ) ) ) );
			do_action( 'wpml_switch_language', 'en' );
			return $out;
		};
		list( $code, $body, $location ) = t115_get( t115_search( "{$word} ahmar shafayef", 'en' ) );
		$check( ( 302 === $code && untrailingslashit( rawurldecode( $location ) ) === $opens( 'en' ) ) || array( "{$word} Matte Lipstick" ) === t115_cards( $body ), 'SRCH-06 a Franco-Arabic spelling on the staff\'s list reaches its product (' . $code . ' ' . $location . ' ' . wp_json_encode( t115_cards( $body ) ) . ')' );
		list( $code, $body, $location ) = t115_get( t115_search( "{$word} روج", 'ar' ) );
		$check( ( 302 === $code && untrailingslashit( rawurldecode( $location ) ) === $opens( 'ar' ) ) || array( "{$word} أحمر شفاه مطفي" ) === t115_cards( $body ), 'SRCH-06, SRCH-06a an Arabic variant on the list reaches the Arabic product on the Arabic store (' . $code . ' ' . rawurldecode( $location ) . ' ' . wp_json_encode( t115_cards( $body ), JSON_UNESCAPED_UNICODE ) . ')' );
		list( , $body ) = t115_get( t115_search( "{$word} krem", 'en' ) );
		$check( t115_sameset( t115_cards( $body ), array( "{$word} Day Cream", "{$word} Hand Cream" ) ), 'SRCH-06 "krem" reaches the creams (' . wp_json_encode( t115_cards( $body ) ) . ')' );
		$check( 1 === preg_match( '#class="mizzey-search__also"[^>]*>.*?<strong[^>]*>[^<]*cream</strong>.*?<strong[^>]*>[^<]*كريم</strong>#us', $body ), 'SRCH-06 the line under the title names the forms the search read' );

		$reads = static function ( string $query, string $lang ): array {
			list( , $body ) = t115_get( t115_search( $query, $lang ) );
			preg_match( '#<p class="mizzey-search__also".*?</p>#s', $body, $line );
			preg_match_all( '#<strong>(.*?)</strong>#s', $line[0] ?? '', $m );
			return $m[1];
		};
		$kept_list = (string) get_option( Synonyms::OPTION, '' );
		Synonyms::store( "cream, krem, kreem, creme, كريم, كريمة" );
		$lines = array( $reads( "{$word} kreem", 'en' ), $reads( "{$word} cream", 'en' ), $reads( "{$word} كريمة", 'ar' ) );
		Synonyms::store( "cream, krem, kreem" );
		$lines[] = $reads( "{$word} cream", 'en' );
		Synonyms::store( $kept_list );
		$check( array( array( 'cream', 'كريم' ), array( 'كريم' ), array( 'cream', 'كريم' ), array() ) === $lines, 'SRCH-06 that line names only the first form of each script, never a misspelling, and is absent when there is nothing else to name (' . wp_json_encode( $lines, JSON_UNESCAPED_UNICODE ) . ')' );

		foreach ( array( 'en', 'ar' ) as $lang ) {
			list( $code, $body ) = t115_get( t115_search( "{$word} xqzt", $lang ) );
			$check( 200 === $code && str_contains( $body, 'mizzey-search__none' ) && 1 === preg_match( '#<h1[^>]*>.{0,80}' . preg_quote( "{$word} xqzt", '#' ) . '#us', $body ) && str_contains( $body, 'mizzey-search__back' ) && str_contains( $body, 'mizzey-search__top' ) && array() !== $closest( $body ), "SRCH-05 {$lang}: the zero-result page says so with the query, offers the top categories and a way back" );
		}

		// ---- What a question costs the database, however it is asked -------------------------------------------------
		$asked = array();
		$listen = static function ( $sql ) use ( &$asked ) {
			$asked[] = (string) $sql;
			return $sql;
		};
		$cost  = static function ( callable $ask ) use ( &$asked, $listen ): array {
			( new \ReflectionProperty( Completions::class, 'read' ) )->setValue( null, array() );
			$asked = array();
			add_filter( 'query', $listen );
			$ask();
			remove_filter( 'query', $listen );
			$index = array_filter( $asked, static fn ( string $sql ): bool => str_contains( $sql, SearchIndex::table() ) );
			// Every reading of the index is of a few names, of named records, or one row of counts.
			$whole = array_filter( $index, static fn ( string $sql ): bool => 1 !== preg_match( '/LIMIT \d{1,3}\s*$|mzs\.trid IN \(|^SELECT (SUM|GROUP_CONCAT)\(/', $sql ) );
			return array( count( $asked ), count( $index ), array_map( static fn ( string $sql ): string => substr( $sql, 0, 160 ), $whole ) );
		};
		SearchIndex::reindexAll();
		Completions::of( $word ); // Once, so what WordPress keeps of the terms is kept.
		$costs = array(
			'typed'        => $cost( static fn () => Completions::of( $word ) ),
			'unmatched'    => $cost( static fn () => Completions::close( str_repeat( 'zqxwvjkp', 5 ), 4 ) ),
			'nearly'       => $cost( static fn () => Completions::close( substr( "{$word} haircare zqxwvjkp zqxwvjkp zqxwvjkp", 0, 40 ), 4 ) ),
			'two letters'  => $cost( static fn () => Completions::close( substr( $word, 0, 2 ) . str_repeat( 'q', 38 ), 4 ) ),
			'a few own'    => $cost( static fn () => Completions::owned( array( "{$word} night", "{$word} haircare", "{$word} zqx", 'zqx' ) ) ),
			'a hundred'    => $cost( static fn () => Completions::owned( array_map( static fn ( int $i ): string => "{$word} night{$i}", range( 1, 100 ) ) ) ),
		);
		$check( 8 >= max( array_column( $costs, 0 ) ) && 5 >= max( array_column( $costs, 1 ) ) && array() === array_merge( ...array_values( array_column( $costs, 2 ) ) ), 'SRCH-03, SRCH-05 a question asks the database a few things, found or not, and never reads the catalogue (' . wp_json_encode( $costs ) . ')' );

		// ---- In the browser -------------------------------------------------------------------------------------------
		$plan   = array(
			'word'     => $word,
			'sku'      => $sku,
			'home'     => array( 'en' => home_url( '/' ), 'ar' => (string) apply_filters( 'wpml_permalink', home_url( '/' ), 'ar' ) ),
			'search'   => array( 'en' => t115_search( "{$word} hair", 'en' ), 'ar' => t115_search( "{$word} شعر", 'ar' ) ),
			'products' => $products,
			'cats'     => array( 'hair' => $hair['name'], 'skin' => $skin['name'] ),
			'brand'    => $lumina ? array( 'slug' => $lumina['slug'], 'name' => $lumina['name'] ) : null,
			'popular'  => $one,
			'shots'    => getenv( 'MIZZEY_SHOTS' ) ? (string) getenv( 'MIZZEY_SHOTS' ) : '',
		);
		$result = t115_browser( $plan );
		$check( empty( $result['error'] ), 'the browser ran' . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 2000 ) ) );
		foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
			$check( true === $row['ok'], (string) $row['what'] );
		}
		$check( count( (array) ( $result['checks'] ?? array() ) ) >= 60, 'the browser made every check (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );

		return $ok;
	}
);
