<?php
/**
 * t68: payments through the payment layer (PAY-01 to PAY-08, PAY-13 to PAY-17, PAY-19, INT-01). See specs/028-payments.
 *
 * The gate is driven with a signed fixture provider, in process and through WooCommerce's callback route.
 * The in-process checks apply a permitted payment or failure as the gateway would, before the next request.
 *
 * AC-1: a second payment of a paid order is refunded once, in full, without moving the order. A refusal flags staff.
 * AC-2: the same success twice, the return after the notice, and the notice of a refund made from the order screen
 *       each change the order once; a transaction held by one order cannot pay another.
 * AC-3: a pending notice changes nothing; a success for a cancelled order is flagged and not applied.
 * AC-4: unsigned, wrongly signed, other-amount, other-currency, unknown-order, other-gateway and other-shape requests
 *       are refused or stopped with no change, by notice and by return; the gate answers the real request.
 * AC-5: no card number from the payloads reaches the database or the payment log.
 * AC-6: each verified event is stored once with reference, kind, outcome, amount, currency and time.
 * AC-8: a stand-in provider is gated the same way.
 * AC-10: the settlement note exists and the order screen says paid is not received.
 *
 * @package MizzeySite\Tests\Integration
 */


namespace MizzeySite\Tests\Integration;

use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PaymentProvider;
use MizzeySite\Payments\PaymentRecord;
use MizzeySite\Payments\RefundLedger;
use MizzeySite\Payments\PayTabs\PayTabsProvider;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_fake_payment_provider.php';

/** A full card number that must never be stored, sent inside a payload where a careless handler could keep it. */
const T68_PAN = '5123456789012346';

/** A signed event fixture, with a distinct reference and provider order for each attempt. */
function t68_event( int $order_id, array $overrides = array() ): array {
	$reference = 't68-' . wp_generate_password( 16, false );
	return array_replace(
		array(
			'order_id'       => $order_id,
			'reference'      => $reference,
			'provider_order' => $reference . '-order',
			'kind'           => PaymentEvent::PAYMENT,
			'outcome'        => PaymentEvent::SUCCESS,
			'amount_cents'   => 5000,
			'currency'       => 'EGP',
			'occurred_at'    => '2026-11-01T14:10:00.000000',
			'integration'    => FakePaymentProvider::INTEGRATION,
			'card_number'    => T68_PAN,
		),
		$overrides
	);
}

/** A cumulative refund report has its own event reference for each reported total. */
function t68_refunded( array $payment, int $cents ): array {
	return array_replace( $payment, array(
		'reference'    => $payment['reference'] . '-refunded-' . $cents,
		'kind'         => PaymentEvent::REFUNDED,
		'amount_cents' => $cents,
	) );
}

/** Load the fixture in the separate HTTP process, only for requests carrying this run's scope token. */
function t68_http_fixture( Scenario $scenario, FakePaymentProvider $provider, string $secret ): array {
	$scope = wp_generate_password( 32, false );
	$file  = WPMU_PLUGIN_DIR . '/t68-payment-' . $scope . '.php';
	$template = <<<'PHP'
<?php
declare(strict_types=1);

use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Tests\Integration\FakePaymentProvider;

defined( 'ABSPATH' ) || exit;

if ( ! hash_equals( %s, $_SERVER['HTTP_X_MIZZEY_PAYMENT_TEST'] ?? '' ) ) {
	return;
}
add_action( 'plugins_loaded', static function (): void {
	require_once %s;
	$provider = new FakePaymentProvider( %s, %s );
	add_filter( 'mizzey_payment_providers', static fn ( array $providers ): array => array_merge( $providers, array( $provider ) ) );
	add_action( 'woocommerce_api_' . $provider->callbackAction(), static function () use ( $provider ): void {
		// The gate runs first and ends the request on any refusal or duplicate.
		$event = $provider->read( 'POST', wp_unslash( $_GET ), (string) file_get_contents( 'php://input' ) )->event;
		$order = $event && PaymentEvent::SUCCESS === $event->outcome ? wc_get_order( $event->orderId ) : false;
		if ( ! $order instanceof WC_Order || ! $provider->ownsOrder( $order ) ) {
			status_header( 500 );
			exit( 'fixture payment could not be applied' );
		}
		$order->payment_complete( $event->reference );
		status_header( 200 );
		exit( 'payment applied' );
	} );
}, 15 );
PHP;
	$stub = sprintf(
		$template,
		var_export( $scope, true ),
		var_export( __DIR__ . '/_fake_payment_provider.php', true ),
		var_export( $provider->id(), true ),
		var_export( $secret, true )
	);
	wp_mkdir_p( WPMU_PLUGIN_DIR );
	$scenario->on_finish( static function () use ( $file ): void {
		if ( is_file( $file ) ) {
			unlink( $file );
		}
	} );
	if ( strlen( $stub ) !== file_put_contents( $file, $stub ) ) {
		throw new \RuntimeException( 'Could not install the HTTP payment fixture.' );
	}
	return array( 'X-Mizzey-Payment-Test' => $scope );
}

