<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use WP_REST_Request;

/**
 * How often one network address may use the store (spec 070, slice 4, FR-005 and FR-006): the limits themselves, who
 * is never counted, and the REST doors. The numbers are owner defaults (`client_confirmed: false`), each a setting on
 * the Limits screen.
 *
 * Every other door calls `attempt()` where the action is handled: the cart's AJAX, form and link doors in CartLimits,
 * every way an order is placed or paid in CheckoutPayment, order tracking in TrackOrder, reviews in ReviewEligibility, and
 * the pages in CatalogueLimit. The search suggestions keep their own limit (specs/058) and are not counted here.
 *
 * Never counted: WP-CLI, cron, signed-in staff, and every route not named here, so the callbacks of the courier, the
 * payment gateway and the ERP are untouched. An address that is not a visitor's own is not counted either (FR-000).
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 4.
 */
final class RequestLimits
{
    public const CART      = 'cart_changes';
    public const CHECKOUT  = 'checkout_submissions';
    public const STORE_API = 'store_api';
    public const TRACKING  = 'order_tracking';
    public const REVIEWS   = 'review_submissions';
    public const WISHLIST  = 'wishlist_writes';
    public const CATALOGUE = 'catalogue_views';

    public static function register(): void
    {
        // Before CartLimits (10), so a refused request is not charged to the cart's session window too.
        add_filter('rest_pre_dispatch', [self::class, 'rest'], 9, 3);
    }

    /** @return array<string,Limit> */
    public static function limits(): array
    {
        $limits = [
            new Limit(self::CART, Limit::ADDRESS, 60, 60, __('Cart changes from one network address', 'mizzey-site'), '', true),
            new Limit(self::CHECKOUT, Limit::ADDRESS, 10, 60, __('Orders placed or paid from one network address', 'mizzey-site'), '', true),
            new Limit(self::STORE_API, Limit::ADDRESS, 120, 60, __('Store API requests from one network address', 'mizzey-site'), '', true),
            new Limit(self::TRACKING, Limit::ADDRESS, 10, 900, __('Order tracking lookups from one network address', 'mizzey-site')),
            new Limit(self::REVIEWS, Limit::ADDRESS, 5, 3600, __('Reviews sent from one network address', 'mizzey-site')),
            new Limit(self::WISHLIST, Limit::ADDRESS, 60, 60, __('Wishlist changes from one network address', 'mizzey-site'), '', true),
            new Limit(self::CATALOGUE, Limit::ADDRESS, 300, 60, __('Product, category and search views from one network address', 'mizzey-site'), '', true),
        ];

        return array_combine(array_map(static fn (Limit $limit): string => $limit->name, $limits), $limits);
    }

    /** Counts this request against a limit, unless the request is one that is never counted. */
    public static function attempt(string $name): LimitVerdict
    {
        return self::exempt() ? LimitVerdict::serve(false) : Limiter::attempt($name);
    }

    /**
     * WP-CLI, cron and signed-in staff are never counted; $inside is a request the site makes to itself. The filter is
     * the scenarios' way in: they run under WP-CLI.
     */
    public static function exempt(bool $inside = false): bool
    {
        $exempt = $inside || (defined('WP_CLI') && WP_CLI) || wp_doing_cron()
            || (is_user_logged_in() && StaffActivityLog::isStaff(wp_get_current_user()));

        return (bool) apply_filters('mizzey_request_exempt', $exempt);
    }

    /**
     * The limits a REST request counts to. The envelope of a batch counts to none: WordPress sends each request in it
     * through `rest_pre_dispatch` again, so each is counted, and refused, on its own.
     *
     * @return list<string>
     */
    public static function doors(string $method, string $route, bool $visitor): array
    {
        $method = strtoupper($method);
        if ($method === 'OPTIONS') {
            return [];
        }
        $reads = in_array($method, ['GET', 'HEAD'], true);
        $doors = [];
        if (preg_match('~^/wc/store(?:/|$)~i', $route) === 1 && preg_match('~^/wc/store(?:/v1)?/batch/?$~i', $route) !== 1) {
            $doors[] = self::STORE_API;
        }
        if ($reads && $visitor && preg_match('~^/(?:wc/store(?:/v1)?/products|wp/v2/(?:product|product_cat|product_tag|product_brand|search))(?:/|$)~i', $route) === 1) {
            $doors[] = self::CATALOGUE;
        }
        if (! $reads && preg_match('~^/mizzey/v1/wishlist(?:/|$)~i', $route) === 1) {
            $doors[] = self::WISHLIST;
        }

        return $doors;
    }

    /**
     * @param mixed $response
     * @param mixed $server
     * @param mixed $request
     * @return mixed
     */
    public static function rest($response, $server, $request)
    {
        if ($response !== null || ! $request instanceof WP_REST_Request) {
            return $response;
        }
        $doors = self::doors($request->get_method(), $request->get_route(), ! is_user_logged_in());
        if ($doors === [] || self::exempt(! defined('REST_REQUEST') || ! REST_REQUEST)) {
            return $response;
        }
        foreach ($doors as $name) {
            $verdict = Limiter::attempt($name);
            if (! $verdict->allowed) {
                return TooManyRequests::response($verdict);
            }
        }

        return $response;
    }
}
