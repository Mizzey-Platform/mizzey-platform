<?php
/**
 * t132: the languages check, WooCommerce > Languages check (specs/066, US-22-06, US-22-09), and the site logo from the
 * header's settings (slice 2, NAV-01).
 *
 * AC-1: a menu, a link, a setting or a message that one language has and the other does not is listed, with the screen
 *       that edits it; complete content is not.
 * AC-2: the same for the home page's sections, word by word, a picture's alternative text included.
 * AC-3: categories, brands and collections; promotional banners; the store settings.
 * AC-4: the screen is for whoever manages the store, reads only, and the editing screens count their own part.
 * AC-5: a store manager sets the site logo from the header; every place reads the one value; nobody else may.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Catalogue\Collections;
use MizzeySite\I18n\LanguagesCheck;
use MizzeySite\I18n\LanguagesCheckScreen;
use MizzeySite\Storefront\ContactLinks;
use MizzeySite\Storefront\ProductPage;
use MizzeySite\Storefront\Promotions;
use MizzeySite\Storefront\TermContent;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't132-languages-check', 'US-22-06, US-22-09, SSC-12, NAV-01: what is missing in one language is reported, and the logo is set from the header' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag   = 'T132' . wp_rand( 1000, 9999 );
		$posts = array();
		$terms = array();
		foreach ( array( 'show_on_front', 'page_on_front', ContactLinks::MESSAGE . 'en', ContactLinks::MESSAGE . 'ar', ProductPage::RETURNS . 'en', ProductPage::RETURNS . 'ar', ProductPage::RETURNS_PAGE, 'site_logo', 'theme_mods_' . get_stylesheet() ) as $option ) {
			sign_in_keep_option( $s, $option );
		}
		$s->on_finish(
			static function () use ( &$posts, &$terms ): void {
				wp_set_current_user( 0 );
				do_action( 'wpml_switch_language', 'en' );
				foreach ( $posts as $p ) {
					wp_delete_post( $p, true );
				}
				foreach ( $terms as $t ) {
					wp_delete_term( $t[0], $t[1] );
				}
			}
		);
		$post = static function ( string $type, string $title, string $content, string $lang = 'en', int $of = 0 ) use ( &$posts, $tag ): int {
			do_action( 'wpml_switch_language', $lang );
			$id      = (int) wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => "{$tag} {$title}", 'post_content' => $content ) ) );
			$posts[] = $id;
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => 'post_' . $type, 'trid' => $of ? apply_filters( 'wpml_element_trid', null, $of, 'post_' . $type ) : false, 'language_code' => $lang, 'source_language_code' => $of ? 'en' : null ) );
			return $id;
		};
		$has = static function ( array $rows, string $item, string $what, string $lang, string $url = '' ): bool {
			foreach ( $rows as $r ) {
				if ( str_contains( $r['item'], $item ) && str_contains( $r['what'], $what ) && $lang === $r['language'] && ( '' === $url || str_contains( rawurldecode( $r['url'] ), $url ) ) ) {
					return true;
				}
			}
			return false;
		};
		$show = static fn ( array $rows ): string => mb_substr( implode( ' | ', array_map( static fn ( $r ) => "{$r['language']}: {$r['item']}: {$r['what']}", $rows ) ), 0, 500 );

		// ---- AC-1: header, strip, footer -----------------------------------------------------------------------------
		$page    = $post( 'page', 'Help page', 'x' );
		$page_ar = $post( 'page', 'صفحة المساعدة', 'x', 'ar', $page );
		$link    = static fn ( string $label, string $url, int $id = 0 ): string => get_comment_delimited_block_content( 'core/navigation-link', array( 'label' => $label, 'url' => $url ) + ( $id ? array( 'id' => $id, 'kind' => 'post-type', 'type' => 'page' ) : array() ), '' );
		$main    = $post( 'wp_navigation', 'main', $link( 'Help', (string) get_permalink( $page ), $page ) . $link( 'Offers', '/offers' ) . $link( 'New', '/new' ) );
		$main_ar = $post( 'wp_navigation', 'رئيسية', $link( 'العروض', '/ar/offers' ), 'ar', $main );
		$about   = $post( 'wp_navigation', 'about', $link( 'About', '/about' ) );
		$wrong   = $post( 'wp_navigation', 'care', $link( 'Help', '/help', $page ) );
		$wrong_a = $post( 'wp_navigation', 'خدمة', $link( 'المساعدة', '/help', $page ), 'ar', $wrong );
		$parts   = static function ( array $header, array $strip, array $footer ): array {
			$fn = static function ( $none, $id ) use ( $header, $strip, $footer ) {
				$t          = new \WP_Block_Template();
				$t->content = str_ends_with( (string) $id, '//header' ) ? get_comment_delimited_block_content( 'mizzey/announcement-strip', $strip, '' ) . get_comment_delimited_block_content( 'mizzey/site-header', $header, '' ) : get_comment_delimited_block_content( 'mizzey/site-footer', $footer, '' );
				return $t;
			};
			add_filter( 'pre_get_block_template', $fn, 10, 2 );
			$rows = LanguagesCheck::parts();
			remove_filter( 'pre_get_block_template', $fn, 10 );
			return $rows;
		};
		$rows = $parts(
			array( 'menu' => $main, 'helpUrl' => (string) get_permalink( $page ) ),
			array( 'messages' => array( 'en' => array( array( 'text' => 'Free', 'label' => 'See', 'url' => '/x' ), array( 'text' => 'Two' ) ), 'ar' => array( array( 'text' => 'مجاني', 'label' => '', 'url' => '/ar/x' ) ) ) ),
			array( 'columns' => array( array( 'menus' => array( 'en' => $about ) ) ), 'care' => array( 'en' => $wrong, 'ar' => $wrong_a ), 'legal' => array( 'en' => 'Legal' ) )
		);
		$check( $has( $rows, 'Footer, column 1', 'has no version', 'ar', '//footer' ), 'AC-1 a footer menu with no Arabic version is listed, with the footer to edit (' . $show( $rows ) . ')' );
		$check( $has( $rows, 'Header menu', 'the link "Help"', 'ar', '/wp_navigation/' . $main_ar ), 'AC-1 a link to a page the Arabic menu does not have is listed, with the Arabic menu to edit' );
		$check( $has( $rows, 'Header menu', 'the link "New"', 'ar' ) && ! $has( $rows, 'Header menu', 'the link "Offers"', 'ar' ), 'AC-1 a typed link over the other language\'s number is listed; a paired one is not' );
		$check( $has( $rows, 'customer care', 'other language', 'ar' ) && ! $has( $rows, 'customer care', 'other language', 'en' ), 'AC-1 an Arabic link that leads to the English page is listed' );
		$check( $has( $rows, 'Strip, message 2', 'the message', 'ar' ) && $has( $rows, 'Strip, message 1', 'link words', 'ar', '//header' ), 'AC-1 the strip\'s message and its link\'s words' );
		$check( $has( $rows, 'Footer', 'legal', 'ar' ) && ! $has( $rows, 'Header', 'Help leads', 'ar' ), 'AC-1 the legal line; Help\'s page has its Arabic, so it is not listed' );
		$done = $parts( array( 'menu' => $wrong ), array(), array( 'columns' => array( array( 'menus' => array( 'ar' => $wrong_a ) ) ), 'legal' => array( 'ar' => 'x' ) ) );
		$check( $has( $done, 'Footer, column 1', 'has no version', 'en' ) && $has( $done, 'Footer', 'legal', 'en' ) && 0 === count( array_filter( $done, static fn ( $r ) => 'ar' === $r['language'] && 'Header menu' !== $r['item'] ) ), 'AC-1 and the same the other way, missing in English' );
		wp_update_post( wp_slash( array( 'ID' => $main_ar, 'post_content' => $link( 'المساعدة', (string) get_permalink( $page_ar ), $page_ar ) . $link( 'العروض', '/ar/offers' ) . $link( 'جديد', '/ar/new' ) ) ) );
		$check( array() === $parts( array( 'menu' => $main ), array(), array() ), 'AC-1 a complete menu lists nothing' );

		// ---- AC-2: the home page ---------------------------------------------------------------------------------------
		$hero = static fn ( array $slides, string $label ): string => get_comment_delimited_block_content( 'mizzey/hero', array( 'label' => $label, 'slides' => $slides ), '' );
		$deal = static fn ( string $h ): string => get_comment_delimited_block_content( 'mizzey/deals', array( 'heading' => $h ), '' );
		$home = $post( 'page', 'home', $hero( array( array( 'title' => 'One', 'imageAlt' => 'A boat', 'imageId' => 1 ), array( 'title' => 'Two', 'ctaLabel' => 'Go', 'ctaUrl' => '/go' ) ), 'Offers' ) . $deal( 'Deals' ) . $deal( 'More' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );
		$check( $has( LanguagesCheck::home(), 'Home page', 'the page', 'ar', 'post-new.php' ), 'AC-2 a home page with no Arabic is listed, with the screen that makes it' );
		$home_ar = $post( 'page', 'الرئيسية', $hero( array( array( 'title' => 'واحد', 'imageAlt' => '', 'imageId' => 1 ), array( 'title' => 'اثنان', 'ctaLabel' => 'اذهب' ) ), 'عروض' ) . $deal( '' ), 'ar', $home );
		$rows    = LanguagesCheck::home();
		$check( $has( $rows, 'Hero', 'number 1: picture description', 'ar', "post={$home_ar}" ) && $has( $rows, 'Hero', 'number 2: button address', 'ar' ) && $has( $rows, '1', 'heading', 'ar' ) && $has( $rows, '2', 'the section', 'ar' ) && 4 === count( $rows ), 'AC-2 each word, alternative text, link and section that the Arabic page lacks, and nothing else (' . $show( $rows ) . ')' );

		// ---- AC-3: terms, banners, settings -------------------------------------------------------------------------------
		$term = static function ( string $name, string $taxonomy, string $text = '', string $lang = 'en', int $of = 0 ) use ( &$terms, $tag ): int {
			do_action( 'wpml_switch_language', $lang );
			$t       = wp_insert_term( "{$tag} {$name}", $taxonomy, array( 'description' => $text ) );
			$terms[] = array( (int) $t['term_id'], $taxonomy );
			do_action( 'wpml_switch_language', 'en' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) $t['term_taxonomy_id'], 'element_type' => 'tax_' . $taxonomy, 'trid' => $of ? apply_filters( 'wpml_element_trid', null, $of, 'tax_' . $taxonomy ) : false, 'language_code' => $lang, 'source_language_code' => $of ? 'en' : null ) );
			return (int) $t['term_id'];
		};
		$image   = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => "{$tag} picture", 'post_status' => 'inherit' ), ABSPATH . 'wp-includes/images/w-logo-blue.png' );
		$posts[] = $image;
		update_post_meta( $image, '_wp_attachment_image_alt', 'A shelf' );
		$cat  = $term( 'Kitchen', 'product_cat', 'All for the kitchen' );
		$mine = static fn ( string $taxonomy ): array => array_values( array_filter( LanguagesCheck::terms( $taxonomy ), static fn ( $r ) => str_contains( $r['item'], $tag ) ) );
		$check( $has( $mine( 'product_cat' ), "{$tag} Kitchen", 'the name', 'ar', 'edit-tags.php?taxonomy=product_cat' ), 'AC-3 a category with no Arabic' );
		$cat_ar = $term( 'المطبخ', 'product_cat', '', 'ar', (int) get_term( $cat )->term_taxonomy_id );
		update_term_meta( $cat, TermContent::BANNER, $image );
		$rows = $mine( 'product_cat' );
		$check( $has( $rows, "{$tag} المطبخ", 'the description', 'ar', "tag_ID={$cat_ar}" ) && $has( $rows, "{$tag} المطبخ", 'banner picture', 'ar' ) && 2 === count( $rows ), 'AC-3 its description and its banner\'s alternative text, on the Arabic term\'s screen (' . $show( $rows ) . ')' );
		$check( 2 === count( LanguagesCheck::terms( 'product_cat', $cat ) ) && 2 === count( LanguagesCheck::terms( 'product_cat', $cat_ar ) ), 'AC-3 one term alone, from either language\'s screen' );
		$coll = $term( 'Summer', Collections::TAXONOMY );
		$term( 'Verda', 'product_brand' );
		update_term_meta( $coll, TermContent::IMAGE, $image );
		$check( 1 === count( $mine( Collections::TAXONOMY ) ) && 1 === count( $mine( 'product_brand' ) ), 'AC-3 a collection and a brand with no Arabic (' . $show( array_merge( $mine( Collections::TAXONOMY ), $mine( 'product_brand' ) ) ) . ')' );
		$term( 'صيف', Collections::TAXONOMY, '', 'ar', (int) get_term( $coll )->term_taxonomy_id );
		$check( $has( $mine( Collections::TAXONOMY ), 'صيف', 'collection picture', 'ar' ), 'AC-3 a collection picture\'s alternative text' );
		$promo  = $post( Promotions::TYPE, 'Sale', '<!-- wp:paragraph --><p>Sale</p><!-- /wp:paragraph -->' );
		$banner = static fn (): array => array_values( array_filter( LanguagesCheck::promos(), static fn ( $r ) => str_contains( $r['item'], $tag ) ) );
		$check( $has( $banner(), 'Sale', 'the banner', 'ar', 'post_type=mizzey_promo' ), 'AC-3 SSC-09 a banner with no Arabic' );
		$promo_ar = $post( Promotions::TYPE, 'تخفيضات', '', 'ar', $promo );
		$check( $has( $banner(), 'Sale', 'what the banner says', 'ar', "post={$promo_ar}" ) && 1 === count( LanguagesCheck::promos( $promo ) ), 'AC-3 a banner whose Arabic says nothing' );
		foreach ( array( ContactLinks::MESSAGE, ProductPage::RETURNS ) as $pair ) {
			update_option( $pair . 'en', 'Words' );
			update_option( $pair . 'ar', '' );
		}
		update_option( ProductPage::RETURNS_PAGE, $page );
		$rows = LanguagesCheck::settings();
		$check( $has( $rows, 'Store contact', 'WhatsApp', 'ar', 'tab=general' ) && $has( $rows, 'Product page', 'returns summary', 'ar', 'section=' . ProductPage::SECTION ) && ! $has( $rows, 'Product page', 'return policy page', 'ar' ), 'AC-3 the settings written in both languages (' . $show( $rows ) . ')' );
		$alone = $post( 'page', 'English only', 'x' );
		update_option( ProductPage::RETURNS_PAGE, $alone );
		$check( $has( LanguagesCheck::settings( 'products' ), 'Product page', 'return policy page', 'ar', 'post-new.php' ) && ! $has( LanguagesCheck::settings( 'products' ), 'Store contact', '', 'ar' ), 'AC-3 a page a setting leads to; one tab alone' );
		$check( 'en' === apply_filters( 'wpml_current_language', null ), 'AC-3 the request\'s language is as it was' );

		// ---- AC-4: the screen ------------------------------------------------------------------------------------------
		$user = static function ( string $role ) use ( $s, $tag ): int {
			$id = (int) wp_insert_user( array( 'user_login' => strtolower( "{$tag}-{$role}" ), 'user_email' => strtolower( "{$tag}-{$role}@example.com" ), 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
			$s->track_user( $id );
			return $id;
		};
		$manager = $user( 'shop_manager' );
		$editor  = $user( 'editor' );
		$print   = static function (): string {
			ob_start();
			LanguagesCheckScreen::render();
			return (string) ob_get_clean();
		};
		wp_set_current_user( $editor );
		$refused = $print();
		wp_set_current_user( $manager );
		$html = $print();
		$check( '' === $refused && str_contains( $html, "{$tag} المطبخ" ) && str_contains( $html, 'tag_ID=' . $cat_ar ) && ! str_contains( $html, '<form' ) && ! str_contains( $html, '<input' ), 'AC-4 a store manager reads it, with each row\'s link, and nothing to change; an editor does not' );
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		$screen           = \WP_Screen::get( 'edit-product_cat' );
		$screen->base     = 'term';
		$screen->taxonomy = 'product_cat';
		$_GET['tag_ID']   = (string) $cat;
		$check( 2 === LanguagesCheckScreen::count( $screen ) && '' === LanguagesCheckScreen::line( 0 ) && str_contains( LanguagesCheckScreen::line( 2 ), '2' ), 'AC-4 the category\'s screen counts its own; nothing missing says nothing' );
		unset( $_GET['tag_ID'] );
		$queries = $GLOBALS['wpdb']->num_queries;
		$none    = array_map( static fn ( string $id ) => LanguagesCheckScreen::count( \WP_Screen::get( $id ) ), array( 'dashboard', 'edit-product', 'edit-product_brand', 'edit-page' ) );
		$check( array( null, null, null, null ) === $none && $queries === $GLOBALS['wpdb']->num_queries, 'AC-4 no other admin screen runs the check: not one query' );

		// ---- AC-5: the site logo ----------------------------------------------------------------------------------------
		$call = static function ( string $method, ?int $logo = null ): \WP_REST_Response {
			$r = new \WP_REST_Request( $method, '/mizzey/v1/site-logo/site' );
			if ( null !== $logo ) {
				$r->set_body_params( array( 'logo' => $logo ) );
			}
			return rest_do_request( $r );
		};
		$was = (int) get_theme_mod( 'custom_logo' );
		$check( $was === $call( 'GET' )->get_data()['logo'], 'AC-5 the header\'s setting starts from the logo the site has' );
		$put = $call( 'PUT', $image );
		$check( array( 'id' => 'site', 'logo' => $image ) === $put->get_data(), 'AC-5 the answer is the logo just set, as the editor keeps it' );
		// The next request: WPML keeps an id option's first answer for the length of one.
		remove_all_filters( 'option_site_logo', 11 );
		$check( 200 === $put->get_status() && $image === (int) get_theme_mod( 'custom_logo' ) && $image === (int) get_option( 'site_logo' ), 'AC-5 a store manager sets it; every place reads the one value' );
		$check( 400 === $call( 'PUT', $page )->get_status() && $image === (int) get_theme_mod( 'custom_logo' ), 'AC-5 something that is not a picture is refused and the logo kept' );
		// The runner skips the theme; its header and footer are drawn here, so they are loaded by hand.
		foreach ( array( 'mizzey/site-header' => 'Header', 'mizzey/site-footer' => 'Footer' ) as $block => $part ) {
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( $block ) ) {
				require_once get_theme_root() . '/mizzey-theme/functions.php';
				( 'MizzeySite\\Theme\\' . $part . '\\register' )();
			}
		}
		$white = do_blocks( '<!-- wp:mizzey/site-header {"style":"white"} /-->' );
		$check( 2 <= substr_count( $white, 'w-logo-blue' ) && str_contains( do_blocks( '<!-- wp:mizzey/site-footer {"style":"white"} /-->' ), 'w-logo-blue' ), 'AC-5 the White header, the phone menu and the White footer show it' );
		$check( 200 === $call( 'PUT', 0 )->get_status() && 0 === (int) get_theme_mod( 'custom_logo' ) && str_contains( do_blocks( '<!-- wp:mizzey/site-header {"style":"white"} /-->' ), 'mizzey-header__logo-text' ), 'AC-5 with none, the store\'s name' );
		wp_set_current_user( $editor );
		$check( 403 === $call( 'PUT', $image )->get_status() && 403 === $call( 'GET' )->get_status(), 'AC-5 an account that may not edit the header may not set it' );

		return $ok;
	}
);
