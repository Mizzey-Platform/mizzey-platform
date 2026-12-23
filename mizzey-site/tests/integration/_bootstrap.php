<?php
/**
 * Shared helpers for the product-cost integration scenarios (specs/001-product-cost-capture).
 *
 * Each scenario runs in its own `wp eval-file` process against the disposable runtime, creates its own fixtures,
 * and ends with Scenario::finish(), which removes the fixtures, restores the Cost of Goods Sold flag to the value
 * it had before the run, and prints one JSON verdict line.
 *
 * Never run against production.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_local_site.php';

// The scenarios' fixtures stand in for the ERP's projection, so they may set stock (D-19 item 5; StockWriteGuard).
// t67 takes the permit away to check the guard.
add_filter( 'mizzey_stock_write_permitted', '__return_true' );

use Automattic\WooCommerce\Internal\Features\FeaturesController;

if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "WooCommerce is not active.\n" );
	exit( 2 );
}

final class Scenario {

	private string $test;
	private string $criterion;
	private ?bool $flag_before = null;
	/** @var int[] */
	private array $posts = array();
	/** @var int[] */
	private array $orders = array();
	/** @var int[] */
	private array $users = array();
	/** @var string[] */
	private array $observed = array();
	/** @var callable[] */
	private array $finishers = array();

	public function __construct( string $test, string $criterion ) {
		$this->test      = $test;
		$this->criterion = $criterion;
	}

	public static function features(): FeaturesController {
		return wc_get_container()->get( FeaturesController::class );
	}

	/** Enable Cost of Goods Sold for the scenario (FR-001), recording the state it was in, and fail if it will not switch on. */
	public function enable_cogs(): void {
		$this->flag_before = self::features()->feature_is_enabled( 'cost_of_goods_sold' );
		if ( ! $this->flag_before ) {
			self::features()->change_feature_enable( 'cost_of_goods_sold', true );
		}
		if ( ! self::features()->feature_is_enabled( 'cost_of_goods_sold' ) ) {
			throw new \RuntimeException( 'Cost of Goods Sold could not be enabled.' );
		}
		$this->note( 'Cost of Goods Sold before this scenario: ' . ( $this->flag_before ? 'on' : 'off' ) . '; enabled for the run and restored after.' );
	}

	/** Run $fn during finish(), before fixtures are removed (for temporary runtime files). */
	public function on_finish( callable $fn ): void {
		$this->finishers[] = $fn;
	}

	public function note( string $line ): void {
		$this->observed[] = $line;
	}

	/**
	 * Give a fixture its cost only while Cost of Goods Sold is on. With the feature off WooCommerce logs a "called
	 * incorrectly" notice for every set_cogs_value() call, so a scenario that never enabled it passes null and sets
	 * nothing; one that passes a cost without enabling the feature is a scenario bug and stops here.
	 */
	public static function set_cost( \WC_Product $product, ?float $cost ): void {
		if ( self::features()->feature_is_enabled( 'cost_of_goods_sold' ) ) {
			$product->set_cogs_value( $cost );
		} elseif ( null !== $cost ) {
			throw new \RuntimeException( 'A fixture cost needs enable_cogs() first.' );
		}
	}

	public function simple_product( string $name, string $price, ?float $cost ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_status( 'publish' );
		self::set_cost( $product, $cost );
		$product->save();
		$this->track_post( $product->get_id() );
		return $product;
	}

	/** Track a fixture for deletion. Only product posts are ever tracked, so a wrong id cannot delete other content. */
	/**
	 * Track a product or variation for deletion when the scenario finishes.
	 *
	 * **Products and variations only, by design.** Anything else is ignored, silently, so a scenario that needs
	 * another post type cleaned up must register it with on_finish() instead. t21 lost two pages this way before
	 * the behaviour was written down here.
	 *
	 * @param int $id Post id.
	 */
	public function track_post( int $id ): void {
		if ( $id > 0 && in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ) {
			$this->posts[] = $id;
		}
	}

	public function track_order( int $id ): void {
		$this->orders[] = $id;
	}

	/**
	 * Track a user for deletion when the scenario finishes. Never user 1, the site's first administrator, and never an
	 * id of 0 or less: `(int)` of a failed `wp_insert_user()`'s WP_Error is 1, and deleting user 1 takes the store's own
	 * pages with it (31 October 2026, on the development runtime).
	 */
	public function track_user( int $id ): void {
		if ( $id > 1 ) {
			$this->users[] = $id;
		}
	}

	/** Place an order for $qty of $product, as WooCommerce does at checkout (totals calculated), and return it. */
	public function order_for( \WC_Product $product, int $qty ): \WC_Order {
		$order = wc_create_order();
		$order->add_product( $product, $qty );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$order->save();
		$this->track_order( $order->get_id() );
		return $order;
	}

	/** Re-read a product from storage, not from any in-memory copy. */
	public static function fresh_product( int $id ): ?\WC_Product {
		wp_cache_flush();
		$product = wc_get_product( $id );
		return $product ? $product : null;
	}

	/**
	 * Finish the scenario: clean up, restore the flag, print the verdict. $pass is true, false, or null for a
	 * fact-finding scenario that deliberately gives no verdict.
	 */
	public function finish( ?bool $pass ): void {
		foreach ( $this->finishers as $fn ) {
			// One that fails does not keep the others from running: what it leaves is said, and the scenario fails.
			try {
				$fn();
			} catch ( \Throwable $e ) {
				$this->note( 'FAIL  clean-up: ' . $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() );
				$pass = false;
			}
		}
		// The fixtures' own orders go whatever their stock reservation (a scenario may leave one unsettled on purpose).
		add_filter( 'mizzey_order_stock_forget_permitted', '__return_true' );
		foreach ( $this->orders as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		remove_filter( 'mizzey_order_stock_forget_permitted', '__return_true' );
		// WooCommerce Multilingual queues an attribute lookup update for every translation saved in this process, to run
		// at shutdown (priority 10), and WooCommerce fails on a product deleted before then. The product fixtures are
		// removed after that work: at shutdown, priority 20, or now when shutdown has already begun.
		$posts  = array_reverse( $this->posts );
		$remove = static function () use ( $posts ): void {
			foreach ( $posts as $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$product->delete( true );
				} else {
					wp_delete_post( $id, true );
				}
			}
		};
		if ( doing_action( 'shutdown' ) || did_action( 'shutdown' ) ) {
			$remove();
		} else {
			add_action( 'shutdown', $remove, 20 );
		}
		if ( $this->users ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( $this->users as $id ) {
				wp_delete_user( $id );
			}
		}
		if ( false === $this->flag_before ) {
			self::features()->change_feature_enable( 'cost_of_goods_sold', false );
		}
		echo wp_json_encode(
			array(
				'test'      => $this->test,
				'criterion' => $this->criterion,
				'pass'      => $pass,
				'observed'  => $this->observed,
				'versions'  => array(
					'wordpress'   => get_bloginfo( 'version' ),
					'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : null,
					'wpml'        => defined( 'ICL_SITEPRESS_VERSION' ) ? ICL_SITEPRESS_VERSION : null,
					'wcml'        => defined( 'WCML_VERSION' ) ? WCML_VERSION : null,
				),
			)
		), "\n";
	}
}

