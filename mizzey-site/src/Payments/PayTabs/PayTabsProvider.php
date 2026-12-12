<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments\PayTabs;

use MizzeySite\Payments\CallbackResult;
use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Payments\PaymentProvider;
use MizzeySite\Payments\PaymentRecord;

defined('ABSPATH') || exit;

/**
 * PayTabs, through its Hosted Payment Page API (PAY-03, PAY-14). This class verifies PayTabs' word for the gate, asks
 * PayTabs about a transaction, and makes refunds. Card data never reaches the store: the shopper pays on PayTabs' page.
 *
 * Keys come from constants in `wp-config.php` only, never from the database:
 * - `MIZZEY_PAYTABS_PROFILE_ID`: the profile id.
 * - `MIZZEY_PAYTABS_SERVER_KEY`: the server key. It signs PayTabs' notices and authorises our requests.
 * - `MIZZEY_PAYTABS_ENDPOINT`: the regional API address, `https://secure-egypt.paytabs.com` when not set.
 * - `MIZZEY_PAYTABS_MODE`: 'test' or 'live', 'test' when not set or not one of the two. PayTabs keys carry no mark of
 *   their mode, so this constant says which profile the keys belong to; staff are told when it does not match the
 *   site's environment (specs/028 FR-011).
 * The provider is registered only when the profile id and server key are present and the endpoint is HTTPS. The keys
 * are never stored, printed or logged, and no message this class writes carries them.
 *
 * The cart id. Each payment request names the order as `<order id>-<attempt>`: the WooCommerce order id, a hyphen, and
 * the attempt number starting at 1 (for example `1234-2`, the second attempt of order 1234). A retry takes the next
 * attempt number, so PayTabs never refuses it as a duplicate request (specs/073 FR-004). The order id is read back from
 * the cart id of a notice, and `bindingProblem()` ties the two.
 *
 * The gate's `read()` also takes the method `QUERY`, never sent by a browser: the provider then asks PayTabs itself
 * about the transaction named by `$query['tran_ref']` (`POST /payment/query`) and the answer passes through the same
 * gate as a notice would (specs/073 FR-006).
 *
 * Register ids: PAY-01, PAY-02, PAY-04, PAY-05, PAY-06, PAY-07, PAY-08, PAY-16, PAY-17, INT-01. See specs/073.
 */
final class PayTabsProvider implements PaymentProvider
{
    public const ID = 'mizzey_paytabs';

    public const DEFAULT_ENDPOINT = 'https://secure-egypt.paytabs.com';

    /** The method the gate is handed to ask PayTabs about a transaction, server to server. */
    public const QUERY = 'QUERY';

    /** Seconds a request to PayTabs may take. */
    private const TIMEOUT = 20;

    /** `<order id>-<attempt>`, see the class comment. */
    private const CART_ID = '/^([1-9]\d{0,18})-([1-9]\d{0,3})$/D';

    private const TRAN_REF = '/^[A-Za-z0-9]{1,64}$/D';

    /** payment_result.response_status to an outcome. Any other status is a failure: it never marks an order paid. */
    private const STATUSES = [
        'A' => PaymentEvent::SUCCESS,
        'H' => PaymentEvent::PENDING,
        'P' => PaymentEvent::PENDING,
        'D' => PaymentEvent::FAILED,
        'E' => PaymentEvent::FAILED,
        'X' => PaymentEvent::FAILED,
        'V' => PaymentEvent::FAILED,
    ];

    private const KINDS = [
        'sale'   => PaymentEvent::PAYMENT,
        'refund' => PaymentEvent::REFUND,
        'void'   => PaymentEvent::VOID,
    ];

    /** Order meta: cents refunded here per sale reference, so a refund never goes past what is left of that sale. */
    public const REFUNDED = '_mizzey_paytabs_refunded';

    /**
     * The server keys, by provider. Held outside the object, so no dump of it (print_r, var_dump, var_export,
     * serialize, an array cast) can show a key.
     *
     * @var \WeakMap<self,string>|null
     */
    private static ?\WeakMap $keys = null;

    private function __construct(
        private readonly int $profileId,
        #[\SensitiveParameter] string $serverKey,
        private readonly string $endpoint,
        private readonly string $mode,
    ) {
        self::$keys ??= new \WeakMap();
        self::$keys[$this] = $serverKey;
    }

    /** This provider's server key; empty for a copy not built by `with()` (an unserialized one), which is never used. */
    private function serverKey(): string
    {
        return self::$keys !== null && isset(self::$keys[$this]) ? self::$keys[$this] : '';
    }

