<?php

/**
 * The collection page and the brand page (spec 066, slice 7), as C1-Collection-Desktop, C1-Collection-Phone,
 * C1-Brand-Desktop and C1-Brand-Phone draw them.
 *
 * Both are slice 6's category listing (inc/listing.php, the block `mizzey/category-listing` in
 * templates/taxonomy-product_collection.html and taxonomy-product_brand.html): the same filters, toolbar, cards, paging
 * and states. What differs is drawn here:
 *
 * - **The top of a collection**: its image (732 by 320 on a desktop, the words 40 beside it; 358 by 200 on a phone, the
 *   words under it), the tag that says the team chose and ordered these, the name, the text.
 * - **The top of a brand**: the tinted panel with the logo fitted whole in a white tile, or the initials on the tint
 *   when there is no logo, the name, the text.
 * - **A long name or text**: two lines each. The text is printed whole; assets/js/term-pages.js clamps it to two lines
 *   only when it runs over two at the current width, and then shows "Read more", which opens it and gives the focus
 *   to the text. Without the script the text stays whole.
 * - **An empty collection or brand**: the empty card with its line icon, then other collections (the home page's
 *   collection tiles, TermSections::collectionTile) or similar brands (chips). The line that points to them shows only
 *   when there are some. "See all brands" leads to the brands index while one is offered (TermPages::indexUrl()).
 *
 * The data is MizzeySite\Storefront\TermPages; the look is assets/css/term-pages.css. Every word a visitor reads is
 * translatable in the mizzey-site domain; names and texts are the store's own, per language.
 *
 * Register ids: IA-04, IA-05, SSC-05, SSC-06. See specs/066-stage-2-shop-front, slice 7.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\TermPages;

use MizzeySite\Blocks\TermSections;
use MizzeySite\Storefront\Listing;
use MizzeySite\Storefront\TermPages;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\chip;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;
use function MizzeySite\Theme\Listing\classes;

defined('ABSPATH') || exit;

add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    $file = get_theme_file_path('assets/js/term-pages.js');
    wp_register_script_module('mizzey-theme/term-pages', get_theme_file_uri('assets/js/term-pages.js'), [], is_file($file) ? (string) filemtime($file) : false);
}

/** Whether the page is a collection or a brand page. */
function is_term_page(): bool
{
    return is_tax(['product_brand', \MizzeySite\Catalogue\Collections::TAXONOMY]);
}

function assets(): void
{
    if (! class_exists(TermPages::class) || ! is_term_page()) {
        return;
    }
    $file = get_theme_file_path('assets/css/term-pages.css');
    wp_enqueue_style('mizzey-term-pages', get_theme_file_uri('assets/css/term-pages.css'), ['mizzey-listing'], is_file($file) ? (string) filemtime($file) : null);
    wp_enqueue_script_module('mizzey-theme/term-pages');
    // An empty collection offers other collections as the home page's collection tiles (slice 5).
    $view = Listing::view();
    if (null !== $view && 0 === (int) $view['found'] && ! $view['filtered'] && \MizzeySite\Catalogue\Collections::TAXONOMY === $view['term']->taxonomy) {
        wp_enqueue_style('mizzey-home-sections');
        // The section's own stylesheet, the second of its block.json "style" list.
        wp_enqueue_style(generate_block_asset_handle('mizzey/featured-collections', 'style', 1));
    }
}

/* ---- The top of a collection or a brand page ---------------------------------------------------------------------- */

/**
 * The name, the text and "Read more", shared by both tops.
 *
 * @param array<string,mixed> $view
 */
function words(array $view, string $tag = ''): string
{
    $text = '';
    if ('' !== (string) $view['description']) {
        $id    = 'mizzey-term-text';
        $text  = element('p', ['class' => 'mizzey-term__text', 'id' => $id, 'tabindex' => '-1'], esc_html((string) $view['description']));
        // Shown by the script only when the text runs over two lines.
        $text .= element('button', ['type' => 'button', 'class' => 'mizzey-term__more', 'aria-controls' => $id, 'aria-expanded' => 'false', 'hidden' => true], esc_html__('Read more', 'mizzey-site'));
    }

    return element('div', ['class' => 'mizzey-term__words'],
        $tag
        . element('h1', ['class' => 'mizzey-term__title', 'id' => 'mizzey-listing-title'], esc_html((string) $view['name']))
        . $text);
}

/**
 * An image of the top, at 1x and 2x.
 *
 * @param array{url:string,srcset:string,alt:string,link:string} $image
 */
function picture(array $image, int $width, int $height, bool $first): string
{
    return sprintf('<img%s>', attributes([
        'src'           => esc_url($image['url']),
        'srcset'        => '' !== $image['srcset'] ? esc_attr($image['srcset']) : null,
        'alt'           => esc_attr($image['alt']),
        'width'         => (string) $width,
        'height'        => (string) $height,
        'decoding'      => 'async',
        'fetchpriority' => $first ? 'high' : null,
    ]));
}

/**
 * C1-Collection-Desktop and C1-Collection-Phone, frames 1 and 3.
 *
 * @param array<string,mixed> $view
 */
