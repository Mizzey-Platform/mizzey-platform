<?php

/**
 * "Mizzey store": one page that leads to every settings screen built for this store (ADM-159, ROLE-09; specs/092).
 *
 * Its entry sits in the CoreX menu, or stands as a top entry of its own when that menu is not there. The page is an
 * index: it reads StoreSection and what the signed-in user may open, and shows no order, figure, queue or form.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

defined('ABSPATH') || exit;

final class StoreSectionScreen
{
    public const PAGE = 'mizzey-store';

    private const COREX_MENU = 'corex-settings';
    private const SHEET = 'assets/admin-store-section.css';

    /** The hook WordPress gave the page, which depends on the menu it is under. */
    private static string $hook = '';

    public static function register(): void
    {
        // CoreX makes its menu at priority 10 and the other plugins add their lines to it by 71.
        add_action('admin_menu', [self::class, 'menu'], 100);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
    }

    public static function menu(): void
    {
        $cap = StoreSection::entryCapability();
        if ($cap === null) {
            return;
        }

        $hook = self::hasCoreXMenu()
            ? add_submenu_page(self::COREX_MENU, __('Mizzey store', 'mizzey-site'), __('Mizzey store', 'mizzey-site'), $cap, self::PAGE, [self::class, 'render'], self::position())
            : add_menu_page(__('Mizzey store', 'mizzey-site'), __('Mizzey store', 'mizzey-site'), $cap, self::PAGE, [self::class, 'render'], 'dashicons-store');
        self::$hook = (string) $hook;
    }

    public static function enqueue(string $hook): void
    {
        if (self::$hook === '' || $hook !== self::$hook) {
            return;
        }

        $plugin = dirname(__DIR__, 2);
        wp_enqueue_style(self::PAGE, plugins_url(self::SHEET, $plugin . '/mizzey-site.php'), [], (string) filemtime($plugin . '/' . self::SHEET));
    }

    public static function render(): void
    {
        $visible = StoreSection::visible();
        ?>
        <div class="wrap mizzey-store">
            <h1><?php echo esc_html__('Mizzey store', 'mizzey-site'); ?></h1>
            <p><?php echo esc_html__('The settings built for this store. WooCommerce\'s own settings stay under WooCommerce.', 'mizzey-site'); ?></p>
            <?php foreach (StoreSection::groups() as $group => $heading) : ?>
                <?php if (isset($visible[$group])) : ?>
                    <h2 id="<?php echo esc_attr('mizzey-store-' . $group); ?>"><?php echo esc_html($heading); ?></h2>
                    <ul class="mizzey-store__cards" role="list" aria-labelledby="<?php echo esc_attr('mizzey-store-' . $group); ?>">
                        <?php foreach ($visible[$group] as $index => $card) : ?>
                            <?php self::card($card, 'mizzey-store-' . $group . '-' . $index); ?>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /** @param array<string, string> $card */
    private static function card(array $card, string $id): void
    {
        $where = $card['where'] !== '';
        ?>
        <li class="mizzey-store__card">
            <a href="<?php echo esc_url(admin_url($card['address'])); ?>" aria-describedby="<?php echo esc_attr($id . '-line' . ($where ? ' ' . $id . '-where' : '')); ?>"><?php echo esc_html($card['name']); ?></a>
            <span id="<?php echo esc_attr($id . '-line'); ?>"><?php echo esc_html($card['line']); ?></span>
            <?php if ($where) : ?>
                <small id="<?php echo esc_attr($id . '-where'); ?>"><?php echo esc_html($card['where']); ?></small>
            <?php endif; ?>
        </li>
        <?php
    }

    /** The menu itself, not its lines: a CoreX plugin adds its line under this name even when the menu is missing. */
    private static function hasCoreXMenu(): bool
    {
        return in_array(self::COREX_MENU, array_column((array) ($GLOBALS['menu'] ?? []), 2), true);
    }

    /**
     * After CoreX's own first page for a user who has it, and first for everyone else: WordPress opens a menu at its
     * first line, and a Shop manager's menu would otherwise open the CoreX guides.
     */
    private static function position(): int
    {
        $lines = array_values((array) ($GLOBALS['submenu'][self::COREX_MENU] ?? []));

        return ($lines[0][2] ?? '') === self::COREX_MENU ? 1 : 0;
    }
}
