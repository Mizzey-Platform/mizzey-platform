<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Blocks;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Collections;
use MizzeySite\Storefront\CategoryImage;
use MizzeySite\Storefront\HomeSections;
use MizzeySite\Storefront\ProductCard;
use MizzeySite\Storefront\ProductRail;
use MizzeySite\Storefront\TermPages;

/**
 * The home page's term sections, as C1-Home-Phone, C1-Home-Phone-Arabic and C1-Home-Desktop draw them:
 *
 * - **Category shortcuts** (HOME-05): up to seven categories as image tiles with their names, and an "All categories"
 *   tile with the number of categories; four to a row on a phone, eight on a desktop.
 * - **Featured collections** (HOME-04): collections as square images, each with its name on a white pill, as many as
 *   the editor sets; two to a row on a phone, four on a desktop, and past four the row slides.
 * - **Brand highlights** (HOME-06): the brands as tiles (the owner, 29 November 2026, the concept), by name or by their
 *   picture as the editor chooses; two to a row on a phone, six on a desktop, and past six the row slides. "All brands"
 *   sits at the heading's end (the brands index when the editor sets no address, and the shop while none is offered).
 *
 * A row that slides is the product rail's (ProductRail::row): its arrows, keyboard, swipe, snap and reduced motion.
 *
 * Which terms show, and in what order, is set on each category, collection and brand ("Show on the home page" and a
 * position, specs/056, HomeSections::onHome), in the visitor's language. The editor writes the heading and the link
 * words. A section with no term to show renders nothing (AC-3).
 *
 * Register ids: HOME-04, HOME-05, HOME-06, HOME-10. See specs/066-stage-2-shop-front, slice 5, and specs/056.
 */
final class TermSections
{
    public const CATEGORY_TILES  = 7;
    /** How many fill a row on a desktop; past it the row slides. */
    public const COLLECTIONS_FIT = 4;
    public const BRANDS_FIT      = 6;
    public const BRANDS_MAX      = 24;
    /** A brand's picture: the tile's inner width on a desktop, and on a phone. */
    public const LOGO_SIZES      = ['(min-width:1024px)', '160px', '140px'];

    /** @param array<string,mixed> $attributes */
    public static function renderCategories(array $attributes): string
    {
        $terms = array_slice(HomeSections::onHome('product_cat'), 0, self::CATEGORY_TILES);
        if ([] === $terms) {
            return '';
        }
        $heading = Section::plain($attributes['heading'] ?? '');
        $id      = wp_unique_id('mizzey-shortcuts-');
        return sprintf(
            '<section %s>%s%s</section>',
            Section::wrapper('category-shortcuts', ['mizzey-shortcuts'], ['aria-labelledby' => '' !== $heading ? $id : null]),
            Section::head($heading, '', '', $id),
            self::shortcuts($terms, $attributes)
        );
    }

    /**
     * The category tiles and the tile of all of them. Also offered by the page-not-found page (spec 066).
     *
     * @param list<array<string,mixed>> $terms      Each category's name, address and picture.
     * @param array<string,mixed>       $attributes The section's own link words and address, when it has them.
     */
    public static function shortcuts(array $terms, array $attributes = []): string
    {
        $tiles = '';
        foreach ($terms as $term) {
            $tiles .= Section::el('li', ['class' => 'mizzey-shortcuts__item'], Section::el('a', ['class' => 'mizzey-shortcuts__link', 'href' => esc_url((string) $term['url'])],
                Section::el('span', ['class' => 'mizzey-shortcuts__image'], CategoryImage::html((int) ($term['image_id'] ?? 0), 'shortcut', ['class' => 'mizzey-home__tile-image']))
                . Section::el('span', ['class' => 'mizzey-shortcuts__name'], esc_html((string) $term['name']))));
        }
        $allUrl = self::allUrl($attributes);
        $label  = Section::plain($attributes['allLabel'] ?? '');
        if ('' !== esc_url($allUrl)) {
            $count  = self::categoryCount();
            /* translators: %s: the number of product categories, as digits. */
            $counted = sprintf(_n('%s category', '%s categories', $count, 'mizzey-site'), number_format_i18n($count));
            $tiles  .= Section::el('li', ['class' => ['mizzey-shortcuts__item', 'mizzey-shortcuts__item--all']], Section::el('a', ['class' => 'mizzey-shortcuts__link', 'href' => esc_url($allUrl)],
                Section::el('span', ['class' => ['mizzey-shortcuts__image', 'mizzey-shortcuts__image--all']],
                    self::icon('gridf', 32) . Section::el('span', ['class' => 'mizzey-shortcuts__count'], esc_html($counted)))
                . Section::el('span', ['class' => 'mizzey-shortcuts__name'], esc_html('' !== $label ? $label : __('All categories', 'mizzey-site')))));
        }

        return Section::el('ul', ['class' => 'mizzey-shortcuts__list', 'role' => 'list'], $tiles);
    }

