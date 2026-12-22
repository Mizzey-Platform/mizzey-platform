<?php
/**
 * t179: placing an order never waits on Bosta (the owner's ruling of 14 December 2026; SHIP-08, INT-16; CHK-10 context only).
 * See specs/080-checkout-never-waits-bosta.
 *
 * With the official Bosta plugin active, its order and product auto sync switched on and an API key set, every request
 * to Bosta is held
 * for ten seconds and then fails, as a slow courier that times out would. Settings, the plugin's cached district list
 * and the scenario's own queued actions are restored or removed at the end.
 *
 * AC-1: an order for a stock-managed product on the store's own stock placed (checkout's order-processed hooks) and
 *       paid (moved to processing, as a gateway's callback does, which reduces the stock and so saves the product)
 *       makes no request to Bosta and takes well under the ten seconds, with the store's address list not yet stored
 *       (a fresh install: the bundled list answers and the courier's list is queued); the sync, the ranking and the
 *       product sync are queued. Mail is held, so the timing is the order's own work. The product's store-stock moves
 *       are deleted at the end.
 * AC-2: the queued sync, run while Bosta fails, never removes or fails the order and asks Bosta with a 45 s limit: it
 *       is tried again five minutes later, and the last try leaves a private note for staff.
 * AC-3: with the plugin's cached district list cold, reading Egypt's governorates (as Place order's address check
 *       does) makes no request to Bosta, still lists the governorates (the store's own address list), and queues one
 *       refresh.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Shipping\BostaQueue;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StoreStockSource;
use MizzeySite\Stock\StockMode;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't179-checkout-never-waits-bosta', 'SHIP-08, INT-16: placing an order never waits on Bosta' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$check( class_exists( '\Bosta_Auto_Sync' ) && class_exists( '\Bosta_Consignee_Ranking' ), 'INT-02 the official Bosta plugin is active' );
		$check( class_exists( BostaQueue::class ), 'the queue for Bosta calls is loaded' );
		if ( ! $ok ) {
			return false;
		}

		$settings = get_option( 'woocommerce_bosta_settings', null );
		$zoning   = get_transient( BostaQueue::ZONING );
		$list     = get_option( AddressDirectory::OPTION, null );
		$listed   = get_option( AddressDirectory::RESULT, null );
		$order_id = 0;
		$product  = null;
		$calls    = array();
		$timeouts = array();
		$delay    = 10;
		$slow     = static function ( $answer, $args, $url ) use ( &$calls, &$timeouts, &$delay ) {
			if ( false === stripos( (string) $url, 'bosta' ) ) {
				return $answer;
			}
			$calls[]    = (string) $url;
			$timeouts[] = (int) ( $args['timeout'] ?? 0 );
			if ( $delay > 0 ) {
				sleep( $delay );
			}
			return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		};
		add_filter( 'pre_http_request', $slow, 1, 3 );
		add_filter( 'pre_wp_mail', '__return_false', 1 );
		$s->on_finish(
			static function () use ( $settings, $zoning, $list, $listed, $slow, &$order_id, &$product ): void {
				remove_filter( 'pre_http_request', $slow, 1 );
				remove_filter( 'pre_wp_mail', '__return_false', 1 );
				null === $list ? delete_option( AddressDirectory::OPTION ) : update_option( AddressDirectory::OPTION, $list, false );
				null === $listed ? delete_option( AddressDirectory::RESULT ) : update_option( AddressDirectory::RESULT, $listed, false );
				as_unschedule_all_actions( AddressDirectory::CRON, array(), AddressDirectory::GROUP );
				as_unschedule_all_actions( AddressDirectory::CRON, array( 1 ), AddressDirectory::GROUP ); // a retry, if the queued refresh ran
				null === $settings ? delete_option( 'woocommerce_bosta_settings' ) : update_option( 'woocommerce_bosta_settings', $settings );
				false === $zoning ? delete_transient( BostaQueue::ZONING ) : set_transient( BostaQueue::ZONING, $zoning, DAY_IN_SECONDS );
				delete_transient( 'mizzey_bosta_zoning_wait' );
				as_unschedule_all_actions( BostaQueue::WARM, array(), BostaQueue::GROUP );
				if ( $product instanceof \WC_Product ) {
					as_unschedule_all_actions( BostaQueue::PRODUCT, array( $product->get_id() ), BostaQueue::GROUP );
					// The store-stock moves paying and the order's later changes wrote for this product.
					global $wpdb;
					$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $product->get_id() ), array( '%d' ) );
				}
				if ( $order_id > 0 ) {
					delete_transient( 'bosta_sync_lock_' . $order_id );
					foreach ( array( 1, 2, 3 ) as $attempt ) {
						as_unschedule_all_actions( BostaQueue::SYNC, array( $order_id, $attempt ), BostaQueue::GROUP );
					}
					foreach ( array( 'new', 'update' ) as $mode ) {
						as_unschedule_all_actions( BostaQueue::RANKING, array( $order_id, $mode ), BostaQueue::GROUP );
					}
				}
			}
		);
		update_option( 'woocommerce_bosta_settings', array_merge( is_array( $settings ) ? $settings : array(), array( 'EnableAutoSync' => 'yes', 'EnableProductAutoSync' => 'yes', 'APIKey' => 't179-test-key' ) ) );

		// AC-1: a stock-managed product on the store's own stock (paying writes its stock, so saves it: a product sync),
		// Place order, then the payment moving it to processing. The store's address list is not stored yet and the
		// plugin's district list is cold, as on a fresh install.
		$tag     = 't179' . wp_rand( 1000, 9999 );
		$product = $s->simple_product( "{$tag} serum", '120.00', null );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 5 );
		$product->save();
		StockMode::choose( StockIdentity::resolve( $product->get_id() ), StockMode::STORE );
		delete_transient( BostaQueue::ZONING );
		delete_option( AddressDirectory::OPTION );
		as_unschedule_all_actions( AddressDirectory::CRON, array(), AddressDirectory::GROUP );
		$started = microtime( true );
		$order   = wc_create_order( array( 'status' => 'pending' ) );
		$order_id = $order->get_id();
		$s->track_order( $order_id );
		$order->add_product( $product, 1 );
		$order->set_address(
			array( 'first_name' => 'Test', 'last_name' => $tag, 'phone' => '01016999700', 'email' => "{$tag}@example.invalid", 'country' => 'EG', 'state' => 'EGC', 'city' => 'Nasr City', 'address_1' => '1 Test Street' ),
			'billing'
		);
		$order->set_payment_method( 'cod' );
		$order->calculate_totals();
		$order->save();
		do_action( 'woocommerce_checkout_order_processed', $order_id, array(), $order );
		$order->payment_complete();
		$elapsed = microtime( true ) - $started;
		$check( array() === $calls, 'AC-1 creating the product, placing and paying the order made no request to Bosta (' . count( $calls ) . ' made)' );
		$check( $elapsed < 5.0, sprintf( 'AC-1 placing and paying took %.2f s with a Bosta that takes %d s', $elapsed, $delay ) );
		$check( (bool) as_has_scheduled_action( BostaQueue::SYNC, array( $order_id, 1 ), BostaQueue::GROUP ), 'AC-1 the sync to Bosta is queued' );
		$check( (bool) as_has_scheduled_action( BostaQueue::RANKING, array( $order_id, 'new' ), BostaQueue::GROUP ), 'AC-1 the consignee ranking is queued' );
		$check( 'seed' === ( AddressDirectory::stored()['source'] ?? '' ) && (bool) as_has_scheduled_action( AddressDirectory::CRON, array(), AddressDirectory::GROUP ), 'AC-1 with no address list stored, the bundled list answered and the courier\'s list is queued for after the request' );
		$stock = wc_get_product( $product->get_id() );
		$check( $stock instanceof \WC_Product && 4 === (int) $stock->get_stock_quantity(), 'AC-1 paying reduced the store\'s own stock, so the product was saved (' . ( $stock instanceof \WC_Product ? (int) $stock->get_stock_quantity() : -1 ) . ' left)' );
		$queued = as_get_scheduled_actions( array( 'hook' => BostaQueue::PRODUCT, 'args' => array( $product->get_id() ), 'group' => BostaQueue::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING ), 'ids' );
		$check( 1 === count( $queued ), 'AC-1 the product sync is queued once for its saves (' . count( $queued ) . ' queued)' );

		// AC-2: the queued sync, run while Bosta fails at once.
		$delay    = 0;
		$timeouts = array();
		delete_transient( 'bosta_sync_lock_' . $order_id );
		$tried = time();
		do_action( BostaQueue::SYNC, $order_id, 1 );
		wp_cache_flush();
		$after  = wc_get_order( $order_id );
		$notes  = static fn (): array => wc_get_order_notes( array( 'order_id' => $order_id, 'type' => 'internal' ) );
		$noted  = static fn (): bool => array() !== array_filter( $notes(), static fn ( $n ): bool => str_contains( (string) $n->content, 'Bosta' ) && ! $n->customer_note );
		$check( $after instanceof \WC_Order && $after->has_status( 'processing' ), 'AC-2 after a failed sync the order stands, still processing' );
		$capped = array_values( array_unique( $timeouts ) );
		sort( $capped );
		$check( in_array( BostaQueue::SYNC_TIMEOUT, $capped, true ) && array() === array_diff( $capped, array( BostaQueue::TIMEOUT, BostaQueue::SYNC_TIMEOUT ) ), 'AC-2 inside the job the order goes to Bosta with a 45 s limit, the district list with 15 s (' . implode( ', ', $timeouts ) . ')' );
		$retried = (bool) as_has_scheduled_action( BostaQueue::SYNC, array( $order_id, 2 ), BostaQueue::GROUP );
		$check( $retried, 'AC-2 a failed first try is queued again' );
		$next = as_next_scheduled_action( BostaQueue::SYNC, array( $order_id, 2 ), BostaQueue::GROUP );
		$check( is_int( $next ) && $next >= $tried + 295 && $next <= time() + 305, 'AC-2 the second try waits five minutes (' . ( is_int( $next ) ? $next - $tried : 'none' ) . ' s)' );
		do_action( BostaQueue::SYNC, $order_id, 3 );
		wp_cache_flush();
		$after = wc_get_order( $order_id );
		$check( $noted(), 'AC-2 the last failed try leaves a private note for staff' );
		$check( $after instanceof \WC_Order && $after->has_status( 'processing' ), 'AC-2 after the last failed try the order still stands' );

		// AC-3: the plugin's district list cold, as Place order's address check reads it.
		$calls = array();
		$delay = 10;
		delete_transient( BostaQueue::ZONING );
		delete_transient( 'mizzey_bosta_zoning_wait' );
		as_unschedule_all_actions( BostaQueue::WARM, array(), BostaQueue::GROUP );
		$started = microtime( true );
		$states  = ( new \WC_Countries() )->get_states( 'EG' );
		$elapsed = microtime( true ) - $started;
		$check( array() === $calls, 'AC-3 with the district list cold, the governorates made no request to Bosta' );
		$check( $elapsed < 5.0, sprintf( 'AC-3 the governorates took %.2f s', $elapsed ) );
		$check( is_array( $states ) && count( $states ) > 20, 'AC-3 the governorates still come from the store\'s own address list (' . ( is_array( $states ) ? count( $states ) : 0 ) . ')' );
		$check( (bool) as_has_scheduled_action( BostaQueue::WARM, array(), BostaQueue::GROUP ), 'AC-3 one refresh of the district list is queued' );

		return $ok;
	}
);
