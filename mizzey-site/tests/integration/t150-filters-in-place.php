<?php
/**
 * t150, spec 071 slice 3, FR-007 / AC-6, PLP-06 to PLP-09: listing actions in place.
 * Creates twenty products across four flavours, in both languages. Three selected flavours find fifteen products,
 * so losing a tap changes both the URL and results. The browser exercises Chromium and WebKit, desktop and touch.
 * Fixtures and the stock stand-in setting are restored by Scenario. Run only on the disposable local runtime.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/** @return array<string,mixed> */
function t150_browser( array $plan ): array {
	$file = wp_tempnam( 't150-plan' );
	try {
		file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out = array();
		$code = 0;
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/filters-in-place.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		$json = json_decode( (string) end( $out ), true );
		return 0 === $code && is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
	} finally {
		wp_delete_file( $file );
	}
}

/**
 * The options one filter group offers on a full server render: value => [checked, count]. Null when the page fails.
 *
 * @return array<string,array{0:bool,1:int}>|null
 */
function t150_options( string $url, string $param ): ?array {
	$response = wp_remote_get( $url, array( 'timeout' => 90, 'redirection' => 0 ) );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		return null;
	}
	$body = (string) wp_remote_retrieve_body( $response );
	storefront_refuse_shell( $url, 200, $body );
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="UTF-8">' . $body );
	libxml_clear_errors();
	$options = array();
	foreach ( ( new \DOMXPath( $doc ) )->query( '//*[contains(@class,"mizzey-filters__panel")]//input[@name="' . $param . '[]"]' ) as $input ) {
		$count = ( new \DOMXPath( $doc ) )->query( 'following-sibling::span[@class="mizzey-check__count"]', $input );
		$options[ (string) $input->getAttribute( 'value' ) ] = array( $input->hasAttribute( 'checked' ), $count->length > 0 ? (int) $count->item( 0 )->textContent : -1 );
	}
	ksort( $options );
	return $options;
}

