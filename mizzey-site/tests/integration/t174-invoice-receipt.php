<?php
/**
 * t174: the printable receipt as drawn (C1-Invoice), and its download. See specs/077-emails-invoice-as-drawn, slice 4.
 *
 * FR-005: an Arabic order's receipt is in Arabic, right to left, with its numbers and amounts kept left to right.
 * FR-008: the receipt is an A4 PDF; a paid card order shows "Paid by card" only with the PayTabs transaction id, and
 *         cash shows its tick only once collected. Twelve items take two pages, the second marked "continued".
 * FR-009: the seller's contact email and phone come from settings, and an empty one is left off.
 * FR-010: refunds are shown with the net paid.
 * Access: [HTTP] the order's customer downloads it from the account order; another customer and a request without
 *         the nonce are refused; staff with the capability may download it.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;


use MizzeySite\Invoices\InvoiceDocument;
use MizzeySite\Invoices\InvoiceNumber;
use MizzeySite\Invoices\InvoicePdf;
use MizzeySite\Invoices\InvoiceReceipt;
use MizzeySite\Invoices\InvoiceRoutes;
use MizzeySite\Invoices\InvoiceSettings;
use MizzeySite\Payments\PayTabs\PayTabsProvider;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** A customer with a known password. */
function t174_customer( Scenario $s, string $login, string $password ): int {
	$id = wp_insert_user( array( 'user_login' => $login, 'user_email' => "{$login}@example.invalid", 'user_pass' => $password, 'role' => 'customer' ) );
	if ( is_wp_error( $id ) || (int) $id <= 1 ) {
		return 0;
	}
	$s->track_user( (int) $id );
	return (int) $id;
}

/**
 * An order of $lines products, one of each, paid by card through PayTabs (with or without a transaction id).
 *
 * @param list<\WC_Product> $products
 */
function t174_order( Scenario $s, int $customer, array $products, string $language, string $transaction ): \WC_Order {
	$order = wc_create_order( array( 'customer_id' => $customer ) );
	foreach ( $products as $product ) {
		$order->add_product( $product, 1 );
	}
	$order->set_billing_first_name( 'Mona' );
	$order->set_billing_last_name( 'Sayed' );
	$order->set_billing_address_1( '5 Tahrir Street' );
	$order->set_billing_city( 'Cairo' );
	$order->set_billing_state( 'EG-01' );
	$order->set_billing_country( 'EG' );
	$order->set_billing_phone( '01000000000' );
	$order->set_billing_email( (string) get_userdata( $customer )->user_email );
	$order->update_meta_data( 'wpml_language', $language );
	$order->set_payment_method( PayTabsProvider::ID );
	$order->set_payment_method_title( 'Card' );
	$order->set_transaction_id( $transaction );
	$order->calculate_totals( false );
	$order->save();
	$s->track_order( $order->get_id() );
	$order->update_status( 'processing' );
	return wc_get_order( $order->get_id() );
}

/** The receipt's words, with tags and runs of white space reduced to one space. */
function t174_text( string $html ): string {
	return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( str_replace( '<', ' <', $html ) ) ) );
}

/** The number of pages in a PDF. */
function t174_pages( string $pdf ): int {
	return (int) preg_match_all( '#/Type\s*/Page[^s]#', $pdf );
}

