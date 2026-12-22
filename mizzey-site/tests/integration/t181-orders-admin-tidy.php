<?php
/**
 * t181, specs/084-orders-admin-tidy, part A (slice 1, the next-step buttons): over HTTP as a signed-in Shop manager,
 * as a browser does. A Confirmed order's screen shows Mark as preparing, Cancel order and Refund beside the status
 * dropdown; pressing Mark as preparing saves Preparing through WooCommerce's own form, with the timeline note naming
 * the staff member; a press made from an out-of-date screen changes nothing and names the status the order is in now
 * and the one pressed; Cancel order needs the reason; a member of staff without the refund permission sees no Refund
 * button and a forged Refund press is refused; and a status the courier reports still moves an
 * order whose earlier steps were made with the buttons. Settings are restored and only this scenario's users and
 * orders are removed. Part B (slice 2) checks the orders list; part C (slice 3) checks that no Paymob column, filter,
 * sheet or notice is left on it.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Orders\CancellationField;
use MizzeySite\Orders\NextSteps;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Roles\RefundCapability;
use MizzeySite\Shipping\BostaCarrier;
use MizzeySite\Shipping\CarrierStatus;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

/**
 * A signed-in Shop manager's cookies, enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t181_staff( Scenario $s, bool $refunds = true ): array {
	list( $user, ) = two_factor_user( $s, 'shop_manager' );
	if ( ! $refunds ) {
		// Set aside for this account only: the role keeps the permission.
		$user->add_cap( RefundCapability::CAP, false );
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

/** The order's edit screen as the staff member's browser gets it. */
function t181_screen( int $id, array $cookies ): array {
	return two_factor_http( 'GET', admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), array(), $cookies );
}

/** The next-step group of an order screen, or '' when the screen has none. */
function t181_group( string $html ): string {
	return 1 === preg_match( '/<div[^>]*class="[^"]*mizzey-next-steps[^"]*"[^>]*>.*?<\/div>/s', $html, $m ) ? $m[0] : '';
}

/** The labels of the buttons in the next-step group, in order. */
function t181_buttons( string $html ): array {
	preg_match_all( '/<button[^>]*>(.*?)<\/button>/s', t181_group( $html ), $m );
	return array_map( static fn ( $label ) => trim( wp_strip_all_tags( html_entity_decode( $label ) ) ), $m[1] );
}

/**
 * What the order form on a loaded screen sends, as a browser does: every input, select and textarea of the form that
 * posts action=edit_order, by name and in order (a checkbox or radio only when ticked, no submit button).
 *
 * @return list<array{0:string,1:string}>
 */
function t181_form( string $html ): array {
	$doc = new \DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$xpath = new \DOMXPath( $doc );
	$form  = $xpath->query( '//form[.//input[@name="action" and @value="edit_order"]]' )->item( 0 );
	if ( ! $form instanceof \DOMElement ) {
		return array();
	}
	$pairs = array();
	foreach ( $xpath->query( './/input | .//select | .//textarea', $form ) as $field ) {
		$name = $field->getAttribute( 'name' );
		if ( '' === $name || $field->hasAttribute( 'disabled' ) ) {
			continue;
		}
		if ( 'select' === $field->nodeName ) {
			$options  = $xpath->query( './/option', $field );
			$selected = $xpath->query( './/option[@selected]', $field );
			$chosen   = $selected->length > 0 ? $selected : ( $options->length > 0 && ! $field->hasAttribute( 'multiple' ) ? array( $options->item( 0 ) ) : array() );
			foreach ( $chosen as $option ) {
				$pairs[] = array( $name, $option->hasAttribute( 'value' ) ? $option->getAttribute( 'value' ) : trim( $option->textContent ) );
			}
			continue;
		}
		if ( 'textarea' === $field->nodeName ) {
			$pairs[] = array( $name, $field->textContent );
			continue;
		}
		$type = strtolower( $field->getAttribute( 'type' ) );
		if ( in_array( $type, array( 'submit', 'button', 'image', 'file', 'reset' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $field->hasAttribute( 'checked' ) ) ) {
			continue;
		}
		$pairs[] = array( $name, $field->getAttribute( 'value' ) );
	}
	return $pairs;
}

/**
 * Press a next-step button on a screen already loaded: the whole order form as the screen showed it, with the pressed
 * button's name and value added, and any field given in $set changed first (the cancellation reason, say).
 */
function t181_press( int $id, array $page, string $step, array $set = array() ): array {
	$pairs = t181_form( $page['body'] );
	foreach ( $pairs as $i => $pair ) {
		if ( array_key_exists( $pair[0], $set ) ) {
			$pairs[ $i ][1] = (string) $set[ $pair[0] ];
			unset( $set[ $pair[0] ] );
		}
	}
	foreach ( $set as $name => $value ) {
		$pairs[] = array( (string) $name, (string) $value );
	}
	$pairs[] = array( NextSteps::FIELD, $step );
	$body    = implode( '&', array_map( static fn ( $p ) => rawurlencode( $p[0] ) . '=' . rawurlencode( $p[1] ), $pairs ) );
	$r       = wp_remote_post( admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), array( 'timeout' => 60, 'redirection' => 0, 'cookies' => $page['cookies'], 'body' => $body, 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ) ) ); // storefront-guard: exempt, an admin screen and not a storefront page.
	if ( is_wp_error( $r ) ) {
		return array( 'status' => 0, 'body' => '', 'location' => '', 'cookies' => array() );
	}
	return array(
		'status'   => (int) wp_remote_retrieve_response_code( $r ),
		'body'     => (string) wp_remote_retrieve_body( $r ),
		'location' => (string) wp_remote_retrieve_header( $r, 'location' ),
		'cookies'  => $page['cookies'],
	);
}

