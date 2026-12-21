<?php
/**
 * t179: placing an order never waits on Bosta (the owner's ruling of 14 December 2026; SHIP-08, INT-16, CHK-10).
 * See specs/080-checkout-never-waits-bosta.
 *
 * With the official Bosta plugin active, its auto sync switched on and an API key set, every request to Bosta is held
 * for ten seconds and then fails, as a slow courier that times out would. Settings, the plugin's cached district list
 * and the scenario's own queued actions are restored or removed at the end.
 *
 * AC-1: an order placed (checkout's order-processed hooks) and paid (moved to processing, as a gateway's callback
 *       does) makes no request to Bosta and takes well under the ten seconds; the sync and the ranking are queued.
 * AC-2: the queued sync, run while Bosta fails, never removes or fails the order: it is tried again later, and the
 *       last try leaves a private note for staff.
 * AC-3: with the plugin's cached district list cold, reading Egypt's governorates (as Place order's address check
 *       does) makes no request to Bosta, still lists the governorates (the store's own address list), and queues one
 *       refresh.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Shipping\BostaQueue;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't179-checkout-never-waits-bosta', 'SHIP-08, INT-16, CHK-10: placing an order never waits on Bosta' ),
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
		$order_id = 0;
		$calls    = array();
		$delay    = 10;
		$slow     = static function ( $answer, $args, $url ) use ( &$calls, &$delay ) {
			if ( false === stripos( (string) $url, 'bosta' ) ) {
				return $answer;
			}
			$calls[] = (string) $url;
			if ( $delay > 0 ) {
				sleep( $delay );
			}
			return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		};
		add_filter( 'pre_http_request', $slow, 1, 3 );
		$s->on_finish(
			static function () use ( $settings, $zoning, $slow, &$order_id ): void {
				remove_filter( 'pre_http_request', $slow, 1 );
				null === $settings ? delete_option( 'woocommerce_bosta_settings' ) : update_option( 'woocommerce_bosta_settings', $settings );
				false === $zoning ? delete_transient( BostaQueue::ZONING ) : set_transient( BostaQueue::ZONING, $zoning, DAY_IN_SECONDS );
				delete_transient( 'mizzey_bosta_zoning_wait' );
				as_unschedule_all_actions( BostaQueue::WARM, array(), BostaQueue::GROUP );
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
		update_option( 'woocommerce_bosta_settings', array_merge( is_array( $settings ) ? $settings : array(), array( 'EnableAutoSync' => 'yes', 'APIKey' => 't179-test-key' ) ) );

		// AC-1: Place order, then the payment moving it to processing.
		$tag     = 't179' . wp_rand( 1000, 9999 );
		$product = $s->simple_product( "{$tag} serum", '120.00', null );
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
		$check( array() === $calls, 'AC-1 placing and paying the order made no request to Bosta (' . count( $calls ) . ' made)' );
		$check( $elapsed < 5.0, sprintf( 'AC-1 placing and paying took %.2f s with a Bosta that takes %d s', $elapsed, $delay ) );
		$check( (bool) as_has_scheduled_action( BostaQueue::SYNC, array( $order_id, 1 ), BostaQueue::GROUP ), 'AC-1 the sync to Bosta is queued' );
		$check( (bool) as_has_scheduled_action( BostaQueue::RANKING, array( $order_id, 'new' ), BostaQueue::GROUP ), 'AC-1 the consignee ranking is queued' );

		// AC-2: the queued sync, run while Bosta fails at once.
		$delay = 0;
		delete_transient( 'bosta_sync_lock_' . $order_id );
		do_action( BostaQueue::SYNC, $order_id, 1 );
		wp_cache_flush();
		$after  = wc_get_order( $order_id );
		$notes  = static fn (): array => wc_get_order_notes( array( 'order_id' => $order_id, 'type' => 'internal' ) );
		$noted  = static fn (): bool => array() !== array_filter( $notes(), static fn ( $n ): bool => str_contains( (string) $n->content, 'Bosta' ) && ! $n->customer_note );
		$check( $after instanceof \WC_Order && $after->has_status( 'processing' ), 'AC-2 after a failed sync the order stands, still processing' );
		$retried = (bool) as_has_scheduled_action( BostaQueue::SYNC, array( $order_id, 2 ), BostaQueue::GROUP );
		$check( $retried || $noted(), 'AC-2 a failed first try is queued again (or, when Bosta refused the order, noted at once): ' . ( $retried ? 'queued again' : 'noted' ) );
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
