<?php
/**
 * t186, spec 076 slice 1: the saved list's data and server actions, in process, on the real cart, table, accounts and
 * REST dispatcher, with a stock source answering from a table (an unknown item answers 7919, a figure no answer may
 * carry). Run through run.py --only t186 on the disposable local site.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartLimits;
use MizzeySite\Cart\SavedForLater;
use MizzeySite\Cart\SavedRoutes;
use MizzeySite\Cart\SavedStore;
use MizzeySite\Marketing\Events;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Stock\FixtureStockSource;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockSource;
use MizzeySite\Stock\StockSourceRefused;
use MizzeySite\Stock\StockSourceUnavailable;
use MizzeySite\Wishlist\Wishlist;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_catalogue.php';
require_once __DIR__ . '/_sign_in.php';
require_once __DIR__ . '/_two_factor.php';

/** Answers from a table; anything else holds 7919. */
final class T161Source implements StockSource {
	/** @var array<int,int> */
	public array $levels = array();
	public bool $down    = false;
	public int $calls    = 0;
	public function name(): string { return 't186'; }
	public function level( StockItem $item ): int {
		++$this->calls;
		if ( $this->down ) {
			throw new StockSourceUnavailable( 'down' );
		}
		return $this->levels[ $item->id ] ?? 7919;
	}
	public function adjust( StockItem $item, int $delta, string $operationKey ): int { throw new StockSourceRefused( 'read only' ); }
}

/** Fails the scenario if an answer carries a stock figure (as a whole number: a token or an id may hold its digits) or a private field. */
function t186_public( array $answer ): bool {
	$found = preg_match( '/(?<![0-9a-z])7919(?![0-9a-z])|"(?:stock|stock_quantity|owner_id|owner_type|undo_hash|options_hash)"/i', $said = (string) wp_json_encode( $answer ), $at, PREG_OFFSET_CAPTURE );
	if ( $found ) {
		echo '      an answer carries: ' . substr( $said, max( 0, $at[0][1] - 80 ), 160 ) . "\n";
	}
	return ! $found;
}

function t186_rest( string $route, array $body, ?string $nonce, string $origin, array $headers = array() ): \WP_REST_Response {
	$request = new \WP_REST_Request( 'POST', '/mizzey/v1/saved' . $route );
	$request->set_header( 'Origin', $origin );
	foreach ( $headers as $name => $value ) {
		$request->set_header( $name, $value );
	}
	if ( null !== $nonce ) {
		$request->set_header( 'X-Mizzey-Nonce', $nonce );
	}
	$request->set_body_params( $body );
	return rest_ensure_response( rest_do_request( $request ) );
}

/** One request to this site over real HTTP, as the shopper's browser sends it, with the cookies given. */
function t186_http( string $method, string $url, string $cookie, $body = null, array $headers = array() ): array {
	$r = wp_remote_request( $url, array( 'method' => $method, 'timeout' => 60, 'redirection' => 0, 'sslverify' => false, 'body' => $body, 'headers' => $headers + array( 'Origin' => home_url(), 'Sec-Fetch-Site' => 'same-origin', 'Cookie' => $cookie ) ) ); // storefront-guard: exempt, the cart's own requests over HTTP, not storefront pages.
	if ( is_wp_error( $r ) ) {
		return array( 'status' => 0, 'data' => null, 'headers' => array(), 'cookies' => array() );
	}
	return array(
		'status'  => (int) wp_remote_retrieve_response_code( $r ),
		'data'    => json_decode( (string) wp_remote_retrieve_body( $r ), true ),
		'headers' => array_change_key_case( (array) wp_remote_retrieve_headers( $r )->getAll(), CASE_LOWER ),
		'cookies' => wp_remote_retrieve_cookies( $r ),
	);
}

