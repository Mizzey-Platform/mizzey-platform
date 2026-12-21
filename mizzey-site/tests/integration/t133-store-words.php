<?php
/**
 * t133: WooCommerce, Store words (specs/066, SSC-01, US-22-01 "No customer facing string requires a code change to
 * correct"), the customer emails' subject and heading in each language, and the claims the shop makes by itself.
 *
 * AC-1: an override of each kind (a title, a button, a script-only message, a plural, an email line) shows in its
 *       language only, in process, across a language switch and on the real page; nothing is hooked without one.
 * AC-2: who and when is kept, one press goes back, a stale page undoes nobody's change, the stored pages are dropped.
 * AC-3: a missing or changed placeholder, markup and codes are refused; what is printed is escaped.
 * AC-4: the staff's words win over WPML's; the store's sentences WPML holds are handed over, and none written is lost.
 * AC-5: the store's managers alone reach the screen, and save through it.
 * AC-6: the welcome's, the shipped email's and the invitation's subject and heading are one for each language.
 * AC-7: the shop claims nothing its own data does not back (PDP-14, PDP-15, SSC-06).
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Catalogue\Collections;
use MizzeySite\Emails\OrderLanguage;
use MizzeySite\Performance\PageCachePurge;
use MizzeySite\Shipping\DeliveryDates;
use MizzeySite\Signups\Welcome;
use MizzeySite\Storefront\ManualOrder;
use MizzeySite\Storefront\ProductBuy;
use MizzeySite\Storefront\ProductCard;
use MizzeySite\Storefront\ProductPage;
use MizzeySite\StoreWords\StoreWords;
use MizzeySite\StoreWords\StoreWordsScreen;
use MizzeySite\StoreWords\WordsList;
use MizzeySite\StoreWords\WpmlOverlap;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_storefront.php';

/** A page as a guest's browser gets it. */
function t133_get( string $url ): string {
	$answer = wp_remote_get( add_query_arg( 't133', (string) wp_rand(), $url ), array( 'timeout' => 90, 'sslverify' => false ) );
	$body   = (string) wp_remote_retrieve_body( $answer );
	storefront_refuse_shell( $url, (int) wp_remote_retrieve_response_code( $answer ), $body );
	return $body;
}

/** A call of a private method of the code under test. */
function t133_call( string $class, string $method, ...$args ) {
	return ( new \ReflectionMethod( $class, $method ) )->invoke( null, ...$args );
}

