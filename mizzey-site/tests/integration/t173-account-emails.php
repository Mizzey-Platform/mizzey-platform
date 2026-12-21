<?php
/**
 * t173, the account emails (specs/077-emails-invoice-as-drawn, slice 3; NOTF-01, AUTH-05, ACCT-02): the Welcome email goes
 * once when an account is made, drawn in the shared layout, with the first-order gift panel while the gift can be used and
 * without it once it cannot, with the set-password link only when the store made the password, and in the language the
 * shopper signed up in; the email with the code that confirms an address carries the code once, in the body only,
 * with the minutes of the code step, worded for a new account or for a changed email. It also walks the slice 2
 * follow-up: a cash order cancelled before the cash was collected is never told "we have refunded". Mails are caught at
 * wp_mail's own short circuit, so nothing leaves the machine. Every order, product and customer it makes is removed
 * when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeOutcome;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Emails\AccountWelcome;
use MizzeySite\Emails\CodeMail;
use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Promotions\PromotionSettings;
use MizzeySite\Promotions\WelcomeDiscount;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't173-account-emails', 'NOTF-01, AUTH-05, ACCT-02: the Welcome and confirm-your-email emails (specs/077 slice 3)' ),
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
			foreach ( array( 'new', 'code', 'made', 'ar' ) as $name ) {
				PendingRegistration::forget( "{$tag}-{$name}@example.invalid" );
				EmailCode::forgetAddress( "{$tag}-{$name}@example.invalid" );
				delete_option( WelcomeDiscount::ISSUED . '_' . hash( 'sha256', \MizzeySite\Accounts\CustomerKey::email( "{$tag}-{$name}@example.invalid" ) ) );
			}
		} );
		$to   = static function ( string $address ) use ( &$mails ): array {
			return array_values( array_filter( $mails, static fn ( $m ) => str_contains( implode( ',', (array) ( $m['to'] ?? '' ) ), $address ) ) );
		};
		$text = static fn ( array $mail ): string => html_entity_decode( wp_strip_all_tags( (string) ( $mail['message'] ?? '' ) ), ENT_QUOTES, 'UTF-8' );

		$track = static function ( int $user_id ) use ( $s ): void {
			if ( $user_id > 1 ) {
				$s->track_user( $user_id );
				$own = (int) get_user_meta( $user_id, WelcomeDiscount::USER_META, true );
				if ( $own > 0 ) {
					$s->on_finish( static function () use ( $own ) { wp_delete_post( $own, true ); } );
				}
			}
		};

		// The welcome gift this run gives: its own template, so the gift checks cannot pass without one.
		$template = new \WC_Coupon();
		$template->set_code( "{$tag}welcome" );
		$template->set_props( array( 'discount_type' => 'percent', 'amount' => '10', 'individual_use' => true ) );
		$template->update_meta_data( WelcomeDiscount::TEMPLATE, 'yes' );
		$template->update_meta_data( WelcomeDiscount::DAYS, '14' );
		$template->update_meta_data( PromotionSettings::MAX_DISCOUNT, '200' );
		$template->save();
		$s->on_finish( static function () use ( $template ) { wp_delete_post( $template->get_id(), true ); } );

		// NOTF-01: a new account gets one Welcome email, in the shared layout, with the gift panel while the gift is usable.
		$email   = "{$tag}-new@example.invalid";
		$created = wc_create_new_customer( $email, '', 'Pw-' . wp_generate_password( 18, false ), array( 'first_name' => 'Mariam' ) );
		$user_id = is_wp_error( $created ) ? 0 : (int) $created;
		$track( $user_id );
		$sent = $to( $email );
		$body = isset( $sent[0] ) ? $text( $sent[0] ) : '';
		$code = $user_id > 1 ? strtoupper( (string) WelcomeDiscount::codeFor( $user_id ) ) : '';
		$check( 1 === count( $sent ) && str_contains( (string) ( $sent[0]['message'] ?? '' ), 'class="mz-card"' ), 'NOTF-01 a new account gets one Welcome email, in the shared layout (' . count( $sent ) . ')' );
		$check( str_contains( $body, 'Go to your account' ) && '' !== $code && str_contains( $body, 'A gift for your first order' ) && 1 === substr_count( $body, $code ), 'NOTF-01 it leads to the account and, while the welcome gift is usable, shows the gift panel with its code once, upper case (' . $code . ')' );
		$check( str_contains( $body, 'Valid for 14 days' ) && 1 === preg_match( '/Up to [^\n]*200[^\n]* off/', $body ), 'NOTF-01 the panel names how long the gift lasts and the most it takes off, from the gift\'s template' );
		$check( isset( $sent[0] ) && ! str_contains( (string) $sent[0]['message'], 'action=newaccount' ) && ! str_contains( $body, 'Set your password' ), 'AUTH-05 a shopper who chose a password gets no set-password link' );
		$check( ! preg_match( '/\x{2014}/u', $body ) && ! preg_match( '/[\x{1F300}-\x{1FAFF}]/u', $body ), 'K-1 no em dash and no emoji in the Welcome email' );

		// The plain part carries the same facts with no markup.
		$user = get_userdata( $user_id );
		if ( $user instanceof \WP_User ) {
			$plain = AccountWelcome::render( $user, '', true );
			$check( ! str_contains( $plain, '<' ) && '' !== $code && str_contains( $plain, $code ), 'the Welcome plain part has the same facts, no markup' );
		}

		// Once the gift has expired it is no longer offered.
		if ( '' !== $code ) {
			$coupon = new \WC_Coupon( strtolower( $code ) );
			$coupon->set_date_expires( time() - DAY_IN_SECONDS );
			$coupon->save();
			$check( null === AccountWelcome::gift( $user_id ) && ! str_contains( AccountWelcome::render( $user, '', false ), 'A gift for your first order' ), 'NOTF-01 an expired welcome gift is not offered in the Welcome email' );
		}

		// AUTH-05: when the store makes the password, the Welcome carries the set-password link once in each part.
		$generate = static fn () => 'yes';
		add_filter( 'pre_option_woocommerce_registration_generate_password', $generate );
		$mails   = array();
		$made_to = "{$tag}-made@example.invalid";
		$created = wc_create_new_customer( $made_to, '', '', array( 'first_name' => 'Mariam' ) );
		remove_filter( 'pre_option_woocommerce_registration_generate_password', $generate );
		$track( is_wp_error( $created ) ? 0 : (int) $created );
		$sent    = $to( $made_to );
		$welcome = WC()->mailer()->get_emails()['WC_Email_Customer_New_Account'] ?? null;
		$plain   = $welcome instanceof \WC_Email && $welcome->object instanceof \WP_User ? (string) $welcome->get_content_plain() : '';
		$check( ! is_wp_error( $created ) && 1 === count( $sent ) && 1 === substr_count( (string) $sent[0]['message'], 'action=newaccount' ) && 1 === substr_count( $plain, 'action=newaccount' ), 'AUTH-05 a generated password gets the set-password link once in the HTML part and once in the plain part' );

		// AUTH-05, the 068 flow: a shopper who signs up in Arabic on an English page gets the Welcome in Arabic.
		$issued = array();
		$listen = static function ( $address, $value ) use ( &$issued ): void { $issued[] = (string) $value; };
		add_action( EmailCode::ACTION, $listen, 10, 2 );
		$network                = '198.51.100.173';
		$_SERVER['REMOTE_ADDR'] = $network;
		EmailCode::forgetNetwork( $network );
		$s->on_finish( static function () use ( $network ) { EmailCode::forgetNetwork( $network ); } );
		$mails   = array();
		$arabic  = "{$tag}-ar@example.invalid";
		$token   = PendingRegistration::hold( array( 'email' => $arabic, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'first_name' => 'Mona', 'language' => 'ar' ) );
		$outcome = is_string( $token ) && array() !== $issued ? PendingRegistration::confirm( $arabic, $token, (string) end( $issued ) ) : null;
		remove_action( EmailCode::ACTION, $listen, 10 );
		wp_set_current_user( 0 );
		$made_id = (int) ( get_user_by( 'email', $arabic )->ID ?? 0 );
		$track( $made_id );
		$welcomes = array_values( array_filter( $to( $arabic ), static fn ( $m ) => str_contains( (string) ( $m['message'] ?? '' ), 'class="mz-card"' ) && ! str_contains( (string) ( $m['message'] ?? '' ), 'class="mz-code"' ) ) );
		$said     = isset( $welcomes[0] ) ? $text( $welcomes[0] ) : '';
		$check( $outcome instanceof CodeOutcome && CodeOutcome::CONFIRMED === $outcome->status && 1 === count( $welcomes ) && str_contains( $said, 'أهلًا بك في ميزي يا Mona.' ) && str_contains( (string) $welcomes[0]['message'], 'dir="rtl"' ), 'AUTH-05 a sign-up confirmed in Arabic gets its Welcome email in Arabic (' . count( $welcomes ) . ')' );

		// ACCT-02: the code email for a changed address carries the code once, in the body only, with the step's minutes.
		$mails   = array();
		$address = "{$tag}-code@example.invalid";
		CodeMail::send( $address, '493817', 'email_change', 'en' );
		$sent    = $to( $address );
		$body    = isset( $sent[0] ) ? $text( $sent[0] ) : '';
		$minutes = (int) ( EmailCode::lifetime() / 60 );
		$check( 1 === count( $sent ) && 1 === substr_count( $body, '493817' ) && ! str_contains( (string) ( $sent[0]['subject'] ?? '' ), '493817' ) && ! preg_match( '#https?://[^\s"\']*493817#', (string) ( $sent[0]['message'] ?? '' ) ), 'ACCT-02 one email; the code appears once, in the body, never in the subject or a link (' . count( $sent ) . ')' );
		$check( str_contains( $body, 'Enter this code to start using this address for your account.' ) && str_contains( $body, "It works for {$minutes} minutes." ) && str_contains( $body, 'this address was entered as the new email' ), 'ACCT-02 it is worded for a changed email and names the code step\'s ' . $minutes . ' minutes' );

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
