<?php
/**
 * t208, the orders list's columns, queues and marks (specs/094-admin-look-and-orders, slice 2; ADM-83, ADM-85,
 * ADM-159): over HTTP as a signed-in member of staff, against orders this scenario makes and walks status by status.
 * Every user and order it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';

use Automattic\WooCommerce\Internal\Admin\Orders\ListTable;
use MizzeySite\Admin\OrderListColumns;
use MizzeySite\Admin\OrderListTidy;
use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Shipping\CarrierStatus;
use MizzeySite\Shipping\CodReconciliation;

/** @return array<int,\WP_Http_Cookie> The sign-in of a new administrator, two-factor enrolled where it is enforced. */
function t208_staff( Scenario $s, int &$id ): array {
	$id = (int) wp_insert_user( array( 'user_login' => 't208_staff_' . wp_rand(), 'user_pass' => wp_generate_password( 32 ), 'role' => 'administrator', 'user_email' => 't208-' . wp_rand() . '@example.invalid' ) );
	$s->track_user( $id );
	if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
		require_once __DIR__ . '/_two_factor.php';
		two_factor_enrol( get_userdata( $id ) );
	}
	$expiry  = time() + HOUR_IN_SECONDS;
	$token   = \WP_Session_Tokens::get_instance( $id )->create( $expiry );
	$cookies = array();
	foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $kind ) {
		$cookies[] = new \WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $id, $expiry, $kind, $token ) ) );
	}
	return $cookies;
}

/** The orders list as the server answers it. Spaces go as +, as the search box sends them: WordPress redirects any other form. */
function t208_page( array $query, array $cookies ): \DOMXPath {
	$address = add_query_arg( array_map( 'urlencode', array( 'page' => 'wc-orders' ) + $query ), admin_url( 'admin.php' ) );
	$answer  = wp_remote_get( $address, array( 'cookies' => $cookies, 'timeout' => 120, 'redirection' => 0 ) ); // storefront-guard: exempt, an admin screen and not a storefront page.
	$body    = is_wp_error( $answer ) || 200 !== (int) wp_remote_retrieve_response_code( $answer ) ? '<p>no page</p>' : (string) wp_remote_retrieve_body( $answer );
	$dom     = new \DOMDocument();
	$before  = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $body );
	libxml_clear_errors();
	libxml_use_internal_errors( $before );
	return new \DOMXPath( $dom );
}

/** @return int[] The orders on the page, in the order they are drawn. */
function t208_rows( \DOMXPath $page ): array {
	$ids = array();
	foreach ( $page->query( '//table[contains(@class,"wp-list-table")]/tbody/tr[starts-with(@id,"order-")]' ) as $row ) {
		$ids[] = (int) substr( $row->getAttribute( 'id' ), 6 );
	}
	return $ids;
}

/** One cell of one order: its words with the spaces tidied, and its HTML. */
function t208_cell( \DOMXPath $page, int $order, string $column ): array {
	$cell = $page->query( '//tr[@id="order-' . $order . '"]/*[contains(concat(" ",@class," ")," column-' . $column . ' ")]' )->item( 0 );
	return null === $cell ? array( '', '' ) : array( trim( (string) preg_replace( '/\s+/u', ' ', $cell->textContent ) ), (string) $cell->ownerDocument->saveHTML( $cell ) );
}