    public static function register(): void
    {
        add_filter('mizzey_payment_providers', [self::class, 'addTo']);
        add_filter('mizzey_payment_key_mode', [self::class, 'keyMode'], 10, 2);
    }

    /**
     * @param mixed $providers
     * @return mixed
     */
    public static function addTo($providers)
    {
        $provider = self::fromConstants();
        if ($provider === null || ! is_array($providers)) {
            return $providers;
        }
        $providers[] = $provider;

        return $providers;
    }

    /**
     * @param mixed $mode
     * @param mixed $provider
     * @return mixed
     */
    public static function keyMode($mode, $provider)
    {
        return $provider instanceof self ? $provider->mode : $mode;
    }

    /** The provider configured in `wp-config.php`, or null when a key is missing or the endpoint is not HTTPS. */
    public static function fromConstants(): ?self
    {
        $profile  = defined('MIZZEY_PAYTABS_PROFILE_ID') ? (string) constant('MIZZEY_PAYTABS_PROFILE_ID') : '';
        $key      = defined('MIZZEY_PAYTABS_SERVER_KEY') ? (string) constant('MIZZEY_PAYTABS_SERVER_KEY') : '';
        $endpoint = defined('MIZZEY_PAYTABS_ENDPOINT') ? (string) constant('MIZZEY_PAYTABS_ENDPOINT') : self::DEFAULT_ENDPOINT;
        $mode     = defined('MIZZEY_PAYTABS_MODE') ? (string) constant('MIZZEY_PAYTABS_MODE') : 'test';

        return self::with($profile, $key, $endpoint, $mode);
    }

