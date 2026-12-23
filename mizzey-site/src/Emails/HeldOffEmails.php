<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * WooCommerce's customer emails this store does not use, kept off here and not in a setting, so an update of
 * WooCommerce or a saved screen cannot switch one on in WooCommerce's own look: the cancelled order (a paid order's
 * customer gets the refund email, a cash order's the store's own), the two of the till, which the store does not have,
 * and the address check (the store confirms an address with its code). Off means switched off and sent to no one: the
 * till's do not read their switch.
 *
 * Register ids: NOTF-08, AUTH-05. See specs/077-emails-invoice-as-drawn, slice 6 (S6-8).
 */
final class HeldOffEmails
{
    public const IDS = ['customer_cancelled_order', 'customer_pos_completed_order', 'customer_pos_refunded_order', 'customer_verify_email'];

    public static function register(): void
    {
        foreach (self::IDS as $id) {
            add_filter('woocommerce_email_enabled_' . $id, static fn (): bool => false, PHP_INT_MAX);
            add_filter('woocommerce_email_recipient_' . $id, static fn (): string => '', PHP_INT_MAX);
        }
    }
}
