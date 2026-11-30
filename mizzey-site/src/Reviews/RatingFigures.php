<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Reviews;

use MizzeySite\Storefront\ProductReviews;

defined('ABSPATH') || exit;

/**
 * The rating of a product, as every place of the store shows it: the approved reviews of its records in both languages,
 * counted from the reviews themselves as the product page lists them (a rating of 1 to 5; held, rejected and spam ones are not).
 * A list's products are read in one question, not one each: the products a page has loaded, or a rail is about to show, are
 * expected, and the first card asked answers for them all.
 *
 * The structured data says the same figure: WooCommerce's own counts one language's record.
 *
 * Register ids: REV-04, NFR-03. See specs/066-stage-2-shop-front, "Product card".
 */
final class RatingFigures
{
    /** @var array<int,true> Products seen and not asked about yet. */
    private static array $expected = [];

    /** @var array<int,array{average:float,count:int}> */
    private static array $known = [];

    public static function register(): void
    {
        add_filter('the_posts', [self::class, 'loaded']);
        add_action('clean_comment_cache', [self::class, 'forget']);
        add_filter('woocommerce_structured_data_product', [self::class, 'structured'], 20, 2);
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

    public static function forget(): void
    {
        self::$known = [];
    }

    /** @return array{average:float,count:int} */
    public static function of(int $productId): array
    {
        if (! isset(self::$known[$productId])) {
            self::$expected[$productId] = true;
            self::read(array_keys(array_diff_key(self::$expected, self::$known)));
            self::$expected = [];
        }

        return self::$known[$productId];
    }

    /** @param list<int> $ids */
    private static function read(array $ids): void
    {
        global $wpdb;
        self::$known += array_fill_keys($ids, ['average' => 0.0, 'count' => 0]);
        $places = implode(', ', array_fill(0, count($ids), '%d'));
        $group  = defined('ICL_SITEPRESS_VERSION')
            ? "LEFT JOIN {$wpdb->prefix}icl_translations one ON one.element_type = 'post_product' AND one.element_id = p.ID
                LEFT JOIN {$wpdb->prefix}icl_translations other ON other.element_type = 'post_product' AND other.trid = one.trid"
            : '';
        $record = $group === '' ? 'p.ID' : sprintf('%s(%s, %s)', 'COALESCE', 'other.element_id', 'p.ID');
        // One review has one rating: the first, as get_comment_meta reads it.
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT p.ID AS product, c.comment_ID, CAST(m.meta_value AS UNSIGNED) AS rating
            FROM {$wpdb->posts} p {$group}
            JOIN {$wpdb->comments} c ON c.comment_post_ID = {$record} AND c.comment_approved = '1' AND c.comment_type = 'review' AND c.comment_parent = 0
            JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'rating'
            WHERE p.ID IN ({$places}) ORDER BY m.meta_id", // phpcs:ignore WordPress.DB.PreparedSQL -- the parts are this method's own; the ids are placeholders.
            $ids
        ));
        $ratings = [];
        foreach ((array) $rows as $row) {
            $ratings[(int) $row->product] ??= [];
            $ratings[(int) $row->product][(int) $row->comment_ID] ??= (int) $row->rating;
        }
        foreach ($ratings as $id => $given) {
            $given = array_filter($given, static fn (int $rating): bool => $rating >= 1 && $rating <= 5);
            if ($given !== []) {
                self::$known[$id] = ['average' => round(array_sum($given) / count($given), 1), 'count' => count($given)];
            }
        }
    }

    /**
     * @param mixed $markup
     * @param mixed $product
     * @return mixed
     */
    public static function structured($markup, $product)
    {
        if (! is_array($markup) || ! $product instanceof \WC_Product || ! wc_review_ratings_enabled()) {
            return $markup;
        }
        $figure = ProductReviews::rating($product);
        if ($figure['count'] === 0) {
            unset($markup['aggregateRating']);
        } else {
            $markup['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => number_format($figure['average'], 1, '.', ''), 'reviewCount' => $figure['count']];
        }

        return $markup;
    }
}
