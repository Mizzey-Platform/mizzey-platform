<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Security\InputLengths;
use MizzeySite\Shipping\DeliveryEstimate;

/**
 * The checkout's Shipping step (specs/074 slice 2): the delivery methods WooCommerce works out for the address the
 * Address step wrote (041's rates, estimates and free delivery rule), and Continue to payment. It also keeps the
 * optional order note, written on the Review step and sent with Place order (the owner's ruling of 14 December 2026).
 * Choosing a method and the discount code answer in place through the Store API (072's limits and sentences); this
 * class answers Continue to payment, in place (JSON) and without script (303 to the Payment step), under the same
 * shared limit as the Address step.
 */
final class CheckoutShipping
{
    public const NONCE = 'mizzey_checkout_shipping';
    /** The session flag: the address changed after the delivery was chosen (reconfirm()). */
    public const RECONFIRM = 'mizzey_checkout_reconfirm';
    /** The session key of the order note until the order takes it. */
    public const NOTE = 'mizzey_checkout_note';
    public const NOTE_MAX = InputLengths::NOTE;
    /** Rate meta: the fee a free delivery replaced, shown struck. */
    public const WAS = 'mizzey_was';

    /** @var array{status:int,headers:array<string,string>,body:array<string,mixed>}|null The no-script answer, for the page. */
    public static ?array $answer = null;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 5);
        // After DeliveryEstimate (20), so the free delivery carries the estimate of the delivery it replaces.
        add_filter('woocommerce_package_rates', [self::class, 'freeReplaces'], 100, 1);
        // Before the guard (5), so a refused Place order keeps what was typed for the page that says why.
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'hold'], 1, 2);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'toOrder'], 10, 2);
        // Once the order is placed (card or cash on delivery, in place or without script), the note is the order's.
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'placed'], 10, 1);
    }

    /**
     * Free delivery is the cheapest delivery made free (C1 free_shipping_applied: "Standard delivery, Free, EGP 60
     * struck"): when WooCommerce's free shipping applies, it takes that delivery's name and estimate and that delivery
     * leaves the list, so the shopper can never pick the fee the rule waived.
     *
     * @param mixed $rates
     * @return mixed
     */
    public static function freeReplaces($rates)
    {
        if (! is_array($rates)) {
            return $rates;
        }
        $free = null;
        $cheapest = null;
        foreach ($rates as $id => $rate) {
            if (! $rate instanceof \WC_Shipping_Rate || 'local_pickup' === $rate->get_method_id()) {
                continue;
            }
            if ('free_shipping' === $rate->get_method_id()) {
                $free ??= $rate;
            } elseif (null === $cheapest || self::cost($rate) < self::cost($cheapest)) {
                $cheapest = $rate;
            }
        }
        if (null === $free || null === $cheapest || self::cost($cheapest) <= 0.0) {
            return $rates;
        }
        $free->set_label($cheapest->get_label());
        $free->add_meta_data(self::WAS, (string) self::cost($cheapest));
        $estimate = (string) ($cheapest->get_meta_data()[DeliveryEstimate::META] ?? '');
        if ('' !== $estimate) {
            $free->add_meta_data(DeliveryEstimate::META, $estimate);
        }
        // The free delivery takes the place of the delivery it replaces, so Standard stays first as drawn.
        $ordered = [];
        foreach ($rates as $id => $rate) {
            if ($rate === $cheapest) {
                $ordered[$free->get_id()] = $free;
            } elseif ($rate !== $free) {
                $ordered[$id] = $rate;
            }
        }

        return $ordered;
    }

    /**
     * What the step shows: 'waiting' (no governorate yet), 'none' (the zone has no method) or 'methods', with each
     * method's id, name, cost, struck fee, estimate and whether it is chosen, the free rule's sentence, and 'from': the
     * order total from which this zone delivers free, for the summary; null without a rule, or when a paid delivery is
     * chosen beside a free one.
     *
     * @return array{state:string,zone:string,methods:list<array{id:string,name:string,cost:float,was:?float,estimate:string,days:string,chosen:bool}>,free:string,from:?float}
     */
    public static function options(): array
    {
        $out = ['state' => 'waiting', 'zone' => '', 'methods' => [], 'free' => '', 'from' => null];
        $customer = function_exists('WC') ? WC()->customer : null;
        $cart = function_exists('WC') ? WC()->cart : null;
        if (! $customer instanceof \WC_Customer || ! $cart instanceof \WC_Cart || '' === (string) $customer->get_shipping_state() || '' === (string) $customer->get_shipping_address_1()) {
            return $out;
        }
        $state = (string) $customer->get_shipping_state();
        $out['zone'] = AddressDirectory::stateName($state);
        $package = self::package();
        $rates = array_filter((array) ($package['rates'] ?? []), static fn ($rate): bool => $rate instanceof \WC_Shipping_Rate);
        if ([] === $rates) {
            $out['state'] = 'none';
            return $out;
        }
        $out['state'] = 'methods';
        $chosen = (string) (((array) (WC()->session ? WC()->session->get('chosen_shipping_methods', []) : []))[0] ?? '');
        $from = self::freeFrom($package);
        $free = false;
        $cheapest = null;
        foreach ($rates as $rate) {
            $free = $free || '' !== (string) ($rate->get_meta_data()[self::WAS] ?? '') || 'free_shipping' === $rate->get_method_id();
            if (null === $cheapest || self::cost($rate) < self::cost($cheapest)) {
                $cheapest = $rate;
            }
        }
        foreach ($rates as $rate) {
            $was = (string) ($rate->get_meta_data()[self::WAS] ?? '');
            $out['methods'][] = [
                'id' => (string) $rate->get_id(),
                'name' => OrderWords::method((string) $rate->get_label()),
                'cost' => self::cost($rate),
                'was' => '' !== $was ? (float) $was : null,
                // The cheapest paid delivery says when it would be free, while the order is under the rule.
                'estimate' => self::estimate((string) ($rate->get_meta_data()[DeliveryEstimate::META] ?? ''), ! $free && $rate === $cheapest ? $from : null),
                // The delivery time as staff wrote it, for the done line ("Standard, estimated 2 to 4 days, free").
                'days' => (string) ($rate->get_meta_data()[DeliveryEstimate::META] ?? ''),
                'chosen' => (string) $rate->get_id() === $chosen,
            ];
        }
        if (! in_array(true, array_column($out['methods'], 'chosen'), true)) {
            $out['methods'][0]['chosen'] = true;
        }
        $paid = $out['methods'][(int) array_search(true, array_column($out['methods'], 'chosen'), true)]['cost'] > 0.0;
        $out['from'] = $free && $paid ? null : $from;
        if ($free) {
            $out['free'] = null !== $from
                /* translators: %s: the order total from which delivery is free, as in "EGP 1,000" */
                ? sprintf(__('Free shipping applies to this order: free delivery on orders over %s.', 'mizzey-site'), self::amount($from))
                : __('Free shipping applies to this order.', 'mizzey-site');
        }

        return $out;
    }

    /** The estimate line under a method's name, with the free rule on the cheapest while it does not apply yet. */
    public static function estimate(string $estimate, ?float $from): string
    {
        if ('' !== $estimate && null !== $from) {
            /* translators: 1: the delivery time staff wrote, as in "2 to 4 days"; 2: the order total from which delivery is free */
            return sprintf(__('Estimated %1$s, free on orders over %2$s', 'mizzey-site'), $estimate, self::amount($from));
        }
        if ('' !== $estimate) {
            /* translators: %s: the delivery time staff wrote, as in "2 to 4 days" */
            return sprintf(__('Estimated %s', 'mizzey-site'), $estimate);
        }

        /* translators: %s: the order total from which delivery is free, as in "EGP 1,000" */
        return null !== $from ? sprintf(__('Free on orders over %s', 'mizzey-site'), self::amount($from)) : '';
    }

    /** Whether a rate id is one WooCommerce offers this address now. */
    public static function offered(string $id): bool
    {
        return '' !== $id && isset(((array) (self::package()['rates'] ?? []))[$id]);
    }

    /** The Payment step may open: the address is complete and the chosen method is offered. */
    public static function ready(): bool
    {
        $session = function_exists('WC') ? WC()->session : null;
        $chosen = (string) (((array) ($session ? $session->get('chosen_shipping_methods', []) : []))[0] ?? '');

        return 'shipping' === CheckoutAddress::step() && self::offered($chosen) && ! ($session && $session->get(self::RECONFIRM));
    }

    /**
     * The address changed after a delivery was chosen: the delivery and the payment are confirmed again before Review.
     * WooCommerce picks a rate itself when it works out the cart again, so the flag, not the empty choice, holds it.
     */
    public static function reconfirm(): void
    {
        if (! function_exists('WC') || ! WC()->session) {
            return;
        }
        WC()->session->set(self::RECONFIRM, true);
        WC()->session->set('chosen_shipping_methods', null);
        WC()->session->set(CheckoutPayment::CHOSEN, null);
        WC()->session->set('chosen_payment_method', null);
    }

    public static function note(): string
    {
        return function_exists('WC') && WC()->session ? (string) WC()->session->get(self::NOTE, '') : '';
    }

    /** A note over its length that this request sent, for the page that says so: never kept, never on an order. */
    private static ?string $refused = null;

    /** What the note field shows: the refused note as it was typed, else the kept one. */
    public static function typed(): string
    {
        return self::$refused ?? wp_specialchars_decode(self::note(), ENT_QUOTES);
    }

    /**
     * Keeps the order note: without markup, trimmed; an empty one clears it. One over NOTE_MAX characters is not kept and
     * never cut: Place order refuses it by the same rule (CheckoutPayment::guard()), and the page drawn for that answer
     * still shows it (typed()).
     */
    public static function keep(string $raw): void
    {
        if (! function_exists('WC') || ! WC()->session) {
            return;
        }
        self::$refused = null;
        if (InputLengths::noteTooLong($raw)) {
            self::$refused = $raw;
            return;
        }
        $note = InputLengths::note($raw);
        WC()->session->set(self::NOTE, '' === $note ? null : $note);
    }

    /** The note Place order sent (customer_note), kept before anything can refuse the order. */
    public static function hold($order, $request = null): void
    {
        $sent = $request instanceof \WP_REST_Request ? $request->get_param('customer_note') : null;
        if (is_scalar($sent)) {
            self::keep((string) $sent);
        }
    }

    /**
     * The order takes the kept note, once: when Place order sent one, the kept (cleaned and capped) note replaces
     * WooCommerce's copy, even when empty; a checkout that sent none takes the kept note if it has none of its own.
     */
    public static function toOrder($order, $request = null): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }
        $note = self::note();
        if ($request instanceof \WP_REST_Request && is_scalar($request->get_param('customer_note'))) {
            $order->set_customer_note($note);
            return;
        }
        if ('' !== $note && '' === (string) $order->get_customer_note()) {
            $order->set_customer_note($note);
        }
    }

    /** The placed order holds the note now; the next checkout in this session starts without one. */
    public static function placed($order = null): void
    {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set(self::NOTE, null);
        }
    }

    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['_mizzey_shipping']) || ! function_exists('is_checkout') || ! is_checkout()) {
            return;
        }
        nocache_headers();
        $input = (array) wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification -- submit() verifies the nonce.
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $answer = self::submit($input);
            foreach ($answer['headers'] as $name => $value) {
                header($name . ': ' . $value);
            }
            wp_send_json($answer['body'], $answer['status']);
        }
        $url = self::noscript($input);
        if (null !== $url) {
            wp_safe_redirect($url, 303);
            exit;
        }
        status_header(self::$answer['status'] ?? 400);
    }

    /** The no-script post: the Payment step's address, or null with the answer kept for the page. */
    public static function noscript(array $input): ?string
    {
        self::$answer = self::submit($input);

        return 200 === self::$answer['status'] ? (string) self::$answer['body']['url'] : null;
    }

    /**
     * Continue to payment: the chosen method, checked against the rates for this address.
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
        if (! CheckoutAddress::sameOrigin() || ! wp_verify_nonce((string) ($input['_mizzey_shipping'] ?? ''), self::NONCE)) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        if ('shipping' !== CheckoutAddress::step()) {
            return self::refuse(400, __('Add your delivery address first.', 'mizzey-site'));
        }
        $rate = isset($input['rate']) && is_scalar($input['rate']) ? sanitize_text_field((string) $input['rate']) : '';
        if ([] === (array) (self::package()['rates'] ?? [])) {
            return self::refuse(400, __('We can’t deliver to this address yet.', 'mizzey-site'));
        }
        if (! self::offered($rate)) {
            return self::refuse(400, __('Choose a delivery option.', 'mizzey-site'));
        }
        WC()->session->set('chosen_shipping_methods', [0 => $rate]);
        WC()->session->set(self::RECONFIRM, null);

        return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => add_query_arg('step', 'payment', wc_get_checkout_url())]];
    }

    /** What a rate adds to the total, with its tax. */
    public static function cost(\WC_Shipping_Rate $rate): float
    {
        return (float) $rate->get_cost() + array_sum(array_map('floatval', (array) $rate->get_taxes()));
    }

    /** An amount as plain text, as the price display writes it ("EGP 1,000"). */
    public static function amount(float $amount): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
    }

    /** The first package, its rates worked out for the address on the checkout's customer. @return array<string,mixed> */
    private static function package(): array
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        if (! $cart instanceof \WC_Cart || ! $cart->needs_shipping()) {
            return [];
        }
        $packages = WC()->shipping()->get_packages();
        if ([] === $packages) {
            $cart->calculate_totals();
            $packages = WC()->shipping()->get_packages();
        }

        return (array) ($packages[0] ?? []);
    }

    /** The order total from which the address's zone delivers free, or null when it has no such rule. */
    private static function freeFrom(array $package): ?float
    {
        if ([] === $package) {
            return null;
        }
        $zone = \WC_Shipping_Zones::get_zone_matching_package($package);
        foreach ($zone->get_shipping_methods(true) as $method) {
            if ('free_shipping' === $method->id && in_array((string) $method->get_option('requires'), ['min_amount', 'either'], true) && (float) $method->get_option('min_amount') > 0) {
                return (float) $method->get_option('min_amount');
            }
        }

        return null;
    }

    /** @return array{status:int,headers:array<string,string>,body:array<string,mixed>} */
    private static function refuse(int $status, string $message, array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => ['ok' => false, 'message' => $message]];
    }
}
