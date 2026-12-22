<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * WooCommerce, Limits: the store changes each limit's number and window without a developer (spec 070: "each number
 * is a setting the store can change"), and staff see the address the store reads for them, the real-address check of
 * FR-000: from two devices on two networks the two addresses differ; when the line says the address is the proxy's
 * or the server's, the limits by address are off until the server passes the visitor's address (V-01).
 *
 * The screen also shows what the limits refused in the last 24 hours (SecuritySummary) and keeps the roles that receive the
 * daily summary and the burst alert (SecurityAlerts).
 *
 * Staff screen, English only (ADM-159). The form posts to admin-post.php with its nonce; LimitSettings keeps it.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class LimitsScreen
{
    public const PAGE   = 'mizzey-limits';
    public const ACTION = 'mizzey_limits_save';
    public const CAP    = 'manage_options';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 60);
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
    }

    public static function menu(): void
    {
        add_submenu_page('woocommerce', __('Limits', 'mizzey-site'), __('Limits', 'mizzey-site'), self::CAP, self::PAGE, [self::class, 'render']);
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAP)) {
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('Limits', 'mizzey-site') . '</h1>';
        if (isset($_GET['saved'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-success"><p>' . esc_html__('Saved.', 'mizzey-site') . '</p></div>';
        } elseif (isset($_GET['invalid'])) { // phpcs:ignore WordPress.Security.NonceVerification
            echo '<div class="notice notice-error"><p>' . esc_html__('Nothing was saved. Each number and window must be a whole number above zero, within its limit, or left empty for the recommended value.', 'mizzey-site') . '</p></div>';
        }
        self::address();
        self::lastDay();
        $limits = LimitSettings::all();
        if ($limits === []) {
            echo '<p>' . esc_html__('No limits are set up yet.', 'mizzey-site') . '</p>';
            TurnstileSettings::section();
            echo '</div>';

            return;
        }
        echo '<p>' . esc_html__('Each limit allows a number of requests in a window of minutes. Past the number, the request is refused until the window ends; page views are refused for one full window. A value left empty keeps the recommended one. A window that is not a whole number of minutes is shown in seconds.', 'mizzey-site') . '</p>';
        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Limit', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Counted by', 'mizzey-site') . '</th><th scope="col">' . esc_html__('Number', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Window', 'mizzey-site') . '</th></tr></thead><tbody>';
        foreach ($limits as $name => $limit) {
            $minutes = $limit->window % MINUTE_IN_SECONDS === 0;
            printf(
                '<tr><td>%s</td><td>%s</td><td><input type="number" min="1" max="%d" step="1" name="limits[%s][number]" value="%d" aria-label="%s"></td>'
                . '<td><input type="number" min="1" max="%d" step="1" name="limits[%s][window]" value="%d" aria-label="%s">'
                . ' <input type="hidden" name="limits[%s][unit]" value="%s">%s</td></tr>',
                esc_html($limit->label),
                esc_html(self::counted($limit->key)),
                LimitSettings::MAX_NUMBER,
                esc_attr($name),
                $limit->number,
                /* translators: %s: the limit's name. */
                esc_attr(sprintf(__('Number for %s', 'mizzey-site'), $limit->label)),
                $minutes ? intdiv(LimitSettings::MAX_WINDOW, MINUTE_IN_SECONDS) : LimitSettings::MAX_WINDOW,
                esc_attr($name),
                $minutes ? intdiv($limit->window, MINUTE_IN_SECONDS) : $limit->window,
                esc_attr(sprintf(
                    $minutes
                        /* translators: %s: the limit's name. */
                        ? __('Window in minutes for %s', 'mizzey-site')
                        /* translators: %s: the limit's name. */
                        : __('Window in seconds for %s', 'mizzey-site'),
                    $limit->label
                )),
                esc_attr($name),
                $minutes ? 'minutes' : 'seconds',
                esc_html($minutes ? __('minutes', 'mizzey-site') : __('seconds', 'mizzey-site'))
            );
        }
        echo '</tbody></table>';
        self::roles();
        submit_button(__('Save the limits', 'mizzey-site'));
        echo '</form>';
        TurnstileSettings::section();
        echo '</div>';
    }

    /** The screen's form, sent by the owner with its nonce; a window arrives in its row's unit and is kept in seconds. */
    public static function save(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to change the limits.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $posted  = isset($_POST['limits']) && is_array($_POST['limits']) ? wp_unslash($_POST['limits']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated as a whole number by LimitSettings.
        $invalid = LimitSettings::save(self::seconds($posted));
        if ($invalid === [] && isset($_POST['alert_roles_shown'])) {
            SecurityAlerts::save(isset($_POST['alert_roles']) ? wp_unslash($_POST['alert_roles']) : []); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- SecurityAlerts keeps only the roles it offers.
        }
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, ($invalid === [] ? 'saved' : 'invalid') => '1'], admin_url('admin.php')));
        exit;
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
        echo '<h2>' . esc_html__('Last 24 hours', 'mizzey-site') . '</h2>';
        if ($summary['limits'] === []) {
            echo '<p>' . esc_html__('No request was refused.', 'mizzey-site') . '</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Limit', 'mizzey-site') . '</th><th scope="col">'
                . esc_html__('Requests', 'mizzey-site') . '</th><th scope="col">' . esc_html__('Note', 'mizzey-site') . '</th></tr></thead><tbody>';
            foreach ($summary['limits'] as $limit) {
                printf('<tr><td>%s</td><td>%d</td><td>%s</td></tr>', esc_html($limit['label']), (int) $limit['refusals'], esc_html($limit['marked'] ? SecuritySummary::mark($limit['peak']) : ''));
            }
            echo '</tbody></table>';
        }
        echo '<p>' . esc_html(SecuritySummary::lockouts($summary)) . '</p>';
    }

    /** Who receives the daily summary and the burst alert. */
    private static function roles(): void
    {
        $named = SecurityAlerts::roles();
        echo '<h2>' . esc_html__('Alerts', 'mizzey-site') . '</h2><fieldset><legend>'
            . esc_html__('Everyone with a role ticked here receives the daily summary and the alert when one limit refuses many requests at once. With none ticked, administrators receive them.', 'mizzey-site')
            . '</legend><input type="hidden" name="alert_roles_shown" value="1">';
        foreach (SecurityAlerts::offered() as $role => $name) {
            printf('<p><label><input type="checkbox" name="alert_roles[]" value="%s"%s> %s</label></p>', esc_attr($role), checked(in_array($role, $named, true), true, false), esc_html($name));
        }
        echo '</fieldset>';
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
