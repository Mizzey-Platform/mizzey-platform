<?php
/**
 * t192, every staff email WordPress and WooCommerce send (specs/077-emails-invoice-as-drawn, slice 6b; NOTF-05, NOTF-13).
 * A new, a failed and a cancelled order, low stock, out of stock, a backorder, a review waiting, a new account and a
 * confirmed data request each reach an English and an Arabic staff account in that person's language, once each, on the
 * staff frame (A6-9). A shopper's confirmed address on the list gets nothing; an account that never confirmed its
 * address stops no notice, and its address gets each one in the store's language. A changed password and a published review tell
 * nobody (A6-10). A mail program that throws or refuses stops none of the events (A6-11).
 *
 * The emails of the ERP, the store limits and the email test are sent by t169, t170, t190 and t85. Mails are caught at
 * wp_mail's own short circuit, so nothing leaves the machine, and the options read here are answered by filters: no
 * setting is written. Every order, product, review, request and account is removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\VerificationOnRegistration;
use MizzeySite\Emails\StaffMail;
use MizzeySite\Emails\Transport;

require_once __DIR__ . '/_bootstrap.php';

run(
	new Scenario( 't192-every-staff-email', 'NOTF-05/13: every staff email of WordPress and WooCommerce (specs/077 slice 6b)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag    = 't192' . strtolower( wp_generate_password( 6, false ) );
		$person = static function ( string $name, string $role, string $locale ) use ( $s, $tag ): \WP_User {
			$id = (int) wp_insert_user( array( 'user_login' => "{$tag}{$name}", 'user_pass' => wp_generate_password( 24 ), 'user_email' => "{$tag}{$name}@example.test", 'role' => $role, 'locale' => $locale ) );
			$s->track_user( $id );
			return new \WP_User( $id );
		};

		$mails        = array();
		$mail_program = null; // 'throws' or 'refuses' in the last part.
		$trap         = static function ( $short, $atts ) use ( &$mails, &$mail_program ) {
			$mails[] = $atts;
			if ( 'throws' === $mail_program ) {
				throw new \RuntimeException( 'refused' );
			}
			return 'refuses' !== $mail_program;
		};
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$quiet = static fn ( $message, $level = '', $context = array() ) => Transport::SOURCE === ( $context['source'] ?? '' ) ? null : $message;
		add_filter( 'woocommerce_logger_log_message', $quiet, 999, 3 );
		$s->on_finish( static function () use ( $trap, $quiet ): void {
			remove_filter( 'pre_wp_mail', $trap, 10 );
			remove_filter( 'woocommerce_logger_log_message', $quiet, 999 );
			delete_transient( 'mizzey_monitor_' . md5( 'integration|' . Transport::SOURCE ) );
		} );

		$en      = $person( 'en', 'shop_manager', 'en_US' );
		$ar      = $person( 'ar', 'shop_manager', 'ar' );
		$shopper = $person( 'buyer', 'customer', 'ar' );
		VerificationOnRegistration::markVerified( $shopper->ID );
		$default  = StaffMail::language( null );
		$stranger = $person( 'claimed', 'customer', 'ar' === $default ? 'en_US' : 'ar' ); // Made by somebody else for a notice address, and never confirmed.
		$check( VerificationOnRegistration::verified( $shopper->ID ) && ! VerificationOnRegistration::verified( $stranger->ID ), 'A6-9 the shopper confirmed the address, the stranger did not' );
		$list    = implode( ',', array( $en->user_email, $ar->user_email, $shopper->user_email, $stranger->user_email ) );
		$answers = array();
		$answer  = static function ( string $hook, $value ) use ( &$answers ): void {
			$filter    = static fn () => $value;
			$answers[] = array( $hook, $filter );
			add_filter( $hook, $filter, 50 );
		};
		$s->on_finish( static function () use ( &$answers ): void {
			foreach ( $answers as list( $hook, $filter ) ) {
				remove_filter( $hook, $filter, 50 );
			}
		} );
		// The saved lists, as WooCommerce holds them on each email: its multilingual side goes through the new order's one
		// by one, so a filter that always answered the whole list would send each person's email to everyone.
		$listed = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( in_array( $email->id, array( 'new_order', 'cancelled_order', 'failed_order' ), true ) ) {
				$listed[] = array( $email, $email->recipient );
			}
		}
		$s->on_finish( static function () use ( &$listed ): void {
			foreach ( $listed as list( $email, $was ) ) {
				$email->recipient = $was;
			}
		} );
		foreach ( array( 'low_stock', 'no_stock', 'backorder' ) as $id ) {
			$answer( "pre_option_woocommerce_notify_{$id}", 'yes' );
		}
		$answer( 'pre_option_woocommerce_stock_email_recipient', $list );
		$answer( 'pre_option_moderation_notify', '1' );
		$answer( 'pre_option_comments_notify', '1' );
		$answer( 'comment_moderation_recipients', explode( ',', $list ) );
		$answer( 'pre_option_admin_email', $ar->user_email );
		WC()->mailer();

		// The mails one event sent to this run's own people, by address.
		$sent = static function ( callable $event ) use ( &$mails, $tag, &$listed, $list ): array {
			$mails = array();
			foreach ( $listed as list( $email ) ) {
				$email->recipient = $list;
			}
			$event();
			$found = array();
			foreach ( $mails as $mail ) {
				foreach ( (array) $mail['to'] as $to ) {
					foreach ( array_map( 'trim', explode( ',', (string) $to ) ) as $address ) {
						if ( 0 === strpos( $address, $tag ) ) {
							$found[ $address ][] = $mail;
						}
					}
				}
			}
			return $found;
		};
		// One mail, on the staff frame, in the person's language, with this word in it and in no header of another kind.
		$right = static function ( array $found, \WP_User $to, string $language, string $subject ): bool {
			$mail = $found[ $to->user_email ][0] ?? array();
			$html = (string) ( $mail['message'] ?? '' );
			return 1 === count( $found[ $to->user_email ] ?? array() )
				&& false !== strpos( (string) $mail['subject'], $subject )
				&& false !== strpos( $html, 'class="mz-strip"' )
				&& 1 === preg_match( '/<html[^>]*lang="' . $language . '/', $html )
				&& false !== stripos( implode( "\n", (array) $mail['headers'] ), 'text/html' );
		};
		$both = static function ( array $found, string $line, string $english, string $arabic ) use ( $check, $right, $en, $ar, $shopper, $stranger, $default ): void {
			$subjects = implode( ' | ', array_map( static fn ( array $mails ): string => count( $mails ) . ' ' . $mails[0]['subject'], $found ) );
			$check( $right( $found, $en, 'en', $english ) && $right( $found, $ar, 'ar', $arabic ), "A6-9 {$line}: each person once, in their language ({$subjects})" );
			$check( ! isset( $found[ $shopper->user_email ] ), "A6-9 {$line}: the shopper's confirmed address on the list gets nothing" );
			$check( $right( $found, $stranger, $default, 'ar' === $default ? $arabic : $english ), "A6-9 {$line}: an address somebody else made an account for still gets it, in the store's language" );
		};

		$product = $s->simple_product( "{$tag} Peach Perfect Creatine", '1000', null );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 50 );
		$product->save();
		$order_for = static function () use ( $s, $product ): \WC_Order {
			$order = wc_create_order(); // Pending: the test itself moves it, so its email is caught there.
			$s->track_order( $order->get_id() );
			$order->add_product( $product, 2 );
			$order->calculate_totals();
			$order->set_billing_first_name( 'Mariam' );
			$order->set_billing_last_name( 'Hassan' );
			$order->set_billing_email( 't192@example.test' );
			$order->set_payment_method( 'cod' );
			$order->save();
			return $order;
		};

		// ---- Orders ---------------------------------------------------------------------------------------------
		$order  = $order_for();
		$number = (string) $order->get_order_number();
		$both( $sent( static fn () => $order->update_status( 'processing' ) ), 'a new order', $number, $number );
		$both( $sent( static fn () => $order->update_status( 'cancelled' ) ), 'an order cancelled', $number, $number );
		$failed = $order_for();
		$number = (string) $failed->get_order_number();
		$both( $sent( static fn () => $failed->update_status( 'failed' ) ), 'an order whose payment failed', $number, $number );

		// ---- Stock ----------------------------------------------------------------------------------------------
		$name = $product->get_name();
		$left = static fn ( \WC_Product $of ): string => number_format( (int) wc_get_product( $of->get_id() )->get_stock_quantity() );
		$both( $sent( static fn () => do_action( 'woocommerce_low_stock', $product ) ), 'low stock', "Low stock: {$name}, {$left( $product )} left", "مخزون منخفض: {$name}، المتبقي {$left( $product )}" );
		// A product with an Arabic translation: the number is the product's own in both languages.
		$pair = $s->simple_product( "{$tag} Lamp", '500', null );
		$pair->set_manage_stock( true );
		$pair->set_stock_quantity( 3 );
		$pair->save();
		do_action( 'wpml_switch_language', 'ar' );
		$arabic_id = (int) wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => "{$tag} مصباح" ) );
		do_action( 'wpml_switch_language', 'en' );
		$s->track_post( $arabic_id );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $arabic_id, 'element_type' => 'post_product', 'trid' => (int) apply_filters( 'wpml_element_trid', null, $pair->get_id(), 'post_product' ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$both( $sent( static fn () => do_action( 'woocommerce_low_stock', wc_get_product( $pair->get_id() ) ) ), 'low stock of a translated product', "Low stock: {$tag} Lamp, 3 left", "مخزون منخفض: {$tag} مصباح، المتبقي 3" );
		$both( $sent( static fn () => do_action( 'woocommerce_no_stock', $product ) ), 'out of stock', $name, $name );
		$both( $sent( static fn () => do_action( 'woocommerce_product_on_backorder', array( 'product' => $product, 'order_id' => $order->get_id(), 'quantity' => 2 ) ) ), 'a backorder', $name, $name );

		// ---- A review -------------------------------------------------------------------------------------------
		$review = static fn ( int $approved ): int => (int) wp_insert_comment( array( 'comment_post_ID' => $product->get_id(), 'comment_type' => 'review', 'comment_author' => 'Mariam', 'comment_author_email' => 't192@example.test', 'comment_content' => "{$tag} It came quickly <b>and</b> weighs <5 kg", 'comment_approved' => $approved ) );
		$held   = $review( 0 );
		$found  = $sent( static fn () => wp_notify_moderator( $held ) );
		$both( $found, 'a review waiting', "A review is waiting for approval: {$name}", "تقييم بانتظار الموافقة: {$name}" );
		$html = (string) ( $found[ $en->user_email ][0]['message'] ?? '' );
		$check( false === strpos( $html, '<b>and' ) && false !== strpos( $html, 'weighs' ), 'A6-9 the reviewer\'s words are text, not markup' );
		wp_update_post( array( 'ID' => $product->get_id(), 'post_author' => $en->ID ) ); // WordPress would tell this author.
		$public = $review( 1 );
		$check( array() === $sent( static fn () => wp_notify_postauthor( $public ) ), 'A6-10 a review already published tells nobody' );

		// ---- Accounts and requests, sent to the site's address: the Arabic account here ---------------------------
		$found = $sent( static fn () => wp_new_user_notification( $shopper->ID, null, 'admin' ) );
		$check( array( $ar->user_email ) === array_keys( $found ) && $right( $found, $ar, 'ar', "تم إنشاء حساب جديد: {$shopper->user_login}" ), 'A6-9 a new account is told to the site\'s address, in its language' );
		$request = wp_create_user_request( $shopper->user_email, 'export_personal_data', array(), 'confirmed' );
		if ( is_int( $request ) ) {
			$s->on_finish( static function () use ( $request ): void {
				wp_delete_post( $request, true );
			} );
		}
		$found = $sent( static fn () => _wp_privacy_send_request_confirmation_notification( (int) $request ) );
		$check( array( $ar->user_email ) === array_keys( $found ) && $right( $found, $ar, 'ar', 'أكّد أحد العملاء طلبًا يخص بياناته الشخصية' ), 'A6-9 a confirmed data request is told to the site\'s address, in its language' );
		$check( false === has_action( 'after_password_reset', 'wp_password_change_notification' ) && array() === $sent( static fn () => wp_password_change_notification( $shopper ) ), 'A6-10 a changed password tells no staff' );

		// ---- A report, sent to whoever asked for it ----------------------------------------------------------------
		$report = static function ( \WP_User $to ) use ( $sent ): array {
			return $sent( static fn () => ( new \Automattic\WooCommerce\Admin\ReportCSVEmail() )->trigger( $to->ID, 'orders', home_url( '/report.csv' ) ) );
		};
		$check( $right( $report( $en ), $en, 'en', 'Your report is ready to download: ' ) && $right( $report( $ar ), $ar, 'ar', 'تقريرك جاهز للتنزيل: ' ), 'A6-9 a report ready is told to the person who asked for it, in their language' );

		// ---- Several orders in one request, by staff whose profile is Arabic ---------------------------------------
		$before = get_current_user_id();
		wp_set_current_user( $ar->ID );
		switch_to_user_locale( $ar->ID );
		$months = array( 'en' => array(), 'ar' => array() );
		foreach ( array( 'en', 'ar', 'en', 'ar' ) as $language ) {
			$one = $order_for();
			$one->update_meta_data( 'wpml_language', $language );
			$one->save();
			$mails = array();
			$one->update_status( 'processing' );
			$one->update_status( 'cancelled' );
			WC()->mailer()->customer_invoice( wc_get_order( $one->get_id() ) );
			$words = '';
			foreach ( $mails as $mail ) {
				$words .= 't192@example.test' === $mail['to'] ? $mail['subject'] . ' ' . wp_strip_all_tags( (string) preg_replace( '~<(style|title)\b.*?</\1>~s', '', $mail['message'] ) ) : '';
			}
			$months[ $language ][] = array( 1 === preg_match( '/\b(January|February|March|April|May|June|July|August|September|October|November|December)\b/', $words ), 1 === preg_match( '/(يناير|فبراير|مارس|أبريل|مايو|يونيو|يوليو|أغسطس|سبتمبر|أكتوبر|نوفمبر|ديسمبر)/u', $words ) );
		}
		restore_previous_locale();
		wp_set_current_user( $before );
		$check( array( array( true, false ), array( true, false ) ) === $months['en'] && array( array( false, true ), array( false, true ) ) === $months['ar'], 'A6-6 English and Arabic orders in one request: each customer reads the month in their own language (' . wp_json_encode( $months ) . ')' );

		// ---- A mail program that fails ----------------------------------------------------------------------------
		foreach ( array( 'throws', 'refuses' ) as $mail_program ) {
			try {
				$order = $order_for();
				$order->update_status( 'processing' );
				do_action( 'woocommerce_low_stock', $product );
				$waiting = $review( 0 );
				$told    = wp_notify_moderator( $waiting );
				$fine    = 'processing' === wc_get_order( $order->get_id() )->get_status() && '0' === (string) get_comment( $waiting )->comment_approved && $told;
			} catch ( \Throwable $e ) {
				$fine = false;
				$s->note( 'thrown: ' . get_class( $e ) );
			}
			$check( $fine, "A6-11 with a mail program that {$mail_program}, the order is placed and the review is held" );
		}
		$mail_program = null;

		return $ok;
	}
);
