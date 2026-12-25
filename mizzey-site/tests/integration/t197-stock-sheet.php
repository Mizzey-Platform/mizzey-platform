<?php
/**
 * t197, specs/093-own-stock-sheet-and-returns, over HTTP as signed-in staff, as a browser does. Part A (slice 1, the
 * sheet read and checked): a Shop manager downloads every item, one category and a selection; staff without the
 * permission get 403 on the screen and on every request, their nonces being valid; a sheet with a row of every kind is
 * uploaded and checked, and each kind is counted and said; a variation on its product's stock, the SKU of an Arabic
 * record and an item on the ERP land where they should; and every stock figure and the stock history are the same
 * before and after.
 *
 * Everything made here (products, a category, users, history rows, the sheet) is removed when the scenario finishes. A
 * sheet someone left open on the site is not touched: the scenario stops and says so.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Catalogue\Import\Workbook;
use MizzeySite\Roles\StockSheetCapability;
use MizzeySite\Stock\Sheet\SheetRows;
use MizzeySite\Stock\Sheet\StockSheetScreen;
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
	sign_in_options( $s, array( 'woocommerce_manage_stock' => 'yes', StockMode::DEFAULT_OPTION => StockMode::STORE, StockMode::ERP_OFF_OPTION => 'no' ) );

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
			SheetRows::discard( $open['id'] );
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
	foreach ( array( StockSheetScreen::DOWNLOAD, StockSheetScreen::CHECK, StockSheetScreen::DISCARD ) as $action ) {
		$answers[ $action ] = t197_post( $refused, $action )['status'];
	}
	$check( array( 403 ) === array_values( array_unique( $answers ) ), 'AC-12 staff without the permission get 403 on the screen and on every request (' . wp_json_encode( $answers ) . ')' );
	$bare = array( t197_upload( $manager, "SKU,Counted\n", '', false )['status'] );
	foreach ( array( StockSheetScreen::DOWNLOAD, StockSheetScreen::CHECK, StockSheetScreen::DISCARD ) as $action ) {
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
	// Read from the served form: this process still holds the account's details as they were before the download.
	$offered = preg_match( '/name="started" value="([^"]+)"/', two_factor_http( 'GET', $screen, array(), $manager[1] )['body'], $found ) ? $found[1] : '';
	$from    = date_create_immutable( '' === $offered ? 'invalid' : $offered, wp_timezone() );
	$check( false !== $from && abs( time() - $from->getTimestamp() ) <= 120, "FR-005 the upload offers the time of the download as the start of the count ({$offered})" );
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
	$check( str_contains( $body, 'id="mizzey-stock-sheet-check"' ) && str_contains( $body, 'assets/stock-sheet.js' ), 'FR-009 the screen shows the check, and its script' );
	$told = array();
	for ( $i = 0; $i < 10 && '' === ( $told['html'] ?? '' ); $i++ ) {
		$told = (array) json_decode( t197_post( $manager, StockSheetScreen::CHECK, array( 'sheet' => (string) $open['id'], 'json' => '1' ) )['body'], true );
	}
	$check( 18 === ( $told['done'] ?? 0 ) && str_contains( $told['html'] ?? '', 'This sheet was only checked. No stock figure has been changed.' ), 'FR-009 the check ends with the result, which says that nothing was changed' );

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
	$check( 1 !== preg_match( '/<button[^>]*>\s*(Apply|Undo|Continue)/i', $page ), 'nothing on the screen offers to apply the sheet' );
	$check( $before === t197_stock(), 'AC-2 every stock figure and the stock history are as they were' );

	t197_post( $manager, StockSheetScreen::DISCARD, array( 'sheet' => (string) ( $open['id'] + 1 ) ) );
	$check( null !== SheetRows::current(), 'a discard meant for another sheet leaves this one' );
	t197_post( $manager, StockSheetScreen::DISCARD, array( 'sheet' => (string) $open['id'] ) );
	$check( null === SheetRows::current() && 0 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . SheetRows::rows() ), 'FR-011 a discarded sheet leaves no rows' );
	return $ok;
};

run(
	new Scenario( 't197-stock-sheet', 'ADM-73, ADM-77, MIG-14, ERP-07, ROLE-07, ADM-159: the stock sheet of the store\'s own stock' ),
	static function ( Scenario $s ) use ( $t197_part_a ): bool {
		return $t197_part_a( $s );
	}
);
