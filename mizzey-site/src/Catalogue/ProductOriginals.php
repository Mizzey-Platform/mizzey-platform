<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Catalogue;

defined('ABSPATH') || exit;

/**
 * The original of a product shown in another language, for the pages that show many: a translation is sold as its
 * original, and what the original says decides in both languages.
 *
 * - **Its stock**: a translation's own copy can be missing (StockWriteGuard refuses the stock WooCommerce Multilingual
 *   would copy to a translation made later). The originals of the products a page has loaded, or a rail is about to show,
 *   are found and loaded together, so a list asks nothing per card.
 * - **What it opens on**: its variations in the original's order (with no order of their own a translation's tie, and
 *   may have been made in another one), and the original's default.
 *
 * Register ids: PLP-03, PDP-05. See specs/066-stage-2-shop-front, "Product card" and "Product page".
 */
final class ProductOriginals
{
    /** @var array<int,true> Products seen and not asked about yet. */
    private static array $expected = [];

    /** @var array<int,int> The original's id by the product's. */
    private static array $known = [];

    public static function register(): void
    {
        add_filter('the_posts', [self::class, 'loaded']);
    }

    /**
     * @param mixed $posts
     * @return mixed
     */
    public static function loaded($posts)
    {
        foreach (is_array($posts) ? $posts : [] as $post) {
            if ($post instanceof \WP_Post && $post->post_type === 'product') {
                self::$expected[$post->ID] = true;
            }
        }

        return $posts;
    }

    /** @param list<int> $ids Products about to be shown. */
    public static function expect(array $ids): void
    {
        self::$expected += array_fill_keys(array_filter($ids, static fn (int $id): bool => $id > 0), true);
    }

    /** The original of a product; the product itself when it is one, or has none. */
    public static function of(\WC_Product $product): \WC_Product
    {
        $id = $product->get_id();
        if (! defined('ICL_SITEPRESS_VERSION') || ! self::otherLanguage()) {
            return $product;
        }
        if (! isset(self::$known[$id])) {
            self::$expected[$id] = true;
            self::read(array_keys(array_diff_key(self::$expected, self::$known)));
            self::$expected = [];
        }
        $original = self::$known[$id] === $id ? $product : wc_get_product(self::$known[$id]);

        return $original instanceof \WC_Product ? $original : $product;
    }

    /** @return list<int> A product's variations, in its original's order. */
    public static function variations(\WC_Product_Variable $product): array
    {
        $children = array_map('intval', $product->get_children());
        $pairs    = self::pairs($product);

        return array_values(array_unique(array_merge(array_intersect($pairs, $children), $children)));
    }

    /**
     * What a product opens on when the page's address does not say: its original's default, as this language's record of
     * that variation has it; its own where the original's is not a whole variation.
     *
     * @return array<string,string> By attribute, as WooCommerce keeps it.
     */
    public static function defaults(\WC_Product_Variable $product): array
    {
        $pairs = self::pairs($product);
        $want  = $pairs === [] ? [] : self::of($product)->get_default_attributes();
        foreach ($want === [] ? [] : $pairs as $from => $to) {
            $source = wc_get_product($from);
            $shown  = wc_get_product($to);
            if (! $source instanceof \WC_Product_Variation || ! $shown instanceof \WC_Product_Variation) {
                continue;
            }
            $has = $source->get_attributes();
            if (array_diff_key($has, $want) === [] && array_filter($has, static fn ($value, $key): bool => $value !== '' && $value !== $want[$key], ARRAY_FILTER_USE_BOTH) === [] && ! in_array('', $has, true)) {
                return array_map('strval', $shown->get_attributes());
            }
        }

        return $product->get_default_attributes();
    }

    /** @return array<int,int> Each variation of the original, in its order, with this language's record of it. */
    private static function pairs(\WC_Product_Variable $product): array
    {
        $original = self::of($product);
        $pairs    = [];
        if ($original instanceof \WC_Product_Variable && $original->get_id() !== $product->get_id()) {
            foreach ($original->get_children() as $child) {
                $pairs[(int) $child] = (int) apply_filters('wpml_object_id', (int) $child, 'product_variation', false);
            }
        }

        return array_filter($pairs);
    }

    private static function otherLanguage(): bool
    {
        $language = (string) apply_filters('wpml_default_language', '');

        return $language !== '' && (string) apply_filters('wpml_current_language', '') !== $language;
    }

    /** @param list<int> $ids */
    private static function read(array $ids): void
    {
        global $wpdb;
        $places = implode(', ', array_fill(0, count($ids), '%d'));
        $rows   = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT one.element_id AS product, source.element_id AS original
            FROM {$wpdb->prefix}icl_translations one
            JOIN {$wpdb->prefix}icl_translations source ON source.trid = one.trid AND source.element_type = one.element_type AND source.source_language_code IS NULL
            WHERE one.element_type = 'post_product' AND one.element_id IN ({$places})", // phpcs:ignore WordPress.DB.PreparedSQL -- placeholders only.
            $ids
        ));
        self::$known += array_combine($ids, $ids);
        foreach ((array) $rows as $row) {
            self::$known[(int) $row->product] = (int) $row->original;
        }
        $others = array_values(array_unique(array_diff(array_intersect_key(self::$known, array_flip($ids)), $ids)));
        if ($others !== []) {
            _prime_post_caches($others, true, true);
        }
    }
}