run(
	new Scenario( 't186-save-for-later', '076 AC-1 to AC-10, server side: saves, expiry, eviction, stock, quantity, merge, Wishlist, request checks' ),
	static function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = static function ( bool $pass, string $label ) use ( &$ok, $s ): void {
			$s->note( ( $pass ? 'PASS  ' : 'FAIL  ' ) . $label );
			$ok = $ok && $pass;
		};
		sign_in_options( $s, array( FixtureStockSource::OPTION => 'no', 'woocommerce_calc_taxes' => 'no' ) );
		$source = new T161Source();
		$bind   = static fn () => $source;
		add_filter( StockGateway::SOURCE_FILTER, $bind, 50 );
		$before   = array( $_COOKIE, $_SERVER, $_POST, $_REQUEST, get_current_user_id() );
		$owners   = array();
		$counters = array();
		$s->on_finish( static function () use ( $bind, $before, &$owners, &$counters, $wpdb ): void {
			remove_filter( StockGateway::SOURCE_FILTER, $bind, 50 );
			foreach ( array_unique( $owners ) as $owner ) {
				$wpdb->delete( SavedStore::table(), array( 'owner_id' => (string) $owner ) );
			}
			foreach ( array_unique( $counters ) as $key ) {
				WindowCounter::forget( $key );
			}
			list( $_COOKIE, $_SERVER, $_POST, $_REQUEST, $user ) = $before;
			wp_set_current_user( $user );
			do_action( 'wpml_switch_language', 'en' );
			if ( WC()->cart ) {
				WC()->cart->empty_cart( false );
			}
			if ( WC()->session ) {
				WC()->session->set( Events::SESSION, null );
				WC()->session->set( 'mizzey_wishlist_choices', null );
			}
		} );
		wp_set_current_user( 0 );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		$_SERVER['REMOTE_ADDR'] = '192.0.2.' . wp_rand( 1, 254 );
		$_SERVER['HTTP_ORIGIN'] = home_url();
		$counters[]             = CartLimits::key( 'saved_address', RecoveryLimiter::address() );
		if ( ! WC()->cart ) {
			wc_load_cart();
		}
		$cart = WC()->cart;
		// The cart as a browser leaves it at the end of a request, so the move's fresh read inside the lock finds it.
		$empty = static function () use ( $cart ): void {
			$cart->empty_cart( true );
			WC()->session->save_data();
		};
		Events::drain();
		$empty();

		$tag    = 't186-' . wp_rand( 100000, 999999 );
		$lamp   = catalogue_simple( $s, "$tag-lamp", "$tag lamp" );
		$vase   = catalogue_simple( $s, "$tag-vase", "$tag vase" );
		$shirt  = catalogue_variable( $s, "$tag-shirt", array( "$tag-s", "$tag-l" ) );
		$large  = (int) wc_get_product( $shirt )->get_children()[1];
		$arabic = catalogue_duplicate( $s, $lamp );
		list( $account ) = two_factor_user( $s, 'customer' );
		list( $other )   = two_factor_user( $s, 'customer' );
		list( $third )   = two_factor_user( $s, 'customer' );
		$owners          = array( $account->ID, $other->ID, $third->ID );
		$track_guest     = static function () use ( &$owners, &$counters ): void {
			if ( isset( $_COOKIE[ SavedForLater::COOKIE ] ) ) {
				$hash       = hash( 'sha256', (string) $_COOKIE[ SavedForLater::COOKIE ] );
				$owners[]   = $hash;
				$counters[] = CartLimits::key( 'saved_owner', 'guest_' . $hash );
			}
		};
		$public = true;
		$change = static function ( string $action, array $args ) use ( &$public, $track_guest ): array {
			$answer = SavedForLater::change( $action, $args );
			$track_guest();
			$public = $public && t186_public( $answer );
			return $answer;
		};
		$items = static function () use ( &$public ): array {
			$rows   = SavedForLater::items();
			$public = $public && t186_public( $rows );
			return $rows;
		};
		$add = static function ( int $id, int $qty ) use ( $cart ): string {
			$product = wc_get_product( $id );
			$parent  = $product instanceof \WC_Product_Variation ? $product->get_parent_id() : $id;
			$key     = (string) $cart->add_to_cart( $parent, $qty, $product instanceof \WC_Product_Variation ? $id : 0, $product instanceof \WC_Product_Variation ? $product->get_variation_attributes() : array() );
			wc_clear_notices();
			$cart->calculate_totals();
			Events::drain(); // Setup: WooCommerce's own add_to_cart event is not the action under test.
			WC()->session->save_data();
			return $key;
		};
		// Each action reads the session as the last request stored it, so a drained queue is stored too, as a request's end would.
		$events = static function (): array {
			$drained = array_column( Events::drain(), 'event' );
			WC()->session->save_data();
			return $drained;
		};
		$row    = static fn ( int $id ): ?array => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', SavedStore::table(), $id ), ARRAY_A );

		$check( SavedStore::ready() && 'daily' === wp_get_schedule( SavedStore::SWEEP ), 'AC-4 the table is installed and the daily clean-up is scheduled' );

		// A notice's sentence: the name isolated in the page's direction, cut at a word with an ellipsis when it is long.
		$says = static function ( array $answer, int $id, string $rest ): bool {
			$name = html_entity_decode( wc_get_product( $id )->get_name(), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			return (bool) preg_match( '/^\x{2066}(.+)\x{2069}' . preg_quote( $rest, '/' ) . '$/u', (string) ( $answer['message'] ?? '' ), $m )
				&& ( mb_strlen( $name ) <= 24 ? $m[1] === $name : ( mb_strlen( $m[1] ) <= 24 && str_ends_with( $m[1], "\u{2026}" ) && str_starts_with( $name, mb_substr( $m[1], 0, -1 ) ) ) );
		};

		// ---- AC-1, AC-2: a guest saves a whole line ------------------------------------------------------------------
		$check( array() === $items() && ! isset( $_COOKIE[ SavedForLater::COOKIE ] ), 'AC-2 viewing the empty list sets no guest key' );
		$refused = $change( 'save', array( 'key' => str_repeat( 'a', 32 ) ) );
		$check( 404 === $refused['status'] && ! isset( $_COOKIE[ SavedForLater::COOKIE ] ), 'AC-2 a guest save that fails sets no guest key' );
		$events();
		$key   = $add( $lamp, 2 );
		$first = $change( 'save', array( 'key' => $key, 'request' => wp_generate_uuid4() ) );
		$guest = (string) ( $_COOKIE[ SavedForLater::COOKIE ] ?? '' );
		$saved = $row( (int) ( $first['id'] ?? 0 ) );
		$check( 200 === $first['status'] && $cart->is_empty() && ! isset( $cart->get_removed_cart_contents()[ $key ] ) && 2 === (int) ( $saved['quantity'] ?? 0 ),
			'AC-1 Save for later moves the whole line (2) out of the cart, and the cart Undo cannot bring it back' );
		$check( 64 === strlen( $guest ) && hash( 'sha256', $guest ) === ( $saved['owner_id'] ?? '' ) && 'guest' === ( $saved['owner_type'] ?? '' )
			&& 30 * DAY_IN_SECONDS === (int) $saved['expires_at'] - (int) $saved['saved_at'],
			'AC-2 AC-4 the guest key is stored only as its hash, and a guest save lasts 30 days' );
		$check( array( 'cart_item_saved' ) === $events(), 'FR-009 one cart_item_saved event' );
		$check( $says( $first, $lamp, ' saved for later.' ), 'fix 15 the save says "<Product name> saved for later." as the board, the name shortened and in the page\'s direction' );

		// ---- AC-10: a retried request records no duplicate outcome -------------------------------------------------
		$request = wp_generate_uuid4();
		$key     = $add( $vase, 1 );
		$once    = $change( 'save', array( 'key' => $key, 'request' => $request ) );
		$twice   = $change( 'save', array( 'key' => $key, 'request' => $request ) );
		$check( 200 === $once['status'] && $once === $twice && 2 === count( $items() ) && array( 'cart_item_saved' ) === $events(),
			'AC-10 the same request sent twice gives the same answer, one row and one event' );

		// ---- AC-1: a variation keeps its chosen options ------------------------------------------------------------
		$key       = $add( $large, 1 );
		$variation = $change( 'save', array( 'key' => $key ) );
		$shown     = $items()[0];
		$check( 200 === $variation['status'] && $shown['id'] === $variation['id'] && $large === $shown['variation_id'] && array( array( 'label' => 'Size', 'value' => 'Large' ) ) === $shown['options'],
			'AC-1 a variation is saved with its options by the product\'s own attribute names, newest first' );
		$events();

		// ---- AC-2: another shopper cannot read or change the save ---------------------------------------------------
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		$stranger = $change( 'remove', array( 'id' => $first['id'] ) );
		$check( array() === $items() && 404 === $stranger['status'] && null !== $row( $first['id'] ), 'AC-2 a shopper without the key sees nothing and cannot remove it' );
		wp_set_current_user( $other->ID );
		$check( array() === $items() && 404 === $change( 'cart', array( 'id' => $first['id'] ) )['status'] && null !== $row( $first['id'] ), 'AC-2 another account sees nothing and cannot move it' );
		wp_set_current_user( 0 );
		$_COOKIE[ SavedForLater::COOKIE ] = $guest;
		$check( 3 === count( $items() ), 'AC-2 the guest sees their three saves in the same session' );
		$events();

		// ---- AC-5: price and availability, never a stock figure -----------------------------------------------------
		$lamp_product = wc_get_product( $lamp );
		$lamp_product->set_regular_price( '120' );
		$lamp_product->save();
		$source->levels[ $lamp ] = 0;
		$by_id = static fn ( array $rows, int $id ): array => array_values( array_filter( $rows, static fn ( $r ) => $r['id'] === $id ) )[0] ?? array();
		$out   = $by_id( $items(), $first['id'] );
		$check( 'rose' === $out['price_change'] && str_contains( (string) $out['was'], '100' ) && str_contains( (string) $out['price'], '120' ) && 'not_available' === $out['availability'] && 'Not available now' === $out['label'],
			'AC-5 a raised price shows the saved one, and an empty item reads "Not available now" and stays saved' );
		$source->levels[ $lamp ] = 5;
		$counted = SavedForLater::count();
		$back    = $by_id( $items(), $first['id'] );
		$check( 3 === $counted && 'available' === $back['availability'] && 'Back in stock' === $back['label'] && '' === $by_id( $items(), $first['id'] )['label'],
			'AC-5 a detected return reads "Back in stock" once, and counting the list does not use it up' );
		$source->down  = true;
		$source->calls = 0;
		$unsure        = $items();
		$source->down  = false;
		$check( 3 === $source->calls && array( 'unconfirmed' ) === array_values( array_unique( array_column( $unsure, 'availability' ) ) ) && str_contains( (string) ( $unsure[0]['label'] ?? '' ), 'could not confirm' ),
			'AC-5 with the stock source down the list asks once for each row and reads 072\'s "could not confirm"' );
		$check( '' === $by_id( $items(), $first['id'] )['label'], 'AC-5 an unconfirmed answer does not mark a row unavailable, so no false "Back in stock" follows' );
		wp_update_post( array( 'ID' => $arabic, 'post_status' => 'draft' ) );
		do_action( 'wpml_switch_language', 'ar' );
		$draft = $by_id( $items(), $first['id'] );
		do_action( 'wpml_switch_language', 'en' );
		wp_update_post( array( 'ID' => $arabic, 'post_status' => 'publish' ) );
		$check( $arabic > 0 && 'available' === ( $draft['availability'] ?? '' ) && $lamp === ( $draft['product_id'] ?? 0 ), 'AC-5 a draft Arabic translation shows the published default-language record, not "No longer sold"' );
		$lamp_product->set_regular_price( '100' );
		$lamp_product->save();
		$vase_product = wc_get_product( $vase );
		$vase_product->set_status( 'draft' );
		$vase_product->save();
		$gone = $by_id( $items(), $once['id'] );
		$check( 'no_longer_sold' === $gone['availability'] && 'No longer sold' === $gone['label'], 'AC-5 a delisted product reads "No longer sold"' );
		$removed_gone = $change( 'remove', array( 'id' => $once['id'] ) );
		$check( 200 === $removed_gone['status'], 'AC-5 a product no longer sold stays removable' );
		$doomed = catalogue_variable( $s, "$tag-gone", array( "$tag-gs", "$tag-gl" ) );
		$key    = $add( (int) wc_get_product( $doomed )->get_children()[0], 1 );
		$lost   = $change( 'save', array( 'key' => $key ) );
		foreach ( wc_get_product( $doomed )->get_children() as $child ) {
			wp_delete_post( (int) $child, true );
		}
		wp_delete_post( $doomed, true );
		try {
			$deleted = $by_id( $items(), (int) ( $lost['id'] ?? 0 ) );
			$dropped = $change( 'remove', array( 'id' => (int) ( $lost['id'] ?? 0 ) ) );
		} catch ( \Throwable $e ) {
			$deleted = array( 'error' => $e->getMessage() );
			$dropped = array( 'status' => 0 );
		}
		$check( 'no_longer_sold' === ( $deleted['availability'] ?? '' ) && 'No longer sold' === ( $deleted['label'] ?? '' ) && 200 === $dropped['status'],
			'AC-5 a deleted variable product reads "No longer sold" and stays removable' );
		$vase_product->set_status( 'publish' );
		$vase_product->save();
		$events();

		// ---- AC-7: remove and Undo -----------------------------------------------------------------------------------
		$expiry  = (int) $row( $first['id'] )['expires_at'];
		$removed = $change( 'remove', array( 'id' => $first['id'] ) );
		$count   = count( $items() );
		$undone  = $change( 'undo', array( 'id' => $first['id'], 'token' => (string) ( $removed['token'] ?? '' ) ) );
		$check( 200 === $removed['status'] && 1 === $count && 200 === $undone['status'] && 2 === count( $items() ) && $expiry === (int) $row( $first['id'] )['expires_at'],
			'AC-7 Remove takes only the chosen save, and Undo in time restores it with its original expiry' );
		$check( $says( $removed, $lamp, ' removed from your saved items.' ),
			'fix 15 a removal says "<Product name> removed from your saved items." as the board' );
		$check( array( 'saved_item_removed', 'remove_undone' ) === $events(), 'FR-009 one saved_item_removed and one remove_undone event' );
		$again   = wp_generate_uuid4();
		$removal = $change( 'remove', array( 'id' => $first['id'], 'request' => $again ) );
		$repeat  = $change( 'remove', array( 'id' => $first['id'], 'request' => $again ) );
		$kept    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE answer LIKE %s', SavedStore::receipts(), '%token%' ) );
		$check( 200 === $removal['status'] && '' !== ( $removal['token'] ?? '' ) && 200 === $repeat['status'] && ! isset( $repeat['token'] ) && 0 === $kept,
			'AC-10 a repeated Remove answers again without the Undo token, which is never kept' );
		$change( 'undo', array( 'id' => $first['id'], 'token' => (string) ( $removal['token'] ?? '' ) ) );
		$events();
		$late = $change( 'remove', array( 'id' => $first['id'] ) );
		$wpdb->update( SavedStore::table(), array( 'undo_until' => time() - 1 ), array( 'id' => $first['id'] ) );
		$check( 200 !== $change( 'undo', array( 'id' => $first['id'], 'token' => (string) ( $late['token'] ?? '' ) ) )['status'] && 1 === count( $items() ) && null === $row( $first['id'] ),
			'AC-7 after its time Undo cannot restore it and the row is gone' );
		$change( 'undo', array( 'id' => $once['id'], 'token' => (string) ( $removed_gone['token'] ?? '' ) ) );
		$events();

		// ---- AC-6: Move to cart validates the combined quantity, asking the stock adapter once ---------------------
		$key   = $add( $lamp, 2 );
		$pair  = $change( 'save', array( 'key' => $key ) );
		$add( $lamp, 1 );
		$source->levels[ $lamp ] = 2;
		$source->calls           = 0;
		$retry = wp_generate_uuid4();
		$short = $change( 'cart', array( 'id' => $pair['id'], 'request' => $retry ) );
		$check( 409 === $short['status'] && 'Not that many are available. Choose a lower quantity.' === ( $short['message'] ?? '' ) && ! array_key_exists( 'offer', $short )
			&& 1 === $cart->get_cart_contents_count() && null !== $row( $pair['id'] ),
			'AC-6 one in the cart and two saved with two available: refused with no figure and no offer, and the save stays' );
		$check( 1 === $source->calls, 'AC-6 a refused move asks the stock adapter once' );
		$check( in_array( 'saved_action_blocked', $events(), true ), 'FR-009 a refusal records saved_action_blocked' );
		$source->levels[ $lamp ] = 1;
		$none = $change( 'cart', array( 'id' => $pair['id'] ) );
		$check( 409 === $none['status'] && 'unavailable' === ( $none['code'] ?? '' ) && ! array_key_exists( 'offer', $none ) && null !== $row( $pair['id'] ), 'AC-6 nothing more available: refused and the save stays' );
		$source->down = true;
		$unsure       = $change( 'cart', array( 'id' => $pair['id'] ) );
		$check( 409 === $unsure['status'] && str_contains( (string) $unsure['message'], 'could not confirm' ) && null !== $row( $pair['id'] ) && 1 === $cart->get_cart_contents_count(),
			'AC-6 availability that cannot be confirmed keeps the save with 072\'s "could not confirm" answer' );
		$source->down            = false;
		$source->levels[ $lamp ] = 3;
		$events();
		$tab_one = $change( 'cart', array( 'id' => $pair['id'], 'request' => $retry ) );
		$tab_two = $change( 'cart', array( 'id' => $pair['id'], 'request' => wp_generate_uuid4() ) );
		$check( 200 === $tab_one['status'] && 3 === $cart->get_cart_contents_count() && null === $row( $pair['id'] ),
			'AC-6 AC-10 the refused request retried with three available moves: a refusal is not kept as the answer, and the save leaves' );
		$check( 404 === $tab_two['status'] && 3 === $cart->get_cart_contents_count(), 'AC-6 a second tab restoring the same save adds nothing' );
		$check( 1 === count( array_keys( $events(), 'saved_item_restored', true ) ), 'FR-009 one saved_item_restored event for two tabs' );
		$empty();
		$key   = $add( $lamp, 2 );
		$lower = $change( 'save', array( 'key' => $key ) );
		$whole = $row( (int) $lower['id'] );
		$source->levels[ $lamp ] = 1;
		$moved = $change( 'cart', array( 'id' => $lower['id'], 'quantity' => 1 ) );
		$left  = $row( (int) $lower['id'] );
		$check( 200 === $moved['status'] && 1 === $cart->get_cart_contents_count() && 1 === ( $moved['remaining'] ?? 0 ) && 1 === (int) ( $left['quantity'] ?? 0 )
			&& $whole['saved_at'] === $left['saved_at'] && $whole['expires_at'] === $left['expires_at'] && $whole['unit_price'] === $left['unit_price'],
			'AC-6 a lower quantity moves and the rest stays saved with its time, expiry and price' );
		// One in the cart and one saved, sold individually: nothing more fits, so no lower quantity to offer (no stepper).
		$lamp_product = wc_get_product( $lamp );
		$lamp_product->set_sold_individually( true );
		$lamp_product->save();
		$full = $change( 'cart', array( 'id' => $lower['id'] ) );
		$lamp_product->set_sold_individually( false );
		$lamp_product->save();
		$check( 409 === $full['status'] && 'full' === ( $full['code'] ?? '' ) && 'Your cart already has as many of this item as it can take. It stays in your saved items.' === ( $full['message'] ?? '' )
			&& 1 === $cart->get_cart_contents_count() && null !== $row( (int) $lower['id'] ),
			'AC-6 sold individually and already in the cart: refused as full (no lower quantity to choose), and the save stays' );
		// The cart's line already at its most (the shop's maximum, here one): nothing more fits either.
		$at_most = static fn () => 1;
		add_filter( 'woocommerce_store_api_product_quantity_maximum', $at_most );
		$capped = $change( 'cart', array( 'id' => $lower['id'] ) );
		remove_filter( 'woocommerce_store_api_product_quantity_maximum', $at_most );
		$check( 409 === $capped['status'] && 'full' === ( $capped['code'] ?? '' ) && 1 === $cart->get_cart_contents_count() && null !== $row( (int) $lower['id'] ),
			'AC-6 the cart\'s line already at its maximum: refused as full, and the save stays' );
		$lamp_product = wc_get_product( $lamp );
		$lamp_product->set_regular_price( '90' );
		$lamp_product->save();
		$empty();
		$source->levels[ $lamp ] = 5;
		$key    = $add( $lamp, 1 );
		$cheap  = $change( 'save', array( 'key' => $key ) );
		$wpdb->update( SavedStore::table(), array( 'unit_price' => 100 ), array( 'id' => $cheap['id'] ) );
		$priced = $change( 'cart', array( 'id' => $cheap['id'] ) );
		$check( 200 === $priced['status'] && str_contains( (string) ( $priced['message'] ?? '' ), 'Price changed' ), 'FR-005 a move at a different price says "Price changed"' );
		$empty();
		$events();

		// ---- Fix round of 22 December: Undo of a save puts the line back in its old place; Move to cart adds at the end
		$add( $lamp, 1 );
		$middle = $add( $vase, 1 );
		$add( $large, 1 );
		$order = array_keys( $cart->get_cart() );
		$held  = $change( 'save', array( 'key' => $middle ) );
		$back  = $change( 'cart', array( 'id' => $held['id'] ?? 0, 'undo' => true ) );
		$check( 200 === $back['status'] && $order === array_keys( $cart->get_cart() ), 'fix round: Undo of a save returns the middle line to its old place' );
		$held = $change( 'save', array( 'key' => $middle ) );
		$last = $change( 'cart', array( 'id' => $held['id'] ?? 0 ) );
		$check( 200 === $last['status'] && array( $order[0], $order[2], $order[1] ) === array_keys( $cart->get_cart() ), 'fix round: a plain Move to cart adds the line at the end' );
		// The same line added again before the Undo: it joins that line where it stands now, and nothing else moves.
		$held  = $change( 'save', array( 'key' => $middle ) );
		$again = $add( $vase, 1 );
		$order = array_keys( $cart->get_cart() );
		$back  = $change( 'cart', array( 'id' => $held['id'] ?? 0, 'undo' => true ) );
		$check( 200 === $held['status'] && $middle === $again && 200 === $back['status'] && $order === array_keys( $cart->get_cart() )
			&& 2 === (int) ( $cart->get_cart_item( $middle )['quantity'] ?? 0 ) && null === $row( (int) ( $held['id'] ?? 0 ) ),
			'fix round: Undo with the same line already back in the cart joins it (2) and leaves the order as it is' );
		$empty();
		$events();

		// ---- AC-8: Move to Wishlist ----------------------------------------------------------------------------------
		$guest_try = $change( 'wishlist', array( 'id' => $variation['id'] ) );
		$check( 403 === $guest_try['status'] && null !== $row( $variation['id'] ), 'AC-8 a guest cannot move a save to the Wishlist and the save stays' );

		// ---- AC-3: merge on sign-in, newest record kept in full, once -------------------------------------------------
		wp_set_current_user( $account->ID );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		do_action( 'wpml_switch_language', 'en' );
		$key    = $add( $lamp, 1 );
		$mine   = $change( 'save', array( 'key' => $key ) );
		$stored = $row( (int) $mine['id'] );
		$check( 180 * DAY_IN_SECONDS === (int) $stored['expires_at'] - (int) $stored['saved_at'] && (string) $account->ID === $stored['owner_id'], 'AC-4 an account save lasts 180 days' );
		$wpdb->update( SavedStore::table(), array( 'saved_at' => time() - 100, 'expires_at' => time() - 100 + 180 * DAY_IN_SECONDS ), array( 'id' => $mine['id'] ) );
		wp_set_current_user( 0 );
		$_COOKIE[ SavedForLater::COOKIE ] = $guest;
		do_action( 'wpml_switch_language', 'ar' );
		$key   = $add( $arabic ?: $lamp, 3 );
		$newer = $change( 'save', array( 'key' => $key ) );
		do_action( 'wpml_switch_language', 'en' );
		$guest_rows = count( $items() );
		$events();
		wp_set_current_user( $account->ID );
		$merged = SavedForLater::merge( $account->ID );
		$after  = $items();
		$lamps  = array_values( array_filter( $after, static fn ( $r ) => $lamp === $r['product_id'] ) );
		$check( $arabic > 0 && 200 === $newer['status'] && 1 === count( $lamps ) && 3 === $lamps[0]['quantity'] && count( $after ) === $guest_rows + 0,
			'AC-3 the same item saved in English on the account and later in Arabic as a guest leaves one row with the guest\'s quantity' );
		$check( ! isset( $_COOKIE[ SavedForLater::COOKIE ] ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_id = %s', SavedStore::table(), hash( 'sha256', $guest ) ) ),
			'AC-3 the guest saves are cleared once joined' );
		$check( 0 === SavedForLater::merge( $account->ID ) && array( 'guest_saves_merged' ) === $events() && $merged >= 1, 'AC-3 sign-in joins the lists once and records one guest_saves_merged event' );
		list( $fresh ) = two_factor_user( $s, 'customer' );
		$owners[]      = $fresh->ID;
		wp_set_current_user( 0 );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		$key     = $add( $vase, 1 );
		$joining = $change( 'save', array( 'key' => $key ) );
		wp_set_current_user( $fresh->ID );
		do_action( 'woocommerce_cart_loaded_from_session', $cart );
		$joined = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_type = %s AND owner_id = %s', SavedStore::table(), 'account', (string) $fresh->ID ) );
		$check( 200 === $joining['status'] && 1 === $joined && ! isset( $_COOKIE[ SavedForLater::COOKIE ] ), 'AC-3 a new account\'s cart loading joins the guest saves (registration, and sign-in by the same hook)' );
		wp_set_current_user( $account->ID );
		$events();

		// ---- AC-8: a signed-in shopper moves a save to the Wishlist ---------------------------------------------------
		$moving = array_values( array_filter( $after, static fn ( $r ) => $large === $r['variation_id'] ) )[0] ?? array( 'id' => 0 );
		Wishlist::add( $large );
		$cart_before = $cart->get_cart_contents_count();
		$to_list     = $change( 'wishlist', array( 'id' => $moving['id'] ) );
		$choices     = (array) get_user_meta( $account->ID, '_mizzey_wishlist_choices', true );
		$check( 200 === $to_list['status'] && 1 === count( array_keys( Wishlist::ids(), $large, true ) ) && null === $row( $moving['id'] ) && $cart_before === $cart->get_cart_contents_count(),
			'AC-8 the save goes to the Wishlist once, the save leaves and the cart stays as it was' );
		$check( isset( $choices[ $large ]['attribute_size'] ), 'FR-006 the Wishlist entry keeps the chosen options' );
		$events();

		// ---- AC-4: the 51st save drops the oldest with a count, on save and on merge ---------------------------------
		$table = SavedStore::table();
		$seed  = static function ( string $type, string $owner, int $count ) use ( $wpdb, $table, $vase ): void {
			for ( $i = 0; $i < $count; $i++ ) {
				$wpdb->insert( $table, array(
					'owner_type' => $type, 'owner_id' => $owner, 'product_id' => $vase, 'variation_id' => 0, 'options_hash' => hash( 'sha256', "seed-$owner-$i" ),
					'attributes' => '[]', 'line_options' => '[]', 'quantity' => 1, 'unit_price' => 100, 'saved_at' => time() - 1000 - $i, 'expires_at' => time() + DAY_IN_SECONDS,
				) );
			}
		};
		$wpdb->delete( $table, array( 'owner_id' => (string) $account->ID ) );
		$seed( 'account', (string) $account->ID, 50 );
		$oldest = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE owner_id = %s ORDER BY saved_at ASC LIMIT 1', $table, (string) $account->ID ) );
		$key    = $add( $lamp, 1 );
		$full   = $change( 'save', array( 'key' => $key ) );
		$check( 200 === $full['status'] && 1 === ( $full['dropped'] ?? 0 ) && 'We kept your 50 most recent saved items.' === ( $full['note'] ?? '' ) && 50 === count( $items() ) && null === $row( $oldest ),
			'AC-4 a 51st distinct save drops the oldest and says how many' );
		// Undo past 50: the oldest is removed, another save fills the list, then the Undo. The one brought back stays though
		// it is the oldest; the oldest other save goes, with the same note.
		$by_age = static fn (): array => array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE owner_id = %s ORDER BY saved_at ASC LIMIT 2', $table, (string) $account->ID ) ) );
		list( $back_id, $next_id ) = $by_age();
		$gone   = $change( 'remove', array( 'id' => $back_id ) );
		$filled = $change( 'save', array( 'key' => $add( $vase, 1 ) ) );
		$undone = $change( 'undo', array( 'id' => $back_id, 'token' => (string) ( $gone['token'] ?? '' ) ) );
		$check( 200 === $filled['status'] && 0 === ( $filled['dropped'] ?? null ) && 200 === $undone['status'] && 1 === ( $undone['dropped'] ?? 0 ) && 'We kept your 50 most recent saved items.' === ( $undone['note'] ?? '' )
			&& 50 === count( $items() ) && null !== $row( $back_id ) && null === $row( $next_id ),
			'AC-4 an Undo past 50 keeps the save it brought back, drops the oldest other one and gives the same note' );
		wp_set_current_user( 0 );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		$key = $add( $lamp, 1 );
		$change( 'save', array( 'key' => $key ) );
		$key = $add( $large, 1 );
		$change( 'save', array( 'key' => $key ) );
		wp_set_current_user( $account->ID );
		$events();
		SavedForLater::merge( $account->ID );
		$events();
		$check( 50 === count( $items() ) && 1 === ( SavedForLater::mergeNote()['dropped'] ?? 0 ), 'AC-4 on merge the newest 50 stay and the dropped count is given' );
		$check( null === SavedForLater::mergeNote(), 'AC-4 the merge note is given once' );

		// ---- AC-4: expiry, lazily and by the daily clean-up ----------------------------------------------------------
		$wpdb->update( $table, array( 'expires_at' => time() - 1 ), array( 'id' => $full['id'] ) );
		$check( 49 === count( $items() ) && null === $row( $full['id'] ), 'AC-4 an expired account save is discarded when the list is read' );
		$seed( 'guest', str_repeat( 'f', 64 ), 1 );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET expires_at = %d WHERE owner_id = %s', $table, time() - 1, str_repeat( 'f', 64 ) ) );
		$owners[] = str_repeat( 'f', 64 );
		SavedStore::purge();
		$check( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE owner_id = %s', $table, str_repeat( 'f', 64 ) ) ), 'AC-4 the daily clean-up discards an expired guest save' );
		SavedStore::deactivate();
		$unscheduled = false === wp_next_scheduled( SavedStore::SWEEP );
		SavedStore::schedule();
		$check( $unscheduled && false !== wp_next_scheduled( SavedStore::SWEEP ), 'AC-4 deactivation unschedules the daily clean-up' );

		// ---- AC-3: one line across languages, named as the cart names it -----------------------------------------
		wp_set_current_user( 0 );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );
		$shirt_ar = catalogue_duplicate( $s, $shirt );
		$large_ar = (int) apply_filters( 'wpml_object_id', $large, 'product_variation', false, 'ar' );
		if ( $shirt_ar && $large_ar ) {
			// Written to the meta: a product save would have WCML copy the English options back.
			$stored = (array) get_post_meta( $shirt_ar, '_product_attributes', true );
			foreach ( $stored as $name => $attribute ) {
				$stored[ $name ]['value'] = 'صغير | كبير';
			}
			update_post_meta( $shirt_ar, '_product_attributes', $stored );
			clean_post_cache( $shirt_ar );
			wc_delete_product_transients( $shirt_ar );
			$ar_large = wc_get_product( $large_ar );
			$ar_large->set_attributes( array( 'size' => 'كبير' ) );
			$ar_large->save();
		}
		$key     = $add( $large, 1 );
		$en_save = $change( 'save', array( 'key' => $key ) );
		do_action( 'wpml_switch_language', 'ar' );
		$key     = $add( $large_ar ?: $large, 2 );
		$ar_save = $change( 'save', array( 'key' => $key ) );
		do_action( 'wpml_switch_language', 'en' );
		$one = $items();
		$check( $large_ar > 0 && 200 === $en_save['status'] && 200 === $ar_save['status'] && $en_save['id'] === $ar_save['id'] && 1 === count( $one ) && 2 === $one[0]['quantity'] && array( array( 'label' => 'Size', 'value' => 'Large' ) ) === $one[0]['options'],
			'AC-3 a variation with its own translated option, saved in English and then in Arabic, stays one row' );
		wp_set_current_user( $account->ID );
		unset( $_COOKIE[ SavedForLater::COOKIE ] );

		// ---- AC-10: nonce, origin and both limits on the REST path and the form path --------------------------------
		$empty();
		$nonce   = wp_create_nonce( 'woocommerce-cart' );
		$target  = $items()[0]['id'];
		$bad     = t186_rest( "/$target/remove", array(), 'wrong', home_url() );
		$foreign = t186_rest( "/$target/remove", array(), $nonce, 'https://elsewhere.example' );
		$cross   = t186_rest( "/$target/remove", array(), $nonce, home_url(), array( 'Sec-Fetch-Site' => 'cross-site' ) );
		$check( 403 === $bad->get_status() && 403 === $foreign->get_status() && 403 === $cross->get_status() && null !== $row( $target ) && null === $row( $target )['undo_hash'],
			'AC-10 a bad nonce, another origin or a cross-site fetch is refused and changes nothing' );
		$_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
		$form_cross = SavedRoutes::submit( array( 'mizzey_saved' => 'remove', 'mizzey_saved_id' => (string) $target, 'woocommerce-cart-nonce' => $nonce ) );
		unset( $_SERVER['HTTP_SEC_FETCH_SITE'] );
		$form_bad = SavedRoutes::submit( array( 'mizzey_saved' => 'remove', 'mizzey_saved_id' => (string) $target, 'woocommerce-cart-nonce' => 'wrong' ) );
		$check( null === $form_cross && null === $form_bad && null === $row( $target )['undo_hash'], 'AC-10 the no-script form refuses a cross-site post and a bad nonce' );
		$good = t186_rest( "/$target/remove", array(), $nonce, home_url() );
		$check( 200 === $good->get_status() && t186_public( $good->get_data() ), 'AC-9 the same action answers in place with a good nonce' );
		$counters[] = CartLimits::key( 'saved_owner', 'account_' . $account->ID );
		$counters[] = CartLimits::key( 'saved_owner', 'account_' . $other->ID );
		$counters[] = CartLimits::key( 'saved_owner', 'account_' . $third->ID );
		for ( $i = 4; $i < 30; $i++ ) {
			t186_rest( "/$target/remove", array(), 'wrong', home_url() );
		}
		$limited = t186_rest( "/$target/undo", array( 'token' => (string) ( $good->get_data()['token'] ?? '' ) ), $nonce, home_url() );
		$check( 429 === $limited->get_status() && (int) ( $limited->get_headers()['Retry-After'] ?? 0 ) > 0 && null !== $row( $target ) && null !== $row( $target )['undo_hash'],
			'AC-10 the 31st write in a minute for one account answers 429 with Retry-After and changes nothing' );
		$window     = CartLimits::key( 'session', (string) WC()->session->get_customer_id() );
		$counters[] = $window;
		$counters[] = CartLimits::key( 'address', RecoveryLimiter::address() );
		WindowCounter::write( $window, 59, time() + MINUTE_IN_SECONDS );
		$_POST    = array( 'mizzey_saved' => 'undo', 'mizzey_saved_id' => (string) $target, 'woocommerce-cart-nonce' => $nonce, 'apply_coupon' => '1', 'coupon_code' => 'none' );
		$_REQUEST = $_POST;
		CartLimits::form();
		$check( ! isset( $_POST['mizzey_saved'] ) && 'Please wait a minute before changing your saved items again.' === ( wc_get_notices( 'error' )[0]['notice'] ?? '' ), 'AC-10 the form path shares the same counter' );
		$check( isset( $_POST['apply_coupon'] ) && 60 === WindowCounter::read( $window, time(), MINUTE_IN_SECONDS )['count'], 'AC-10 a mixed form post over the saved limit is still counted by the cart window' );
		wc_clear_notices();
		CartLimits::form();
		$check( ! isset( $_POST['apply_coupon'] ), 'AC-10 and the cart window then stops its cart action' );
		wc_clear_notices();
		WindowCounter::write( CartLimits::key( 'saved_owner', 'account_' . $account->ID ), 30, time() - 1 );
		$reset = t186_rest( "/$target/undo", array( 'token' => (string) ( $good->get_data()['token'] ?? '' ) ), $nonce, home_url() );
		$check( 429 !== $reset->get_status(), 'AC-10 once the minute is over the account may write again' );
		$_POST = $_REQUEST = array();
		wp_set_current_user( $other->ID );
		for ( $i = 0; $i < 30; $i++ ) {
			t186_rest( '/1/remove', array(), 'wrong', home_url() );
		}
		wp_set_current_user( $third->ID );
		$address = t186_rest( '/1/remove', array(), 'wrong', home_url() );
		$check( 429 === $address->get_status() && (int) ( $address->get_headers()['Retry-After'] ?? 0 ) > 0, 'AC-10 the 61st write in a minute from one network address answers 429' );

		// ---- FR-008: an action reads the cart as the last request stored it, an emptied cart and a missing row included --
		wp_set_current_user( 0 );
		$_COOKIE[ SavedForLater::COOKIE ] = bin2hex( random_bytes( 32 ) );
		$track_guest();
		$cup    = catalogue_simple( $s, "$tag-cup", "$tag cup" );
		$plate  = catalogue_simple( $s, "$tag-plate", "$tag plate" );
		$sid_in = (string) WC()->session->get_customer_id();
		$stored_cart = static function () use ( $wpdb, $sid_in ): array {
			$value = $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s', $wpdb->prefix . 'woocommerce_sessions', $sid_in ) );
			$data  = null === $value ? array() : maybe_unserialize( (string) $value );
			$lines = is_array( $data ) ? maybe_unserialize( $data['cart'] ?? '' ) : array();
			return array_map( 'intval', array_column( is_array( $lines ) ? $lines : array(), 'product_id' ) );
		};
		$saved_plate = static function () use ( $change, $plate, $empty, $add, $cup ): int {
			$empty();
			$add( $plate, 1 );
			$id = (int) ( $change( 'save', array( 'key' => (string) array_key_first( WC()->cart->get_cart() ) ) )['id'] ?? 0 );
			$add( $cup, 1 );
			return $id;
		};
		// This tab still holds the cup; another tab saved it meanwhile, so the stored cart is empty.
		$plate_id = $saved_plate();
		$data     = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s', $wpdb->prefix . 'woocommerce_sessions', $sid_in ) ) );
		$data['cart'] = maybe_serialize( array() );
		$wpdb->update( $wpdb->prefix . 'woocommerce_sessions', array( 'session_value' => maybe_serialize( $data ) ), array( 'session_key' => $sid_in ) );
		$back     = $change( 'cart', array( 'id' => $plate_id ) );
		$in_tab   = array_map( 'intval', array_column( WC()->cart->get_cart(), 'product_id' ) );
		$check( 200 === $back['status'] && array( $plate ) === $in_tab && array( $plate ) === $stored_cart(),
			'FR-008 a move after another tab emptied the cart does not bring the other tab\'s saved line back' );
		// The same with no stored session at all.
		$plate_id = $saved_plate();
		$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $sid_in ) );
		$back     = $change( 'cart', array( 'id' => $plate_id ) );
		$in_tab   = array_map( 'intval', array_column( WC()->cart->get_cart(), 'product_id' ) );
		$check( 200 === $back['status'] && array( $plate ) === $in_tab && array( $plate ) === $stored_cart(),
			'FR-008 a move with no stored session treats the cart as empty' );
		$events();
		$empty();
		unset( $_COOKIE[ SavedForLater::COOKIE ] );

		// ---- SC-002 AC-10: two tabs of one session move two saves at the same moment, over real HTTP ---------------
		update_option( FixtureStockSource::OPTION, 'yes' );
		$bowl    = catalogue_simple( $s, "$tag-bowl", "$tag bowl" );
		$started = t186_http( 'POST', add_query_arg( 'wc-ajax', 'add_to_cart', home_url( '/' ) ), '', array( 'product_id' => $lamp, 'quantity' => 1 ) );
		$jar     = array();
		foreach ( $started['cookies'] as $cookie ) {
			$jar[ $cookie->name ] = $cookie->getHeaderValue();
		}
		$session_name = 'wp_woocommerce_session_' . COOKIEHASH;
		$sid          = (string) ( explode( '|', urldecode( substr( (string) ( $jar[ $session_name ] ?? '' ), strlen( $session_name ) + 1 ) ) )[0] ?? '' );
		$guest_key    = bin2hex( random_bytes( 32 ) );
		$guest_hash   = hash( 'sha256', $guest_key );
		$owners[]     = $guest_hash;
		$jar[ SavedForLater::COOKIE ] = SavedForLater::COOKIE . '=' . $guest_key;
		$cookie_line  = implode( '; ', $jar );
		foreach ( array( '127.0.0.1', '::1' ) as $local ) {
			$counters[] = CartLimits::key( 'saved_address', $local );
			$counters[] = CartLimits::key( 'address', $local );
		}
		$counters[] = CartLimits::key( 'saved_owner', 'guest_' . $guest_hash );
		$counters[] = CartLimits::key( 'session', $sid );
		$s->on_finish( static function () use ( $wpdb, $sid ): void {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => $sid ) );
		} );
		$put = static function ( int $product ) use ( $wpdb, $guest_hash ): int {
			$wpdb->insert( SavedStore::table(), array(
				'owner_type' => 'guest', 'owner_id' => $guest_hash, 'product_id' => $product, 'variation_id' => 0, 'options_hash' => hash( 'sha256', 'http-' . $product . '-' . wp_rand() ),
				'attributes' => '{}', 'line_options' => '{}', 'quantity' => 1, 'unit_price' => 100, 'saved_at' => time(), 'expires_at' => time() + DAY_IN_SECONDS,
			) );
			return (int) $wpdb->insert_id;
		};
		$first_tab  = $put( $vase );
		$second_tab = $put( $bowl );
		$listed     = t186_http( 'GET', rest_url( 'mizzey/v1/saved' ), $cookie_line );
		$http_nonce = (string) ( $listed['data']['nonce'] ?? '' );
		$check( 200 === $started['status'] && '' !== $sid && 200 === $listed['status'] && 2 === count( (array) ( $listed['data']['items'] ?? array() ) ) && str_contains( sign_in_header( $listed, 'Cache-Control' ), 'no-store' ),
			'AC-9 the list over HTTP answers with Cache-Control: no-store' );
		_wp_http_get_object();
		$send = array( 'Content-Type' => 'application/json', 'Origin' => home_url(), 'Sec-Fetch-Site' => 'same-origin', 'Cookie' => $cookie_line, 'X-Mizzey-Nonce' => $http_nonce );
		$both = \WpOrg\Requests\Requests::request_multiple( array( // storefront-guard: exempt, two of the cart's own requests at once, not storefront pages.
			array( 'url' => rest_url( "mizzey/v1/saved/$first_tab/cart" ), 'type' => 'POST', 'headers' => $send, 'data' => wp_json_encode( array( 'request' => wp_generate_uuid4() ) ) ),
			array( 'url' => rest_url( "mizzey/v1/saved/$second_tab/cart" ), 'type' => 'POST', 'headers' => $send, 'data' => wp_json_encode( array( 'request' => wp_generate_uuid4() ) ) ),
		), array( 'timeout' => 60, 'verify' => false ) );
		$statuses = array_map( static fn ( $r ) => $r instanceof \WpOrg\Requests\Response ? $r->status_code : 0, $both );
		$stored   = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s', $wpdb->prefix . 'woocommerce_sessions', $sid ) ) );
		$lines    = is_array( $stored ) ? maybe_unserialize( $stored['cart'] ?? '' ) : array();
		$in_cart  = array_map( 'intval', array_column( is_array( $lines ) ? $lines : array(), 'product_id' ) );
		$s->note( 'two tabs: ' . wp_json_encode( array( 'statuses' => array_values( $statuses ), 'cart' => $in_cart ) ) );
		$check( array( 200, 200 ) === array_values( $statuses ) && ! array_diff( array( $lamp, $vase, $bowl ), $in_cart ) && null === $row( $first_tab ) && null === $row( $second_tab ),
			'SC-002 two tabs moving two saves at the same moment keep both lines in the cart' );
		// FR-008: a move, a removal and the list at the same moment over real HTTP. Each writes the session only under the
		// cart's lock, read fresh, so neither the removal nor the list writes back the cart it read before the move.
		$kept_lines = array();
		for ( $round = 1; $round <= 3; $round++ ) {
			$moving       = catalogue_simple( $s, "$tag-race-$round", "$tag race $round" );
			$kept_lines[] = $moving;
			$racing       = $put( $moving );
			$gone_one     = $put( $vase );
			$gone_two     = $put( $bowl );
			$race         = \WpOrg\Requests\Requests::request_multiple( array( // storefront-guard: exempt, the cart's own requests at once, not storefront pages.
				array( 'url' => rest_url( "mizzey/v1/saved/$racing/cart" ), 'type' => 'POST', 'headers' => $send, 'data' => wp_json_encode( array( 'request' => wp_generate_uuid4() ) ) ),
				array( 'url' => rest_url( "mizzey/v1/saved/$gone_one/remove" ), 'type' => 'POST', 'headers' => $send, 'data' => wp_json_encode( array( 'request' => wp_generate_uuid4() ) ) ),
				array( 'url' => rest_url( "mizzey/v1/saved/$gone_two/remove" ), 'type' => 'POST', 'headers' => $send, 'data' => wp_json_encode( array( 'request' => wp_generate_uuid4() ) ) ),
				array( 'url' => rest_url( 'mizzey/v1/saved' ), 'type' => 'GET', 'headers' => $send ),
			), array( 'timeout' => 60, 'verify' => false ) );
			$s->note( "race $round: " . wp_json_encode( array_map( static fn ( $r ) => $r instanceof \WpOrg\Requests\Response ? $r->status_code : 0, $race ) ) );
		}
		$stored  = maybe_unserialize( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s', $wpdb->prefix . 'woocommerce_sessions', $sid ) ) );
		$lines   = is_array( $stored ) ? maybe_unserialize( $stored['cart'] ?? '' ) : array();
		$in_cart = array_map( 'intval', array_column( is_array( $lines ) ? $lines : array(), 'product_id' ) );
		$check( ! array_diff( $kept_lines, $in_cart ),
			'FR-008 a move with a removal and the list at the same moment, over real HTTP: the cart keeps the moved line' );
		$by_form = $put( $vase );
		$posted  = t186_http( 'POST', home_url( '/' ), $cookie_line, array( 'mizzey_saved' => 'remove', 'mizzey_saved_id' => (string) $by_form, 'woocommerce-cart-nonce' => $http_nonce ) );
		$check( 302 === $posted['status'] && wp_parse_url( sign_in_header( $posted, 'Location' ), PHP_URL_PATH ) === wp_parse_url( wc_get_cart_url(), PHP_URL_PATH ) && null !== ( $row( $by_form )['undo_hash'] ?? null ),
			'FR-007 without scripts the form runs the action, then redirects to the cart' );

		// ---- Slice 2: the mini cart's count rides on the Store API cart, and asks nothing about stock -------------------
		$waiting = $put( $vase );
		$wpdb->update( SavedStore::table(), array( 'unavailable' => 1 ), array( 'id' => $waiting ) );
		$store   = t186_http( 'GET', rest_url( 'wc/store/v1/cart' ), $cookie_line );
		$counted = $store['data']['extensions']['mizzey-saved'] ?? null;
		$s->note( 'store api saved: ' . wp_json_encode( $counted ) );
		$check( 200 === $store['status'] && array( 'count' => 1 ) === $counted && t186_public( (array) $counted ),
			'AC-9 the Store API cart carries the saved count for the mini cart link, and nothing else' );
		$check( 1 === (int) ( $row( $waiting )['unavailable'] ?? 0 ), 'AC-5 counting for the mini cart does not use up a "Back in stock"' );

		// ---- Fix round A: reads that write nothing, the mini cart's glance, the read limit, said-once states kept ------
		$bare     = t186_http( 'GET', rest_url( 'mizzey/v1/saved' ), '' );
		$sessions = array_filter( array_keys( (array) $bare['cookies'] ), static fn ( $at ) => str_starts_with( (string) ( $bare['cookies'][ $at ]->name ?? '' ), 'wp_woocommerce_session_' ) );
		$check( 200 === $bare['status'] && array() === ( $bare['data']['items'] ?? null ) && array() === $sessions,
			'FR-008 a visitor with no saves reads an empty list at once and gets no session' );
		$glance = t186_http( 'GET', rest_url( 'mizzey/v1/saved' ), $cookie_line, null, array( 'X-Mizzey-Mini' => '1' ) );
		$looked = array_values( array_filter( (array) ( $glance['data']['items'] ?? array() ), static fn ( $i ) => $waiting === (int) $i['id'] ) )[0] ?? array();
		$check( 'Back in stock' === ( $looked['label'] ?? '' ) && 1 === (int) ( $row( $waiting )['unavailable'] ?? 0 ) && '' === ( $glance['data']['note'] ?? null ),
			'AC-5 the mini cart\'s glance shows "Back in stock" without using it up, and takes no merge note' );
		$full = t186_http( 'GET', rest_url( 'mizzey/v1/saved' ), $cookie_line );
		$read = array_values( array_filter( (array) ( $full['data']['items'] ?? array() ), static fn ( $i ) => $waiting === (int) $i['id'] ) )[0] ?? array();
		$check( 'Back in stock' === ( $read['label'] ?? '' ) && 0 === (int) ( $row( $waiting )['unavailable'] ?? 1 ), 'AC-5 the cart page\'s read gives "Back in stock" once' );
		foreach ( array( '127.0.0.1', '::1' ) as $local ) {
			$counters[] = CartLimits::key( 'saved_reads', $local );
			WindowCounter::write( CartLimits::key( 'saved_reads', $local ), 120, time() + MINUTE_IN_SECONDS );
		}
		$limited = t186_http( 'GET', rest_url( 'mizzey/v1/saved' ), $cookie_line );
		$check( 429 === $limited['status'] && (int) sign_in_header( $limited, 'Retry-After' ) > 0, 'FR-008 reads of the list over the generous limit answer 429 with Retry-After' );
		$headed = t186_http( 'HEAD', rest_url( 'mizzey/v1/saved' ), $cookie_line );
		$check( 429 === $headed['status'] && (int) sign_in_header( $headed, 'Retry-After' ) > 0, 'FR-008 a HEAD read is charged as a GET read: over the limit it answers 429 with Retry-After too' );
		foreach ( array( '127.0.0.1', '::1' ) as $local ) {
			WindowCounter::forget( CartLimits::key( 'saved_reads', $local ) );
		}
		// Cart part 4's "said once": a line whose price changed, then Save for later on another line.
		$store_nonce = (string) sign_in_header( $store, 'Nonce' );
		$priced_id   = catalogue_simple( $s, "$tag-priced", "$tag priced" );
		$other_id    = catalogue_simple( $s, "$tag-other", "$tag other" );
		$adding      = array( 'Content-Type' => 'application/json', 'Nonce' => $store_nonce );
		t186_http( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), $cookie_line, wp_json_encode( array( 'id' => $priced_id, 'quantity' => 1 ) ), $adding );
		$added = t186_http( 'POST', rest_url( 'wc/store/v1/cart/add-item' ), $cookie_line, wp_json_encode( array( 'id' => $other_id, 'quantity' => 1 ) ), $adding );
		$other = array_values( array_filter( (array) ( $added['data']['items'] ?? array() ), static fn ( $i ) => $other_id === (int) $i['id'] ) )[0]['key'] ?? '';
		$raised = wc_get_product( $priced_id );
		$raised->set_regular_price( '120' );
		$raised->save();
		$said  = t186_http( 'POST', rest_url( 'mizzey/v1/saved/save' ), $cookie_line, wp_json_encode( array( 'key' => $other, 'request' => wp_generate_uuid4() ) ), $send + array( 'X-Mizzey-Cart' => '1' ) );
		$s->note( 'said once: ' . $said['status'] );
		$check( 200 === $said['status'] && str_contains( (string) ( $said['data']['mizzey_page']['html'] ?? '' ), 'The price changed from' )
			&& ! str_contains( (string) wp_remote_retrieve_body( wp_remote_get( wc_get_cart_url(), array( 'sslverify' => false, 'headers' => array( 'Cookie' => $cookie_line ) ) ) ), 'The price changed from' ), // storefront-guard: exempt, the cart page as the shopper's next view, read for one sentence.
			'C9 after Save for later in place, a changed price is told in that answer and not on the next view' );
		// A merge made as the cart loads, before a saved route reads the session fresh, keeps its event and note.
		wp_set_current_user( 0 );
		$late                             = bin2hex( random_bytes( 32 ) );
		$_COOKIE[ SavedForLater::COOKIE ] = $late;
		$owners[]                         = hash( 'sha256', $late );
		$wpdb->insert( SavedStore::table(), array(
			'owner_type' => 'guest', 'owner_id' => hash( 'sha256', $late ), 'product_id' => $vase, 'variation_id' => 0, 'options_hash' => hash( 'sha256', 'late-' . $late ),
			'attributes' => '{}', 'line_options' => '{}', 'quantity' => 1, 'unit_price' => 100, 'saved_at' => time(), 'expires_at' => time() + DAY_IN_SECONDS,
		) );
		$events();
		wp_set_current_user( $account->ID );
		SavedForLater::merge( $account->ID );
		SavedForLater::inSession( static fn () => null );
		$check( in_array( 'guest_saves_merged', $events(), true ), 'AC-3 a merge before a saved route\'s fresh read keeps its guest_saves_merged event' );

		foreach ( array( 'icons', 'components', 'cart-page' ) as $part ) { require_once dirname( __DIR__, 3 ) . "/mizzey-theme/inc/{$part}.php"; } // the runner skips the theme
		$events();
		\MizzeySite\Theme\CartPage\saved_section();
		$repaint = $events();
		\MizzeySite\Theme\CartPage\saved_section( true );
		$check( ! in_array( 'saved_list_viewed', $repaint, true ) && array( 'saved_list_viewed' ) === array_values( array_intersect( $events(), array( 'saved_list_viewed' ) ) ),
			'FR-009 (Analytics events) a cart page view records saved_list_viewed once; an in-place repaint records none' );
		// The mini cart reads its saves on every repaint; only the first read after the drawer opens is a view.
		$events();
		$mini = new \WP_REST_Request( 'GET', '/mizzey/v1/saved' );
		$mini->set_header( 'X-Mizzey-Mini', 'open' );
		SavedRoutes::list( $mini );
		$opened = $events();
		$mini->set_header( 'X-Mizzey-Mini', '1' );
		SavedRoutes::list( $mini );
		$check( in_array( 'saved_list_viewed', $opened, true ) && ! in_array( 'saved_list_viewed', $events(), true ),
			'FR-009 (Analytics events) the mini cart records saved_list_viewed once per drawer open, not on each repaint' );
		wp_set_current_user( 0 );

		$check( $public, 'AC-5 SC-003 no answer carries a stock figure or a private field' );
		return $ok;
	}
);
