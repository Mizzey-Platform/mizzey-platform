<?php
/**
 * t61, product reviews (specs/020-reviews, #309): who may review (D-17: a delivered purchase, one active review per
 * product), enforced on the form post and the REST comments endpoint; every review held for moderation; the rating
 * required; the average from approved reviews; the invitation after delivery, once, in the order's language.
 * In-process. Every product, order, user and comment it makes is removed when it finishes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Reviews\ReviewEligibility;
use MizzeySite\Reviews\ReviewInvitation;
use MizzeySite\Security\SignupCheck;
use MizzeySite\Storefront\ProductDetails;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

/** A customer for the scenario, tracked for removal; 0 when WordPress refuses it. */
function t61_customer( Scenario $s, string $login ): int {
	$id = wp_insert_user( array( 'user_login' => $login, 'user_email' => "{$login}@example.invalid", 'user_pass' => wp_generate_password( 24 ), 'role' => 'customer' ) );
	if ( is_wp_error( $id ) || (int) $id <= 1 ) {
		return 0;
	}
	$s->track_user( (int) $id );
	return (int) $id;
}

/** An order for the customer, in a status. */
function t61_order( Scenario $s, int $customer, \WC_Product $product, string $status, string $email = '' ): \WC_Order {
	$order = wc_create_order( array( 'customer_id' => $customer ) );
	$order->add_product( $product, 1 );
	$order->set_billing_email( '' !== $email ? $email : (string) get_userdata( $customer )->user_email );
	$order->set_billing_first_name( 'Salma' );
	$order->calculate_totals();
	$order->save();
	$s->track_order( $order->get_id() );
	return t61_walk( $order, $status );
}

/** Moves an order along the status model's path to the status (specs/010: no step may be skipped). */
function t61_walk( \WC_Order $order, string $status ): \WC_Order {
	$path = array( 'processing', 'preparing', 'shipped', 'completed' );
	$stop = array_search( $status, $path, true );
	foreach ( array_slice( $path, 0, false === $stop ? 1 : $stop + 1 ) as $step ) {
		$order = wc_get_order( $order->get_id() );
		if ( $order->get_status() !== $step ) {
			$order->update_status( $step );
		}
	}
	return wc_get_order( $order->get_id() );
}

/** A review submitted the way the product page's form does, as the user; the comment id, or the refusal's message. */
function t61_post( int $user, int $product, int $rating ) {
	wp_set_current_user( $user );
	$_POST['rating']          = (string) $rating;
	$_POST['comment_post_ID'] = (string) $product;
	$thrower         = static fn () => static function ( $message ) { throw new \RuntimeException( is_string( $message ) ? $message : 'died' ); };
	add_filter( 'wp_die_handler', $thrower );
	try {
		$id = wp_new_comment( array( 'comment_post_ID' => $product, 'comment_content' => 'Lovely texture.', 'comment_author' => 'Salma', 'comment_author_email' => (string) get_userdata( $user )->user_email, 'comment_author_url' => '', 'user_id' => $user, 'comment_type' => 'review' ), true );
		return is_wp_error( $id ) ? $id->get_error_message() : (int) $id;
	} catch ( \RuntimeException $e ) {
		return $e->getMessage();
	} finally {
		remove_filter( 'wp_die_handler', $thrower );
		unset( $_POST['rating'], $_POST['comment_post_ID'] );
		wp_set_current_user( 0 );
	}
}

