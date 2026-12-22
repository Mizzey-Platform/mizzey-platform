<?php
/**
 * t98: the store's own product search (specs/058-search).
 *
 * Over HTTP through the Store API search WooCommerce's blocks use, the suggestion route and the results page.
 *
 * AC-1: a search finds products by name, description, SKU (an exact SKU first), brand and category, every word of the
 *       query matched, in English and Arabic.
 * AC-2: Arabic is matched as it is written in its several equal ways (hamza forms, taa marbuta, alef maqsura, short
 *       vowels, Arabic-Indic digits).
 * AC-3: a term on the synonym list, in any of its forms (Arabic, English, Franco-Arabic, a misspelling, several words),
 *       finds what the others find; a misspelling the list does not name finds nothing (no automatic typo tolerance).
 * AC-4: the list is managed in the admin by staff, and a change applies at once.
 * AC-5: suggestions as one types: products and categories, from two characters, and the results address; a search with
 *       no result offers the most stocked categories and the best sellers.
 * AC-6: every search is recorded with its term and result count, a search with no result told apart; suggestions are
 *       not recorded; nothing about the person is.
 * AC-7: the results page is the product archive with its filters.
 * AC-8: a word in either language finds the product, in the store's language: names, categories (with their parents)
 *       and brands, mixed queries and the list's forms; the store's own language first; kept as records, terms and
 *       their translations change; the search works while the index is rebuilt; still no typo tolerance, no stemming.
 * AC-9: the staff's screen: lines that need a look, and suggested additions, applied by a press only.
 * AC-10: short words, dotted abbreviations, a letter after a word, and several listed words in one query.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Search\Normalise;
use MizzeySite\Search\ProductSearch;
use MizzeySite\Search\SearchIndex;
use MizzeySite\Search\SynonymAdditions;
use MizzeySite\Search\Synonyms;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_storefront.php';

run(
	new Scenario( 't98-search', 'SRCH-01 to SRCH-08, SRCH-06a, PLP-15: the store\'s own product search' ),
	function ( Scenario $s ): bool {
		global $sitepress, $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'Q' . wp_rand( 100000, 999999 ); // A word no other product has, so each search can be narrowed to this run.
		SearchIndex::install();
		ProductSearch::installLog();
		$kept = get_option( Synonyms::OPTION, null );
		$terms = array();
		$s->on_finish(
			static function () use ( $kept, &$terms, $tag ): void {
				null === $kept ? delete_option( Synonyms::OPTION ) : update_option( Synonyms::OPTION, $kept, false );
				foreach ( array_reverse( $terms ) as $t ) {
					wp_delete_term( $t[0], $t[1] );
				}
				global $wpdb;
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ProductSearch::logTable() . ' WHERE term LIKE %s', '%' . $wpdb->esc_like( strtolower( $tag ) ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ProductSearch::logTable() . ' WHERE term LIKE %s', '%' . $wpdb->esc_like( $tag ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		);
		update_option( Synonyms::OPTION, '', false );
		Synonyms::forget();
		do_action( 'wpml_switch_language', 'en' );
		$cat      = wp_insert_term( "{$tag} Haircare", 'product_cat' );
		$terms[]  = array( (int) $cat['term_id'], 'product_cat' );
		$brand_id = 0;
		if ( taxonomy_exists( 'product_brand' ) ) {
			$brand    = wp_insert_term( "{$tag} Lumina", 'product_brand' );
			$brand_id = (int) $brand['term_id'];
			$terms[]  = array( $brand_id, 'product_brand' );
		}
		$make = static function ( string $name, string $sku, string $description ) use ( $s, $cat, $brand_id ): \WC_Product {
			$p = $s->simple_product( $name, '100.00', null );
			$p->set_sku( $sku );
			$p->set_description( $description );
			$p->save();
			wp_set_object_terms( $p->get_id(), array( (int) $cat['term_id'] ), 'product_cat' );
			if ( $brand_id > 0 ) {
				wp_set_object_terms( $p->get_id(), array( $brand_id ), 'product_brand' );
			}
			return $p;
		};
		$dryer    = $make( "{$tag} Ionic Hair Dryer", "{$tag}-HD1", 'Dries hair fast with less heat.' );
		$lipstick = $make( "{$tag} Matte Lipstick", "{$tag}-LS1", 'A long-lasting colour.' );
		$serum    = $make( "{$tag} Night Serum", "{$tag}-SR1", 'For the face, applied before sleep.' );
		// The Arabic records, with Arabic names as the client writes them.
		$arabic = array();
		foreach ( array( array( $dryer, "{$tag} مُجفف شعر أيوني" ), array( $lipstick, "{$tag} أحمر شفاه مطفي" ), array( $serum, "{$tag} سيروم ليلي ١٢ ساعة" ) ) as list( $p, $name ) ) {
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $ar );
			wp_update_post( array( 'ID' => $ar, 'post_title' => $name ) );
			delete_post_meta( $ar, '_icl_lang_duplicate_of' );
			SearchIndex::index( wc_get_product( $ar ) );
			$arabic[ $p->get_id() ] = $ar;
		}
		wp_cache_flush();
		$find = static function ( string $q, string $lang = 'en' ) use ( $tag ): array {
			$base = 'ar' === $lang ? home_url( '/ar/wp-json/wc/store/v1/products' ) : rest_url( 'wc/store/v1/products' );
			$r    = sign_in_json( 'GET', $base . '?' . http_build_query( array( 'search' => $q, 'per_page' => 50 ) ), null );
			return array_values( array_filter( array_map( static fn ( $p ) => (int) $p['id'], (array) ( $r['data'] ?? array() ) ) ) );
		};
		$only = static fn ( array $found, array $want ): bool => array() === array_diff( $want, $found ) && array() === array_diff( $found, $want );

		// ---- AC-1: the fields ------------------------------------------------------------------------------------------
		$check( $only( $find( "{$tag} ionic" ), array( $dryer->get_id() ) ), 'AC-1 SRCH-01 by name' );
		$check( $only( $find( "{$tag} sleep" ), array( $serum->get_id() ) ), 'AC-1 SRCH-02 by description' );
		$check( $only( $find( "{$tag}-ls1" ), array( $lipstick->get_id() ) ), 'AC-1 SRCH-02 by SKU, whatever its case' );
		$check( 3 === count( $find( "{$tag} haircare" ) ) && ( 0 === $brand_id || 3 === count( $find( "{$tag} lumina" ) ) ), 'AC-1 SRCH-02 by category and by brand' );
		$check( array() === $find( "{$tag} ionic lipstick" ), 'AC-1 every word of the query must be found' );
		$check( $only( $find( "{$tag} مجفف", 'ar' ), array( $arabic[ $dryer->get_id() ] ) ), 'AC-1 SRCH-06a in Arabic, on the Arabic store, by the Arabic name' );

		// ---- AC-8: what WordPress keeps of a search is asked again when the index changes, and only then ----------------
		$kept_search = static function () use ( $tag ): array {
			return ( new \WP_Query( array( 'post_type' => 'product', 's' => "{$tag} مجفف", 'fields' => 'ids', 'posts_per_page' => 5 ) ) )->posts;
		};
		$with = $kept_search();
		$last = wp_cache_get_last_changed( 'posts' );
		SearchIndex::index( wc_get_product( $dryer->get_id() ) );
		$still = wp_cache_get_last_changed( 'posts' );
		$icl   = $wpdb->prefix . 'icl_translations';
		$of    = array( 'element_id' => $arabic[ $dryer->get_id() ], 'element_type' => 'post_product' );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT trid, source_language_code FROM %i WHERE element_id = %d AND element_type = %s', $icl, $of['element_id'], 'post_product' ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $icl, array( 'trid' => 1 + (int) $wpdb->get_var( "SELECT MAX(trid) FROM {$icl}" ), 'source_language_code' => null ), $of ); // phpcs:ignore WordPress.DB
		do_action( 'wpml_translation_update', array( 'type' => 'update', 'trid' => $row['trid'], 'context' => 'post' ) + $of );
		$without = $kept_search();
		$wpdb->update( $icl, $row, $of ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		do_action( 'wpml_translation_update', array( 'type' => 'update', 'trid' => $row['trid'], 'context' => 'post' ) + $of );
		$again = $kept_search();
		$check( array( $dryer->get_id() ) === $with && array() === $without && $with === $again && $last === $still, 'AC-8 a translation disconnected is no longer found by its name, whatever was kept of the search, and is again once connected; a row written as it was drops nothing (' . wp_json_encode( array( $with, $without, $again, $last === $still ) ) . ')' );

		// ---- AC-2: Arabic written its several ways ---------------------------------------------------------------------
		$check( 'احمر شفاه مطفي' === Normalise::text( 'أحمرُ شِفاهٍ مُطفي' ) && 'زجاجه' === Normalise::text( 'زجاجة' ) && 'مستشفي' === Normalise::text( 'مستشفى' ) && '12' === Normalise::text( '١٢' ) && 'creme' === Normalise::text( 'Crème' ), 'AC-2 the normaliser: hamza forms, short vowels, taa marbuta, alef maqsura, Arabic-Indic digits, accents' );
		$check( $only( $find( "{$tag} احمر شفاه", 'ar' ), array( $arabic[ $lipstick->get_id() ] ) ) && $only( $find( "{$tag} سيروم 12", 'ar' ), array( $arabic[ $serum->get_id() ] ) ) && $only( $find( "{$tag} مجفف شعر ايوني", 'ar' ), array( $arabic[ $dryer->get_id() ] ) ), 'AC-2 SRCH-06a an Arabic search finds the product however the alef, the digits and the marks are written' );

		// ---- AC-3 and AC-4: the synonym list ---------------------------------------------------------------------------
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		$groups = Synonyms::store( "lipstick, lip stick, روج, احمر شفاه, ahmar shafayef, lipstik\nhair dryer, سشوار, seshwar\n\nlonely" );
		$check( 2 === $groups && 2 === count( Synonyms::groups() ), 'AC-4 SRCH-07 the list keeps a group per line and drops a line with a single form (' . $groups . ')' );
		$check( $only( $find( "{$tag} rouge" ), array() ) && $only( $find( "{$tag} روج" ), array( $lipstick->get_id() ) ) && $only( $find( "{$tag} ahmar shafayef" ), array( $lipstick->get_id() ) ) && $only( $find( "{$tag} lipstik" ), array( $lipstick->get_id() ) ) && $only( $find( "{$tag} lip stick" ), array( $lipstick->get_id() ) ), 'AC-3 SRCH-06 on the English store, any listed form finds the lipstick (Arabic, Franco-Arabic, a misspelling, two words); an unlisted word finds nothing' );
		$check( $only( $find( "{$tag} روج", 'ar' ), array( $arabic[ $lipstick->get_id() ] ) ) && $only( $find( "{$tag} سشوار" ), array( $dryer->get_id() ) ) && $only( $find( "{$tag} seshwar" ), array( $dryer->get_id() ) ), 'AC-3 on the Arabic store too, and a form standing for several words (hair dryer) finds by them' );
		$check( array() === $find( "{$tag} lipstck" ) && array() === $find( "{$tag} serun" ), 'AC-3 a misspelling the list does not name finds nothing: no automatic typo tolerance' );
		// The admin screen's save: staff only, with its nonce.
		wp_set_current_user( $admin );
		ob_start();
		Synonyms::screen();
		$screen = (string) ob_get_clean();
		wp_set_current_user( 0 );
		$check( str_contains( $screen, 'name="mizzey_search_synonyms"' ) && str_contains( $screen, 'lipstick, lip stick' ) && str_contains( $screen, 'no automatic typo correction' ), 'AC-4 the admin screen shows the list for staff to change, and says what it does not do' );
		Synonyms::store( "lipstick, lip stick, روج, احمر شفاه, ahmar shafayef, lipstik\nhair dryer, سشوار, seshwar\nserum, serun" );
		$check( $only( $find( "{$tag} serun" ), array( $serum->get_id() ) ), 'AC-4 a form added in the admin applies at once' );

		// ---- AC-1 order: an exact SKU first ----------------------------------------------------------------------------
		$sku_first = $make( "{$tag} Hair Oil {$tag}-SR1X", "{$tag}-SR1X", 'An oil.' );
		wp_cache_flush();
		$ordered = new \WP_Query( array( 'post_type' => 'product', 's' => "{$tag}-sr1", 'orderby' => 'relevance', 'posts_per_page' => 10, 'fields' => 'ids', 'suppress_filters' => false ) );
		$check( array( $serum->get_id(), $sku_first->get_id() ) === array_map( 'intval', $ordered->posts ), 'AC-1 PLP-15 an exact SKU comes first in the relevance order, before a name that contains it (' . wp_json_encode( $ordered->posts ) . ')' );

		// ---- AC-5: suggestions ----------------------------------------------------------------------------------------
		$suggest = static fn ( string $q, string $lang = 'en' ): array => (array) ( sign_in_json( 'GET', ( 'ar' === $lang ? home_url( '/ar/wp-json/mizzey/v1/search/suggest' ) : rest_url( 'mizzey/v1/search/suggest' ) ) . '?' . http_build_query( array( 'q' => $q ) ), null )['data'] ?? array() );
		$typed  = $suggest( "{$tag} hai" );
		$short  = $suggest( 'h' );
		$ar_s   = $suggest( "{$tag} مجف", 'ar' );
		$check( in_array( $dryer->get_id(), array_column( (array) ( $typed['products'] ?? array() ), 'id' ), true ) && in_array( "{$tag} Haircare", array_column( (array) ( $typed['terms'] ?? array() ), 'name' ), true ) && str_contains( (string) ( $typed['url'] ?? '' ), 's=' ) && array() === ( $short['products'] ?? null ), 'AC-5 SRCH-03 typing offers products and categories, and the results address; one letter offers nothing (' . wp_json_encode( array( array_column( (array) ( $typed['products'] ?? array() ), 'id' ), array_column( (array) ( $typed['terms'] ?? array() ), 'name' ), $typed['url'] ?? null, $short['products'] ?? null ) ) . ')' );
		$check( in_array( $arabic[ $dryer->get_id() ], array_column( (array) ( $ar_s['products'] ?? array() ), 'id' ), true ), 'AC-5 suggestions on the Arabic store are the Arabic records' );
		$none = $suggest( "{$tag} zzzz" );
		$check( array() === $none['products'] && is_array( $none['alternatives'] ?? null ) && array() !== ( $none['alternatives']['categories'] ?? array() ) && array() !== ( $none['alternatives']['products'] ?? array() ), 'AC-5 SRCH-05 no result offers the most stocked categories and the best sellers instead' );

		// ---- AC-6: the log --------------------------------------------------------------------------------------------
		$logged = static fn ( string $term ): array => array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT results FROM ' . ProductSearch::logTable() . ' WHERE term = %s ORDER BY id', $term ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = (array) $wpdb->get_col( 'SHOW COLUMNS FROM ' . ProductSearch::logTable() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$check( array( 1 ) === $logged( "{$tag} ionic" ) && array( 0 ) === $logged( "{$tag} lipstck" ) && array() === $logged( "{$tag} hai" ) && array( 'id', 'term', 'normalised', 'language', 'results', 'searched_at' ) === $columns, 'AC-6 SRCH-08 each search is recorded once with its result count, a search with none told apart by its 0; suggestions are not recorded; nothing about the person is (' . wp_json_encode( array( $logged( "{$tag} ionic" ), $logged( "{$tag} lipstck" ) ) ) . ')' );

		// ---- AC-7: the results page ------------------------------------------------------------------------------------
		$url  = add_query_arg( array( 's' => "{$tag} haircare", 'post_type' => 'product' ), home_url( '/' ) );
		$page = wp_remote_get( $url, array( 'timeout' => 60 ) );
		$body = (string) wp_remote_retrieve_body( $page );
		storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $page ), $body );
		$check( 200 === (int) wp_remote_retrieve_response_code( $page ) && storefront_shows( $body, "{$tag} Ionic Hair Dryer" ) && storefront_shows( $body, "{$tag} Night Serum" ) && 1 === preg_match( '/woocommerce-result-count|wc-block-product-results-count|woocommerce-ordering/i', $body ), 'AC-7 SRCH-04 the results page lists the matches as the product archive, with its count and ordering' );
		$check( array( 3, 4 ) === $logged( "{$tag} haircare" ), 'AC-6 a search made on the results page is recorded too, with its count (the hair oil joined the category since) (' . wp_json_encode( $logged( "{$tag} haircare" ) ) . ')' );

		// ---- AC-8: a word in either language ---------------------------------------------------------------------------
		Synonyms::store( '' );
		$make_ar = static function ( string $taxonomy, int $term_id, string $name ) use ( &$terms ): int {
			$tt   = (int) get_term( $term_id, $taxonomy )->term_taxonomy_id;
			$trid = apply_filters( 'wpml_element_trid', null, $tt, 'tax_' . $taxonomy );
			do_action( 'wpml_switch_language', 'ar' );
			$a = wp_insert_term( $name, $taxonomy );
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) $a['term_taxonomy_id'], 'element_type' => 'tax_' . $taxonomy, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			$terms[] = array( (int) $a['term_id'], $taxonomy );
			return (int) $a['term_id'];
		};
		$queued    = static fn ( int $term, string $taxonomy, string $name ): bool => as_has_scheduled_action( SearchIndex::REINDEX, array( $term, $taxonomy, Normalise::text( $name ) ), SearchIndex::GROUP );
		$parent    = wp_insert_term( "{$tag} Supports", 'product_cat' );
		$terms[]   = array( (int) $parent['term_id'], 'product_cat' );
		$child     = wp_insert_term( "{$tag} Braces", 'product_cat', array( 'parent' => (int) $parent['term_id'] ) );
		$terms[]   = array( (int) $child['term_id'], 'product_cat' );
		$parent_ar = $make_ar( 'product_cat', (int) $parent['term_id'], "{$tag} دعامات" );
		$child_ar  = $make_ar( 'product_cat', (int) $child['term_id'], "{$tag} مشدات" );
		$maker_ar  = '';
		if ( $brand_id > 0 ) {
			$maker_ar = "{$tag} لومينا";
			$make_ar( 'product_brand', $brand_id, $maker_ar );
		}
		do_action( 'wpml_switch_language', 'ar' );
		wp_update_term( $child_ar, 'product_cat', array( 'parent' => $parent_ar ) );
		do_action( 'wpml_switch_language', 'en' );
		$pair = static function ( string $en, string $ar ) use ( $s, $sitepress, $tag, $child, $brand_id ): array {
			$p = $s->simple_product( "{$tag} {$en}", '100.00', null );
			wp_set_object_terms( $p->get_id(), array( (int) $child['term_id'] ), 'product_cat' );
			if ( $brand_id > 0 ) {
				wp_set_object_terms( $p->get_id(), array( $brand_id ), 'product_brand' );
			}
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$id = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $id );
			delete_post_meta( $id, '_icl_lang_duplicate_of' );
			wp_update_post( array( 'ID' => $id, 'post_title' => "{$tag} {$ar}" ) );
			return array( 'en' => $p->get_id(), 'ar' => $id );
		};
		$belt  = $pair( 'Knee Belt', 'حزام الركبة الطبي' );
		$omega = $pair( 'Omega Capsules', 'كبسولات أوميغا' );

		$check( $only( $find( "{$tag} حزام" ), array( $belt['en'] ) ) && $only( $find( "{$tag} belt", 'ar' ), array( $belt['ar'] ) ), "AC-8 SRCH-06a the Arabic name finds the product on the English store, and the English name on the Arabic store, each in the store's language" );
		$check( $only( $find( "{$tag} حزام knee" ), array( $belt['en'] ) ) && $only( $find( "{$tag} knee حزام", 'ar' ), array( $belt['ar'] ) ) && array() === $find( "{$tag} حزام omega" ), 'AC-8 a query in both languages finds it, every word of it found in one or the other' );
		$check( $only( $find( "{$tag} مشدات" ), array( $belt['en'], $omega['en'] ) ) && $only( $find( "{$tag} دعامات" ), array( $belt['en'], $omega['en'] ) ) && $only( $find( "{$tag} supports", 'ar' ), array( $belt['ar'], $omega['ar'] ) ), "AC-8 a category's translated name, and its parent's, find its products" );
		$check( '' === $maker_ar || $only( array_intersect( $find( $maker_ar ), $belt ), array( $belt['en'] ) ), "AC-8 a brand's translated name finds its products" );
		$check( $only( $find( "{$tag} الركبه" ), array( $belt['en'] ) ) && $only( $find( "{$tag} ركبة" ), array( $belt['en'] ) ) && array() === $find( "{$tag} والحزام" ) && array() === $find( "{$tag} الحزام" ) && array() === $find( "{$tag} الحزام", 'ar' ), 'AC-8 Arabic compares as before: a word is found inside a longer one, and one typed with an article or an attached letter the name lacks is not' );
		$check( array() === $find( "{$tag} حزامم" ) && array() === $find( "{$tag} beltt", 'ar' ) && array() === $find( "{$tag} حظام" ), 'AC-8 SRCH-06 no typo tolerance through the translation' );
		$url  = add_query_arg( array( 's' => rawurlencode( "{$tag} حزام" ), 'post_type' => 'product' ), home_url( '/' ) );
		$page = wp_remote_get( $url, array( 'timeout' => 60 ) );
		$body = (string) wp_remote_retrieve_body( $page );
		storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $page ), $body );
		$check( storefront_shows( $body, "{$tag} Knee Belt" ) && ! str_contains( $body, 'mizzey-search--none' ), 'AC-8 SRCH-04 the results page lists it, and the zero-result page is not shown' );
		$check( array( 1, 1 ) === $logged( "{$tag} حزام" ), 'AC-8 SRCH-08 the search is recorded with its result (' . wp_json_encode( $logged( "{$tag} حزام" ) ) . ')' );

		// The store's own language first: an English name that holds the Arabic word, before one whose translation does.
		$own = $s->simple_product( "{$tag} Waist حزام", '100.00', null );
		wp_update_post( array( 'ID' => $own->get_id(), 'post_date' => '2020-01-01 10:00:00', 'post_date_gmt' => '2020-01-01 10:00:00' ) );
		$order = new \WP_Query( array( 'post_type' => 'product', 's' => 'حزام', 'post__in' => array( $belt['en'], $own->get_id() ), 'orderby' => 'relevance', 'fields' => 'ids', 'suppress_filters' => false ) );
		$check( array( $own->get_id(), $belt['en'] ) === array_map( 'intval', $order->posts ), "AC-8 PLP-15 a match in the store's own language comes before the same match through the translation (" . wp_json_encode( $order->posts ) . ')' );
		wp_delete_post( $own->get_id(), true );

		// Suggestions.
		$typed_ar = $suggest( "{$tag} حز" );
		$check( in_array( $belt['en'], array_column( $typed_ar['products'], 'id' ), true ) && null === $typed_ar['popular'], 'AC-8 SRCH-03 Arabic typed on the English store suggests the English record, and no popular searches' );
		$check( in_array( strtolower( $tag ) . ' حزام', array_column( $typed_ar['completions'], 'term' ), true ), "AC-8 SRCH-03 a completion goes on in the language typed when the store's own has none (" . wp_json_encode( $typed_ar['completions'], JSON_UNESCAPED_UNICODE ) . ')' );
		$check( in_array( "{$tag} Braces", array_column( $suggest( "{$tag} مشد" )['terms'], 'name' ), true ) && in_array( "{$tag} مشدات", array_column( $suggest( "{$tag} brac", 'ar' )['terms'], 'name' ), true ), "AC-8 SRCH-03 a category is suggested by its name in the other language, shown in the store's" );

		// The staff's list across the languages.
		Synonyms::store( 'omega, omiga, اوميجا, اوميغا' );
		$forms = array( 'omega', 'omiga', 'اوميجا', 'اوميغا', 'أوميغا', 'OMEGA' );
		$check( array() === array_filter( $forms, static fn ( $f ) => ! $only( $find( "{$tag} {$f}" ), array( $omega['en'] ) ) || ! $only( $find( "{$tag} {$f}", 'ar' ), array( $omega['ar'] ) ) ), 'AC-8 SRCH-06 every form of "omega, omiga, اوميجا, اوميغا" finds the product in both stores' );
		Synonyms::store( 'omiga, اوميغا' );
		$check( $only( $find( "{$tag} omiga" ), array( $omega['en'] ) ), 'AC-8 SRCH-06 a group without the English word finds the English record by the translated name' );
		Synonyms::store( '' );

		// Kept up to date.
		wp_update_post( array( 'ID' => $belt['ar'], 'post_title' => "{$tag} مثبت الركبة" ) );
		$check( array() === $find( "{$tag} حزام" ) && $only( $find( "{$tag} مثبت" ), array( $belt['en'] ) ), 'AC-8 a translation renamed: the new name finds the other record at once, the old one no longer' );
		wp_update_post( array( 'ID' => $belt['ar'], 'post_status' => 'draft' ) );
		$hidden = $find( "{$tag} مثبت" );
		wp_update_post( array( 'ID' => $belt['ar'], 'post_status' => 'publish' ) );
		$check( array() === $hidden && $only( $find( "{$tag} مثبت" ), array( $belt['en'] ) ), 'AC-8 a translation not published lends no words; published again, it does' );
		$trid = apply_filters( 'wpml_element_trid', null, $belt['en'], 'post_product' );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $belt['ar'], 'element_type' => 'post_product', 'trid' => false, 'language_code' => 'ar', 'check_duplicates' => false ) );
		$apart    = $find( "{$tag} مثبت" );
		$apart_ar = $find( "{$tag} belt", 'ar' );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $belt['ar'], 'element_type' => 'post_product', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$check( array() === $apart && array() === $apart_ar && $only( $find( "{$tag} مثبت" ), array( $belt['en'] ) ), 'AC-8 a translation disconnected in WPML lends nothing to either record; connected again, it does' );
		// The job the category asked for when it was connected runs first, as a quick cron does in the middle of an import: the
		// rename in this same process has to ask again.
		$connected = array( 'hook' => SearchIndex::REINDEX, 'args' => array( $child_ar, 'product_cat', Normalise::text( "{$tag} مشدات" ) ), 'group' => SearchIndex::GROUP );
		$check( array() !== as_get_scheduled_actions( $connected, 'ids' ), 'AC-8 a category connected in WPML is queued' );
		foreach ( as_get_scheduled_actions( $connected + array( 'status' => \ActionScheduler_Store::STATUS_PENDING ), 'ids' ) as $waiting ) {
			\ActionScheduler::runner()->process_action( $waiting );
		}
		do_action( 'wpml_switch_language', 'ar' );
		wp_update_term( $child_ar, 'product_cat', array( 'name' => "{$tag} أحزمة طبية" ) );
		do_action( 'wpml_switch_language', 'en' );
		$asked = $queued( $child_ar, 'product_cat', "{$tag} مشدات" );
		SearchIndex::reindexTerm( $child_ar, 'product_cat', Normalise::text( "{$tag} مشدات" ) );
		$check( $asked && array() === $find( "{$tag} مشدات" ) && $only( $find( "{$tag} احزمه" ), array( $belt['en'], $omega['en'] ) ), "AC-8 a category's translation renamed is queued, and its products in the other language follow" );
		// Moved to a group of its own: the Arabic records are taken out of it first, so only its name is left to find.
		wp_set_object_terms( $belt['ar'], array( $parent_ar ), 'product_cat' );
		wp_set_object_terms( $omega['ar'], array( $parent_ar ), 'product_cat' );
		$child_tt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $child_ar ) );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $child_tt, 'element_type' => 'tax_product_cat', 'trid' => false, 'language_code' => 'ar', 'check_duplicates' => false ) );
		$asked = $queued( $child_ar, 'product_cat', "{$tag} أحزمة طبية" );
		SearchIndex::reindexTerm( $child_ar, 'product_cat', Normalise::text( "{$tag} أحزمة طبية" ) );
		$check( $asked && array() === $find( "{$tag} احزمه" ), "AC-8 a category's translation disconnected is queued, and no longer finds the other language's products" );
		$parent_id = (int) $parent['term_id'];
		wp_delete_term( $parent_id, 'product_cat' );
		$asked = $queued( $parent_id, 'product_cat', "{$tag} Supports" );
		SearchIndex::reindexTerm( $parent_id, 'product_cat', Normalise::text( "{$tag} Supports" ) );
		$check( $asked && array() === $find( "{$tag} supports" ) && array() === $find( "{$tag} supports", 'ar' ), 'AC-8 a parent category deleted is queued, and its name finds nothing in either store' );
		wp_delete_post( $omega['ar'], true );
		$check( array() === $find( "{$tag} كبسولات" ) && $only( $find( "{$tag} capsules" ), array( $omega['en'] ) ), 'AC-8 a translation deleted lends no words any more' );

		// The rebuild: rows not rebuilt yet are found by their own text, and it goes on from where it stopped.
		$cursor = get_option( SearchIndex::CURSOR, null );
		$s->on_finish( static function () use ( $cursor ): void { null === $cursor ? delete_option( SearchIndex::CURSOR ) : update_option( SearchIndex::CURSOR, $cursor, true ); } );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET other_title = '', other_terms = '', trid = 0 WHERE product_id = %d", SearchIndex::table(), $belt['en'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( SearchIndex::CURSOR, (string) ( $belt['en'] - 1 ), true );
		$during = array( $find( "{$tag} belt" ), $find( "{$tag} مثبت" ) );
		SearchIndex::resume();
		$asked = as_has_scheduled_action( SearchIndex::REBUILD, array(), SearchIndex::GROUP );
		SearchIndex::rebuild();
		$done = false === get_option( SearchIndex::CURSOR );
		$rebuilt = $only( $find( "{$tag} مثبت" ), array( $belt['en'] ) );
		$check( $only( $during[0], array( $belt['en'] ) ) && array() === $during[1] && $asked && $done && $rebuilt, 'AC-8 the search works while the index is rebuilt in the background, and by both languages after' );

		// ---- AC-10: short words, abbreviations, letters, several listed words --------------------------------------------
		$elf   = $make( "{$tag} e.l.f. Halo Glow", "{$tag}-EL1", 'Glow.' );
		$shelf = $make( "{$tag} Wall Shelf", "{$tag}-SH1", 'Wood.' );
		$foil  = $make( "{$tag} Foil Roll", "{$tag}-FO1", 'Kitchen.' );
		$vit_c = $make( "{$tag} Vitamin C Drops", "{$tag}-VC1", 'Daily.' );
		$vit_d = $make( "{$tag} Vitamin D Capsules", "{$tag}-VD1", 'Daily.' );
		$rouge = $make( "{$tag} علبة الروج", "{$tag}-RG1", 'Daily.' );
		$exit  = $make( "{$tag} لافتة خروج", "{$tag}-EX1", 'Daily.' );
		$check( $only( $find( "{$tag} elf" ), array( $elf->get_id() ) ) && $only( $find( "{$tag} e.l.f." ), array( $elf->get_id() ) ) && $only( $find( "{$tag} E.L.F" ), array( $elf->get_id() ) ), 'AC-10 a dotted abbreviation is one word, and a short word is not found inside another (elf, shelf)' );
		$check( ! in_array( $foil->get_id(), $find( "{$tag} oil" ), true ) && in_array( $shelf->get_id(), $find( "{$tag} shel" ), true ), 'AC-10 "oil" is not found in "foil"; a longer word is found inside another, as before' );
		$check( $only( $find( "{$tag} vitamin c" ), array( $vit_c->get_id() ) ) && 2 === count( $find( "{$tag} vitamin" ) ), 'AC-10 "vitamin c" needs its letter as a word' );
		$check( $only( $find( "{$tag} روج" ), array( $rouge->get_id() ) ), 'AC-10 a short Arabic word is found with the article, not inside another word' );
		$mugs = $make( "{$tag} Steel Mugs", "{$tag}-MG1", 'Daily.' );
		$balm = $make( "{$tag} بلسم للشعر", "{$tag}-BL1", 'Daily.' );
		$milk = $make( "{$tag} لبن", "{$tag}-LB1", 'Daily.' );
		$check( $only( $find( "{$tag} mug" ), array( $mugs->get_id() ) ) && in_array( $balm->get_id(), $find( "{$tag} شعر" ), true ) && ! in_array( $milk->get_id(), $find( "{$tag} بن" ), true ), 'AC-10 a short word is found in its plain plural and with an attached article, and not inside another word' );
		$named = static fn (): bool => $balm->get_id() === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT product_id FROM %i WHERE product_id = %d AND title LIKE %s', SearchIndex::namesTable(), $balm->get_id(), '%للشعر' ) );
		$check( $named() && SearchIndex::complete() && in_array( $balm->get_id(), array_column( $suggest( "{$tag} بلسم" )['products'], 'id' ), true ), 'SRCH-03 suggestions read the names table, written with the index' );
		$balm->set_catalog_visibility( 'hidden' );
		$balm->save();
		$price = static fn ( \WC_Product $p ): string => (string) ( array_column( $suggest( "{$tag} steel" )['products'], 'price', 'id' )[ $p->get_id() ] ?? '' );
		$was   = $price( $mugs );
		$mugs->set_regular_price( '77' );
		$mugs->save();
		$check( array() === $suggest( "{$tag} بلسم" )['products'] && '100' === $was && '77' === $price( $mugs ), 'SRCH-03 a product hidden or repriced is so in the next suggestion' );
		$typing = array_column( $suggest( "{$tag} vitamin ca" )['products'], 'id' );
		$check( array( $vit_d->get_id() ) === $typing, 'AC-10 SRCH-03 as one types, the last short word may be the start of one (' . wp_json_encode( $typing ) . ')' );
		Synonyms::store( "belt, حزام\nknee, ركبة\nvitamin, vitmin" );
		$check( $only( $find( "{$tag} vitmin c" ), array( $vit_c->get_id() ) ), 'AC-10 a listed misspelling keeps the letter after it' );
		$strap = $make( "{$tag} Elastic Belt for Knee", "{$tag}-EB1", 'Daily.' );
		$check( in_array( $strap->get_id(), $find( "{$tag} حزام ركبة" ), true ), 'AC-10 SRCH-06 two listed words in the other language are both read' );
		$order = new \WP_Query( array( 'post_type' => 'product', 's' => 'vitmin', 'post__in' => array( $vit_c->get_id(), $make( "{$tag} Zed Vitmin Brand", "{$tag}-ZV1", 'Daily.' )->get_id() ), 'orderby' => array( 'relevance' => 'ASC' ), 'fields' => 'ids', 'suppress_filters' => false ) );
		$check( $vit_c->get_id() === (int) ( $order->posts[1] ?? 0 ), 'AC-10 PLP-15 the word typed, in the store\'s language, comes before a form of the list (' . wp_json_encode( $order->posts ) . ')' );
		$check( in_array( 'vitamin', array_column( $suggest( 'vit' )['completions'], 'term' ), true ) && ! in_array( 'vitmin', array_column( $suggest( 'vit' )['completions'], 'term' ), true ), 'AC-10 SRCH-03 a group is suggested by its first form, never by its misspellings' );

		// ---- AC-9: the screen, and the suggested additions ---------------------------------------------------------------
		$kept_pairs = array( get_option( SynonymAdditions::FOUND, array() ), get_option( SynonymAdditions::IGNORED, array() ) );
		$s->on_finish( static function () use ( $kept_pairs ): void {
			update_option( SynonymAdditions::FOUND, $kept_pairs[0], false );
			update_option( SynonymAdditions::IGNORED, $kept_pairs[1], false );
		} );
		$odd = 'zq' . strtr( substr( (string) wp_rand( 100000, 999999 ), 0, 4 ), '0123456789', 'abcdefghij' );
		$make( "{$tag} {$odd}nator", "{$tag}-ZQ1", 'Daily.' );
		foreach ( array( "{$tag} {$odd}natar", "{$tag} {$odd}nator 01012345678", "{$tag} vitamon", "{$odd}nater" ) as $term ) {
			ProductSearch::record( $term, 0 );
		}
		ProductSearch::record( "{$odd}natir", 4 );
		$s->on_finish( static function () use ( $wpdb, $odd ): void {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE normalised LIKE %s', ProductSearch::logTable(), '%' . $wpdb->esc_like( $odd ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} );
		$wpdb->insert( ProductSearch::logTable(), array( 'term' => "{$odd}natur", 'normalised' => "{$odd}natur", 'language' => 'en', 'results' => 0, 'searched_at' => time() - 91 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$list_before = (string) get_option( Synonyms::OPTION );
		$found_before = $find( "{$odd}natar" );
		SynonymAdditions::find();
		$pairs = array_column( SynonymAdditions::open(), 'near', 'word' );
		$check( "{$odd}nator" === ( $pairs["{$odd}natar"] ?? '' ) && "{$odd}nator" === ( $pairs["{$odd}nater"] ?? '' ) && 'vitamin' === ( $pairs['vitamon'] ?? '' ) && ! isset( $pairs["{$odd}natir"] ) && ! isset( $pairs["{$odd}natur"] ) && ! isset( $pairs['01012345678'] ) && count( $pairs ) <= SynonymAdditions::SHOWN, 'AC-9 the searched words that found nothing in 90 days are paired with the nearest word of the catalogue or the list (' . wp_json_encode( $pairs ) . ')' );
		$check( $list_before === (string) get_option( Synonyms::OPTION ) && array() === $found_before && array() === $find( "{$odd}nater" ), 'AC-9 nothing is applied without a press' );
		wp_set_current_user( $admin );
		ob_start();
		Synonyms::screen();
		$screen = (string) ob_get_clean();
		wp_set_current_user( 0 );
		$check( str_contains( $screen, "{$odd}natar" ) && str_contains( $screen, 'name="answer" value="add"' ) && str_contains( $screen, 'name="answer" value="ignore"' ) && ! str_contains( $screen, "{$tag}" . ' ' ) && ! str_contains( $screen, '01012345678' ) && str_contains( $screen, 'id="mizzey-synonyms-find"' ), 'AC-9 the screen shows each with Add and Ignore, never the search it came from, and a box to find a group' );
		$check( 'ignore' === SynonymAdditions::take( "{$odd}nater", 'ignore' ) && 'add' === SynonymAdditions::take( "{$odd}natar", 'add' ) && 'add' === SynonymAdditions::take( 'vitamon', 'add' ) && 'gone' === SynonymAdditions::take( "{$odd}natar", 'add' ) && 'gone' === SynonymAdditions::take( 'anything', 'add' ), 'AC-9 one press adds or ignores; a word not suggested is refused' );
		$list_after = explode( "\n", (string) get_option( Synonyms::OPTION ) );
		$check( in_array( 'vitamin, vitmin, vitamon', $list_after, true ) && in_array( "{$odd}nator, {$odd}natar", $list_after, true ) && 1 === count( $find( "{$odd}natar" ) ), 'AC-9 it joins the group, or makes a group of the two, and applies at once (' . wp_json_encode( $list_after ) . ')' );
		SynonymAdditions::find();
		$check( ! isset( array_column( SynonymAdditions::open(), 'near', 'word' )["{$odd}nater"] ), 'AC-9 an ignored word is not shown again' );
		// Two staff at once: another request saved a group after this one read the list.
		$had = (string) get_option( Synonyms::OPTION );
		$wpdb->update( $wpdb->options, array( 'option_value' => $had . "\n{$odd}first, {$odd}other" ), array( 'option_name' => Synonyms::OPTION ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		Synonyms::add( "{$odd}second", 'vitamin' );
		$both = (string) get_option( Synonyms::OPTION );
		$check( str_contains( $both, "{$odd}first, {$odd}other" ) && str_contains( $both, "vitmin, vitamon, {$odd}second" ) && 1 === count( array_filter( Synonyms::groups(), static fn ( array $forms ): bool => in_array( "{$odd}other", $forms, true ) ) ), 'AC-9 an addition made while another was saved loses neither (' . wp_json_encode( $both ) . ')' );
		// Without a session or a nonce, nothing changes.
		$denied = wp_remote_post( admin_url( 'admin-post.php' ), array( 'timeout' => 60, 'redirection' => 0, 'body' => array( 'action' => SynonymAdditions::ACTION, 'word' => "{$odd}nater", 'answer' => 'add' ) ) );
		wp_cache_flush();
		$check( ! str_contains( (string) get_option( Synonyms::OPTION ), "{$odd}nater" ) && ! str_contains( (string) wp_remote_retrieve_header( $denied, 'location' ), 'addition=' ), 'AC-9 a request without a staff session changes nothing' );
		SynonymAdditions::schedule();
		$check( as_has_scheduled_action( SynonymAdditions::HOOK, array(), SearchIndex::GROUP ), 'AC-9 the words are looked for once a day, in the background' );

		return $ok;
	}
);
