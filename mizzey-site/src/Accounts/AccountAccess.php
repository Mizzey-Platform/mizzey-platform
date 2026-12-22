<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\Security\StaffActivityLog;

defined('ABSPATH') || exit;

/**
 * Who may see which page of the account, and where a visitor returns after signing in (specs/068 slice 3,
 * sy-sign-in-required and not_permitted). The theme only prints the screens these answers choose.
 *
 * - protectedPage(): the page of the account a signed-out visitor asked for (Orders, an order, Addresses...), to come
 *   back to after signing in; empty on the card's own pages;
 * - returnTo(): the return address the card was opened with, checked to be on this site; empty otherwise. WooCommerce
 *   checks it again (wp_validate_redirect) when it redirects after a sign-in or a registration;
 * - mayViewOrder(): whether the signed-in shopper may open an order (WooCommerce's own `view_order` capability). Another
 *   account's order and one that does not exist get the same answer;
 * - logoutUrl() and afterSignOut(): a customer signs out through the store's own address, never the staff sign-in page's,
 *   and lands on the home page in their language (specs/069, FR-013).
 *
 * Register ids: AUTH-01. See specs/068-email-code-sign-in.
 */
final class AccountAccess
{
    /** The account endpoints that are the card's own pages, not pages that need sign-in. */
    private const OPEN = ['', 'lost-password', 'customer-logout'];

    public static function register(): void
    {
        // After CoreX (20), which writes the staff sign-in address into every sign-out link.
        add_filter('logout_url', [self::class, 'logoutUrl'], 30);
        add_filter('woocommerce_logout_default_redirect_url', [self::class, 'afterSignOut']);
    }

    /**
     * WordPress signs out on its sign-in page, whose address is private to staff: a customer's link is My Account's.
     *
     * @param mixed $url
     * @return mixed
     */
    public static function logoutUrl($url)
    {
        $user = wp_get_current_user();
        if ($user->ID <= 0 || StaffActivityLog::isStaff($user) || ! function_exists('wc_get_account_endpoint_url')) {
            return $url;
        }

        return wc_get_account_endpoint_url('customer-logout');
    }

    public static function afterSignOut(): string
    {
        return (string) apply_filters('wpml_home_url', home_url('/'));
    }

    public static function protectedPage(): string
    {
        if (is_user_logged_in() || ! function_exists('WC') || ! WC()->query instanceof \WC_Query) {
            return '';
        }
        $endpoint = (string) WC()->query->get_current_endpoint();
        if (in_array($endpoint, self::OPEN, true)) {
            return '';
        }
        return (string) wc_get_endpoint_url($endpoint, (string) get_query_var($endpoint), wc_get_page_permalink('myaccount'));
    }

    public static function returnTo(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- an address checked below; WooCommerce checks it again when it redirects.
        $asked = isset($_GET['redirect_to']) && is_string($_GET['redirect_to']) ? esc_url_raw(wp_unslash($_GET['redirect_to'])) : '';
        return '' === $asked ? '' : (string) wp_validate_redirect($asked, '');
    }

    /** @param int|string $orderId */
    public static function mayViewOrder($orderId): bool
    {
        $id = absint($orderId);
        return $id > 0 && false !== wc_get_order($id) && current_user_can('view_order', $id);
    }
}
