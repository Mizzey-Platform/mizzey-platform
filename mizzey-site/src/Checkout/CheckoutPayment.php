<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentRecord;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\InputLengths;
use MizzeySite\Security\RequestLimits;
use MizzeySite\Security\OrderLimits;
use MizzeySite\Stock\StockGateway;

/**
 * The checkout's Payment and Review steps and Place order (specs/074 slice 3).
 *
 * Payment lists the methods WooCommerce has switched on (the hosted card page, and cash on delivery when staff turn it
 * on), Continue to review keeps the choice in the session. Place order is the Store API checkout; before WooCommerce
 * takes the payment this class runs the address, delivery, method and terms checks again on the server, so a forged
 * request cannot skip a step. Its refusals, and WooCommerce's, come back to the page as one of the drawn recovery
 * frames. The card return page (order received, not paid) says what happened and offers the way on.
 */
final class CheckoutPayment
{
    public const NONCE = 'mizzey_checkout_payment';
    public const RETRY = 'mizzey_checkout_retry';
    public const PLACE = 'mizzey_checkout_place';
    /** The session key of the method chosen on the Payment step. */
    public const CHOSEN = 'mizzey_checkout_method';
    /** The Store API payment_data key the Review step's terms box sends. */
    public const TERMS = 'mizzey_terms';
    public const COD = 'cod';
    /** The order meta of the consent given at Place order: when, and the terms and privacy versions agreed to. */
    public const CONSENT = '_mizzey_terms_consent';
    /** The session key of the order Place order made last, and the cart it was made for. */
    public const PLACED = 'mizzey_checkout_placed';

    /** @var array{status:int,headers:array<string,string>,body:array<string,mixed>}|null The no-script answer, for the page. */
    public static ?array $answer = null;
    /** Whether the payment page's request timed out during this request. */
    public static bool $timedOut = false;

