<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Address;

defined('ABSPATH') || exit;

/**
 * The store's own address list: governorate, city (the courier's zone) and district, each with its English and Arabic
 * name and the courier's codes kept as data (SHIP-08: the carrier wrapped in an abstraction layer; CHK-01: the
 * Egyptian address). The address form, the address book, the account screens and the checkout read it, never the
 * courier, so switching the courier's plugin off or replacing it leaves them working on the stored copy.
 *
 * - **Stored** in the `mizzey_address_directory` option (not autoloaded) with its format version, its source and the
 *   time it was last refreshed.
 * - **Refreshed** daily (WP-Cron) and on demand from WooCommerce, Settings, Shipping, Address list, from a source
 *   (`DirectorySource`; Bosta's district list today). A failed or empty answer, or one with fewer governorates than
 *   the stored copy unless staff confirm it, never replaces the copy. Each result is logged (`mizzey-address-list`)
 *   and kept for the settings screen.
 * - **Seeded** from the bundled list when nothing is stored and no source answers.
 * - **Not listed**: a district the shopper types is kept as typed; an order whose district is not in the list is
 *   flagged (`_mizzey_district_unlisted`) so staff see it on the order.
 * - **Governorates**: when the courier's plugin no longer supplies Egypt's governorates, the stored list does, with
 *   the same codes, so saved addresses keep their governorate.
 *
 * Register ids: SHIP-08, CHK-01. See specs/041-bosta and specs/050-egyptian-address.
 */
final class AddressDirectory
{
    public const OPTION     = 'mizzey_address_directory';
    public const RESULT     = 'mizzey_address_directory_result';
    public const VERSION    = 1;
    public const CRON       = 'mizzey_address_directory_refresh';
    public const LOG_SOURCE = 'mizzey-address-list';
    /** The district choice "My area is not listed": the district is then typed. */
    public const UNLISTED = '__unlisted';
    /** On an order: its district is not in the list (typed by the shopper, or since removed). */
    public const FLAG = '_mizzey_district_unlisted';

    private static bool $loading = false;

