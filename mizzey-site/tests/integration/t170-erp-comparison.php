<?php
/**
 * t170, the ERP stock exchange, the store's side, slice 3 (specs/079-erp-stock-exchange, US4; FR-005, AC-3): the
 * nightly comparison against the stand-in ERP seeded with two differences reports exactly those two, takes a change
 * still waiting off the store's figure first, lists the SKUs only one side knows, changes no figure and no queue row,
 * and sends one email; a failed snapshot is reported failed with one alert; the action is scheduled at 03:00 site time
 * while the switch is on and removed when it is off; the settings screen shows the last comparison. In-process. Every
 * product, option, ledger row and queue row it makes is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\Erp\ErpAlert;
use MizzeySite\Stock\Erp\ErpComparison;
use MizzeySite\Stock\Erp\ErpExchange;
use MizzeySite\Stock\Erp\ErpKey;
use MizzeySite\Stock\Erp\ErpOutbox;
use MizzeySite\Stock\Erp\ErpSettings;
use MizzeySite\Stock\Erp\StandInErp;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_workflows.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't170-erp-comparison', 'ERP-05, ERP-08, INT-16: the nightly comparison with the ERP, report only' ),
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
			ErpAlert::TO_OPTION           => 'stock@t170.test',
			ErpAlert::STATE_OPTION        => array(),
			ErpComparison::RESULT_OPTION  => array(),
		) );
		StoreStockSource::install();
		ErpOutbox::install();

		$tag   = 't170' . wp_rand( 1000, 9999 );
		$w     = new Workflows( $s );
		$a     = $w->simple( "{$tag}-A", null );
		$b     = $w->simple( "{$tag}-B", null );
		$c     = $w->simple( "{$tag}-C", null );
		$e     = $w->simple( "{$tag}-E", null );
		$items = array( $a, $b, $c, $e );
		$s->on_finish( static function () use ( $items, $wpdb ) {
			foreach ( $items as $id ) {
				$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
				$wpdb->delete( ErpOutbox::table(), array( 'item_id' => $id ), array( '%d' ) );
			}
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				foreach ( array( ErpExchange::HOOK, ErpExchange::WATCH_HOOK, ErpComparison::HOOK ) as $hook ) {
					as_unschedule_all_actions( $hook, array(), ErpExchange::GROUP );
				}
			}
		} );
		foreach ( array( $a => 20, $b => 10, $c => 6, $e => 4 ) as $id => $qty ) {
			$p = wc_get_product( $id );
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $qty );
			$p->save();
		}

		// The ERP knows A (less the sale still waiting), B and C differently, not E, and a SKU the store does not have.
		$erp  = new StandInErp( array( "{$tag}-A" => 20, "{$tag}-B" => 13, "{$tag}-C" => 2, "{$tag}-Z" => 9 ) );
		$bind = static fn () => $erp;
		add_filter( 'mizzey_erp_adapter', $bind );
		$mails = array();
		$catch = static function ( $short, $atts ) use ( &$mails ) {
			$mails[] = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $catch, 10, 2 );
		$s->on_finish( static function () use ( $bind, $catch ) {
			remove_filter( 'mizzey_erp_adapter', $bind );
			remove_filter( 'pre_wp_mail', $catch, 10 );
		} );
		$quiet = static function (): void {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
			}
		};

		// ---- FR-005: scheduled at 03:00 site time while the switch is on ---------------------------------------------
		update_option( ErpExchange::SWITCH_OPTION, 'yes' );
		$quiet();
		$next  = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( ErpComparison::HOOK, array(), ErpExchange::GROUP ) : false;
		$local = is_int( $next ) ? ( new \DateTimeImmutable( '@' . $next ) )->setTimezone( wp_timezone() )->format( 'H:i' ) : '';
		$check( '03:00' === $local && $next - time() <= DAY_IN_SECONDS, 'FR-005 switching the exchange on schedules the comparison at 03:00 site time (' . $local . ')' );

		// ---- US4 / AC-3: a waiting sale, then a report of exactly the two differences ----------------------------------
		$erp->mode = StandInErp::DOWN;
		$o = wc_create_order();
		$o->set_status( 'processing' );
		$o->save();
		$s->track_order( $o->get_id() );
		StockGateway::make()->adjust( $a, -1, sprintf( 'order-%d-item-1-g1-reserve', $o->get_id() ) );
		$quiet();
		$erp->mode = StandInErp::UP;
		$queue     = static fn (): array => $wpdb->get_col( 'SELECT CONCAT(operation_key, state) FROM ' . ErpOutbox::table() . ' WHERE item_id IN (' . implode( ',', array_map( 'intval', $items ) ) . ') ORDER BY id' );
		$figures   = static fn (): array => array_map( static fn ( $id ) => (int) wc_get_product( $id )->get_stock_quantity(), $items );
		$before    = array( $figures(), $queue(), $erp->figures );
		$result    = ErpComparison::run( time(), 2 );
		$ours      = array_values( array_filter( (array) ( $result['differences'] ?? array() ), static fn ( $d ) => 0 === strpos( (string) $d['sku'], $tag ) ) );
		$check( 'done' === ( $result['state'] ?? '' ) && 2 === count( $ours ) && "{$tag}-B" === $ours[0]['sku'] && 13 === $ours[0]['erp'] && 10 === $ours[0]['store'] && "{$tag}-C" === $ours[1]['sku'], 'AC-3 the stand-in with two differences reports exactly those two (' . count( $ours ) . ')' );
		$check( array( $figures(), $queue(), $erp->figures ) === $before && array() === $erp->received, 'AC-3 the comparison changes no store figure, no queue row and nothing in the ERP' );
		$check( in_array( "{$tag}-E", (array) $result['not_in_erp'], true ) && in_array( "{$tag}-Z", (array) $result['not_in_store'], true ), 'US4 the SKUs only one side knows are listed apart' );
		$check( 1 === count( $mails ) && array( 'stock@t170.test' ) === (array) ( $mails[0]['to'] ?? array() ), 'FR-005 the differences send one email to the alert addresses (' . count( $mails ) . ')' );

		ob_start();
		ErpSettings::renderComparison( array( 'title' => 'Last comparison' ) );
		$html = (string) ob_get_clean();
		$check( false !== strpos( $html, esc_html( "{$tag}-B" ) ) && false !== strpos( $html, 'Compare now' ), 'FR-005 the settings screen shows the last comparison and Compare now' );

		// ---- FR-005: a failed snapshot, reported once ------------------------------------------------------------------
		$erp->mode = StandInErp::DOWN;
		$failed    = ErpComparison::run( time() );
		ErpComparison::run( time() + 60 );
		$check( 'failed' === ( $failed['state'] ?? '' ) && 2 === count( $mails ), 'FR-005 a snapshot that fails is reported failed with one alert (' . count( $mails ) . ')' );
		$erp->mode = StandInErp::UP;

		update_option( ErpExchange::SWITCH_OPTION, 'no' );
		$gone = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( ErpComparison::HOOK, array(), ErpExchange::GROUP ) : false;
		$check( false === $gone, 'FR-005 switching the exchange off removes the comparison' );
		return $ok;
	}
);
