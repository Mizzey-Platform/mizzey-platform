<?php

/**
 * The page-not-found page (spec 066), as C1-404-Desktop and C1-404-Phone draw it (frames F1): the band with the van that
 * followed a dotted route to a spot where there is nothing, one heading, one sentence, the search field, the way home,
 * and the top categories.
 *
 * One dynamic block, `mizzey/not-found`, placed in templates/404.html, which WordPress serves with status 404 for every
 * address with nothing behind it. The header is the one of every page, in the form the board gives this page (header.php,
 * form()). The search is the store's own (specs/058), a plain form, so it works without JavaScript. The categories are
 * the header menu's (MizzeySite\Storefront\NotFound), in the home page's tiles (TermSections), not a copy of them.
 *
 * The motion is the stylesheet's alone (assets/css/not-found.css): it plays once in 1.8 s as the page opens, and a
 * visitor who asks for less motion sees its last frame.
 *
 * Register ids: NFR-04, NFR-04a, NFR-11. See specs/066-stage-2-shop-front.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\NotFound;

use MizzeySite\Blocks\TermSections;
use MizzeySite\Security\CatalogueLimit;
use MizzeySite\Storefront\NotFound;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

const BLOCK    = 'mizzey/not-found';
const FIELD    = 'mizzey-not-found-search';
/** The route, the spot and the pin at the two sizes the boards draw: view box, the dotted path, the spot's centre. */
const PICTURES = [
    'wide'   => ['440 312', '<path d="M0 250C70 250 92 196 172 196L348 196"/>', 384, 196, 168, 81],
    'narrow' => ['326 180', '<path d="M0 140C44 140 60 106 112 106L246 106"/>', 282, 106, 112, 54],
];

add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Page not found', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'location',
        'description'     => __('The page an address with nothing behind it answers: the search, the way home and the top categories.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

function assets(): void
{
    if (! is_404()) {
        return;
    }
    // The category tiles' stylesheets, whatever their block.json lists, asked for in the head so nothing moves.
    foreach (\WP_Block_Type_Registry::get_instance()->get_registered('mizzey/category-shortcuts')->style_handles ?? [] as $handle) {
        wp_enqueue_style($handle);
    }
    $file = get_theme_file_path('assets/css/not-found.css');
    wp_enqueue_style('mizzey-not-found', get_theme_file_uri('assets/css/not-found.css'), ['mizzey-header'], is_file($file) ? (string) filemtime($file) : null);
}

/** The menu the header's block names in the header template part, or 0 for the menu named for it. */
function header_menu(): int
{
    $part = get_block_template(get_stylesheet() . '//header', 'wp_template_part');
    foreach ($part instanceof \WP_Block_Template ? parse_blocks($part->content) : [] as $block) {
        if (\MizzeySite\Theme\Header\BLOCK === $block['blockName']) {
            return (int) ($block['attrs']['menu'] ?? 0);
        }
    }

    return 0;
}

function render(): string
{
    // Too many pages opened from one network (specs/070, FR-006): the same page, with its own words and no search.
    $limited = class_exists(CatalogueLimit::class) && CatalogueLimit::refusal() !== null;
    $home = (string) apply_filters('wpml_home_url', home_url('/'));
    $form = element('form', ['class' => 'mizzey-not-found__search', 'role' => 'search', 'method' => 'get', 'action' => esc_url($home), 'aria-label' => __('Search', 'mizzey-site')],
        element('span', ['class' => 'mizzey-not-found__field'],
            element('label', ['class' => 'mizzey-visually-hidden', 'for' => FIELD], esc_html__('Search products and brands', 'mizzey-site'))
            . icon('search', ['size' => 20])
            . sprintf('<input%s>', attributes(['type' => 'search', 'id' => FIELD, 'name' => 's', 'class' => 'mizzey-not-found__input', 'placeholder' => __('Search products and brands', 'mizzey-site'), 'autocomplete' => 'off', 'enterkeyhint' => 'search'])))
        . sprintf('<input%s>', attributes(['type' => 'hidden', 'name' => 'post_type', 'value' => 'product']))
        . button(['label' => __('Search', 'mizzey-site'), 'size' => 'large', 'type' => 'submit']));
    $words = element('div', ['class' => 'mizzey-not-found__words'],
        element('p', ['class' => 'mizzey-not-found__code'], $limited ? '429' : '404')
        . element('h1', ['class' => 'mizzey-not-found__title', 'id' => 'mizzey-not-found-title'], $limited ? esc_html(CatalogueLimit::heading()) : esc_html__('This address isn’t on our route', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-not-found__line'], $limited ? esc_html(CatalogueLimit::sentence()) : esc_html__('The link may be old, or the page has moved. Search for what you need, or start again from the home page.', 'mizzey-site'))
        . ($limited ? '' : $form)
        . element('p', ['class' => 'mizzey-not-found__home'], button(['label' => __('Back to the home page', 'mizzey-site'), 'variant' => 'secondary', 'url' => $home])));

    return element('div', ['class' => 'mizzey-not-found alignfull'],
        element('section', ['class' => 'mizzey-not-found__band', 'aria-labelledby' => 'mizzey-not-found-title'], $words . picture('wide') . picture('narrow'))
        . ($limited ? '' : categories()));
}

/** One of the two drawings; the stylesheet shows the one that fits. The van is drawn for each direction. */
function picture(string $size): string
{
    [$box, $route, $x, $y, $width, $height] = PICTURES[$size];
    $svg = sprintf(
        '<svg viewBox="0 0 %1$s" focusable="false"><g class="mizzey-not-found__route">%2$s</g><circle class="mizzey-not-found__spot" cx="%3$d" cy="%4$d" r="35"/>'
        . '<g transform="translate(%5$d %6$d)"><g class="mizzey-not-found__pin"><path d="M12 21.5s-6.5-5.6-6.5-10.4a6.5 6.5 0 0 1 13 0c0 4.8-6.5 10.4-6.5 10.4z"/><circle cx="12" cy="11" r="2.3"/></g></g></svg>',
        $box,
        $route,
        $x,
        $y,
        $x - 12,
        $y - 12
    );
    $van = sprintf('<img%s>', attributes([
        'src'      => esc_url(get_theme_file_uri('assets/images/' . (is_rtl() ? 'van-rtl.webp' : 'van.webp'))),
        'alt'      => '',
        'width'    => (string) $width,
        'height'   => (string) $height,
        'decoding' => 'async',
    ]));

    return element('div', ['class' => implode(' ', ['mizzey-not-found__picture', 'mizzey-not-found__picture--' . $size]), 'aria-hidden' => 'true'],
        $svg . element('span', ['class' => 'mizzey-not-found__van'], $van));
}

/** "Top categories": the header menu's categories in the home page's tiles, and the tile of all of them. */
function categories(): string
{
    if (! class_exists(NotFound::class) || ! class_exists(TermSections::class)) {
        return '';
    }
    $terms = NotFound::categories(TermSections::CATEGORY_TILES, header_menu());

    return [] === $terms ? '' : sprintf(
        '<section class="mizzey-section mizzey-shortcuts mizzey-not-found__categories" aria-labelledby="mizzey-not-found-categories">%s%s</section>',
        element('div', ['class' => 'mizzey-home__head'], element('h2', ['class' => 'mizzey-home__heading', 'id' => 'mizzey-not-found-categories'], esc_html__('Top categories', 'mizzey-site'))),
        TermSections::shortcuts($terms)
    );
}
