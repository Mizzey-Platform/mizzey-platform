<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * Reserved usernames (spec 070, FR-003): no account may be created or renamed to admin, administrator, root, mizzey,
 * support, or a name on the store's staff names list (the filter `mizzey_reserved_usernames`).
 *
 * WordPress refuses a login on its `illegal_user_logins` list when an account is created and when one is saved, and
 * WooCommerce picks another generated username when the one it made is refused, so a shopper is never stopped. A
 * reserved name an account already holds is left off the list, so that account can still be saved; the security check
 * reports every such account (`reserved_usernames`) for staff to rename.
 *
 * Register ids: NFR-05. See specs/070-launch-security, slice 3.
 */
final class ReservedUsernames
{
    private const NAMES = ['admin', 'administrator', 'root', 'mizzey', 'support'];

    public static function register(): void
    {
        add_filter('illegal_user_logins', [self::class, 'illegal']);
    }

    /**
     * The reserved names, in lower case: the five of FR-003 and the store's staff names list.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        $names = apply_filters('mizzey_reserved_usernames', self::NAMES);
        $names = array_map(static fn ($name): string => strtolower(trim((string) $name)), is_array($names) ? $names : []);

        return array_values(array_unique(array_filter([...self::NAMES, ...$names], static fn (string $name): bool => $name !== '')));
    }

    public static function reserved(string $login): bool
    {
        return in_array(strtolower(trim($login)), self::names(), true);
    }

    /**
     * WordPress's list of refused logins, with every reserved name no account holds yet.
     *
     * @param mixed $logins
     * @return list<string>
     */
    public static function illegal($logins): array
    {
        $logins = is_array($logins) ? array_values(array_map('strval', $logins)) : [];
        foreach (self::names() as $name) {
            if (! username_exists($name) && ! in_array($name, $logins, true)) {
                $logins[] = $name;
            }
        }

        return $logins;
    }

    /**
     * The logins of the accounts that hold a reserved name.
     *
     * @return list<string>
     */
    public static function existing(): array
    {
        return array_values(array_filter(self::names(), static fn (string $name): bool => username_exists($name) !== false));
    }
}
