<?php
/**
 * t157: the PayTabs provider behind the payment gate (PAY-02, PAY-04, PAY-05, PAY-07, PAY-08, PAY-16, PAY-17).
 * See specs/073-paytabs-payments, slice 2.
 *
 * The provider is driven through the gate in process with answers in PayTabs' documented shape. Every request to
 * PayTabs is answered by a stub on `pre_http_request`: nothing leaves the machine. The keys are fixture values.
 *
 * AC-03: a notice with a wrong signature, an edited amount or another order's cart id changes nothing and is recorded.
 * AC-04: the same notice twice, or a notice and the query of the same payment, mark the order paid once.
 * AC-05: full and partial refunds reach PayTabs with the order's own reference and cart id; a refund above the balance
 *        is refused before the call; a refused answer (HTTP 200, status E) is a failure.
 * AC-08: no key value appears in the database, the payment log, or any refusal the provider gives.
 *
 * @package MizzeySite\Tests\Integration
 */


namespace MizzeySite\Tests\Integration;

use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PaymentRecord;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Payments\RefundLedger;
use MizzeySite\Payments\RefundResult;

require_once __DIR__ . '/_bootstrap.php';

/** One PayTabs transaction answer, in the shape of its notice and its query answer. */
function t157_answer( string $cart_id, string $tran_ref, array $overrides = array(), array $result = array() ): array {
	return array_replace(
		array(
			'tran_ref'         => $tran_ref,
			'merchantId'       => 77001,
			'profileId'        => 99001,
			'cart_id'          => $cart_id,
			'cart_description' => 'Order ' . $cart_id,
			'cart_currency'    => 'EGP',
			'cart_amount'      => '50.00',
			'tran_currency'    => 'EGP',
			'tran_total'       => $overrides['cart_amount'] ?? '50.00',
			'tran_type'        => 'Sale',
			'tran_class'       => 'ECom',
			'customer_details' => array(
				'name'    => 'Fixture Shopper',
				'email'   => 'shopper@example.invalid',
				'phone'   => '01000000000',
				'street1' => 'Fixture street',
				'city'    => 'Cairo',
				'country' => 'EG',
			),
			'payment_result'   => array_replace(
				array(
					'response_status'  => 'A',
					'response_code'    => 'G77310',
					'response_message' => 'Authorised',
					'transaction_time' => '2026-12-12T10:00:00Z',
				),
				$result
			),
			'payment_info'     => array(
				'payment_method'      => 'Visa',
				'card_type'           => 'Credit',
				'card_scheme'         => 'Visa',
				'payment_description' => '4111 11## #### 1111',
				'expiryMonth'         => 12,
				'expiryYear'          => 2030,
			),
			'serviceId'        => 2,
			'trace'            => 'PMNT0401.fixture',
		),
		$overrides
	);
}

/** A test gateway on the order screen that refunds through the provider, as the slice 3 gateway will. */
final class T157RefundGateway extends \WC_Payment_Gateway {
	public function __construct( private readonly PayTabsProvider $provider ) {
		$this->id           = PayTabsProvider::ID;
		$this->method_title = 'Fixture PayTabs gateway';
		$this->title        = 'Card';
		$this->supports     = array( 'products', 'refunds' );
		$this->enabled      = 'yes';
	}

	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order     = wc_get_order( $order_id );
		$reference = $this->provider->refund( $order, (string) $order->get_transaction_id(), (int) round( (float) $amount * 100 ) );
		if ( null === $reference ) {
			return new \WP_Error( 't157_refund_not_made', 'The refund was not made.' );
		}
		$order->add_order_note( PayTabsProvider::refundNote( $reference ) );
		return true;
	}
}

