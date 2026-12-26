<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\SecondRelease;

use MizzeySite\Admin\StoreFrame;
use MizzeySite\Admin\StoreSection;

defined('ABSPATH') || exit;

/**
 * The second release's switch. The contracted second-release rows (S2) are built now and released after go-live
 * (SOW: within 45 days of it). Until the switch is on, nothing of them is offered to customers or staff.
 *
 * CoreX, Site and security, Second release (`manage_options`). Off by default. The setting stays registered, so its
 * cleaning rule runs on every save, and is kept by a handler of its own (specs/092).
 *
 * See specs/047-second-release.
 */
final class ReleaseSwitch
{
    public const OPTION = 'mizzey_second_release';
    /** The name the setting is registered under. */
    public const PAGE   = 'mizzey-second-release';
    public const ACTION = 'mizzey_second_release_save';

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'settings']);
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
    }

    public static function on(): bool
    {
        return get_option(self::OPTION, 'no') === 'yes';
    }

    public static function settings(): void
    {
        register_setting(self::PAGE, self::OPTION, ['type' => 'string', 'default' => 'no', 'sanitize_callback' => static fn ($v): string => $v === 'yes' ? 'yes' : 'no']);
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        printf('<form class="mizzey-settings__form" method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Second release', 'mizzey-site') . '</h2>';
        echo '<p>' . esc_html__('Reorder, account deletion and data export requests, notification preferences, and the customer lifetime figures. Built, and released to customers and staff only when this is on.', 'mizzey-site') . '</p>';
        printf(
            '<p><label class="mizzey-settings__tick"><input type="checkbox" name="%s" value="yes"%s> %s</label></p>',
            esc_attr(self::OPTION),
            checked(self::on(), true, false),
            esc_html__('The second release is live', 'mizzey-site')
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the outcome of a save, shown back.
        StoreFrame::save(__('Save', 'mizzey-site'), 'release', isset($_GET['saved']) ? [__('Saved.', 'mizzey-site'), true] : null);
        echo '</section></form>';
    }

    public static function save(): void
    {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to change this setting.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        update_option(self::OPTION, isset($_POST[self::OPTION]) ? wp_unslash($_POST[self::OPTION]) : ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the registered rule makes it yes or no.
        wp_safe_redirect(StoreSection::address(StoreSection::SITE, 'release', ['saved' => '1']) . '#mizzey-answer-release');
        exit;
    }
}