/** The page staff land on after a press: WooCommerce's redirect followed, where the notices are printed. */
function t181_landing( array $pressed, array $cookies ): string {
	return '' !== $pressed['location'] ? two_factor_http( 'GET', $pressed['location'], array(), $cookies )['body'] : $pressed['body'];
}

$t181_part_a = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$tag  = 't181' . wp_rand( 1000, 9999 );
	$keep = array();
	foreach ( array( CarrierStatus::MAP, CarrierStatus::SEEN ) as $option ) {
		$keep[ $option ] = get_option( $option, null );
	}
	$s->on_finish(
		static function () use ( $keep ): void {
			foreach ( $keep as $option => $value ) {
				null === $value ? delete_option( $option ) : update_option( $option, $value, false );
			}
			wp_set_current_user( 0 );
		}
	);
	$fresh = static function ( int $id ): \WC_Order {
		wp_cache_flush();
		return wc_get_order( $id );
	};
	$product = $s->simple_product( "{$tag} serum", '120.00', null );
	// Made in the given status before its first save, so no move goes through the guard (Confirmed to On hold is refused).
	$make    = function ( string $status = 'processing' ) use ( $s, $product, $tag ): int {
		$o = wc_create_order();
		$o->add_product( $product, 1 );
		$o->calculate_totals();
		$o->set_status( $status );
		$o->set_payment_method( 'fixture_card' );
		$o->set_billing_email( "{$tag}@example.invalid" );
		$o->save();
		$s->track_order( $o->get_id() );
		return $o->get_id();
	};
	list( $staff, $cookies ) = t181_staff( $s );

	// ---- AC-1, AC-3: the Confirmed order's screen -------------------------------------------------------------
	$order = $make();
	$page  = t181_screen( $order, $cookies );
	$check( 200 === $page['status'], 'setup: the order screen answered 200 to the signed-in Shop manager (' . $page['status'] . ')' );
	$check( array( 'Mark as preparing', 'Cancel order', 'Refund' ) === t181_buttons( $page['body'] ), 'AC-1 a Confirmed card order shows Mark as preparing, Cancel order and Refund (' . wp_json_encode( t181_buttons( $page['body'] ) ) . ')' );
	$check( 1 === preg_match( '/<select[^>]*name="order_status"/', $page['body'] ), 'AC-3 the status dropdown stays on the screen' );
	$check( str_contains( t181_group( $page['body'] ), 'data-mizzey-confirm' ), 'AC-4 Cancel order carries its confirmation' );
	$check( 1 === preg_match( '/<button(?=[^>]*type="button")(?![^>]*\sname=)[^>]*>\s*Refund\s*<\/button>/', t181_group( $page['body'] ) ), 'AC-5 the Refund button is type=button with no name: it submits nothing' );
	$fields = array_column( t181_form( $page['body'] ), 1, 0 );
	$check( 'processing' === ( $fields[ NextSteps::FROM ] ?? '' ) && '' !== ( $fields['_payment_method'] ?? '' ), 'setup: the form read from the screen carries the row\'s status and WooCommerce\'s own fields' );

	// ---- AC-2: Mark as preparing, through WooCommerce's own form ---------------------------------------------
	$notes_before = count( wc_get_order_notes( array( 'order_id' => $order ) ) );
	$pressed      = t181_press( $order, $page, StatusModel::PREPARING );
	$check( in_array( $pressed['status'], array( 301, 302 ), true ), 'AC-2 the press is saved and WooCommerce sends the screen back (' . $pressed['status'] . ')' );
	$check( $fresh( $order )->has_status( StatusModel::PREPARING ), 'AC-2 Mark as preparing saves Preparing (' . $fresh( $order )->get_status() . ')' );
	$notes = wc_get_order_notes( array( 'order_id' => $order ) );
	$named = array_filter( $notes, static fn ( $n ) => $n->added_by === $staff->display_name && str_contains( wp_strip_all_tags( (string) $n->content ), StatusModel::name( StatusModel::PREPARING ) ) );
	$check( count( $notes ) > $notes_before && array() !== $named, 'AC-2 the timeline note names the staff member, as the dropdown\'s does' );

	// ---- AC-2: a press from an out-of-date screen ------------------------------------------------------------
	$stale = $make();
	$old   = t181_screen( $stale, $cookies );
	$moved = $fresh( $stale );
	$moved->update_status( StatusModel::PREPARING );
	$moved = $fresh( $stale );
	$moved->update_status( StatusModel::SHIPPED );
	$refused = t181_press( $stale, $old, StatusModel::PREPARING );
	$check( $fresh( $stale )->has_status( StatusModel::SHIPPED ), 'AC-2 a press from an out-of-date screen changes nothing (' . $fresh( $stale )->get_status() . ')' );
	$after = t181_landing( $refused, $cookies );
	$check( str_contains( $after, 'notice-error' ) && str_contains( $after, esc_html( StatusModel::name( StatusModel::SHIPPED ) ) ) && str_contains( $after, esc_html( StatusModel::name( StatusModel::PREPARING ) ) . ' was not applied' ), 'AC-2 the refused press names the status the order is in now and the one pressed' );

	// An On hold screen, the order cancelled meanwhile, Mark as confirmed pressed.
	$held = $fresh( $make( 'on-hold' ) );
	$held_page = t181_screen( $held->get_id(), $cookies );
	$check( in_array( 'Mark as confirmed', t181_buttons( $held_page['body'] ), true ), 'AC-1 an On hold order offers Mark as confirmed' );
	$gone = $fresh( $held->get_id() );
	$gone->update_status( 'cancelled', 't181: cancelled meanwhile.' );
	$late = t181_landing( t181_press( $held->get_id(), $held_page, 'processing' ), $cookies );
	$check( $fresh( $held->get_id() )->has_status( 'cancelled' ), 'AC-2 a Cancelled order stays Cancelled when an On hold screen presses Mark as confirmed (' . $fresh( $held->get_id() )->get_status() . ')' );
	$check( str_contains( $late, 'notice-error' ) && str_contains( $late, esc_html( StatusModel::name( 'cancelled' ) ) ) && str_contains( $late, esc_html( StatusModel::name( 'processing' ) ) . ' was not applied' ), 'AC-2 the notice names Cancelled and the pressed status' );

	// ---- AC-4: Cancel order needs the reason ----------------------------------------------------------------
	$cancel = $make();
	$screen = t181_screen( $cancel, $cookies );
	$bare   = t181_landing( t181_press( $cancel, $screen, 'cancelled', array( CancellationField::FIELD => '' ) ), $cookies );
	$check( $fresh( $cancel )->has_status( 'processing' ), 'AC-4 Cancel order with no reason cancels nothing (' . $fresh( $cancel )->get_status() . ')' );
	$check( str_contains( $bare, 'notice-error' ) && str_contains( $bare, 'give the reason for the cancellation' ), 'AC-4 the refused cancellation asks for the reason' );
	$screen = t181_screen( $cancel, $cookies );
	t181_press( $cancel, $screen, 'cancelled', array( CancellationField::FIELD => "{$tag} customer asked to cancel" ) );
	$reasons = array_filter( wc_get_order_notes( array( 'order_id' => $cancel ) ), static fn ( $n ) => str_contains( (string) $n->content, "{$tag} customer asked to cancel" ) );
	$check( $fresh( $cancel )->has_status( 'cancelled' ) && array() !== $reasons, 'AC-4 with a reason the order is Cancelled and the reason is in the timeline (' . $fresh( $cancel )->get_status() . ')' );

	// ---- AC-5: no Refund button without the refund permission ------------------------------------------------
	list( , $limited ) = t181_staff( $s, false );
	$other             = $make();
	$limited_page      = t181_screen( $other, $limited );
	$labels            = t181_buttons( $limited_page['body'] );
	$check( in_array( 'Mark as preparing', $labels, true ) && ! in_array( 'Refund', $labels, true ), 'AC-5 staff without the refund permission see no Refund button (' . wp_json_encode( $labels ) . ')' );
	$forged = t181_landing( t181_press( $other, $limited_page, 'refunded' ), $limited );
	$check( $fresh( $other )->has_status( 'processing' ) && array() === $fresh( $other )->get_refunds(), 'AC-5 a forged Refund press from staff without the permission moves nothing and records no refund (' . $fresh( $other )->get_status() . ')' );
	$check( str_contains( $forged, 'notice-error' ) && str_contains( $forged, 'needs the refund permission' ), 'AC-5 the forged press is refused with the permission notice' );

	// ---- AC-6: the courier still moves an order stepped on with the buttons ----------------------------------
	$page = t181_screen( $order, $cookies );
	$check( array( 'Mark as shipped' ) === array_slice( t181_buttons( $page['body'] ), 0, 1 ), 'AC-1 a Preparing order offers Mark as shipped first' );
	t181_press( $order, $page, StatusModel::SHIPPED );
	$check( $fresh( $order )->has_status( StatusModel::SHIPPED ), 'AC-2 Mark as shipped saves Shipped (' . $fresh( $order )->get_status() . ')' );
	if ( ! class_exists( '\Bosta_Webhook_Handler' ) && defined( 'WP_PLUGIN_DIR' ) && is_readable( WP_PLUGIN_DIR . '/bosta-woocommerce/includes/class-bosta-webhook-handler.php' ) ) {
		require_once WP_PLUGIN_DIR . '/bosta-woocommerce/includes/class-bosta-webhook-handler.php';
	}
	$check( class_exists( '\Bosta_Webhook_Handler' ), 'setup: the official Bosta plugin is installed, with its webhook handler' );
	update_option( CarrierStatus::MAP, array( '41' => 'out-for-delivery' ), false );
	$shipped = $fresh( $order );
	$shipped->update_meta_data( BostaCarrier::TRACKING, "{$tag}TRK" );
	$shipped->save();
	if ( class_exists( '\Bosta_Webhook_Handler' ) ) {
		\Bosta_Webhook_Handler::handle_status_update( $fresh( $order ), array( 'state' => 41, 'description' => 'Out for delivery' ) );
	}
	$check( $fresh( $order )->has_status( StatusModel::OUT_FOR_DELIVERY ), 'AC-6 a status the courier reports still moves the order with no staff action (' . $fresh( $order )->get_status() . ')' );

	return $ok;
};