    /** @param array<string,mixed> $attributes */
    public static function renderCollections(array $attributes): string
    {
        $count = (int) ($attributes['count'] ?? ProductSections::FALLBACK);
        $count = $count > 0 ? min(ProductSections::MAX, $count) : ProductSections::FALLBACK;
        $terms = taxonomy_exists(Collections::TAXONOMY) ? array_slice(HomeSections::onHome(Collections::TAXONOMY), 0, $count) : [];
        if ([] === $terms) {
            return '';
        }
        $slides = count($terms) > self::COLLECTIONS_FIT;
        $tiles  = '';
        foreach ($terms as $term) {
            $tiles .= self::collectionTile($term, $slides ? ['mizzey-products__item'] : []);
        }
        $heading = Section::plain($attributes['heading'] ?? '');
        if ($slides) {
            return self::slidingRow('featured-collections', 'mizzey-collections', $tiles, [
                'heading' => $heading,
                'label'   => $heading,
                'fit'     => self::COLLECTIONS_FIT,
                'back'    => __('Previous collections', 'mizzey-site'),
                'next'    => __('Next collections', 'mizzey-site'),
            ]);
        }
        $id      = wp_unique_id('mizzey-collections-');
        return sprintf(
            '<section %s>%s<ul class="mizzey-collections__list" role="list">%s</ul></section>',
            Section::wrapper('featured-collections', ['mizzey-collections'], ['aria-labelledby' => '' !== $heading ? $id : null]),
            Section::head($heading, '', '', $id),
            $tiles
        );
    }

    /**
     * One collection tile: the square image, the name on its pill with the chevron. Also offered by an empty collection
     * page (spec 066, slice 7).
     *
     * @param array<string,mixed> $term    The collection's name, address and image address.
     * @param list<string>        $classes The item's classes beside its own.
     */
    public static function collectionTile(array $term, array $classes = []): string
    {
        return Section::el('li', ['class' => ['mizzey-collections__item', ...$classes]], Section::el('a', ['class' => 'mizzey-collections__link', 'href' => esc_url((string) $term['url'])],
            self::image((string) $term['image'])
            . Section::el('span', ['class' => 'mizzey-collections__name'], Section::el('span', ['class' => 'mizzey-collections__text'], esc_html((string) $term['name'])) . self::icon('fwd', 20))));
    }

