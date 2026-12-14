<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * An account's public name never shows its email address (review of 13 December 2026, R2). An account made with no
 * first name gets WordPress's display name from the email's part before the @ (wc_create_new_customer_username and
 * wp_insert_user), and reviews, the header and the checkout would show it.
 *
 * - When names are saved (Complete your profile, Profile, the checkout), a display name that still equals the login or
 *   is part of the email follows the saved name.
 * - Until then, greeting() gives no name, so the header and tab bar show the plain account label, and author() gives
 *   "Mizzey customer" for a review.
 *
 * Register ids: AUTH-02, REV-01. See specs/068-email-code-sign-in.
 */
final class DisplayName
{
    public static function register(): void
    {
        // Edit account: WooCommerce has saved the customer, display name included, when this runs.
        add_action('woocommerce_save_account_details', [self::class, 'follow'], 20, 1);
        // The checkout: the customer is saved before the order is processed.
        add_action('woocommerce_checkout_order_processed', [self::class, 'followOrder'], 20, 3);
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'followOrder'], 20, 1);
    }

    /**
     * Whether a display name is empty, the login, the whole email or the whole part before the @ (any case). A name
     * the shopper chose ("Nour", "Nour Hassan") is never a leak, even when the email holds it.
     */
    public static function leaks(string $display, \WP_User $user): bool
    {
        $display = mb_strtolower(trim($display));
        $email   = mb_strtolower(trim((string) $user->user_email));
        $at      = strrpos($email, '@');
        return '' === $display
            || mb_strtolower(trim((string) $user->user_login)) === $display
            || $email === $display
            || (false !== $at && substr($email, 0, $at) === $display);
    }

    /** Sets the display name to the saved first and last name when it still leaks the login or the email. */
    public static function follow(mixed $userId): void
    {
        $user = get_userdata((int) $userId);
        if (! $user instanceof \WP_User) {
            return;
        }
        $name = trim(trim((string) $user->first_name) . ' ' . trim((string) $user->last_name));
        if ('' === $name || ! self::leaks((string) $user->display_name, $user)) {
            return;
        }
        // Through the customer object, so a later WC_Customer::save() in the same request keeps it.
        $customer = new \WC_Customer($user->ID);
        $customer->set_display_name($name);
        $customer->save();
        clean_user_cache($user->ID);
    }

    /** The checkout's hooks give an order id or an order. */
    public static function followOrder(mixed $order): void
    {
        $order = is_numeric($order) ? wc_get_order((int) $order) : $order;
        if ($order instanceof \WC_Order && $order->get_customer_id() > 0) {
            self::follow($order->get_customer_id());
        }
    }

    /** The name the header and tab bar greet with: the first name, a display name that is not the email, or ''. */
    public static function greeting(\WP_User $user): string
    {
        $first = trim((string) $user->first_name);
        if ('' !== $first) {
            return $first;
        }
        $display = trim((string) $user->display_name);
        return self::leaks($display, $user) ? '' : $display;
    }

    /** The name a review is published under: the display name unless it shows the email, else "Mizzey customer". */
    public static function author(\WP_User $user): string
    {
        $display = trim((string) $user->display_name);
        if (! self::leaks($display, $user)) {
            return $display;
        }
        $name = trim(trim((string) $user->first_name) . ' ' . trim((string) $user->last_name));
        return '' !== $name ? $name : self::placeholder();
    }

    /** The one name shown for an account with no name, worded when it is shown, in the page's language. */
    public static function placeholder(): string
    {
        return __('Mizzey customer', 'mizzey-site');
    }
}
