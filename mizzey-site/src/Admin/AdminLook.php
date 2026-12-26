<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

defined('ABSPATH') || exit;

/**
 * The store's look in the administration, as one of WordPress's own colour schemes. WordPress loads the scheme's sheet
 * for the people whose scheme it is and marks their pages with `admin-color-mizzey`, so nobody else's screens change
 * and a WordPress update has nothing of ours to break. Staff on WordPress's default scheme are moved to it once.
 *
 * Register ids: ADM-159. See specs/094-admin-look-and-orders.
 */
final class AdminLook
{
    public const SCHEME = 'mizzey';

    /** The record on an account that it has had its one move. */
    public const MOVED = 'mizzey_admin_look_moved';

    /** WordPress's default scheme, and the name it had before. */
    private const DEFAULTS = ['', 'modern', 'fresh'];

    /** What opens the administration: WordPress's own capability and WooCommerce's two. */
    private const STAFF = ['edit_posts', 'manage_woocommerce', 'view_admin_dashboard'];

    public static function register(): void
    {
        add_action('admin_init', [self::class, 'scheme']);
        add_action('admin_init', [self::class, 'move']);
        add_action('admin_enqueue_scripts', [self::class, 'face']);
        add_action('customize_controls_enqueue_scripts', [self::class, 'face']);
        // After CoreX's own answer, which stands at 10.
        add_filter('corex_admin_appearance', [self::class, 'appearance'], 20);
    }

    public static function scheme(): void
    {
        $file = dirname(__DIR__, 2) . '/assets/admin-look.css';
        wp_admin_css_color(
            self::SCHEME,
            __('Mizzey', 'mizzey-site'),
            // WordPress versions a scheme's sheet by its own release, so ours carries its own date too.
            plugins_url('mizzey-site/assets/admin-look.css') . '?m=' . (is_readable($file) ? (string) filemtime($file) : '1'),
            ['#1A2850', '#263B73', '#F3F1E9', '#FF6A4A'],
            ['base' => '#263B73', 'focus' => '#1A2850', 'current' => '#FFFFFF']
        );
    }

    /**
     * Each staff account's one move, on its first request to the administration, before the page asks for the scheme.
     * The account is marked whatever its scheme, so a later choice is never undone.
     */
    public static function move(): void
    {
        $id = get_current_user_id();
        if ($id === 0 || ! self::isStaff($id) || get_user_meta($id, self::MOVED, true) !== '') {
            return;
        }
        update_user_meta($id, self::MOVED, '1');
        if (in_array((string) get_user_meta($id, 'admin_color', true), self::DEFAULTS, true)) {
            update_user_meta($id, 'admin_color', self::SCHEME);
        }
    }

    /** CoreX's screens follow the scheme: always light, since the scheme has no dark side. */
    public static function appearance(mixed $appearance): string
    {
        return self::chosen() ? 'light' : (string) $appearance;
    }

    /** The store's Latin face, printed with the scheme's sheet from the theme's own list; without it, the system's. */
    public static function face(): void
    {
        $list = get_theme_file_path('assets/fonts/fonts.json');
        if (! self::chosen() || ! is_readable($list)) {
            return;
        }
        $faces = json_decode((string) file_get_contents($list), true)['faces'] ?? [];
        foreach ($faces as $face) {
            if (($face['fontFamily'] ?? '') !== 'Inter' || ! is_readable(get_theme_file_path('assets/fonts/' . $face['file']))) {
                continue;
            }
            wp_add_inline_style('colors', sprintf(
                '@font-face{font-family:"Inter";font-weight:%s;font-style:normal;font-display:swap;unicode-range:%s;src:url("%s") format("woff2")}',
                $face['fontWeight'],
                $face['unicodeRange'],
                esc_url(get_theme_file_uri('assets/fonts/' . $face['file']))
            ));
        }
    }

    private static function chosen(): bool
    {
        return get_user_option('admin_color') === self::SCHEME;
    }

    private static function isStaff(int $id): bool
    {
        foreach (self::STAFF as $capability) {
            if (user_can($id, $capability)) {
                return true;
            }
        }
        return false;
    }
}
