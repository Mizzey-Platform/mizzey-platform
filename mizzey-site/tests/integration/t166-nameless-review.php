<?php
/**
 * t166, a nameless account's review (specs/068, sign-up review pass D, items 1 and 2; AUTH-02, REV-01): an account
 * made with no first name has WordPress's display name from its email's part before the @. Its review, posted through
 * the product page's form (/wp-comments-post.php) or the REST comments endpoint (wp/v2/comments), is published under
 * "Mizzey customer", worded in the page's language, and no part of the email shows on the product page in English or
 * Arabic. DisplayName::leaks() counts only an empty value, the login, the whole email or the whole local part, so a
 * display name the shopper chose is never overridden.
 * Every product, order, user and comment it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\DisplayName;
use MizzeySite\Reviews\ReviewEligibility;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_catalogue.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** Letters only, so no piece of the address can match a price, an id or a date on the page. */
function t166_letters( int $length ): string {
	$out = '';
	for ( $i = 0; $i < $length; $i++ ) {
		$out .= chr( 97 + wp_rand( 0, 25 ) );
	}
	return $out;
}

/** A customer made the way WooCommerce makes one from an email alone: the login is the local part, no names. */
function t166_nameless( Scenario $s, string $local, string $password ): \WP_User {
	$id = wp_insert_user( array( 'user_login' => $local, 'user_email' => $local . '@example.invalid', 'user_pass' => $password, 'role' => 'customer' ) );
	if ( is_wp_error( $id ) ) {
		throw new \RuntimeException( 'setup: ' . $id->get_error_message() );
	}
	$s->track_user( (int) $id );
	return get_userdata( (int) $id );
}

/** A delivered order of the product for the customer (the status model's path, no step skipped). */
function t166_delivered( Scenario $s, \WP_User $user, \WC_Product $product ): void {
	$order = wc_create_order( array( 'customer_id' => $user->ID ) );
	$order->add_product( $product, 1 );
	$order->set_billing_email( $user->user_email );
	$order->calculate_totals();
	$order->save();
	$s->track_order( $order->get_id() );
	foreach ( array( 'processing', 'preparing', 'shipped', 'completed' ) as $step ) {
		$order = wc_get_order( $order->get_id() );
		if ( $order->get_status() !== $step ) {
			$order->update_status( $step );
		}
	}
}

/** The reviews part of a product page: from the reviews section to the end, or the whole page when there is none. */
function t166_reviews( string $html ): string {
	$at = strpos( $html, 'id="reviews"' );
	return false === $at ? $html : substr( $html, $at );
}

