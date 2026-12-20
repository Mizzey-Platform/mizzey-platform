<?php
/**
 * t172, the order update emails (specs/077-emails-invoice-as-drawn, slice 2; NOTF-02): payment failed, card payment
 * being confirmed (on hold), on its way with and without tracking, delivered with the review ask, and refunds, partial
 * and full. Each event sends the customer one email, drawn in the shared layout. Try again links only to the order's
 * own pay page, the tracking link only exists with a tracking number, and a refund shows the refunded amount exactly.
 * Mails are caught at wp_mail's own short circuit, so nothing leaves the machine. Every order and product it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Emails\Shipped;
use MizzeySite\Emails\ShippedEmail;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't172-order-update-emails', 'NOTF-02: the order update emails (specs/077 slice 2)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$made = array();
		$s->on_finish( static function () use ( $trap, &$made ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			foreach ( array_reverse( $made ) as $object ) {
				$object->delete( true );
			}
		} );

		$product = new \WC_Product_Simple();
		$product->set_name( 't172 Peach Perfect Creatine' );
		$product->set_regular_price( '1000' );
		$product->set_status( 'publish' );
		$product->save();
		$made[] = $product;

		$order_for = static function ( string $payment ) use ( $product, &$made ): \WC_Order {
			$order = wc_create_order();
			$order->add_product( $product, 2 );
			$order->set_address( array( 'first_name' => 'Mariam', 'last_name' => 'Hassan', 'email' => 't172@example.test', 'phone' => '+201000000000', 'address_1' => '12 Nile Street', 'city' => 'Sheikh Zayed', 'state' => 'EGGZ', 'country' => 'EG' ), 'billing' );
			$order->set_address( array( 'first_name' => 'Mariam', 'last_name' => 'Hassan', 'address_1' => '12 Nile Street', 'city' => 'Sheikh Zayed', 'state' => 'EGGZ', 'country' => 'EG' ), 'shipping' );
			$order->set_payment_method( $payment );
			$order->set_payment_method_title( 'cod' === $payment ? 'Cash on delivery' : 'Card' );
			$order->update_meta_data( 'wpml_language', 'en' );
			$order->calculate_totals();
			$order->save();
			$made[] = $order;
			return $order;
		};
		$ours = static fn ( array $mail ): bool => str_contains( (string) ( $mail['message'] ?? '' ), 'class="mz-card"' )
			&& str_contains( implode( ',', (array) ( $mail['to'] ?? '' ) ), 't172@example.test' );
		$sent_for = static function ( callable $move ) use ( &$mails, $ours ): array {
			$mails = array();
			$move();
			return array_values( array_filter( $mails, $ours ) );
		};
		$text = static fn ( array $sent ): string => html_entity_decode( wp_strip_all_tags( (string) ( $sent[0]['message'] ?? '' ) ), ENT_QUOTES );
		$card = \MizzeySite\Payments\PayTabs\PayTabsProvider::ID;

		// The block email editor never takes these emails.
		$editor = (array) apply_filters( 'woocommerce_transactional_emails_for_block_editor', array_keys( OrderUpdates::KINDS ) );
		$check( array() === array_intersect( $editor, array_keys( OrderUpdates::KINDS ) ), 'the block email editor never takes the order update emails' );

		// Payment failed: one email, Try again links to this order's pay page only.
		$order = $order_for( $card );
		$sent  = $sent_for( static fn () => $order->update_status( 'failed' ) );
		$html  = (string) ( $sent[0]['message'] ?? '' );
		$check( 1 === count( $sent ), 'a failed payment sends one email (' . count( $sent ) . ')' );
		$check( str_contains( $text( $sent ), 'Your payment did not go through.' ) && str_contains( $html, 'Try again' ), 'it says the payment did not go through and offers Try again' );
		$check( str_contains( $html, esc_url( $order->get_checkout_payment_url() ) ), 'Try again links to the order\'s own pay page' );
		$check( 1 === preg_match_all( '/href="[^"]*order-pay[^"]*"/', $html ), 'only one link goes to a pay page' );

		// On hold: the card payment is being confirmed, never called paid.
		$order = $order_for( $card );
		$sent  = $sent_for( static fn () => $order->update_status( 'on-hold' ) );
		$body  = $text( $sent );
		$check( 1 === count( $sent ) && str_contains( $body, 'We are waiting for your payment to be confirmed.' ), 'on hold sends one email saying the payment is being confirmed' );
		$check( ! preg_match( '/\bpaid\b/i', $body ), 'an on-hold order is never called paid' );

		// On its way, without a tracking number: no tracking link, the details follow.
		$shipped = WC()->mailer()->get_emails()['MizzeySite_Customer_Shipped'] ?? null;
		$check( $shipped instanceof ShippedEmail, 'the Shipped email is registered' );
		if ( $shipped instanceof ShippedEmail ) {
			$order = $order_for( 'cod' );
			$sent  = $sent_for( static fn () => $shipped->trigger( $order ) );
			$html  = (string) ( $sent[0]['message'] ?? '' );
			$check( 1 === count( $sent ) && str_contains( $text( $sent ), 'Your order is on its way.' ), 'shipping sends one On its way email' );
			$check( ! str_contains( $html, 'Track shipment' ) && ! str_contains( $html, 'Tracking number' ), 'with no tracking number there is no tracking link or number' );

			// With the carrier and tracking number: the number and Track shipment, to the carrier's own page.
			$order->update_meta_data( Shipped::CARRIER, 'Bosta' );
			$order->update_meta_data( Shipped::TRACKING, 'T172-0001' );
			$order->update_meta_data( Shipped::URL, 'https://bosta.co/tracking-shipments?shipment-number=T172-0001' );
			$order->save();
			$sent = $sent_for( static fn () => $shipped->trigger( $order, true ) );
			$html = (string) ( $sent[0]['message'] ?? '' );
			$check( 1 === count( $sent ) && str_contains( $text( $sent ), 'Your tracking details.' ), 'the tracking follow-up sends one email' );
			$check( str_contains( $html, 'T172-0001' ) && str_contains( $html, 'Track shipment' ) && str_contains( $html, 'href="https://bosta.co/tracking-shipments?shipment-number=T172-0001"' ), 'it shows the tracking number and links Track shipment to the carrier' );
		}

		// Delivered: one email, with the review ask for the delivered products.
		$order = $order_for( 'cod' );
		$order->update_status( 'processing' );
		$sent = $sent_for( static fn () => $order->update_status( 'completed' ) );
		$html = (string) ( $sent[0]['message'] ?? '' );
		$check( 1 === count( $sent ), 'delivery sends the customer one email (' . count( $sent ) . '), never a second invitation' );
		$check( str_contains( $text( $sent ), 'Your order was delivered.' ), 'it says the order was delivered' );
		$check( str_contains( $html, 'Write a review' ) && str_contains( $html, '#reviews' ), 'it asks for a review of the delivered product' );

		// No review ask on an order that is not delivered.
		$order = $order_for( 'cod' );
		$sent  = $sent_for( static fn () => $order->update_status( 'on-hold' ) );
		$check( ! str_contains( (string) ( $sent[0]['message'] ?? '' ), 'Write a review' ), 'an order that is not delivered gets no review ask' );

		// Refunds: partial shows the amount refunded exactly, full shows the whole refund.
		$order = $order_for( $card );
		$order->payment_complete( 't172-transaction' );
		$sent  = $sent_for( static fn () => wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => '250.50', 'reason' => 't172' ) ) );
		$body  = $text( $sent );
		$check( 1 === count( $sent ), 'a partial refund sends one email (' . count( $sent ) . ')' );
		$check( str_contains( $body, '250.50' ), 'it shows the refunded amount exactly (250.50)' );
		$rest = (string) wc_format_decimal( (float) $order->get_total() - 250.50, 2 );
		$sent = $sent_for( static fn () => wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => $rest, 'reason' => 't172' ) ) );
		$body = $text( $sent );
		$check( 1 === count( $sent ) && str_contains( $body, 'Your refund is complete.' ), 'the full refund sends one email saying the refund is complete' );
		$check( str_contains( $body, number_format( (float) $order->get_total(), floor( (float) $order->get_total() ) === (float) $order->get_total() ? 0 : 2, '.', ',' ) ), 'it shows the whole refunded amount' );

		// The plain part carries the same facts with no markup.
		$email = WC()->mailer()->get_emails()['WC_Email_Customer_Refunded_Order'] ?? null;
		if ( $email instanceof \WC_Email ) {
			$check( 'multipart' === $email->get_email_type(), 'the refund email is sent as HTML with a plain-text part' );
			$plain = OrderUpdates::render( $order, 'refunded', true );
			$check( ! str_contains( $plain, '<' ) && str_contains( $plain, 'Your refund is complete.' ), 'the plain part has the same facts, no markup' );
		}

		return $ok;
	}
);
