<?php
/**
 * t131: editing one language never overwrites the other, on pages built from the library's sections (specs/066, G11,
 * SSC-12, US-22-09).
 *
 * Both ways staff can reach a page: WordPress's editor, and WPML's translation editor (its pencil, its dashboard, and a
 * job that was already open). Pages of ordinary blocks keep WPML's own behaviour.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Blocks\SectionLibrary;
use MizzeySite\I18n\SectionPages;

require_once __DIR__ . '/_bootstrap.php';

/** A page of every section, its words in one language. */
function t131_content( string $word ): string {
	$sections = array(
		'mizzey/hero'                 => array( 'label' => "{$word} label", 'slides' => array( array( 'imageId' => 0, 'imageAlt' => "{$word} alt", 'tone' => 'dark', 'title' => "{$word} title<br>two", 'line' => "{$word} line", 'ctaLabel' => "{$word} cta", 'ctaUrl' => '#' . $word . 'hero' ) ) ),
		'mizzey/trust-signals'        => array( 'label' => "{$word} trust", 'items' => array( array( 'icon' => 'van', 'title' => "{$word} van", 'line' => "{$word} free", 'url' => '#' . $word . 'trust' ) ) ),
		'mizzey/category-shortcuts'   => array( 'heading' => "{$word} categories", 'allLabel' => "{$word} all", 'allUrl' => '#' . $word . 'cats' ),
		'mizzey/products'             => array( 'heading' => "{$word} products", 'source' => 'badge', 'badge' => 'new', 'link' => '#' . $word . 'products' ),
		'mizzey/featured-collections' => array( 'heading' => "{$word} collections" ),
		'mizzey/deals'                => array( 'heading' => "{$word} deals", 'line' => "{$word} deals line", 'link' => '#' . $word . 'deals' ),
		'mizzey/offer-banner'         => array( 'imageAlt' => "{$word} offer alt", 'tag' => "{$word} tag", 'heading' => "{$word} offer", 'text' => "{$word} offer text", 'ctaLabel' => "{$word} offer cta", 'ctaUrl' => '#' . $word . 'offer' ),
		'mizzey/brand-highlights'     => array( 'heading' => "{$word} brands", 'allLabel' => "{$word} all brands", 'allUrl' => '#' . $word . 'brands', 'show' => 'logos' ),
		'mizzey/signup'               => array( 'heading' => "{$word} signup", 'text' => "{$word} signup text", 'ctaLabel' => "{$word} signup cta" ),
	);
	return implode( "\n\n", array_map( static fn ( string $name, array $attrs ): string => get_comment_delimited_block_content( $name, $attrs, '' ), array_keys( $sections ), $sections ) );
}

/** The translation job's fields, as WPML's translation editor opens them. */
function t131_fields( int $job_id ): array {
	$tm  = new \TranslationManagement();
	$job = wpml_tm_load_job_factory()->get_translation_job( $job_id, true );
	$out = array();
	foreach ( $job->elements as $e ) {
		if ( $e->field_translate ) {
			$source = (string) $tm->decode_field_data( $e->field_data, $e->field_format );
			$has    = (string) $tm->decode_field_data( $e->field_data_translated, $e->field_format );
			$out[]  = array( 'type' => $e->field_type, 'source' => $source, 'save' => array( 'data' => '' !== $has ? $has : $source, 'tid' => $e->tid, 'format' => $e->field_format, 'finished' => 1 ) );
		}
	}
	return $out;
}

/** Save the page through WPML's translation editor, its fields left as it opened them ($edit changes one). */
function t131_wpml_save( int $page, ?array &$fields = null, string $edit = '' ): void {
	global $wpml_translation_job_factory;
	$job    = (int) $wpml_translation_job_factory->create_local_post_job( $page, 'ar' );
	$fields = t131_fields( $job );
	$save   = array();
	foreach ( $fields as $f ) {
		$save[ $f['type'] ] = $f['save'];
		if ( '' !== $edit && 'title' !== $f['type'] ) {
			$save[ $f['type'] ]['data'] .= $edit;
		}
	}
	wpml_tm_save_data( array( 'job_id' => $job, 'fields' => $save, 'complete' => 1 ), false );
	$translated = (int) apply_filters( 'wpml_object_id', $page, 'page', false, 'ar' );
	if ( '' === $edit ) {
		// What WPML fires for a job that carried no words of the blocks: it copies the other language's page.
		do_action( 'wpml_pb_finished_adding_string_translations', $translated, $page, array() );
	}
}

