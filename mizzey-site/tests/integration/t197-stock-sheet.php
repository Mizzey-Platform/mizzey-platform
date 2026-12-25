<?php
/**
 * t197, specs/093-own-stock-sheet-and-returns, over HTTP as signed-in staff, as a browser does. Part A (slice 1, the
 * sheet read and checked): a Shop manager downloads every item, one category and a selection; staff without the
 * permission get 403 on the screen and on every request, their nonces being valid; a sheet with a row of every kind is
 * uploaded and checked, and each kind is counted and said; a variation on its product's stock, the SKU of an Arabic
 * record and an item on the ERP land where they should; and every stock figure and the stock history are the same
 * before and after. Part B (slice 2, the apply and its undo): a first load, sales and a cancellation after the count,
 * a staff change, a switch to the ERP, batches cut short and sent twice at once, the undo after a sale, and what is
 * queued for the ERP.
 *
 * Everything made here (products, a category, users, history rows, the sheet) is removed when the scenario finishes. A
 * sheet someone left open on the site is not touched: the scenario stops and says so. Part B does not run on a site that
 * keeps an applied sheet, which its own would push out.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Catalogue\Import\Workbook;
use MizzeySite\Checkout\OrderStock;
use MizzeySite\Roles\StockSheetCapability;
use MizzeySite\Stock\Erp\ErpExchange;
use MizzeySite\Stock\Erp\ErpOutbox;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\Sheet\SheetItems;
use MizzeySite\Stock\Sheet\SheetRows;
use MizzeySite\Stock\Sheet\StockSheetScreen;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StoreStockSource;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_workflows.php';

/**
 * A signed-in Shop manager and their cookies, enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t197_staff( Scenario $s, bool $allowed ): array {
	list( $user, ) = two_factor_user( $s, 'shop_manager' );
	if ( ! $allowed ) {
		$user->add_cap( StockSheetCapability::CAP, false );
	}
	if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
		two_factor_enrol( $user );
	}
	$expiry  = time() + HOUR_IN_SECONDS;
	$token   = \WP_Session_Tokens::get_instance( $user->ID )->create( $expiry );
	$cookies = array();
	foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $scheme ) {
		$cookies[] = new \WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $user->ID, $expiry, $scheme, $token ) ) );
	}
	return array( get_userdata( $user->ID ), $cookies );
}

/** One of the screen's requests, with its nonce unless it is left out. */
function t197_post( array $staff, string $action, array $fields = array(), bool $nonce = true ): array {
	$url = admin_url( 'admin-post.php?action=' . $action ) . ( $nonce ? '&_wpnonce=' . two_factor_nonce( $staff[0], $staff[1], $action ) : '' );
	return two_factor_http( 'POST', $url, $fields, $staff[1] );
}

