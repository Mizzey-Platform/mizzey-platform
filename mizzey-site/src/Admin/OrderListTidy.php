<?php
/**
 * A tidier orders list (ADM-159, specs/084-orders-admin-tidy, slice 2).
 *
 * The courier's Customer Info and Delivered at columns repeat what the list already shows, so they start hidden on
 * the orders list. This goes through WordPress's own default for Screen Options: a member of staff who has saved a
 * choice there keeps it, and each can show the two columns again from Screen Options. The one-row layout of the
 * list's filters lives in assets/admin-plugin-styles.css, printed by PluginAdminStyles.
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

defined('ABSPATH') || exit;

final class OrderListTidy
{
    /** The orders list screen when WooCommerce keeps orders in its own tables. */
    public const SCREEN = 'woocommerce_page_wc-orders';

    /** The courier's columns hidden until a member of staff shows them. */
    public const HIDDEN = ['bosta_delivery_date', 'bosta_customer_info'];

    public static function register(): void
    {
        // After WooCommerce (10), which hides its own address and actions columns on the same screen.
        add_filter('default_hidden_columns', [self::class, 'hidden'], 20, 2);
    }

    /**
     * @param array<int, string> $hidden
     * @param mixed              $screen
     * @return array<int, string>
     */
    public static function hidden($hidden, $screen): array
    {
        $hidden = is_array($hidden) ? $hidden : [];
        if (!is_object($screen) || !isset($screen->id) || $screen->id !== self::SCREEN) {
            return $hidden;
        }
        return array_values(array_unique(array_merge($hidden, self::HIDDEN)));
    }
}
