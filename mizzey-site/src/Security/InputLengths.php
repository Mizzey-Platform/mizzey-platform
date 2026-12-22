<?php
/**
 * How long a shopper's typed text may be, decided on the server (FR-011).
 *
 * A text over its cap is refused with a sentence beside its field. It is never cut: a shopper whose address
 * lost its last words would find out from the courier. Characters are counted, not bytes, so an Arabic name
 * has the same room as an English one.
 *
 * @package MizzeySite
 */

declare( strict_types = 1 );

namespace MizzeySite\Security;

defined( 'ABSPATH' ) || exit;

/**
 * The caps, the check and the one sentence.
 */
final class InputLengths {

	public const NAME    = 100;
	public const ADDRESS = 200;
	public const REVIEW  = 5000;
	public const NOTE    = 500;

	/** Two names, each within its cap, and the space between them. */
	public const FULL_NAME = 2 * self::NAME + 1;

	/** WooCommerce's own doors for an address; the store's own forms check where they read the fields. */
	public static function register(): void {
		// Before CheckoutOnce (5), so a refused order holds nothing.
		add_filter( 'rest_request_before_callbacks', array( self::class, 'store_api' ), 4, 3 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'classic_checkout' ), 10, 2 );
		add_action( 'woocommerce_after_save_address_validation', array( self::class, 'address_form' ), 10, 2 );
	}

	/**
	 * The parts of a posted address over their caps, each with its cap: a name 100, any other part 200.
	 *
	 * @param array<mixed> $address The address, its fields with or without `billing_` and `shipping_`.
	 * @return array<string,int>
	 */
	public static function over( array $address ): array {
		$over = array();
		foreach ( $address as $field => $value ) {
			$name = 1 === preg_match( '~^(?:billing_|shipping_)?(?:first|last)_name$~', (string) $field );
			$cap  = $name ? self::NAME : self::ADDRESS;
			if ( is_scalar( $value ) && self::tooLong( (string) $value, $cap ) ) {
				$over[ (string) $field ] = $cap;
			}
		}

		return $over;
	}

	/**
	 * Refuses a Store API checkout or customer update with an address part over its cap, as WooCommerce refuses an
	 * address it does not accept.
	 *
	 * @param mixed $response The answer so far.
	 * @param mixed $handler  The route's handler.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	public static function store_api( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! $request instanceof \WP_REST_Request || 'GET' === $request->get_method()
			|| 1 !== preg_match( '~^/wc/store(?:/v1)?/(?:checkout|cart/update-customer)(?:/|$)~i', $request->get_route() ) ) {
			return $response;
		}
		$params = array();
		foreach ( array( 'billing_address', 'shipping_address' ) as $part ) {
			$over = self::over( (array) $request->get_param( $part ) );
			if ( array() !== $over ) {
				$params[ $part ] = self::message( min( $over ) );
			}
		}

		return array() === $params ? $response : new \WP_Error(
			'rest_invalid_param',
			reset( $params ),
			array(
				'status' => 400,
				'params' => $params,
			)
		);
	}

	/**
	 * The same for WooCommerce's classic checkout, whose fields carry their prefix.
	 *
	 * @param mixed $data   The posted fields.
	 * @param mixed $errors The errors so far.
	 */
	public static function classic_checkout( $data, $errors ): void {
		if ( ! $errors instanceof \WP_Error ) {
			return;
		}
		$address = array_filter( (array) $data, static fn ( $field ): bool => 1 === preg_match( '~^(?:billing|shipping)_~', (string) $field ), ARRAY_FILTER_USE_KEY );
		foreach ( self::over( $address ) as $field => $cap ) {
			$errors->add( $field . '_length', self::message( $cap ), array( 'id' => $field ) );
		}
		if ( self::noteTooLong( (string) ( $data['order_comments'] ?? '' ) ) ) {
			$errors->add( 'order_comments_length', self::message( self::NOTE ), array( 'id' => 'order_comments' ) );
		}
	}

	/**
	 * The same for WooCommerce's own address form in My Account; an error notice keeps it from saving.
	 *
	 * @param mixed $user The customer's number.
	 * @param mixed $type `billing` or `shipping`.
	 */
	public static function address_form( $user, $type ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce.
		$posted = array_filter( (array) wp_unslash( $_POST ), static fn ( $field ): bool => str_starts_with( (string) $field, $type . '_' ), ARRAY_FILTER_USE_KEY );
		foreach ( self::over( $posted ) as $field => $cap ) {
			wc_add_notice( self::message( $cap ), 'error', array( 'id' => $field ) );
		}
	}

	/**
	 * Whether a text is over its cap. A form posts a line break as two characters (CRLF); it counts as the one typed.
	 *
	 * @param string $value The text as typed.
	 * @param int    $max   The cap, in characters.
	 */
	public static function tooLong( string $value, int $max ): bool {
		return mb_strlen( trim( str_replace( array( "\r\n", "\r" ), "\n", $value ) ), 'UTF-8' ) > $max;
	}

	/**
	 * An order note as it is kept: without markup, trimmed.
	 *
	 * @param string $raw The note as typed.
	 */
	public static function note( string $raw ): string {
		return trim( sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", $raw ) ) );
	}

	/**
	 * Whether an order note is over its cap: the one rule of every door that takes one. The note is measured without its
	 * markup, and a character the cleaning writes as an entity (a lone "<") counts as the one typed.
	 *
	 * @param string $raw The note as typed.
	 */
	public static function noteTooLong( string $raw ): bool {
		return self::tooLong( wp_specialchars_decode( self::note( $raw ), ENT_QUOTES ), self::NOTE );
	}

	/**
	 * The sentence shown beside the field.
	 *
	 * @param int $max The cap, in characters.
	 */
	public static function message( int $max ): string {
		/* translators: %d: the most characters a field takes. */
		return sprintf( __( 'Use at most %d characters.', 'mizzey-site' ), $max );
	}
}
