<?php
/**
 * t199, the low stock and out-of-stock alerts of the store's own stock (specs/093-own-stock-sheet-and-returns, slice 4;
 * AC-13, FR-024, FR-025; ADM-74, ADM-75). Real orders take real stock, and WooCommerce's own switches, recipient and
 * emails do the rest, in a background action that this scenario runs after each event: one low stock email when an order brings an item to its low amount, none for the next sale, one
 * out-of-stock email for the sale that empties it. The item's own amount beats the store's, a variation reads its own,
 * its product's or the store's, and an Arabic record names the source-language one. A sheet, a staff change, a put-back
 * and an item on the ERP source send none. A mail program that throws or refuses, or an error in something listening,
 * leaves the sale as it is. An order refused at its second line tells nobody.
 *
 * Mails are caught at wp_mail's own short circuit, so nothing leaves the machine. Every product, order, person, stock
 * record and setting is put back.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Checkout\OrderStock;
use MizzeySite\Emails\Transport;
use MizzeySite\Stock\Erp\ErpExchange;
use MizzeySite\Stock\Erp\ErpOutbox;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockAlerts;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSource;
use MizzeySite\Stock\StockSourceAdmin;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_workflows.php';
require_once __DIR__ . '/_sign_in.php';

/** The ERP stand-in: it takes every change, and keeps its own figure. */
final class T199Erp implements StockSource {
	public int $left = 4;
	public function name(): string { return 't199-erp'; }
	public function level( StockItem $item ): int { return $this->left; }
	public function adjust( StockItem $item, int $delta, string $operationKey ): int {
		$this->left += $delta;
		return $this->left;
	}
}

