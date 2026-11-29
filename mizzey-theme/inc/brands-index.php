<?php

/**
 * The brands index (spec 066, slice 7), as C1-Brand-Desktop frame 5 and C1-Brand-Phone frame 5 draw it: "All brands",
 * a search field that narrows the list as the shopper types (and says so when nothing is left), the letters A to Z
 * and # (a letter with no brand is dimmed and is not a link), then the brands under each letter, four columns on a
 * desktop and two on a phone.
 *
 * One dynamic block, `mizzey/brands-index`, in templates/mizzey-brands.html, served at the brand address word alone by
 * MizzeySite\Storefront\BrandsIndex. The look is assets/css/brands-index.css; the search and the current letter are
 * assets/js/brands.js. Kept apart, with those files, so the index can be taken out in one step (DECISIONS D-20 B8: an
 * index page is not contracted; the owner kept it as a recorded gift, D-40).
 *
 * Register ids: IA-05. See specs/066-stage-2-shop-front, slice 7.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\BrandsIndex;

use MizzeySite\Storefront\BrandsIndex;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Icons\icon;
use function MizzeySite\Theme\Listing\classes;

defined('ABSPATH') || exit;

const BLOCK = 'mizzey/brands-index';

add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    $file = get_theme_file_path('assets/js/brands.js');
    wp_register_script_module('mizzey-theme/brands', get_theme_file_uri('assets/js/brands.js'), [], is_file($file) ? (string) filemtime($file) : false);
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('All brands', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'editor-ul',
        'description'     => __('Every brand, A to Z, with a search field.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

function assets(): void
{
    if (! class_exists(BrandsIndex::class) || ! BrandsIndex::isIndex()) {
        return;
    }
    // The index shares the listing's page ground and breadcrumb (slice 6).
    $listing = get_theme_file_path('assets/css/listing.css');
    wp_enqueue_style('mizzey-listing', get_theme_file_uri('assets/css/listing.css'), ['mizzey-header'], is_file($listing) ? (string) filemtime($listing) : null);
    $file = get_theme_file_path('assets/css/brands-index.css');
    wp_enqueue_style('mizzey-brands-index', get_theme_file_uri('assets/css/brands-index.css'), ['mizzey-listing'], is_file($file) ? (string) filemtime($file) : null);
    wp_enqueue_script_module('mizzey-theme/brands');
}

/** @param array<string,mixed> $attributes */
function render(array $attributes = [], string $content = '', $block = null): string
{
    if (! class_exists(BrandsIndex::class)) {
        return '';
    }
    $data    = BrandsIndex::index();
    $letters = '';
    foreach ($data['letters'] as $letter) {
        $label = BrandsIndex::OTHER === $letter['letter']
            ? __('Brands that start with another character', 'mizzey-site')
            /* translators: %s: a letter of the alphabet. */
            : sprintf(__('Brands under %s', 'mizzey-site'), $letter['letter']);
        $letters .= $letter['has']
            ? element('a', ['class' => 'mizzey-brands-index__letter', 'href' => '#' . $letter['id'], 'aria-label' => $label], esc_html($letter['letter']))
            : element('span', ['class' => classes('mizzey-brands-index__letter', 'is-empty'), 'aria-hidden' => 'true'], esc_html($letter['letter']));
    }
    $groups = '';
    foreach ($data['groups'] as $group) {
        $items = '';
        foreach ($group['brands'] as $brand) {
            $items .= element('li', ['data-name' => mb_strtolower((string) $brand['name'])], element('a', ['href' => esc_url((string) $brand['url'])], esc_html((string) $brand['name'])));
        }
        $groups .= element('section', ['class' => 'mizzey-brands-index__group', 'id' => $group['id'], 'aria-labelledby' => $group['id'] . '-title', 'data-letter' => $group['letter']],
            element('h2', ['class' => 'mizzey-brands-index__initial', 'id' => $group['id'] . '-title'], esc_html($group['letter']))
            . element('ul', ['role' => 'list'], $items));
    }
    $field = 'mizzey-brands-find';

    return element('div', ['class' => classes('mizzey-brands-index', 'alignfull')],
        element('div', ['class' => classes('mizzey-listing__crumbs', 'mizzey-brands-index__crumbs')], \MizzeySite\Theme\Listing\crumbs())
        . element('h1', ['class' => 'mizzey-brands-index__title'], esc_html__('All brands', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-brands-index__search', 'role' => 'search'],
            element('label', ['class' => 'mizzey-visually-hidden', 'for' => $field], esc_html__('Search brands', 'mizzey-site'))
            . icon('search', ['size' => 20])
            . sprintf('<input%s>', attributes(['type' => 'search', 'id' => $field, 'class' => 'mizzey-brands-index__find', 'placeholder' => __('Search brands', 'mizzey-site'), 'autocomplete' => 'off', 'aria-controls' => 'mizzey-brands-list'])))
        . element('nav', ['class' => 'mizzey-brands-index__letters', 'aria-label' => __('Brands by letter', 'mizzey-site')], $letters)
        // Said when the search leaves nothing; empty (and taking no room) otherwise.
        . element('p', ['class' => 'mizzey-brands-index__none', 'role' => 'status'], '')
        . element('div', ['class' => 'mizzey-brands-index__list', 'id' => 'mizzey-brands-list', 'data-none' => __('No brand matches your search.', 'mizzey-site')], $groups));
}
