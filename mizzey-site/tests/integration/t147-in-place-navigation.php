<?php
/**
 * t147, spec 071 slice 1 (FR-001 to FR-006, FR-009, FR-010, FR-012): links between store pages change the page in
 * place, the header stays, and everything that must load in full still does.
 *
 * The runtime is prepared here and the browser part is mizzey-site/tests/browser/in-place-navigation.cjs:
 *
 * - a category with one simple product in stock, the stock source stand-in on.
 *
 * The browser follows home, the category, the product, Back and Forward, in Chromium and in WebKit, at 390 wide with
 * touch. It checks that no page loads in full, that the header is the same element throughout, that the title and the
 * address change, where the focus lands, that the new title is announced, that the scroll comes back on Back, that
 * reduced motion plays no transition, that the language switch and a refused request load in full, that a
 * missing product shows the drawn 404 in place, that of two quick taps the last one wins, that the menus and the tab bar
 * mark the page shown as the server draws it (FR-015), that slow requests show loading feedback after 300 ms (FR-014), and that a direct request returns the complete page. Everything made here
 * is prefixed "nav-" and removed; the option it sets is restored.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\FixtureStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_storefront.php';

/**
 * Run the browser script on a plan, in one engine.
 *
 * @return array<string,mixed>
 */
function t147_browser( array $plan ): array {
	$file = wp_tempnam( 't147-plan' );
	file_put_contents( $file, wp_json_encode( $plan ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$out  = array();
	$code = 0;
	exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/in-place-navigation.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	wp_delete_file( $file );
	$json = json_decode( (string) end( $out ), true );
	return is_array( $json ) ? $json : array( 'error' => implode( "\n", array_slice( $out, -20 ) ) );
}

run(
	new Scenario( 't147-in-place-navigation', 'FR-001 to FR-006, FR-009, FR-010, FR-012 to FR-016 (spec 071): store pages change in place, the header stays, and the full-load list still loads in full' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'nav-' . strtolower( wp_generate_password( 5, false, false ) );
		do_action( 'wpml_switch_language', 'en' );

		$fixture_was = get_option( FixtureStockSource::OPTION );
		$s->on_finish(
			static function () use ( $fixture_was ): void {
				false === $fixture_was ? delete_option( FixtureStockSource::OPTION ) : update_option( FixtureStockSource::OPTION, $fixture_was );
			}
		);
		update_option( FixtureStockSource::OPTION, 'yes' );

		$cat = wp_insert_term( "{$tag} Kitchen", 'product_cat' );
		$s->on_finish( static function () use ( $cat ): void { wp_delete_term( (int) $cat['term_id'], 'product_cat' ); } );
		$product = $s->simple_product( "{$tag} Kettle", '450', null );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 20 );
		$product->set_category_ids( array( (int) $cat['term_id'] ) );
		$product->save();
		// A speculative render cannot consume an action queued for the next displayed page.
		\MizzeySite\Marketing\Events::wishlist( $product->get_id() );
		$prefetch_was = $_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] ?? null;
		try {
			$_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] = 'prefetch';
			$check( array() === \MizzeySite\Marketing\Events::drain(), 'FR-011 a prefetch leaves queued wishlist events untouched' );
		} finally {
			if ( null === $prefetch_was ) { unset( $_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] ); } else { $_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] = $prefetch_was; }
		}
		$queued = \MizzeySite\Marketing\Events::drain();
		$wishlist_events = array_values( array_filter( $queued, static fn ( array $event ): bool => 'add_to_wishlist' === ( $event['event'] ?? '' ) ) );
		$check( 1 === count( $wishlist_events ) && array() === \MizzeySite\Marketing\Events::drain(), 'FR-011 the following displayed render receives the wishlist action exactly once' );
		// A customer whose sign-in cookie the browser is given, as a sign-in would set it (Back after a sign-in).
		$member = wp_insert_user( array( 'user_login' => "{$tag}-m", 'user_email' => "{$tag}-m@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$check( ! is_wp_error( $member ), 'a customer to sign in is made' );
		if ( is_wp_error( $member ) ) {
			return false;
		}
		$s->track_user( (int) $member );
		wp_set_current_user( 0 );

		// FR-011 (review of slice 2): the theme's wiring of the wishlist, for a guest and signed in. The wishlist (the
		// account's and the storefront page) is never asked for ahead, and a change to it empties the memory cache.
		$wish_page = get_page_by_path( 'wishlist' );
		$wish_path = $wish_page ? (string) wp_parse_url( (string) get_permalink( (int) apply_filters( 'wpml_object_id', $wish_page->ID, 'page', true ) ), PHP_URL_PATH ) : '';
		// Scenarios run with --skip-themes, so the theme's navigation part is loaded here (as t161 loads its parts).
		if ( ! function_exists( '\InPlaceNavigation\config' ) ) {
			require_once dirname( __DIR__, 3 ) . '/mizzey-theme/inc/navigation.php';
		}
		foreach ( array( 'a guest' => 0, 'signed in' => (int) $member ) as $who => $user ) {
			wp_set_current_user( $user );
			$config  = \InPlaceNavigation\config();
			$exclude = (array) ( $config['prefetch']['exclude'] ?? array() );
			$except  = (array) ( $config['fullLoad']['except'] ?? array() );
			$check( in_array( 'mizzey-wishlist-changed', (array) ( $config['cache']['clear'] ?? array() ), true ), "{$who}: a wishlist change empties the memory cache" );
			$check( array() !== $except && array() === array_diff( $except, $exclude ), "{$who}: prefetch.exclude holds the account's Wishlist (fullLoad.except)" );
			$check( '' === $wish_path || in_array( $wish_path, $exclude, true ), "{$who}: and the storefront Wishlist page, {$wish_path}" );
			if ( $user ) {
				// The Overview holds the name, the last order and the default address: it is never asked for ahead either.
				$overview = (string) wp_parse_url( (string) wc_get_page_permalink( 'myaccount' ), PHP_URL_PATH );
				$check( in_array( $overview, $exclude, true ), "FR-025 {$who}: prefetch.exclude holds the account's own address, {$overview}" );
			}
		}
		wp_set_current_user( 0 );

		// FR-025: a section asked for in place is kept by no cache, and is refused to another site's page.
		$until = time() + HOUR_IN_SECONDS;
		$token = \WP_Session_Tokens::get_instance( (int) $member )->create( $until );
		$mine  = array( new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( (int) $member, $until, 'logged_in', $token ) ) ) );
		$ask   = static fn ( array $headers ) => wp_remote_get( wc_get_account_endpoint_url( 'edit-account' ), array( 'cookies' => $mine, 'timeout' => 120, 'sslverify' => false, 'redirection' => 0, 'headers' => $headers + array( 'X-In-Place-Navigation' => 'navigate' ) ) );
		$own   = $ask( array( 'Sec-Fetch-Site' => 'same-origin' ) );
		storefront_refuse_shell( wc_get_account_endpoint_url( 'edit-account' ), (int) wp_remote_retrieve_response_code( $own ), (string) wp_remote_retrieve_body( $own ) );
		$check( 200 === (int) wp_remote_retrieve_response_code( $own ) && str_contains( (string) wp_remote_retrieve_body( $own ), 'data-mizzey-profile' ), 'FR-025 the Profile section answers its own customer in place' );
		$check( 1 === substr_count( (string) wp_remote_retrieve_body( $own ), '<main' ), 'and the page has one main landmark' );
		$check( str_contains( implode( ',', (array) wp_remote_retrieve_header( $own, 'cache-control' ) ), 'no-store' ), 'FR-025 and is kept by no cache (no-store)' );
		$other = $ask( array( 'Sec-Fetch-Site' => 'cross-site' ) );
		$check( 403 === (int) wp_remote_retrieve_response_code( $other ) && ! str_contains( (string) wp_remote_retrieve_body( $other ), 'data-mizzey-profile' ), 'FR-025 and is refused to a page of another site' );

		// The owner's findings of 7 December 2026: Offers, Brands and a collection in the header's menu, each marked on its
		// own page. The header's menu (HeaderMenu::SLUG) is given these links for the run and restored after it.
		$brand = wp_insert_term( "{$tag} Acme", 'product_brand' );
		$s->on_finish( static function () use ( $brand ): void { wp_delete_term( (int) $brand['term_id'], 'product_brand' ); } );
		$collection = wp_insert_term( "{$tag} Picks", \MizzeySite\Catalogue\Collections::TAXONOMY );
		$s->on_finish( static function () use ( $collection ): void { wp_delete_term( (int) $collection['term_id'], \MizzeySite\Catalogue\Collections::TAXONOMY ); } );
		wp_set_object_terms( $product->get_id(), array( (int) $brand['term_id'] ), 'product_brand' );
		wp_set_object_terms( $product->get_id(), array( (int) $collection['term_id'] ), \MizzeySite\Catalogue\Collections::TAXONOMY );
		$offers = add_query_arg( 'on_sale', '1', (string) get_permalink( wc_get_page_id( 'shop' ) ) );
		$brands = \MizzeySite\Storefront\BrandsIndex::url();
		$picks  = (string) get_term_link( (int) $collection['term_id'], \MizzeySite\Catalogue\Collections::TAXONOMY );
		$links  = '';
		foreach ( array(
			array( 'label' => "{$tag} Offers", 'url' => $offers, 'kind' => 'custom', 'className' => 'is-style-offer' ),
			array( 'label' => "{$tag} Kitchen", 'url' => (string) get_term_link( (int) $cat['term_id'], 'product_cat' ), 'kind' => 'taxonomy', 'type' => 'product_cat', 'id' => (int) $cat['term_id'] ),
			array( 'label' => "{$tag} Brands", 'url' => $brands, 'kind' => 'custom' ),
			array( 'label' => "{$tag} Picks", 'url' => $picks, 'kind' => 'taxonomy', 'type' => \MizzeySite\Catalogue\Collections::TAXONOMY, 'id' => (int) $collection['term_id'] ),
		) as $link ) {
			$links .= '<!-- wp:navigation-link ' . wp_json_encode( $link, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' /-->';
		}
		$named = get_posts( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'name' => \MizzeySite\Storefront\HeaderMenu::SLUG, 'numberposts' => 1, 'suppress_filters' => true ) );
		if ( isset( $named[0] ) ) {
			$menu_was = $named[0]->post_content;
			$menu_id  = (int) $named[0]->ID;
			wp_update_post( array( 'ID' => $menu_id, 'post_content' => $links ) );
			$s->on_finish( static function () use ( $menu_id, $menu_was ): void { wp_update_post( array( 'ID' => $menu_id, 'post_content' => $menu_was ) ); } );
		} else {
			$menu_id = (int) wp_insert_post( array( 'post_type' => 'wp_navigation', 'post_status' => 'publish', 'post_title' => "{$tag} header", 'post_name' => \MizzeySite\Storefront\HeaderMenu::SLUG, 'post_content' => $links ) );
			$s->on_finish( static function () use ( $menu_id ): void { wp_delete_post( $menu_id, true ); } );
		}

		// Item 1, on a full page load: the menu link of the page shown carries aria-current, one link at most per menu.
		$current = static function ( string $url ): array {
			$answer = wp_remote_get( $url, array( 'timeout' => 60 ) );
			$html   = (string) wp_remote_retrieve_body( $answer );
			storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $answer ), $html );
			$row  = preg_match( '#<ul class="mizzey-header__links">(.*?)</ul>#s', $html, $m ) ? $m[1] : '';
			preg_match_all( '#<a [^>]*class="mizzey-header__link[^"]*"[^>]*>.*?</a>#s', $row, $all );
			$marked = array();
			foreach ( $all[0] as $a ) {
				if ( preg_match( '#aria-current="(\w+)"#', $a, $c ) ) {
					$marked[] = wp_strip_all_tags( $a ) . '=' . $c[1];
				}
			}
			$drawer = preg_match( '#<a [^>]*class="mizzey-menu__offer"[^>]*aria-current="(\w+)"#', $html, $d ) || preg_match( '#<a [^>]*aria-current="(\w+)"[^>]*class="mizzey-menu__offer"#', $html, $d ) ? $d[1] : '';
			return array( 'row' => $marked, 'drawer' => $drawer );
		};
		$cases = array(
			array( $offers, "{$tag} Offers=page", 'page', 'the Offers link on the shop with on_sale' ),
			array( add_query_arg( 'orderby', 'price', $offers ), "{$tag} Offers=true", 'true', 'the Offers link on the offers sorted (another parameter)' ),
			array( $brands, "{$tag} Brands=page", '', 'the Brands link on the brands index' ),
			array( (string) get_term_link( (int) $brand['term_id'], 'product_brand' ), "{$tag} Brands=true", '', 'the Brands link on a brand page' ),
			array( $picks, "{$tag} Picks=page", '', 'the collection link on its collection page' ),
		);
		foreach ( $cases as list( $url, $want, $drawer, $what ) ) {
			$got = $current( $url );
			$check( array( $want ) === $got['row'] && $drawer === $got['drawer'], "item 1 full load: {$what} is the one marked (" . wp_json_encode( $got, JSON_UNESCAPED_UNICODE ) . ", {$url})" );
		}

		$plan = array(
			'tag'      => $tag,
			'offers'   => $offers,
			'brand'    => (string) get_term_link( (int) $brand['term_id'], 'product_brand' ),
			'account'  => (string) wc_get_page_permalink( 'myaccount' ),
			'home'     => home_url( '/' ),
			'category' => (string) get_term_link( (int) $cat['term_id'], 'product_cat' ),
			'product'  => (string) get_permalink( $product->get_id() ),
			// A product address that has no product: the theme draws its 404 page (FR-016).
			'missing'  => (string) preg_replace( '#[^/]+/?$#', "{$tag}-no-such-product/", (string) get_permalink( $product->get_id() ) ),
			'signIn'   => array(
				'name'  => LOGGED_IN_COOKIE,
				'value' => wp_generate_auth_cookie( (int) $member, time() + HOUR_IN_SECONDS, 'logged_in' ),
			),
			'readme'   => dirname( __DIR__, 3 ) . '/mizzey-theme/assets/js/navigation/README.md',
		);

		// FR-003: a direct request, as a new tab or a reload makes, returns the complete page.
		foreach ( array( 'home', 'category', 'product' ) as $which ) {
			$answer = wp_remote_get( $plan[ $which ], array( 'timeout' => 60 ) );
			$page   = (string) wp_remote_retrieve_body( $answer );
			if ( 'category' === $which ) {
				$description = sprintf( 'Shop %1$s at %2$s.', "{$tag} Kitchen", get_bloginfo( 'name' ) );
				$check( str_contains( $page, '<meta name="description" content="' . esc_attr( $description ) . '"' ), 'SC-006 the term fallback uses the term and store names without a misleading product count' );
			}
			storefront_refuse_shell( $plan[ $which ], (int) wp_remote_retrieve_response_code( $answer ), $page );
			$check(
				200 === (int) wp_remote_retrieve_response_code( $answer ) && str_contains( $page, 'mizzey-header' ) && str_contains( $page, '<main' ) && str_contains( $page, 'wp--skip-link--target' ) && str_contains( $page, '</html>' ),
				"FR-003 a direct request for the {$which} returns the complete page: header, main region with the skip link target ({$plan[ $which ]}, " . strlen( $page ) . ' bytes)'
			);
			if ( 'home' === $which ) {
				$check( str_contains( $page, 'assets/js/navigation/router.js' ) && str_contains( $page, 'wp-script-module-data-in-place-navigation' ), 'FR-001 FR-013 the page carries the in-place navigation router and its one configuration' );
			}
		}

		foreach ( array( 'chromium', 'webkit' ) as $engine ) {
			$result = t147_browser( $plan + array( 'engine' => $engine ) );
			if ( ! empty( $result['skipped'] ) ) {
				$s->note( "      {$engine}: not run, " . $result['skipped'] );
				$check( false, "{$engine}: the required browser is installed" );
				continue;
			}
			$check( empty( $result['error'] ), "{$engine}: the browser ran" . ( empty( $result['error'] ) ? '' : ': ' . substr( (string) $result['error'], 0, 1500 ) ) );
			foreach ( (array) ( $result['checks'] ?? array() ) as $row ) {
				$check( true === $row['ok'], "{$engine}: " . (string) $row['what'] );
			}
			$check( count( (array) ( $result['checks'] ?? array() ) ) >= 76, "{$engine}: the browser made every check (" . count( (array) ( $result['checks'] ?? array() ) ) . ')' );
		}

		return $ok;
	}
);