/** An upload as a browser sends it. */
function t197_upload( array $staff, string $csv, string $started, bool $nonce = true ): array {
	$edge = 'mizzey' . wp_generate_password( 20, false );
	$body = "--{$edge}\r\nContent-Disposition: form-data; name=\"started\"\r\n\r\n{$started}\r\n"
		. "--{$edge}\r\nContent-Disposition: form-data; name=\"sheet\"; filename=\"count.csv\"\r\nContent-Type: text/csv\r\n\r\n{$csv}\r\n--{$edge}--\r\n";
	$url  = admin_url( 'admin-post.php?action=' . StockSheetScreen::UPLOAD ) . ( $nonce ? '&_wpnonce=' . two_factor_nonce( $staff[0], $staff[1], StockSheetScreen::UPLOAD ) : '' );
	$r    = wp_remote_post( $url, array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $staff[1], 'body' => $body, 'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $edge ) ) ); // storefront-guard: exempt, an administration request and not a storefront page.
	return is_wp_error( $r ) ? array( 'status' => 0, 'location' => $r->get_error_message() ) : array( 'status' => (int) wp_remote_retrieve_response_code( $r ), 'location' => (string) wp_remote_retrieve_header( $r, 'location' ) );
}

/** The bulk action of the products list. */
function t197_selection( array $staff, array $ids ): array {
	return two_factor_http( 'GET', add_query_arg( array( 'post_type' => 'product', 'action' => StockSheetScreen::BULK, 'post' => $ids, '_wpnonce' => two_factor_nonce( $staff[0], $staff[1], 'bulk-posts' ) ), admin_url( 'edit.php' ) ), array(), $staff[1] );
}

/** The rows of a downloaded sheet by SKU, or null when the answer is not a workbook. A SKU on two rows is listed twice. */
function t197_sheet( array $answer ): ?array {
	if ( 200 !== $answer['status'] || ! str_starts_with( $answer['body'], 'PK' ) ) {
		return null;
	}
	$file = wp_tempnam( 't197' );
	file_put_contents( $file, $answer['body'] );
	try {
		$read = Workbook::read( $file );
	} finally {
		unlink( $file );
	}
	$rows = array();
	foreach ( $read['rows'] as $row ) {
		$rows[ $row['cells'][0] ][] = $row['cells'];
	}
	return $rows;
}

/** Every stock field and the whole stock history, as one text to compare. */
function t197_stock(): string {
	global $wpdb;
	$table = StoreStockSource::table();
	return wp_json_encode( array(
		$wpdb->get_row( "SELECT COUNT(*), SUM(CRC32(CONCAT_WS('|', post_id, meta_key, meta_value))) FROM {$wpdb->postmeta} WHERE meta_key IN ('_stock', '_stock_status', '_manage_stock')", ARRAY_N ),
		$wpdb->get_row( "SELECT COUNT(*), SUM(CRC32(CONCAT_WS('|', product_id, stock_quantity, stock_status))) FROM {$wpdb->prefix}wc_product_meta_lookup", ARRAY_N ),
		$wpdb->get_row( "SELECT COUNT(*), SUM(CRC32(CONCAT_WS('|', id, item_id, delta, level_after, state))) FROM {$table}", ARRAY_N ),
	) );
}

$t197_part_a = static function ( Scenario $s ): bool {
	global $wpdb;
	$ok    = true;
	$check = static function ( bool $pass, string $label ) use ( $s, &$ok ): void {
		$ok = $ok && $pass;
		$s->note( ( $pass ? 'PASS  ' : 'FAIL  ' ) . $label );
	};
	SheetRows::install();
	StoreStockSource::install();
	StockSheetCapability::grant();
	if ( ! SheetRows::ready() ) {
		$check( false, 'FR-026 the two tables are installed' );
		return $ok;
	}
	if ( null !== SheetRows::current() ) {
		$check( false, 'a stock sheet is already open on this site: discard it on Products, Stock sheet, and run again' );
		return $ok;
	}
	sign_in_options( $s, array( 'woocommerce_manage_stock' => 'yes', StockMode::DEFAULT_OPTION => StockMode::STORE, StockMode::ERP_OFF_OPTION => 'no', StockMode::SWITCHED_OPTION => 0 ) );

	// ---- The items ---------------------------------------------------------------------------------------------
	$tag    = 't197' . wp_rand( 1000, 9999 );
	$w      = new Workflows( $s );
	$ledger = array();
	$s->on_finish( static function () use ( &$ledger ) {
		global $wpdb;
		foreach ( $ledger as $id ) {
			$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
		}
	} );
	$s->on_finish( static function () {
		$open = SheetRows::current();
		if ( null !== $open ) {
			SheetRows::discard( $open['id'], true );
		}
	} );
	$ids = array();
	foreach ( array( 'CHANGE', 'ZERO', 'SAME', 'BLANK', 'BAD', 'TWICE', 'ERP', 'STAFF', 'RECOUNT', 'ARABIC' ) as $name ) {
		$ids[ $name ] = $w->simple( "{$tag}-{$name}", null );
		$ledger[]     = $ids[ $name ];
	}
	foreach ( array( 'FIRST', 'VIRTUAL' ) as $name ) {
		$ids[ $name ] = $w->simple( "{$tag}-{$name}", null );
		$ledger[]     = $ids[ $name ];
		$p            = wc_get_product( $ids[ $name ] );
		$p->set_manage_stock( false );
		$p->set_virtual( 'VIRTUAL' === $name );
		$p->save();
	}
	$ids['NOSKU'] = $w->simple( "{$tag}-NOSKU", null );
	$ledger[]     = $ids['NOSKU'];
	$p            = wc_get_product( $ids['NOSKU'] );
	$p->set_sku( '' );
	$p->save();
	update_post_meta( $ids['ERP'], StockMode::ITEM_META, StockMode::ERP );
	list( $own, $own_vars )       = $w->variable( "{$tag}-OWN", array( 'S' => null, 'L' => null ) );
	list( $pooled, $pooled_vars ) = $w->variable( "{$tag}-POOL", array( 'S' => null, 'L' => null ) );
	array_push( $ledger, $own, $pooled, ...$own_vars, ...$pooled_vars );
	foreach ( $pooled_vars as $id ) {
		$p = wc_get_product( $id );
		$p->set_manage_stock( false );
		$p->save();
	}
	$p = wc_get_product( $pooled );
	$p->set_manage_stock( true );
	$p->set_stock_quantity( 5 );
	$p->save();
	// The Arabic record is given a SKU of its own, which WooCommerce Multilingual would otherwise keep the same.
	$arabic = $w->translate( 'duplicate', $ids['ARABIC'] );
	$check( $arabic > 0, 'the Arabic record of an item was made' );
	$wpdb->update( $wpdb->postmeta, array( 'meta_value' => "{$tag}-AR-OWN" ), array( 'post_id' => $arabic, 'meta_key' => '_sku' ) );
	$wpdb->update( $wpdb->prefix . 'wc_product_meta_lookup', array( 'sku' => "{$tag}-AR-OWN" ), array( 'product_id' => $arabic ) );

	do_action( 'wpml_switch_language', 'en' );
	$term = wp_insert_term( "{$tag} shelf", 'product_cat' );
	if ( is_wp_error( $term ) ) {
		$check( false, 'the category was made: ' . $term->get_error_message() );
		return $ok;
	}
	$s->on_finish( static function () use ( $term ) { wp_delete_term( (int) $term['term_id'], 'product_cat' ); } );
	wp_set_object_terms( $ids['SAME'], array( (int) $term['term_id'] ), 'product_cat' );
	wp_set_object_terms( $own, array( (int) $term['term_id'] ), 'product_cat' );

	// The history since counting started: two orders and one change by staff.
	foreach ( $ledger as $id ) {
		$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
	}
	foreach ( array( 'CHANGE' => array( -2, StoreStockSource::ORDER ), 'RECOUNT' => array( -3, StoreStockSource::ORDER ), 'STAFF' => array( 1, StoreStockSource::STAFF ) ) as $name => list( $delta, $origin ) ) {
		$wpdb->insert( StoreStockSource::table(), array( 'item_id' => $ids[ $name ], 'operation_key' => "{$tag}-{$name}", 'delta' => $delta, 'level_after' => 10, 'origin' => $origin, 'state' => StoreStockSource::DONE, 'created_at' => gmdate( 'Y-m-d H:i:s' ) ) );
	}
	// One order still holding three pieces, and one already shipped. Only their records are written, so no stock moves.
	$orders = array();
	// An order cannot be made already Shipped: it goes there by the store's own steps.
	foreach ( array( 'pending' => 3, 'shipped' => 2 ) as $status => $pieces ) {
		$order = wc_create_order( array( 'status' => 'pending' ) );
		$s->track_order( $order->get_id() );
		foreach ( 'shipped' === $status ? array( 'processing', 'preparing', 'shipped' ) : array() as $step ) {
			$order = wc_get_order( $order->get_id() );
			$order->update_status( $step );
		}
		$order = wc_get_order( $order->get_id() );
		$order->update_meta_data( OrderStock::RECORD, array( 1 => array( 'record' => $ids['SAME'], 'qty' => $pieces, 'gen' => 1, 'state' => 'reserved' ) ) );
		$order->save_meta_data();
		$orders[ $status ] = $order;
	}
	$check( 'shipped' === $orders['shipped']->get_status(), 'the second order is Shipped' );
	wp_cache_flush();
	$before  = t197_stock();
	$manager = t197_staff( $s, true );
	$refused = t197_staff( $s, false );
	$screen  = admin_url( 'edit.php?post_type=product&page=' . StockSheetScreen::SLUG );

	// ---- The permission ----------------------------------------------------------------------------------------
	$answers = array(
		'screen'    => two_factor_http( 'GET', $screen, array(), $refused[1] )['status'],
		'selection' => t197_selection( $refused, array( $ids['SAME'] ) )['status'],
		'upload'    => t197_upload( $refused, "SKU,Counted\n{$tag}-SAME,10\n", wp_date( 'Y-m-d\TH:i:s' ) )['status'],
	);
	foreach ( array( StockSheetScreen::DOWNLOAD, StockSheetScreen::CHECK, StockSheetScreen::DISCARD, StockSheetScreen::APPLY, StockSheetScreen::UNDO ) as $action ) {
		$answers[ $action ] = t197_post( $refused, $action )['status'];
	}
	$check( array( 403 ) === array_values( array_unique( $answers ) ), 'AC-12 staff without the permission get 403 on the screen and on every request (' . wp_json_encode( $answers ) . ')' );
	$bare = array( t197_upload( $manager, "SKU,Counted\n", '', false )['status'] );
	foreach ( array( StockSheetScreen::DOWNLOAD, StockSheetScreen::CHECK, StockSheetScreen::DISCARD, StockSheetScreen::APPLY, StockSheetScreen::UNDO ) as $action ) {
		$bare[] = t197_post( $manager, $action, array(), false )['status'];
	}
	$check( array( 403 ) === array_values( array_unique( $bare ) ), 'AC-12 a request without its nonce gets 403, with the permission too (' . wp_json_encode( $bare ) . ')' );

	// ---- The download ------------------------------------------------------------------------------------------
	$first = two_factor_http( 'GET', $screen, array(), $manager[1] );
	$check( 200 === $first['status'] && str_contains( $first['body'], 'name="sheet"' ) && str_contains( $first['body'], 'No sheet is open.' ), 'AC-1 a Shop manager opens the screen' );
	$mine = static fn ( ?array $rows ): array => array_values( array_filter( array_map( 'strval', array_keys( $rows ?? array() ) ), static fn ( string $sku ): bool => str_starts_with( $sku, $tag ) ) );
	$want = array( "{$tag}-ARABIC", "{$tag}-BAD", "{$tag}-BLANK", "{$tag}-CHANGE", "{$tag}-FIRST", "{$tag}-OWN-L", "{$tag}-OWN-S", "{$tag}-POOL", "{$tag}-RECOUNT", "{$tag}-SAME", "{$tag}-STAFF", "{$tag}-TWICE", "{$tag}-ZERO" );
	$all  = t197_sheet( t197_post( $manager, StockSheetScreen::DOWNLOAD, array( 'category' => '0' ) ) );
	$got  = $mine( $all );
	sort( $got );
	$check( $want === $got, 'AC-1 the whole sheet has a row for each item on the store\'s own stock, a product in two languages once, and none for the ERP item, the virtual one or a pooled variation (' . wp_json_encode( $got ) . ')' );
	$check( 1 === count( $all[ "{$tag}-SAME" ] ?? array() ) && '10' === ( $all[ "{$tag}-SAME" ][0][2] ?? '' ) && '' === ( $all[ "{$tag}-FIRST" ][0][2] ?? '-' ), 'AC-1 it shows the figure now, and none for an item that has none' );
	$check( '3' === ( $all[ "{$tag}-SAME" ][0][3] ?? '' ), 'FR-003 Held for open orders counts the order not shipped yet, and not the shipped one (' . wp_json_encode( $all[ "{$tag}-SAME" ][0] ?? null ) . ')' );
	// Taken off again, so that deleting the two orders gives nothing back.
	foreach ( $orders as $order ) {
		$order->delete_meta_data( OrderStock::RECORD );
		$order->save_meta_data();
	}
	$left = SheetItems::survey( $ledger );
	$check( 1 === $left['erp'] && 1 === $left['not_stocked'] && array( $ids['NOSKU'] ) === $left['no_sku'], 'FR-002 what is left out is counted: one on the ERP, one not kept in stock, and the item without a SKU by name (' . wp_json_encode( array( $left['erp'], $left['not_stocked'], $left['no_sku'] ) ) . ')' );
	$r    = wp_remote_post( admin_url( 'admin-post.php?action=' . StockSheetScreen::DOWNLOAD ) . '&_wpnonce=' . two_factor_nonce( $manager[0], $manager[1], StockSheetScreen::DOWNLOAD ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $manager[1], 'body' => array( 'category' => '0', 'json' => '1' ) ) ); // storefront-guard: exempt, an administration request and not a storefront page.
	$told = (string) wp_remote_retrieve_header( $r, 'x-mizzey-downloaded' );
	// Read from the served form: this process still holds the account's details as they were before the download.
	$offered = preg_match( '/name="started" value="([^"]+)"/', two_factor_http( 'GET', $screen, array(), $manager[1] )['body'], $found ) ? $found[1] : '';
	$from    = date_create_immutable( '' === $offered ? 'invalid' : $offered, wp_timezone() );
	$check( false !== $from && abs( time() - $from->getTimestamp() ) <= 120, "FR-005 the upload offers the time of the download as the start of the count ({$offered})" );
	$check( '' !== $told && $told === $offered, "FR-005 the download itself says that time, for the page that is still open ({$told})" );
	$got = $mine( t197_sheet( t197_post( $manager, StockSheetScreen::DOWNLOAD, array( 'category' => (string) $term['term_id'] ) ) ) );
	sort( $got );
	$check( array( "{$tag}-OWN-L", "{$tag}-OWN-S", "{$tag}-SAME" ) === $got, 'AC-1 one category: its items, and the variations of its products (' . wp_json_encode( $got ) . ')' );
	$got = $mine( t197_sheet( t197_selection( $manager, array( $ids['ZERO'], $pooled ) ) ) );
	sort( $got );
	$check( array( "{$tag}-POOL", "{$tag}-ZERO" ) === $got, 'AC-1 a selection from the products list (' . wp_json_encode( $got ) . ')' );

	// ---- The upload and its check ------------------------------------------------------------------------------
	$started = wp_date( 'Y-m-d\TH:i:s', time() - 5 * MINUTE_IN_SECONDS );
	$check( str_contains( t197_upload( $manager, "Code,Number\nA,1\n", $started )['location'], 'sheet_error=no_columns' ), 'FR-004 a file without the two columns is refused' );
	$check( str_contains( t197_upload( $manager, "SKU,Counted\n{$tag}-SAME,1\n", wp_date( 'Y-m-d\TH:i:s', time() - 8 * DAY_IN_SECONDS ) )['location'], 'sheet_error=too_old' ), 'FR-005 a count started 8 days ago is refused' );
	$check( null === SheetRows::current(), 'a refused upload opens no sheet' );
	$csv  = "SKU,Product,Counted\n"
		. "{$tag}-CHANGE,,\u{0666}\n{$tag}-ZERO,,0\n{$tag}-SAME,,10\n{$tag}-FIRST,,7\n{$tag}-BLANK,,\n{$tag}-BAD,,-3\n{$tag}-NOBODY,,4\n"
		. "{$tag}-TWICE,,4\n{$tag}-TWICE,,4\n{$tag}-ERP,,4\n{$tag}-STAFF,,4\n{$tag}-VIRTUAL,,4\n{$tag}-OWN,,4\n{$tag}-OWN-S,,9\n"
		. "{$tag}-POOL,,3\n{$tag}-POOL-S,,3\n{$tag}-RECOUNT,,1\n{$tag}-AR-OWN,,8\n";
	$sent = t197_upload( $manager, $csv, $started );
	$open = SheetRows::current();
	$check( 302 === $sent['status'] && ! str_contains( $sent['location'], 'sheet_error' ) && null !== $open && 18 === $open['total'] && 0 === $open['done'], 'AC-2 the sheet is taken and waits to be checked (' . wp_json_encode( array( $sent, $open ) ) . ')' );
	if ( null === $open ) {
		return $ok;
	}
	$check( str_contains( t197_upload( $manager, "SKU,Counted\n{$tag}-SAME,1\n", $started )['location'], 'sheet_error=busy' ), 'FR-011 a second sheet is refused while one is open' );
	$body = two_factor_http( 'GET', $screen, array(), $manager[1] )['body'];
	$check( str_contains( $body, 'data-sheet-run="itself"' ) && str_contains( $body, 'assets/stock-sheet.js' ), 'FR-009 the screen shows the check, and its script' );
	$told = array();
	for ( $i = 0; $i < 10 && '' === ( $told['html'] ?? '' ); $i++ ) {
		$told = (array) json_decode( t197_post( $manager, StockSheetScreen::CHECK, array( 'sheet' => (string) $open['id'], 'json' => '1' ) )['body'], true );
	}
	$check( 18 === ( $told['done'] ?? 0 ) && str_contains( $told['html'] ?? '', 'This sheet was checked and is not applied. No stock figure has been changed yet.' ), 'FR-009 the check ends with the result, which says that nothing was changed' );

	$wanted = array(
		'CHANGE' => array( 'change', '4' ), 'ZERO' => array( 'zero', '0' ), 'SAME' => array( 'same', '10' ), 'FIRST' => array( 'first', '7' ),
		'BLANK' => array( 'blank', null ), 'BAD' => array( 'bad', null ), 'NOBODY' => array( 'unknown', null ), 'TWICE' => array( 'repeated', null ),
		'ERP' => array( 'erp', null ), 'STAFF' => array( 'staff', null ), 'VIRTUAL' => array( 'not_stocked', null ), 'OWN' => array( 'has_variations', null ),
		'OWN-S' => array( 'change', '9' ), 'POOL' => array( 'change', '3' ), 'POOL-S' => array( 'on_product', null ), 'RECOUNT' => array( 'zero', '0' ), 'AR-OWN' => array( 'change', '8' ),
	);
	$rows   = array_column( SheetRows::page( $open['id'], 1 ), null, 'sku' );
	foreach ( $wanted as $name => $is ) {
		$row = $rows[ "{$tag}-{$name}" ] ?? array();
		$check( $is === array( $row['kind'] ?? '', $row['becomes'] ?? null ), ( 'ERP' === $name ? 'AC-6' : 'AC-2' ) . " {$name} reads as {$is[0]} (" . wp_json_encode( array( $row['kind'] ?? '', $row['becomes'] ?? null ) ) . ')' );
	}
	$check( $ids['ARABIC'] === (int) ( $rows[ "{$tag}-AR-OWN" ]['item_id'] ?? 0 ), 'AC-2 the SKU of an Arabic record is the item itself' );
	$check( '1' === ( $rows[ "{$tag}-RECOUNT" ]['recount'] ?? '' ) && 1 === SheetRows::recounts( $open['id'] ), 'AC-2 more sold than counted is marked for a recount' );

	$page  = two_factor_http( 'GET', $screen, array(), $manager[1] )['body'];
	$shown = array();
	foreach ( SheetRows::counts( $open['id'] ) as $kind => $n ) {
		$shown[ $kind ] = 1 === preg_match( '/data-kind="' . $kind . '"><th scope="row">[^<]+<\/th><td>' . $n . '<\/td>/', $page );
	}
	$check( 13 === count( $shown ) && ! in_array( false, $shown, true ), 'AC-2 the screen counts each kind in words (' . wp_json_encode( $shown ) . ')' );
	$check( str_contains( $page, 'name="reason" required' ) && str_contains( $page, 'name="read" value="1" required' ) && str_contains( $page, 'Apply this sheet' ), 'FR-008 the screen offers to apply it, with a reason and a tick' );
	$check( $before === t197_stock(), 'AC-2 every stock figure and the stock history are as they were' );

	t197_post( $manager, StockSheetScreen::DISCARD, array( 'sheet' => (string) ( $open['id'] + 1 ) ) );
	$check( null !== SheetRows::current(), 'a discard meant for another sheet leaves this one' );
	$gone = t197_post( $manager, StockSheetScreen::DISCARD, array( 'sheet' => (string) $open['id'] ) );
	$check( str_contains( $gone['location'], 'sheet_done=discarded' ), 'FR-011 after a discard the screen says so (' . $gone['location'] . ')' );
	$check( null === SheetRows::current() && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . SheetRows::rows() . ' WHERE sheet_id = %d', $open['id'] ) ), 'FR-011 a discarded sheet leaves no rows' );
	return $ok;
};

