<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Search\ProductSearch;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;
use Throwable;

/**
 * What the designed suggestion panel shows of each suggested product beside specs/058's answer: its price as the store
 * prints it ("EGP 5,099", in Arabic "5,099 ج.م"), through WooCommerce's own price formatting and CurrencyFormat, so the
 * panel never formats a price itself (spec 066, slice 8).
 *
 * `GET mizzey/v1/search/suggest` is specs/058's route, unchanged: this adds `priceText` to each product of its answer.
 *
 * And how often it is asked: the store's own counter (Security\WindowCounter) under a keyed hash of the visitor's
 * network address (Signups\SignupService::network), a count and the end of its minute, nothing else. The panel waits
 * 200 ms between questions, so one typist asks 300 a minute at most; the limit is twice that, since many phones share
 * one address. Past it the answer is an empty list, never an error.
 *
 * Register ids: SRCH-03. See specs/066-stage-2-shop-front, slice 8.
 */
final class SearchSuggestions
{
    public const ROUTE = '/mizzey/v1/search/suggest';

    /** The questions one network address may ask in one window, and the window's seconds. */
    public const PER_WINDOW = 600;
    public const WINDOW     = MINUTE_IN_SECONDS;
    /** Seconds a question waits for its counter's lock before it gets the empty answer. */
    private const LOCK_WAIT = 2;

    public static function register(): void
    {
        add_filter('rest_dispatch_request', [self::class, 'limit'], 10, 3);
        add_filter('rest_post_dispatch', [self::class, 'prices'], 20, 3);
    }

    /**
     * @param mixed $response
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public static function prices($response, $server, $request)
    {
        if (! $request instanceof \WP_REST_Request || ! $response instanceof \WP_REST_Response || self::ROUTE !== $request->get_route() || 200 !== $response->get_status()) {
            return $response;
        }
        $data = $response->get_data();
        if (! is_array($data) || ! isset($data['products']) || ! is_array($data['products'])) {
            return $response;
        }
        foreach ($data['products'] as $i => $product) {
            // With no price set there is none to show (WooCommerce answers 0 for it).
            $found  = is_array($product) && isset($product['id']) ? wc_get_product((int) $product['id']) : null;
            $priced = $found instanceof \WC_Product && $found->get_price() !== '';
            $data['products'][$i]['price']     = $priced ? ($product['price'] ?? '') : '';
            $data['products'][$i]['priceText'] = $priced && isset($product['price']) && is_numeric($product['price'])
                ? self::text(wc_price((float) $product['price']))
                : '';
        }
        $response->set_data($data);

        return $response;
    }

    /**
     * The empty answer, in place of the route's own, for a visitor past the limit.
     *
     * @param mixed $result
     * @param mixed $request
     * @param mixed $route
     * @return mixed
     */
    public static function limit($result, $request, $route)
    {
        if (null !== $result || self::ROUTE !== $route || ! $request instanceof \WP_REST_Request || self::allowed(self::address())) {
            return $result;
        }

        return new \WP_REST_Response(ProductSearch::suggestNothing((string) $request->get_param('q')));
    }

    /** The name of an address's counter: a keyed hash, from which the address is not read back. */
    public static function counter(string $address): string
    {
        return 'mizzey_suggest_' . substr(wp_hash('address|' . SignupService::network($address)), 0, 32);
    }

    /** Counts a question, and whether it is within the limit; one past it is not counted. */
    private static function allowed(string $address): bool
    {
        if ('' === $address) {
            return true; // No visitor's address: not a request over the network.
        }
        global $wpdb;
        $key = self::counter($address);
        // WindowCounter asks its callers for a lock; one per address, so no visitor waits for another.
        $lock = substr($key . '_' . $wpdb->prefix, 0, 64);
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, self::LOCK_WAIT)) !== '1') { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return false;
        }
        try {
            $now = time();
            if (WindowCounter::read($key, $now, self::WINDOW)['count'] >= self::PER_WINDOW) {
                return false;
            }
            WindowCounter::raise($key, $now, self::WINDOW);

            return true;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** The visitor's network address as CoreX's ClientAddress resolves it, as the store's other limits read it. */
    private static function address(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // Fall through to the connection address.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return false === $address ? '' : (string) $address;
    }

    /** A price's printed form as plain text, its non-breaking spaces kept. */
    public static function text(string $price): string
    {
        return trim(html_entity_decode(wp_strip_all_tags($price), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
