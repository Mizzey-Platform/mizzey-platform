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
 *   courier; a names-only list (the bundled seed) sends none. A district typed in Arabic that the list holds is that
 *   district. A district staff chose in the plugin's own order field is kept in the store's own order meta and is
 *   never overwritten: not by the list, and not by the plugin's own order form, which shows no choice (it reads the
 *   post meta, empty with WooCommerce's order tables) and so posts an empty area on every Update.
 * - **A district the courier cannot place** (typed by the customer, or with no id yet) **and the landmark** are added
 *   to the notes the plugin sends, after the customer's own note: "District: X. Landmark: Y." Only the plugin's
 *   payload sees this; the order, its emails and slips keep the customer's note and the composed second line as
 *   they are. The notes are capped at NOTES_MAX characters, the customer's own note shortened first.
 * - **The plugin changed**: when the courier's plugin is on but either function that builds its payload is gone, the
 *   daily refresh logs it and the Address list screen tells staff.
 */
final class CourierAddress
{
    /** Where the Bosta plugin reads the district id from. It reads no shipping twin. */
    public const AREA = '_billing_area';

    /** The id this class put in AREA, so a staff choice is told apart and kept. */
    public const SET = '_mizzey_courier_area';

    /** The district id staff chose in the plugin's own order field, kept so the plugin's empty posts cannot erase it. */
    public const STAFF = '_mizzey_courier_area_staff';

    /** The longest notes sent to the courier, in characters. */
    public const NOTES_MAX = 500;

    /** The plugin functions whose notes are the courier's. */
    public const PAYLOAD = ['bosta_format_order_payload', 'bosta_format_updated_order'];

    public static function register(): void
    {
        add_action('woocommerce_before_order_object_save', [self::class, 'district'], 21, 1);
        add_filter('woocommerce_order_get_customer_note', [self::class, 'notes'], 20, 2);
    }

    /** The courier's district id for a listed district, or '' (not listed, or the list has no ids yet). */
    public static function districtId(string $state, string $city, string $district): string
    {
        $item = AddressDirectory::district($state, $city, $district) ?? [];

        return (string) ($item['courier']['bosta']['districtId'] ?? '');
    }

    /**
     * The payload functions missing from the courier's plugin while it is on; [] when it is off or has them all.
     *
     * @param bool         $log   write a warning to the address list's log when any is missing
     * @param list<string> $names the functions to look for (the plugin's payload functions)
     * @return list<string>
     */
    public static function payloadCheck(bool $log = false, array $names = self::PAYLOAD): array
    {
        if (! function_exists('bosta_get_zoning')) {
            return [];
        }
        $missing = array_values(array_filter($names, static fn (string $name): bool => ! function_exists($name)));
        if ($log && $missing !== [] && function_exists('wc_get_logger')) {
            wc_get_logger()->warning('The courier plugin is on but has no ' . implode(', ', $missing) . ': the district and the landmark may not reach the courier.', ['source' => AddressDirectory::LOG_SOURCE]);
        }

        return $missing;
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
        $staff   = (string) $order->get_meta(self::STAFF, true, 'edit');
        if ($current !== '' && $current !== $ours) {
            // Chosen by staff in the plugin's own field: kept, and remembered.
            if ($current !== $staff) {
                $order->update_meta_data(self::STAFF, $current);
            }
            return;
        }
        if ($current === '' && $staff !== '') {
            // The plugin's order form posted an empty area: staff's choice is put back.
            $order->update_meta_data(self::AREA, $staff);
            return;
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
        return self::capped((string) $note, self::extra($order));
    }

    /** The customer's note then the extra, within NOTES_MAX characters: the customer's note is shortened first. */
    public static function capped(string $note, string $extra): string
    {
        $note = trim($note);
        if ($extra === '') {
            return mb_substr($note, 0, self::NOTES_MAX);
        }
        $extra = mb_substr($extra, 0, self::NOTES_MAX);
        $room  = self::NOTES_MAX - mb_strlen($extra) - 1;
        $note  = $room > 0 ? trim(mb_substr($note, 0, $room)) : '';

        return trim($note . ' ' . $extra);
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