run(
	new Scenario( 't166-nameless-review', 'AUTH-02, REV-01 (specs/068 pass D items 1, 2): a nameless account\'s review shows no part of its email' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$previous = get_current_user_id();
		$s->on_finish( static function () use ( $previous ) { wp_set_current_user( $previous ); } );
		$comments = array();
		$s->on_finish( static function () use ( &$comments ) { foreach ( $comments as $c ) { wp_delete_comment( (int) $c, true ); } } );
		$trap = static fn () => true;
		add_filter( 'pre_wp_mail', $trap );
		$s->on_finish( static function () use ( $trap ) { remove_filter( 'pre_wp_mail', $trap ); } );
		$reviews_before = get_option( 'woocommerce_enable_reviews' );
		$s->on_finish( static function () use ( $reviews_before ) { update_option( 'woocommerce_enable_reviews', $reviews_before ); } );
		update_option( 'woocommerce_enable_reviews', 'yes' );
		// Sign-ins from this machine count against the sign-in limit; forget them when done.
		$s->on_finish( static function () { foreach ( array( '127.0.0.1', '::1' ) as $ip ) { \MizzeySite\Accounts\PasswordRules::forgetNetwork( $ip ); } } );

		// Item 2: what counts as a leak.
		$probe = new \WP_User();
		$probe->user_login = 'nour.hassan77';
		$probe->user_email = 'Nour.Hassan77@example.invalid';
		$check(
			DisplayName::leaks( '', $probe ) && DisplayName::leaks( '  ', $probe ) && DisplayName::leaks( 'NOUR.HASSAN77', $probe ) && DisplayName::leaks( 'nour.hassan77@example.invalid', $probe ) && DisplayName::leaks( 'Nour.Hassan77', $probe ),
			'item 2: an empty value, the login, the whole email and the whole local part (any case) are leaks'
		);
		$check(
			! DisplayName::leaks( 'Nour', $probe ) && ! DisplayName::leaks( 'Sara', $probe ) && ! DisplayName::leaks( 'Nour Hassan', $probe ) && ! DisplayName::leaks( 'Hassan', $probe ),
			'item 2: a display name the shopper chose ("Nour", "Sara", "Nour Hassan", "Hassan") is not a leak, even when the email holds it'
		);
		$chosen = t166_nameless( $s, 'nour.' . t166_letters( 8 ), wp_generate_password( 24 ) );
		wp_update_user( array( 'ID' => $chosen->ID, 'display_name' => 'Nour', 'first_name' => 'Nour', 'last_name' => 'Hassan' ) );
		DisplayName::follow( $chosen->ID );
		$kept = (string) get_userdata( $chosen->ID )->display_name;
		$check( 'Nour' === $kept, 'item 2: a chosen display name "Nour" is kept when the names are saved (' . $kept . ')' );

		// Item 1: two nameless accounts, each with a delivered order of the product.
		do_action( 'wpml_switch_language', 'en' );
		$product = $s->simple_product( 'Nameless review fixture', '90', null );
		catalogue_as_english( $product->get_id() );
		$arabic = catalogue_duplicate( $s, $product->get_id() );
		$password = wp_generate_password( 24, false );
		$form_user = t166_nameless( $s, t166_letters( 6 ) . '.' . t166_letters( 7 ), $password );
		$rest_user = t166_nameless( $s, t166_letters( 6 ) . '_' . t166_letters( 7 ), $password );
		t166_delivered( $s, $form_user, $product );
		t166_delivered( $s, $rest_user, $product );
		$check( $arabic > 0 && $form_user->display_name === $form_user->user_login, 'setup: the product has its Arabic record; a nameless account\'s display name is its login, the email\'s local part (' . $form_user->display_name . ')' );

		// Through the product page's form, as the browser posts it with script off: what the drawn form carries,
		// its timing token and trap included (specs/070 FR-013), sent no sooner than a person could.
		$signed   = sign_in_account( 'en', $form_user->user_login, $password );
		$page     = two_factor_http( 'GET', get_permalink( $product->get_id() ), array(), $signed['cookies'] );
		$carried  = two_factor_field( $page['body'], SignupCheck::FIELD_TOKEN );
		$rest_in  = sign_in_account( 'en', $rest_user->user_login, $password );
		$rest_pg  = two_factor_http( 'GET', get_permalink( $product->get_id() ), array(), $rest_in['cookies'] );
		$rest_tok = two_factor_field( $rest_pg['body'], SignupCheck::FIELD_TOKEN );
		$check( '' !== $carried && '' !== $rest_tok && str_contains( $page['body'], 'name="' . SignupCheck::FIELD_TRAP . '"' ), 'setup: the product page\'s review form carries the timing token and the trap' );
		sleep( SignupCheck::MIN_AGE + 1 );
		$posted = two_factor_http( 'POST', site_url( '/wp-comments-post.php' ), array( 'comment_post_ID' => (string) $product->get_id(), 'comment' => 'Soft and light.', 'rating' => '5', 'comment_parent' => '0', ReviewEligibility::NONCE_FIELD => two_factor_field( $page['body'], ReviewEligibility::NONCE_FIELD ), SignupCheck::FIELD_TOKEN => $carried, SignupCheck::FIELD_TRAP => two_factor_field( $page['body'], SignupCheck::FIELD_TRAP ) ), $signed['cookies'] );
		$by_form = get_comments( array( 'post_id' => $product->get_id(), 'user_id' => $form_user->ID, 'status' => 'all' ) );
		$form_id = $by_form ? (int) $by_form[0]->comment_ID : 0;
		if ( $form_id ) {
			$comments[] = $form_id;
		}

		// Through the REST comments endpoint, as the signed-in account, carrying what the form's script sends with it.
		wp_set_current_user( $rest_user->ID );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', $product->get_id() );
		$request->set_param( 'content', 'Through the API, rated.' );
		$request->set_param( 'rating', 4 );
		$request->set_param( SignupCheck::FIELD_TOKEN, $rest_tok );
		$request->set_param( SignupCheck::FIELD_TRAP, '' );
		$rest    = rest_do_request( $request );
		wp_set_current_user( 0 );
		$rest_id = (int) ( $rest->get_data()['id'] ?? 0 );
		if ( $rest_id ) {
			$comments[] = $rest_id;
		}

		$pieces = static function ( \WP_User $user ): array {
			$local = strtolower( (string) strtok( (string) $user->user_email, '@' ) );
			return array_merge( array( strtolower( (string) $user->user_email ), $local ), array_filter( preg_split( '/[^a-z0-9]+/', $local ), static fn ( $p ) => strlen( $p ) >= 3 ) );
		};
		$leaked = static function ( string $text, \WP_User ...$users ) use ( $pieces ): array {
			$found = array();
			foreach ( $users as $user ) {
				foreach ( $pieces( $user ) as $piece ) {
					if ( '' !== $piece && false !== stripos( $text, $piece ) ) {
						$found[] = $piece;
					}
				}
			}
			return array_values( array_unique( $found ) );
		};
		$form_author = $form_id ? (string) get_comment( $form_id )->comment_author : '';
		$rest_author = $rest_id ? (string) get_comment( $rest_id )->comment_author : '';
		$check(
			$form_id > 0 && in_array( $posted['status'], array( 302, 303 ), true ) && '' !== $form_author && array() === $leaked( $form_author, $form_user ),
			'item 1: a review posted through /wp-comments-post.php is kept under a name with no part of the email (' . $posted['status'] . ', "' . $form_author . '")'
		);
		$check(
			201 === $rest->get_status() && '' !== $rest_author && array() === $leaked( $rest_author, $rest_user ),
			'item 1: a review posted through wp/v2/comments is kept under a name with no part of the email (' . $rest->get_status() . ', "' . $rest_author . '")'
		);

		// Published, the product page in English and Arabic, read as a visitor.
		foreach ( array( $form_id, $rest_id ) as $id ) {
			if ( $id ) {
				wp_set_comment_status( $id, 'approve' );
			}
		}
		\WC_Comments::clear_transients( $product->get_id() );
		\MizzeySite\Storefront\ProductReviews::forget();
		$pages = array(
			'en' => array( get_permalink( $product->get_id() ), 'Mizzey customer' ),
			'ar' => array( $arabic > 0 ? (string) apply_filters( 'wpml_permalink', get_permalink( $arabic ), 'ar' ) : '', 'عميل ميزي' ),
		);
		foreach ( $pages as $lang => list( $url, $placeholder ) ) {
			$html     = '' !== $url ? (string) wp_remote_retrieve_body( wp_remote_get( $url, array( 'timeout' => 60 ) ) ) : ''; // storefront-guard: exempt, the raw markup is what is read.
			$reviews  = t166_reviews( $html );
			$found    = $leaked( $html, $form_user, $rest_user );
			$whole    = substr_count( $reviews, $placeholder );
			$split    = 'en' === $lang ? false !== strpos( $reviews, 'Mizzey c.' ) : false !== strpos( $reviews, 'عميل م.' );
			$check(
				'' !== $html && array() === $found && $whole >= 2 && ! $split && false === strpos( $reviews, 'A customer' ),
				"item 1 ({$lang}): the product page shows both reviews under \"{$placeholder}\", whole ({$whole} times), and no part of either email anywhere on the page (" . ( $found ? implode( ', ', $found ) : 'none' ) . ')'
			);
		}

		// Item 10: a nameless account's header control is named "Account" once, not "Account: Account".
		$home    = two_factor_http( 'GET', home_url( '/' ), array(), $signed['cookies'] );
		$control = is_array( $home ) ? (string) ( $home['body'] ?? '' ) : '';
		$button = preg_match( '#<(?:button|a)\b[^>]*mizzey-header__account[^>]*>(.*?)</(?:button|a)>#s', $control, $m ) ? $m[1] : '';
		$heard  = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $button ) ) );
		$check( '' !== $control && 'Account' === $heard, 'item 10: a nameless account\'s account control reads "' . $heard . '"' );

		return $ok;
	}
);
