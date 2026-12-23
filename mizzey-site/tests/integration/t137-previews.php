<?php
/**
 * t137, spec 066 "Preview" (SSC-13, US-22-10): a content change can be previewed as it will appear, in both languages, on
 * the screens WordPress has no preview for. Every step is the real request a browser makes: the screen is opened, its form
 * is sent to the Preview button's address, and the pages are read by that person, by another of the staff and by a guest.
 *
 * A  a category, a brand and a collection: name, text, pictures, home position, search engine fields, product order; the
 *    Arabic page of an English term, and an Arabic term's own page
 * B  the product page's settings, the store contact and the store words
 * C  privacy: only the person who pressed it, only while signed in and allowed, only with the secret, only for an hour;
 *    never kept by a cache, never indexed; nothing saved
 * D  what the screen refuses is refused with the screen's own message
 * E  "View all" of a home section leads where its products come from, in both languages; the shop's badge filter
 * F  the error page's copy of the store's logo
 * H  every Mizzey block of the registry, of the templates and of the parts is known to the editor; those of the
 *    templates are locked and have no settings (the browser's part of it is with G)
 * I  default product sorting is in WooCommerce > Settings > Products, the option WooCommerce itself reads
 * G  the header, the strip and the footer in the editor's canvas are the store's: mizzey-site/tests/browser/editor-canvas.cjs
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Blocks\ProductSections;
use MizzeySite\Catalogue\ProductFields;
use MizzeySite\Seo\SeoFields;
use MizzeySite\Shipping\DeliveryDates;
use MizzeySite\Storefront\ContactLinks;
use MizzeySite\Storefront\ErrorPage;
use MizzeySite\Storefront\HomeSections;
use MizzeySite\Storefront\Listing;
use MizzeySite\Storefront\ManualOrder;
use MizzeySite\Storefront\Preview;
use MizzeySite\Storefront\ProductPage;
use MizzeySite\Storefront\SiteLogo;
use MizzeySite\Storefront\TermContent;
use MizzeySite\StoreWords\StoreWords;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** A person signed in: the cookies a browser would hold. @return array<string,string> */
function t137_cookies( int $user ): array {
	$end    = time() + HOUR_IN_SECONDS;
	$token  = \WP_Session_Tokens::get_instance( $user )->create( $end );
	$secure = is_ssl() || str_starts_with( admin_url(), 'https' );
	return array(
		( $secure ? SECURE_AUTH_COOKIE : AUTH_COOKIE ) => wp_generate_auth_cookie( $user, $end, $secure ? 'secure_auth' : 'auth', $token ),
		LOGGED_IN_COOKIE                               => wp_generate_auth_cookie( $user, $end, 'logged_in', $token ),
	);
}

/** One request. @return array{0:int,1:string,2:array<string,mixed>} */
function t137_ask( string $url, array $cookies = array(), ?array $post = null ): array {
	$args = array( 'timeout' => 120, 'redirection' => 0, 'headers' => array( 'Cookie' => implode( '; ', array_map( static fn ( $n, $v ): string => $n . '=' . rawurlencode( $v ), array_keys( $cookies ), $cookies ) ) ) );
	$r    = null === $post ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'body' => http_build_query( $post ) ) );
	$h    = wp_remote_retrieve_headers( $r );
	if ( 200 === (int) wp_remote_retrieve_response_code( $r ) ) {
		storefront_refuse_shell( $url, 200, (string) wp_remote_retrieve_body( $r ) ); // A refusal (400, 403) is judged by the check that asked for it.
	}
	return array( (int) wp_remote_retrieve_response_code( $r ), (string) wp_remote_retrieve_body( $r ), is_object( $h ) ? $h->getAll() : array() );
}

/**
 * The screen's form as the browser would send it, and the Preview button's address.
 *
 * @return array{0:string,1:array<string,string>}
 */