    public static function register(): void
    {
        add_action(self::CRON, [self::class, 'scheduled']);
        add_action('init', [self::class, 'schedule']);
        add_filter('woocommerce_states', [self::class, 'states'], 20);
        add_action('woocommerce_before_order_object_save', [self::class, 'flagOrder'], 20, 1);
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
        }
    }

    public static function scheduled(): void
    {
        self::refresh(self::source());
    }

    public static function source(): DirectorySource
    {
        $source = apply_filters('mizzey_address_directory_source', new BostaZoningSource());

        return $source instanceof DirectorySource ? $source : new BostaZoningSource();
    }

    /** @return array{version:int,source:string,refreshed:int,governorates:array<string,array<string,mixed>>}|null */
    public static function stored(): ?array
    {
        $stored = get_option(self::OPTION, null);
        if (! is_array($stored) || ($stored['version'] ?? null) !== self::VERSION || empty($stored['governorates']) || ! is_array($stored['governorates'])) {
            return null;
        }

        return $stored;
    }

    /**
     * The list, governorate code => governorate. When nothing is stored: the source's answer when it has one, or the
     * bundled seed.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function governorates(): array
    {
        $stored = self::stored();
        if ($stored === null && ! self::$loading) {
            self::$loading = true;
            try {
                self::refresh(self::source());
                if (self::stored() === null) {
                    self::refresh(new SeedSource());
                }
            } finally {
                self::$loading = false;
            }
            $stored = self::stored();
        }

        return $stored['governorates'] ?? [];
    }

    /**
     * Replaces the stored copy with the source's answer when it is sane: not empty, and at least as many governorates
     * as the stored copy unless staff confirm the smaller list. Otherwise the copy stays.
     *
     * @return array{status:string,source:string,count:int,previous:int,at:int}
     */
    public static function refresh(DirectorySource $source, bool $confirmed = false): array
    {
        $previous = count(self::stored()['governorates'] ?? []);
        $fresh    = $source->available() ? $source->fetch() : [];
        $status   = match (true) {
            ! $source->available() => 'unavailable',
            $fresh === [] => 'empty',
            count($fresh) < $previous && ! $confirmed => 'smaller',
            default => 'updated',
        };
        if ($status === 'updated') {
            $value = ['version' => self::VERSION, 'source' => $source->id(), 'refreshed' => time(), 'governorates' => $fresh];
            if (false === get_option(self::OPTION, false)) {
                add_option(self::OPTION, $value, '', false);
            } else {
                update_option(self::OPTION, $value, false);
            }
        }
        $result = ['status' => $status, 'source' => $source->id(), 'count' => count($fresh), 'previous' => $previous, 'at' => time()];
        update_option(self::RESULT, $result, false);
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->log($status === 'updated' ? 'info' : 'warning', sprintf('Address list refresh from %s: %s (%d governorates, %d stored before).', $source->id(), $status, $result['count'], $previous), ['source' => self::LOG_SOURCE]);
        }

        return $result;
    }

    /** @return array<string,mixed>|null The governorate a saved state is: its code, or its name in either language. */
    public static function governorate(string $state): ?array
    {
        if ($state === '') {
            return null;
        }
        $governorates = self::governorates();
        if (isset($governorates[$state])) {
            return $governorates[$state];
        }
        $name = ((array) WC()->countries->get_states('EG'))[$state] ?? null;
        foreach ($governorates as $governorate) {
            if ($name !== null && in_array($name, [$governorate['en'], $governorate['ar']], true)) {
                return $governorate;
            }
        }

        return null;
    }

    /**
     * The city and district choices for an address, as the forms and the account screens read them: English names
     * (the stored values) => the name in the page's language.
     *
     * @param array<string,mixed> $values
     * @return array{city:array<string,string>,district:array<string,string>}
     */
    public static function locations(array $values): array
    {
        $out         = ['city' => [], 'district' => []];
        $governorate = self::governorate((string) ($values['state'] ?? ''));
        $name        = static fn (array $place): string => is_rtl() && (string) ($place['ar'] ?? '') !== '' ? (string) $place['ar'] : (string) $place['en'];
        foreach ((array) ($governorate['cities'] ?? []) as $city => $place) {
            if (empty($place['districts'])) {
                continue;
            }
            $out['city'][(string) $city] = $name($place);
            if ((string) $city === (string) ($values['city'] ?? '')) {
                foreach ($place['districts'] as $district => $item) {
                    $out['district'][(string) $district] = $name($item);
                }
            }
        }

        return $out;
    }

    /**
     * Whether the governorate, city and district are in the list. A governorate the list has no cities for offers
     * nothing to choose from (its city and district are always typed), so its addresses are not flagged.
     */
    public static function listed(string $state, string $city, string $district): bool
    {
        // The same cities the form offers: those with districts.
        $cities = array_filter((array) (self::governorate($state)['cities'] ?? []), static fn ($place): bool => ! empty($place['districts']));

        return $cities === [] || isset($cities[$city]['districts'][$district]);
    }

    /**
     * Egypt's governorates from the stored list when the courier's plugin does not supply them (it is switched off or
     * replaced): the same codes the plugin used, so a saved address keeps its governorate. With the plugin on, its
     * own list is left exactly as it is.
     *
     * @param mixed $states
     * @return mixed
     */
    public static function states($states)
    {
        if (! is_array($states) || has_filter('woocommerce_states', 'bosta_custom_woocommerce_states') !== false) {
            return $states;
        }
        $egypt = [];
        foreach (self::governorates() as $code => $governorate) {
            if (! empty($governorate['delivers'])) {
                $egypt[(string) $code] = is_rtl() && $governorate['ar'] !== '' ? $governorate['ar'] : $governorate['en'];
            }
        }
        if ($egypt !== []) {
            $states['EG'] = $egypt;
        }

        return $states;
    }

    /**
     * On every save of an order with an Egyptian address: flagged when its district is not in the list, so staff see
     * it on the order. The address itself is kept exactly as given.
     *
     * @param mixed $order
     */
    public static function flagOrder($order): void
    {
        if (! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund || $order->get_billing_country('edit') !== 'EG') {
            return;
        }
        $district = trim((string) $order->get_meta('_wc_billing/mizzey/district', true, 'edit'));
        if ($district !== '' && ! self::listed($order->get_billing_state('edit'), $order->get_billing_city('edit'), $district)) {
            $order->update_meta_data(self::FLAG, 'yes');
        } elseif ($order->get_meta(self::FLAG, true, 'edit') !== '') {
            $order->delete_meta_data(self::FLAG);
        }
    }
}
