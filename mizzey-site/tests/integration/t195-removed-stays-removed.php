<?php
/**
 * t195, spec 072 FR-003: what a shopper removed stays removed while they browse on (register: CART-05).
 *
 * WooCommerce emptied its removed lines on every page, archive and search view, so after one removal the next page view
 * saved its whole session as it ended, over a removal saved while that page was being built: the removed line came back.
 * Real requests with a guest's cart, on a local test site only:
 *
 * - after a removal, a page view writes nothing to the stored session, whichever page it is;
 * - a product page asked for 0, 50 and 100 ms into the next removal never brings the removed line back;
 * - Undo still restores the line after a page view, from the page and from the link that needs no script;
 * - WooCommerce's removed lines keep the newest CartChanges::MOST, as many as one Undo may ask for;
 * - a page view neither starts nor drops a session cookie, for a new visitor and for a cart that was emptied.
 *
 * The products are made here and removed; each guest's stored session is deleted.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Cart\CartChanges;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_catalogue.php';
require_once __DIR__ . '/_local_site.php';
require_once __DIR__ . '/_storefront.php';

/** A guest's browser: its cookies, the Store API nonce it was last given, and requests that may overlap. */
final class T195Guest {
	/** @var array<string,string> */
	public array $cookies = array();
	private string $nonce = '';

	/**
	 * Sends requests, each `after` milliseconds from the start, and waits for them all.
	 *
	 * @param list<array{method?:string,url:string,body?:array<string,mixed>,after?:int,headers?:list<string>}> $requests
	 * @return list<array{status:int,body:string,json:mixed,set:list<string>}>
	 */
	public function send( array ...$requests ): array {
		$multi   = curl_multi_init();
		$handles = array();
		$set     = array();
		$jar     = implode( '; ', array_map( static fn ( string $k, string $v ): string => "$k=$v", array_keys( $this->cookies ), $this->cookies ) );
		foreach ( $requests as $i => $one ) {
			$headers = $one['headers'] ?? array();
			$handle  = curl_init( $one['url'] );
			$set[$i] = array();
			curl_setopt_array( $handle, array(
				CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
				CURLOPT_CUSTOMREQUEST  => $one['method'] ?? 'GET',
				CURLOPT_USERAGENT      => 'Mozilla/5.0 (t195) Chrome/140 Safari/537.36',
				CURLOPT_COOKIE         => $jar,
				CURLOPT_HEADERFUNCTION => function ( $h, string $line ) use ( &$set, $i ): int {
					list( $name, $value ) = array_pad( explode( ':', $line, 2 ), 2, '' );
					if ( 'set-cookie' === strtolower( $name ) ) {
						list( $cookie, $kept ) = array_pad( explode( '=', explode( ';', trim( $value ) )[0], 2 ), 2, '' );
						$this->cookies[ $cookie ] = $kept;
						$set[ $i ][] = $cookie;
					} elseif ( 'nonce' === strtolower( $name ) ) {
						$this->nonce = trim( $value );
					}
					return strlen( $line );
				},
			) );
			if ( isset( $one['body'] ) ) {
				$headers[] = 'Content-Type: application/json';
				$headers[] = 'Nonce: ' . $this->nonce;
				$headers[] = 'Origin: ' . home_url();
				curl_setopt( $handle, CURLOPT_POSTFIELDS, (string) wp_json_encode( $one['body'] ) );
			}
			curl_setopt( $handle, CURLOPT_HTTPHEADER, $headers );
			$handles[ $i ] = $handle;
		}
		$start = microtime( true );
		$sent  = array();
		do {
			foreach ( $handles as $i => $handle ) {
				if ( ! isset( $sent[ $i ] ) && ( microtime( true ) - $start ) * 1000 >= ( $requests[ $i ]['after'] ?? 0 ) ) {
					curl_multi_add_handle( $multi, $handle );
					$sent[ $i ] = true;
				}
			}
			curl_multi_exec( $multi, $running );
			curl_multi_select( $multi, 0.003 );
		} while ( $running || count( $sent ) < count( $handles ) );
		$answers = array();
		foreach ( $handles as $i => $handle ) {
			$body      = (string) curl_multi_getcontent( $handle );
			$answers[] = array( 'status' => (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ), 'body' => $body, 'json' => json_decode( $body, true ), 'set' => $set[ $i ] );
			curl_multi_remove_handle( $multi, $handle );
		}
		curl_multi_close( $multi );
		return $answers;
	}

	/** A storefront page, never a placeholder. */
	public function page( string $url ): array {
		$answer = $this->send( array( 'url' => $url ) )[0];
		storefront_refuse_shell( $url, $answer['status'], $answer['body'] );
		return $answer;
	}