run(
	new Scenario( 't61-reviews', 'REV-01 to REV-05: product reviews' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$previous = get_current_user_id();
		$s->on_finish( static function () use ( $previous ) { wp_set_current_user( $previous ); } );
		$comments = array();
		$s->on_finish( static function () use ( &$comments ) { foreach ( $comments as $c ) { wp_delete_comment( $c, true ); } } );
		$mails = array();
		$trap  = static function ( $short, $atts ) use ( &$mails ) { $mails[] = $atts; return true; };
		add_filter( 'pre_wp_mail', $trap, 10, 2 );
		$s->on_finish( static function () use ( $trap ) { remove_filter( 'pre_wp_mail', $trap, 10 ); } );
		$reviews_before = get_option( 'woocommerce_enable_reviews' );
		$s->on_finish( static function () use ( $reviews_before ) { update_option( 'woocommerce_enable_reviews', $reviews_before ); } );
		update_option( 'woocommerce_enable_reviews', 'yes' );
		$tag     = 't61' . wp_rand( 1000, 9999 );
		$cream   = $s->simple_product( 't61 cream', '120', null );
		$balm    = $s->simple_product( 't61 balm', '60', null );
		$keen    = t61_customer( $s, "{$tag}-keen" );
		$waiting = t61_customer( $s, "{$tag}-waiting" );
		$refunded = t61_customer( $s, "{$tag}-refunded" );
		$eligible_rest = t61_customer( $s, "{$tag}-rest" );
		$by_amount     = t61_customer( $s, "{$tag}-amount" );
		t61_order( $s, $keen, $cream, 'completed' );
		t61_order( $s, $waiting, $cream, 'processing' );
		t61_order( $s, $eligible_rest, $cream, 'completed' );
		$free_customer = t61_customer( $s, "{$tag}-free" );
		$free_order    = wc_create_order( array( 'customer_id' => $free_customer ) );
		$free_order->add_product( $cream, 1 );
		foreach ( $free_order->get_items() as $free_item ) {
			$free_item->set_subtotal( 0 );
			$free_item->set_total( 0 );
			$free_item->save();
		}
		$free_order->set_billing_email( (string) get_userdata( $free_customer )->user_email );
		$free_order->calculate_totals( false );
		$free_order->save();
		$s->track_order( $free_order->get_id() );
		t61_walk( $free_order, 'completed' );
		$pair = wc_create_order( array( 'customer_id' => $by_amount ) );
		$pair->add_product( $cream, 1 );
		$pair->add_product( $balm, 1 );
		$pair->set_billing_email( (string) get_userdata( $by_amount )->user_email );
		$pair->calculate_totals();
		$pair->save();
		$s->track_order( $pair->get_id() );
		$pair = t61_walk( $pair, 'completed' );
		foreach ( $pair->get_items() as $pair_id => $pair_item ) {
			if ( (int) $pair_item->get_product_id() === $balm->get_id() ) {
				wc_create_refund( array( 'order_id' => $pair->get_id(), 'amount' => (string) $pair_item->get_total(), 'line_items' => array( $pair_id => array( 'qty' => 0, 'refund_total' => (float) $pair_item->get_total() ) ) ) );
			}
		}
		$back = t61_order( $s, $refunded, $balm, 'completed' );
		$line = (int) array_key_first( $back->get_items() );
		wc_create_refund( array( 'order_id' => $back->get_id(), 'amount' => (string) $back->get_total(), 'line_items' => array( $line => array( 'qty' => 1, 'refund_total' => (float) $back->get_total() ) ) ) );

		// REV-01, REV-02, D-17: who may review.
		$check( null === ReviewEligibility::refusal( $keen, $cream->get_id() ) && ReviewEligibility::NOT_ELIGIBLE === ReviewEligibility::refusal( $waiting, $cream->get_id() ) && ReviewEligibility::NOT_ELIGIBLE === ReviewEligibility::refusal( 0, $cream->get_id() ) && ReviewEligibility::NOT_ELIGIBLE === ReviewEligibility::refusal( $refunded, $balm->get_id() ) && ReviewEligibility::NOT_ELIGIBLE === ReviewEligibility::refusal( $keen, $balm->get_id() ) && null === ReviewEligibility::refusal( $by_amount, $cream->get_id() ) && null === ReviewEligibility::refusal( $free_customer, $cream->get_id() ) && ReviewEligibility::NOT_ELIGIBLE === ReviewEligibility::refusal( $by_amount, $balm->get_id() ), 'REV-01, D-17 a delivered order makes its product reviewable; a processing order, a guest, a line refunded in full (by quantity, or by amount alone) and another product do not; a delivered line that cost nothing counts' );
		$lines_read = 0;
		$count_read = static function ( $items ) use ( &$lines_read ) { $lines_read++; return $items; };
		add_filter( 'woocommerce_order_get_items', $count_read );
		$other_product = ReviewEligibility::refusal( $keen, $balm->get_id() );
		remove_filter( 'woocommerce_order_get_items', $count_read );
		$check( ReviewEligibility::NOT_ELIGIBLE === $other_product && 0 === $lines_read, 'D-309-1 asking about a product none of the customer\'s delivered orders holds loads no order\'s lines (' . $lines_read . ' read)' );

		// The form post: refused for the ineligible, held for moderation for the eligible, once.
		$refused = t61_post( $waiting, $cream->get_id(), 5 );
		$first   = t61_post( $keen, $cream->get_id(), 4 );
		if ( is_int( $first ) ) {
			$comments[] = $first;
		}
		$second  = t61_post( $keen, $cream->get_id(), 5 );
		if ( is_int( $second ) ) {
			$comments[] = $second;
		}
		$held = is_int( $first ) ? get_comment( $first ) : null;
		$check( is_string( $refused ) && false !== strpos( $refused, 'delivered' ) && $held && '0' === (string) $held->comment_approved && is_string( $second ) && false !== strpos( $second, 'already reviewed' ), 'REV-02, REV-03, D-17 the form post refuses a customer without a delivery; a delivered customer\'s review is held for moderation; a second review of the same product is refused (' . ( is_string( $refused ) ? $refused : 'accepted' ) . ')' );

		// A returning commenter, whom WordPress would approve at once, is held too.
		$known_id = wp_insert_comment( array( 'comment_post_ID' => $balm->get_id(), 'comment_content' => 'Earlier, approved.', 'comment_author' => 'Amount', 'comment_author_email' => (string) get_userdata( $by_amount )->user_email, 'user_id' => $by_amount, 'comment_approved' => 1, 'comment_type' => 'review', 'comment_date' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ), 'comment_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) ) );
		$comments[] = (int) $known_id;
		$moderation_before = array( get_option( 'comment_moderation' ), get_option( 'comment_previously_approved' ) );
		$s->on_finish( static function () use ( $moderation_before ) { update_option( 'comment_moderation', $moderation_before[0] ); update_option( 'comment_previously_approved', $moderation_before[1] ); } );
		update_option( 'comment_moderation', '0' );
		update_option( 'comment_previously_approved', '1' );
		$returning = t61_post( $by_amount, $cream->get_id(), 5 );
		if ( is_int( $returning ) ) {
			$comments[] = $returning;
		}
		$check( is_int( $returning ) && '0' === (string) get_comment( $returning )->comment_approved, 'REV-03 a customer with an approved comment before, whom WordPress would publish at once, has the review held for moderation (' . ( is_int( $returning ) ? get_comment( $returning )->comment_approved : $returning ) . ')' );

		// The REST comments endpoint.
		wp_set_current_user( $waiting );
		$request = new \WP_REST_Request( 'POST', '/wp/v2/comments' );
		$request->set_param( 'post', $cream->get_id() );
		$request->set_param( 'content', 'Through the API.' );
		$rest = rest_do_request( $request );
		wp_set_current_user( 0 );
		$direct = ReviewEligibility::checkRest( array( 'comment_post_ID' => $cream->get_id(), 'user_id' => $waiting, 'comment_type' => '' ), $request );
		$check( 403 === $rest->get_status() && is_wp_error( $direct ) && 'mizzey_review_' . ReviewEligibility::NOT_ELIGIBLE === $direct->get_error_code(), 'D-17 the REST comments endpoint refuses a customer without a delivery (' . $rest->get_status() . ' ' . ( $rest->get_data()['code'] ?? '' ) . '), and its insert check refuses them even where the form is open' );

		// The product page: the Reviews tab and approved reviews for everyone; the form's fields only for someone who
		// may review, the reason otherwise.
		$GLOBALS['post'] = get_post( $cream->get_id() );
		setup_postdata( $GLOBALS['post'] );
		$base = array( 'title_reply' => 'Add a review', 'comment_field' => '<textarea name="comment"></textarea>', 'fields' => array( 'author' => 'x' ), 'submit_button' => '<input type="submit" />' );
		wp_set_current_user( $waiting );
		$open_waiting = comments_open( $cream->get_id() );
		$args_waiting = apply_filters( 'woocommerce_product_review_comment_form_args', $base );
		wp_set_current_user( $keen );
		$args_keen = apply_filters( 'woocommerce_product_review_comment_form_args', $base );
		wp_set_current_user( $eligible_rest );
		$args_open = apply_filters( 'woocommerce_product_review_comment_form_args', $base );
		wp_set_current_user( 0 );
		wp_reset_postdata();
		$check( $open_waiting && '' === $args_waiting['comment_field'] && '' === $args_waiting['submit_button'] && false !== strpos( (string) $args_waiting['comment_notes_before'], 'delivered' ) && false !== strpos( (string) $args_waiting['logged_in_as'], 'delivered' ) && false !== strpos( (string) $args_keen['comment_notes_before'], 'already reviewed' ) && 0 === strpos( (string) $args_open['comment_field'], $base['comment_field'] ) && false !== strpos( $args_open['comment_field'], 'name="' . ReviewEligibility::NONCE_FIELD . '"' ), 'D-17 the Reviews tab stays open for everyone; a customer without a delivery, and one who has reviewed, see the reason in place of the form\'s fields; an eligible customer gets the form' );

		// Every route needs a rating; the REST comments endpoint keeps it; one review there too.
		$no_rating = t61_post( $eligible_rest, $cream->get_id(), 0 );
		wp_set_current_user( $eligible_rest );
		// What the product page's script sends: the drawn form's own timing token and trap (specs/070 FR-013), no sooner
		// than a person could.
		$form = ProductDetails::render( wc_get_product( $cream->get_id() ) );
		$carried = two_factor_field( $form, SignupCheck::FIELD_TOKEN );
		$check( '' !== $carried && str_contains( $form, 'name="' . SignupCheck::FIELD_TRAP . '"' ), 'setup: the drawn review form carries the timing token and the trap' );
		sleep( SignupCheck::MIN_AGE + 1 );
		$rest_review = new \WP_REST_Request( 'POST', '/wp/v2/comments' );
		$rest_review->set_param( SignupCheck::FIELD_TOKEN, $carried );
		$rest_review->set_param( SignupCheck::FIELD_TRAP, two_factor_field( $form, SignupCheck::FIELD_TRAP ) );
		$rest_review->set_param( 'post', $cream->get_id() );
		$rest_review->set_param( 'content', 'Through the API, rated.' );
		$unrated = rest_do_request( $rest_review );
		$rest_review->set_param( 'rating', 5 );
		$rated = rest_do_request( $rest_review );
		$rated_id = (int) ( $rated->get_data()['id'] ?? 0 );
		if ( $rated_id > 0 ) {
			$comments[] = $rated_id;
		}
		$rest_review->set_param( 'content', 'And again.' );
		$twice = rest_do_request( $rest_review );
		wp_set_current_user( 0 );
		$check( is_string( $no_rating ) && false !== strpos( $no_rating, 'rating' ) && 400 === $unrated->get_status() && 201 === $rated->get_status() && 5 === (int) get_comment_meta( $rated_id, 'rating', true ) && '0' === (string) get_comment( $rated_id )->comment_approved && 'review' === get_comment( $rated_id )->comment_type && in_array( $twice->get_status(), array( 400, 403 ), true ) && ReviewEligibility::ALREADY_REVIEWED === ReviewEligibility::refusal( $eligible_rest, $cream->get_id() ), 'REV-01, D-17 a review with no rating is refused on the form post and on REST; a rated REST review keeps its rating and is held; a second one is refused (' . $unrated->get_status() . ', ' . $rated->get_status() . ', ' . $twice->get_status() . ')' );

		// WooCommerce's REST reviews endpoint: the same rule, and no publishing without moderation rights.
		$editor = t61_customer( $s, "{$tag}-editor" );
		get_userdata( $editor )->add_cap( 'edit_products' );
		wp_set_current_user( $editor );
		$woo = new \WP_REST_Request( 'POST', '/wc/v3/products/reviews' );
		$woo->set_param( 'product_id', $cream->get_id() );
		$woo->set_param( 'review', 'Five stars, honestly.' );
		$woo->set_param( 'reviewer', 'Someone' );
		$woo->set_param( 'reviewer_email', "{$tag}-someone@example.invalid" );
		$woo->set_param( 'rating', 5 );
		$woo->set_param( 'status', 'approved' );
		$woo_answer = rest_do_request( $woo );
		$approve    = new \WP_REST_Request( 'PUT', '/wc/v3/products/reviews/' . ( is_int( $first ) ? $first : 0 ) );
		$approve->set_param( 'status', 'approved' );
		$approved   = rest_do_request( $approve );
		wp_set_current_user( 0 );
		$check( in_array( $approved->get_status(), array( 401, 403 ), true ) && is_int( $first ) && '1' !== (string) get_comment( $first )->comment_approved, 'D-17 a held review cannot be approved through the REST reviews update of WooCommerce by someone without moderation rights (' . $approved->get_status() . ')' );
		$check( in_array( $woo_answer->get_status(), array( 401, 403 ), true ), 'D-17 WooCommerce\'s REST reviews endpoint refuses a review from someone without moderation rights or a delivery, and an approved status from them (' . $woo_answer->get_status() . ' ' . ( $woo_answer->get_data()['code'] ?? '' ) . ')' );

		// The older nested routes, and WordPress's own comments endpoint, from someone who may edit any product but not
		// moderate: no review written, none approved.
		get_userdata( $editor )->add_cap( 'edit_others_products' );
		get_userdata( $editor )->add_cap( 'edit_published_products' );
		wp_set_current_user( $editor );
		$legacy = new \WP_REST_Request( 'POST', '/wc/v2/products/' . $cream->get_id() . '/reviews' );
		$legacy->set_param( 'review', "{$tag} legacy route review" );
		$legacy->set_param( 'name', 'Someone' );
		$legacy->set_param( 'email', "{$tag}-legacy@example.invalid" );
		$legacy->set_param( 'rating', 5 );
		$legacy_answer = rest_do_request( $legacy );
		$legacy_made   = get_comments( array( 'post_id' => $cream->get_id(), 'search' => "{$tag} legacy route review", 'status' => 'all', 'fields' => 'ids' ) );
		$comments      = array_merge( $comments, array_map( 'intval', $legacy_made ) );
		$legacy_put    = new \WP_REST_Request( 'PUT', '/wc/v1/products/' . $cream->get_id() . '/reviews/' . ( is_int( $first ) ? $first : 0 ) );
		$legacy_put->set_param( 'review', 'Changed.' );
		$legacy_put_answer = rest_do_request( $legacy_put );
		$core_approve = new \WP_REST_Request( 'POST', '/wp/v2/comments/' . ( is_int( $first ) ? $first : 0 ) );
		$core_approve->set_param( 'status', 'approved' );
		$core_answer = rest_do_request( $core_approve );
		// The review's id in the body, another in the address: WordPress acts on the body's.
		$overridden = new \WP_REST_Request( 'PUT', '/wp/v2/comments/999999999' );
		$overridden->set_body_params( array( 'id' => is_int( $first ) ? $first : 0, 'status' => 'approved' ) );
		$override_answer = rest_do_request( $overridden );
		// What the admin's reply with approval, approve and unapprove each check before they change a comment.
		$may_edit = current_user_can( 'edit_comment', is_int( $first ) ? $first : 0 );
		wp_set_current_user( 0 );
		clean_comment_cache( is_int( $first ) ? $first : 0 );
		$check( in_array( $legacy_answer->get_status(), array( 401, 403 ), true ) && array() === $legacy_made && in_array( $legacy_put_answer->get_status(), array( 401, 403 ), true ), 'D-17 WooCommerce\'s older nested reviews routes (v1, v2) neither take a review nor change one from someone without moderation rights (' . $legacy_answer->get_status() . ', ' . $legacy_put_answer->get_status() . ')' );
		$check( is_int( $first ) && in_array( $core_answer->get_status(), array( 401, 403 ), true ) && 200 !== $override_answer->get_status() && ! $may_edit && '0' === (string) get_comment( $first )->comment_approved, 'D-17 a held review cannot be approved by someone who may edit the product but not moderate: not through WordPress\'s REST comments endpoint, with its id in the address or in the body, nor through the admin, which needs the right to edit the review (' . $core_answer->get_status() . ', ' . $override_answer->get_status() . ', ' . ( $may_edit ? 'may edit' : 'may not edit' ) . ')' );

		// One customer's lock for one product is the same in either language, so two submissions at once, one per
		// language, cannot both pass the one-review check.
		$cream_ar = $s->simple_product( 't61 cream ar', '120', null );
		$trid     = (int) apply_filters( 'wpml_element_trid', null, $cream->get_id(), 'post_product' );
		do_action( 'wpml_set_element_language_details', array( 'element_id' => $cream_ar->get_id(), 'element_type' => 'post_product', 'trid' => $trid, 'language_code' => 'ar', 'source_language_code' => 'en' ) );
		$lock_for = new \ReflectionMethod( ReviewEligibility::class, 'lockFor' );
		$lock_for->setAccessible( true );
		$held_lock = new \ReflectionProperty( ReviewEligibility::class, 'lock' );
		$held_lock->setAccessible( true );
		$lock_for->invoke( null, $keen, $cream->get_id() );
		$lock_en = $held_lock->getValue();
		ReviewEligibility::unlock();
		$lock_for->invoke( null, $keen, $cream_ar->get_id() );
		$lock_ar = $held_lock->getValue();
		ReviewEligibility::unlock();
		$check( $trid > 0 && 2 === count( ReviewEligibility::group( $cream_ar->get_id() ) ) && is_string( $lock_en ) && $lock_en === $lock_ar, 'D-17 a customer\'s review lock for a product is one lock across its languages (' . var_export( $lock_en, true ) . ', ' . var_export( $lock_ar, true ) . ')' );

		// REV-01, REV-04: the rating required, and the average from approved reviews only.
		$rating_required = get_option( 'woocommerce_review_rating_required' );
		$before = (float) wc_get_product( $cream->get_id() )->get_average_rating();
		if ( $held ) {
			wp_set_comment_status( $held->comment_ID, 'approve' );
		}
		wp_cache_flush();
		$after = (float) wc_get_product( $cream->get_id() )->get_average_rating();
		$check( 'yes' === $rating_required && 0.0 === $before && 4.0 === $after, "REV-01, REV-04 a rating is required; the average counts approved reviews only ({$before} while held, {$after} once approved)" );

		// REV-05: the invitation after delivery, once, in the order's language.
		$mails  = array();
		$guest  = t61_order( $s, 0, $balm, 'processing', "{$tag}-guest@example.invalid" );
		$to_guest = static function () use ( &$mails, $tag ): array {
			return array_values( array_filter( $mails, static fn ( $m ) => ( $m['to'] ?? '' ) === "{$tag}-guest@example.invalid" && false !== strpos( (string) ( $m['message'] ?? '' ), '#reviews' ) ) );
		};
		$guest  = t61_walk( $guest, 'completed' );
		$sent   = count( $to_guest() );
		ReviewInvitation::delivered( $guest->get_id() );
		$first_mail = $to_guest()[0] ?? array();
		$check( 1 === $sent && 1 === count( $to_guest() ) && "{$tag}-guest@example.invalid" === ( $first_mail['to'] ?? '' ) && false !== strpos( (string) ( $first_mail['message'] ?? '' ), 't61 balm' ) && false !== strpos( (string) ( $first_mail['message'] ?? '' ), '#reviews' ) && '' !== wc_get_order( $guest->get_id() )->get_meta( ReviewInvitation::SENT ), 'REV-05 a delivered order sends one invitation to its billing email, linking its products\' reviews; delivered again, none more' );
		$mails  = array();
		$arabic = wc_create_order( array( 'customer_id' => 0 ) );
		$arabic->add_product( $balm, 1 );
		$arabic->set_billing_email( "{$tag}-ar@example.invalid" );
		$arabic->update_meta_data( 'wpml_language', 'ar' );
		$arabic->calculate_totals();
		$arabic->save();
		$s->track_order( $arabic->get_id() );
		t61_walk( $arabic, 'completed' );
		$invites = array_values( array_filter( $mails, static fn ( $m ) => ( $m['to'] ?? '' ) === "{$tag}-ar@example.invalid" && false !== strpos( (string) ( $m['message'] ?? '' ), '#reviews' ) ) );
		// specs/077 slice 2: the completed email is the Delivered email and carries the review ask, so it is the one checked.
		$subject = (string) ( $invites[0]['subject'] ?? '' );
		$arabic_body = (string) ( $invites[0]['message'] ?? '' );
		// The language is left as found is proven in t172, on the Arabic cash order that really sends at COD collected.
		$check( 1 === count( $invites ) && false !== strpos( $arabic_body, 'dir="rtl"' ) && false !== strpos( $arabic_body, 'تم توصيل طلبك.' ), 'REV-05 the review ask of an Arabic order is in Arabic (' . $subject . ')' );

		return $ok;
	}
);
