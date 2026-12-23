<?php
/**
 * t134, spec 066: the page-not-found page, the shop page and the pages of text (C1-404-Desktop, C1-404-Phone,
 * C1-Category-Desktop, C1-Category-Phone; PLP-06 to PLP-22, NFR-03, NFR-04, NFR-04a, NFR-11).
 *
 * A  Not found: every kind of address with nothing behind it (a page, a product, a category, a tag, an author, a brand, a
 *    collection, a page of a list past its end, a page of a page) is answered 404 in each language with the designed page:
 *    one h1, not indexed, no canonical, the search of the store, the way home, the categories of the header's menu in its
 *    order, and the header, the strip, the footer and the tab bar of every page. The missing-page log of specs/038 keeps it.
 *    A page that exists, and a list's real second page, are still answered.
 * B  The shop page: the listing of the category page over every product, "All products" until staff give the page a title of
 *    their own (its h1, its breadcrumb and its document title), the top categories as chips and as the Category filter, the
 *    filters, the sort, the count, the paging, the empty result, the store's own order; a product tag's page, which
 *    WooCommerce serves with the same template, too.
 * C  A page of text: its title as its one h1 and the breadcrumb, in each language; none on a page that brings its own h1, on
 *    My Account, the cart, the checkout and the home page.
 * D  The browser: mizzey-site/tests/browser/error-and-shop-pages.cjs.
 *
 * The error page a shopper reads when PHP fails has no scenario here: tools/tests/test_error_page.py.
 *
 * Every record is prefixed "p134-" and removed, also when the run stops partway; the shop page's titles are restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Blocks\TermSections;
use MizzeySite\Seo\Redirects;
use MizzeySite\Storefront\HeaderData;
use MizzeySite\Storefront\Listing;
use MizzeySite\Storefront\NotFound;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** GET a storefront address as a visitor. @return array{0:int,1:string} */
function t134_get( string $url ): array {
	$r    = wp_remote_get( $url, array( 'timeout' => 90, 'redirection' => 0 ) );
	$code = (int) wp_remote_retrieve_response_code( $r );
	$body = (string) wp_remote_retrieve_body( $r );
	if ( 200 === $code ) {
		storefront_refuse_shell( $url, $code, $body );
	}
	return array( $code, $body );
}

/** What an XPath finds on a page. */
function t134_find( string $body, string $xpath ): array {
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $body );
	libxml_clear_errors();
	return iterator_to_array( ( new \DOMXPath( $doc ) )->query( $xpath ) ?: new \ArrayIterator( array() ), false );
}

/** An XPath test for an element carrying a class. */
function t134_class( string $class ): string {
	return "contains(concat(' ', normalize-space(@class), ' '), ' {$class} ')";
}

/** The trimmed words of each element found. @return list<string> */
function t134_words( string $body, string $xpath ): array {
	return array_map( static fn ( $n ): string => trim( (string) preg_replace( '/\s+/u', ' ', $n->textContent ) ), t134_find( $body, $xpath ) );
}

/** The menu the header block names, or 0 (the scenario runs without the theme). */
function t134_header_menu(): int {
	$part = get_block_template( get_stylesheet() . '//header', 'wp_template_part' );
	foreach ( $part ? parse_blocks( $part->content ) : array() as $block ) {
		if ( 'mizzey/site-header' === $block['blockName'] ) {
			return (int) ( $block['attrs']['menu'] ?? 0 );
		}
	}
	return 0;
}

function t134_title( string $body ): string {
	return html_entity_decode( (string) ( t134_words( $body, '//head/title' )[0] ?? '' ), ENT_QUOTES, 'UTF-8' );
}