	/** @return list<string> the keys of the lines the store holds now */
	public function lines(): array {
		return array_column( $this->send( array( 'url' => t195_api( 'cart' ) ) )[0]['json']['items'] ?? array(), 'key' );
	}

	/** The guest's id in WooCommerce's stored sessions. */
	public function id(): string {
		foreach ( $this->cookies as $name => $value ) {
			if ( str_starts_with( $name, 'wp_woocommerce_session_' ) ) {
				return explode( '|', rawurldecode( $value ) )[0];
			}
		}
		return '';
	}
}

function t195_api( string $route ): string {
	return rest_url( 'wc/store/v1/' . $route );
}

/** A guest with one of each product in the cart. @return array{0:T195Guest,1:list<string>} the guest and the line keys */
function t195_guest( array $products, array &$guests ): array {
	$guest = new T195Guest();
	$guest->lines();
	foreach ( $products as $id ) {
		$guest->send( array( 'method' => 'POST', 'url' => t195_api( 'cart/add-item' ), 'body' => array( 'id' => $id, 'quantity' => 1 ) ) );
	}
	$guests[] = $guest->id();
	return array( $guest, $guest->lines() );
}

/** @return array{method:string,url:string,body:array<string,string>} */
function t195_remove( string $key ): array {
	return array( 'method' => 'POST', 'url' => t195_api( 'cart/remove-item' ), 'body' => array( 'key' => $key ) );
}

