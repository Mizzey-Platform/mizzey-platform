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
 *   (`DirectorySource`; Bosta's district list today). A failed answer, one with no governorates, cities or districts,
 *   or one that drops more than a tenth of the stored governorates, cities or districts unless staff confirm it,
 *   never replaces the copy. Each result is logged (`mizzey-address-list`) and kept for the settings screen; it says
 *   updated only when the copy was written.
 * - **Seeded** from the bundled list when nothing is stored and no source answers, or when only the courier itself
 *   could answer: a shopper's request never waits on it, so its list comes by a queued refresh (specs/080).
 * - **Not listed**: a district the shopper types is kept as typed; an order whose district is not in the list is
 *   flagged (`_mizzey_district_unlisted`) so staff see it on the order.
 * - **Governorates**: always the stored list's, with the courier's codes as keys, so saved addresses keep their
 *   governorate whether the courier's plugin is on, off, or answers nothing. Where the courier's plugin has named a
 *   governorate, its name stays (the plugin sends that name to the courier as the city).
 *
 * Register ids: SHIP-08, CHK-01. See specs/041-bosta and specs/050-egyptian-address.
 */
final class AddressDirectory
{
    public const OPTION     = 'mizzey_address_directory';
    public const RESULT     = 'mizzey_address_directory_result';
    /** 2: names hold single spaces, as a form gives them back (version 1 copies are cleaned when read). */
    public const VERSION    = 2;
    public const CRON       = 'mizzey_address_directory_refresh';
    public const LOG_SOURCE = 'mizzey-address-list';
    /** The Action Scheduler group of the queued refresh and its retry. */
    public const GROUP = 'mizzey-address-list';
    /** A queued or daily refresh that leaves the bundled list in place tries once more after this many seconds. */
    public const RETRY_AFTER = 900;
    /** Seconds a request to the courier may take inside the queued or daily refresh (specs/080). */
    public const REFRESH_TIMEOUT = 30;
    /** The district choice "My area is not listed": the district is then typed. */
    public const UNLISTED = '__unlisted';
    /** On an order: its district is not in the list (typed by the shopper, or since removed). */
    public const FLAG = '_mizzey_district_unlisted';

    /** A refresh may drop at most this share of any total without staff confirming it. */
    public const MAX_DROP = 0.10;

    private static bool $loading = false;

    /** @var array<string,mixed>|false|null The stored copy for this request: null until read, false when none. */
    private static array|false|null $memo = null;

    public static function register(): void
    {
        add_action(self::CRON, [self::class, 'scheduled']);
        add_action('init', [self::class, 'schedule']);
        add_filter('woocommerce_states', [self::class, 'states'], 20);
        add_action('woocommerce_before_order_object_save', [self::class, 'flagOrder'], 20, 1);
        foreach (['add_option_', 'update_option_', 'delete_option_'] as $hook) {
            add_action($hook . self::OPTION, [self::class, 'forget']);
        }
    }

    /** Forgets the copy read for this request, so the next read sees the option as it is now. */
    public static function forget(): void
    {
        self::$memo = null;
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::CRON)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON);
        }
    }

    /**
     * The queued and daily refresh. While it runs, requests to the courier's host are limited to REFRESH_TIMEOUT
     * seconds (its plugin asks with 300); the limit is removed when the refresh ends, even one that throws. When it
     * does not update the list and the bundled list still stands, one more try is queued RETRY_AFTER seconds later;
     * that try ($retry 1) queues no further one, and the daily refresh goes on.
     *
     * @param mixed $retry 1 for the retry, absent for the queued and daily refresh
     */
    public static function scheduled($retry = 0): void
    {
        add_filter('http_request_args', [self::class, 'capTimeout'], PHP_INT_MAX, 2);
        try {
            $result = self::refresh(self::source());
        } finally {
            remove_filter('http_request_args', [self::class, 'capTimeout'], PHP_INT_MAX);
        }
        if ((int) $retry === 0 && $result['status'] !== 'updated' && (self::stored()['source'] ?? '') === 'seed') {
            self::queue(static fn () => as_schedule_single_action(time() + self::RETRY_AFTER, self::CRON, [1], self::GROUP, true), 'as_schedule_single_action');
        }
        CourierAddress::payloadCheck(true);
    }

    /**
     * @param mixed $args
     * @param mixed $url
     * @return mixed
     */
    public static function capTimeout($args, $url)
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));
        if (is_array($args) && ($host === 'bosta.co' || str_ends_with($host, '.bosta.co'))) {
            $args['timeout'] = min((float) ($args['timeout'] ?? self::REFRESH_TIMEOUT), self::REFRESH_TIMEOUT);
        }

        return $args;
    }

    /** @param bool $fresh ask the courier itself, not its plugin's cached copy (staff's Refresh now) */
    public static function source(bool $fresh = false): DirectorySource
    {
        $source = apply_filters('mizzey_address_directory_source', new BostaZoningSource($fresh), $fresh);

        return $source instanceof DirectorySource ? $source : new BostaZoningSource($fresh);
    }

    /** @return array{version:int,source:string,refreshed:int,governorates:array<string,array<string,mixed>>}|null */
    public static function stored(): ?array
    {
        if (self::$memo === null) {
            // Read once a request: the list is large (several hundred KB once unserialised).
            $stored = get_option(self::OPTION, null);
            $usable = is_array($stored) && ! empty($stored['governorates']) && is_array($stored['governorates']);
            if ($usable && ($stored['version'] ?? null) === 1) {
                // A copy from before names were cleaned: cleaned once and written back, its courier ids kept.
                $stored = ['version' => self::VERSION, 'governorates' => self::cleaned($stored['governorates'])] + $stored;
                update_option(self::OPTION, $stored, false);
            }
            self::$memo = $usable && ($stored['version'] ?? null) === self::VERSION ? $stored : false;
        }

        return self::$memo === false ? null : self::$memo;
    }

    /**
     * A place name as a form gives it back: tabs, line ends and runs of spaces are one space (sanitize_text_field()
     * does the same to what a shopper sends), so a name the courier wrote with two spaces still matches.
     */
    public static function name(mixed $value): string
    {
        return is_scalar($value) ? trim((string) preg_replace('/[\r\n\t\x20]+/', ' ', (string) $value)) : '';
    }

    /**
     * A stored list with every name, and every city and district key, cleaned by name().
     *
     * @param array<string,array<string,mixed>> $governorates
     * @return array<string,array<string,mixed>>
     */
    private static function cleaned(array $governorates): array
    {
        $place = static function (array $item): array {
            foreach (['en', 'ar'] as $language) {
                if (isset($item[$language])) {
                    $item[$language] = self::name($item[$language]);
                }
            }
            return $item;
        };
        foreach ($governorates as $code => $governorate) {
            $cities = [];
            foreach ((array) ($governorate['cities'] ?? []) as $key => $city) {
                $districts = [];
                foreach ((array) ($city['districts'] ?? []) as $name => $district) {
                    $districts[self::name($name)] ??= is_array($district) ? $place($district) : $district;
                }
                $city = is_array($city) ? $place($city) : $city;
                if (is_array($city)) {
                    $city['districts'] = $districts;
                }
                $cities[self::name($key)] ??= $city;
            }
            if (is_array($governorate)) {
                $governorate           = $place($governorate);
                $governorate['cities'] = $cities;
            }
            $governorates[$code] = $governorate;
        }

        return $governorates;
    }

    /**
     * How many governorates, cities and districts a list holds.
     *
     * @param array<string,array<string,mixed>> $governorates
     * @return array{governorates:int,cities:int,districts:int}
     */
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

    /**
     * The list, governorate code => governorate. When nothing is stored: the source's answer when it has one without
     * asking the courier (the plugin's cached copy), or the bundled seed. A shopper's request never waits on the
     * courier (specs/080, the owner's ruling of 14 December 2026): when only the courier could answer, the seed is
     * stored now and the courier's list is fetched by a queued refresh after the request.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function governorates(): array
    {
        $stored = self::stored();
        if ($stored === null && ! self::$loading) {
            self::$loading = true;
            try {
                $source = self::source();
                $later  = $source instanceof BostaZoningSource && ! $source->cached();
                if (! $later) {
                    self::refresh($source);
                }
                if (self::stored() === null) {
                    self::refresh(new SeedSource());
                }
                if ($later) {
                    self::queueRefresh();
                }
            } finally {
                self::$loading = false;
            }
            $stored = self::stored();
        }

        return $stored['governorates'] ?? [];
    }

    /**
     * Queues one refresh from the source, run off the shopper's request by Action Scheduler. Read before Action
     * Scheduler is ready (before init), it waits for init.
     */
    public static function queueRefresh(): void
    {
        if (class_exists('ActionScheduler') && ! \ActionScheduler::is_initialized() && ! did_action('init')) {
            if (has_action('init', [self::class, 'queueRefresh']) === false) {
                add_action('init', [self::class, 'queueRefresh'], 20);
            }
            return;
        }
        self::queue(static fn () => as_enqueue_async_action(self::CRON, [], self::GROUP, true), 'as_enqueue_async_action');
    }

    /** Runs one Action Scheduler call; a missing or failing queue is logged, and the daily refresh still runs. */
    private static function queue(callable $call, string $function): void
    {
        try {
            if (! function_exists($function)) {
                throw new \RuntimeException(sprintf('%s is not available', $function));
            }
            $call();
        } catch (\Throwable $error) {
            function_exists('wc_get_logger') && wc_get_logger()->warning(
                sprintf('Address list refresh could not be queued: %s', $error->getMessage()),
                ['source' => self::LOG_SOURCE]
            );
        }
    }

    /**
     * Replaces the stored copy with the source's answer when it is sane: no total (governorates, cities, districts) at
     * zero, and none smaller than the stored copy's by more than a tenth unless staff confirm. Otherwise the copy
     * stays. A source that cannot be reached says so by throwing.
     *
     * Statuses: updated, unavailable (no source), unreachable (the source did not answer), empty (a zero total),
     * smaller (a drop over a tenth, not confirmed), failed (the copy could not be written).
     *
     * @return array{status:string,source:string,count:int,previous:int,size:array<string,int>,before:array<string,int>,at:int}
     */
    public static function refresh(DirectorySource $source, bool $confirmed = false): array
    {
        self::forget();
        $before = self::size(self::stored()['governorates'] ?? []);
        $fresh  = [];
        $status = '';
        if (! $source->available()) {
            $status = 'unavailable';
        } else {
            try {
                $fresh = $source->fetch();
            } catch (\RuntimeException $unreachable) {
                $status = 'unreachable';
            }
        }
        $size = self::size($fresh);
        if ($status === '') {
            $dropped = false;
            foreach ($size as $total => $count) {
                $dropped = $dropped || $count < $before[$total] * (1 - self::MAX_DROP);
            }
            $status = match (true) {
                in_array(0, $size, true) => 'empty',
                $dropped && ! $confirmed => 'smaller',
                default => 'updated',
            };
        }
        if ($status === 'updated') {
            $value   = ['version' => self::VERSION, 'source' => $source->id(), 'refreshed' => time(), 'governorates' => $fresh];
            $written = false === get_option(self::OPTION, false) ? add_option(self::OPTION, $value, '', false) : update_option(self::OPTION, $value, false);
            self::forget();
            // update_option() also answers false when the value was already stored: what counts is what is stored now.
            if (! $written && get_option(self::OPTION, null) !== $value) {
                $status = 'failed';
            }
        }
        $result = ['status' => $status, 'source' => $source->id(), 'count' => $size['governorates'], 'previous' => $before['governorates'], 'size' => $size, 'before' => $before, 'at' => time()];
        update_option(self::RESULT, $result, false);
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->log(
                $status === 'updated' ? 'info' : 'warning',
                sprintf(
                    'Address list refresh from %s: %s (%d governorates, %d cities, %d districts; %d, %d, %d stored before).',
                    $source->id(),
                    $status,
                    $size['governorates'],
                    $size['cities'],
                    $size['districts'],
                    $before['governorates'],
                    $before['cities'],
                    $before['districts']
                ),
                ['source' => self::LOG_SOURCE]
            );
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
     * Both names of each choice, for the address pickers' search (owner ruling, 14 December 2026: a governorate, a
     * city or a district is found by its English or its Arabic name in either language): the same keys as
     * locations(), and the governorates by their code, => "English|Arabic".
     *
     * @param array<string,mixed> $values
     * @return array{state:array<string,string>,city:array<string,string>,district:array<string,string>}
     */
    public static function names(array $values): array
    {
        $both = static fn (array $place): string => trim((string) ($place['en'] ?? '') . '|' . (string) ($place['ar'] ?? ''), '|');
        $out  = ['state' => [], 'city' => [], 'district' => []];
        foreach (self::governorates() as $code => $governorate) {
            $out['state'][(string) $code] = $both((array) $governorate);
        }
        $governorate = self::governorate((string) ($values['state'] ?? ''));
        foreach ((array) ($governorate['cities'] ?? []) as $city => $place) {
            if (empty($place['districts'])) {
                continue;
            }
            $out['city'][(string) $city] = $both((array) $place);
            if ((string) $city === (string) ($values['city'] ?? '')) {
                foreach ($place['districts'] as $district => $item) {
                    $out['district'][(string) $district] = $both((array) $item);
                }
            }
        }

        return $out;
    }

    /**
     * The list's entry for a district, found by its English name (the stored value) or its Arabic name, in a city found
     * the same way; null when it is not in the list.
     *
     * @return array<string,mixed>|null
     */
    public static function district(string $state, string $city, string $district): ?array
    {
        $find = static function (array $places, string $name): ?array {
            if ($name === '') {
                return null;
            }
            if (isset($places[$name]) && is_array($places[$name])) {
                return $places[$name];
            }
            foreach ($places as $place) {
                if (is_array($place) && ($place['ar'] ?? '') !== '' && $place['ar'] === $name) {
                    return $place;
                }
            }

            return null;
        };
        $place = $find((array) (self::governorate($state)['cities'] ?? []), self::name($city));

        return $place === null ? null : $find((array) ($place['districts'] ?? []), self::name($district));
    }

    /**
     * A saved city and district as the page's language names them; one the list does not hold stays as typed.
     *
     * @return array{0:string,1:string}
     */
    public static function shown(string $state, string $city, string $district): array
    {
        $say = static function (array $names, string $value): array {
            foreach ($names as $key => $both) {
                $pair = explode('|', (string) $both);
                if ((string) $key === $value || in_array($value, $pair, true)) {
                    return [(string) $key, is_rtl() ? (string) end($pair) : $pair[0]];
                }
            }

            return [$value, $value];
        };
        [$key, $shown] = $say(self::names(['state' => $state])['city'], $city);

        return [$shown, $say(self::names(['state' => $state, 'city' => $key])['district'], $district)[1]];
    }

    /**
     * The governorates' Arabic names as they are written (hamza, final teh marbuta), by the courier's codes. Its list
     * types them short ("الاسكندريه"). For print only: the courier is sent the name its own list has (states()).
     */
    private const SPELT = [
        'EG-01' => 'القاهرة', 'EG-02' => 'الإسكندرية', 'EG-04' => 'البحيرة', 'EG-05' => 'الدقهلية', 'EG-06' => 'القليوبية',
        'EG-07' => 'الغربية', 'EG-09' => 'المنوفية', 'EG-10' => 'الشرقية', 'EG-11' => 'الإسماعيلية', 'EG-13' => 'بورسعيد',
        'EG-17' => 'أسيوط', 'EG-21' => 'أسوان', 'EG-22' => 'الأقصر', 'EG-23' => 'البحر الأحمر', 'EG-25' => 'الجيزة', 'EG-28' => 'مطروح',
    ];

    /** The governorates to choose from, code => name as stateName() prints it. @return array<string,string> */
    public static function stateNames(): array
    {
        $codes = array_map('strval', array_keys((array) WC()->countries->get_states('EG')));

        return array_combine($codes, array_map([self::class, 'stateName'], $codes));
    }

    /** A saved governorate as shown() names its city: the page's language; one the list does not hold, WooCommerce's name. */
    public static function stateName(string $state): string
    {
        $name = (string) ((is_rtl() ? self::SPELT[$state] ?? null : null) ?? self::governorate($state)[is_rtl() ? 'ar' : 'en'] ?? '');

        return '' !== $name ? $name : (string) (((array) WC()->countries->get_states('EG'))[$state] ?? $state);
    }

    /**
     * Whether the governorate, city and district are in the list, by their English or Arabic names. A governorate the
     * list has no cities for offers nothing to choose from (its city and district are always typed), so its addresses
     * are not flagged.
     */
    public static function listed(string $state, string $city, string $district): bool
    {
        // The same cities the form offers: those with districts.
        $cities = array_filter((array) (self::governorate($state)['cities'] ?? []), static fn ($place): bool => ! empty($place['districts']));

        return $cities === [] || self::district($state, $city, $district) !== null;
    }

    /**
     * Egypt's governorates, always from the stored list (it runs after the courier's plugin, which fills them from
     * its own cache and leaves them empty when that cache has expired and the courier does not answer). The keys are
     * the courier's governorate codes. A governorate the courier's plugin named keeps that name, which the plugin
     * sends to the courier as the city; the others take the list's name in the page's language.
     *
     * @param mixed $states
     * @return mixed
     */
    public static function states($states)
    {
        if (! is_array($states)) {
            return $states;
        }
        $courier = is_array($states['EG'] ?? null) ? $states['EG'] : [];
        $egypt   = [];
        foreach (self::governorates() as $code => $governorate) {
            if (empty($governorate['delivers'])) {
                continue;
            }
            $named                 = (string) ($courier[(string) $code] ?? '');
            $egypt[(string) $code] = $named !== '' ? $named : (is_rtl() && (string) ($governorate['ar'] ?? '') !== '' ? (string) $governorate['ar'] : (string) $governorate['en']);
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
