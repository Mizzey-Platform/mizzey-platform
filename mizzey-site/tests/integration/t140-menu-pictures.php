<?php
/**
 * t140, spec 067: each category's own menu picture (AC-1 to AC-4; NAV-07, NAV-10, SSC-04; context NAV-08, PLP-06).
 *
 * Four top categories in both languages, each with a product so none is empty: Beauty (a child, a category picture and
 * a menu picture), Gifts (no child, both pictures, its menu picture set from the Arabic screen), Home (a child, a
 * category picture only) and Pets (no child, neither). The pictures are drawn here, so nothing is downloaded.
 *
 * AC-1: the category screen's add and edit forms carry the Menu picture field (product_cat only), staff save it from
 * the media library's id, it is kept on the category in the main language, a value that is not a picture or an empty
 * one keeps the saved picture and says so, and only Remove takes it away; a wrong nonce or a person who may not manage
 * categories changes nothing.
 * AC-2: the menu's three boxes (mega 408 x 300, mega-wide 640 x 200, banner 310 x 120) paint the menu picture, in
 * English and Arabic.
 * AC-3: with no menu picture they paint the category picture; with neither, the placeholder.
 * AC-4: the rows, the chips, the Categories tab, the home shortcuts and the category page keep the category picture.
 *
 * The theme's header functions are loaded from the theme beside this plugin. Everything made here is prefixed "mp-"
 * and removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Storefront\CategoryImage;
use MizzeySite\Storefront\HeaderData;
use MizzeySite\Storefront\HomeSections;
use MizzeySite\Storefront\TermContent;

require_once __DIR__ . '/_bootstrap.php';

/** A category's own term_taxonomy_id (as t108). */
function t140_ttid( int $term_id ): int {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'product_cat'", $term_id ) );
}

/** Run something in a language and come back. */
function t140_in( string $lang, callable $fn ) {
	$current = (string) apply_filters( 'wpml_current_language', null );
	do_action( 'wpml_switch_language', $lang );
	$out = $fn();
	do_action( 'wpml_switch_language', $current );
	return $out;
}

