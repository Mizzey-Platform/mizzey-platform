<?php
/**
 * t170, the ERP stock exchange, the store's side, slice 3 (specs/079-erp-stock-exchange, US4; FR-005, AC-3): the
 * nightly comparison against the stand-in ERP seeded with two differences reports exactly those two, takes a change
 * still waiting off the store's figure first, lists the SKUs only one side knows, changes no figure and no queue row,
 * and sends one email; a language copy is compared once, as its source record, and a variation whose stock is on its
 * parent is compared on the parent; a failed snapshot is reported failed with one alert; the action is scheduled at
 * 03:00 site time while the switch is on and removed when it is off; the settings screen shows the last comparison,
 * each SKU with its product. In-process. Every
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
	new Scenario( 't170-erp-comparison', 'ERP-07, ERP-08, INT-16: the nightly comparison with the ERP, report only' ),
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
		// A variable product whose variation keeps no stock of its own: its stock is the parent's.
		list( $p, $vs ) = $w->variable( "{$tag}-P", array( 'S' => null ) );
		$v     = $vs[0];
		$items = array( $a, $b, $c, $e, $p, $v );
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
		foreach ( array( $a => 20, $b => 10, $c => 6, $e => 4, $p => 7 ) as $id => $qty ) {
			$product = wc_get_product( $id );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $qty );
			$product->save();
		}
		$variation = wc_get_product( $v );
		$variation->set_manage_stock( false );
		$variation->save();
		// A language copy of B shares its SKU and its stock (when WPML is active on this site).
		$wpml = defined( 'ICL_SITEPRESS_VERSION' );
		$copy = $wpml ? $w->translate( 'duplicate', $b ) : 0;

		// The ERP knows A (less the sale still waiting), B and C differently, not E, and a SKU the store does not have.
		$erp  = new StandInErp( array( "{$tag}-A" => 20, "{$tag}-B" => 13, "{$tag}-C" => 2, "{$tag}-Z" => 9, "{$tag}-P" => 7, "{$tag}-P-S" => 7 ) );
		$bind = static fn () => $erp;
		add_filter( 'mizzey_erp_adapter', $bind );
		$mails = array();
		$catch = static function ( $short, $atts ) use ( &$mails ) {
			// Only the ERP alert is counted: other mail (WooCommerce's new order note to the admin, from the orders
			// these scenarios create) is held back too, but it is not what is being proved.
			if ( in_array( 'stock@t170.test', (array) ( $atts['to'] ?? array() ), true ) ) {
				$mails[] = $atts;
			}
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
		sleep( 1 ); // The sale above is before the run starts, so it is not "changed during the comparison".
		$result    = ErpComparison::run( time(), 2 );
		$ours      = array_values( array_filter( (array) ( $result['differences'] ?? array() ), static fn ( $d ) => 0 === strpos( (string) $d['sku'], $tag ) ) );
		$check( 'done' === ( $result['state'] ?? '' ) && 2 === count( $ours ) && "{$tag}-B" === $ours[0]['sku'] && 13 === $ours[0]['erp'] && 10 === $ours[0]['store'] && "{$tag}-C" === $ours[1]['sku'], 'AC-3 the stand-in with two differences reports exactly those two (' . count( $ours ) . ')' );
		$check( array( $figures(), $queue(), $erp->figures ) === $before && array() === $erp->received, 'AC-3 the comparison changes no store figure, no queue row and nothing in the ERP' );
		$check( $b === $ours[0]['item'] && '' !== (string) $ours[0]['name'], 'US4 each difference names its product' );
		$unknown = array_column( (array) $result['not_in_erp'], 'sku' );
		$check( in_array( "{$tag}-E", $unknown, true ) && in_array( "{$tag}-Z", (array) $result['not_in_store'], true ), 'US4 the SKUs only one side knows are listed apart' );
		$listed = array_merge( array_column( (array) $result['differences'], 'item' ), array_column( (array) $result['not_in_erp'], 'item' ) );
		$check( ! $wpml || ( $copy > 0 && ! in_array( $copy, $listed, true ) ), 'US4 a language copy is compared once, as its source record (copy ' . $copy . ')' );
		$check( ! in_array( $p, $listed, true ) && ! in_array( $v, $listed, true ) && ! in_array( "{$tag}-P-S", (array) $result['not_in_store'], true ), 'US4 a variation whose stock is on its parent is compared on the parent, and its SKU is known' );
		$check( 1 === count( $mails ) && array( 'stock@t170.test' ) === (array) ( $mails[0]['to'] ?? array() ), 'FR-005 the differences send one email to the alert addresses (' . count( $mails ) . ')' );

		ob_start();
		ErpSettings::renderComparison( array( 'title' => 'Last comparison' ) );
		$html = (string) ob_get_clean();
		$check( false !== strpos( $html, esc_html( "{$tag}-B" ) ) && false !== strpos( $html, esc_url( (string) get_edit_post_link( $b, 'raw' ) ) ) && false !== strpos( $html, 'Compare now' ), 'FR-005 the settings screen shows the last comparison, each SKU with its product link, and Compare now' );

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