/*
 * ---- Part B (slice 2, the orders list), its own scenario --------------------------------------------------------
 * Over HTTP as a signed-in Administrator: the courier's Customer Info and Delivered at columns are hidden for a new
 * member of staff and shown for one who saved them in Screen Options; the courier's three buttons and three filters
 * are still on the list; and our payment, carrier, date and cash filters are there and each returns the right orders.
 */

/**
 * A signed-in Administrator's cookies, enrolled in two-factor sign-in where it is enforced.
 *
 * @return array{0:\WP_User,1:list<\WP_Http_Cookie>}
 */
function t181b_admin( Scenario $s ): array {
	list( $user, ) = two_factor_user( $s, 'administrator' );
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

/** The orders list as the Administrator's browser gets it, with the given filters. */
function t181b_list( array $cookies, array $filters = array() ): string {
	$url = add_query_arg( array_merge( array( 'page' => 'wc-orders', 'status' => 'all' ), $filters ), admin_url( 'admin.php' ) );
	return two_factor_http( 'GET', $url, array(), $cookies )['body'];
}

/** Whether the list's header cell of a column carries WordPress's "hidden" class. */
function t181b_hidden( string $html, string $column ): ?bool {
	if ( 1 !== preg_match( '/<th[^>]*id=["\']' . preg_quote( $column, '/' ) . '["\'][^>]*class=["\']([^"\']*)["\']/', $html, $m )
		&& 1 !== preg_match( '/<th[^>]*class=["\']([^"\']*column-' . preg_quote( $column, '/' ) . '[^"\']*)["\']/', $html, $m ) ) {
		return null;
	}
	return in_array( 'hidden', preg_split( '/\s+/', $m[1] ), true );
}

/** The ids of the given orders that the list shows. */
function t181b_rows( string $html, array $ids ): array {
	return array_values( array_filter( $ids, static fn ( int $id ): bool => str_contains( $html, '<tr id="order-' . $id . '"' ) ) );
}

$t181_part_b = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$tag = 't181b' . wp_rand( 1000, 9999 );
	$s->on_finish( static fn () => wp_set_current_user( 0 ) );
	$check( 'woocommerce_page_wc-orders' === \MizzeySite\Admin\OrderListTidy::SCREEN && function_exists( 'bosta_add_extra_tablenav_components_hpos' ), 'setup: orders in WooCommerce\'s own tables, and the official Bosta plugin is active' );

	// ---- AC-8: two courier columns hidden for a new member of staff, shown once saved -----------------------
	list( $admin, $cookies ) = t181b_admin( $s );
	$html = t181b_list( $cookies );
	$check( true === t181b_hidden( $html, 'bosta_customer_info' ) && true === t181b_hidden( $html, 'bosta_delivery_date' ), 'AC-8 Customer Info and Delivered at start hidden' );
	$check( false === t181b_hidden( $html, 'bosta_tracking_number' ) && false === t181b_hidden( $html, 'bosta_status' ) && false === t181b_hidden( $html, 'bosta_sync_status' ), 'AC-8 the courier\'s tracking number, status and sync columns stay shown' );
	update_user_option( $admin->ID, 'manage' . \MizzeySite\Admin\OrderListTidy::SCREEN . 'columnshidden', array( 'billing_address', 'shipping_address', 'wc_actions' ), true );
	$html = t181b_list( $cookies );
	$check( false === t181b_hidden( $html, 'bosta_customer_info' ) && false === t181b_hidden( $html, 'bosta_delivery_date' ), 'AC-8 a member of staff who showed them in Screen Options keeps them shown' );

	// ---- AC-7: the courier's buttons and filters are still on the list ---------------------------------------
	foreach ( array( 'name="create_pickup"', 'id="send-all-orders-btn"', 'name="fetch_status"', 'id="bosta_status_filter"', 'id="bosta_sync_status_filter"', 'id="bosta_ranking_status_filter"' ) as $mark ) {
		$check( str_contains( $html, $mark ), "AC-7 the courier's {$mark} is on the list" );
	}

	// ---- AC-9: our filters are there, and each returns the right orders --------------------------------------
	foreach ( array( 'name="mizzey_payment"', 'name="mizzey_carrier"', 'name="mizzey_from"', 'name="mizzey_to"', 'name="mizzey_unremitted"' ) as $mark ) {
		$check( str_contains( $html, $mark ), "AC-9 our {$mark} filter is on the list" );
	}
	$product = $s->simple_product( "{$tag} serum", '120.00', null );
	$make    = function ( string $method, string $carrier, string $date, bool $unremitted ) use ( $s, $product, $tag ): int {
		$o = $s->order_for( $product, 1 );
		$o->set_payment_method( $method );
		$o->set_billing_email( "{$tag}@example.invalid" );
		$o->set_date_created( $date . ' 12:00:00' );
		if ( '' !== $carrier ) {
			$o->update_meta_data( \MizzeySite\Emails\Shipped::CARRIER, $carrier );
		}
		if ( $unremitted ) {
			$o->update_meta_data( \MizzeySite\Shipping\CodReconciliation::COLLECTED, '120.00' );
		}
		$o->save();
		return $o->get_id();
	};
	$a    = $make( 'cod', "{$tag}Bosta", '2026-10-05', true );
	$b    = $make( 'bacs', "{$tag}Bosta", '2026-10-20', false );
	$c    = $make( 'cod', "{$tag}Other", '2026-10-25', false );
	$mine = array( $a, $b, $c );
	// Narrowed to this scenario's orders by WooCommerce's own search, so other orders never push them off the page.
	$list = static fn ( array $filters ): array => t181b_rows( t181b_list( $cookies, array_merge( array( 's' => $tag, 'search-filter' => 'all' ), $filters ) ), $mine );
	$check( array( $a, $b, $c ) === $list( array() ), 'setup: WooCommerce\'s search alone finds the three orders' );
	$check( array( $a, $c ) === $list( array( 'mizzey_payment' => 'cod' ) ), 'AC-9 the payment filter returns the cash orders' );
	$check( array( $a, $b ) === $list( array( 'mizzey_carrier' => "{$tag}Bosta" ) ), 'AC-9 the carrier filter returns that carrier\'s orders' );
	$check( array( $b, $c ) === $list( array( 'mizzey_from' => '2026-10-20', 'mizzey_to' => '2026-10-25' ) ), 'AC-9 the date filter returns the orders in the range' );
	$check( array( $a ) === $list( array( 'mizzey_unremitted' => '1' ) ), 'AC-9 the cash filter returns the order collected and not remitted' );

	return $ok;
};

