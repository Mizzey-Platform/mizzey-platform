<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Collections;

/**
 * The collection page and the brand page (spec 066, slice 7), the data their designed screens read
 * (mizzey-theme/inc/term-pages.php). Both are the category listing of slice 6 (Listing), on WooCommerce's own product
 * query for that collection or brand; what this class adds:
 *
 * - **The top of each page** (SSC-05, SSC-06): a collection opens with its banner image (specs/060's banner, or its
 *   image), a brand with its logo (WooCommerce's brand image, never cropped) in a white tile, or its initials when it
 *   has none, never a made-up mark (C1-Brand-Desktop, frame 2). The name and the text are the term's own, in each
 *   language; an image's alternative text is the term's own in its language (TermContent), or the media library's
 *   there (WPML Media). A brand's specs/060 banner picture fades in at the end of its card, as the owner chose it on
 *   30 November 2026, and is the Banner link's target when there is one.
 * - **When there is nothing to list**: an empty collection offers other collections that have products, an empty
 *   brand the brands whose products sit in the same categories (C1-Collection-Desktop frame 2, C1-Brand-Desktop
 *   frame 3), in the visitor's language.
 * - **The breadcrumbs** as the boards write them: Home / Brands / the brand; Home / Collections / the collection.
 *   "Brands" leads to the brands index only while one is offered (the filter `mizzey_brands_index_url`, BrandsIndex).
 *
 * The order of a collection's products is specs/061's (ManualOrder), applied to the same query; nothing here sorts.
 *
 * Register ids: IA-04, IA-05, SSC-05, SSC-06. See specs/066-stage-2-shop-front, slice 7.
 */
final class TermPages
{
    public const OTHERS = 4;
    /** The brands index's address, when one is offered (BrandsIndex hooks it); empty otherwise. */
    public const INDEX_URL = 'mizzey_brands_index_url';

    public static function register(): void
    {
        add_filter('woocommerce_get_breadcrumb', [self::class, 'breadcrumb'], 20);
    }

    /** The brands index's address in the request's language, or '' when no index is offered. */
    public static function indexUrl(): string
    {
        return (string) apply_filters(self::INDEX_URL, '');
    }

    /**
     * Home / Brands / the brand; Home / Collections / the collection.
     *
     * @param mixed $crumbs
     * @return mixed
     */
    public static function breadcrumb($crumbs)
    {
        if (! is_array($crumbs) || [] === $crumbs) {
            return $crumbs;
        }
        $home = $crumbs[0];
        $term = get_queried_object();
        if (! $term instanceof \WP_Term || ! is_tax(['product_brand', Collections::TAXONOMY])) {
            return $crumbs;
        }
        $link = get_term_link($term);
        $last = [html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), is_wp_error($link) ? '' : (string) $link];