/**
 * Forgets what the scenarios before this one did at the checkout from this machine: every browser step comes from one
 * loopback address, and what runs in the process has none, so several checkout scenarios in a row pass the limits one
 * address has on checkout posts and on new card pages.
 */
function forget_loopback_checkout(): void {
	$counters = array(
		array( \MizzeySite\Checkout\CheckoutAddress::class, 'key', true ),
		array( \MizzeySite\Payments\PayTabs\PayTabsCheckout::class, 'visitorCounter', 'page' ),
	);
	$kept = $_SERVER['REMOTE_ADDR'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	foreach ( array( '127.0.0.1', '::1', '' ) as $address ) {
		$_SERVER['REMOTE_ADDR'] = $address;
		foreach ( $counters as list( $class, $name, $of ) ) {
			if ( method_exists( $class, $name ) ) {
				\MizzeySite\Security\WindowCounter::forget( $class::$name( $of ) );
			}
		}
	}
	if ( null === $kept ) {
		unset( $_SERVER['REMOTE_ADDR'] );
	} else {
		$_SERVER['REMOTE_ADDR'] = $kept;
	}
}

/** Fail-safe: a scenario that throws still cleans up and reports a failure. */
function run( Scenario $scenario, callable $body ): void {
	forget_loopback_checkout();
	try {
		$pass = $body( $scenario );
	} catch ( \Throwable $e ) {
		$scenario->note( 'Error: ' . $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() );
		$pass = false;
	}
	$scenario->finish( $pass );
}
