<?php
/**
 * t142, the code email (specs/068-email-code-sign-in, slice 2; FR-005, FR-010, K-3, K-4): the six-digit code reaches
 * the customer in a WooCommerce email, in the customer's language, through the store's normal mail transport. Mails
 * are caught at wp_mail's own short circuit, so nothing leaves the machine. Every user, hold and counter it makes is
 * removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\EmailChange;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PendingRegistration;
use MizzeySite\Emails\CodeEmail;
use MizzeySite\Emails\CodeMail;
use MizzeySite\Emails\Layout;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Security\SignupRoutes;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

run(
	new Scenario( 't142-code-email', 'AUTH-05, AUTH-08, ACCT-02: the code email (FR-005, FR-010, FR-003 kept)' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$previous = get_current_user_id();
		$address  = $_SERVER['REMOTE_ADDR'] ?? null;
		wp_set_current_user( 0 );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.142';
		EmailCode::forgetNetwork( '198.51.100.142' );

		$issued = array();
		$listen = static function ( $email, $code, $purpose, $language ) use ( &$issued ) {
			$issued[] = array( 'email' => (string) $email, 'code' => (string) $code, 'purpose' => (string) $purpose, 'language' => (string) $language );
		};
		add_action( EmailCode::ACTION, $listen, 1, 4 );
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		add_filter( 'mizzey_signup_trust_cli', '__return_false' );
		$log     = wp_tempnam( 't142-log' );
		$old_log = ini_set( 'error_log', $log );
		error_log( 't142 log is live' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		$wc_log  = '';
		$wc_trap = static function ( $message ) use ( &$wc_log ) { $wc_log .= (string) $message . "
"; return $message; };
		add_filter( 'woocommerce_logger_log_message', $wc_trap, 999 );
		$emails = array();
		$off    = '__return_false';
		$s->on_finish( static function () use ( $listen, $trap, &$emails, $log, $old_log, $previous, $address, $off, $wc_trap ) {
			remove_filter( 'woocommerce_logger_log_message', $wc_trap, 999 );
			remove_filter( 'woocommerce_email_enabled_' . CodeEmail::ID, $off );
			remove_filter( 'mizzey_signup_trust_cli', '__return_false' );
			remove_action( EmailCode::ACTION, $listen, 1 );
			remove_filter( 'pre_wp_mail', $trap, 10 );
			ini_set( 'error_log', false === $old_log ? '' : (string) $old_log );
			wp_delete_file( $log );
			foreach ( $emails as $email ) {
				PendingRegistration::forget( $email );
				EmailCode::forgetAddress( $email );
				delete_option( WelcomeDiscount::ISSUED . '_' . hash( 'sha256', CustomerKey::email( $email ) ) );
			}
			EmailCode::forgetNetwork( '198.51.100.142' );
			wp_set_current_user( $previous );
			if ( null === $address ) {
				unset( $_SERVER['REMOTE_ADDR'] );
			} else {
				$_SERVER['REMOTE_ADDR'] = $address;
			}
		} );
		$tag  = 't142' . wp_rand( 1000, 9999 );
		$mail = static function ( string $name ) use ( $tag, &$emails ): string {
			$email    = "{$tag}-{$name}@example.invalid";
			$emails[] = $email;
			return $email;
		};
		$headers = static function ( array $atts ): string {
			return is_array( $atts['headers'] ?? '' ) ? implode( "\n", $atts['headers'] ) : (string) ( $atts['headers'] ?? '' );
		};
		$minutes = (int) ( EmailCode::lifetime() / 60 );

		// The email is one of the store's, so staff see it in WooCommerce's email settings and its preview.
		$registry = WC()->mailer()->get_emails();
		$code_obj = $registry[ CodeMail::EMAIL ] ?? null;
		$check( $code_obj instanceof CodeEmail && CodeEmail::ID === $code_obj->id && $code_obj->is_customer_email() && $code_obj->is_enabled(), 'FR-005 the code email is one of WooCommerce\'s emails (Settings, Emails), for customers, on by default' );

		// FR-005: a held registration in English sends exactly one mail, to its address, with the drawn subject.
		$e1    = $mail( 'en' );
		$t1    = PendingRegistration::hold( array( 'email' => $e1, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'language' => 'en' ) );
		$code1 = $issued ? $issued[ count( $issued ) - 1 ]['code'] : '';
		$m1    = $mails[0] ?? array();
		$body1 = (string) ( $m1['message'] ?? '' );
		$check( is_string( $t1 ) && 1 === count( $mails ) && $e1 === ( is_array( $m1['to'] ?? '' ) ? implode( ',', $m1['to'] ) : (string) ( $m1['to'] ?? '' ) ) && 'Your Mizzey verification code' === (string) ( $m1['subject'] ?? '' ), 'FR-005 a held registration sends exactly one mail through wp_mail, to its address, subject "Your Mizzey verification code" (' . count( $mails ) . ' mails)' );
		$check( 1 === preg_match( '/^[0-9]{6}$/', $code1 ) && false !== strpos( $body1, $code1 ) && false === strpos( (string) $m1['subject'], $code1 ) && false === strpos( $headers( $m1 ), $code1 ), 'FR-005, FR-003 the code is in the body, and in neither the subject nor any header' );
		$words = array( 'Your Mizzey code', 'Enter this code to confirm your email address.', "It works for {$minutes} minutes.", 'If you did not ask for this code, you can ignore this email.', 'Need help?', 'Fast delivery', 'Easy returns', 'You get this email because a confirmation was requested for the email address of an account at Mizzey.' );
		$miss  = array_values( array_filter( $words, static fn ( $w ) => false === strpos( $body1, esc_html( $w ) ) ) );
		$check( array() === $miss && 10 === $minutes, 'FR-005 the English body carries the drawn words, and the minutes come from the code\'s lifetime (' . $minutes . '; missing: ' . wp_json_encode( $miss ) . ')' );
		$check( false !== strpos( $body1, 'lang="en"' ) && false !== strpos( $body1, 'dir="ltr"' ) && false !== strpos( $body1, 'max-width:600px' ) && false !== strpos( $body1, 'alt="Mizzey"' ) && 0 === preg_match( '/<link\b|<script\b/i', $body1 ), 'K-1 the English email is a left-to-right document, 600 wide at most, with the logo as an image with its alt text, and no outside style or script' );
		// K-3: every colour written in the email is a brand token's value.
		$palette = array();
		$theme   = json_decode( (string) file_get_contents( get_theme_root() . '/mizzey-theme/theme.json' ), true );
		foreach ( (array) ( $theme['settings']['color']['palette'] ?? array() ) as $entry ) {
			$palette[] = strtolower( (string) $entry['color'] );
		}
		// Tokens kept out of the editor's palette count too, in any scope: the email-dark colours live in their own
		// sheet (scope "email" in design/tokens/tokens.json, specs/077) so the storefront sheet stays in its budget.
		$tokens = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/design/tokens/tokens.json' ), true );
		array_walk_recursive(
			$tokens,
			static function ( $value, $key ) use ( &$palette ): void {
				if ( '$value' === $key && is_string( $value ) && 1 === preg_match( '/^#[0-9a-fA-F]{6}$|^rgba?\(/', $value ) ) {
					$palette[] = strtolower( $value );
				}
			}
		);
		preg_match_all( '/#[0-9a-fA-F]{6}\b|rgba?\([^)]*\)/', $body1, $found );
		$foreign = array_values( array_diff( array_unique( array_map( 'strtolower', $found[0] ) ), $palette ) );
		$check( count( $palette ) > 5 && array() === $foreign, 'K-3 every colour in the email is a token of the theme\'s palette (not tokens: ' . wp_json_encode( $foreign ) . ')' );
		$check( 0 === preg_match( '/color:\s*#ff6a4a/i', $body1 ), 'K-1 no orange text in the email' );

		// FR-005: an Arabic hold sends the Arabic email: subject, words, right to left, the code still left to right.
		$locale_before = array( determine_locale(), get_locale() );
		$e2    = $mail( 'ar' );
		$t2    = PendingRegistration::hold( array( 'email' => $e2, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'language' => 'ar' ) );
		$code2 = $issued ? $issued[ count( $issued ) - 1 ]['code'] : '';
		$m2    = $mails[1] ?? array();
		$body2 = (string) ( $m2['message'] ?? '' );
		$check( is_string( $t2 ) && 2 === count( $mails ) && 'تأكيد بريدك في ميزي' === (string) ( $m2['subject'] ?? '' ), 'FR-005, FR-010 an Arabic registration is sent the Arabic subject "تأكيد بريدك في ميزي" (' . (string) ( $m2['subject'] ?? '' ) . ')' );
		$ar   = array( 'رمز التأكيد من ميزي', 'أدخل هذا الرمز لتأكيد بريدك الإلكتروني.', "يعمل الرمز لمدة {$minutes} دقائق.", 'إذا لم تطلب هذا الرمز، يمكنك تجاهل هذه الرسالة.', 'تحتاج مساعدة؟', 'تصلك هذه الرسالة لأن تأكيدًا طُلب لبريد حساب في ميزي.' );
		$miss = array_values( array_filter( $ar, static fn ( $w ) => false === strpos( $body2, esc_html( $w ) ) ) );
		$check( array() === $miss && false !== strpos( $body2, 'dir="rtl"' ) && false !== strpos( $body2, 'lang="ar"' ) && 1 === preg_match( '/dir="ltr"[^>]*>\s*<span[^>]*>\s*' . preg_quote( $code2, '/' ) . '</', $body2 ), 'FR-005, K-2 the Arabic email is right to left with lang="ar", carries the drawn Arabic words, and keeps the six digits left to right (missing: ' . wp_json_encode( $miss ) . ')' );
		$check( 'en' === (string) apply_filters( 'wpml_current_language', 'en' ) || '' === (string) apply_filters( 'wpml_current_language', '' ), 'FR-005 the language is restored after the Arabic email is sent' );
		$check( array( determine_locale(), get_locale() ) === $locale_before, 'FR-005 the locale is restored after the Arabic email is sent (' . wp_json_encode( array( determine_locale(), get_locale() ) ) . ', before ' . wp_json_encode( $locale_before ) . ')' );

		// The plain-text version carries the same words and the code.
		$code_obj = WC()->mailer()->get_emails()[ CodeMail::EMAIL ] ?? null;
		$type     = $code_obj instanceof CodeEmail ? $code_obj->email_type : 'html';
		if ( $code_obj instanceof CodeEmail ) {
			$code_obj->email_type = 'plain';
		}
		$e3    = $mail( 'plain' );
		PendingRegistration::hold( array( 'email' => $e3, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'language' => 'en' ) );
		$code3 = $issued ? $issued[ count( $issued ) - 1 ]['code'] : '';
		if ( $code_obj instanceof CodeEmail ) {
			$code_obj->email_type = $type;
		}
		$plain = (string) ( ( $mails[2] ?? array() )['message'] ?? '' );
		// WooCommerce wraps a plain-text email at 70 characters (WC_Email::get_content), so a long sentence such as the
		// footer's reason spans two lines: the words are compared with their line breaks read as spaces.
		$flat  = (string) preg_replace( '/\s+/', ' ', $plain );
		$miss  = array_values( array_filter( $words, static fn ( $w ) => false === strpos( $flat, $w ) ) );
		$check( 3 === count( $mails ) && false !== strpos( $plain, $code3 ) && array() === $miss && false === strpos( $plain, '<' ), 'FR-005 the plain-text email has the code and the same words, and no markup (missing: ' . wp_json_encode( $miss ) . ')' );

		// FR-005: an email change sends the same email to the new address.
		$old   = $mail( 'old' );
		$new   = $mail( 'new' );
		SignupRoutes::grant( 'account', $old );
		$owner = wc_create_new_customer( $old, '', 'Pw-' . wp_generate_password( 18, false ) );
		$owner = is_wp_error( $owner ) ? 0 : (int) $owner;
		if ( $owner ) {
			$s->track_user( $owner );
		}
		$before = count( $mails );
		$asked  = $owner ? EmailChange::request( $owner, $new ) : false;
		$m4     = $mails[ $before ] ?? array();
		$code4  = $issued ? $issued[ count( $issued ) - 1 ]['code'] : '';
		$check( true === $asked && count( $mails ) === $before + 1 && $new === ( is_array( $m4['to'] ?? '' ) ? implode( ',', $m4['to'] ) : (string) ( $m4['to'] ?? '' ) ) && 'Your Mizzey verification code' === (string) ( $m4['subject'] ?? '' ) && false !== strpos( (string) $m4['message'], $code4 ) && false === strpos( $headers( $m4 ), $code4 ), 'FR-005 an email change sends exactly one mail, the same email, to the new address, with its code in the body only' );

		// Switched off in its settings: no mail, and the code flow answers the same.
		add_filter( 'woocommerce_email_enabled_' . CodeEmail::ID, $off );
		$before = count( $mails );
		$count  = count( $issued );
		$e5     = $mail( 'off' );
		$t5     = PendingRegistration::hold( array( 'email' => $e5, 'password' => 'Pw-' . wp_generate_password( 18, false ), 'language' => 'en' ) );
		remove_filter( 'woocommerce_email_enabled_' . CodeEmail::ID, $off );
		$check( is_string( $t5 ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $t5 ) && count( $issued ) === $count + 1 && count( $mails ) === $before, 'FR-005 switched off in its settings, the email is not sent and the hold still answers with its token' );

		// The store's email preview renders a sample code; no code is issued and no mail sent.
		$before  = count( $mails );
		$count   = count( $issued );
		$preview = '';
		try {
			$viewer = wc_get_container()->get( \Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview::class );
			$viewer->set_email_type( CodeEmail::class );
			$preview = (string) $viewer->render();
		} catch ( \Throwable $e ) {
			$preview = 'error: ' . $e->getMessage();
		}
		$check( false !== strpos( $preview, CodeEmail::SAMPLE ) && false !== strpos( $preview, 'Your Mizzey code' ) && count( $issued ) === $count && count( $mails ) === $before, 'FR-005 the store\'s email preview shows the email with a sample code, and issues no code and sends nothing (' . substr( wp_strip_all_tags( $preview ), 0, 80 ) . ')' );

		// FR-010: the preview takes its language from the same place as its words, so direction and words agree.
		$switched = switch_to_locale( 'ar' );
		$ar_prev  = '';
		if ( $switched ) {
			$code_obj = CodeMail::preview( WC()->mailer()->get_emails()[ CodeMail::EMAIL ] ?? null );
			$ar_prev  = $code_obj instanceof CodeEmail ? $code_obj->get_content_html() : '';
			restore_previous_locale();
		}
		$check( $switched && false !== strpos( $ar_prev, 'dir="rtl"' ) && false !== strpos( $ar_prev, esc_html( 'رمز التأكيد من ميزي' ) ), 'FR-010 a preview in the Arabic language of the moment is right to left with the Arabic heading (locale switched: ' . wp_json_encode( $switched ) . ')' );

		// FR-005: the minutes come from the code's lifetime, in each language's plural form.
		$short = static fn () => 300;
		add_filter( 'mizzey_email_code_lifetime', $short );
		$lived = array();
		foreach ( array( 'en', 'ar' ) as $language ) {
			$lived[ $language ] = \MizzeySite\Signups\Welcome::during( $language, static function () use ( $language ) {
				$email = WC()->mailer()->get_emails()[ CodeMail::EMAIL ];
				$email->preview( $language );
				return $email->get_content_html() . $email->get_content_plain();
			} );
		}
		remove_filter( 'mizzey_email_code_lifetime', $short );
		$check( false !== strpos( $lived['en'], 'It works for 5 minutes.' ) && false !== strpos( $lived['ar'], 'يعمل الرمز لمدة 5 دقائق.' ), 'FR-005 a five-minute code says "5 minutes" in English and the Arabic plural form in Arabic' );

		// The help row and the address line: each part only when it has something to show.
		// The site's help page is set aside for this one check (its status only, put back at once and at the end).
		global $wpdb;
		$help_ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_name = 'help' AND post_status = 'publish'" ) );
		$put_back = static function () use ( $help_ids, $wpdb ): void {
			foreach ( $help_ids as $help_id ) {
				$wpdb->update( $wpdb->posts, array( 'post_status' => 'publish' ), array( 'ID' => $help_id ) );
				clean_post_cache( $help_id );
			}
		};
		$s->on_finish( $put_back );
		foreach ( $help_ids as $help_id ) {
			$wpdb->update( $wpdb->posts, array( 'post_status' => 'draft' ), array( 'ID' => $help_id ) );
			clean_post_cache( $help_id );
		}
		// The WhatsApp number, the returns page and the store address read as unset for this one check, whatever the
		// site holds (another run or the site's own settings may have set them).
		$unset = array( \MizzeySite\Storefront\ContactLinks::NUMBER, \MizzeySite\Storefront\ProductPage::RETURNS_PAGE, 'woocommerce_store_address', 'woocommerce_store_address_2', 'woocommerce_store_city' );
		foreach ( $unset as $option ) {
			add_filter( "pre_option_{$option}", '__return_empty_string' );
		}
		try {
			$links_off = Layout::html( 'en', 't', '<p>b</p>' ) . Layout::plain( 'en', 'b' );
			$no_links  = Layout::links( 'en' );
			$no_place  = Layout::address();
		} finally {
			foreach ( $unset as $option ) {
				remove_filter( "pre_option_{$option}", '__return_empty_string' );
			}
			$put_back();
		}
		$check( array() === $no_links && false === strpos( $links_off, 'Need help?' ) && false === strpos( $links_off, 'class="mz-pill"' ) && '' === $no_place && false === strpos( $links_off, 'Mizzey, ' ), 'FR-005 with no WhatsApp number, help page, returns page or store address, the whole "Need help?" row and the address line are left out, in HTML and plain text' );
		$options = array( \MizzeySite\Storefront\ContactLinks::NUMBER => '+20 100 000 0142', \MizzeySite\Storefront\ProductPage::RETURNS_PAGE => 0, 'woocommerce_store_address' => '12 El Nasr Road', 'woocommerce_store_city' => 'Cairo' );
		$saved   = array();
		foreach ( array_keys( $options ) as $name ) {
			$saved[ $name ] = get_option( $name, null );
		}
		$help    = get_page_by_path( 'help' );
		$help    = $help instanceof \WP_Post ? $help->ID : (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Help t142', 'post_name' => 'help' ) );
		$returns = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Returns t142' ) );
		$draft   = (int) wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Returns t142 draft' ) );
		$made = array_merge( array( $returns, $draft ), in_array( $help, $help_ids, true ) ? array() : array( $help ) );
		$s->on_finish( static function () use ( $made ): void {
			foreach ( $made as $page_id ) {
				if ( $page_id > 0 && 'page' === get_post_type( $page_id ) ) {
					wp_delete_post( $page_id, true );
				}
			}
		} );
		$options[ \MizzeySite\Storefront\ProductPage::RETURNS_PAGE ] = $returns;
		foreach ( $options as $name => $value ) {
			update_option( $name, $value );
		}
		$translate = static fn ( $id, $type = '', $original = false, $language = null ) => ( 'ar' === $language && (int) $id === $returns ) ? $draft : $id;
		add_filter( 'wpml_object_id', $translate, 99, 4 );
		$links_on = Layout::html( 'en', 't', '<p>b</p>' );
		$plain_on = Layout::plain( 'en', 'b' );
		$links_ar = Layout::html( 'ar', 't', '<p>b</p>' ) . Layout::plain( 'ar', 'b' );
		remove_filter( 'wpml_object_id', $translate, 99 );
		foreach ( $saved as $name => $value ) {
			null === $value ? delete_option( $name ) : update_option( $name, $value );
		}
		$urls = array( 'https://wa.me/201000000142', get_permalink( $help ), get_permalink( $returns ) );
		$gone = array_values( array_filter( $urls, static fn ( $u ) => false === strpos( $links_on, esc_url( $u ) ) || false === strpos( $plain_on, $u ) ) );
		$check( array() === $gone && false !== strpos( $links_on, 'Need help?' ) && false !== strpos( $links_on, '12 El Nasr Road, Cairo' ) && false !== strpos( $plain_on, '12 El Nasr Road, Cairo' ), 'FR-005 with a WhatsApp number, help and returns pages published and a store address, each link and the address line are there, in HTML and plain text (missing: ' . wp_json_encode( $gone ) . ')' );
		$check( false === strpos( $links_ar, 'page_id=' . $draft ) && false === strpos( $links_ar, (string) get_permalink( $draft ) ) && false !== strpos( $links_ar, 'https://wa.me/201000000142' ), 'FR-005 a translated page that is still a draft is never linked' );

		// A mail that fails while sending never changes the code flow's answer: the code is stored, the customer can resend.
		$boom   = static function () { throw new \RuntimeException( 't142 relay down' ); };
		add_filter( 'pre_wp_mail', $boom, 1 );
		$count  = count( $issued );
		$t6     = null;
		$thrown = '';
		try {
			$t6 = PendingRegistration::hold( array( 'email' => $mail( 'boom' ), 'password' => 'Pw-' . wp_generate_password( 18, false ), 'language' => 'en' ) );
		} catch ( \Throwable $e ) {
			$thrown = $e->getMessage();
		}
		remove_filter( 'pre_wp_mail', $boom, 1 );
		$check( '' === $thrown && is_string( $t6 ) && 1 === preg_match( '/^[0-9a-f]{64}$/', $t6 ) && count( $issued ) === $count + 1, 'FR-005 a mail send that throws leaves the hold answering exactly as a sent one, with its token (thrown: ' . $thrown . ')' );

		// FR-003: the code is never written to a log or an order note.
		wc_get_logger()->info( 't142 wc log is live', array( 'source' => 't142' ) );
		$codes = array_filter( array_column( $issued, 'code' ) );
		$text  = ( is_file( $log ) ? (string) file_get_contents( $log ) : '' ) . "\n" . $wc_log;
		$notes = '';
		foreach ( wc_get_orders( array( 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids' ) ) as $order_id ) {
			foreach ( wc_get_order_notes( array( 'order_id' => $order_id ) ) as $note ) {
				$notes .= $note->content . "\n";
			}
		}
		$seen = array_filter( $codes, static fn ( $c ) => false !== strpos( $text . $notes, (string) $c ) );
		$check( false !== strpos( $text, 't142 log is live' ) && false !== strpos( $wc_log, 't142 wc log is live' ) && count( $codes ) >= 5 && array() === $seen, 'FR-003 none of the ' . count( $codes ) . ' codes sent appears in the PHP log or WooCommerce\'s log this run writes to (both proved live) or a recent order note' );

		return $ok;
	}
);