    /** A provider for the given keys, or null when they cannot be used. Tests build one with fixture keys. */
    public static function with(string $profileId, #[\SensitiveParameter] string $serverKey, string $endpoint = self::DEFAULT_ENDPOINT, string $mode = 'test'): ?self
    {
        $endpoint = untrailingslashit(trim($endpoint));
        if (! preg_match('/^[1-9]\d{0,18}$/D', trim($profileId)) || trim($serverKey) === '' || ! str_starts_with($endpoint, 'https://')) {
            return null;
        }

        return new self((int) trim($profileId), trim($serverKey), $endpoint, $mode === 'live' ? 'live' : 'test');
    }

    /** The cart id of one payment attempt of an order. */
    public static function cartId(\WC_Order $order, int $attempt): string
    {
        return $order->get_id() . '-' . max(1, $attempt);
    }

    /** The order note for a refund made here, in the form `refundReferenceInNote()` reads. */
    public static function refundNote(string $reference): string
    {
        return sprintf(self::refundNoteFormat(), $reference);
    }

    /** The note's text, translated; the refund ledger reads the reference back from it in the same request. */
    private static function refundNoteFormat(): string
    {
        /* translators: %s: the refund reference PayTabs gave. */
        return __('PayTabs refund reference: %s', 'mizzey-site');
    }

    public function id(): string
    {
        return self::ID;
    }

    public function callbackAction(): string
    {
        return self::ID;
    }

    public function ownsOrder(\WC_Order $order): bool
    {
        return $order->get_payment_method() === self::ID;
    }

    /**
     * A server notice (POST) is taken only when its `signature` header is the HMAC-SHA256 of the raw body keyed with
     * the server key. The browser's return is never taken (specs/073 FR-006). `QUERY` asks PayTabs, see the class
     * comment.
     */
    public function read(string $method, array $query, string $body, array $headers = []): CallbackResult
    {
        $method = strtoupper($method);
        if ($method === self::QUERY) {
            return $this->query((string) ($query['tran_ref'] ?? ''));
        }
        if ($method !== 'POST') {
            return CallbackResult::refused('return_not_used', 'return');
        }
        $signature = $headers['signature'] ?? '';
        if (! is_string($signature) || $signature === '') {
            return CallbackResult::refused('unsigned', 'notice');
        }
        $key = $this->serverKey();
        if ($key === '' || ! hash_equals(hash_hmac('sha256', $body, $key), strtolower(trim($signature)))) {
            return CallbackResult::refused('bad_signature', 'notice');
        }
        $answer = json_decode($body, true);

        return is_array($answer) ? $this->toResult($answer, 'notice') : CallbackResult::refused('incomplete_event', 'notice');
    }

    /** Ask PayTabs about one transaction (`POST /payment/query`) and read its answer as a notice is read. */
    public function query(string $tranRef): CallbackResult
    {
        if (! preg_match(self::TRAN_REF, $tranRef)) {
            return CallbackResult::refused('no_reference', 'query');
        }
        $answer = $this->post('/payment/query', ['profile_id' => $this->profileId, 'tran_ref' => $tranRef]);
        if ($answer === null) {
            return CallbackResult::refused('query_failed', 'query');
        }
        $result = $this->toResult($answer, 'query');
        if ($result->isVerified() && $result->event->reference !== $tranRef) {
            return CallbackResult::refused('query_other_reference', 'query', $result->orderId);
        }

        return $result;
    }

    /**
     * A notice's cart id names this order and, apart from a success, its amount and currency are the order's. A
     * success of another amount reaches the gate, which records it and tells staff (the money was taken), or refunds it
     * when the order is already paid.
     */
    public function bindingProblem(\WC_Order $order, PaymentEvent $event): ?string
    {
        $cart = self::orderInCartId((string) ($event->signed['cart_id'] ?? ''));
        if ($cart !== $order->get_id()) {
            return 'cart_for_other_order';
        }
        if ($event->currency !== strtoupper((string) $order->get_currency())) {
            return 'other_currency';
        }
        $expected = (int) round((float) $order->get_total('edit') * 100);
        if ($event->kind === PaymentEvent::PAYMENT && $event->outcome !== PaymentEvent::SUCCESS && $event->amountCents !== $expected) {
            return 'other_amount';
        }

        return null;
    }

    public function refundReferenceInNote(string $note): ?string
    {
        $pattern = '/^' . str_replace('%s', '([A-Za-z0-9]{1,64})', preg_quote(self::refundNoteFormat(), '/')) . '$/Du';

        return preg_match($pattern, $note, $matches) === 1 ? $matches[1] : null;
    }

    /** A refund of a payment recorded on one of the store's orders, made on that order (see `refund()`). */
    public function refundTransaction(string $reference, int $amountCents): ?string
    {
        $owner = PaymentRecord::ownerOf(self::ID . ':' . PaymentEvent::PAYMENT . ':' . $reference);
        $order = $owner > 0 ? wc_get_order($owner) : null;

        return $order instanceof \WC_Order ? $this->refund($order, $reference, $amountCents) : null;
    }

    /**
     * Refund a payment of this order in full or in part (`POST /payment/request`, tran_type refund). The payment must be
     * recorded on this order and PayTabs must report it as an approved sale of this order; the refund carries the
     * sale's own reference and cart id. Made only when PayTabs answers with status A: a refused refund comes back
     * with HTTP 200 and another status. Returns the refund's reference, or null when no refund was made.
     */
    public function refund(\WC_Order $order, string $reference, int $amountCents): ?string
    {
        if ($amountCents <= 0 || ! preg_match(self::TRAN_REF, $reference)) {
            return $this->refundRefused($order, 'refund_not_valid');
        }
        if (PaymentRecord::ownerOf(self::ID . ':' . PaymentEvent::PAYMENT . ':' . $reference) !== $order->get_id()) {
            return $this->refundRefused($order, 'refund_reference_not_this_order');
        }
        $sale = $this->query($reference);
        $paid = $sale->event;
        if ($paid === null || $paid->kind !== PaymentEvent::PAYMENT || $paid->outcome !== PaymentEvent::SUCCESS || self::orderInCartId((string) $paid->signed['cart_id']) !== $order->get_id()) {
            return $this->refundRefused($order, 'refund_sale_not_confirmed');
        }
        $refunded = self::refundedOf($order);
        if ($amountCents > $paid->amountCents - ($refunded[$reference] ?? 0)) {
            return $this->refundRefused($order, 'refund_above_balance');
        }
        $unknown = false;
        $answer  = $this->post('/payment/request', [
            'profile_id'       => $this->profileId,
            'tran_type'        => 'refund',
            'tran_class'       => 'ecom',
            'cart_id'          => (string) $paid->signed['cart_id'],
            'cart_currency'    => $paid->currency,
            'cart_amount'      => round($amountCents / 100, 2),
            'cart_description' => (string) $paid->signed['cart_id'],
            'tran_ref'         => $reference,
        ], $unknown);
        $status = is_array($answer) && is_array($answer['payment_result'] ?? null) ? (string) ($answer['payment_result']['response_status'] ?? '') : '';
        $refund = is_array($answer) ? (string) ($answer['tran_ref'] ?? '') : '';
        if ($unknown || ($status === 'A' && ! preg_match(self::TRAN_REF, $refund))) {
            // No answer, or an approval without a reference: PayTabs may have refunded. Staff check before a retry.
            wc_get_logger()->error(sprintf('paytabs refund outcome unknown (order %d)', $order->get_id()), ['source' => PaymentGate::LOG_SOURCE]);
            PaymentRecord::flag($order, __("The refund's outcome is unknown: check PayTabs before trying again.", 'mizzey-site'));

            return null;
        }
        if ($status !== 'A') {
            return $this->refundRefused($order, 'refund_not_approved' . ($status !== '' ? '_' . preg_replace('/[^A-Z]/', '', $status) : ''));
        }
        $refunded[$reference] = ($refunded[$reference] ?? 0) + $amountCents;
        $order->update_meta_data(self::REFUNDED, $refunded);
        $order->save_meta_data();

        return $refund;
    }

    /** One answer or notice from PayTabs as a payment event, or a refusal naming what is missing. */
    private function toResult(array $answer, string $channel): CallbackResult
    {
        $result  = is_array($answer['payment_result'] ?? null) ? $answer['payment_result'] : [];
        $tranRef = $answer['tran_ref'] ?? null;
        $cartId  = $answer['cart_id'] ?? null;
        $amount  = $answer['cart_amount'] ?? null;
        $curr    = $answer['cart_currency'] ?? null;
        $status  = $result['response_status'] ?? null;
        $type    = $answer['tran_type'] ?? null;
        if (! is_string($tranRef) || ! preg_match(self::TRAN_REF, $tranRef) || ! is_string($cartId) || ! is_numeric($amount)
            || ! is_string($curr) || ! preg_match('/^[A-Za-z]{3}$/D', $curr) || ! is_string($status) || ! is_string($type)) {
            return CallbackResult::refused('incomplete_event', $channel);
        }
        $orderId = self::orderInCartId($cartId);
        if ($orderId === 0) {
            return CallbackResult::refused('not_a_store_cart', $channel);
        }
        $kind = self::KINDS[strtolower($type)] ?? null;
        if ($kind === null) {
            return CallbackResult::refused('unsupported_tran_type', $channel, $orderId);
        }
        $outcome = self::STATUSES[strtoupper($status)] ?? PaymentEvent::FAILED;
        if ($kind !== PaymentEvent::PAYMENT && $outcome !== PaymentEvent::SUCCESS) {
            // A refund or void PayTabs did not approve moved no money: nothing to record on the order.
            return CallbackResult::refused('not_approved_' . $kind, $channel, $orderId);
        }

        return CallbackResult::verified(new PaymentEvent(
            self::ID,
            $orderId,
            $tranRef,
            $kind,
            $outcome,
            (int) round((float) $amount * 100),
            strtoupper($curr),
            is_string($result['transaction_time'] ?? null) ? $result['transaction_time'] : '',
            $channel,
            ['provider_order' => $cartId, 'cart_id' => $cartId]
        ));
    }

    /** The order id a cart id names, or 0 when it is not one of the store's cart ids. */
    private static function orderInCartId(string $cartId): int
    {
        return preg_match(self::CART_ID, $cartId, $matches) ? (int) $matches[1] : 0;
    }

    /** @return array<string,int> cents refunded here, by sale reference */
    private static function refundedOf(\WC_Order $order): array
    {
        $refunded = $order->get_meta(self::REFUNDED, true);

        return is_array($refunded) ? array_map('intval', $refunded) : [];
    }

    private function refundRefused(\WC_Order $order, string $reason): ?string
    {
        wc_get_logger()->warning(sprintf('paytabs refund not made: %s (order %d)', $reason, $order->get_id()), ['source' => PaymentGate::LOG_SOURCE]);

        return null;
    }

    /**
     * One JSON request to PayTabs. A network failure, an answer other than 2xx, or one that is not a JSON object is
     * null: never read as a success. `$unknown` is set when no readable answer came back (network failure, or an
     * answer that is not JSON), so the request may or may not have been carried out.
     *
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null
     */
    private function post(string $path, array $body, bool &$unknown = false): ?array
    {
        $unknown = false;
        $key     = $this->serverKey();
        if ($key === '') {
            return null;
        }
        $response = wp_remote_post($this->endpoint . $path, [
            'timeout'     => self::TIMEOUT,
            'redirection' => 0,
            'headers'     => ['authorization' => $key, 'content-type' => 'application/json'],
            'body'        => (string) wp_json_encode($body),
        ]);
        if (is_wp_error($response)) {
            $unknown = true;
            wc_get_logger()->warning(sprintf('paytabs request %s failed: %s', $path, $response->get_error_code()), ['source' => PaymentGate::LOG_SOURCE]);
            return null;
        }
        $code   = (int) wp_remote_retrieve_response_code($response);
        $answer = json_decode((string) wp_remote_retrieve_body($response), true);
        $unknown = ! is_array($answer);
        if ($code < 200 || $code > 299 || ! is_array($answer)) {
            wc_get_logger()->warning(sprintf('paytabs request %s answered %d', $path, $code), ['source' => PaymentGate::LOG_SOURCE]);
            return null;
        }

        return $answer;
    }
}
