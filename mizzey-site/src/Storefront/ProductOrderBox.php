<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * "Product order" on a category's and a collection's edit screen: the products staff put first, in their order, moved
 * by dragging or with the Move up, Move down and Move to top buttons (D3), and under it every other product of the
 * list, found by name or page by page, each with a button that adds it to the order. Nothing is limited: the second
 * list is read a page at a time from `GET mizzey/v1/product-order`, for staff who may manage product terms.
 *
 * The box works on the main-language products whichever language's term is opened, so one order serves both languages.
 * What it sends is saved by ManualOrder::save(), as the positions specs/061 always kept.
 *
 * Register ids: MER-03, ADM-55, ADM-57, SSC-06. See specs/061-manual-order and specs/066, "Merchandising by staff".
 */
final class ProductOrderBox
{
    public const PER_PAGE = 20;
    private const SCRIPT  = 'mizzey-product-order';
    private const STATES  = ['publish', 'private', 'draft', 'pending', 'future'];

    public static function register(): void
    {
        foreach (ManualOrder::TAXONOMIES as $taxonomy) {
            add_action("{$taxonomy}_edit_form", [self::class, 'box'], 20, 2);
        }
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function assets(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen === null || $screen->base !== 'term' || ! in_array($screen->taxonomy, ManualOrder::TAXONOMIES, true)) {
            return;
        }
        $plugin = dirname(__DIR__, 2) . '/mizzey-site.php';
        $file   = dirname(__DIR__, 2) . '/assets/product-order';
        wp_enqueue_style(self::SCRIPT, plugins_url('assets/product-order.css', $plugin), [], (string) filemtime($file . '.css'));
        wp_enqueue_script(self::SCRIPT, plugins_url('assets/product-order.js', $plugin), ['jquery-ui-sortable', 'wp-a11y', 'wp-api-fetch', 'wp-i18n', 'wp-url'], (string) filemtime($file . '.js'), true);
        wp_set_script_translations(self::SCRIPT, 'mizzey-site', dirname(__DIR__, 2) . '/languages');
    }

    /** Runs with the main language's products, then goes back to the visitor's language. */
    private static function inMainLanguage(callable $fn): mixed
    {
        $current = apply_filters('wpml_current_language', null);
        do_action('wpml_switch_language', apply_filters('wpml_default_language', null));
        try {
            return $fn();
        } finally {
            do_action('wpml_switch_language', $current);
        }
    }

