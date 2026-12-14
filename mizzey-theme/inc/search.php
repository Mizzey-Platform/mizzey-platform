<?php

/**
 * Search, as C1-Search-Desktop, C1-Search-Phone and the search panel of C1-Menus-Desktop and C1-Menus-Phone draw it
 * (spec 066, slice 8).
 *
 * - **The suggestion panel** (SRCH-03). The header's search field is slice 2's (inc/header.php, unchanged). A small
 *   script module, assets/js/search.js, is on every storefront page; on the first focus of the field it imports
 *   assets/js/search-panel.js and its stylesheet, assets/css/search-panel.css, so no page pays for the panel before a
 *   visitor reaches for it. The panel asks `GET mizzey/v1/search/suggest` (specs/058) after the page has loaded: a
 *   page in the guest page cache never holds a suggestion. The words, the icons and the loader it prints come from
 *   here, translated, as the module's data.
 * - **The results page** (SRCH-04, PLP-15). templates/product-search-results.html holds one dynamic block,
 *   `mizzey/search-results`: slice 6's listing (inc/listing.php) over WooCommerce's product search, with the query in
 *   the title, the line that names the forms the staff's list read (SRCH-06), the full filter set, Relevance first.
 * - **The zero-result page** (SRCH-05): says so with the query, the close searches (PopularSearches::close: prefix
 *   completions, then popular searches; four on a desktop, three on a phone, as drawn), the top categories (slice 5's
 *   category shortcuts) and a way back home.
 *
 * Search results carry a query string, so the page cache never stores them (Performance\PageCacheRequest).
 *
 * Register ids: SRCH-03, SRCH-04, SRCH-05, SRCH-06, SRCH-06a, PLP-15. See specs/066-stage-2-shop-front, slice 8, over
 * specs/058-search.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Search;

use MizzeySite\Search\PopularSearches;
use MizzeySite\Search\ProductSearch;
use MizzeySite\Search\Synonyms;
use MizzeySite\Storefront\Listing;
use MizzeySite\Storefront\ProductCard;

use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\loader;
use function MizzeySite\Theme\Icons\icon;
use function MizzeySite\Theme\Listing\drawer;
use function MizzeySite\Theme\Listing\filters;
use function MizzeySite\Theme\Listing\main;
use function MizzeySite\Theme\Listing\sheet;

defined('ABSPATH') || exit;

const BLOCK  = 'mizzey/search-results';
const HOOK   = 'mizzey-theme/search';
const PANEL  = 'mizzey-theme/search-panel';

add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
add_filter('script_module_data_' . HOOK, __NAMESPACE__ . '\\data');

function register(): void
{
    $panel = get_theme_file_path('assets/js/search-panel.js');
    wp_register_script_module(PANEL, get_theme_file_uri('assets/js/search-panel.js'), [], is_file($panel) ? (string) filemtime($panel) : false);
    $hook = get_theme_file_path('assets/js/search.js');
    wp_register_script_module(HOOK, get_theme_file_uri('assets/js/search.js'), [['id' => PANEL, 'import' => 'dynamic']], is_file($hook) ? (string) filemtime($hook) : false);
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Search results', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'search',
        'description'     => __('The search results page: the query, filters, sort, products and paging.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

/** The field's hook on every storefront page; the results page's own look on a search. */
function assets(): void
{
    if (is_admin()) {
        return;
    }
    wp_enqueue_script_module(HOOK);
    if (class_exists(Listing::class) && Listing::isSearch()) {
        $file = get_theme_file_path('assets/css/search.css');
        wp_enqueue_style('mizzey-search', get_theme_file_uri('assets/css/search.css'), ['mizzey-listing'], is_file($file) ? (string) filemtime($file) : null);
    }
}

/** The suggestion address in the page's language: the store's own REST route of specs/058. */
function suggest_url(): string
{
    $url  = rest_url('mizzey/v1/search/suggest');
    $lang = (string) apply_filters('wpml_current_language', null);

    return '' !== $lang ? (string) apply_filters('wpml_permalink', $url, $lang) : $url;
}

/**
 * What the panel needs, printed with the hook (WordPress's script module data): the address it asks, its stylesheet,
 * its words and icons.
 *
 * @param array<string,mixed> $data
 * @return array<string,mixed>
 */
