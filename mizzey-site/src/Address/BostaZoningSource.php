<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Address;

defined('ABSPATH') || exit;

/**
 * Bosta's district list, read through its official plugin (`bosta_get_zoning()`, which caches Bosta's answer in the
 * `bosta_zoning` transient for a day). The only place in the store that calls it: every reader uses `AddressDirectory`.
 *
 * Asked fresh (staff's Refresh now), it first clears that cached copy, as the plugin's own "Reset zoning cache"
 * setting does, so the plugin asks the courier; when the courier does not answer, the cached copy is put back. The
 * plugin answers nothing both when the courier cannot be reached and when the courier's answer is malformed: either
 * way the courier could not be reached, and `fetch()` says so by throwing.
 *
 * Register ids: SHIP-08, CHK-01. See specs/041-bosta and specs/050-egyptian-address.
 */
final class BostaZoningSource implements DirectorySource
{
    /** The plugin's cache of the courier's list, and the per-governorate areas it builds from it. */
    private const CACHE = 'bosta_zoning';
    private const AREAS = 'bosta_city_areas';

    public function __construct(private bool $fresh = false)
    {
    }

    public function id(): string
    {
        return 'bosta';
    }

    public function available(): bool
    {
        return function_exists('bosta_get_zoning');
    }

    /**
     * Whether fetch() answers without asking the courier: the plugin is off, or (not asked fresh) its cached copy of
     * the courier's list is there. A shopper's request only reads the source when this is true (specs/080).
     */
    public function cached(): bool
    {
        if (! $this->available()) {
            return true;
        }
        $copy = $this->fresh ? false : get_transient(self::CACHE);

        return is_array($copy) && $copy !== [];
    }

    /** @throws \RuntimeException when the courier could not be reached */
    public function fetch(): array
    {
        if (! $this->available()) {
            return [];
        }
        $cached = $this->fresh ? get_transient(self::CACHE) : false;
        if ($this->fresh) {
            delete_transient(self::CACHE);
        }
        $zoning = bosta_get_zoning();
        if (! is_array($zoning) || $zoning === []) {
            if ($this->fresh && is_array($cached) && $cached !== []) {
                set_transient(self::CACHE, $cached, defined('bosta_cache_duration') ? (int) constant('bosta_cache_duration') : DAY_IN_SECONDS);
            }
            throw new \RuntimeException('bosta_zoning_unreachable');
        }
        if ($this->fresh) {
            delete_transient(self::AREAS); // the plugin rebuilds its area choices from the fresh list
        }

        return self::normalise($zoning);
    }

    /**
     * The courier's list (governorates with `cityCode`, `cityName`, `cityOtherName`, `cityId`, `dropOffAvailability` and their
     * `districts`, each with `zoneName`, `zoneOtherName`, `districtName`, `districtOtherName` and ids) in the
     * directory's shape: governorate code => English and Arabic name, whether the courier delivers there, the courier's
     * codes, and its cities (the courier's zones) by English name, each with its districts by English name. A row
     * without a code or an English name is left out.
     *
     * @param array<int|string,mixed> $zoning
     * @return array<string,array<string,mixed>>
     */
    public static function normalise(array $zoning): array
    {
        // Names as a form gives them back: the courier's list has doubled spaces and tabs inside some names.
        $text = static fn ($value): string => AddressDirectory::name($value);
        $out  = [];
        foreach ($zoning as $row) {
            if (! is_array($row) || $text($row['cityCode'] ?? '') === '' || $text($row['cityName'] ?? '') === '') {
                continue;
            }
            $code      = $text($row['cityCode']);
            $out[$code] = [
                'code'     => $code,
                'en'       => $text($row['cityName']),
                'ar'       => $text($row['cityOtherName'] ?? ''),
                'delivers' => ! empty($row['dropOffAvailability']),
                'courier'  => ['bosta' => array_filter(['cityId' => $text($row['cityId'] ?? ''), 'cityCode' => $code], 'strlen')],
                'cities'   => [],
            ];
            foreach ((array) ($row['districts'] ?? []) as $district) {
                $city = is_array($district) ? $text($district['zoneName'] ?? '') : '';
                $name = is_array($district) ? $text($district['districtName'] ?? '') : '';
                if ($city === '' || $name === '') {
                    continue;
                }
                $out[$code]['cities'][$city] ??= [
                    'en'        => $city,
                    'ar'        => $text($district['zoneOtherName'] ?? ''),
                    'courier'   => ['bosta' => array_filter(['zoneId' => $text($district['zoneId'] ?? '')], 'strlen')],
                    'districts' => [],
                ];
                $out[$code]['cities'][$city]['districts'][$name] = [
                    'en'      => $name,
                    'ar'      => $text($district['districtOtherName'] ?? ''),
                    'courier' => ['bosta' => array_filter(['districtId' => $text($district['districtId'] ?? '')], 'strlen')],
                ];
            }
        }

        return $out;
    }
}
