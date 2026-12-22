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
 * in the one option `mizzey_limits` as `name => {number, window}`, holding only what differs from the default. The filter `mizzey_limits` adds or replaces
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
        $labels = self::labels();

        return [
            // FR-002: failed sign-ins from one network (an IPv6 /64 is one), on top of CoreX's lockout per account.
            'sign_in_network'    => new Limit('sign_in_network', Limit::ADDRESS, 50, 900, $labels['sign_in_network']),
            // FR-004 (split 22 December 2026): sign-in links and email change codes, which only reach accounts.
            'email_sends'        => new Limit('email_sends', Limit::STORE, 300, 3600, $labels['email_sends'], __('Please try again in a few minutes.', 'mizzey-site')),
            // FR-004: sign-up codes, asked by visitors with no account, on a cap of their own.
            'email_sends_signup' => new Limit('email_sends_signup', Limit::STORE, 200, 3600, $labels['email_sends_signup'], __('Please try again in a few minutes.', 'mizzey-site')),
        ] + self::orders() + RequestLimits::limits(); // Slices 5 and 4 declare theirs where they are applied.
    }

    /**
     * Slice 5: the limits on orders (OrderLimits applies them). An open cash order has no window of its own, so its
     * window is how far back orders are counted.
     *
     * @return array<string,Limit>
     */
    private static function orders(): array
    {
        $limits = [
            new Limit('open_orders_phone', Limit::PHONE, 3, self::MAX_WINDOW, __('Open cash on delivery orders that stop another one in cash', 'mizzey-site')),
            new Limit('open_orders_email', Limit::EMAIL, 3, self::MAX_WINDOW, __('Open cash on delivery orders that stop another one in cash', 'mizzey-site')),
            new Limit('cod_failed_deliveries', Limit::PHONE, 2, 5184000, __('Failed deliveries that stop cash on delivery', 'mizzey-site')),
            new Limit('cancellations_phone', Limit::PHONE, 3, 86400, __('Cancellations by the customer, more than the number stops new orders', 'mizzey-site')),
            new Limit('cancellations_email', Limit::EMAIL, 3, 86400, __('Cancellations by the customer, more than the number stops new orders', 'mizzey-site')),
            new Limit('cancellations_account', Limit::ACCOUNT, 3, 86400, __('Cancellations by the customer, more than the number stops new orders', 'mizzey-site')),
        ];

        return array_column($limits, null, 'name');
    }

    /**
     * The labels staff read on the Limits screen, in English (the admin area's words).
     *
     * @return array<string,string>
     */
    public static function labels(): array
    {
        return [
            'sign_in_network'    => __('Failed sign-ins from one network', 'mizzey-site'),
            'email_sends'        => __('Sign-in links and email change codes sent by the store', 'mizzey-site'),
            'email_sends_signup' => __('Sign-up codes sent by the store', 'mizzey-site'),
        ];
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
     * What a form sent, as the settings to keep: for each known limit, only the number or window that differs from its
     * declared default, so a later change of a default still reaches every value the store left alone. A value left
     * empty keeps the default; a value that is not a whole number above zero, or is above its ceiling, is invalid and
     * its limit's label is listed.
     *
     * @param array<string,Limit> $definitions
     * @param array<string,mixed> $posted name => {number, window in seconds}
     * @return array{stored: array<string,array<string,int>>, invalid: list<string>}
     */
    public static function changes(array $definitions, array $posted): array
    {
        $stored  = [];
        $invalid = [];
        foreach ($definitions as $name => $limit) {
            $setting = is_array($posted[$name] ?? null) ? $posted[$name] : [];
            $row     = [];
            foreach (['number' => [self::MAX_NUMBER, $limit->number], 'window' => [self::MAX_WINDOW, $limit->window]] as $field => [$max, $default]) {
                $raw = $setting[$field] ?? null;
                if ($raw === null || $raw === '') {
                    continue;
                }
                $value = self::whole($raw, $max);
                if ($value === null) {
                    $invalid[] = $limit->label;
                } elseif ($value !== $default) {
                    $row[$field] = $value;
                }
            }
            if ($row !== []) {
                $stored[$name] = $row;
            }
        }

        return ['stored' => $stored, 'invalid' => array_values(array_unique($invalid))];
    }

    /**
     * Keeps what a form sent when every value is valid, and changes nothing otherwise.
     *
     * @param array<string,mixed> $posted name => {number, window in seconds}
     * @return list<string> the labels of the limits with an invalid value; empty when the settings were kept
     */
    public static function save(array $posted): array
    {
        $changes = self::changes(self::definitions(), $posted);
        if ($changes['invalid'] === []) {
            update_option(self::OPTION, $changes['stored'], true);
        }

        return $changes['invalid'];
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
