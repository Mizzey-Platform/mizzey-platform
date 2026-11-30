<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * What an address with nothing behind it answers, beside WordPress's own 404. The designed page is the theme's
 * (mizzey-theme/inc/not-found.php); it is a standard platform screen (D-14, item 8), not a contracted row.
 *
 * - **Not indexed.** WordPress says nothing to search engines on a 404; it does here.
 * - **A page of a page.** WordPress answers `/about/page/7/` and `/page/99/` with the page itself and status 200: an
 *   address that does not exist. It is a 404 like every other, unless the page's content holds a list that the
 *   address pages.
 * - **The categories it offers**: the header menu's own category links, in the menu's order, then the rest of the
 *   category tree staff manage (specs/054), in the visitor's language.
 *
 * Register ids: NFR-03, NAV-07. See specs/066-stage-2-shop-front.
 */
final class NotFound
{
    /** The blocks whose list is paged by the address of the page they are on. */
    private const LISTS = ['core/query', 'woocommerce/product-collection', 'woocommerce/legacy-template'];

    public static function register(): void
    {
        add_filter('wp_robots', [self::class, 'robots'], 30);
        add_filter('pre_handle_404', [self::class, 'pagedPage'], 20, 2);
    }

    /**
     * @param mixed $robots
     * @return mixed
     */
    public static function robots($robots)
    {
        if (! is_array($robots) || ! is_404()) {
            return $robots;
        }
        unset($robots['index']);

        return ['noindex' => true] + $robots;
    }

    /**
     * @param mixed $handled
     * @param mixed $query
     * @return mixed
     */
    public static function pagedPage($handled, $query)
    {
        if (false !== $handled || is_admin() || ! $query instanceof \WP_Query || ! $query->is_main_query()
            || ! $query->is_singular() || $query->is_preview()) {
            return $handled;
        }
        // `page` is the number of /about/2/ and of the home page's /page/2/; a page split by "page break" keeps it.
        if (max((int) $query->get('paged'), (int) $query->get('page')) < 2) {
            return $handled;
        }
        $post = $query->get_queried_object();
        if (! $post instanceof \WP_Post || array_filter(self::LISTS, static fn (string $block): bool => has_block($block, $post)) || str_contains($post->post_content, '<!--nextpage-->')) {
            return $handled;
        }
        $query->set_404();
        status_header(404);
        nocache_headers();
        // WordPress would send the visitor to the page the address starts with.
        remove_action('template_redirect', 'redirect_canonical');

        return true;
    }

    /**
     * The categories the page offers, the header menu's first.
     *
     * @param int $menu The menu the header shows, when its block names one.
     * @return list<array{name:string,url:string,image_id:int}>
     */
    public static function categories(int $limit, int $menu = 0): array
    {
        // By their path: a menu keeps the whole address it was made with, the tree makes today's.
        $tree = [];
        foreach (HeaderData::categories() as $node) {
            $tree[self::path((string) $node['url'])] = ['name' => (string) $node['name'], 'url' => (string) $node['url'], 'image_id' => (int) $node['image_id']];
        }
        $out = [];
        foreach (HeaderMenu::links($menu) as $link) {
            if ($link['category']) {
                $out[self::path($link['url'])] = ['name' => $link['label']] + ($tree[self::path($link['url'])] ?? ['url' => $link['url'], 'image_id' => $link['image_id']]);
            }
        }

        return array_slice(array_values($out + $tree), 0, $limit);
    }

    private static function path(string $url): string
    {
        return trim((string) wp_parse_url($url, PHP_URL_PATH), '/');
    }
}
