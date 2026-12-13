<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Address;

use MizzeySite\Security\WindowCounter;

defined('ABSPATH') || exit;

/**
 * The address list in WooCommerce, Settings, Shipping, Address list: its size, where it came from, the last refresh
 * and its result, and a Refresh button (SHIP-08, CHK-01). The button is checked for capability and nonce and is
 * rate limited; a smaller list replaces the stored one only when staff tick the confirmation.
 *
 * The order screen says when the customer typed a district that is not in the list, so staff can check it.
 */
final class AddressDirectoryAdmin
{
    public const SECTION = 'mizzey_address_list';
    public const NONCE   = 'mizzey_address_list';
    public const BUTTON  = 'mizzey_address_refresh_list';
    public const CONFIRM = 'mizzey_address_refresh_confirm';
    public const LIMIT   = 3;
    public const WINDOW  = 10 * MINUTE_IN_SECONDS;

    public static function register(): void
    {
        add_filter('woocommerce_get_sections_shipping', [self::class, 'section']);
        add_action('woocommerce_settings_shipping', [self::class, 'settings']);
        add_action('woocommerce_settings_save_shipping', [self::class, 'save']);
        // WooCommerce saves a section only when its own Save button is posted; the Refresh button counts as one here.
        add_filter('woocommerce_save_settings_shipping_' . self::SECTION, [self::class, 'posted']);
        add_action('woocommerce_admin_order_data_after_billing_address', [self::class, 'orderPanel'], 30, 1);
    }

    /**
     * @param mixed $sections
     * @return mixed
     */
    public static function section($sections)
    {
        if (is_array($sections)) {
            $sections[self::SECTION] = __('Address list', 'mizzey-site');
        }

        return $sections;
    }

    private static function onSection(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings section is shown.
        return isset($_GET['section']) && sanitize_key(wp_unslash((string) $_GET['section'])) === self::SECTION;
    }

    /** @return array{governorates:int,cities:int,districts:int} */
    public static function size(array $governorates): array
    {
        $size = ['governorates' => count($governorates), 'cities' => 0, 'districts' => 0];
        foreach ($governorates as $governorate) {
            $cities = (array) ($governorate['cities'] ?? []);
            $size['cities'] += count($cities);
            foreach ($cities as $city) {
                $size['districts'] += count((array) ($city['districts'] ?? []));
            }
        }

        return $size;
    }

    /** @return array<string,string> */
    public static function statuses(): array
    {
        return [
            'updated'     => __('Updated', 'mizzey-site'),
            'unavailable' => __('Not refreshed: the courier list could not be reached. The stored list was kept.', 'mizzey-site'),
            'empty'       => __('Not refreshed: the courier sent an empty list. The stored list was kept.', 'mizzey-site'),
            'smaller'     => __('Not refreshed: the new list has fewer governorates. The stored list was kept until staff confirm.', 'mizzey-site'),
            'limited'     => __('Not refreshed: too many refreshes in a short time. Please wait a few minutes.', 'mizzey-site'),
        ];
    }

    public static function settings(): void
    {
        if (! self::onSection()) {
            return;
        }
        $stored = AddressDirectory::stored();
        $size   = self::size((array) ($stored['governorates'] ?? []));
        $result = get_option(AddressDirectory::RESULT, []);
        $result = is_array($result) ? $result : [];
        $when   = static fn (int $time): string => $time > 0 ? wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $time) : __('Never', 'mizzey-site');
        $labels = self::statuses();

        wp_nonce_field(self::NONCE, self::NONCE . '_nonce');
        printf('<h2>%s</h2><p>%s</p>', esc_html__('Address list', 'mizzey-site'), esc_html__('The governorates, cities and districts the address form and the checkout offer. The store keeps its own copy, refreshed every day from the courier, so the form works even when the courier cannot be reached.', 'mizzey-site'));
        echo '<table class="form-table"><tbody>';
        $rows = [
            __('Governorates', 'mizzey-site') => (string) $size['governorates'],
            __('Cities', 'mizzey-site')       => (string) $size['cities'],
            __('Districts', 'mizzey-site')    => (string) $size['districts'],
            __('Source', 'mizzey-site')       => $stored === null ? __('None stored yet', 'mizzey-site') : (string) ($stored['source'] ?? ''),
            __('Last refresh', 'mizzey-site') => $when((int) ($stored['refreshed'] ?? 0)),
            __('Last attempt', 'mizzey-site') => $result === [] ? __('Never', 'mizzey-site') : $when((int) ($result['at'] ?? 0)) . ': ' . ($labels[(string) ($result['status'] ?? '')] ?? (string) ($result['status'] ?? '')),
        ];
        foreach ($rows as $label => $value) {
            printf('<tr><th scope="row">%s</th><td>%s</td></tr>', esc_html($label), esc_html($value));
        }
        echo '</tbody></table>';
        printf(
            '<p><label><input type="checkbox" name="%s" value="1" /> %s</label></p><p><button type="submit" class="button" name="%s" value="1">%s</button></p>',
            esc_attr(self::CONFIRM),
            esc_html__('Replace the stored list even if the new one has fewer governorates', 'mizzey-site'),
            esc_attr(self::BUTTON),
            esc_html__('Refresh now', 'mizzey-site')
        );
        // Nothing else on this screen is saved: WooCommerce's own Save button is not needed.
        $GLOBALS['hide_save_button'] = true;
    }

    /** @param mixed $save */
    public static function posted($save): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is checked in save().
        return (bool) $save || ! empty($_POST[self::BUTTON]);
    }

    /** @return array<string,mixed>|null the result, or null when the request is not a valid refresh */
    public static function save(): ?array
    {
        $nonce = isset($_POST[self::NONCE . '_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST[self::NONCE . '_nonce'])) : '';
        if (! self::onSection() || empty($_POST[self::BUTTON]) || $nonce === '' || ! wp_verify_nonce($nonce, self::NONCE) || ! current_user_can('manage_woocommerce')) {
            return null;
        }
        $key     = 'address_list_refresh';
        $counter = WindowCounter::read($key, time(), self::WINDOW);
        if ($counter['count'] >= self::LIMIT) {
            $result = ['status' => 'limited'];
        } else {
            WindowCounter::write($key, $counter['count'] + 1, $counter['until']);
            $result = AddressDirectory::refresh(AddressDirectory::source(), ! empty($_POST[self::CONFIRM]));
        }
        if (class_exists('\WC_Admin_Settings')) {
            $message = self::statuses()[(string) $result['status']] ?? (string) $result['status'];
            if ($result['status'] === 'updated') {
                \WC_Admin_Settings::add_message($message);
            } else {
                \WC_Admin_Settings::add_error($message);
            }
        }

        return $result;
    }

    /** @param mixed $order */
    public static function orderPanel($order): void
    {
        if (! $order instanceof \WC_Order || (string) $order->get_meta(AddressDirectory::FLAG) !== 'yes') {
            return;
        }
        printf(
            '<p class="form-field form-field-wide"><strong>%s</strong> %s</p>',
            esc_html__('District typed by the customer, not in the address list:', 'mizzey-site'),
            esc_html((string) $order->get_meta('_wc_billing/mizzey/district'))
        );
    }
}
