<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Security\SecurityAlerts;
use MizzeySite\Stock\Erp\ErpAlert;

defined('ABSPATH') || exit;

/**
 * The addresses the store writes to its own team at: the site's own, and every notice list. No account is made for one
 * from an order alone, where nobody confirmed that the address is theirs (SignupRoutes::guard()).
 *
 * Register ids: NOTF-05, AUTH-01. See specs/077-emails-invoice-as-drawn, slice 6 (S6-11).
 */
final class NoticeAddresses
{
    /** WooCommerce's emails to the store. */
    private const EMAILS = ['new_order', 'cancelled_order', 'failed_order'];

    /** @return list<string> In small letters, each once. */
    public static function all(): array
    {
        $lists = [get_option('admin_email', ''), get_option('woocommerce_stock_email_recipient', ''), ...ErpAlert::recipients()];
        foreach (self::EMAILS as $id) {
            $settings = (array) get_option('woocommerce_' . $id . '_settings', []);
            array_push($lists, $settings['recipient'] ?? '', $settings['cc'] ?? '', $settings['bcc'] ?? '');
        }
        foreach (SecurityAlerts::people() as $person) {
            $lists[] = $person->user_email;
        }
        preg_match_all('/[^\s,;<>"]+@[^\s,;<>"]+/', strtolower(implode(',', array_filter($lists, 'is_string'))), $found);

        return array_values(array_unique($found[0]));
    }

    public static function has(string $address): bool
    {
        return in_array(strtolower(trim($address)), self::all(), true);
    }
}