/*
 * Part C (slice 3, AC-10, FR-014): the old Paymob plugin is gone, so the orders list, as the Administrator's browser
 * gets it, has no Paymob column, filter, sheet or notice. The PayTabs notice (shown only without keys, F-7) is
 * covered by t157, t158 and t68 and is not repeated here.
 */
$t181_part_c = static function ( Scenario $s ): bool {
	$ok    = true;
	$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
		$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
		$ok = $ok && $condition;
	};
	$s->on_finish( static fn () => wp_set_current_user( 0 ) );
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$check( ! is_plugin_active( 'paymob-for-woocommerce/init-paymob.php' ), 'AC-10 the old Paymob plugin is not active (FR-014)' );

	list( , $cookies ) = t181b_admin( $s );
	$html = t181b_list( $cookies );
	$check( str_contains( $html, 'id="wc-orders-filter"' ) || str_contains( $html, '<table class="wp-list-table' ), 'setup: the orders list loaded' );
	$check( ! str_contains( $html, 'paymob-admin-css' ) && ! str_contains( $html, 'paymob-for-woocommerce/assets/css/admin.css' ), 'AC-10 the orders list loads no Paymob admin sheet' );
	$check( 0 === preg_match( '/<th[^>]*(?:id|class)=["\'][^"\']*paymob/i', $html ), 'AC-10 no column whose key names Paymob' );
	$headers = preg_match_all( '/<th[^>]*>(.*?)<\/th>/is', $html, $m ) ? $m[1] : array();
	$check( array() === array_filter( $headers, static fn ( string $cell ): bool => false !== stripos( wp_strip_all_tags( $cell ), 'paymob' ) ), 'AC-10 no column whose label names Paymob' );
	$check( 0 === preg_match( '/<(?:select|input)[^>]*name=["\'][^"\']*paymob/i', $html ), 'AC-10 no filter whose key names Paymob' );
	$notices = preg_match_all( '/<div[^>]*class=["\'][^"\']*\bnotice\b[^"\']*["\'][^>]*>(.*?)<\/div>/is', $html, $n ) ? $n[1] : array();
	$check( array() === array_filter( $notices, static fn ( string $body ): bool => false !== stripos( $body, 'paymob' ) ), 'AC-10 no Paymob notice' );
	return $ok;
};

// One scenario, so the runner (which keeps the last verdict line) reports every part; a later part runs even when an
// earlier one fails.
run(
	new Scenario( 't181-orders-admin-tidy', 'ADM-87, ADM-90, ADM-91, ADM-159: next-step buttons on the order screen, a tidier orders list, and no Paymob on it' ),
	static function ( Scenario $s ) use ( $t181_part_a, $t181_part_b, $t181_part_c ): bool {
		$a = $t181_part_a( $s );
		$b = $t181_part_b( $s );
		$c = $t181_part_c( $s );
		return $a && $b && $c;
	}
);