run(
	new Scenario( 't157-paytabs-provider', 'PAY-02, PAY-04, PAY-05, PAY-07, PAY-08, PAY-16, PAY-17: the PayTabs provider' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		// Fixture keys only, made for this run.
		$profile  = '99001';
		$key      = 'T157SK' . wp_generate_password( 30, false );
		$wrong    = 'T157SK' . wp_generate_password( 30, false );
		$endpoint = PayTabsProvider::DEFAULT_ENDPOINT;
		$provider = PayTabsProvider::with( $profile, $key );
		$check( $provider instanceof PayTabsProvider, 'fixture: a provider is built from a profile id and a server key' );
		$check( null === PayTabsProvider::with( '', $key ) && null === PayTabsProvider::with( $profile, '' ) && null === PayTabsProvider::with( $profile, $key, 'http://secure-egypt.paytabs.com' ), 'FR-002 a missing profile id or server key, or an endpoint that is not HTTPS, gives no provider' );
		if ( ! defined( 'MIZZEY_PAYTABS_SERVER_KEY' ) && ! defined( 'MIZZEY_PAYTABS_PROFILE_ID' ) ) {
			$listed = array_map( static fn ( $p ) => $p->id(), PaymentGate::providers() );
			$check( null === PayTabsProvider::fromConstants() && ! in_array( PayTabsProvider::ID, $listed, true ), 'FR-002 with no keys in wp-config.php the gate is offered no PayTabs provider' );
		} else {
			$s->note( 'SKIP  FR-002 no-keys registration: this site defines PayTabs keys' );
		}
		$added = PayTabsProvider::addTo( array() );
		$check( defined( 'MIZZEY_PAYTABS_SERVER_KEY' ) || array() === $added, 'FR-002 the provider list filter adds nothing without keys' );

		// The stub: every request to PayTabs is answered here and recorded.
		$calls        = array();
		$sales        = array();
		$refund_reply = null;
		$stub         = static function ( $pre, $args, $url ) use ( &$calls, &$sales, &$refund_reply, $endpoint ) {
			if ( ! is_string( $url ) || ! str_starts_with( $url, $endpoint ) ) {
				return $pre;
			}
			$path    = substr( $url, strlen( $endpoint ) );
			$body    = json_decode( (string) ( $args['body'] ?? '' ), true );
			$calls[] = array(
				'path'    => $path,
				'auth'    => (string) ( $args['headers']['authorization'] ?? '' ),
				'timeout' => (int) ( $args['timeout'] ?? 0 ),
				'body'    => is_array( $body ) ? $body : array(),
			);
			if ( '/payment/query' === $path ) {
				$answer = $sales[ $body['tran_ref'] ?? '' ] ?? array( 'code' => 2, 'message' => 'Transaction not found' );
				$code   = isset( $sales[ $body['tran_ref'] ?? '' ] ) ? 200 : 400;
			} elseif ( '/payment/request' === $path && 'network' === $refund_reply ) {
				return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
			} elseif ( 'throw' === $refund_reply ) {
				throw new \RuntimeException( 'authorization: ' . $args['headers']['authorization'] );
			} elseif ( 'error' === $refund_reply ) {
				return new \WP_Error( $args['headers']['authorization'], 'authorization: ' . $args['headers']['authorization'] );
			} elseif ( 'http' === $refund_reply || 'empty' === $refund_reply ) {
				return array( 'body' => 'empty' === $refund_reply ? '{}' : '{"payment_result":{"response_status":"E"}}', 'response' => array( 'code' => 'empty' === $refund_reply ? 200 : 503 ) );
			} elseif ( '/payment/request' === $path && 'html' === $refund_reply ) {
				return array( 'headers' => array(), 'body' => '<html>Bad gateway</html>', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
			} elseif ( '/payment/request' === $path && is_array( $refund_reply ) ) {
				$answer = $refund_reply;
				$code   = 200;
			} else {
				return new \WP_Error( 'http_request_failed', 'unexpected request' );
			}
			return array( 'headers' => array(), 'body' => (string) wp_json_encode( $answer ), 'response' => array( 'code' => $code, 'message' => 'OK' ), 'cookies' => array(), 'filename' => null );
		};
		add_filter( 'pre_http_request', $stub, 10, 3 );

		$register = static fn (): array => array( $provider );
		add_filter( 'mizzey_payment_providers', $register, PHP_INT_MAX - 1 );
		$gateway = static fn ( array $gateways ): array => array_merge( $gateways, array( new T157RefundGateway( $provider ) ) );
		add_filter( 'woocommerce_payment_gateways', $gateway, 99 );
		WC()->payment_gateways()->init();
		$other_db = null;
		$s->on_finish( static function () use ( $stub, $register, $gateway, &$other_db ): void {
			remove_filter( 'pre_http_request', $stub, 10 );
			remove_filter( 'mizzey_payment_providers', $register, PHP_INT_MAX - 1 );
			remove_filter( 'woocommerce_payment_gateways', $gateway, 99 );
			PaymentGate::$finish = null;
			PaymentGate::releaseAll();
			if ( $other_db instanceof \wpdb ) {
				$other_db->close();
			}
		} );

		// Every word and reason the gate or the provider gives, for AC-08.
		$texts               = array();
		$last                = null;
		PaymentGate::$finish = function ( int $status, string $word, string $location ) use ( &$last, &$texts ): void {
			$last    = array( 'status' => $status, 'word' => $word, 'location' => $location );
			$texts[] = $word . ' ' . $location;
		};
		$notice = function ( array $answer, ?string $signature = null, ?string $body = null ) use ( &$last, &$texts, $provider, $key ): ?array {
			$last = null;
			PaymentGate::releaseAll();
			$body    = $body ?? (string) wp_json_encode( $answer );
			$headers = null === $signature ? array( 'signature' => hash_hmac( 'sha256', $body, $key ) ) : ( '' === $signature ? array() : array( 'signature' => $signature ) );
			$texts[] = $provider->read( 'POST', array(), $body, $headers )->reason;
			PaymentGate::handle( $provider, 'POST', array(), $body, $headers );
			return $last;
		};
		$query = function ( string $tran_ref ) use ( &$last, $provider ): ?array {
			$last = null;
			PaymentGate::releaseAll();
			PaymentGate::handle( $provider, PayTabsProvider::QUERY, array( 'tran_ref' => $tran_ref ), '' );
			return $last;
		};
		$log_count = static function ( string $needle ): int {
			$n = 0;
			foreach ( defined( 'WC_LOG_DIR' ) ? ( glob( trailingslashit( WC_LOG_DIR ) . PaymentGate::LOG_SOURCE . '*' ) ?: array() ) : array() as $file ) {
				$n += substr_count( (string) file_get_contents( $file ), $needle );
			}
			return $n;
		};

		$product = $s->simple_product( 'T157 payment product', '50.00', null );
		$order   = function () use ( $s, $product ): \WC_Order {
			$o = wc_create_order();
			$o->add_product( $product, 1 );
			$o->set_payment_method( PayTabsProvider::ID );
			$o->calculate_totals();
			$o->save();
			$s->track_order( $o->get_id() );
			return wc_get_order( $o->get_id() );
		};
		$fresh = static function ( int $id ): \WC_Order {
			wp_cache_flush();
			return wc_get_order( $id );
		};
		$ref = static fn (): string => 'TST' . wp_rand( 1000000000, 1999999999 ) . wp_rand( 100, 999 );
		$pay = function ( \WC_Order $o, string $tran_ref, int $attempt = 1 ) use ( $notice, &$sales, $fresh ): ?array {
			$answer               = t157_answer( PayTabsProvider::cartId( $o, $attempt ), $tran_ref, array( 'cart_amount' => $o->get_total() ) );
			$sales[ $tran_ref ]   = $answer;
			$r                    = $notice( $answer );
			if ( null === $r ) {
				$fresh( $o->get_id() )->payment_complete( $tran_ref ); // what the gateway does with a first success
			}
			return $r;
		};

		// AC-03: check the original JSON token, including digits a float conversion would lose.
		$money_order = $order();
		$money_cart  = PayTabsProvider::cartId( $money_order, 1 );
		foreach ( array( '49.999', '50.000', '5e1', '"1e2"', '"-5"', '"+50"', '0', '""', '"0000000000000000000050.00"', '" 50"', '50.0000000000000001' ) as $token ) {
			$raw = str_replace( '"cart_amount":"50.00"', '"cart_amount":' . $token, wp_json_encode( t157_answer( $money_cart, $ref() ) ) );
			$r   = $notice( array(), null, $raw );
			$check( 403 === ( $r['status'] ?? 0 ) && array() === PaymentRecord::events( $fresh( $money_order->get_id() ) ), 'AC-03 decimal syntax ' . $token );
		}
		foreach ( array( '0.01', 1.2, 50, '49.99' ) as $i => $valid ) {
			$tr = $ref();
			$sales[ $tr ] = t157_answer( $money_cart, $tr, array( 'cart_amount' => $valid ) );
			$check( array( 1, 120, 5000, 4999 )[ $i ] === $provider->query( $tr )->event?->amountCents, 'AC-03 exact cents ' . $valid );
		}

		// AC-04: a later approval still counts after a pending status, an unknown status or a decline.
		foreach ( array( 'H', 'P', 'Z', 'D', 'E' ) as $status ) {
			$waiting = $order();
			$tr      = $ref();
			$cart    = PayTabsProvider::cartId( $waiting, 1 );
			$pending = t157_answer( $cart, $tr, array(), array( 'response_status' => $status ) );
			$notice( $pending );
			$winner = in_array( $status, array( 'P', 'E' ), true ) ? $ref() : $tr;
			if ( $winner !== $tr ) {
				$pay( $waiting, $winner, 2 );
			}
			$refund_reply = t157_answer( $cart, $ref(), array( 'tran_type' => 'Refund' ) );
			$n_before     = count( $calls );
			$pay( $waiting, $tr );
			$notice( $pending );
			$repeat = $notice( $sales[ $tr ] );
			$now    = $fresh( $waiting->get_id() );
			$events = PaymentRecord::events( $now );
			$check( $winner === $now->get_transaction_id() && 'success' === $events[0]['outcome'] && 'already handled' === ( $repeat['word'] ?? '' )
				&& ( $winner === $tr ? 1 === count( $events ) && count( $calls ) === $n_before
					: 2 === count( $events ) && count( $calls ) === $n_before + 2 && $tr === $calls[ $n_before + 1 ]['body']['tran_ref'] && RefundLedger::madeHere( $now, $refund_reply['tran_ref'] ) ),
				'AC-04 ' . $status . ( $winner === $tr ? ' then approval pays once' : ' then late approval refunded once' ) );
		}

		// A gateway interrupted after the gate saved the approval can still finish paying the waiting order.
		$interrupted = $order();
		$tr          = $ref();
		$notice( t157_answer( PayTabsProvider::cartId( $interrupted, 1 ), $tr ) );
		$pay( $interrupted, $tr );
		$now = $fresh( $interrupted->get_id() );
		$check( $tr === $now->get_transaction_id() && 1 === count( PaymentRecord::events( $now ) ), 'AC-04 interrupted gateway resumes once' );

		// ---- AC-03: nothing unverified or unbound changes an order ------------------------------------------------
		$a       = $order();
		$a_cart  = PayTabsProvider::cartId( $a, 1 );
		$check( $a->get_id() . '-1' === $a_cart && 5000 === (int) round( (float) $a->get_total() * 100 ), 'fixture: cart id is order id and attempt (' . $a_cart . '), order totals 50.00' );
		$errors  = $log_count( 'ERROR notice refused: bad_signature' );
		$signed  = (string) wp_json_encode( t157_answer( $a_cart, $ref() ) );
		$edited  = str_replace( '"cart_amount":"50.00"', '"cart_amount":"1.00"', $signed );
		$r1      = $notice( array(), hash_hmac( 'sha256', $signed, $key ), $edited );
		$r2      = $notice( t157_answer( $a_cart, $ref() ), '' );
		$r3      = $notice( array(), hash_hmac( 'sha256', $signed, $wrong ), $signed );
		$check( $edited !== $signed && 403 === ( $r1['status'] ?? 0 ) && 'refused' === ( $r1['word'] ?? '' ), 'AC-03 a notice whose amount was edited after signing is refused 403' );
		$check( 403 === ( $r2['status'] ?? 0 ) && 403 === ( $r3['status'] ?? 0 ), 'AC-03 a notice with no signature header, or signed with another key, is refused 403' );
		$check( $errors + 2 === $log_count( 'ERROR notice refused: bad_signature' ), 'AC-03 each wrong signature is recorded in the payment log as an error' );
		$r = $notice( t157_answer( 'ORDER-' . $a->get_id(), $ref() ) );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-03 a signed notice whose cart id is not one of the store\'s is refused' );
		$r = $notice( t157_answer( $a_cart, $ref(), array( 'cart_amount' => '40.00' ), array( 'response_status' => 'D' ) ) );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-03 a signed failure of another amount is refused by the binding check' );
		$r = $notice( t157_answer( $a_cart, $ref(), array( 'cart_currency' => 'USD' ) ) );
		$check( 403 === ( $r['status'] ?? 0 ), 'AC-03 a signed notice in another currency is refused by the binding check' );
		$check( 'pending' === $fresh( $a->get_id() )->get_status() && array() === PaymentRecord::events( $fresh( $a->get_id() ) ), 'AC-03 after every refusal order A is still pending with no event recorded' );
		$r = $notice( t157_answer( $a_cart, $ref(), array( 'cart_amount' => '40.00' ) ) );
		$check( 200 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $a->get_id() )->get_status() && 1 === count( PaymentRecord::attention( $fresh( $a->get_id() ) ) ), 'AC-03 a signed success of 40.00 for a 50.00 order does not pay it: recorded and flagged for staff' );
		$r = $provider->read( 'GET', array( 'tranRef' => $ref(), 'cartId' => $a_cart, 'respStatus' => 'A' ), '' );
		$check( ! $r->isVerified() && 'return' === $r->channel, 'FR-006 the browser\'s return is never taken as PayTabs\' word' );

		// Status map: A success, D E X V failed, all other statuses pending.
		$m = $order();
		$outcomes = array();
		foreach ( array( 'H', 'P', 'D', 'E', 'X', 'V', 'Z' ) as $status ) {
			$tr = $ref();
			$notice( t157_answer( PayTabsProvider::cartId( $m, 1 ), $tr, array(), array( 'response_status' => $status ) ) );
			foreach ( PaymentRecord::events( $fresh( $m->get_id() ) ) as $e ) {
				if ( $e['reference'] === $tr ) {
					$outcomes[ $status ] = $e['outcome'];
				}
			}
		}
		$check( array( 'H' => 'pending', 'P' => 'pending', 'D' => 'failed', 'E' => 'failed', 'X' => 'failed', 'V' => 'failed', 'Z' => 'pending' ) === $outcomes && 'pending' === $fresh( $m->get_id() )->get_status(), 'FR-005 H, P and unknown statuses stay pending, D E X V fail, none pays the order (' . wp_json_encode( $outcomes ) . ')' );

		// ---- AC-04: one payment, applied once -----------------------------------------------------------------
		$b    = $order();
		$b_tr = $ref();
		$r    = $pay( $b, $b_tr );
		$check( null === $r && 'processing' === $fresh( $b->get_id() )->get_status(), 'AC-04 a signed first success goes on to the gateway and pays the order' );
		$e = PaymentRecord::events( $fresh( $b->get_id() ) )[0] ?? array();
		$check( $b_tr === ( $e['reference'] ?? '' ) && 'success' === $e['outcome'] && 5000 === $e['amount'] && 'EGP' === $e['currency'] && '2026-12-12T10:00:00Z' === $e['occurred_at'], 'FR-008 the payment is recorded with reference, outcome, amount, currency and time' );
		$r = $notice( $sales[ $b_tr ] );
		$q = $query( $b_tr );
		$check( 'already handled' === ( $r['word'] ?? '' ) && 'already handled' === ( $q['word'] ?? '' ) && 1 === count( PaymentRecord::events( $fresh( $b->get_id() ) ) ), 'AC-04 the same notice again, and the query of the same payment after it, change nothing (one event)' );
		$c    = $order();
		$c_tr = $ref();
		$sales[ $c_tr ] = t157_answer( PayTabsProvider::cartId( $c, 1 ), $c_tr );
		$n_before = count( $calls );
		$q        = $query( $c_tr );
		$check( null === $q && '/payment/query' === ( $calls[ $n_before ]['path'] ?? '' ) && array( 'profile_id' => 99001, 'tran_ref' => $c_tr ) === ( $calls[ $n_before ]['body'] ?? null ) && $key === $calls[ $n_before ]['auth'] && $calls[ $n_before ]['timeout'] >= 15, 'FR-006 the query asks /payment/query with the profile id and tran_ref, the server key in the authorization header' );
		$fresh( $c->get_id() )->payment_complete( $c_tr );
		$r = $notice( $sales[ $c_tr ] );
		$check( 'already handled' === ( $r['word'] ?? '' ) && 1 === count( PaymentRecord::events( $fresh( $c->get_id() ) ) ), 'AC-04 a notice arriving after the query of the same payment changes nothing (one event)' );
		// A true race: another request holds the order's payment lock, so this notice waits, then stops with no change.
		$d    = $order();
		$d_tr = $ref();
		$other_db = new \wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$held     = (string) $other_db->get_var( $other_db->prepare( 'SELECT GET_LOCK(%s, 0)', 'mizzey_pay_o' . $d->get_id() ) );
		$r        = $notice( t157_answer( PayTabsProvider::cartId( $d, 1 ), $d_tr ) );
		$other_db->query( $other_db->prepare( 'SELECT RELEASE_LOCK(%s)', 'mizzey_pay_o' . $d->get_id() ) );
		$check( '1' === $held && 503 === ( $r['status'] ?? 0 ) && array() === PaymentRecord::events( $fresh( $d->get_id() ) ), 'AC-04 a notice racing a request that holds the order waits, answers busy and changes nothing' );
		// Another order's cart id cannot carry a payment that is already held.
		$moved = t157_answer( PayTabsProvider::cartId( $d, 1 ), $b_tr );
		$r     = $notice( $moved );
		$check( 403 === ( $r['status'] ?? 0 ) && 'pending' === $fresh( $d->get_id() )->get_status() && array() === PaymentRecord::events( $fresh( $d->get_id() ) ), 'AC-03 order B\'s payment sent with order D\'s cart id is refused; D is still pending' );

		// A second attempt's payment of an order already paid: refunded in full through the provider (028 D-25).
		$refund_reply = t157_answer( PayTabsProvider::cartId( $b, 2 ), 'TSTRF' . wp_rand( 100000, 999999 ), array( 'tran_type' => 'Refund' ) );
		$b2_tr        = $ref();
		$n_before     = count( $calls );
		$r            = $pay( $b, $b2_tr, 2 );
		$sent         = $calls[ $n_before + 1 ]['body'] ?? array();
		$check( 200 === ( $r['status'] ?? 0 ) && 'refund' === ( $sent['tran_type'] ?? '' ) && $b2_tr === ( $sent['tran_ref'] ?? '' ) && $b->get_id() . '-2' === ( $sent['cart_id'] ?? '' ) && 50.0 === (float) ( $sent['cart_amount'] ?? 0 ) && RefundLedger::madeHere( $fresh( $b->get_id() ), $refund_reply['tran_ref'] ), 'AC-04 a second payment of a paid order is refunded once by its own reference and cart id' );

		// AC-04: staff must never be asked to repeat an automatic refund that may have gone through.
		$double = $order();
		$pay( $double, $ref() );
		$extra        = $ref();
		$extra_cart   = PayTabsProvider::cartId( $double, 2 );
		$resolved     = t157_answer( $extra_cart, $ref(), array( 'tran_type' => 'Refund' ) );
		$refund_reply = $resolved;
		$refund_reply['payment_result']['response_status'] = 'H';
		$pay( $double, $extra, 2 );
		$flags = PaymentRecord::attention( $fresh( $double->get_id() ) );
		$check( 1 === count( $flags ) && str_contains( $flags[0]['message'], "automatic refund's outcome is unknown" ) && ! str_contains( $flags[0]['message'], 'refund the second payment' ), 'AC-04 check before refunding' );
		$query( $extra );
		$n_before = count( $calls );
		$retry    = $provider->refundTransaction( $extra, 100 );
		$check( 'unknown' === ( $retry->outcome ?? '' ) && $n_before === count( $calls ), 'AC-04 sale query cannot release a refund' );
		$notice( $resolved );
		$now = $fresh( $double->get_id() );
		$check( RefundLedger::madeHere( $now, $resolved['tran_ref'] ) && ! $now->get_refunds() && ! PaymentRecord::attention( $now )
			&& 'refused' === $provider->refundTransaction( $extra, 100 )->outcome, 'AC-04 second payment notice settles outside order refunds' );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $double, 3 ), $ref(), array( 'tran_type' => 'Refund' ), array( 'response_status' => 'E' ) );
		$third = $ref();
		$pay( $double, $third, 3 );
		$flags = PaymentRecord::attention( $fresh( $double->get_id() ) );
		$check( 1 === count( $flags ) && str_contains( $flags[0]['message'], 'refund the second payment' ), 'AC-04 explicit refusal needs action' );

		// A dashboard refund of a second sale changes only that sale's balance, once.
		$third_cart = PayTabsProvider::cartId( $double, 3 );
		$dashboard  = t157_answer( $third_cart, $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '20.00' ) );
		$notice( $dashboard );
		$notice( $dashboard );
		$now          = $fresh( $double->get_id() );
		$flags        = PaymentRecord::attention( $now );
		$refund_reply = t157_answer( $third_cart, $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '30.01' ) );
		$n_before     = count( $calls );
		$above        = $provider->refundTransaction( $third, 3001 );
		$check( RefundResult::REFUSED === $above->outcome && count( $calls ) <= $n_before + 1 && ! $now->get_refunds()
			&& 2 === count( $flags ) && str_contains( $flags[1]['message'], $third ), 'AC-05 second sale dashboard cap and flag' );
		$refund_reply = t157_answer( $third_cart, $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '30.00' ) );
		$check( RefundResult::APPROVED === $provider->refundTransaction( $third, 3000 )->outcome, 'AC-05 second sale remainder counted once' );

		$refund_reply = t157_answer( PayTabsProvider::cartId( $double, 1 ), $ref(), array( 'tran_type' => 'Refund' ) );
		$check( RefundResult::APPROVED === $provider->refundTransaction( $now->get_transaction_id(), 5000 )->outcome
			&& RefundLedger::madeHere( $now, $dashboard['tran_ref'] ), 'AC-05 second sale refund leaves paying balance intact' );

		// AC-05: a new sale for each uncertain answer, as a second request must not be sent.
		$cases = array(
			'http', 'empty', 'network', 'html', 'throw', 'error',
			'pending P'       => array( 'payment_result' => array( 'response_status' => 'P' ) ),
			'held H'          => array( 'payment_result' => array( 'response_status' => 'H' ) ),
			'unrecognised Z'  => array( 'payment_result' => array( 'response_status' => 'Z' ) ),
			'missing status'  => array( 'payment_result' => array() ),
			'blank status'    => array( 'payment_result' => array( 'response_status' => '' ) ),
			'wrong type'      => array( 'tran_type' => 'Sale' ),
			'other cart'      => array( 'cart_id' => '1-2' ),
			'other currency'  => array( 'cart_currency' => 'USD' ),
			'other amount'    => array( 'cart_amount' => '30.00' ),
			'other refusal'   => array( 'cart_amount' => '30.00', 'payment_result' => array( 'response_status' => 'E' ) ),
			'no reference'    => array( 'tran_ref' => '' ),
			'sale reference'  => array(),
			'used reference'  => array(),
		);
		$unknown_words = __( "The refund's outcome is unknown: check PayTabs before trying again.", 'mizzey-site' );
		foreach ( $cases as $case => $reply ) {
			$uncertain = $order();
			$tr        = $ref();
			$pay( $uncertain, $tr );
			$base = t157_answer( PayTabsProvider::cartId( $uncertain, 1 ), $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '20.00' ) );
			if ( 'sale reference' === $case ) {
				$reply['tran_ref'] = $tr;
			} elseif ( 'used reference' === $case ) {
				$refund_reply = $base;
				$provider->refund( $uncertain, $tr, 2000 );
			}
			$refund_reply = is_array( $reply ) ? array_replace( $base, $reply ) : $reply;
			$label        = is_string( $reply ) ? $reply : $case;
			$logged       = $log_count( 'refund outcome unknown (order ' . $uncertain->get_id() . ')' );
			$transport    = $log_count( 'paytabs request failed: transport' );
			try {
				$answer  = $provider->refund( $uncertain, $tr, 2000 );
				$texts[] = (string) $answer;
				$before  = count( $calls );
				$retry   = $provider->refundTransaction( $tr, 100 );
				$texts[] = wp_json_encode( $retry );
			} catch ( \Throwable ) {
				$check( false, 'AC-08 exception escaped ' . $label );
				continue;
			}
			$flags = PaymentRecord::attention( $fresh( $uncertain->get_id() ) );
			$check( null === $answer && $unknown_words === ( $flags[0]['message'] ?? '' ) && $logged + 1 === $log_count( 'refund outcome unknown (order ' . $uncertain->get_id() . ')' )
				&& $before === count( $calls ) && 'unknown' === ( $retry->outcome ?? '' ), 'AC-05 unknown reserves sale: ' . $label );
			if ( in_array( $reply, array( 'throw', 'error' ), true ) ) {
				$check( $transport + 1 === $log_count( 'paytabs request failed: transport' ) && 0 === $log_count( $key ), 'AC-08 transport redaction ' . $label );
			}
		}

		// AC-05: a verified query of the refund itself settles the reservation exactly once.
		$partial = $order();
		$tr      = $ref();
		$pay( $partial, $tr );
		$cart         = PayTabsProvider::cartId( $partial, 1 );
		$rf           = $ref();
		$sales[ $rf ] = t157_answer( $cart, $rf, array( 'tran_type' => 'Refund', 'cart_amount' => '20.00' ) );
		$refund_reply = $sales[ $rf ];
		$refund_reply['payment_result']['response_status'] = 'P';
		$provider->refund( $partial, $tr, 2000 );
		$unrelated = $ref();
		$sales[ $unrelated ] = t157_answer( $cart, $unrelated, array( 'tran_type' => 'Refund', 'cart_amount' => '20.00' ) );
		$ignored = $query( $unrelated );
		$check( 'ignored' === ( $ignored['word'] ?? '' ) && ! $fresh( $partial->get_id() )->get_refunds(), 'AC-05 other refund query ignored' );
		$notice( $sales[ $unrelated ] );
		$now      = $fresh( $partial->get_id() );
		$n_before = count( $calls );
		$check( 1 === count( $now->get_refunds() ) && 1 === count( PaymentRecord::attention( $now ) )
			&& RefundResult::UNKNOWN === $provider->refundTransaction( $tr, 100 )->outcome && $n_before === count( $calls ), 'AC-05 same amount different reference stays reserved' );
		$query( $rf );
		$after_query = $fresh( $partial->get_id() );
		$check( 2 === count( $after_query->get_refunds() ) && ! PaymentRecord::attention( $after_query ), 'AC-05 verified refund query settles reservation' );
		$notice( $sales[ $rf ] );
		$now = $fresh( $partial->get_id() );
		$check( 2 === count( $now->get_refunds() ) && ! PaymentRecord::attention( $now ) && RefundLedger::madeHere( $now, $rf ), 'AC-05 refund query then notice' );
		$refund_reply = t157_answer( $cart, $ref(), array( 'tran_type' => 'rEfUnD', 'cart_amount' => '10.00' ) );
		$n_before     = count( $calls );
		$above        = $provider->refund( $partial, $tr, 1001 );
		$check( null === $above && count( $calls ) <= $n_before + 1 && $refund_reply['tran_ref'] === $provider->refund( $partial, $tr, 1000 ), 'AC-05 dashboard and resolved refund cap' );
		$notice( $refund_reply );
		$check( 2 === count( $fresh( $partial->get_id() )->get_refunds() ), 'AC-05 local refund notice counted once' );

		$lost = $order();
		$tr   = $ref();
		$pay( $lost, $tr );
		$refund_reply = 'http';
		$provider->refund( $lost, $tr, 1000 );
		$notice( t157_answer( PayTabsProvider::cartId( $lost, 1 ), $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '10.00' ) ) );
		$now = $fresh( $lost->get_id() );
		$check( 1 === count( $now->get_refunds() ) && 1 === count( PaymentRecord::attention( $now ) )
			&& RefundResult::UNKNOWN === $provider->refundTransaction( $tr, 100 )->outcome, 'AC-05 lost reference stays reserved' );

		// Older dashboard notices left a stamped WooCommerce refund and its reference in the ledger.
		$prior = $order();
		$tr    = $ref();
		$pay( $prior, $tr );
		$existing = wc_create_refund( array( 'order_id' => $prior->get_id(), 'amount' => '10.00', 'refund_payment' => false, 'mizzey_from_dashboard' => true ) );
		RefundLedger::record( $fresh( $prior->get_id() ), $ref() );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $prior, 1 ), $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '40.01' ) );
		$n_before     = count( $calls );
		$check( ! is_wp_error( $existing ) && null === $provider->refund( $prior, $tr, 4001 ) && count( $calls ) <= $n_before + 1, 'AC-05 existing dashboard refund cap' );

		$race = $order();
		$tr   = $ref();
		$pay( $race, $tr );
		$stale = $fresh( $race->get_id() );
		$stale->get_meta( PayTabsProvider::REFUNDED, true );
		PaymentGate::releaseAll();
		$lock = 'mizzey_pay_o' . $race->get_id();
		$held = (string) $other_db->get_var( $other_db->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $race, 1 ), $ref(), array( 'tran_type' => 'Refund', 'cart_amount' => '30.00' ) );
		$n_before     = count( $calls );
		$busy         = $provider->refund( $race, $tr, 3000 );
		$other_db->query( $other_db->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		$check( '1' === $held && null === $busy && $n_before === count( $calls ), 'AC-05 competing refund lock' );
		$first = $provider->refund( $race, $tr, 3000 );
		PaymentGate::releaseAll();
		$refund_reply['tran_ref'] = $ref();
		$n_before = count( $calls );
		$check( is_string( $first ) && null === $provider->refund( $stale, $tr, 3000 ) && count( $calls ) <= $n_before + 1, 'AC-05 stale refund balance' );

		// ---- AC-05: refunds from the order screen -------------------------------------------------------------
		$e_order = $order();
		$e_tr    = $ref();
		$pay( $e_order, $e_tr );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $e_order, 1 ), 'TSTRF' . wp_rand( 100000, 999999 ), array( 'tran_type' => 'Refund', 'cart_amount' => '50.00' ) );
		$n_before     = count( $calls );
		$full         = wc_create_refund( array( 'order_id' => $e_order->get_id(), 'amount' => '50.00', 'reason' => 't157 full', 'refund_payment' => true ) );
		$sent         = $calls[ $n_before + 1 ] ?? array( 'body' => array(), 'path' => '', 'auth' => '' );
		$check( ! is_wp_error( $full ) && '/payment/request' === $sent['path'] && $key === $sent['auth'] && 'refund' === ( $sent['body']['tran_type'] ?? '' ) && 'ecom' === ( $sent['body']['tran_class'] ?? '' ) && $e_tr === ( $sent['body']['tran_ref'] ?? '' ) && PayTabsProvider::cartId( $e_order, 1 ) === ( $sent['body']['cart_id'] ?? '' ) && 50.0 === (float) ( $sent['body']['cart_amount'] ?? 0 ) && 99001 === ( $sent['body']['profile_id'] ?? 0 ), 'AC-05 a full refund reaches PayTabs with tran_type refund, tran_class ecom, the order\'s tran_ref and cart id, and the amount' );
		$check( 'refunded' === $fresh( $e_order->get_id() )->get_status() && RefundLedger::madeHere( $fresh( $e_order->get_id() ), $refund_reply['tran_ref'] ), 'AC-05 the order is refunded and the refund reference is kept by the ledger' );
		$r = $notice( $refund_reply );
		$check( 'refund already recorded' === ( $r['word'] ?? '' ) && 1 === count( $fresh( $e_order->get_id() )->get_refunds() ), 'AC-05 PayTabs\' notice of that refund is acknowledged and not counted again' );

		$p_order = $order();
		$p_tr    = $ref();
		$pay( $p_order, $p_tr );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $p_order, 1 ), 'TSTRF' . wp_rand( 100000, 999999 ), array( 'tran_type' => 'Refund', 'cart_amount' => '20.00' ) );
		$n_before     = count( $calls );
		$part         = wc_create_refund( array( 'order_id' => $p_order->get_id(), 'amount' => '20.00', 'reason' => 't157 part', 'refund_payment' => true ) );
		$check( ! is_wp_error( $part ) && 20.0 === (float) ( $calls[ $n_before + 1 ]['body']['cart_amount'] ?? 0 ) && $p_tr === ( $calls[ $n_before + 1 ]['body']['tran_ref'] ?? '' ) && 'processing' === $fresh( $p_order->get_id() )->get_status(), 'AC-05 a partial refund of 20.00 reaches PayTabs for 20.00' );
		$n_before = count( $calls );
		$above    = wc_create_refund( array( 'order_id' => $p_order->get_id(), 'amount' => '40.00', 'reason' => 't157 above', 'refund_payment' => true ) );
		$check( is_wp_error( $above ) && count( $calls ) === $n_before && 1 === count( $fresh( $p_order->get_id() )->get_refunds() ), 'AC-05 a refund of 40.00 above the 30.00 left is refused before PayTabs is asked' );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $p_order, 1 ), 'TSTRF' . wp_rand( 100000, 999999 ), array( 'tran_type' => 'Refund', 'cart_amount' => '10.00' ), array( 'response_status' => 'E', 'response_code' => '4', 'response_message' => 'Refund not allowed' ) );
		$n_before     = count( $calls );
		$refused      = wc_create_refund( array( 'order_id' => $p_order->get_id(), 'amount' => '10.00', 'reason' => 't157 refused', 'refund_payment' => true ) );
		$check( is_wp_error( $refused ) && count( $calls ) === $n_before + 2 && 1 === count( $fresh( $p_order->get_id() )->get_refunds() ), 'AC-05 a refund PayTabs answers with HTTP 200 and status E is a failure: nothing is recorded' );
		$check( 0 === count( PaymentRecord::attention( $fresh( $p_order->get_id() ) ) ) && $log_count( 'refund not made: refund_not_approved_E (order ' . $p_order->get_id() . ')' ) > 0, 'FR-007 a refusal is logged as a refusal and raises no unknown-outcome flag' );

		// The cap is what is left of that sale, checked by the provider itself (WooCommerce's own check not involved).
		$q_order = $order();
		$q_tr    = $ref();
		$pay( $q_order, $q_tr );
		$refund_reply = t157_answer( PayTabsProvider::cartId( $q_order, 1 ), 'TSTRF' . wp_rand( 100000, 999999 ), array( 'tran_type' => 'Refund', 'cart_amount' => '30.00' ) );
		$first        = $provider->refundTransaction( $q_tr, 3000 );
		$n_before     = count( $calls );
		$second       = $provider->refundTransaction( $q_tr, 3000 );
		$check( RefundResult::APPROVED === $first->outcome && $refund_reply['tran_ref'] === $first->reference && RefundResult::REFUSED === $second->outcome && count( $calls ) === $n_before + 1 && $log_count( 'refund not made: refund_above_balance (order ' . $q_order->get_id() . ')' ) > 0, 'AC-05 after 30.00 of a 50.00 sale is refunded, a further 30.00 is refused as above the 20.00 left, before any refund request' );
		$refund_reply['tran_ref'] = 'TSTRF' . wp_rand( 100000, 999999 );
		$refund_reply['cart_amount'] = '20.00';
		$refund_reply['tran_total']  = '20.00';
		$check( RefundResult::APPROVED === $provider->refundTransaction( $q_tr, 2000 )->outcome, 'AC-05 the 20.00 left of that sale can still be refunded' );

		// The gate's own header reading, from $_SERVER, with a body whose JSON spacing is not canonical.
		$h_order = $order();
		$h_tr    = $ref();
		$h_body  = (string) wp_json_encode( t157_answer( PayTabsProvider::cartId( $h_order, 1 ), $h_tr, array( 'cart_amount' => '50.00' ) ), JSON_PRETTY_PRINT );
		$sales[ $h_tr ]            = json_decode( $h_body, true );
		$_SERVER['HTTP_SIGNATURE'] = hash_hmac( 'sha256', $h_body, $key );
		$from_server               = is_callable( array( PaymentGate::class, 'requestHeaders' ) ) ? PaymentGate::requestHeaders() : array();
		unset( $_SERVER['HTTP_SIGNATURE'] );
		$check( hash_hmac( 'sha256', $h_body, $key ) === ( $from_server['signature'] ?? '' ), 'FR-004 the gate reads the signature header from the request (HTTP_SIGNATURE)' );
		$last = null;
		PaymentGate::releaseAll();
		PaymentGate::handle( $provider, 'POST', array(), $h_body, $from_server );
		$check( null === $last && 1 === count( PaymentRecord::events( $fresh( $h_order->get_id() ) ) ) && str_contains( $h_body, "\n" ), 'FR-004 a signed notice with non-canonical JSON spacing is verified over its raw body and accepted' );
		$n_before = count( $calls );
		$check( null === $provider->refund( $fresh( $p_order->get_id() ), $e_tr, 1000 ) && RefundResult::REFUSED === $provider->refundTransaction( 'TSTUNKNOWN000001', 1000 )->outcome && count( $calls ) === $n_before, 'FR-007 a reference of another order, or of no order, is refused without asking PayTabs' );
		$check( PayTabsProvider::refundNote( 'TSTRF123456' ) !== '' && 'TSTRF123456' === $provider->refundReferenceInNote( PayTabsProvider::refundNote( 'TSTRF123456' ) ) && null === $provider->refundReferenceInNote( 'Order status changed' ), 'FR-007 the refund note the ledger reads names the refund reference' );

		// ---- FR-011 key mode: the staff notice uses MIZZEY_PAYTABS_MODE ---------------------------------------
		$production = 'production' === wp_get_environment_type();
		$live       = PayTabsProvider::with( $profile, $key, $endpoint, 'live' );
		$check( 'test' === apply_filters( 'mizzey_payment_key_mode', '', $provider ) && 'live' === apply_filters( 'mizzey_payment_key_mode', '', $live ) && 'test' === apply_filters( 'mizzey_payment_key_mode', '', PayTabsProvider::with( $profile, $key, $endpoint, 'other' ) ), 'FR-011 the key mode is the mode constant, test by default and for any other value' );
		$admin_ids = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$was       = get_current_user_id();
		$shown     = static function ( PayTabsProvider $p ): string {
			$only = static fn (): array => array( $p );
			add_filter( 'mizzey_payment_providers', $only, PHP_INT_MAX );
			ob_start();
			PaymentGate::keyNotice();
			remove_filter( 'mizzey_payment_providers', $only, PHP_INT_MAX );
			return (string) ob_get_clean();
		};
		wp_set_current_user( (int) ( $admin_ids[0] ?? 0 ) );
		$mismatch = $shown( $production ? $provider : $live );
		$matching = $shown( $production ? $live : $provider );
		wp_set_current_user( $was );
		$check( str_contains( $mismatch, PayTabsProvider::ID ) && '' === $matching, 'FR-011 staff are told when the PayTabs key mode does not match the environment, and not otherwise' );

		// ---- AC-08: no key anywhere ------------------------------------------------------------------------------
		$hits = 0;
		foreach ( array( $key, $wrong ) as $secret ) {
			$like  = '%' . $wpdb->esc_like( $secret ) . '%';
			$hits += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wc_orders_meta WHERE meta_value LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_content LIKE %s", $like ) )
				+ (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE %s", $like ) );
			$hits += $log_count( $secret );
			foreach ( $texts as $text ) {
				$hits += substr_count( (string) $text, $secret );
			}
		}
		try {
			$serialized = serialize( $provider );
		} catch ( \Throwable $e ) {
			$serialized = $e->getMessage();
		}
		ob_start();
		var_dump( $provider, (array) $provider );
		$dump  = print_r( $provider, true ) . print_r( (array) $provider, true ) . (string) wp_json_encode( $provider ) . var_export( $provider, true ) . $serialized . (string) ob_get_clean();
		$hits += substr_count( $dump, $key );
		$check( 0 === $hits && count( $texts ) > 10, 'AC-08 the server key is in no option, order meta, note, payment log, gate word, refusal reason or dump of the provider: print_r, var_dump, var_export, serialize, array cast (' . count( $texts ) . ' texts read)' );

		return $ok;
	}
);