/** A picture drawn here, so nothing is downloaded. */
function t140_image( Scenario $s, string $name, int $width, int $height ): int {
	$image = imagecreatetruecolor( $width, $height );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 233, 238, 249 ) );
	imagefilledellipse( $image, (int) ( $width / 2 ), (int) ( $height / 2 ), (int) ( $width * 0.6 ), (int) ( $height * 0.8 ), imagecolorallocate( $image, 255, 106, 74 ) );
	ob_start();
	imagejpeg( $image, null, 80 );
	$file = wp_upload_bits( $name . '.jpg', null, (string) ob_get_clean() );
	if ( ! empty( $file['error'] ) ) {
		throw new \RuntimeException( 'The fixture image could not be written: ' . $file['error'] );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$id = (int) wp_insert_attachment( array( 'post_title' => $name, 'post_mime_type' => 'image/jpeg', 'post_status' => 'inherit' ), $file['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
	$s->on_finish( static fn () => wp_delete_attachment( $id, true ) );
	return $id;
}

/** The src of the picture painted in a place, '' when the place shows the placeholder, null when it is not there. */
function t140_src( string $html, string $place ): ?string {
	if ( 1 === preg_match( '/<img[^>]*data-place="' . preg_quote( $place, '/' ) . '"[^>]*\ssrc="([^"]*)"/', $html, $m ) ) {
		return $m[1];
	}
	return 1 === preg_match( '/class="[^"]*is-empty[^"]*" data-place="' . preg_quote( $place, '/' ) . '"/', $html ) ? '' : null;
}

/** Every picture's src painted in a place. */
function t140_srcs( string $html, string $place ): array {
	preg_match_all( '/<img[^>]*data-place="' . preg_quote( $place, '/' ) . '"[^>]*\ssrc="([^"]*)"/', $html, $m );
	return $m[1];
}

/** A field save as the category screen posts it. */
function t140_save( int $term_id, array $fields, string $nonce = '', bool $add = false ): void {
	$_POST = array_merge( array( 'mizzey_term_content_nonce' => '' !== $nonce ? $nonce : wp_create_nonce( 'mizzey_term_content' ) ), $add ? array() : array( 'tag_ID' => (string) $term_id ), $fields );
	TermContent::save( $term_id );
	$_POST = array();
	wp_cache_flush();
}

run(
	new Scenario( 't140-menu-pictures', 'Spec 067: each category\'s own menu picture in the menu\'s three boxes, with the category picture as the fallback, in both languages' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'mp-' . strtolower( wp_generate_password( 4, false, false ) );

		// The theme's header and its components, from the theme beside this plugin (the run skips the theme).
		$theme = dirname( __DIR__, 3 ) . '/mizzey-theme/inc/';
		foreach ( array( 'icons.php', 'components.php', 'header.php' ) as $file ) {
			if ( is_file( $theme . $file ) ) {
				require_once $theme . $file;
			}
		}
		$check( function_exists( 'MizzeySite\Theme\Header\mega_panel' ), 'the theme\'s header functions are loaded from ' . $theme );

		// ---- Categories in both languages ------------------------------------------------------------------------
		$terms = array();
		$s->on_finish(
			static function () use ( &$terms ): void {
				foreach ( array_reverse( $terms ) as $term ) {
					wp_delete_term( $term, 'product_cat' );
				}
			}
		);
		$category = static function ( string $en, string $ar, int $parent = 0, int $ar_parent = 0 ) use ( &$terms ): array {
			do_action( 'wpml_switch_language', 'en' );
			$made = wp_insert_term( $en, 'product_cat', array( 'parent' => $parent ) );
			$id   = is_wp_error( $made ) ? 0 : (int) $made['term_id'];
			$trid = apply_filters( 'wpml_element_trid', null, t140_ttid( $id ), 'tax_product_cat' );
			do_action( 'wpml_switch_language', 'ar' );
			$arm = wp_insert_term( $ar, 'product_cat', array( 'parent' => $ar_parent ) );
			do_action( 'wpml_switch_language', 'en' );
			$ar_id = is_wp_error( $arm ) ? 0 : (int) $arm['term_id'];
			do_action( 'wpml_set_element_language_details', array( 'element_id' => t140_ttid( $ar_id ), 'element_type' => 'tax_product_cat', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			$terms[] = $id;
			$terms[] = $ar_id;
			return array( $id, $ar_id );
		};
		$names = array(
			'en' => array( 'beauty' => "{$tag} Beauty", 'gifts' => "{$tag} Gifts", 'home' => "{$tag} Home", 'pets' => "{$tag} Pets" ),
			'ar' => array( 'beauty' => "{$tag} الجمال", 'gifts' => "{$tag} الهدايا", 'home' => "{$tag} المنزل", 'pets' => "{$tag} الحيوانات" ),
		);
		$ids = array();
		foreach ( array_keys( $names['en'] ) as $key ) {
			$ids[ $key ] = $category( $names['en'][ $key ], $names['ar'][ $key ] );
		}
		$skin  = $category( "{$tag} Skin care", "{$tag} العناية بالبشرة", $ids['beauty'][0], $ids['beauty'][1] );
		$lamps = $category( "{$tag} Lamps", "{$tag} مصابيح", $ids['home'][0], $ids['home'][1] );
		$cat_a  = t140_image( $s, "{$tag}-catpic-a", 900, 900 );
		$cat_b  = t140_image( $s, "{$tag}-catpic-b", 900, 900 );
		$cat_c  = t140_image( $s, "{$tag}-catpic-c", 900, 900 );
		$menu_a = t140_image( $s, "{$tag}-menupic-a", 1536, 1024 );
		$menu_b = t140_image( $s, "{$tag}-menupic-b", 1536, 1024 );
		update_term_meta( $ids['beauty'][0], 'thumbnail_id', $cat_a );
		update_term_meta( $ids['gifts'][0], 'thumbnail_id', $cat_b );
		update_term_meta( $ids['home'][0], 'thumbnail_id', $cat_c );
		$position = -40;
		foreach ( $ids as $pair ) {
			update_term_meta( $pair[0], HomeSections::ON_HOME, 'yes' );
			update_term_meta( $pair[0], HomeSections::POSITION, $position );
			update_term_meta( $pair[0], 'order', $position );
			$position += 10;
		}
		foreach ( array( $skin[0], $lamps[0], $ids['gifts'][0], $ids['pets'][0] ) as $n => $cat ) {
			$product = $s->simple_product( "{$tag} Product {$n}", '120.00', null );
			wp_set_object_terms( $product->get_id(), array( $cat ), 'product_cat' );
			$sitepress->make_duplicate( $product->get_id(), 'ar' );
			$dup = (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' );
			if ( $dup > 0 ) {
				$s->track_post( $dup );
			}
		}
		foreach ( $terms as $t ) {
			wp_update_term_count_now( array( t140_ttid( $t ) ), 'product_cat' );
		}
		wp_cache_flush();

		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		$shop  = wp_insert_user( array( 'user_login' => "{$tag}-shopper", 'user_pass' => wp_generate_password(), 'user_email' => "{$tag}-shopper@example.invalid", 'role' => 'customer' ) );
		$shop  = is_wp_error( $shop ) ? 0 : (int) $shop;
		if ( $shop > 0 ) {
			$s->track_user( $shop );
		}
		$s->on_finish( static fn () => wp_set_current_user( 0 ) );

		// ---- AC-1: the field on the category screen ----------------------------------------------------------------
		wp_set_current_user( $admin );
		ob_start();
		TermContent::addFields( 'product_cat' );
		$add_cat = (string) ob_get_clean();
		ob_start();
		TermContent::addFields( 'product_brand' );
		$add_brand = (string) ob_get_clean();
		$check( str_contains( $add_cat, 'name="mizzey_menu_image"' ) && str_contains( $add_cat, 'Menu picture' ) && str_contains( $add_cat, 'mizzey_menu_image_remove' ) && str_contains( $add_cat, '3 to 2' ) && ! str_contains( $add_brand, 'mizzey_menu_image' ), 'AC-1 NAV-07 the category add screen has the Menu picture field (choose, remove, the line on its size), and a brand\'s screen has none' );

		t140_save( $ids['beauty'][0], array( 'mizzey_menu_image' => (string) $menu_a ) );
		// Set from the Arabic category's screen: kept on the main-language category, as the category picture is.
		t140_save( $ids['gifts'][1], array( 'mizzey_menu_image' => (string) $menu_b ) );
		$check( $menu_a === (int) get_term_meta( $ids['beauty'][0], CategoryImage::MENU, true ) && $menu_b === (int) get_term_meta( $ids['gifts'][0], CategoryImage::MENU, true ) && '' === (string) get_term_meta( $ids['gifts'][1], CategoryImage::MENU, true ), 'AC-1 SSC-04 staff choose a menu picture from the media library and it is kept on the category in the main language, even when saved from the Arabic screen' );

		ob_start();
		t140_in( 'ar', static fn () => TermContent::editFields( get_term( $ids['beauty'][1], 'product_cat' ) ) );
		$edit_ar = (string) ob_get_clean();
		ob_start();
		TermContent::editFields( get_term( $ids['home'][0], 'product_cat' ) );
		$edit_home = (string) ob_get_clean();
		$check( str_contains( $edit_ar, 'name="mizzey_menu_image" id="mizzey_menu_image" value="' . $menu_a . '"' ) && str_contains( $edit_ar, esc_html( t140_in( 'ar', static fn (): string => __( 'Replace the picture', 'mizzey-site' ) ) ) ) && str_contains( $edit_home, 'name="mizzey_menu_image" id="mizzey_menu_image" value=""' ), 'AC-1 the edit screen shows the saved menu picture, in the Arabic category\'s screen too, and an empty field where there is none' );

		TermContent::takeNotices();
		t140_save( $ids['beauty'][0], array( 'mizzey_menu_image' => 'not-a-picture' ) );
		t140_save( $ids['beauty'][0], array( 'mizzey_menu_image' => '2147483000' ) );
		t140_save( $ids['beauty'][0], array( 'mizzey_menu_image' => '' ) );
		$said = TermContent::takeNotices();
		$check( $menu_a === (int) get_term_meta( $ids['beauty'][0], CategoryImage::MENU, true ) && 2 <= count( array_filter( $said, static fn ( $l ) => str_starts_with( $l, 'Menu picture: ' ) && str_contains( $l, 'is not a picture in the media library, so the saved picture is kept' ) ) ) && [] !== array_filter( $said, static fn ( $l ) => str_starts_with( $l, 'Menu picture: the field was empty' ) ), 'AC-1 a value that is not a picture, or an empty one, keeps the saved menu picture and says so (' . implode( ' | ', $said ) . ')' );

		t140_save( $ids['home'][0], array( 'mizzey_menu_image' => (string) $menu_a ), 'wrong' );
		wp_set_current_user( $shop );
		t140_save( $ids['home'][0], array( 'mizzey_menu_image' => (string) $menu_a ) );
		wp_set_current_user( $admin );
		$check( '' === (string) get_term_meta( $ids['home'][0], CategoryImage::MENU, true ), 'AC-1 FR-004 a wrong nonce, or a person who may not manage categories, sets nothing' );

		// ---- AC-2, AC-3: the menu's three boxes, in both languages -------------------------------------------------
		$url = static fn ( int $id ): string => (string) wp_get_attachment_image_url( $id, 'full' );
		$picks = static fn ( string $file ): string => (string) preg_replace( '/(-\d+x\d+)?\.[a-z]+$/', '', basename( $file ) );
		$same  = static fn ( ?string $src, int $id ) => null !== $src && '' !== $src && $picks( $src ) === $picks( $url( $id ) );
		$boxes = function ( string $lang ) use ( $tag, $names, $check, $same, $menu_a, $menu_b, $cat_c ): array {
			$tree = array_values( array_filter( (array) t140_in( $lang, static fn () => HeaderData::categories() ), static fn ( $n ) => str_contains( (string) $n['name'], $tag ) ) );
			$by   = array_column( $tree, null, 'name' );
			$node = static fn ( string $key ) => $by[ $names[ $lang ][ $key ] ] ?? null;
			$check( 4 === count( $tree ) && null !== $node( 'beauty' ) && null !== $node( 'pets' ), "the menu's data lists the four categories in {$lang}" );
			if ( 4 !== count( $tree ) || null === $node( 'beauty' ) ) {
				return $tree;
			}
			$check( $menu_a === (int) $node( 'beauty' )['menu_image_id'] && $menu_b === (int) $node( 'gifts' )['menu_image_id'] && $cat_c === (int) $node( 'home' )['menu_image_id'] && 0 === (int) $node( 'pets' )['menu_image_id'], "AC-2 AC-3 FR-002 the menu's data carries each category's menu picture, or its category picture, or none, in {$lang}" );
			$levels = array();
			$panel  = static fn ( string $key ): string => (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\mega_panel( $node( $key ), 'p-' . $key, true ) );
			$banner = static function ( string $key ) use ( $lang, $node, &$levels ): string {
				return (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\drawer_level( $node( $key ), 'd-' . $key, 'd-0', $levels ) );
			};
			$check( $same( t140_src( $panel( 'beauty' ), 'mega' ), $menu_a ) && $same( t140_src( $banner( 'beauty' ), 'banner' ), $menu_a ), "AC-2 NAV-07 NAV-10 the mega menu panel (408 x 300) and the phone menu's banner (310 x 120) paint the menu picture, in {$lang}" );
			$check( $same( t140_src( $panel( 'gifts' ), 'mega-wide' ), $menu_b ), "AC-2 NAV-07 the wide panel of a category with no sub-categories (640 x 200) paints the menu picture, in {$lang}" );
			$check( $same( t140_src( $panel( 'home' ), 'mega' ), $cat_c ) && $same( t140_src( $banner( 'home' ), 'banner' ), $cat_c ) && '' === t140_src( $panel( 'pets' ), 'mega-wide' ), "AC-3 with no menu picture the boxes paint the category picture, and with neither the placeholder, in {$lang}" );
			$check( str_contains( $panel( 'beauty' ), 'alt=""' ) && str_contains( $panel( 'gifts' ), 'aria-hidden="true"' ), "FR-005 the menu picture is decorative in the menu, in {$lang}" );
			return $tree;
		};

		foreach ( array( 'en', 'ar' ) as $lang ) {
			$tree = $boxes( $lang );
			if ( 4 !== count( $tree ) ) {
				continue;
			}
			// ---- AC-4: every other place keeps the category picture --------------------------------------------------
			$d     = array( 'tree' => $tree );
			$mega  = (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\mega( $d ) );
			$lv    = array();
			$rows  = (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\drawer_rows( $tree, 'd-0', $lv ) );
			$tabs  = (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\categories_panel( $d ) );
			$keeps = static function ( string $html, string $place ) use ( $same, $cat_a, $cat_b, $menu_a, $menu_b ): bool {
				$srcs = t140_srcs( $html, $place );
				$has  = static fn ( int $id ): bool => [] !== array_filter( $srcs, static fn ( $src ) => $same( $src, $id ) );
				return $has( $cat_a ) && $has( $cat_b ) && ! $has( $menu_a ) && ! $has( $menu_b );
			};
			$menus = array_filter( t140_srcs( $mega, 'mega' ), static fn ( $src ) => $same( $src, $menu_a ) );
			$check( $keeps( $mega, 'row' ) && $keeps( $rows, 'row' ) && $keeps( $tabs, 'tile' ) && [] !== $menus, "AC-4 NAV-08 the menu rows, the phone menu's rows and the Categories tab keep the category picture while the panel paints the menu picture, in {$lang}" );
			$chips = array_column( $tree, 'image_id', 'name' );
			$check( $cat_a === (int) $chips[ $names[ $lang ]['beauty'] ] && $cat_b === (int) $chips[ $names[ $lang ]['gifts'] ], "AC-4 NAV-08 the chips' and rows' picture id stays the category picture, in {$lang}" );
			$home = array_column( array_filter( (array) t140_in( $lang, static fn () => HomeSections::onHome( 'product_cat' ) ), static fn ( $t ) => str_contains( (string) $t['name'], $tag ) ), 'image_id', 'name' );
			$check( 4 === count( $home ) && $cat_a === (int) ( $home[ $names[ $lang ]['beauty'] ] ?? 0 ) && $cat_b === (int) ( $home[ $names[ $lang ]['gifts'] ] ?? 0 ), "AC-4 the home shortcuts keep the category picture, in {$lang}" );
			$term    = get_term( $ids['beauty'][ 'ar' === $lang ? 1 : 0 ], 'product_cat' );
			$content = $term instanceof \WP_Term ? (array) t140_in( $lang, static fn () => TermContent::content( $term ) ) : array();
			$check( $cat_a === (int) ( $content['image_id'] ?? 0 ) && $cat_a === CategoryImage::id( $ids['beauty'][ 'ar' === $lang ? 1 : 0 ] ), "AC-4 PLP-06 the category page's tile keeps the category picture, in {$lang}" );
		}

		// ---- AC-1, AC-3: Remove brings the category picture back ---------------------------------------------------
		t140_save( $ids['beauty'][1], array( 'mizzey_menu_image' => '', 'mizzey_menu_image_remove' => '1' ) );
		$check( '' === (string) get_term_meta( $ids['beauty'][0], CategoryImage::MENU, true ) && $cat_a === CategoryImage::menuId( $ids['beauty'][0] ) && $cat_a === CategoryImage::menuId( $ids['beauty'][1] ), 'AC-1 Remove takes the menu picture away (from the Arabic screen too), and the category picture is back' );
		foreach ( array( 'en', 'ar' ) as $lang ) {
			$tree = array_column( array_filter( (array) t140_in( $lang, static fn () => HeaderData::categories() ), static fn ( $n ) => str_contains( (string) $n['name'], $tag ) ), null, 'name' );
			$node = $tree[ $names[ $lang ]['beauty'] ] ?? null;
			$lv   = array();
			$html = null === $node ? '' : (string) t140_in( $lang, static fn () => \MizzeySite\Theme\Header\mega_panel( $node, 'p', true ) . \MizzeySite\Theme\Header\drawer_level( $node, 'd', 'd-0', $lv ) );
			$check( $same( t140_src( $html, 'mega' ), $cat_a ) && $same( t140_src( $html, 'banner' ), $cat_a ), "AC-3 after Remove the menu boxes paint the category picture again, in {$lang}" );
		}

		// The add form (no tag_ID) of a translation never touches the category it translates: not its reset Remove box, not
		// a picture chosen there (debate-review F1).
		update_term_meta( $ids['beauty'][0], CategoryImage::MENU, $menu_a );
		t140_save( $ids['beauty'][1], array( 'mizzey_menu_image' => '', 'mizzey_menu_image_remove' => '1' ), '', true );
		t140_save( $ids['beauty'][1], array( 'mizzey_menu_image' => (string) $menu_b ), '', true );
		$check( $menu_a === (int) get_term_meta( $ids['beauty'][0], CategoryImage::MENU, true ), 'AC-1 adding an Arabic translation through the add form, after its Remove box was ticked by the reset or with a picture chosen, keeps the English category menu picture' );

		// A menu picture that is no longer a picture falls back as well (FR-003).
		update_term_meta( $ids['gifts'][0], CategoryImage::MENU, 2147483000 );
		$check( $cat_b === CategoryImage::menuId( $ids['gifts'][1] ), 'FR-003 a saved value that is not a picture in the media library falls back to the category picture' );

		return $ok;
	}
);
