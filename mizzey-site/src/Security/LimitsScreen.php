<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

use MizzeySite\Admin\StoreFrame;
use MizzeySite\Admin\StoreSection;

defined('ABSPATH') || exit;

/**
 * CoreX, Site and security, Limits and bot check: the store changes each limit's number and window without a developer (spec 070: "each number
 * is a setting the store can change"), and staff see the address the store reads for them, the real-address check of
 * FR-000: from two devices on two networks the two addresses differ; when the line says the address is the proxy's
 * or the server's, the limits by address are off until the server passes the visitor's address (V-01).
 *
 * The screen also shows what the limits refused in the last 24 hours (SecuritySummary) and keeps the roles that receive the
 * daily summary and the burst alert (SecurityAlerts).
 *
 * Staff screen, English only (ADM-159), the content of a tab of StoreSection. The form posts to admin-post.php with
 * its nonce; LimitSettings keeps it. A value that is refused is marked in its row and nothing is saved.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1, and specs/092-mizzey-admin-section.
 */
final class LimitsScreen
{
    public const PAGE   = StoreSection::SITE;
    public const ACTION = 'mizzey_limits_save';
    public const CAP    = 'manage_options';

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAP)) {
            return;
        }
        self::address();
        self::lastDay();
        $limits = LimitSettings::all();
        if ($limits === []) {
            echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Limits', 'mizzey-site') . '</h2><p>' . esc_html__('No limits are set up yet.', 'mizzey-site') . '</p></section>';
            TurnstileSettings::section();

            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the outcome of a save, shown back.
        $refused = isset($_GET['refused']) && is_string($_GET['refused']) ? explode(',', sanitize_text_field(wp_unslash($_GET['refused']))) : [];
        $answer  = match (true) {
            isset($_GET['invalid']) => [__('Nothing was saved. Each number and window must be a whole number above zero, within its limit, or left empty for the recommended value.', 'mizzey-site'), false],
            ($_GET['saved'] ?? '') === '1' => [__('Saved.', 'mizzey-site'), true],
            default => null,
        };
        // phpcs:enable
        printf('<form class="mizzey-settings__form" method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Limits', 'mizzey-site') . '</h2><p>'
            . esc_html__('Each limit allows a number of requests in a window of minutes. Past the number, the request is refused until the window ends; page views are refused for one full window. A value left empty keeps the recommended one. A window that is not a whole number of minutes is shown in seconds.', 'mizzey-site') . '</p>';
        printf('<div class="mizzey-settings__table" role="region" tabindex="0" aria-label="%s">', esc_attr__('Limits', 'mizzey-site'));
        echo '<table class="widefat striped mizzey-settings__limits"><thead><tr><th scope="col">' . esc_html__('Limit', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Counted by', 'mizzey-site') . '</th><th scope="col">' . esc_html__('Number', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Window', 'mizzey-site') . '</th></tr></thead><tbody>';
        foreach ($limits as $name => $limit) {
            $minutes = $limit->window % MINUTE_IN_SECONDS === 0;
            // On a phone each limit is a block and the headings are not shown, so a cell carries its own.
            printf(
                '<tr><td>%s</td><td data-label="%s">%s</td><td data-label="%s">',
                esc_html($limit->label),
                esc_attr__('Counted by', 'mizzey-site'),
                esc_html(self::counted($limit->key)),
                esc_attr__('Number', 'mizzey-site')
            );
            /* translators: %s: the limit's name. */
            self::box($name, 'number', $limit->number, false, sprintf(__('Number for %s', 'mizzey-site'), $limit->label), $refused);
            printf('</td><td data-label="%s">', esc_attr__('Window', 'mizzey-site'));
            self::box($name, 'window', $minutes ? intdiv($limit->window, MINUTE_IN_SECONDS) : $limit->window, $minutes, sprintf(
                $minutes
                    /* translators: %s: the limit's name. */
                    ? __('Window in minutes for %s', 'mizzey-site')
                    /* translators: %s: the limit's name. */
                    : __('Window in seconds for %s', 'mizzey-site'),
                $limit->label
            ), $refused);
            printf('<input type="hidden" name="limits[%s][unit]" value="%s"></td></tr>', esc_attr($name), $minutes ? 'minutes' : 'seconds');
        }
        echo '</tbody></table></div></section>';
        self::roles();
        StoreFrame::save(__('Save the limits', 'mizzey-site'), 'limits', $answer);
        echo '</form>';
        TurnstileSettings::section();
    }

    /** One number of a row, with its unit when it is a window, and the reason under it when it was refused. */
    private static function box(string $name, string $field, int $value, bool $minutes, string $label, array $refused): void
    {
        $id    = 'mizzey-limit-' . $name . '-' . $field;
        $wrong = in_array($name . '.' . $field, $refused, true);
        printf(
            '<input type="number" min="1" max="%d" step="1" id="%s" name="limits[%s][%s]" value="%d" aria-label="%s"%s>%s',
            self::most($field, $minutes),
            esc_attr($id),
            esc_attr($name),
            esc_attr($field),
            $value,
            esc_attr($label),
            $wrong ? ' aria-invalid="true" aria-describedby="' . esc_attr($id . '-why') . '"' : '',
            $field === 'number' ? '' : ' ' . esc_html($minutes ? __('minutes', 'mizzey-site') : __('seconds', 'mizzey-site'))
        );
        if ($wrong) {
            printf('<span class="mizzey-settings__refusal" id="%s">%s</span>', esc_attr($id . '-why'), esc_html(self::reason($field, $minutes)));
        }
    }

    private static function most(string $field, bool $minutes): int
    {
        return $field === 'number' ? LimitSettings::MAX_NUMBER : ($minutes ? intdiv(LimitSettings::MAX_WINDOW, MINUTE_IN_SECONDS) : LimitSettings::MAX_WINDOW);
    }

    private static function reason(string $field, bool $minutes): string
    {
        /* translators: %d: the largest number the box takes. */
        return sprintf(__('What was typed here was refused. Write a whole number from 1 to %d, or leave it empty for the recommended value.', 'mizzey-site'), self::most($field, $minutes));
    }

    /** The screen's form, sent by the owner with its nonce. */
    public static function save(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to change the limits.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $posted  = isset($_POST['limits']) && is_array($_POST['limits']) ? wp_unslash($_POST['limits']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated as a whole number by LimitSettings.
        $refused = self::keep($posted, isset($_POST['alert_roles_shown']) ? wp_unslash($_POST['alert_roles'] ?? []) : null); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- SecurityAlerts keeps only the roles it offers.
        $query   = $refused === [] ? ['saved' => '1'] : ['invalid' => '1', 'refused' => implode(',', array_keys($refused))];
        $place   = $refused === [] ? 'mizzey-answer-limits' : 'mizzey-limit-' . str_replace('.', '-', (string) array_key_first($refused));
        wp_safe_redirect(StoreSection::address(self::PAGE, 'limits', $query) . '#' . $place);
        exit;
    }

    /**
     * Keeps the whole form, or nothing when one value is refused. A window arrives in its row's unit and is kept in
     * seconds.
     *
     * @param array<mixed> $posted
     * @param mixed $roles the roles ticked, or null when the form did not show them
     * @return array<string,string> "limit.number" or "limit.window" => why it was refused; empty when all was kept
     */
    public static function keep(array $posted, mixed $roles): array
    {
        $values  = self::seconds($posted);
        $refused = [];
        if (LimitSettings::save($values) === []) {
            if ($roles !== null) {
                SecurityAlerts::save($roles);
            }

            return [];
        }
        // LimitSettings names the limits; asked about one value at a time, it names the value.
        foreach (LimitSettings::definitions() as $name => $limit) {
            foreach (['number', 'window'] as $field) {
                if (LimitSettings::changes([$name => $limit], [$name => [$field => $values[$name][$field] ?? '']])['invalid'] !== []) {
                    $refused[$name . '.' . $field] = self::reason($field, ($posted[$name]['unit'] ?? 'minutes') !== 'seconds');
                }
            }
        }

        return $refused;
    }

    /**
     * The form's rows with each window in seconds: a window in minutes is multiplied, a window in seconds is kept as it
     * is, and a value that is not a whole number is passed on for LimitSettings to refuse.
     *
     * @param array<mixed> $posted
     * @return array<string,array{number:mixed,window:mixed}>
     */
    public static function seconds(array $posted): array
    {
        $values = [];
        foreach ($posted as $name => $setting) {
            if (! is_string($name) || ! is_array($setting)) {
                continue;
            }
            $window = is_scalar($setting['window'] ?? null) ? trim((string) $setting['window']) : '';
            if ($window !== '' && ($setting['unit'] ?? 'minutes') !== 'seconds') {
                $minutes = filter_var($window, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $window  = $minutes === false ? $window : (string) ($minutes * MINUTE_IN_SECONDS);
            }
            $values[sanitize_key($name)] = [
                'number' => is_scalar($setting['number'] ?? null) ? trim((string) $setting['number']) : '',
                'window' => $window,
            ];
        }

        return $values;
    }

    /** The real-address check: the address the store reads for the person looking, and whether it is a visitor's. */
    private static function address(): void
    {
        $address = VisitorAddress::current();
        $line    = VisitorAddress::isReal($address)
            /* translators: %s: a network address. */
            ? sprintf(__('The store reads your address as %s, a visitor address: the limits by address are on.', 'mizzey-site'), $address)
            /* translators: %s: a network address, or nothing. */
            : sprintf(__('The store reads your address as %s, which is the proxy\'s or the server\'s own: the limits by address are off until the server passes the visitor\'s address.', 'mizzey-site'), $address === '' ? '-' : $address);
        printf('<div class="notice notice-%s inline"><p>%s</p></div>', VisitorAddress::isReal($address) ? 'info' : 'warning', esc_html($line));
    }

    /** What the limits refused in the last 24 hours, the figures of the daily summary. */
    private static function lastDay(): void
    {
        $summary = SecuritySummary::last24Hours(time());
        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Last 24 hours', 'mizzey-site') . '</h2>';
        if ($summary['limits'] === []) {
            echo '<p>' . esc_html__('No request was refused.', 'mizzey-site') . '</p>';
        } else {
            printf('<div class="mizzey-settings__table" role="region" tabindex="0" aria-label="%s">', esc_attr__('Last 24 hours', 'mizzey-site'));
            echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Limit', 'mizzey-site') . '</th><th scope="col">'
                . esc_html__('Requests', 'mizzey-site') . '</th><th scope="col">' . esc_html__('Note', 'mizzey-site') . '</th></tr></thead><tbody>';
            foreach ($summary['limits'] as $limit) {
                printf('<tr><td>%s</td><td>%d</td><td>%s</td></tr>', esc_html($limit['label']), (int) $limit['refusals'], esc_html($limit['marked'] ? SecuritySummary::mark($limit['peak']) : ''));
            }
            echo '</tbody></table></div>';
        }
        echo '<p>' . esc_html(SecuritySummary::lockouts($summary)) . '</p></section>';
    }

    /** Who receives the daily summary and the burst alert. */
    private static function roles(): void
    {
        $named = SecurityAlerts::roles();
        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Alerts', 'mizzey-site') . '</h2><fieldset><legend>'
            . esc_html__('Everyone with a role ticked here receives the daily summary and the alert when one limit refuses many requests at once. With none ticked, administrators receive them.', 'mizzey-site')
            . '</legend><input type="hidden" name="alert_roles_shown" value="1">';
        foreach (SecurityAlerts::offered() as $role => $name) {
            printf('<p><label class="mizzey-settings__tick"><input type="checkbox" name="alert_roles[]" value="%s"%s> %s</label></p>', esc_attr($role), checked(in_array($role, $named, true), true, false), esc_html($name));
        }
        echo '</fieldset></section>';
    }

    private static function counted(string $key): string
    {
        return match ($key) {
            Limit::ADDRESS => __('Network address', 'mizzey-site'),
            Limit::ACCOUNT => __('Account', 'mizzey-site'),
            Limit::PHONE   => __('Phone number', 'mizzey-site'),
            Limit::ORDER   => __('Order number', 'mizzey-site'),
            Limit::STORE   => __('Whole store', 'mizzey-site'),
            default        => __('Email', 'mizzey-site'),
        };
    }
}