    /** @return array<string,mixed> The query every list of the box starts from. */
    private static function query(int $original, string $taxonomy): array
    {
        return [
            'post_type'        => 'product',
            'post_status'      => self::STATES,
            'orderby'          => 'menu_order',
            'order'            => 'ASC',
            'suppress_filters' => false,
            'tax_query'        => [['taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => [$original]]], // phpcs:ignore WordPress.DB.SlowDBQuery
            ManualOrder::FORCE => true,
        ];
    }

    /** @return array{id:int,title:string,featured:bool,state:string,position:int} */
    private static function row(\WP_Post $post, int $original): array
    {
        $local = (int) apply_filters('wpml_object_id', $post->ID, 'product', true);
        $state = get_post_status_object($post->post_status);

        return [
            'id'       => (int) $post->ID,
            'title'    => html_entity_decode(get_the_title($local > 0 ? $local : $post->ID), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'featured' => has_term('featured', 'product_visibility', $post->ID),
            'state'    => $post->post_status === 'publish' || $state === null ? '' : (string) $state->label,
            'position' => (int) get_post_meta($post->ID, ManualOrder::PREFIX . $original, true),
        ];
    }

    /**
     * The products with a position, in order.
     *
     * @return list<array{id:int,title:string,featured:bool,state:string,position:int}>
     */
    private static function positioned(int $original, string $taxonomy): array
    {
        $posts = self::inMainLanguage(static fn (): array => (new \WP_Query(self::query($original, $taxonomy) + [
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'meta_query'     => [['key' => ManualOrder::PREFIX . $original, 'compare' => 'EXISTS']], // phpcs:ignore WordPress.DB.SlowDBQuery
        ]))->posts);

        return array_map(static fn (\WP_Post $post): array => self::row($post, $original), $posts);
    }

    /**
     * @param mixed $term
     * @param mixed $taxonomy
     */
    public static function box($term, $taxonomy): void
    {
        if (! $term instanceof \WP_Term || ! current_user_can('manage_product_terms')) {
            return;
        }
        $original = ManualOrder::original((int) $term->term_id, (string) $taxonomy);
        $rows     = self::positioned($original, (string) $taxonomy);
        $ids      = implode(',', array_column($rows, 'id'));
        printf('<div class="mizzey-order" data-mizzey-order data-taxonomy="%s" data-term="%d">', esc_attr((string) $taxonomy), (int) $original);
        printf(
            '<h2>%s</h2><p>%s</p><p>%s</p>',
            esc_html__('Product order', 'mizzey-site'),
            esc_html__('Put the products you want first in your order: drag them, or use the buttons. After them come the featured products (the star in the products list), then the rest, the newest first. A product added later joins after the ones you placed.', 'mizzey-site'),
            esc_html__('The order applies in both languages, and when the shopper has not chosen another sort. Press Update to save it.', 'mizzey-site'),
        );
        wp_nonce_field(ManualOrder::NONCE, 'mizzey_manual_order_nonce');
        printf('<input type="hidden" name="mizzey_order" value="%1$s"><input type="hidden" name="mizzey_order_was" value="%1$s">', esc_attr($ids));
        printf('<h3 id="mizzey-order-mine">%s</h3><ol class="mizzey-order__mine" data-order-mine aria-labelledby="mizzey-order-mine">', esc_html__('Your order', 'mizzey-site'));
        foreach ($rows as $row) {
            echo self::item($row); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in item().
        }
        printf('</ol><p class="mizzey-order__none" data-order-none%s>%s</p>', $rows === [] ? '' : ' hidden', esc_html__('No product placed yet. Add products from the list below.', 'mizzey-site'));
        printf('<h3 id="mizzey-order-all">%s</h3>', esc_html__('All products here', 'mizzey-site'));
        printf('<p><label for="mizzey-order-search">%s</label> <input type="search" id="mizzey-order-search" data-order-search autocomplete="off"></p>', esc_html__('Find a product by name', 'mizzey-site'));
        printf('<ul class="mizzey-order__all" data-order-all aria-labelledby="mizzey-order-all"></ul><p class="mizzey-order__pages"><button type="button" class="button" data-order-page="-1">%s</button> <span data-order-where></span> <button type="button" class="button" data-order-page="1">%s</button></p></div>', esc_html__('Previous', 'mizzey-site'), esc_html__('Next', 'mizzey-site'));
        echo '<template id="mizzey-order-item">' . self::item(['id' => 0, 'title' => '', 'featured' => false, 'state' => '', 'position' => 0]) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in item().
    }

    /** @param array{id:int,title:string,featured:bool,state:string,position:int} $row */
    private static function item(array $row): string
    {
        $button = static fn (string $move, string $label, string $text): string => sprintf('<button type="button" class="button button-small" data-order-move="%s" aria-label="%s">%s</button>', esc_attr($move), esc_attr($row['id'] > 0 ? sprintf($label, $row['title']) : $label), esc_html($text));

        return sprintf('<li class="mizzey-order__item" data-id="%d"><span class="mizzey-order__handle dashicons dashicons-menu" aria-hidden="true"></span><span class="mizzey-order__name">%s</span><span class="mizzey-order__note">%s</span><span class="mizzey-order__moves">', $row['id'], esc_html($row['title']), esc_html(self::note($row)))
            /* translators: %s: a product's name. */
            . $button('top', __('Move %s to the top', 'mizzey-site'), __('To top', 'mizzey-site'))
            /* translators: %s: a product's name. */
            . $button('up', __('Move %s up', 'mizzey-site'), __('Move up', 'mizzey-site'))
            /* translators: %s: a product's name. */
            . $button('down', __('Move %s down', 'mizzey-site'), __('Move down', 'mizzey-site'))
            /* translators: %s: a product's name. */
            . $button('out', __('Take %s out of your order', 'mizzey-site'), __('Take out', 'mizzey-site'))
            . '</span></li>';
    }

    /** @param array{featured:bool,state:string} $row */
    private static function note(array $row): string
    {
        return implode(', ', array_filter([$row['featured'] ? __('Featured', 'mizzey-site') : '', $row['state']]));
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', '/product-order', [
            'methods'             => 'GET',
            'permission_callback' => static fn (): bool => current_user_can('manage_product_terms'),
            'args'                => [
                'taxonomy' => ['type' => 'string', 'required' => true, 'enum' => ManualOrder::TAXONOMIES],
                'term'     => ['type' => 'integer', 'required' => true, 'minimum' => 1],
                'page'     => ['type' => 'integer', 'default' => 1, 'minimum' => 1],
                'search'   => ['type' => 'string', 'default' => ''],
            ],
            'callback'            => [self::class, 'answer'],
        ]);
    }

    /** One page of the list, in the order the shop shows, with how many products and pages there are. */
    public static function answer(\WP_REST_Request $request): \WP_REST_Response
    {
        $taxonomy = (string) $request->get_param('taxonomy');
        $original = ManualOrder::original((int) $request->get_param('term'), $taxonomy);
        $search   = trim(sanitize_text_field((string) $request->get_param('search')));
        $args     = self::query($original, $taxonomy) + ['posts_per_page' => self::PER_PAGE, 'paged' => max(1, (int) $request->get_param('page'))];
        // A name is looked for in the titles of both languages, not through the shop's search.
        $like = static function (string $where, \WP_Query $query) use ($search): string {
            global $wpdb;
            if ($search === '' || ! $query->get(ManualOrder::FORCE)) {
                return $where;
            }
            $match = '%' . $wpdb->esc_like($search) . '%';
            if (! defined('ICL_SITEPRESS_VERSION')) {
                return $where . $wpdb->prepare(' AND %i.post_title LIKE %s', $wpdb->posts, $match);
            }

            return $where . $wpdb->prepare(" AND (%i.post_title LIKE %s OR %i.ID IN (SELECT mzo.element_id FROM %i mzt JOIN %i mzo ON mzo.trid = mzt.trid AND mzo.element_type = mzt.element_type JOIN %i mzp ON mzp.ID = mzt.element_id WHERE mzt.element_type = 'post_product' AND mzp.post_title LIKE %s))", $wpdb->posts, $match, $wpdb->posts, $wpdb->prefix . 'icl_translations', $wpdb->prefix . 'icl_translations', $wpdb->posts, $match);
        };
        add_filter('posts_where', $like, 20, 2);
        $query = self::inMainLanguage(static fn (): \WP_Query => new \WP_Query($args));
        remove_filter('posts_where', $like, 20);

        return new \WP_REST_Response([
            'products' => array_map(static function (\WP_Post $post) use ($original): array {
                $row = self::row($post, $original);

                return $row + ['note' => self::note($row)];
            }, $query->posts),
            'total'    => (int) $query->found_posts,
            'pages'    => (int) $query->max_num_pages,
        ]);
    }
}