function data(array $data): array
{
    $css = get_theme_file_path('assets/css/search-panel.css');

    return array_merge($data, [
        'url'    => suggest_url(),
        'css'    => add_query_arg('ver', is_file($css) ? (string) filemtime($css) : '1', get_theme_file_uri('assets/css/search-panel.css')),
        'loader' => loader(['label' => __('Finding suggestions', 'mizzey-site')]),
        'icons'  => ['search' => icon('search', ['size' => 20]), 'close' => icon('close', ['size' => 18]), 'fill' => icon('back', ['size' => 20])],
        'words'  => [
            'suggestions' => __('Suggestions', 'mizzey-site'),
            'products'    => __('Products', 'mizzey-site'),
            'finding'     => __('Finding suggestions', 'mizzey-site'),
            /* translators: %s: what the visitor typed in the search field. */
            'none'        => __('No suggestions for “%s”', 'mizzey-site'),
            'noneDesktop' => __('Press Enter to search anyway, or try one of these.', 'mizzey-site'),
            'nonePhone'   => __('Tap Search on the keyboard to look anyway, or try one of these.', 'mizzey-site'),
            'clear'       => __('Clear search', 'mizzey-site'),
            'cancel'      => __('Cancel', 'mizzey-site'),
            'search'      => __('Search', 'mizzey-site'),
            /* translators: %d: how many suggestions the panel shows. */
            'count'       => __('Suggestions shown: %d', 'mizzey-site'),
            'failed'      => __('Suggestions are not available right now. Press Enter to search.', 'mizzey-site'),
        ],
    ]);
}

/**
 * A sentence with the query in it, as HTML: the query between the typographic quotes of the page's language
 * (“collagen”), isolated so a Latin query keeps its place in an Arabic sentence and the other way round.
 */
function with_query(string $sentence, string $query): string
{
    /* translators: %s: the words a visitor searched for, between quotation marks. */
    $quoted = sprintf(esc_html__('“%s”', 'mizzey-site'), element('bdi', [], esc_html($query)));

    return sprintf(esc_html($sentence), $quoted);
}

/** @param array<string,mixed> $attributes */
function render(array $attributes = [], string $content = '', $block = null): string
{
    $view = class_exists(Listing::class) && Listing::isSearch() ? Listing::view() : null;
    if (null === $view) {
        return '';
    }
    $query = (string) $view['search'];

    if (0 === (int) $view['found'] && ! $view['filtered']) {
        return element('div', ['class' => 'mizzey-listing mizzey-search mizzey-search--none alignfull'], none($query));
    }

    $html = element('div', ['class' => 'mizzey-listing__layout'], filters($view) . main($view))
        . drawer($view) . sheet($view)
        . sprintf('<template id="mizzey-listing-skeleton">%s</template>', ProductCard::skeleton());

    return element('div', [
        // Driven by listing.js through navigation's lifecycle, as the category listing is (specs/071): no store of its own.
        'class'               => 'mizzey-listing mizzey-search alignfull',
        'data-count-url'      => esc_url((string) $view['countUrl']),
        'data-base'           => esc_url((string) $view['base']),
        'data-default-sort'   => Listing::defaultSort(),
        'data-updating'       => __('Updating', 'mizzey-site'),
    ], title($query) . $html);
}

/** The title card: "Results for “collagen”", and the line naming the forms the staff's list read. */
function title(string $query): string
{
    /* translators: %s: the search, between quotation marks. */
    $title = element('h1', ['class' => 'mizzey-listing__title'], with_query(__('Results for %s', 'mizzey-site'), $query));

    return element('section', ['class' => implode(' ', ['mizzey-listing__banner', 'is-plain']), 'aria-labelledby' => 'mizzey-listing-title'],
        element('div', ['class' => 'mizzey-listing__intro', 'id' => 'mizzey-listing-title'], $title . also($query)));
}

/**
 * The line under the title when the staff's list widened the search (C1-Search-Desktop 6): "Including results for
 * cream and كريم. Mizzey reads Franco-Arabic and Arabic as well as English."
 */
