<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The limits and their settings, in one settings group (spec 070, Key Entities: "stored in one settings group,
 * filterable for tests").
 *
 * Each limit is declared in `declared()` with its recommended number and window (owner defaults,
 * `client_confirmed: false`); the store changes either on the Limits screen without a developer, and the change is kept
 * in the one option `mizzey_limits` as `name => {number, window}`. The filter `mizzey_limits` adds or replaces
 * declarations, for the tests. A stored value that is not a positive whole number, or is above the ceiling, keeps the
 * default: a broken setting never turns a limit off.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class LimitSettings
{
    public const OPTION = 'mizzey_limits';

    /** The most requests a window may allow, and the longest window (90 days), in seconds. */
    public const MAX_NUMBER = 100000;
    public const MAX_WINDOW = 7776000;

    /**
     * The limits the store declares, by name. Each slice of spec 070 adds its own here.
     *
     * @return array<string,Limit>
     */
    public static function declared(): array
    {
        return [];
    }

    /**
     * Every limit, with the store's settings applied.
     *
     * @return array<string,Limit>
     */
    public static function all(): array
    {
        return self::apply(self::definitions(), get_option(self::OPTION, []));
    }

    public static function get(string $name): ?Limit
    {
        return self::all()[$name] ?? null;
    }

    /**
     * The declarations, filtered through `mizzey_limits`; an entry that is not a Limit is dropped.
     *
     * @return array<string,Limit>
     */
    public static function definitions(): array
    {
        $filtered = apply_filters('mizzey_limits', self::declared());
        $limits   = [];
        foreach (is_array($filtered) ? $filtered : [] as $limit) {
            if ($limit instanceof Limit) {
                $limits[$limit->name] = $limit;
            }
        }

        return $limits;
    }

    /**
     * The declarations with the stored numbers and windows that are valid.
     *
     * @param array<string,Limit> $definitions
     * @return array<string,Limit>
     */
    public static function apply(array $definitions, mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $limits = [];
        foreach ($definitions as $name => $limit) {
            $setting = is_array($stored[$name] ?? null) ? $stored[$name] : [];
            $limits[$name] = $limit->with(
                self::whole($setting['number'] ?? null, self::MAX_NUMBER) ?? $limit->number,
                self::whole($setting['window'] ?? null, self::MAX_WINDOW) ?? $limit->window,
            );
        }

        return $limits;
    }

    /**
     * Keeps the valid settings of known limits and drops the rest.
     *
     * @param array<string,mixed> $posted name => {number, window}
     */
    public static function save(array $posted): void
    {
        $stored = [];
        foreach (self::definitions() as $name => $limit) {
            $setting = is_array($posted[$name] ?? null) ? $posted[$name] : [];
            $number  = self::whole($setting['number'] ?? null, self::MAX_NUMBER);
            $window  = self::whole($setting['window'] ?? null, self::MAX_WINDOW);
            if ($number !== null || $window !== null) {
                $stored[$name] = ['number' => $number ?? $limit->number, 'window' => $window ?? $limit->window];
            }
        }
        update_option(self::OPTION, $stored, true);
    }

    private static function whole(mixed $value, int $max): ?int
    {
        if (! is_int($value) && ! is_string($value)) {
            return null;
        }
        $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);

        return $value === false ? null : $value;
    }
}