run(
	new Scenario( 't199-own-stock-alerts', "ADM-74/75: alerts on the store's own stock (specs/093 slice 4)" ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$previous = get_current_user_id();
		$s->on_finish( static function () use ( $previous ): void { wp_set_current_user( $previous ); } );

		// ---- The settings, the mail trap and one person who gets the notices -------------------------------------------
		StoreStockSource::install();
		ErpOutbox::install();
		sign_in_options( $s, array(
			FixtureStockSource::OPTION             => 'no',
			'woocommerce_manage_stock'             => 'yes',
			'woocommerce_notify_low_stock'         => 'yes',
			'woocommerce_notify_no_stock'          => 'yes',
			'woocommerce_notify_low_stock_amount'  => '2',
			'woocommerce_notify_no_stock_amount'   => '0',
			StockMode::DEFAULT_OPTION              => StockMode::STORE,
			StockMode::ERP_OFF_OPTION              => 'no',
			ErpExchange::SWITCH_OPTION             => 'no',
			ErpExchange::URL_OPTION                => '',
			ErpOutbox::STATE_OPTION                => array(),
			// Last: setting the two above stamps it, and the count below began before that.
			StockMode::SWITCHED_OPTION             => 0,
		) );
		$tag   = 't199' . wp_rand( 1000, 9999 );
		$staff = wp_insert_user( array( 'user_login' => "{$tag}staff", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}staff@example.test", 'role' => 'shop_manager', 'locale' => 'en_US' ) );
		if ( is_wp_error( $staff ) ) {
			$check( false, 'the staff account was made: ' . $staff->get_error_message() );
			return $ok;
		}
		$s->track_user( $staff );
		$address = "{$tag}staff@example.test";
		sign_in_options( $s, array( 'woocommerce_stock_email_recipient' => $address ) );

		$mails        = array();
		$mail_program = null; // 'throws' or 'refuses' in the last part.
		$trap         = static function ( $short, $atts ) use ( &$mails, &$mail_program ) {
			$mails[] = $atts;
			if ( 'throws' === $mail_program ) {
				throw new \RuntimeException( 'refused' );
			}
			return 'refuses' !== $mail_program;
		};
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$logged = array();
		$quiet  = static function ( $message, $level = '', $context = array(), $handler = null ) use ( &$logged ) {
			$source = $context['source'] ?? '';
			// WooCommerce asks once for each of its log handlers, and has two: the store's own log, and its remote one.
			if ( $handler instanceof \Automattic\WooCommerce\Internal\Logging\RemoteLogger ) {
				return StockGateway::LOG_SOURCE === $source || Transport::SOURCE === $source ? null : $message;
			}
			if ( StockGateway::LOG_SOURCE === $source && false !== strpos( (string) $message, 'stock alert of record' ) ) {
				$logged[] = (string) $message;
				return null;
			}
			return Transport::SOURCE === $source ? null : $message;
		};
		add_filter( 'woocommerce_logger_log_message', $quiet, 999, 4 );
		$raised = array();
		$heard  = static function ( $product ) use ( &$raised ): void {
			$raised[] = $product->get_id();
		};
		add_action( 'woocommerce_low_stock', $heard, 1 );
		add_action( 'woocommerce_no_stock', $heard, 1 );
		$erp  = new T199Erp();
		$bind = static fn () => $erp;
		add_filter( StockGateway::SOURCE_FILTER, $bind, 10 );
		$s->on_finish( static function () use ( $trap, $quiet, $heard, $bind ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			remove_filter( 'woocommerce_logger_log_message', $quiet, 999 );
			remove_action( 'woocommerce_low_stock', $heard, 1 );
			remove_action( 'woocommerce_no_stock', $heard, 1 );
			remove_filter( StockGateway::SOURCE_FILTER, $bind, 10 );
			delete_transient( 'mizzey_monitor_' . md5( 'integration|' . Transport::SOURCE ) );
			delete_transient( 'mizzey_monitor_' . md5( 'integration|' . StockGateway::LOG_SOURCE ) );
		} );
		WC()->mailer();

		// ---- The items ---------------------------------------------------------------------------------------------------
		$w   = new Workflows( $s );
		$ids = array();
		$s->on_finish( static function () use ( &$ids, $wpdb ): void {
			foreach ( $ids as $id ) {
				$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
				$wpdb->delete( ErpOutbox::table(), array( 'item_id' => $id ), array( '%d' ) );
			}
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				foreach ( $ids as $id ) {
					as_unschedule_all_actions( StockAlerts::HOOK, array( $id, StockAlerts::LOW ), StockAlerts::GROUP );
					as_unschedule_all_actions( StockAlerts::HOOK, array( $id, StockAlerts::OUT ), StockAlerts::GROUP );
				}
				as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
				as_unschedule_all_actions( ErpExchange::WATCH_HOOK, array(), ErpExchange::GROUP );
			}
		} );
		$amount = static fn ( int $id ): string => (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_low_stock_amount'", $id ) );
		// The item's own amount, saved through the stock panel as staff do: WooCommerce blanks it on an uncounted product.
		$own_amount = static function ( int $id, string $wanted ) use ( $staff, $previous, $amount, $check ): void {
			wp_set_current_user( $staff );
			$error = StockSourceAdmin::save( $id, null, '', '', $wanted );
			wp_set_current_user( $previous );
			if ( '' !== $error || $wanted !== $amount( $id ) ) {
				$check( false, "the panel stored the amount '{$wanted}' of {$id} ({$error}; stored '" . $amount( $id ) . "')" );
			}
		};
		// A product with its figure, and its own low stock amount when one is given.
		$item = static function ( string $name, int $left, string $amount = '' ) use ( $w, $tag, &$ids, $own_amount ): int {
			$id = $w->simple( "{$tag}-{$name}", null );
			$ids[ $name ] = $id;
			$p = wc_get_product( $id );
			$p->set_stock_quantity( $left );
			$p->save();
			if ( '' !== $amount ) {
				$own_amount( $id, $amount );
			}
			return $id;
		};
		// Read from the database, not from what this process kept.
		$level = static fn ( int $id ): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $id ) );
		// One order takes its pieces, as checkout does; answers the order's id, or 0 when it was refused.
		$sell = static function ( int $id, int $pieces ) use ( $s ): int {
			$o = wc_create_order();
			$o->add_product( wc_get_product( $id ), $pieces );
			$o->calculate_totals();
			$o->save();
			$s->track_order( $o->get_id() );
			return OrderStock::reserve( $o, StockGateway::make() ) ? $o->get_id() : 0;
		};
		// Our items' alerts that wait in the background queue.
		$waiting = static function () use ( &$ids ): array {
			$found = array();
			foreach ( $ids as $id ) {
				foreach ( array( StockAlerts::LOW, StockAlerts::OUT ) as $kind ) {
					$found = array_merge( $found, as_get_scheduled_actions( array( 'hook' => StockAlerts::HOOK, 'args' => array( $id, $kind ), 'group' => StockAlerts::GROUP, 'status' => 'pending', 'per_page' => 5 ), 'ids' ) );
				}
			}
			return $found;
		};
		// The subjects one event sent to the notice address: none while it runs, then those of the queued action.
		$sent = static function ( callable $event ) use ( &$mails, &$raised, $address, $waiting, $check ): array {
			$mails  = array();
			$raised = array();
			$event();
			if ( array() !== $mails || array() !== $raised ) {
				$check( false, 'FR-024 nothing is told inside the request that sells (' . count( $mails ) . ' mails)' );
			}
			foreach ( $waiting() as $action ) {
				\ActionScheduler::runner()->process_action( (int) $action, 't199' );
			}
			$subjects = array();
			foreach ( $mails as $mail ) {
				if ( false !== strpos( implode( ',', (array) $mail['to'] ), $address ) ) {
					$subjects[] = (string) $mail['subject'];
				}
			}
			return $subjects;
		};
		$is   = static fn ( array $subjects, string $start ): bool => 1 === count( $subjects ) && 0 === strpos( $subjects[0], $start );
		$seen = static fn ( array $subjects ): string => ' (' . wp_json_encode( $subjects ) . ')';

		// ---- Once for each crossing ----------------------------------------------------------------------------------------
		$sold  = $item( 'SOLD', 4 );
		$got   = $sent( static fn () => $sell( $sold, 1 ) );
		$check( array() === $got && 3 === $level( $sold ), 'AC-13 a sale that stays above the low amount sends none' . $seen( $got ) );
		$first = 0;
		$got   = $sent( static function () use ( $sell, $sold, &$first ): void { $first = $sell( $sold, 1 ); } );
		$check( $is( $got, 'Low stock' ) && 2 === $level( $sold ), 'AC-13 the order that brings it to the low amount sends one low stock email' . $seen( $got ) );
		$got = $sent( static fn () => OrderStock::reserve( wc_get_order( $first ), StockGateway::make() ) );
		$check( array() === $got && 2 === $level( $sold ), 'AC-13 the same order asked for again sends none' . $seen( $got ) );
		$got = $sent( static fn () => $sell( $sold, 1 ) );
		$check( array() === $got && 1 === $level( $sold ), 'AC-13 a second sale below the amount sends none' . $seen( $got ) );
		$last = 0;
		$got  = $sent( static function () use ( $sell, $sold, &$last ): void { $last = $sell( $sold, 1 ); } );
		$check( $is( $got, 'Out of stock' ) && 0 === $level( $sold ), 'AC-13 the sale that empties it sends one out-of-stock email' . $seen( $got ) );
		$got = $sent( static fn () => OrderStock::release( wc_get_order( $last ), StockGateway::make() ) );
		$check( array() === $got && 1 === $level( $sold ), 'AC-13 a put-back sends none' . $seen( $got ) );

		$emptied = $item( 'EMPTIED', 5 );
		$got     = $sent( static fn () => $sell( $emptied, 5 ) );
		$check( $is( $got, 'Out of stock' ) && 0 === $level( $emptied ), 'AC-13 an order that takes all of it sends the out-of-stock email only' . $seen( $got ) );

		// ---- An order refused at its second line -------------------------------------------------------------------------------
		$first_line  = $item( 'FIRST', 3 );
		$second_line = $item( 'SECOND', 1 );
		$both        = wc_create_order();
		$both->add_product( wc_get_product( $first_line ), 1 );
		$both->add_product( wc_get_product( $second_line ), 1 );
		foreach ( $both->get_items() as $line ) {
			if ( $line->get_product_id() === $second_line ) {
				$line->set_quantity( 2 );
				$line->save();
			}
		}
		$both->calculate_totals();
		$both->save();
		$s->track_order( $both->get_id() );
		$took = true;
		$got  = $sent( static function () use ( $both, &$took ): void { $took = OrderStock::reserve( $both, StockGateway::make() ); } );
		$check( false === $took && array() === $got && 3 === $level( $first_line ), 'FR-024 an order refused at its second line sends none' . $seen( $got ) );
		$own_shelf = new StoreStockSource();
		$own_shelf->set( StockIdentity::resolve( $second_line ), 9, "{$tag}-second", StoreStockSource::STAFF, 't199', $staff );
		$got = $sent( static function () use ( $both, &$took ): void { $took = OrderStock::reserve( wc_get_order( $both->get_id() ), StockGateway::make() ); } );
		$check( true === $took && $is( $got, 'Low stock' ) && 2 === $level( $first_line ), 'FR-024 its retry, once it is taken, sends one' . $seen( $got ) );

		// ---- Whose amount decides ------------------------------------------------------------------------------------------
		$higher = $item( 'HIGHER', 7, '6' );
		$got    = $sent( static fn () => $sell( $higher, 1 ) );
		$check( $is( $got, 'Low stock' ), "FR-025 the item's own amount, 6, is told of although the store's is 2" . $seen( $got ) );
		$zero = $item( 'ZERO', 3, '0' );
		$got  = $sent( static fn () => $sell( $zero, 1 ) );
		$check( array() === $got && 2 === $level( $zero ), "FR-025 an item whose own amount is 0 has no low stock alert at the store's 2" . $seen( $got ) );

		list( $parent, $sizes ) = $w->variable( "{$tag}-V", array( 'S' => null, 'L' => null ) );
		$ids += array( 'V' => $parent, 'VS' => $sizes[0], 'VL' => $sizes[1] );
		$own_amount( $parent, '4' );
		$own_amount( $sizes[0], '3' );
		$got = $sent( static fn () => $sell( $sizes[0], 1 ) );
		$check( array() === $got && 4 === $level( $sizes[0] ), "FR-025 a variation with its own amount, 3, does not follow its product's 4" . $seen( $got ) );
		$got = $sent( static fn () => $sell( $sizes[0], 1 ) );
		$check( $is( $got, 'Low stock' ), 'FR-025 the variation reaches its own amount' . $seen( $got ) );
		$got = $sent( static fn () => $sell( $sizes[1], 1 ) );
		$check( $is( $got, 'Low stock' ) && 4 === $level( $sizes[1] ), "FR-025 a variation with none follows its product's" . $seen( $got ) );
		$own_amount( $parent, '' );
		$got = $sent( static fn () => $sell( $sizes[1], 1 ) );
		$check( array() === $got && 3 === $level( $sizes[1] ), "FR-025 and the store's when the product has none" . $seen( $got ) );
		$got = $sent( static fn () => $sell( $sizes[1], 1 ) );
		$check( $is( $got, 'Low stock' ), "FR-025 the store's amount is reached" . $seen( $got ) );

		list( $pool, $pooled ) = $w->variable( "{$tag}-P", array( 'S' => null, 'L' => null ) );
		$ids += array( 'P' => $pool, 'PS' => $pooled[0], 'PL' => $pooled[1] );
		foreach ( $pooled as $id ) {
			$p = wc_get_product( $id );
			$p->set_manage_stock( false );
			$p->save();
		}
		$p = wc_get_product( $pool );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 6 );
		$p->set_low_stock_amount( '5' );
		$p->save();
		$got = $sent( static fn () => $sell( $pooled[0], 1 ) );
		$check( $is( $got, 'Low stock' ) && array( $pool ) === $raised, 'FR-025 a shared figure follows the amount of the product that holds it, and names that product' . $seen( $got ) );

		// ---- The language bought in ----------------------------------------------------------------------------------------
		$english = $item( 'LANG', 3 );
		$arabic  = $w->translate( 'duplicate', $english );
		$check( $arabic > 0, 'the Arabic record of an item was made' );
		if ( $arabic > 0 ) {
			$got = $sent( static fn () => $sell( $arabic, 1 ) );
			$check( $is( $got, 'Low stock' ) && array( $english ) === $raised, 'FR-024 bought in Arabic, the alert is one and names the source-language record' . $seen( $got ) . ' ' . wp_json_encode( $raised ) );
		}

		// ---- What sends none -----------------------------------------------------------------------------------------------
		$staffed = $item( 'STAFF', 9 );
		$own     = new StoreStockSource();
		$got     = $sent( static fn () => $own->set( StockIdentity::resolve( $staffed ), 1, "{$tag}-staff", StoreStockSource::STAFF, 't199', $staff ) );
		$check( array() === $got && array() === $raised && 1 === $level( $staffed ), 'AC-13 a staff change sends none' . $seen( $got ) );
		$listed  = $item( 'SHEET', 9 );
		$outcome = '';
		$got     = $sent( static function () use ( $own, $listed, $tag, $staff, &$outcome ): void {
			$outcome = $own->count( StockIdentity::resolve( $listed ), 0, time(), "{$tag}-sheet", 't199', $staff )['outcome'];
		} );
		$check( 'applied' === $outcome && array() === $got && array() === $raised && 0 === $level( $listed ), "AC-13 a sheet's count sends none ({$outcome})" . $seen( $got ) );
		$other = $item( 'ERP', 3 );
		StockMode::choose( StockIdentity::resolve( $other ), StockMode::ERP );
		$took = 0;
		$got  = $sent( static function () use ( $sell, $other, &$took ): void { $took = $sell( $other, 2 ); } );
		$check( $took > 0 && 2 === $erp->left && array() === $got && array() === $raised, 'AC-13 an item on the ERP source sends none' . $seen( $got ) );

		// ---- WooCommerce's own switch ----------------------------------------------------------------------------------------
		update_option( 'woocommerce_notify_low_stock', 'no' );
		$muted = $item( 'MUTED', 3 );
		$got   = $sent( static fn () => $sell( $muted, 1 ) );
		$check( array() === $got && array( $muted ) === $raised, "FR-024 WooCommerce's own switch, turned off, stops the email" . $seen( $got ) );
		update_option( 'woocommerce_notify_low_stock', 'yes' );

		// ---- The amount stays on the product -----------------------------------------------------------------------------------
		wp_set_current_user( $staff );
		$kept   = $item( 'KEPT', 9 );
		$error  = StockSourceAdmin::save( $kept, null, '', '', '7' );
		$check( '' === $error && '7' === $amount( $kept ), "FR-025 the panel saves the item's amount ({$error})" );
		// WooCommerce's editor sends no stock fields here, and so asks for an uncounted product without an amount.
		$p = wc_get_product( $kept );
		$p->set_manage_stock( false );
		$p->set_low_stock_amount( '' );
		$p->save();
		$check( '7' === $amount( $kept ), 'FR-025 a save by WooCommerce does not blank the amount (' . $amount( $kept ) . ')' );
		$error = StockSourceAdmin::save( $kept, null, '', '', '1.5' );
		$check( '' !== $error && '7' === $amount( $kept ), 'FR-025 anything but a whole number is refused, and the amount stays' );
		$error = StockSourceAdmin::save( $kept, null, '', '', '' );
		$check( '' === $error && '' === $amount( $kept ), "FR-025 blank goes back to the store's amount" );
		wp_set_current_user( $previous );

		// ---- A failing email, or an error in something listening, never touches the sale -----------------------------------------
		foreach ( array( 'throws', 'refuses' ) as $mode ) {
			$mail_program = $mode;
			$failing      = $item( strtoupper( $mode ), 3 );
			$took         = 0;
			$got          = $sent( static function () use ( $sell, $failing, &$took ): void { $took = $sell( $failing, 1 ); } );
			$check( 1 === count( $got ) && $took > 0 && 2 === $level( $failing ) && OrderStock::active( wc_get_order( $took ) ), "AC-13 a mail program that {$mode}: the sale stands" . $seen( $got ) );
		}
		$mail_program = null;
		$breaks       = static function (): void { throw new \Error( 't199 listener' ); };
		add_action( 'woocommerce_low_stock', $breaks, 2 );
		$logged = array();
		$broken = $item( 'BROKEN', 3 );
		$took   = 0;
		try {
			$sent( static function () use ( $sell, $broken, &$took ): void { $took = $sell( $broken, 1 ); } );
		} finally {
			remove_action( 'woocommerce_low_stock', $breaks, 2 );
		}
		$check( $took > 0 && 2 === $level( $broken ), 'AC-13 an error in something listening: the sale stands' );
		$check( 1 === count( $logged ), 'AC-13 an error in something listening is logged, once' . $seen( $logged ) );

		return $ok;
	}
);
