<?php
/**
 * t172, the order update emails (specs/077-emails-invoice-as-drawn, slice 2; NOTF-03, NOTF-04, NOTF-06, NOTF-08,
 * NOTF-12): payment failed, card payment being confirmed (on hold), on its way with and without tracking, delivered
 * with the review ask on a card walk and at COD collected on a cash walk, and refunds, partial and full. Each event
 * sends the customer one email, drawn in the shared layout. Try again links only to the order's own pay page, the
 * tracking link only exists with a tracking number, and a refund shows the refunded amount exactly. Mails are caught at
 * wp_mail's own short circuit, so nothing leaves the machine. Every order, product and customer it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Emails\Shipped;
use MizzeySite\Emails\ShippedEmail;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Reviews\ReviewInvitation;
use MizzeySite\SecondRelease\NotificationPreferences;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't172-order-update-emails', 'NOTF-03/04/06/08/12: the order update emails (specs/077 slice 2)' ),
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
		// Spec 077, User Story 2 (1): Choose another way to pay appears only when another method is available, and it
		// goes through the same pay page; so every pay link is this order's own, Try again plus at most that one.
		$other = \MizzeySite\Checkout\CheckoutPayment::another( $card );
		preg_match_all( '/href="([^"]*order-pay[^"]*)"/', $html, $pay_links );
		$own   = array_filter( $pay_links[1], static fn ( string $href ): bool => html_entity_decode( $href ) === $order->get_checkout_payment_url() );
		$check( count( $pay_links[1] ) === ( $other ? 2 : 1 ) && count( $own ) === count( $pay_links[1] ) && $other === str_contains( $html, 'Choose another way to pay' ), 'every pay link is the order\'s own pay page: Try again, and Choose another way to pay only when another method is available (' . count( $pay_links[1] ) . ', another: ' . ( $other ? 'yes' : 'no' ) . ')' );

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

		// Delivered (NOTF-06, REV-05): an order walks the status model one allowed step at a time, the way staff move it.
		$walk = static function ( \WC_Order $order, array $path ) use ( $sent_for ): array {
			return $sent_for( static function () use ( $order, $path ): void {
				foreach ( $path as $step ) {
					wc_get_order( $order->get_id() )->update_status( $step );
				}
			} );
		};
		$delivered_mails = static fn ( array $sent ): array => array_values( array_filter( $sent, static fn ( array $mail ): bool => str_contains( html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES ), 'Your order was delivered.' ) ) );
		$meta = static fn ( \WC_Order $order, string $key ): string => (string) wc_get_order( $order->get_id() )->get_meta( $key );

		// A card order: processing, preparing, shipped, completed. One Delivered email, with the review ask.
		$order = $order_for( $card );
		$order->payment_complete( 't172-card-delivered' );
		$walk( $order, array( 'preparing', 'shipped' ) );
		$sent = $walk( $order, array( 'completed' ) );
		$html = (string) ( $sent[0]['message'] ?? '' );
		$check( 'completed' === wc_get_order( $order->get_id() )->get_status(), 'the card order reached Delivered through processing, preparing and shipped' );
		$check( 1 === count( $sent ) && 1 === count( $delivered_mails( $sent ) ), 'delivery sends the card customer one email (' . count( $sent ) . '), never a second invitation' );
		$check( str_contains( $html, 'Write a review' ) && str_contains( $html, '#reviews' ), 'it asks for a review of the delivered product' );
		$check( '' !== $meta( $order, OrderUpdates::DELIVERED_SENT ) && '' !== $meta( $order, ReviewInvitation::SENT ), 'the order is marked delivered-emailed and review-invited once the email is sent' );

		// A cash order: shipped, COD collected, completed. The Delivered email goes at COD collected, none at completed.
		$order = $order_for( 'cod' );
		$walk( $order, array( 'processing', 'preparing', 'shipped' ) );
		$sent = $walk( $order, array( StatusModel::COD_COLLECTED ) );
		$check( 1 === count( $sent ) && 1 === count( $delivered_mails( $sent ) ) && str_contains( (string) ( $sent[0]['message'] ?? '' ), 'Write a review' ), 'COD collected sends the cash customer one Delivered email with the review ask (' . count( $sent ) . ')' );
		$check( '' !== $meta( $order, OrderUpdates::DELIVERED_SENT ), 'the cash order is marked delivered-emailed at COD collected' );
		$sent = $walk( $order, array( 'completed' ) );
		$check( 'completed' === wc_get_order( $order->get_id() )->get_status() && 0 === count( $sent ), 'completing the collected cash order sends nothing more (' . count( $sent ) . ')' );

		// A cash customer who turned review emails off: one Delivered email, no review ask, no invited mark.
		$login = 't172-optout-' . wp_generate_password( 6, false );
		$user  = wp_insert_user( array( 'user_login' => $login, 'user_email' => "{$login}@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$check( ! is_wp_error( $user ) && (int) $user > 1, 'the opted-out customer was created' );
		if ( ! is_wp_error( $user ) && (int) $user > 1 ) {
			$s->track_user( (int) $user );
			update_user_meta( (int) $user, NotificationPreferences::NO_REVIEWS, 'yes' );
			// Cash, so the Delivered email is the invitation email without its ask, and its subject is Delivered's.
			$order = $order_for( 'cod' );
			$order->set_customer_id( (int) $user );
			$order->save();
			$walk( $order, array( 'processing', 'preparing', 'shipped' ) );
			$sent = $walk( $order, array( StatusModel::COD_COLLECTED ) );
			$check( 1 === count( $sent ) && 1 === count( $delivered_mails( $sent ) ), 'the opted-out customer still gets one Delivered email (' . count( $sent ) . ')' );
			$check( ! str_contains( (string) ( $sent[0]['message'] ?? '' ), 'Write a review' ) && 'Your order #' . $order->get_order_number() . ' was delivered' === (string) ( $sent[0]['subject'] ?? '' ), 'it has no review ask and its subject says delivered (' . (string) ( $sent[0]['subject'] ?? '' ) . ')' );
			$check( '' === $meta( $order, ReviewInvitation::SENT ) && '' !== $meta( $order, OrderUpdates::DELIVERED_SENT ), 'the order is not marked review-invited' );
		}

		// An Arabic cash order: the Delivered email is in Arabic and the language is left as it was found.
		$order = $order_for( 'cod' );
		$order->update_meta_data( 'wpml_language', 'ar' );
		$order->save();
		$walk( $order, array( 'processing', 'preparing', 'shipped' ) );
		$locale_before = get_locale() . '/' . determine_locale();
		$sent          = $walk( $order, array( StatusModel::COD_COLLECTED ) );
		$locale_after  = get_locale() . '/' . determine_locale();
		$check( 1 === count( $sent ) && str_contains( (string) ( $sent[0]['message'] ?? '' ), 'dir="rtl"' ) && str_contains( $text( $sent ), 'تم توصيل طلبك.' ), 'the Arabic cash order gets one Delivered email, in Arabic (' . count( $sent ) . ')' );
		$check( $locale_before === $locale_after, 'sending it leaves the language as it found it (' . $locale_before . ' then ' . $locale_after . ')' );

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
