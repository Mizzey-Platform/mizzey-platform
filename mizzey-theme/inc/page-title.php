<?php

/**
 * A page's title and breadcrumb (About, Contact, Privacy and the rest), until the page's own stage draws it.
 *
 * templates/page.html carries this block, `mizzey/page-title`, over the page's content: the breadcrumb of the listing
 * and the page's title as its one h1, in the concept's page title style. It prints no title when the content brings its
 * own (a heading of level 1, or the hero, whose first slide is the page's h1). Cart, checkout and the home page have their
 * own templates; My Account keeps the plain template (index.html), because its screens carry their own titles.
 *
 * Register ids: NFR-04, NFR-11. See specs/066-stage-2-shop-front.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\PageTitle;

use function MizzeySite\Theme\Components\element;

defined('ABSPATH') || exit;

const BLOCK = 'mizzey/page-title';

add_action('init', __NAMESPACE__ . '\\register');
add_filter('page_template_hierarchy', __NAMESPACE__ . '\\template');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Page title and breadcrumb', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'heading',
        'description'     => __('The page’s title, with the way back above it.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

/**
 * My Account keeps the plain template.
 *
 * @param mixed $templates
 * @return mixed
 */
function template($templates)
{
    return is_array($templates) && function_exists('is_account_page') && is_account_page() ? array_values(array_diff($templates, ['page.php'])) : $templates;
}

/** Whether the page is one of text: not the home page, My Account, the cart or the checkout. */
function is_text_page(): bool
{
    $woo = function_exists('is_account_page') && (is_account_page() || is_cart() || is_checkout());

    return is_page() && ! is_front_page() && ! $woo;
}

function assets(): void
{
    move_moment();
    if (! is_text_page()) {
        return;
    }
    $file = get_theme_file_path('assets/css/page.css');
    wp_enqueue_style('mizzey-page', get_theme_file_uri('assets/css/page.css'), ['mizzey-header'], is_file($file) ? (string) filemtime($file) : null);
    if (has_block('mizzey/wishlist', get_queried_object_id())) {
        wishlist_script();
    }
}

/**
 * A card's picture going to the cart (C1-Motion-Moments 4.8), played by the Wishlist and the account's Saved for later.
 * Registered on every page and named to it below: the Wishlist's script imports it, and a guest's Wishlist changes in
 * place only when the page it is opened from names every module in its import map (specs/071). Named is not loaded.
 */
function move_moment(): void
{
    $file = get_theme_file_path('assets/js/move-moment.js');
    wp_register_script_module('mizzey-theme/move-moment', get_theme_file_uri('assets/js/move-moment.js'), [], is_file($file) ? (string) filemtime($file) : false);
}
add_filter('mizzey_navigation_modules', static fn(array $ids): array => array_merge($ids, ['mizzey-theme/move-moment']));

/** The Wishlist page's Move to cart and heart, answered in place (specs/015-wishlist, the C1-Wishlist board). */
function wishlist_script(bool $load = true): void
{
    move_moment();
    $js = get_theme_file_path('assets/js/wishlist-page.js');
    wp_register_script_module('mizzey-theme/wishlist-page', get_theme_file_uri('assets/js/wishlist-page.js'), ['mizzey-theme/move-moment', ['id' => '@wordpress/interactivity', 'import' => 'dynamic'], ['id' => 'mizzey-theme/toast', 'import' => 'dynamic']], is_file($js) ? (string) filemtime($js) : false);
    if ($load) {
        wp_enqueue_script_module('mizzey-theme/wishlist-page');
    }
}

function render(): string
{
    $page = get_queried_object();
    if (! $page instanceof \WP_Post || ! is_page()) {
        return '';
    }
    $own = has_block('mizzey/hero', $page) || 1 === preg_match('/<h1[\s>]/i', $page->post_content);

    return element('div', ['class' => 'mizzey-page-title alignfull'],
        element('div', ['class' => 'mizzey-listing__crumbs'], \MizzeySite\Theme\Listing\crumbs())
        . ($own ? '' : element('h1', ['class' => 'mizzey-page-title__text'], wp_kses_post(get_the_title($page)))));
}
