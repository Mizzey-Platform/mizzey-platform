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
        }
        self::address();
        $limits = LimitSettings::all();
        if ($limits === []) {
            echo '<p>' . esc_html__('No limits are set up yet.', 'mizzey-site') . '</p>';
            TurnstileSettings::section();
            echo '</div>';

            return;
        }
        echo '<p>' . esc_html__('Each limit allows a number of requests in a window of minutes. Past the number, the request is refused until the window ends. A value left empty or not a whole number above zero keeps the recommended one.', 'mizzey-site') . '</p>';
        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__('Limit', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Counted by', 'mizzey-site') . '</th><th scope="col">' . esc_html__('Number', 'mizzey-site') . '</th><th scope="col">'
            . esc_html__('Window (minutes)', 'mizzey-site') . '</th></tr></thead><tbody>';
        foreach ($limits as $name => $limit) {
            printf(
                '<tr><td>%s</td><td>%s</td><td><input type="number" min="1" max="%d" step="1" name="limits[%s][number]" value="%d" aria-label="%s"></td>'
                . '<td><input type="number" min="1" max="%d" step="1" name="limits[%s][window]" value="%d" aria-label="%s"></td></tr>',
                esc_html($limit->label),
                esc_html(self::counted($limit->key)),
                LimitSettings::MAX_NUMBER,
                esc_attr($name),
                $limit->number,
                /* translators: %s: the limit's name. */
                esc_attr(sprintf(__('Number for %s', 'mizzey-site'), $limit->label)),
                intdiv(LimitSettings::MAX_WINDOW, MINUTE_IN_SECONDS),
                esc_attr($name),
                max(1, intdiv($limit->window, MINUTE_IN_SECONDS)),
                /* translators: %s: the limit's name. */
                esc_attr(sprintf(__('Window in minutes for %s', 'mizzey-site'), $limit->label))
            );
        }
        echo '</tbody></table>';
        submit_button(__('Save the limits', 'mizzey-site'));
        echo '</form>';
        TurnstileSettings::section();
        echo '</div>';
    }

    /** The screen's form, sent by staff with its nonce; windows arrive in minutes and are kept in seconds. */
    public static function save(): void
    {
        if (! current_user_can(self::CAP)) {
            wp_die(esc_html__('You are not allowed to change the limits.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $posted = isset($_POST['limits']) && is_array($_POST['limits']) ? wp_unslash($_POST['limits']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is validated as a whole number by LimitSettings.
        $values = [];
        foreach ($posted as $name => $setting) {
            if (! is_string($name) || ! is_array($setting)) {
                continue;
            }
            $minutes = filter_var($setting['window'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $values[sanitize_key($name)] = [
                'number' => is_scalar($setting['number'] ?? null) ? (string) $setting['number'] : null,
                'window' => $minutes === false ? null : (string) ($minutes * MINUTE_IN_SECONDS),
            ];
        }
        LimitSettings::save($values);
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'saved' => '1'], admin_url('admin.php')));
        exit;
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

    private static function counted(string $key): string
    {
        return match ($key) {
            Limit::ADDRESS => __('Network address', 'mizzey-site'),
            Limit::ACCOUNT => __('Account', 'mizzey-site'),
            Limit::PHONE   => __('Phone number', 'mizzey-site'),
            default        => __('Email', 'mizzey-site'),
        };
    }
}
