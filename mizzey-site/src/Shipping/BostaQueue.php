<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Shipping;

defined('ABSPATH') || exit;

/**
 * Placing an order never waits on Bosta (the owner's ruling of 14 December 2026): the official Bosta plugin's courier
 * calls on the order path run after the shopper's request, as Action Scheduler actions. The plugin itself is not
 * changed; its callbacks are taken off its hooks and run from the queue instead.
 *
 * - **The order sync.** The plugin fires `bosta_auto_sync_order` inside checkout, the Store API checkout, an order
 *   made by staff and every change to processing (a gateway's callback included), and syncs at once (its own
 *   queued call is commented out). Here the sync is queued; a try the courier did not answer is tried again after 5
 *   and 30 minutes, and a final failure, or an order Bosta refuses, leaves a private note for staff. The order, its
 *   status and its payment are never touched.
 * - **The consignee ranking.** Asked on every new order and every order save; queued instead, never for a checkout
 *   draft, and on a save only when the plugin would ask (no ranking yet, or the phone changed).
 * - **The district list.** The plugin's `woocommerce_states` filter and its footer script ask the courier whenever its
 *   one-day cached copy (`bosta_zoning`) is cold, on every page and on Place order. While cold they are skipped, so
 *   the store's own address list stands (`AddressDirectory::states()`), and one queued action refreshes the copy.
 *
 * Without the plugin, or without Action Scheduler, nothing is taken over.
 *
 * Register ids: SHIP-08, INT-16, CHK-10. See specs/080-checkout-never-waits-bosta.
 */
final class BostaQueue
{
    public const SYNC    = 'mizzey_bosta_sync';
    public const RANKING = 'mizzey_bosta_ranking';
    public const WARM    = 'mizzey_bosta_zoning_warm';
    public const GROUP   = 'mizzey';

    /** The plugin's cached copy of the courier's district list. */
    public const ZONING = 'bosta_zoning';
    /** Set while a warm-up is waiting, so a cold list queues one action, not one a page. */
    private const WARM_WAIT = 'mizzey_bosta_zoning_wait';

    /** Seconds before each further try: the second try after 5 minutes, the third after 30. */
    public const RETRY_AFTER = [1 => 5 * MINUTE_IN_SECONDS, 2 => 30 * MINUTE_IN_SECONDS];
    /** What the plugin answers when the courier did not answer, or answered nothing it could read. */
    private const RETRYABLE = ['API_REQUEST_FAILED', 'INVALID_RESPONSE', 'EXCEPTION'];

    /** The longest a queued job waits on one courier call; the plugin's own 300 s would hold a queue runner. */
    public const TIMEOUT = 15;

    private const RANKED_ON = ['woocommerce_checkout_order_processed', 'woocommerce_store_api_checkout_order_processed', 'woocommerce_new_order'];

    public static function register(): void
    {
        add_action('init', [self::class, 'takeOver'], 20);
        add_action(self::SYNC, [self::class, 'sync'], 10, 2);
        add_action(self::RANKING, [self::class, 'ranking'], 10, 2);
        add_action(self::WARM, [self::class, 'warm']);
    }

    /** After the plugin has hooked itself (it does so on `init` at 10, or as it loads). */
    public static function takeOver(): void
    {
        if (! function_exists('as_enqueue_async_action')) {
            return;
        }
        if (class_exists('Bosta_Auto_Sync') && remove_action('bosta_auto_sync_order', ['Bosta_Auto_Sync', 'sync_order'])) {
            add_action('bosta_auto_sync_order', [self::class, 'queueSync'], 10, 1);
        }
        if (class_exists('Bosta_Consignee_Ranking')) {
            foreach (self::RANKED_ON as $hook) {
                if (remove_action($hook, ['Bosta_Consignee_Ranking', 'fetch_consignee_ranking'], 20)) {
                    add_action($hook, [self::class, 'queueRanking'], 20, 1);
                }
            }
            if (remove_action('woocommerce_update_order', ['Bosta_Consignee_Ranking', 'handle_order_update'], 20)) {
                add_action('woocommerce_update_order', [self::class, 'queueRankingUpdate'], 20, 1);
            }
        }
        if (function_exists('bosta_custom_woocommerce_states') && remove_filter('woocommerce_states', 'bosta_custom_woocommerce_states')) {
            add_filter('woocommerce_states', [self::class, 'states'], 10, 1);
        }
        if (function_exists('bosta_enqueue_dynamic_area_dropdown_script') && remove_action('wp_footer', 'bosta_enqueue_dynamic_area_dropdown_script')) {
            add_action('wp_footer', [self::class, 'footer']);
        }
    }