    /** Whether place(), the no-script post, is asking the Store API now. */
    private static bool $inside = false;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'placedHandle'], 4);
        add_action('template_redirect', [self::class, 'handle'], 5);
        add_action('template_redirect', [self::class, 'retry'], 6);
        add_action('template_redirect', [self::class, 'placeHandle'], 7);
        add_action('woocommerce_after_checkout_validation', [self::class, 'classic'], 5, 2);
        add_action('woocommerce_checkout_process', [self::class, 'classicOnce'], 1);
        add_action('shutdown', [self::class, 'classicRelease'], 30);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'guard'], 5, 2);
        add_filter('rest_request_after_callbacks', [self::class, 'answer'], 30, 3);
        add_action('http_api_debug', [self::class, 'watch'], 10, 5);
        add_filter('woocommerce_should_clear_cart_after_payment', [self::class, 'keepCart'], 10, 1);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'remember'], 10, 1);
        // The consent the terms box gave (the owner's ruling of 20 December 2026): placed through the Store API (with or
        // without script) or the classic form, which both refuse an order without it.
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'consent'], 9, 1);
        add_action('woocommerce_checkout_create_order', [self::class, 'classicConsent'], 10, 1);
        // Before the order's stock is held (OrderStock::beforePay, 0): a refused payment holds nothing.
        add_action('woocommerce_before_pay_action', [self::class, 'beforePay'], -10, 1);
        // Pay for your order sent in place: answered before WooCommerce's own pay action (wp, 20) reads the post.
        add_action('wp', [self::class, 'payInPlace'], 5);
    }

    /**
     * The methods the Payment step shows, in the drawn order: the card, then cash on delivery. A method staff switched
     * off is not shown; one switched on that cannot take a payment now is shown dimmed. `said` is the sentence for cash on
     * delivery refused to this shopper (OrderLimits, 070 FR-007 and FR-008), else empty.
     *
     * @return list<array{id:string,name:string,line:string,usable:bool,chosen:bool,said:string}>
     */
    public static function methods(): array
    {
        $gateways = function_exists('WC') ? WC()->payment_gateways()->payment_gateways() : [];
        $drawn = [
            PayTabsProvider::ID => [__('Card', 'mizzey-site'), __('You enter the card on the secure payment page', 'mizzey-site')],
            self::COD => [__('Cash on delivery', 'mizzey-site'), __('Pay in cash when your order arrives', 'mizzey-site')],
        ];
        $out = [];
        foreach ($drawn as $id => [$name, $line]) {
            $gateway = $gateways[$id] ?? null;
            if (! $gateway instanceof \WC_Payment_Gateway || 'yes' !== $gateway->enabled) {
                continue;
            }
            $out[] = ['id' => $id, 'name' => $name, 'line' => $line, 'usable' => $gateway->is_available(), 'chosen' => false, 'said' => ''];
        }
        $usable = array_column($out, 'usable', 'id');
        $refused = ! empty($usable[self::COD]) ? self::cash() : '';
        if ('' !== $refused) {
            unset($usable[self::COD]);
            foreach ($out as $i => $method) {
                if (self::COD === $method['id']) {
                    $out[$i] = ['usable' => false, 'said' => OrderLimits::codMessage($refused, in_array(true, $usable, true))] + $method;
                }
            }
        }
        $chosen = self::chosen($out);
        foreach ($out as $i => $method) {
            $out[$i]['chosen'] = $method['id'] === $chosen;
        }

        return $out;
    }

    /** Whether a method id is one the Payment step offers and can take a payment now. */
    public static function usable(string $id): bool
    {
        foreach (self::methods() as $method) {
            if ($method['id'] === $id) {
                return $method['usable'];
            }
        }

        return false;
    }

    /** The Review step may open: delivery is ready and the method kept on the Payment step can take a payment. */
    public static function ready(): bool
    {
        $kept = function_exists('WC') && WC()->session ? (string) WC()->session->get(self::CHOSEN, '') : '';

        return CheckoutShipping::ready() && '' !== $kept && self::usable($kept);
    }

    /** The method the session keeps, else the first usable one. @param list<array{id:string,usable:bool}> $methods */
    private static function chosen(array $methods): string
    {
        $kept = function_exists('WC') && WC()->session ? (string) WC()->session->get(self::CHOSEN, '') : '';
        foreach ($methods as $method) {
            if ($method['usable'] && $method['id'] === $kept) {
                return $kept;
            }
        }
        foreach ($methods as $method) {
            if ($method['usable']) {
                return $method['id'];
            }
        }

        return '';
    }

    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['_mizzey_payment']) || ! function_exists('is_checkout') || ! is_checkout()) {
            return;
        }
        nocache_headers();
        $input = (array) wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification -- submit() verifies the nonce.
        $answer = self::submit($input);
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            CheckoutAddress::reply($answer);
        }
        self::$answer = $answer;
        if (200 === $answer['status']) {
            wp_safe_redirect((string) $answer['body']['url'], 303);
            exit;
        }
        status_header($answer['status']);
    }

    /**
     * Continue to review: the method, checked against the methods that can take a payment now.
     *
     * @param array<string,mixed> $input
     * @return array{status:int,headers:array<string,string>,body:array<string,mixed>}
     */
    public static function submit(array $input): array
    {
        $retry = CheckoutAddress::limited();
        if (null !== $retry) {
            return self::refuse(429, __('Too many changes in a short time. Please wait a few minutes and try again.', 'mizzey-site'), ['Retry-After' => (string) $retry]);
        }
        if (! CheckoutAddress::sameOrigin() || ! wp_verify_nonce((string) ($input['_mizzey_payment'] ?? ''), self::NONCE)) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        if (! CheckoutShipping::ready()) {
            // Said in the Shipping step, where the choice is made, with script or without.
            $refused = self::refuse(400, __('Choose a delivery option.', 'mizzey-site'));
            $refused['body']['state'] = 'shipping';

            return $refused;
        }
        $method = isset($input['method']) && is_scalar($input['method']) ? sanitize_key((string) $input['method']) : '';
        $methods = array_column(self::methods(), null, 'id');
        $said = (string) ($methods[$method]['said'] ?? '');
        if ('' === $said && ! in_array(true, array_column($methods, 'usable'), true)) {
            return self::refuse(400, __('Payment isn’t available at the moment.', 'mizzey-site'));
        }
        if (empty($methods[$method]['usable'])) {
            return self::refuse(400, '' !== $said ? $said : __('Choose a payment method.', 'mizzey-site'));
        }
        WC()->session->set(self::CHOSEN, $method);
        WC()->session->set('chosen_payment_method', $method);

        return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'method' => $method, 'url' => add_query_arg('step', 'review', wc_get_checkout_url())]];
    }

    /**
     * Place order, on the server, before WooCommerce takes the payment: the limit, the address checks the Address step
     * ran, the delivery, the method and the terms, again. Every Store API checkout of this site is checked, whoever
     * sends it, so a forged request or another client cannot skip a step. The amount is never read from the request:
     * WooCommerce works it out from the cart.
     *
     * @param mixed $order
     * @param mixed $request
     * @throws RouteException When a step does not hold.
     */
    public static function guard($order, $request): void
    {
        if (! $request instanceof \WP_REST_Request) {
            return;
        }
        $method = sanitize_key((string) $request->get_param('payment_method'));
        $agreed = self::agreed((array) $request->get_param('payment_data'));
        // Paying an order that already exists (Pay now): its address and delivery were checked when it was placed and
        // live on the order, not in this visitor's session, so only the limit, the method and the terms apply here.
        $existing = 1 === preg_match('#^/wc/store(?:/v1)?/checkout/\d+#', (string) $request->get_route());
        $refused = $existing ? self::refusal($method, $agreed, false) : self::refusal($method, $agreed);
        // Place order pays with the method Review shows, the one chosen on the Payment step, never another one.
        $chosen = function_exists('WC') && WC()->session ? (string) WC()->session->get(self::CHOSEN, '') : '';
        if (null === $refused && ! $existing && '' !== $chosen && $chosen !== $method) {
            $refused = ['code' => 'mizzey_checkout_payment', 'message' => __('Choose a payment method.', 'mizzey-site'), 'status' => 400];
        }
        $note = $request->get_param('customer_note');
        if (null === $refused && is_scalar($note) && InputLengths::noteTooLong((string) $note)) {
            // The note is written on the Review step, so its refusal is said there, in the frame above the steps.
            $refused = ['code' => 'mizzey_checkout_note', 'message' => InputLengths::message(InputLengths::NOTE), 'status' => 400];
        }
        if (null === $refused && $order instanceof \WC_Order && ($existing || 'POST' === $request->get_method())) {
            $refused = self::orderLimits((string) $order->get_billing_phone(), (string) $order->get_billing_email(), get_current_user_id(), $method, $order->get_id(), $existing);
        }
        // Last, so a step that no longer holds is said first: the order is the one Review showed (FR-004), or nothing is
        // placed. A new order only: an order that already exists has no Review, and its own total.
        if (null === $refused && ! $existing && 'POST' === $request->get_method() && WC()->cart instanceof \WC_Cart && ! ReviewMark::agrees(WC()->cart, (array) $request->get_param('payment_data'))) {
            $refused = ['code' => 'mizzey_checkout_changed', 'message' => self::changed(), 'status' => 409];
        }
        if (null !== $refused) {
            throw new RouteException($refused['code'], esc_html($refused['message']), $refused['status'], isset($refused['retry_after']) ? ['retry_after' => $refused['retry_after']] : []);
        }
    }

    private static function changed(): string
    {
        return __('An item, a price, a discount or the delivery changed while you were here. Nothing has been charged. Check your items and the total, then place your order again.', 'mizzey-site');
    }

    /**
     * The same checks for WooCommerce's classic checkout (wc-ajax=checkout), so no placement on this site skips them,
     * but for the mark of the Review step (ReviewMark): that form has no Review.
     *
     * @param array<string,mixed> $data
     * @param mixed $errors
     */
    public static function classic($data, $errors): void
    {
        if (! $errors instanceof \WP_Error) {
            return;
        }
        $data = (array) $data;
        $agreed = ! empty($data['terms']) || (isset($_POST[self::TERMS]) && 'yes' === $_POST[self::TERMS]); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
        $method = sanitize_key((string) ($data['payment_method'] ?? ''));
        $refused = self::refusal($method, $agreed)
            ?? ($errors->has_errors() ? null : self::orderLimits((string) ($data['billing_phone'] ?? ''), (string) ($data['billing_email'] ?? ''), get_current_user_id(), $method, 0, false));
        if (null !== $refused) {
            if (isset($refused['retry_after']) && ! headers_sent()) {
                status_header(429);
                self::send(self::retryAfter($refused));
            }
            $errors->add($refused['code'], $refused['message'], ['status' => $refused['status']]);
        }
    }

    /** The classic checkout's lock on the cart, while it is held. */
    private static ?string $classicHeld = null;

    /**
     * The classic checkout under the lock the Store API checkout takes (CheckoutOnce, the same name for the same cart
     * session), so two presses, or one of each kind sent at once, make one order: the second waits for the first, then
     * is refused.
     */
    public static function classicOnce(): void
    {
        $id = function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '';
        if ('' === $id || null !== self::$classicHeld) {
            return;
        }
        global $wpdb;
        $name = self::lockName($id);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if (1 === (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, 30))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
            throw new \Exception(esc_html__('Your order is already being placed.', 'mizzey-site'));
        }
        self::$classicHeld = $name;
    }

    /** The lock CheckoutOnce takes for a cart session (its name, kept in step with CheckoutOnce::before). */
    public static function lockName(string $session): string
    {
        global $wpdb;

        return substr('mz_checkout_' . md5($wpdb->prefix . 'session-' . $session), 0, 64);
    }

    public static function classicRelease(): void
    {
        if (null === self::$classicHeld) {
            return;
        }
        global $wpdb;
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::$classicHeld)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        self::$classicHeld = null;
    }

    /**
     * What stops a placement, in the order the steps come, or null when every step holds.
     *
     * @return array{code:string,message:string,status:int,retry_after?:int}|null
     */
    public static function refusal(string $method, bool $agreed, bool $delivery = true): ?array
    {
        // One submission: counted for its network address (specs/070, FR-005), then in the checkout's own window.
        $verdict = RequestLimits::attempt(RequestLimits::CHECKOUT);
        $retry = $verdict->allowed ? CheckoutAddress::limited() : $verdict->retryAfter;
        if (null !== $retry) {
            return ['code' => 'mizzey_checkout_limited', 'message' => __('Too many changes in a short time. Please wait a few minutes and try again.', 'mizzey-site'), 'status' => 429, 'retry_after' => $retry];
        }
        if ($delivery && 'shipping' !== CheckoutAddress::step()) {
            return ['code' => 'mizzey_checkout_address', 'message' => __('Check your delivery address, then place your order again.', 'mizzey-site'), 'status' => 400];
        }
        if ($delivery && ! CheckoutShipping::ready()) {
            return ['code' => 'mizzey_checkout_shipping', 'message' => __('Choose a delivery option.', 'mizzey-site'), 'status' => 400];
        }
        // Cash refused to this shopper is not answered here but by orderLimits(), for the order's own phone and email.
        $offered = array_column(self::methods(), null, 'id')[$method] ?? null;
        if (null === $offered || (! $offered['usable'] && '' === $offered['said'])) {
            return ['code' => 'mizzey_checkout_payment', 'message' => __('Choose a payment method.', 'mizzey-site'), 'status' => 400];
        }
        if (! $agreed) {
            return ['code' => 'mizzey_checkout_terms', 'message' => __('To place your order, agree to the terms and conditions and the privacy policy.', 'mizzey-site'), 'status' => 400];
        }

        return null;
    }

    /** Place order without a script: the Review step's form posts here (C1 ck-review-place-order). */
    public static function placeHandle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['_mizzey_place']) || ! function_exists('is_checkout') || ! is_checkout()) {
            return;
        }
        nocache_headers();
        $answer = self::place((array) wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification -- place() verifies the nonce.
        if (200 === $answer['status']) {
            // The one real navigation: the secure payment page (its host checked by the gateway) or the order received page.
            wp_redirect((string) $answer['body']['url'], 303); // phpcs:ignore WordPress.Security.SafeRedirect
            exit;
        }
        self::$answer = $answer;
        self::send($answer['headers']);
        status_header($answer['status']);
    }

    /**
     * Place order from the no-script form: the same Store API checkout the page sends in place, so the same guard,
     * the same lock on the cart (CheckoutOnce) and the same frames. The address is the one the server holds, the
     * method the one kept on the Payment step, the terms the box as posted.
     *
     * @param array<string,mixed> $input
     * @return array{status:int,headers:array<string,string>,body:array<string,mixed>}
     */
    public static function place(array $input): array
    {
        if (! CheckoutAddress::sameOrigin() || ! wp_verify_nonce((string) ($input['_mizzey_place'] ?? ''), self::PLACE)) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        // The address as the Store API reads it from the server's customer, as the page's script sends it.
        $cart = (array) rest_do_request(new \WP_REST_Request('GET', '/wc/store/v1/cart'))->get_data();
        $request = new \WP_REST_Request('POST', '/wc/store/v1/checkout');
        $request->set_header('Nonce', wp_create_nonce('wc_store_api'));
        $request->set_header('X-Mizzey-Checkout', '1');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode([
            'billing_address' => (array) ($cart['billing_address'] ?? []),
            'shipping_address' => (array) ($cart['shipping_address'] ?? []),
            'payment_method' => (string) WC()->session->get(self::CHOSEN, ''),
            'payment_data' => [
                ['key' => self::TERMS, 'value' => 'yes' === ($input['terms'] ?? '') ? 'yes' : 'no'],
                ['key' => ReviewMark::KEY, 'value' => is_string($input[ReviewMark::KEY] ?? null) ? $input[ReviewMark::KEY] : ''],
            ],
            // The Review step's order note; CheckoutShipping keeps it and puts it on the order once.
            'customer_note' => isset($input['note']) && is_scalar($input['note']) ? (string) $input['note'] : '',
        ]));
        // The page is drawn whole after this answer, so nothing is drawn for it here.
        self::$inside = true;
        try {
            $response = rest_do_request($request);
        } finally {
            self::$inside = false;
        }
        $body = (array) $response->get_data();
        $frame = (array) ($body['mizzey_checkout'] ?? []);
        if ($response->get_status() < 300 && '' !== (string) ($frame['url'] ?? '')) {
            return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => (string) $frame['url'], 'state' => (string) ($frame['state'] ?? '')]];
        }
        $frame += self::failure((string) ($body['code'] ?? ''), (string) ($body['message'] ?? ''));

        $wait = (int) ($body['data']['retry_after'] ?? 0);

        return ['status' => max(400, $response->get_status()), 'headers' => $wait > 0 ? ['Retry-After' => (string) $wait] : [], 'body' => ['ok' => false, 'message' => (string) ($frame['text'] ?? ''), 'frame' => $frame]];
    }

    /** Whether the Store API payment data carries the ticked terms box. @param array<mixed> $data */
    public static function agreed(array $data): bool
    {
        foreach ($data as $pair) {
            if (is_array($pair) && self::TERMS === ($pair['key'] ?? '') && 'yes' === ($pair['value'] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The checkout page's Place order answer: a refusal becomes a drawn frame (its state, title, text, the lines it
     * marks and the summary drawn again); success keeps WooCommerce's answer with the frame for the payment page.
     *
     * @param mixed $response
     * @param mixed $handler
     * @return mixed
     */
    public static function answer($response, $handler, \WP_REST_Request $request)
    {
        if ('POST' !== $request->get_method() || ! preg_match('#^/wc/store(?:/v\d+)?/checkout/?$#', $request->get_route()) || '1' !== (string) $request->get_header('X-Mizzey-Checkout')) {
            return $response;
        }
        if (is_wp_error($response)) {
            $data = (array) $response->get_error_data();
            $frame = self::failure((string) $response->get_error_code(), (string) $response->get_error_message(), $response->get_error_codes(), $data);
            $out = new \WP_REST_Response(['code' => $response->get_error_code(), 'message' => $frame['text'], 'mizzey_checkout' => $frame + self::parts($frame)], (int) ($data['status'] ?? 400));
            if ('limited' === $frame['state'] && ! empty($data['headers']['Retry-After'])) {
                $out->header('Retry-After', (string) $data['headers']['Retry-After']);
            }

            return $out;
        }
        // The Store API answers its own refusals, the guard's included, as a response with the error in its body
        // (code, message, data, additional_errors), not as a WP_Error: those get the same frame.
        if ($response instanceof \WP_REST_Response && $response->get_status() >= 400) {
            $body = (array) $response->get_data();
            $code = (string) ($body['code'] ?? '');
            if ('' === $code) {
                return $response;
            }
            $codes = array_merge([$code], array_map(static fn ($extra): string => (string) (((array) $extra)['code'] ?? ''), (array) ($body['additional_errors'] ?? [])));
            $frame = self::failure($code, (string) ($body['message'] ?? ''), array_values(array_filter($codes)), (array) ($body['data'] ?? []));
            $body['message'] = $frame['text'];
            $body['mizzey_checkout'] = $frame + self::parts($frame);
            $response->set_data($body);
            if ('limited' === $frame['state'] && ! empty($body['data']['retry_after'])) {
                $response->header('Retry-After', (string) (int) $body['data']['retry_after']);
            }

            return $response;
        }
        if ($response instanceof \WP_REST_Response && $response->get_status() < 300) {
            $body = (array) $response->get_data();
            $result = (array) ($body['payment_result'] ?? []);
            $id = (int) ($body['order_id'] ?? 0);
            $order = $id > 0 ? wc_get_order($id) : null;
            $body['mizzey_checkout'] = [
                'state' => PayTabsProvider::ID === ($body['payment_method'] ?? '') && 'success' === ($result['payment_status'] ?? '') ? 'handoff' : 'placed',
                'order' => $order instanceof \WC_Order ? $order->get_order_number() : '',
                'url' => (string) ($result['redirect_url'] ?? ''),
            ];
            $response->set_data($body);
        }

        return $response;
    }

    /**
     * Which frame a refused Place order shows.
     *
     * @param list<string|int> $codes
     * @param array<string,mixed> $data the error data (a refused address names its params)
     * @return array{state:string,title:string,text:string,lines:array<string,string>}
     */
    public static function failure(string $code, string $message, array $codes = [], array $data = []): array
    {
        // WooCommerce refuses some placements before the guard sees them: an address its own checks reject, and a
        // payment method that is not available. They go back to the step that fixes them, as the guard's own do.
        $params = array_keys((array) ($data['params'] ?? []));
        if ('rest_invalid_param' === $code && [] !== array_intersect($params, ['billing_address', 'shipping_address'])) {
            return self::frame('address', '', __('Check your delivery address, then place your order again.', 'mizzey-site'));
        }
        if (in_array($code, ['woocommerce_rest_checkout_payment_method_disabled', 'woocommerce_rest_checkout_missing_payment_method'], true)) {
            return self::frame('payment', '', __('Choose a payment method.', 'mizzey-site'));
        }
        $codes = array_map('strval', [] === $codes ? [$code] : $codes);
        $stock = [] !== array_filter($codes, static fn (string $c): bool => str_contains($c, 'stock') || str_contains($c, 'not_purchasable') || str_contains($c, 'too_many_in_cart'));
        if ('mizzey_checkout_busy' === $code) {
            return self::frame('busy', '', $message);
        }
        if ('mizzey_checkout_limited' === $code) {
            return self::frame('limited', '', $message);
        }
        if ('mizzey_checkout_changed' === $code) {
            return self::frame('changed', __('Your order changed.', 'mizzey-site'), self::changed());
        }
        // Cloudflare's bot check refused a guest's order (spec 070): its own sentence, never "something went wrong".
        if ('mizzey_turnstile' === $code) {
            return self::frame('challenge', '', __('We couldn’t confirm this order came from you. Please try again.', 'mizzey-site'));
        }
        foreach (['mizzey_checkout_address' => 'address', 'mizzey_checkout_shipping' => 'shipping', 'mizzey_checkout_payment' => 'payment', 'mizzey_checkout_terms' => 'terms', 'mizzey_checkout_note' => 'note'] as $ours => $state) {
            if ($ours === $code) {
                return self::frame($state, '', $message);
            }
        }
        if ($stock) {
            $lines = self::short();
            if ([] === $lines && 'mizzey_stock_not_reserved' === $code) {
                return self::frame('cannot_validate', '', __('We could not confirm that this is in stock. Please try again in a few minutes. Nothing has been charged, and your cart is kept.', 'mizzey-site'));
            }
            $gone = in_array('unavailable', $lines, true);

            return self::frame(
                $gone ? 'item_unavailable' : 'quantity_unavailable',
                __('Your order hasn’t been placed.', 'mizzey-site'),
                $gone
                    ? __('One item is no longer available. Nothing has been charged. Remove it in your cart, then place your order again.', 'mizzey-site')
                    : __('We can’t confirm the quantity you chose for one item. Nothing has been charged. Change it in your cart, then place your order again.', 'mizzey-site'),
                $lines
            );
        }
        // A code that no longer holds, which WooCommerce took off while placing the order (OrderController, the cart's
        // errors and the code's own): the total the shopper reviewed is gone, and nothing failed on our side.
        if ([] !== array_intersect($codes, ['woocommerce_rest_cart_coupon_errors', 'woocommerce_rest_cart_coupon_error', 'woocommerce_coupons_error'])) {
            return self::frame('changed', __('Your order changed.', 'mizzey-site'), self::changed());
        }
        // The Store API wraps the gateway's own refusal (woocommerce_rest_payment_error) in its checkout error when it
        // rethrows it, so both mean the payment page could not be opened.
        if (in_array($code, ['woocommerce_rest_payment_error', 'woocommerce_rest_checkout_process_payment_error'], true)) {
            $chosen = function_exists('WC') && WC()->session ? (string) WC()->session->get(self::CHOSEN, '') : '';
            $again = self::another('' !== $chosen ? $chosen : PayTabsProvider::ID)
                ? __('Nothing has been charged, and your details are kept. Try again, or choose another payment method.', 'mizzey-site')
                : __('Nothing has been charged, and your details are kept. Try again.', 'mizzey-site');
            if (self::$timedOut) {
                return self::frame('timeout', __('Secure payment didn’t open in time.', 'mizzey-site'), $again);
            }
            $busy = __('Too many payment attempts. Please wait a few minutes and try again.', 'mizzey-site');

            return self::frame('provider_unavailable', __('Secure payment isn’t available right now.', 'mizzey-site'), $busy === $message ? $busy : $again);
        }

        return self::frame('server_error', __('We couldn’t place your order.', 'mizzey-site'), __('Something went wrong on our side. Nothing has been charged, and your details are kept. Please try again.', 'mizzey-site'));
    }

    /**
     * The cart lines the stock cannot cover: 'unavailable' (out of stock, or no longer sold) or 'quantity' (fewer than
     * chosen), from WooCommerce's stock and the stock record the refused order kept. No figure is ever given.
     *
     * @return array<string,string> cart item key => kind
     */
    public static function short(): array
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        if (! $cart instanceof \WC_Cart) {
            return [];
        }
        $refused = [];
        $draft = WC()->session ? wc_get_order((int) WC()->session->get('store_api_draft_order', 0)) : null;
        if ($draft instanceof \WC_Order) {
            foreach (OrderStock::record($draft) as $itemId => $entry) {
                $item = $draft->get_item((int) $itemId);
                if ('refused' === ($entry['state'] ?? '') && $item instanceof \WC_Order_Item_Product) {
                    $refused[] = (int) ($item->get_variation_id() ?: $item->get_product_id());
                }
            }
        }
        $lines = [];
        foreach ($cart->get_cart() as $key => $item) {
            $product = $item['data'] ?? null;
            if (! $product instanceof \WC_Product) {
                continue;
            }
            // The cart holds the product as it was read when the cart loaded; the stock may have changed since (the
            // refused placement itself can mark it), so the line is judged on the product as it is stored now.
            $stored = wc_get_product($product->get_id());
            $product = $stored instanceof \WC_Product ? $stored : $product;
            if (! $product->is_purchasable() || ! $product->is_in_stock()) {
                $lines[(string) $key] = 'unavailable';
            } elseif (($product->managing_stock() && ! $product->has_enough_stock((int) $item['quantity'])) || in_array($product->get_id(), $refused, true)) {
                $lines[(string) $key] = 'quantity';
            }
        }

        return $lines;
    }

    /**
     * Only a failure is an alert; an order held back is a status. `way` is the way on the frame offers: the cart, for an
     * item to change there, or another payment method.
     *
     * @param array<string,string> $lines
     * @return array{state:string,title:string,text:string,lines:array<string,string>,role:string,way:string}
     */
    private static function frame(string $state, string $title, string $text, array $lines = []): array
    {
        $unpaid = in_array($state, ['provider_unavailable', 'timeout'], true);
        $stock  = in_array($state, ['item_unavailable', 'quantity_unavailable', 'cannot_validate'], true);

        return ['state' => $state, 'title' => $title, 'text' => $text, 'lines' => $lines,
            'role' => $unpaid || 'server_error' === $state ? 'alert' : 'status', 'way' => $unpaid ? 'method' : ($stock ? 'cart' : '')];
    }

    /**
     * The summary and bar drawn again, when the theme draws them, the short lines marked. Drawing says once what the cart
     * dropped, so not for an answer no one reads: the no-script post's, or busy, which may leave for the order made.
     *
     * @param array{state:string,lines:array<string,string>} $frame
     * @return array<string,string>
     */
    private static function parts(array $frame): array
    {
        if (self::$inside || 'busy' === $frame['state']) {
            return [];
        }
        $cart = function_exists('WC') ? WC()->cart : null;
        $parts = (array) apply_filters('mizzey_checkout_parts', [], $cart, $frame['lines'], $frame['state']);

        return array_map('strval', $parts);
    }

    /**
     * A request to the payment page that timed out (cURL error 28) is a timeout, not an outage.
     *
     * @param mixed $response
     */
    /** Whether a transport error message is a cURL timeout (error 28). */
    private static function timedOut(string $message): bool
    {
        return str_contains(strtolower($message), 'timed') || (str_contains($message, 'cURL') && str_contains($message, '28'));
    }

    public static function watch($response, $context = '', $class = '', $args = [], $url = ''): void
    {
        if (is_wp_error($response) && str_contains((string) $url, '/payment/request') && self::timedOut($response->get_error_message())) {
            self::$timedOut = true;
        }
    }

    /**
     * The card return page: the order the address names, when it is this shopper's unpaid card order.
     */
    public static function returned(): ?\WC_Order
    {
        $id = function_exists('get_query_var') ? absint(get_query_var('order-received')) : 0;
        $order = $id > 0 ? wc_get_order($id) : null;
        $key = isset($_GET['key']) && is_string($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (! $order instanceof \WC_Order || '' === $key || ! hash_equals($order->get_order_key(), $key) || PayTabsProvider::ID !== $order->get_payment_method() || ! $order->needs_payment()) {
            return null;
        }

        return $order;
    }

    /**
     * What the card return page says: 'failed', 'cancelled' (the shopper left the payment page) or 'unknown' (no
     * confirmed result yet). Paid orders keep WooCommerce's page. Only the verified result of the latest payment page
     * decides it (PayTabs' answer to the store's own query, or its signed notice, as the payment gate recorded it); what
     * the browser posts back is never read, so nothing unverified can say "cancelled" or "failed".
     */
    public static function outcome(\WC_Order $order): string
    {
        $attempts = PayTabsProvider::attempts($order);
        $latest = (string) end($attempts);
        if ('' === $latest) {
            return $order->has_status('failed') ? 'failed' : 'unknown';
        }
        foreach (PaymentRecord::events($order) as $event) {
            if (PayTabsProvider::ID !== $event['provider'] || PaymentEvent::PAYMENT !== $event['kind'] || $latest !== $event['reference']) {
                continue;
            }
            if (PaymentEvent::FAILED === $event['outcome']) {
                return 'failed';
            }
            if (PayTabsProvider::CANCELLED === (string) ($event['status'] ?? '')) {
                return 'cancelled';
            }
        }

        return 'unknown';
    }

    /** Whether the shopper, once their phone or email is known, may not pay cash on delivery (OrderLimits::cash). */
    private static function cash(): string
    {
        $customer = function_exists('WC') ? WC()->customer : null;

        return $customer instanceof \WC_Customer ? OrderLimits::cash((string) $customer->get_billing_phone(), (string) $customer->get_billing_email(), get_current_user_id()) : '';
    }

    /**
     * The limits on orders for the order about to be placed, before stock and payment (070, FR-007 to FR-009). Paying an
     * order already placed by card is never counted; changing it to cash on delivery places it, so the limits are asked.
     *
     * @return array{code:string,message:string,status:int,retry_after?:int}|null
     */
    private static function orderLimits(string $phone, string $email, int $account, string $method, int $order, bool $existing): ?array
    {
        if ($existing && self::COD !== $method) {
            return null;
        }

        return OrderLimits::refusal($phone, $email, $account, $method, $order, self::another(self::COD));
    }

    /** Whether the Payment step offers a method, other than the one named, that can take a payment now. */
    public static function another(string $except): bool
    {
        foreach (self::methods() as $method) {
            if ($method['usable'] && $except !== $method['id']) {
                return true;
            }
        }

        return false;
    }

    /** The cart stays while a card order is unpaid, so the shopper can try again or pay another way. */
    public static function keepCart($clear)
    {
        return null !== self::returned() ? false : $clear;
    }

    /** Try again and Pay now: the same order, a new payment page, under the payment page's own limit. */
    public static function retry(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['_mizzey_retry'])) {
            return;
        }
        nocache_headers();
        $answer = self::again((array) wp_unslash($_POST)); // phpcs:ignore WordPress.Security.NonceVerification -- again() verifies the nonce.
        self::send($answer['headers']);
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            wp_send_json($answer['body'], $answer['status']);
        }
        if (200 === $answer['status']) {
            wp_redirect((string) $answer['body']['url'], 303); // phpcs:ignore WordPress.Security.SafeRedirect -- the gateway checked the payment page's host.
            exit;
        }
        self::$answer = $answer;
        status_header($answer['status']);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{status:int,headers:array<string,string>,body:array<string,mixed>}
     */
    public static function again(array $input): array
    {
        if (! CheckoutAddress::sameOrigin() || ! wp_verify_nonce((string) ($input['_mizzey_retry'] ?? ''), self::RETRY)) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        $order = self::returned();
        $gateway = (WC()->payment_gateways()->payment_gateways())[PayTabsProvider::ID] ?? null;
        // Only a visitor the order page shows in full may pay it again (the key alone is not enough after the grace).
        if (null === $order || 'full' !== OrderReceived::access($order) || ! $gateway instanceof \WC_Payment_Gateway) {
            return self::refuse(400, __('This order can no longer be paid here.', 'mizzey-site'));
        }
        // The same checks as Place order: the shared limit and the method (the terms were agreed when it was placed;
        // this form asks none), then the order's stock held again if it was released, failing closed.
        $refused = self::refusal(PayTabsProvider::ID, true, false);
        if (null !== $refused) {
            return self::refuse($refused['status'], $refused['message'], self::retryAfter($refused));
        }
        if (! OrderStock::reserve($order, StockGateway::make())) {
            return self::refuse(409, OrderStock::message());
        }
        $result = (array) $gateway->process_payment($order->get_id());
        wc_clear_notices();
        if ('success' !== ($result['result'] ?? '') || '' === (string) ($result['redirect'] ?? '')) {
            return self::refuse(503, __('Secure payment isn’t available right now.', 'mizzey-site'));
        }

        return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => (string) $result['redirect']]];
    }

    /**
     * WooCommerce's own pay form (order-pay): the shared limit, the method and the terms. The box must be ticked unless
     * the order already holds the shopper's consent (CONSENT, kept when it was placed); no field of the form can skip it.
     *
     * @param array<string,mixed> $post
     * @return array{code:string,message:string,status:int}|null
     */
    public static function payRefusal(array $post, ?\WC_Order $order = null): ?array
    {
        $method = sanitize_key((string) ($post['payment_method'] ?? ''));
        $agreed = ! empty($post['terms']) || ($order instanceof \WC_Order && is_array($order->get_meta(self::CONSENT)) && [] !== $order->get_meta(self::CONSENT));
        // The pay page pays online only (C1-Pay-For-Order): cash on delivery is not offered there.
        $refused = self::COD === $method
            ? ['code' => 'mizzey_checkout_payment', 'message' => __('Choose a payment method.', 'mizzey-site'), 'status' => 400]
            : self::refusal($method, $agreed, false);
        if (null !== $refused && 'mizzey_checkout_terms' === $refused['code']) {
            $refused['message'] = __('Tick the box to agree before you pay.', 'mizzey-site');
        }

        return $refused;
    }

    /** Pay now on the pay page, sent in place (Accept: application/json); without a script WooCommerce's own post runs. */
    public static function payInPlace(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['woocommerce_pay']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- payOrder() verifies the nonce.
            || ! str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || ! function_exists('is_wc_endpoint_url') || ! is_wc_endpoint_url('order-pay')) {
            return;
        }
        nocache_headers();
        $key = isset($_GET['key']) && is_string($_GET['key']) ? (string) wp_unslash($_GET['key']) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- payOrder() compares it to the order's key.
        $answer = self::payOrder((array) wp_unslash($_POST), absint(get_query_var('order-pay')), $key); // phpcs:ignore WordPress.Security.NonceVerification -- payOrder() verifies the nonce.
        self::send($answer['headers']);
        wp_send_json($answer['body'], $answer['status']);
    }

    /**
     * The pay page's Pay now: the nonce, the order by its key (always required, the signed-in owner too), the same
     * checks as WooCommerce's pay action and ours (payRefusal), one payment at a time for the order, the stock held
     * again, then the method's payment page. The consent given on the page is kept on the order. Never says paid.
     *
     * @param array<string,mixed> $input
     * @return array{status:int,headers:array<string,string>,body:array<string,mixed>}
     */
    public static function payOrder(array $input, int $id, string $key): array
    {
        if (! CheckoutAddress::sameOrigin() || ! wp_verify_nonce((string) ($input['woocommerce-pay-nonce'] ?? ''), 'woocommerce-pay')) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        $order = wc_get_order($id);
        if (! $order instanceof \WC_Order || '' === $key || ! hash_equals($order->get_order_key(), $key)
            || ! current_user_can('pay_for_order', $order->get_id()) || ! self::payable($order)) {
            return self::refuse(400, __('This order can no longer be paid here.', 'mizzey-site'));
        }
        $refused = self::payRefusal($input, $order);
        if (null !== $refused) {
            return self::refuse($refused['status'], $refused['message'], self::retryAfter($refused));
        }
        $method = sanitize_key((string) ($input['payment_method'] ?? ''));
        $gateway = (WC()->payment_gateways()->payment_gateways())[$method] ?? null;
        if (! $gateway instanceof \WC_Payment_Gateway) {
            return self::refuse(400, __('Choose a payment method.', 'mizzey-site'));
        }
        // Two presses at once (two tabs, a double tap) must not open two payment pages for one order.
        global $wpdb;
        $lock = substr('mz_pay_' . md5($wpdb->prefix . $order->get_id()), 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return self::refuse(409, __('We are already preparing your payment. Please wait.', 'mizzey-site'));
        }
        try {
            $order = wc_get_order($order->get_id());
            if (! $order instanceof \WC_Order || ! self::payable($order)) {
                return self::refuse(400, __('This order can no longer be paid here.', 'mizzey-site'));
            }
            if (! OrderStock::reserve($order, StockGateway::make())) {
                return self::refuse(409, OrderStock::message());
            }
            $order = wc_get_order($order->get_id());
            $order->set_payment_method($gateway);
            if (! empty($input['terms'])) {
                self::keepConsent($order);
            }
            $order->save();
            $result = (array) $gateway->process_payment($order->get_id());
            wc_clear_notices();
            if ('success' !== ($result['result'] ?? '') || '' === (string) ($result['redirect'] ?? '')) {
                return self::refuse(503, __('Secure payment isn’t available right now.', 'mizzey-site'));
            }

            return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => (string) $result['redirect']]];
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** Whether WooCommerce's pay action would take a payment for the order now (its status filter, as order-pay asks). */
    private static function payable(\WC_Order $order): bool
    {
        $valid = (array) apply_filters('woocommerce_valid_order_statuses_for_payment', ['pending', 'failed'], $order);

        return $order->needs_payment() && $order->has_status($valid);
    }

    /**
     * WooCommerce's own pay post (no script): refused with our reason, back to the page it came from (Choose another
     * method's address keeps choose=1), the reason said there; let through, the consent given is kept on the order.
     *
     * @param mixed $order
     */
    public static function beforePay($order): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }
        $post = (array) wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the pay form's nonce first.
        $refused = self::payRefusal($post, $order);
        if (null !== $refused) {
            wc_add_notice($refused['message'], 'error');
            // A guest without a session yet would lose the notice: the session cookie is set before the redirect.
            if (function_exists('WC') && WC()->session && ! WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }
            $back = $order->get_checkout_payment_url();
            wp_safe_redirect(isset($_GET['choose']) ? add_query_arg('choose', '1', $back) : $back); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only the page to go back to.
            exit;
        }
        if (! empty($post['terms'])) {
            self::keepConsent($order);
            $order->save_meta_data();
        }
    }

    /**
     * The consent Place order was given, kept on the order (and on a signed-in shopper's account) once it is made.
     *
     * @param mixed $order
     */
    public static function consent($order): void
    {
        if ($order instanceof \WC_Order) {
            self::keepConsent($order);
            $order->save_meta_data();
        }
    }

    /** The classic form's order, before WooCommerce saves it. */
    public static function classicConsent($order): void
    {
        if ($order instanceof \WC_Order) {
            self::keepConsent($order);
        }
    }

    /**
     * Keeps on the order the time and the terms and privacy versions agreed to, and, for a signed-in shopper, on the
     * account too, so the next checkout ticks the box without the popup until either page changes again.
     */
    private static function keepConsent(\WC_Order $order): void
    {
        if (! class_exists(\MizzeySite\Accounts\RegistrationForm::class)) {
            return;
        }
        $consent = \MizzeySite\Accounts\RegistrationForm::consent();
        $order->update_meta_data(self::CONSENT, $consent);
        $customer = (int) $order->get_customer_id();
        if ($customer > 0 && '' !== $consent['terms'] && '' !== $consent['privacy']) {
            update_user_meta($customer, \MizzeySite\Accounts\RegistrationForm::CONSENT_META, $consent);
        }
    }

    /**
     * The order Place order made, kept with the cart it was made for, so an answer lost on the way can still find it.
     *
     * @param mixed $order
     */
    public static function remember($order): void
    {
        if ($order instanceof \WC_Order && function_exists('WC') && WC()->session && WC()->cart) {
            WC()->session->set(self::PLACED, ['id' => $order->get_id(), 'cart' => WC()->cart->get_cart_hash(), 'at' => time()]);
        }
    }

    /**
     * Where the page goes when Place order's answer was lost: the order received page of the order this session's
     * cart was placed as (the card return page while unpaid), or null when none was placed for this cart.
     */
    public static function placedUrl(): ?string
    {
        $placed = function_exists('WC') && WC()->session ? WC()->session->get(self::PLACED) : null;
        if (! is_array($placed) || time() - (int) ($placed['at'] ?? 0) > 30 * MINUTE_IN_SECONDS) {
            return null;
        }
        $order = wc_get_order((int) ($placed['id'] ?? 0));
        // The order must be the one made from the cart kept with it: an id alone names no order of this session's.
        if (! $order instanceof \WC_Order || $order->has_status(['checkout-draft', 'cancelled', 'trash'])
            || ! $order->has_cart_hash((string) ($placed['cart'] ?? ''))) {
            return null;
        }
        // A placed order empties the cart, except a card order not paid yet, which keeps it: a cart with lines is a
        // new one unless it is that unpaid order's own.
        $cart = WC()->cart;
        if ($cart && ! $cart->is_empty() && ($cart->get_cart_hash() !== (string) ($placed['cart'] ?? '') || ! $order->needs_payment())) {
            return null;
        }

        return $order->get_checkout_order_received_url();
    }

    /** The page asks, after a lost Place order answer, whether the order was made (checkout?mizzey_placed=1). */
    public static function placedHandle(): void
    {
        if (! isset($_GET['mizzey_placed']) || ! function_exists('is_checkout') || ! is_checkout()) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, this session's own order.
            return;
        }
        nocache_headers();
        wp_send_json(['url' => (string) self::placedUrl()]);
    }

    /**
     * The seconds a refusal by a limit asks to wait, as its header.
     *
     * @param array<string,mixed> $refused
     * @return array<string,string>
     */
    private static function retryAfter(array $refused): array
    {
        return isset($refused['retry_after']) ? ['Retry-After' => (string) $refused['retry_after']] : [];
    }

    /** @param array<string,string> $headers */
    private static function send(array $headers): void
    {
        foreach (headers_sent() ? [] : $headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /** @return array{status:int,headers:array<string,string>,body:array<string,mixed>} */
    private static function refuse(int $status, string $message, array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => ['ok' => false, 'message' => $message]];
    }
}
