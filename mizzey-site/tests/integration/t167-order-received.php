<?php
/** Spec 074 slice 4: Order confirmed, the revisit gate, the account offer and Copy order number, at the real order received address. Run through run.py --only t167 on the disposable local site. */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\OrderReceived;
use MizzeySite\Marketing\Events;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Shipping\DeliveryEstimate;
use MizzeySite\Storefront\ProductBuy;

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

		// FR-016: the footer's Chat on WhatsApp needs the store's number; one is set for the run, the old one put back after.
		$number = get_option( \MizzeySite\Storefront\ContactLinks::NUMBER );
		$s->on_finish( static fn () => false === $number ? delete_option( \MizzeySite\Storefront\ContactLinks::NUMBER ) : update_option( \MizzeySite\Storefront\ContactLinks::NUMBER, $number ) );
		update_option( \MizzeySite\Storefront\ContactLinks::NUMBER, '201000000000' );
		// An order as the checkout leaves it: the shopper's address, one line, delivery, the method and its status.
		$make = static function ( string $method, string $status, int $customer = 0, string $email = '' ) use ( $s, $product, $tag ): \WC_Order {
			// A draft is made as the Store API makes it; the status guard allows no move into one.
			$order = wc_create_order( array( 'status' => 'checkout-draft' === $status ? $status : 'pending', 'customer_id' => $customer ) );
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
			$rate->add_meta_data( DeliveryEstimate::META, 'Delivered in 2 to 4 days' );
			$order->add_item( $rate );
			$order->calculate_totals();
			$order->save();
			if ( ! in_array( $status, array( 'pending', 'checkout-draft' ), true ) ) {
				// A refund follows a confirmed order: the status guard refuses one from pending.
				if ( 'refunded' === $status ) {
					$order->update_status( 'processing' );
				}
				$order->update_status( $status );
			}
			$s->track_order( $order->get_id() );
			return $order;
		};
		// One request to the real address, as a browser sends it; the cookies it sets are kept for the next.
		$fetch = static function ( string $url, array &$jar, ?array $post = null, array $headers = array() ): array {
			$args = array( 'timeout' => 60, 'redirection' => 0, 'cookies' => array_values( $jar ), 'headers' => $headers );
			$r = null === $post ? wp_remote_get( $url, $args ) : wp_remote_post( $url, $args + array( 'body' => $post ) );
			$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$body = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_body( $r );
			storefront_refuse_shell( $url, $code, $body );
			foreach ( is_wp_error( $r ) ? array() : wp_remote_retrieve_cookies( $r ) as $cookie ) {
				$jar[ $cookie->name ] = $cookie;
			}
			return array( $code, $body, is_wp_error( $r ) ? array() : wp_remote_retrieve_headers( $r ) );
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
		[ $code, $body, $headers ] = $fetch( $cod->get_checkout_order_received_url(), $jar );
		$check( str_contains( (string) ( $headers['cache-control'] ?? '' ), 'no-store' ) && str_contains( (string) ( $headers['pragma'] ?? '' ), 'no-cache' ), 'S5 the page is never stored, for a guest too (' . ( $headers['cache-control'] ?? '' ) . ')' );
		$check( 200 === $code && str_contains( $body, 'data-received="confirmed"' ) && ! $woo( $body ), 'US6.1 the real address draws the theme\'s Order confirmed, not WooCommerce\'s template (' . $code . ')' );
		$check( storefront_shows( $body, 'Thank you, your order is confirmed' ) && storefront_shows( $body, '#' . $cod->get_order_number() ) && storefront_shows( $body, 'What you ordered' ) && storefront_shows( $body, 'Delivery address' ) && storefront_shows( $body, 'Payment and delivery' ), 'US6.1 the heading, the number and the three cards' );
		$check( storefront_shows( $body, 'Cash on delivery' ) && storefront_shows( $body, '14 Al Nakheel Street' ) && storefront_shows( $body, 'Qty 2' ) && storefront_shows( $body, 'Track your order' ) && storefront_shows( $body, 'Continue shopping' ), 'FR-009 the order\'s own lines, address, method and the two actions' );
		$check( str_contains( $body, '<span class="mizzey-received__digits" dir="ltr">+20 10 0123 4567</span>' ), 'fix 13: the delivery address card shows the mobile grouped +20 10 0123 4567, left to right, as the account address card does' );
		$check( str_contains( $body, 'data-received-copy' ) && str_contains( $body, 'data-received-number="' . $cod->get_order_number() . '"' ), 'FR-011 Copy order number copies the displayed number' );
		$check( str_contains( $body, 'data-received-offer' ) && storefront_shows( $body, 'Save your details, create an account' ), 'US6.4 a guest is offered the account' );
		$check( (bool) preg_match( '~<p class="mizzey-offline mizzey-received__offline" role="alert"[^>]*data-received-offline="[^"]+"[^>]* hidden><svg [^>]*mizzey-offline__icon~', $body ), 'fix 10 FR-016 the offer\'s offline line is the checkout\'s drawn line (the crossed-out signal), hidden until a fetch fails' );
		$check( ! str_contains( $body, '<p class="mizzey-cookie-settings">' ) && (bool) preg_match( '~<nav class="mizzey-after__column[^"]*" aria-label="Legal">(?:(?!</nav>).)*data-mizzey-consent-open="1"~s', $body ), 'fix 9 no cookie-settings strip under the compact footer: Cookie settings sits in its Legal column, as the site footer carries it' );
		$check( ! str_contains( $body, 'name="email"' ), 'N-3 the offer form carries no hidden email: the account is made for the order\'s own' );
		$check( str_contains( $body, 'mizzey-received__offer-rows' ) && storefront_shows( $body, 'Mobile number' ) && str_contains( $body, '<span dir="ltr">+20 ' ) && ! str_contains( $body, 'name="mizzey_received_email"' ) && str_contains( $body, 'data-mizzey-auth-show' ) && str_contains( $body, 'id="mizzey-received-password-strength"' ) && storefront_shows( $body, 'At least 10 characters.' ), 'US6.4 the offer as drawn on 14 December: the order\'s email, mobile and address read-only, Show and the meter on the password' );
		$check( (bool) preg_match( '~<a [^>]*href="[^"]*/track-your-order/"[^>]*data-received-track~', $body ), 'US6.1 a guest\'s Track your order goes to the tracking page' );
		$check( storefront_shows( $body, 'We will email you when your order ships.' ) && 0 === preg_match( '/in stock|left in stock|\bstock\b/i', wp_strip_all_tags( $body ) ), 'the shipping line in email wording; never a stock number' );
		$check( str_contains( $body, 'mizzey-received is-first' ), 'FR-010 the success motion plays on the first visit' );
		$check( (bool) preg_match( '~<footer [^>]*aria-label="Site footer"~', $body ) && storefront_shows( $body, 'Help and contact' ) && storefront_shows( $body, 'Returns and delivery' ) && storefront_shows( $body, 'Legal' ) && storefront_shows( $body, 'Chat on WhatsApp' ) && str_contains( $body, '© ' ) && ! str_contains( $body, 'mizzey-received__policy' ), 'FR-016 the compact footer: its three columns and the copyright, the old policy row gone' );
		$check( (bool) preg_match( '~Standard delivery<br>Delivered in 2 to 4 days~', $body ), 'FR-009 the chosen delivery\'s estimate under the method, as the Shipping step shows it' );
		$free = ProductBuy::freeDeliveryFrom();
		$check( null === $free ? ! storefront_shows( $body, 'Free delivery on orders over' ) : storefront_shows( $body, 'Free delivery on orders over' ), 'the free delivery line under Delivery only when the store has the rule (' . ( null === $free ? 'none' : 'set' ) . ')' );
		$check( ! str_contains( $body, 'signup-check.js' ) && ! str_contains( $body, 'checkout-page.js' ) && ! str_contains( $body, 'checkout-history.js' ) && str_contains( $body, 'checkout-page.css' ), 'page weight: Order confirmed loads the checkout stylesheet, not the steps\' scripts or the block checkout\'s signup check' );
		$purchase = 'purchase-' . $cod->get_id();
		$check( 1 === substr_count( $body, '"' . $purchase . '"' ), 'B2 the buyer\'s first full visit fires exactly one purchase' );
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
		$check( str_contains( $body, 'data-received="pending"' ) && storefront_shows( $body, 'We’ve received your order' ) && storefront_shows( $body, 'Status: Pending payment' ) && ! str_contains( $body, 'data-received-track' ) && ! str_contains( $body, 'mizzey-received__disc is-done' ) && ! storefront_shows( $body, 'Delivered in 2 to 4 days' ), 'US6.2 payment pending: no success mark, estimate or tracking' );
		$failed = $make( PayTabsProvider::ID, 'failed' );
		[ , $body ] = $fetch( $failed->get_checkout_order_received_url(), $jar );
		$check( str_contains( $body, 'data-return="failed"' ) && str_contains( $body, 'data-return-retry' ) && ! $woo( $body ), 'N8 an unpaid card order gets the return frame at the real address' );
		$check( 1 === substr_count( $body, '<main' ), 'the return frame draws no main inside the template\'s main' );
		// Fix round C2 (ckd-4, ckd-40): the pay page's 80 disc with a 40 mark; Choose another method and Check again are
		// secondary buttons.
		$disc = static fn ( string $page, string $mark ): bool => (bool) preg_match( '~<span class="mizzey-pay__disc" aria-hidden="true"><svg class="mizzey-icon mizzey-icon--' . $mark . '[^"]*" viewBox="0 0 24 24" width="40"~', $page );
		$check( $disc( $body, 'close' ) && (bool) preg_match( '~<a class="mizzey-button mizzey-button--secondary[^"]*"[^>]*><span class="mizzey-button__label">Choose another method~', $body ), 'C2 the failed frame: the cross on the 80 disc, Choose another method a secondary button (ckd-4)' );
		$waiting = $make( PayTabsProvider::ID, 'pending' );
		$frame = \MizzeySite\Checkout\CheckoutPayment::outcome( $waiting );
		[ , $page ] = $fetch( $waiting->get_checkout_order_received_url(), $jar );
		$check( 'unknown' === $frame && str_contains( $page, 'data-return="unknown"' ) && $disc( $page, 'clock' ) && (bool) preg_match( '~mizzey-button--secondary[^"]*"[^>]*data-return-check~', $page ), 'C2 the unknown frame: the clock on the 80 disc, Check again a secondary button (ckd-40) (' . $frame . ')' );
		$check( (bool) preg_match( '~<footer [^>]*role="contentinfo"[^>]*aria-label="Site footer"~', $page ), 'FR-016 the card return page: the compact footer' );
		// Fix round C4: the frame Check again brings back can take the focus on its title (tabindex -1).
		$check( (bool) preg_match( '~data-return-frame[^>]*>.*?<h1 class="mizzey-pay__frame-title" tabindex="-1">~s', $page ), 'C4 the unknown frame title takes the focus after Check again (tabindex -1)' );
		// Fix round C4 (ckp-11, ckp-63, ckd-35): Confirming your payment is a frame with no card, the white 80 disc holding
		// the three marks, the title that takes the focus, the sentence and the order box; the label is الطلب in Arabic.
		$confirming = preg_match( '~<div class="mizzey-pay__frame is-confirming" data-return-verifying[^>]*>(.*?)</dl>~s', $page, $found ) ? $found[1] : '';
		$check( (bool) preg_match( '~^<span class="mizzey-pay__disc" aria-hidden="true"><span class="mizzey-loader~', $confirming ) && (bool) preg_match( '~<h1 class="mizzey-pay__frame-title" tabindex="-1">Confirming your payment~', $confirming ) && str_contains( $confirming, '<p class="mizzey-pay__frame-text">' ) && ! str_contains( $page, 'mizzey-return__card' ), 'C4 Confirming your payment: no card, the disc holds the marks, the title, the sentence (ckp-11)' );
		$arabic = ( include dirname( __DIR__, 2 ) . '/languages/mizzey-site-ar.l10n.php' )['messages'];
		$check( str_contains( $confirming, '<dt>Order</dt>' ) && 'الطلب' === ( $arabic[ "order number label\4Order" ] ?? '' ), 'C4 the order box says Order, الطلب in Arabic (ckp-63), not الترتيب' );
		// Fix round C4 (ckp-11, ckp-18, ckp-23, ckd-38, ckd-40): the status line reads the customer's status words, and
		// the Arabic frames say the board's sentences.
		$check( storefront_shows( $page, 'Status: Pending payment' ) && ! str_contains( $page, 'Pending Payment' ), 'C4 the status line says Status: Pending payment, as drawn' );
		$drawn = array(
			'Order #%1$s · Status: %2$s' => 'الطلب #%1$s · الحالة: %2$s',
			'No money was taken. Your cart and your address are saved. Try again, or pay another way.' => 'لم يُخصم أي مبلغ. سلتك وعنوانك محفوظان. حاول مرة أخرى أو ادفع بطريقة أخرى.',
			'Your order is saved but not paid. Pay now to complete it, or leave it: nothing has been charged.' => 'طلبك محفوظ لكنه غير مدفوع. ادفع الآن لإتمامه أو اتركه: لم يُخصم أي مبلغ.',
			'We haven’t received a confirmed result for this order yet. Please don’t pay again. We’ll email you as soon as it’s confirmed.' => 'لم تصلنا نتيجة مؤكدة لهذا الطلب بعد. يرجى عدم الدفع مرة أخرى. سنراسلك بالبريد الإلكتروني فور التأكيد.',
			'We’re waiting for the secure payment page to confirm. Please don’t pay again or close this page.' => 'ننتظر تأكيد صفحة الدفع الآمنة. يرجى عدم الدفع مرة أخرى وعدم إغلاق هذه الصفحة.',
		);
		$check( array() === array_keys( array_diff_assoc( $drawn, array_intersect_key( $arabic, $drawn ) ) ), 'C4 the Arabic return frames say the drawn sentences (' . implode( ' | ', array_keys( array_diff_assoc( $drawn, array_intersect_key( $arabic, $drawn ) ) ) ) . ')' );

		// S1 an in-place request (Check again) spends neither the purchase nor the first view; the page then opened does.
		$paid_late = $make( PayTabsProvider::ID, 'processing' );
		$in_place = array();
		[ , $body ] = $fetch( $paid_late->get_checkout_order_received_url(), $in_place, null, array( 'X-Mizzey-In-Place' => '1' ) );
		$fresh_order = wc_get_order( $paid_late->get_id() );
		$check( str_contains( $body, 'data-received="confirmed"' ) && ! str_contains( $body, 'purchase-' . $paid_late->get_id() ) && '' === (string) $fresh_order->get_meta( Events::TRACKED ) && '' === (string) $fresh_order->get_meta( OrderReceived::SEEN ), 'S1 the in-place answer writes neither the purchase nor the seen flag' );
		[ , $body ] = $fetch( $paid_late->get_checkout_order_received_url(), $in_place );
		$check( str_contains( $body, 'mizzey-received is-first' ) && 1 === substr_count( $body, '"purchase-' . $paid_late->get_id() . '"' ), 'S1 the page opened after it is the first view, with the purchase' );
		// S2 B-1 the payment page may return by POST, cross-site, so without the shopper's cookies: the page answers 303 to
		// the same address (its key kept, nothing added, nothing spent), and the GET that follows is the first view.
		$posted = $make( PayTabsProvider::ID, 'processing' );
		$return_jar = array();
		[ $code, , $headers ] = $fetch( $posted->get_checkout_order_received_url(), $return_jar, array( 'tranRef' => 'TST2612140001', 'respStatus' => 'A' ) );
		$to = (string) ( $headers['location'] ?? '' );
		$fresh_order = wc_get_order( $posted->get_id() );
		$check( 303 === $code && $posted->get_checkout_order_received_url() === $to && '' === (string) $fresh_order->get_meta( OrderReceived::SEEN ) && '' === (string) $fresh_order->get_meta( Events::TRACKED ), 'B-1 a POST return is answered 303 to the same address, spending nothing (' . $code . ' ' . $to . ')' );
		[ , $body ] = $fetch( $posted->get_checkout_order_received_url(), $return_jar );
		$check( str_contains( $body, 'data-received="confirmed"' ) && str_contains( $body, 'mizzey-received is-first' ) && 1 === substr_count( $body, '"purchase-' . $posted->get_id() . '"' ), 'S2 the GET after the 303 is the first view, with one purchase' );
		// B-1 an unpaid card order: what the browser posts back is never read, so the 303 records nothing.
		$unread = $make( PayTabsProvider::ID, 'pending' );
		$unread_jar = array();
		[ $code ] = $fetch( $unread->get_checkout_order_received_url(), $unread_jar, array( 'tranRef' => 'TST2612140003', 'respStatus' => 'A', 'cartId' => (string) $unread->get_id() ) );
		$fresh_order = wc_get_order( $unread->get_id() );
		$check( 303 === $code && $fresh_order->has_status( 'pending' ) && ! $fresh_order->is_paid() && '' === (string) $fresh_order->get_transaction_id(), 'B-1 the posted result of an unpaid order is not read: still pending, nothing recorded (' . $code . ')' );

		// N-6 a cash order not yet placed (pending or held): received, not confirmed, and no purchase, as the event reads it.
		foreach ( array( 'pending', 'on-hold' ) as $status ) {
			$cash = $make( CheckoutPayment::COD, $status );
			$cash_jar = array();
			[ , $body ] = $fetch( $cash->get_checkout_order_received_url(), $cash_jar );
			$check( str_contains( $body, 'data-received="pending"' ) && storefront_shows( $body, 'We’ve received your order' ) && storefront_shows( $body, 'We’re confirming your order. We’ll email you as soon as it’s confirmed.' ) && storefront_shows( $body, 'Cash on delivery' ) && storefront_shows( $body, 'No delivery estimate until the order is confirmed' )
				&& ( 'on-hold' !== $status || storefront_shows( $body, 'Status: On hold' ) ) && str_contains( $body, 'aria-label="Site footer"' )
				&& ! storefront_shows( $body, 'Thank you, your order is confirmed' ) && ! str_contains( $body, 'mizzey-received__disc is-done' ) && ! storefront_shows( $body, 'Pending payment' ) && ! storefront_shows( $body, 'Card · being confirmed' ) && ! str_contains( $body, 'purchase-' . $cash->get_id() ), "N-6 a {$status} cash order: received and being confirmed, no tick and no purchase" );
		}

		// N-8 only the checkout's order received address is this page: the account page with the same endpoint is not.
		$account_url = trailingslashit( wc_get_page_permalink( 'myaccount' ) ) . 'order-received/' . $posted->get_id() . '/?key=' . $posted->get_order_key();
		$account_jar = array();
		[ $code, $body ] = $fetch( $account_url, $account_jar, array( 'tranRef' => 'TST2612140004' ) );
		$check( 404 === $code && ! str_contains( $body, 'data-received=' ) && ! str_contains( $body, 'order-received.css' ), 'N-8 /my-account/order-received/ is not the order received page (' . $code . ')' );

		// S-4 the regular price kept on each line is the store's own record: staff do not see it among the line's details.
		$check( in_array( OrderReceived::REGULAR, (array) apply_filters( 'woocommerce_hidden_order_itemmeta', array() ), true ), 'S-4 the stored regular price is hidden from the order screen' );

		// S-2 the visitor's language moves this address too: the order received endpoint in the other language, the key kept.
		$moved = $make( CheckoutPayment::COD, 'processing' );
		$en_url = $moved->get_checkout_order_received_url();
		do_action( 'wpml_switch_language', 'ar' );
		$ar_url = $moved->get_checkout_order_received_url();
		do_action( 'wpml_switch_language', 'en' );
		$same = static fn ( string $a, string $b ): bool => '' !== $a && wp_parse_url( $a, PHP_URL_PATH ) === wp_parse_url( $b, PHP_URL_PATH ) && str_contains( (string) wp_parse_url( $a, PHP_URL_QUERY ), 'key=' . $moved->get_order_key() );
		foreach ( array( 'ar' => array( $en_url, $ar_url ), 'en' => array( $ar_url, $en_url ) ) as $lang => [ $from, $want ] ) {
			$lang_jar = array( 'mizzey_language' => new \WP_Http_Cookie( array( 'name' => 'mizzey_language', 'value' => $lang, 'domain' => (string) wp_parse_url( home_url(), PHP_URL_HOST ), 'path' => '/' ) ) );
			[ $code, , $headers ] = $fetch( $from, $lang_jar );
			$to = (string) ( $headers['location'] ?? '' );
			$check( 302 === $code && $same( $to, $want ), "S-2 a visitor who chose {$lang} is moved to the order received address in {$lang}, the key kept ({$code} {$to})" );
		}

		// B3 never confirmed or paid for an order that is not: an honest frame for an ended order, nothing for a draft or a bin.
		foreach ( array( 'cancelled' => array( 'This order was cancelled', 'was cancelled and will not be delivered.' ), 'refunded' => array( 'This order was refunded', 'has been issued.' ), 'failed' => array( 'Your payment did not go through', 'is not paid yet. You can try the payment again.' ), 'unpayable' => array( 'Your payment did not go through', 'was not paid and can no longer be paid.' ) ) as $status => [ $title, $line ] ) {
			$ended = $make( CheckoutPayment::COD, 'unpayable' === $status ? 'failed' : $status );
			if ( 'unpayable' === $status ) {
				$ended->set_total( 0 );
				$ended->save();
			}
			$ended_jar = array();
			[ , $body ] = $fetch( $ended->get_checkout_order_received_url(), $ended_jar );
			$check( storefront_shows( $body, 'What you ordered' ) && ( 'failed' === $status ) === str_contains( $body, 'data-received-try' ) && ( 'failed' !== $status || str_contains( $body, esc_url( $ended->get_checkout_payment_url() ) ) ), "B3 a {$status} order shows what was ordered, and Try again only when it can still be paid" );
			$check( str_contains( $body, 'data-received="ended"' ) && storefront_shows( $body, $title ) && storefront_shows( $body, $line ) && storefront_shows( $body, '#' . $ended->get_order_number() ) && storefront_shows( $body, 'Continue shopping' )
				&& ! str_contains( $body, 'mizzey-received__disc is-done' ) && ! str_contains( $body, 'is-first' ) && ! storefront_shows( $body, 'Thank you, your order is confirmed' ) && ! storefront_shows( $body, 'Status: Confirmed' ) && ! storefront_shows( $body, 'Paid by card' ) && ! storefront_shows( $body, 'Status: Paid' ) && ! str_contains( $body, 'purchase-' . $ended->get_id() ), "B3 a {$status} order: the plain frame, no tick, no paid sentence, no purchase" );
		}
		// FR-016 Pay for your order carries the same compact footer, as the checkout does (below).
		$payable = $make( CheckoutPayment::COD, 'pending' );
		$pay_jar = array();
		[ , $pay ] = $fetch( $payable->get_checkout_payment_url(), $pay_jar );
		$check( (bool) preg_match( '~<footer [^>]*aria-label="Site footer"~', $pay ) && str_contains( $pay, 'compact-footer.css' ), 'FR-016 Pay for your order: the compact footer and its stylesheet' );
		// C1-Pay-For-Order 1: the order as ordered, its online methods only, the unticked terms box and Pay now.
		$check( str_contains( $pay, 'data-pay="payable"' ) && storefront_shows( $pay, 'Pay for order' ) && str_contains( $pay, '#' . $payable->get_order_number() ) && storefront_shows( $pay, 'Your order is saved and waits for its payment. Choose how to pay.' )
			&& storefront_shows( $pay, 'Prices and quantities cannot be changed here.' ) && storefront_shows( $pay, 'Your order' ) && ! storefront_shows( $pay, 'Cash on delivery' ) && ! str_contains( $pay, 'value="' . CheckoutPayment::COD . '"' )
			&& (bool) preg_match( '~<input [^>]*type="checkbox"[^>]*name="terms"~', $pay ) && ! (bool) preg_match( '~name="terms"[^>]*checked~', $pay ) && str_contains( $pay, 'name="woocommerce-pay-nonce"' ) && ! str_contains( $pay, 'name="terms-field"' ) && storefront_shows( $pay, 'Pay now' ) && str_contains( $pay, 'id="mizzey-policies"' ) && str_contains( $pay, 'data-policies-style=' ), 'C1-Pay-For-Order 1 the payable order: as ordered, no cash on delivery, the terms box unticked with its popup, Pay now' );
		$messages = preg_match( '~class="mizzey-checkout mizzey-pay"[^>]*data-messages="([^"]+)"~', $pay, $m ) ? (array) json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true ) : array();
		$check( isset( $messages['policies'] ) && is_array( $messages['policies'] ) && ! storefront_shows( $pay, 'Read the terms and conditions' ) && ! storefront_shows( $pay, 'Read the privacy policy' ) && str_contains( $pay, 'action="' . esc_url( add_query_arg( 'choose', '1', $payable->get_checkout_payment_url() ) ) . '"' ), 'review 2 and E: the popup\'s own messages on the page, no Read links under the box, the form keeps choose=1' );
		$check( ! str_contains( $pay, 'paymob.css' ), 'UI C: no payment plugin sheet dresses the pay page' );
		$sums = preg_match( '~<dl class="mizzey-cart__sums">(.*?)</dl>~s', $pay, $m ) ? wp_strip_all_tags( str_replace( '</div>', "\n", $m[1] ) ) : '';
		$check( str_contains( $sums, 'Subtotal' ) && str_contains( $sums, '600' ) && str_contains( $sums, 'Delivery' ) && str_contains( $sums, '60' ) && str_contains( $sums, 'Total' ) && str_contains( $sums, '660' ), "review 6 the summary rows as Order confirmed states them ({$sums})" );
		// 2: Pay now is answered in place (JSON). This site has no PayTabs keys, so over HTTP the card is refused as no
		// method; the terms sentence itself is proven below, in this process, with PayTabs as test keys would make it.
		$nonce = preg_match( '~name="woocommerce-pay-nonce" value="([^"]+)"~', $pay, $m ) ? $m[1] : '';
		$json = array( 'Accept' => 'application/json', 'Origin' => home_url() );
		[ $code, $body ] = $fetch( $payable->get_checkout_payment_url(), $pay_jar, array( 'woocommerce_pay' => '1', 'woocommerce-pay-nonce' => $nonce, 'payment_method' => PayTabsProvider::ID ), $json );
		$said = (array) json_decode( $body, true );
		$check( 400 === $code && false === ( $said['ok'] ?? null ) && 'Choose a payment method.' === ( $said['message'] ?? '' ) && ! wc_get_order( $payable->get_id() )->get_meta( '_transaction_id' ), "C1-Pay-For-Order 2 Pay now is answered in place, refused, no payment started ({$code} {$body})" );
		[ $code ] = $fetch( $payable->get_checkout_payment_url(), $pay_jar, array( 'woocommerce_pay' => '1', 'woocommerce-pay-nonce' => 'stale', 'payment_method' => PayTabsProvider::ID, 'terms-field' => '1', 'terms' => 'yes' ), $json );
		$check( 403 === $code, "C1-Pay-For-Order an expired pay form is refused ({$code})" );
		// 4: a refused card shows checkout's failed frame; Choose another method returns to the payable page.
		$refused = $make( PayTabsProvider::ID, 'failed' );
		[ , $body ] = $fetch( $refused->get_checkout_payment_url(), $pay_jar );
		$check( str_contains( $body, 'data-pay="refused"' ) && storefront_shows( $body, 'The payment did not go through' ) && storefront_shows( $body, 'No money was taken. Your order is saved. Try again, or pay another way.' ) && storefront_shows( $body, 'Try again' ) && storefront_shows( $body, 'Choose another method' ) && ! storefront_shows( $body, 'already paid' ), 'C1-Pay-For-Order 4 the card refused again: the failed frame, Try again and Choose another method' );
		[ , $body ] = $fetch( add_query_arg( 'choose', '1', $refused->get_checkout_payment_url() ), $pay_jar );
		$check( str_contains( $body, 'data-pay="payable"' ) && storefront_shows( $body, 'Pay now' ), 'C1-Pay-For-Order 4 Choose another method without script returns to this page' );
		// 5 and 6: one sentence and one action; never a pay form.
		foreach ( array(
			'processing' => array( 'paid', 'This order is already paid.', 'There is nothing more to pay. We will email you when your order ships.', 'View order' ),
			'cash' => array( 'cash', 'Nothing to pay here.', 'You pay in cash when your order arrives.', 'View order' ),
			'on-hold' => array( 'confirming', 'Your payment is being confirmed', 'We’re confirming your payment with the secure payment page. We’ll email you as soon as it’s confirmed. Please don’t pay again.', 'View order' ),
			'refunded' => array( 'refunded', 'This order was refunded.', '', 'View order' ),
			'cancelled' => array( 'ended', 'This order can no longer be paid.', 'It was cancelled or its time to pay has passed. Nothing has been charged. Add the items to your cart to order again.', 'Go to your cart' ),
		) as $status => [ $frame, $title, $line, $action ] ) {
			$done = 'cash' === $status ? $make( CheckoutPayment::COD, 'processing' ) : $make( PayTabsProvider::ID, $status );
			[ , $body ] = $fetch( $done->get_checkout_payment_url(), $pay_jar );
			$check( str_contains( $body, 'data-pay="' . $frame . '"' ) && storefront_shows( $body, $title ) && ( '' === $line || storefront_shows( $body, $line ) ) && storefront_shows( $body, $action ) && ( 'ended' === $frame || ! storefront_shows( $body, 'Go to your cart' ) ) && ! str_contains( $body, 'woocommerce-pay-nonce' ) && (bool) preg_match( '~<footer [^>]*aria-label="Site footer"~', $body ), "C1-Pay-For-Order a {$status} order: {$title}, one action, no pay form" );
		}
		// Not this visitor's: an account's order opened signed out gets WooCommerce's own answer, nothing of the order.
		$someone = wc_create_new_customer( "{$tag}-payer-" . wp_rand() . '@example.invalid', '', 'T167-pass-' . wp_rand() );
		$s->track_user( (int) $someone );
		$theirs = $make( PayTabsProvider::ID, 'pending', (int) $someone );
		[ , $body ] = $fetch( $theirs->get_checkout_payment_url(), $pay_jar );
		$check( ! str_contains( $body, 'data-pay=' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! str_contains( $body, 'woocommerce-pay-nonce' ) && ! storefront_shows( $body, "$tag Serum" ) && ! str_contains( wp_strip_all_tags( $body ), '660' ), 'C1-Pay-For-Order an account\'s order opened by another visitor shows nothing of it, not its product or its total' );
		// Review 3: without script a refusal is said on the page it came from. Pay now (choose=1 kept) says it above Pay now;
		// the refused frame's Try again says it in the frame's own line.
		$noscript = $make( PayTabsProvider::ID, 'failed' );
		$ns_jar = array();
		[ , $page ] = $fetch( $noscript->get_checkout_payment_url(), $ns_jar );
		$nonce = preg_match( '~name="woocommerce-pay-nonce" value="([^"]+)"~', $page, $m ) ? $m[1] : '';
		$back = add_query_arg( 'choose', '1', $noscript->get_checkout_payment_url() );
		[ $code, , $headers ] = $fetch( $back, $ns_jar, array( 'woocommerce_pay' => '1', 'woocommerce-pay-nonce' => $nonce, 'payment_method' => CheckoutPayment::COD ) );
		$to = (string) ( $headers['location'] ?? '' );
		[ , $page ] = $fetch( '' !== $to ? $to : $back, $ns_jar );
		$check( 302 === $code && str_contains( $to, 'choose=1' ) && str_contains( $page, 'data-pay="payable"' ) && (bool) preg_match( '~data-pay-said=""[^>]*>Choose a payment method\.<~', $page ), "review 3 a no-script Pay now refused: back with choose=1, the reason above Pay now ({$code} {$to})" );
		[ $code, , $headers ] = $fetch( $noscript->get_checkout_payment_url(), $ns_jar, array( 'woocommerce_pay' => '1', 'woocommerce-pay-nonce' => $nonce, 'payment_method' => CheckoutPayment::COD ) );
		$to = (string) ( $headers['location'] ?? '' );
		[ , $page ] = $fetch( '' !== $to ? $to : $noscript->get_checkout_payment_url(), $ns_jar );
		$frame_line = preg_match( '~data-pay-refused.*?(<p [^>]*data-pay-said=""[^>]*>)([^<]*)<~s', $page, $m ) ? $m : array( '', '', '' );
		$frame_said = $frame_line[2];
		$check( 302 === $code && ! str_contains( $to, 'choose=' ) && str_contains( $page, 'data-pay="refused"' ) && 'Choose a payment method.' === $frame_said && ! str_contains( $frame_line[1], 'hidden' ), "review 3 a no-script Try again refused: the reason in the refused frame's own line ({$code} {$frame_said})" );
		$check( 'failed' === wc_get_order( $noscript->get_id() )->get_status() && ! wc_get_order( $noscript->get_id() )->get_meta( '_transaction_id' ), 'review 1 a non-JSON post reaches WooCommerce\'s own pay action and is refused there, the order unchanged' );

		// Review 1: payOrder in this process, PayTabs as test keys would make it, every request answered here.
		$endpoint = 'https://payments.example.invalid';
		$provider = PayTabsProvider::with( (string) wp_rand( 100000000, 999999999 ) . '167', 'T167SK' . wp_generate_password( 30, false ), $endpoint );
		$providers = static fn (): array => array( $provider );
		$gateway_down = false;
		$stub = static function ( $pre, $args, $url ) use ( $endpoint, &$gateway_down ) {
			if ( ! str_starts_with( (string) $url, $endpoint . '/' ) ) {
				return $pre;
			}
			if ( $gateway_down ) {
				return new \WP_Error( 'http_request_failed', 'cURL error 7: refused' );
			}
			$ref = 'T167' . wp_generate_password( 18, false );
			return array( 'body' => wp_json_encode( array( 'tran_ref' => $ref, 'redirect_url' => $endpoint . '/pay/' . $ref ) ), 'response' => array( 'code' => 200 ), 'headers' => array(), 'cookies' => array() );
		};
		add_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
		add_filter( 'pre_http_request', $stub, PHP_INT_MAX, 3 );
		$card = WC()->payment_gateways()->payment_gateways()[ PayTabsProvider::ID ] ?? null;
		$card_was = $card ? $card->enabled : null;
		if ( $card ) {
			$card->enabled = 'yes';
		}
		$s->on_finish( static function () use ( $providers, $stub, $card, $card_was ) {
			remove_filter( 'mizzey_payment_providers', $providers, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $stub, PHP_INT_MAX );
			if ( $card ) {
				$card->enabled = $card_was;
			}
		} );
		$pay_now = static function ( \WC_Order $order, array $more = array(), ?string $key = null ): array {
			WindowCounter::forget( \MizzeySite\Payments\PayTabs\PayTabsCheckout::visitorCounter( 'page' ) );
			WindowCounter::forget( \MizzeySite\Checkout\CheckoutAddress::key() );
			return CheckoutPayment::payOrder( $more + array( 'woocommerce_pay' => '1', 'woocommerce-pay-nonce' => wp_create_nonce( 'woocommerce-pay' ), 'payment_method' => PayTabsProvider::ID, 'terms' => 'yes' ), $order->get_id(), $key ?? $order->get_order_key() );
		};
		$fresh = static fn ( \WC_Order $order ): \WC_Order => wc_get_order( $order->get_id() );
		$unticked = $make( CheckoutPayment::COD, 'pending' );
		$unticked->delete_meta_data( CheckoutPayment::CONSENT );
		$unticked->save();
		$answer = $pay_now( $unticked, array( 'terms' => '', 'terms-field' => '' ) );
		$check( 400 === $answer['status'] && 'Tick the box to agree before you pay.' === ( $answer['body']['message'] ?? '' ) && ! $fresh( $unticked )->get_meta( '_transaction_id' ), 'review 1 and 7 Pay now unticked, no consent on the order: the terms sentence only, whatever the form says (' . $answer['status'] . ')' );
		$answer = $pay_now( $unticked );
		$kept = $fresh( $unticked );
		$check( 200 === $answer['status'] && str_starts_with( (string) ( $answer['body']['url'] ?? '' ), $endpoint . '/pay/' ) && PayTabsProvider::ID === $kept->get_payment_method() && is_array( $kept->get_meta( CheckoutPayment::CONSENT ) ) && '' !== (string) ( $kept->get_meta( CheckoutPayment::CONSENT )['at'] ?? '' ), 'review 1 and 7 Pay now ticked: 200, the payment page, the method set and the consent kept on the order (' . $answer['status'] . ')' );
		$agreed = $make( CheckoutPayment::COD, 'failed' );
		$agreed->update_meta_data( CheckoutPayment::CONSENT, array( 'at' => gmdate( 'c' ), 'terms' => '1', 'privacy' => '1' ) );
		$agreed->save();
		$answer = $pay_now( $agreed, array( 'terms' => '' ) );
		$check( 200 === $answer['status'], 'review 7 an order whose consent was kept when placed: Try again needs no box (' . $answer['status'] . ')' );
		$answer = $pay_now( $make( CheckoutPayment::COD, 'pending' ), array(), 'not-the-key' );
		$check( 400 === $answer['status'] && 'This order can no longer be paid here.' === ( $answer['body']['message'] ?? '' ), 'review 1 the wrong key is refused (' . $answer['status'] . ')' );
		$answer = $pay_now( $theirs );
		$check( 400 === $answer['status'] && ! $fresh( $theirs )->get_meta( '_transaction_id' ), 'review 1 another account\'s order is refused, even with its key (' . $answer['status'] . ')' );
		foreach ( array( 'processing', 'cancelled' ) as $status ) {
			$answer = $pay_now( $make( PayTabsProvider::ID, $status ) );
			$check( 400 === $answer['status'] && 'This order can no longer be paid here.' === ( $answer['body']['message'] ?? '' ), "review 1 a {$status} order is refused (" . $answer['status'] . ')' );
		}
		$answer = $pay_now( $make( PayTabsProvider::ID, 'pending' ), array( 'payment_method' => CheckoutPayment::COD ) );
		$check( 400 === $answer['status'] && 'Choose a payment method.' === ( $answer['body']['message'] ?? '' ), 'review 1 cash on delivery is refused on the pay page (' . $answer['status'] . ')' );
		$_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
		$answer = $pay_now( $make( PayTabsProvider::ID, 'pending' ) );
		unset( $_SERVER['HTTP_ORIGIN'] );
		$check( 403 === $answer['status'], 'review 1 a post from another site is refused (' . $answer['status'] . ')' );
		// A second connection holds what a request in flight holds: the order's stock lock, then its payment lock.
		$other = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$held = $make( PayTabsProvider::ID, 'pending' );
		global $wpdb;
		$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', substr( 'mz_' . $wpdb->prefix . 'order_stock_' . $held->get_id(), 0, 64 ) ) );
		$answer = $pay_now( $held );
		$other->query( 'SELECT RELEASE_ALL_LOCKS()' );
		$check( 409 === $answer['status'] && \MizzeySite\Checkout\OrderStock::message() === ( $answer['body']['message'] ?? '' ) && ! $fresh( $held )->get_meta( '_transaction_id' ), 'review 1 the stock cannot be held: 409, no payment page (' . $answer['status'] . ')' );
		$other->get_var( $other->prepare( 'SELECT GET_LOCK(%s, 0)', substr( 'mz_pay_' . md5( $wpdb->prefix . $held->get_id() ), 0, 64 ) ) );
		$answer = $pay_now( $held );
		$other->query( 'SELECT RELEASE_ALL_LOCKS()' );
		$other->close();
		$check( 409 === $answer['status'] && 'We are already preparing your payment. Please wait.' === ( $answer['body']['message'] ?? '' ), 'review 1 two posts at once: the second is told to wait, one payment page (' . $answer['status'] . ')' );
		$gateway_down = true;
		$answer = $pay_now( $make( PayTabsProvider::ID, 'pending' ) );
		$gateway_down = false;
		$check( 503 === $answer['status'] && 'Secure payment isn’t available right now.' === ( $answer['body']['message'] ?? '' ), 'review 1 the payment page cannot be reached: 503 (' . $answer['status'] . ')' );
		// keepConsent's account half: a signed-in shopper's consent on the pay page is kept on the account too.
		$own = $make( PayTabsProvider::ID, 'pending', (int) $someone );
		$own->delete_meta_data( CheckoutPayment::CONSENT );
		$own->save();
		delete_user_meta( (int) $someone, \MizzeySite\Accounts\RegistrationForm::CONSENT_META );
		wp_set_current_user( (int) $someone );
		$answer = $pay_now( $own );
		$account = get_user_meta( (int) $someone, \MizzeySite\Accounts\RegistrationForm::CONSENT_META, true );
		wp_set_current_user( 0 );
		$check( 200 === $answer['status'] && is_array( $account ) && '' !== (string) ( $account['at'] ?? '' ), 'review 7 the owner\'s consent on the pay page is kept on the account too (' . $answer['status'] . ')' );
		$classic = new \WC_Order();
		CheckoutPayment::classicConsent( $classic );
		$check( is_array( $classic->get_meta( CheckoutPayment::CONSENT ) ) && '' !== (string) ( $classic->get_meta( CheckoutPayment::CONSENT )['at'] ?? '' ), 'review 7 the classic form\'s order carries the consent before it is saved' );
		// The steps are drawn for a cart with a line; an empty one goes back to the cart.
		$fetch( add_query_arg( 'add-to-cart', $product->get_id(), home_url( '/' ) ), $pay_jar );
		[ , $steps ] = $fetch( wc_get_checkout_url(), $pay_jar );
		$check( 1 === preg_match_all( '~<footer [^>]*class="mizzey-after"[^>]*aria-label="Site footer"~', $steps ) && str_contains( $steps, 'compact-footer.css' ), 'FR-016 the checkout ends with the same compact footer, once, and its stylesheet' );
		$check( 1 === substr_count( $steps, 'data-mizzey-consent-open="1"' ) && ! str_contains( $steps, '<p class="mizzey-cookie-settings">' ), 'FR-016 the checkout has one Cookie settings link, in that footer' );
		$check( 1 === preg_match( '~<footer .*?data-mizzey-policies="privacy".*?data-mizzey-policies="terms".*?</footer>~s', $steps ), 'FR-016 the checkout footer\'s Privacy and Terms open the terms popup' );
		foreach ( array( 'en' => 'ar', 'ar' => 'en' ) as $from => $to ) {
			$address = static fn ( string $lang ): string => (string) apply_filters( 'wpml_permalink', get_permalink( (int) apply_filters( 'wpml_object_id', wc_get_page_id( 'checkout' ), 'page', true, $lang ) ), $lang );
			[ , $there ] = $fetch( $address( $from ), $pay_jar );
			$check( (bool) preg_match( '~<footer .*?class="mizzey-footer__language[^>]*href="([^"]+)"~s', $there, $way ) && untrailingslashit( strtok( html_entity_decode( $way[1] ), '?' ) ) === untrailingslashit( $address( $to ) ), "FR-016 the {$from} checkout footer's language link stays on the checkout (" . ( $way[1] ?? 'none' ) . ')' );
		}
		$draft = $make( CheckoutPayment::COD, 'checkout-draft' );
		$binned = $make( CheckoutPayment::COD, 'processing' );
		$binned_url = $binned->get_checkout_order_received_url();
		$binned->delete( false );
		foreach ( array( 'draft' => array( $draft, $draft->get_checkout_order_received_url() ), 'binned' => array( $binned, $binned_url ) ) as $kind => [ $gone, $url ] ) {
			$gone_jar = array();
			[ , $body ] = $fetch( $url, $gone_jar );
			$check( storefront_shows( $body, 'We couldn’t find an order with these details.' ) && ! storefront_shows( $body, '#' . $gone->get_order_number() ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! str_contains( $body, 'purchase-' . $gone->get_id() ), "B3 a {$kind} order is not shown" );
		}

		// B4 AC-8 prices as ordered: the board's lines (5,640; 1,750 x 2; 1,400 for 1,630), placed as the Store API places
		// them, then the products changed and deleted; the page reads only what was stored on the lines.
		wc_load_cart();
		WC()->cart->empty_cart();
		$creatine = $s->simple_product( "$tag Creatine", '5640', null );
		$paste = $s->simple_product( "$tag Toothpaste", '1750', null );
		$oil = $s->simple_product( "$tag MCT Oil", '1630', null );
		$oil->set_sale_price( '1400' );
		$oil->save();
		WC()->cart->add_to_cart( $creatine->get_id(), 1 );
		WC()->cart->add_to_cart( $paste->get_id(), 2 );
		WC()->cart->add_to_cart( $oil->get_id(), 1 );
		WC()->cart->calculate_totals();
		$board = $make( CheckoutPayment::COD, 'pending' );
		foreach ( $board->get_items() as $line_id => $line ) {
			$board->remove_item( $line_id );
		}
		foreach ( $board->get_items( 'shipping' ) as $line ) {
			$line->set_total( '0' );
			$line->save();
		}
		WC()->checkout()->create_order_line_items( $board, WC()->cart );
		$board->calculate_totals();
		$board->save();
		$board->update_status( 'processing' );
		WC()->cart->empty_cart();
		$oil = wc_get_product( $oil->get_id() );
		$oil->set_regular_price( '2000' );
		$oil->set_sale_price( '' );
		$oil->save();
		$creatine->delete( true );
		$board_jar = array();
		[ , $body ] = $fetch( $board->get_checkout_order_received_url(), $board_jar );
		$plain = static fn ( string $page ): string => (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#<script\b.*?</script>#is', ' ', $page ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$text = $plain( $body );
		$check( (bool) preg_match( '/Subtotal\D*10,770/u', $text ) && (bool) preg_match( '/Saved on offers\D*230/u', $text ) && (bool) preg_match( '/Total\D*10,540/u', $text ) && str_contains( $body, 'mizzey-received__was' ) && (bool) preg_match( '~<s class="mizzey-received__was">(?:(?!</s>).)*1,630~us', $body ) && ! str_contains( $text, '2,000' ), 'B4 AC-8 the board\'s 10,770, -230 and 10,540 and the struck 1,630, as ordered, after the products changed' );
		$check( str_contains( $body, '<s class="mizzey-received__was"><span class="mizzey-visually-hidden">Was</span>' ), 'N-4 the struck price is read as "Was", as the cart reads it' );
		$old = $make( CheckoutPayment::COD, 'processing' );
		$sale = $s->simple_product( "$tag On offer", '1630', null );
		$sale->set_sale_price( '1400' );
		$sale->save();
		$old->add_product( $sale, 1 );
		$old->calculate_totals();
		$old->save();
		$old_jar = array();
		[ , $body ] = $fetch( $old->get_checkout_order_received_url(), $old_jar );
		$check( str_contains( $body, 'data-received="confirmed"' ) && ! str_contains( $body, 'mizzey-received__was' ) && ! storefront_shows( $body, 'Saved on offers' ), 'B4 an order without the stored price shows no struck price and no saving' );
		$coupon = new \WC_Coupon();
		$coupon->set_code( strtolower( $tag ) . '-ten' );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( '100' );
		$coupon->save();
		$s->on_finish( static fn () => wp_delete_post( $coupon->get_id(), true ) );
		$coded = $make( CheckoutPayment::COD, 'pending' );
		$coded->apply_coupon( $coupon );
		$coded->save();
		$coded->update_status( 'processing' );
		$coded_jar = array();
		[ , $body ] = $fetch( $coded->get_checkout_order_received_url(), $coded_jar );
		$check( storefront_shows( $body, 'Discount, ' . strtoupper( $coupon->get_code() ) ) && (bool) preg_match( '/Total\D*560(?!\d)/u', $plain( $body ) ) && 560.0 === (float) $coded->get_total(), 'B4 a code on its own row as checkout shows it, the total as paid' );
		// N-5 a fee on its own row by its name, and a partial refund after the total, so the rows add up to what was charged.
		$feed = $make( CheckoutPayment::COD, 'pending' );
		$fee = new \WC_Order_Item_Fee();
		$fee->set_name( "$tag Gift wrap" );
		$fee->set_total( '25' );
		$feed->add_item( $fee );
		$feed->calculate_totals( false );
		$feed->save();
		$feed->update_status( 'processing' );
		wc_create_refund( array( 'order_id' => $feed->get_id(), 'amount' => '50', 'reason' => 't167' ) );
		$feed_jar = array();
		[ , $body ] = $fetch( $feed->get_checkout_order_received_url(), $feed_jar );
		$feed_text = $plain( $body );
		$check( (bool) preg_match( '/Gift wrap\D*25(?!\d)/u', $feed_text ) && (bool) preg_match( '/Total\D*685(?!\d)/u', $feed_text ) && (bool) preg_match( '/Refunded\D*50(?!\d)/u', $feed_text ), 'N-5 a fee row, the total of 685 and the 50 refunded (' . $feed->get_status() . ')' );
		// S9 a guest order whose email already has an account: no offer, and nothing said about that email's account.
		$known_email = sign_in_email( 't167-known' );
		$s->track_user( (int) wc_create_new_customer( $known_email, '', 'T167-pass-' . wp_rand() ) );
		$known = $make( CheckoutPayment::COD, 'processing', 0, $known_email );
		$known_jar = array();
		[ , $body ] = $fetch( $known->get_checkout_order_received_url(), $known_jar );
		$check( str_contains( $body, 'data-received="confirmed"' ) && ! str_contains( $body, 'data-received-offer' ) && ! storefront_shows( $body, 'already have an account' ) && ! storefront_shows( $body, 'An account exists' ), 'S9 an email with an account: no offer and no word about the account' );

		// AC-8 and the key: a wrong key, another shopper's order, a guest order after the grace period.
		[ , $body ] = $fetch( add_query_arg( 'key', 'wc_order_wrong', $cod->get_checkout_order_received_url() ), $jar );
		$check( ! storefront_shows( $body, '#' . $cod->get_order_number() ) && ! str_contains( $body, $cod->get_billing_email() ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! $woo( $body ), 'a wrong key reveals nothing' );
		$check( storefront_shows( $body, 'We couldn’t find an order with these details.' ) && ! storefront_shows( $body, 'saved in an account' ), 'a wrong key: a neutral answer, nothing said about an account' );
		$owner_email = sign_in_email( 't167' );
		$owner = wc_create_new_customer( $owner_email, '', 'T167-pass-' . wp_rand() );
		$s->track_user( (int) $owner );
		$owned = $make( CheckoutPayment::COD, 'processing', (int) $owner, $owner_email );
		$other = array();
		[ , $body ] = $fetch( $owned->get_checkout_order_received_url(), $other );
		$check( ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! storefront_shows( $body, 'What you ordered' ) && ! str_contains( $body, $owner_email ), 'AC-8 another visitor with the key sees nothing of a customer\'s order' );
		$check( ! str_contains( $body, 'purchase-' . $owned->get_id() ) && '' === (string) wc_get_order( $owned->get_id() )->get_meta( Events::TRACKED ) && str_contains( $body, 'redirect_to=' ), 'B2 the closed frame carries no purchase and spends none; its Sign in comes back here' );
		$check( storefront_shows( $body, 'belongs to another account. Sign in with the account that placed it.' ) && storefront_shows( $body, 'Continue shopping' ), 'the closed frame as drawn: another account, Sign in and Continue shopping' );
		wp_set_password( 'T167-pass-known-1', (int) $owner );
		$signed = array();
		foreach ( sign_in_jar( sign_in_account( 'en', $owner_email, 'T167-pass-known-1' )['cookies'] ) as $cookie ) {
			$signed[ $cookie->name ] = $cookie;
		}
		[ , $body ] = $fetch( $owned->get_checkout_order_received_url(), $signed );
		$check( storefront_shows( $body, 'This order is saved in your account.' ) && storefront_shows( $body, 'View your orders' ) && ! str_contains( $body, 'data-received-offer' ), 'US6.4 signed in: the order is saved in the account, no offer' );
		// B-1 a signed-in customer's card order: the payment page's POST comes back without cookies, is answered 303 to the
		// same address, and the GET that follows carries them: the order, its first view and one purchase.
		$card = $make( PayTabsProvider::ID, 'processing', (int) $owner, $owner_email );
		$cookieless = array();
		[ $code, $body, $headers ] = $fetch( $card->get_checkout_order_received_url(), $cookieless, array( 'tranRef' => 'TST2612140002', 'respStatus' => 'A' ) );
		$to = (string) ( $headers['location'] ?? '' );
		$check( 303 === $code && $card->get_checkout_order_received_url() === $to && ! str_contains( $to, rawurlencode( $owner_email ) ) && ! str_contains( $to, 'tranRef' ) && '' === (string) wc_get_order( $card->get_id() )->get_meta( OrderReceived::SEEN ), 'B-1 the signed-in shopper\'s cookie-less return: 303 to the same address, nothing added (' . $code . ')' );
		[ , $body ] = $fetch( '' !== $to ? $to : $card->get_checkout_order_received_url(), $signed );
		$check( str_contains( $body, 'data-received="confirmed"' ) && str_contains( $body, 'mizzey-received is-first' ) && 1 === substr_count( $body, '"purchase-' . $card->get_id() . '"' ), 'B-1 the GET after it shows the order, its first view and one purchase' );
		$someone = $make( CheckoutPayment::COD, 'processing' );
		[ , $body ] = $fetch( $someone->get_checkout_order_received_url(), $signed );
		$check( str_contains( $body, 'data-received="confirmed"' ) && ! storefront_shows( $body, 'This order is saved in your account.' ) && ! preg_match( '~href="[^"]*view-order~', $body ), 'a guest\'s order seen while signed in: not said to be in this account, and Track is not its account page' );

		$late = $make( CheckoutPayment::COD, 'processing' );
		$late->set_date_created( time() - HOUR_IN_SECONDS );
		$late->save();
		$guest = array();
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'Sign in to see this order' ) && storefront_shows( $body, 'Show order' ) && storefront_shows( $body, 'Sign in instead' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ) && ! storefront_shows( $body, 'What you ordered' ), 'US6.5 a guest later: the gate before any order detail' );
		$nonce = $field( $body, '_wpnonce' );
		$check( ! str_contains( $body, 'purchase-' . $late->get_id() ) && '' === (string) wc_get_order( $late->get_id() )->get_meta( Events::TRACKED ), 'B2 the gate carries no purchase and spends none' );
		[ $code, $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		[ , $after ] = $fetch( $late->get_checkout_order_received_url(), $guest );
		$check( 303 === $code && ! storefront_shows( $body, '14 Al Nakheel Street' ) && str_contains( $after, 'data-received="verify"' ) && ! storefront_shows( $after, '14 Al Nakheel Street' ), 'B1 the right email posted without the gate\'s own field shows nothing (' . $code . ')' );
		$log = WP_CONTENT_DIR . '/debug.log';
		clearstatcache();
		$log_from = is_file( $log ) ? (int) filesize( $log ) : 0;
		$fetch( add_query_arg( array( 'key' => array( 'wc_order_x' ) ), remove_query_arg( 'key', $late->get_checkout_order_received_url() ) ), $guest );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => array( $late->get_billing_email() ), '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="verify"' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'an email sent as a list is refused' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => 'not-an-email', '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'Enter the email address you used for the order.' ), 'US6.5 a malformed email: the field error under the field' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => 'someone@example.invalid', '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'That email does not match this order.' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'US6.5 another email: That email does not match this order, the gate kept' );
		// C1-Order-Confirmed (19 December 2026, wrong email): the sentence is the field's own, under it, the typed email kept.
		$check( str_contains( $body, 'id="mizzey-received-email-message"' ) && 1 === preg_match( '~<span class="mizzey-field__message" id="mizzey-received-email-message">.*?That email does not match this order\.~s', $body ) && str_contains( $body, 'value="someone@example.invalid"' ) && str_contains( $body, 'aria-invalid="true"' ), 'finding 2 another email: said under the field, the field marked, the typed email kept' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( OrderReceived::VERIFY => '1', 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		$check( str_contains( $body, 'data-received="confirmed"' ) && storefront_shows( $body, '14 Al Nakheel Street' ) && ! str_contains( $body, 'mizzey-received is-first' ), 'US6.5 the right email: the order, as it is now, without the success motion' );
		// S-1 the gate's answer lasts a while in this visitor's session: the page opened again, Check again and No, thanks.
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest );
		$check( str_contains( $body, 'data-received="confirmed"' ) && storefront_shows( $body, '14 Al Nakheel Street' ), 'S-1 after the gate, the page opened again shows the order' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, null, array( 'X-Mizzey-In-Place' => '1' ) );
		$check( str_contains( $body, 'data-received="confirmed"' ), 'S-1 Check again in place after the gate shows the order' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $guest, array( 'mizzey_offer' => 'decline' ) );
		$check( storefront_shows( $body, 'Your order is confirmed all the same. You can create an account any time from Account.' ), 'S-1 No, thanks after the gate is answered' );
		// B-1 a guest past the grace: the cookie-less return is answered 303, and the GET with this visitor's cookies shows the order.
		$cookieless = array();
		[ $code, , $headers ] = $fetch( $late->get_checkout_order_received_url(), $cookieless, array( 'tranRef' => 'TST2612140005', 'respStatus' => 'A' ) );
		[ , $body ] = $fetch( (string) ( $headers['location'] ?? $late->get_checkout_order_received_url() ), $guest );
		$check( 303 === $code && str_contains( $body, 'data-received="confirmed"' ) && storefront_shows( $body, '14 Al Nakheel Street' ), 'B-1 a guest past the grace sees the order after the 303 (' . $code . ')' );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $cookieless );
		$check( str_contains( $body, 'data-received="verify"' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'S-1 the answer is this visitor\'s only: another browser still gets the gate' );
		$upper = array();
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $upper );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $upper, array( OrderReceived::VERIFY => '1', 'email' => strtoupper( $late->get_billing_email() ), '_wpnonce' => $field( $body, '_wpnonce' ) ) );
		$check( str_contains( $body, 'data-received="confirmed"' ) && storefront_shows( $body, '14 Al Nakheel Street' ), 'the email match ignores case' );
		// The checks above used five of this network's tries (FR-014, five a quarter hour): N-7 starts a fresh window.
		array_map( array( WindowCounter::class, 'forget' ), $loopback() );
		// Finding 5: a stale form (its nonce failed) is a failed try, never said to be the wrong email, even with the right one.
		$stale = array();
		$fetch( $late->get_checkout_order_received_url(), $stale );
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $stale, array( OrderReceived::VERIFY => '1', 'email' => $late->get_billing_email(), '_wpnonce' => 'stale' ) );
		$check( str_contains( $body, 'data-received="verify"' ) && storefront_shows( $body, 'That did not work. Please try again.' ) && ! storefront_shows( $body, 'That email does not match this order.' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'finding 5 a stale form: That did not work, never That email does not match' );
		array_map( array( WindowCounter::class, 'forget' ), $loopback() );
		// N-7 the gate passed in place (with script) is the visitor's full view: the purchase comes with it, once.
		$unseen = $make( CheckoutPayment::COD, 'processing' );
		$unseen->set_date_created( time() - HOUR_IN_SECONDS );
		$unseen->save();
		$unseen_jar = array();
		[ , $body ] = $fetch( $unseen->get_checkout_order_received_url(), $unseen_jar );
		[ , $body ] = $fetch( $unseen->get_checkout_order_received_url(), $unseen_jar, array( OrderReceived::VERIFY => '1', 'email' => $unseen->get_billing_email(), '_wpnonce' => $field( $body, '_wpnonce' ) ), array( 'X-Mizzey-In-Place' => '1' ) );
		[ , $again ] = $fetch( $unseen->get_checkout_order_received_url(), $unseen_jar, null, array( 'X-Mizzey-In-Place' => '1' ) );
		$check( str_contains( $body, 'data-received="confirmed"' ) && 1 === substr_count( $body, '"purchase-' . $unseen->get_id() . '"' ) && ! str_contains( $again, 'purchase-' . $unseen->get_id() ), 'N-7 the gate passed in place carries the purchase once; Check again after it carries none' );
		$limited = array();
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $limited );
		$nonce = $field( $body, '_wpnonce' );
		$limits = $loopback();
		foreach ( $limits as $limit ) {
			WindowCounter::forget( $limit );
			// The board (C1-Order-Confirmed, 19 December 2026): Show order goes quiet after five tries a quarter hour.
			for ( $i = 0; $i < 5; $i++ ) {
				WindowCounter::raise( $limit, time(), 15 * MINUTE_IN_SECONDS );
			}
		}
		[ , $body ] = $fetch( $late->get_checkout_order_received_url(), $limited, array( OrderReceived::VERIFY => '1', 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		[ $bare_code, $bare ] = $fetch( $late->get_checkout_order_received_url(), $limited, array( 'email' => $late->get_billing_email(), '_wpnonce' => $nonce ) );
		[ , $bare_after ] = $fetch( $late->get_checkout_order_received_url(), $limited );
		array_map( array( WindowCounter::class, 'forget' ), $limits );
		$check( str_contains( $body, 'data-received="verify"' ) && ! storefront_shows( $body, '14 Al Nakheel Street' ), 'FR-014 email checks are limited: at the limit even the right email is refused' );
		$check( storefront_shows( $body, 'Too many tries. Wait a few minutes, then try again.' ) && str_contains( $body, 'data-received-quiet' ), 'FR-014 at the limit: said, and Show order goes quiet' );
		$check( 1 === preg_match( '~<span class="mizzey-field__message" id="mizzey-received-email-message">.*?Too many tries\. Wait a few minutes, then try again\.~s', $body ) && str_contains( $body, 'value="' . esc_attr( $late->get_billing_email() ) . '"' ), 'finding 2 at the limit: said under the field, the typed email kept' );
		$check( 303 === $bare_code && ! storefront_shows( $bare, '14 Al Nakheel Street' ) && str_contains( $bare_after, 'data-received="verify"' ), 'B1 at the limit, guesses without the gate\'s field are refused too' );

		// S3 Try again and Pay now follow the page's rule: a visitor it refuses gets no new payment page.
		$unpaid = $make( PayTabsProvider::ID, 'failed' );
		$unpaid->set_date_created( time() - HOUR_IN_SECONDS );
		$unpaid->save();
		$retry_nonce = substr( wp_hash( wp_nonce_tick( CheckoutPayment::RETRY ) . '|' . CheckoutPayment::RETRY . '|0|', 'nonce' ), -12, 10 );
		$stranger = array();
		[ $code, $body ] = $fetch( $unpaid->get_checkout_order_received_url(), $stranger, array( '_mizzey_retry' => $retry_nonce ), array( 'Accept' => 'application/json', 'Origin' => untrailingslashit( home_url() ) ) );
		$check( 400 === $code && str_contains( $body, 'can no longer be paid here' ), 'S3 a visitor the page refuses gets no new payment page (' . $code . ')' );
		// S-1 the same guest past the grace, once the gate accepted the email: Try again is not refused as a stranger.
		[ , $body ] = $fetch( $unpaid->get_checkout_order_received_url(), $stranger );
		[ , $body ] = $fetch( $unpaid->get_checkout_order_received_url(), $stranger, array( OrderReceived::VERIFY => '1', 'email' => $unpaid->get_billing_email(), '_wpnonce' => $field( $body, '_wpnonce' ) ) );
		$retry_field = $field( $body, '_mizzey_retry' );
		[ $code, $answer ] = $fetch( $unpaid->get_checkout_order_received_url(), $stranger, array( '_mizzey_retry' => $retry_field ), array( 'Accept' => 'application/json', 'Origin' => untrailingslashit( home_url() ) ) );
		$check( str_contains( $body, 'data-return="failed"' ) && '' !== $retry_field && 403 !== $code && ! str_contains( $answer, 'can no longer be paid here' ), 'S-1 after the gate, Try again is let through to the payment checks (' . $code . ')' );

		// US6.4 the offer: a missing and a short password said under the field; then the account, the order linked.
		$offer = $make( CheckoutPayment::COD, 'processing' );
		$buyer = array();
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer );
		$post = array( 'create-account' => '1', 'email' => $offer->get_billing_email(), '_wpnonce' => $field( $body, '_wpnonce' ), SignupCheck::FIELD_TOKEN => $field( $body, SignupCheck::FIELD_TOKEN ), SignupCheck::FIELD_TRAP => '' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => '' ) );
		$check( storefront_shows( $body, 'Choose a password.' ) && str_contains( $body, 'aria-invalid="true"' ), 'US6.4 no password: said under the field' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'short' ) );
		$fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => array( 'T167-a-good-pass' ) ) );
		clearstatcache();
		$logged = is_file( $log ) && filesize( $log ) > $log_from ? (string) file_get_contents( $log, false, null, $log_from ) : '';
		$check( ! str_contains( $logged, 'Array to string' ) && ! str_contains( $logged, 'OrderReceived.php' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'key[], email[] and password[] raise no PHP warning and make nothing' );
		$check( storefront_shows( $body, 'Use at least 10 characters.' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'US6.4 a short password: said under the field, no account' );
		// Finding 1: every rule of Create an account, said under the field, never the general notice.
		$weak_said = \MizzeySite\Accounts\PasswordRules::message( 'weak' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'orangecat77' ) );
		$check( storefront_shows( $body, $weak_said ) && str_contains( $body, 'aria-invalid="true"' ) && ! storefront_shows( $body, 'That did not work. Please try again.' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'finding 1 a Fair password (orangecat77): said under the field, no account' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'قطةبر' ) );
		$check( storefront_shows( $body, 'Use at least 10 characters.' ) && str_contains( $body, 'aria-invalid="true"' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'finding 1 five Arabic letters (ten bytes) are five characters: too short, said under the field' );
		// Finding 4: the order's names and number count against the password, as Create an account counts the typed ones.
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'nourhassan2026' ) );
		$check( storefront_shows( $body, $weak_said ) && str_contains( $body, 'aria-invalid="true"' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'finding 4 the order\'s name in the password: easy to guess, said under the field, no account' );
		$rules = \MizzeySite\Accounts\PasswordRules::class;
		$saved_post = $_POST;
		$_POST = array( 'create-account' => '1', 'password' => 'nourhassan2026' );
		$judged = method_exists( $rules, 'forOrder' ) ? $rules::forOrder( $offer, static fn () => $rules::created( new \WP_Error(), '', $offer->get_billing_email() ) ) : null;
		$_POST = $saved_post;
		$check( $judged instanceof \WP_Error && $rules::CODE === $judged->get_error_code(), 'finding 4 the server\'s own check of the made account counts the order\'s names and number too' );
		// Finding 1: the per-network sign-up limit is said as itself, not as the general notice.
		$limiter = new \ReflectionMethod( $rules, 'addressKey' );
		$limiter->setAccessible( true );
		foreach ( array( '127.0.0.1', '::1' ) as $address ) {
			for ( $i = 0; $i < $rules::ADDRESS_POSTS; $i++ ) {
				WindowCounter::raise( $limiter->invoke( null, $address ), time(), $rules::ADDRESS_WINDOW );
			}
		}
		$post[ SignupCheck::FIELD_TOKEN ] = SignupCheck::issue( 'order-received', time() - 10 );
		$post['_wpnonce'] = $field( $body, '_wpnonce' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'T167-a-good-pass' ) );
		array_map( array( $rules, 'forgetNetwork' ), array( '127.0.0.1', '::1' ) );
		$check( storefront_shows( $body, 'Too many sign-ups from your connection. Please wait a few minutes and try again.' ) && ! sign_in_account_exists( $offer->get_billing_email() ), 'finding 1 the sign-up limit: said as itself, no account' );
		// The token is the page's own kind, issued as if the form had been open for ten seconds (a fresh one is refused).
		$post[ SignupCheck::FIELD_TOKEN ] = SignupCheck::issue( 'order-received', time() - 10 );
		$post['_wpnonce'] = $field( $body, '_wpnonce' );
		[ , $body ] = $fetch( $offer->get_checkout_order_received_url(), $buyer, $post + array( 'password' => 'T167-a-good-pass' ) );
		$user = get_user_by( 'email', $offer->get_billing_email() );
		$fresh = wc_get_order( $offer->get_id() );
		if ( $user ) {
			$s->track_user( (int) $user->ID );
		}
		$check( storefront_shows( $body, 'Your account is ready.' ) && storefront_shows( $body, 'You are signed in. This order and your address are saved in your account.' ) && storefront_shows( $body, 'View your orders' ) && $user && (int) $fresh->get_customer_id() === (int) $user->ID && 'Sheikh Zayed' === get_user_meta( (int) $user->ID, 'shipping_city', true ), 'US6.4 the account is made, the order linked and the address carried over' );
		$decline = $make( CheckoutPayment::COD, 'processing' );
		$jar = array();
		$fetch( $decline->get_checkout_order_received_url(), $jar );
		[ , $body ] = $fetch( $decline->get_checkout_order_received_url(), $jar, array( 'mizzey_offer' => 'decline' ) );
		$check( storefront_shows( $body, 'Your order is confirmed all the same. You can create an account any time from Account.' ) && ! sign_in_account_exists( $decline->get_billing_email() ), 'US6.4 No, thanks: said, nothing made' );

		// The browser: order-received.cjs on mizzey.local, two fresh cash orders (English and Arabic) and the motion.
		if ( 'mizzey.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
			$check( false, 'the browser part needs mizzey.local' );
			return false;
		}
		// A real custom logo (293 x 100, the board's 117 x 40 and 94 x 32) in the header, and as the product's picture so
		// the line's image is contained in its tile; both put back after.
		$logo = array( 'mod' => get_theme_mod( 'custom_logo' ), 'option' => get_option( 'site_logo' ) );
		$s->on_finish(
			static function () use ( $logo ): void {
				false === $logo['mod'] ? remove_theme_mod( 'custom_logo' ) : set_theme_mod( 'custom_logo', $logo['mod'] );
				false === $logo['option'] ? delete_option( 'site_logo' ) : update_option( 'site_logo', $logo['option'] );
			}
		);
		$canvas = imagecreatetruecolor( 293, 100 );
		imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 255, 255, 255 ) );
		imagefilledrectangle( $canvas, 10, 10, 283, 90, imagecolorallocate( $canvas, 38, 59, 115 ) );
		ob_start();
		imagepng( $canvas );
		$bits = wp_upload_bits( "{$tag}-logo.png", null, (string) ob_get_clean() );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$image = (int) wp_insert_attachment( array( 'post_title' => "{$tag} logo", 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $bits['file'] );
		wp_update_attachment_metadata( $image, wp_generate_attachment_metadata( $image, $bits['file'] ) );
		$s->on_finish( static fn () => wp_delete_attachment( $image, true ) );
		set_theme_mod( 'custom_logo', $image );
		update_option( 'site_logo', $image );
		$product->set_image_id( $image );
		$product->save();
		// The header's Help needs an address (the board draws it); a saved header part gives it one, removed after.
		$header = (int) wp_insert_post(
			array(
				'post_type'    => 'wp_template_part',
				'post_name'    => 'header',
				'post_title'   => 'Header',
				'post_status'  => 'publish',
				'post_content' => get_comment_delimited_block_content( 'mizzey/announcement-strip', array(), '' ) . get_comment_delimited_block_content( 'mizzey/site-header', array( 'helpUrl' => '#' ), '' ),
			)
		);
		wp_set_post_terms( $header, array( get_stylesheet() ), 'wp_theme' );
		wp_set_post_terms( $header, array( 'header' ), 'wp_template_part_area' );
		$s->on_finish( static fn () => wp_delete_post( $header, true ) );
		$plan = array();
		foreach ( array( 'en', 'ar' ) as $lang ) {
			// Another account's order, in that language.
			do_action( 'wpml_switch_language', $lang );
			$elsewhere = $owned->get_checkout_order_received_url();
			do_action( 'wpml_switch_language', 'en' );
			foreach ( array( 'chromium', 'webkit' ) as $engine ) {
				foreach ( array( 390, 1440 ) as $width ) {
					// The ended frames (cancelled, refunded, failed that can be paid, failed that cannot), made per case so
					// each is still in the guest's first minutes when the browser opens it.
					$closed = array();
					foreach ( array( 'cancelled', 'refunded', 'failed', 'unpayable' ) as $status ) {
						$closed[ $status ] = $make( CheckoutPayment::COD, 'unpayable' === $status ? 'failed' : $status );
						if ( 'unpayable' === $status ) {
							$closed[ $status ]->set_total( 0 );
							$closed[ $status ]->save();
						}
					}
					do_action( 'wpml_switch_language', $lang );
					$ended = array_map( static fn ( \WC_Order $o ): string => $o->get_checkout_order_received_url(), $closed );
					do_action( 'wpml_switch_language', 'en' );
					// A 37-character email, as long as the board's, to hold its label on one line at 390 (finding 15).
					$order = $make( CheckoutPayment::COD, 'processing', 0, 'nour.hassan.' . wp_rand( 100000000, 999999999 ) . '@example.invalid' );
					// A card payment still being confirmed, and a guest's order an hour later (the gate).
					$pending = $make( PayTabsProvider::ID, 'on-hold' );
					$gate = $make( CheckoutPayment::COD, 'processing' );
					$gate->set_date_created( time() - HOUR_IN_SECONDS );
					$gate->save();
					// The address WooCommerce builds in that language: WCML translates the endpoint (order-received-ar).
					do_action( 'wpml_switch_language', $lang );
					$urls = array_map( static fn ( \WC_Order $o ): string => $o->get_checkout_order_received_url(), array( $order, $pending, $gate ) );
					do_action( 'wpml_switch_language', 'en' );
					$plan['cases'][] = array( 'lang' => $lang, 'engine' => $engine, 'width' => $width, 'number' => $order->get_order_number(), 'url' => $urls[0], 'pending' => $urls[1], 'gate' => $urls[2], 'email' => $gate->get_billing_email(), 'gate_id' => $gate->get_order_number(), 'ended' => $ended, 'other' => $elsewhere );
				}
			}
		}
		$quiet = $make( CheckoutPayment::COD, 'processing' );
		$plan['quiet'] = array( 'width' => 1440, 'url' => $quiet->get_checkout_order_received_url() );
		// N-2: a guest's unpaid card order an hour later, passed through the gate with script, posts once.
		$unpaid = $make( PayTabsProvider::ID, 'pending' );
		$unpaid->set_date_created( time() - HOUR_IN_SECONDS );
		$unpaid->save();
		$plan['unpaid'] = array( 'width' => 1440, 'url' => $unpaid->get_checkout_order_received_url(), 'email' => $unpaid->get_billing_email() );
		// Finding 7: a guest's card order still to be paid, its pay page in English.
		$to_pay = $make( PayTabsProvider::ID, 'pending' );
		$plan['pay'] = array( 'width' => 1440, 'url' => $to_pay->get_checkout_payment_url(), 'id' => $to_pay->get_id(), 'key' => $to_pay->get_order_key() );
		$file = wp_tempnam( 't167-plan' );
		file_put_contents( $file, wp_json_encode( $plan ) );
		array_map( array( WindowCounter::class, 'forget' ), $loopback() );
		exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/order-received.cjs' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
		unlink( $file );
		foreach ( $out as $line ) {
			$s->note( $line );
		}
		// The accounts the browser created through the offer (Chromium at 1440) are removed with the rest.
		foreach ( $plan['cases'] as $case ) {
			$made = get_user_by( 'email', $case['email'] );
			if ( $made ) {
				$s->track_user( (int) $made->ID );
			}
		}
		$check( 0 === $code && in_array( '8 combinations passed', $out, true ), 'the browser: the boards measured at 390 and 1440, English and Arabic, Chromium and WebKit with touch' );
		$check( in_array( 'the gate at the limit as drawn', $out, true ), 'finding 2 the gate at the limit: said under the field, the email kept, Show order quiet' );
		$check( in_array( 'pay page language link stays on the order', $out, true ), 'finding 7 the language link on Pay for your order stays on that order\'s pay page' );

		return $ok;
	}
);