    /** @param mixed $orderId what the plugin passes to `bosta_auto_sync_order` */
    public static function queueSync($orderId): void
    {
        $id = self::id($orderId);
        if ($id > 0) {
            self::enqueue(self::SYNC, [$id, 1]);
        }
    }

    /**
     * One try at sending the order to Bosta, through the plugin's own sync.
     *
     * @param mixed $orderId
     * @param mixed $attempt
     */
    public static function sync($orderId, $attempt = 1): void
    {
        $order   = wc_get_order((int) $orderId);
        $attempt = max(1, (int) $attempt);
        // The plugin syncs only orders in these states; one cancelled or refunded since is left alone.
        if (! $order instanceof \WC_Order || ! $order->has_status(['processing', 'completed']) || ! class_exists('Bosta_Auto_Sync')) {
            return;
        }
        try {
            $result = self::courier(static fn () => \Bosta_Auto_Sync::sync_order($order->get_id()));
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error_code' => 'EXCEPTION', 'error_message' => $e->getMessage()];
        }
        if (is_array($result) && ! empty($result['success'])) {
            return;
        }
        $code    = is_array($result) ? (string) ($result['error_code'] ?? '') : 'EXCEPTION';
        $message = is_array($result) ? (string) ($result['error_message'] ?? $result['message'] ?? '') : '';
        wc_get_logger()->warning(sprintf('order %d not sent to Bosta (try %d): %s %s', $order->get_id(), $attempt, $code, $message), ['source' => 'mizzey-bosta']);
        if (in_array($code, self::RETRYABLE, true) && isset(self::RETRY_AFTER[$attempt])) {
            as_schedule_single_action(time() + self::RETRY_AFTER[$attempt], self::SYNC, [$order->get_id(), $attempt + 1], self::GROUP);

            return;
        }
        $order->add_order_note(sprintf(
            /* translators: 1: how many times the store tried, 2: Bosta's answer */
            __('Not sent to Bosta after %1$d tries: %2$s. The order stands; send it to Bosta from the orders list once this is fixed.', 'mizzey-site'),
            $attempt,
            $message !== '' ? $message : $code
        ), 0, false);
    }

    /** @param mixed $orderId an id, or the order (the Store API passes the order) */
    public static function queueRanking($orderId): void
    {
        $order = wc_get_order(is_object($orderId) ? $orderId : self::id($orderId));
        if ($order instanceof \WC_Order && ! self::draft($order) && (string) $order->get_billing_phone() !== '' && empty($order->get_meta('bosta_consignee_ranking', true))) {
            self::enqueue(self::RANKING, [$order->get_id(), 'new']);
        }
    }

    /**
     * On an order save: queued only when the plugin would ask the courier (no ranking yet, or the phone changed),
     * so a save does not add a queued action.
     *
     * @param mixed $orderId
     */
    public static function queueRankingUpdate($orderId): void
    {
        $order = wc_get_order(self::id($orderId));
        if (! $order instanceof \WC_Order || self::draft($order) || (string) $order->get_billing_phone() === '') {
            return;
        }
        $ranking = $order->get_meta('bosta_consignee_ranking', true);
        if (empty($ranking)) {
            self::enqueue(self::RANKING, [$order->get_id(), 'new']);

            return;
        }
        $code  = (string) \Bosta_Consignee_Ranking::get_default_country_code();
        $now   = \Bosta_Consignee_Ranking::clean_phone_number($order->get_billing_phone(), $code);
        $known = \Bosta_Consignee_Ranking::clean_phone_number(is_array($ranking) ? (string) ($ranking['consigneePhone'] ?? '') : '', $code);
        if ($now !== $known) {
            self::enqueue(self::RANKING, [$order->get_id(), 'update']);
        }
    }

