<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Address;

use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Emails\OrderLanguage;

defined('ABSPATH') || exit;

/**
 * Every saved address reaches the courier whole (SHIP-08, CHK-01).
 *
 * - **A district from the list** is sent as the courier's district id: the id the store's list holds for it is put
 *   where the Bosta plugin reads it (`_billing_area` on the order). The list holds ids only after a refresh from the
 *   courier; a names-only list (the bundled seed) sends none. A district staff chose in the plugin's own order field
 *   is never overwritten.
 * - **A district the courier cannot place** (typed by the customer, or with no id yet) **and the landmark** are added
 *   to the notes the plugin sends, after the customer's own note: "District: X. Landmark: Y." Only the plugin's
 *   payload sees this; the order, its emails and slips keep the customer's note and the composed second line as
 *   they are.
 */
final class CourierAddress
{
    /** Where the Bosta plugin reads the district id from. It reads no shipping twin. */
    public const AREA = '_billing_area';

    /** The id this class put in AREA, so a staff choice is told apart and kept. */
    public const SET = '_mizzey_courier_area';

    /** The plugin functions whose notes are the courier's. */
    private const PAYLOAD = ['bosta_format_order_payload', 'bosta_format_updated_order'];

    public static function register(): void
    {
        add_action('woocommerce_before_order_object_save', [self::class, 'district'], 21, 1);
        add_filter('woocommerce_order_get_customer_note', [self::class, 'notes'], 20, 2);
    }

    /** The courier's district id for a listed district, or '' (not listed, or the list has no ids yet). */
    public static function districtId(string $state, string $city, string $district): string
    {
        $item = AddressDirectory::governorate($state)['cities'][$city]['districts'][$district] ?? [];

        return (string) ($item['courier']['bosta']['districtId'] ?? '');
    }

    /** @param mixed $order */
    public static function district($order): void
    {
        if (! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || $order->get_billing_country('edit') !== 'EG') {
            return;
        }
        $id      = self::districtId($order->get_billing_state('edit'), $order->get_billing_city('edit'), self::part($order, EgyptianAddress::DISTRICT));
        $ours    = (string) $order->get_meta(self::SET, true, 'edit');
        $current = (string) $order->get_meta(self::AREA, true, 'edit');
        if ($current !== '' && $current !== $ours) {
            return; // chosen by staff in the plugin's own field
        }
        if ($id !== '') {
            $order->update_meta_data(self::AREA, $id);
            $order->update_meta_data(self::SET, $id);
        } elseif ($ours !== '') {
            $order->delete_meta_data(self::AREA);
            $order->delete_meta_data(self::SET);
        }
    }

    /**
     * The notes the plugin sends: the customer's note, then what the courier cannot read elsewhere.
     *
     * @param mixed $note
     * @param mixed $order
     * @return mixed
     */
    public static function notes($note, $order)
    {
        if (! $order instanceof \WC_Order || ! self::forCourier()) {
            return $note;
        }
        $extra = self::extra($order);

        return $extra === '' ? $note : trim(trim((string) $note) . ' ' . $extra);
    }

    /** "District: X. Landmark: Y.", in the order's language; '' when the courier has it all. */
    public static function extra(\WC_Order $order): string
    {
        if ($order->get_billing_country('edit') !== 'EG') {
            return '';
        }
        $district = self::part($order, EgyptianAddress::DISTRICT);
        $landmark = self::part($order, EgyptianAddress::LANDMARK);
        $sendsId  = (string) $order->get_meta(self::AREA, true, 'edit') !== '';

        return OrderLanguage::during($order, static function () use ($district, $landmark, $sendsId): string {
            $parts = [];
            if ($district !== '' && ! $sendsId) {
                /* translators: %s: the district or neighbourhood of the delivery address. */
                $parts[] = sprintf(__('District: %s', 'mizzey-site'), $district);
            }
            if ($landmark !== '') {
                /* translators: %s: a nearby place that helps the courier find the address. */
                $parts[] = sprintf(__('Landmark: %s', 'mizzey-site'), $landmark);
            }

            return $parts === [] ? '' : implode('. ', $parts) . '.';
        });
    }

    private static function part(\WC_Order $order, string $key): string
    {
        return trim((string) $order->get_meta('_wc_billing/' . $key, true, 'edit'));
    }

    /** Whether the note is being read for the courier's payload, and not for an email, a slip or a screen. */
    private static function forCourier(): bool
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12) as $frame) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- the plugin offers no payload filter.
            if (! isset($frame['class']) && in_array($frame['function'] ?? '', self::PAYLOAD, true)) {
                return true;
            }
        }

        return false;
    }
}