run(
	new Scenario( 't134-error-and-shop-pages', 'The page-not-found page, the shop page and the pages of text, in both languages' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag  = 'p134-' . strtolower( wp_generate_password( 5, false, false ) );
		$home = untrailingslashit( home_url() );
		wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
		do_action( 'wpml_switch_language', 'en' );
		$in = static function ( string $language, callable $do ) {
			do_action( 'wpml_switch_language', $language );
			try {
				return $do();
			} finally {
				do_action( 'wpml_switch_language', 'en' );
			}
		};
		// Another language's record of a post or a term, in the same translation group.
		$link = static function ( int $id, string $type, int $translation ): void {
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $translation, 'element_type' => $type, 'trid' => apply_filters( 'wpml_element_trid', null, $id, $type ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		};

		// ---- The fixture: a top category with fourteen products in each language, a tag, two pages --------------------
		$terms = array();
		$s->on_finish( static function () use ( &$terms ): void { foreach ( array_reverse( $terms ) as $t ) { wp_delete_term( $t[0], $t[1] ); } } );
		$term = static function ( string $name, string $taxonomy ) use ( &$terms ): int {
			$m = wp_insert_term( $name, $taxonomy );
			if ( is_wp_error( $m ) ) {
				throw new \RuntimeException( $m->get_error_message() );
			}
			$terms[] = array( (int) $m['term_id'], $taxonomy );
			return (int) $m['term_id'];
		};
		$cat    = array( 'en' => $term( "{$tag} Garden", 'product_cat' ) );
		$cat['ar'] = $in( 'ar', static fn (): int => $term( "{$tag} حديقة", 'product_cat' ) );
		$link( (int) get_term( $cat['en'] )->term_taxonomy_id, 'tax_product_cat', (int) get_term( $cat['ar'] )->term_taxonomy_id );
		$ptag   = $term( "{$tag} summer", 'product_tag' );
		$pages  = array();
		$s->on_finish( static function () use ( &$pages ): void { foreach ( $pages as $id ) { wp_delete_post( $id, true ); } } );
		$page = static function ( string $title, string $content ) use ( &$pages ): int {
			$id      = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content ) );
			$pages[] = $id;
			return $id;
		};
		$words = str_repeat( "{$tag} words of a page that a shopper reads from its start to its end. ", 8 );
		$text  = array( 'en' => $page( "{$tag} Our story", "<!-- wp:paragraph --><p>{$words}</p><!-- /wp:paragraph -->" ) );
		$text['ar'] = $in( 'ar', static fn (): int => $page( "{$tag} قصتنا", "<!-- wp:paragraph --><p>{$words}</p><!-- /wp:paragraph -->" ) );
		$link( $text['en'], 'post_page', $text['ar'] );
		$own = $page( "{$tag} Own heading", '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Its own</h1><!-- /wp:heading -->' );
		for ( $i = 1; $i <= 14; $i++ ) {
			$p = $s->simple_product( sprintf( '%s Pot %02d', $tag, $i ), (string) ( 100 * $i ), null );
			$p->set_category_ids( array( $cat['en'] ) );
			if ( 1 === $i ) {
				$p->set_tag_ids( array( $ptag ) );
			}
			$p->save();
			$ar = $in( 'ar', static function () use ( $s, $tag, $i, $cat ): int {
				$p = $s->simple_product( sprintf( '%s أصيص %02d', $tag, $i ), (string) ( 100 * $i ), null );
				$p->set_category_ids( array( $cat['ar'] ) );
				$p->save();
				return $p->get_id();
			} );
			$link( $p->get_id(), 'post_product', $ar );
		}
		// WPML puts the counting of categories off to the end of a request; a member of staff's save ends, this one has not.
		wp_defer_term_counting( false );

		// ---- A. Not found ------------------------------------------------------------------------------------------------
		$heading = array( 'en' => 'This address isn’t on our route', 'ar' => 'هذا العنوان ليس على مسارنا' );
		$lost    = array(
			'a page'               => "/{$tag}-nothing/",
			'a product'            => "/product/{$tag}-nothing/",
			'a category'           => "/product-category/{$tag}-nothing/",
			'a tag'                => "/product-tag/{$tag}-nothing/",
			'an author'            => "/author/{$tag}-nothing/",
			'a brand'              => "/brand/{$tag}-nothing/",
			'a collection'         => "/collection/{$tag}-nothing/",
			'a list past its end'  => '/shop/page/999/',
			'a page of a page'     => wp_make_link_relative( (string) get_permalink( $text['en'] ) ) . 'page/7/',
			'a page of the home'   => '/page/99/',
			'a part of a page'     => '/about/2/',
		);
		foreach ( $lost as $what => $path ) {
			foreach ( array( 'en' => '', 'ar' => '/ar' ) as $l => $prefix ) {
				if ( 'a page of a page' === $what && 'ar' === $l ) {
					$url = $in( 'ar', static fn (): string => (string) get_permalink( $text['ar'] ) ) . 'page/7/';
				} else {
					$url = $home . $prefix . $path;
				}
				list( $code, $body ) = t134_get( $url );
				$h1 = t134_words( $body, '//h1' );
				$check( 404 === $code && array( $heading[ $l ] ) === $h1, "A {$l}: {$what} with nothing behind it is the designed page, status 404 (" . $code . ' ' . implode( ' | ', $h1 ) . ')' );
			}
		}
		foreach ( array( 'en' => '', 'ar' => '/ar' ) as $l => $prefix ) {
			list( , $body ) = t134_get( "{$home}{$prefix}/{$tag}-nothing/" );
			$check( 1 === preg_match( '#<meta name=.robots. content=.[^\'"]*noindex#', $body ) && ! str_contains( $body, 'rel="canonical"' ), "A {$l}: not indexed, and no canonical address" );
			$form = t134_find( $body, '//form[' . t134_class( 'mizzey-not-found__search' ) . ']' )[0] ?? null;
			$find = $in( $l, static fn (): string => (string) apply_filters( 'wpml_home_url', home_url( '/' ) ) );
			$check( null !== $form && untrailingslashit( $form->getAttribute( 'action' ) ) === untrailingslashit( $find ) && 2 === count( t134_find( $body, '//form[' . t134_class( 'mizzey-not-found__search' ) . ']//input[@name="s" or (@name="post_type" and @value="product")]' ) ), "A {$l}: the search field asks the store's own search" );
			$way = t134_find( $body, '//*[' . t134_class( 'mizzey-not-found__home' ) . ']//a' )[0] ?? null;
			$check( null !== $way && untrailingslashit( $way->getAttribute( 'href' ) ) === untrailingslashit( $find ), "A {$l}: the way home leads to the home page of the language" );
			$want = $in( $l, static fn (): array => array_column( NotFound::categories( TermSections::CATEGORY_TILES, t134_header_menu() ), 'name' ) );
			$got  = t134_words( $body, '//*[' . t134_class( 'mizzey-not-found__categories' ) . ']//li[not(' . t134_class( 'mizzey-shortcuts__item--all' ) . ')]//*[' . t134_class( 'mizzey-shortcuts__name' ) . ']' );
			$check( array() !== $got && $want === $got, "A {$l}: the top categories are the menu's, in its order (" . implode( ', ', $got ) . ')' );
			$menu = t134_words( $body, '//*[' . t134_class( 'mizzey-categories__name' ) . ']' );
			$check( array() === array_diff( $got, $menu, t134_words( $body, '//a[' . t134_class( 'mizzey-header__link' ) . ']' ) ), "A {$l}: each of them is in the header's own menus" );
			$parts = array( 'mizzey-header', 'mizzey-footer', 'mizzey-tabbar' );
			$check( array() === array_filter( $parts, static fn ( string $c ): bool => 1 !== count( t134_find( $body, '//*[' . t134_class( $c ) . ']' ) ) ), "A {$l}: the header, the footer and the tab bar of every page, once each" );
			$check( str_contains( $body, 'ar' === $l ? 'van-rtl.webp' : 'van.webp' ) && ( 'ar' === $l ) === str_contains( $body, '<html dir="rtl"' ), "A {$l}: the van and the direction of the language" );
		}
		$missing = Redirects::missing();
		$kept    = array_filter( array_keys( $missing ), static fn ( string $path ): bool => str_contains( $path, "{$tag}-nothing" ) );
		$check( count( $kept ) > 0, 'A the missing-page log keeps the addresses that were asked for (' . count( $kept ) . ')' );
		foreach ( array( (string) get_permalink( $text['en'] ), (string) wc_get_page_permalink( 'shop' ) . 'page/2/', home_url( '/' ) ) as $url ) {
			list( $code ) = t134_get( $url );
			$check( 200 === $code, "A an address that exists is still answered ({$url})" );
		}

		// ---- B. The shop page --------------------------------------------------------------------------------------------
		$shop   = array( 'en' => (string) wc_get_page_permalink( 'shop' ), 'ar' => $in( 'ar', static fn (): string => (string) wc_get_page_permalink( 'shop' ) ) );
		$named  = array( 'en' => 'All products', 'ar' => 'كل المنتجات' );
		$shopid = array( 'en' => (int) wc_get_page_id( 'shop' ), 'ar' => (int) apply_filters( 'wpml_object_id', (int) wc_get_page_id( 'shop' ), 'page', true, 'ar' ) );
		$before = array_map( static fn ( int $id ): string => (string) get_post_field( 'post_title', $id, 'raw' ), $shopid );
		$s->on_finish( static function () use ( $shopid, $before ): void {
			global $wpdb;
			foreach ( $shopid as $l => $id ) {
				$wpdb->update( $wpdb->posts, array( 'post_title' => $before[ $l ] ), array( 'ID' => $id ) );
				clean_post_cache( $id );
			}
		} );
		$name_shop = static function ( string $en, string $ar ) use ( $shopid ): void {
			global $wpdb;
			foreach ( array( 'en' => $en, 'ar' => $ar ) as $l => $title ) {
				$wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $shopid[ $l ] ) );
				clean_post_cache( $shopid[ $l ] );
			}
			// A guest's page may be kept by the page cache (NFR-02): as a save in the admin, this lets it go.
			do_action( 'save_post', $shopid['en'], get_post( $shopid['en'] ), true );
		};
		// Each language's own address word (WPML answers get_term in the request's language).
		$slugs = array( 'en' => (string) get_term( $cat['en'] )->slug, 'ar' => (string) $in( 'ar', static fn () => get_term( $cat['ar'] )->slug ) );
		$names = array( 'en' => "{$tag} Garden", 'ar' => "{$tag} حديقة" );
		$name_shop( 'Shop', 'Shop' );
		foreach ( $shop as $l => $url ) {
			list( $code, $body ) = t134_get( $url );
			$check( 200 === $code && array( $named[ $l ] ) === t134_words( $body, '//h1' ), "B {$l}: the shop page's one h1 is \"{$named[$l]}\"" );
			$check( str_starts_with( t134_title( $body ), $named[ $l ] ), "B {$l}: and its document title (" . t134_title( $body ) . ')' );
			$check( str_ends_with( t134_words( $body, '//nav[' . t134_class( 'woocommerce-breadcrumb' ) . ']' )[0] ?? '', $named[ $l ] ), "B {$l}: and its breadcrumb" );
			$check( 12 === count( t134_find( $body, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card' ) . ']' ) ) && 1 === count( t134_find( $body, '//nav[' . t134_class( 'mizzey-pagination' ) . ']' ) ), "B {$l}: twelve products, and the paging" );
			$ids   = $in( $l, static fn (): array => wc_get_products( array( 'status' => 'publish', 'visibility' => 'catalog', 'limit' => -1, 'return' => 'ids', 'suppress_filters' => false ) ) );
			$total = count( $ids );
			$count = t134_words( $body, '//*[' . t134_class( 'mizzey-listing__count' ) . ']//*[' . t134_class( 'mizzey-listing__number' ) . ']' )[0] ?? '';
			$check( number_format_i18n( $total ) === $count, "B {$l}: the count is every product of the store ({$count} of {$total})" );
			$chips = t134_words( $body, '//nav[' . t134_class( 'mizzey-listing__cats' ) . ']//li' );
			// The top categories with a product of this language; one with none has no chip (Listing::shopChips()).
			$tree  = $in( $l, static fn (): array => array_column( array_filter( HeaderData::categories(), static fn ( array $node ): bool => array() !== array_intersect( $ids, get_objects_in_term( array_merge( array( $node['id'] ), get_term_children( $node['id'], 'product_cat' ) ), 'product_cat' ) ) ), 'name' ) );
			$check( in_array( $names[ $l ], $tree, true ) && count( $chips ) === count( $tree ) + 1 && array() === array_filter( $tree, static fn ( string $n ): bool => array() === array_filter( $chips, static fn ( string $c ): bool => str_starts_with( $c, $n ) ) ), "B {$l}: the chips are \"All\" and the top categories with products, the run's own among them (" . count( $chips ) . ' of ' . ( count( $tree ) + 1 ) . ')' );
			$check( in_array( $slugs[ $l ], array_map( static fn ( $n ): string => $n->getAttribute( 'value' ), t134_find( $body, '//input[@name="categories[]"]' ) ), true ), "B {$l}: the Category filter lists the top categories" );
			$check( 'true' === ( ( t134_find( $body, '//*[' . t134_class( 'mizzey-tabbar__categories' ) . ']' )[0] ?? null )?->getAttribute( 'aria-current' ) ), "B {$l}: the tab bar marks Categories, as on a category page" );
			$check( str_contains( $body, 'rel="canonical" href="' . esc_url( $url ) ), "B {$l}: its canonical address is its own" );

			// The filters, the sort, the paging, the count and the empty result: WooCommerce's query, the same as a category's.
			$slug = rawurlencode( $slugs[ $l ] );
			list( , $body ) = t134_get( "{$url}?categories={$slug}&orderby=price-desc" );
			$cards = t134_words( $body, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card__name' ) . ']//a' );
			$check( 12 === count( $cards ) && str_ends_with( $cards[0] ?? '', '14' ) && str_ends_with( $cards[11] ?? '', '03' ), "B {$l}: filtered by the category, the dearest first (" . ( $cards[0] ?? '' ) . ')' );
			list( , $body ) = t134_get( "{$url}page/2/?categories={$slug}&orderby=price-desc" );
			$cards = t134_words( $body, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card__name' ) . ']//a' );
			$check( 2 === count( $cards ), "B {$l}: its second page has the two left" );
			list( , $json ) = t134_get( "{$url}?categories={$slug}&" . Listing::COUNT . '=1' );
			$check( 14 === ( json_decode( $json, true )['count'] ?? null ), "B {$l}: the drawer's count is the server's answer" );
			list( $code, $body ) = t134_get( "{$url}?categories={$slug}&min_price=900000&max_price=900001" );
			$check( 200 === $code && 1 === count( t134_find( $body, '//*[' . t134_class( 'mizzey-listing__empty' ) . ']' ) ) && 1 === count( t134_find( $body, '//h1' ) ), "B {$l}: filters that find nothing show the empty state" );
		}
		// The store's own order, untouched: what WooCommerce lists is what the page shows.
		list( , $body ) = t134_get( $shop['en'] );
		$order = t134_words( $body, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card__name' ) . ']//a' );
		$sort  = t134_words( $body, '//*[@id="mizzey-sort"]//*[' . t134_class( 'mizzey-select__value' ) . ']' )[0] ?? '';
		list( , $again ) = t134_get( $shop['en'] . '?orderby=' . rawurlencode( Listing::defaultSort() ) );
		$check( '' !== $sort && $order === t134_words( $again, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card__name' ) . ']//a' ), "B the default order is the store's ({$sort})" );

		$name_shop( "{$tag} Our shelves", "{$tag} رفوفنا" );
		foreach ( array( 'en' => "{$tag} Our shelves", 'ar' => "{$tag} رفوفنا" ) as $l => $title ) {
			list( , $body ) = t134_get( $shop[ $l ] . '?t134=1' );
			$check( array( $title ) === t134_words( $body, '//h1' ) && str_starts_with( t134_title( $body ), $title ) && str_ends_with( t134_words( $body, '//nav[' . t134_class( 'woocommerce-breadcrumb' ) . ']' )[0] ?? '', $title ), "B {$l}: a title staff give the shop page is its h1, its breadcrumb and its document title" );
		}
		$name_shop( $before['en'], $before['ar'] );

		list( $code, $body ) = t134_get( (string) get_term_link( $ptag, 'product_tag' ) );
		$check( 200 === $code && array( "{$tag} summer" ) === t134_words( $body, '//h1' ) && 1 === count( t134_find( $body, '//*[' . t134_class( 'mizzey-listing__results' ) . ']//*[' . t134_class( 'mizzey-card' ) . ']' ) ), 'B a product tag\'s page is the same listing' );

		// ---- C. The pages of text ---------------------------------------------------------------------------------------
		foreach ( $text as $l => $id ) {
			list( $code, $body ) = t134_get( $in( $l, static fn (): string => (string) get_permalink( $id ) ) );
			$title = get_the_title( $id );
			$check( 200 === $code && array( $title ) === t134_words( $body, '//h1' ) && str_ends_with( t134_words( $body, '//nav[' . t134_class( 'woocommerce-breadcrumb' ) . ']' )[0] ?? '', $title ), "C {$l}: the page's title is its one h1, under its breadcrumb" );
		}
		list( , $body ) = t134_get( (string) get_permalink( $own ) );
		$check( array( 'Its own' ) === t134_words( $body, '//h1' ), 'C a page that brings its own h1 keeps it as the only one' );
		foreach ( array( 'myaccount', 'cart', 'checkout' ) as $woo ) {
			list( , $body ) = t134_get( (string) wc_get_page_permalink( $woo ) );
			$check( ! str_contains( $body, 'mizzey-page-title' ), "C {$woo} is not touched" );
		}
		list( , $body ) = t134_get( home_url( '/' ) );
		$check( ! str_contains( $body, 'mizzey-page-title' ), 'C the home page is not touched' );

		// ---- D. The browser ----------------------------------------------------------------------------------------------
		$plan = array(
			'url'   => array(
				'missing' => array( 'en' => "{$home}/{$tag}-nothing/", 'ar' => "{$home}/ar/{$tag}-nothing/" ),
				'shop'    => $shop,
				'page'    => array( 'en' => (string) get_permalink( $text['en'] ), 'ar' => $in( 'ar', static fn (): string => (string) get_permalink( $text['ar'] ) ) ),
			),
			'name'  => $in( 'en', static fn (): array => array( 'en' => Listing::shopName() ) ) + $in( 'ar', static fn (): array => array( 'ar' => $named['ar'] ) ),
			'title' => array( 'en' => get_the_title( $text['en'] ), 'ar' => get_the_title( $text['ar'] ) ),
		);
		$file = wp_tempnam( 't134-plan' );
		file_put_contents( $file, wp_json_encode( $plan, JSON_UNESCAPED_UNICODE ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out = array();
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/error-and-shop-pages.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out );
		wp_delete_file( $file );
		$result = json_decode( (string) end( $out ), true );
		foreach ( (array) ( $result['checks'] ?? array() ) as $line ) {
			$check( (bool) $line['ok'], 'D ' . $line['what'] );
		}
		$check( is_array( $result ) && ! isset( $result['error'] ) && count( $result['checks'] ?? array() ) > 100, 'D the browser ran to its end' . ( isset( $result['error'] ) ? ': ' . $result['error'] : ( is_array( $result ) ? '' : ': ' . implode( "\n", array_slice( $out, -10 ) ) ) ) );

		return $ok;
	}
);
