<?php
/** Spec 074 slice 4: Order confirmed, the revisit gate, the account offer and Copy order number, at the real order received address. Run through run.py --only t167 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\OrderReceived;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_storefront.php';

run(
	new Scenario( 't167-order-received', '074 slice 4: the order received address draws Order confirmed, payment pending, the card return frames, the revisit gate and the account offer' ),
	static function ( Scenario $s ): bool {
		global $sitepress;
		do_action( 'wpml_switch_language', 'en' );
		$ok = true;
		$check = static function ( bool $pass, string $line ) use ( $s, &$ok ): void {
			$s->note( ( $pass ? 'ok   ' : 'FAIL ' ) . $line );
			$ok = $ok && $pass;
		};
		sign_in_options( $s, array( 'woocommerce_enable_guest_checkout' => 'yes', 'woocommerce_enable_delayed_account_creation' => 'yes', 'woocommerce_registration_generate_password' => 'no', 'woocommerce_calc_taxes' => 'no' ) );
		$tag = 't167-' . wp_rand( 100000, 999999 );
		$product = $s->simple_product( "$tag Serum", '300', null );
		$sitepress->make_duplicate( $product->get_id(), 'ar' );
		$s->track_post( (int) apply_filters( 'wpml_object_id', $product->get_id(), 'product', false, 'ar' ) );

		// An order as the checkout leaves it: the shopper's address, one line, delivery, the method and its status.
		$make = static function ( string $method, string $status, int $customer = 0, string $email = '' ) use ( $s, $product, $tag ): \WC_Order {
			$order = wc_create_order( array( 'status' => 'pending', 'customer_id' => $customer ) );
			$order->set_billing_first_name( 'Nour' );
			$order->set_billing_last_name( 'Hassan' );
			$order->set_billing_email( '' !== $email ? $email : "{$tag}-" . wp_rand() . '@example.invalid' );
			$order->set_billing_phone( '+201001234567' );
			$order->set_shipping_first_name( 'Nour' );
			$order->set_shipping_last_name( 'Hassan' );
			$order->set_shipping_address_1( '14 Al Nakheel Street, Floor 3, Apartment 8' );
			$order->set_shipping_city( 'Sheikh Zayed' );
			$order->set_shipping_state( 'EG-GZ' );
			$order->set_shipping_country( 'EG' );
			$order->set_billing_country( 'EG' );
			$order->set_payment_method( $method );
			$order->add_product( $product, 2 );
			$rate = new \WC_Order_Item_Shipping();
			$rate->set_method_title( 'Standard delivery' );
			$rate->set_total( '60' );
			$order->add_item( $rate );
			$order->calculate_totals();
			$order->save();
			if ( 'pending' !== $status ) {
				$order->update_status( $status );
			}
			$s->track_order( $order->get_id() );
			return $order;
		};
		// One request to the real address, as a browser sends it; the cookies it sets are kept for the next.
		$fetch = static function ( string $url, array &$jar, ?array $post = null ): array {
			$args = array( 'timeout' => 60, 'redirection' => 0, 'cookies' => array_values( $jar ) );
			$r = null === $post ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'body' => $post ) );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$body = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, $code, $body );
			foreach ( is_wp_error( $r ) ? array() : wp_remote_retrieve_cookies( $r ) as $cookie ) {
				$jar[ $cookie->name ] = $cookie;
			}
			return array( $code, $body );
		};
		// The site sees this machine as 127.0.0.1 or ::1: the email checks' counters for both, cleared before and after.
		$loopback = static function (): array {
			$held = $_SERVER['REMOTE_ADDR'] ?? null;
			$keys = array();
			foreach ( array( '127.0.0.1', '::1' ) as $address ) {
				$_SERVER['REMOTE_ADDR'] = $address;
				$keys[] = OrderReceived::counter();
			}
			if ( null === $held ) { unset( $_SERVER['REMOTE_ADDR'] ); } else { $_SERVER['REMOTE_ADDR'] = $held; }
			return $keys;
		};
		array_map( array( WindowCounter::class, 'forget' ), $loopback() );
		$s->on_finish( static fn () => array_map( array( WindowCounter::class, 'forget' ), $loopback() ) );
		$field = static function ( string $body, string $name ): string {
			return preg_match( '/name="' . preg_quote( $name, '/' ) . '"[^>]*value="([^"]*)"/', $body, $m ) ? html_entity_decode( $m[1] ) : '';
		};
		$woo = static fn ( string $body ): bool => str_contains( $body, 'wc-block-order-confirmation' );

		// US6.1 a cash order, a guest just after placing it: Order confirmed, drawn by the theme at the real address.
		$cod = $make( CheckoutPayment::COD, 'processing' );
		$jar = array();
		[ $code, $body ] = $fetch( $cod->get_checkout_order_received_url(), $jar );
		$check( 200 === $code && str_contains( $body, 'data-received="confirmed"' ) && ! $woo( $body ), 'US6.1 the real address draws the theme\'s Order confirmed, not WooCommerce\'s template (' . $code . ')' );
		$check( storefront_shows( $body, 'Thank you, your order is confirmed' ) && storefront_shows( $body, '#' . $cod->get_order_number() ) && storefront_shows( $body, 'What you ordered' ) && storefront_shows( $body, 'Delivery address' ) && storefront_shows( $body, 'Payment and delivery' ), 'US6.1 the heading, the number and the three cards' );
		$check( storefront_shows( $body, 'Cash on delivery' ) && storefront_shows( $body, '14 Al Nakheel Street' ) && storefront_shows( $body, 'Qty 2' ) && storefront_shows( $body, 'Track your order' ) && storefront_shows( $body, 'Continue shopping' ), 'FR-009 the order\'s own lines, address, method and the two actions' );
		$check( str_contains( $body, 'data-received-copy' ) && str_contains( $body, 'data-received-number="' . $cod->get_order_number() . '"' ), 'FR-011 Copy order number copies the displayed number' );
		$check( str_contains( $body, 'data-received-offer' ) && storefront_shows( $body, 'Save your details, create an account' ), 'US6.4 a guest is offered the account' );
		$check( (bool) preg_match( '~<a [^>]*href="[^"]*/track-your-order/"[^>]*data-received-track~', $body ), 'US6.1 a guest\'s Track your order goes to the tracking page' );
		$check( storefront_shows( $body, 'We’ll email you when it ships.' ) && 0 === preg_match( '/in stock|left in stock|\bstock\b/i', wp_strip_all_tags( $body ) ), 'the shipping line in email wording; never a stock number' );
		$check( str_contains( $body, 'mizzey-received is-first' ), 'FR-010 the success motion plays on the first visit' );
		$purchase = 'purchase-' . $cod->get_id();
		[ , $again ] = $fetch( $cod->get_checkout_order_received_url(), $jar );
		$check( str_contains( $again, 'data-received="confirmed"' ) && ! str_contains( $again, 'mizzey-received is-first' ) && ! str_contains( $again, $purchase ), 'revisited: no success motion again and no second purchase event' );
		$cod->update_status( 'completed' );
		[ , $after ] = $fetch( $cod->get_checkout_order_received_url(), $jar );
		$check( str_contains( $after, 'data-received="confirmed"' ) && storefront_shows( $after, '#' . $cod->get_order_number() ), 'revisited after a status change: still the order, read again' );

		// US6.1 paid by card; US6.2 a card payment still being confirmed; N8 the card return frames at the real address.
		$paid = $make( PayTabsProvider::ID, 'processing' );
		[ , $body ] = $fetch( $paid->get_checkout_order_received_url(), $jar );
		$check( storefront_shows( $body, 'Status: Confirmed' ) && storefront_shows( $body, 'Paid by card' ), 'US6.1 a paid card order reads Status: Confirmed and Paid by card' );
		$held = $make( PayTabsProvider::ID, 'on-hold' );
		[ , $body ] = $fetch( $held->get_checkout_order_received_url(), $jar );
		$check( str_contains( $body, 'data-received="pending"' ) && storefront_shows( $body, 'We’ve received your order' ) && storefront_shows( $body, 'Status: Pending payment' ) && ! str_contains( $body, 'data-received-track' ) && ! str_contains( $body, 'mizzey-received__disc is-done' ), 'US6.2 payment pending: no success mark, estimate or tracking' );
		$failed = $make( PayTabsProvider::ID, 'failed' );
		[ , $body ] = $fetch( $failed->get_checkout_order_received_url(), $jar );
		$check( str_contains( $body, 'data-return="failed"' ) && str_contains( $body, 'data-return-retry' ) && ! $woo( $body ), 'N8 an unpaid card order gets the return frame at the real address' );

		// AC-8 and the key: a wrong key, another shopper's order, a guest order after the grace period.
		[ , $body ] = $fetch( add_query_arg( 'key', 'wc_order_wrong', $cod->get_checkout_order_received_url() ), $jar );
		$check( ! storefront_shows( $body, '#' . $cod->get_order_number() ) && ! str_contains( $body, $cod->get_billing_email() ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! $woo( $body ), 'a wrong key reveals nothing' );
		$owner_email = sign_in_email( 't167' );
		$owner = wc_create_new_customer( $owner_email, '', 'T167-pass-' . wp_rand() );
		$s->track_user( (int) $owner );
		$owned = $make( CheckoutPayment::COD, 'processing', (int) $owner, $owner_email );
		$other = array();
		[ , $body ] = $fetch( $owned->get_checkout_order_received_url(), $other );
		$check( ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! storefront_shows( $body, 'What you ordered' ) && ! str_contains( $body, $owner_email ), 'AC-8 another visitor with the key sees nothing of a customer\'s order' );
		wp_set_password( 'T167-pass-known-1', (int) $owner );
		$signed = array();
		foreach ( sign_in_jar( sign_in_account( 'en', $owner_email, 'T167-pass-known-1' )['cookies'] ) as $cookie ) {
			$signed[ $cookie->name ] = $cookie;
		}
		[ , $body ] = $fetch( $owned->get_checkout_order_received_url(), $signed );
		$check( storefront_shows( $body, 'This order is saved in your account.' ) && storefront_shows( $body, 'View your orders' ) && ! str_contains( $body, 'data-received-offer' ), 'US6.4 signed in: the order is saved in the account, no offer' );

		$late = $make( CheckoutPayment::COD, 'processing' );
		$late->set_date_created( time() - HOUR_IN_SECONDS );
		$late->save();
		$guest = array();
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'Confirm your email to see this order' ) && storefront_shows( $body, 'Sign in instead' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! storefront_shows( $body, 'What you ordered' ), 'US6.5 a guest later: the gate before any order detail' );
		$nonce = $field( $body, '_wpnonce' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => 'not-an-email', '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'Enter the email address you used for the order.' ), 'US6.5 a malformed email: the field error under the field' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => 'someone@example.invalid', '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'We couldn’t find an order with these details.' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'US6.5 another email: one neutral notice, the gate kept' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="confirmed"' ) && storefront_shows( $body, '14 Al Nakheel Street' ) && ! str_contains( $body, 'mizzey-received is-first' ), 'US6.5 the right email: the order, as it is now, without the success motion' );
		$limits = $loopback();
		foreach ( $limits as $limit ) {
			WindowCounter::forget( $limit );
			for ( $i = 0; $i < OrderReceived::LIMIT; $i++ ) {
				WindowCounter::raise( $limit, time(), OrderReceived::WINDOW );
			}
		}
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		array_map( array( WindowCounter::class, 'forget' ), $limits );
		$check( str_contains( $body, 'data-received="verify"' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'FR-014 email checks are limited: at the limit even the right email is refused' );

		// US6.4 the offer: a missing and a short password said under the field; then the account, the order linked.
		$offer = $make( CheckoutPayment::COD, 'processing' );
		$buyer = array();
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer );
		$post = array( 'create-account' => '1', 'email' => $offer->get_billing_email(), '_wpnonce' => $field( $body, '_wpnonce' ), SignupCheck::FIELD_TOKEN => $field( $body, SignupCheck::FIELD_TOKEN ), SignupCheck::FIELD_TRAP => '' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => '' ) );
		$check( storefront_shows( $body, 'Choose a password.' ) && str_contains( $body, 'aria-invalid="true"' ), 'US6.4 no password: said under the field' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'short' ) );
		$check( storefront_shows( $body, 'Use at least 8 characters.' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'US6.4 a short password: said under the field, no account' );
		// The token is the page's own kind, issued as if the form had been open for ten seconds (a fresh one is refused).
		$post[ SignupCheck::FIELD_TOKEN ] = SignupCheck::issue( 'order-received', time() - 10 );
		$post['_wpnonce'] = $field( $body, '_wpnonce' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'T167-a-good-pass' ) );
		$user = get_user_by( 'email', $offer->get_billing_email() );
		$fresh = wc_get_order( $offer->get_id() );
		if ( $user ) {
			$s->track_user( (int) $user->ID );
		}
		$check( storefront_shows( $body, 'Your account is ready.' ) && $user && (int) $fresh->get_customer_id() === (int) $user->ID && 'Sheikh Zayed' === get_user_meta( (int) $user->ID, 'shipping_city', true ), 'US6.4 the account is made, the order linked and the address carried over' );
		$decline = $make( CheckoutPayment::COD, 'processing' );
		$jar = array();
		$fetch( $decline->get_checkout_order_received_url(), $jar );
		[ , $body ] = $fetch( $decline->get_checkout_order_received_url(), $jar, array( 'mizzey_offer' => 'decline' ) );
		$check( storefront_shows( $body, 'No account created. Your order is unchanged, and its details are in your confirmation email.' ) && ! sign_in_account_exists( $decline->get_billing_email() ), 'US6.4 No, thanks: said, nothing made' );

		// The browser: order-received.cjs on mizzey.local, two fresh cash orders (English and Arabic) and the motion.
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$check( false, 'the browser part needs mizzey.local' );
			return false;
		}
		$plan = array();
		foreach ( array( 'en', 'ar' ) as $lang ) {
			foreach ( array( 'chromium', 'webkit' ) as $engine ) {
				foreach ( array( 390, 1440 ) as $width ) {
					$order = $make( CheckoutPayment::COD, 'processing' );
					// The address WooCommerce builds in that language: WCML translates the endpoint (order-received-ar).
					do_action( 'wpml_switch_language', $lang );
					$url = $order->get_checkout_order_received_url();
					do_action( 'wpml_switch_language', 'en' );
					$plan['cases'][] = array( 'lang' => $lang, 'engine' => $engine, 'width' => $width, 'number' => $order->get_order_number(), 'url' => $url );
				}
			}
		}
		$quiet = $make( CheckoutPayment::COD, 'processing' );
		$plan['quiet'] = array( 'width' => 1440, 'url' => $quiet->get_checkout_order_received_url() );
		$file = wp_tempnam( 't167-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/order-received.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		unlink( $file );
		foreach ( $out as $line ) {
			$s->note( $line );
		}
		$check( 0 === $code && in_array( '8 combinations passed', $out, true ), 'the browser: the boards measured at 390 and 1440, English and Arabic, Chromium and WebKit with touch' );

		return $ok;
	}
);