        return 'product_brand' === $term->taxonomy
            ? [$home, [__('Brands', 'mizzey-site'), self::indexUrl()], $last]
            : [$home, [__('Collections', 'mizzey-site'), ''], $last];
    }

    /**
     * What opens a collection or a brand page: its image (a collection's banner or image, a brand's logo) or, for a
     * brand with none, its initials. A logo is never cropped: the uncropped sizes, at 1x and 2x, fitted in its tile.
     *
     * @return array{image:array{url:string,srcset:string,alt:string,link:string}|null,initials:string,picture:array{id:int,alt:string,link:string}|null}
     */
    public static function intro(\WP_Term $term): array
    {
        $name  = html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $image = null;
        $cover = null;
        if ('product_brand' === $term->taxonomy) {
            $id = self::imageId($term, TermContent::IMAGE);
            if ($id > 0) {
                $image = self::picture($id, 'medium', 'large', self::alt($id, $name, $term, TermContent::IMAGE_ALT), '');
            }
            $banner = self::imageId($term, TermContent::BANNER);
            if ($banner > 0 && wp_attachment_is_image($banner)) {
                $cover = ['id' => $banner, 'alt' => self::alt($banner, '', $term, TermContent::BANNER_ALT), 'link' => self::meta($term, TermContent::BANNER_LINK)];
            }
        } else {
            $banner = self::imageId($term, TermContent::BANNER);
            $id     = $banner > 0 ? $banner : self::imageId($term, TermContent::IMAGE);
            if ($id > 0) {
                $alt   = self::alt($id, '', $term, $banner > 0 ? TermContent::BANNER_ALT : TermContent::IMAGE_ALT);
                $image = self::picture($id, 'large', 'full', $alt, $banner > 0 ? self::meta($term, TermContent::BANNER_LINK) : '');
            }
        }

        return [
            'image'    => null !== $image && '' !== $image['url'] ? $image : null,
            'initials' => self::initials($name),
            'picture'  => $cover,
        ];
    }

    /**
     * An image at two uncropped sizes (1x, 2x).
     *
     * @return array{url:string,srcset:string,alt:string,link:string}
     */
    private static function picture(int $id, string $one, string $two, string $alt, string $link): array
    {
        $url    = (string) wp_get_attachment_image_url($id, $one);
        $double = (string) wp_get_attachment_image_url($id, $two);

        return [
            'url'    => $url,
            'srcset' => '' !== $double && $double !== $url ? $url . ' 1x, ' . $double . ' 2x' : '',
            'alt'    => $alt,
            'link'   => $link,
        ];
    }

    /** A term's own value of a meta key, or its main-language term's. */
    private static function meta(\WP_Term $term, string $key): string
    {
        $own = (string) get_term_meta($term->term_id, $key, true);
        if ('' !== $own) {
            return $own;
        }
        $original = ManualOrder::original((int) $term->term_id, $term->taxonomy);

        return $original !== (int) $term->term_id ? (string) get_term_meta($original, $key, true) : '';
    }

    /** A term's image id, its own or its main-language term's (as TermContent shares them). */
    private static function imageId(\WP_Term $term, string $key): int
    {
        $own = (int) get_term_meta($term->term_id, $key, true);
        if ($own > 0) {
            return $own;
        }
        $original = ManualOrder::original((int) $term->term_id, $term->taxonomy);

        return $original !== (int) $term->term_id ? (int) get_term_meta($original, $key, true) : 0;
    }

    /**
     * A term's picture's alternative text in the request's language: what staff wrote beside it on this language's term,
     * or the media library's, its translation's (WPML Media) when it has one.
     */
    public static function alt(int $id, string $fallback, ?\WP_Term $term = null, string $key = ''): string
    {
        $own = $term instanceof \WP_Term && '' !== $key ? trim((string) get_term_meta($term->term_id, $key, true)) : '';
        if ('' !== $own) {
            return $own;
        }
        $translated = (int) apply_filters('wpml_object_id', $id, 'attachment', true);
        $alt        = trim((string) get_post_meta($translated > 0 ? $translated : $id, '_wp_attachment_image_alt', true));
        if ('' === $alt && $translated > 0 && $translated !== $id) {
            $alt = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
        }

        return '' !== $alt ? $alt : $fallback;
    }

    /** A brand's initials: the first letter of its first two words, "Verda Labs" VL, "Sunbridge" S. */
    public static function initials(string $name): string
    {
        $words = array_values(array_filter((array) preg_split('/\s+/u', trim($name))));
        $out   = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $out .= mb_strtoupper(mb_substr((string) $word, 0, 1));
        }

        return $out;
    }

    /** Whether a term belongs to the request's language (WPML does not filter every taxonomy in every context). */
    private static function inLanguage(\WP_Term $term): bool
    {
        $language = (string) apply_filters('wpml_current_language', null);
        $own      = (string) apply_filters('wpml_element_language_code', null, ['element_id' => (int) $term->term_taxonomy_id, 'element_type' => $term->taxonomy]);

        return '' === $language || '' === $own || $own === $language;
    }

    /**
     * Published products a shopper can find in the visitor's language, with these taxonomy conditions.
     *
     * @param list<array<string,mixed>> $tax
     * @return list<int>
     */
    private static function products(array $tax, int $limit): array
    {
        // WooCommerce's own product query: published, shown in the catalogue, in the request's language.
        $ids = wc_get_products([
            'status'           => 'publish',
            'visibility'       => 'catalog',
            'limit'            => $limit,
            'return'           => 'ids',
            'tax_query'        => $tax, // phpcs:ignore WordPress.DB.SlowDBQuery
            'suppress_filters' => false,
        ]);

        return array_map('intval', (array) $ids);
    }

    /**
     * Other collections that have products, for an empty collection: in the order the home page sets for them, then
     * by name; each with its image.
     *
     * @return list<array{name:string,url:string,image:string}>
     */
    public static function otherCollections(\WP_Term $term): array
    {
        $terms = get_terms(['taxonomy' => Collections::TAXONOMY, 'hide_empty' => false, 'exclude' => [(int) $term->term_id]]);
        $out   = [];
        foreach (is_array($terms) ? $terms : [] as $other) {
            if (! $other instanceof \WP_Term || ! self::inLanguage($other)) {
                continue;
            }
            if ([] === self::products([['taxonomy' => Collections::TAXONOMY, 'field' => 'term_id', 'terms' => [(int) $other->term_id]]], 1)) {
                continue;
            }
            // Its image, or its banner when it has only that.
            $image = self::imageId($other, TermContent::IMAGE) ?: self::imageId($other, TermContent::BANNER);
            $url   = get_term_link($other);
            $out[] = [
                'position' => (int) get_term_meta(ManualOrder::original((int) $other->term_id, $other->taxonomy), HomeSections::POSITION, true) ?: PHP_INT_MAX,
                'name'     => html_entity_decode($other->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url'      => is_wp_error($url) ? '' : (string) $url,
                'image'    => $image > 0 ? (string) wp_get_attachment_image_url($image, 'woocommerce_thumbnail') : '',
            ];
        }
        usort($out, static fn (array $a, array $b): int => [$a['position'], $a['name']] <=> [$b['position'], $b['name']]);

        return array_map(static function (array $row): array {
            unset($row['position']);

            return $row;
        }, array_slice($out, 0, self::OTHERS - 1));
    }

    /**
     * Brands that make similar products, for an empty brand: the brands with products in the categories this brand's
     * products are in (whatever their stock), the most products first; when it has none, the brands with the most
     * products. Each leads to its page.
     *
     * @return list<array{name:string,url:string}>
     */
    public static function similarBrands(\WP_Term $term): array
    {
        $own = get_posts([
            'post_type'        => 'product',
            'post_status'      => ['publish', 'private'],
            'numberposts'      => 200,
            'fields'           => 'ids',
            'tax_query'        => [['taxonomy' => 'product_brand', 'field' => 'term_id', 'terms' => [(int) $term->term_id]]], // phpcs:ignore WordPress.DB.SlowDBQuery
            'suppress_filters' => false,
        ]);
        $categories = [] === $own ? [] : wp_get_object_terms(array_map('intval', $own), 'product_cat', ['fields' => 'ids']);
        $tax        = is_array($categories) && [] !== $categories ? [['taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array_map('intval', $categories)]] : [];
        $products   = self::products($tax, 400);
        $counts     = [];
        foreach ([] === $products ? [] : wp_get_object_terms($products, 'product_brand', ['fields' => 'all_with_object_id']) as $brand) {
            if ($brand instanceof \WP_Term && (int) $brand->term_id !== (int) $term->term_id && self::inLanguage($brand)) {
                $counts[$brand->term_id] = ($counts[$brand->term_id] ?? 0) + 1;
            }
        }
        arsort($counts);
        $out = [];
        foreach (array_slice(array_keys($counts), 0, self::OTHERS, true) as $id) {
            $brand = get_term((int) $id, 'product_brand');
            $url   = $brand instanceof \WP_Term ? get_term_link($brand) : '';
            if ($brand instanceof \WP_Term && is_string($url)) {
                $out[] = ['name' => html_entity_decode($brand->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'url' => $url];
            }
        }

        return $out;
    }
}
