<?php

/**
 * The store's own settings pages under the CoreX menu, as one list (ADM-159, ROLE-09; specs/092).
 *
 * The menu, the frame, the old addresses and the tests all read this list and nothing else. A page has an address, a
 * title, one line and its tabs. A tab has a name, the method that prints its content, the capability that opens it
 * (its screen's own) and the address its screen had before, which is sent on to the tab.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

use MizzeySite\Emails\Transport;
use MizzeySite\SecondRelease\ReleaseSwitch;
use MizzeySite\Security\LimitsScreen;
use MizzeySite\Security\SiteCredit;
use MizzeySite\Security\StaffActivityScreen;

defined('ABSPATH') || exit;

final class StoreSection
{
    /** Site and security. A page's address starts with "corex-", which is how CoreX knows to load its look there. */
    public const SITE = 'corex-mizzey-site';

    private const OWNER = 'manage_options';

    /**
     * The pages in the menu's order, by address.
     *
     * @return array<string, array{title: string, line: string, tabs: array<string, array{name: string, draws: array{class-string, string}, cap: string, old: string}>}>
     */
    public static function pages(): array
    {
        return [
            self::SITE => [
                'title' => __('Site and security', 'mizzey-site'),
                'line' => __('The limits, the log, email and what is released', 'mizzey-site'),
                'tabs' => [
                    'limits' => self::tab(__('Limits and bot check', 'mizzey-site'), LimitsScreen::class, LimitsScreen::CAP, 'admin.php?page=mizzey-limits'),
                    'activity' => self::tab(__('Activity log', 'mizzey-site'), StaffActivityScreen::class, StaffActivityScreen::CAP, 'users.php?page=mizzey-activity-log'),
                    'email' => self::tab(__('Email delivery', 'mizzey-site'), Transport::class, self::OWNER, 'options-general.php?page=mizzey-email-delivery'),
                    'release' => self::tab(__('Second release', 'mizzey-site'), ReleaseSwitch::class, self::OWNER, 'options-general.php?page=mizzey-second-release'),
                    'credit' => self::tab(__('Site credit', 'mizzey-site'), SiteCredit::class, SiteCredit::CAPABILITY, 'options-general.php?page=mizzey-site-credit'),
                ],
            ],
        ];
    }

    /**
     * The tabs of a page the signed-in user may open, in order.
     *
     * @return array<string, array{name: string, draws: array{class-string, string}, cap: string, old: string}>
     */
    public static function open(string $page): array
    {
        return array_filter(self::pages()[$page]['tabs'] ?? [], static fn (array $tab): bool => current_user_can($tab['cap']));
    }

    /**
     * The full address of a tab. Every address our code writes to one of these tabs comes from here.
     *
     * @param array<mixed> $query the rest of the query; it cannot change the page or the tab
     */
    public static function address(string $page, string $tab, array $query = []): string
    {
        return admin_url('admin.php?' . http_build_query(['page' => $page, 'tab' => $tab] + $query, '', '&'));
    }

    /**
     * Where a request for an old address goes, or null when it is not one, or not one this user may open. WordPress opened
     * each old page at admin.php too, whatever menu it was in.
     */
    public static function moved(string $script, array $query): ?string
    {
        $asked = $query['page'] ?? null;
        foreach (is_string($asked) ? self::pages() : [] as $page => $details) {
            foreach ($details['tabs'] as $tab => $entry) {
                [$place, $slug] = explode('?page=', $entry['old']);
                if ($slug === $asked && in_array($script, [$place, 'admin.php'], true) && current_user_can($entry['cap'])) {
                    return self::address($page, $tab, $query);
                }
            }
        }

        return null;
    }

    /** @return array{name: string, draws: array{class-string, string}, cap: string, old: string} */
    private static function tab(string $name, string $class, string $cap, string $old): array
    {
        return ['name' => $name, 'draws' => [$class, 'render'], 'cap' => $cap, 'old' => $old];
    }
}
