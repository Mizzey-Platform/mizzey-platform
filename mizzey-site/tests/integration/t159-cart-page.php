<?php
/**
 * t159, the cart page (specs/072-cart-screens, slices 1 and 2): the theme's own template on WooCommerce's cart, its lines
 * (picture, name, the options a variation leaves open, price and quantity), the summary with the 1 December delivery
 * wording, stock checked again on every view without a stock figure, the "Add to your order" rail, and the empty cart
 * with the staff's "Popular now" list in their order and only while in stock. In both languages. In-process; every
 * product it makes and every option it changes is put back when it finishes.
 *
 * Run through the suite runner, or: wp eval-file mizzey-site/tests/integration/t159-cart-page.php
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartChanges;
use MizzeySite\Cart\CartLimits;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Promotions\Combination;
use MizzeySite\Promotions\PromotionRules;
use MizzeySite\Promotions\PromotionSettings;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Wishlist\Wishlist;
use MizzeySite\Wishlist\WishlistRoutes;
use MizzeySite\Cart\PopularNow;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockSource;
use MizzeySite\Stock\StockSourceRefused;

use function MizzeySite\Theme\CartPage\page;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/** A stock source with plenty of everything: the checks under test are the page's, not the stock's (t59 owns those). */
final class T159Source implements StockSource {
	public function name(): string { return 't159'; }
	public function level( StockItem $item ): int { return 50; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int { throw new StockSourceRefused( 'read only' ); }
}

/** A source that answers and has none left: a known shortfall. */
final class T159Empty implements StockSource {
	public function name(): string { return 't159-empty'; }
	public function level( StockItem $item ): int { return 0; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int { throw new StockSourceRefused( 'read only' ); }
}

/** A source that has one left: two or more is over. */
final class T159One implements StockSource {
	public function name(): string { return 't159-one'; }
	public function level( StockItem $item ): int { return 1; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int { throw new StockSourceRefused( 'read only' ); }
}

/** A source with a level set by record (50 when not set). */
final class T159Levels implements StockSource {
	/** @var array<int,int> */
	public static array $levels = array();
	public function name(): string { return 't159-levels'; }
	public function level( StockItem $item ): int { return self::$levels[ $item->id ] ?? 50; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int { throw new StockSourceRefused( 'read only' ); }
}

/** The save's redirect, caught before its exit. */
final class T159Redirected extends \Exception {}

/** The cart filled again with these lines, its notices cleared and its totals worked out. */
function t159_cart( array $lines ): \WC_Cart {
	$cart = WC()->cart;
	$cart->empty_cart( false );
	foreach ( $lines as $line ) {
		$cart->add_to_cart( ...$line );
	}
	wc_clear_notices();
	$cart->calculate_totals();
	return $cart;
}

/** The page in a language, with the catalogue that language reads. */
function t159_in( string $locale, callable $fn ) {
	$switched = switch_to_locale( $locale );
	$language = static fn (): string => 'ar' === $locale ? 'ar' : 'en';
	add_filter( 'wpml_current_language', $language, 999 );
	unload_textdomain( 'mizzey-site', true );
	if ( 'ar' === $locale ) {
		load_textdomain( 'mizzey-site', dirname( __DIR__, 2 ) . '/languages/mizzey-site-ar.mo', 'ar' );
	}
	try {
		return $fn();
	} finally {
		remove_filter( 'wpml_current_language', $language, 999 );
		unload_textdomain( 'mizzey-site', true );
		if ( $switched ) {
			restore_previous_locale();
		}
	}
}

/** The visible words of some markup, spaces collapsed. */
function t159_text( string $html ): string {
	$text = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '/</', ' <', $html ) ), ENT_QUOTES, 'UTF-8' );
	// Without the marks that keep a name in its own direction: they are heard and seen by nobody.
	return trim( (string) preg_replace( array( '/[\x{2066}-\x{2069}]/u', '/\s+/u' ), array( '', ' ' ), $text ) );
}

/** The items the cart dropped, still to be said, as CartAttention keeps them: why => name. */
function t159_dropped( array $items ): void {
	$kept = array();
	foreach ( $items as $why => $name ) {
		$kept[ md5( $why . $name ) ] = array( 'why' => $why, 'record' => 0, 'name' => $name );
	}
	WC()->session->set( \MizzeySite\Cart\CartAttention::DROPPED, array() === $kept ? null : $kept );
}

run(
	new Scenario( 't159-cart-page', 'AC-1 AC-2 AC-5 AC-6 FR-001 FR-002 FR-003 FR-005 FR-008 FR-009 FR-012: the cart page' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		// The real-request parts below run only on a local test site: anywhere else this fails, it does not skip them.
		$check( is_local_test_site(), 'the real-request parts need a local test site' );
		sign_in_options(
			$s,
			array(
				FixtureStockSource::OPTION        => 'no',
				PopularNow::OPTION                => array(),
				'woocommerce_tax_display_cart'    => 'incl',
				'woocommerce_calc_taxes'          => 'no',
			)
		);
		$plenty = static fn () => new T159Source();
		add_filter( StockGateway::SOURCE_FILTER, $plenty );
		$customer = WC()->customer;
		$city     = $customer->get_shipping_city();
		$s->on_finish(
			static function () use ( $customer, $city, $plenty ) {
				remove_filter( StockGateway::SOURCE_FILTER, $plenty );
				$customer->set_shipping_city( $city );
				WC()->cart->empty_cart( false );
			}
		);
		$tag = 't159' . wp_rand( 1000, 9999 );

		// FR-001: the theme's own template on WooCommerce's cart page, made of the theme's cart block.
		$file = get_stylesheet_directory() . '/templates/page-cart.html';
		$check( is_readable( $file ) && str_contains( (string) file_get_contents( $file ), '<!-- wp:mizzey/cart /-->' ), 'FR-001 the theme has its own page-cart template holding the cart block' );
		$template = get_block_template( get_stylesheet() . '//page-cart' );
		$check( $template instanceof \WP_Block_Template && 'theme' === $template->source, 'FR-001 WordPress resolves the cart page to the theme\'s template, not WooCommerce\'s' );
		// The runner skips the theme; load the cart page's parts, as t146 does, and register its block as init would.
		foreach ( array( 'icons', 'components', 'cart-page' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'mizzey/cart' ) ) {
			\MizzeySite\Theme\CartPage\register();
		}
		$check( \WP_Block_Type_Registry::get_instance()->is_registered( 'mizzey/cart' ), 'FR-001 the cart block is registered' );
		$check( 'cart' === get_post_field( 'post_name', wc_get_page_id( 'cart' ) ), 'FR-001 WooCommerce\'s cart page is the page the template is named for' );

		// The fixtures: a simple product on sale, a variation with a generic option, a cross-sell, staff picks.
		$serum = $s->simple_product( "{$tag} Serum", '500', null );
		$serum->set_sale_price( '400' );
		$serum->set_manage_stock( true );
		$serum->set_stock_quantity( 7 );
		$serum->save();
		$attr = new \WC_Product_Attribute();
		$attr->set_name( 'Scent' );
		$attr->set_options( array( 'Cedar', 'Rain' ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$candle = new \WC_Product_Variable();
		$candle->set_name( "{$tag} Candle with a long name that wraps in full" );
		$candle->set_status( 'publish' );
		$candle->set_attributes( array( $attr ) );
		$candle->save();
		$s->track_post( $candle->get_id() );
		$rain = new \WC_Product_Variation();
		$rain->set_parent_id( $candle->get_id() );
		$rain->set_attributes( array( 'scent' => 'Rain' ) );
		$rain->set_regular_price( '875' );
		$rain->save();
		$s->track_post( $rain->get_id() );
		\WC_Product_Variable::sync( $candle->get_id() );
		$extra = $s->simple_product( "{$tag} Extra", '150', null );
		$serum->set_upsell_ids( array( $extra->get_id() ) );
		$serum->save();
		$pick_a = $s->simple_product( "{$tag} Pick A", '120', null );
		$pick_b = $s->simple_product( "{$tag} Pick B", '130', null );
		$gone   = $s->simple_product( "{$tag} Pick Gone", '140', null );
		$gone->set_stock_status( 'outofstock' );
		$gone->save();

		// A delivery rate in play, priced: the shop's own free delivery rule would otherwise make this cart free.
		$rate = static function ( float $cost ): callable {
			return static function ( $rates ) use ( $cost ) {
				return array( 't159' => new \WC_Shipping_Rate( 't159', 'Bosta', $cost, array(), 'flat_rate' ) );
			};
		};
		$sixty = $rate( 60.0 );

		// The store's zones decide whether delivery is free before an address is known (FR-005). The site's own zones
		// are switched off for this scenario and two of its own stand in: one that charges, one free over 1,000.
		$table  = $GLOBALS['wpdb']->prefix . 'woocommerce_shipping_zone_methods';
		$parked = array_map( 'intval', $GLOBALS['wpdb']->get_col( "SELECT instance_id FROM {$table} WHERE is_enabled = 1" ) );
		foreach ( $parked as $instance ) {
			$GLOBALS['wpdb']->update( $table, array( 'is_enabled' => 0 ), array( 'instance_id' => $instance ) );
		}
		$own_zone = static function ( string $name, string $method, array $options ): int {
			$z = new \WC_Shipping_Zone();
			$z->set_zone_name( $name );
			$z->save();
			$instance = $z->add_shipping_method( $method );
			$option   = 'woocommerce_' . $method . '_' . $instance . '_settings';
			update_option( $option, array_merge( (array) get_option( $option, array() ), $options ) );
			return (int) $z->get_id();
		};
		$paid_zone = $own_zone( "{$tag} paid", 'flat_rate', array( 'cost' => '60' ) );
		$free_zone = $own_zone( "{$tag} free", 'free_shipping', array( 'requires' => 'min_amount', 'min_amount' => '1000' ) );
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$s->on_finish( static function () use ( $table, $parked, &$paid_zone, $free_zone ): void {
			foreach ( array( $paid_zone, $free_zone ) as $id ) {
				$z = \WC_Shipping_Zones::get_zone( $id );
				if ( $z ) {
					$z->delete();
				}
			}
			foreach ( $parked as $instance ) {
				$GLOBALS['wpdb']->update( $table, array( 'is_enabled' => 1 ), array( 'instance_id' => $instance ) );
			}
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		} );

		// AC-1: each line's picture, name, options, price and quantity.
		$customer->set_shipping_city( '' );
		add_filter( 'woocommerce_package_rates', $sixty, 999 );
		WC()->session->set( 'shipping_for_package_0', null );
		$cart = t159_cart( array( array( $serum->get_id(), 1 ), array( $candle->get_id(), 2, $rain->get_id(), array( 'attribute_scent' => 'Rain' ) ) ) );
		$runs = did_action( 'woocommerce_check_cart_items' );
		$html = t159_in( 'en_US', static fn () => page() );
		remove_filter( 'woocommerce_package_rates', $sixty, 999 );
		$text = t159_text( $html );
		$check( 1 === substr_count( $html, '<h1' ) && str_contains( $text, 'Your cart' ) && str_contains( $text, '3 items' ), 'AC-1 one h1 "Your cart" with the item count' );
		$check( 2 === substr_count( $html, 'class="mizzey-cart__line"' ), 'AC-1 one line per cart item' );
		$check( str_contains( $text, "{$tag} Serum" ) && str_contains( $text, "{$tag} Candle with a long name that wraps in full" ), 'AC-1 each line names its product in full' );
		$check( str_contains( $html, 'class="mizzey-cart__options">Rain<' ) && ! str_contains( $text, 'Scent:' ), 'AC-1 the option the variation leaves open, as its value only' );
		$check( 2 === substr_count( $html, 'class="mizzey-cart__tile"' ) && 2 === substr_count( $html, '<img' ), 'AC-1 each line has its picture tile' );
		$check( str_contains( $text, '1,750' ) && 1 === preg_match( '/875(\.00)?\s*(EGP\s*)?each/u', $text ), 'AC-1 a line of two shows its price and the price of each' );
		$check( 1 === preg_match( '/<s[^>]*>.*?500.*?<\/s>/s', $html ), 'AC-1 the sale line keeps its old price struck through' );
		$check( 1 === preg_match( '/class="mizzey-cart__qty"[^>]*>\s*2\s*</', $html ), 'AC-1 the quantity a line holds' );
		$check( str_contains( $html, 'name="update_cart"' ) && str_contains( $html, 'woocommerce-cart-nonce' ) && str_contains( $html, esc_attr( 'cart[' ) ), 'FR-002 the stepper posts to WooCommerce\'s own cart form without a script' );
		$check( str_contains( $html, esc_url( wc_get_cart_remove_url( (string) array_key_first( $cart->get_cart() ) ) ) ), 'FR-002 Remove is WooCommerce\'s own remove address without a script' );

		// AC-2 and FR-005: the summary, with no address known.
		$check( str_contains( $html, 'aria-label="Order summary"' ) && str_contains( $text, 'Order summary' ), 'AC-2 the summary is labelled "Order summary"' );
		// The boards (C1-Cart-Desktop A7): Subtotal at the regular prices, then the offers saved, then what is paid.
		$check( 1 === preg_match( '/Subtotal\s*\S*\s*2,250/u', $text ), 'AC-2 Subtotal is the lines at their regular prices (500 + 2 x 875)' );
		$check( 1 === preg_match( '/Saved on offers\s*\D*100/u', $text ), 'AC-2 the offers saved are shown' );
		$check( str_contains( $html, 'mizzey-cart__sum--subtotal' ) && str_contains( $html, 'mizzey-cart__sum--offers' ), 'AC-2 the Subtotal and Saved on offers rows are marked, for the mini cart\'s check that both show one cart (t113)' );
		$check( str_contains( $text, 'Delivery Worked out at checkout' ), 'FR-005 without an address, delivery reads "Worked out at checkout"' );
		$check( 1 === preg_match( '/Total before delivery\s*\S*\s*2,150/u', $text ), 'FR-005 without an address, the total is "Total before delivery": the subtotal less the offers saved, with no guessed price' );
		$check( did_action( 'woocommerce_check_cart_items' ) > $runs, 'FR-006 the stock is checked again when the page is viewed' );
		$check( ! preg_match( '/\b7\b/', $text ) && ! str_contains( strtolower( $text ), 'in stock' ), 'FR-006 no stock figure is shown' );
		$check( str_contains( $text, 'Checkout' ) && str_contains( $html, esc_url( wc_get_checkout_url() ) ), 'AC-2 Checkout leads to the checkout' );
		$check( str_contains( $text, 'Continue shopping' ), 'AC-1 Continue shopping under the lines' );

		// FR-005: no address and a price for delivery in play: still not shown, and not in the total.
		$priced = static function ( float $cost ) use ( $rate, $cart ): string {
			$filter = $rate( $cost );
			add_filter( 'woocommerce_package_rates', $filter, 999 );
			WC()->session->set( 'shipping_for_package_0', null );
			$cart->calculate_totals();
			try {
				return t159_text( t159_in( 'en_US', static fn () => page() ) );
			} finally {
				remove_filter( 'woocommerce_package_rates', $filter, 999 );
			}
		};
		$text = $priced( 60.0 );
		$check( str_contains( $text, 'Delivery Worked out at checkout' ) && 1 === preg_match( '/Total before delivery\s*\S*\s*2,150/u', $text ) && ! str_contains( $text, '2,210' ), 'FR-005 without an address and a 60 rate in play, delivery is "Worked out at checkout" and the total leaves the 60 out' );
		// FR-005: with no address, a zero rate for the shop's own location is a guess. A zone that delivers without a
		// free method keeps "Worked out at checkout"; when every delivering zone's free method is met, "Free".
		$text = $priced( 0.0 );
		$check( str_contains( $text, 'Delivery Worked out at checkout' ) && ! str_contains( $text, 'Delivery Free' ), 'FR-005 no address, a zero rate for the shop\'s location but a zone that charges: "Worked out at checkout", not "Free"' );
		( new \WC_Shipping_Zone( $paid_zone ) )->delete();
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		// Board A7 "Free delivery reached": every delivering zone's free method is met (2,150 over 1,000).
		$text = $priced( 0.0 );
		$check( str_contains( $text, 'Delivery Free' ) && 1 === preg_match( '/Total\s*\S*\s*2,150/u', $text ) && ! str_contains( $text, 'before delivery' ) && ! str_contains( $text, 'Worked out at checkout' ), 'FR-005 free delivery reached in every zone with no address reads "Free" and "Total"' );
		// The zone that charges is back for the rest of the scenario.
		$paid_zone = $own_zone( "{$tag} paid again", 'flat_rate', array( 'cost' => '60' ) );
		\WC_Cache_Helper::get_transient_version( 'shipping', true );

		// FR-009: "Add to your order" from the staff's related products, on the built card.
		$check( str_contains( $text, 'Add to your order' ) && str_contains( $text, "{$tag} Extra" ) && str_contains( $html, 'class="mizzey-card' ), 'FR-009 the suggestions rail carries the related product staff set, on the product card' );

		// FR-005: with an address, the real price, or "Free".
		$customer->set_shipping_city( 'Nasr City' );
		add_filter( 'woocommerce_package_rates', $sixty, 999 );
		WC()->session->set( 'shipping_for_package_0', null );
		$cart->calculate_totals();
		$text = t159_text( t159_in( 'en_US', static fn () => page() ) );
		remove_filter( 'woocommerce_package_rates', $sixty, 999 );
		$check( 1 === preg_match( '/Subtotal\s*\S*\s*2,250/u', $text ) && 1 === preg_match( '/Delivery\s*\S*\s*60/u', $text ) && 1 === preg_match( '/Total\s*\S*\s*2,210/u', $text ) && ! str_contains( $text, 'before delivery' ), 'FR-005 with an address, the delivery price and the Total (2,250 - 100 + 60)' );
		$free = $rate( 0.0 );
		add_filter( 'woocommerce_package_rates', $free, 999 );
		WC()->session->set( 'shipping_for_package_0', null );
		$cart->calculate_totals();
		$text = t159_text( t159_in( 'en_US', static fn () => page() ) );
		remove_filter( 'woocommerce_package_rates', $free, 999 );
		$check( str_contains( $text, 'Delivery Free' ), 'FR-005 delivery the rule makes free reads "Free"' );

		// K-4: Arabic, numbers left to right.
		$customer->set_shipping_city( '' );
		add_filter( 'woocommerce_package_rates', $sixty, 999 );
		WC()->session->set( 'shipping_for_package_0', null );
		$cart->calculate_totals();
		$ar   = t159_in( 'ar', static fn () => page() );
		remove_filter( 'woocommerce_package_rates', $sixty, 999 );
		$text = t159_text( $ar );
		foreach ( array( 'سلتك', 'ملخص الطلب', 'المجموع الفرعي', 'وفّرت في العروض', 'يُحسب عند الدفع', 'الإجمالي قبل التوصيل', 'إتمام الشراء', 'متابعة التسوق', 'إزالة', 'للقطعة', 'أضف إلى طلبك' ) as $word ) {
			$check( str_contains( $text, $word ), "K-4 Arabic reads \"{$word}\"" );
		}
		$check( str_contains( $ar, 'dir="ltr"' ), 'K-2 Arabic keeps amounts left to right' );

		// AC-5 and FR-008: the empty cart, with the staff's picks in their order, only those in stock.
		t159_cart( array() );
		$check( ! str_contains( t159_text( t159_in( 'en_US', static fn () => page() ) ), 'Popular now' ), 'FR-008 no list set, no "Popular now"' );
		PopularNow::store( array( $pick_b->get_id(), $gone->get_id(), $pick_a->get_id() ) );
		$check( array( $pick_b->get_id(), $pick_a->get_id() ) === PopularNow::ids(), 'FR-008 the list keeps the staff\'s order and leaves out what is not in stock' );
		$html = t159_in( 'en_US', static fn () => page() );
		$text = t159_text( $html );
		$check( 1 === substr_count( $html, '<h1' ) && str_contains( $text, 'Your cart is empty' ) && str_contains( $text, 'Add something you like and it will wait for you here.' ), 'AC-5 the empty cart says so as its h1' );
		$check( str_contains( $text, 'Start shopping' ) && ! str_contains( $text, 'Order summary' ), 'AC-5 the empty cart offers Start shopping and no summary' );
		$b = strpos( $text, "{$tag} Pick B" );
		$a = strpos( $text, "{$tag} Pick A" );
		$check( str_contains( $text, 'Popular now' ) && false !== $a && false !== $b && $b < $a && ! str_contains( $text, "{$tag} Pick Gone" ), 'AC-5 "Popular now" shows the picks in order, without the one out of stock' );
		$ar = t159_text( t159_in( 'ar', static fn () => page() ) );
		$check( str_contains( $ar, 'سلتك فارغة' ) && str_contains( $ar, 'رائج الآن' ) && str_contains( $ar, 'ابدأ التسوق' ), 'K-4 the empty cart in Arabic' );

		// Slice 2. A variation with an open option must survive both round trips.
		$rain->set_attributes( array( 'scent' => '' ) );
		$rain->save();
		$cart = t159_cart( array( array( $candle->get_id(), 2, $rain->get_id(), array( 'attribute_scent' => 'Rain' ) ), array( $serum->get_id(), 1 ) ) );
		$keys = array_keys( $cart->get_cart() );
		$before = $_SERVER['REMOTE_ADDR'] ?? null;
		$_SERVER['REMOTE_ADDR'] = '192.0.2.' . wp_rand( 1, 254 );
		$check( has_action( 'wp_loaded', array( CartLimits::class, 'form' ) ) < has_action( 'wp_loaded', array( 'WC_Form_Handler', 'update_cart_action' ) )
			&& false !== has_action( 'wp_loaded', array( CartLimits::class, 'form' ) ), 'FR-012 the fallback check is wired before WooCommerce' );
		$session = CartLimits::key( 'session', WC()->session->get_customer_id() );
		$s->on_finish( static function () use ( $before, $session ): void {
			WindowCounter::forget( $session );
			$_SERVER['REMOTE_ADDR'] = $before;
			WC()->session->set( 'mizzey_cart_order', null );
			Wishlist::guest()->write( array() );
		} );
		$send = static function ( string $route, array $params = array(), bool $auth = true, array $headers = array() ) {
			$r = new \WP_REST_Request( 'POST', '/' . $route );
			foreach ( $headers as $name => $value ) {
				$r->set_header( $name, $value );
			}
			if ( $auth ) {
				$r->set_header( 'Nonce', wp_create_nonce( 'wc_store_api' ) );
				$r->set_header( 'X-Mizzey-Nonce', str_contains( $route, 'wishlist' ) ? WishlistRoutes::nonce() : wp_create_nonce( 'woocommerce-cart' ) );
			}
			$r->set_body_params( $params );
			return rest_do_request( $r );
		};
		$clear = 'mizzey/v1/cart/remove-all';
		$undo = 'mizzey/v1/cart/undo';
		$move = 'mizzey/v1/wishlist/from-cart';
		$check( 403 === $send( $clear, array(), false )->get_status() && $keys === array_keys( $cart->get_cart() ), 'FR-003 no nonce, no removal' );
		$check( 200 === $send( $clear )->get_status() && $cart->is_empty(), 'FR-003 one request removes all lines' );
		// What WooCommerce does on any other page view in the session (a prefetch, a second tab, another device).
		$cart->set_removed_cart_contents( array() );
		$check( 403 === $send( $undo, array( 'keys' => $keys ), false )->get_status() && $cart->is_empty(), 'FR-003 Undo needs the cart nonce' );
		$check( 409 === $send( $undo, array( 'keys' => array( $keys[0], md5( $tag ) ) ) )->get_status() && $cart->is_empty(), 'FR-003 an unknown key cannot partially restore a group' );
		$check( 200 === $send( $undo, array( 'keys' => $keys ) )->get_status() && $keys === array_keys( $cart->get_cart() ) && 2 === $cart->get_cart_item( $keys[0] )['quantity'] && 'Rain' === $cart->get_cart_item( $keys[0] )['variation']['attribute_scent'], 'FR-003 B1 one Undo restores order, quantity and chosen option after another page view' );
		$check( 409 === $send( $undo, array( 'keys' => $keys ) )->get_status() && 3 === $cart->get_cart_contents_count(), 'FR-003 replay cannot double the quantity' );
		foreach ( $keys as $key ) {
			$cart->remove_cart_item( $key );
		}
		$cart->set_removed_cart_contents( array() );
		foreach ( array_reverse( $keys ) as $key ) {
			$send( $undo, array( 'keys' => array( $key ) ) );
		}
		$check( $keys === array_keys( $cart->get_cart() ), 'E1 B1 two independent Undos restore order even in reverse, after another page view' );
		$cart->remove_cart_item( $keys[1] );
		$kept = (array) WC()->session->get( 'mizzey_cart_removed', array() );
		$check( isset( $kept[ $keys[1] ]['line'] ) && ! isset( $kept[ $keys[1] ]['line']['data'] ), 'B1 the removed line is kept in the session without its product object' );
		$kept[ $keys[1] ]['at'] -= 11 * MINUTE_IN_SECONDS;
		WC()->session->set( 'mizzey_cart_removed', $kept );
		$cart->set_removed_cart_contents( array() );
		$check( 409 === $send( $undo, array( 'keys' => array( $keys[1] ) ) )->get_status() && ! $cart->get_cart_item( $keys[1] ), 'B1 a removal older than ten minutes is no longer undone' );
		$cart->add_to_cart( $serum->get_id(), 1 );
		// Undo refuses only on a stock shortfall the source states; a silent source does not stop it (owner, 12 December).
		$silent = static fn () => null;
		$none   = static fn () => new T159Empty();
		$one    = static fn () => 1;
		add_filter( StockGateway::ATTEMPTS_FILTER, $one, 99 );
		foreach ( array( 'silent' => $silent, 'empty' => $none ) as $kind => $source ) {
			$cart->remove_cart_item( $keys[1] );
			add_filter( StockGateway::SOURCE_FILTER, $source, 99 );
			$status = $send( $undo, array( 'keys' => array( $keys[1] ) ) )->get_status();
			remove_filter( StockGateway::SOURCE_FILTER, $source, 99 );
			$check( 'silent' === $kind ? 200 === $status && $cart->get_cart_item( $keys[1] ) : 409 === $status && ! $cart->get_cart_item( $keys[1] ), "7 Undo with the stock source {$kind}" );
		}
		// 14 December finding 3: the stock recheck still adds one notice per product it could not confirm (fail closed),
		// each naming its product in the notice's data; the cart page shows two or more of them as one notice.
		wc_clear_notices();
		add_filter( StockGateway::SOURCE_FILTER, $silent, 99 );
		\MizzeySite\Cart\CartStock::check();
		remove_filter( StockGateway::SOURCE_FILTER, $silent, 99 );
		$said = (array) wc_get_notices( 'error' );
		$check( count( $said ) > 0 && count( $said ) === count( array_filter( $said, static fn ( $one ): bool => '' !== (string) ( $one['data'][ \MizzeySite\Cart\CartStock::UNCONFIRMED ] ?? '' ) && str_contains( (string) $one['notice'], (string) $one['data'][ \MizzeySite\Cart\CartStock::UNCONFIRMED ] ) ) ), 'finding 3 with the stock source silent, each line\'s notice still appears and names its product in its data' );
		remove_filter( StockGateway::ATTEMPTS_FILTER, $one, 99 );
		// 072 slice 4 (D7, D4, F2, F3): the stock findings are said on their lines, never as notices of their own; the lines
		// that need attention, an item no longer sold and a quantity lowered are named together in one notice, which
		// links each line; one of them alone keeps its own notice; the carts joined is said only when nothing else is.
		$attention = static fn ( string $state ): array => array( 'state' => $state, 'plus_off' => \MizzeySite\Cart\CartAttention::plusOff( $state ), 'holds' => \MizzeySite\Cart\CartAttention::holds( $state ), 'added' => null, 'now' => 0.0 );
		$lines     = array_keys( $cart->get_cart() );
		$leads     = array(
			'en_US' => 'Some items in your cart need your attention.',
			'ar'    => 'بعض منتجات سلتك تحتاج إلى انتباهك.',
		);
		foreach ( $leads as $locale => $lead ) {
			$many = t159_in( $locale, static function () use ( $cart, $lines, $attention, $tag ): string {
				wc_clear_notices();
				wc_add_notice( "{$tag} finding", 'error', array( \MizzeySite\Cart\CartStock::FINDING => 1, \MizzeySite\Cart\CartStock::UNCONFIRMED => "{$tag} Serum" ) );
				t159_dropped( array( 'gone' => "{$tag} Lamp" ) );
				wc_add_notice( "{$tag} other", 'error' );
				return \MizzeySite\Theme\CartPage\notices( array( $lines[0] => $attention( \MizzeySite\Cart\CartAttention::UNCONFIRMED ) ), $cart );
			} );
			$check( 1 === substr_count( $many, 'mizzey-cart__notice--grouped' ) && str_contains( t159_text( $many ), $lead ) && str_contains( $many, 'href="#mizzey-cart-' . $lines[0] . '"' )
				&& str_contains( $many, "{$tag} Lamp" ) && ! str_contains( $many, "{$tag} finding" ) && str_contains( $many, "{$tag} other" ) && ! str_contains( $many, 'mizzey-notice__close' ), "D7 [{$locale}] a line not confirmed and an item no longer sold are named in one notice with no Close; the finding is not a notice; another notice stays its own" );
		}
		wc_clear_notices();
		t159_dropped( array( 'gone' => "{$tag} Lamp" ) );
		$alone = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$check( str_contains( $alone, 'An item is no longer sold and was removed from your cart.' ) && str_contains( $alone, 'mizzey-notice__close' ) && ! str_contains( $alone, 'mizzey-cart__notice--grouped' ), 'D4 an item no longer sold, alone, has its own notice with Close' );
		// An item WooCommerce drops because its product changed since it was added is said by name, however many there are
		// and whatever is said beside it. WooCommerce loads the lines itself here, each kept with an old mark of its product.
		$stale = static function () use ( $s, $tag ): string {
			$session = WC()->session->get( 'cart' );
			$old     = array();
			foreach ( array( 'Mug', 'Jar' ) as $name ) {
				$product = $s->simple_product( "{$tag} {$name}", '50.00', null );
				$key     = WC()->cart->generate_cart_id( $product->get_id() );
				$old[ $key ] = array( 'key' => $key, 'product_id' => $product->get_id(), 'variation_id' => 0, 'variation' => array(), 'quantity' => 1, 'data_hash' => 'changed-since' );
			}
			wc_clear_notices();
			t159_dropped( array() );
			WC()->session->set( 'cart', $old );
			( new \WC_Cart_Session( WC()->cart ) )->get_cart_from_session(); // Every line dropped, so the cart keeps its own.
			WC()->session->set( 'cart', $session );
			return implode( '|', array_map( static fn ( array $one ): string => \MizzeySite\Cart\CartAttention::CHANGED === $one['why'] ? (string) $one['name'] : '?', (array) WC()->session->get( \MizzeySite\Cart\CartAttention::DROPPED ) ) );
		};
		$names = $stale();
		wc_add_notice( "{$tag} other", 'error' );
		$dropped = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$check( "{$tag} Mug|{$tag} Jar" === $names && 1 === substr_count( $dropped, 'mizzey-cart__notice--grouped' ) && str_contains( $dropped, "{$tag} Mug" ) && str_contains( $dropped, "{$tag} Jar" ) && str_contains( $dropped, "{$tag} other" ), "D4 two items removed because their products changed are both named, beside an error too ({$names})" );
		t159_dropped( array( 'changed' => "{$tag} Mug" ) );
		wc_add_notice( 'Cart updated.', 'success' );
		$dropped = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$check( str_contains( t159_text( $dropped ), "{$tag} Mug changed since you added it and was removed from your cart." ) && ! str_contains( $dropped, 'Cart updated.' ) && ! str_contains( $dropped, 'mizzey-cart__notice--grouped' ), 'D4 one alone has its own notice, and a plain message does not stand beside it' );
		// Told once, where the shopper sees it: a page fetched ahead, a script's request and WooCommerce's own notices on
		// another page leave it for the cart; the cart says it, once; an emptied cart has nothing left to say.
		t159_dropped( array( 'changed' => "{$tag} Mug" ) );
		$unspent = array();
		foreach ( array( 'HTTP_SEC_PURPOSE' => 'prefetch', 'HTTP_X_IN_PLACE_NAVIGATION' => 'prefetch', 'HTTP_SEC_FETCH_DEST' => 'empty' ) as $header => $value ) {
			$_SERVER[ $header ] = $value;
			$unspent[]          = \MizzeySite\Theme\CartPage\notices( array(), $cart );
			unset( $_SERVER[ $header ] );
		}
		$unspent[] = (string) wc_print_notices( true );
		$told      = t159_text( \MizzeySite\Theme\CartPage\notices( array(), $cart ) );
		$check( '' === implode( '', $unspent ) && str_contains( $told, "{$tag} Mug changed since you added it" ) && '' === \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'D4 an item dropped is not spent by a page fetched ahead, a script or another page, and the cart tells it once' );
		t159_dropped( array( 'changed' => "{$tag} Mug" ) );
		$hooked = false !== has_action( 'woocommerce_cart_emptied', array( \MizzeySite\Cart\CartAttention::class, 'forget' ) );
		\MizzeySite\Cart\CartAttention::forget(); // Called itself: the event would also drop this scenario's saved cart.
		$check( $hooked && null === WC()->session->get( \MizzeySite\Cart\CartAttention::DROPPED ), 'D4 an emptied cart has no dropped item left to tell' );
		wc_clear_notices();
		$record  = (int) ( $cart->get_cart()[ $lines[0] ]['variation_id'] ?: $cart->get_cart()[ $lines[0] ]['product_id'] );
		WC()->session->set( \MizzeySite\Cart\CartMerge::LOWERED, array( $record => array( 'name' => 'Toothpaste', 'line' => true ) ) );
		$lowered = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$named   = \MizzeySite\Theme\CartPage\isolated( \MizzeySite\Cart\CartAttention::named( $record, '' ) );
		$check( str_contains( t159_text( $lowered ), t159_text( "We lowered the quantity of {$named} to what is available." ) ) && null === WC()->session->get( \MizzeySite\Cart\CartMerge::LOWERED ) && str_contains( $lowered, 'mizzey-notice__close' ), 'F3 a quantity lowered when the carts joined, alone, keeps its own sentence, names the item as it is now and is told once' );
		// The row finds its line by the record, not by the name (the line's own name differs here on purpose).
		WC()->session->set( \MizzeySite\Cart\CartMerge::LOWERED, array( $record => array( 'name' => 'Toothpaste', 'line' => true ) ) );
		t159_dropped( array( 'gone' => "{$tag} Lamp" ) );
		$both = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$own  = wp_strip_all_tags( $cart->get_cart()[ $lines[0] ]['data']->get_title() );
		$check( str_contains( $both, 'mizzey-cart__notice--grouped' ) && 1 === preg_match( '#<a (?:class="[^"]*" )?href="\#mizzey-cart-' . preg_quote( $lines[0], '#' ) . '">' . preg_quote( esc_html( $own ), '#' ) . ':?</a><span class="mizzey-cart__attention-why">#', $both ) && ! str_contains( $both, 'Toothpaste' ), 'F3 C6 in the grouped notice the lowered row links its line by product or variation id and names it as the line is named now, the reason straight after the name' );
		// D7: one line alone says it on its line only; no grouped notice.
		$lone = \MizzeySite\Theme\CartPage\notices( array( $lines[0] => $attention( \MizzeySite\Cart\CartAttention::OUT ) ), $cart );
		$check( ! str_contains( $lone, 'mizzey-cart__notice--grouped' ), 'D7 a lone line that needs the shopper has no grouped notice' );
		WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, time() );
		$joined = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$check( str_contains( $joined, 'Your saved cart and the items you just added are together here.' ) && ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ) && ! str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'together here' ), 'F2 the carts joined is said once' );
		WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, time() );
		wc_add_notice( "{$tag} other", 'error' );
		$check( ! str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'together here' ), 'F2 the carts joined is not said beside another notice' );
		wc_clear_notices();
		$check( (bool) WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ) && str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'together here' ) && ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ), 'F2 a join not yet said is kept until the cart page says it, then cleared' );
		WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, time() - DAY_IN_SECONDS - 1 );
		$check( ! str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'together here' ) && ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ), 'F2 a join older than 24 hours is not said, and is cleared' );
		// F2: said on the checkout's Address step first, the joined carts are not said again on the cart page.
		$joined_line = current( $cart->get_cart() );
		WC()->session->set( \MizzeySite\Cart\CartMerge::JOINED, array( (int) ( ( $joined_line['variation_id'] ?? 0 ) ?: ( $joined_line['product_id'] ?? 0 ) ) ) );
		WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, time() );
		if ( ! function_exists( '\MizzeySite\Theme\Checkout\joined' ) ) {
			require_once dirname( __DIR__, 3 ) . '/mizzey-theme/inc/compact-footer.php'; // the runner skips the theme
			require_once dirname( __DIR__, 3 ) . '/mizzey-theme/inc/checkout-page.php';
		}
		\MizzeySite\Theme\Checkout\joined( true );
		$check( ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ) && ! str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'together here' ), 'F2 the joined carts said at checkout are not said again on the cart page' );
		// U3: a Store API read that lowers a line on its own is said once on the page, in the F3 sentence; the shopper's own
		// lower quantity is not. Real requests: the page over, a Store API read, then the page.
		$few = new \WC_Product_Simple();
		$few->set_name( "{$tag} Few" );
		$few->set_regular_price( '20' );
		$few->set_manage_stock( true );
		$few->set_stock_quantity( 1 );
		$few->save();
		$s->on_finish( static fn () => wp_delete_post( $few->get_id(), true ) );
		$fkey = $cart->add_to_cart( $few->get_id(), 1 );
		$cart->cart_contents[ $fkey ]['quantity'] = 3;
		$cart->calculate_totals();
		WC()->session->set( \MizzeySite\Cart\CartAttention::CUT, null );
		$read = new \WP_REST_Request( 'GET', '/wc/store/v1/cart' );
		$read_status = rest_do_request( $read )->get_status();
		$said_page = \MizzeySite\Theme\CartPage\notices( array(), $cart );
		$check( 200 === $read_status && 1 === (int) ( $cart->get_cart_item( $fkey )['quantity'] ?? 0 ) && str_contains( t159_text( $said_page ), "We lowered the quantity of {$tag} Few to what is available." )
			&& ! str_contains( \MizzeySite\Theme\CartPage\notices( array(), $cart ), 'We lowered' ), 'U3 a Store API read that lowers a line is said once on the cart page, with no figure' );
		$check( array( $fkey => "{$tag} Few" ) === \MizzeySite\Cart\CartAttention::take( 'mini' ) && array() === \MizzeySite\Cart\CartAttention::take( 'mini' ), 'U3 and once in the mini cart' );
		$cart->cart_contents[ $fkey ]['quantity'] = 2;
		$mine = new \WP_REST_Request( 'POST', '/wc/store/v1/cart/update-item' );
		$mine->set_param( 'key', $fkey );
		$mine->set_param( 'quantity', 1 );
		\MizzeySite\Cart\CartAttention::asked( null, null, $mine );
		$cart->set_quantity( $fkey, 1 );
		\MizzeySite\Cart\CartAttention::asked( null, null, null );
		$check( array() === \MizzeySite\Cart\CartAttention::take( 'page' ), 'U3 the shopper lowering a quantity is not said' );
		// U3 edges: asking below what the line is then set to (a least quantity or a step) is still the shopper's own.
		$mine->set_param( 'quantity', 1 );
		\MizzeySite\Cart\CartAttention::asked( null, null, $mine );
		\MizzeySite\Cart\CartAttention::cut( $fkey, 2, 5 );
		\MizzeySite\Cart\CartAttention::asked( null, null, null );
		$check( array() === \MizzeySite\Cart\CartAttention::take( 'page' ) && array() === \MizzeySite\Cart\CartAttention::take( 'mini' ), 'U3 the shopper asking below the line\'s new quantity is not told "We lowered"' );
		// A lowered line the shopper then changes is no longer said.
		$cart->cart_contents[ $fkey ]['quantity'] = 3;
		$cart->calculate_totals();
		rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		$cut_before = \MizzeySite\Cart\CartAttention::take( 'page' );
		\MizzeySite\Cart\CartAttention::asked( null, null, $mine );
		\MizzeySite\Cart\CartAttention::asked( null, null, null );
		$check( isset( $cut_before[ $fkey ] ) && array() === \MizzeySite\Cart\CartAttention::take( 'mini' ), 'U3 a lowered line the shopper changes is no longer to be said' );
		// The lone sentence names the line as it is now, as the grouped row does, not as it was kept.
		WC()->session->set( \MizzeySite\Cart\CartAttention::CUT, array( 'page' => array( $fkey => 'A name kept from before' ) ) );
		$lone_cut = t159_text( \MizzeySite\Theme\CartPage\notices( array(), $cart ) );
		$check( str_contains( $lone_cut, "We lowered the quantity of {$tag} Few to what is available." ) && ! str_contains( $lone_cut, 'A name kept from before' ), 'U3 the lone sentence names the line as it is now' );
		// A prefetched cart page spends nothing said once: it waits for the page that is shown.
		WC()->session->set( \MizzeySite\Cart\CartAttention::CUT, array( 'page' => array( $fkey => "{$tag} Few" ) ) );
		$_SERVER['HTTP_SEC_PURPOSE'] = 'prefetch';
		$ahead = \MizzeySite\Cart\CartAttention::take( 'page' );
		unset( $_SERVER['HTTP_SEC_PURPOSE'] );
		$check( array() === $ahead && array( $fkey => "{$tag} Few" ) === \MizzeySite\Cart\CartAttention::take( 'page' ), 'U3 a prefetch does not spend the lowered line' );
		$cart->remove_cart_item( $fkey );
		// C1: the in-place answer keeps each line's state and the grouped notice (an over line still over after its update).
		$cart->add_to_cart( $serum->get_id(), 1 );
		$over_keys = array_keys( $cart->get_cart() );
		foreach ( $over_keys as $over_key ) {
			$cart->cart_contents[ $over_key ]['quantity'] = 3;
		}
		$cart->calculate_totals();
		$one_left = static fn () => new T159One();
		add_filter( StockGateway::SOURCE_FILTER, $one_left, 99 );
		$answer = $send( 'wc/store/v1/cart/update-item', array( 'key' => $over_keys[0], 'quantity' => 2 ), true, array( 'X-Mizzey-Cart' => '1' ) );
		remove_filter( StockGateway::SOURCE_FILTER, $one_left, 99 );
		$page_html = (string) ( $answer->get_data()['mizzey_page']['html'] ?? '' );
		$check( 200 === $answer->get_status() && str_contains( $page_html, 'mizzey-cart__line--over' ) && str_contains( $page_html, 'aria-disabled="true"' ) && str_contains( $page_html, 'mizzey-cart__notice--grouped' ), 'C1 the in-place answer draws the lines\' states, Checkout held and the grouped notice (two lines over, one updated to a quantity still over)' );
		// C9: a changed price, once shown, is the price the line keeps.
		$cart->cart_contents[ $over_keys[0] ][ \MizzeySite\Cart\CartAttention::ADDED ] = (float) $cart->cart_contents[ $over_keys[0] ]['data']->get_price() + 100;
		$priced = \MizzeySite\Cart\CartAttention::lines( $cart, array() );
		\MizzeySite\Cart\CartAttention::seen( $cart, $priced );
		$check( \MizzeySite\Cart\CartAttention::PRICE === $priced[ $over_keys[0] ]['state'] && '' === \MizzeySite\Cart\CartAttention::lines( $cart, array() )[ $over_keys[0] ]['state'], 'C9 a changed price once shown is kept, so its sentence clears' );
		// C9 is saved, not only kept in memory: the session's cart holds the kept price after each place that shows it.
		$c9_key    = $over_keys[0];
		$c9_now    = (float) $cart->cart_contents[ $c9_key ]['data']->get_price();
		$c9_saved  = static fn (): ?float => isset( WC()->session->get( 'cart' )[ $c9_key ][ \MizzeySite\Cart\CartAttention::ADDED ] ) ? (float) WC()->session->get( 'cart' )[ $c9_key ][ \MizzeySite\Cart\CartAttention::ADDED ] : null;
		$c9_change = static function () use ( $cart, $c9_key, $c9_now ): void {
			$cart->cart_contents[ $c9_key ][ \MizzeySite\Cart\CartAttention::ADDED ] = $c9_now + 100;
			$cart->set_session();
		};
		$c9_change();
		\MizzeySite\Theme\CartPage\page();
		$check( null !== $c9_saved() && abs( $c9_saved() - $c9_now ) < 0.005, 'C9 the cart page saves the kept price in the session' );
		$c9_change();
		$send( 'wc/store/v1/cart/update-item', array( 'key' => $over_keys[1] ?? $c9_key, 'quantity' => 2 ), true, array( 'X-Mizzey-Cart' => '1' ) );
		$check( null !== $c9_saved() && abs( $c9_saved() - $c9_now ) < 0.005, 'C9 the cart page\'s in-place answer saves the kept price in the session' );
		$c9_change();
		unset( $_SERVER['HTTP_X_MIZZEY_MINI'] );
		\MizzeySite\Cart\CartAttention::store( $cart );
		$check( null !== $c9_saved() && abs( $c9_saved() - $c9_now - 100 ) < 0.005, 'C9 a Store API read without the mini cart\'s header does not mark the price seen' );
		$_SERVER['HTTP_X_MIZZEY_MINI'] = '1';
		\MizzeySite\Cart\CartAttention::store( $cart );
		unset( $_SERVER['HTTP_X_MIZZEY_MINI'] );
		$check( null !== $c9_saved() && abs( $c9_saved() - $c9_now ) < 0.005, 'C9 the mini cart\'s read saves the kept price in the session' );
		// C4 C5: F2 and F3 as the sign-in merge writes them (CartMerge::merge), then as the cart page says them.
		$other = new \WC_Product_Simple();
		$other->set_name( "{$tag} Other" );
		$other->set_regular_price( '30' );
		$other->save();
		$s->on_finish( static fn () => wp_delete_post( $other->get_id(), true ) );
		$member = wp_insert_user( array( 'user_login' => "t159m{$tag}", 'user_pass' => wp_generate_password(), 'user_email' => "t159m{$tag}@example.test", 'role' => 'customer' ) );
		$was_user  = get_current_user_id();
		$was_cart  = WC()->session->get( 'cart' );
		$levels    = static fn () => new T159Levels();
		$line      = static function ( \WC_Product $product, int $qty ): array {
			$key = WC()->cart->generate_cart_id( $product->get_id() );
			return array( $key => array( 'key' => $key, 'product_id' => $product->get_id(), 'variation_id' => 0, 'variation' => array(), 'quantity' => $qty, 'data_hash' => wc_get_cart_item_data_hash( $product ) ) );
		};
		$merge     = static function ( array $saved, array $guest, array $set ) use ( $member, $levels ): void {
			T159Levels::$levels = $set;
			wc_clear_notices();
			WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, null );
			WC()->session->set( \MizzeySite\Cart\CartMerge::LOWERED, null );
			update_user_meta( $member, '_woocommerce_persistent_cart_' . get_current_blog_id(), array( 'cart' => $saved ) );
			WC()->session->set( 'cart', $guest );
			wp_set_current_user( $member );
			\MizzeySite\Cart\CartMerge::migrated( 0, $member );
			add_filter( StockGateway::SOURCE_FILTER, $levels, 99 );
			\MizzeySite\Cart\CartMerge::merge();
			remove_filter( StockGateway::SOURCE_FILTER, $levels, 99 );
		};
		if ( ! is_wp_error( $member ) ) {
			$merge( $line( $few, 1 ), $line( $few, 1 ), array( $few->get_id() => 1 ) );
			$low_said = WC()->session->get( \MizzeySite\Cart\CartMerge::LOWERED );
			// The cart in hand was loaded before this merge: the page after a sign-in loads the merged one.
			$in_hand = WC()->cart->get_cart();
			WC()->cart->set_cart_contents( WC()->session->get( 'cart' ) );
			$low_page = t159_text( \MizzeySite\Theme\CartPage\notices( array(), null ) );
			WC()->cart->set_cart_contents( $in_hand );
			$check( array( $few->get_id() => array( 'name' => "{$tag} Few", 'line' => true ) ) === $low_said && array() === wc_get_notices( 'notice' )
				&& str_contains( $low_page, t159_text( 'We lowered the quantity of ' . \MizzeySite\Theme\CartPage\isolated( "{$tag} Few" ) . ' to what is available.' ) ) && ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ), 'C4 F3 the merge writes the lowered line by record, and the cart page says it' );
			$merge( $line( $few, 1 ), $line( $other, 1 ), array() );
			$check( abs( time() - (int) WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ) ) < 60 && str_contains( \MizzeySite\Theme\CartPage\notices( array(), null ), 'Your saved cart and the items you just added are together here.' ), 'C4 F2 the merge marks the carts together, and the cart page says it once' );
			$merge( $line( $few, 1 ), $line( $other, 1 ), array() );
			do_action( 'woocommerce_cart_emptied', false );
			$check( ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ), 'C5 an emptied cart is no longer said to be together' );
			$merge( $line( $few, 1 ), $line( $other, 1 ), array( $few->get_id() => 0 ) );
			$check( ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ), 'C5 together only when a line of each cart is still there after the merge' );
			// A saved line whose item was deleted since is left out, not lowered, and does not make the carts together.
			$gone = new \WC_Product_Simple();
			$gone->set_name( "{$tag} Gone" );
			$gone->set_regular_price( '15' );
			$gone->save();
			$gone_line = $line( $gone, 1 );
			wp_delete_post( $gone->get_id(), true );
			$merge( $gone_line, $line( $other, 1 ), array() );
			$check( ! WC()->session->get( \MizzeySite\Cart\CartMerge::TOGETHER ) && ! WC()->session->get( \MizzeySite\Cart\CartMerge::LOWERED ) && ! isset( WC()->cart->get_cart()[ array_key_first( $gone_line ) ] ), 'C5 a saved line whose item is deleted is left out, not lowered, and the carts are not together' );
			wp_set_current_user( $was_user );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $member );
		}
		WC()->session->set( 'cart', $was_cart );
		WC()->session->set( \MizzeySite\Cart\CartMerge::TOGETHER, null );
		wc_clear_notices();
		// D1 to D3, D6, D8, F1: the line's state, Checkout held, the amount out of stock left out, the guest line.
		$first  = $cart->get_cart_item( $lines[0] );
		$check( isset( $first[ \MizzeySite\Cart\CartAttention::ADDED ] ) && abs( (float) $first[ \MizzeySite\Cart\CartAttention::ADDED ] - (float) $first['data']->get_price() ) < 0.005, 'D6 the price is kept when the line is added' );
		$cart->cart_contents[ $lines[0] ][ \MizzeySite\Cart\CartAttention::ADDED ] = (float) $first['data']->get_price() + 100;
		$state = \MizzeySite\Cart\CartAttention::lines( $cart, array() )[ $lines[0] ]['state'] ?? '';
		$check( \MizzeySite\Cart\CartAttention::PRICE === $state, 'D6 a price changed since the line was added is told' );
		$cart->cart_contents[ $lines[0] ][ \MizzeySite\Cart\CartAttention::ADDED ] = (float) $first['data']->get_price();
		$cart->calculate_totals();
		$out  = \MizzeySite\Theme\CartPage\contents( $cart, '', array( $lines[0] => $attention( \MizzeySite\Cart\CartAttention::OUT ) ) );
		$less = \MizzeySite\Theme\CartPage\totals( $cart )['total'] - \MizzeySite\Theme\CartPage\totals( $cart, array( $lines[0] ) )['total'];
		$check( str_contains( $out, 'mizzey-cart__line--out' ) && str_contains( $out, 'Not counted in your total' ) && str_contains( $out, 'This item is out of stock. Remove it or move it to your wishlist.' )
			&& abs( $less - ( (float) $first['line_total'] + (float) $first['line_tax'] ) ) < 0.01, 'D3 a line out of stock is said, has no stepper and is left out of the total' );
		$check( 2 === substr_count( $out, 'aria-disabled="true"' ) && str_contains( $out, 'aria-describedby="mizzey-cart-held"' ) && str_contains( $out, 'Check the marked items before you continue.' ) && ! str_contains( $out, 'No account needed' ), 'D8 Checkout is held in the summary and the bar, and says why' );
		$free = \MizzeySite\Theme\CartPage\contents( $cart, '', array( $lines[0] => $attention( \MizzeySite\Cart\CartAttention::LIMIT ) ) );
		$check( ! str_contains( $free, 'aria-disabled="true"' ) && str_contains( $free, 'You have reached the limit for this item' ) && 1 === preg_match( '#class="mizzey-stepper__button mizzey-cart__more"[^>]*disabled#', $free ), 'D1 at the limit "+" is off and Checkout is not held' );
		$check( is_user_logged_in() || 2 === substr_count( $free, 'No account needed. You can check out as a guest.' ), 'F1 a guest is told no account is needed, in the summary and the bar' );
		wc_clear_notices();
		$cart->add_to_cart( $serum->get_id(), 1 );
		$keys = array_keys( $cart->get_cart() );
		$moved = $send( $move, array( 'key' => $keys[0] ) );
		$check( 200 === $moved->get_status() && ! $cart->get_cart_item( $keys[0] ) && in_array( $rain->get_id(), Wishlist::ids(), true ), 'E2 the line moves into the guest wishlist' );
		$check( true === Wishlist::moveToCart( $rain->get_id() ) && 'Rain' === ( $cart->get_cart_item( $keys[0] )['variation']['attribute_scent'] ?? '' ), 'E2 the saved open option comes back from the wishlist' );
		$guest_list = get_page_by_path( 'wishlist' );
		$check( $guest_list && str_contains( \MizzeySite\Theme\CartPage\render(), 'href="' . esc_url( get_permalink( $guest_list ) ) . '"' ), 'E2 View wishlist leads to the guest list' );
		do_action( 'wpml_switch_language', 'ar' );
		try {
			$ar_list = get_permalink( (int) apply_filters( 'wpml_object_id', $guest_list->ID, 'page', true, 'ar' ) );
			$ar_page = t159_in( 'ar', static fn () => \MizzeySite\Theme\CartPage\render() );
		} finally {
			do_action( 'wpml_switch_language', 'en' );
		}
		$check( $ar_list !== get_permalink( $guest_list ) && str_contains( $ar_page, 'href="' . esc_url( $ar_list ) . '"' ), '5 View wishlist in Arabic leads to the Arabic guest list' );
		// 6: an option chosen on the Arabic translation goes back to the cart in English.
		do_action( 'wpml_switch_language', 'ar' );
		$attr_ar = new \WC_Product_Attribute();
		$attr_ar->set_name( 'Scent' );
		$attr_ar->set_options( array( 'أرز', 'مطر' ) );
		$attr_ar->set_visible( true );
		$attr_ar->set_variation( true );
		$candle_ar = new \WC_Product_Variable();
		$candle_ar->set_name( "{$tag} شمعة" );
		$candle_ar->set_status( 'publish' );
		$candle_ar->set_attributes( array( $attr_ar ) );
		$candle_ar->save();
		$s->track_post( $candle_ar->get_id() );
		$rain_ar = new \WC_Product_Variation();
		$rain_ar->set_parent_id( $candle_ar->get_id() );
		$rain_ar->set_attributes( array( 'scent' => '' ) );
		$rain_ar->set_regular_price( '875' );
		$rain_ar->save();
		$s->track_post( $rain_ar->get_id() );
		\WC_Product_Variable::sync( $candle_ar->get_id() );
		do_action( 'wpml_switch_language', 'en' );
		foreach ( array( 'post_product' => array( $candle, $candle_ar ), 'post_product_variation' => array( $rain, $rain_ar ) ) as $type => [ $en, $ar ] ) {
			$trid = (int) apply_filters( 'wpml_element_trid', null, $en->get_id(), $type );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $ar->get_id(), 'element_type' => $type, 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		}
		do_action( 'wpml_switch_language', 'ar' );
		try {
			$cart = t159_cart( array( array( $candle_ar->get_id(), 1, $rain_ar->get_id(), array( 'attribute_scent' => 'مطر' ) ) ) );
			$moved_ar = Wishlist::fromCart( (string) array_key_first( $cart->get_cart() ) );
		} finally {
			do_action( 'wpml_switch_language', 'en' );
		}
		$cart = t159_cart( array() );
		$check( true === $moved_ar && true === Wishlist::moveToCart( $rain->get_id() ) && 'Rain' === ( current( $cart->get_cart() )['variation']['attribute_scent'] ?? '' ), '6 an option saved in Arabic comes back in English' );
		// C6: a line lowered when the carts joined, kept by its English record, finds its Arabic line (a WPML duplicate) and
		// is named as that line is now.
		do_action( 'wpml_switch_language', 'ar' );
		try {
			$cart    = t159_cart( array( array( $candle_ar->get_id(), 1, $rain_ar->get_id(), array( 'attribute_scent' => 'مطر' ) ) ) );
			$ar_key  = (string) array_key_first( $cart->get_cart() );
			$ar_name = wp_strip_all_tags( $cart->get_cart()[ $ar_key ]['data']->get_title() );
			wc_clear_notices();
			WC()->session->set( \MizzeySite\Cart\CartMerge::LOWERED, array( $rain->get_id() => array( 'name' => "{$tag} English kept", 'line' => true ) ) );
			t159_dropped( array( 'gone' => "{$tag} Lamp" ) );
			$c6 = t159_in( 'ar', static fn () => \MizzeySite\Theme\CartPage\notices( array(), $cart ) );
		} finally {
			do_action( 'wpml_switch_language', 'en' );
			wc_clear_notices();
		}
		$check( str_contains( $c6, 'href="#mizzey-cart-' . $ar_key . '"' ) && str_contains( $c6, esc_html( $ar_name ) ) && ! str_contains( $c6, "{$tag} English kept" ), 'C6 an English lowered record finds its Arabic line and is named in Arabic' );
		$cart = t159_cart( array( array( $candle->get_id(), 2, $rain->get_id(), array( 'attribute_scent' => 'Rain' ) ), array( $serum->get_id(), 1 ) ) );
		$keys = array_keys( $cart->get_cart() );
		$check( WindowCounter::read( $session, time(), 60 )['count'] >= 5, 'FR-012 the session window counts writes (the address is 070\'s limit, t188)' );
		$unchanged = $cart->get_cart_for_session();
		foreach ( array( $session ) as $bucket ) {
			WindowCounter::write( $bucket, 999, time() + 55 );
			foreach ( array( $clear, $undo, $move, 'wc/store/v1/cart/update-item', 'wc/store/v1/cart/remove-item', 'wc/store/v1/cart/add-item' ) as $route ) {
				$response = $send( $route, array( 'id' => $extra->get_id(), 'key' => $keys[1], 'quantity' => 2, 'keys' => $keys ) );
				$check( 429 === $response->get_status() && (int) ( $response->get_headers()['Retry-After'] ?? 0 ) > 0 && $unchanged === $cart->get_cart_for_session(), "FR-012 {$route} refuses with Retry-After and no change" );
			}
			foreach ( array( 'update_cart', 'remove_item' ) as $action ) {
				wc_clear_notices();
				$_POST = $_GET = array();
				$nonce = wp_create_nonce( 'woocommerce-cart' );
				if ( 'update_cart' === $action ) {
					$_POST = array( 'woocommerce-cart-nonce' => $nonce, 'update_cart' => '1', 'cart' => array( $keys[1] => array( 'qty' => 2 ) ) );
				} else {
					$_GET = array( '_wpnonce' => $nonce, 'remove_item' => $keys[1] );
				}
				$_REQUEST = $_POST + $_GET;
				CartLimits::form();
				\WC_Form_Handler::update_cart_action();
				$said = wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
				$check( in_array( 'Please wait a minute before changing your cart again.', $said, true ) && $unchanged === $cart->get_cart_for_session(), "FR-012 no script: {$action} refused before WooCommerce with the limiter's sentence" );
				$_REQUEST = $_POST = $_GET = array();
			}
			WindowCounter::forget( $bucket );
		}

		// B2: WooCommerce's own AJAX cart writes and the wishlist's move to cart share the limit (real requests, so the
		// status and Retry-After are the ones sent; the window of the guest session they share is full).
		if ( is_local_test_site() ) {
			$loop = array();
			// A real request reads its stock from the fixture source, as the checkout link's below.
			$fixture_was = get_option( FixtureStockSource::OPTION );
			update_option( FixtureStockSource::OPTION, 'yes' );
			$first = sign_in_json( 'GET', rest_url( 'wc/store/v1/cart' ) );
			$guest = sign_in_json( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), array( 'id' => $extra->get_id(), 'quantity' => 1 ), array( 'Nonce' => sign_in_header( $first, 'nonce' ) ), $first['cookies'] );
			$wish  = (string) ( $guest['data']['extensions']['mizzey']['wishlist_nonce'] ?? '' );
			foreach ( $guest['cookies'] as $cookie ) {
				if ( preg_match( '/^wp_woocommerce_session_/', $cookie->name ) && preg_match( '/^(t_[a-zA-Z0-9]+)/', rawurldecode( (string) $cookie->value ), $m ) ) {
					$bucket          = CartLimits::key( 'session', $m[1] );
					$loop[ $bucket ] = array( 'count' => 0, 'until' => 0 );
					WindowCounter::write( $bucket, 9999, time() + 55 );
				}
			}
			$check( 1 === count( $loop ) && '' !== $wish, "B2 a guest with a cart, whose session window is full ({$guest['status']} " . ( $guest['data']['code'] ?? 'added' ) . ')' );
			try {
				$fields = array(
					'add_to_cart'      => array( 'product_id' => $extra->get_id(), 'quantity' => 1 ),
					'remove_from_cart' => array( 'cart_item_key' => md5( $tag ) ),
					'apply_coupon'     => array( 'coupon_code' => $tag ),
					'remove_coupon'    => array( 'coupon' => $tag ),
				);
				$paths = array( 'wishlist/items/{id}/cart' => array( rest_url( 'mizzey/v1/wishlist/items/' . $extra->get_id() . '/cart' ), array() ) );
				foreach ( $fields as $event => $body ) {
					$paths[ "wc-ajax={$event}" ]                       = array( add_query_arg( 'wc-ajax', $event, home_url( '/' ) ), $body );
					$paths[ "admin-ajax woocommerce_{$event}" ] = array( admin_url( 'admin-ajax.php' ), $body + array( 'action' => 'woocommerce_' . $event ) );
				}
				foreach ( $paths as $name => [ $url, $body ] ) {
					$r = wp_remote_post( $url, array( 'timeout' => 30, 'body' => $body, 'cookies' => $guest['cookies'], 'headers' => array( 'X-Mizzey-Nonce' => $wish ) ) ); // storefront-guard: exempt, cart write endpoints, not storefront pages.
					$check( 429 === wp_remote_retrieve_response_code( $r ) && (int) wp_remote_retrieve_header( $r, 'retry-after' ) > 0
						&& str_contains( (string) wp_remote_retrieve_body( $r ), 'mizzey_cart_limit' ), "B2 {$name} refuses with 429 and Retry-After" );
				}
			} finally {
				update_option( FixtureStockSource::OPTION, $fixture_was );
				foreach ( $loop as $bucket => $counter ) {
					if ( $counter['count'] && $counter['until'] > time() ) {
						WindowCounter::write( $bucket, $counter['count'], $counter['until'] );
					} else {
						WindowCounter::forget( $bucket );
					}
				}
			}
		}

		// Slice 3, codes (AC-3, FR-002, FR-012, C1 to C5). Coupons of this run only, deleted when it finishes.
		foreach ( array( $session ) as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		$code_keys = array();
		foreach ( array( 'session' => WC()->session->get_customer_id(), 'address' => $_SERVER['REMOTE_ADDR'] ) as $kind => $identity ) {
			foreach ( array( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ) as $window ) {
				$code_keys[ "{$kind}{$window}" ] = CartLimits::key( "code_{$kind}_{$window}", (string) $identity );
			}
		}
		$coupons = array();
		$s->on_finish(
			static function () use ( &$coupons, $code_keys ): void {
				foreach ( $coupons as $id ) {
					wp_delete_post( $id, true );
				}
				foreach ( $code_keys as $key ) {
					WindowCounter::forget( $key );
				}
				WC()->cart->remove_coupons();
			}
		);
		$coupon = static function ( string $name, array $props = array() ) use ( &$coupons, $tag ): string {
			$c = new \WC_Coupon();
			$c->set_code( strtolower( "{$tag}{$name}" ) );
			$c->set_props( $props + array( 'discount_type' => 'fixed_cart', 'amount' => 100 ) );
			$c->save();
			$coupons[] = $c->get_id();
			return $c->get_code();
		};
		$ok_code   = $coupon( 'ok' );
		$old_code  = $coupon( 'old', array( 'date_expires' => time() - DAY_IN_SECONDS ) );
		$item_code = $coupon( 'items', array( 'product_ids' => array( $extra->get_id() ) ) );
		$used_code = $coupon( 'used', array( 'usage_limit' => 1, 'usage_count' => 1 ) );
		$solo_code = $coupon( 'solo', array( 'individual_use' => true ) );
		$min_code  = $coupon( 'min', array( 'minimum_amount' => '700' ) );
		$apply     = static fn ( string $code, array $headers = array() ) => $send( 'wc/store/v1/cart/apply-coupon', array( 'code' => $code ), true, $headers );
		$said      = static fn ( $response ): string => (string) ( $response->get_data()['message'] ?? '' );
		$cart      = t159_cart( array( array( $serum->get_id(), 2 ) ) );
		$total     = $cart->get_total( 'edit' );
		$unchanged = static fn (): bool => $total === WC()->cart->get_total( 'edit' ) && array() === WC()->cart->get_applied_coupons();
		$drawn     = array(
			'not found'   => array( "{$tag}nothing", 'We could not find this code. Check it and try again. Your total has not changed.' ),
			'expired'     => array( $old_code, 'This code has expired. Your total has not changed.' ),
			'not here'    => array( $item_code, 'This code does not apply to the items in your cart. Your total has not changed.' ),
			'used up'     => array( $used_code, 'This code has been used the maximum number of times. Your total has not changed.' ),
		);
		foreach ( $drawn as $state => [ $code, $sentence ] ) {
			$r = $apply( $code );
			$check( 400 === $r->get_status() && 'mizzey_code_refused' === ( $r->get_data()['code'] ?? '' ) && $sentence === $said( $r ) && $unchanged(), "C3 {$state}: the Store API refuses with the drawn sentence and the total does not change ({$said( $r )})" );
		}
		t159_cart( array( array( $serum->get_id(), 1 ) ) );
		$r = $apply( $min_code );
		$check( 400 === $r->get_status() && str_starts_with( $said( $r ), 'Your order needs to reach ' ) && str_contains( $said( $r ), '700' ) && str_ends_with( $said( $r ), 'to use this code. Your total has not changed.' ) && array() === WC()->cart->get_applied_coupons(), "C3 minimum not met names the minimum ({$said( $r )})" );
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		$r = $apply( strtoupper( $ok_code ), array( 'X-Mizzey-Cart' => '1' ) );
		$html = (string) ( $r->get_data()['mizzey_page']['html'] ?? '' );
		$check( 200 === $r->get_status() && array( $ok_code ) === WC()->cart->get_applied_coupons() && str_contains( t159_text( $html ), 'Code applied' ), 'C2 a valid code applies in place and the answer carries the repainted summary' );
		$check( str_contains( $html, '<bdi dir="ltr">' . strtoupper( $ok_code ) . '</bdi>' ) && str_contains( $html, 'aria-label="Remove code ' . strtoupper( $ok_code ) . '"' ) && ! str_contains( $html, 'Have a code?' ), 'C2 the code row: the code left to right, its saving, Remove, and no "Have a code?"' );
		$check( (bool) preg_match( '~<dt>Discount, <bdi dir="ltr">' . strtoupper( $ok_code ) . '</bdi></dt><dd>.*?100~s', $html ), 'C2 the sum row "Discount, CODE" with its amount' );
		$r = $apply( $ok_code );
		$check( 400 === $r->get_status() && 'This code is already applied. Your total has not changed.' === $said( $r ), 'C3 a code applied twice says so in our words' );
		$check( 200 === $send( 'wc/store/v1/cart/remove-coupon', array( 'code' => $ok_code ) )->get_status() && array() === WC()->cart->get_applied_coupons(), 'C2 Remove takes the code off' );
		// D3 with a code: two lines, 10 percent off, one out of stock; the rows add up to the total.
		$cart = t159_cart( array( array( $serum->get_id(), 1 ), array( $extra->get_id(), 1 ) ) );
		$cart->apply_coupon( $coupon( 'tenth', array( 'discount_type' => 'percent', 'amount' => 10 ) ) );
		$cart->calculate_totals();
		$sums = \MizzeySite\Theme\CartPage\totals( $cart, array( (string) array_key_first( $cart->get_cart() ) ) );
		$rows = $sums['subtotal'] - $sums['saved'] - array_sum( $sums['codes'] ) - array_sum( array_column( $sums['offers'], 1 ) ) + ( null !== $sums['delivery'] ? $sums['delivery'] : 0.0 );
		$check( abs( $rows - $sums['total'] ) < 0.01, 'D3 with a code and a line out of stock the summary rows add up to the total (' . wp_json_encode( $sums ) . ')' );
		$cart->remove_coupons();
		// The page's stock check leaves out WooCommerce's own (its "not in stock" error), as the Store API does, and puts it back.
		// The Store API calls above ran in this process and unhook WooCommerce's check for the rest of it
		// (CartController::validate_cart); a cart page view starts with it hooked at 1, as WC_Cart adds it.
		if ( false === has_action( 'woocommerce_check_cart_items', array( WC()->cart, 'check_cart_items' ) ) ) {
			add_action( 'woocommerce_check_cart_items', array( WC()->cart, 'check_cart_items' ), 1 );
		}
		$during = 'unset';
		$spy    = static function () use ( &$during ): void {
			$during = has_action( 'woocommerce_check_cart_items', array( WC()->cart, 'check_cart_items' ) );
		};
		add_action( 'woocommerce_check_cart_items', $spy, 5 );
		\MizzeySite\Theme\CartPage\page();
		remove_action( 'woocommerce_check_cart_items', $spy, 5 );
		$check( false === $during && 1 === has_action( 'woocommerce_check_cart_items', array( WC()->cart, 'check_cart_items' ) ), 'D2 D3 WooCommerce\'s own stock error is not added beside the lines\' sentences' );
		wc_clear_notices();
		$cart = t159_cart( array( array( $serum->get_id(), 2 ) ) );
		// With combining off (the default) a new code replaces the one held (#290, BR-004); staff can turn it on, and
		// then a code held for use alone refuses the next one.
		$combine = get_option( Combination::OPTION, 'no' );
		update_option( Combination::OPTION, 'yes' );
		try {
			$check( 200 === $apply( $solo_code )->get_status(), 'C4 fixture: a code that is used alone' );
			$r = $apply( $ok_code );
			$check( 400 === $r->get_status() && 'This code cannot be used with another offer in your cart. Your total has not changed.' === $said( $r ) && array( $solo_code ) === WC()->cart->get_applied_coupons(), "C4 cannot be combined ({$said( $r )})" );
			$check( 200 === $send( 'wc/store/v1/cart/remove-coupon', array( 'code' => $solo_code ) )->get_status(), 'C4 fixture removed' );
		} finally {
			update_option( Combination::OPTION, $combine );
		}
		$errors = array(
			\WC_Coupon::E_WC_COUPON_NOT_EXIST            => 'not found',
			\WC_Coupon::E_WC_COUPON_INVALID_FILTERED     => 'not found',
			\WC_Coupon::E_WC_COUPON_EXPIRED              => 'expired',
			\WC_Coupon::E_WC_COUPON_NOT_APPLICABLE       => 'not here',
			\WC_Coupon::E_WC_COUPON_NOT_VALID_SALE_ITEMS => 'not here',
			\WC_Coupon::E_WC_COUPON_EXCLUDED_PRODUCTS    => 'not here',
			\WC_Coupon::E_WC_COUPON_EXCLUDED_CATEGORIES  => 'not here',
			\WC_Coupon::E_WC_COUPON_USAGE_LIMIT_REACHED  => 'used up',
		);
		foreach ( $errors as $number => $state ) {
			$check( $drawn[ $state ][1] === apply_filters( 'woocommerce_coupon_error', 'Raw WooCommerce text', $number, new \WC_Coupon( $ok_code ) ), "C3 WooCommerce's error {$number} reads as {$state}" );
		}
		$check( 'This code cannot be used with another offer in your cart. Your total has not changed.' === apply_filters( 'woocommerce_coupon_error', 'Raw', \WC_Coupon::E_WC_COUPON_ALREADY_APPLIED_INDIV_USE_ONLY, new \WC_Coupon( $ok_code ) ), 'C4 error 104 reads as cannot be combined' );
		$check( 'This code cannot be used.' === apply_filters( 'woocommerce_coupon_error', 'Raw', 999, null ), 'C3 an unknown error falls back to "This code cannot be used."' );
		$ar = t159_in( 'ar', static fn () => $said( $apply( "{$tag}nothing" ) ) );
		$check( 'لم نجد هذا الكود. تحقق منه وحاول مرة أخرى. لم يتغير الإجمالي.' === $ar, "K-4 the refusal in Arabic ({$ar})" );

		// B1: the promotion rules throw numbers of their own, outside WooCommerce's, and each reads as its own sentence.
		$wc_numbers = array_values( array_filter( ( new \ReflectionClass( \WC_Coupon::class ) )->getConstants(), 'is_int' ) );
		$own        = array(
			PromotionRules::E_TEMPLATE      => 'This code cannot be used.',
			PromotionRules::E_NOT_OWNER     => 'This code cannot be used.',
			PromotionRules::E_PAUSED        => 'This code is paused. Your total has not changed.',
			PromotionRules::E_NOT_YET       => 'This code is not active yet. Your total has not changed.',
			PromotionRules::E_FIRST_ORDER   => 'This code is for a first order only. Your total has not changed.',
			PromotionRules::E_ONE_PROMOTION => 'This code cannot be used with another offer in your cart. Your total has not changed.',
		);
		foreach ( $own as $number => $sentence ) {
			$got = apply_filters( 'woocommerce_coupon_error', 'Raw', $number, new \WC_Coupon( $ok_code ) );
			$check( $number > 1000 && ! in_array( $number, $wc_numbers, true ) && $sentence === $got, "B1 promotion rule {$number} has its own number and sentence ({$got})" );
		}
		$check( 7 === count( array_unique( array_merge( array_keys( $own ), array( PromotionRules::E_MIN_ITEMS ) ) ) ), 'B1 the seven promotion numbers are distinct' );
		$few_code = $coupon( 'few' );
		update_post_meta( wc_get_coupon_id_by_code( $few_code ), PromotionSettings::MIN_ITEMS, 5 );
		$r = $apply( $few_code );
		$check( 400 === $r->get_status() && 'This code needs at least 5 items in your cart. Your total has not changed.' === $said( $r ) && $unchanged(), "B1 a promotion rule refuses through the Store API with its own sentence ({$said( $r )})" );
		$brands = class_exists( \WC_Brands_Coupons::class ) ? \WC_Brands_Coupons::E_WC_COUPON_EXCLUDED_BRANDS : 301;
		$check( $drawn['not here'][1] === apply_filters( 'woocommerce_coupon_error', 'Raw', $brands, new \WC_Coupon( $ok_code ) ), 'B1 WooCommerce Brands\' 301 reads as not for these items' );

		// S3: a code taken off is said on the code row only on the cart page and its fragment; classic checkout keeps a message.
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		WC()->cart->apply_coupon( $min_code );
		WC()->cart->set_quantity( (string) array_key_first( WC()->cart->get_cart() ), 1 );
		wc_clear_notices();
		WC()->cart->check_cart_coupons();
		$notes = array_filter( wp_list_pluck( wc_get_notices( 'error' ), 'notice' ), static fn ( $n ): bool => str_contains( (string) $n, 'was removed' ) );
		$check( array() === WC()->cart->get_applied_coupons() && 1 === count( $notes ), 'S3 outside the cart page (classic checkout) a code taken off still refuses with a message' );
		CartChanges::droppedNote();
		wc_clear_notices();
		add_filter( 'woocommerce_is_cart', '__return_true' );
		try {
			$blank = (string) apply_filters( 'woocommerce_coupon_error', 'Raw', \WC_Coupon::E_WC_COUPON_INVALID_REMOVED, new \WC_Coupon( $ok_code ) );
		} finally {
			remove_filter( 'woocommerce_is_cart', '__return_true' );
		}
		$check( '' === $blank, 'S3 on the cart page the removal notice is left to the code row' );
		t159_cart( array( array( $serum->get_id(), 2 ) ) );

		// Nit: staff applying a code to an order in wp-admin see WooCommerce's words, not the cart's.
		require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
		require_once ABSPATH . 'wp-admin/includes/screen.php';
		\WP_Screen::get( 'edit-shop_order' )->set_current_screen();
		try {
			$raw = apply_filters( 'woocommerce_coupon_error', 'Raw', \WC_Coupon::E_WC_COUPON_EXPIRED, new \WC_Coupon( $old_code ) );
		} finally {
			$GLOBALS['current_screen'] = null;
		}
		$check( 'Raw' === $raw, "Nit wp-admin keeps WooCommerce's coupon words ({$raw})" );

		// The edge case: a code that stops applying after a quantity change is reported on the code row.
		$check( 200 === $apply( $min_code )->get_status(), 'Edge fixture: the minimum is met with two' );
		$key  = (string) array_key_first( WC()->cart->get_cart() );
		// An item the same change drops is said in its answer, and not again.
		t159_dropped( array( 'changed' => "{$tag} Mug" ) );
		$r    = $send( 'wc/store/v1/cart/update-item', array( 'key' => $key, 'quantity' => 1 ), true, array( 'X-Mizzey-Cart' => '1' ) );
		// Without the bidi isolates that keep the code and the amount left to right in Arabic.
		$text = (string) preg_replace( '/[\x{2066}-\x{2069}]/u', '', t159_text( (string) ( $r->get_data()['mizzey_page']['html'] ?? '' ) ) );
		$check( 200 === $r->get_status() && array() === WC()->cart->get_applied_coupons() && str_contains( $text, strtoupper( $min_code ) . ' was removed because your order is now below' ) && str_contains( $text, '700' ), "Edge a code that stops applying is reported on the code row ({$text})" );
		$check( str_contains( $text, "{$tag} Mug changed since you added it and was removed from your cart." ) && null === WC()->session->get( \MizzeySite\Cart\CartAttention::DROPPED ), 'D4 an item dropped while the cart is open is said in the answer to the change' );
		$text = t159_text( t159_in( 'en_US', static fn () => page() ) );
		$check( ! str_contains( $text, 'was removed because' ), 'Edge the note is said once' );

		// C1 and the no-script form; C5 an automatic offer beside "Have a code?"; Arabic.
		$cart = t159_cart( array( array( $serum->get_id(), 2 ) ) );
		$html = t159_in( 'en_US', static fn () => page() );
		$check( str_contains( $html, 'aria-expanded="false"' ) && str_contains( t159_text( $html ), 'Have a code?' ) && str_contains( $html, 'name="coupon_code"' ) && str_contains( $html, 'name="apply_coupon"' ) && str_contains( $html, 'name="woocommerce-cart-nonce"' ), 'C1 "Have a code?" with the field as a plain form WooCommerce handles' );
		// C5: the store's automatic promotion (PROMO-11), named in its description.
		$auto_code = $coupon( 'auto', array( 'amount' => 150, 'description' => 'Welcome offer' ) );
		update_post_meta( wc_get_coupon_id_by_code( $auto_code ), PromotionSettings::AUTOMATIC, 'yes' );
		AutomaticPromotions::forget();
		try {
			t159_cart( array( array( $serum->get_id(), 2 ) ) );
			$html = t159_in( 'en_US', static fn () => page() );
		} finally {
			WC()->cart->remove_coupons();
			delete_post_meta( wc_get_coupon_id_by_code( $auto_code ), PromotionSettings::AUTOMATIC );
			AutomaticPromotions::forget();
		}
		// S4 (owner): the row says "Offer" in the shopper's language, never the description staff wrote in one language.
		$check( (bool) preg_match( '~<dt>Offer</dt><dd>.*?150~s', $html ) && ! str_contains( $html, 'Welcome offer' ) && str_contains( t159_text( $html ), 'Have a code?' ) && ! str_contains( $html, 'mizzey-cart__code-chip' ), 'C5 an automatic offer has its own row, named "Offer", and "Have a code?" stays' );
		// Nit: a free-delivery code that takes nothing off shows its code row without an amount, never "-EGP 0.00".
		$free_code = $coupon( 'free', array( 'amount' => 0, 'free_shipping' => true ) );
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		WC()->cart->apply_coupon( $free_code );
		wc_clear_notices();
		$html = t159_in( 'en_US', static fn () => page() );
		WC()->cart->remove_coupons();
		$chip = preg_match( '~<span class="mizzey-cart__code-text"[^>]*>(.*?)</span><a~s', $html, $m ) ? t159_text( $m[1] ) : '';
		$check( strtoupper( $free_code ) === $chip && ! preg_match( '~<dt>Discount, ~', $html ), "Nit a code that takes nothing off shows the code alone ({$chip})" );
		// Nit: with combining on, the field stays available after one code is applied.
		$combine = get_option( Combination::OPTION, 'no' );
		update_option( Combination::OPTION, 'yes' );
		try {
			t159_cart( array( array( $serum->get_id(), 2 ) ) );
			WC()->cart->apply_coupon( $ok_code );
			wc_clear_notices();
			$html = t159_in( 'en_US', static fn () => page() );
		} finally {
			update_option( Combination::OPTION, $combine );
			WC()->cart->remove_coupons();
		}
		$check( str_contains( $html, 'mizzey-cart__code-chip' ) && str_contains( t159_text( $html ), 'Have a code?' ) && str_contains( $html, 'name="coupon_code"' ), 'Nit with combining on, "Have a code?" stays beside the applied code' );
		$html = t159_in( 'en_US', static fn () => page() );
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		WC()->cart->apply_coupon( $ok_code );
		wc_clear_notices();
		$ar = t159_in( 'ar', static fn () => page() );
		$check( str_contains( t159_text( $ar ), 'تم تطبيق الكود' ) && str_contains( $ar, '<bdi dir="ltr">' . strtoupper( $ok_code ) . '</bdi>' ) && str_contains( $ar, 'الخصم، <bdi dir="ltr">' ), 'K-2 Arabic: the code row and its sum row keep the code left to right' );
		WC()->cart->remove_coupons();

		// FR-012: failed code attempts have their own tighter windows, on every path.
		foreach ( array_merge( $code_keys, array( $session ) ) as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		for ( $i = 0; $i < 10; $i++ ) {
			$apply( "{$tag}wrong{$i}" );
		}
		$check( 10 === WindowCounter::read( $code_keys[ 'session' . MINUTE_IN_SECONDS ], time(), MINUTE_IN_SECONDS )['count'] && 10 === WindowCounter::read( $code_keys[ 'address' . HOUR_IN_SECONDS ], time(), HOUR_IN_SECONDS )['count'], 'FR-012 each failed attempt counts once in the session and address windows' );
		foreach ( array( "{$tag}wrong", $ok_code ) as $code ) {
			$r = $apply( $code );
			$check( 429 === $r->get_status() && (int) ( $r->get_headers()['Retry-After'] ?? 0 ) > 0 && 'Please wait a minute before changing your cart again.' === $said( $r ) && array() === WC()->cart->get_applied_coupons(), "FR-012 the 11th code attempt is refused with 429 and Retry-After ({$code})" );
		}
		$check( 200 === $send( 'wc/store/v1/cart/update-item', array( 'key' => (string) array_key_first( WC()->cart->get_cart() ), 'quantity' => 1 ) )->get_status(), 'FR-012 the code windows do not hold other cart changes' );
		foreach ( $code_keys as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		$form = static function ( string $code ): array {
			wc_clear_notices();
			$_POST    = array( 'woocommerce-cart-nonce' => wp_create_nonce( 'woocommerce-cart' ), 'apply_coupon' => '1', 'coupon_code' => $code );
			$_REQUEST = $_POST;
			CartLimits::form();
			\WC_Form_Handler::update_cart_action();
			$_REQUEST = $_POST = array();
			return wp_list_pluck( wc_get_notices( 'error' ), 'notice' );
		};
		$notes = $form( "{$tag}nothing" );
		$check( in_array( $drawn['not found'][1], $notes, true ) && 1 === WindowCounter::read( $code_keys[ 'address' . MINUTE_IN_SECONDS ], time(), MINUTE_IN_SECONDS )['count'], 'FR-012 no script: a failed code says our sentence and counts once' );
		WindowCounter::write( $code_keys[ 'session' . MINUTE_IN_SECONDS ], 99, time() + 55 );
		$notes = $form( $ok_code );
		$check( in_array( 'Please wait a minute before changing your cart again.', $notes, true ) && array() === WC()->cart->get_applied_coupons(), 'FR-012 no script: over the code window, the form is refused before WooCommerce' );
		WindowCounter::forget( $code_keys[ 'session' . MINUTE_IN_SECONDS ] );
		wc_clear_notices();

		// B3: the code is never re-derived, so a code wrapped in markup counts on the form and the AJAX paths too.
		$counted = static fn (): int => WindowCounter::read( $code_keys[ 'session' . MINUTE_IN_SECONDS ], time(), MINUTE_IN_SECONDS )['count'];
		foreach ( array_merge( $code_keys, array( $session ) ) as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		$form( '<script>GUESS</script>' );
		$check( 1 === $counted(), 'B3 no script: a code wrapped in <script> counts once' );
		$ajax = static function ( string $code ): void {
			$_POST    = array( 'coupon_code' => $code, 'security' => wp_create_nonce( 'apply-coupon' ) );
			$_REQUEST = $_POST;
			$stop     = static fn () => static function (): void {
				throw new \RuntimeException( 'died' );
			};
			add_filter( 'wp_die_handler', $stop );
			add_filter( 'wp_die_ajax_handler', $stop );
			ob_start();
			try {
				do_action( 'wc_ajax_apply_coupon' );
			} catch ( \RuntimeException $e ) {
				// WooCommerce's handler ends with wp_die().
			} finally {
				ob_end_clean();
				remove_filter( 'wp_die_handler', $stop );
				remove_filter( 'wp_die_ajax_handler', $stop );
				$_REQUEST = $_POST = array();
				wc_clear_notices();
			}
		};
		$ajax( '<script>GUESS</script>' );
		$check( 2 === $counted(), 'B3 AJAX: a code wrapped in <script> counts once' );
		$ajax( $ok_code );
		$check( 2 === $counted() && array( $ok_code ) === WC()->cart->get_applied_coupons(), 'B3 AJAX: a code that applies gives its attempt back' );
		WC()->cart->remove_coupons();

		// S5 (owner): only not found, expired, used up, not for these items and invalid count as failed codes.
		foreach ( $code_keys as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		t159_cart( array( array( $serum->get_id(), 1 ) ) );
		$apply( $min_code );
		$apply( $few_code );
		$check( 0 === $counted(), 'S5 a minimum not met and a promotion rule are not failed codes' );
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		$apply( $ok_code );
		$apply( $ok_code );
		$check( 0 === $counted() && array( $ok_code ) === WC()->cart->get_applied_coupons(), 'S5 an applied code and "already applied" are not failed codes' );
		WC()->cart->remove_coupons();
		foreach ( array( $old_code, $used_code, $item_code, "{$tag}nothing" ) as $code ) {
			$apply( $code );
		}
		$check( 4 === $counted(), 'S5 expired, used up, not for these items and not found each count once' );

		// S2: a refusal that is not about the code (no nonce) keeps its own answer and does not count.
		$r = $send( 'wc/store/v1/cart/apply-coupon', array( 'code' => "{$tag}nothing" ), false );
		$check( in_array( $r->get_status(), array( 401, 403 ), true ) && 'mizzey_code_refused' !== ( $r->get_data()['code'] ?? '' ) && 4 === $counted(), "S2 a nonce failure is not reworded and not counted ({$r->get_status()})" );

		// B2: every coupon route is counted and reworded, so none tells a real code from a wrong one.
		$remove  = static fn ( string $code ) => $send( 'wc/store/v1/cart/remove-coupon', array( 'code' => $code ) );
		$unknown = $remove( "{$tag}nothing" );
		$real    = $remove( $ok_code );
		$check( 400 === $unknown->get_status() && 400 === $real->get_status() && 'mizzey_code_refused' === ( $real->get_data()['code'] ?? '' ) && $drawn['not found'][1] === $said( $unknown ) && $said( $unknown ) === $said( $real ), "B2 remove-coupon answers an unknown code and a real code not in the cart alike ({$said( $real )})" );
		$check( 6 === $counted(), 'B2 remove-coupon with a code not in the cart counts' );
		WC()->cart->apply_coupon( $ok_code );
		$check( 200 === $remove( $ok_code )->get_status() && 6 === $counted(), 'B2 removing an applied code does not count' );
		$r = $send( 'wc/store/v1/cart/coupons', array( 'code' => "{$tag}nothing" ) );
		$check( 400 === $r->get_status() && $drawn['not found'][1] === $said( $r ) && 7 === $counted(), "B2 POST cart/coupons is reworded and counted ({$r->get_status()} {$said( $r )})" );
		$r = $send( 'wc/store/v1/cart/coupons', array( 'code' => $ok_code ) );
		$check( 201 === $r->get_status() && array( $ok_code ) === WC()->cart->get_applied_coupons() && 7 === $counted(), 'B2 POST cart/coupons applies a real code without counting it' );
		WC()->cart->remove_coupons();
		WindowCounter::write( $code_keys[ 'session' . MINUTE_IN_SECONDS ], CartLimits::CODE_MINUTE, time() + 55 );
		foreach ( array( "{$tag}nothing", $ok_code ) as $code ) {
			$r = $remove( $code );
			$check( 429 === $r->get_status() && (int) ( $r->get_headers()['Retry-After'] ?? 0 ) > 0, "B2 over the code window remove-coupon with a code not in the cart answers 429 ({$code})" );
			$r = $send( 'wc/store/v1/cart/coupons', array( 'code' => $code ) );
			$check( 429 === $r->get_status(), "B2 over the code window POST cart/coupons answers 429 ({$code})" );
		}
		WC()->cart->apply_coupon( $ok_code );
		$check( 200 === $remove( $ok_code )->get_status() && array() === WC()->cart->get_applied_coupons(), 'B2 over the code window an applied code can still be removed' );

		// Batch: WordPress validates every sub-request before any filter runs, so the code's existence check is gone
		// from the coupon routes, and a batch is charged as one change and never answers for a code.
		foreach ( array_merge( $code_keys, array( $session ) ) as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		$validates = static function ( string $code ): bool {
			foreach ( rest_get_server()->get_routes()['/wc/store/v1/cart/coupons'] ?? array() as $handler ) {
				if ( ! empty( $handler['methods']['POST'] ) ) {
					$r = new \WP_REST_Request( 'POST', '/wc/store/v1/cart/coupons' );
					$r->set_body_params( array( 'code' => $code ) );
					$r->set_attributes( $handler );
					return true === $r->has_valid_params();
				}
			}
			return false;
		};
		$check( $validates( $ok_code ) && $validates( "{$tag}nothing" ), 'Batch: validating POST cart/coupons never tests that a code exists' );
		$batch = static function ( string $route, array $codes ) use ( $send ) {
			$requests = array();
			foreach ( $codes as $code ) {
				$requests[] = array( 'method' => 'POST', 'path' => '/wc/store/v1/cart/coupons', 'body' => array( 'code' => $code ) );
			}
			return $send( $route, array( 'validation' => 'require-all-validate', 'requests' => $requests ) );
		};
		$real_codes  = array_slice( array_merge( ...array_fill( 0, 4, array( $ok_code, $old_code, $item_code, $used_code, $solo_code, $min_code, $few_code ) ) ), 0, 25 );
		$wrong_codes = array_map( static fn ( int $i ): string => "{$tag}guess{$i}", range( 1, 25 ) );
		$cart_count  = static fn (): int => WindowCounter::read( $session, time(), MINUTE_IN_SECONDS )['count'];
		foreach ( array( 'wc/store/v1/batch', 'batch/v1' ) as $i => $route ) {
			$real  = $batch( $route, $real_codes );
			$wrong = $batch( $route, $wrong_codes );
			$check( 400 === $real->get_status() && 'mizzey_code_refused' === ( $real->get_data()['code'] ?? '' ) && $real->get_status() === $wrong->get_status() && $real->get_data() === $wrong->get_data() && ! isset( $real->get_data()['responses'] ),
				"Batch {$route}: 25 codes in require-all-validate reveal nothing, real and wrong answer alike ({$real->get_status()} {$said( $real )})" );
			$check( 2 * ( $i + 1 ) === $cart_count() && 0 === $counted() && array() === WC()->cart->get_applied_coupons(), "Batch {$route}: each batch is charged once as a cart change and applies nothing ({$cart_count()})" );
		}
		$r = $send( 'wc/store/v1/batch', array( 'requests' => array( array( 'method' => 'POST', 'path' => '/wc/store/v1/cart/update-item', 'headers' => array( 'Nonce' => wp_create_nonce( 'wc_store_api' ) ), 'body' => array( 'key' => (string) array_key_first( WC()->cart->get_cart() ), 'quantity' => 2 ) ) ) ) );
		$check( 207 === $r->get_status() && 200 === ( $r->get_data()['responses'][0]['status'] ?? 0 ) && 6 === $cart_count(), "Batch: a batch without a code still runs, charged as the batch and its change ({$r->get_status()} {$cart_count()})" );
		WindowCounter::write( $session, 60, time() + 55 );
		foreach ( array( 'wc/store/v1/batch', 'batch/v1' ) as $route ) {
			$r = $batch( $route, $wrong_codes );
			$check( 429 === $r->get_status() && (int) ( $r->get_headers()['Retry-After'] ?? 0 ) > 0, "Batch {$route}: over the cart window the batch is refused with 429 ({$r->get_status()})" );
		}
		WindowCounter::forget( $session );
		// The block editor's own batches (widgets, menus) carry no store request: neither charged nor refused, even when
		// a path names a coupon.
		WindowCounter::forget( $session );
		$editor = $send( 'batch/v1', array( 'requests' => array( array( 'method' => 'POST', 'path' => '/wp/v2/coupon-notes', 'body' => array( 'title' => 'x' ) ), array( 'method' => 'POST', 'path' => '/wp/v2/widgets', 'body' => array( 'id_base' => 'block' ) ) ) ) );
		$check( 207 === $editor->get_status() && isset( $editor->get_data()['responses'] ) && 0 === $cart_count() && 0 === WindowCounter::read( $session, time(), MINUTE_IN_SECONDS )['count'],
			"Batch batch/v1 with only wp/v2 requests is untouched: answered by WordPress, no cart window charged ({$editor->get_status()} {$cart_count()})" );

		// The failed-code refund belongs to the tried code: a held code refused while the cart is recalculated
		// (classic checkout's update totals beside apply_coupon) does not give the guess back before it is judged.
		foreach ( $code_keys as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		t159_cart( array( array( $serum->get_id(), 2 ) ) );
		WC()->cart->apply_coupon( $min_code );
		$held = array( $min_code ) === WC()->cart->get_applied_coupons();
		WC()->cart->set_quantity( (string) array_key_first( WC()->cart->get_cart() ), 1 );
		wc_clear_notices();
		$_POST    = array( 'woocommerce-cart-nonce' => wp_create_nonce( 'woocommerce-cart' ), 'apply_coupon' => '1', 'coupon_code' => "{$tag}guess", 'woocommerce_checkout_update_totals' => '1' );
		$_REQUEST = $_POST;
		CartLimits::form();
		WC()->cart->check_cart_coupons();
		\WC_Form_Handler::update_cart_action();
		$_REQUEST = $_POST = array();
		wc_clear_notices();
		$check( $held && array() === WC()->cart->get_applied_coupons() && 1 === $counted(), "Refund: a held code dropped by a recalculation does not give back the guess's attempt ({$counted()})" );
		WC()->cart->remove_coupons();

		// With combining on, "cannot be combined" on the no-script form and AJAX gives the attempt back, as the Store API
		// does, though WooCommerce raises it on the held code rather than on the code refused: a held offer kept from
		// stepping aside (the automatic flag skips the old first-refusal rule), and a shopper's own individual-use code.
		$combine   = get_option( Combination::OPTION, 'no' );
		$solo_auto = $coupon( 'soloauto', array( 'amount' => 50, 'individual_use' => true ) );
		$stays     = static fn ( $allow, $applying, $held ) => $held instanceof \WC_Coupon && $solo_auto === wc_format_coupon_code( $held->get_code() ) ? false : $allow;
		$combined  = 'This code cannot be used with another offer in your cart. Your total has not changed.';
		update_option( Combination::OPTION, 'yes' );
		update_post_meta( wc_get_coupon_id_by_code( $solo_auto ), PromotionSettings::AUTOMATIC, 'yes' );
		AutomaticPromotions::forget();
		add_filter( 'woocommerce_apply_with_individual_use_coupon', $stays, 15, 3 );
		try {
			foreach ( array( 'a held automatic offer' => $solo_auto, 'a held individual-use code' => $solo_code ) as $case => $held_code ) {
				foreach ( $code_keys as $bucket ) {
					WindowCounter::forget( $bucket );
				}
				t159_cart( array( array( $serum->get_id(), 2 ) ) );
				if ( $solo_code === $held_code ) {
					WC()->cart->remove_coupons();
					WC()->cart->apply_coupon( $solo_code );
				}
				$held  = array( $held_code ) === WC()->cart->get_applied_coupons();
				$notes = $form( $ok_code );
				$check( $held && in_array( $combined, $notes, true ) && 0 === $counted() && array( $held_code ) === WC()->cart->get_applied_coupons(), "Refund: no script, cannot be combined with {$case} gives the attempt back ({$counted()} " . implode( ' | ', $notes ) . ')' );
				$ajax( $ok_code );
				$check( 0 === $counted() && array( $held_code ) === WC()->cart->get_applied_coupons(), "Refund: AJAX, cannot be combined with {$case} gives the attempt back ({$counted()})" );
				$ajax( "{$tag}nothing" );
				$check( 1 === $counted(), "Refund: beside {$case} a wrong code still counts" );
			}
		} finally {
			remove_filter( 'woocommerce_apply_with_individual_use_coupon', $stays, 15 );
			WC()->cart->remove_coupons();
			delete_post_meta( wc_get_coupon_id_by_code( $solo_auto ), PromotionSettings::AUTOMATIC );
			update_option( Combination::OPTION, $combine );
			AutomaticPromotions::forget();
		}

		// S5 (owner): a wait longer than a minute says "Please try again later.", in both languages.
		WindowCounter::forget( $code_keys[ 'session' . MINUTE_IN_SECONDS ] );
		WindowCounter::write( $code_keys[ 'session' . HOUR_IN_SECONDS ], CartLimits::CODE_HOUR, time() + 1800 );
		$r = $apply( $ok_code );
		$check( 429 === $r->get_status() && (int) ( $r->get_headers()['Retry-After'] ?? 0 ) > 60 && 'Please try again later.' === $said( $r ), "S5 over the hour window: Please try again later. ({$said( $r )})" );
		$ar = t159_in( 'ar', static fn () => $said( $apply( $ok_code ) ) );
		$check( 'يُرجى المحاولة مرة أخرى لاحقًا.' === $ar, "S5 the later sentence in Arabic ({$ar})" );
		foreach ( array_merge( $code_keys, array( $session ) ) as $bucket ) {
			WindowCounter::forget( $bucket );
		}
		if ( is_local_test_site() ) {
			$loop = array();
			foreach ( array( '127.0.0.1', '::1' ) as $address ) {
				$bucket          = CartLimits::key( 'code_address_' . MINUTE_IN_SECONDS, $address );
				$loop[ $bucket ] = WindowCounter::read( $bucket, time(), MINUTE_IN_SECONDS );
				WindowCounter::write( $bucket, 99, time() + 55 );
			}
			try {
				foreach ( array( 'wc-ajax=apply_coupon' => array( add_query_arg( 'wc-ajax', 'apply_coupon', home_url( '/' ) ), array( 'coupon_code' => $ok_code ) ), 'admin-ajax woocommerce_apply_coupon' => array( admin_url( 'admin-ajax.php' ), array( 'coupon_code' => $ok_code, 'action' => 'woocommerce_apply_coupon' ) ) ) as $name => [ $url, $body ] ) {
					$r = wp_remote_post( $url, array( 'timeout' => 30, 'body' => $body ) ); // storefront-guard: exempt, cart write endpoints, not storefront pages.
					$check( 429 === wp_remote_retrieve_response_code( $r ) && (int) wp_remote_retrieve_header( $r, 'retry-after' ) > 0 && str_contains( (string) wp_remote_retrieve_body( $r ), 'mizzey_cart_limit' ), "FR-012 {$name} over the code window refuses with 429 and Retry-After" );
				}
			} finally {
				foreach ( $loop as $bucket => $counter ) {
					if ( $counter['count'] && $counter['until'] > time() ) {
						WindowCounter::write( $bucket, $counter['count'], $counter['until'] );
					} else {
						WindowCounter::forget( $bucket );
					}
				}
			}
		}

		// WooCommerce's shareable checkout link applies ?coupon= on template_redirect: charged and settled as the form is.
		$check( false !== has_action( 'template_redirect', array( CartLimits::class, 'checkoutLink' ) ) && has_action( 'template_redirect', array( CartLimits::class, 'checkoutLink' ) ) < 10, 'Checkout link: the code check runs before WooCommerce serves the link' );
		if ( is_local_test_site() ) {
			$loop = array();
			foreach ( array( '127.0.0.1', '::1' ) as $address ) {
				foreach ( array( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ) as $length ) {
					$bucket          = CartLimits::key( "code_address_{$length}", $address );
					$loop[ $bucket ] = array( $length, WindowCounter::read( $bucket, time(), $length ) );
					WindowCounter::forget( $bucket );
				}
			}
			$fixture_was = get_option( FixtureStockSource::OPTION );
			update_option( FixtureStockSource::OPTION, 'yes' );
			$link = static function ( string $code, bool $pretty = false ) use ( $serum ) {
				$args = array( 'products' => $serum->get_id() . ':1', 'coupon' => $code );
				$url  = $pretty ? add_query_arg( $args, home_url( '/checkout-link/' ) ) : add_query_arg( array( 'checkout-link' => 'true' ) + $args, home_url( '/' ) );
				return wp_remote_get( $url, array( 'timeout' => 30, 'redirection' => 0 ) ); // storefront-guard: exempt, the checkout link applies a code.
			};
			$link_count = static function () use ( $loop ): int {
				$sum = 0;
				foreach ( $loop as $bucket => [ $length ] ) {
					$sum += MINUTE_IN_SECONDS === $length ? WindowCounter::read( $bucket, time(), $length )['count'] : 0;
				}
				return $sum;
			};
			$guests = array();
			$link_cart = static function ( $r ) use ( &$guests ): array {
				parse_str( (string) wp_parse_url( (string) wp_remote_retrieve_header( $r, 'location' ), PHP_URL_QUERY ), $query );
				$token = (string) ( $query['session'] ?? '' );
				if ( '' === $token ) {
					return array();
				}
				$guests[] = (string) ( \Automattic\WooCommerce\StoreApi\Utilities\CartTokenUtils::get_cart_token_payload( $token )['user_id'] ?? '' );
				$cart = json_decode( (string) wp_remote_retrieve_body( wp_remote_get( rest_url( 'wc/store/v1/cart' ), array( 'timeout' => 30, 'headers' => array( 'Cart-Token' => $token ) ) ) ), true ); // storefront-guard: exempt, reads the link's cart.
				return wp_list_pluck( (array) ( $cart['coupons'] ?? array() ), 'code' );
			};
			try {
				foreach ( array( false, true, false ) as $i => $pretty ) {
					$r = $link( "{$tag}linkguess{$i}", $pretty );
					$link_cart( $r );
				}
				$wrong_counted = $link_count();
				$check( 3 === $wrong_counted && 302 === wp_remote_retrieve_response_code( $r ), "Checkout link: each wrong code counts once in the address window, pretty and plain links alike ({$wrong_counted})" );
				$r       = $link( strtoupper( $ok_code ) );
				$applied = $link_cart( $r );
				$check( 3 === $link_count() && in_array( $ok_code, $applied, true ), 'Checkout link: a right code still applies and gives its attempt back (' . $link_count() . ' ' . implode( ',', $applied ) . ')' );
				$r = $link( $min_code );
				$link_cart( $r );
				$check( 3 === $link_count(), 'Checkout link: a code refused for its minimum gives its attempt back (' . $link_count() . ')' );
				foreach ( $loop as $bucket => [ $length ] ) {
					if ( MINUTE_IN_SECONDS === $length ) {
						WindowCounter::write( $bucket, CartLimits::CODE_MINUTE, time() + 55 );
					}
				}
				$r     = $link( strtoupper( $ok_code ) );
				$held  = wp_remote_retrieve_response_code( $r );
				$jar   = wp_remote_retrieve_cookies( $r );
				foreach ( $jar as $cookie ) {
					if ( str_starts_with( $cookie->name, 'wp_woocommerce_session_' ) && preg_match( '/^(t_[a-zA-Z0-9]+)/', rawurldecode( (string) $cookie->value ), $m ) ) {
						$guests[] = $m[1];
					}
				}
				$to    = (string) wp_remote_retrieve_header( $r, 'location' );
				$shown = (string) wp_remote_retrieve_body( wp_remote_get( wc_get_cart_url(), array( 'timeout' => 30, 'cookies' => $jar ) ) ); // storefront-guard: exempt, one sentence is read, not the page's drawing.
				$mine  = json_decode( (string) wp_remote_retrieve_body( wp_remote_get( rest_url( 'wc/store/v1/cart' ), array( 'timeout' => 30, 'cookies' => $jar ) ) ), true ); // storefront-guard: exempt, reads the link's cart.
				$check( 302 === $held && wc_get_cart_url() === $to && str_contains( $shown, 'Please wait a minute before changing your cart again.' ) && array() === ( $mine['coupons'] ?? null ) && array() === ( $mine['items'] ?? null ),
					"Checkout link: over the code window the shopper goes to the cart, which says to wait, and nothing is added or applied ({$held} {$to})" );
			} finally {
				update_option( FixtureStockSource::OPTION, $fixture_was );
				foreach ( array_filter( $guests ) as $guest ) {
					WC()->session->delete_session( $guest );
					foreach ( array( 'session', 'code_session_' . MINUTE_IN_SECONDS, 'code_session_' . HOUR_IN_SECONDS ) as $kind ) {
						WindowCounter::forget( CartLimits::key( $kind, $guest ) );
					}
				}
				foreach ( $loop as $bucket => [ $length, $counter ] ) {
					if ( $counter['count'] && $counter['until'] > time() ) {
						WindowCounter::write( $bucket, $counter['count'], $counter['until'] );
					} else {
						WindowCounter::forget( $bucket );
					}
				}
			}
		}

		// FR-008: the list's admin screen, for staff only, saved with its nonce.
		$check( has_action( 'admin_post_' . PopularNow::ACTION ) && has_action( 'admin_menu' ), 'FR-008 the list has its admin screen and save action' );
		$check( array( $extra->get_id() ) === PopularNow::clean( array( (string) $extra->get_id(), '0', 'x', (string) $extra->get_id(), '999999999' ) ), 'FR-008 a saved list keeps real products once each' );

		// FR-009 in Arabic: staff set the related products on the original only; the Arabic cart shows their translations.
		global $sitepress;
		$pair = static function ( \WC_Product $en, string $ar_name ) use ( $s ): int {
			do_action( 'wpml_switch_language', 'ar' );
			$ar = $s->simple_product( $ar_name, $en->get_regular_price(), null );
			do_action( 'wpml_switch_language', 'en' );
			$trid = (int) apply_filters( 'wpml_element_trid', null, $en->get_id(), 'post_product' );
			do_action( 'wpml_set_element_language_details', array( 'element_id' => $ar->get_id(), 'element_type' => 'post_product', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
			return $ar->get_id();
		};
		$wick    = $s->simple_product( "{$tag} Wick", '200', null );
		$oil     = $s->simple_product( "{$tag} Oil", '90', null );
		$wick->set_upsell_ids( array( $oil->get_id() ) );
		$wick->save();
		$wick_ar = $pair( $wick, "{$tag} فتيل" );
		$oil_ar  = $pair( $oil, "{$tag} زيت" );
		$check( array() === wc_get_product( $wick_ar )->get_upsell_ids() && $wick->get_id() === (int) apply_filters( 'wpml_object_id', $wick_ar, 'product', false, 'en' ), 'FR-009 the fixture: an Arabic translation with no related products of its own' );
		do_action( 'wpml_switch_language', 'ar' );
		try {
			t159_cart( array( array( $wick_ar, 1 ) ) );
			$ar = t159_text( t159_in( 'ar', static fn () => page() ) );
		} finally {
			do_action( 'wpml_switch_language', 'en' );
		}
		$check( str_contains( $ar, 'أضف إلى طلبك' ) && str_contains( $ar, "{$tag} زيت" ) && ! str_contains( $ar, "{$tag} Oil" ), 'FR-009 the Arabic cart suggests the Arabic translation of the original\'s related product' );

		// FR-008: the list keeps originals, once each: a translation stands for its original.
		$check( array( $wick->get_id(), $oil->get_id() ) === PopularNow::clean( array( $wick_ar, (string) $wick->get_id(), $oil_ar ) ), 'FR-008 a translation saved in the list is kept as its original, once' );

		// FR-008: only staff save the list, and only with the screen's nonce.
		require_once ABSPATH . 'wp-admin/includes/user.php';
		$users = array();
		$s->on_finish(
			static function () use ( &$users ): void {
				foreach ( $users as $id ) {
					wp_delete_user( $id );
				}
			}
		);
		$user = static function ( string $role ) use ( &$users, $tag ): int {
			$id      = (int) wp_insert_user( array( 'user_login' => strtolower( "{$tag}-{$role}" ), 'user_pass' => wp_generate_password(), 'user_email' => strtolower( "{$tag}-{$role}@example.com" ), 'role' => $role ) );
			$users[] = $id;
			return $id;
		};
		$was_user = get_current_user_id();
		$s->on_finish( static fn () => wp_set_current_user( $was_user ) );
		$refused = static function ( callable $work ): bool {
			$stop = static fn () => static function (): void {
				throw new \RuntimeException( 'died' );
			};
			add_filter( 'wp_die_handler', $stop );
			try {
				ob_start();
				$work();
				return false;
			} catch ( \RuntimeException $e ) {
				return true;
			} finally {
				ob_end_clean();
				remove_filter( 'wp_die_handler', $stop );
			}
		};
		$sent = static function ( array $ids, string $nonce ): ?string {
			$_POST    = array( 'mizzey_popular_now' => $ids, '_wpnonce' => $nonce );
			$_REQUEST = $_POST;
			$to       = null;
			$catch    = static function ( $location ) use ( &$to ) {
				$to = (string) $location;
				throw new T159Redirected( 'redirected' );
			};
			add_filter( 'wp_redirect', $catch, 999 );
			try {
				PopularNow::save();
			} catch ( T159Redirected $e ) {
				// The redirect, caught before its exit.
			} finally {
				remove_filter( 'wp_redirect', $catch, 999 );
				$_POST    = array();
				$_REQUEST = array();
			}
			return $to;
		};
		PopularNow::store( array( $pick_a->get_id() ) );
		foreach ( array( 'customer', 'editor' ) as $role ) {
			wp_set_current_user( $user( $role ) );
			if ( 'customer' === $role ) {
				$check( str_contains( \MizzeySite\Theme\CartPage\render(), '/my-account/wishlist/' ), 'E2 View wishlist opens the signed-in account list' );
				$cart = t159_cart( array( array( $candle->get_id(), 1, $rain->get_id(), array( 'attribute_scent' => 'Cedar' ) ) ) );
				$key = array_key_first( $cart->get_cart() );
				$check( true === Wishlist::fromCart( $key ) && true === Wishlist::moveToCart( $rain->get_id() )
					&& 'Cedar' === ( $cart->get_cart_item( $key )['variation']['attribute_scent'] ?? '' ), 'E2 a signed-in wishlist preserves the open option' );
				// mergeGuestInto: a guest's saved option follows the guest's line into the account.
				$customer_id = get_current_user_id();
				wp_set_current_user( 0 );
				$cart = t159_cart( array( array( $candle->get_id(), 1, $rain->get_id(), array( 'attribute_scent' => 'Rain' ) ) ) );
				$guest_moved = Wishlist::fromCart( (string) array_key_first( $cart->get_cart() ) );
				wp_set_current_user( $customer_id );
				Wishlist::mergeGuestInto( $customer_id );
				$cart = t159_cart( array() );
				$check( true === $guest_moved && true === Wishlist::moveToCart( $rain->get_id() ) && 'Rain' === ( current( $cart->get_cart() )['variation']['attribute_scent'] ?? '' ), '6 a guest\'s saved option survives signing in (mergeGuestInto)' );
			}
			$check( $refused( static fn () => $sent( array( $pick_b->get_id() ), wp_create_nonce( PopularNow::ACTION ) ) ) && array( $pick_a->get_id() ) === PopularNow::clean( (array) get_option( PopularNow::OPTION, array() ) ), "FR-008 a {$role} cannot save the list" );
		}
		wp_set_current_user( $user( 'shop_manager' ) );
		$check( $refused( static fn () => $sent( array( $pick_b->get_id() ), 'not-the-nonce' ) ) && array( $pick_a->get_id() ) === PopularNow::clean( (array) get_option( PopularNow::OPTION, array() ) ), 'FR-008 staff without the screen\'s nonce cannot save the list' );
		$many = array();
		for ( $i = 0; $i < 25; $i++ ) {
			$many[] = $s->simple_product( "{$tag} Many {$i}", '10', null )->get_id();
		}
		$to = $sent( array_merge( array( $pick_b->get_id() ), $many ), wp_create_nonce( PopularNow::ACTION ) );
		$kept = PopularNow::clean( (array) get_option( PopularNow::OPTION, array() ) );
		$check( null !== $to && 24 === count( $kept ) && $pick_b->get_id() === $kept[0], 'FR-008 staff with the nonce save the list, its first 24 in their order' );
		$_GET = array();
		wp_parse_str( (string) wp_parse_url( (string) $to, PHP_URL_QUERY ), $_GET );
		$screen = (string) t159_in(
			'en_US',
			static function (): string {
				ob_start();
				PopularNow::screen();
				return (string) ob_get_clean();
			}
		);
		$_GET   = array();
		$check( str_contains( $screen, 'at most 24' ) && str_contains( $screen, '2 were left out' ), 'FR-008 more than 24 sent: the notice says how many were left out' );
		$check( str_contains( $screen, 'data-sortable="true"' ), 'FR-008 the list is put in order on its screen (the search field can be reordered)' );

		// The cart page keeps the compact header, empty or not (C1-Cart-Phone 8); that only the empty one shows the tab bar is
		// seen in the browser (cart-changes.cjs, SF1).
		foreach ( array( 'canvas', 'header' ) as $part ) {
			require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php";
		}
		add_filter( 'woocommerce_is_cart', '__return_true' );
		try {
			t159_cart( array( array( $pick_a->get_id(), 1 ) ) );
			$full = \MizzeySite\Theme\Header\form();
			t159_cart( array() );
			$none = \MizzeySite\Theme\Header\form();
		} finally {
			remove_filter( 'woocommerce_is_cart', '__return_true' );
		}
		$check( 'compact' === $full && 'compact' === $none, "C1-Cart-Phone 8 the cart page has the compact header, with lines and empty ({$full}, {$none})" );

		return $ok;
	}
);
