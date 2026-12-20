<?php
/**
 * t173, the account emails (specs/077-emails-invoice-as-drawn, slice 3; NOTF-01, ACC-06): the Welcome email goes once
 * when an account is made, drawn in the shared layout, with the first-order gift panel while the gift can be used and
 * without it once it cannot; the email with the code that confirms an address carries the code once, in the body only,
 * with the minutes of the code step, worded for a new account or for a changed email. It also walks the slice 2
 * follow-up: a cash order cancelled before the cash was collected is never told "we have refunded". Mails are caught at
 * wp_mail's own short circuit, so nothing leaves the machine. Every order, product and customer it makes is removed
 * when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\EmailCode;
use MizzeySite\Emails\AccountWelcome;
use MizzeySite\Emails\CodeMail;
use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Promotions\WelcomeDiscount;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't173-account-emails', 'NOTF-01, ACC-06: the Welcome and confirm-your-email emails (specs/077 slice 3)' ),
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
		$tag  = 't173' . wp_rand( 1000, 9999 );
		$s->on_finish( static function () use ( $trap, &$made, $tag ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			foreach ( array_reverse( $made ) as $object ) {
				$object->delete( true );
			}
			foreach ( array( 'new', 'code' ) as $name ) {
				EmailCode::forgetAddress( "{$tag}-{$name}@example.invalid" );
				delete_option( WelcomeDiscount::ISSUED . '_' . hash( 'sha256', \MizzeySite\Accounts\CustomerKey::email( "{$tag}-{$name}@example.invalid" ) ) );
			}
		} );
		$to   = static fn ( string $address ): array => array_values( array_filter( $mails, static fn ( $m ) => str_contains( implode( ',', (array) ( $m['to'] ?? '' ) ), $address ) ) );
		$text = static fn ( array $mail ): string => html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );

		// NOTF-01: a new account gets one Welcome email, in the shared layout, with the gift panel while the gift is usable.
		$email   = "{$tag}-new@example.invalid";
		$created = wc_create_new_customer( $email, '', 'Pw-' . wp_generate_password( 18, false ), array( 'first_name' => 'Mariam' ) );
		$user_id = is_wp_error( $created ) ? 0 : (int) $created;
		if ( $user_id > 1 ) {
			$s->track_user( $user_id );
			$own = (int) get_user_meta( $user_id, WelcomeDiscount::USER_META, true );
			if ( $own > 0 ) {
				$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
			}
		}
		$sent = $to( $email );
		$body = isset( $sent[0] ) ? $text( $sent[0] ) : '';
		$code = $user_id > 1 ? (string) WelcomeDiscount::codeFor( $user_id ) : '';
		$check( 1 === count( $sent ) && str_contains( (string) ( $sent[0]['message'] ?? '' ), 'class="mz-card"' ), 'NOTF-01 a new account gets one Welcome email, in the shared layout (' . count( $sent ) . ')' );
		$check( str_contains( $body, 'Go to your account' ) && ( '' === $code || ( str_contains( $body, 'A gift for your first order' ) && 1 === substr_count( $body, $code ) ) ), 'NOTF-01 it leads to the account and, while the welcome gift is usable, shows the gift panel with its code once (' . $code . ')' );
		$check( ! preg_match( '/\x{2014}/u', $body ) && ! preg_match( '/[\x{1F300}-\x{1FAFF}]/u', $body ), 'K-1 no em dash and no emoji in the Welcome email' );

		// The plain part carries the same facts with no markup.
		$user = get_userdata( $user_id );
		if ( $user instanceof \WP_User ) {
			$plain = AccountWelcome::render( $user, '', true );
			$check( ! str_contains( $plain, '<' ) && ( '' === $code || str_contains( $plain, $code ) ), 'the Welcome plain part has the same facts, no markup' );
		}

		// Once the gift has expired it is no longer offered.
		if ( '' !== $code ) {
			$coupon = new \WC_Coupon( $code );
			$coupon->set_date_expires( time() - DAY_IN_SECONDS );
			$coupon->save();
			$check( null === AccountWelcome::gift( $user_id ) && ! str_contains( AccountWelcome::render( $user, '', false ), 'A gift for your first order' ), 'NOTF-01 an expired welcome gift is not offered in the Welcome email' );
		}

		// ACC-06: the code email for a changed address carries the code once, in the body only, with the step's minutes.
		$mails   = array();
		$address = "{$tag}-code@example.invalid";
		CodeMail::send( $address, '493817', 'email_change', 'en' );
		$sent    = $to( $address );
		$body    = isset( $sent[0] ) ? $text( $sent[0] ) : '';
		$minutes = (int) ( EmailCode::lifetime() / 60 );
		$check( 1 === count( $sent ) && 1 === substr_count( $body, '493817' ) && ! str_contains( (string) ( $sent[0]['subject'] ?? '' ), '493817' ) && ! preg_match( '#https?://[^\s"\']*493817#', (string) ( $sent[0]['message'] ?? '' ) ), 'ACC-06 one email; the code appears once, in the body, never in the subject or a link (' . count( $sent ) . ')' );
		$check( str_contains( $body, 'Enter this code to start using this address for your account.' ) && str_contains( $body, "It works for {$minutes} minutes." ) && str_contains( $body, 'this address was entered as the new email' ), 'ACC-06 it is worded for a changed email and names the code step\'s ' . $minutes . ' minutes' );

		// The slice 2 follow-up: a cash order cancelled before the cash was collected owes nothing and was not refunded.
		$product = new \WC_Product_Simple();
		$product->set_name( 't173 Peach Perfect Creatine' );
		$product->set_regular_price( '1000' );
		$product->set_status( 'publish' );
		$product->save();
		$made[] = $product;
		$order = wc_create_order();
		$order->add_product( $product, 2 );
		$order->set_address( array( 'first_name' => 'Mariam', 'email' => "{$tag}-cash@example.invalid", 'phone' => '+201000000000', 'country' => 'EG' ), 'billing' );
		$order->set_payment_method( 'cod' );
		$order->update_meta_data( 'wpml_language', 'en' );
		$order->calculate_totals();
		$order->set_status( 'processing' );
		$order->save();
		$made[] = $order;
		$mails  = array();
		wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => (string) $order->get_total(), 'reason' => 't173' ) );
		$sent = $to( "{$tag}-cash@example.invalid" );
		$body = isset( $sent[0] ) ? $text( $sent[0] ) : '';
		$check( 1 === count( $sent ) && 'Your Mizzey order ' . $order->get_order_number() . ' is cancelled' === (string) ( $sent[0]['subject'] ?? '' ), 'the cash order cancelled before collection gets one email, its subject says cancelled (' . (string) ( $sent[0]['subject'] ?? '' ) . ')' );
		$check( str_contains( $body, 'Your order is cancelled.' ) && ! preg_match( '/refunded|refund is complete/i', $body ), 'it says the order is cancelled and nothing is owed, never that we refunded' );
		$check( ! str_contains( OrderUpdates::render( $order, 'refunded', true ), 'refunded' ), 'its plain part says the same' );

		return $ok;
	}
);
