<?php

/**
 * The menu entries, the old addresses and the frame of the store's own settings pages (ADM-159, ROLE-09; specs/092).
 *
 * Which pages and tabs there are is StoreSection's; what a tab holds is its screen's. This class adds each page to the
 * CoreX menu and draws CoreX's frame around it. When that menu or that frame is not there, the pages stand under a top
 * entry of their own, "Mizzey store", at the same addresses and in WordPress's own frame.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

defined('ABSPATH') || exit;

final class StoreFrame
{
    private const COREX_MENU = 'corex-settings';
    private const COREX_LAST = 'corex-settings-config';
    private const COREX_FRAME = '\Corex\Admin\AdminPage';
    private const SHEET = 'assets/admin-store-section.css';
    private const SCRIPT = 'assets/admin-store-section.js';

    /** @var array<string, string> the hook WordPress gave a page => its address */
    private static array $hooks = [];

    /** Whether menu() put the pages in CoreX's menu. The frame follows it, whatever becomes of the menu afterwards. */
    private static bool $inCorex = false;

    public static function register(): void
    {
        // WordPress refuses an address whose page is gone right after this action, so an old one is sent on here.
        // CoreX makes its menu at priority 10 and the other plugins add their lines to it by 71.
        add_action('admin_menu', [self::class, 'sendOn'], 5);
        add_action('admin_menu', [self::class, 'menu'], 100);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
    }

    /** An old address opened by someone who may open its tab goes to the tab, with the rest of its query. */
    public static function sendOn(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- a page address, which changes nothing.
        if (! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) || ! isset($_GET['page'])) {
            return;
        }
        $address = StoreSection::moved((string) ($GLOBALS['pagenow'] ?? ''), wp_unslash($_GET));
        // phpcs:enable
        if ($address !== null) {
            wp_safe_redirect($address);
            exit;
        }
    }

    public static function menu(): void
    {
        self::$inCorex = self::corex();
        $parent = self::$inCorex ? self::COREX_MENU : null;
        $position = self::position();
        foreach (StoreSection::pages() as $page => $details) {
            $tabs = StoreSection::open($page);
            if ($tabs === []) {
                continue;
            }
            $cap = reset($tabs)['cap'];
            if ($parent === null) {
                $parent = $page;
                add_menu_page(__('Mizzey store', 'mizzey-site'), __('Mizzey store', 'mizzey-site'), $cap, $page, [self::class, 'render'], 'dashicons-store');
                $position = 0;
            }
            $hook = (string) add_submenu_page($parent, $details['title'], $details['title'], $cap, $page, [self::class, 'render'], $position++);
            self::$hooks[$hook] = $page;
            add_action('load-' . $hook, [self::class, 'guard']);
        }
    }

    /** Before anything is printed, so that a tab this user may not open is answered 403 and not half a page. */
    public static function guard(): void
    {
        if (self::tab(self::page()) === null) {
            wp_die(esc_html__('You are not allowed to open this page.', 'mizzey-site'), '', ['response' => 403]);
        }
    }

    public static function enqueue(string $hook): void
    {
        if (! isset(self::$hooks[$hook])) {
            return;
        }

        $plugin = dirname(__DIR__, 2);
        wp_enqueue_style('mizzey-settings', plugins_url(self::SHEET, $plugin . '/mizzey-site.php'), [], (string) filemtime($plugin . '/' . self::SHEET));
        wp_enqueue_script('mizzey-settings', plugins_url(self::SCRIPT, $plugin . '/mizzey-site.php'), [], (string) filemtime($plugin . '/' . self::SCRIPT), true);
    }

    public static function render(): void
    {
        self::guard();
        $page = self::page();
        $tab = (string) self::tab($page);
        $details = StoreSection::pages()[$page];
        $names = array_map(static fn (array $entry): string => $entry['name'], StoreSection::open($page));
        $draw = $details['tabs'][$tab]['draws'];

        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- the frames escape what they are given.
        if (self::$inCorex) {
            $class = self::COREX_FRAME;
            $frame = new $class();
            // A section of the store's own, so that no other line is marked as the current one.
            echo self::current($frame->open('mizzey', $details['title'], $details['line'], $details['title']), $page);
            echo $frame->tabs($page, $names, $tab, $details['title']);
            self::content($draw);
            echo $frame->close();

            return;
        }
        // phpcs:enable
        printf('<div class="wrap"><h1>%s</h1><p>%s</p><hr class="wp-header-end">', esc_html($details['title']), esc_html($details['line']));
        printf('<nav class="nav-tab-wrapper" aria-label="%s">', esc_attr($details['title']));
        foreach ($names as $key => $name) {
            printf(
                '<a class="nav-tab%s" href="%s"%s>%s</a>',
                $key === $tab ? ' nav-tab-active' : '',
                esc_url(StoreSection::address($page, $key)),
                $key === $tab ? ' aria-current="page"' : '',
                esc_html($name)
            );
        }
        echo '</nav>';
        self::content($draw);
        echo '</div>';
    }

    /**
     * The save row of a form: its button, and beside it the answer to the last save. The answer has an id, so that the
     * address a save returns to can end at it and a person sees it where they pressed.
     *
     * @param array{0: string, 1: bool}|null $answer the words, and whether it was kept
     */
    public static function save(string $label, string $form, ?array $answer = null, bool $primary = true): void
    {
        printf(
            '<div class="corex-settings__save mizzey-settings__save"><button type="submit" class="button%s">%s</button><span class="mizzey-settings__answer%s" id="%s" role="status">%s</span></div>',
            $primary ? ' button-primary' : '',
            esc_html($label),
            ($answer[1] ?? true) ? '' : ' is-refused',
            esc_attr('mizzey-answer-' . $form),
            esc_html($answer[0] ?? '')
        );
    }

    /** @param array{class-string, string} $draw */
    private static function content(array $draw): void
    {
        echo '<div class="mizzey-settings">';
        $draw();
        echo '</div>';
    }

    /** The page asked for, or the first of the list. */
    private static function page(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page to print.
        $asked = is_string($_GET['page'] ?? null) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        $pages = StoreSection::pages();

        return isset($pages[$asked]) ? $asked : (string) array_key_first($pages);
    }

    /** The tab to print: the one asked for, else the first this user may open. Null when they may not open it. */
    private static function tab(string $page): ?string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which tab to print.
        $asked = is_string($_GET['tab'] ?? null) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $open = StoreSection::open($page);
        if (isset(StoreSection::pages()[$page]['tabs'][$asked])) {
            return isset($open[$asked]) ? $asked : null;
        }

        return array_key_first($open);
    }

    /**
     * CoreX 0.47.0 marks the current line of its side list by its own sections, so it cannot know ours: the class and
     * aria-current are added to the one link that opens this page. Where the markup is not the one known, nothing is
     * added. This goes when CoreX is upgraded to the frame that matches by address.
     */
    private static function current(string $frame, string $page): string
    {
        $plain = '<a class="corex-admin__nav-item" href="' . esc_url(admin_url('admin.php?page=' . $page)) . '">';
        if (substr_count($frame, $plain) !== 1) {
            return $frame;
        }

        return str_replace($plain, str_replace(['nav-item"', '">'], ['nav-item is-active"', '" aria-current="page">'], $plain), $frame);
    }

    /**
     * CoreX's menu and its frame are both there. The menu itself, not its lines: a CoreX plugin adds its line under
     * this name even when the menu is missing.
     */
    private static function corex(): bool
    {
        return in_array(self::COREX_MENU, array_column((array) ($GLOBALS['menu'] ?? []), 2), true)
            && method_exists(self::COREX_FRAME, 'open') && method_exists(self::COREX_FRAME, 'tabs') && method_exists(self::COREX_FRAME, 'close');
    }

    /**
     * After CoreX's Settings, or its Overview where Settings is not listed. First for a user without the Overview,
     * since a menu opens at its first line. CoreX's side list follows the same order.
     */
    private static function position(): int
    {
        $lines = array_column((array) ($GLOBALS['submenu'][self::COREX_MENU] ?? []), 2);

        return ($lines[0] ?? '') === self::COREX_MENU ? (int) array_search(self::COREX_LAST, $lines, true) + 1 : 0;
    }
}