/** Save a page as the block editor does. */
function t131_editor_save( int $page, string $content ): int {
	$request = new \WP_REST_Request( 'PUT', '/wp/v2/pages/' . $page );
	$request->set_body_params( array( 'content' => $content ) );
	return rest_do_request( $request )->get_status();
}

run(
	new Scenario( 't131-language-editing', 'G11, SSC-12, US-22-09: editing one language of a page of sections never overwrites the other, by either editor' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag   = 'T131' . wp_rand( 1000, 9999 );
		$pages = array();
		$s->on_finish(
			static function () use ( &$pages ): void {
				do_action( 'wpml_switch_language', 'en' );
				foreach ( array_filter( $pages ) as $p ) {
					wp_delete_post( $p, true );
				}
				wp_set_current_user( 0 );
			}
		);
		// No address of WPML's services is called by this run.
		add_filter( 'pre_http_request', static fn () => new \WP_Error( 'offline', 'offline' ), 1 );
		// An administrator of this run's own: page saves by REST need the rights, whatever the runtime's accounts are.
		$admin = (int) wp_insert_user( array( 'user_login' => strtolower( "{$tag}-admin" ), 'user_email' => strtolower( "{$tag}@example.com" ), 'user_pass' => wp_generate_password( 24 ), 'role' => 'administrator' ) );
		$s->track_user( $admin );
		wp_set_current_user( $admin );
		$page = static function ( string $name, string $content, string $lang = 'en' ) use ( &$pages, $tag ): int {
			do_action( 'wpml_switch_language', $lang );
			$id      = (int) wp_insert_post( wp_slash( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => "{$tag} {$name}", 'post_content' => $content ) ) );
			$pages[] = $id;
			// After a REST save WPML no longer records a page inserted in the same process: named here.
			if ( ! apply_filters( 'wpml_element_trid', null, $id, 'post_page' ) ) {
				do_action( 'wpml_set_element_language_details', array( 'element_id' => $id, 'element_type' => 'post_page', 'trid' => false, 'language_code' => $lang, 'source_language_code' => null ) );
			}
			do_action( 'wpml_switch_language', 'en' );
			return $id;
		};
		$pair = static function ( string $en, string $ar ) use ( $page, $sitepress ): array {
			$a = $page( 'en', $en );
			$b = $page( 'ar', $ar, 'ar' );
			$sitepress->set_element_language_details( $b, 'post_page', $sitepress->get_element_trid( $a, 'post_page' ), 'ar', 'en' );
			return array( $a, $b );
		};
		$body = static function ( int $id ): string {
			clean_post_cache( $id );
			return (string) get_post_field( 'post_content', $id, 'raw' );
		};
		// The store is set to WPML's translation editor, as WPML's wizard leaves it.
		add_filter( 'wpml_use_tm_editor', '__return_true', 99 );

		[ $en, $ar ] = $pair( t131_content( 'English' ), t131_content( 'عربي' ) );
		$en_words    = $body( $en );
		$ar_words    = $body( $ar );

		// ---- The translation editor, by a job opened before or by another way ------------------------------------------
		t131_wpml_save( $en, $fields );
		$check( $ar_words === $body( $ar ), 'saving the page through WPML\'s translation editor leaves every Arabic word as it was (' . ( $ar_words === $body( $ar ) ? 'unchanged' : 'now: ' . mb_substr( $body( $ar ), 0, 160 ) ) . ')' );
		$check( $en_words === $body( $en ), 'and the English page' );

		// ---- WordPress's editor, each way -------------------------------------------------------------------------------
		$check( 200 === t131_editor_save( $en, t131_content( 'Changed' ) ) && t131_content( 'Changed' ) === $body( $en ) && $ar_words === $body( $ar ), 'an English edit leaves the Arabic page unchanged' );
		do_action( 'wpml_switch_language', 'ar' );
		$check( 200 === t131_editor_save( $ar, t131_content( 'جديد' ) ) && t131_content( 'جديد' ) === $body( $ar ) && t131_content( 'Changed' ) === $body( $en ), 'an Arabic edit leaves the English page unchanged' );
		do_action( 'wpml_switch_language', 'en' );
		t131_wpml_save( $en );
		$check( t131_content( 'جديد' ) === $body( $ar ) && t131_content( 'Changed' ) === $body( $en ), 'the translation editor still changes neither, after both were edited' );
		t131_editor_save( $en, t131_content( 'Again' ) );
		$check( t131_content( 'جديد' ) === $body( $ar ), 'nor does an English edit after a translation job' );

		// ---- WPML's duplicate: edited in Arabic, it is its own page -----------------------------------------------------
		$source  = $page( 'dup', t131_content( 'English' ) );
		do_action( 'wpml_make_post_duplicates', $source );
		$copy = (int) apply_filters( 'wpml_object_id', $source, 'page', false, 'ar' );
		$check( $copy > 0 && (int) get_post_meta( $copy, '_icl_lang_duplicate_of', true ) === $source, 'the run has a copy WPML made' );
		$pages[] = $copy;
		do_action( 'wpml_switch_language', 'ar' );
		t131_editor_save( $copy, t131_content( 'عربي' ) );
		do_action( 'wpml_switch_language', 'en' );
		$check( '' === (string) get_post_meta( $copy, '_icl_lang_duplicate_of', true ), 'a copy WPML made is its own page once staff edit it in Arabic' );
		t131_editor_save( $source, t131_content( 'Changed' ) );
		$check( t131_content( 'عربي' ) === $body( $copy ), 'and the next English edit does not write over it' );

		// ---- The editor staff are given ---------------------------------------------------------------------------------
		$uses = static fn ( int $id ): bool => \WPML_TM_Post_Edit_TM_Editor_Mode::uses_native_editor( $id );
		$check( $uses( $en ) && $uses( $ar ), 'a page of sections opens in WordPress\'s editor in both languages, though the store uses WPML\'s' );
		$blocked = \WPML_TM_Post_Edit_TM_Editor_Mode::get_blocked_posts( array( $en ) );
		$check( '' !== (string) ( $blocked[ $en ] ?? '' ), 'and WPML\'s dashboard is told why (' . ( $blocked[ $en ] ?? '' ) . ')' );
		$para                 = static fn ( string $w ): string => "<!-- wp:paragraph -->\n<p>{$w} words</p>\n<!-- /wp:paragraph -->";
		[ $plain, $plain_ar ] = $pair( $para( 'English' ), $para( 'عربي' ) );
		$product              = $s->simple_product( "{$tag} pan", '10', null );
		$check( ! $uses( $plain ) && ! $uses( $product->get_id() ), 'an ordinary page and a product keep the editor the store chose' );
		t131_wpml_save( $plain, $fields, ' edited' );
		$check( str_contains( $body( $plain_ar ), 'edited' ), 'and WPML\'s translation editor still saves an ordinary page' );

		// ---- wpml-config.xml names every word, and nothing else ---------------------------------------------------------
		$only = $page( 'first', t131_content( 'English' ) );
		t131_wpml_save( $only, $fields, ' edited' );
		$made    = (int) apply_filters( 'wpml_object_id', $only, 'page', false, 'ar' );
		$pages[] = $made;
		$check( $made > 0 && $made !== $only && str_contains( $body( $made ), 'English deals edited' ), 'a first translation is still WPML\'s to make, with the translator\'s words' );
		$listed = array_column( $fields, 'source' );
		$words  = array();
		$walk   = static function ( $value ) use ( &$walk, &$words ): void {
			if ( is_array( $value ) ) {
				array_map( $walk, $value );
			} elseif ( is_string( $value ) && str_contains( $value, 'English' ) ) {
				$words[] = $value;
			}
		};
		foreach ( parse_blocks( t131_content( 'English' ) ) as $block ) {
			$walk( $block['attrs'] );
		}
		$missing = array_diff( $words, $listed );
		$extra   = array_intersect( $listed, array( 'dark', 'van', 'badge', 'new', 'logos' ) );
		$check( array() === $missing && array() === $extra && count( $words ) > 25, 'every word, link and alternative text of every section is declared translatable, and no setting is (' . count( $words ) . ' words; missing ' . wp_json_encode( array_values( $missing ) ) . ', extra ' . wp_json_encode( array_values( $extra ) ) . ')' );
		$declared = array();
		$config   = simplexml_load_file( dirname( __DIR__, 2 ) . '/wpml-config.xml' );
		foreach ( $config->{'gutenberg-blocks'}->{'gutenberg-block'} as $block ) {
			if ( '1' !== (string) $block['translate'] ) {
				continue;
			}
			foreach ( $block->xpath( './/key[not(key)]' ) as $key ) {
				$names = array_map( static fn ( $k ): string => (string) $k['name'], $key->xpath( 'ancestor-or-self::key' ) );

				$declared[ (string) $block['type'] ][] = implode( '.', $names );
			}
		}
		$same = true;
		foreach ( SectionLibrary::names() as $name ) {
			$a = $declared[ $name ] ?? array();
			$b = class_exists( SectionPages::class ) ? array_keys( SectionPages::words()[ $name ] ?? array() ) : array();
			sort( $a );
			sort( $b );
			$same = $same && $a === $b && array() !== $b;
		}
		$check( $same, 'wpml-config.xml and the languages check read the same list of words' );

		return $ok;
	}
);
