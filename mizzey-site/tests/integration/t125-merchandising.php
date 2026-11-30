<?php
/**
 * t125: what staff set to merchandise the shop front (spec 066, "Merchandising by staff"; specs/060, specs/061).
 *
 * A. MER-02, SSC-23: the Featured star: a source of the home Products and Deals sections; first after the hand
 *    positions in a category, collection or brand list in the store's own order; not in a sort the shopper chose, not
 *    in a search; the same in Arabic.
 * B. SSC-06, MER-03: a home row fed by a collection or category follows its staff order, then the newest; an order
 *    given as an array raises no warning.
 * C. MER-03: the order box reaches every product of a list of any size, by search and by page; what it saves is the
 *    order; a product that joins later comes after the positioned ones, newest first; only its own staff may read it.
 * D. SSC-09: banners: targets in both languages, the order between banners, the states in Cairo time, the history of
 *    dates and places, the block, and the public function with its cache.
 * E. PLP-06: an attribute switched off is no filter; every attribute is on until then.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Blocks\ProductSections;
use MizzeySite\Catalogue\Collections;
use MizzeySite\Storefront\Listing;
use MizzeySite\Storefront\ManualOrder;
use MizzeySite\Storefront\Promotions;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

run(
	new Scenario( 't125-merchandising', 'MER-02, MER-03, SSC-06, SSC-09, SSC-23, PLP-06: merchandising set by staff' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$part = static function ( string $name, callable $fn ) use ( $check ): void {
			try {
				$fn();
			} catch ( \Throwable $e ) {
				$check( false, $name . ' stopped: ' . $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() );
			}
		};
		$tag   = 'T125' . wp_rand( 1000, 9999 );
		$terms = array();
		$posts = array();
		$s->on_finish( static function () use ( &$terms, &$posts ): void {
			wp_set_current_user( 0 );
			foreach ( $posts as $p ) { wp_delete_post( $p, true ); }
			foreach ( $terms as $t ) { wp_delete_term( $t[0], $t[1] ); }
		} );
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		do_action( 'wpml_switch_language', 'en' );
		$term = static function ( string $name, string $tax, array $args = array() ) use ( &$terms ): int {
			$t       = wp_insert_term( $name, $tax, $args );
			$terms[] = array( (int) $t['term_id'], $tax );
			return (int) $t['term_id'];
		};
		$cat   = $term( "{$tag} Kitchen", 'product_cat' );
		$coll  = $term( "{$tag} Summer", Collections::TAXONOMY );
		$brand = $term( "{$tag} Maker", 'product_brand' );
		$ids   = array();
		foreach ( array( 'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo' ) as $i => $name ) {
			$p = $s->simple_product( "{$tag} {$name}", (string) ( 100 + $i * 10 ) . '.00', null );
			$p->set_date_created( time() - ( 10 - $i ) * HOUR_IN_SECONDS ); // Echo is the newest.
			$p->save();
			wp_set_object_terms( $p->get_id(), array( $cat ), 'product_cat' );
			wp_set_object_terms( $p->get_id(), array( $coll ), Collections::TAXONOMY );
			wp_set_object_terms( $p->get_id(), array( $brand ), 'product_brand' );
			$ids[ $name ] = $p->get_id();
		}
		$ar_term = static function ( int $id, string $tax, string $name ) use ( $tag, $term ): int {
			$trid = apply_filters( 'wpml_element_trid', null, (int) get_term( $id, $tax )->term_taxonomy_id, 'tax_' . $tax );
			do_action( 'wpml_switch_language', 'ar' );
			$ar = $term( "{$tag} {$name}", $tax, array( 'slug' => strtolower( $tag ) . '-' . $tax . '-ar' ) );
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( $ar, $tax )->term_taxonomy_id, 'element_type' => 'tax_' . $tax, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			return $ar;
		};
		$ar_cat = $ar_term( $cat, 'product_cat', 'المطبخ' );
		foreach ( $ids as $id ) {
			$sitepress->make_duplicate( $id, 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $id, 'product', false, 'ar' );
			$s->track_post( $ar );
			wp_set_object_terms( $ar, array( $ar_cat ), 'product_cat' );
		}
		$ar_of  = static fn ( int $id, string $type = 'product' ): int => (int) apply_filters( 'wpml_object_id', $id, $type, false, 'ar' );
		$listed = static function ( string $body ) use ( $tag ): array {
			$pos = array();
			foreach ( array( 'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo' ) as $name ) {
				$at = strpos( $body, "{$tag} {$name}" );
				if ( false !== $at ) {
					$pos[ $name ] = $at;
				}
			}
			asort( $pos );
			return array_keys( $pos );
		};
		$page = static function ( string $url ): string {
			wp_cache_flush();
			$r = wp_remote_get( $url, array( 'timeout' => 90 ) );
			$b = (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $r ), $b );
			return (string) preg_replace( '#<head\b.*?</head>#is', '', $b );
		};
		$term_url = static function ( int $id, string $tax, string $lang = 'en' ): string {
			do_action( 'wpml_switch_language', $lang );
			$url = (string) get_term_link( $id, $tax );
			do_action( 'wpml_switch_language', 'en' );
			return $url;
		};
		$names = static fn ( array $found ): array => array_values( array_map( static fn ( $id ) => str_replace( "{$tag} ", '', get_the_title( $id ) ), $found ) );
		$mine  = static fn ( array $found ): array => array_values( array_filter( $found, static fn ( $id ) => str_contains( get_the_title( $id ), $tag ) ) );
		$save  = static function ( int $term_id, array $now, array $was, string $nonce = '' ) use ( $admin ): void {
			wp_set_current_user( $admin );
			$_POST = array( 'mizzey_manual_order_nonce' => '' !== $nonce ? $nonce : wp_create_nonce( 'mizzey_manual_order' ), 'mizzey_order' => implode( ',', $now ), 'mizzey_order_was' => implode( ',', $was ) );
			ManualOrder::save( $term_id );
			$_POST = array();
			wp_set_current_user( 0 );
		};
		$position = static function ( int $term_id, int $id, int $at ): void { update_post_meta( $id, ManualOrder::PREFIX . $term_id, $at ); };

		// ---- A: the Featured star -------------------------------------------------------------------------------------
		$part( 'A', static function () use ( $check, $ids, $cat, $coll, $brand, $ar_cat, $ar_of, $listed, $page, $term_url, $names, $mine, $position, $tag ): void {
			// The star, as the products list sets it: on Bravo and Delta.
			foreach ( array( 'Bravo', 'Delta' ) as $name ) {
				$p = wc_get_product( $ids[ $name ] );
				$p->set_featured( true );
				$p->save();
			}
			wp_cache_flush();
			$flag = static fn ( string $name ): bool => has_term( 'featured', 'product_visibility', $ar_of( $ids[ $name ] ) );
			$check( $flag( 'Bravo' ) && $flag( 'Delta' ) && ! $flag( 'Alpha' ), 'A MER-02 the star set on the English product is on its Arabic record' );

			$home = $mine( ProductSections::productIds( array( 'source' => 'featured', 'count' => 24 ) ) );
			$check( array( 'Delta', 'Bravo' ) === $names( $home ), 'A MER-02 the home source "Featured products" lists the starred products, the newest first while staff set no order (' . wp_json_encode( $names( $home ) ) . ')' );
			wp_update_post( array( 'ID' => $ids['Delta'], 'menu_order' => 5 ) );
			$home = $mine( ProductSections::productIds( array( 'source' => 'featured', 'count' => 24 ) ) );
			wp_update_post( array( 'ID' => $ids['Delta'], 'menu_order' => 0 ) );
			$check( array( 'Bravo', 'Delta' ) === $names( $home ), 'A MER-02 that source follows the staff\'s store order (' . wp_json_encode( $names( $home ) ) . ')' );
			do_action( 'wpml_switch_language', 'ar' );
			$home = $mine( ProductSections::productIds( array( 'source' => 'featured', 'count' => 24 ) ) );
			do_action( 'wpml_switch_language', 'en' );
			$check( array( $ar_of( $ids['Delta'] ), $ar_of( $ids['Bravo'] ) ) === $home, 'A MER-02 SSC-12 in Arabic the source lists their Arabic records' );
			foreach ( array( 'products', 'deals' ) as $block ) {
				$type = \WP_Block_Type_Registry::get_instance()->get_registered( "mizzey/{$block}" );
				$check( in_array( 'featured', (array) ( $type->attributes['source']['enum'] ?? array() ), true ), "A MER-02 the {$block} section's editor accepts the source" );
			}

			$want = array( 'Delta', 'Bravo', 'Echo', 'Charlie', 'Alpha' ); // Featured newest first, then the rest newest first.
			$got  = $listed( $page( $term_url( $cat, 'product_cat' ) ) );
			$check( $want === $got, 'A SSC-23 a category in the store\'s order: the featured first, then the rest, newest first (' . wp_json_encode( $got ) . ')' );
			$got = $listed( $page( $term_url( $coll, Collections::TAXONOMY ) ) );
			$check( $want === $got, 'A SSC-23 a collection the same (' . wp_json_encode( $got ) . ')' );
			$got = $listed( $page( $term_url( $brand, 'product_brand' ) ) );
			$check( $want === $got, 'A SSC-23 a brand the same (' . wp_json_encode( $got ) . ')' );
			foreach ( array( 'Charlie' => 1, 'Alpha' => 2 ) as $name => $at ) {
				$position( $cat, $ids[ $name ], $at );
				$position( $cat, $ar_of( $ids[ $name ] ), $at );
			}
			$got     = $listed( $page( $term_url( $cat, 'product_cat' ) ) );
			$ar      = $listed( $page( $term_url( $ar_cat, 'product_cat', 'ar' ) ) );
			$by_hand = array( 'Charlie', 'Alpha', 'Delta', 'Bravo', 'Echo' );
			$check( $by_hand === $got && $by_hand === $ar, 'A MER-03 the positions set by hand stay first, then the featured, then the rest, in both languages (' . wp_json_encode( array( $got, $ar ) ) . ')' );
			$got = $listed( $page( add_query_arg( 'orderby', 'price', $term_url( $cat, 'product_cat' ) ) ) );
			$check( array( 'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo' ) === $got, 'A a sort the shopper chose is left as it is (' . wp_json_encode( $got ) . ')' );
			$in  = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( $cat ) ) );
			$sql = ( new \WP_Query( array( 'post_type' => 'product', 's' => $tag, 'orderby' => 'menu_order', 'tax_query' => $in ) ) )->request // phpcs:ignore WordPress.DB.SlowDBQuery
				. ( new \WP_Query( array( 'post_type' => 'product', 'search' => $tag, 'orderby' => 'menu_order', 'tax_query' => $in ) ) )->request; // phpcs:ignore WordPress.DB.SlowDBQuery
			$check( ! str_contains( $sql, 'mzfeat' ) && ! str_contains( $sql, 'mzpos' ), 'A a search within a category keeps the search\'s own order' );
		} );

		// ---- B: a home row in its collection's order --------------------------------------------------------------------
		$part( 'B', static function () use ( $check, $ids, $cat, $coll, $ar_of, $names, $position ): void {
			$warned = array();
			set_error_handler( static function ( int $no, string $text ) use ( &$warned ): bool { $warned[] = $text; return true; } ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			foreach ( array( 'Echo' => 2, 'Alpha' => 1 ) as $name => $at ) {
				$position( $coll, $ids[ $name ], $at );
			}
			$row_coll = $names( ProductSections::productIds( array( 'source' => 'collection', 'term' => $coll ) ) );
			$row_cat  = $names( ProductSections::productIds( array( 'source' => 'category', 'term' => $cat ) ) );
			new \WP_Query( array( 'post_type' => 'product', 'orderby' => array( 'date' => 'DESC' ), 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( $cat ) ) ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			restore_error_handler();
			$check( array( 'Alpha', 'Echo', 'Delta', 'Bravo', 'Charlie' ) === $row_coll, 'B SSC-06 a home row fed by a collection is in the collection\'s order (' . wp_json_encode( $row_coll ) . ')' );
			$check( array( 'Charlie', 'Alpha', 'Delta', 'Bravo', 'Echo' ) === $row_cat, 'B MER-03 a home row fed by a category is in the category\'s order (' . wp_json_encode( $row_cat ) . ')' );
			$check( array() === $warned, 'B an order given as an array raises no PHP warning (' . wp_json_encode( array_values( array_unique( $warned ) ) ) . ')' );
			do_action( 'wpml_switch_language', 'ar' );
			$ar = ProductSections::productIds( array( 'source' => 'category', 'term' => $cat ) );
			do_action( 'wpml_switch_language', 'en' );
			$check( $ar_of( $ids['Charlie'] ) === ( $ar[0] ?? 0 ) && $ar_of( $ids['Alpha'] ) === ( $ar[1] ?? 0 ), 'B SSC-12 the Arabic row is in the same order' );
		} );

		// ---- C: the order box ---------------------------------------------------------------------------------------------
		$part( 'C', static function () use ( $check, $tag, $term, $admin, $save, $sitepress, $ar_of, &$posts ): void {
			$big = $term( "{$tag} Big", Collections::TAXONOMY );
			$all = array();
			for ( $i = 1; $i <= 230; $i++ ) {
				$id = (int) wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => sprintf( '%s Item %03d', $tag, $i ), 'post_date' => gmdate( 'Y-m-d H:i:s', time() - ( 400 - $i ) * MINUTE_IN_SECONDS ) ) );
				wp_set_object_terms( $id, array( $big ), Collections::TAXONOMY );
				$posts[]   = $id;
				$all[ $i ] = $id;
			}
			do_action( 'rest_api_init' );
			$ask = static function ( array $args, int $user ) use ( $big ): \WP_REST_Response {
				wp_set_current_user( $user );
				$r = new \WP_REST_Request( 'GET', '/mizzey/v1/product-order' );
				$r->set_query_params( $args + array( 'taxonomy' => Collections::TAXONOMY, 'term' => $big ) );
				$out = rest_ensure_response( rest_do_request( $r ) );
				wp_set_current_user( 0 );
				return $out;
			};
			$save( $big, array( $all[7], $all[3], $all[225] ), array() );
			$row = static fn (): array => array_map( static fn ( $id ) => (int) substr( get_the_title( $id ), -3 ), ProductSections::productIds( array( 'source' => 'collection', 'term' => $big, 'count' => 6 ) ) );
			$got = $row();
			$check( array( 7, 3, 225, 230, 229, 228 ) === $got, 'C MER-03 what the box saves is the order, the rest newest first (' . wp_json_encode( $got ) . ')' );
			$seen = array();
			for ( $n = 1; $n <= 30; $n++ ) {
				$batch = (array) ( $ask( array( 'page' => $n ), $admin )->get_data()['products'] ?? array() );
				$seen  = array_merge( $seen, array_column( $batch, 'id' ) );
				if ( array() === $batch ) {
					break;
				}
			}
			$check( 230 === count( array_unique( $seen ) ) && 230 === count( $seen ) && array( $all[7], $all[3], $all[225], $all[230] ) === array_slice( $seen, 0, 4 ), 'C MER-03 every product of a collection of 230 is reached page by page, in the order the shop shows (' . count( array_unique( $seen ) ) . ')' );
			$found = (array) ( $ask( array( 'search' => "{$tag} Item 007" ), $admin )->get_data()['products'] ?? array() );
			$check( array( $all[7] ) === array_column( $found, 'id' ), 'C MER-03 and found by name' );
			$check( in_array( $ask( array(), 0 )->get_status(), array( 401, 403 ), true ), 'C the list is answered to staff with the permission only' );
			$save( $big, array( $all[225], $all[7] ), array( $all[7], $all[3], $all[225] ) );
			$got = $row();
			$check( array( 225, 7, 230 ) === array_slice( $got, 0, 3 ) && '' === get_post_meta( $all[3], ManualOrder::PREFIX . $big, true ), 'C MER-03 moved and taken out (' . wp_json_encode( $got ) . ')' );
			$save( $big, array( $all[1] ), array( $all[225], $all[7] ), 'wrong' );
			$check( array( 225, 7 ) === array_slice( $row(), 0, 2 ), 'C AC-4 a wrong nonce changes nothing' );
			$new     = (int) wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => "{$tag} Item 231" ) );
			$posts[] = $new;
			wp_set_object_terms( $new, array( $big ), Collections::TAXONOMY );
			$check( array( 225, 7, 231, 230 ) === array_slice( $row(), 0, 4 ), 'C C1 a product that joins later comes after the positioned ones, newest first (' . wp_json_encode( $row() ) . ')' );
			// Translated after the order was set: its Arabic record takes the position.
			$sitepress->make_duplicate( $all[225], 'ar' );
			$posts[] = $ar_of( $all[225] );
			wp_cache_flush();
			$check( '1' === get_post_meta( $ar_of( $all[225] ), ManualOrder::PREFIX . $big, true ), 'C SSC-12 a product translated after the order was set takes its position in Arabic' );
			wp_set_current_user( $admin );
			ob_start();
			\MizzeySite\Storefront\ProductOrderBox::box( get_term( $big ), Collections::TAXONOMY );
			$box = (string) ob_get_clean();
			wp_set_current_user( 0 );
			$check( str_contains( $box, 'data-order-move="up"' ) && str_contains( $box, 'data-order-move="down"' ) && ! str_contains( $box, 'type="number"' ) && str_contains( $box, "{$tag} Item 225" ), 'C D3 each positioned product has Move up and Move down buttons, and no number to type' );
		} );

		// ---- D: promotional banners -----------------------------------------------------------------------------------------
		$part( 'D', static function () use ( $check, $tag, $cat, $ar_cat, $admin, $sitepress, $ar_of, &$posts ): void {
			$page = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} Offers" ) );
			$sitepress->make_duplicate( $page, 'ar' );
			$page_ar = $ar_of( $page, 'page' );
			$posts   = array_merge( $posts, array( $page, $page_ar ) );
			$cairo   = static fn ( int $t ): string => ( new \DateTimeImmutable( '@' . $t ) )->setTimezone( new \DateTimeZone( 'Africa/Cairo' ) )->format( 'Y-m-d\TH:i' );
			// As the screen saves: the post is updated with the box's fields in the request.
			$set = static function ( int $id, string $start, string $end, array $to ) use ( $admin ): void {
				wp_set_current_user( $admin );
				$_POST = array( 'mizzey_promo_nonce' => wp_create_nonce( 'mizzey_promo' ), 'mizzey_promo_start' => $start, 'mizzey_promo_end' => $end, 'mizzey_promo_targets' => $to['places'] ?? array(), 'mizzey_promo_pages' => $to['pages'] ?? array(), 'mizzey_promo_categories' => $to['categories'] ?? array() );
				wp_update_post( array( 'ID' => $id ) );
				$_POST = array();
				wp_set_current_user( 0 );
			};
			$make = static function ( string $name, string $status = 'publish' ) use ( &$posts, $tag ): int {
				$id      = (int) wp_insert_post( array( 'post_type' => Promotions::TYPE, 'post_status' => $status, 'post_title' => "{$tag} {$name}", 'post_content' => "<!-- wp:paragraph --><p>{$tag} {$name} words</p><!-- /wp:paragraph -->" ) );
				$posts[] = $id;
				return $id;
			};
			$titles = static fn ( array $live ): array => array_values( array_map( static fn ( array $b ) => str_replace( "{$tag} ", '', $b['title'] ), array_filter( $live, static fn ( array $b ) => str_contains( $b['title'], $tag ) ) ) );
			// Chosen on the Arabic page and the Arabic category: the same places as the English ones.
			$one = $make( 'One' );
			$two = $make( 'Two' );
			$set( $one, '', '', array( 'pages' => array( (string) $page_ar ), 'categories' => array( (string) $ar_cat ) ) );
			$set( $two, '', '', array( 'pages' => array( (string) $page ) ) );
			$kept = get_post_meta( $one, Promotions::TARGETS, true );
			$check( array( "page:{$page}", "product_cat:{$cat}" ) === $kept, 'D SSC-09 a page and a category chosen in either language are kept as one place (' . wp_json_encode( $kept ) . ')' );
			$check( array( 'Two', 'One' ) === $titles( Promotions::live( "page:{$page}" ) ) && array( 'Two', 'One' ) === $titles( Promotions::live( "page:{$page_ar}", 'en' ) ) && array( 'One' ) === $titles( Promotions::live( "product_cat:{$ar_cat}", 'en' ) ), 'D SSC-09 several banners on one place, the newest first while staff set no order; the same place asked in either language' );
			$set( $one, '', '', array( 'pages' => array( (string) $page, '999999999' ) ) );
			$check( array( "page:{$page}" ) === get_post_meta( $one, Promotions::TARGETS, true ), 'D a page that does not exist is not kept' );
			// The order between banners.
			$order = static fn (): array => $titles( Promotions::live( "page:{$page}" ) );
			wp_set_current_user( $admin );
			Promotions::move( $one, 'up' );
			wp_set_current_user( 0 );
			$check( array( 'One', 'Two' ) === $order(), 'D SSC-09 Move up puts the banner before the other (' . wp_json_encode( $order() ) . ')' );
			wp_set_current_user( $admin );
			Promotions::move( $one, 'down' );
			wp_set_current_user( 0 );
			$check( array( 'Two', 'One' ) === $order(), 'D SSC-09 and Move down after it' );
			$check( false === Promotions::move( $one, 'up' ) && array( 'Two', 'One' ) === $order(), 'D an account without the permission moves nothing' );
			// Cairo time and the states.
			$set( $one, '2027-01-10T20:00', '2027-01-12T20:00', array( 'pages' => array( (string) $page ) ) );
			$at = ( new \DateTimeImmutable( '2027-01-10 20:00', new \DateTimeZone( 'Africa/Cairo' ) ) )->getTimestamp();
			$check( (string) $at === get_post_meta( $one, Promotions::START, true ), 'D SSC-09 the times are Cairo\'s, whatever the site\'s time zone' );
			$st = static fn ( int $now ): string => Promotions::state( get_post( $one ), $now );
			$check( array( 'scheduled', 'live', 'ended' ) === array( $st( $at - 1 ), $st( $at ), $st( $at + 2 * DAY_IN_SECONDS ) ), 'D SSC-09 Scheduled, Live and Ended by the clock (' . wp_json_encode( array( $st( $at - 1 ), $st( $at ), $st( $at + 2 * DAY_IN_SECONDS ) ) ) . ')' );
			$check( 'off' === Promotions::state( get_post( $make( 'Draft', 'draft' ) ) ) && 'off' === Promotions::state( get_post( $make( 'Nowhere' ) ) ), 'D SSC-09 Off: not published, or with no place chosen' );
			$ask = static fn ( int $now ): array => $titles( Promotions::live( "page:{$page}", 'en', $now ) );
			$check( array( 'Two' ) === $ask( $at - 1 ) && array( 'Two', 'One' ) === $ask( $at ) && array( 'Two' ) === $ask( $at + 2 * DAY_IN_SECONDS ), 'D SSC-09 the public function answers only what is live at each moment, start included and end excluded' );
			// What is kept between requests: dropped on a change, and at the next start or end.
			$check( is_array( get_transient( Promotions::CACHE . 'en' ) ), 'D the list of banners is kept' );
			wp_update_post( array( 'ID' => $two, 'post_title' => "{$tag} Second" ) );
			$check( false === get_transient( Promotions::CACHE . 'en' ) && array( 'Second' ) === $order(), 'D a change to a banner drops it at once' );
			update_post_meta( $two, Promotions::END, (string) ( time() - 5 ) );
			$check( array() === $order(), 'D a change to its dates too' );
			delete_post_meta( $two, Promotions::END );
			wp_trash_post( $two );
			$binned = $order();
			wp_untrash_post( $two );
			wp_publish_post( $two );
			$check( array() === $binned && array( 'Second' ) === $order(), 'D and the bin, both ways' );
			$soon = time() + 300;
			$set( $two, '', $cairo( $soon ), array( 'pages' => array( (string) $page ) ) );
			Promotions::schedule(); // As the request's end does.
			$next = (int) wp_next_scheduled( Promotions::EDGE );
			$check( abs( $next - ( $soon - $soon % 60 ) ) <= 1, 'D an event waits at the next start or end (' . ( $next - time() ) . ' s)' );
			set_transient( Promotions::CACHE . 'en', array(), 60 );
			do_action( Promotions::EDGE );
			$check( array( 'Second' ) === $order(), 'D when it runs, what was kept is dropped' );
			// In Arabic: the banner's Arabic version on the original's dates, places and order.
			$sitepress->make_duplicate( $two, 'ar' );
			$two_ar  = $ar_of( $two, Promotions::TYPE );
			$posts[] = $two_ar;
			delete_post_meta( $two_ar, '_icl_lang_duplicate_of' );
			wp_update_post( array( 'ID' => $two_ar, 'post_title' => "{$tag} عرض" ) );
			$check( array( 'عرض' ) === $titles( Promotions::live( "page:{$page}", 'ar' ) ) && array( 'Second' ) === $titles( Promotions::live( "page:{$page_ar}", 'en' ) ), 'D SSC-12 each language gets its own version' );
			$set( $two_ar, '', '', array( 'places' => array( 'all' ) ) );
			$check( array( "page:{$page}" ) === get_post_meta( $two, Promotions::TARGETS, true ) && array() === $titles( Promotions::live( 'shop', 'ar' ) ), 'D a save of the translation does not change the dates or places' );
			// The history of dates and places (SSC-14).
			$set( $one, '2027-02-01T10:00', '', array( 'places' => array( 'home' ) ) );
			$revs = array_values( wp_get_post_revisions( $one ) );
			$kept = array_map( static fn ( $r ) => array_values( array_filter( (array) get_metadata( 'post', $r->ID, Promotions::TARGETS, true ) ) ), $revs );
			$back = array_search( array( "page:{$page}" ), $kept, true );
			$check( in_array( array( 'home' ), $kept, true ) && false !== $back, 'D SSC-14 each change of dates or places is a revision (' . wp_json_encode( $kept ) . ')' );
			if ( false !== $back ) {
				wp_restore_post_revision( $revs[ $back ]->ID );
			}
			$check( array( "page:{$page}" ) === get_post_meta( $one, Promotions::TARGETS, true ), 'D SSC-14 restoring it puts the places back' );
			// The block.
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'mizzey/promo-banners' );
			$check( null !== $type && array() !== $type->editor_script_handles && 'integer' === ( $type->attributes['banner']['type'] ?? '' ), 'D SSC-09 the block has an editor script, so it can be placed in a page by hand' );
			$block = static fn (): string => render_block( array( 'blockName' => 'mizzey/promo-banners', 'attrs' => array( 'banner' => $two ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
			$check( str_contains( $block(), "{$tag} Two words" ), 'D SSC-09 a chosen banner shows where the block is placed' );
			do_action( 'wpml_switch_language', 'ar' );
			wp_update_post( array( 'ID' => $two_ar, 'post_content' => "<!-- wp:paragraph --><p>{$tag} كلمات</p><!-- /wp:paragraph -->" ) );
			$in_ar = $block();
			do_action( 'wpml_switch_language', 'en' );
			$check( str_contains( $in_ar, "{$tag} كلمات" ), 'D SSC-12 in Arabic the block shows its Arabic version' );
			update_post_meta( $two, Promotions::END, (string) ( time() - 5 ) );
			$check( '' === $block(), 'D SSC-09 and not outside its dates' );
			wp_set_current_user( $admin );
			ob_start();
			Promotions::box( get_post( $one ) );
			$box = (string) ob_get_clean();
			wp_set_current_user( 0 );
			$check( str_contains( $box, 'name="mizzey_promo_pages[]"' ) && str_contains( $box, "{$tag} Offers" ) && str_contains( $box, "{$tag} Kitchen" ) && ! str_contains( $box, 'type="text"' ), 'D SSC-09 places are picked by name, no id to type' );
		} );

		// ---- E: an attribute as a filter ------------------------------------------------------------------------------------
		$part( 'E', static function () use ( $check, $s, $tag, $admin ): void {
			$slug = 't125' . wp_rand( 100, 999 );
			$id   = (int) wc_create_attribute( array( 'name' => "{$tag} Finish", 'slug' => $slug ) );
			$s->on_finish( static function () use ( $id ): void { $_POST = array(); $_GET = array(); wp_set_current_user( 0 ); wc_delete_attribute( $id ); } );
			$param = 'filter_' . $slug;
			$field = 'mizzey_attribute_filter';
			$check( in_array( $param, Listing::filterParams(), true ), 'E PLP-06 a new attribute is a filter until staff switch it off' );
			wp_set_current_user( $admin );
			$_POST = array( $field . '_nonce' => wp_create_nonce( $field ) );
			wc_update_attribute( $id, array( 'name' => "{$tag} Finish", 'slug' => $slug ) );
			$check( ! in_array( $param, Listing::filterParams(), true ), 'E PLP-06 switched off, it is no filter' );
			$_POST = array();
			wc_update_attribute( $id, array( 'name' => "{$tag} Finish 2", 'slug' => $slug ) );
			$check( ! in_array( $param, Listing::filterParams(), true ), 'E a change made elsewhere (a program, the REST API) keeps the choice' );
			$_GET[ $param ] = 'matt';
			$check( in_array( $param, Listing::filterParams(), true ), 'E an old address that still carries it shows the filter, so the shopper can take it off' );
			unset( $_GET[ $param ] );
			$_POST = array( $field . '_nonce' => wp_create_nonce( $field ), $field => '1' );
			wc_update_attribute( $id, array( 'name' => "{$tag} Finish", 'slug' => $slug ) );
			$check( in_array( $param, Listing::filterParams(), true ), 'E PLP-06 switched on again, it is a filter' );
		} );

		return $ok;
	}
);