/** One request of the screen as its script sends it, ready to be sent with others at the same moment. */
function t197_request( array $staff, string $action, array $fields ): array {
	$cookie = implode( '; ', array_map( static fn ( \WP_Http_Cookie $c ): string => $c->getHeaderValue(), $staff[1] ) );
	return array( 'url' => admin_url( 'admin-post.php?action=' . $action ) . '&_wpnonce=' . two_factor_nonce( $staff[0], $staff[1], $action ), 'type' => 'POST', 'headers' => array( 'Cookie' => $cookie ), 'data' => $fields );
}

$t197_part_b = static function ( Scenario $s ): bool {
	global $wpdb;
	$ok    = true;
	$check = static function ( bool $pass, string $label ) use ( $s, &$ok ): void {
		$ok = $ok && $pass;
		$s->note( ( $pass ? 'PASS  ' : 'FAIL  ' ) . $label );
	};
	if ( null !== SheetRows::current() || array() !== SheetRows::kept() ) {
		$check( false, 'part B applies sheets of its own, and only the last five are kept: this site already has an open or applied one, so it is not run' );
		return $ok;
	}
	ErpOutbox::install();
	sign_in_options( $s, array(
		FixtureStockSource::OPTION   => 'no',
		'woocommerce_manage_stock'   => 'yes',
		StockMode::DEFAULT_OPTION    => StockMode::STORE,
		StockMode::ERP_OFF_OPTION    => 'no',
		ErpExchange::SWITCH_OPTION   => 'no',
		ErpExchange::URL_OPTION      => '',
		ErpOutbox::STATE_OPTION      => array(),
		// Last: setting the two above stamps it, and the counts below began before that.
		StockMode::SWITCHED_OPTION   => 0,
	) );
	$tag    = 't197b' . wp_rand( 1000, 9999 );
	$w      = new Workflows( $s );
	$ids    = array();
	$s->on_finish( static function () use ( &$ids ) {
		global $wpdb;
		foreach ( $ids as $id ) {
			$wpdb->delete( StoreStockSource::table(), array( 'item_id' => $id ), array( '%d' ) );
			$wpdb->delete( ErpOutbox::table(), array( 'item_id' => $id ), array( '%d' ) );
		}
		// Every sheet on the site is this scenario's: it does not start when there is one.
		$wpdb->query( 'DELETE FROM ' . SheetRows::rows() );
		$wpdb->query( 'DELETE FROM ' . SheetRows::sheets() );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( ErpExchange::HOOK, array(), ErpExchange::GROUP );
			as_unschedule_all_actions( ErpExchange::WATCH_HOOK, array(), ErpExchange::GROUP );
		}
	} );

	// ---- The items: six with a story, and enough others for a second batch ---------------------------------------
	$names = array( 'FIRST', 'SOLD', 'CANCEL', 'OVER', 'STAFF', 'ERP' );
	for ( $i = 1; $i <= 46; $i++ ) {
		$names[] = "FILL{$i}";
	}
	foreach ( $names as $name ) {
		$ids[ $name ] = $w->simple( "{$tag}-{$name}", null );
	}
	$p = wc_get_product( $ids['FIRST'] );
	$p->set_manage_stock( false );
	$p->save();
	$arabic = $w->translate( 'duplicate', $ids['FIRST'] );
	$check( $arabic > 0, 'the Arabic record of an item was made' );
	// Read from the database: the changes are made by the web server, and this process keeps what it read before.
	$level = static function ( int $id ) use ( $wpdb ): ?int {
		$at = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $id ) );
		return null === $at || '' === $at ? null : (int) $at;
	};
	$moves = static fn ( string $key ): int => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . StoreStockSource::table() . ' WHERE operation_key = %s', $key ) );
	// What was done until now was done before the count began.
	$past = static function () use ( &$ids, $wpdb ): void {
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . StoreStockSource::table() . ' SET created_at = %s WHERE item_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
	};
	$order = static function ( int $item, int $pieces ) use ( $s, $check ): int {
		wp_cache_flush();
		$o = wc_create_order();
		$o->add_product( wc_get_product( $item ), $pieces );
		$o->calculate_totals();
		$o->save();
		$s->track_order( $o->get_id() );
		if ( ! OrderStock::reserve( $o, StockGateway::make() ) ) {
			$check( false, 'an order took its pieces' );
		}
		return $o->get_id();
	};
	$manager = t197_staff( $s, true );
	$screen  = admin_url( 'edit.php?post_type=product&page=' . StockSheetScreen::SLUG );
	$told    = static fn ( array $answer ): array => (array) json_decode( $answer['body'], true );
	$checked = static function ( string $csv, string $started ) use ( $manager, $told ): int {
		t197_upload( $manager, $csv, $started );
		$open = SheetRows::current();
		for ( $i = 0; $i < 10 && null !== $open && SheetRows::CHECKED !== $open['state']; $i++ ) {
			$told( t197_post( $manager, StockSheetScreen::CHECK, array( 'sheet' => (string) $open['id'], 'json' => '1' ) ) );
			$open = SheetRows::current();
		}
		return SheetRows::CHECKED === ( $open['state'] ?? '' ) ? $open['id'] : 0;
	};
	$at_once = static function ( string $action, int $sheet ) use ( $manager ): array {
		$one     = t197_request( $manager, $action, array( 'sheet' => (string) $sheet, 'json' => '1' ) );
		$answers = \WpOrg\Requests\Requests::request_multiple( array( $one, $one ), array( 'timeout' => 60, 'follow_redirects' => false ) ); // storefront-guard: exempt, two administration requests at once, not storefront pages.
		return array_values( array_map( static fn ( $r ): int => $r instanceof \WpOrg\Requests\Response ? (int) $r->status_code : 0, $answers ) );
	};

	// ---- The count, its preview, and what happened after it ----------------------------------------------------------
	$held = $order( $ids['CANCEL'], 1 );
	$past();
	$started = wp_date( 'Y-m-d\TH:i:s', time() - 5 * MINUTE_IN_SECONDS );
	$csv     = "SKU,Counted\n{$tag}-FIRST,7\n{$tag}-SOLD,9\n{$tag}-CANCEL,9\n{$tag}-OVER,1\n{$tag}-STAFF,4\n{$tag}-ERP,4\n";
	for ( $i = 1; $i <= 46; $i++ ) {
		$csv .= "{$tag}-FILL{$i},4\n";
	}
	$sheet = $checked( $csv, $started );
	$check( $sheet > 0, 'the sheet is uploaded and checked' );
	if ( 0 === $sheet ) {
		return $ok;
	}
	$order( $ids['SOLD'], 2 );
	$order( $ids['OVER'], 3 );
	OrderStock::release( wc_get_order( $held ), StockGateway::make() );
	( new StoreStockSource() )->set( StockIdentity::resolve( $ids['STAFF'] ), 6, "{$tag}-shelf", StoreStockSource::STAFF, 'shelf', $manager[0]->ID );
	StockMode::choose( StockIdentity::resolve( $ids['ERP'] ), StockMode::ERP );

	$send  = array( 'sheet' => (string) $sheet, 'json' => 'start' );
	$no    = $told( t197_post( $manager, StockSheetScreen::APPLY, $send + array( 'read' => '1' ) ) );
	$tick  = $told( t197_post( $manager, StockSheetScreen::APPLY, $send + array( 'reason' => 'First count' ) ) );
	$other = $told( t197_post( $manager, StockSheetScreen::APPLY, array( 'sheet' => (string) ( $sheet + 1 ), 'json' => 'start', 'reason' => 'First count', 'read' => '1' ) ) );
	$check( isset( $no['error'], $tick['error'], $other['error'] ) && SheetRows::CHECKED === ( SheetRows::current()['state'] ?? '' ) && null === $level( $ids['FIRST'] ), 'FR-008 no reason, no tick, or another sheet: refused with words, and nothing changes (' . wp_json_encode( array( $no, $tick, $other ) ) . ')' );

	// ---- One batch, then the rest by two requests at once --------------------------------------------------------------
	$from = microtime( true );
	$one  = $told( t197_post( $manager, StockSheetScreen::APPLY, $send + array( 'reason' => 'First count', 'read' => '1' ) ) );
	$took = microtime( true ) - $from;
	$open = SheetRows::current();
	$check( SheetRows::APPLYING === ( $open['state'] ?? '' ) && $open['done'] > 0 && $open['done'] <= 50 && 52 === $open['total'] && str_contains( $one['html'] ?? '', 'Continue applying' ), 'FR-009 one request applies at most 50 rows and answers with the bar (' . wp_json_encode( array( $open['done'] ?? null, $open['total'] ?? null ) ) . ')' );
	$check( $took < 15, sprintf( 'SC-001 it answered in %.1f seconds', $took ) );
	$check( str_contains( t197_upload( $manager, "SKU,Counted\n{$tag}-SOLD,1\n", $started )['location'], 'sheet_error=busy' ), 'FR-011 another sheet is refused while one is part applied' );
	$body = two_factor_http( 'GET', $screen, array(), $manager[1] )['body'];
	$check( str_contains( $body, 'Applying was started by ' . esc_html( $manager[0]->display_name ) ) && str_contains( $body, 'Continue applying' ) && str_contains( $body, 'Undo what was applied' ) && str_contains( $body, 'Stop here and keep what was applied' ), 'FR-011 the screen names who began it, and offers to continue, to undo and to stop' );
	$held_on = $told( t197_post( $manager, StockSheetScreen::DISCARD, array( 'sheet' => (string) $sheet, 'json' => '1' ) ) );
	$check( isset( $held_on['error'] ) && SheetRows::APPLYING === ( SheetRows::current()['state'] ?? '' ), 'FR-011 a discard that does not ask to stop is refused while rows are applied (' . wp_json_encode( $held_on ) . ')' );
	$codes = array();
	for ( $i = 0; $i < 6 && null !== SheetRows::current(); $i++ ) {
		$codes = $at_once( StockSheetScreen::APPLY, $sheet );
	}
	$check( array( 200, 200 ) === $codes && null === SheetRows::current(), 'FR-009 what a cut apply left is continued, by two requests at once (' . wp_json_encode( $codes ) . ')' );
	$again = $told( t197_post( $manager, StockSheetScreen::APPLY, $send ) );
	$check( ! isset( $again['error'] ) && str_contains( $again['html'] ?? '', 'Applied by' ), 'a press after the last row shows the result' );

	$want = array( 'FIRST' => 7, 'SOLD' => 7, 'CANCEL' => 10, 'OVER' => 0, 'STAFF' => 6, 'ERP' => 10, 'FILL1' => 4, 'FILL46' => 4 );
	$got  = array();
	foreach ( $want as $name => $figure ) {
		$got[ $name ] = $level( $ids[ $name ] );
	}
	$check( $want === $got, 'AC-3, AC-4 each figure is the count with the orders since, and the staff and ERP items are left (' . wp_json_encode( $got ) . ')' );
	$twice = array();
	foreach ( $ids as $name => $id ) {
		if ( ( in_array( $name, array( 'STAFF', 'ERP' ), true ) ? 0 : 1 ) !== $moves( "sheet-{$sheet}-{$id}" ) ) {
			$twice[] = $name;
		}
	}
	$check( array() === $twice, 'FR-009 each item was changed once (' . wp_json_encode( $twice ) . ')' );
	$check( 7 === $level( $arabic ), 'AC-3 the first figure reads the same on the Arabic record (' . wp_json_encode( $level( $arabic ) ) . ')' );
	$last = StoreStockSource::history( $ids['FIRST'] )[0] ?? null;
	$check( null !== $last && 7 === (int) $last->delta && str_contains( $last->reason, 'First count' ) && $manager[0]->ID === (int) $last->user_id, 'AC-3 the history holds the change, the reason and the user (' . wp_json_encode( $last ) . ')' );
	$tally = SheetRows::tally( $sheet );
	$check( 50 === $tally['applied'] && 2 === $tally['skipped'] && 0 === $tally['failed'], 'FR-014 the result counts what was applied, skipped and failed (' . wp_json_encode( $tally ) . ')' );
	$body = two_factor_http( 'GET', $screen, array(), $manager[1] )['body'];
	$check( str_contains( $body, 'its stock was changed by staff or the ERP' ) && str_contains( $body, 'its stock comes from the ERP now' ) && str_contains( $body, 'Reason: First count' ), 'FR-014 the screen says why each row was left' );
	$check( str_contains( t197_upload( $manager, $csv, $started )['location'], 'sheet_error=same' ) && null === SheetRows::current(), 'FR-012 the same sheet with the same counting time is refused' );

	// ---- The undo, after a sale ----------------------------------------------------------------------------------------
	$order( $ids['SOLD'], 1 );
	$codes = array();
	for ( $i = 0; $i < 6 && SheetRows::UNDONE !== ( SheetRows::kept()[0]['state'] ?? '' ); $i++ ) {
		$codes = $at_once( StockSheetScreen::UNDO, $sheet );
	}
	$want = array( 'FIRST' => 0, 'SOLD' => 7, 'CANCEL' => 10, 'OVER' => 7, 'STAFF' => 6, 'ERP' => 10, 'FILL1' => 10, 'FILL46' => 10 );
	$got  = array();
	foreach ( $want as $name => $figure ) {
		$got[ $name ] = $level( $ids[ $name ] );
	}
	$check( $want === $got && array( 200, 200 ) === $codes, 'AC-5 the undo gives back what the sheet changed, and the piece sold since stays sold (' . wp_json_encode( array( $got, $codes ) ) . ')' );
	$check( 1 === $moves( "sheet-{$sheet}-undo-{$ids['SOLD']}" ), 'FR-013 two undo requests at once change an item once' );
	$body = two_factor_http( 'GET', $screen, array(), $manager[1] )['body'];
	$check( str_contains( $body, 'Undone by ' ) && ! str_contains( $body, 'Undo what was applied' ), 'FR-013 the undo is used once' );

	// ---- With the ERP exchange on: one adjustment a row, and one more for its undo ----------------------------------------
	update_option( ErpExchange::SWITCH_OPTION, 'yes' );
	$past();
	$queued = static fn ( string $name ): array => $wpdb->get_results( $wpdb->prepare( 'SELECT quantity, reason FROM ' . ErpOutbox::table() . ' WHERE item_id = %d ORDER BY id', $ids[ $name ] ), ARRAY_N );
	$second = $checked( "SKU,Counted\n{$tag}-FILL1,8\n{$tag}-FILL2,12\n", $started );
	t197_post( $manager, StockSheetScreen::APPLY, array( 'sheet' => (string) $second, 'json' => 'start', 'reason' => 'Shelf again', 'read' => '1' ) );
	$got = array( $queued( 'FILL1' ), $queued( 'FILL2' ) );
	$check( array( array( array( '-2', 'adjustment' ) ), array( array( '2', 'adjustment' ) ) ) === $got, 'each applied row queues one adjustment for the ERP (' . wp_json_encode( $got ) . ')' );
	t197_post( $manager, StockSheetScreen::UNDO, array( 'sheet' => (string) $second, 'json' => 'start' ) );
	$got = array( $queued( 'FILL1' ), $queued( 'FILL2' ) );
	$check( array( '2', 'adjustment' ) === ( $got[0][1] ?? null ) && array( '-2', 'adjustment' ) === ( $got[1][1] ?? null ) && 2 === count( $got[0] ) && 2 === count( $got[1] ), 'and its undo queues one more (' . wp_json_encode( $got ) . ')' );
	return $ok;
};

run(
	new Scenario( 't197-stock-sheet', 'ADM-73, ADM-77, MIG-14, ERP-07, ROLE-07, ADM-159: the stock sheet of the store\'s own stock' ),
	static function ( Scenario $s ) use ( $t197_part_a, $t197_part_b ): bool {
		$a = $t197_part_a( $s );
		return $t197_part_b( $s ) && $a;
	}
);
