<?php
/**
 * t130: the category, brand and collection screens (specs/066, specs/060, specs/056, specs/064).
 *
 * AC-1: the pictures are chosen with WordPress's media picker on the Add and Edit forms, a collection's own image too;
 *       a wrong or missing value keeps the saved picture and says why; only "Remove" takes it away.
 * AC-2: the Arabic page reads the picture's Arabic alternative text, and an Arabic term's own picture its own.
 * AC-3: a role that may open a screen but not save a field is told so, and is not shown the field (specs/064).
 * AC-4: the category list says which ticked categories the home page shows and which it does not (HOME-05).
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Blocks\TermSections;
use MizzeySite\Catalogue\Collections;
use MizzeySite\Roles\MarketingRole;
use MizzeySite\Storefront\HomeSections;
use MizzeySite\Storefront\TermContent;

require_once __DIR__ . '/_bootstrap.php';

/** What a callback prints. */
function t130_print( callable $fn ): string {
	ob_start();
	$fn();
	return (string) ob_get_clean();
}

run(
	new Scenario( 't130-term-screens', 'SSC-04 to SSC-06, HOME-05, MKT-22: the category, brand and collection screens keep what staff saved and say what they do not save' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag   = 'T130' . wp_rand( 1000, 9999 );
		$terms = array();
		$posts = array();
		$s->on_finish(
			static function () use ( &$terms, &$posts ): void {
				$_POST = array();
				wp_set_current_user( 0 );
				do_action( 'wpml_switch_language', 'en' );
				foreach ( $terms as $t ) {
					wp_delete_term( $t[0], $t[1] );
				}
				foreach ( $posts as $p ) {
					wp_delete_post( $p, true );
				}
			}
		);
		$user = static function ( string $role ) use ( $s, $tag ): int {
			$id = (int) wp_insert_user( array( 'user_login' => strtolower( "{$tag}-{$role}" ), 'user_email' => strtolower( "{$tag}-{$role}@example.com" ), 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
			$s->track_user( $id );
			return $id;
		};
		$manager   = $user( 'shop_manager' );
		$marketing = $user( MarketingRole::ROLE );
		do_action( 'wpml_switch_language', 'en' );
		$picture = static function ( string $alt ) use ( &$posts, $tag ): int {
			$id = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => "{$tag} {$alt}", 'post_status' => 'inherit' ), ABSPATH . 'wp-includes/images/w-logo-blue.png' );
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
			wp_update_attachment_metadata( $id, array( 'width' => 80, 'height' => 80, 'file' => 'w-logo-blue.png' ) );
			$posts[] = $id;
			return $id;
		};
		$make = static function ( string $name, string $taxonomy ) use ( &$terms ): int {
			$t       = wp_insert_term( $name, $taxonomy );
			$terms[] = array( (int) $t['term_id'], $taxonomy );
			return (int) $t['term_id'];
		};
		$image = $picture( "{$tag} summer" );
		$cat   = $make( "{$tag} Kitchen", 'product_cat' );
		$coll  = $make( "{$tag} Summer", Collections::TAXONOMY );
		$post  = static function ( int $term, array $fields ): void {
			$_POST = array( 'mizzey_term_content_nonce' => wp_create_nonce( 'mizzey_term_content' ) ) + $fields;
			TermContent::save( $term );
			$_POST = array();
		};

		// ---- AC-1: the picker ---------------------------------------------------------------------------------------
		wp_set_current_user( $manager );
		foreach ( array( 'product_cat', Collections::TAXONOMY ) as $taxonomy ) {
			$add = t130_print( static fn () => TermContent::addFields( $taxonomy ) );
			$check( str_contains( $add, 'mizzey-picture__choose' ) && str_contains( $add, 'name="mizzey_banner"' ), "AC-1 {$taxonomy}: the Add form has the picture picker" );
			if ( Collections::TAXONOMY === $taxonomy ) {
				$check( str_contains( $add, 'name="mizzey_term_image"' ), 'AC-1 SSC-06 the collection\'s own image is on the Add form too' );
			}
		}
		$post( $coll, array( 'mizzey_banner' => (string) $image, 'mizzey_term_image' => (string) $image ) );
		$saved = static fn ( int $term, string $key ): int => (int) get_term_meta( $term, $key, true );
		$check( $image === $saved( $coll, TermContent::BANNER ), 'AC-1 a chosen picture is saved' );
		$edit = t130_print( static fn () => TermContent::editFields( get_term( $coll ) ) );
		$check( 2 === substr_count( $edit, 'mizzey-picture__choose' ) && 2 === substr_count( $edit, '<img' ) && str_contains( $edit, 'value="' . $image . '"' ), 'AC-1 the Edit form previews each saved picture and holds its value' );
		$notice = static fn (): string => is_callable( array( TermContent::class, 'notices' ) ) ? t130_print( array( TermContent::class, 'notices' ) ) : '';
		$post( $coll, array( 'mizzey_banner' => 'https://example.com/not-in-the-library.jpg', 'mizzey_term_image' => '999999999' ) );
		$said = $notice();
		$check( $image === $saved( $coll, TermContent::BANNER ) && $image === $saved( $coll, TermContent::IMAGE ), 'AC-1 a wrong value keeps the saved pictures (banner ' . $saved( $coll, TermContent::BANNER ) . ', image ' . $saved( $coll, TermContent::IMAGE ) . ')' );
		$check( str_contains( $said, 'not-in-the-library.jpg' ) && str_contains( $said, 'notice-warning' ) && '' === $notice(), 'AC-1 a notice says why, once (' . wp_strip_all_tags( $said ) . ')' );
		$post( $coll, array( 'mizzey_banner' => '' ) );
		$check( $image === $saved( $coll, TermContent::BANNER ) && '' !== $notice(), 'AC-1 an empty value alone keeps the saved picture and says so' );
		$post( $coll, array() );
		$check( $image === $saved( $coll, TermContent::BANNER ), 'AC-1 a field that did not arrive keeps the saved picture' );
		$post( $cat, array( 'tag_ID' => (string) $coll, 'mizzey_banner' => (string) $image ) );
		$check( 0 === $saved( $cat, TermContent::BANNER ), 'AC-1 another term saved in the same request does not take the form\'s picture' );
		$post( $coll, array( 'mizzey_banner' => '', 'mizzey_banner_remove' => '1' ) );
		$check( 0 === $saved( $coll, TermContent::BANNER ) && $image === $saved( $coll, TermContent::IMAGE ) && '' === $notice(), 'AC-1 Remove takes the picture away, and only that one' );

		// ---- AC-2: the Arabic alternative text ----------------------------------------------------------------------
		$post( $cat, array( 'mizzey_banner' => (string) $image ) );
		$trid = apply_filters( 'wpml_element_trid', null, (int) get_term( $cat, 'product_cat' )->term_taxonomy_id, 'tax_product_cat' );
		do_action( 'wpml_switch_language', 'ar' );
		$ar = $make( "{$tag} المطبخ", 'product_cat' );
		do_action( 'wpml_switch_language', 'en' );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( $ar, 'product_cat' )->term_taxonomy_id, 'element_type' => 'tax_product_cat', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$image_ar = $picture( "{$tag} صيف" );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $image, 'element_type' => 'post_attachment', 'trid' => false, 'language_code' => 'en', 'source_language_code' => null ) );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $image_ar, 'element_type' => 'post_attachment', 'trid' => apply_filters( 'wpml_element_trid', null, $image, 'post_attachment' ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$alt = static function ( int $term, string $lang ): string {
			wp_cache_flush();
			do_action( 'wpml_switch_language', $lang );
			$record  = get_term( $term, 'product_cat' );
			$content = $record instanceof \WP_Term ? TermContent::content( $record ) : null;
			do_action( 'wpml_switch_language', 'en' );
			return (string) ( $content['banner']['alt'] ?? '' );
		};
		$check( "{$tag} summer" === $alt( $cat, 'en' ) && "{$tag} صيف" === $alt( $ar, 'ar' ), 'AC-2 SSC-12 the shared banner is described in English on the English page and in Arabic on the Arabic page (' . $alt( $ar, 'ar' ) . ')' );
		$own = $picture( "{$tag} خاص" );
		update_term_meta( $ar, TermContent::BANNER, $own );
		$check( "{$tag} خاص" === $alt( $ar, 'ar' ) && "{$tag} summer" === $alt( $cat, 'en' ), 'AC-2 an Arabic term\'s own picture keeps its own description; the English page is unchanged' );

		// ---- AC-3: the Marketing role -------------------------------------------------------------------------------
		$fields  = array( 'name="mizzey_on_home' => 'home page', 'name="mizzey_banner' => 'picture', 'name="mizzey_seo[title]' => 'search engine', 'data-mizzey-order' => 'order' );
		$product = $s->simple_product( "{$tag} pan", '100', null );
		wp_set_object_terms( $product->get_id(), array( $coll ), Collections::TAXONOMY );
		$screen = static fn (): string => t130_print(
			static function () use ( $coll ): void {
				do_action( Collections::TAXONOMY . '_add_form_fields', Collections::TAXONOMY );
				do_action( Collections::TAXONOMY . '_edit_form_fields', get_term( $coll ), Collections::TAXONOMY );
				do_action( Collections::TAXONOMY . '_edit_form', get_term( $coll ), Collections::TAXONOMY );
			}
		);
		wp_set_current_user( $manager );
		$for_manager = $screen();
		wp_set_current_user( $marketing );
		$check( current_user_can( get_taxonomy( Collections::TAXONOMY )->cap->edit_terms ), 'AC-3 the Marketing role opens the Collections screen' );
		$for_marketing = $screen();
		foreach ( $fields as $name => $what ) {
			$check( str_contains( $for_manager, $name ) && ! str_contains( $for_marketing, $name ), "AC-3 the {$what} fields are shown to the shop manager and not to the Marketing role" );
		}
		$check( 2 === substr_count( $for_marketing, 'mizzey-term-access' ) && ! preg_match( '/name=.mizzey_[a-z_]*nonce/', $for_marketing ), 'AC-3 the Marketing role is told why, once on each form, with no form to lose' );
		$post( $coll, array( 'mizzey_term_image' => '', 'mizzey_term_image_remove' => '1' ) );
		$check( $image === $saved( $coll, TermContent::IMAGE ) && ! current_user_can( 'manage_product_terms' ), 'AC-3 MKT-22 what the role may do is not widened' );

		// ---- AC-4: the eighth category ------------------------------------------------------------------------------
		wp_set_current_user( $manager );
		for ( $i = 1; $i <= TermSections::CATEGORY_TILES + 1; $i++ ) {
			$id = $make( "{$tag} Tile {$i}", 'product_cat' );
			update_term_meta( $id, HomeSections::ON_HOME, 'yes' );
			update_term_meta( $id, HomeSections::POSITION, 0 );
		}
		wp_cache_flush();
		$all   = array_column( HomeSections::onHome( 'product_cat' ), 'id' );
		$said  = is_callable( array( HomeSections::class, 'listNotice' ) ) ? t130_print( array( HomeSections::class, 'listNotice' ) ) : '';
		$last  = end( $all );
		$first = $all[0];
		$place = static fn ( int $id ): string => is_callable( array( HomeSections::class, 'column' ) ) ? trim( wp_strip_all_tags( HomeSections::column( '', HomeSections::COLUMN, $id ) ) ) : '';
		$check( str_contains( $said, esc_html( get_term( $first )->name ) ) && str_contains( $said, esc_html( get_term( $last )->name ) ), 'AC-4 HOME-05 the list names the categories the home page shows and the rest (' . mb_substr( wp_strip_all_tags( $said ), 0, 400 ) . ')' );
		$check( 'Shown, 1' === $place( $first ) && 'Ticked, not shown' === $place( $last ) && '' === $place( $cat ), 'AC-4 each row says its place, that it is not shown, or nothing' );

		return $ok;
	}
);