run(
	new Scenario( 't174-invoice-receipt', 'ADM-92, ACCT-12: the receipt as drawn, and its download' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		sign_in_options(
			$s,
			array(
				InvoiceSettings::NAME     => 't174 Trading Company',
				InvoiceSettings::ADDRESS  => '12 Nile Street, Cairo',
				InvoiceSettings::EMAIL    => 'care@example.invalid',
				InvoiceSettings::PHONE    => '',
				InvoiceSettings::TAX_ID   => '123-456-789',
				InvoiceSettings::REGISTER => 'CR 98765',
				InvoiceSettings::PREFIX   => 'T174-',
			)
		);
		sign_in_keep_option( $s, InvoiceNumber::COUNTER );
		$tag      = 't174' . wp_rand( 1000, 9999 );
		$password = 'Pw-' . wp_generate_password( 18, false );
		$buyer    = t174_customer( $s, "{$tag}-buyer", $password );
		$other    = t174_customer( $s, "{$tag}-other", $password );
		$products = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$products[] = $s->simple_product( "t174 item {$i}", (string) ( 100 + $i ), null );
		}

		// FR-008, FR-009: three items, paid by card with a transaction id.
		$three = t174_order( $s, $buyer, array_slice( $products, 0, 3 ), 'en', 't174-TRX-1' );
		$text  = t174_text( InvoiceDocument::html( $three ) );
		$check( false !== strpos( $text, 'Paid by card' ) && false !== strpos( $text, 'care@example.invalid' ) && false !== strpos( $text, 'Date of issue' ) && false !== strpos( $text, 'Page 1 of 1' ), 'FR-008, FR-009 a card order paid through PayTabs reads Paid by card, the contact email from settings is printed, and the receipt is one page' );
		$pdf = InvoicePdf::bytes( $three );
		$check( str_starts_with( $pdf, '%PDF-' ) && 1 === t174_pages( $pdf ) && false !== strpos( $pdf, '595.28' ) && false !== strpos( $pdf, '841.89' ), 'FR-008 three items render as one A4 page (' . t174_pages( $pdf ) . ' page)' );

		// FR-008: never "paid" before the payment is confirmed.
		$unconfirmed = t174_order( $s, $buyer, array_slice( $products, 0, 1 ), 'en', '' );
		$model       = InvoiceReceipt::model( $unconfirmed, 'T174-X', time() );
		$check( false === $model['payment']['tick'] && 'Paid by card' !== $model['payment']['label'], 'FR-008 a card order without a PayTabs transaction id is not shown as paid (' . $model['payment']['label'] . ')' );

		// FR-010: a refund with the net paid.
		wc_create_refund( array( 'order_id' => $three->get_id(), 'amount' => '30', 'reason' => 't174' ) );
		$refunded = t174_text( InvoiceDocument::html( wc_get_order( $three->get_id() ) ) );
		$net      = InvoiceDocument::money( (float) $three->get_total() - 30, $three );
		$check( false !== strpos( $refunded, 'Refunded' ) && false !== strpos( $refunded, 'Net paid' ) && false !== strpos( $refunded, t174_text( $net ) ), 'FR-010 a refund shows Refunded and the net paid' );

		// FR-008: twelve items take two pages, the first saying where it continues.
		$twelve = t174_order( $s, $buyer, $products, 'en', 't174-TRX-12' );
		$html12 = t174_text( InvoiceDocument::html( $twelve ) );
		$pdf12  = InvoicePdf::bytes( $twelve );
		$check( 2 === t174_pages( $pdf12 ) && false !== strpos( $html12, 'Continues on page 2' ) && false !== strpos( $html12, 'continued' ) && false !== strpos( $html12, 'Page 2 of 2' ), 'FR-008 twelve items take two A4 pages, the second marked continued (' . t174_pages( $pdf12 ) . ' pages)' );

		// FR-005: an Arabic order, asked for from an English request.
		$arabic = t174_order( $s, $buyer, array_slice( $products, 0, 3 ), 'ar', 't174-TRX-AR' );
		do_action( 'wpml_switch_language', 'en' );
		$switched = switch_to_locale( 'en_US' );
		$ar_html  = InvoiceDocument::html( $arabic );
		if ( $switched ) {
			restore_previous_locale();
		}
		$check( false !== strpos( $ar_html, 'dir="rtl"' ) && false !== strpos( $ar_html, 'تاريخ الإصدار' ) && false !== strpos( $ar_html, 'البائع' ) && false !== strpos( $ar_html, '<bdo dir="ltr">' ) && 1 === t174_pages( InvoicePdf::bytes( $arabic ) ), 'FR-005 an Arabic order\'s receipt is Arabic, right to left, its numbers kept left to right, on one page' );

		// Access, over HTTP: the owner from the account order; no nonce, and another customer's nonce, refused.
		$signed   = sign_in_account( 'en', "{$tag}-buyer", $password );
		$view     = two_factor_http( 'GET', $three->get_view_order_url(), array(), $signed['cookies'] );
		$link     = 1 === preg_match( '#href="([^"]*' . InvoiceRoutes::QUERY . '=' . $three->get_id() . '[^"]*)"#', $view['body'], $m ) ? html_entity_decode( $m[1] ) : '';
		$file     = '' !== $link ? two_factor_http( 'GET', $link, array(), $signed['cookies'] ) : array( 'status' => 0, 'body' => '' );
		$bare     = two_factor_http( 'GET', add_query_arg( InvoiceRoutes::QUERY, $three->get_id(), home_url( '/' ) ), array(), $signed['cookies'] );
		$intruder = sign_in_account( 'en', "{$tag}-other", $password );
		$their    = '';
		foreach ( sign_in_jar( $intruder['cookies'] ) as $c ) {
			if ( LOGGED_IN_COOKIE === $c->name ) {
				$their = (string) $c->value;
			}
		}
		$_COOKIE[ LOGGED_IN_COOKIE ] = $their;
		wp_set_current_user( $other );
		$their_nonce = wp_create_nonce( InvoiceRoutes::ACTION . '_' . $three->get_id() );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );
		$stolen = two_factor_http( 'GET', add_query_arg( array( InvoiceRoutes::QUERY => $three->get_id(), '_wpnonce' => $their_nonce ), home_url( '/' ) ), array(), $intruder['cookies'] );
		$check( '' !== $link && 200 === $file['status'] && str_starts_with( (string) $file['body'], '%PDF-' ) && 403 === $bare['status'] && 403 === $stolen['status'], '[HTTP] ACCT-12 the customer downloads the receipt from the account order; without the nonce, or as another customer, it is refused (' . $file['status'] . ', ' . $bare['status'] . ', ' . $stolen['status'] . ')' );

		// Staff with the capability may download it; a customer who is not the owner may not.
		$manager = wp_insert_user( array( 'user_login' => "{$tag}-manager", 'user_email' => "{$tag}-manager@example.invalid", 'user_pass' => $password, 'role' => 'shop_manager' ) );
		$manager = is_wp_error( $manager ) ? 0 : (int) $manager;
		if ( $manager > 1 ) {
			$s->track_user( $manager );
		}
		wp_set_current_user( $manager );
		$staff = InvoiceRoutes::allowed( wc_get_order( $three->get_id() ) );
		wp_set_current_user( $other );
		$stranger = InvoiceRoutes::allowed( wc_get_order( $three->get_id() ) );
		wp_set_current_user( 0 );
		$check( $manager > 1 && $staff && ! $stranger, 'ADM-92 staff who edit orders may download the receipt; another customer may not' );

		sign_in_forget( array( "{$tag}-buyer", "{$tag}-other" ) );
		return $ok;
	}
);
