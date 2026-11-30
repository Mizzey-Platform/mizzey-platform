<?php

/**
 * The header, the strip and the footer in the editor's canvas (SSC-13, US-22-10: a content change is previewed as it will
 * appear). The Site Editor and the page editor draw them from the server, as the store does; this file gives the canvas
 * what the store's own pages have:
 *
 * - **The stylesheets** the store loads for these parts, in its order, as editor styles: WordPress puts them in the
 *   canvas only, each rule inside it, so nothing of them reaches the admin screen around it. canvas.css, the last of
 *   them, holds only what the canvas's own wrappers change. A block's `style_handles` would also load in the admin
 *   screen itself, which is why these blocks name theirs on the storefront alone (store_styles()).
 * - **The language being edited**: its direction, its words and its letters (assets/js/canvas.js, and language() here
 *   for the server's drawing), although the administration is English for everyone.
 * - **The header's form** of the page being edited (the home page, a product or cart page, any other).
 *
 * No script of the store runs there: the drawing is inert, its menus stay closed, and nothing sticks or hides.
 *
 * Register ids: SSC-13. See specs/066-stage-2-shop-front, "Preview".
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Canvas;

use MizzeySite\Theme\Footer;
use MizzeySite\Theme\Header;
use MizzeySite\Theme\Strip;

defined('ABSPATH') || exit;

const SCRIPT   = 'mizzey-canvas';
const LANGUAGE = 'mizzey_language';
const FORM     = 'mizzey_form';

add_action('init', __NAMESPACE__ . '\\register', 5);
add_action('enqueue_block_editor_assets', __NAMESPACE__ . '\\data');
add_filter('rest_request_before_callbacks', __NAMESPACE__ . '\\language', 10, 3);
add_filter('rest_request_after_callbacks', __NAMESPACE__ . '\\restore', 10, 3);

/**
 * The style handles of a block that names them for the storefront alone.
 *
 * @return list<string>
 */
function store_styles(string $handle): array
{
    return is_admin() ? [] : [$handle];
}

function register(): void
{
    $file = get_theme_file_path('assets/js/canvas.js');
    wp_register_script(
        SCRIPT,
        get_theme_file_uri('assets/js/canvas.js'),
        ['wp-block-editor', 'wp-blocks', 'wp-components', 'wp-compose', 'wp-data', 'wp-element', 'wp-server-side-render'],
        is_file($file) ? (string) filemtime($file) : false,
        true
    );
}

/** What the canvas needs to know: the language edited, and the pages whose header has a form of its own. */
function data(): void
{
    $language = edited();
    $forms    = [];
    $front    = 'page' === get_option('show_on_front') ? (int) get_option('page_on_front') : 0;
    $pages    = ['home' => [$front], 'compact' => function_exists('wc_get_page_id') ? [(int) wc_get_page_id('cart'), (int) wc_get_page_id('checkout')] : []];
    foreach ($pages as $form => $ids) {
        foreach (array_filter($ids, static fn (int $id): bool => $id > 0) as $id) {
            foreach (array_keys(languages() ?: ['en' => []]) as $code) {
                $forms[(int) apply_filters('wpml_object_id', $id, 'page', true, $code)] = $form;
            }
        }
    }
    wp_localize_script(SCRIPT, 'mizzeyCanvasData', [
        'language' => $language,
        'dir'      => 'ar' === $language ? 'rtl' : 'ltr',
        'lang'     => str_replace('_', '-', (string) (languages()[$language]['default_locale'] ?? $language)),
        'forms'    => (object) $forms,
    ]);
}

/** @return array<string,array<string,mixed>> */
function languages(): array
{
    $active = apply_filters('wpml_active_languages', null, ['skip_missing' => 0]);

    return is_array($active) ? $active : [];
}

/** The language of what is being edited: a post's own, otherwise the one the administration shows. */
function edited(): string
{
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $post   = $screen instanceof \WP_Screen && 'post' === $screen->base ? get_post() : null;
    $own    = $post instanceof \WP_Post ? apply_filters('wpml_post_language_details', null, $post->ID) : null;
    $code   = is_array($own) && ! empty($own['language_code']) ? (string) $own['language_code'] : (string) apply_filters('wpml_current_language', null);

    return isset(languages()[$code]) ? $code : Footer\language();
}

/** Whether a request draws one of these blocks for the canvas. */
function draws(\WP_REST_Request $request): bool
{
    foreach ([Header\BLOCK, Footer\BLOCK, Strip\BLOCK] as $block) {
        if ('/wp/v2/block-renderer/' . $block === $request->get_route()) {
            return true;
        }
    }

    return false;
}

/**
 * The server's drawing for the canvas is in the language edited, its words included: whoever edits reads the
 * administration in English.
 *
 * @param mixed $response
 * @param mixed $handler
 * @return mixed
 */
function language($response, $handler, \WP_REST_Request $request)
{
    $code = draws($request) && is_string($request[LANGUAGE]) ? $request[LANGUAGE] : '';
    if (isset(languages()[$code])) {
        do_action('wpml_switch_language', $code);
        drafts($request);
        switch_to_locale((string) (languages()[$code]['default_locale'] ?? get_locale()));
    }

    return $response;
}

/**
 * @param mixed $response
 * @param mixed $handler
 * @return mixed
 */
function restore($response, $handler, \WP_REST_Request $request)
{
    if (draws($request) && is_locale_switched()) {
        restore_previous_locale();
        do_action('wpml_switch_language', null);
    }

    return $response;
}

/** The menus edited and not yet saved, as the canvas sends them: this drawing's header and footer show them. */
function drafts(\WP_REST_Request $request): void
{
    $sent  = is_array($request['attributes']) ? ($request['attributes']['previewMenus'] ?? '') : '';
    $menus = is_string($sent) && '' !== $sent && current_user_can('edit_theme_options') ? json_decode($sent, true) : null;
    if (is_array($menus)) {
        add_filter('mizzey_navigation_content', static fn ($content, $id) => is_string($menus[(int) $id] ?? null) ? $menus[(int) $id] : $content, 10, 2);
    }
}

/** The header's form the canvas asks for, or '' outside it. */
function form(): string
{
    if (! defined('REST_REQUEST') || ! REST_REQUEST || ! isset($_GET[FORM])) { // phpcs:ignore WordPress.Security.NonceVerification -- how a drawing looks; nothing changes.
        return '';
    }
    $form = $_GET[FORM]; // phpcs:ignore WordPress.Security -- compared with a list.

    return in_array($form, ['home', 'listing', 'compact'], true) ? $form : '';
}