function also(string $query): string
{
    // The correct form of each group the list read, in each script: never a misspelling (Synonyms::also).
    $forms = class_exists(Synonyms::class) ? array_slice(Synonyms::also($query), 0, 3) : [];
    if ([] === $forms) {
        return '';
    }
    $bold  = array_map(static fn (string $f): string => element('strong', [], esc_html($f)), $forms);
    $last  = array_pop($bold);
    /* translators: 1: the forms of a search the staff's list adds, separated by commas, 2: the last of them. */
    $list  = [] === $bold ? $last : sprintf(esc_html__('%1$s and %2$s', 'mizzey-site'), implode(', ', $bold), $last);

    return element('p', ['class' => 'mizzey-search__also'], sprintf(
        /* translators: %s: the forms of the search the staff's list added, for example "cream and كريم". */
        esc_html__('Including results for %s.', 'mizzey-site'),
        $list
    ) . ' ' . esc_html__('Mizzey reads Franco-Arabic and Arabic as well as English.', 'mizzey-site'));
}

/** The zero-result page (C1-Search-Desktop 7, C1-Search-Phone 7): say so, the top categories, a way back. */
function none(string $query): string
{
    $card = element('section', ['class' => 'mizzey-search__none', 'aria-labelledby' => 'mizzey-search-none'],
        element('span', ['class' => 'mizzey-search__disc', 'aria-hidden' => 'true'], icon('search', ['size' => 40]))
        . element('div', ['class' => 'mizzey-search__none-body'],
            /* translators: %s: the search, between quotation marks. */
            element('h1', ['class' => 'mizzey-search__none-title', 'id' => 'mizzey-search-none'], with_query(__('No results for %s', 'mizzey-site'), $query))
            . element('p', ['class' => 'mizzey-search__none-text'],
                element('span', ['class' => 'mizzey-search__desktop'], esc_html__('Check the spelling, try fewer or more general words, or start from a category.', 'mizzey-site'))
                . element('span', ['class' => 'mizzey-search__phone'], esc_html__('Check the spelling or try fewer words.', 'mizzey-site')))
            . close_searches($query)));

    return $card . top() . element('p', ['class' => 'mizzey-search__back'], button([
        'label'   => __('Back to the home page', 'mizzey-site'),
        'variant' => 'secondary',
        'url'     => (string) apply_filters('wpml_home_url', home_url('/')),
    ]));
}

/** "Close searches" of the zero-result page, as chips; the heading is drawn on a desktop only and names the list on both. */
function close_searches(string $query): string
{
    $chips = '';
    foreach (class_exists(PopularSearches::class) ? PopularSearches::close($query) : [] as $chip) {
        $chips .= element('li', [], element('a', ['class' => 'mizzey-chip', 'href' => esc_url($chip['url'])], esc_html($chip['label'])));
    }
    if ('' === $chips) {
        return '';
    }

    return element('div', ['class' => 'mizzey-search__close'],
        element('p', ['class' => 'mizzey-search__close-title', 'id' => 'mizzey-search-close'], esc_html__('Close searches', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-search__close-list', 'role' => 'list', 'aria-labelledby' => 'mizzey-search-close'], $chips));
}

/**
 * "Top categories": slice 5's category shortcuts (the categories staff show on the home page, and the tile for all of
 * them); when staff show none, the most stocked categories specs/058 offers, as chips.
 */
function top(): string
{
    $title = element('h2', ['class' => 'mizzey-search__top-title', 'id' => 'mizzey-search-top'], esc_html__('Top categories', 'mizzey-site'));
    $tiles = class_exists(\MizzeySite\Blocks\TermSections::class) ? render_block(['blockName' => 'mizzey/category-shortcuts', 'attrs' => [], 'innerBlocks' => [], 'innerHTML' => '', 'innerContent' => []]) : '';
    if ('' === trim((string) $tiles) && class_exists(ProductSearch::class)) {
        $chips = '';
        foreach (ProductSearch::emptySuggestions()['categories'] as $category) {
            $chips .= element('li', [], element('a', ['class' => 'mizzey-chip', 'href' => esc_url((string) $category['url'])], esc_html((string) $category['name'])));
        }
        $tiles = '' !== $chips ? element('ul', ['class' => 'mizzey-search__chips', 'role' => 'list'], $chips) : '';
    }
    if ('' === trim((string) $tiles)) {
        return '';
    }

    return element('section', ['class' => 'mizzey-search__top', 'aria-labelledby' => 'mizzey-search-top'], $title . $tiles);
}
