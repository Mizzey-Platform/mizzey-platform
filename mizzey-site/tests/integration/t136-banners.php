<?php
/**
 * t136: the promotional strip and the brand's picture on the shop front (spec 066; SSC-09, SSC-05, SSC-12, US-22-08,
 * US-03-09), and each language's own alternative text of a shared picture.
 *
 * A. The strip's places: under the title card of a category and the shop, at the top of an ordinary page (after its
 *    title), under the home page's hero; never on a search, the cart, the checkout, the account, a product or a page
 *    that is not there. A collection and a brand show only a banner for every page. The first live banner only.
 * B. The strip itself: four fields as one block, with and without its picture, line and button; a banner written in
 *    other blocks in the same frame; the editor starts a new banner with the strip, locked.
 * C. A preview of a banner that is not live, on a page of its place, for staff only.
 * D. The brand's picture inside its card, its link, in both languages; without one, the card as it was.
 * E. The alternative text of a picture, for each language on its own record, and what the Languages check lists.
 *
 * In Chromium and WebKit (mizzey-site/tests/browser/banners.cjs): the chosen pictures' numbers at 360 to 1920 wide, in
 * English and Arabic, long words, touch and keyboard, no layout shift.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Catalogue\Collections;
use MizzeySite\I18n\LanguagesCheck;
use MizzeySite\Storefront\PictureTurn;
use MizzeySite\Storefront\Promotions;
use MizzeySite\Storefront\TermContent;
use MizzeySite\Storefront\TermPages;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** An image drawn here, so nothing is downloaded. */
function t136_image( Scenario $s, string $name, int $w, int $h ): int {
	$image = imagecreatetruecolor( $w, $h );
	imagefill( $image, 0, 0, imagecolorallocate( $image, 255, 255, 255 ) );
	imagefilledellipse( $image, (int) ( $w * 0.8 ), (int) ( $h / 2 ), (int) ( $h / 2 ), (int) ( $h / 2 ), imagecolorallocate( $image, 255, 106, 74 ) );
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

/** The elements of a page an XPath finds. @return \DOMElement[] */
function t136_find( string $html, string $path ): array {
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	return iterator_to_array( ( new \DOMXPath( $doc ) )->query( $path ) ?: array() );
}

function t136_class( string $name ): string {
	return "contains(concat(' ', normalize-space(@class), ' '), ' {$name} ')";
}

run(
	new Scenario( 't136-banners', 'SSC-09, SSC-05, SSC-12, US-22-08, US-03-09: the promotional strip, the brand picture, alternative text per language' ),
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
		$tag   = 'T136' . wp_rand( 1000, 9999 );
		$posts = array();
		$terms = array();
		$held  = array(); // The banners that were live before: off for the scenario, so the fixture's own are the only ones.
		$s->on_finish( static function () use ( &$posts, &$terms, &$held ): void {
			wp_set_current_user( 0 );
			$_GET = array();
			do_action( 'wpml_switch_language', 'en' );
			foreach ( array_reverse( $posts ) as $p ) { wp_delete_post( $p, true ); }
			foreach ( array_reverse( $terms ) as $t ) { wp_delete_term( $t[0], $t[1] ); }
			foreach ( $held as $id => $targets ) { update_post_meta( $id, Promotions::TARGETS, $targets ); }
			Promotions::forget();
		} );
		$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
		// Staff are enrolled in two-factor sign-in where it is enforced (as t180 does): an administrator who is not can
		// be locked when the grace period ends, and the lock destroys every session, so the cookie below would be a guest.
		if ( $admin > 0 && class_exists( '\WP2FA\Methods\TOTP' ) ) {
			require_once __DIR__ . '/_two_factor.php';
			two_factor_enrol( get_userdata( $admin ) );
		}
		do_action( 'wpml_switch_language', 'en' );
		foreach ( get_posts( array( 'post_type' => Promotions::TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true ) ) as $id ) {
			$held[ $id ] = get_post_meta( $id, Promotions::TARGETS, true );
			update_post_meta( $id, Promotions::TARGETS, array() );
		}

		// ---- The fixture -------------------------------------------------------------------------------------------------
		$term = static function ( string $taxonomy, string $en, string $ar, string $words = '', string $words_ar = '' ) use ( &$terms ): array {
			do_action( 'wpml_switch_language', 'en' );
			$id   = (int) wp_insert_term( $en, $taxonomy, array( 'slug' => sanitize_title( $en ), 'description' => $words ) )['term_id'];
			$trid = apply_filters( 'wpml_element_trid', null, (int) get_term( $id, $taxonomy )->term_taxonomy_id, 'tax_' . $taxonomy );
			do_action( 'wpml_switch_language', 'ar' );
			$two = (int) wp_insert_term( $ar, $taxonomy, array( 'slug' => sanitize_title( $en ) . '-ar', 'description' => $words_ar ) )['term_id'];
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( $two, $taxonomy )->term_taxonomy_id, 'element_type' => 'tax_' . $taxonomy, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			$terms[] = array( $id, $taxonomy );
			$terms[] = array( $two, $taxonomy );
			return array( 'en' => $id, 'ar' => $two );
		};
		$long  = str_repeat( 'Simple daily care made in small batches, tested and dated, for skin that asks for little. ', 3 );
		$words = str_repeat( 'عناية يومية بسيطة تصنع على دفعات صغيرة وتختبر وتؤرخ لبشرة تطلب القليل. ', 4 );
		$cat   = $term( 'product_cat', "{$tag} Care", "{$tag} عناية" );
		$other = $term( 'product_cat', "{$tag} Other", "{$tag} أخرى" );
		$coll  = $term( Collections::TAXONOMY, "{$tag} Picks", "{$tag} مختارات" );
		$brand = $term( 'product_brand', 'Zq' . substr( $tag, 4 ), 'زق' . substr( $tag, 4 ) );
		$wide  = $term( 'product_brand', "{$tag} Laboratoire Dermatologique Professional", "{$tag} مختبرات العناية بالبشرة المتخصصة", $long, $words );
		$plain = $term( 'product_brand', "{$tag} Plain", "{$tag} بسيط" );
		foreach ( array( array( $cat, $brand ), array( $other, $wide ), array( $other, $plain ) ) as $i => list( $c, $b ) ) {
			$p = $s->simple_product( "{$tag} pan {$i}", '100.00', null );
			wp_set_object_terms( $p->get_id(), array( $c['en'] ), 'product_cat' );
			wp_set_object_terms( $p->get_id(), array( $b['en'] ), 'product_brand' );
			wp_set_object_terms( $p->get_id(), array( $coll['en'] ), Collections::TAXONOMY );
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$ar = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $ar );
			wp_set_object_terms( $ar, array( $c['ar'] ), 'product_cat' );
			wp_set_object_terms( $ar, array( $b['ar'] ), 'product_brand' );
			wp_set_object_terms( $ar, array( $coll['ar'] ), Collections::TAXONOMY );
			$product ??= (string) get_permalink( $p->get_id() );
		}
		$art  = t136_image( $s, "{$tag}-art", 1600, 560 );
		$make = static function ( string $title, string $body, int $n = 0, string $type = 'page' ) use ( &$posts, $sitepress ): array {
			$id      = (int) wp_insert_post( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => wp_slash( $body ), 'menu_order' => $n ) );
			$posts[] = $id;
			$sitepress->make_duplicate( $id, 'ar' ); // It leaves the language on Arabic.
			do_action( 'wpml_switch_language', 'en' );
			$ar      = (int) apply_filters( 'wpml_object_id', $id, $type, false, 'ar' );
			$posts[] = $ar;
			delete_post_meta( $ar, '_icl_lang_duplicate_of' );
			return array( 'en' => $id, 'ar' => $ar );
		};
		$para  = static fn ( string $t ): string => "<!-- wp:paragraph --><p>{$t}</p><!-- /wp:paragraph -->";
		$strip = static fn ( array $a ): string => '<!-- wp:mizzey/promo-strip ' . serialize_block_attributes( $a ) . ' /-->';
		// Its own front page with a hero, in both languages. The front page template prints only the page's content, so
		// the hero is there only as a stored block; the test baseline's home page holds a placeholder paragraph
		// (baseline/setup.php) and only the staging seed (tests/staging/seed/60-home-page.php) writes a hero.
		$hero  = serialize_blocks( array( array( 'blockName' => 'mizzey/hero', 'attrs' => array( 'slides' => array( array( 'imageId' => $art, 'imageAlt' => '', 'tone' => 'light', 'title' => "{$tag} Hero", 'line' => '', 'ctaLabel' => 'Go', 'ctaUrl' => home_url( '/shop/' ) ) ) ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) );
		$front = $make( "{$tag} Home", $hero );
		$was   = array( 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ) );
		$s->on_finish(
			static function () use ( $was ): void {
				update_option( 'show_on_front', $was['show_on_front'] );
				update_option( 'page_on_front', $was['page_on_front'] );
			}
		);
		// A site-wide setting other runs share: put back even if this process dies before the finishers run.
		register_shutdown_function(
			static function () use ( $was, $front ): void {
				if ( (int) get_option( 'page_on_front' ) === $front['en'] ) {
					update_option( 'show_on_front', $was['show_on_front'] );
					update_option( 'page_on_front', $was['page_on_front'] );
				}
			}
		);
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front['en'] );
		$page  = $make( "{$tag} Offers", $para( "{$tag} page body" ) );
		$h1    = $make( "{$tag} Titled", "<!-- wp:heading {\"level\":1} --><h1 class=\"wp-block-heading\">{$tag} own title</h1><!-- /wp:heading -->" . $para( "{$tag} after" ) );
		$hand  = $make( "{$tag} By hand", $para( "{$tag} before" ) . '<!-- wp:mizzey/promo-banners /-->' . $para( "{$tag} after" ) );
		$full  = array( 'imageId' => $art, 'focus' => array( 'x' => 1, 'y' => 0.5 ), 'imageAlt' => '', 'title' => "{$tag} Wellness &amp; care: up to 25% off", 'text' => 'On vitamins and home care', 'ctaLabel' => 'See the offers', 'ctaUrl' => home_url( '/shop/' ) );
		$one   = $make( "{$tag} One", $strip( $full ), 1, Promotions::TYPE );
		$two   = $make( "{$tag} Two", $strip( array( 'title' => "{$tag} Second" ) ), 2, Promotions::TYPE );
		wp_update_post( array( 'ID' => $one['ar'], 'post_content' => wp_slash( $strip( array( 'title' => "{$tag} أسبوع العافية: خصم حتى 25%", 'text' => 'على الفيتامينات والعناية بالمنزل', 'ctaLabel' => 'شاهد العروض' ) + $full ) ) ) );
		$to = static function ( array $promo, array $targets, string $end = '' ): void {
			update_post_meta( $promo['en'], Promotions::TARGETS, $targets );
			update_post_meta( $promo['en'], Promotions::END, $end );
			Promotions::forget();
		};
		$here = array( 'home', 'shop', "page:{$page['en']}", "page:{$h1['en']}", "page:{$hand['en']}", "product_cat:{$cat['en']}" );
		$to( $one, $here );

		$get = static function ( string $url, array $cookies = array() ): string {
			$r = wp_remote_get( add_query_arg( 't136', (string) wp_rand(), $url ), array( 'timeout' => 120, 'cookies' => $cookies ) );
			$b = (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $r ), $b );
			return (string) preg_replace( '#<head\b.*?</head>#is', '', $b );
		};
		$in   = static function ( callable $fn, string $lang ) {
			do_action( 'wpml_switch_language', $lang );
			$out = $fn();
			do_action( 'wpml_switch_language', 'en' );
			return $out;
		};
		$link = static fn ( array $t, string $tax, string $l = 'en' ): string => $in( static fn () => (string) get_term_link( $t[ $l ], $tax ), $l );
		$perm = static fn ( array $p, string $l = 'en' ): string => $in( static fn () => (string) get_permalink( $p[ $l ] ), $l );
		$has  = static fn ( string $html ): array => t136_find( $html, '//section[' . t136_class( 'mizzey-promo' ) . ']' );
		$says = static fn ( string $html ): array => array_map( static fn ( \DOMElement $e ): string => trim( (string) preg_replace( '/\s+/u', ' ', $e->textContent ) ), $has( $html ) );
		$first = "{$tag} Wellness & care: up to 25% off";
		$url   = array( 'cat' => array(), 'page' => array(), 'brand' => array(), 'wide' => array(), 'plain' => array() );
		foreach ( array( 'en', 'ar' ) as $l ) {
			$url['cat'][ $l ]   = $link( $cat, 'product_cat', $l );
			$url['page'][ $l ]  = $perm( $page, $l );
			$url['brand'][ $l ] = $link( $brand, 'product_brand', $l );
			$url['wide'][ $l ]  = $link( $wide, 'product_brand', $l );
			$url['plain'][ $l ] = $link( $plain, 'product_brand', $l );
			$url['home'][ $l ]  = (string) apply_filters( 'wpml_permalink', home_url( '/' ), $l );
		}

		// ---- A: the places -------------------------------------------------------------------------------------------------
		$part( 'A', static function () use ( $check, $tag, $get, $has, $says, $first, $url, $link, $perm, $cat, $other, $coll, $brand, $page, $h1, $hand, $one, $two, $to, $here, $product, $in, $para ): void {
			$body = $get( $url['cat']['en'] );
			$after = t136_find( $body, '//*[' . t136_class( 'mizzey-listing__banner' ) . ']/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']/section' );
			$check( 1 === count( $after ) && 1 === count( $has( $body ) ), 'A SSC-09 a category: one strip, straight after its title card' );
			$img = t136_find( $body, '//*[' . t136_class( 'mizzey-promo__art' ) . ']/img' );
			$check( 1 === count( $img ) && 'lazy' !== $img[0]->getAttribute( 'loading' ) && (int) $img[0]->getAttribute( 'width' ) > 0 && '' === $img[0]->getAttribute( 'alt' ), 'A there, above the fold, its picture is not lazy, and it carries its size' );
			$ar = $get( $url['cat']['ar'] );
			$check( array() !== $has( $ar ) && str_contains( $says( $ar )[0], 'أسبوع العافية' ), 'A SSC-12 the Arabic category shows the banner in Arabic' );
			$check( array() === $has( $get( $link( $other, 'product_cat' ) ) ), 'A another category shows none' );
			// The first page after a banner changed fills what is kept for a day: an address naming the Arabic banner must not
			// keep the Arabic ones for the English pages, nor the other way round.
			foreach ( array( 'en' => array( $one['ar'], $first ), 'ar' => array( $one['en'], 'أسبوع العافية' ) ) as $l => list( $named, $words ) ) {
				Promotions::forget();
				$said = array( $says( $get( add_query_arg( 'post_id', $named, $url['cat'][ $l ] ) ) )[0] ?? '', $says( $get( $url['cat'][ $l ] ) )[0] ?? '' );
				$check( str_contains( $said[0], $words ) && str_contains( $said[1], $words ), "A SSC-12 [{$l}] an address naming the other language's banner does not change the banners kept (" . wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) . ')' );
			}
			$shop = $get( (string) wc_get_page_permalink( 'shop' ) );
			if ( str_contains( $shop, 'mizzey-listing__banner' ) ) {
				$check( 1 === count( t136_find( $shop, '//*[' . t136_class( 'mizzey-listing__banner' ) . ']/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' ) ), 'A SSC-09 the shop page: straight after its title card' );
			} else {
				$check( str_contains( (string) apply_filters( 'mizzey_listing_top', '<section>card</section><nav></nav>' ), '<section>card</section>' ) && false !== has_filter( 'mizzey_listing_top' ), 'A the shop page is not the designed listing yet: the listing\'s own place stands ready' );
			}
			foreach ( array( 'en', 'ar' ) as $l ) {
				$body = $get( $url['page'][ $l ] );
				$at   = array( strpos( $body, 'class="mizzey-promos' ), strpos( $body, "{$tag} page body" ) );
				$check( 1 === count( $has( $body ) ) && $at[0] < $at[1], "A SSC-09 an ordinary page ({$l}): one strip, over its text (" . wp_json_encode( array( count( $has( $body ) ), $at ) ) . ')' );
			}
			$title = t136_find( $get( $url['page']['en'] ), '//h1[contains(., "Offers")]' );
			if ( array() !== $title ) {
				$body = $get( $url['page']['en'] );
				$check( strpos( $body, "{$tag} Offers</h1>" ) < strpos( $body, 'class="mizzey-promos' ), 'A after the page\'s title, where the page prints one' );
			}
			$body = $get( $perm( $h1 ) );
			$check( 1 === count( t136_find( $body, '//h1[contains(., "own title")]/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' ) ) && 1 === count( $has( $body ) ), 'A after a title of the page\'s own' );
			$body = $get( $perm( $hand ) );
			$check( 1 === count( $has( $body ) ) && strpos( $body, "{$tag} before" ) < strpos( $body, 'class="mizzey-promos' ), 'A a page that places the block itself shows the strip there, once' );
			foreach ( array( 'en', 'ar' ) as $l ) {
				$body = $get( $url['home'][ $l ] );
				$hero = t136_find( $body, '//section[' . t136_class( 'mizzey-hero' ) . ']/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' );
				$lazy = t136_find( $body, '//*[' . t136_class( 'mizzey-promo__art' ) . ']/img[@loading="lazy"]' );
				$check( 1 === count( $hero ) && 1 === count( $has( $body ) ) && 1 === count( $lazy ), "A SSC-09 the home page ({$l}): under the hero, its picture lazy (" . count( $hero ) . ', ' . count( $has( $body ) ) . ', ' . count( $lazy ) . ')' );
			}
			$home = (int) get_option( 'page_on_front' );
			$kept = (string) get_post_field( 'post_content', $home, 'raw' );
			// Placed after a paragraph of its own, so "there" and "under the hero" are two different places: this front page
			// holds only its hero, and a block put straight after it would stand under the hero by the staff's own hand.
			wp_update_post( array( 'ID' => $home, 'post_content' => wp_slash( $kept . $para( "{$tag} home words" ) . '<!-- wp:mizzey/promo-banners /-->' ) ) );
			$body = $get( $url['home']['en'] );
			wp_update_post( array( 'ID' => $home, 'post_content' => wp_slash( $kept ) ) );
			$there = t136_find( $body, '//p[contains(., "' . $tag . ' home words")]/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' );
			$under = t136_find( $body, '//section[' . t136_class( 'mizzey-hero' ) . ']/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' );
			$check( 1 === count( $has( $body ) ) && 1 === count( $there ) && array() === $under, 'A a home page that places the block itself shows it there, not under the hero (' . count( $has( $body ) ) . ' strips, ' . count( $there ) . ' there, ' . count( $under ) . ' under the hero)' );
			$check( in_array( 'mizzey/promo-banners', (array) apply_filters( 'allowed_block_types_all', true, new \WP_Block_Editor_Context( array( 'post' => get_post( $home ) ) ) ), true ), 'A and its editor offers the block beside the sections' );

			$to( $one, array( 'all' ) );
			foreach ( array( 'a collection' => $link( $coll, Collections::TAXONOMY ), 'a brand' => $link( $brand, 'product_brand' ) ) as $what => $address ) {
				$body = $get( $address );
				$check( 1 === count( t136_find( $body, '//section[' . t136_class( 'mizzey-term' ) . ']/following-sibling::*[1][' . t136_class( 'mizzey-promos' ) . ']' ) ), "A {$what} shows a banner for every page, after its own card" );
			}
			$never = array(
				'a search'   => add_query_arg( array( 's' => $tag, 'post_type' => 'product' ), home_url( '/' ) ),
				'the cart'   => (string) wc_get_cart_url(),
				'the account' => (string) wc_get_page_permalink( 'myaccount' ),
				'a page that is not there' => home_url( "/{$tag}-missing/" ),
				'a product'  => $product,
				'the checkout' => (string) wc_get_checkout_url(),
			);
			foreach ( $never as $what => $address ) {
				$check( array() === $has( $get( $address ) ), "A SSC-09 {$what} shows none, even one for every page" );
			}
			$check( 1 === count( $has( $get( $url['page']['en'] ) ) ), 'A and an ordinary page does' );

			// Several live at once: the first in the staff's order, alone.
			$to( $two, $here );
			$to( $one, $here );
			$body = $get( $url['cat']['en'] );
			$check( 1 === count( $says( $body ) ) && str_contains( $says( $body )[0], $first ), 'A US-22-08 of two live banners the first in the staff\'s order shows, alone' );
			$to( $one, $here, (string) ( time() - 5 ) );
			$body = $get( $url['cat']['en'] );
			$check( 1 === count( $says( $body ) ) && str_contains( $says( $body )[0], "{$tag} Second" ), 'A US-22-08 when it ends, the next one' );
			$to( $two, array() );
			$check( array() === $has( $get( $url['cat']['en'] ) ), 'A and with none live, nothing is printed' );
			$to( $one, $here );
		} );

		// ---- B: the strip ----------------------------------------------------------------------------------------------------
		$part( 'B', static function () use ( $check, $tag, $full, $art, $strip, $para, $posts, &$ok, $admin, $one, $make ): void {
			$draw = static fn ( array $a ): string => render_block( array( 'blockName' => 'mizzey/promo-strip', 'attrs' => $a, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
			$html = $draw( $full );
			$head = t136_find( $html, '//section[' . t136_class( 'mizzey-promo' ) . ']' );
			$id   = $head ? $head[0]->getAttribute( 'aria-labelledby' ) : '';
			$h2   = t136_find( $html, "//h2[@id='{$id}']" );
			$check( '' !== $id && 1 === count( $h2 ) && "{$tag} Wellness & care: up to 25% off" === $h2[0]->textContent, 'B a region named by its title, an h2' );
			$a = t136_find( $html, '//a' );
			$check( 1 === count( $a ) && 'See the offers' === $a[0]->textContent && home_url( '/shop/' ) === $a[0]->getAttribute( 'href' ) && str_contains( $a[0]->getAttribute( 'class' ), 'mizzey-button' ), 'B one link: the store\'s button' );
			$img = t136_find( $html, '//img' );
			$check( 1 === count( $img ) && str_contains( $html, 'has-picture' ) && str_contains( $html, '--mizzey-photo-focus:100% 50%' ), 'B the picture with its focus' );
			$check( array() === t136_find( $draw( array( 'ctaUrl' => '' ) + $full ), '//a' ) && array() === t136_find( $draw( array( 'ctaLabel' => '' ) + $full ), '//a' ), 'B no link or no words: no button, and the strip is no link' );
			$bare = $draw( array( 'imageId' => 0 ) + $full );
			$check( ! str_contains( $bare, '<img' ) && ! str_contains( $bare, 'has-picture' ), 'B no picture: the plain gradient' );
			$said = $draw( array( 'imageAlt' => 'A "ribbon" <b>' ) + $full );
			$check( 'A "ribbon" <b>' === ( t136_find( $said, '//img' )[0] ?? new \DOMElement( 'i' ) )->getAttribute( 'alt' ), 'B the picture\'s description, escaped' );
			$evil = $draw( array( 'title' => '<script>x</script>Bold <b>one</b>', 'ctaUrl' => 'javascript:alert(1)' ) + $full );
			$check( ! str_contains( $evil, '<script' ) && ! str_contains( $evil, '<b>' ) && ! str_contains( $evil, 'javascript:' ), 'B markup and a script address are dropped' );
			$check( '' === $draw( array() ), 'B an empty strip prints nothing' );

			$older = $make( "{$tag} Older", $para( "{$tag} older words" ) . '<!-- wp:mizzey/promo-banners /-->', 0, Promotions::TYPE );
			update_post_meta( $older['en'], Promotions::TARGETS, array( 'all' ) );
			Promotions::forget();
			$block = render_block( array( 'blockName' => 'mizzey/promo-banners', 'attrs' => array( 'banner' => $older['en'] ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
			$frame = t136_find( $block, '//section[' . t136_class( 'mizzey-promo' ) . '][@aria-label="' . "{$tag} Older" . '"]//*[' . t136_class( 'mizzey-promo__free' ) . ']' );
			$check( 1 === count( $frame ) && str_contains( $frame[0]->textContent, "{$tag} older words" ) && 1 === substr_count( $block, '<section' ), 'B a banner of other blocks shows inside the strip\'s frame, named by the banner, and never draws itself again' );

			// The editor: a new banner starts with the strip, locked; one written in other blocks stays the staff's.
			require_once ABSPATH . 'wp-admin/includes/post.php';
			wp_set_current_user( $admin );
			$new      = get_default_post_to_edit( Promotions::TYPE, true );
			$settings = static fn ( \WP_Post $p ): array => (array) apply_filters( 'block_editor_settings_all', array(), new \WP_Block_Editor_Context( array( 'name' => 'core/edit-post', 'post' => $p ) ) );
			$at       = $settings( $new );
			$check( array( array( 'mizzey/promo-strip' ) ) === ( $at['template'] ?? null ) && 'all' === ( $at['templateLock'] ?? null ), 'B a new banner starts with the strip, locked as its single block' );
			$at = $settings( get_post( $one['en'] ) );
			$check( 'all' === ( $at['templateLock'] ?? null ), 'B a banner made of the strip stays locked' );
			$at = $settings( get_post( $older['en'] ) );
			$check( empty( $at['template'] ) && empty( $at['templateLock'] ), 'B one written in other blocks is the staff\'s to edit' );
			wp_delete_post( $new->ID, true );
			wp_set_current_user( 0 );
			$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'mizzey/promo-strip' );
			$check( null !== $type && array() !== $type->editor_script_handles && array() !== $type->style_handles, 'B the block has its editor script and its look' );
			$fields = array();
			foreach ( simplexml_load_file( dirname( __DIR__, 2 ) . '/wpml-config.xml' )->{'gutenberg-blocks'}->{'gutenberg-block'} as $b ) {
				if ( 'mizzey/promo-strip' === (string) $b['type'] ) {
					foreach ( $b->key as $k ) { $fields[] = (string) $k['name']; }
				}
			}
			sort( $fields );
			$check( array( 'ctaLabel', 'ctaUrl', 'imageAlt', 'text', 'title' ) === $fields, 'B SSC-12 its words are declared translatable' );
			wp_update_post( array( 'ID' => $one['ar'], 'post_content' => wp_slash( $strip( array( 'title' => "{$tag} عنوان" ) ) ) ) );
			$rows = array_column( LanguagesCheck::promos( $one['en'] ), 'what' );
			$check( 3 === count( $rows ) && in_array( 'the line', $rows, true ) && in_array( 'the button words', $rows, true ) && in_array( 'the button address', $rows, true ), 'B SSC-12 the Languages check lists the words one language lacks (' . wp_json_encode( $rows ) . ')' );
			wp_update_post( array( 'ID' => $one['ar'], 'post_content' => wp_slash( $strip( array( 'title' => "{$tag} أسبوع العافية: خصم حتى 25%", 'text' => 'على الفيتامينات والعناية بالمنزل', 'ctaLabel' => 'شاهد العروض' ) + $full ) ) ) );
			$check( array() === LanguagesCheck::promos( $one['en'] ), 'B and nothing when both have them' );
			update_post_meta( $older['en'], Promotions::TARGETS, array() );
			Promotions::forget();
		} );

		// ---- C: the preview ----------------------------------------------------------------------------------------------------
		$part( 'C', static function () use ( $check, $tag, $get, $has, $says, $strip, $make, $cat, $admin, $url, $one, $to, $here, $link ): void {
			$soon = $make( "{$tag} Soon", $strip( array( 'title' => "{$tag} Coming" ) ), 9, Promotions::TYPE );
			update_post_meta( $soon['en'], Promotions::TARGETS, array( "product_cat:{$cat['en']}" ) );
			update_post_meta( $soon['en'], Promotions::START, (string) ( time() + DAY_IN_SECONDS ) );
			Promotions::forget();
			wp_set_current_user( $admin );
			require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
			require_once ABSPATH . 'wp-admin/includes/screen.php';
			set_current_screen( 'edit-post' ); // As the banner's screen asks.
			$preview = html_entity_decode( (string) get_preview_post_link( $soon['en'] ) );
			$check( 'scheduled' === Promotions::state( get_post( $soon['en'] ) ) && str_starts_with( $preview, $url['cat']['en'] ), "C the preview of a scheduled banner leads to a page of its place ({$preview})" );
			$in_ar = html_entity_decode( (string) get_preview_post_link( $soon['ar'] ) );
			$check( str_starts_with( rawurldecode( $in_ar ), rawurldecode( $url['cat']['ar'] ) ), "C its Arabic version, to the Arabic page ({$in_ar})" );
			$check( str_contains( (string) get_permalink( $soon['en'] ), 'mizzey_banner=' . $soon['en'] ), 'C a draft\'s own address is the same page' );
			unset( $GLOBALS['current_screen'] );
			$manager = \WP_Session_Tokens::get_instance( $admin );
			$until   = time() + HOUR_IN_SECONDS;
			$token   = $manager->create( $until );
			$cookies = array( LOGGED_IN_COOKIE => wp_generate_auth_cookie( $admin, $until, 'logged_in', $token ) );
			wp_set_current_user( 0 );
			$seen = $says( $get( $preview, $cookies ) );
			$check( 1 === count( $seen ) && str_contains( $seen[0], "{$tag} Coming" ), 'C US-22-08 staff see the banner in its place before its date (' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) . ')' );
			$guest = $says( $get( $preview ) );
			$check( 1 === count( $guest ) && ! str_contains( $guest[0], "{$tag} Coming" ), 'C a visitor with the address sees what is live, and not it' );
			$plain = $says( $get( $url['cat']['en'], $cookies ) );
			$check( 1 === count( $plain ) && ! str_contains( $plain[0], "{$tag} Coming" ), 'C nor do staff on the page itself' );
			// What is written but not saved yet, as the editor's Preview sends it.
			wp_set_current_user( $admin );
			require_once ABSPATH . 'wp-admin/includes/post.php';
			wp_create_post_autosave( array( 'post_ID' => $soon['en'], 'post_type' => Promotions::TYPE, 'post_title' => "{$tag} Soon", 'post_content' => wp_slash( $strip( array( 'title' => "{$tag} Unsaved" ) ) ), 'post_excerpt' => '' ) );
			wp_set_current_user( 0 );
			$seen = $says( $get( $preview, $cookies ) );
			$check( 1 === count( $seen ) && str_contains( $seen[0], "{$tag} Unsaved" ), 'C with the words not saved yet (' . wp_json_encode( $seen, JSON_UNESCAPED_UNICODE ) . ')' );
			$manager->destroy( $token );
			$type = get_post_type_object( Promotions::TYPE );
			$check( ! $type->public && ! $type->publicly_queryable, 'C a banner has no page of its own for visitors' );
		} );

		// ---- D: the brand's picture ----------------------------------------------------------------------------------------------
		$part( 'D', static function () use ( $s, $check, $tag, $get, $url, $brand, $wide, $plain, $coll, $art, $in, $link, $admin, $full ): void {
			$of     = static fn ( string $html ): array => t136_find( $html, '//section[' . t136_class( 'mizzey-term--brand' ) . ']/*[' . t136_class( 'mizzey-term__picture' ) . ']' );
			$before = $get( $url['plain']['en'] );
			$check( array() === $of( $before ) && ! str_contains( $before, 'has-picture' ), 'D SSC-05 a brand with no picture: its card as it was' );
			foreach ( array( $brand, $wide ) as $b ) {
				update_term_meta( $b['en'], TermContent::BANNER, $art );
			}
			update_term_meta( $wide['en'], TermContent::BANNER_LINK, home_url( '/shop/' ) );
			$got = $of( $get( $url['brand']['en'] ) );
			$img = $got ? t136_find( $got[0]->ownerDocument->saveHTML( $got[0] ), '//img' ) : array();
			$check( 1 === count( $got ) && 'span' === $got[0]->nodeName && 1 === count( $img ) && '' === $img[0]->getAttribute( 'alt' ) && (int) $img[0]->getAttribute( 'width' ) > 0 && 'lazy' !== $img[0]->getAttribute( 'loading' ), 'D SSC-05 US-03-09 the brand\'s Banner picture shows inside its card; with no link it only decorates' );
			$got = $of( $get( $url['brand']['ar'] ) );
			$check( 1 === count( $got ), 'D SSC-12 the Arabic brand shows the shared picture' );
			// A picture with writing in it, ticked by staff on the picture, is the one that never turns in Arabic.
			$art  = (int) get_term_meta( $brand['en'], TermContent::BANNER, true );
			$kept = static fn (): array => array_map( static fn ( string $l ): bool => str_contains( $get( $url['brand'][ $l ] ), PictureTurn::KEPT ), array( 'en', 'ar' ) );
			$form = apply_filters( 'attachment_fields_to_edit', array(), get_post( $art ) );
			$check( array( false, false ) === $kept() && str_contains( $form['mizzey_as_is']['html'] ?? '', "attachments[{$art}][mizzey_as_is]" ) && ! str_contains( $form['mizzey_as_is']['html'], 'checked' ), 'D SSC-12 a picture turns in Arabic unless staff say it has writing; the tick is beside the picture' );
			$tick  = static function ( string $value, int $by ) use ( $art ): void {
				wp_set_current_user( $by );
				apply_filters( 'attachment_fields_to_save', array( 'ID' => $art ), array( 'mizzey_as_is' => $value ) );
				wp_set_current_user( 0 );
			};
			// The three banners drawn from blocks, each with this picture: which of them are marked.
			$drawn = static function () use ( $full, $art ): array {
				$marked = array();
				foreach ( array( 'mizzey/promo-strip' => array( 'imageId' => $art ) + $full, 'mizzey/offer-banner' => array( 'imageId' => $art, 'heading' => 'Offer', 'ctaLabel' => 'Go', 'ctaUrl' => home_url( '/shop/' ) ), 'mizzey/hero' => array( 'slides' => array( array( 'imageId' => $art, 'title' => 'Hero', 'ctaLabel' => 'Go', 'ctaUrl' => home_url( '/shop/' ) ) ) ) ) as $name => $attrs ) {
					$img      = t136_find( render_block( array( 'blockName' => $name, 'attrs' => $attrs, 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) ), '//img' );
					$marked[] = $img ? str_contains( $img[0]->getAttribute( 'class' ), PictureTurn::KEPT ) : null;
				}
				return $marked;
			};
			$check( array( false, false, false ) === $drawn(), 'D SSC-09 the strip, the offer and the hero print the picture unmarked: it turns' );
			$tick( '1', 0 );
			$check( array( false, false ) === $kept(), 'D SSC-12 only someone who may edit the picture can tick it' );
			$tick( '1', $admin );
			$check( array( true, true ) === $kept(), 'D SSC-12 ticked, the brand\'s picture is marked to stay as it is' );
			$check( array( true, true, true ) === $drawn(), 'D SSC-09 ticked, so are the strip\'s, the offer\'s and the hero\'s' );
			$check( true === ( rest_do_request( '/wp/v2/media/' . $art )->get_data()['mizzey_as_is'] ?? null ), 'D the editor is told, so its drawing does not turn it either' );
			$tick( '0', $admin );
			$check( array( false, false ) === $kept(), 'D SSC-12 unticked, it turns again' );
			$a = $of( $get( $url['wide']['en'] ) );
			$check( 1 === count( $a ) && 'a' === $a[0]->nodeName && home_url( '/shop/' ) === $a[0]->getAttribute( 'href' ) && str_contains( $a[0]->getAttribute( 'aria-label' ) . $a[0]->textContent, "{$tag} Laboratoire" ), 'D with its Banner link, the picture is the link, named for who cannot see it (' . ( $a ? $a[0]->getAttribute( 'aria-label' ) : 'none' ) . ')' );
			update_term_meta( $wide['en'], TermContent::BANNER_ALT, "{$tag} an arch & a bench" );
			$a = $of( $get( $url['wide']['en'] ) );
			$check( $a && ( '' === $a[0]->getAttribute( 'aria-label' ) ) && str_contains( $a[0]->ownerDocument->saveHTML( $a[0] ), "{$tag} an arch &amp; a bench" ), 'D described by staff, the description names it' );
			$own = t136_image( $s, "{$tag}-own", 1600, 560 );
			update_term_meta( $brand['ar'], TermContent::BANNER, $own );
			$got = $of( $get( $url['brand']['ar'] ) );
			$en  = $of( $get( $url['brand']['en'] ) );
			$check( $got && $en && str_contains( $got[0]->ownerDocument->saveHTML( $got[0] ), "{$tag}-own" ) && str_contains( $en[0]->ownerDocument->saveHTML( $en[0] ), "{$tag}-art" ), 'D SSC-12 the Arabic brand\'s own picture on its page only' );
			delete_term_meta( $brand['ar'], TermContent::BANNER );
			// A collection carries its own already.
			update_term_meta( $coll['en'], TermContent::BANNER, $art );
			$address = $in( static fn () => (string) get_term_link( $coll['ar'], Collections::TAXONOMY ), 'ar' );
			$check( 1 === count( t136_find( $get( $address ), '//*[' . t136_class( 'mizzey-term__media' ) . ']/img' ) ), 'D US-03-09 a collection shows its own picture, in Arabic too' );
		} );

		// ---- E: the alternative text, per language --------------------------------------------------------------------------------
		$part( 'E', static function () use ( $check, $tag, $cat, $coll, $brand, $art, $admin, $in, $get, $url, $link ): void {
			update_term_meta( $cat['en'], TermContent::BANNER, $art );
			update_post_meta( $art, '_wp_attachment_image_alt', "{$tag} media text" );
			$alt = static fn ( int $id, string $l ): string => (string) ( $in( static fn () => TermContent::content( get_term( $id ) ), $l )['banner']['alt'] ?? '' );
			$check( "{$tag} media text" === $alt( $cat['en'], 'en' ), 'E the picture\'s own alternative text while the term has none' );
			$lacks = static fn (): array => array_values( array_map( static fn ( array $r ): string => $r['what'] . ' ' . $r['language'], array_filter( LanguagesCheck::terms( 'product_cat', $cat['en'] ), static fn ( array $r ): bool => str_contains( $r['what'], 'alternative' ) ) ) );
			$check( array( 'the banner picture\'s alternative text ar' ) === $lacks(), 'E the Languages check lists the Arabic one (' . wp_json_encode( $lacks() ) . ')' );
			wp_set_current_user( $admin );
			$save = static function ( int $id, array $fields ): void {
				$_POST = array( 'mizzey_term_content_nonce' => wp_create_nonce( 'mizzey_term_content' ), 'tag_ID' => (string) $id ) + wp_slash( $fields );
				TermContent::save( $id );
				$_POST = array();
			};
			ob_start();
			TermContent::editFields( get_term( $coll['en'] ) );
			$form = (string) ob_get_clean();
			ob_start();
			TermContent::editFields( get_term( $brand['ar'] ) );
			$form_brand = (string) ob_get_clean();
			$check( str_contains( $form, 'name="mizzey_banner_alt"' ) && str_contains( $form, 'name="mizzey_image_alt"' ) && str_contains( $form_brand, 'name="mizzey_banner_alt"' ), 'E each term picture has its own field beside it' );
			$save( $cat['ar'], array( 'mizzey_banner_alt' => "{$tag} \"وصف\" <b>", 'mizzey_banner' => '' ) );
			$check( "{$tag} \"وصف\"" === $alt( $cat['ar'], 'ar' ) && "{$tag} media text" === $alt( $cat['en'], 'en' ), 'E SSC-12 a shared picture is described in Arabic on the Arabic term, and the English page is unchanged (' . $alt( $cat['ar'], 'ar' ) . ')' );
			$check( array() === $lacks(), 'E and the Languages check stops listing it' );
			$save( $cat['en'], array( 'mizzey_banner_alt' => "{$tag} own", 'mizzey_banner' => (string) $art ) );
			$check( "{$tag} own" === $alt( $cat['en'], 'en' ) && "{$tag} \"وصف\"" === $alt( $cat['ar'], 'ar' ), 'E it comes before the media\'s own' );
			$save( $cat['en'], array( 'mizzey_banner_alt' => '', 'mizzey_banner' => (string) $art ) );
			$check( "{$tag} media text" === $alt( $cat['en'], 'en' ), 'E emptied, the media\'s again' );
			$_POST = array( 'mizzey_term_content_nonce' => 'wrong', 'mizzey_banner_alt' => 'no' );
			TermContent::save( $cat['en'] );
			$_POST = array();
			$check( "{$tag} media text" === $alt( $cat['en'], 'en' ), 'E a wrong nonce changes nothing' );
			update_term_meta( $coll['en'], TermContent::BANNER, 0 );
			update_term_meta( $coll['en'], TermContent::IMAGE, $art );
			$save( $coll['ar'], array( 'mizzey_image_alt' => "{$tag} صورة" ) );
			$top = $in( static fn () => TermPages::intro( get_term( $coll['ar'] ) ), 'ar' );
			$check( "{$tag} صورة" === ( $top['image']['alt'] ?? '' ), 'E a collection\'s picture the same' );
			update_term_meta( $brand['en'], TermContent::IMAGE, $art );
			$save( $brand['ar'], array( 'mizzey_image_alt' => "{$tag} شعار" ) );
			$top = $in( static fn () => TermPages::intro( get_term( $brand['ar'] ) ), 'ar' );
			$check( "{$tag} شعار" === ( $top['image']['alt'] ?? '' ), 'E and a brand\'s logo' );
			update_term_meta( $cat['en'], TermContent::BANNER, 0 );
			update_term_meta( $cat['en'], TermContent::IMAGE, $art );
			$save( $cat['ar'], array( 'mizzey_image_alt' => "{$tag} قسم" ) );
			$tile = t136_find( $get( $url['cat']['ar'] ), '//*[' . t136_class( 'mizzey-listing__tile' ) . ']//img' );
			$check( $tile && "{$tag} قسم" === $tile[0]->getAttribute( 'alt' ), 'E and the picture of a category on its page' );
			delete_term_meta( $cat['en'], TermContent::IMAGE );
			delete_term_meta( $brand['en'], TermContent::IMAGE );
			delete_term_meta( $cat['en'], TermContent::BANNER );
			wp_set_current_user( 0 );
		} );

		// ---- In the browser ---------------------------------------------------------------------------------------------------------
		$part( 'Browser', static function () use ( $check, $tag, $url, $one, $full, $strip ): void {
			$plan = array( 'tag' => $tag, 'url' => $url, 'shots' => (string) getenv( 'MIZZEY_SHOTS' ) );
			$file = wp_tempnam( 't136-plan' );
			file_put_contents( $file, wp_json_encode( $plan, JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$out = array();
			exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/banners.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out );
			wp_delete_file( $file );
			$result = json_decode( (string) end( $out ), true );
			$check( is_array( $result ), 'the browser ran' . ( is_array( $result ) ? '' : ': ' . substr( implode( "\n", array_slice( $out, -20 ) ), 0, 1500 ) ) );
			foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
				$check( true === $row['ok'], (string) $row['what'] );
			}
			$check( count( (array) ( $result['checks'] ?? array() ) ) >= 60, 'the browser made every check (' . count( (array) ( $result['checks'] ?? array() ) ) . ')' );
		} );

		return $ok;
	}
);