function t137_form( string $url, array $cookies, string $form ): array {
	list( , $body ) = t137_ask( $url, $cookies );
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $body );
	libxml_clear_errors();
	$x      = new \DOMXPath( $doc );
	$button = $x->query( '//button[@data-mizzey-preview]' )->item( 0 );
	$out    = array();
	foreach ( $x->query( "//form[@id='{$form}']//*[(self::input or self::textarea or self::select) and @name]" ) as $field ) {
		$type = $field->getAttribute( 'type' );
		if ( in_array( $type, array( 'submit', 'button', 'search' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
			continue;
		}
		$name = $field->getAttribute( 'name' );
		if ( 'select' === $field->nodeName ) {
			$values = array();
			foreach ( $x->query( './/option[@selected]', $field ) as $option ) {
				$values[] = $option->getAttribute( 'value' );
			}
			if ( str_ends_with( $name, '[]' ) ) {
				$out[ substr( $name, 0, -2 ) ] = $values;
			} else {
				$out[ $name ] = $values[0] ?? '';
			}
			continue;
		}
		$out[ $name ] = 'textarea' === $field->nodeName ? ltrim( $field->textContent, "\n" ) : $field->getAttribute( 'value' );
	}
	return array( $button instanceof \DOMElement ? $button->getAttribute( 'formaction' ) : '', array( 'action' => Preview::ACTION ) + $out );
}

/** Where a preview was sent: its address, or ''. */
function t137_to( array $answer ): string {
	return 302 === $answer[0] ? (string) ( $answer[2]['location'] ?? '' ) : '';
}

/** The addresses in the bar of a page that is a preview. @return list<string> */
function t137_bar( string $body ): array {
	preg_match( '#<div class="mizzey-preview-bar".*?</div>#s', $body, $bar );
	preg_match_all( '/class="mizzey-preview-bar__page" href="([^"]+)"/', $bar[0] ?? '', $m );
	return array_map( static fn ( string $u ): string => html_entity_decode( $u ), $m[1] );
}

run(
	new Scenario( 't137-previews', 'SSC-13, US-22-10: any content change can be previewed as it will appear, in both languages' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag   = 'p137-' . strtolower( wp_generate_password( 5, false, false ) );
		$terms = array();
		$posts = array();
		$kept  = array( ProductPage::RETURNS . 'en' => get_option( ProductPage::RETURNS . 'en' ), ContactLinks::NUMBER => get_option( ContactLinks::NUMBER ), StoreWords::OPTION => get_option( StoreWords::OPTION ) );
		$s->on_finish( static function () use ( &$terms, &$posts ): void {
			wp_set_current_user( 0 );
			do_action( 'wpml_switch_language', 'en' );
			foreach ( array_reverse( $terms ) as $t ) {
				wp_delete_term( $t[0], $t[1] );
			}
			foreach ( $posts as $p ) {
				wp_delete_post( $p, true );
			}
		} );
		$person = static function ( string $role ) use ( $s, $tag ): int {
			$id = (int) wp_insert_user( array( 'user_login' => "{$tag}-{$role}-" . wp_rand(), 'user_email' => "{$tag}-{$role}-" . wp_rand() . '@example.com', 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
			$s->track_user( $id );
			return $id;
		};
		$manager  = $person( 'shop_manager' );
		$me       = t137_cookies( $manager );
		$other    = t137_cookies( $person( 'shop_manager' ) );
		$customer = t137_cookies( $person( 'customer' ) );
		wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );

		$in = static function ( string $language, callable $do ) {
			do_action( 'wpml_switch_language', $language );
			try {
				return $do();
			} finally {
				do_action( 'wpml_switch_language', 'en' );
			}
		};
		do_action( 'wpml_switch_language', 'en' );
		$make = static function ( string $name, string $arabic, string $taxonomy ) use ( &$terms, $in ): array {
			$en      = (int) wp_insert_term( $name, $taxonomy )['term_id'];
			$ar      = (int) $in( 'ar', static fn () => wp_insert_term( $arabic, $taxonomy, array( 'slug' => sanitize_title( $name ) . '-ar' ) ) )['term_id'];
			$terms[] = array( $en, $taxonomy );
			$terms[] = array( $ar, $taxonomy );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => (int) get_term( $ar )->term_taxonomy_id, 'element_type' => "tax_{$taxonomy}", 'trid' => apply_filters( 'wpml_element_trid', null, (int) get_term( $en )->term_taxonomy_id, "tax_{$taxonomy}" ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			return array( $en, $ar );
		};
		$picture = static function ( string $name ) use ( &$posts ): int {
			$png     = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' );
			$up      = wp_upload_bits( $name . '.png', null, $png );
			$id      = (int) wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $name, 'post_status' => 'inherit' ), $up['file'] );
			$posts[] = $id;
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $up['file'] ) );
			return $id;
		};
		list( $cat, $cat_ar )     = $make( "{$tag} Garden", "{$tag} حديقة", 'product_cat' );
		list( $brand )            = $make( "{$tag} Brand", "{$tag} ماركة", 'product_brand' );
		list( $coll )             = $make( "{$tag} Picks", "{$tag} مختارات", 'product_collection' );
		list( $taken )            = $make( "{$tag} Taken", "{$tag} محجوز", 'product_cat' );
		$image                    = $picture( "{$tag}-picture" );
		$products                 = array();
		foreach ( array( 'One', 'Two', 'Three' ) as $name ) {
			$p = $s->simple_product( "{$tag} {$name}", '100', null );
			$p->set_category_ids( array( $cat ) );
			$p->update_meta_data( ProductFields::BADGES, array( 'trending' ) );
			$p->save();
			wp_set_object_terms( $p->get_id(), array( $coll ), 'product_collection' );
			$products[] = $p->get_id();
		}
		$screen = static fn ( int $id, string $taxonomy, string $lang = 'en' ): string => admin_url( "term.php?taxonomy={$taxonomy}&tag_ID={$id}&post_type=product&lang={$lang}" );
		$link   = static fn ( int $id, string $taxonomy, string $lang ): string => (string) $in( $lang, static fn () => get_term_link( $id, $taxonomy ) );
		$before = array( get_term( $cat, 'product_cat' )->name, get_term_meta( $cat ), get_post_meta( $products[2] ), get_option( ProductPage::RETURNS . 'en' ) );

		// ---- A. The category -------------------------------------------------------------------------------------------
		list( $action, $form ) = t137_form( $screen( $cat, 'product_cat' ), $me, 'edittag' );
		$check( '' !== $action && isset( $form['mizzey_order'], $form['mizzey_banner'], $form['mizzey_seo[title]'], $form['mizzey_home_position'] ), 'A the category screen has the Preview button, and its form every field of it' );
		$new = array( 'name' => "{$tag} Terrace", 'description' => "{$tag} new words.", 'mizzey_banner' => (string) $image, 'mizzey_on_home' => '1', 'mizzey_home_position' => '0', 'mizzey_seo[title]' => "{$tag} SEO", 'mizzey_seo[description]' => "{$tag} meta", 'mizzey_order' => "{$products[2]},{$products[0]}" ) + $form;
		$to  = t137_to( t137_ask( $action, $me, $new ) );
		$check( str_starts_with( $to, $link( $cat, 'product_cat', 'en' ) ) && str_contains( $to, Preview::PARAM . '=' ), "A it opens the category's own page ({$to})" );
		list( $code, $body, $headers ) = t137_ask( $to, $me );
		storefront_refuse_shell( $to, $code, $body );
		$check( 200 === $code && str_contains( $body, "{$tag} Terrace</h1>" ) && str_contains( $body, "{$tag} new words." ) && ! str_contains( $body, "{$tag} Garden</h1>" ), 'A the unsaved name and text show' );
		$check( str_contains( $body, "<title>{$tag} SEO" ) && str_contains( $body, "content=\"{$tag} meta\"" ), 'A so do the search engine fields' );
		$check( 1 === preg_match( '#mizzey-listing__tile.{0,400}' . preg_quote( "{$tag}-picture", '#' ) . '#s', $body ), 'A and the picture' );
		$main  = (string) strstr( $body, 'mizzey-listing__results' );
		$place = array_map( static fn ( string $n ) => strpos( $main, "{$tag} {$n}" ), array( 'Three', 'One', 'Two' ) );
		$check( ! in_array( false, $place, true ) && $place[0] < $place[1] && $place[1] < $place[2], 'A and the order of the order box (' . wp_json_encode( $place ) . ')' );
		$bar = t137_bar( $body );
		$check( 2 === count( $bar ) && 1 === preg_match( '#aria-current="page" aria-label="English"#', $body ) && str_contains( $body, '>Back to editing</a>' ), 'A a bar says it is a preview, leads to its page in the other language, and back (' . count( $bar ) . ')' );
		list( , $arabic ) = t137_ask( $bar[1] ?? '', $me );
		$check( str_contains( $arabic, 'dir="rtl"' ) && str_contains( $arabic, "{$tag}-picture" ) && str_contains( $arabic, 'mizzey-preview-bar' ), 'A the Arabic page shows what both languages share (the picture)' );
		list( , $home ) = t137_ask( add_query_arg( Preview::PARAM, wp_parse_args( (string) wp_parse_url( $to, PHP_URL_QUERY ) )[ Preview::PARAM ], home_url( '/' ) ), $me );
		$check( ! str_contains( $home, 'mizzey-shortcuts' ) || str_contains( $home, "{$tag} Terrace" ), 'A the home page shows it at its unsaved position, when it has the section' );

		// ---- C. Privacy, with that preview ---------------------------------------------------------------------------------
		$check( str_contains( (string) ( is_array( $headers['cache-control'] ?? '' ) ? implode( ',', $headers['cache-control'] ) : $headers['cache-control'] ?? '' ), 'no-store' ) && 'no-store' === ( $headers['cdn-cache-control'] ?? '' ) && str_contains( (string) ( $headers['x-robots-tag'] ?? '' ), 'noindex' ) && 1 === preg_match( '#<meta name=.robots. content=.[^\'"]*noindex#', $body ), 'C never kept by a cache, never indexed' );
		foreach ( array( 'a guest' => array(), 'a customer' => $customer ) as $who => $cookies ) {
			list( $code, $seen, $h ) = t137_ask( $to, $cookies );
			$check( 200 === $code && str_contains( $seen, "{$tag} Garden</h1>" ) && ! str_contains( $seen, "{$tag} Terrace" ) && ! str_contains( $seen, 'mizzey-preview-bar' ) && str_contains( implode( ',', (array) ( $h['cache-control'] ?? '' ) ), 'no-store' ), "C {$who} with the address sees the page as every shopper, and it is not kept" );
		}
		list( $code, $seen ) = t137_ask( $to, $other );
		$check( 403 === $code && ! str_contains( $seen, "{$tag} Terrace" ), 'C another manager does not see it, and is told' );
		list( $code ) = t137_ask( preg_replace( '/[0-9a-f]{32}/', str_repeat( '0', 32 ), $to ), $me );
		$check( 403 === $code, 'C nor does anyone without the secret' );
		list( $code, $seen ) = t137_ask( $link( $cat, 'product_cat', 'en' ) );
		$check( 200 === $code && str_contains( $seen, "{$tag} Garden</h1>" ), 'C the shop itself is as it was' );
		clean_term_cache( $cat );
		wp_cache_flush();
		$check( $before === array( get_term( $cat, 'product_cat' )->name, get_term_meta( $cat ), get_post_meta( $products[2] ), get_option( ProductPage::RETURNS . 'en' ) ), 'C nothing was saved' );
		$timeout = (int) get_option( "_transient_timeout_mizzey_preview_{$manager}_term-{$cat}" );
		$check( wp_using_ext_object_cache() || ( $timeout > time() + 3000 && $timeout <= time() + HOUR_IN_SECONDS ), 'C it is kept for one hour' );
		$check( 403 === t137_ask( $action, $other, $new )[0] && 403 === t137_ask( remove_query_arg( Preview::NONCE, $action ), $me, $new )[0], 'C the button of one person is no other\'s, and nothing is kept without its nonce' );
		$second = t137_to( t137_ask( $action, $me, array( 'name' => "{$tag} Second" ) + $new ) );
		$check( 403 === t137_ask( $to, $me )[0] && str_contains( t137_ask( $second, $me )[1], "{$tag} Second</h1>" ), 'C a newer preview of the same screen replaces the older' );
		delete_transient( "mizzey_preview_{$manager}_term-{$cat}" );
		list( $code, $seen ) = t137_ask( $second, $me );
		$check( 403 === $code && str_contains( $seen, 'This preview has ended' ), 'C an ended preview says so' );

		// ---- A. The Arabic term, the brand, the collection ---------------------------------------------------------------
		list( $action, $form ) = t137_form( $screen( $cat_ar, 'product_cat', 'ar' ), $me, 'edittag' );
		$to = t137_to( t137_ask( $action, $me, array( 'name' => "{$tag} شرفة" ) + $form ) );
		list( , $seen ) = t137_ask( $to, $me );
		$check( str_starts_with( $to, $link( $cat_ar, 'product_cat', 'ar' ) ) && str_contains( $seen, "{$tag} شرفة</h1>" ) && str_contains( $seen, 'dir="rtl"' ), 'A an Arabic term previews its Arabic page' );
		update_user_meta( $manager, \MizzeySite\I18n\LanguagePreference::META, 'en' );
		list( $code ) = t137_ask( $to, $me );
		delete_user_meta( $manager, \MizzeySite\I18n\LanguagePreference::META );
		$check( 200 === $code, 'A and is not moved to the language the person reads the shop in' );
		list( $action, $form ) = t137_form( $screen( $brand, 'product_brand' ), $me, 'edittag' );
		$to = t137_to( t137_ask( $action, $me, array( 'name' => "{$tag} Labs", 'product_cat_thumbnail_id' => (string) $image ) + $form ) );
		list( , $seen ) = t137_ask( $to, $me );
		$check( str_contains( $seen, "{$tag} Labs" ) && 1 === preg_match( '#<h1[^>]*>[^<]*' . preg_quote( "{$tag} Labs", '#' ) . '#', $seen ) && str_contains( $seen, "{$tag}-picture" ), 'A a brand: its name and its picture' );
		list( $action, $form ) = t137_form( $screen( $coll, 'product_collection' ), $me, 'edittag' );
		$to = t137_to( t137_ask( $action, $me, array( 'description' => "{$tag} curated.", 'mizzey_term_image' => (string) $image, 'mizzey_order' => "{$products[1]}" ) + $form ) );
		list( , $seen ) = t137_ask( $to, $me );
		$check( str_contains( $seen, "{$tag} curated." ) && str_contains( $seen, "{$tag}-picture" ) && str_contains( $seen, 'Picked by the Mizzey team' ), 'A a collection: its text, its picture and its order' );

		$holidays_before = get_option( DeliveryDates::HOLIDAYS );
		// ---- D. Refused --------------------------------------------------------------------------------------------------
		list( $action, $form ) = t137_form( $screen( $cat, 'product_cat' ), $me, 'edittag' );
		list( $code, $seen )   = t137_ask( $action, $me, array( 'name' => ' ' ) + $form );
		$check( 400 === $code && str_contains( $seen, 'A name is required' ), 'D a term without a name is refused with WordPress\'s own message' );
		list( $code, $seen ) = t137_ask( $action, $me, array( 'slug' => get_term( $taken )->slug ) + $form );
		$check( 400 === $code && str_contains( $seen, 'is already in use by another term' ), 'D and one with another\'s address' );
		list( $code, $seen ) = t137_ask( $action, $me, array( 'mizzey_banner' => 'not-a-picture' ) + $form );
		$check( 400 === $code && str_contains( $seen, 'is not a picture in the media library' ) && false === get_transient( "mizzey_term_notice_{$manager}" ), 'D and a picture that is none, with the screen\'s own words' );

		list( $code, $seen ) = t137_ask( $action, $me, array( 'mizzey_seo[canonical]' => 'mizzey store' ) + $form );
		$check( 400 === $code && str_contains( $seen, 'is not a web address' ), 'D and a canonical address that is none' );
		list( $post_to, $save ) = array( admin_url( 'edit-tags.php' ), array( 'mizzey_seo[canonical]' => 'mizzey store' ) + $form );
		$save['action'] = 'editedtag';
		$kept_address   = 'https://example.com/t137-kept';
		t137_ask( $post_to, $me, array( 'mizzey_seo[canonical]' => $kept_address ) + $save );
		t137_ask( $post_to, $me, $save );
		wp_cache_flush();
		$check( str_contains( t137_ask( $screen( $cat, 'product_cat' ), $me )[1], 'Canonical address: &quot;mizzey store&quot; is not a web address, so nothing is changed' ), 'D which a save says too, on the screen' );
		$check( $kept_address === get_term_meta( $cat, ProductFields::CANONICAL, true ), 'D and the old one is kept (' . get_term_meta( $cat, ProductFields::CANONICAL, true ) . ')' );
		t137_ask( $post_to, $me, array( 'mizzey_seo[canonical]' => '' ) + $save );
		wp_cache_flush();
		$check( '' === get_term_meta( $cat, ProductFields::CANONICAL, true ), 'D an empty one takes it away' );
		list( $action, $form ) = t137_form( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . ProductPage::SECTION ), $me, 'mainform' );
		list( $code, $seen ) = t137_ask( $action, $me, array( DeliveryDates::CUTOFF => '25:70' ) + $form );
		$check( 400 === $code && str_contains( $seen, 'is not a time, so 14:00 is kept' ), 'D and a cut-off that is no time' );
		list( , $seen ) = t137_ask( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . ProductPage::SECTION ), $me, array( DeliveryDates::CUTOFF => '25:70', 'save' => 'Save changes' ) + array_diff_key( $form, array( 'action' => 1 ) ) );
		wp_cache_flush();
		$check( str_contains( $seen, 'is not a time, so 14:00 is kept' ) && get_option( DeliveryDates::CUTOFF ) !== '25:70', 'D which a save says too, and keeps the time there was' );

		$page_url = admin_url( 'admin.php?page=wc-settings&tab=products&section=' . ProductPage::SECTION );
		$s->on_finish( static function () use ( $holidays_before ): void {
			false === $holidays_before ? delete_option( DeliveryDates::HOLIDAYS ) : update_option( DeliveryDates::HOLIDAYS, $holidays_before );
		} );
		$typed = "2026-12-25 عيد الميلاد\n25/12/2026\n\n2026-02-30\n2027-01-01, 2027-01-07\n2026-12-25 to 2026-12-30\nيوم <b>مم</b>";
		$wrong = array( '25/12/2026', '2026-02-30', '2026-12-25 to 2026-12-30', 'يوم <b>مم</b>' );
		list( $action, $form ) = t137_form( $page_url, $me, 'mainform' );
		list( $code, $seen ) = t137_ask( $action, $me, array( DeliveryDates::HOLIDAYS => $typed ) + $form );
		$named = static fn ( string $html ): int => count( array_filter( $wrong, static fn ( string $l ): bool => str_contains( html_entity_decode( $html ), "Holidays: the line \"{$l}\" is not a date" ) ) );
		$check( 400 === $code && 4 === $named( $seen ) && 4 === substr_count( $seen, 'Holidays: the line' ), 'D and each wrong line of the holidays, by name (' . $code . ', ' . $named( $seen ) . ')' );
		wp_cache_flush();
		$check( (string) get_option( DeliveryDates::HOLIDAYS ) === (string) $holidays_before, 'D of which nothing is saved by the preview' );
		list( , $seen ) = t137_ask( $page_url, $me, array( DeliveryDates::HOLIDAYS => $typed, 'save' => 'Save changes' ) + array_diff_key( $form, array( 'action' => 1 ) ) );
		wp_cache_flush();
		$check( 4 === $named( $seen ) && "2026-12-25 عيد الميلاد\n2027-01-01, 2027-01-07" === get_option( DeliveryDates::HOLIDAYS ) && array( '2026-12-25', '2027-01-01', '2027-01-07' ) === DeliveryDates::holidays(), 'D which a save says too, and keeps the lines that are dates (' . $named( $seen ) . ', ' . wp_json_encode( get_option( DeliveryDates::HOLIDAYS ) ) . ')' );
		list( , $seen ) = t137_ask( $page_url, $me, array( DeliveryDates::HOLIDAYS => "2026-12-25\r\n2027-01-01", 'save' => 'Save changes' ) + array_diff_key( $form, array( 'action' => 1 ) ) );
		$check( str_contains( $seen, 'Your settings have been saved' ) && ! str_contains( $seen, 'Holidays: the line' ), 'D right lines are saved with nothing said' );

		$video = static function () use ( $products ): string {
			wp_cache_flush();
			return (string) get_post_meta( $products[0], ProductFields::VIDEO, true );
		};
		$edit  = admin_url( "post.php?post={$products[0]}&action=edit" );
		$good  = 'https://www.youtube.com/watch?v=t137video';
		$send  = static function ( string $address, array $more = array() ) use ( $edit, $me ): array {
			list( , $form ) = t137_form( $edit, $me, 'post' );
			return t137_ask( admin_url( 'post.php' ), $me, array( 'action' => 'editpost', 'mizzey_video' => $address ) + $more + $form );
		};
		$send( $good );
		$check( $good === $video(), 'D the product screen saves a video address (' . $video() . ')' );
		$send( 'youtube video' );
		$check( $good === $video() && str_contains( html_entity_decode( t137_ask( $edit, $me )[1] ), 'Video address: "youtube video" is not a web address' ), 'D a video address that is none is named on the screen, and the old one is kept (' . $video() . ')' );
		list( $code, $seen ) = $send( 'youtube video', array( 'wp-preview' => 'dopreview' ) );
		$check( 400 === $code && str_contains( $seen, 'Video address: &quot;youtube video&quot; is not a web address' ) && $good === $video(), "D and on the product's preview ({$code})" );
		$check( 302 === $send( $good, array( 'wp-preview' => 'dopreview' ) )[0], 'D a right one previews' );
		$send( '' );
		$check( '' === $video(), 'D an empty one takes the video away' );
		$canonical = static function ( int $id ): string {
			wp_cache_flush();
			return (string) get_post_meta( $id, ProductFields::CANONICAL, true );
		};
		$send( '', array( 'mizzey_seo_canonical' => $kept_address ) );
		$send( '', array( 'mizzey_seo_canonical' => 'mizzey store' ) );
		$check( $kept_address === $canonical( $products[0] ) && str_contains( html_entity_decode( t137_ask( $edit, $me )[1] ), 'Canonical address: "mizzey store" is not a web address, so nothing is changed' ), 'D a product\'s canonical address that is none is named, and the old one is kept (' . $canonical( $products[0] ) . ')' );
		$send( '', array( 'mizzey_seo_canonical' => '' ) );
		$check( '' === $canonical( $products[0] ), 'D and an empty one takes it away' );
		$about = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} canonical" ) );
		$posts[] = $about;
		foreach ( array( $kept_address => $kept_address, 'mizzey store' => $kept_address, '' => '' ) as $typed => $left ) {
			wp_set_current_user( $manager );
			$_POST = array( SeoFields::NONCE . '_nonce' => wp_create_nonce( SeoFields::NONCE ), 'mizzey_seo' => array( 'canonical' => $typed ) );
			SeoFields::savePage( $about );
			$_POST = array();
			$check( $left === $canonical( $about ), "D a page's, typed \"{$typed}\": " . $canonical( $about ) );
		}

		// ---- I. Default product sorting -------------------------------------------------------------------------------
		$sort = get_option( 'woocommerce_default_catalog_orderby' );
		$s->on_finish( static function () use ( $sort ): void {
			false === $sort ? delete_option( 'woocommerce_default_catalog_orderby' ) : update_option( 'woocommerce_default_catalog_orderby', $sort );
		} );
		$products_url = admin_url( 'admin.php?page=wc-settings&tab=products' );
		list( , $form ) = t137_form( $products_url, $me, 'mainform' );
		unset( $form['action'] );
		$save = static function ( string $value ) use ( $products_url, $me, $form ): string {
			t137_ask( $products_url, $me, array( 'woocommerce_default_catalog_orderby' => $value, 'save' => 'Save changes' ) + $form );
			wp_cache_flush();
			return (string) get_option( 'woocommerce_default_catalog_orderby' );
		};
		$check( array_key_exists( 'woocommerce_default_catalog_orderby', $form ) && '' !== $form['woocommerce_default_catalog_orderby'], 'I a store manager finds it in WooCommerce, Settings, Products' );
		$check( 'price-desc' === $save( 'price-desc' ) && 'price-desc' === Listing::defaultSort(), 'I it is the option the lists read' );
		$check( 'menu_order' === $save( 'nonsense' ), 'I only a choice of the list is kept' );
		$screen_form = t137_ask( $products_url, $me )[1];
		preg_match( '#<select[^>]*name="woocommerce_default_catalog_orderby".*?</select>#s', $screen_form, $list );
		preg_match_all( '#<option[^>]*value="([^"]+)"#s', $list[0] ?? '', $values );
		$check( array( 'menu_order', 'popularity', 'date', 'price', 'price-desc' ) === $values[1], 'I with WooCommerce\'s own choices, less the order by rating, which the lists do not have (' . implode( ', ', $values[1] ) . ')' );
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => 'rating' ), array( 'option_name' => 'woocommerce_default_catalog_orderby' ) );
		wp_cache_flush();
		$screen_form = t137_ask( $products_url, $me )[1];
		preg_match( '#<select[^>]*name="woocommerce_default_catalog_orderby".*?</select>#s', $screen_form, $list );
		preg_match( '#<option[^>]*value="([^"]+)"[^>]*selected#s', $list[0] ?? '', $chosen );
		$check( 'menu_order' === get_option( 'woocommerce_default_catalog_orderby' ) && 'menu_order' === Listing::defaultSort() && 'menu_order' === ( $chosen[1] ?? '' ), 'I saved as by rating, it reads as the first choice, in the store and on the screen (' . ( $chosen[1] ?? '' ) . ')' );

		// ---- B. Settings and words ---------------------------------------------------------------------------------------
		list( $action, $form ) = t137_form( admin_url( 'admin.php?page=wc-settings&tab=products&section=' . ProductPage::SECTION ), $me, 'mainform' );
		$to   = t137_to( t137_ask( $action, $me, array( ProductPage::RETURNS . 'en' => "{$tag} returns en", ProductPage::RETURNS . 'ar' => "{$tag} returns ar" ) + $form ) );
		list( , $seen ) = t137_ask( $to, $me );
		$bar = t137_bar( $seen );
		$check( str_contains( $to, '/product/' ) && str_contains( $seen, "{$tag} returns en" ) && 4 <= count( $bar ) + 1, "B the product page's settings open the newest product with the unsaved words ({$to})" );
		$ar_page = array_values( array_filter( $bar, static fn ( string $u ): bool => str_contains( $u, '/ar/' ) && str_contains( $u, '/product/' ) ) )[0] ?? '';
		$check( '' === $ar_page || str_contains( t137_ask( $ar_page, $me )[1], "{$tag} returns ar" ), 'B and its Arabic page, when it has one, with the Arabic words' );
		$check( ! str_contains( t137_ask( remove_query_arg( Preview::PARAM, $to ) )[1], "{$tag} returns" ), 'B no shopper gets them' );

		list( $action, $form ) = t137_form( admin_url( 'admin.php?page=wc-settings&tab=general' ), $me, 'mainform' );
		$to = t137_to( t137_ask( $action, $me, array( ContactLinks::NUMBER => '201234567890', 'woocommerce_store_city' => "{$tag} city" ) + $form ) );
		$check( str_contains( t137_ask( $to, $me )[1], 'wa.me/201234567890' ), 'B the store contact: the home page links to the unsaved number' );
		$record = get_transient( "mizzey_preview_{$manager}_contact" );
		$check( is_array( $record ) && ! isset( $record['options']['woocommerce_store_city'] ), 'B and carries no other setting of that screen' );

		$url = admin_url( 'admin.php?page=mizzey-store-words&s=' . rawurlencode( 'Categories' ) );
		list( $action, $form ) = t137_form( $url, $me, 'mizzey-store-words-form' );
		$id   = md5( 'Categories' );
		unset( $form[ "words[en][{$id}][0]" ], $form[ "words[ar][{$id}][0]" ] );
		$to   = t137_to( t137_ask( $action, $me, array( "words[en][{$id}][0]" => "{$tag} Find", "was[en][{$id}][0]" => md5( '' ), "words[ar][{$id}][0]" => "{$tag} ابحث", "was[ar][{$id}][0]" => md5( '' ) ) + $form ) );
		list( , $seen ) = t137_ask( $to, $me );
		$bar = t137_bar( $seen );
		$there = t137_ask( $bar[1] ?? '', $me );
		$check( str_contains( $seen, "{$tag} Find" ) && str_contains( $there[1], "{$tag} ابحث" ), 'B store words: the home page in each language with the unsaved words (' . $to . ', ' . (int) str_contains( $seen, "{$tag} Find" ) . ', ' . ( $bar[1] ?? '' ) . ', ' . $there[0] . ')' );
		$check( ! str_contains( t137_ask( home_url( '/' ) )[1], "{$tag} Find" ), 'B no shopper gets them' );
		list( $code, $seen ) = t137_ask( $action, $me, array( "words[en][{$id}][0]" => 'Find <b>it</b>', "was[en][{$id}][0]" => md5( '' ) ) + $form );
		$check( 400 === $code && str_contains( $seen, 'Use plain words' ), 'D words the screen refuses are refused with its reason' );
		wp_cache_flush();
		foreach ( $kept as $option => $value ) {
			// Saving the screen stores an empty field where there was no option yet: the same words.
			$check( ( get_option( $option ) ?: '' ) === ( $value ?: '' ), "C {$option} is as it was" );
		}

		// ---- E. View all -------------------------------------------------------------------------------------------------
		$all = static function ( array $attributes, bool $deals = false ): string {
			$attributes += array( 'heading' => 'x', 'count' => 24 );
			$html = $deals ? ProductSections::renderDeals( $attributes ) : ProductSections::renderProducts( $attributes );
			return 1 === preg_match( '/class="mizzey-(?:products|home)__all" href="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
		};
		$sold = wc_get_product( $products[0] );
		$sold->set_sale_price( '80' );
		$sold->set_featured( true );
		$sold->save();
		delete_transient( 'wc_products_onsale' );
		$shop  = (string) wc_get_page_permalink( 'shop' );
		$cases = array(
			'newest'     => array( array( 'source' => 'newest' ), "{$shop}?orderby=date" ),
			'on sale'    => array( array( 'source' => 'sale' ), "{$shop}?on_sale=1" ),
			'a badge'    => array( array( 'source' => 'badge', 'badge' => 'trending' ), "{$shop}?badge=trending" ),
			'featured'   => array( array( 'source' => 'featured' ), $shop ),
			'category'   => array( array( 'source' => 'category', 'term' => $cat ), $link( $cat, 'product_cat', 'en' ) ),
			'collection' => array( array( 'source' => 'collection', 'term' => $coll ), $link( $coll, 'product_collection', 'en' ) ),
			'typed'      => array( array( 'source' => 'newest', 'link' => home_url( '/mine/' ) ), home_url( '/mine/' ) ),
			'by hand'    => array( array( 'source' => 'products', 'products' => $products ), '' ),
		);
		foreach ( $cases as $what => list( $attributes, $want ) ) {
			$got = $all( $attributes );
			$check( $want === $got, "E View all, {$what}: {$got}" );
		}
		$check( "{$shop}?on_sale=1" === $all( array( 'source' => 'products', 'products' => $products ), true ), 'E the deals panel picked by hand leads to what is on sale' );
		$ar_shop = $in( 'ar', static fn () => Listing::shopUrl( array( 'orderby' => 'date' ) ) );
		$check( str_contains( $ar_shop, '/ar/' ) && str_ends_with( $ar_shop, '?orderby=date' ), "E on an Arabic page, the Arabic shop ({$ar_shop})" );
		list( $code, $seen ) = t137_ask( "{$shop}?badge=trending" );
		$check( 200 === $code && str_contains( $seen, "{$tag} Two" ) && str_contains( $seen, 'name="badge" value="trending"' ) && 1 === preg_match( '#mizzey-listing__applied.*?Trending#s', $seen ), 'E the shop shows the products with the badge, says so, and the filter form keeps it' );
		$plain = t137_ask( "{$shop}?badge=nothing" );
		$check( 200 === $plain[0] && ! str_contains( $plain[1], 'name="badge"' ), 'E a badge that is none is ignored' );
		$check( ! str_contains( t137_ask( "{$shop}?badge=limited" )[1], "{$tag} Two</a>" ), 'E and one the product does not carry leaves it out' );

		// ---- The editor's live view of the header and the footer ------------------------------------------------------------
		list( $code ) = t137_ask( add_query_arg( array( 'x[]' => '1' ), $shop ) );
		$check( 200 === $code, "B a list in an address (as the editor sends a block's settings) does not stop a page with the language switch ({$code})" );

		// ---- H. The editor knows every block -------------------------------------------------------------------------------
		// The runner skips the theme; as t132 does, its blocks are registered by hand.
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'mizzey/page-title' ) ) {
			require_once get_theme_root() . '/mizzey-theme/functions.php';
			foreach ( array( 'Header', 'Footer', 'Strip', 'Listing', 'BrandsIndex', 'NotFound', 'PageTitle', 'Search', 'CartPage', 'Checkout' ) as $part ) {
				( 'MizzeySite\\Theme\\' . $part . '\\register' )();
			}
			foreach ( array( 'product-card', 'product-rail', 'product-buy', 'product-details', 'wishlist' ) as $again ) {
				unregister_block_type( "mizzey/{$again}" );
			}
			\MizzeySite\Storefront\ProductCard::registerBlocks();
			\MizzeySite\Storefront\ProductBuy::registerBlock();
			\MizzeySite\Storefront\ProductDetails::registerBlock();
			\MizzeySite\Wishlist\WishlistPage::registerBlock();
		}
		$known = array();
		$files = '';
		foreach ( glob( get_theme_root() . '/mizzey-theme/{templates,parts}/*.html', GLOB_BRACE ) as $html ) {
			$files .= file_get_contents( $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		preg_match_all( '#<!-- wp:(mizzey/[a-z-]+)#', $files, $used );
		foreach ( \WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type ) {
			if ( str_starts_with( $name, 'mizzey/' ) ) {
				$known[ $name ] = $type;
			}
		}
		$deaf = array_keys( array_filter( $known, static fn ( $type ): bool => array() === $type->editor_script_handles ) );
		$check( 20 <= count( $known ) && array() === $deaf, 'H every block of the registry has an editor registration (' . count( $known ) . '; without: ' . implode( ', ', $deaf ) . ')' );
		$check( 10 <= count( array_unique( $used[1] ) ) && array() === array_diff( $used[1], array_keys( $known ) ), 'H and every block of the templates and the parts is one of them (' . implode( ', ', array_unique( $used[1] ) ) . ')' );
		$mine = array_diff( array_unique( $used[1] ), array( 'mizzey/site-header', 'mizzey/site-footer', 'mizzey/announcement-strip' ) );
		$open = array_filter( $mine, static fn ( string $n ): bool => array( 'move' => true, 'remove' => true ) !== ( $known[ $n ]->attributes['lock']['default'] ?? null ) || false !== ( $known[ $n ]->supports['lock'] ?? null ) );
		$check( array() === $open, 'H the templates\' own blocks are locked (' . implode( ', ', $open ) . ')' );

		// ---- G. The header, the strip and the footer in the editor's canvas, beside the store ---------------------------------
		$long  = str_repeat( '<!-- wp:paragraph --><p>' . str_repeat( "{$tag} words of a page longer than the screen. ", 12 ) . "</p><!-- /wp:paragraph -->\n", 10 );
		$pages = array( 'en' => (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} long", 'post_content' => $long ) ) );
		$pages['ar'] = (int) $in( 'ar', static fn () => wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} طويلة", 'post_name' => "{$tag}-long-ar", 'post_content' => $long ) ) );
		array_push( $posts, ...array_values( $pages ) );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $pages['ar'], 'element_type' => 'post_page', 'trid' => apply_filters( 'wpml_element_trid', null, $pages['en'], 'post_page' ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$editor = static fn ( string $type, string $id, string $l ): string => admin_url( 'site-editor.php?canvas=edit&postType=' . $type . '&postId=' . get_stylesheet() . '//' . $id . '&lang=' . $l );
		$templates = static function ( string $l ) use ( $editor ): array {
			$out = array();
			foreach ( glob( get_theme_root() . '/mizzey-theme/templates/*.html' ) as $html ) {
				preg_match_all( '#<!-- wp:(mizzey/[a-z-]+)#', (string) file_get_contents( $html ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				if ( array() !== $m[1] ) {
					$out[] = array( 'slug' => basename( $html, '.html' ), 'url' => $editor( 'wp_template', basename( $html, '.html' ), $l ), 'blocks' => $m[1] );
				}
			}
			return $out;
		};
		$plan   = array( 'admin' => admin_url(), 'cookies' => array_map( static fn ( $n, $v ): array => array( 'name' => $n, 'value' => rawurlencode( $v ) ), array_keys( $me ), $me ) );
		foreach ( $pages as $l => $id ) {
			$plan['editor'][ $l ] = $editor( 'wp_template', 'page', $l );
			$plan['parts'][ $l ]  = array( 'header' => $editor( 'wp_template_part', 'header', $l ), 'footer' => $editor( 'wp_template_part', 'footer', $l ) );
			$plan['page'][ $l ]   = admin_url( "post.php?post={$id}&action=edit&lang={$l}" );
			$plan['templates'][ $l ] = $templates( $l );
			$plan['store'][ $l ]  = (string) $in( $l, static fn () => get_permalink( $id ) );
		}
		$file = wp_tempnam( 't137-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out = array();
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/editor-canvas.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out );
		wp_delete_file( $file );
		$result = json_decode( (string) end( $out ), true );
		foreach ( (array) ( $result['checks'] ?? array() ) as $line ) {
			$check( (bool) $line['ok'], 'G ' . $line['what'] );
		}
		$check( is_array( $result ) && ! isset( $result['error'] ) && count( $plan['templates']['en'] ) + count( $plan['templates']['ar'] ) + 19 === count( $result['checks'] ?? array() ), 'G the browser ran to its end' . ( isset( $result['error'] ) ? ': ' . $result['error'] : ( is_array( $result ) ? '' : ': ' . implode( "\n", array_slice( $out, -10 ) ) ) ) );

		// ---- F. The error page's logo --------------------------------------------------------------------------------------
		require_once WP_PLUGIN_DIR . '/mizzey-site/src/Storefront/ErrorPage.php';
		$place = WP_CONTENT_DIR . ErrorPage::LOGO_FILE;
		$logo   = array( get_theme_mod( 'custom_logo' ), get_option( 'site_logo' ) );
		$s->on_finish( static function () use ( $logo ): void {
			$logo[1] ? update_option( 'site_logo', $logo[1] ) : delete_option( 'site_logo' );
			$logo[0] ? set_theme_mod( 'custom_logo', $logo[0] ) : remove_theme_mod( 'custom_logo' );
			SiteLogo::copy();
		} );
		update_option( 'site_logo', $image );
		$check( false !== has_action( 'shutdown', array( SiteLogo::class, 'copy' ) ), 'F saving the logo asks for a new copy' );
		$check( SiteLogo::copy() && is_file( dirname( $place ) . '/.htaccess' ) && 1 === count( glob( $place . '*' ) ) && array_key_exists( pathinfo( glob( $place . '*' )[0], PATHINFO_EXTENSION ), ErrorPage::LOGO_KINDS ), 'F the copy is of the store\'s logo, alone in a closed folder' );
		global $wpdb;
		$wpdb->update( $wpdb->options, array( 'option_value' => '999999999' ), array( 'option_name' => 'site_logo' ) );
		$check( ! SiteLogo::copy() && array() === glob( $place . '*' ), 'F a logo that is gone takes its copy away' );
		$wpdb->update( $wpdb->options, array( 'option_value' => (string) $image ), array( 'option_name' => 'site_logo' ) );
		wp_cache_delete( 'alloptions', 'options' );

		return $ok;
	}
);