function collection(array $view): string
{
    $image = $view['intro']['image'];
    $media = '';
    if (is_array($image)) {
        $img   = picture($image, 732, 320, true);
        $media = '' !== (string) $image['link']
            ? element('a', ['class' => 'mizzey-term__media', 'href' => esc_url((string) $image['link'])], $img)
            : element('span', ['class' => 'mizzey-term__media'], $img);
    }
    $tag = element('span', ['class' => classes('mizzey-badge', 'mizzey-badge--tint', 'mizzey-term__tag')], esc_html__('Picked by the Mizzey team, in their order', 'mizzey-site'));

    return element('section', ['class' => classes('mizzey-term', 'mizzey-term--collection', '' === $media ? 'is-plain' : ''), 'aria-labelledby' => 'mizzey-listing-title'], $media . words($view, $tag));
}

/**
 * C1-Brand-Desktop and C1-Brand-Phone, frames 1, 2 and 4: the logo whole in its white tile, or the initials.
 *
 * @param array<string,mixed> $view
 */
function brand(array $view): string
{
    $image = $view['intro']['image'];
    $inner = is_array($image)
        ? picture($image, 224, 96, false)
        : element('span', ['class' => 'mizzey-term__initials', 'aria-hidden' => 'true'], esc_html((string) $view['intro']['initials']));

    return element('section', ['class' => classes('mizzey-term', 'mizzey-term--brand'), 'aria-labelledby' => 'mizzey-listing-title'],
        element('span', ['class' => classes('mizzey-term__logo', is_array($image) ? '' : 'is-initials')], $inner) . words($view));
}

/** @param array<string,mixed> $view */
function top(array $view): string
{
    return 'product_brand' === $view['term']->taxonomy ? brand($view) : collection($view);
}

/* ---- An empty collection or brand --------------------------------------------------------------------------------- */

/** A line in two forms: the desktop board's and the phone board's, which word it differently. */
function wide_narrow(string $wide, string $narrow): string
{
    if ($wide === $narrow) {
        return esc_html($wide);
    }

    return element('span', ['class' => 'mizzey-term__wide'], esc_html($wide)) . element('span', ['class' => 'mizzey-term__narrow'], esc_html($narrow));
}

/** @param array<string,mixed> $view */
function empty_page(array $view): string
{
    $brand  = 'product_brand' === $view['term']->taxonomy;
    $name   = (string) $view['name'];
    $others = (array) $view['others'];
    $any    = [] !== $others;
    $action = '';
    if ($brand) {
        /* translators: %s: the name of a brand that has no products now. */
        $title = esc_html(sprintf(__('No %s products right now', 'mizzey-site'), $name));
        $text  = $any
            ? wide_narrow(__('They sell out often. These brands make similar products.', 'mizzey-site'), __('These brands make similar products.', 'mizzey-site'))
            : esc_html__('They sell out often.', 'mizzey-site');
        $all = TermPages::indexUrl();
        if ('' !== $all) {
            // On a phone the board offers the similar brands only; with none to offer, the way back shows there too.
            $button = button(['label' => __('See all brands', 'mizzey-site'), 'variant' => 'secondary', 'url' => $all]);
            $action = $any ? element('span', ['class' => 'mizzey-term__wide'], $button) : $button;
        }
    } else {
        /* translators: %s: the name of a collection that has no products now. */
        $title = wide_narrow(sprintf(__('Nothing in %s right now', 'mizzey-site'), $name), __('Nothing here right now', 'mizzey-site'));
        $text  = $any
            ? wide_narrow(__('The team is restocking this collection. Until it is back, these collections are full.', 'mizzey-site'), __('The team is restocking this collection.', 'mizzey-site'))
            : esc_html__('The team is restocking this collection.', 'mizzey-site');
    }
    $card = element('div', ['class' => classes('mizzey-listing__empty', 'mizzey-listing__empty--category', 'mizzey-listing__empty--term')],
        element('div', ['class' => 'mizzey-empty'],
            element('span', ['class' => 'mizzey-empty__disc', 'aria-hidden' => 'true'], icon('grid-empty', ['size' => 40]))
            // The words in one block beside the disc on a desktop, so they sit in the middle of its height.
            . element('div', ['class' => 'mizzey-term__empty-words'],
                element('h2', ['class' => 'mizzey-empty__title'], $title)
                . element('p', ['class' => 'mizzey-empty__text'], $text)
                . $action)));

    return $card . ($brand ? similar($others) : others($others));
}

/**
 * The similar brands, as chips under the empty card.
 *
 * @param list<array{name:string,url:string}> $brands
 */
function similar(array $brands): string
{
    if ([] === $brands) {
        return '';
    }
    $items = '';
    foreach ($brands as $brand) {
        $items .= element('li', [], chip(['label' => (string) $brand['name'], 'url' => (string) $brand['url']]));
    }

    return element('nav', ['class' => classes('mizzey-term__others', 'mizzey-term__others--brands'), 'aria-label' => __('Similar brands', 'mizzey-site')], element('ul', ['role' => 'list'], $items));
}

/**
 * Other collections, as the home page's collection tiles (TermSections::collectionTile).
 *
 * @param list<array{name:string,url:string,image:string}> $collections
 */
function others(array $collections): string
{
    if ([] === $collections || ! class_exists(TermSections::class)) {
        return '';
    }
    $tiles = '';
    foreach ($collections as $collection) {
        $tiles .= TermSections::collectionTile($collection);
    }

    return element('section', ['class' => classes('mizzey-term__others', 'mizzey-term__others--collections', 'mizzey-collections'), 'aria-labelledby' => 'mizzey-term-others'],
        element('h2', ['class' => 'mizzey-term__others-title', 'id' => 'mizzey-term-others'], esc_html__('More collections', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-collections__list', 'role' => 'list'], $tiles));
}