run(
	new Scenario( 't150-filters-in-place', 'Spec 071 FR-007 / AC-6: rapid choices, latest response, history, focus, lifecycle and fallback' ),
	function ( Scenario $s ): bool {
		global $sitepress;
		$ok = true;
		$check = static function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'f150-' . strtolower( wp_generate_password( 5, false, false ) );
		$fixture_was = get_option( FixtureStockSource::OPTION );
		$s->on_finish( static function () use ( $fixture_was ): void {
			false === $fixture_was ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $fixture_was );
		} );
		update_option( FixtureStockSource::OPTION, 'yes' );
		do_action( 'wpml_switch_language', 'en' );
		$terms = array();
		$s->on_finish( static function () use ( &$terms ): void {
			foreach ( array_reverse( $terms ) as $term ) { wp_delete_term( $term[0], $term[1] ); }
		} );
		$pair = static function ( string $taxonomy, string $name ) use ( &$terms ): array {
			$ids = array();
			$trid = null;
			foreach ( array( 'en', 'ar' ) as $lang ) {
				do_action( 'wpml_switch_language', $lang );
				$term = wp_insert_term( $name . ( 'ar' === $lang ? ' ????' : '' ), $taxonomy, array( 'slug' => sanitize_title( $name ) . '-' . $lang ) );
				if ( is_wp_error( $term ) ) { throw new \RuntimeException( $term->get_error_message() ); }
				$id = (int) $term['term_id'];
				$ids[ $lang ] = $id;
				$terms[] = array( $id, $taxonomy );
				$tt = (int) get_term( $id, $taxonomy )->term_taxonomy_id;
				if ( 'en' === $lang ) {
					$trid = apply_filters( 'wpml_element_trid', null, $tt, 'tax_' . $taxonomy );
				} else {
					do_action( 'wpml_set_element_language_details', array( 'element_id' => $tt, 'element_type' => 'tax_' . $taxonomy, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
				}
			}
			do_action( 'wpml_switch_language', 'en' );
			return $ids;
		};
		$slug = 'f150' . substr( $tag, 5 );
		$attribute_id = wc_create_attribute( array( 'name' => "{$tag} Flavour", 'slug' => $slug, 'type' => 'select', 'has_archives' => false ) );
		if ( is_wp_error( $attribute_id ) ) { throw new \RuntimeException( $attribute_id->get_error_message() ); }
		$s->on_finish( static fn () => wc_delete_attribute( (int) $attribute_id ) );
		$taxonomy = wc_attribute_taxonomy_name( $slug );
		register_taxonomy( $taxonomy, array( 'product' ), array( 'hierarchical' => false, 'query_var' => true, 'rewrite' => false ) );
		$sitepress->set_setting( 'taxonomies_sync_option', array_merge( (array) $sitepress->get_setting( 'taxonomies_sync_option', array() ), array( $taxonomy => 1 ) ), false );
		$category = $pair( 'product_cat', "{$tag} Kitchen" );
		$flavours = array();
		for ( $i = 0; $i < 4; ++$i ) { $flavours[] = $pair( $taxonomy, "{$tag} Flavour {$i}" ); }
		$products = array( 'en' => array(), 'ar' => array() );
		for ( $i = 0; $i < 20; ++$i ) {
			$p = $s->simple_product( "{$tag} Product {$i}", (string) ( 100 + $i * 10 ), null );
			$p->set_category_ids( array( $category['en'] ) );
			$p->set_stock_status( 'instock' );
			$a = new \WC_Product_Attribute();
			$a->set_id( (int) $attribute_id );
			$a->set_name( $taxonomy );
			$a->set_options( array( $flavours[ $i % 4 ]['en'] ) );
			$a->set_visible( true );
			$p->set_attributes( array( $a ) );
			$p->save();
			$sitepress->make_duplicate( $p->get_id(), 'ar' );
			$ar_id = (int) apply_filters( 'wpml_object_id', $p->get_id(), 'product', false, 'ar' );
			$s->track_post( $ar_id );
			do_action( 'wpml_switch_language', 'ar' );
			$q = wc_get_product( $ar_id );
			if ( ! $q ) { throw new \RuntimeException( 'Arabic product fixture missing' ); }
			$q->set_category_ids( array( $category['ar'] ) );
			$b = clone $a;
			$b->set_options( array( $flavours[ $i % 4 ]['ar'] ) );
			$q->set_attributes( array( $b ) );
			$q->save();
			wp_set_object_terms( $ar_id, array( $flavours[ $i % 4 ]['ar'] ), $taxonomy );
			$products['en'][ $p->get_id() ] = $i % 4;
			$products['ar'][ $ar_id ] = $i % 4;
			do_action( 'wpml_switch_language', 'en' );
		}
		wc_delete_product_transients();
		foreach ( array( 'product_cat', $taxonomy ) as $tx ) {
			wc_change_term_counts( get_terms( array( 'taxonomy' => $tx, 'hide_empty' => false, 'fields' => 'ids' ) ), $tx );
		}
		wp_cache_flush();
		foreach ( array( 'en', 'ar' ) as $lang ) {
			do_action( 'wpml_switch_language', $lang );
			$url = (string) get_term_link( $category[ $lang ], 'product_cat' );
			$values = array_map( static fn ( array $pair ): string => (string) get_term( $pair[ $lang ], $taxonomy )->slug, $flavours );
			foreach ( array( array( 'Sec-Fetch-Site' => 'cross-site' ), array( 'Origin' => 'https://example.invalid' ) ) as $foreign ) {
				foreach ( array( $url, add_query_arg( 'mizzey_count', '1', $url ) ) as $endpoint ) {
					$response = wp_remote_get( $endpoint, array( 'timeout' => 60, 'headers' => $foreign + array( 'X-In-Place-Navigation' => 'navigate', 'Accept' => 'text/html' ) ) ); // storefront-guard: exempt, this deliberately refused request must carry no page or count content.
					$check( ! is_wp_error( $response ) && 403 === (int) wp_remote_retrieve_response_code( $response ) && '' === trim( (string) wp_remote_retrieve_body( $response ) ) && '' === (string) wp_remote_retrieve_header( $response, 'access-control-allow-origin' ), "{$lang}: " . key( $foreign ) . " alone refuses an in-place endpoint without content ({$endpoint})" );
				}
			}
			// With one, two and three flavours chosen, the server still offers all four, the chosen ones ticked, each
			// counting its own five products (no other filter is chosen), as WooCommerce's filter blocks count.
			$want = $values;
			sort( $want );
			for ( $k = 1; $k <= 3; ++$k ) {
				$picked = array_slice( $values, 0, $k );
				$args = array( 'filter_' . $slug => implode( ',', $picked ) ) + ( $k > 1 ? array( 'query_type_' . $slug => 'or' ) : array() );
				$offered = t150_options( add_query_arg( $args, $url ), 'filter_' . $slug );
				$seen = array();
				foreach ( (array) $offered as $value => $row ) { $seen[] = $value . ':' . ( $row[0] ? 1 : 0 ) . ':' . $row[1]; }
				$right = null !== $offered && array_keys( $offered ) === $want;
				foreach ( (array) $offered as $value => $row ) {
					$right = $right && in_array( (string) $value, $picked, true ) === $row[0] && 5 === $row[1];
				}
				$check( $right, "{$lang}: with {$k} flavour(s) chosen the full render still offers all four, chosen ticked, five each (" . implode( ' ', $seen ) . ')' );
			}
			foreach ( array( 'chromium', 'webkit' ) as $engine ) {
				$result = t150_browser( array( 'url' => $url, 'param' => 'filter_' . $slug, 'values' => $values, 'products' => $products[ $lang ], 'engine' => $engine ) );
				if ( ! empty( $result['skipped'] ) ) {
					$s->note( "      {$lang} {$engine}: not run: " . $result['skipped'] );
					$check( false, "{$lang} {$engine}: required browser is installed" );
					continue;
				}
				$check( empty( $result['error'] ), "{$lang} {$engine}: browser finished: " . (string) ( $result['error'] ?? '' ) );
				foreach ( (array) ( $result['checks'] ?? array() ) as $row ) { $check( true === $row['ok'], "{$lang} {$engine}: " . $row['what'] ); }
				$check( count( (array) ( $result['checks'] ?? array() ) ) >= 30, "{$lang} {$engine}: every browser check ran" );
			}
		}
		do_action( 'wpml_switch_language', 'en' );
		return $ok;
	}
);
