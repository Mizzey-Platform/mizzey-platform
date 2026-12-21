<?php
/**
 * t181, specs/084-orders-admin-tidy, part A (slice 1, the next-step buttons): over HTTP as a signed-in Shop manager,
 * as a browser does. A Confirmed order's screen shows Mark as preparing, Cancel order and Refund beside the status
 * dropdown; pressing Mark as preparing saves Preparing through WooCommerce's own form, with the timeline note naming
 * the staff member; a press made from an out-of-date screen is refused with the guard's notice and changes nothing; a
 * member of staff without the refund permission sees no Refund button; and a status the courier reports still moves an
 * order whose earlier steps were made with the buttons. Settings are restored and only this scenario's users and
 * orders are removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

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
 * Press a next-step button on a screen already loaded: WooCommerce's own form, posted with its own nonces, the
 * dropdown left as the screen showed it.
 */
function t181_press( int $id, array $page, string $step ): array {
	$fields = array(
		'action'                 => 'edit_order',
		'_wpnonce'               => two_factor_field( $page['body'], '_wpnonce' ),
		'woocommerce_meta_nonce' => two_factor_field( $page['body'], 'woocommerce_meta_nonce' ),
		'original_order_status'  => two_factor_field( $page['body'], 'original_order_status' ),
		'order_status'           => 1 === preg_match( '/<select[^>]*name="order_status".*?<option[^>]*value="([^"]*)"[^>]*selected/s', $page['body'], $m ) ? $m[1] : '',
		NextSteps::FIELD         => $step,
	);
	return two_factor_http( 'POST', admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $id ), $fields, $page['cookies'] );
}

run(
	new Scenario( 't181-orders-admin-tidy', 'ADM-87, ADM-90, ADM-91: next-step buttons on the order screen' ),
	function ( Scenario $s ): bool {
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
		$make    = function () use ( $s, $product, $tag ): int {
			$o = $s->order_for( $product, 1 );
			$o->set_payment_method( 'fixture_card' );
			$o->set_billing_email( "{$tag}@example.invalid" );
			$o->save();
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
		$after = '' !== $refused['location'] ? two_factor_http( 'GET', $refused['location'], array(), $cookies ) : $refused;
		$check( str_contains( $after['body'], 'notice-error' ) && str_contains( $after['body'], 'cannot move to' ), 'AC-2 the refused press says why, with the guard\'s notice' );

		// ---- AC-5: no Refund button without the refund permission ------------------------------------------------
		list( , $limited ) = t181_staff( $s, false );
		$other             = $make();
		$labels            = t181_buttons( t181_screen( $other, $limited )['body'] );
		$check( in_array( 'Mark as preparing', $labels, true ) && ! in_array( 'Refund', $labels, true ), 'AC-5 staff without the refund permission see no Refund button (' . wp_json_encode( $labels ) . ')' );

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
	}
);