    /**
     * @param mixed $orderId
     * @param mixed $mode 'new' (ask when none is stored) or 'update' (the phone changed)
     */
    public static function ranking($orderId, $mode = 'new'): void
    {
        if (! class_exists('Bosta_Consignee_Ranking')) {
            return;
        }
        try {
            self::courier(static fn () => $mode === 'update'
                ? \Bosta_Consignee_Ranking::handle_order_update((int) $orderId)
                : \Bosta_Consignee_Ranking::fetch_consignee_ranking((int) $orderId));
        } catch (\Throwable $e) {
            wc_get_logger()->warning(sprintf('Bosta ranking for order %d failed: %s', (int) $orderId, $e->getMessage()), ['source' => 'mizzey-bosta']);
        }
    }

    /**
     * The plugin's governorate names while its copy of the courier's list is warm; while cold, the list as the store
     * holds it (the store's own address list fills it at priority 20), and the copy is refreshed after the request.
     *
     * @param mixed $states
     * @return mixed
     */
    public static function states($states)
    {
        if (self::warmed()) {
            return bosta_custom_woocommerce_states($states);
        }
        self::queueWarm();

        return $states;
    }

    public static function footer(): void
    {
        if (self::warmed()) {
            bosta_enqueue_dynamic_area_dropdown_script();

            return;
        }
        self::queueWarm();
    }

    /** Asks the courier for its list, after the request; the plugin caches the answer for a day. */
    public static function warm(): void
    {
        if (function_exists('bosta_get_zoning')) {
            self::courier(static fn () => bosta_get_zoning());
        }
    }

    /**
     * Runs one queued courier call with Bosta's requests capped at TIMEOUT seconds; the cap goes when the call ends,
     * even one that throws, so no other request in the same process is touched.
     */
    private static function courier(callable $call): mixed
    {
        add_filter('http_request_args', [self::class, 'capTimeout'], PHP_INT_MAX, 2);
        try {
            return $call();
        } finally {
            remove_filter('http_request_args', [self::class, 'capTimeout'], PHP_INT_MAX);
        }
    }

    /**
     * @param mixed $args
     * @param mixed $url
     * @return mixed
     */
    public static function capTimeout($args, $url)
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if (is_array($args) && ($host === 'bosta.co' || str_ends_with($host, '.bosta.co'))) {
            $args['timeout'] = min((float) ($args['timeout'] ?? self::TIMEOUT), self::TIMEOUT);
        }

        return $args;
    }

    private static function warmed(): bool
    {
        $zoning = get_transient(self::ZONING);

        return is_array($zoning) && $zoning !== [];
    }

    private static function queueWarm(): void
    {
        if (get_transient(self::WARM_WAIT)) {
            return;
        }
        set_transient(self::WARM_WAIT, 1, 15 * MINUTE_IN_SECONDS);
        self::enqueue(self::WARM, []);
    }

    /** @param array<int,mixed> $args */
    private static function enqueue(string $hook, array $args): void
    {
        if (function_exists('as_has_scheduled_action') && as_has_scheduled_action($hook, $args, self::GROUP)) {
            return;
        }
        as_enqueue_async_action($hook, $args, self::GROUP);
    }

    private static function draft(\WC_Order $order): bool
    {
        return $order->get_status() === 'checkout-draft';
    }

    private static function id(mixed $order): int
    {
        return is_object($order) && method_exists($order, 'get_id') ? (int) $order->get_id() : (int) $order;
    }
}
