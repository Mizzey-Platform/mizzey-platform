<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\I18n;

use MizzeySite\Blocks\SectionLibrary;
use MizzeySite\Storefront\Promotions;

defined('ABSPATH') || exit;

/**
 * WooCommerce > Languages check: what is missing in English or in Arabic, each row with the link to the screen that
 * edits it (US-22-06, US-22-09). It reads, and changes nothing.
 *
 * The screens that edit one part say how many of its words are missing, only when some are, and read that part alone:
 * the category, brand and collection being edited, the home page, a promotional banner, the header and footer in the
 * Site Editor, and the two settings tabs. No other screen runs the check.
 *
 * Register ids: NAV-07, SSC-07, SSC-08, SSC-12. See specs/066-stage-2-shop-front.
 */
final class LanguagesCheckScreen
{
    public const PAGE = 'mizzey-languages-check';
    public const CAP  = 'manage_woocommerce';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu'], 70);
        add_action('admin_notices', [self::class, 'notice']);
        add_action('enqueue_block_editor_assets', [self::class, 'editorNotice'], 30);
    }

    public static function menu(): void
    {
        add_submenu_page('woocommerce', __('Languages check', 'mizzey-site'), __('Languages check', 'mizzey-site'), self::CAP, self::PAGE, [self::class, 'render']);
    }

    private static function name(string $language): string
    {
        return $language === 'ar' ? __('Arabic', 'mizzey-site') : __('English', 'mizzey-site');
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAP)) {
            return;
        }
        $all   = LanguagesCheck::all();
        $total = array_sum(array_map('count', $all));
        printf('<div class="wrap"><h1>%s</h1><p>%s</p>', esc_html__('Languages check', 'mizzey-site'), esc_html__('What one language has and the other does not. Words left empty in both are not listed. Products and ordinary pages are in WPML.', 'mizzey-site'));
        if ($total === 0) {
            printf('<div class="notice notice-success inline"><p>%s</p></div></div>', esc_html__('Nothing is missing: English and Arabic are complete.', 'mizzey-site'));

            return;
        }
        /* translators: %s: how many. */
        printf('<p><strong>%s</strong></p>', esc_html(sprintf(_n('%s thing is missing.', '%s things are missing.', $total, 'mizzey-site'), number_format_i18n($total))));
        foreach ($all as $area => $rows) {
            printf(
                '<h2>%s (%s)</h2><table class="widefat striped"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
                esc_html($area),
                esc_html(number_format_i18n(count($rows))),
                esc_html__('Where', 'mizzey-site'),
                esc_html__('Missing in', 'mizzey-site'),
                esc_html__('What', 'mizzey-site'),
                esc_html__('Edit', 'mizzey-site'),
            );
            foreach ($rows as $row) {
                printf(
                    '<tr><td><bdi>%s</bdi></td><td>%s</td><td><bdi>%s</bdi></td><td><a href="%s">%s<span class="screen-reader-text"> %s</span></a></td></tr>',
                    esc_html($row['item']),
                    esc_html(self::name($row['language'])),
                    esc_html($row['what']),
                    esc_url($row['url']),
                    esc_html__('Edit', 'mizzey-site'),
                    esc_html($row['item']),
                );
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }

    /** The line an editing screen shows, or '' when nothing is missing there. */
    public static function line(int $count): string
    {
        /* translators: %s: how many. */
        return $count > 0 ? sprintf(_n('%s thing here is missing in English or in Arabic.', '%s things here are missing in English or in Arabic.', $count, 'mizzey-site'), number_format_i18n($count)) : '';
    }

    private static function url(): string
    {
        return admin_url('admin.php?page=' . self::PAGE);
    }

    /** How many are missing in what this screen edits; null where the check does not run. */
    public static function count(\WP_Screen $screen): ?int
    {
        // phpcs:disable WordPress.Security.NonceVerification -- read only, to know what the screen shows.
        $id = isset($_GET['post']) && is_scalar($_GET['post']) ? absint($_GET['post']) : 0;
        if ($screen->base === 'term' && in_array($screen->taxonomy, LanguagesCheck::TAXONOMIES, true)) {
            return count(LanguagesCheck::terms($screen->taxonomy, isset($_GET['tag_ID']) ? absint($_GET['tag_ID']) : 0));
        }
        if ($screen->base === 'post' && $id > 0 && $screen->post_type === Promotions::TYPE) {
            return count(LanguagesCheck::promos($id));
        }
        if ($screen->base === 'post' && $id > 0 && $screen->post_type === 'page' && SectionLibrary::isFrontPage($id)) {
            return count(LanguagesCheck::home());
        }
        if ($screen->base === 'site-editor') {
            return count(LanguagesCheck::parts());
        }
        if ($screen->base === 'woocommerce_page_wc-settings') {
            $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'general';

            return in_array($tab, ['general', 'products'], true) ? count(LanguagesCheck::settings($tab)) : null;
        }
        // phpcs:enable

        return null;
    }

    public static function notice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen || $screen->is_block_editor() || ! current_user_can(self::CAP)) {
            return;
        }
        $line = self::line((int) self::count($screen));
        if ($line !== '') {
            printf('<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>', esc_html($line), esc_url(self::url()), esc_html__('Open the languages check', 'mizzey-site'));
        }
    }

    /** The same line in the block editor and the Site Editor, whose screens hide WordPress's notices. */
    public static function editorNotice(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen || ! current_user_can(self::CAP)) {
            return;
        }
        $line = self::line((int) self::count($screen));
        if ($line === '') {
            return;
        }
        $args = ['id' => self::PAGE, 'isDismissible' => true, 'actions' => [['label' => __('Open the languages check', 'mizzey-site'), 'url' => self::url()]]];
        wp_add_inline_script('wp-notices', sprintf('wp.domReady(function(){wp.data.dispatch("core/notices").createWarningNotice(%s,%s);});', (string) wp_json_encode($line), (string) wp_json_encode($args)));
        wp_enqueue_script('wp-notices');
        wp_enqueue_script('wp-dom-ready');
    }
}