run(
	new Scenario( 't133-store-words', 'SSC-01, US-22-01: staff correct every sentence of the shop, in each language, without a code change' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$tag = 'T133' . wp_rand( 1000, 9999 );
		foreach ( array( StoreWords::OPTION, StoreWords::LOG, 'woocommerce_' . Welcome::ID . '_settings', 'woocommerce_mizzey_customer_shipped_settings', 'woocommerce_mizzey_review_invitation_settings', ProductPage::RETURNS . 'en', ProductPage::RETURNS . 'ar', ProductPage::RETURNS_PAGE, DeliveryDates::MODE ) as $option ) {
			sign_in_keep_option( $s, $option );
		}
		$users = array();
		$terms = array();
		$s->on_finish(
			static function () use ( &$users, &$terms ): void {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_set_current_user( 0 );
				foreach ( $users as $u ) {
					delete_transient( 'mizzey_store_words_result_' . $u );
					wp_delete_user( $u );
				}
				foreach ( $terms as $t ) {
					wp_delete_term( $t, Collections::TAXONOMY );
				}
				StoreWords::register();
			}
		);
		$user = static function ( string $role ) use ( &$users, $tag ): int {
			$id      = (int) wp_insert_user( array( 'user_login' => strtolower( "{$tag}-{$role}" ), 'user_pass' => wp_generate_password(), 'user_email' => strtolower( "{$tag}-{$role}@example.com" ), 'role' => $role, 'display_name' => "{$tag} {$role}" ) );
			$users[] = $id;
			return $id;
		};
		$arabic = static function ( callable $work ) {
			switch_to_locale( 'ar' );
			try {
				return $work();
			} finally {
				restore_previous_locale();
			}
		};
		$manager = $user( 'shop_manager' );
		$english = static fn (): array => array( __( 'You may also like', 'mizzey-site' ), __( 'Add to cart', 'mizzey-site' ), _n( '%d option', '%d options', 3, 'mizzey-site' ), _n( '%d option', '%d options', 1, 'mizzey-site' ) );

		// ---- Nothing kept: nothing hooked, and no query of its own ------------------------------------------------------
		delete_option( StoreWords::OPTION );
		delete_option( StoreWords::LOG );
		wp_load_alloptions( true );
		global $wpdb;
		$before = $wpdb->num_queries;
		StoreWords::register();
		$check( $before === $wpdb->num_queries, 'AC-1 with none kept (the option never saved), reading them asks the database nothing' );
		$check( false === has_filter( 'gettext_mizzey-site', array( StoreWords::class, 'text' ) ), 'AC-1 with none kept, no translation is filtered' );

		// ---- One override of each kind -----------------------------------------------------------------------------------
		wp_set_current_user( $manager );
		$list  = WordsList::all();
		$id_of = static fn ( string $single, string $plural = '', string $context = '' ): string => md5( WordsList::key( $context, $single, $plural ) );
		$post  = static function ( string $language, string $id, string|array $words, ?array $was = null ) use ( $list ): array {
			$row  = $list[ $id ];
			$kept = StoreWords::kept()[ $language ][ $row['key'] ] ?? '';
			$opened = array();
			foreach ( array_keys( $row[ $language ] ) as $i ) {
				$opened[ $i ] = md5( (string) ( is_array( $kept ) ? $kept[ $i ] ?? '' : ( 0 === $i ? $kept : '' ) ) );
			}
			return StoreWordsScreen::save( array( 'words' => array( $language => array( $id => (array) $words ) ), 'was' => array( $language => array( $id => $was ?? $opened ) ) ) );
		};
		$title  = $id_of( 'You may also like' );
		$button = $id_of( 'Add to cart' );
		$script = $id_of( 'Availability being confirmed' );
		$plural = $id_of( '%d option', '%d options' );
		$line   = $id_of( 'Thank you for signing up. This note confirms that %s is on the Mizzey list.' );
		$check( isset( $list[ $title ], $list[ $button ], $list[ $script ], $list[ $plural ], $list[ $line ] ), 'AC-1 the five are on the list (' . count( $list ) . ' sentences)' );
		list( $was_title, $was_button, $was_three, $was_one ) = $english();
		$was_ar = $arabic( $english );
		$check( 1 === $post( 'en', $title, "{$tag} Goes with it" )['count'], 'AC-1 a title saved through the screen\'s save' );
		$post( 'en', $button, "{$tag} Put it in" );
		$post( 'en', $script, "{$tag} It did not go in. 100% sorry." );
		$post( 'en', $plural, array( "{$tag} %d choice", "{$tag} %d choices" ) );
		$post( 'en', $line, "{$tag} Thanks, %s." );
		$check( array( "{$tag} Goes with it", "{$tag} Put it in", "{$tag} %d choices", "{$tag} %d choice" ) === $english(), 'AC-1 the title, the button and both plural forms, in English' );
		$check( $was_ar === $arabic( $english ), 'AC-1 Arabic is as it was' );
		$post( 'ar', $plural, array( '', '', "{$tag} خياران", "{$tag} %d خيارات", '', '' ) );
		$forms = $arabic( static fn (): array => array_map( static fn ( int $n ): string => _n( '%d option', '%d options', $n, 'mizzey-site' ), array( 2, 3, 103, 11, 1 ) ) );
		$check( "{$tag} خياران" === $forms[0] && "{$tag} %d خيارات" === $forms[1] && $forms[1] === $forms[2] && ! str_contains( $forms[3] . $forms[4], $tag ), 'AC-1 two of Arabic\'s six plural forms; an empty one keeps the shipped words (' . implode( ' / ', $forms ) . ')' );
		$s->note( '      ' . $was_title . ' / ' . $was_button . ' / ' . $was_three . ' / ' . $was_one );
		$state = t133_call( ProductCard::class, 'inCartLabels' );
		$check( is_array( $state ), 'AC-1 the cards\' count labels are still made' );

		// A language switched in the middle of a request: an order's email, the way the store sends it.
		$order = wc_create_order();
		$s->track_order( $order->get_id() );
		$order->update_meta_data( 'wpml_language', 'ar' );
		$order->save();
		$post( 'ar', $button, "{$tag} ضعه في السلة" );
		$check( array( "{$tag} ضعه في السلة", "{$tag} Put it in" ) === array( OrderLanguage::during( $order, static fn (): string => __( 'Add to cart', 'mizzey-site' ) ), __( 'Add to cart', 'mizzey-site' ) ), 'AC-1 an Arabic order\'s work in an English request reads the Arabic words, and English comes back after it' );
		$email  = WC()->mailer()->get_emails()[ Welcome::EMAIL ];
		$record = array( 'id' => 0, 'email' => 'someone@example.com', 'consent' => 0, 'language' => 'en', 'token' => 'x' );
		$sent   = array();
		$catch  = static function ( $null, $mail ) use ( &$sent ) {
			$sent[] = $mail;
			return true;
		};
		add_filter( 'pre_wp_mail', $catch, 10, 2 );
		Welcome::during( 'en', static fn (): bool => $email->trigger( $record ) );
		Welcome::during( 'ar', static fn (): bool => $email->trigger( $record ) );
		// The drawn email sets the address in its own link inside the line, so the words are compared as read, without tags.
		$read   = static fn ( array $mail ): string => (string) preg_replace( '~\s+~u', ' ', html_entity_decode( wp_strip_all_tags( (string) $mail['message'] ), ENT_QUOTES, 'UTF-8' ) );
		$check( str_contains( $read( $sent[0] ), "{$tag} Thanks, someone@example.com." ) && ! str_contains( $read( $sent[1] ), $tag ), 'AC-1 an email\'s line: its own words in the English welcome, the shipped ones in the Arabic' );

		// A script's own translations, with and without a file.
		$json = json_decode( (string) apply_filters( 'pre_load_script_translations', null, false, 'x', 'mizzey-site' ), true );
		$check( array( "{$tag} Put it in" ) === ( $json['locale_data']['messages']['Add to cart'] ?? null ) && array( "{$tag} %d choice", "{$tag} %d choices" ) === ( $json['locale_data']['messages']['%d option'] ?? null ), 'AC-1 a script in English, which has no file of translations, gets the words' );
		$check( null === apply_filters( 'pre_load_script_translations', null, false, 'x', 'woocommerce' ), 'AC-1 and a script of another domain gets nothing' );
		$json = $arabic( static fn () => json_decode( (string) apply_filters( 'load_script_translations', '{"locale_data":{"messages":{"":{"lang":"ar"},"Add to cart":["shipped"],"Other":["keep"],"%d option":["0","1","2","3","4","5"]}}}', 'f', 'x', 'mizzey-site' ), true ) );
		$m    = $json['locale_data']['messages'];
		$check( array( "{$tag} ضعه في السلة" ) === $m['Add to cart'] && array( 'keep' ) === $m['Other'] && array( '0', '1', "{$tag} خياران", "{$tag} %d خيارات", '4', '5' ) === $m['%d option'], 'AC-1 and one in Arabic gets them over its file' );

		// ---- The real pages ----------------------------------------------------------------------------------------------
		$product = new \WC_Product_Simple();
		$product->set_name( "{$tag} Cup" );
		$product->set_regular_price( '100' );
		$product->set_status( 'publish' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 9 );
		$s->track_post( $product->save() );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $product->get_id(), 'element_type' => 'post_product', 'trid' => false, 'language_code' => 'en', 'source_language_code' => null ) );
		$ar_id = (int) wp_insert_post( array( 'post_type' => 'product', 'post_status' => 'publish', 'post_title' => "{$tag} كوب" ) );
		$s->track_post( $ar_id );
		update_post_meta( $ar_id, '_price', '100' );
		update_post_meta( $ar_id, '_regular_price', '100' );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $ar_id, 'element_type' => 'post_product', 'trid' => apply_filters( 'wpml_element_trid', null, $product->get_id(), 'post_product' ), 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$url    = get_permalink( $product->get_id() );
		$ar_url = (string) apply_filters( 'wpml_permalink', get_permalink( $ar_id ), 'ar' );
		$evil   = "{$tag} \"><em onx=1 ' 5 < 6 & 7";
		// Markup cannot be saved: it is put in the option by hand, to see it printed as text.
		$kept                                = StoreWords::kept();
		$kept['en'][ WordsList::key( '', 'Return & refund policy' ) ] = $evil;
		$kept['en'][ WordsList::key( '', 'Share' ) ]                  = $evil;
		update_option( StoreWords::OPTION, $kept, true );
		StoreWords::register();
		$body = t133_get( $url );
		$check( storefront_shows( $body, "{$tag} Put it in" ), 'AC-1 the English product page shows the button\'s words' );
		$check( str_contains( $body, "{$tag} It did not go in. 100% sorry." ), 'AC-1 and carries the script-only message for its script' );
		$check( ! str_contains( $body, '<em onx' ), 'AC-3 words that held markup would print as text: no tag comes out' );
		$body = t133_get( $ar_url );
		$check( str_contains( $body, 'dir="rtl"' ) && storefront_shows( $body, "{$tag} ضعه في السلة" ) && ! str_contains( $body, "{$tag} Put it in" ) && ! str_contains( $body, "{$tag} It did not" ), 'AC-1 the Arabic page shows the Arabic words and none of the English ones' );

		// ---- Who, when, back, and two people ------------------------------------------------------------------------------
		$last = StoreWords::last( 'en', 'Add to cart' );
		$check( null !== $last && $manager === $last['user'] && abs( time() - $last['time'] ) < 600 && ! $last['back'] && null === StoreWords::last( 'en', 'Close' ), 'AC-2 who and when of the last change' );
		$stale = array( md5( '' ) ); // Opened before the words were written, sent with nothing typed.
		$post( 'en', $button, array( '' ), $stale );
		$check( "{$tag} Put it in" === __( 'Add to cart', 'mizzey-site' ), 'AC-2 a page opened before someone else\'s change does not undo it' );
		$purged = 0;
		$count  = static function ( $name ) use ( &$purged ): void {
			$purged += StoreWords::OPTION === $name ? 1 : 0;
		};
		add_action( 'updated_option', $count );
		PageCachePurge::reset();
		$result = StoreWordsScreen::save( array( 'reset' => "en:{$button}" ) );
		remove_action( 'updated_option', $count );
		$last = StoreWords::last( 'en', 'Add to cart' );
		$check( 1 === $result['count'] && $was_button === __( 'Add to cart', 'mizzey-site' ) && "{$tag} ضعه في السلة" === $arabic( static fn () => __( 'Add to cart', 'mizzey-site' ) ) && $last['back'], 'AC-2 one press goes back to the shipped words, in that language only, and is kept as the last change' );
		$check( 1 === $purged && false !== has_action( 'shutdown', array( PageCachePurge::class, 'replaceGeneration' ) ), 'AC-2 a change drops the stored pages' );
		PageCachePurge::reset();
		$autoload = $wpdb->get_col( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name IN (%s, %s) ORDER BY option_name", StoreWords::OPTION, StoreWords::LOG ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$check( array( 'on', 'off' ) === $autoload, 'AC-1 one autoloaded option, and the log is read on the screen only (' . implode( ', ', $autoload ) . ')' );
		$post( 'en', $title, $was_title );
		$check( null === ( StoreWords::kept()['en']['You may also like'] ?? null ), 'AC-2 the shipped words typed back are no change of their own' );

		// ---- What is refused ------------------------------------------------------------------------------------------------
		foreach ( array(
			'a placeholder left out'    => array( $line, 'Thanks.' ),
			'a changed placeholder'     => array( $line, 'Thanks, %d.' ),
			'one too many'              => array( $button, 'Add %s' ),
			'markup'                    => array( $button, '<a href="javascript:x">Add</a>' ),
			'a script'                  => array( $button, '<script>x</script>' ),
			'markup in codes'           => array( $button, '&lt;script&gt;' ),
			'a lone percent sign'       => array( $line, '%s is 100% on it' ),
			'one form of a plural'      => array( $plural, array( 'one', "{$tag} %d choices" ) ),
		) as $what => list( $id, $words ) ) {
			$was_kept = StoreWords::kept();
			$result   = $post( 'en', $id, $words );
			$why      = $result['refused']['en'][ $id ][0][1] ?? '';
			$check( '' !== $why && ( $was_kept['en'][ $list[ $id ]['key'] ] ?? '' ) === ( StoreWords::kept()['en'][ $list[ $id ]['key'] ] ?? '' ), "AC-3 {$what} is refused: \"{$why}\"" );
		}
		$result = StoreWordsScreen::save( array( 'words' => array( 'en' => array( md5( 'not on the list' ) => array( 'x' ), $id_of( 'Subject (Arabic)' ) => array( 'x' ) ), 'fr' => array( $button => array( 'x' ) ) ) ) );
		$check( 0 === $result['count'], 'AC-3 a string that is not on the list, or another language, cannot be given words' );
		$post( 'en', $button, "  {$tag}\r\n Put\x07 it   in " );
		$check( "{$tag} Put it in" === __( 'Add to cart', 'mizzey-site' ), 'AC-3 line ends and control characters do not get in' );

		// ---- WPML String Translation ------------------------------------------------------------------------------------------
		// Its translations reach WordPress as a further file of the domain, and for some strings as a general filter.
		$file = wp_tempnam( 't133' ) . '.l10n.php';
		file_put_contents( $file, '<?php return ' . var_export( array( 'domain' => 'mizzey-site', 'language' => 'ar', 'messages' => array( 'Add to cart' => "{$tag} WPML", 'Close' => "{$tag} WPML close" ) ), true ) . ';' ); // phpcs:ignore
		$string = static fn ( $translation, $text, $domain ) => 'mizzey-site' === $domain && in_array( $text, array( 'Add to cart', 'Remove' ), true ) ? "{$tag} ST" : $translation;
		add_filter( 'gettext', $string, 99, 3 );
		$read = $arabic(
			static function () use ( $file ): array {
				$in = \WP_Translation_Controller::get_instance();
				$in->unload_textdomain( 'mizzey-site' );
				$in->load_file( $file, 'mizzey-site', 'ar' ); // Its file first, then the store's, as it loads them.
				$in->load_file( WP_PLUGIN_DIR . '/mizzey-site/languages/mizzey-site-ar.l10n.php', 'mizzey-site', 'ar' );
				$out = array( __( 'Add to cart', 'mizzey-site' ), __( 'Close', 'mizzey-site' ), __( 'Remove', 'mizzey-site' ) );
				$in->unload_file( $file, 'mizzey-site', 'ar' );
				return $out;
			}
		);
		remove_filter( 'gettext', $string, 99 );
		wp_delete_file( $file );
		$check( array( "{$tag} ضعه في السلة", "{$tag} WPML close", "{$tag} ST" ) === $read, 'AC-4 the staff\'s words win over WPML\'s; a string with none keeps WPML\'s (' . implode( ' / ', $read ) . ')' );

		// The store's sentences WPML holds: handed over on one press. The rows are put in by hand, so WPML writes no file.
		$foreign = array_column( WpmlOverlap::strings(), 'id' );
		$check( array() === $foreign, 'AC-4 this database starts with none of the store\'s sentences in WPML' );
		$had = (array) glob( WP_LANG_DIR . '/wpml/mizzey-site-*' );
		$ids = array();
		$put = static function ( string $domain, string $text, ?string $arabic ) use ( $wpdb, &$ids, $tag ): int {
			$wpdb->insert( "{$wpdb->prefix}icl_strings", array( 'language' => 'en', 'context' => $domain, 'name' => md5( $text . $tag ), 'value' => $text, 'status' => 10, 'gettext_context' => '', 'domain_name_context_md5' => md5( $domain . $text . $tag ) ) ); // phpcs:ignore
			$ids[] = $id = (int) $wpdb->insert_id;
			if ( null !== $arabic ) {
				$wpdb->insert( "{$wpdb->prefix}icl_string_translations", array( 'string_id' => $id, 'language' => 'ar', 'status' => 10, 'value' => $arabic ) ); // phpcs:ignore
			}
			return $id;
		};
		$s->on_finish(
			static function () use ( &$ids, $had ): void {
				wpml_unregister_string_multi( $ids );
				// WPML writes the domain's file at shutdown; the folder is shared, so what it made goes after that.
				register_shutdown_function( static fn () => array_map( 'unlink', array_diff( (array) glob( WP_LANG_DIR . '/wpml/mizzey-site-*' ), $had ) ) );
			}
		);
		$put( 'mizzey-site', 'Close', "{$tag} أغلق" );
		$put( 'mizzey-site', 'Accept all', $list[ $id_of( 'Accept all' ) ]['ar'][0] );
		$put( 'mizzey-site', 'Decline', null );
		$put( 'mizzey-site', 'Add to cart', "{$tag} غيره" );
		$put( 'mizzey-site', '%d option [plural 4]', "{$tag} %d خيارا" );
		$put( 'mizzey-site', "{$tag} not on the list", "{$tag} خارج القائمة" );
		$put( 'mizzey-site', 'Page %d', "{$tag} بلا رمز" );
		$other = $put( 'woocommerce', "{$tag} Not ours", "{$tag} ليس لنا" );
		ob_start();
		t133_call( StoreWordsScreen::class, 'wpml', null );
		$html = (string) ob_get_clean();
		$check( str_contains( $html, 'also holds 7 of these' ) && 1 === substr_count( $html, '<button' ), 'AC-4 the screen says how many WPML holds, with one button' );
		$done = WpmlOverlap::take();
		$own  = StoreWords::kept()['ar'];
		$check( "{$tag} أغلق" === ( $own['Close'] ?? '' ) && "{$tag} خارج القائمة" === ( $own[ "{$tag} not on the list" ] ?? '' ) && 3 === $done['kept'], 'AC-4 the Arabic written in WPML is kept as staff words, and the number is told (' . $done['kept'] . ')' );
		$check( array( "{$tag} خياران", "{$tag} %d خيارات", "{$tag} %d خيارا" ) === array( $own['%d option|n|%d options'][2], $own['%d option|n|%d options'][3], $own['%d option|n|%d options'][4] ), 'AC-4 a plural\'s form too, beside the staff\'s own forms' );
		$check( "{$tag} ضعه في السلة" === $own['Add to cart'] && ! isset( $own['Accept all'], $own['Decline'] ), 'AC-4 the staff\'s words stay; what is as shipped or empty is not kept' );
		$check( array( 'Page %d' ) === array_column( WpmlOverlap::strings(), 'text' ) && 1 === $done['left'], 'AC-4 all are unregistered but the one whose Arabic the rules refuse, which is not lost' );
		$check( null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}icl_strings WHERE id = %d", $other ) ), 'AC-4 another plugin\'s sentence stays WPML\'s' ); // phpcs:ignore

		// ---- The screen ------------------------------------------------------------------------------------------------------
		$show = static function ( array $query ): string {
			$_GET = $query;
			ob_start();
			StoreWordsScreen::render();
			$_GET = array();
			return (string) ob_get_clean();
		};
		$html = $show( array( 's' => 'Put it in' ) );
		$check( str_contains( $html, "id=\"words-{$button}\"" ) && str_contains( $html, '>Add to cart</bdi>' ) && str_contains( $html, "{$tag} Put it in</textarea>" ) && str_contains( $html, "{$tag} ضعه في السلة</textarea>" ) && str_contains( $html, "Changed by {$tag} shop_manager" ) && str_contains( $html, "value=\"en:{$button}\"" ), 'AC-5 found by the staff\'s words: both languages, the shipped words, who and the way back' );
		$html = $show( array( 's' => $list[ $title ]['ar'][0] ) );
		$check( str_contains( $html, "id=\"words-{$title}\"" ), 'AC-5 found by the Arabic' );
		$html = $show( array( 'place' => 'cookies' ) );
		$check( str_contains( $html, 'Accept all' ) && ! str_contains( $html, '>Add to cart</bdi>' ) && ! str_contains( $show( array( 's' => 'Email delivery' ) ), '<textarea' ), 'AC-5 by place; what only staff read is not there' );
		$html = $show( array( 'changed' => '1' ) );
		$check( str_contains( $html, "id=\"words-{$button}\"" ) && ! str_contains( $html, 'Accept all' ), 'AC-5 only what was changed' );
		$refused = static function ( callable $work ): bool {
			$stop = static fn () => static function (): void {
				throw new \RuntimeException( 'died' );
			};
			add_filter( 'wp_die_handler', $stop );
			try {
				ob_start();
				$work();
				return false;
			} catch ( \RuntimeException $e ) {
				return true;
			} finally {
				ob_end_clean();
				remove_filter( 'wp_die_handler', $stop );
			}
		};
		$roles = array( 'customer', 'editor', 'shop_manager' );
		foreach ( $roles as $role ) {
			wp_set_current_user( 'shop_manager' === $role ? $manager : $user( $role ) );
			$check( ( 'shop_manager' !== $role ) === $refused( static fn () => StoreWordsScreen::render() ), "AC-5 the screen for a {$role}: " . ( 'shop_manager' === $role ? 'open' : 'refused' ) );
		}
		wp_set_current_user( $manager );
		$check( $refused( static fn () => StoreWordsScreen::post() ), 'AC-5 a post without the screen\'s own token is refused' );

		// ---- The customer emails, one subject and one heading for each language ------------------------------------------------
		foreach ( array( Welcome::EMAIL, 'MizzeySite_Shipped', 'MizzeySite_Review_Invitation' ) as $key ) {
			$mail = null;
			foreach ( WC()->mailer()->get_emails() as $name => $one ) {
				$mail = $name === $key || ( 'MizzeySite_Shipped' === $key && 'mizzey_customer_shipped' === $one->id ) || ( 'MizzeySite_Review_Invitation' === $key && 'mizzey_review_invitation' === $one->id ) ? $one : $mail;
			}
			// The email's settings go back as they were when the scenario ends.
			$kept = get_option( $mail->get_option_key(), null );
			$s->on_finish( static fn () => null === $kept ? delete_option( $mail->get_option_key() ) : update_option( $mail->get_option_key(), $kept ) );
			if ( 'MizzeySite_Review_Invitation' === $key ) {
				// specs/077 slice 2: without a review ask the invitation is the Delivered email alone, under Delivered's
				// subject, so staff's invitation words are read on an order with a published product to review, the invitation on.
				$product = new \WC_Product_Simple();
				$product->set_name( "{$tag} reviewed" );
				$product->set_status( 'publish' );
				$product->set_regular_price( '10' );
				$product->save();
				$s->track_post( $product->get_id() );
				$order->add_product( $product, 1 );
				$order->save();
				$mail->settings = array_merge( $mail->settings, array( 'enabled' => 'yes' ) );
			}
			$read = static fn (): array => array( $mail->get_subject(), $mail->get_heading() );
			$mail->object = Welcome::EMAIL === $key ? null : $order;
			$in   = static function ( string $language ) use ( $mail, $read, $order, $key ): array {
				if ( Welcome::EMAIL === $key ) {
					return Welcome::during( $language, $read );
				}
				$order->update_meta_data( 'wpml_language', $language );
				$order->save();
				return OrderLanguage::during( $order, $read );
			};
			$mail->settings = array_merge( $mail->settings, array( 'subject' => '', 'heading' => '', 'mizzey_subject_ar' => '', 'mizzey_heading_ar' => '' ) );
			$shipped        = array( $in( 'en' ), $in( 'ar' ) );
			$set            = array( 'subject' => "{$tag} English subject", 'heading' => "{$tag} English heading" );
			$mail->settings = array_merge( $mail->settings, $set );
			update_option( $mail->get_option_key(), $mail->settings );
			$check( array( array_values( $set ), $shipped[1] ) === array( $in( 'en' ), $in( 'ar' ) ), "AC-6 {$mail->id}: English words alone leave the Arabic email in Arabic (" . implode( ' / ', $in( 'ar' ) ) . ')' );
			$mail->settings = array_merge( $mail->settings, array( 'mizzey_subject_ar' => "{$tag} عربي", 'mizzey_heading_ar' => "{$tag} عنوان" ) );
			update_option( $mail->get_option_key(), $mail->settings );
			$check( array( array_values( $set ), array( "{$tag} عربي", "{$tag} عنوان" ) ) === array( $in( 'en' ), $in( 'ar' ) ), "AC-6 {$mail->id}: each language has its own" );
			$fields = array_keys( $mail->get_form_fields() );
			$check( array_search( 'mizzey_subject_ar', $fields, true ) === array_search( 'subject', $fields, true ) + 1 && array_search( 'mizzey_heading_ar', $fields, true ) === array_search( 'heading', $fields, true ) + 1, "AC-6 {$mail->id}: the Arabic boxes stand under the English ones on its settings screen" );
		}
		remove_filter( 'pre_wp_mail', $catch, 10 );

		// ---- What the shop claims by itself ------------------------------------------------------------------------------------
		$methods = array();
		$only    = static function () use ( &$methods ): array {
			return $methods;
		};
		add_filter( 'woocommerce_shipping_zone_shipping_methods', $only );
		update_option( ProductPage::RETURNS . 'en', '' );
		update_option( ProductPage::RETURNS_PAGE, '' );
		$page = static fn ( $v ) => '0';
		add_filter( 'pre_option_woocommerce_refund_returns_page_id', $page );
		$box  = static fn (): string => t133_call( ProductBuy::class, 'delivery', array( 'delivery' => array( 'min' => 2, 'max' => 5 ), 'returns' => array() ) );
		$html = $box();
		$check( str_contains( $html, 'Delivery options are shown at checkout.' ) && ! str_contains( $html, 'across Egypt' ), 'AC-7 PDP-14 a store that delivers nowhere does not say it delivers across Egypt' );
		$check( ! str_contains( $html, 'mizzey-buy__returns' ) && ! str_contains( $html, 'Easy returns' ), 'AC-7 PDP-15 with no returns words and no page, nothing is said about returns' );
		$methods = array( new \WC_Shipping_Flat_Rate() );
		$html    = $box();
		$check( str_contains( $html, 'Delivery across Egypt.' ) && ! str_contains( $html, 'Fast' ), 'AC-7 PDP-14 one that delivers everywhere says so, and promises no speed' );
		$check( 1 === preg_match( '/Estimated delivery: <strong[^>]*>\w{3} \d+ \w{3}<\/strong> to <strong/', $html ) || 1 === preg_match( '/Estimated delivery by <strong/', $html ), 'AC-7 PDP-14 a delivery date reads as an estimate: ' . wp_strip_all_tags( DeliveryDates::sentence( array( 'min' => 2, 'max' => 5 ) ) ) );
		$zone  = new \WC_Shipping_Zone();
		$zone->set_zone_name( $tag );
		$zone->add_location( 'EG:EGC', 'state' );
		$zone->save();
		$s->on_finish( static fn () => $zone->delete() );
		remove_filter( 'woocommerce_shipping_zone_shipping_methods', $only );
		$but = static fn ( $list, $raw = null, $allowed = null, $z = null ) => $z instanceof \WC_Shipping_Zone && $z->get_id() === $zone->get_id() ? array( new \WC_Shipping_Flat_Rate() ) : array();
		add_filter( 'woocommerce_shipping_zone_shipping_methods', $but, 10, 4 );
		$check( false === ProductBuy::deliverySays()['egypt'], 'AC-7 PDP-14 a store that delivers to Cairo alone does not claim the whole country' );
		remove_filter( 'woocommerce_shipping_zone_shipping_methods', $but, 10 );
		remove_filter( 'pre_option_woocommerce_refund_returns_page_id', $page );
		$term    = wp_insert_term( "{$tag} Collection", Collections::TAXONOMY );
		$terms[] = (int) $term['term_id'];
		$check( false === ManualOrder::ordered( (int) $term['term_id'], Collections::TAXONOMY ), 'AC-7 SSC-06 a collection nobody put in order does not say the team did' );
		update_post_meta( $product->get_id(), ManualOrder::PREFIX . ManualOrder::original( (int) $term['term_id'], Collections::TAXONOMY ), '1' );
		$check( true === ManualOrder::ordered( (int) $term['term_id'], Collections::TAXONOMY ), 'AC-7 SSC-06 one that staff did says so' );

		return $ok;
	}
);
