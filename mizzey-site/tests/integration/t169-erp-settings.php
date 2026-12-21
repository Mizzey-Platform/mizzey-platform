<?php
/**
 * t169, the ERP stock exchange, the store's side, slice 2 (specs/079-erp-stock-exchange, US3; FR-004, FR-006, FR-007):
 * a feed "set" applied as the ERP's figure less the store's changes still waiting for that item, and never queued back;
 * the settings screen's fields (the address https only, the key stored encrypted and never shown, the alert
 * addresses), its queue counts and its four actions against the stand-in ERP (Discard included), an action link refused
 * without its nonce or to a customer; the list of items without a SKU; the alert sent once per incident. In-process. Every product, option, ledger row and queue row it makes is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Stock\Erp\ErpAlert;
use MizzeySite\Stock\Erp\ErpExchange;
use MizzeySite\Stock\Erp\ErpKey;
use MizzeySite\Stock\Erp\ErpOutbox;
use MizzeySite\Stock\Erp\ErpSettings;
use MizzeySite\Stock\Erp\StandInErp;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockFeedRoute;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_workflows.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

run(
	new Scenario( 't169-erp-settings', 'ERP-04, ERP-06, ERP-07, INT-16: the ERP stock exchange, feed figure, settings screen and alert' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		sign_in_options( $s, array(
			FixtureStockSource::OPTION   => 'no',
			'woocommerce_manage_stock'   => 'yes',
			StockMode::DEFAULT_OPTION    => StockMode::STORE,
			StockMode::ERP_OFF_OPTION    => 'no',
			ErpExchange::SWITCH_OPTION   => 'no',
			ErpExchange::URL_OPTION      => '',
			ErpOutbox::STATE_OPTION      => array(),
			ErpKey::OPTION               => '',
			ErpAlert::TO_OPTION          => '',
			ErpAlert::STATE_OPTION       => array(),
		) );
		StoreStockSource::install();
		ErpOutbox::install();

		$tag  = 't169' . wp_rand( 1000, 9999 );
		$w    = new Workflows( $s );
		$a    = $w->simple( "{$tag}-A", null );
		$bare = $w->simple( "{$tag}-N", null );
		$items = array( $a, $bare );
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
		foreach ( array( $a => 20, $bare => 5 ) as $id => $qty ) {
			$p = wc_get_product( $id );
			$p->set_manage_stock( true );
			$p->set_stock_quantity( $qty );
			if ( $id === $bare ) {
				$p->set_sku( '' );
			}
			$p->save();
		}

		// The screen lists at most 50 items without a SKU, oldest first (spec 079). Fixtures other scenarios left in the
		// database would fill that list before this scenario's own item, so their stock management is switched off for
		// the run and restored when it ends.
		$aside = array_values( array_diff( (array) ErpSettings::itemsWithoutSku( 5000 ), array( $bare ) ) );
		foreach ( $aside as $id ) {
			update_post_meta( $id, '_manage_stock', 'no' );
		}
		$s->on_finish( static function () use ( $aside ) {
			foreach ( $aside as $id ) {
				update_post_meta( $id, '_manage_stock', 'yes' );
			}
		} );

		$erp  = new StandInErp( array( "{$tag}-A" => 100 ) );
		$bind = static fn () => $erp;
		add_filter( 'mizzey_erp_adapter', $bind );
		$mails = array();
		$catch = static function ( $short, $atts ) use ( &$mails ) {
			// Only the ERP alert is counted: other mail (WooCommerce's new order note to the admin, from the orders
			// these scenarios create) is held back too, but it is not what is being proved.
			if ( in_array( 'stock@t169.test', (array) ( $atts['to'] ?? array() ), true ) ) {
				$mails[] = $atts;
			}
			return true;
		};
		add_filter( 'pre_wp_mail', $catch, 10, 2 );
		$s->on_finish( static function () use ( $bind, $catch ) {
			remove_filter( 'mizzey_erp_adapter', $bind );
			remove_filter( 'pre_wp_mail', $catch, 10 );
		} );
		$rows  = static fn ( int $id ) => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . ErpOutbox::table() . ' WHERE item_id = %d ORDER BY id', $id ) );
		$quiet = static function (): void {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
			}
		};
		$send  = static function () use ( $quiet ): void {
			update_option( ErpOutbox::STATE_OPTION, array() );
			ErpExchange::send();
			$quiet();
		};
		$feed  = static function ( array $entries ): array {
			$request = new \WP_REST_Request( 'POST', '/mizzey/v1/stock/feed' );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array( 'items' => $entries ) ) );
			$response = StockFeedRoute::feed( $request );
			return $response instanceof \WP_REST_Response ? ( $response->get_data()['items'][0] ?? array() ) : array();
		};

		update_option( ErpExchange::SWITCH_OPTION, 'yes' );
		$quiet();

		// ---- US3 / FR-004: the ERP's figure less the store's changes still waiting ----------------------------------
		$o = wc_create_order();
		$o->set_status( 'processing' );
		$o->save();
		$s->track_order( $o->get_id() );
		StockGateway::make()->adjust( $a, -1, sprintf( 'order-%d-item-1-g1-reserve', $o->get_id() ) );
		StockGateway::make()->adjust( $a, -1, sprintf( 'order-%d-item-2-g1-reserve', $o->get_id() ) );
		$quiet();
		$check( 2 === count( $rows( $a ) ) && 18 === (int) wc_get_product( $a )->get_stock_quantity(), 'US3 two sales of one wait in the queue (' . count( $rows( $a ) ) . ')' );
		$got = $feed( array( array( 'sku' => "{$tag}-A", 'key' => "{$tag}-s1", 'set' => 10 ) ) );
		$check( 'applied' === ( $got['status'] ?? '' ) && 8 === (int) ( $got['level'] ?? -1 ) && 8 === (int) wc_get_product( $a )->get_stock_quantity(), 'AC-US3 a set of 10 with two unsent sales of one leaves 8 (' . wp_json_encode( $got ) . ')' );
		$check( 2 === count( $rows( $a ) ), 'FR-004 the feed\'s change is never queued back to the ERP' );
		$again = $feed( array( array( 'sku' => "{$tag}-A", 'key' => "{$tag}-s1", 'set' => 10 ) ) );
		$check( 'already-applied' === ( $again['status'] ?? '' ) && 8 === (int) wc_get_product( $a )->get_stock_quantity(), 'FR-004 the same key twice changes nothing' );
		ErpExchange::flush();
		$quiet();
		$send();
		$check( array( 'sent', 'sent' ) === array_column( $rows( $a ), 'state' ), 'US3 the two sales reach the stand-in ERP' );
		$feed( array( array( 'sku' => "{$tag}-A", 'key' => "{$tag}-s2", 'set' => 10 ) ) );
		$check( 10 === (int) wc_get_product( $a )->get_stock_quantity(), 'FR-004 once the sales are sent, a set of 10 is 10' );

		// ---- FR-006: the fields ----------------------------------------------------------------------------------------
		$check( '' === ErpSettings::sanitizeUrl( 'http://erp.example', array( 'id' => ErpExchange::URL_OPTION ), 'http://erp.example' ) && 'https://erp.example/stock' === ErpSettings::sanitizeUrl( 'https://erp.example/stock', array( 'id' => ErpExchange::URL_OPTION ), 'https://erp.example/stock' ), 'FR-006 the address takes https only' );
		$check( null === ErpSettings::sanitizeKey( 't169-secret', array( 'id' => ErpSettings::KEY_FIELD ), 't169-secret' ) && 't169-secret' === ErpKey::get() && false === strpos( (string) get_option( ErpKey::OPTION ), 't169-secret' ), 'FR-006 FR-008 a key typed in is stored encrypted, and WooCommerce saves nothing itself' );
		// The edit link is given only to someone who may edit the product, as on the real screen.
		$viewer = get_current_user_id();
		list( $editor ) = two_factor_user( $s, 'administrator' );
		wp_set_current_user( $editor->ID );
		ob_start();
		foreach ( ErpSettings::settings( array(), 'inventory' ) as $field ) {
			if ( ErpSettings::KEY_TYPE === $field['type'] ) {
				ErpSettings::renderKey( $field );
			} elseif ( ErpSettings::STATUS_TYPE === $field['type'] ) {
				ErpSettings::renderStatus( $field );
			}
		}
		$html = (string) ob_get_clean();
		wp_set_current_user( $viewer );
		$check( false === strpos( $html, 't169-secret' ) && false === strpos( $html, (string) get_option( ErpKey::OPTION ) ), 'FR-006 FR-008 the screen never shows the key back' );
		$check( 1 === preg_match( '/post=' . $bare . '(&#038;|&amp;|&)/', $html ) && 0 === preg_match( '/post=' . $a . '(&#038;|&amp;|&)/', $html ), 'FR-006 the item without a SKU is listed, the one with a SKU is not' );
		$check( false !== strpos( $html, 'five minutes' ), 'FR-006 the screen names the five-minute safety check' );
		ErpKey::store( '' );

		// ---- FR-006: the actions ---------------------------------------------------------------------------------------
		$check( true === ErpSettings::act( 'test', time() )['ok'], 'FR-006 Test connection answers through health()' );
		$erp->mode = StandInErp::DOWN;
		$check( false === ErpSettings::act( 'test', time() )['ok'], 'FR-006 Test connection reports an ERP that does not answer' );
		$erp->mode = StandInErp::UP;
		$wpdb->update( ErpOutbox::table(), array( 'state' => 'parked' ), array( 'item_id' => $a ), array( '%s' ), array( '%d' ) );
		$counts = ErpOutbox::counts( time() - DAY_IN_SECONDS );
		$check( 2 === $counts['parked'], 'FR-006 the queue counts parked rows (' . wp_json_encode( $counts ) . ')' );
		$check( true === ErpSettings::act( 'retry', time() )['ok'] && array( 'waiting', 'waiting' ) === array_column( $rows( $a ), 'state' ), 'FR-006 Retry parked puts the rows back in the queue' );
		( new ErpOutbox() )->pause( time() + 1800, 3 );
		$check( true === ErpSettings::act( 'send', time() )['ok'] && 0 === ErpOutbox::state()['until'], 'FR-006 Send now lifts the pause' );
		ErpExchange::flush();
		$quiet();
		$send();
		$check( array( 'sent', 'sent' ) === array_column( $rows( $a ), 'state' ), 'FR-006 after Send now the sender delivers the two changes' );

		// ---- FR-006: Discard settles one parked change for good -----------------------------------------------------
		$first = (int) $rows( $a )[0]->id;
		$wpdb->update( ErpOutbox::table(), array( 'state' => 'parked' ), array( 'id' => $first ), array( '%s' ), array( '%d' ) );
		$check( true === ErpSettings::act( 'discard', time(), $first )['ok'] && ErpOutbox::DISCARDED === $rows( $a )[0]->state && 0 === ErpOutbox::counts( time() - DAY_IN_SECONDS )['parked'], 'FR-006 Discard drops the parked change, and it is no longer counted' );
		$check( false === ErpSettings::act( 'discard', time(), $first )['ok'], 'FR-006 a change already discarded is not discarded twice' );

		// ---- FR-006: an action link without its nonce, or from a customer, is refused ------------------------------
		$was     = get_current_user_id();
		$get     = $_GET;
		$request = $_REQUEST;
		$refused = static function () {
			$stop = static fn () => static function ( $message, $title = '', $args = array() ): void {
				$code = is_array( $args ) ? (int) ( $args['response'] ?? 0 ) : 0;
				throw new \RuntimeException( $code . ' ' . wp_strip_all_tags( is_string( $message ) ? $message : '' ) );
			};
			add_filter( 'wp_die_handler', $stop );
			try {
				ob_start();
				ErpSettings::handle();
				return 'not refused';
			} catch ( \RuntimeException $e ) {
				return $e->getMessage();
			} finally {
				ob_end_clean();
				remove_filter( 'wp_die_handler', $stop );
			}
		};
		list( $admin )    = two_factor_user( $s, 'administrator' );
		list( $customer ) = two_factor_user( $s, 'customer' );
		$_GET     = array( 'action' => ErpSettings::ACTION, 'do' => 'send' );
		$_REQUEST = $_GET;
		( new ErpOutbox() )->pause( time() + 1800, 3 );
		wp_set_current_user( $admin->ID );
		$died = $refused();
		$check( 0 === strpos( $died, '403' ) && 0 < ErpOutbox::state()['until'], 'FR-006 a Send now link without its nonce is refused and changes nothing (' . $died . ')' );
		wp_set_current_user( $customer->ID );
		$died = $refused();
		$check( 0 === strpos( $died, '403' ) && false !== strpos( $died, 'not allowed' ), 'FR-006 a customer following the link gets 403 (' . $died . ')' );
		wp_set_current_user( $was );
		$_GET     = $get;
		$_REQUEST = $request;
		update_option( ErpOutbox::STATE_OPTION, array() );

		// ---- FR-007: one alert per incident ------------------------------------------------------------------------------
		update_option( ErpAlert::TO_OPTION, 'stock@t169.test' );
		$o2 = wc_create_order();
		$o2->set_status( 'processing' );
		$o2->save();
		$s->track_order( $o2->get_id() );
		$erp->mode = StandInErp::DOWN;
		StockGateway::make()->adjust( $a, -1, sprintf( 'order-%d-item-1-g1-reserve', $o2->get_id() ) );
		$quiet();
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . ErpOutbox::table() . " SET created_at = %s WHERE item_id = %d AND state = 'waiting'", gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS ), $a ) );
		ErpAlert::check( time() );
		ErpAlert::check( time() + 300 );
		$check( 1 === count( $mails ) && array( 'stock@t169.test' ) === (array) ( $mails[0]['to'] ?? array() ), 'FR-007 a change waiting more than an hour sends one alert to the screen\'s addresses (' . count( $mails ) . ')' );
		$erp->mode = StandInErp::UP;
		ErpExchange::flush();
		$quiet();
		$send();
		ErpAlert::check( time() + 600 );
		$check( 2 === count( $mails ), 'FR-007 the queue draining sends one closing note' );

		update_option( ErpExchange::SWITCH_OPTION, 'no' );
		return $ok;
	}
);
