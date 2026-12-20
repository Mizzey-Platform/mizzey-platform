<?php
/**
 * t168, the ERP stock exchange, the store's side, slice 1 (specs/079-erp-stock-exchange, US1, US2, US5; FR-001,
 * FR-002, FR-008): the outgoing queue written with the stock ledger under its key, one row per change whatever the
 * language copies, the parent's SKU for a variation whose stock the product keeps, nothing queued when the switch is
 * off, for the feed, for an item routed to the ERP, for an item without a SKU, or for the return of a sale the ERP never
 * heard of; the sender against the stand-in ERP sends each change once, waits while the ERP is down without stopping
 * sales, and drains in order once it is back; the key is held encrypted. In-process. Every product, order, option,
 * ledger row and queue row it makes is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\Erp\ErpExchange;
use MizzeySite\Stock\Erp\ErpKey;
use MizzeySite\Stock\Erp\ErpOutbox;
use MizzeySite\Stock\Erp\StandInErp;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_workflows.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

run(
	new Scenario( 't168-erp-exchange', 'ERP-04, ERP-06, ERP-07, INT-16: the ERP stock exchange, queue and sender' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		sign_in_options( $s, array(
			FixtureStockSource::OPTION    => 'no',
			'woocommerce_manage_stock'    => 'yes',
			StockMode::DEFAULT_OPTION     => StockMode::STORE,
			StockMode::ERP_OFF_OPTION     => 'no',
			ErpExchange::SWITCH_OPTION    => 'no',
			ErpExchange::URL_OPTION       => '',
			ErpOutbox::STATE_OPTION       => array(),
			ErpKey::OPTION                => '',
		) );
		StoreStockSource::install();
		ErpOutbox::install();
		$check( ErpOutbox::installed(), 'FR-001 the outgoing queue is installed on the stock ledger\'s table engine' );

		$tag = 't168' . wp_rand( 1000, 9999 );
		$w   = new Workflows( $s );
		$a   = $w->simple( "{$tag}-A", null );
		$b   = $w->simple( "{$tag}-B", null );
		$bare = $w->simple( "{$tag}-N", null );
		list( $pooled, $pooled_vars ) = $w->variable( "{$tag}-P", array( 'S' => null, 'L' => null ) );
		$items = array( $a, $b, $bare, $pooled, $pooled_vars[0], $pooled_vars[1] );
		
		$s->on_finish( static function () use ( $items, $wpdb ) {
			foreach ( $items as $id ) {
				$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
				$wpdb->delete( ErpOutbox::table(), array( 'item_id' => $id ), array( '%d' ) );
			}
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
				as_unschedule_all_actions( ErpExchange::WATCH_HOOK, array(), ErpExchange::GROUP );
			}
		} );
		foreach ( array( $a => 20, $b => 20, $bare => 5 ) as $id => $qty ) {
			$p = wc_get_product( $id );
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $qty );
			$p->save();
		}
		$p = wc_get_product( $bare );
		$p->set_sku( '' );
		$p->save();
		foreach ( $pooled_vars as $id ) {
			$p = wc_get_product( $id );
			$p->set_manage_stock( false );
			$p->save();
		}
		$p = wc_get_product( $pooled );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 9 );
		$p->save();
		$a_ar = $w->translate( 'duplicate', $a );

		$erp  = new StandInErp( array( "{$tag}-A" => 100, "{$tag}-B" => 100, "{$tag}-P" => 100 ) );
		$bind = static fn () => $erp;
		add_filter( 'mizzey_erp_adapter', $bind );
		$s->on_finish( static function () use ( $bind ) { remove_filter( 'mizzey_erp_adapter', $bind ); } );
		$rows   = static fn ( int $id ) => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ErpOutbox::table() . ' WHERE item_id = %d ORDER BY id', $id ) );
		$row    = static fn ( string $key ) => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . ErpOutbox::table() . ' WHERE operation_key = %s', $key ) );
		$order  = static function ( string $status ) use ( $s ): \WC_Order {
			$o = wc_create_order();
			$o->set_status( $status );
			$o->save();
			$s->track_order( $o->get_id() );
			return $o;
		};
		$gate   = static fn () => StockGateway::make();
		$store  = new StoreStockSource();
		$sale   = static fn ( \WC_Order $o, int $line, string $step = 'reserve' ) => sprintf( 'order-%d-item-%d-g1-%s', $o->get_id(), $line, $step );
		$ledger = static fn ( string $key ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . StoreStockSource::table() . ' WHERE operation_key = %s', $key ) );
		$watch  = static fn () => function_exists( 'as_next_scheduled_action' ) && false !== as_next_scheduled_action( ErpExchange::WATCH_HOOK, array(), ErpExchange::GROUP );
		// Each in-process run starts from a clear queue state, and the runs it schedules are removed: the test runs them itself.
		$quiet  = static function (): void {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
			}
		};

		// ---- US5: the switch, off by default ------------------------------------------------------------------------
		$early = $order( 'processing' );
		$gate()->adjust( $a, -1, $sale( $early, 1 ) );
		$check( array() === $rows( $a ) && 19 === (int) wc_get_product( $a )->get_stock_quantity(), 'AC-5 with the exchange off a sale goes through and queues nothing' );

		update_option( ErpExchange::SWITCH_OPTION, 'yes' );
		$check( $watch(), 'FR-002 switching the exchange on schedules the safety run every five minutes' );
		$early->set_status( 'cancelled' );
		$early->save();
		$gate()->adjust( $a, 1, $sale( $early, 1, 'release' ) );
		$check( array() === $rows( $a ) && 20 === (int) wc_get_product( $a )->get_stock_quantity(), 'US5 an order placed before the switch and cancelled after it queues nothing' );

		// ---- US1 / FR-001: a sale queued with the ledger ---------------------------------------------------------------
		$o1 = $order( 'processing' );
		$k1 = $sale( $o1, 11 );
		$gate()->adjust( $a, -2, $k1 );
		$gate()->adjust( $a, -2, $k1 );
		$r1 = $row( $k1 );
		$check( 1 === count( $rows( $a ) ) && is_object( $r1 ) && "{$tag}-A" === $r1->sku && -2 === (int) $r1->quantity && 'sale' === $r1->reason && (string) $o1->get_order_number() === $r1->order_ref && 'waiting' === $r1->state, 'FR-001 a sale queues one change under the ledger\'s key: the SKU, minus two, the order number, "sale" (' . wp_json_encode( $r1 ) . ')' );
		$check( 18 === (int) wc_get_product( $a_ar )->get_stock_quantity() && 1 === count( $rows( $a ) ) && array() === $rows( $a_ar ), 'Edge one change sends one row, whatever the language copies' );

		$k2 = $sale( $o1, 12 );
		$gate()->adjust( $pooled_vars[0], -1, $k2 );
		$r2 = $row( $k2 );
		$check( is_object( $r2 ) && "{$tag}-P" === $r2->sku && $pooled === (int) $r2->item_id, 'Edge a variation whose stock the product keeps sends the product\'s SKU (' . ( $r2->sku ?? '' ) . ')' );

		$gate()->adjust( $bare, -1, $sale( $o1, 13 ) );
		$check( array() === $rows( $bare ) && 4 === (int) wc_get_product( $bare )->get_stock_quantity(), 'Edge an item without a SKU sells and is not queued' );

		$store->set( StockIdentity::resolve( $b ), 25, "{$tag}-feed", StoreStockSource::FEED, 'erp', 0 );
		$check( array() === $rows( $b ) && 25 === (int) wc_get_product( $b )->get_stock_quantity(), 'AC-4 a change made by the feed is applied and never queued' );

		$store->move( StockIdentity::resolve( $b ), -3, "staff-1-{$tag}", StoreStockSource::STAFF, 'damaged', 1 );
		$r3 = $row( "staff-1-{$tag}" );
		$check( is_object( $r3 ) && 'adjustment' === $r3->reason && -3 === (int) $r3->quantity && 1 === (int) $r3->user_id && 'damaged' === $r3->note, 'FR-001 a staff change queues an adjustment with its user and reason' );

		StockMode::choose( StockIdentity::resolve( $b ), StockMode::ERP );
		$routed = ErpOutbox::record( StockIdentity::resolve( $b ), StoreStockSource::ORDER, "{$tag}-routed", -1, '', 0 );
		StockMode::choose( StockIdentity::resolve( $b ), '' );
		$check( 0 === $routed && null === $row( "{$tag}-routed" ), 'US1 an item routed to the ERP source queues nothing' );

		$o1->set_status( 'cancelled' );
		$o1->save();
		$gate()->adjust( $a, 2, $sale( $o1, 11, 'release' ) );
		$r4 = $row( $sale( $o1, 11, 'release' ) );
		$check( is_object( $r4 ) && 'restoration' === $r4->reason && 2 === (int) $r4->quantity && $k1 === $r4->sale_key && 'CANCELLED' === $r4->erp_reason, 'US5 a restoration of a queued sale is queued, tied to its sale' );

		// ---- FR-002: the sender against the stand-in ---------------------------------------------------------------
		$check( false !== has_action( 'shutdown', array( ErpExchange::class, 'flush' ) ), 'FR-002 a queued change asks for a send when the request ends, outside the stock lock' );
		ErpExchange::flush();
		$check( function_exists( 'as_get_scheduled_actions' ) && array() !== as_get_scheduled_actions( array( 'hook' => ErpExchange::HOOK, 'group' => ErpExchange::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING ), 'ids' ), 'FR-002 a queued change schedules the sender' );
		$quiet();
		update_option( ErpOutbox::STATE_OPTION, array() );
		ErpExchange::send();
		$sent = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . ErpOutbox::table() . " WHERE state = 'sent' AND item_id IN (%d, %d, %d)", $a, $b, $pooled ) );
		$check( 4 === count( $erp->received ) && 4 === $sent && $k1 === $erp->keys[0], 'AC-1 the sender passes each change once, oldest first, by its own key (' . wp_json_encode( $erp->keys ) . ')' );
		update_option( ErpOutbox::STATE_OPTION, array() );
		ErpExchange::send();
		$check( 4 === count( $erp->received ), 'AC-1 a second run sends nothing new' );

		// ---- US2: the ERP is down ------------------------------------------------------------------------------------
		$erp->mode = StandInErp::DOWN;
		$o2 = $order( 'processing' );
		$gate()->adjust( $a, -1, $sale( $o2, 21 ) );
		$gate()->adjust( $a, -1, $sale( $o2, 22 ) );
		ErpExchange::flush();
		$quiet();
		update_option( ErpOutbox::STATE_OPTION, array() );
		ErpExchange::send();
		$state = ErpOutbox::state();
		$check( 18 === (int) wc_get_product( $a )->get_stock_quantity() && 4 === count( $rows( $a ) ) && $state['until'] > time() && 1 === $state['failures'], 'AC-2 with the ERP down sales go on, the changes wait and the queue pauses (' . wp_json_encode( $state ) . ')' );
		$check( function_exists( 'as_get_scheduled_actions' ) && array() !== as_get_scheduled_actions( array( 'hook' => ErpExchange::HOOK, 'group' => ErpExchange::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING ), 'ids' ), 'FR-002 a paused run with changes waiting schedules the next run' );
		$quiet();
		$erp->mode = StandInErp::UP;
		update_option( ErpOutbox::STATE_OPTION, array( 'until' => 0 ) + $state );
		ErpExchange::send();
		$check( 6 === count( array_unique( $erp->keys ) ) && $sale( $o2, 21 ) === $erp->keys[ count( $erp->keys ) - 2 ] && 0 === ErpOutbox::state()['failures'], 'AC-2 once the ERP is back the waiting changes arrive once, oldest first' );

		$quiet();

		// ---- M-7: the queue and the ledger in one transaction ---------------------------------------------------------
		$o3    = $order( 'processing' );
		$taken = $sale( $o3, 41 );
		$now   = current_time( 'mysql', true );
		$wpdb->insert( ErpOutbox::table(), array( 'operation_key' => $taken, 'item_id' => $a, 'sku' => "{$tag}-A", 'quantity' => -1, 'reason' => 'sale', 'state' => ErpOutbox::SENT, 'created_at' => $now, 'updated_at' => $now ) );
		$before = (int) wc_get_product( $a )->get_stock_quantity();
		$answer = $gate()->adjust( $a, -1, $taken );
		$check( ! $answer->isKnown() && $before === (int) wc_get_product( $a )->get_stock_quantity() && 0 === $ledger( $taken ) && 1 === count( $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . ErpOutbox::table() . ' WHERE operation_key = %s', $taken ) ) ), 'M-7 a change whose queue row cannot be written is refused: the figure stays and the ledger keeps no row (' . $answer->reason . ')' );
		$wpdb->delete( ErpOutbox::table(), array( 'operation_key' => $taken ), array( '%s' ) );

		$stale = $sale( $o3, 42 );
		update_option( ErpOutbox::VERSION_OPTION, '0' );
		$answer = $gate()->adjust( $a, -1, $stale );
		update_option( ErpOutbox::VERSION_OPTION, ErpOutbox::VERSION );
		$check( ! $answer->isKnown() && $before === (int) wc_get_product( $a )->get_stock_quantity() && 0 === $ledger( $stale ) && null === $row( $stale ), 'M-7 with the queue table out of date a change is refused, not applied unqueued (' . $answer->reason . ')' );

		// ---- the queued line decides: a restoration follows its sale, a larger line only frees what it queued ---------
		$kb = $sale( $o3, 43 );
		$gate()->adjust( $b, -1, $kb );
		StockMode::choose( StockIdentity::resolve( $b ), StockMode::ERP );
		$back = ErpOutbox::record( StockIdentity::resolve( $b ), StoreStockSource::ORDER, $sale( $o3, 43, 'release' ), 1, '', 0 );
		$lost = ErpOutbox::record( StockIdentity::resolve( $b ), StoreStockSource::ORDER, $sale( $o3, 44, 'release' ), 1, '', 0 );
		StockMode::choose( StockIdentity::resolve( $b ), '' );
		$r5 = $row( $sale( $o3, 43, 'release' ) );
		$check( is_object( $row( $kb ) ) && $back > 0 && is_object( $r5 ) && 'restoration' === $r5->reason && $kb === $r5->sale_key, 'US5 a restoration whose sale was queued is queued even after the item moved to the ERP source' );
		$check( 0 === $lost && null === $row( $sale( $o3, 44, 'release' ) ), 'US5 a restoration of a sale that was never queued queues nothing' );
		$resize = ErpOutbox::record( StockIdentity::resolve( $b ), StoreStockSource::ORDER, $sale( $o3, 45, 'resize1' ), -1, '', 0 );
		$check( 0 === $resize && null === $row( $sale( $o3, 45, 'resize1' ) ), 'Edge a larger line whose reservation was never queued queues nothing' );
		ErpExchange::flush();
		$quiet();

		// ---- FR-008: the key ----------------------------------------------------------------------------------------
		ErpKey::store( 't168-secret' );
		$stored = (string) get_option( ErpKey::OPTION );
		$check( 't168-secret' === ErpKey::get() && false === strpos( $stored, 't168-secret' ) && '' !== $stored, 'FR-008 the key is stored encrypted and read back' );
		ErpKey::store( '' );

		update_option( ErpExchange::SWITCH_OPTION, 'no' );
		$check( ! $watch(), 'FR-002 switching the exchange off removes the safety run' );

		return $ok;
	}
);
