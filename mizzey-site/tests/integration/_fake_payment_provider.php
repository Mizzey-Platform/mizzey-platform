<?php
/**
 * A signed callback and a programmable refund response for the payment integration scenarios.
 *
 * @package MizzeySite\Tests\Integration
 */

declare(strict_types=1);

namespace MizzeySite\Tests\Integration;

use MizzeySite\Payments\CallbackResult;
use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PaymentProvider;
use MizzeySite\Payments\RefundResult;

defined( 'ABSPATH' ) || exit;

final class FakePaymentProvider implements PaymentProvider {
	public const INTEGRATION = 'fixture-store';

	/** @var list<array{reference:string,amount_cents:int}> */
	public array $refund_calls = array();
	public RefundResult|string|null $refund_reply = null;

	public function __construct( private readonly string $gateway_id, private readonly string $secret ) {}

	public function id(): string {
		return $this->gateway_id;
	}

	public function callbackAction(): string {
		return $this->id() . '_callback';
	}

	public function callbackUrl(): string {
		return untrailingslashit( (string) get_option( 'home' ) ) . '/wc-api/' . $this->callbackAction() . '/';
	}

	public function ownsOrder( \WC_Order $order ): bool {
		return $this->id() === $order->get_payment_method();
	}

	public function read( string $method, array $query, string $body, array $headers = array() ): CallbackResult {
		$channel   = 'POST' === $method ? 'notice' : 'return';
		$payload   = 'notice' === $channel ? $body : ( $query['payload'] ?? '' );
		$signature = $query['signature'] ?? '';
		if ( '' === $signature ) {
			return CallbackResult::refused( 'unsigned', $channel );
		}
		if ( ! is_string( $payload ) || ! is_string( $signature ) || ! hash_equals( hash_hmac( 'sha256', $payload, $this->secret ), $signature ) ) {
			return CallbackResult::refused( 'bad_signature', $channel );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || ! isset( $event['order_id'], $event['reference'], $event['kind'], $event['outcome'], $event['amount_cents'], $event['currency'], $event['occurred_at'], $event['provider_order'], $event['integration'] ) ) {
			return CallbackResult::refused( 'incomplete_event', $channel );
		}

		return CallbackResult::verified( new PaymentEvent(
			$this->id(),
			$event['order_id'],
			$event['reference'],
			$event['kind'],
			$event['outcome'],
			$event['amount_cents'],
			$event['currency'],
			$event['occurred_at'],
			$channel,
			array( 'provider_order' => $event['provider_order'], 'integration' => $event['integration'] )
		) );
	}

	public function bindingProblem( \WC_Order $order, PaymentEvent $event ): ?string {
		if ( self::INTEGRATION !== $event->signed['integration'] ) {
			return 'foreign_integration';
		}
		if ( '' === $event->signed['provider_order'] ) {
			return 'no_provider_order';
		}
		$expected = (int) round( (float) $order->get_total( 'edit' ) * 100 );
		if ( PaymentEvent::PAYMENT === $event->kind && PaymentEvent::FAILED === $event->outcome && $order->has_status( PaymentGate::AWAITING ) && $expected !== $event->amountCents ) {
			return 'failure_for_other_amount';
		}
		return null;
	}

	public function refundReferenceInNote( string $note ): ?string {
		return preg_match( '/^Fixture refund reference: ([a-zA-Z0-9-]+)$/D', $note, $matches ) ? $matches[1] : null;
	}

	public function refundTransaction( string $reference, int $amountCents ): RefundResult {
		$this->refund_calls[] = array( 'reference' => $reference, 'amount_cents' => $amountCents );
		if ( is_string( $this->refund_reply ) ) {
			return RefundResult::approved( $this->refund_reply );
		}
		return $this->refund_reply ?? RefundResult::refused();
	}
}

/** WooCommerce applies its normal refund path and the ledger reads the fixture gateway's note. */
final class FakeRefundGateway extends \WC_Payment_Gateway {
	public function __construct( private readonly FakePaymentProvider $provider ) {
		$this->id           = $provider->id();
		$this->method_title = 'Fixture card gateway';
		$this->title        = 'Card';
		$this->supports     = array( 'products', 'refunds' );
		$this->enabled      = 'yes';
	}

	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order     = wc_get_order( $order_id );
		$refund = $this->provider->refundTransaction( $order->get_transaction_id(), (int) round( (float) $amount * 100 ) );
		if ( RefundResult::UNKNOWN === $refund->outcome ) {
			return new \WP_Error( 'fixture_refund_unknown', 'The fixture refund outcome is unknown.' );
		}
		if ( RefundResult::REFUSED === $refund->outcome ) {
			return new \WP_Error( 'fixture_refund_declined', 'The fixture provider declined the refund.' );
		}
		$order->add_order_note( 'Fixture refund reference: ' . $refund->reference );
		return true;
	}
}
