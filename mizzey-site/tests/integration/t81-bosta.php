<?php
/**
 * t81: shipping through Bosta (SHIP-01, SHIP-03 to SHIP-05, SHIP-08, SHIP-09, SHIP-12 to SHIP-17, INT-02).
 * See specs/041-bosta.
 *
 * Bosta's calls are made through the official plugin's own webhook handler, as Bosta's webhook would make them. With no
 * table saved, Bosta's published codes are mapped by the default legend (I-08, D-47); a saved table wins entirely.
 *
 * AC-1: a zone for a governorate with its rate; a free-shipping coupon overrides it.
 * AC-2: a rate carries its estimate in the customer's language.
 * AC-3: the carrier layer reads the plugin; the tracking number fills the order's shipment unless staff gave one.
 * AC-4: the default legend moves an order through Bosta's codes and leaves exceptions and 46 to staff; a review one
 *       code set stays through later codes, a move included; a delivery answers a failed attempt (47), and behind any
 *       other review is held until staff mark it reviewed; a table staff save wins entirely. An unmapped code, or a
 *       refused move, never moves the order and marks it for review; mapping it moves it.
 * AC-5: returned to origin is its own state, never delivered.
 * AC-6: a delivered cash order is COD Collected with the amount kept once; the remittance moves it to Delivered;
 *       the unremitted list.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Orders\TransitionGuard;
use MizzeySite\Shipping\BostaCarrier;
use MizzeySite\Shipping\CarrierStatus;
use MizzeySite\Shipping\CodReconciliation;
use MizzeySite\Shipping\DeliveryEstimate;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't81-bosta', 'SHIP-01 to SHIP-17, INT-02: shipping through Bosta' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag  = 't81' . wp_rand( 1000, 9999 );
		$keep = array();
		foreach ( array( CarrierStatus::MAP, CarrierStatus::SEEN ) as $option ) {
			$keep[ $option ] = get_option( $option, null );
		}
		$s->on_finish(
			static function () use ( $keep ): void {
				foreach ( $keep as $option => $value ) {
					null === $value ? delete_option( $option ) : update_option( $option, $value, false );
				}
				$_GET  = array();
				$_POST = array();
				do_action( 'wpml_switch_language', null );
				wp_set_current_user( 0 );
			}
		);
		if ( ! class_exists( '\Bosta_Webhook_Handler' ) && defined( 'WP_PLUGIN_DIR' ) && is_readable( WP_PLUGIN_DIR . '/bosta-woocommerce/includes/class-bosta-webhook-handler.php' ) ) {
			require_once WP_PLUGIN_DIR . '/bosta-woocommerce/includes/class-bosta-webhook-handler.php';
		}
		$check( class_exists( '\Bosta_Webhook_Handler' ) && method_exists( '\Bosta_Webhook_Handler', 'handle_status_update' ), 'INT-02 the official Bosta plugin is installed, with its webhook handler' );
		$fresh = static function ( int $id ): \WC_Order {
			wp_cache_flush();
			return wc_get_order( $id );
		};
		// Bosta's webhook, through the plugin's own handler.
		$bosta = static function ( int $id, int $state, string $description ) use ( $fresh ): \WC_Order {
			\Bosta_Webhook_Handler::handle_status_update( $fresh( $id ), array( 'state' => $state, 'description' => $description ) );
			return $fresh( $id );
		};
		$product = $s->simple_product( "{$tag} serum", '120.00', null );
		$make    = function ( string $method, string $status ) use ( $s, $product, $tag ): int {
			$o = wc_create_order();
			$o->add_product( $product, 2 );
			$o->set_payment_method( $method );
			$o->set_billing_email( "{$tag}@example.invalid" );
			$o->calculate_totals();
			$o->save();
			$s->track_order( $o->get_id() );
			// Walked through the status model's allowed moves, as staff would.
			foreach ( array( 'processing', StatusModel::PREPARING, StatusModel::SHIPPED ) as $step ) {
				if ( $o->has_status( $status ) ) {
					break;
				}
				$o->update_status( $step );
			}
			return $o->get_id();
		};

		// ---- AC-3: the carrier layer and the tracking number ------------------------------------------------------
		$card = $make( 'fixture_card', StatusModel::PREPARING );
		$o    = $fresh( $card );
		$o->update_meta_data( BostaCarrier::TRACKING, "{$tag}TRK" );
		$o->save();
		$carriers = CarrierStatus::carriers();
		$check( 1 === count( $carriers ) && $carriers[0] instanceof BostaCarrier && $carriers[0]->ownsOrder( $fresh( $card ) ), 'AC-3 Bosta is reached through the carrier layer and owns the order the plugin pushed' );
		$check( 'Bosta' === Shipped::shipment( $fresh( $card ) )['carrier'] && "{$tag}TRK" === Shipped::shipment( $fresh( $card ) )['tracking'], 'AC-3 the tracking number Bosta returned fills the order\'s shipment, for the customer and the Shipped email' );
		$typed = $fresh( $card );
		$typed->update_meta_data( Shipped::TRACKING, "{$tag}BYHAND" );
		$typed->save();
		$check( "{$tag}BYHAND" === Shipped::shipment( $fresh( $card ) )['tracking'], 'AC-3 a tracking number staff typed is kept' );
		$typed->delete_meta_data( Shipped::TRACKING );
		$typed->save();

		// ---- AC-4: the default legend, while staff have saved no table (I-08, D-47) -------------------------------
		delete_option( CarrierStatus::MAP );
		$legend = $make( 'fixture_card', StatusModel::PREPARING );
		$o      = $bosta( $legend, 10, 'Pickup requested' );
		$check( $o->has_status( StatusModel::PREPARING ) && '' === (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-4 default: pickup requested (10) is informational, the order stays and is not in review (' . $o->get_status() . ')' );
		$o = $bosta( $legend, 21, 'Picked up from business' );
		$check( $o->has_status( StatusModel::SHIPPED ), 'AC-4 default: picked up from business (21) is in transit (' . $o->get_status() . ')' );
		$o = $bosta( $legend, 24, 'Received at warehouse' );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' === (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-4 default: received at warehouse (24) keeps it in transit, no review' );
		$o = $bosta( $legend, 41, 'Picked up' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ), 'AC-4 default: picked up for delivery (41) is out for delivery (' . $o->get_status() . ')' );
		$o = $bosta( $legend, 47, 'Exception' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ) && str_contains( (string) $o->get_meta( CarrierStatus::REVIEW ), 'check the parcel with Bosta' ), 'AC-4 default: an exception (47) is left to staff: the order stays, in review, and the text says to check the parcel with Bosta' );
		$staff = (int) wp_insert_user( array( 'user_login' => "{$tag}lgd", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}lgd@example.invalid", 'role' => 'shop_manager' ) );
		$s->track_user( $staff );
		wp_set_current_user( $staff );
		$_POST = array( CarrierStatus::CLEAR => '1', CarrierStatus::CLEAR . '_nonce' => wp_create_nonce( CarrierStatus::CLEAR ) );
		CarrierStatus::reviewed( $legend );
		$_POST = array();
		wp_set_current_user( 0 );
		$o = $bosta( $legend, 45, 'Delivered' );
		$check( $o->has_status( 'completed' ), 'AC-4 default: delivered (45) is Delivered once staff cleared the exception (' . $o->get_status() . ')' );
		$legend_cash = $make( 'cod', StatusModel::SHIPPED );
		$o           = $bosta( $legend_cash, 45, 'Delivered' );
		$check( $o->has_status( StatusModel::COD_COLLECTED ) && wc_format_decimal( $o->get_total() ) === (string) $o->get_meta( CodReconciliation::COLLECTED ), 'AC-6 default: a delivered cash order is COD Collected with the amount kept (' . $o->get_status() . ')' );
		// The whole default table, as the spec's Status legend lists it.
		$expected = array_fill_keys( array( 10, 11, 20, 40 ), 'informational' ) + array_fill_keys( array( 21, 22, 23, 24, 25, 30 ), 'in-transit' ) + array( 41 => 'out-for-delivery', 45 => 'delivered' );
		$default  = CarrierStatus::map();
		ksort( $expected );
		ksort( $default );
		$check( $expected === $default, 'AC-4 default: the table in force is the spec\'s, code for code (' . wp_json_encode( $default ) . ')' );
		$to_staff = array( 46, 47, 48, 49, 60, 100, 101, 102, 103, 104, 105 );
		$check( $to_staff === array_map( 'intval', CarrierStatus::DEFAULT_REVIEW ), 'AC-4 default: the codes left to staff are the spec\'s' );
		foreach ( $to_staff as $code ) {
			$check( null === CarrierStatus::stateFor( (string) $code ), "AC-4 default: Bosta code {$code} has no default, staff look at it" );
		}
		// Returned to business (46): Bosta sends it for an exchange, a customer return pickup and a returning parcel alike.
		$o = $bosta( $make( 'fixture_card', StatusModel::SHIPPED ), 46, 'Returned to business' );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' !== (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-5 default: returned to business (46) always goes to staff review, not moved (' . $o->get_status() . ')' );
		// A later ordinary code never clears a review another code set.
		$kept = $make( 'fixture_card', StatusModel::SHIPPED );
		$bosta( $kept, 47, 'Exception' );
		$o = $bosta( $kept, 20, 'Route assigned' );
		$check( $o->has_status( StatusModel::SHIPPED ) && str_contains( (string) $o->get_meta( CarrierStatus::REVIEW ), ' 47 ' ), 'AC-4 default: an exception (47) then an informational code (20) keeps the review 47 set (' . $o->get_status() . ')' );
		$moved = $make( 'fixture_card', StatusModel::PREPARING );
		$bosta( $moved, 47, 'Exception' );
		$o = $bosta( $moved, 24, 'Received at warehouse' );
		$check( $o->has_status( StatusModel::SHIPPED ) && str_contains( (string) $o->get_meta( CarrierStatus::REVIEW ), ' 47 ' ), 'AC-4 default: an exception (47) then received at warehouse (24) moves the order to Shipped and keeps the review 47 set (' . $o->get_status() . ')' );

		// ---- AC-4, AC-6: a delivery while a review is open is never lost ------------------------------------------
		$meta  = static fn ( \WC_Order $o, string $key ): string => (string) $o->get_meta( $key );
		$noted = static fn ( int $id, string $text ): int => count( array_filter( wc_get_order_notes( array( 'order_id' => $id ) ), static fn ( $n ) => str_contains( $n->content, $text ) ) );
		// Staff mark the order reviewed on its form, which also posts the status the form was opened with, or one they chose.
		$told        = array();
		$review_form = static function ( int $id, string $choice = '' ) use ( $staff, $fresh, &$told ): string {
			global $wpdb;
			wp_set_current_user( $staff );
			// Staff come later than the courier: WooCommerce saves the whole order after a meta change only when its last
			// save is older than this second.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}wc_orders SET date_updated_gmt = %s WHERE id = %d", gmdate( 'Y-m-d H:i:s', time() - 60 ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_flush();
			$_POST = array( CarrierStatus::CLEAR => '1', CarrierStatus::CLEAR . '_nonce' => wp_create_nonce( CarrierStatus::CLEAR ), 'order_status' => 'wc-' . ( '' === $choice ? $fresh( $id )->get_status() : $choice ) );
			CarrierStatus::reviewed( $id );
			TransitionGuard::screen( $id );
			$told = (array) ( get_transient( 'mizzey_order_notices_' . $staff ) ?: array() );
			delete_transient( 'mizzey_order_notices_' . $staff );
			$posted = (string) $_POST['order_status'];
			$_POST  = array();
			wp_set_current_user( 0 );
			return $posted;
		};
		// The same handler inside the carrier's own request, as WordPress frames it: a repeated code is a new report.
		$webhook = static function ( int $id, int $state, string $description ) use ( $bosta ): \WC_Order {
			$request = new \WP_REST_Request( 'POST', "/bosta/v1/webhook/orders/{$id}" );
			apply_filters( 'rest_request_before_callbacks', null, array(), $request );
			$o = $bosta( $id, $state, $description );
			apply_filters( 'rest_request_after_callbacks', null, array(), $request );
			return $o;
		};
		foreach ( array( 'fixture_card' => 'completed', 'cod' => StatusModel::COD_COLLECTED ) as $method => $end ) {
			$amount = static fn ( \WC_Order $o ): string => 'cod' === $method ? (string) wc_format_decimal( $o->get_total() ) : '';
			// 47 then 45: the delivery answers the failed attempt.
			$id = $make( $method, StatusModel::SHIPPED );
			$bosta( $id, 47, 'Exception' );
			$o = $bosta( $id, 45, 'Delivered' );
			$check( $o->has_status( $end ) && '' === $meta( $o, CarrierStatus::REVIEW ) && '' === $meta( $o, CarrierStatus::REVIEW_CODES ) && '' === $meta( $o, CarrierStatus::HELD ) && 'bosta:45' === $meta( $o, CarrierStatus::APPLIED ) && $amount( $o ) === $meta( $o, CodReconciliation::COLLECTED ), "AC-4, AC-6 ({$method}) a failed attempt (47) then a delivery (45): the review closes by itself and the order moves (" . $o->get_status() . ', ' . $meta( $o, CodReconciliation::COLLECTED ) . ')' );
			$check( 1 === $noted( $id, 'was followed by a delivery' ), "AC-4 ({$method}) one note says the delivery followed the attempt that needed review" );
			// 46 then 45: held, sent again and saved again, then applied on the save that marks it reviewed.
			$id = $make( $method, StatusModel::SHIPPED );
			$bosta( $id, 46, 'Returned to business' );
			$bosta( $id, 45, 'Delivered' );
			$webhook( $id, 45, 'Delivered' );
			$fresh( $id )->save();
			$o = $fresh( $id );
			$check( $o->has_status( StatusModel::SHIPPED ) && 'bosta:46|review|' === $meta( $o, CarrierStatus::APPLIED ) && str_starts_with( $meta( $o, CarrierStatus::HELD ), '45|' ) && '' === $meta( $o, CodReconciliation::COLLECTED ) && '' === $meta( $o, CarrierStatus::REACHED ), "AC-4, AC-6 ({$method}) returned (46) then a delivery (45): held, nothing collected or applied (" . $o->get_status() . ', ' . $meta( $o, CarrierStatus::HELD ) . ')' );
			$check( 1 === substr_count( $meta( $o, CarrierStatus::REVIEW ), 'has since reported 45, Delivered. It applies when you mark this reviewed.' ) && 1 === $noted( $id, 'has since reported 45' ), "AC-4 ({$method}) the review and one note name the held delivery, once however often it is sent or saved" );
			$posted = $review_form( $id );
			$o      = $fresh( $id );
			$check( $o->has_status( $end ) && 'wc-' . $end === $posted && array() === $told && '' === $meta( $o, CarrierStatus::REVIEW ) && '' === $meta( $o, CarrierStatus::HELD ) && 'bosta:45' === $meta( $o, CarrierStatus::APPLIED ) && $amount( $o ) === $meta( $o, CodReconciliation::COLLECTED ), "AC-4, AC-6 ({$method}) marked reviewed: the held delivery applies on that save, and the form's status follows it (" . $o->get_status() . ', ' . $posted . ')' );
		}
		// A second failed attempt, after staff cleared the first.
		$again = $make( 'fixture_card', StatusModel::SHIPPED );
		$webhook( $again, 47, 'Exception' );
		$review_form( $again );
		$fresh( $again )->save();
		$check( '' === $meta( $fresh( $again ), CarrierStatus::REVIEW ), 'AC-4 saving the order after staff cleared a review does not open it again' );
		$o = $webhook( $again, 47, 'Exception' );
		$check( '47=' === $meta( $o, CarrierStatus::REVIEW_CODES ) && str_contains( $meta( $o, CarrierStatus::REVIEW ), ' 47 ' ), 'AC-4 a second failed attempt (47) opens a new review' );
		// A second code joins the review.
		$two = $make( 'fixture_card', StatusModel::SHIPPED );
		$bosta( $two, 46, 'Returned to business' );
		$o = $bosta( $two, 104, 'Archived' );
		$check( '46=,104=' === $meta( $o, CarrierStatus::REVIEW_CODES ) && str_contains( $meta( $o, CarrierStatus::REVIEW ), ' 46 ' ) && str_contains( $meta( $o, CarrierStatus::REVIEW ), ' 104 ' ), 'AC-4 returned (46) then archived (104): the review keeps both texts and both codes (' . $meta( $o, CarrierStatus::REVIEW_CODES ) . ')' );
		update_option( CarrierStatus::MAP, array( '46' => 'informational' ), false );
		CarrierStatus::recheck();
		$check( '' !== $meta( $fresh( $two ), CarrierStatus::REVIEW ), 'AC-4 mapping one of the two codes does not close the review' );
		update_option( CarrierStatus::MAP, array( '46' => 'informational', '104' => 'informational' ), false );
		CarrierStatus::recheck();
		$o = $fresh( $two );
		$check( '' === $meta( $o, CarrierStatus::REVIEW ) && $o->has_status( StatusModel::SHIPPED ), 'AC-4 mapping both closes it' );
		delete_option( CarrierStatus::MAP );
		// Staff map 46 to returned while a delivery is held behind its review.
		$table   = array( '45' => 'delivered', '46' => 'returned' );
		$waiting = $make( 'cod', StatusModel::SHIPPED );
		$bosta( $waiting, 46, 'Returned to business' );
		$bosta( $waiting, 45, 'Delivered' );
		update_option( CarrierStatus::MAP, $table, false );
		CarrierStatus::recheck();
		$o = $fresh( $waiting );
		$check( $o->has_status( StatusModel::SHIPPED ) && '46=' === $meta( $o, CarrierStatus::REVIEW_CODES ) && str_starts_with( $meta( $o, CarrierStatus::HELD ), '45|' ), 'AC-4, AC-5 mapping 46 to returned does not fail an order whose delivery is held: it stays for staff (' . $o->get_status() . ')' );
		$review_form( $waiting );
		$o = $fresh( $waiting );
		$check( $o->has_status( StatusModel::COD_COLLECTED ) && (string) wc_format_decimal( $o->get_total() ) === $meta( $o, CodReconciliation::COLLECTED ), 'AC-4, AC-6 marked reviewed, that delivery applies with its cash (' . $o->get_status() . ')' );
		// A returned code that arrives after the held delivery joins the review.
		$late = $make( 'cod', StatusModel::SHIPPED );
		$bosta( $late, 104, 'Archived' );
		$bosta( $late, 45, 'Delivered' );
		$o = $bosta( $late, 46, 'Returned to business' );
		$check( $o->has_status( StatusModel::SHIPPED ) && '104=,46=returned' === $meta( $o, CarrierStatus::REVIEW_CODES ) && str_starts_with( $meta( $o, CarrierStatus::HELD ), '45|' ), 'AC-4, AC-5 a returned code after a held delivery joins the review and moves nothing (' . $o->get_status() . ')' );
		delete_option( CarrierStatus::MAP );
		// A code staff cleared is not applied by a later table change or save.
		$cleared = $make( 'fixture_card', StatusModel::SHIPPED );
		$webhook( $cleared, 46, 'Returned to business' );
		$review_form( $cleared );
		update_option( CarrierStatus::MAP, $table, false );
		CarrierStatus::recheck();
		$fresh( $cleared )->save();
		$o = $fresh( $cleared );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' === $meta( $o, CarrierStatus::REVIEW ), 'AC-4 mapping a code staff already reviewed, then saving the order, does not apply it (' . $o->get_status() . ')' );
		$o = $webhook( $cleared, 46, 'Returned to business' );
		$check( $o->has_status( StatusModel::DELIVERY_FAILED ), 'AC-5 the same code from Bosta again is applied by the table (' . $o->get_status() . ')' );
		delete_option( CarrierStatus::MAP );
		// A status the order screen refuses (Cancelled with no reason) settles nothing.
		$refused = $make( 'cod', StatusModel::PREPARING );
		$bosta( $refused, 46, 'Returned to business' );
		$bosta( $refused, 45, 'Delivered' );
		$before = $fresh( $refused );
		$posted = $review_form( $refused, 'cancelled' );
		$o      = $fresh( $refused );
		$check( 'wc-' . StatusModel::PREPARING === $posted && $meta( $before, CarrierStatus::REVIEW ) === $meta( $o, CarrierStatus::REVIEW ) && str_starts_with( $meta( $o, CarrierStatus::HELD ), '45|' ) && 0 === $noted( $refused, 'marked reviewed' ), 'AC-4 a refused status on the reviewed save keeps the review and the held delivery (' . $posted . ')' );
		// The order screen's Custom Fields box cannot write what the plugin writes.
		$check( is_protected_meta( BostaCarrier::CODE, 'post' ) && is_protected_meta( BostaCarrier::LABEL, 'post' ) && is_protected_meta( BostaCarrier::DELIVERED, 'post' ), "AC-4 the carrier's code, status and delivery time are protected order fields" );
		// Staff moved the order ahead by hand.
		$by_hand = $make( 'fixture_card', StatusModel::SHIPPED );
		$fresh( $by_hand )->update_status( StatusModel::OUT_FOR_DELIVERY );
		$o = $bosta( $by_hand, 24, 'Received at warehouse' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ) && '' === $meta( $o, CarrierStatus::REVIEW ), 'AC-4 a late code (24) does not move back an order staff put ahead (' . $o->get_status() . ')' );

		// Staff saving the table: their table wins entirely, a row left blank stays blank.
		update_option( CarrierStatus::MAP, array( '21' => 'in-transit' ), false );
		$o = $bosta( $make( 'fixture_card', StatusModel::SHIPPED ), 45, 'Delivered' );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' !== (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-4 a saved table wins: delivered (45) left blank is never taken as delivered (' . $o->get_status() . ')' );
		delete_option( CarrierStatus::MAP );
		$admin_view = (int) wp_insert_user( array( 'user_login' => "{$tag}view", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}view@example.invalid", 'role' => 'administrator' ) );
		$s->track_user( $admin_view );
		wp_set_current_user( $admin_view );
		$_GET = array( 'section' => 'mizzey_carrier_statuses' );
		ob_start();
		CarrierStatus::settings();
		$screen = (string) ob_get_clean();
		$_GET = array();
		wp_set_current_user( 0 );
		$check( 1 === preg_match( '/name="mizzey_carrier_map\[45\]">(?:(?!<\/select>).)*value="delivered" selected/s', $screen ) && str_contains( $screen, 'name="mizzey_carrier_map[47]"' ) && str_contains( $screen, 'starting values' ), 'AC-4 the screen offers the default as starting values staff can change, and lists the codes left to staff' );

		// ---- AC-4: an unmapped code, then mapped -----------------------------------------------------------------
		update_option( CarrierStatus::MAP, array(), false );
		$o = $bosta( $card, 20, 'Picked up' );
		$check( $o->has_status( StatusModel::PREPARING ) && '' !== (string) $o->get_meta( CarrierStatus::REVIEW ) && isset( get_option( CarrierStatus::SEEN )['bosta:20'] ), 'AC-4 a code with no mapping leaves the order where it was, marks it for review and lists the code (' . $o->get_status() . ')' );
		$notes_before = count( wc_get_order_notes( array( 'order_id' => $card ) ) );
		$o->save();
		$check( count( wc_get_order_notes( array( 'order_id' => $card ) ) ) === $notes_before, 'AC-4 saving the order again adds nothing while the code is still unmapped' );
		// Staff map the codes in WooCommerce, Settings, Shipping, Carrier statuses.
		$mapper = (int) wp_insert_user( array( 'user_login' => "{$tag}map", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}map@example.invalid", 'role' => 'administrator' ) );
		$s->track_user( $mapper );
		wp_set_current_user( $mapper );
		$_GET  = array( 'section' => 'mizzey_carrier_statuses' );
		$_POST = array( CarrierStatus::NONCE . '_nonce' => wp_create_nonce( CarrierStatus::NONCE ), 'mizzey_carrier_map' => array( '20' => 'in-transit', '41' => 'out-for-delivery', '45' => 'delivered', '46' => 'returned', '11' => 'informational' ) );
		CarrierStatus::save();
		$_GET  = array();
		$_POST = array();
		wp_set_current_user( 0 );
		$o = $fresh( $card );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' === (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-4 once staff map the code the order in review moves (' . $o->get_status() . ')' );
		$o = $bosta( $card, 41, 'Out for delivery' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ), 'AC-4 out for delivery is reflected on the order' );
		$o = $bosta( $card, 11, 'Note' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ), 'AC-4 an informational code changes nothing' );
		$o = $bosta( $card, 45, 'Delivered' );
		$check( $o->has_status( 'completed' ) && '' === (string) $o->get_meta( CodReconciliation::COLLECTED ), 'AC-4 a paid order Bosta delivered is Delivered, with no cash record' );

		// A move the status model refuses.
		$early = $make( 'fixture_card', 'processing' );
		$o     = $bosta( $early, 45, 'Delivered' );
		$check( $o->has_status( 'processing' ) && str_contains( (string) $o->get_meta( CarrierStatus::REVIEW ), 'cannot move there' ) && str_contains( (string) $o->get_meta( CarrierStatus::REVIEW ), 'set the order status by hand once the order allows it' ), 'AC-4 delivered on an order still Processing is not applied: the order is marked for review, which says to set the status by hand later' );

		// ---- AC-5: returned to origin --------------------------------------------------------------------------
		$back = $make( 'fixture_card', StatusModel::SHIPPED );
		$o    = $bosta( $back, 46, 'Returned to business' );
		$check( $o->has_status( StatusModel::DELIVERY_FAILED ) && ! $o->has_status( 'completed' ), 'AC-5 returned to origin is its own state, never Delivered (' . $o->get_status() . ')' );

		// ---- AC-6: cash on delivery ----------------------------------------------------------------------------
		$cash = $make( 'cod', StatusModel::SHIPPED );
		// Bosta's plugin stores its own delivery time with the delivered state; the collection is dated by it.
		$with_time = $fresh( $cash );
		$with_time->update_meta_data( \MizzeySite\Shipping\BostaCarrier::DELIVERED, 'Monday, 02/11/2026 03:45pm' );
		$with_time->save();
		$o    = $bosta( $cash, 45, 'Delivered' );
		$collected = (string) $o->get_meta( CodReconciliation::COLLECTED );
		$bosta_at  = ( new \DateTimeImmutable( '2026-11-02 15:45:00', new \DateTimeZone( 'Africa/Cairo' ) ) )->getTimestamp();
		$check( $o->has_status( StatusModel::COD_COLLECTED ) && wc_format_decimal( $o->get_total() ) === $collected && $bosta_at === (int) $o->get_meta( CodReconciliation::COLLECTED_AT ), 'AC-6 a delivered cash order is COD Collected, with the amount kept and the time Bosta delivered it, not the time the store read the code (' . $o->get_status() . ', ' . $collected . ', ' . $o->get_meta( CodReconciliation::COLLECTED_AT ) . ')' );
		$o->update_meta_data( BostaCarrier::CODE, '' );
		$o->save();
		$o = $bosta( $cash, 45, 'Delivered' );
		$check( $collected === (string) $o->get_meta( CodReconciliation::COLLECTED ) && 1 === count( array_filter( wc_get_order_notes( array( 'order_id' => $cash ) ), static fn ( $n ) => str_contains( $n->content, '45' ) ) ), 'AC-6 the same code again changes nothing' );
		$unremitted = static function (): array {
			$_GET = array( 'mizzey_unremitted' => '1' );
			$args = CodReconciliation::query( array( 'limit' => -1, 'type' => 'shop_order', 'return' => 'ids' ) );
			$_GET = array();
			return array_map( 'intval', (array) wc_get_orders( $args ) );
		};
		$check( in_array( $cash, $unremitted(), true ) && ! in_array( $card, $unremitted(), true ), 'AC-6 the cash order collected and not remitted is listed; a card order is not' );
		$check( null !== CodReconciliation::remit( $fresh( $cash ), '0', '2026-11-02', 'X' ) && $fresh( $cash )->has_status( StatusModel::COD_COLLECTED ), 'AC-6 a remittance with no amount is refused' );
		$staff = (int) wp_insert_user( array( 'user_login' => "{$tag}fin", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}fin@example.invalid", 'role' => 'shop_manager' ) );
		$s->track_user( $staff );
		wp_set_current_user( $staff );
		$check( null === CodReconciliation::remit( $fresh( $cash ), $collected, '2026-11-02', "{$tag}RMT" ), 'AC-6 staff record the remittance' );
		wp_set_current_user( 0 );
		$o = $fresh( $cash );
		$r = CodReconciliation::of( $o );
		$check( $o->has_status( 'completed' ) && $collected === $r['remitted'] && '2026-11-02' === $r['remitted_at'] && "{$tag}RMT" === $r['reference'] && $collected === $r['collected'], 'AC-6 the remittance is kept apart from the collection, and the order is Delivered (' . $o->get_status() . ')' );
		$check( ! in_array( $cash, $unremitted(), true ), 'AC-6 a remitted order leaves the unremitted list' );
		// The plugin's webhook writes the time without a year ("Monday, 2 Nov 3:45 PM"): read too, the year from the weekday.
		$hooked = $make( 'cod', StatusModel::SHIPPED );
		$h      = $fresh( $hooked );
		$h->update_meta_data( \MizzeySite\Shipping\BostaCarrier::DELIVERED, 'Monday, 2 Nov 3:45 PM' );
		$h->save();
		$o = $bosta( $hooked, 45, 'Delivered' );
		$check( $bosta_at === (int) $o->get_meta( CodReconciliation::COLLECTED_AT ), 'AC-6 the time from Bosta\'s webhook, written without a year, dates the collection too (' . $o->get_meta( CodReconciliation::COLLECTED_AT ) . ')' );
		// From the order screen: WooCommerce's own save runs after the remittance and must keep Delivered.
		$cash2 = $make( 'cod', StatusModel::SHIPPED );
		$bosta( $cash2, 45, 'Delivered' );
		wp_set_current_user( $staff );
		$posted = $_POST;
		$_POST  = array(
			CodReconciliation::NONCE . '_nonce' => wp_create_nonce( CodReconciliation::NONCE ),
			'mizzey_cod_remitted'               => (string) $fresh( $cash2 )->get_meta( CodReconciliation::COLLECTED ),
			'mizzey_cod_remitted_at'            => '2026-11-02',
			'mizzey_cod_reference'              => "{$tag}SCR",
			'order_status'                      => 'wc-' . StatusModel::COD_COLLECTED,
		);
		CodReconciliation::save( $cash2 );
		$form_status = (string) $_POST['order_status'];
		$_POST       = $posted;
		wp_set_current_user( 0 );
		$check( 'wc-completed' === $form_status && $fresh( $cash2 )->has_status( 'completed' ), 'AC-6 a remittance from the order screen hands WooCommerce\'s own save the Delivered status, so no refused change is recorded (' . $form_status . ')' );

		// ---- No path from a doubtful carrier status to Delivered ------------------------------------------------------
		// An unmapped code on a shipped order: it stays shipped, in review.
		$odd = $make( 'fixture_card', StatusModel::SHIPPED );
		$o   = $bosta( $odd, 77, 'Unknown' );
		$check( $o->has_status( StatusModel::SHIPPED ) && '' !== (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-4 an unmapped code on a shipped order is never taken as delivered: it stays Shipped, in review' );
		// Staff cannot move an order in review to Delivered until they mark it reviewed.
		$o->update_status( 'completed' );
		$check( ! $fresh( $odd )->has_status( 'completed' ), 'AC-4 an order whose carrier status is in review cannot be moved to Delivered' );
		$reviewer = (int) wp_insert_user( array( 'user_login' => "{$tag}rev", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}rev@example.invalid", 'role' => 'shop_manager' ) );
		$s->track_user( $reviewer );
		wp_set_current_user( $reviewer );
		$_POST = array( CarrierStatus::CLEAR => '1', CarrierStatus::CLEAR . '_nonce' => wp_create_nonce( CarrierStatus::CLEAR ) );
		CarrierStatus::reviewed( $odd );
		$_POST = array();
		wp_set_current_user( 0 );
		$o = $fresh( $odd );
		$o->update_status( 'completed' );
		$check( '' === (string) $fresh( $odd )->get_meta( CarrierStatus::REVIEW ) && $fresh( $odd )->has_status( 'completed' ), 'AC-4 once staff mark it reviewed, they decide' );
		// Older statuses never move an order back.
		$ahead = $make( 'fixture_card', StatusModel::PREPARING );
		$bosta( $ahead, 20, 'Picked up' );
		$bosta( $ahead, 41, 'Out for delivery' );
		$o = $bosta( $ahead, 20, 'Picked up' );
		$check( $o->has_status( StatusModel::OUT_FOR_DELIVERY ), 'AC-4 an older code arriving late does not move the order back (' . $o->get_status() . ')' );
		// Delivered cash, then returned: review, and no remittance until it is resolved.
		$both = $make( 'cod', StatusModel::SHIPPED );
		$bosta( $both, 45, 'Delivered' );
		$o = $bosta( $both, 46, 'Returned to business' );
		$check( $o->has_status( StatusModel::COD_COLLECTED ) && '' !== (string) $o->get_meta( CarrierStatus::REVIEW ), 'AC-5 returned after delivered cannot be applied: the order is in review' );
		$check( null !== CodReconciliation::remit( $fresh( $both ), (string) $o->get_total(), '2026-11-02', 'X' ) && ! $fresh( $both )->has_status( 'completed' ), 'AC-5 an order in review takes no remittance, so it cannot reach Delivered' );
		// Remittance before collection, malformed money, impossible dates.
		$early_cash = $make( 'cod', StatusModel::SHIPPED );
		$check( null !== CodReconciliation::remit( $fresh( $early_cash ), '100', '2026-11-02', 'X' ) && '' === (string) $fresh( $early_cash )->get_meta( CodReconciliation::REMITTED ), 'AC-6 a remittance before the carrier reported the cash collected is refused' );
		$staff_cash = $make( 'cod', StatusModel::SHIPPED );
		$o          = $fresh( $staff_cash );
		$o->update_status( StatusModel::COD_COLLECTED );
		$o = $fresh( $staff_cash );
		$check( wc_format_decimal( $o->get_total() ) === (string) $o->get_meta( CodReconciliation::COLLECTED ) && (int) $o->get_meta( CodReconciliation::COLLECTED_AT ) > 0, 'AC-6 staff moving a cash order to COD Collected records what was collected and when' );
		$check( null !== CodReconciliation::remit( $o, '100-50', '2026-11-02', 'X' ) && null !== CodReconciliation::remit( $o, '100', '2026-99-99', 'X' ) && '' === (string) $fresh( $staff_cash )->get_meta( CodReconciliation::REMITTED ), 'AC-6 a malformed amount or an impossible date is refused' );

		// ---- AC-4: the table is in the administration ------------------------------------------------------------
		$admin = (int) wp_insert_user( array( 'user_login' => "{$tag}adm", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}adm@example.invalid", 'role' => 'administrator' ) );
		$s->track_user( $admin );
		wp_set_current_user( $admin );
		$_GET  = array( 'section' => 'mizzey_carrier_statuses' );
		$_POST = array( CarrierStatus::NONCE . '_nonce' => wp_create_nonce( CarrierStatus::NONCE ), 'mizzey_carrier_map' => array( '20' => 'in-transit', '46' => 'returned', '99' => 'delivered', 'x' => 'delivered', '47' => 'paid' ), 'mizzey_carrier_new_code' => '33' );
		CarrierStatus::save();
		ob_start();
		CarrierStatus::settings();
		$screen = (string) ob_get_clean();
		$map    = CarrierStatus::map();
		$check( array( '20' => 'in-transit', '46' => 'returned', '99' => 'delivered' ) === $map && str_contains( $screen, '>33<' ) && str_contains( $screen, 'Returned to origin is its own state' ), 'AC-4 staff edit the mapping in WooCommerce, Settings, Shipping, Carrier statuses; a code that is not a number and a state that does not exist are refused' );
		$_POST = array( 'mizzey_carrier_map' => array( '20' => 'delivered' ) );
		CarrierStatus::save();
		$check( 'in-transit' === ( CarrierStatus::map()['20'] ?? '' ), 'AC-4 a change without the form\'s nonce is refused' );

		// ---- AC-1: a governorate zone, its rate, and free shipping by coupon --------------------------------------
		// A governorate as this store lists them: WooCommerce's codes, or Bosta's where its plugin replaces them.
		$gov  = (string) array_key_first( (array) WC()->countries->get_states( 'EG' ) );
		$zone = new \WC_Shipping_Zone();
		$zone->set_zone_name( "{$tag} Cairo" );
		$zone->set_zone_order( 0 );
		$zone->add_location( 'EG:' . $gov, 'state' );
		$zone->save();
		$s->on_finish( static function () use ( $zone ) { $zone->delete(); } );
		// The zone order is stored unsigned: the store's other zones are moved after this one for the run, and back.
		foreach ( \WC_Shipping_Zones::get_zones() as $existing ) {
			if ( (int) $existing['id'] !== $zone->get_id() ) {
				$moved = new \WC_Shipping_Zone( (int) $existing['id'] );
				$order = $moved->get_zone_order();
				$moved->set_zone_order( $order + 1000 );
				$moved->save();
				$s->on_finish( static function () use ( $moved, $order ) { $moved->set_zone_order( $order ); $moved->save(); } );
			}
		}
		$flat = $zone->add_shipping_method( 'flat_rate' );
		update_option( "woocommerce_flat_rate_{$flat}_settings", array( 'enabled' => 'yes', 'title' => 'Cairo', 'cost' => '45', 'tax_status' => 'none', 'mizzey_estimate_en' => '1 to 2 working days', 'mizzey_estimate_ar' => 'من يوم إلى يومين عمل' ) );
		$free = $zone->add_shipping_method( 'free_shipping' );
		update_option( "woocommerce_free_shipping_{$free}_settings", array( 'enabled' => 'yes', 'title' => 'Free', 'requires' => 'coupon' ) );
		\WC_Cache_Helper::get_transient_version( 'shipping', true );
		$package = array( 'destination' => array( 'country' => 'EG', 'state' => $gov, 'postcode' => '', 'city' => 'Cairo', 'address' => '', 'address_2' => '' ), 'contents' => array(), 'contents_cost' => 240, 'applied_coupons' => array() );
		$matched = \WC_Shipping_Zones::get_zone_matching_package( $package );
		$check( $matched->get_id() === $zone->get_id(), 'AC-1 an address in Cairo governorate falls in the Cairo zone staff made in admin' );
		$coupon = new \WC_Coupon();
		$coupon->set_code( "{$tag}ship" );
		$coupon->set_props( array( 'discount_type' => 'fixed_cart', 'amount' => '0', 'free_shipping' => true ) );
		$coupon->save();
		$s->track_post( $coupon->get_id() );
		WC()->cart->empty_cart( false );
		WC()->customer->set_shipping_country( 'EG' );
		WC()->customer->set_shipping_state( $gov );
		WC()->cart->add_to_cart( $product->get_id(), 2 );
		WC()->cart->calculate_totals();
		$rates_of = static function (): array {
			$out = array();
			foreach ( WC()->shipping()->get_packages() as $p ) {
				foreach ( (array) ( $p['rates'] ?? array() ) as $rate ) {
					$out[ $rate->get_method_id() ] = $rate;
				}
			}
			return $out;
		};
		$before = $rates_of();
		WC()->cart->apply_coupon( "{$tag}ship" );
		WC()->cart->calculate_totals();
		$after = $rates_of();
		WC()->cart->empty_cart( false );
		wc_clear_notices();
		$check( isset( $before['flat_rate'] ) && '45.00' === wc_format_decimal( $before['flat_rate']->get_cost(), 2 ) && ! isset( $before['free_shipping'] ) && isset( $after['free_shipping'] ), 'AC-1 the zone\'s rate is charged, and a free-shipping coupon brings free shipping' );
		$check( '1 to 2 working days' === (string) ( isset( $before['flat_rate'] ) ? ( $before['flat_rate']->get_meta_data()[ DeliveryEstimate::META ] ?? '' ) : '' ), 'AC-2 the rate the cart offers carries its estimate' );

		// ---- AC-2: the estimate, in the customer's language -------------------------------------------------------
		$estimate = static function ( string $lang ) use ( $flat ): string {
			do_action( 'wpml_switch_language', $lang );
			$rate = new \WC_Shipping_Rate( "flat_rate:{$flat}", 'Cairo', 45, array(), 'flat_rate', $flat );
			DeliveryEstimate::rates( array( $rate ) );
			return (string) ( $rate->get_meta_data()[ DeliveryEstimate::META ] ?? '' );
		};
		$en = $estimate( 'en' );
		$ar = $estimate( 'ar' );
		do_action( 'wpml_switch_language', null );
		$check( '1 to 2 working days' === $en && 'من يوم إلى يومين عمل' === $ar, 'AC-2 the rate carries its estimate in the customer\'s language (' . $en . ' / ' . $ar . ')' );
		$bare = new \WC_Shipping_Rate( 'free_shipping:' . $free, 'Free', 0, array(), 'free_shipping', $free );
		DeliveryEstimate::rates( array( $bare ) );
		$check( ! isset( $bare->get_meta_data()[ DeliveryEstimate::META ] ), 'AC-2 a rate with no estimate shows none' );
		// WooCommerce caches rates per package hash: the language is part of the package, so the hash differs per language.
		$package = static function ( string $lang ): string {
			do_action( 'wpml_switch_language', $lang );
			$p = DeliveryEstimate::packages( array( array( 'contents' => array(), 'destination' => array( 'country' => 'EG', 'state' => 'EG-01' ) ) ) );
			return md5( wp_json_encode( $p[0] ) );
		};
		$hash_en = $package( 'en' );
		$hash_ar = $package( 'ar' );
		do_action( 'wpml_switch_language', null );
		$check( $hash_en !== $hash_ar, 'AC-2 the same cart in English and in Arabic is a different shipping package, so a cached English estimate is never shown in Arabic' );

		return $ok;
	}
);