run(
	new Scenario( 't195-removed-stays-removed', '072 FR-003, CART-05: a page view never writes the cart, so a removed line stays removed, and Undo still works' ),
	static function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = static function ( bool $pass, string $label ) use ( &$ok, $s ): void {
			$s->note( ( $pass ? 'PASS  ' : 'FAIL  ' ) . $label );
			$ok = $ok && $pass;
		};
		if ( ! is_local_test_site() ) {
			$s->note( 'FAIL  this scenario makes real requests and runs on a local test site only' );
			return false;
		}
		$table  = $wpdb->prefix . 'woocommerce_sessions';
		$guests = array();
		$s->on_finish( static function () use ( &$guests, $wpdb, $table ): void {
			foreach ( array_filter( array_unique( $guests ) ) as $id ) {
				$wpdb->delete( $table, array( 'session_key' => $id ) );
			}
		} );
		$tag      = 't195-' . wp_rand( 100000, 999999 );
		$products = array_map( static fn ( int $n ): int => catalogue_simple( $s, "$tag-$n", "$tag item $n" ), range( 1, 4 ) );
		$product  = (string) get_permalink( $products[0] );
		$shop     = (string) wc_get_page_permalink( 'shop' );
		$cartPage = (string) wc_get_cart_url();

		// The one callback this answers. If WooCommerce renames it, nothing breaks, and this line says so.
		$check( method_exists( \WC_Cart_Session::class, 'clean_up_removed_cart_contents' ), 'WooCommerce still empties its removed lines in WC_Cart_Session::clean_up_removed_cart_contents()' );

		// A page view writes nothing. A save would put the session's own end date back over the one written here.
		$views = array(
			'a product'     => $product,
			'the shop'      => $shop,
			'a search'      => add_query_arg( array( 's' => 'item', 'post_type' => 'product' ), home_url( '/' ) ),
			'the home page' => home_url( '/' ),
			'Arabic'        => (string) apply_filters( 'wpml_permalink', home_url( '/' ), 'ar', true ),
			'the cart'      => $cartPage,
		);
		list( $guest, $keys ) = t195_guest( $products, $guests );
		$check( 4 === count( $keys ), 'a guest has four lines' );
		$guest->send( t195_remove( $keys[0] ) );
		$mark = time() + 5 * DAY_IN_SECONDS;
		foreach ( $views as $name => $url ) {
			$before = $wpdb->get_var( $wpdb->prepare( 'SELECT session_value FROM %i WHERE session_key = %s', $table, $guest->id() ) );
			$wpdb->update( $table, array( 'session_expiry' => $mark ), array( 'session_key' => $guest->id() ) );
			$guest->page( $url );
			$row    = $wpdb->get_row( $wpdb->prepare( 'SELECT session_value, session_expiry FROM %i WHERE session_key = %s', $table, $guest->id() ), ARRAY_A );
			$was    = (array) maybe_unserialize( $before );
			$now    = (array) maybe_unserialize( $row['session_value'] ?? '' );
			$differ = array_filter( array_unique( array_merge( array_keys( $was ), array_keys( $now ) ) ), static fn ( $key ): bool => ( $was[ $key ] ?? null ) !== ( $now[ $key ] ?? null ) );
			$check( $mark === (int) ( $row['session_expiry'] ?? 0 ), "after a removal, $name writes nothing to the session" . ( $differ ? ' (it changed ' . implode( ', ', $differ ) . ')' : '' ) );
		}

		// Browsing on while the next removal is on its way.
		foreach ( array( 0, 50, 100 ) as $after ) {
			$back = 0;
			for ( $round = 0; $round < 4; $round++ ) {
				list( $guest, $keys ) = t195_guest( $products, $guests );
				$guest->send( t195_remove( $keys[0] ) );
				list( $removal, $page ) = $guest->send( t195_remove( $keys[1] ), array( 'url' => $product, 'after' => $after ) );
				storefront_refuse_shell( $product, $page['status'], $page['body'] );
				$back += 200 === $removal['status'] && array_slice( $keys, 2 ) === $guest->lines() ? 0 : 1;
			}
			$check( 0 === $back, "a product page $after ms into the next removal: the removed line came back in $back of 4" );
		}

		// Undo after a page view: from the page, and from the link that needs no script.
		$page  = $guest->page( $cartPage );
		$nonce = 1 === preg_match( '/name="woocommerce-cart-nonce" value="([a-f0-9]+)"/', $page['body'], $found ) ? $found[1] : '';
		$guest->page( $product );
		$undo = $guest->send( array( 'method' => 'POST', 'url' => rest_url( 'mizzey/v1/cart/undo' ), 'body' => array( 'keys' => array( $keys[1] ) ), 'headers' => array( 'X-Mizzey-Nonce: ' . $nonce ) ) )[0];
		$check( 200 === $undo['status'] && array_slice( $keys, 1 ) === $guest->lines(), 'Undo after a page view puts the line back in its place' );
		$guest->page( $product );
		$guest->send( array( 'url' => add_query_arg( array( 'undo_item' => $keys[0], '_wpnonce' => $nonce ), $cartPage ) ) );
		$check( $keys === $guest->lines(), 'the Undo link that needs no script does too, after a page view' );

		// The session cookie is neither started nor dropped by a page view.
		foreach ( $keys as $key ) {
			$guest->send( t195_remove( $key ) );
		}
		$starts = static fn ( array $answer ): bool => (bool) preg_grep( '/^wp_woocommerce_session_/', $answer['set'] );
		$check( array() === $guest->lines() && ! $starts( $guest->page( $product ) ) && ! $starts( $guest->page( $shop ) ), 'an emptied cart: a page view leaves the session cookie alone' );
		$new = new T195Guest();
		$check( ! $starts( $new->page( $product ) ) && ! $starts( $new->page( $shop ) ) && '' === $new->id(), 'a new visitor: a page view starts no session' );

		// The removed lines stay bounded, the newest kept, a line removed again counted as new.
		wp_set_current_user( 0 );
		if ( ! WC()->cart ) {
			wc_load_cart();
		}
		$cart = WC()->cart;
		$cart->empty_cart();
		$key  = (string) $cart->add_to_cart( $products[0] );
		$old  = array();
		for ( $n = 0; $n < CartChanges::MOST + 9; $n++ ) {
			$old[ md5( "$tag-$n" ) ] = array( 'product_id' => $products[1], 'variation_id' => 0, 'quantity' => 1 );
		}
		$cart->set_removed_cart_contents( array( $key => reset( $old ) ) + $old );
		$cart->remove_cart_item( $key );
		$kept = $cart->get_removed_cart_contents();
		$check( CartChanges::MOST === count( $kept ) && $key === array_key_last( $kept ) && $products[0] === ( $kept[ $key ]['product_id'] ?? 0 ) && isset( $kept[ array_key_last( $old ) ] ) && ! isset( $kept[ array_key_first( $old ) ] ),
			'the removed lines keep the newest ' . CartChanges::MOST . ', the one just removed among them (kept ' . count( $kept ) . ')' );
		$check( $cart->restore_cart_item( $key ) && isset( $cart->get_cart()[ $key ] ), 'and WooCommerce can still restore it' );
		$cart->remove_cart_item( $key );
		$cart->add_to_cart( $products[0], 3 );
		$cart->restore_cart_item( $key );
		$check( 3 === (int) ( $cart->get_cart()[ $key ]['quantity'] ?? 0 ), 'a line added again keeps its new quantity against an older Undo link' );
		$cart->empty_cart();

		return $ok;
	}
);
