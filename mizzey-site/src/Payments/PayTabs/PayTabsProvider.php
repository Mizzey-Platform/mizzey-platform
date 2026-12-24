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
use MizzeySite\Payments\RefundLedger;
use MizzeySite\Payments\RefundResult;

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
 * Each hosted page has its own cart id, <host prefix>-<order id>-<attempt>. Stores sharing a test profile have
 * separate prefixes. An approval may arrive after a retry, so every issued pair is kept (specs/073 FR-004), and
 * notices, queries and refunds are bound by that stored pair: the prefix is the current host's only for a new page, so
 * an order made before a change of host still settles and refunds.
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

    /** What can stop the connection (specs/087 FR-005). */
    public const PROFILE_MISSING = 'profile_missing';
    public const PROFILE_INVALID = 'profile_invalid';
    public const KEY_MISSING = 'key_missing';
    public const ADDRESS_NOT_SECURE = 'address_not_secure';

    /** The method the gate is handed to ask PayTabs about a transaction, server to server. */
    public const QUERY = 'QUERY';

    /** Seconds a request to PayTabs may take. */
    private const TIMEOUT = 20;

    private const CART_ID = '/^([a-f0-9]{12})-([1-9]\d{0,18})-([1-9]\d{0,8})$/D';

    public const ATTEMPTS = '_mizzey_paytabs_attempts';
    private const ATTEMPT = '_mizzey_paytabs_attempt';
    private const REDIRECT = '_mizzey_paytabs_redirect_url';
    /** The open page: its cart id, when it was issued, and a fingerprint of the request that made it. */
    public const PAGE = '_mizzey_paytabs_page';

    /** Seconds a page with no final result is offered again instead of asking PayTabs for a new one. */
    public const OPEN_PAGE = 15 * MINUTE_IN_SECONDS;

    /**
     * Minutes a payment page lives (PayTabs' `paypage_ttl`: 1 to 20, 20 when it is not sent). Less than WooCommerce holds
     * an unpaid order's stock (SecurityCommand::HOLD_STOCK_MINUTES), so a card is not taken after the stock is released.
     */
    public const PAGE_MINUTES = 20;

    /** The highest attempt number an order may reach. */
    public const MAX_ATTEMPTS = 50;

    /** PayTabs' response_status when the shopper cancelled on its page. */
    public const CANCELLED = 'C';

    private const TRAN_REF = '/^[A-Za-z0-9]{1,64}$/D';

    /** payment_result.response_status to an outcome. An unfamiliar status leaves the payment pending. */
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
        return self::with(...self::constants());
    }

    /** A provider for the given keys, or null when they cannot be used. Tests build one with fixture keys. */
    public static function with(string $profileId, #[\SensitiveParameter] string $serverKey, string $endpoint = self::DEFAULT_ENDPOINT, string $mode = 'test'): ?self
    {
        if (self::problemsIn($profileId, $serverKey, $endpoint) !== []) {
            return null;
        }

        return new self((int) trim($profileId), trim($serverKey), untrailingslashit(trim($endpoint)), $mode === 'live' ? 'live' : 'test');
    }

    /**
     * What stops the connection, from the constants alone: names of problems, never a value (specs/087 FR-005).
     *
     * @return list<self::PROFILE_MISSING|self::PROFILE_INVALID|self::KEY_MISSING|self::ADDRESS_NOT_SECURE>
     */
    public static function problems(): array
    {
        [$profile, $key, $endpoint] = self::constants();

        return self::problemsIn($profile, $key, $endpoint);
    }

    /** The host of the configured address, or '' when the address is not a secure one (specs/087 FR-007). */
    public static function host(): string
    {
        return self::secureHost(self::constants()[2]);
    }

    private static function secureHost(string $endpoint): string
    {
        $endpoint = trim($endpoint);

        return str_starts_with($endpoint, 'https://') ? (string) wp_parse_url($endpoint, PHP_URL_HOST) : '';
    }

    /** Whether the constants say that the keys are live ones. */
    public static function isLive(): bool
    {
        return self::constants()[3] === 'live';
    }

    /** @return array{0:string,1:string,2:string,3:string} Profile id, server key, address and mode, as on the server. */
    private static function constants(): array
    {
        return [
            defined('MIZZEY_PAYTABS_PROFILE_ID') ? (string) constant('MIZZEY_PAYTABS_PROFILE_ID') : '',
            defined('MIZZEY_PAYTABS_SERVER_KEY') ? (string) constant('MIZZEY_PAYTABS_SERVER_KEY') : '',
            defined('MIZZEY_PAYTABS_ENDPOINT') ? (string) constant('MIZZEY_PAYTABS_ENDPOINT') : self::DEFAULT_ENDPOINT,
            defined('MIZZEY_PAYTABS_MODE') ? (string) constant('MIZZEY_PAYTABS_MODE') : 'test',
        ];
    }

    /** @return list<string> */
    private static function problemsIn(#[\SensitiveParameter] string $profileId, #[\SensitiveParameter] string $serverKey, string $endpoint): array
    {
        $profileId = trim($profileId);
        $problems = [];
        if ($profileId === '') {
            $problems[] = self::PROFILE_MISSING;
        } elseif (! preg_match('/^[1-9]\d{0,18}$/D', $profileId)) {
            $problems[] = self::PROFILE_INVALID;
        }
        if (trim($serverKey) === '') {
            $problems[] = self::KEY_MISSING;
        }
        if (self::secureHost($endpoint) === '') {
            $problems[] = self::ADDRESS_NOT_SECURE;
        }

        return $problems;
    }

    /** The cart id of one payment attempt of an order. */
    public static function cartId(\WC_Order $order, int $attempt): string
    {
        return self::prefix() . '-' . $order->get_id() . '-' . max(1, $attempt);
    }

    private static function prefix(): string
    {
        $host = wp_parse_url((string) get_option('home'), PHP_URL_HOST);

        return substr(hash('sha256', strtolower((string) $host)), 0, 12);
    }

    /** The server route always starts at the site's stored root, even in an Arabic checkout. */
    public static function callbackUrl(): string
    {
        return untrailingslashit((string) get_option('home')) . '/wc-api/' . self::ID;
    }

    /** @return array<string,string> Sale references in the order the pages were issued, keyed by cart id. */
    public static function attempts(\WC_Order $order): array
    {
        $attempts = $order->get_meta(self::ATTEMPTS, true);

        return is_array($attempts) ? $attempts : [];
    }

    /**
     * True once PayTabs' final word on this sale is recorded on the order: approved, not approved, or cancelled by the
     * shopper on its page (status C, kept pending in the record), so a cancelled page is never handed out again.
     */
    public static function finished(\WC_Order $order, string $reference): bool
    {
        foreach (PaymentRecord::events($order) as $event) {
            if ($event['provider'] === self::ID && $event['kind'] === PaymentEvent::PAYMENT && $event['reference'] === $reference
                && (in_array($event['outcome'], [PaymentEvent::SUCCESS, PaymentEvent::FAILED], true) || self::CANCELLED === (string) ($event['status'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Called under the order lock. The latest page, while it has no final result, is recent, and would be asked for with
     * the same amount, billing details and return address, so Place Order pressed again does not ask PayTabs again.
     */
    public function openPage(\WC_Order $order): ?string
    {
        $page = $order->get_meta(self::PAGE, true);
        $url = (string) $order->get_meta(self::REDIRECT, true);
        $attempts = self::attempts($order);
        $cart = is_array($page) && is_string($page['cart'] ?? null) ? $page['cart'] : '';
        if ($cart === '' || array_key_last($attempts) !== $cart || (int) ($page['at'] ?? 0) < time() - self::OPEN_PAGE
            || ! hash_equals($this->fingerprint($order, $cart), (string) ($page['hash'] ?? ''))
            || self::finished($order, $attempts[$cart]) || ! $this->hostedUrl($url)) {
            return null;
        }

        return $url;
    }

    private function fingerprint(\WC_Order $order, string $cart): string
    {
        return hash('sha256', (string) wp_json_encode($this->sale($order, $cart)));
    }

    /** Called under the order lock. Even a lost answer must consume its number before another request can start. */
    public function paymentPage(\WC_Order $order): ?string
    {
        $attempt = (int) $order->get_meta(self::ATTEMPT, true) + 1;
        if ($attempt > self::MAX_ATTEMPTS) {
            wc_get_logger()->warning(sprintf('paytabs attempts exhausted (order %d)', $order->get_id()), ['source' => PaymentGate::LOG_SOURCE]);
            return null;
        }
        $cart = self::cartId($order, $attempt);
        $order->update_meta_data(self::ATTEMPT, $attempt);
        $order->save_meta_data();

        $answer = $this->post('/payment/request', $this->sale($order, $cart));
        $reference = $answer['tran_ref'] ?? null;
        $url = $answer['redirect_url'] ?? null;
        $attempts = self::attempts($order);
        if (! is_string($reference) || ! preg_match(self::TRAN_REF, $reference) || in_array($reference, $attempts, true)
            || $reference === $this->serverKey() || $reference === (string) $this->profileId
            || ($answer['cart_id'] ?? $cart) !== $cart || ! is_string($url) || ! $this->hostedUrl($url)) {
            return null;
        }
        $attempts[$cart] = $reference;
        $order->update_meta_data(self::ATTEMPTS, $attempts);
        $order->update_meta_data(self::REDIRECT, $url);
        $order->update_meta_data(self::PAGE, ['cart' => $cart, 'at' => time(), 'hash' => $this->fingerprint($order, $cart)]);
        $order->save_meta_data();

        return $url;
    }

    private function hostedUrl(string $url): bool
    {
        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL)
            && wp_parse_url($url, PHP_URL_HOST) === wp_parse_url($this->endpoint, PHP_URL_HOST)
            && wp_parse_url($url, PHP_URL_USER) === null && ! str_contains($url, $this->serverKey());
    }

    /** @return array<string,mixed> */
    private function sale(\WC_Order $order, string $cart): array
    {
        return [
            'profile_id'       => $this->profileId,
            'tran_type'        => 'sale',
            'tran_class'       => 'ecom',
            'cart_id'          => $cart,
            'cart_currency'    => $order->get_currency('edit'),
            'cart_amount'      => number_format((float) $order->get_total('edit'), 2, '.', ''),
            'cart_description' => $cart,
            'customer_details' => [
                'name'    => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'email'   => $order->get_billing_email(),
                'phone'   => $order->get_billing_phone(),
                'street1' => $order->get_billing_address_1(),
                'street2' => $order->get_billing_address_2(),
                'city'    => $order->get_billing_city(),
                'state'   => $order->get_billing_state(),
                'country' => $order->get_billing_country(),
                'zip'     => $order->get_billing_postcode(),
            ],
            'callback'         => self::callbackUrl(),
            'return'           => $order->get_checkout_order_received_url(),
            'hide_shipping'    => true,
            'paypage_ttl'      => self::PAGE_MINUTES,
        ];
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
        $answer = self::decode($body);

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
     * when the order is already paid. An approval for one of this order's pages under a reference the store never
     * recorded is never applied, but staff are told (the money may have been taken).
     */
    public function bindingProblem(\WC_Order $order, PaymentEvent $event): ?string
    {
        $cart = (string) ($event->signed['cart_id'] ?? '');
        if (self::orderInCartId($cart) !== $order->get_id()) {
            return 'cart_for_other_order';
        }
        // A refund or void has its own reference. The sale must match both halves of the issued pair.
        $attempts = self::attempts($order);
        $issued = $attempts[$cart] ?? null;
        if (! is_string($issued) || ($event->kind === PaymentEvent::PAYMENT && $issued !== $event->reference)) {
            if ($event->kind === PaymentEvent::PAYMENT && $event->outcome === PaymentEvent::SUCCESS
                && ! in_array($event->reference, $attempts, true) && self::issuedCart($order, $cart)) {
                PaymentRecord::flag($order, sprintf(
                    /* translators: %s: the payment reference PayTabs gave. */
                    __('PayTabs reported an approved payment (reference %s) for this order\'s payment page that the store did not record. Check the payment in PayTabs.', 'mizzey-site'),
                    $event->reference
                ), 'unrecorded-' . $event->key());
            }
            return 'unknown_attempt';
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

    public function refundTransaction(string $reference, int $amountCents): RefundResult
    {
        $owner = PaymentRecord::ownerOf(RefundLedger::saleKey(self::ID, $reference));

        return $owner > 0 ? $this->requestRefund($owner, $reference, $amountCents, true) : RefundResult::refused();
    }

    /** The order screen receives a reference only for an approval. The gate flags its own automatic refunds. */
    public function refund(\WC_Order $order, string $reference, int $amountCents): ?string
    {
        return $this->requestRefund($order->get_id(), $reference, $amountCents, false)->reference;
    }

    /** Hold the same lock as notices and the order screen from the balance read through the provider's answer. */
    private function requestRefund(int $orderId, string $reference, int $amountCents, bool $automatic): RefundResult
    {
        if ($orderId <= 0 || ! PaymentGate::lock('o' . $orderId)) {
            return RefundResult::refused();
        }
        $order = PaymentGate::freshOrder($orderId);
        if ($order === null) {
            return RefundResult::refused();
        }
        $saleKey = RefundLedger::saleKey(self::ID, $reference);
        if ($amountCents <= 0 || ! preg_match(self::TRAN_REF, $reference)) {
            return $this->refundRefused($order, 'refund_not_valid');
        }
        if (! PaymentRecord::has($order, $saleKey) || PaymentRecord::ownerOf($saleKey) !== $orderId) {
            return $this->refundRefused($order, 'refund_reference_not_this_order');
        }
        if (RefundLedger::reserved($order, $saleKey)) {
            return RefundResult::unknown();
        }
        $paid = $this->query($reference)->event;
        if ($paid === null || $paid->kind !== PaymentEvent::PAYMENT || $paid->outcome !== PaymentEvent::SUCCESS
            || $paid->orderId !== $orderId || $this->bindingProblem($order, $paid) !== null) {
            return $this->refundRefused($order, 'refund_sale_not_confirmed');
        }
        $refunded = self::refundedOf($order);
        $remaining = $paid->amountCents - ($refunded[$reference] ?? 0) - RefundLedger::reported($order, $saleKey);
        if ($amountCents > $remaining) {
            return $this->refundRefused($order, 'refund_above_balance');
        }

        // A lost answer, including a request interrupted after dispatch, must never invite a second refund.
        RefundLedger::reserve($order, $paid, $amountCents);
        $refund = $this->sendRefund($order, $paid, $amountCents);
        if ($refund->outcome === RefundResult::UNKNOWN) {
            wc_get_logger()->error(sprintf('paytabs refund outcome unknown (order %d)', $orderId), ['source' => PaymentGate::LOG_SOURCE]);
            if (! $automatic) {
                PaymentRecord::flag($order, __("The refund's outcome is unknown: check PayTabs before trying again.", 'mizzey-site'), 'refund-' . $saleKey);
            }
            return $refund;
        }
        if ($refund->outcome === RefundResult::APPROVED) {
            $refunded[$reference] = ($refunded[$reference] ?? 0) + $amountCents;
            $order->update_meta_data(self::REFUNDED, $refunded);
            RefundLedger::record($order, $refund->reference);
        }
        RefundLedger::release($order, $saleKey);

        return $refund;
    }

    private function sendRefund(\WC_Order $order, PaymentEvent $paid, int $amountCents): RefundResult
    {
        $answer = $this->post('/payment/request', [
            'profile_id'       => $this->profileId,
            'tran_type'        => 'refund',
            'tran_class'       => 'ecom',
            'cart_id'          => $paid->signed['cart_id'],
            'cart_currency'    => $paid->currency,
            'cart_amount'      => $amountCents / 100,
            'cart_description' => $paid->signed['cart_id'],
            'tran_ref'         => $paid->reference,
        ]);
        if ($answer === null || ! $this->matchesRefund($answer, $paid, $amountCents)
            || ! RefundLedger::newReference($order, self::ID, $answer['tran_ref'])) {
            return RefundResult::unknown();
        }
        $status = $answer['payment_result']['response_status'] ?? null;
        if ($status === 'A') {
            return RefundResult::approved($answer['tran_ref']);
        }
        if (is_string($status) && (self::STATUSES[$status] ?? null) === PaymentEvent::FAILED) {
            return $this->refundRefused($order, 'refund_not_approved_' . $status);
        }

        // The request has a reference but no final answer. Only this refund can settle the reservation.
        RefundLedger::reserve($order, $paid, $amountCents, $answer['tran_ref']);

        return RefundResult::unknown();
    }

    private function matchesRefund(array $answer, PaymentEvent $paid, int $amountCents): bool
    {
        $reference = $answer['tran_ref'] ?? null;

        return is_string($reference) && preg_match(self::TRAN_REF, $reference) && $reference !== $paid->reference
            && is_string($answer['tran_type'] ?? null) && strtolower($answer['tran_type']) === 'refund'
            && ($answer['cart_id'] ?? null) === $paid->signed['cart_id']
            && is_string($answer['cart_currency'] ?? null) && strtoupper($answer['cart_currency']) === $paid->currency
            && self::cents($answer['cart_amount'] ?? null) === $amountCents;
    }

    /** One answer or notice from PayTabs as a payment event, or a refusal naming what is missing. */
    private function toResult(array $answer, string $channel): CallbackResult
    {
        $result  = is_array($answer['payment_result'] ?? null) ? $answer['payment_result'] : [];
        $tranRef = $answer['tran_ref'] ?? null;
        $cartId  = $answer['cart_id'] ?? null;
        $amount  = self::cents($answer['cart_amount'] ?? null);
        $curr    = $answer['cart_currency'] ?? null;
        $status  = $result['response_status'] ?? null;
        $type    = $answer['tran_type'] ?? null;
        if (! is_string($tranRef) || ! preg_match(self::TRAN_REF, $tranRef) || ! is_string($cartId) || $amount === null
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
        $outcome = self::STATUSES[strtoupper($status)] ?? PaymentEvent::PENDING;
        if ($kind !== PaymentEvent::PAYMENT && $outcome !== PaymentEvent::SUCCESS) {
            // Only an approved refund or void can change the order.
            return CallbackResult::refused('not_approved_' . $kind, $channel, $orderId);
        }

        return CallbackResult::verified(new PaymentEvent(
            self::ID,
            $orderId,
            $tranRef,
            $kind,
            $outcome,
            $amount,
            strtoupper($curr),
            is_string($result['transaction_time'] ?? null) ? $result['transaction_time'] : '',
            $channel,
            ['provider_order' => $cartId, 'cart_id' => $cartId, 'status' => strtoupper($status)]
        ));
    }

    /**
     * The order id a cart id names, or 0 when it does not have the form of the store's cart ids. The host prefix is not
     * compared here: the order's stored pairs bind the cart id (see `bindingProblem()`).
     */
    private static function orderInCartId(string $cartId): int
    {
        return preg_match(self::CART_ID, $cartId, $matches) ? (int) $matches[2] : 0;
    }

    /** A cart id this order sent to PayTabs: a stored pair, or a numbered request whose answer was lost. */
    private static function issuedCart(\WC_Order $order, string $cartId): bool
    {
        return isset(self::attempts($order)[$cartId]) || (preg_match(self::CART_ID, $cartId, $matches)
            && (int) $matches[2] === $order->get_id() && (int) $matches[3] <= (int) $order->get_meta(self::ATTEMPT, true));
    }

    /** @return array<string,int> cents refunded here, by sale reference */
    private static function refundedOf(\WC_Order $order): array
    {
        $refunded = $order->get_meta(self::REFUNDED, true);

        return is_array($refunded) ? array_map('intval', $refunded) : [];
    }

    private function refundRefused(\WC_Order $order, string $reason): RefundResult
    {
        wc_get_logger()->warning(sprintf('paytabs refund not made: %s (order %d)', $reason, $order->get_id()), ['source' => PaymentGate::LOG_SOURCE]);

        return RefundResult::refused();
    }

    /** Keep the original spelling of a JSON decimal. Decoding to a float loses exponents and extra fraction digits. */
    private static function decode(string $body): ?array
    {
        $answer = json_decode($body, true);
        if (! is_array($answer) || array_is_list($answer)) {
            return null;
        }
        if (is_float($answer['cart_amount'] ?? null)) {
            // Quote number tokens outside JSON strings, then let the decoder locate the top-level amount again.
            $quoted = preg_replace('/"(?:[^"\\\\]++|\\\\.)*+"(*SKIP)(*F)|-?\d+(?:\.\d+)?(?:[eE][+-]?\d+)?/', '"$0"', $body);
            $answer['cart_amount'] = json_decode((string) $quoted, true)['cart_amount'] ?? null;
        }

        return $answer;
    }

    /** Twelve whole digits leave room for the two minor digits without overflowing an integer. */
    private static function cents(mixed $amount): ?int
    {
        if ((! is_string($amount) && ! is_int($amount)) || ! preg_match('/^([0-9]{1,12})(?:\.([0-9]{1,2}))?$/D', (string) $amount, $parts)) {
            return null;
        }
        $cents = (int) ($parts[1] . str_pad($parts[2] ?? '', 2, '0'));

        return $cents > 0 ? $cents : null;
    }

    /**
     * Never propagate transport diagnostics. A failed request gives no evidence about the outcome of a refund.
     *
     * @param array<string,mixed> $body
     * @return array<string,mixed>|null
     */
    private function post(string $path, array $body): ?array
    {
        $key = $this->serverKey();
        if ($key === '') {
            return null;
        }
        try {
            $response = wp_remote_post($this->endpoint . $path, [
                'timeout'     => self::TIMEOUT,
                'redirection' => 0,
                'headers'     => ['authorization' => $key, 'content-type' => 'application/json'],
                'body'        => (string) wp_json_encode($body),
            ]);
        } catch (\Throwable) {
            return self::requestFailed('transport');
        }
        if (is_wp_error($response)) {
            return self::requestFailed(str_contains($response->get_error_message(), 'timed out') ? 'timeout' : 'transport');
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code > 299) {
            return self::requestFailed('http_status');
        }

        return self::decode((string) wp_remote_retrieve_body($response)) ?? self::requestFailed('not_json');
    }

    private static function requestFailed(string $category): null
    {
        wc_get_logger()->warning('paytabs request failed: ' . $category, ['source' => PaymentGate::LOG_SOURCE]);

        return null;
    }
}