run(
	new Scenario( 't68-payments', 'PAY-01 to PAY-08, PAY-13 to PAY-17, PAY-19, INT-01: the payment layer' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$secret   = 't68-' . wp_generate_password( 24, false );
		$provider = new FakePaymentProvider( 't68_card', $secret );
		$default_providers = null;
		$read_default = static function ( array $providers ) use ( &$default_providers ): array {
			$default_providers = $providers;
			return $providers;
		};
		add_filter( 'mizzey_payment_providers', $read_default, PHP_INT_MIN );
		PaymentGate::providers();
		remove_filter( 'mizzey_payment_providers', $read_default, PHP_INT_MIN );
		$check( array() === $default_providers, 'AC-8 the filter receives an empty default provider list' );
		// Isolate the fixture gateways during the scenario, even when a store gateway is configured.
		$register = static fn (): array => array( $provider );
		add_filter( 'mizzey_payment_providers', $register, PHP_INT_MAX - 1 );
		$s->on_finish( static function () use ( $register ): void {
			remove_filter( 'mizzey_payment_providers', $register, PHP_INT_MAX - 1 );
			PaymentGate::$finish = null;
			PaymentGate::releaseAll();
		} );

		$last                = null;
		PaymentGate::$finish = function ( int $status, string $word, string $location ) use ( &$last ): void {
			$last = array( 'status' => $status, 'word' => $word, 'location' => $location );
		};
		$notice = function ( array $event, ?string $signature = null ) use ( &$last, $provider, $secret ): ?array {
			$last = null;
			PaymentGate::releaseAll();
			$body = (string) wp_json_encode( $event );
			PaymentGate::handle( $provider, 'POST', array( 'signature' => $signature ?? hash_hmac( 'sha256', $body, $secret ) ), $body );
			return $last;
		};
		$return = function ( array $event, bool $signed = true ) use ( &$last, $provider, $secret ): ?array {
			$last = null;
			PaymentGate::releaseAll();
			$payload = (string) wp_json_encode( $event );
			$query   = array( 'payload' => $payload );
			if ( $signed ) {
				$query['signature'] = hash_hmac( 'sha256', $payload, $secret );
			}
			PaymentGate::handle( $provider, 'GET', $query, '' );
			return $last;
		};

		$product = $s->simple_product( 'T68 payment product', '50.00', null );
		// A placed order awaiting payment, as the checkout leaves it (WooCommerce stores a new order as Pending Payment).
		$order   = function ( string $method = 't68_card' ) use ( $s, $product ): \WC_Order {
			$o = wc_create_order();
			$o->add_product( $product, 1 );
			$o->set_payment_method( $method );
			$o->calculate_totals();
			$o->save();
			$s->track_order( $o->get_id() );
			return wc_get_order( $o->get_id() );
		};
		$fresh = fn ( int $id ): \WC_Order => wc_get_order( $id );

		// ---- AC-4: nothing unverified reaches the gateway ---------------------------------------------------------
		$a     = $order();
		$total = $a->get_total();
		$check( 5000 === (int) round( (float) $total * 100 ), 'fixture order totals 50.00 EGP (' . $total . ' ' . $a->get_currency() . ')' );

		$r = $notice( t68_event( $a->get_id() ), '' );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-4 unsigned notice refused 403' );
		$bad = t68_event( $a->get_id() );
		$sig = hash_hmac( 'sha256', (string) wp_json_encode( $bad ), $secret );
		$bad['amount_cents'] = 100;
		$r = $notice( $bad, $sig );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-4 notice altered after signing (amount) refused 403' );
		$r = $notice( t68_event( 999999999 ) );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-4 signed notice for an unknown order refused 403' );
		// A card payment for an order that now pays by cash on delivery: the money was taken, so it is recorded and
		// flagged for staff, once, and the gateway never acts on the order.
		$cod     = $order( 'cod' );
		$cod_obj = t68_event( $cod->get_id() );
		$r       = $notice( $cod_obj );
		$cod_now = $fresh( $cod->get_id() );
		$again   = $notice( $cod_obj );
		$check( 200 === ( $r['status'] ?? 0 ) && 'pending' === $cod_now->get_status() && 1 === count( PaymentRecord::events( $cod_now ) ) && 1 === count( PaymentRecord::attention( $cod_now ) ) && 403 === ( $again['status'] ?? 0 ) && 1 === count( PaymentRecord::attention( $fresh( $cod->get_id() ) ) ), 'AC-4 a signed payment for an order of another method is recorded and flagged for staff once, not applied (' . ( $r['status'] ?? 0 ) . ', ' . $cod_now->get_status() . ')' );
		$r = $notice( array( 'unrelated' => 'fixture' ) );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-4 a signed notice of another shape refused 403' );
		$unsigned = t68_event( $a->get_id(), array( 'amount_cents' => 100 ) );
		$r        = $return( $unsigned, false );
		$check( 403 === ( $r['status'] ?? 0 ) && str_contains( (string) ( $r['location'] ?? '' ), wc_get_checkout_url() ), 'AC-4 unsigned return refused and sent to the checkout' );
		$check( 'pending' === $fresh( $a->get_id() )->get_status() && $total === $fresh( $a->get_id() )->get_total(), 'AC-4 after every refusal the order is still pending at ' . $total );
		$check( array() === PaymentRecord::events( $fresh( $a->get_id() ) ), 'AC-4 refusals record no event' );

		$r = $notice( t68_event( $a->get_id(), array( 'amount_cents' => 4000 ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $a->get_id() )->get_status(), 'AC-4 signed success of 40.00 for a 50.00 order stopped, order still pending' );
		$check( 1 === count( PaymentRecord::attention( $fresh( $a->get_id() ) ) ), 'AC-4 the other amount is flagged for staff' );
		$r = $notice( t68_event( $a->get_id(), array( 'currency' => 'USD' ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $a->get_id() )->get_status() && 2 === count( PaymentRecord::attention( $fresh( $a->get_id() ) ) ), 'AC-4 signed success in another currency stopped and flagged' );

		// ---- AC-6 and AC-2: the first success goes through once ------------------------------------------------
		$b    = $order();
		$paid = t68_event( $b->get_id() );
		$r    = $notice( $paid );
		$check( null === $r, 'AC-6 a verified first success for a pending order goes on to the gateway' );
		$events = PaymentRecord::events( $fresh( $b->get_id() ) );
		$e      = $events[0] ?? array();
		$check( 1 === count( $events ) && $paid['reference'] === $e['reference'] && 'payment' === $e['kind'] && 'success' === $e['outcome'] && 5000 === $e['amount'] && 'EGP' === $e['currency'] && '' !== $e['occurred_at'] && $e['received_at'] > 0, 'AC-6 one event: reference, kind, outcome, amount, currency, times' );
		$fresh( $b->get_id() )->payment_complete( $paid['reference'] ); // what the gateway does
		$check( ! $fresh( $b->get_id() )->has_status( PaymentGate::AWAITING ), 'gateway step applied: order is ' . $fresh( $b->get_id() )->get_status() );

		$r = $notice( $paid );
		$check( 200 === ( $r['status'] ?? 0 ) && 'already handled' === $r['word'], 'AC-2 the same notice again is acknowledged and stops' );
		$r = $return( $paid );
		$check( 200 === ( $r['status'] ?? 0 ) && str_contains( (string) $r['location'], 'order-received' ), 'AC-2 the return after the notice stops and shows the order' );
		$check( 1 === count( PaymentRecord::events( $fresh( $b->get_id() ) ) ), 'AC-2 still one event after the repeats' );

		$moved = array_replace( $paid, array( 'order_id' => $a->get_id() ) );
		$r     = $notice( $moved );
		$check( 403 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $a->get_id() )->get_status(), 'AC-2 order B\'s transaction cannot pay order A (refused, A still pending)' );

		// ---- AC-1: a duplicate charge is refunded once through the provider -------------------------------------
		$provider->refund_reply = '556001';
		$status = $fresh( $b->get_id() )->get_status();
		$second = t68_event( $b->get_id() );
		$r      = $notice( $second );
		$check( 200 === ( $r['status'] ?? 0 ) && $status === $fresh( $b->get_id() )->get_status(), 'AC-1 a second success for the paid order is stopped, status unchanged' );
		$check( array( array( 'reference' => $second['reference'], 'amount_cents' => 5000 ) ) === $provider->refund_calls, 'AC-1 the selected provider is asked to refund the second payment in full, once, by its own reference' );
		$check( RefundLedger::madeHere( $fresh( $b->get_id() ), '556001' ) && array() === PaymentRecord::attention( $fresh( $b->get_id() ) ) && 0 === count( $fresh( $b->get_id() )->get_refunds() ), "AC-1 the refund is kept by reference, nothing is left for staff, and the order's own refunds are untouched" );
		$r = $notice( $second );
		$check( 'already handled' === ( $r['word'] ?? '' ) && 1 === count( $provider->refund_calls ), 'AC-1 the same second payment again is not refunded twice' );
		$r = $notice( t68_event( $b->get_id(), array( 'reference' => '556001', 'kind' => PaymentEvent::REFUND, 'provider_order' => $second['provider_order'] ) ) );
		$check( 'refund already recorded' === ( $r['word'] ?? '' ), "AC-1 the provider's notice of that refund is acknowledged without a record on the order" );
		$provider->refund_reply = null;
		$r     = $notice( t68_event( $b->get_id() ) );
		$flags = PaymentRecord::attention( $fresh( $b->get_id() ) );
		$check( 2 === count( $provider->refund_calls ) && 1 === count( $flags ) && str_contains( $flags[0]['message'], 'did not go through' ), 'AC-1 when the provider declines another refund, staff are flagged to refund it' );

		// ---- AC-3: pending, failure, cancelled -------------------------------------------------------------------
		$c = $order();
		$r = $notice( t68_event( $c->get_id(), array( 'outcome' => PaymentEvent::PENDING ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $c->get_id() )->get_status(), 'AC-3 a pending notice is recorded and changes nothing' );
		$r = $notice( t68_event( $c->get_id(), array( 'outcome' => PaymentEvent::FAILED ) ) );
		$check( null === $r, 'AC-3 a verified failure for an awaiting order goes on to the gateway' );
		$fresh( $c->get_id() )->update_status( 'failed' ); // what the gateway does
		$check( ! $fresh( $c->get_id() )->is_paid(), 'AC-3 the failed order is not paid' );
		$r = $notice( t68_event( $c->get_id() ) );
		$check( null === $r, 'AC-3 a later success for the failed order (a retry) goes on to the gateway' );

		$d = $order();
		$d->set_status( 'cancelled' );
		$d->save();
		$r = $notice( t68_event( $d->get_id() ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'cancelled' === $fresh( $d->get_id() )->get_status(), 'AC-3 a success for a cancelled order is not applied' );
		$check( 1 === count( PaymentRecord::attention( $fresh( $d->get_id() ) ) ), 'AC-3 the payment of a cancelled order is flagged' );

		// ---- AC-2 and AC-7: refunds counted once ------------------------------------------------------------------
		$fresh( $b->get_id() )->add_order_note( 'Fixture refund reference: 777001' );
		$check( RefundLedger::madeHere( $fresh( $b->get_id() ), '777001' ), 'AC-7 the refund made from the order screen is captured from the gateway note' );
		$r = $notice( t68_event( $b->get_id(), array( 'reference' => '777001', 'amount_cents' => 2000, 'kind' => PaymentEvent::REFUND ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'refund already recorded' === $r['word'], 'AC-2 the notice of that refund stops without a second record' );
		$dash = t68_event( $b->get_id(), array( 'reference' => '777002', 'amount_cents' => 1000, 'kind' => PaymentEvent::REFUND ) );
		$r    = $notice( $dash );
		$check( 'recorded' === ( $r['word'] ?? '' ) && 0 === count( $fresh( $b->get_id() )->get_refunds() ) && 2 === count( PaymentRecord::attention( $fresh( $b->get_id() ) ) ), 'AC-2 a refund\'s own notice not made here, of another provider order, is recorded, flagged for staff, written nowhere and never reaches the gateway' );
		$r = $notice( $dash );
		$check( 200 === ( $r['status'] ?? 0 ) && 'already handled' === $r['word'], 'AC-2 that refund notice again stops' );

		// ---- PAY-17: the provider reports a running total for the original payment ---------
		$g      = $order();
		$g_paid = t68_event( $g->get_id() );
		$notice( $g_paid );
		$fresh( $g->get_id() )->payment_complete( $g_paid['reference'] );
		$update = static fn ( int $cents ): array => t68_refunded( $g_paid, $cents );
		PaymentGate::releaseAll();
		wc_create_refund( array( 'order_id' => $g->get_id(), 'amount' => 20, 'reason' => 't68 order screen', 'refund_payment' => false ) );
		$r = $notice( $update( 2000 ) );
		$check( 'refunds match' === ( $r['word'] ?? '' ) && 1 === count( $fresh( $g->get_id() )->get_refunds() ) && array() === PaymentRecord::attention( $fresh( $g->get_id() ) ), 'PAY-17 the provider\'s refunded total equal to the order\'s refunds: nothing added, nothing flagged' );
		$r = $notice( $update( 2000 ) );
		$check( 'already handled' === ( $r['word'] ?? '' ), 'AC-2 the same refunded total again stops' );
		// A refund made in the provider's dashboard is recorded from the refund's own notice, whose amount and provider order are
		// signed: once, for its amount (audit, Codex follow-up).
		$dash = t68_event( $g->get_id(), array( 'reference' => '990777001', 'amount_cents' => 1000, 'kind' => PaymentEvent::REFUND, 'provider_order' => $g_paid['provider_order'] ) );
		$r     = $notice( $dash );
		$g_now = $fresh( $g->get_id() );
		$check( 'refund recorded' === ( $r['word'] ?? '' ) && 2 === count( $g_now->get_refunds() ) && 3000 === (int) round( (float) $g_now->get_total_refunded() * 100 ), 'PAY-17 a 10.00 refund made in the provider\'s dashboard is recorded on the order from its own signed notice (refunded ' . $g_now->get_total_refunded() . ')' );
		$r = $notice( $dash );
		$check( 'already handled' === ( $r['word'] ?? '' ) && 2 === count( $fresh( $g->get_id() )->get_refunds() ), 'PAY-17 the same refund notice again records nothing' );
		$r = $notice( $update( 3000 ) );
		$check( 'refunds match' === ( $r['word'] ?? '' ) && 2 === count( $fresh( $g->get_id() )->get_refunds() ), 'PAY-17 the payment then reported with that total refunded matches' );
		$r = $notice( $update( 2500 ) );
		$check( 2 === count( $fresh( $g->get_id() )->get_refunds() ) && 1 === count( PaymentRecord::attention( $fresh( $g->get_id() ) ) ), 'PAY-17 a refunded total below the order\'s refunds adds nothing and is flagged' );
		// The total is only compared. The gate records individual refunds from server notices.
		$r = $notice( $update( 4900 ) );
		$check( 'refund awaited' === ( $r['word'] ?? '' ) && 2 === count( $fresh( $g->get_id() )->get_refunds() ), 'PAY-17 a refunded total above the order\'s refunds writes nothing: the refund\'s own notice is awaited' );
		$r = $return( $update( 4000 ) );
		$check( 'ignored' === ( $r['word'] ?? '' ) && 2 === count( $fresh( $g->get_id() )->get_refunds() ), 'PAY-17 a refunded total on the customer\'s return is not even recorded' );
		// A refund notice of another provider order, presented with this order's reference, writes nothing and is flagged.
		$alien = t68_event( $g->get_id(), array( 'reference' => '990777002', 'amount_cents' => 1000, 'kind' => PaymentEvent::REFUND ) );
		$r     = $notice( $alien );
		$check( 2 === count( $fresh( $g->get_id() )->get_refunds() ) && 2 === count( PaymentRecord::attention( $fresh( $g->get_id() ) ) ), 'PAY-17 a refund notice of another provider order records nothing and is flagged' );
		// The second payment's own refund, reported as that payment marked refunded, is not the paid order's refund (Codex 3).
		$b_refunds = count( $fresh( $b->get_id() )->get_refunds() );
		$r = $notice( t68_refunded( $second, 5000 ) );
		$check( $b_refunds === count( $fresh( $b->get_id() )->get_refunds() ) && 'refunded' !== $fresh( $b->get_id() )->get_status(), 'AC-1 the refunded second payment, reported again by the provider, adds no refund to the order paid by the first' );
		$r = $notice( t68_event( $b->get_id(), array( 'reference' => '777003', 'kind' => PaymentEvent::VOID ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 3 === count( PaymentRecord::attention( $fresh( $b->get_id() ) ) ), 'AC-2 a void is recorded and flagged, not applied (' . ( $r['status'] ?? 0 ) . ', ' . wp_json_encode( array_column( PaymentRecord::attention( $fresh( $b->get_id() ) ), 'message' ) ) . ')' );

		// ---- AC-8: multiple providers can opt in -----------------------------------------------------------------
		$stand = new FakePaymentProvider( 't68_second_card', $secret . '-second' );
		$add_stand = static fn ( array $providers ): array => array_merge( $providers, array( $stand ) );
		add_filter( 'mizzey_payment_providers', $add_stand, PHP_INT_MAX );
		$s->on_finish( static fn () => remove_filter( 'mizzey_payment_providers', $add_stand, PHP_INT_MAX ) );
		$check( array( $provider, $stand ) === PaymentGate::providers(), 'AC-8 both providers join through mizzey_payment_providers' );
		$t = $order( $stand->id() );
		$payload = (string) wp_json_encode( t68_event( $t->get_id() ) );
		$last = null;
		PaymentGate::releaseAll();
		PaymentGate::handle( $stand, 'POST', array( 'signature' => hash_hmac( 'sha256', $payload, $secret ) ), $payload );
		$check( 403 === ( $last['status'] ?? 0 ), "AC-8 the second provider's notice signed by the first is refused by the same gate" );
		$last = null;
		PaymentGate::releaseAll();
		PaymentGate::handle( $stand, 'POST', array( 'signature' => hash_hmac( 'sha256', $payload, $secret . '-second' ) ), $payload );
		$check( null === $last && 1 === count( PaymentRecord::events( $fresh( $t->get_id() ) ) ), "AC-8 the second provider's verified first payment goes through and is recorded" );
		$check( null === PaymentGate::providerFor( $cod ) && $provider === PaymentGate::providerFor( $fresh( $b->get_id() ) ) && $stand === PaymentGate::providerFor( $t ), 'AC-8 orders are matched to their provider by gateway' );

		// ---- AC-10: paid is not received -------------------------------------------------------------------------
		ob_start();
		PaymentRecord::panel( $fresh( $b->get_id() ) );
		$panel = (string) ob_get_clean();
		$check( str_contains( $panel, 'Payment record' ) && str_contains( $panel, 'not at this time' ) && str_contains( $panel, $paid['reference'] ), 'AC-10 the order screen shows the record and says paid is not received' );
		$note = dirname( __DIR__, 3 ) . '/docs/payments-settlement.md';
		$check( is_readable( $note ) && str_contains( (string) file_get_contents( $note ), 'PAY-19' ), 'AC-10 the settlement note exists (docs/payments-settlement.md)' );

		// ---- Through WooCommerce's callback route, in a separate request ---------------------------------------
		$headers = t68_http_fixture( $s, $provider, $secret );
		$url = $provider->callbackUrl();
		// The fixture below exercises routing. Check the address the store actually sends to PayTabs too.
		$language = apply_filters( 'wpml_current_language', null );
		do_action( 'wpml_switch_language', 'ar' );
		$callback = PayTabsProvider::callbackUrl();
		do_action( 'wpml_switch_language', $language );
		$check( untrailingslashit( (string) get_option( 'home' ) ) . '/wc-api/mizzey_paytabs' === $callback,
			'AC-4 PayTabs uses the server path even from Arabic checkout' );
		$post = static function ( array $event, bool $signed = true ) use ( $url, $secret, $headers ): array {
			$body = (string) wp_json_encode( $event );
			$target = $signed ? add_query_arg( 'signature', hash_hmac( 'sha256', $body, $secret ), $url ) : $url;
			$res = wp_remote_post( $target, array( 'body' => $body, 'timeout' => 30, 'headers' => $headers + array( 'Content-Type' => 'application/json' ) ) ); // storefront-guard: exempt, a callback endpoint answering a word, not a page
			return is_wp_error( $res ) ? array( 0, $res->get_error_message() ) : array( (int) wp_remote_retrieve_response_code( $res ), trim( wp_remote_retrieve_body( $res ) ) );
		};
		$fresh = static function ( int $id ): \WC_Order {
			wp_cache_flush();
			return wc_get_order( $id );
		};
		PaymentGate::releaseAll();
		[ $code, $body ] = $post( t68_event( $a->get_id() ), false );
		$check( 403 === $code && 'refused' === $body, 'AC-4 the real request to the callback address, unsigned, is refused 403 by the gate [' . $code . ' ' . $body . ']' );

		$e = $order();
		$forged = (string) wp_json_encode( t68_event( $e->get_id(), array( 'amount_cents' => 100 ) ) );
		$res = wp_remote_get( add_query_arg( 'payload', rawurlencode( $forged ), $url ), array( 'headers' => $headers, 'redirection' => 0, 'timeout' => 30 ) ); // storefront-guard: exempt, a callback endpoint that redirects, the page itself is not read
		$check( 302 === (int) wp_remote_retrieve_response_code( $res ) && str_contains( (string) wp_remote_retrieve_header( $res, 'location' ), 'checkout' ) && 'pending' === $fresh( $e->get_id() )->get_status() && $total === $fresh( $e->get_id() )->get_total(), 'AC-4 an unsigned return claiming success at 1.00 redirects to checkout and leaves the order pending at ' . $total );

		$http_paid = t68_event( $e->get_id() );
		$locked = PaymentGate::lock( 'o' . $e->get_id() );
		[ $code, $body ] = $post( $http_paid );
		$check( $locked && 503 === $code && 'busy' === $body && array() === PaymentRecord::events( $fresh( $e->get_id() ) ) && 'pending' === $fresh( $e->get_id() )->get_status(), 'AC-2 a callback racing the order lock answers busy with no event or status change [' . $code . ' ' . $body . ']' );
		PaymentGate::releaseAll();

		[ $code, $body ] = $post( $http_paid );
		$paid_e = $fresh( $e->get_id() );
		$check( 200 === $code && 'payment applied' === $body && ! $paid_e->has_status( PaymentGate::AWAITING ) && $total === $paid_e->get_total(), 'AC-6 a signed HTTP success marks the order paid after the lock is released, with the total unchanged [' . $code . ' ' . $body . ']' );
		$check( 1 === count( PaymentRecord::events( $paid_e ) ) && $http_paid['reference'] === $paid_e->get_transaction_id(), 'AC-6 one event is recorded and the fixture gateway stores the same transaction' );
		[ $code, $body ] = $post( $http_paid );
		$check( 200 === $code && 'already handled' === $body && 1 === count( PaymentRecord::events( $fresh( $e->get_id() ) ) ), 'AC-2 the same HTTP notice again is acknowledged by the gate, still one event [' . $body . ']' );
		[ $code, $body ] = $post( $http_paid, false );
		$check( 403 === $code && 'refused' === $body, 'AC-4 the same HTTP notice without its signature is refused' );

		$f = $order();
		[ $code, $body ] = $post( t68_event( $f->get_id(), array( 'amount_cents' => 4000 ) ) );
		$check( 200 === $code && 'pending' === $fresh( $f->get_id() )->get_status() && $total === $fresh( $f->get_id() )->get_total(), 'AC-4 a signed HTTP success of 40.00 leaves the 50.00 order pending and its total unchanged [' . $body . ']' );

		// The local order screen uses WooCommerce's gateway refund path. Its notices arrive through HTTP.
		$gateway = static fn ( array $gateways ): array => array_merge( $gateways, array( new FakeRefundGateway( $provider ) ) );
		add_filter( 'woocommerce_payment_gateways', $gateway, 99 );
		$s->on_finish( static fn () => remove_filter( 'woocommerce_payment_gateways', $gateway, 99 ) );
		WC()->payment_gateways()->init();
		$provider->refund_calls = array();
		$provider->refund_reply = '555001';
		$refund = wc_create_refund( array( 'order_id' => $e->get_id(), 'amount' => 10, 'reason' => 't68', 'refund_payment' => true ) );
		$check( ! is_wp_error( $refund ) && array( array( 'reference' => $http_paid['reference'], 'amount_cents' => 1000 ) ) === $provider->refund_calls && RefundLedger::madeHere( $fresh( $e->get_id() ), '555001' ), 'AC-7 a 10.00 order-screen refund reaches the gateway once and the ledger keeps its reference' . ( is_wp_error( $refund ) ? ' (' . $refund->get_error_message() . ')' : '' ) );
		PaymentGate::releaseAll();

		$provider_order = $http_paid['provider_order'];
		[ $code, $body ] = $post( t68_event( $e->get_id(), array( 'reference' => '555001', 'amount_cents' => 1000, 'kind' => PaymentEvent::REFUND, 'provider_order' => $provider_order ) ) );
		$check( 'refund already recorded' === $body && 1 === count( $fresh( $e->get_id() )->get_refunds() ), 'AC-2 the HTTP notice of that refund does not add a second refund [' . $body . ']' );

		$provider->refund_reply = null;
		$refused = wc_create_refund( array( 'order_id' => $e->get_id(), 'amount' => 30, 'reason' => 't68', 'refund_payment' => true ) );
		$check( is_wp_error( $refused ) && 2 === count( $provider->refund_calls ) && 1 === count( $fresh( $e->get_id() )->get_refunds() ), 'AC-7 a refund the fixture provider refuses leaves no refund on the order' );
		$over = wc_create_refund( array( 'order_id' => $e->get_id(), 'amount' => 45, 'reason' => 't68', 'refund_payment' => true ) );
		$check( is_wp_error( $over ) && 2 === count( $provider->refund_calls ), 'AC-7 a refund above what is left is refused before the provider is asked (' . ( is_wp_error( $over ) ? $over->get_error_message() : 'made' ) . ')' );
		PaymentGate::releaseAll();

		[ $code, $body ] = $post( t68_refunded( $http_paid, 1000 ) );
		$check( 'refunds match' === $body && 1 === count( $fresh( $e->get_id() )->get_refunds() ) && array() === PaymentRecord::attention( $fresh( $e->get_id() ) ), 'AC-2 the HTTP report of a 10.00 refunded total after the order-screen refund adds nothing [' . $body . ']' );
		$dash_event = t68_event( $e->get_id(), array( 'reference' => '555002', 'amount_cents' => 500, 'kind' => PaymentEvent::REFUND, 'provider_order' => $provider_order ) );
		[ $code, $body ] = $post( $dash_event );
		$check( 'refund recorded' === $body && 2 === count( $fresh( $e->get_id() )->get_refunds() ), "PAY-17 a 5.00 refund made in the fixture provider's dashboard is recorded once from its own HTTP notice [" . $body . ']' );
		[ $code, $body ] = $post( t68_refunded( $http_paid, 1500 ) );
		$check( 'refunds match' === $body && 2 === count( $fresh( $e->get_id() )->get_refunds() ), 'PAY-17 the HTTP report of that refunded total matches [' . $body . ']' );
		[ $code, $body ] = $post( t68_refunded( $http_paid, 1500 ) );
		$check( 'already handled' === $body && 2 === count( $fresh( $e->get_id() )->get_refunds() ), 'AC-2 the same HTTP refunded total again adds nothing' );

		// ---- Binding: a signed transaction is tied to the order it pays (audit 2 November, C M-1, L-2, L-3) ---------
		// Someone else's success presented with a paid order's reference: refunded as a second payment, and never shown
		// that order's confirmation page.
		$replay = t68_event( $b->get_id() );
		$r      = $return( $replay );
		$check( 200 === ( $r['status'] ?? 0 ) && ! str_contains( (string) ( $r['location'] ?? '' ), 'order-received' ) && $paid['provider_order'] === (string) $fresh( $b->get_id() )->get_meta( PaymentGate::PROVIDER_ORDER ), "M-1 another provider order's return never shows this order's confirmation page and the paying provider order stays pinned" );
		// A failure of another amount cannot fail an order awaiting payment; one of its own amount can.
		$waiting = $order();
		$r_other = $notice( t68_event( $waiting->get_id(), array( 'outcome' => PaymentEvent::FAILED, 'amount_cents' => 7300 ) ) );
		$r_own   = $notice( t68_event( $waiting->get_id(), array( 'outcome' => PaymentEvent::FAILED ) ) );
		$check( 403 === ( $r_other['status'] ?? 0 ) && null === $r_own && 'pending' === $fresh( $waiting->get_id() )->get_status(), 'M-1 a signed failure of another amount is refused for an order awaiting payment; a failure of its own amount goes to the gateway' );
		$foreign = $notice( t68_event( $order()->get_id(), array( 'integration' => 'another-store' ) ) );
		$ours    = $notice( t68_event( $order()->get_id() ) );
		$check( 403 === ( $foreign['status'] ?? 0 ) && null === $ours, 'M-1 a transaction of an integration the store does not use is refused; one of its own goes on' );
		// A success of the wrong amount, returned again and again, is flagged once.
		$short = $order();
		$low   = t68_event( $short->get_id(), array( 'amount_cents' => 4000 ) );
		$return( $low );
		$return( $low );
		$return( $low );
		$check( 1 === count( PaymentRecord::attention( $fresh( $short->get_id() ) ) ) && 'pending' === $fresh( $short->get_id() )->get_status(), 'L-2 a mismatched success returned three times is flagged once and does not pay the order' );
		// NFR-10: a signature that does not verify (as after the provider changes its secret) is an error, which the monitor
		// raises; an unsigned request stays a warning.
		$count = static function ( string $needle ): int {
			$n = 0;
			foreach ( defined( 'WC_LOG_DIR' ) ? ( glob( trailingslashit( WC_LOG_DIR ) . PaymentGate::LOG_SOURCE . '*' ) ?: array() ) : array() as $file ) {
				$n += substr_count( (string) file_get_contents( $file ), $needle );
			}
			return $n;
		};
		$errors_before = $count( 'ERROR notice refused: bad_signature' );
		$notice( t68_event( $order()->get_id() ), str_repeat( 'ab', 32 ) );
		$check( $count( 'ERROR notice refused: bad_signature' ) === $errors_before + 1, 'NFR-10 a notice whose signature does not verify is logged as an error, for the monitor to raise' );

		// FR-011: only staff see a provider's key mode mismatch, with no notice when modes match.
		$production = 'production' === wp_get_environment_type();
		$mode = $production ? 'test' : 'live';
		$key_mode = static function ( string $default, PaymentProvider $candidate ) use ( $provider, &$mode ): string {
			return $candidate === $provider ? $mode : $default;
		};
		add_filter( 'mizzey_payment_key_mode', $key_mode, 10, 2 );
		$s->on_finish( static fn () => remove_filter( 'mizzey_payment_key_mode', $key_mode, 10 ) );
		$key_notice = static function (): string {
			ob_start();
			PaymentGate::keyNotice();
			return (string) ob_get_clean();
		};
		$admin_ids = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$was = get_current_user_id();
		try {
			wp_set_current_user( 0 );
			$guest_notice = $key_notice();
			wp_set_current_user( (int) ( $admin_ids[0] ?? 0 ) );
			$admin_notice = $key_notice();
			$mode = $production ? 'live' : 'test';
			$matching_notice = $key_notice();
		} finally {
			wp_set_current_user( $was );
		}
		$check( '' === $guest_notice && '' === $matching_notice && 1 === substr_count( $admin_notice, 'class="notice notice-' ) && str_contains( $admin_notice, $provider->id() ) && str_contains( $admin_notice, $production ? 'using test keys' : 'using live keys' ), 'FR-011 only staff see the registered provider warning when key mode and environment disagree' );

		// ---- AC-5: no card number kept ---------------------------------------------------------------------------
		$like = '%' . $wpdb->esc_like( T68_PAN ) . '%';
		$hits = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_value LIKE %s", $like ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_content LIKE %s", $like ) )
			+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", $like ) );
		$logs = defined( 'WC_LOG_DIR' ) ? ( glob( trailingslashit( WC_LOG_DIR ) . PaymentGate::LOG_SOURCE . '*' ) ?: array() ) : array();
		foreach ( $logs as $file ) {
			$hits += substr_count( (string) file_get_contents( $file ), T68_PAN );
		}
		$check( 0 === $hits, 'AC-5 the full card number in the payloads is in no order meta, note, option or payment log (' . count( $logs ) . ' log files read)' );

		return $ok;
	}
);