run(
	new Scenario( 't208-orders-list', 'ADM-83, ADM-85, ADM-159: the orders list\'s columns, its seven queues and its marks, with every filter as it was' ),
	static function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = static function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$fresh = static function ( int $id ): \WC_Order {
			wp_cache_flush();
			return wc_get_order( $id );
		};
		$tag  = 't208x' . wp_rand( 100000, 999999 );
		$user = get_current_user_id();
		$s->on_finish( static function () use ( $user ): void {
			wp_set_current_user( $user );
			$_GET     = array();
			$_REQUEST = array();
		} );

		$lamp   = $s->simple_product( 't208 lamp', '120.00', null );
		$kettle = $s->simple_product( 't208 kettle', '80.00', null );
		$make   = static function ( string $who, string $method, string $date, array $items, string $city, string $phone ) use ( $s, $tag ): \WC_Order {
			$o = wc_create_order();
			foreach ( $items as $item ) {
				$o->add_product( $item[0], $item[1] );
			}
			$o->set_payment_method( $method );
			$o->set_payment_method_title( "t208 pays {$method}" );
			$o->set_billing_first_name( $who );
			$o->set_billing_last_name( $tag );
			$o->set_billing_email( "{$tag}-{$who}@example.invalid" );
			$o->set_billing_phone( $phone );
			$o->set_billing_country( 'EG' );
			$o->set_billing_city( $city );
			$o->set_date_created( $date . ' 12:00:00' );
			$o->calculate_totals();
			$o->save();
			$s->track_order( $o->get_id() );
			return $o;
		};
		$walk   = static function ( int $id, string ...$statuses ) use ( $fresh ): void {
			foreach ( $statuses as $status ) {
				$o = $fresh( $id );
				$o->set_status( $status );
				$o->save();
			}
		};
		$parcel = static function ( int $id, string $carrier, array $more = array() ) use ( $fresh ): void {
			$o = $fresh( $id );
			$o->update_meta_data( Shipped::CARRIER, $carrier );
			$o->update_meta_data( Shipped::TRACKING, 'T208' . $id );
			foreach ( $more as $key => $value ) {
				$o->update_meta_data( $key, $value );
			}
			$o->save();
		};
		// The store maps no code to "returned" until staff do (D-47), so this run adds one of its own.
		$map = get_option( CarrierStatus::MAP, null );
		$s->on_finish( static function () use ( $map ): void { null === $map ? delete_option( CarrierStatus::MAP ) : update_option( CarrierStatus::MAP, $map, false ); } );
		update_option( CarrierStatus::MAP, ( is_array( $map ) ? $map : CarrierStatus::DEFAULT_MAP ) + array( '2081' => 'returned' ), false );
		// No parcel is made and no message leaves for these orders.
		add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX );
		add_filter( 'pre_http_request', $no_net = static fn () => new \WP_Error( 't208', 'No request leaves while the orders are made.' ), PHP_INT_MAX );
		$s->on_finish( static function (): void { remove_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX ); } );

		$phone = '0100' . wp_rand( 1000000, 9999999 ); // Its own, so the search by phone finds one order.
		$full  = $make( 'Full', 'cod', '2026-10-05', array( array( $lamp, 2 ), array( $kettle, 1 ) ), 'Nasr City', '01001110001' )->get_id();
		$bare  = $make( 'Bare', 'bacs', '2026-10-20', array(), '', '' )->get_id();
		$late  = $make( 'Late', 'cod', '2026-10-25', array( array( $kettle, 1 ) ), 'Tanta', $phone )->get_id();
		$back  = $make( 'Back', 'cod', '2026-11-01', array( array( $lamp, 3 ) ), 'Giza', '01001110004' )->get_id();
		$owed  = $make( 'Owed', 'cod', '2026-11-05', array( array( $lamp, 4 ) ), 'Giza', '01001110005' )->get_id();
		$mine  = array( $full, $bare, $late, $back, $owed );
		$start = time();
		$walk( $full, 'processing' );
		$walk( $bare, 'on-hold' );
		$walk( $late, 'processing', StatusModel::PREPARING );
		$walk( $back, 'processing', StatusModel::PREPARING );
		$walk( $owed, 'processing', StatusModel::PREPARING );
		$parcel( $back, "{$tag}One" );
		$parcel( $owed, "{$tag}Two" );
		$walk( $back, StatusModel::SHIPPED, StatusModel::DELIVERY_FAILED );
		$walk( $owed, StatusModel::SHIPPED, StatusModel::COD_COLLECTED );
		$check( StatusModel::DELIVERY_FAILED === $fresh( $back )->get_status() && StatusModel::COD_COLLECTED === $fresh( $owed )->get_status(), 'the orders walked to the statuses this scenario needs' );

		// ---- OI-6, FR-015: a status change writes when it happened -------------------------------------------------
		$since = array_map( static fn ( int $id ): int => (int) $fresh( $id )->get_meta( StatusModel::SINCE, true ), $mine );
		$check( min( $since ) >= $start && max( $since ) <= time(), 'OI-6 every status change wrote its moment on the order' );
		$o = $fresh( $late );
		$o->update_meta_data( StatusModel::SINCE, (string) ( $start - 3 * DAY_IN_SECONDS ) );
		$o->update_meta_data( 'bosta_sync_status', 'failed' );
		$o->save();
		$check( $start - 3 * DAY_IN_SECONDS === (int) $fresh( $late )->get_meta( StatusModel::SINCE, true ), 'OI-6 a save that does not change the status leaves that moment alone' );
		// A refused change, a change from a copy that is out of date, and a visit to the trash are not a new start.
		$old   = $start - 5 * DAY_IN_SECONDS;
		$aged  = static function () use ( $fresh, $bare, $old ): void {
			$o = $fresh( $bare );
			$o->update_meta_data( StatusModel::SINCE, (string) $old );
			$o->save();
		};
		$still = static function ( int $id, string $status, int $moment ) use ( $fresh ): bool {
			$o = $fresh( $id );
			return $status === $o->get_status() && $moment === (int) $o->get_meta( StatusModel::SINCE, true );
		};
		$aged();
		$walk( $bare, StatusModel::SHIPPED );
		$check( $still( $bare, 'on-hold', $old ), 'OI-6 a refused change leaves that moment alone' );
		$stale = $fresh( $bare );
		$walk( $bare, 'processing' );
		$aged();
		$stale->set_status( 'failed' );
		$stale->save();
		$check( $still( $bare, 'processing', $old ), 'OI-6 a change from an out-of-date copy leaves that moment alone' );
		$fresh( $late )->delete( false );
		$check( 'trash' === $fresh( $late )->get_status(), 'OI-6 the waiting order went to the trash' );
		$o = $fresh( $late );
		$o->get_data_store()->untrash_order( $o );
		$check( $still( $late, StatusModel::PREPARING, $start - 3 * DAY_IN_SECONDS ), 'OI-6 an order restored from the trash goes on waiting from where it was' );
		$o = $fresh( $back );
		$o->update_meta_data( CarrierStatus::APPLIED, 'bosta:2081' );
		$o->save();
		$o = $fresh( $owed );
		$o->update_meta_data( CodReconciliation::COLLECTED, '480' );
		$o->save();
		remove_filter( 'pre_http_request', $no_net, PHP_INT_MAX );

		// ---- OI-3, FR-011, FR-012: the columns and their cells -----------------------------------------------------
		$staff   = 0;
		$cookies = t208_staff( $s, $staff );
		$only    = array( 's' => $tag, 'search-filter' => 'all' );
		$page    = t208_page( $only, $cookies );
		$heads   = array();
		$hidden  = array();
		foreach ( $page->query( '//table[contains(@class,"wp-list-table")]/thead/tr/*' ) as $head ) {
			$key = $head->getAttribute( 'id' );
			if ( str_contains( $head->getAttribute( 'class' ), 'hidden' ) ) {
				$hidden[] = $key;
			} else {
				$heads[] = $key;
			}
		}
		$wanted = array( 'cb', 'mizzey_order', 'mizzey_placed', 'mizzey_items', 'mizzey_total', 'mizzey_status' );
		if ( function_exists( 'bosta_wco_add_columns' ) ) {
			array_push( $wanted, 'bosta_tracking_number', 'bosta_status', 'bosta_sync_status' );
		} else {
			$s->note( 'NOT RUN  the courier\'s three columns: its plugin is not on this site' );
		}
		$wanted[] = 'mizzey_next';
		$check( $wanted === $heads, 'OI-3 a new member of staff sees the columns in the order of the picture: ' . implode( ', ', $heads ) );
		$check( array() === array_diff( OrderListTidy::WOOCOMMERCE, $hidden ), 'OI-3 WooCommerce\'s own four are there and hidden' );
		$found = t208_rows( $page );
		sort( $found );
		$all = $mine;
		sort( $all );
		$check( $all === $found, 'AC-2 the search finds this scenario\'s five orders and no other' );

		$text = static fn ( int $id, string $column ): string => t208_cell( $page, $id, $column )[0];
		$html = static fn ( int $id, string $column ): string => t208_cell( $page, $id, $column )[1];
		$check( str_contains( $text( $full, 'mizzey_order' ), '#' . wc_get_order( $full )->get_order_number() . " Full {$tag}" ) && str_contains( $text( $full, 'mizzey_order' ), 'Nasr City' ) && str_contains( $html( $full, 'mizzey_order' ), 'class="order-view"' ), 'FR-012 the order: its number and customer as the link, with the city under them' );
		$check( str_contains( $text( $bare, 'mizzey_order' ), 'No city' ), 'FR-012 an order with no city shows the quiet dash' );
		$check( str_contains( $text( $full, 'mizzey_items' ), '2 items' ) && str_contains( $text( $full, 'mizzey_items' ), 't208 lamp × 2' ) && str_contains( $text( $full, 'mizzey_items' ), 't208 kettle' ), 'FR-012 the items: the count, and every name with its quantity' );
		$check( str_contains( $text( $bare, 'mizzey_items' ), 'No items' ), 'FR-012 an order with no items shows the quiet dash' );
		$check( str_contains( $text( $full, 'mizzey_total' ), '320' ) && str_contains( $text( $full, 'mizzey_total' ), wc_get_order( $full )->get_payment_method_title() ), 'FR-012 the total with the payment method under it' );
		$check( str_contains( $html( $full, 'mizzey_placed' ), '<time ' ) && '' !== $text( $full, 'mizzey_placed' ), 'FR-012 the date it was placed' );
		$check( str_contains( $html( $back, 'mizzey_status' ), 'title="' . esc_attr( StatusModel::name( StatusModel::DELIVERY_FAILED ) ) . '"' ) && str_contains( $html( $back, 'mizzey_status' ), StatusModel::shortName( StatusModel::DELIVERY_FAILED ) ), 'FR-014 the short status, with the register\'s full name for a pointer and a screen reader' );
		$check( str_contains( $html( $full, 'mizzey_next' ), 'data-order="' . $full . '"' ) && str_contains( $html( $full, 'mizzey_next' ), 'id=' . $full ), 'AC-3 with no script the last column holds a link that opens the order' );

		// ---- FR-015: the marks -------------------------------------------------------------------------------------
		$class = static fn ( int $id ): string => (string) $page->evaluate( 'string(//tr[@id="order-' . $id . '"]/@class)' );
		if ( (int) get_option( OrderListColumns::WAITING_OPTION, OrderListColumns::WAITING_DEFAULT ) < 3 ) {
			$check( str_contains( $text( $late, 'mizzey_placed' ), 'Waiting 3 days' ) && str_contains( $class( $late ), 'mizzey-waiting' ), 'OI-6 an order three days in Preparing says so, and its row has the edge' );
		} else {
			$s->note( 'NOT RUN  OI-6 the waiting mark: this site waits three days or more before it marks an order' );
		}
		$check( ! str_contains( $class( $full ), 'mizzey-waiting' ) && ! str_contains( $text( $full, 'mizzey_placed' ), 'Waiting' ), 'OI-6 an order confirmed just now is not marked, however long ago it was placed' );
		$check( str_contains( $text( $back, 'mizzey_placed' ), 'Parcel returned' ) && str_contains( $class( $back ), 'mizzey-returned' ), 'FR-015 an order the courier sent back says so' );
		if ( function_exists( 'bosta_wco_add_columns' ) ) {
			$check( str_contains( $text( $late, 'bosta_sync_status' ), 'Sync failed' ) && ! str_contains( $text( $full, 'bosta_sync_status' ), 'Sync failed' ), 'FR-015 a failed sync is said in words, and only there' );
		}

		// ---- AC-2: sorting, search and every filter ----------------------------------------------------------------
		$list = static fn ( array $more ): array => t208_rows( t208_page( $more + $only, $cookies ) );
		$is   = static function ( array $got, int ...$want ): bool { sort( $got ); sort( $want ); return $got === $want; };
		$links = array();
		foreach ( array( 'mizzey_order' => 'ID', 'mizzey_placed' => 'date', 'mizzey_total' => 'order_total' ) as $key => $field ) {
			$links[] = str_contains( (string) $page->evaluate( 'string(//thead//th[@id="' . $key . '"]//a/@href)' ), 'orderby=' . $field . '&' );
		}
		$check( array( true, true, true ) === $links, 'AC-2 Order, Placed and Total sort by WooCommerce\'s own fields' );
		$check( $mine === $list( array( 'orderby' => 'ID', 'order' => 'asc' ) ), 'AC-2 sorted by Order' );
		$check( array_reverse( $mine ) === $list( array( 'orderby' => 'date', 'order' => 'desc' ) ), 'AC-2 sorted by Placed, the newest first' );
		$check( array( $bare, $late, $full, $back, $owed ) === $list( array( 'orderby' => 'order_total', 'order' => 'asc' ) ), 'AC-2 sorted by Total' );
		$check( $is( $list( array( 'mizzey_payment' => 'bacs' ) ), $bare ), 'AC-2 filtered by payment method' );
		$check( $is( $list( array( 'mizzey_carrier' => "{$tag}One" ) ), $back ), 'AC-2 filtered by carrier' );
		$check( $is( $list( array( 'mizzey_from' => '2026-10-20', 'mizzey_to' => '2026-10-25' ) ), $bare, $late ), 'AC-2 filtered by a date range' );
		$check( $is( $list( array( 'm' => '202611' ) ), $back, $owed ), 'AC-2 filtered by month' );
		$check( $is( $list( array( 'mizzey_unremitted' => '1' ) ), $owed ), 'AC-2 "Cash collected, not remitted" finds the order whose cash is still owed' );
		$check( $is( $list( array( 'status' => 'wc-' . StatusModel::PREPARING ) ), $late ), 'AC-2 filtered by status' );
		$check( $is( $list( array( 's' => $phone ) ), $late ), 'AC-2 found by phone' );
		$check( $is( $list( array( 's' => "{$tag}-Bare@example.invalid" ) ), $bare ), 'AC-2 found by email' );
		$check( in_array( $full, $list( array( 's' => (string) $full ) ), true ), 'AC-2 found by order number' );
		$check( $is( $list( array( 's' => "Owed {$tag}" ) ), $owed ), 'AC-2 found by customer' );

		// ---- FR-014: the queues ------------------------------------------------------------------------------------
		$keys   = array();
		$counts = array();
		$page   = t208_page( array( 'status' => 'wc-' . StatusModel::PREPARING ), $cookies );
		foreach ( $page->query( '//ul[contains(@class,"subsubsub")]/li' ) as $li ) {
			$key            = trim( $li->getAttribute( 'class' ) );
			$keys[]         = $key;
			$counts[ $key ] = (int) preg_replace( '/\D/', '', (string) $page->evaluate( 'string(.//span[@class="count"])', $li ) );
		}
		$queues = array( 'wc-on-hold', 'wc-processing', 'wc-' . StatusModel::PREPARING, 'wc-' . StatusModel::SHIPPED, 'wc-' . StatusModel::OUT_FOR_DELIVERY, 'wc-' . StatusModel::DELIVERY_FAILED, 'wc-' . StatusModel::COD_COLLECTED );
		$check( array_merge( array( 'all' ), $queues ) === array_slice( $keys, 0, 8 ), 'FR-014 All and the seven queues come first, in the order an order moves: ' . implode( ', ', $keys ) );
		$stored = array();
		foreach ( $queues as $queue ) {
			$stored[ $queue ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders WHERE type = 'shop_order' AND status = %s", $queue ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$check( $stored === array_intersect_key( array_replace( $stored, $counts ), $stored ) && array() === array_diff( $queues, $keys ), 'FR-014 each queue\'s number is the number of its orders in the database: ' . wp_json_encode( $stored ) );
		$check( 'wc-' . StatusModel::PREPARING === trim( (string) $page->evaluate( 'string(//ul[contains(@class,"subsubsub")]/li[a[@aria-current="page"]]/@class)' ) ), 'FR-014 the open queue is the one marked as current' );

		// ---- FR-013, SC-003: a longer list asks the database nothing more --------------------------------------------
		// Fifteen more, so that one search finds five orders and another twenty.
		add_filter( 'pre_http_request', $no_net, PHP_INT_MAX );
		for ( $i = 0; $i < 15; $i++ ) {
			$make( 'More' . $i, 'cod', '2026-11-1' . ( $i % 10 ), array( array( $lamp, 1 ), array( $kettle, 2 ) ), 'Maadi', '01002220000' );
		}
		foreach ( $mine as $id ) {
			$o = $fresh( $id );
			$o->set_billing_company( "five{$tag}" );
			$o->save();
		}
		foreach ( array( 'class-wp-screen', 'screen', 'template', 'class-wp-list-table', 'misc' ) as $file ) {
			require_once ABSPATH . "wp-admin/includes/{$file}.php";
		}
		require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		wp_set_current_user( $staff );
		set_current_screen( OrderListTidy::SCREEN );
		$table = wc_get_container()->get( ListTable::class );
		// WP-CLI made the list before there was a screen, and without one it draws WooCommerce's own columns only.
		( new \ReflectionProperty( \WP_List_Table::class, 'screen' ) )->setValue( $table, get_current_screen() );
		$table->setup( array( 'order_type' => 'shop_order' ) );
		$heads = new \ReflectionProperty( \WP_List_Table::class, '_column_headers' );
		$info = new \ReflectionMethod( \WP_List_Table::class, 'get_column_info' );
		$cost = static function ( string $term, bool $ours, bool $courier ) use ( $table, $wpdb, $heads, $info ): array {
			$_GET     = array( 'page' => 'wc-orders', 's' => $term, 'search-filter' => 'all' );
			$_REQUEST = $_GET;
			$cell     = array( OrderListColumns::class, 'cell' );
			$rows     = array( OrderListColumns::class, 'rowClasses' );
			$hook     = 'manage_' . OrderListTidy::SCREEN . '_custom_column';
			$heads->setValue( $table, null );
			if ( ! $ours ) {
				$columns = $info->invoke( $table );
				$columns = array( array_filter( $columns[0], static fn ( $key ): bool => ! str_starts_with( (string) $key, 'mizzey_' ), ARRAY_FILTER_USE_KEY ), $columns[1], $columns[2], 'order_number' );
				$heads->setValue( $table, $columns );
				remove_action( $hook, $cell, 20 );
				remove_filter( 'woocommerce_shop_order_list_table_order_css_classes', $rows, 10 );
			}
			$removed = ! $courier && remove_action( $hook, 'bosta_wco_column_cb_data', 10 );
			wp_cache_flush();
			$before = $wpdb->num_queries;
			ob_start();
			$table->prepare_items();
			$table->display_rows();
			$drawn = (string) ob_get_clean();
			$asked = $wpdb->num_queries - $before;
			if ( ! $ours ) {
				add_action( $hook, $cell, 20, 2 );
				add_filter( 'woocommerce_shop_order_list_table_order_css_classes', $rows, 10, 2 );
			}
			if ( $removed ) {
				add_action( $hook, 'bosta_wco_column_cb_data', 10, 2 );
			}
			$heads->setValue( $table, null );
			return array( $asked, substr_count( $drawn, '<tr id="order-' ), substr_count( $drawn, 'class="mizzey-next"' ) );
		};
		$cost( $tag, true, true ); // What a process asks once is asked here.
		$five           = $cost( "five{$tag}", true, false );
		$twenty         = $cost( $tag, true, false );
		$five_without   = $cost( "five{$tag}", false, false );
		$twenty_without = $cost( $tag, false, false );
		$check( array( 5, 5 ) === array( $five[1], $five[2] ) && array( 20, 20 ) === array( $twenty[1], $twenty[2] ), "SC-003 the two lists really drew 5 and 20 orders with our columns ({$five[1]}, {$five[2]} and {$twenty[1]}, {$twenty[2]})" );
		$check( array( 5, 0, 20, 0 ) === array( $five_without[1], $five_without[2], $twenty_without[1], $twenty_without[2] ), 'SC-003 and the same orders without them' );
		// WooCommerce asks one thing for each order, its type, when the list checks who may edit it.
		$check( 15 === $twenty[0] - $five[0], "SC-003 the whole list, without the courier's cells, asks one thing more for each of 15 more orders, WooCommerce's own: {$five[0]} and {$twenty[0]}" );
		$check( $five[0] - $five_without[0] === $twenty[0] - $twenty_without[0], 'FR-013 our columns ask no more for 20 orders than for 5: ' . ( $five[0] - $five_without[0] ) . ' and ' . ( $twenty[0] - $twenty_without[0] ) );
		// The courier's plugin loads the order again for every cell of every row, ours and WooCommerce's too. That is
		// its code, so what it adds is told and not judged.
		if ( function_exists( 'bosta_wco_column_cb_data' ) ) {
			$told = array();
			foreach ( array( 'with our columns' => true, 'without them' => false ) as $words => $ours ) {
				$told[] = $words . ' ' . $cost( "five{$tag}", $ours, true )[0] . ' for 5 orders and ' . $cost( $tag, $ours, true )[0] . ' for 20';
			}
			$s->note( 'With the courier\'s cells the whole list asks, ' . implode( '; ', $told ) );
		}
		remove_filter( 'pre_http_request', $no_net, PHP_INT_MAX );

		return $ok;
	}
);
