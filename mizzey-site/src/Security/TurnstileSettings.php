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
 * Where the Turnstile keys come from: wp-config constants first, then the store's setting on CoreX, Site and
 * security, Limits and bot check. The repository holds no key; builds and tests use Cloudflare's published test keys. Guest checkout may have its own
 * invisible widget's pair, and uses the managed pair when it has none. A pair with one half missing is no pair, and no
 * pair means the challenge is off (the forms carry nothing and the server checks nothing).
 *
 * The section on that tab is staff text, English only (ADM-159). The secret is write-only: the screen never
 * prints it, and an empty secret field keeps the one saved.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 2 (FR-001).
 */
final class TurnstileSettings
{
    public const OPTION = 'mizzey_turnstile';
    public const ACTION = 'mizzey_turnstile_save';

    private const CONSTANTS = [
        'managed'   => ['MIZZEY_TURNSTILE_SITE_KEY', 'MIZZEY_TURNSTILE_SECRET_KEY'],
        'invisible' => ['MIZZEY_TURNSTILE_INVISIBLE_SITE_KEY', 'MIZZEY_TURNSTILE_INVISIBLE_SECRET_KEY'],
    ];

    private const FIELDS = [
        'managed'   => ['site', 'secret'],
        'invisible' => ['invisible_site', 'invisible_secret'],
    ];

    public static function register(): void
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
    }

    /**
     * The pair a mode uses.
     *
     * @return array{site:string,secret:string}
     */
    public static function keys(string $mode): array
    {
        $mode = $mode === 'invisible' ? 'invisible' : 'managed';
        $pair = self::fromConstants($mode) ?? self::fromSetting($mode);
        if ($pair === null && $mode === 'invisible') {
            return self::keys('managed');
        }

        return $pair ?? ['site' => '', 'secret' => ''];
    }

    public static function ready(string $mode): bool
    {
        return self::keys($mode)['site'] !== '';
    }

    /** Where the managed pair comes from, for the screen: the server's file, the setting, or nowhere. */
    public static function source(): string
    {
        if (self::fromConstants('managed') !== null) {
            return 'constants';
        }

        return self::fromSetting('managed') !== null ? 'setting' : 'none';
    }

    /** The keys, as their own form on the tab of the limits. */
    public static function section(): void
    {
        $stored = self::stored();
        $line = match (self::source()) {
            'constants' => __('The keys are set in the server\'s configuration file, which wins over the keys below.', 'mizzey-site'),
            'setting'   => __('The bot check is on with the keys below.', 'mizzey-site'),
            default     => __('No keys are set: the bot check is off and the forms ask nothing.', 'mizzey-site'),
        };
        printf('<form class="mizzey-settings__form" method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::ACTION));
        wp_nonce_field(self::ACTION);
        echo '<section class="corex-surface mizzey-settings__card"><h2>' . esc_html__('Bot check (Cloudflare Turnstile)', 'mizzey-site') . '</h2>';
        printf('<div class="notice notice-%s inline"><p>%s</p></div>', self::source() === 'none' ? 'warning' : 'info', esc_html($line));
        echo '<p>' . esc_html__('The site key is public. The secret is never shown again: leave it empty to keep the one saved. The invisible pair is for guest checkout and may be left empty to use the first pair.', 'mizzey-site') . '</p>';
        echo '<div class="mizzey-settings__pairs">';
        $rows = [
            'site'             => __('Site key', 'mizzey-site'),
            'secret'           => __('Secret key', 'mizzey-site'),
            'invisible_site'   => __('Invisible site key (guest checkout)', 'mizzey-site'),
            'invisible_secret' => __('Invisible secret key (guest checkout)', 'mizzey-site'),
        ];
        foreach ($rows as $field => $label) {
            $secret = str_ends_with($field, 'secret');
            $kept   = $secret && ($stored[$field] ?? '') !== '';
            printf(
                '<p class="corex-field mizzey-settings__field"><label for="mizzey-turnstile-%1$s">%2$s</label><input type="%3$s" id="mizzey-turnstile-%1$s" name="turnstile[%1$s]" value="%4$s" autocomplete="off"%5$s>%6$s</p>',
                esc_attr($field),
                esc_html($label),
                $secret ? 'password' : 'text',
                $secret ? '' : esc_attr($stored[$field] ?? ''),
                $kept ? ' aria-describedby="' . esc_attr('mizzey-turnstile-' . $field . '-kept') . '"' : '',
                $kept ? '<span class="description" id="' . esc_attr('mizzey-turnstile-' . $field . '-kept') . '">' . esc_html__('Saved, not shown.', 'mizzey-site') . '</span>' : ''
            );
        }
        echo '</div>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the outcome of a save, shown back.
        StoreFrame::save(__('Save the keys', 'mizzey-site'), 'keys', ($_GET['saved'] ?? '') === 'keys' ? [__('Saved.', 'mizzey-site'), true] : null, false);
        echo '</section></form>';
    }

    public static function save(): void
    {
        if (! current_user_can(LimitsScreen::CAP)) {
            wp_die(esc_html__('You are not allowed to change the limits.', 'mizzey-site'), '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);
        $posted = isset($_POST['turnstile']) && is_array($_POST['turnstile']) ? wp_unslash($_POST['turnstile']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitised below.
        self::keep($posted);
        wp_safe_redirect(StoreSection::address(LimitsScreen::PAGE, 'limits', ['saved' => 'keys']) . '#mizzey-answer-keys');
        exit;
    }

    /** @param array<mixed> $posted */
    public static function keep(array $posted): void
    {
        $values = self::stored();
        foreach (['site', 'secret', 'invisible_site', 'invisible_secret'] as $field) {
            $value = is_string($posted[$field] ?? null) ? sanitize_text_field($posted[$field]) : '';
            if (str_ends_with($field, 'secret') && $value === '') {
                continue; // An empty secret keeps the one saved.
            }
            $values[$field] = $value;
        }
        update_option(self::OPTION, $values, false);
    }

    /** @return array{site:string,secret:string}|null */
    private static function fromConstants(string $mode): ?array
    {
        [$site, $secret] = self::CONSTANTS[$mode];
        if (! defined($site) || ! defined($secret)) {
            return null;
        }

        return self::pair(constant($site), constant($secret));
    }

    /** @return array{site:string,secret:string}|null */
    private static function fromSetting(string $mode): ?array
    {
        [$site, $secret] = self::FIELDS[$mode];
        $stored          = self::stored();

        return self::pair($stored[$site] ?? '', $stored[$secret] ?? '');
    }

    /** @return array{site:string,secret:string}|null */
    private static function pair(mixed $site, mixed $secret): ?array
    {
        $site   = is_string($site) ? trim($site) : '';
        $secret = is_string($secret) ? trim($secret) : '';

        return $site !== '' && $secret !== '' ? ['site' => $site, 'secret' => $secret] : null;
    }

    /** @return array<string,string> */
    private static function stored(): array
    {
        $stored = get_option(self::OPTION, []);

        return is_array($stored) ? array_filter($stored, 'is_string') : [];
    }
}