    /** @param array<string,mixed> $attributes */
    public static function renderBrands(array $attributes): string
    {
        $terms = taxonomy_exists('product_brand') ? array_slice(HomeSections::onHome('product_brand'), 0, self::BRANDS_MAX) : [];
        if ([] === $terms) {
            return '';
        }
        $slides = count($terms) > self::BRANDS_FIT;
        $logos  = 'logos' === ($attributes['show'] ?? 'names');
        $tiles  = '';
        foreach ($terms as $term) {
            $tiles .= self::brandTile($term, $logos, $slides);
        }
        $heading = Section::plain($attributes['heading'] ?? '');
        if ($slides) {
            return self::slidingRow('brand-highlights', 'mizzey-brands', $tiles, [
                'heading'   => $heading,
                'label'     => $heading,
                'link'      => '' !== Section::plain($attributes['allLabel'] ?? '') ? self::allBrandsUrl($attributes) : '',
                'linkLabel' => Section::plain($attributes['allLabel'] ?? ''),
                'back'      => __('Previous brands', 'mizzey-site'),
                'next'      => __('Next brands', 'mizzey-site'),
            ]);
        }
        $id      = wp_unique_id('mizzey-brands-');
        return sprintf(
            '<section %s>%s<ul class="mizzey-brands__list" role="list">%s</ul></section>',
            Section::wrapper('brand-highlights', ['mizzey-brands'], ['aria-labelledby' => '' !== $heading ? $id : null]),
            Section::head($heading, Section::plain($attributes['allLabel'] ?? ''), self::allBrandsUrl($attributes), $id),
            $tiles
        );
    }

    /**
     * One brand tile: its name, or its picture whole and centred (its name read in its place) when the section shows
     * logos and the brand has one.
     *
     * @param array<string,mixed> $term
     */
    private static function brandTile(array $term, bool $logos, bool $slides): string
    {
        $name = (string) $term['name'];
        $logo = $logos ? Section::image((int) ($term['image_id'] ?? 0), $name, 'mizzey-brands__logo', vsprintf('%s %s, %s', self::LOGO_SIZES), ['loading' => 'lazy']) : '';

        return Section::el('li', ['class' => ['mizzey-brands__item', $slides ? 'mizzey-products__item' : '']],
            Section::el('a', ['class' => 'mizzey-brands__link', 'href' => esc_url((string) $term['url'])],
                '' !== $logo ? $logo : Section::el('span', ['class' => 'mizzey-brands__name'], esc_html($name))));
    }

    /**
     * A section whose tiles slide, in the product rail's row.
     *
     * @param array<string,mixed> $args
     */
    private static function slidingRow(string $type, string $class, string $tiles, array $args): string
    {
        ProductCard::prepare();

        return sprintf('<div %s>%s</div>', Section::wrapper($type, ['mizzey-home-row', $class, $class . '--slides']), ProductRail::row($tiles, $args));
    }

    /**
     * Where an "All categories" or "All brands" link leads: the editor's address, or the shop when none is set. The
     * boards draw both links on every row, so an empty field, or the "#" an editor types as a placeholder, still
     * leads somewhere real.
     *
     * @param array<string,mixed> $attributes
     */
    private static function allUrl(array $attributes): string
    {
        $url = trim((string) ($attributes['allUrl'] ?? ''));
        if ('' !== $url && '#' !== $url) {
            return $url;
        }
        return function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('shop') : '';
    }

    /**
     * Where "All brands" leads: the editor's address, or the brands index while one is offered, or the shop.
     *
     * @param array<string,mixed> $attributes
     */
    private static function allBrandsUrl(array $attributes): string
    {
        $index = TermPages::indexUrl();
        $set   = trim((string) ($attributes['allUrl'] ?? ''));

        return '' !== $index && ('' === $set || '#' === $set) ? $index : self::allUrl($attributes);
    }

    /** The term's image, or the tint alone: the tile keeps its square either way. */
    private static function image(string $url): string
    {
        return '' === esc_url($url) ? '' : sprintf('<img class="mizzey-home__tile-image" src="%s" alt="" loading="lazy" decoding="async" width="300" height="300">', esc_url($url));
    }

    private static function icon(string $name, int $size): string
    {
        return function_exists('MizzeySite\Theme\Icons\icon') ? \MizzeySite\Theme\Icons\icon($name, ['size' => $size]) : '';
    }

    /** The store's top-level categories that hold products, in the visitor's language. */
    private static function categoryCount(): int
    {
        $terms = get_terms(['taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'fields' => 'ids']);
        return is_array($terms) ? count($terms) : 0;
    }
}
