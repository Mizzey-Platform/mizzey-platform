<?php
/**
 * t171, the Order confirmed email (specs/077-emails-invoice-as-drawn, slice 1; NOTF-02): an order moving to processing
 * sends WooCommerce's processing-order email once, drawn in the shared E1 layout, as HTML with a plain-text part, in
 * the order's language, saying paid only when PayTabs confirmed the payment, and nothing about paying when nothing is
 * due. WooCommerce's block email editor never takes it. Mails are caught at wp_mail's own short circuit, so
 * nothing leaves the machine. Every order and product it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Emails\OrderConfirmed;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't171-order-confirmed-email', 'NOTF-02: the Order confirmed email (specs/077 slice 1, FR-001 to FR-007)' ),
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
			foreach ( $made as $object ) {
				$object->delete( true );
			}
		} );

		$product = new \WC_Product_Simple();
		$product->set_name( 't171 Peach Perfect Creatine' );
		$product->set_regular_price( '5640' );
		$product->set_status( 'publish' );
		$product->save();
		$made[] = $product;

		$order_for = static function ( string $payment, string $language ) use ( $product, &$made ): \WC_Order {
			$order = wc_create_order();
			$order->add_product( $product, 2 );
			$order->set_address( array( 'first_name' => 'Mariam', 'last_name' => 'Hassan', 'email' => 't171@example.test', 'phone' => '+201000000000', 'address_1' => '12 Nile Street', 'city' => 'Sheikh Zayed', 'state' => 'EGGZ', 'country' => 'EG' ), 'billing' );
			$order->set_address( array( 'first_name' => 'Mariam', 'last_name' => 'Hassan', 'address_1' => '12 Nile Street', 'city' => 'Sheikh Zayed', 'state' => 'EGGZ', 'country' => 'EG' ), 'shipping' );
			$order->set_payment_method( $payment );
			$order->set_payment_method_title( 'cod' === $payment ? 'Cash on delivery' : ( '' === $payment ? '' : 'Card' ) );
			$order->update_meta_data( 'wpml_language', $language );
			$order->calculate_totals();
			$order->save();
			$made[] = $order;
			return $order;
		};
		// The staff's own email of a new order is on the same frame: only the customer's count here.
		$ours = static fn ( array $mail ): bool => str_contains( (string) ( $mail['message'] ?? '' ), 'class="mz-card"' ) && ! str_contains( (string) $mail['message'], 'class="mz-sfoot' );

		$customer = static fn ( array $mail ): bool => str_contains( implode( ',', (array) ( $mail['to'] ?? '' ) ), 't171@example.test' );

		// The block email editor, were it turned on, never takes this email.
		$check( ! in_array( OrderConfirmed::ID, (array) apply_filters( 'woocommerce_transactional_emails_for_block_editor', array( OrderConfirmed::ID, 'customer_note' ) ), true ), 'the block email editor never takes the Order confirmed email' );

		// One send for the event, in the shared layout, to the customer.
		$order = $order_for( 'cod', 'en' );
		$mails = array();
		$order->update_status( 'processing' );
		$to_customer = array_values( array_filter( $mails, $customer ) );
		$check( 1 === count( $to_customer ) && str_contains( (string) ( $to_customer[0]['message'] ?? '' ), 'class="mz-card"' ), 'processing sends the customer one email, and it is ours (mz-card)' );
		$sent  = array_values( array_filter( $mails, $ours ) );
		$check( 1 === count( $sent ), 'processing sends one Order confirmed email (' . count( $sent ) . ')' );
		$html = (string) ( $sent[0]['message'] ?? '' );
		$check( str_contains( implode( ',', (array) ( $sent[0]['to'] ?? '' ) ), 't171@example.test' ), 'it goes to the order\'s email' );
		$email = WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order'] ?? null;
		if ( $email instanceof \WC_Email ) {
			$subject = '' === (string) $email->get_option( 'subject', '' ) ? $email->format_string( $email->get_default_subject() ) : $email->get_subject();
			$check( $subject === (string) ( $sent[0]['subject'] ?? '' ), 'the subject is WooCommerce\'s own (' . $subject . ')' );
		}
		foreach ( array( 'Your order is confirmed.', 'Cash on delivery', 'Quantity 2', 'Total', '<span dir="ltr" style="white-space:nowrap;">' . $order->get_order_number() . '</span>' ) as $part ) {
			$check( str_contains( $html, $part ), 'the email says ' . $part );
		}
		$check( ! preg_match( '/\bpaid\b/i', wp_strip_all_tags( $html ) ), 'a cash order is never called paid' );
		$check( ! str_contains( $html, '<svg' ) && str_contains( $html, 'color-scheme' ), 'mail-safe: no SVG, a colour scheme for dark mode' );
		$check( ! str_contains( $html, 'woocommerce_email_header' ) && ! str_contains( $html, 'id="template_container"' ), 'no WooCommerce wrapper around the layout' );

		// The same status saved again sends nothing more.
		$mails = array();
		$order->update_status( 'processing' );
		$check( array() === array_filter( $mails, $ours ), 'saving the same status again sends nothing' );

		// HTML with a plain-text part.
		$check( $email instanceof \WC_Email && 'multipart' === $email->get_email_type(), 'sent as HTML with a plain-text part' );
		if ( $email instanceof \WC_Email ) {
			$email->object = $order;
			$plain         = $email->get_content_plain();
			$check( ! str_contains( $plain, '<' ) && str_contains( $plain, 'Total:' ) && str_contains( $plain, 'Your order is confirmed.' ), 'the plain part has the same facts, no markup' );
		}

		// A PayTabs order moved to processing by hand (WooCommerce calls it paid) is waiting, never paid.
		$sent_for = static function ( \WC_Order $order, callable $move ) use ( &$mails, $ours ): string {
			$mails = array();
			$move( $order );
			$sent = array_values( array_filter( $mails, $ours ) );
			return wp_strip_all_tags( (string) ( $sent[0]['message'] ?? '' ) );
		};
		$card = $order_for( \MizzeySite\Payments\PayTabs\PayTabsProvider::ID, 'en' );
		$body = $sent_for( $card, static fn ( \WC_Order $o ) => $o->update_status( 'processing' ) );
		$check( '' !== $body && ! preg_match( '/\bpaid\b/i', $body ) && str_contains( $body, 'Waiting for confirmation' ), 'a PayTabs order moved to processing without a payment says Waiting for confirmation, never paid' );

		// PayTabs confirms the payment (payment_complete records the transaction): Paid by card.
		$card = $order_for( \MizzeySite\Payments\PayTabs\PayTabsProvider::ID, 'en' );
		$body = $sent_for( $card, static fn ( \WC_Order $o ) => $o->payment_complete( 't171-transaction' ) );
		$check( str_contains( $body, 'Paid by card' ), 'a PayTabs payment confirmed says Paid by card' );

		// A coupon covers the whole order: nothing is said about paying.
		$coupon = new \WC_Coupon();
		$coupon->set_code( 't171-free-' . wp_generate_password( 6, false ) );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 100 );
		$coupon->save();
		$made[] = $coupon;
		$free = $order_for( '', 'en' );
		$free->apply_coupon( $coupon->get_code() );
		$free->save();
		$body = $sent_for( $free, static fn ( \WC_Order $o ) => $o->update_status( 'processing' ) );
		$check( 0.0 === (float) $free->get_total() && '' !== $body && ! preg_match( '/\bpaid\b|\bpay\b|waiting|Cash on delivery/i', $body ), 'an order a coupon pays in full says nothing about paying' );

		// The order's language.
		if ( has_filter( 'wpml_current_language' ) ) {
			$arabic = $order_for( 'cod', 'ar' );
			$mails  = array();
			$arabic->update_status( 'processing' );
			$sent = array_values( array_filter( $mails, $ours ) );
			$body = (string) ( $sent[0]['message'] ?? '' );
			$check( str_contains( $body, 'dir="rtl"' ) && str_contains( $body, 'تم تأكيد طلبك.' ), 'an Arabic order gets the Arabic email, right to left' );
			$check( str_contains( $body, 'unicode-bidi:isolate' ), 'Arabic amounts keep their digits left to right' );
		} else {
			$s->note( 'SKIP  WPML is not active: the Arabic send is not checked here' );
		}

		return $ok;
	}
);
