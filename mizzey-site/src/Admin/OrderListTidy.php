<?php
/**
 * A tidier orders list (ADM-159, specs/084-orders-admin-tidy, slice 2).
 *
 * The courier's Customer Info and Delivered at columns repeat what the list already shows, and WooCommerce's Origin is
 * for reports, so they start hidden on the orders list. This goes through WordPress's own default for Screen Options: a member of staff who has saved a
 * choice there keeps it, and each can show the two columns again from Screen Options. A status cut short in the
 * Status column shows its full name as a tip. WooCommerce's four columns that ours replace start hidden the same way
 * (specs/094-admin-look-and-orders). The one-row layout of the list's filters lives in
 * assets/admin-plugin-styles.css, printed by PluginAdminStyles.
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

defined('ABSPATH') || exit;

final class OrderListTidy
{
    /** The orders list screen when WooCommerce keeps orders in its own tables. */
    public const SCREEN = 'woocommerce_page_wc-orders';

    /** Hidden until a member of staff shows them: the courier's two, and where a visitor came from (WooCommerce's Origin). */
    public const HIDDEN = ['bosta_delivery_date', 'bosta_customer_info', 'origin'];

    /** WooCommerce's four, which our own columns replace (OrderListColumns). */
    public const WOOCOMMERCE = ['order_number', 'order_date', 'order_status', 'order_total'];

    public static function register(): void
    {
        // After WooCommerce (10), which hides its own address and actions columns on the same screen.
        add_filter('default_hidden_columns', [self::class, 'hidden'], 20, 2);
        add_filter('woocommerce_get_order_status_labels', [self::class, 'labels'], 10, 2);
    }

    /**
     * The tip on a status mark in the Status column. WooCommerce gives one only to its own statuses, so a longer status
     * of ours, cut short in the column, gets its full name as the tip. WooCommerce's own tips stay.
     *
     * @param mixed $labels
     * @param mixed $order
     * @return mixed
     */
    public static function labels($labels, $order)
    {
        if (!is_array($labels) || !$order instanceof \WC_Order) {
            return $labels;
        }
        $status = (string) $order->get_status();
        if ($status === '') {
            return $labels;
        }
        $name = (string) wc_get_order_status_name($status);
        if (empty($labels[$status])) {
            $labels[$status] = $name;
        } elseif (stripos((string) $labels[$status], $name) !== 0) {
            // The mark can be cut, so its tip starts with the full name before WooCommerce's own words.
            $labels[$status] = $name . ': ' . $labels[$status];
        }
        return $labels;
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
        return array_values(array_unique(array_merge($hidden, self::HIDDEN, self::WOOCOMMERCE)));
    }
}
