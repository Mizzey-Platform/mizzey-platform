<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The order screen's part of the order limits (spec 070, FR-008 and FR-009): when the order's customer is refused cash
 * on delivery, or stopped after too many cancellations, staff see it under the billing address and clear it with a box,
 * saved with the order. The clearing is noted on the order with who and when.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 5.
 */
final class OrderLimitsPanel
{
    public const NONCE = 'mizzey_order_limits';
    public const COD = 'mizzey_allow_cod';
    public const CANCELLATIONS = 'mizzey_allow_orders';

    public static function register(): void
    {
        add_action('woocommerce_admin_order_data_after_billing_address', [self::class, 'panel'], 40, 1);
        add_action('woocommerce_process_shop_order_meta', [self::class, 'save'], 0, 1);
    }

    /** @param mixed $order */
    public static function panel($order): void
    {
        if (! $order instanceof \WC_Order || ! current_user_can('edit_shop_orders')) {
            return;
        }
        $rows = [];
        if (OrderLimits::codRefused((string) $order->get_billing_phone())) {
            $rows[self::COD] = [__('Cash on delivery is off for this phone after failed deliveries.', 'mizzey-site'), __('Allow cash on delivery again', 'mizzey-site')];
        }
        if (self::stopped($order)) {
            $rows[self::CANCELLATIONS] = [__('New orders from this customer are stopped after too many cancellations.', 'mizzey-site'), __('Allow new orders again', 'mizzey-site')];
        }
        if ([] === $rows) {
            return;
        }
        wp_nonce_field(self::NONCE, self::NONCE . '_nonce');
        foreach ($rows as $name => [$state, $action]) {
            printf(
                '<p class="form-field form-field-wide"><strong>%s</strong></p><p class="form-field form-field-wide"><label><input type="checkbox" name="%s" value="1" /> %s</label></p>',
                esc_html($state),
                esc_attr($name),
                esc_html($action)
            );
        }
    }

    /** @param mixed $orderId */
    public static function save($orderId): void
    {
        $nonce = isset($_POST[self::NONCE . '_nonce']) ? sanitize_text_field(wp_unslash($_POST[self::NONCE . '_nonce'])) : '';
        if ('' === $nonce || ! wp_verify_nonce($nonce, self::NONCE) || ! current_user_can('edit_shop_orders')) {
            return;
        }
        $order = wc_get_order($orderId);
        if (! $order instanceof \WC_Order) {
            return;
        }
        if (! empty($_POST[self::COD]) && OrderLimits::codRefused((string) $order->get_billing_phone())) {
            OrderLimits::clearCod((string) $order->get_billing_phone());
            /* translators: 1: the staff member's user name, 2: date and time. */
            self::note($order, __('Cash on delivery allowed again for this phone by %1$s on %2$s.', 'mizzey-site'));
        }
        if (! empty($_POST[self::CANCELLATIONS]) && self::stopped($order)) {
            OrderLimits::clearCancellations(OrderLimits::who($order));
            /* translators: 1: the staff member's user name, 2: date and time. */
            self::note($order, __('New orders allowed again for this customer by %1$s on %2$s.', 'mizzey-site'));
        }
    }

    private static function stopped(\WC_Order $order): bool
    {
        foreach (OrderLimits::who($order) as $kind => $identity) {
            if (OrderLimits::blockedUntil(OrderLimits::CANCEL_LIMITS[$kind], $identity) > 0) {
                return true;
            }
        }

        return false;
    }

    private static function note(\WC_Order $order, string $text): void
    {
        $order->add_order_note(sprintf($text, wp_get_current_user()->user_login, wp_date(get_option('date_format') . ' ' . get_option('time_format'))), 0, false);
    }
}
