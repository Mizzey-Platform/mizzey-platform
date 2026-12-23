<?php
/**
 * t191, every customer email (specs/077-emails-invoice-as-drawn, slice 6a; NOTF-01 to NOTF-04, NOTF-06, NOTF-08,
 * NOTF-12, NOTF-13, AUTH-05). The live half of the list of emails (tests/email-inventory.json): every email
 * WooCommerce has registered here is named in it and is on, off or unable to send as it says, and WordPress's letters
 * are answered by our own (A6-2). Then the sends: a note to an Arabic order holds no English (A6-3), a short and a long
 * note keep their link (A6-4), Order details for a paid and an unpaid order in both languages (A6-5), the subjects and
 * preview lines, and a subject written in the settings wins (A6-6), the code email with its plain text (A6-7), no
 * unsubscribe header on any of them (A6-8), the emails kept off (A6-10), and a mail program that throws or refuses while
 * an order is placed, paid, noted, shipped, refunded and cancelled (A6-11).
 *
 * The staff rows are named and their state is checked here; t192 sends them. Mails are caught at wp_mail's own short
 * circuit, so nothing leaves the machine. No setting is written. Every order, product and customer is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\EmailCode;
use MizzeySite\Emails\CodeEmail;
use MizzeySite\Emails\CodeMail;
use MizzeySite\Emails\HeldOffEmails;
use MizzeySite\Emails\LetterMail;
use MizzeySite\Emails\ShippedEmail;
use MizzeySite\Emails\Transport;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't191-every-customer-email', 'NOTF-01/02/03/04/06/08/12/13, AUTH-05: every customer email (specs/077 slice 6a)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$registry = WC()->mailer()->get_emails();
		$by_id    = array();
		foreach ( $registry as $email ) {
			if ( $email instanceof \WC_Email ) {
				$by_id[ (string) $email->id ] = $email;
			}
		}
		$code_email = $registry[ CodeMail::EMAIL ] ?? null;

		// Every mail stops here. The code email's plain part is drawn while its code is still held, as the send does.
		$mails = array();
		$all   = array();
		$plain = '';
		$trap  = static function ( $short, $atts ) use ( &$mails, &$all, &$plain, $code_email ) {
			$mails[] = $atts;
			$all[]   = $atts;
			if ( $code_email instanceof CodeEmail && str_contains( (string) $atts['message'], 'class="mz-code"' ) ) {
				$plain = $code_email->get_content_plain();
			}
			return true;
		};
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		// The records of a mail that was not sent, kept out of the site's own log files.
		$records = array();
		$logged  = static function ( $message, $level = '', $context = array() ) use ( &$records ) {
			if ( Transport::SOURCE !== ( $context['source'] ?? '' ) ) {
				return $message;
			}
			$records[] = (string) $message;
			return null;
		};
		add_filter( 'woocommerce_logger_log_message', $logged, 999, 3 );
		$mail_program = null; // 'throws' or 'refuses' in the last part.
		$broken       = static function ( $short ) use ( &$mail_program ) {
			if ( 'throws' === $mail_program ) {
				throw new \RuntimeException( 'refused t191-secret@example.test 493817 https://store.test/?key=t191' );
			}
			return 'refuses' === $mail_program ? false : $short;
		};
		add_filter( 'pre_wp_mail', $broken, 20 );
		$made     = array();
		$settings = array();
		$s->on_finish( static function () use ( $trap, $logged, $broken, &$made, &$settings ): void {
			foreach ( $settings as list( $email, $before, $enabled ) ) {
				$email->settings = $before;
				$email->enabled  = $enabled;
			}
			foreach ( array_reverse( $made ) as $object ) {
				$object->delete( true );
			}
			remove_filter( 'pre_wp_mail', $broken, 20 );
			remove_filter( 'pre_wp_mail', $trap, 10 );
			remove_filter( 'woocommerce_logger_log_message', $logged, 999 );
			delete_transient( 'mizzey_monitor_' . md5( 'integration|' . Transport::SOURCE ) );
		} );
		// A setting of one email for this run only: it lives on the object and is never saved.
		$set = static function ( \WC_Email $email, array $values ) use ( &$settings ): void {
			$settings[]      = array( $email, $email->settings, $email->enabled );
			$email->settings = array_merge( (array) $email->settings, $values );
			$email->enabled  = $values['enabled'] ?? $email->enabled;
		};

		// A6-2: the list against what this site really has.
		$list    = json_decode( (string) file_get_contents( __DIR__ . '/../email-inventory.json' ), true );
		$rows    = (array) ( $list['emails'] ?? array() );
		$named   = array();
		$wrong   = array();
		$letters = 0;
		$ours    = static function ( string $hook ): bool {
			foreach ( (array) ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() ) as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && LetterMail::class === $callback['function'][0] ) {
						return true;
					}
				}
			}
			return false;
		};
		$person = array( 'ID' => 0, 'user_email' => 't191@example.test', 'user_login' => 't191' );
		foreach ( $rows as $row ) {
			foreach ( isset( $row['sender'][0] ) ? $row['sender'] : array( $row['sender'] ) as $sender ) {
				if ( 'admin_report_export_download' === ( $sender['wc_email'] ?? '' ) ) {
					continue; // WooCommerce makes it only when a report is ready and never lists it, so it has no switch (t192 sends it).
				}
				if ( isset( $sender['wc_email'] ) ) {
					$id           = $sender['wc_email'];
					$named[ $id ] = true;
					$on           = isset( $by_id[ $id ] ) && $by_id[ $id ]->is_enabled();
					if ( ( 'on' === $row['state'] ) !== $on ) {
						$wrong[] = "{$row['id']} {$id} is " . ( $on ? 'on' : ( isset( $by_id[ $id ] ) ? 'off' : 'not registered' ) ) . ", the list says {$row['state']}";
					}
				} elseif ( isset( $sender['feature'] ) && class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
					if ( \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( $sender['feature'] ) ) {
						$wrong[] = "{$row['id']} the feature {$sender['feature']} is on";
					}
				} elseif ( isset( $sender['wordpress'] ) && 'staff' !== $row['audience'] ) {
					++$letters;
					$sends = ! isset( $sender['switch'] ) || (bool) apply_filters( $sender['switch'], true, 'wp_send_new_user_notification_to_user' === $sender['switch'] ? new \WP_User() : $person, $person );
					if ( ! $sends || ! $ours( $sender['wordpress'] ) ) {
						$wrong[] = "{$row['id']} {$sender['wordpress']} is " . ( $sends ? 'not answered by our letter' : 'switched off' );
					}
				}
			}
		}
		$missed = array_values( array_diff( array_keys( $by_id ), array_keys( $named ) ) );
		$check( count( $by_id ) > 15 && array() === $missed, 'A6-2 every email registered in WooCommerce here is in the list (' . count( $by_id ) . ' registered; missing: ' . ( implode( ', ', $missed ) ?: 'none' ) . ')' );
		$check( $letters > 5 && array() === $wrong, "A6-2 every row is in the state the list gives, and WordPress's {$letters} letters are ours (" . ( implode( '; ', $wrong ) ?: 'all right' ) . ')' );

		$product = new \WC_Product_Simple();
		$product->set_name( 't191 Peach Perfect Creatine' );
		$product->set_regular_price( '1000' );
		$product->set_status( 'publish' );
		$product->save();
		$made[]    = $product;
		$order_for = static function ( string $payment, string $language ) use ( $product, &$made ): \WC_Order {
			$order = wc_create_order();
			$order->add_product( $product, 2 );
			$place = array( 'first_name' => 'Mariam', 'last_name' => 'Hassan', 'address_1' => '12 Nile Street', 'city' => 'Sheikh Zayed', 'state' => 'EGGZ', 'country' => 'EG' );
			$order->set_address( $place + array( 'email' => 't191@example.test', 'phone' => '+201000000000' ), 'billing' );
			$order->set_address( $place, 'shipping' );
			$order->set_payment_method( $payment );
			$order->set_payment_method_title( 'cod' === $payment ? 'Cash on delivery' : 'Card' );
			$order->update_meta_data( 'wpml_language', $language );
			$order->calculate_totals();
			$order->save();
			$made[] = $order;
			return $order;
		};
		$to       = static fn ( array $mail ): string => implode( ',', (array) ( $mail['to'] ?? '' ) );
		$sent_for = static function ( callable $move, string $address = 't191@example.test' ) use ( &$mails, $to ): array {
			$mails = array();
			$move();
			return array_values( array_filter( $mails, static fn ( array $mail ): bool => str_contains( $to( $mail ), $address ) ) );
		};
		$html    = static fn ( array $sent ): string => (string) ( $sent[0]['message'] ?? '' );
		$subject = static fn ( array $sent ): string => (string) ( $sent[0]['subject'] ?? '' );
		$text    = static fn ( string $mail ): string => (string) preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $mail ), ENT_QUOTES ) );
		$preview = static fn ( array $sent ): string => preg_match( '~<div class="mz-pre"[^>]*>(.*?)</div>~s', $html( $sent ), $m ) ? trim( (string) preg_replace( '/[\x{34F}\x{200C}\x{A0}\s]+/u', ' ', html_entity_decode( $m[1], ENT_QUOTES ) ) ) : '';
		// The words the list gives for one email: its subject and its preview line, in a language.
		$words = static function ( string $id, string $case, string $language, string $number = '' ) use ( $rows ): array {
			foreach ( $rows as $row ) {
				foreach ( $row['id'] === $id ? (array) ( $row['draw'] ?? array() ) : array() as $draw ) {
					if ( $case === $draw['case'] ) {
						return array( str_replace( '{n}', $number, (string) ( $draw['subject'][ $language ] ?? '' ) ), (string) ( $draw['preview'][ $language ] ?? '' ) );
					}
				}
			}
			return array( "no case {$id} {$case}", '' );
		};
		$card = \MizzeySite\Payments\PayTabs\PayTabsProvider::ID;

		// A6-3, A6-4: the note, in the order's language, with its link.
		$note_ar = 'حدّثنا عنوان التوصيل كما طلبت.';
		$order   = $order_for( 'cod', 'ar' );
		$sent    = $sent_for( static fn () => $order->add_order_note( $note_ar, 1 ) );
		$body    = $text( $html( $sent ) );
		$english = array_values( array_filter( array( 'Pay in cash when your order arrives', 'Delivery', 'District or neighbourhood', 'Type of place', 'A note about your order' ), static fn ( string $phrase ): bool => str_contains( $html( $sent ), $phrase ) ) );
		$check( 1 === count( $sent ) && str_contains( $html( $sent ), 'dir="rtl"' ) && str_contains( $body, $note_ar ) && array() === $english, 'A6-3 a note to an Arabic order is one Arabic email with no English part (' . count( $sent ) . '; English: ' . ( implode( ', ', $english ) ?: 'none' ) . ')' );
		$check( $words( 'C12', 'Note', 'ar', (string) $order->get_order_number() )[0] === $subject( $sent ) && $note_ar === $preview( $sent ), 'A6-6 its subject is the Arabic one of the list, and its preview is the note\'s first words (' . $subject( $sent ) . ')' );
		$order = $order_for( 'cod', 'en' );
		$sent  = $sent_for( static fn () => $order->add_order_note( 'We updated your delivery address as you asked.', 1 ) );
		$check( 1 === count( $sent ) && 'A note about order ' . $order->get_order_number() === $subject( $sent ) && 'We updated your delivery address as you asked.' === $preview( $sent ), 'A6-4, A6-6 a one line note: subject, preview and one email (' . $subject( $sent ) . ')' );
		$link = home_url( '/?t191=help' );
		$long = trim( str_repeat( 'Your parcel is packed and waits for the courier. ', 13 ) ) . "\n\nRead more: {$link}";
		$sent = $sent_for( static fn () => $order->add_order_note( $long, 1 ) );
		$check( mb_strlen( $long ) > 600 && 1 === count( $sent ) && 13 === substr_count( $text( (string) preg_replace( '~<div class="mz-pre".*?</div>~s', '', $html( $sent ) ) ), 'Your parcel is packed' ) && str_contains( $html( $sent ), 'href="' . esc_url( $link ) . '"' ), 'A6-4 a note of ' . mb_strlen( $long ) . ' characters arrives whole, and its web address is a link' );
		$check( str_starts_with( $preview( $sent ), 'Your parcel is packed' ) && mb_strlen( $preview( $sent ) ) < 200, 'A6-4 the preview is the start of the long note (' . mb_strlen( $preview( $sent ) ) . ' characters)' );
		$sent = $sent_for( static fn () => $order->add_order_note( 't191 private', 0 ) );
		$check( array() === $sent, 'a private note sends the customer nothing' );

		// A6-5: Order details, from the staff order action, paid and to be paid. The order page is for a customer with an
		// account, so the paid orders have one.
		$member = wp_insert_user( array( 'user_login' => 't191-member-' . wp_generate_password( 6, false ), 'user_email' => 't191-member@example.test', 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
		$check( ! is_wp_error( $member ), 'the customer for the paid orders was created' );
		if ( is_wp_error( $member ) ) {
			return false;
		}
		$s->track_user( (int) $member );
		foreach ( array( 'en', 'ar' ) as $language ) {
			$paid = $order_for( $card, $language );
			$paid->set_customer_id( (int) $member );
			$paid->payment_complete( "t191-paid-{$language}" );
			$sent = $sent_for( static fn () => WC()->mailer()->customer_invoice( wc_get_order( $paid->get_id() ) ) );
			$want = $words( 'C13', 'Order details', $language, (string) $paid->get_order_number() );
			$check( 1 === count( $sent ) && str_contains( $html( $sent ), 'class="mz-card"' ) && str_contains( $html( $sent ), 'ar' === $language ? 'dir="rtl"' : 'dir="ltr"' ) && ! str_contains( $html( $sent ), 'order-pay' ), "A6-5 {$language}: Order details of a paid order is one drawn email with no pay link (" . count( $sent ) . ')' );
			preg_match_all( '/href="([^"]*view-order[^"]*)"/', $html( $sent ), $view );
			$check( count( $view[1] ) > 0 && array() === array_filter( $view[1], static fn ( string $href ): bool => ! str_contains( $href, (string) $paid->get_id() ) ), "A6-5 {$language}: it links to the order's own page (" . count( $view[1] ) . ' links)' );
			$check( $want === array( $subject( $sent ), $preview( $sent ) ), "A6-6 {$language}: subject and preview as the list gives them (" . $subject( $sent ) . ')' );
			$unpaid = $order_for( $card, $language );
			$sent   = $sent_for( static fn () => WC()->mailer()->customer_invoice( wc_get_order( $unpaid->get_id() ) ) );
			preg_match_all( '/href="([^"]*order-pay[^"]*)"/', $html( $sent ), $pay );
			$query = static fn ( string $url ): string => (string) wp_parse_url( html_entity_decode( $url ), PHP_URL_QUERY );
			$own   = array_filter( $pay[1], static fn ( string $href ): bool => str_contains( $href, (string) $unpaid->get_id() ) && str_contains( $query( $href ), 'key=' . $unpaid->get_order_key() ) );
			$check( 1 === count( $sent ) && count( $pay[1] ) > 0 && count( $own ) === count( $pay[1] ), "A6-5 {$language}: an order waiting for payment has its button, to its own pay page only (" . count( $pay[1] ) . ' links)' );
			$check( 'en' !== $language || str_contains( $text( $html( $sent ) ), 'Pay for this order' ), "A6-5 {$language}: the button says so" );
		}

		// A6-6: the subjects the order emails go out with, and a subject written in the settings wins.
		$processing = $by_id['customer_processing_order'] ?? null;
		foreach ( array( 'en', 'ar' ) as $language ) {
			$order = $order_for( 'cod', $language );
			$sent  = $sent_for( static fn () => $order->update_status( 'processing' ) );
			$check( 1 === count( $sent ) && $words( 'C1', 'Order confirmed', $language, (string) $order->get_order_number() )[0] === $subject( $sent ), "A6-6 {$language}: Order confirmed has its subject (" . $subject( $sent ) . ')' );
			$sent = $sent_for( static fn () => wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => (string) $order->get_total(), 'reason' => 't191' ) ) );
			$check( 1 === count( $sent ) && $words( 'C11', 'Cash order cancelled', $language, (string) $order->get_order_number() )[0] === $subject( $sent ), "A6-6 {$language}: a cash order called off before delivery is called cancelled, never refunded (" . $subject( $sent ) . ')' );
			$order = $order_for( $card, $language );
			$order->payment_complete( "t191-refund-{$language}" );
			$sent = $sent_for( static fn () => wc_create_refund( array( 'order_id' => $order->get_id(), 'amount' => (string) $order->get_total(), 'reason' => 't191' ) ) );
			$check( 1 === count( $sent ) && $words( 'C8', 'Refund, whole order', $language, (string) $order->get_order_number() )[0] === $subject( $sent ), "A6-6 {$language}: a refunded card order has its subject (" . $subject( $sent ) . ')' );
		}
		if ( $processing instanceof \WC_Email ) {
			// Read as WordPress would after staff saved it; nothing is stored.
			$option  = 'option_' . $processing->get_option_key();
			$default = "default_{$option}";
			$saved   = static fn ( mixed $value ): array => array( 'subject' => 'Our own words, {order_number}' ) + ( is_array( $value ) ? $value : array() );
			$set( $processing, array( 'subject' => 'Our own words, {order_number}' ) );
			add_filter( $option, $saved );
			add_filter( $default, $saved );
			$order = $order_for( 'cod', 'en' );
			$sent  = $sent_for( static fn () => $order->update_status( 'processing' ) );
			remove_filter( $option, $saved );
			remove_filter( $default, $saved );
			$check( 'Our own words, ' . $order->get_order_number() === $subject( $sent ), 'A6-6 a subject written in the settings wins (' . $subject( $sent ) . ')' );
			list( $values, $enabled ) = array( $settings[ count( $settings ) - 1 ][1], $settings[ count( $settings ) - 1 ][2] );
			$processing->settings     = $values;
			$processing->enabled      = $enabled;
		}

		// A6-6: staff whose profile is Arabic work on English orders, every status, the note and the order details in one
		// request: each email keeps this store's English subject, never WooCommerce's own.
		$worker = wp_insert_user( array( 'user_login' => 't191-staff-' . wp_generate_password( 6, false ), 'user_email' => 't191-staff@example.test', 'user_pass' => wp_generate_password( 24 ), 'role' => 'shop_manager', 'locale' => 'ar' ) );
		$check( ! is_wp_error( $worker ), 'the staff member with an Arabic profile was created' );
		if ( ! is_wp_error( $worker ) ) {
			$s->track_user( (int) $worker );
			$before = get_current_user_id();
			wp_set_current_user( (int) $worker );
			switch_to_user_locale( (int) $worker );
			foreach ( $by_id as $email ) {
				$email->get_subject(); // The settings screen and WooCommerce's own checks do this: the Arabic default is now in memory.
			}
			$cash  = $order_for( 'cod', 'en' );
			$held  = $order_for( $card, 'en' );
			$lost  = $order_for( $card, 'en' );
			$paid  = $order_for( $card, 'en' );
			$moves = array(
				array( 'C1', 'Order confirmed', $cash, static fn () => $cash->update_status( 'processing' ) ),
				array( 'C12', 'Note', $cash, static fn () => $cash->add_order_note( 'We updated your delivery address.', 1 ) ),
				array( 'C13', 'Order details', $cash, static fn () => WC()->mailer()->customer_invoice( wc_get_order( $cash->get_id() ) ) ),
				array( 'C2', 'Order received', $held, static fn () => $held->update_status( 'on-hold' ) ),
				array( 'C3', 'Payment failed', $lost, static fn () => $lost->update_status( 'failed' ) ),
				array( 'C1', 'Order confirmed', $paid, static fn () => $paid->payment_complete( 't191-staff' ) ),
				// The steps before Delivered, which a cash order reaches only once its money is recorded. Neither is in the list of subjects here.
				array( '', 'Preparing', $paid, static fn () => $paid->update_status( 'preparing' ) ),
				array( '', 'Shipped', $paid, static fn () => $paid->update_status( 'shipped' ) ),
				array( 'C6', 'Delivered', $paid, static fn () => $paid->update_status( 'completed' ) ),
				array( 'C8', 'Refund, whole order', $paid, static fn () => wc_create_refund( array( 'order_id' => $paid->get_id(), 'amount' => (string) $paid->get_total(), 'reason' => 't191' ) ) ),
			);
			foreach ( $moves as list( $id, $case, $order, $move ) ) {
				$sent = $sent_for( $move );
				if ( '' === $id ) {
					continue;
				}
				$want = $words( $id, $case, 'en', (string) $order->get_order_number() )[0];
				$check( 1 === count( $sent ) && $want === $subject( $sent ) && str_contains( $html( $sent ), 'dir="ltr"' ), "A6-6 Arabic staff, English order: {$case} keeps its subject (" . $subject( $sent ) . ')' );
			}
			restore_previous_locale();
			wp_set_current_user( $before );
		}

		// A6-7: the code email, HTML and plain text, for both purposes in both languages.
		$says = array( 'en' => 'Your verification code is:', 'ar' => 'رمز التحقق هو:' );
		foreach ( array( 'registration' => array( 'C15', 'Code, new account' ), 'email_change' => array( 'C16', 'Code, new email address' ) ) as $purpose => list( $id, $case ) ) {
			foreach ( $says as $language => $sentence ) {
				$code  = (string) wp_rand( 100000, 999999 );
				$plain = '';
				$sent  = $sent_for( static fn () => do_action( EmailCode::ACTION, 't191-code@example.test', $code, $purpose, $language ), 't191-code@example.test' );
				$heads = implode( "\n", (array) ( $sent[0]['headers'] ?? array() ) );
				$check( 1 === count( $sent ) && str_contains( $html( $sent ), $sentence ) && 1 === substr_count( $html( $sent ), $code ) && str_contains( $plain, $sentence . "\n\n" . $code . "\n" ), "A6-7 {$purpose} {$language}: the code follows its sentence once in the HTML, and on its own line in the plain text" );
				$check( 'multipart' === $code_email->get_email_type() && ! str_contains( $subject( $sent ) . $heads . $preview( $sent ), $code ) && $words( $id, $case, $language ) === array( $subject( $sent ), $preview( $sent ) ), "A6-7 {$purpose} {$language}: the code is in neither the subject, the headers nor the preview (" . $subject( $sent ) . ')' );
			}
		}

		// A6-10: the emails kept off send nothing, even with their settings switched on.
		$order = $order_for( 'cod', 'en' );
		foreach ( HeldOffEmails::IDS as $id ) {
			$email = $by_id[ $id ] ?? null;
			if ( ! $email instanceof \WC_Email ) {
				$check( false, "A6-10 {$id} is registered, so its switch can be tried" );
				continue;
			}
			$set( $email, array( 'enabled' => 'yes' ) );
			$mails = array();
			if ( 'customer_verify_email' === $id ) {
				$user = wp_insert_user( array( 'user_login' => 't191-verify-' . wp_generate_password( 6, false ), 'user_email' => 't191-verify@example.test', 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
				if ( is_wp_error( $user ) ) {
					$check( false, 'the customer for the address check was created' );
					continue;
				}
				$s->track_user( (int) $user );
				$mails = array();
				do_action( 'woocommerce_customer_verify_email_notification', (int) $user, home_url( '/?t191=verify' ) );
			} elseif ( str_starts_with( $id, 'customer_pos_' ) ) {
				$email->trigger( $order->get_id(), $id );
			} else {
				$email->trigger( $order->get_id(), $order );
			}
			$check( ! $email->is_enabled() && array() === $mails, "A6-10 {$id} switched on in its settings stays off and sends nothing (" . count( $mails ) . ')' );
		}

		// A6-8: none of the mails caught so far offers to unsubscribe (Stay in touch does: t119, t175).
		$lists = array_filter( $all, static fn ( array $mail ): bool => false !== stripos( implode( "\n", (array) ( $mail['headers'] ?? '' ) ), 'List-Unsubscribe' ) );
		$check( count( $all ) > 20 && array() === $lists, 'A6-8 no unsubscribe header on any of the ' . count( $all ) . ' mails' );

		// A6-11: the mail program throws, then refuses: everything that sends an email still finishes.
		$shipped = $by_id['mizzey_customer_shipped'] ?? null;
		foreach ( array( 'throws', 'refuses' ) as $how ) {
			$records = array();
			$steps   = array();
			$attempt = static function ( string $step, callable $work, callable $done ) use ( &$steps, &$mails, &$mail_program, $how ): void {
				$mails        = array();
				$mail_program = $how;
				try {
					$work();
					$steps[ $step ] = array( $done(), count( $mails ) );
				} catch ( \Throwable $why ) {
					$steps[ $step ] = array( false, get_class( $why ) );
				} finally {
					$mail_program = null;
				}
			};
			$fresh = static fn ( \WC_Order $order ): \WC_Order => wc_get_order( $order->get_id() );
			$cash  = $order_for( 'cod', 'en' );
			$attempt( 'placed', static fn () => $cash->update_status( 'processing' ), static fn (): bool => 'processing' === $fresh( $cash )->get_status() );
			$note = 0;
			$attempt( 'noted', static function () use ( $cash, $fresh, &$note ): void { $note = $fresh( $cash )->add_order_note( 't191 note', 1 ); }, static function () use ( &$note ): bool { return $note > 0 && null !== wc_get_order_note( $note ); } );
			$paid = $order_for( $card, 'en' );
			$attempt( 'paid', static fn () => $paid->payment_complete( "t191-{$how}" ), static fn (): bool => $fresh( $paid )->is_paid() );
			$attempt( 'shipped', static function () use ( $paid, $fresh ): void {
				$fresh( $paid )->update_status( 'preparing' );
				$fresh( $paid )->update_status( 'shipped' );
			}, static fn (): bool => 'shipped' === $fresh( $paid )->get_status() );
			$attempt( 'the shipped email itself', static fn () => $shipped instanceof ShippedEmail ? $shipped->trigger( $fresh( $paid ) ) : null, static fn (): bool => $shipped instanceof ShippedEmail );
			$attempt( 'refunded', static fn () => wc_create_refund( array( 'order_id' => $paid->get_id(), 'amount' => (string) $paid->get_total(), 'reason' => 't191' ) ), static fn (): bool => 'refunded' === $fresh( $paid )->get_status() );
			$attempt( 'cancelled', static fn () => $fresh( $cash )->update_status( 'cancelled' ), static fn (): bool => 'cancelled' === $fresh( $cash )->get_status() );
			$stopped = array_keys( array_filter( $steps, static fn ( array $step ): bool => true !== $step[0] ) );
			$tried   = array_sum( array_map( static fn ( array $step ): int => (int) $step[1], $steps ) );
			$check( 7 === count( $steps ) && array() === $stopped && $tried >= 6, "A6-11 the mail program {$how}: placed, noted, paid, shipped, refunded and cancelled all finish ({$tried} mails tried; stopped: " . ( implode( ', ', $stopped ) ?: 'none' ) . ')' );
			if ( 'throws' === $how ) {
				$told = implode( "\n", $records );
				$check( count( $records ) >= 6 && ! str_contains( $told, 't191-secret' ) && ! str_contains( $told, '493817' ) && ! str_contains( $told, 'store.test' ), 'A6-11 each failure is recorded, without the address, the code or the link (' . count( $records ) . ' records)' );
			}
		}

		return $ok;
	}
);
