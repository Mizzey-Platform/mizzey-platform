<?php

/**
 * The blocks a page is made of, in the editor (SSC-13, US-22-10). The theme's templates carry one for each page the store
 * draws itself (a listing, a product, the search results, the brands, page not found, a page's title), and a page's own
 * content may carry a product card or rail. The server draws them from the page being visited, which the editor does not
 * have, so the canvas shows a plain box that names the block (assets/js/structure-editor.js, with canvas.js).
 *
 * None of them has a setting. Those of the templates are locked for everyone: nothing in the editor moves, removes,
 * renames or hides one, so no page of the store is emptied by mistake. The lock is the block's own default, so a template
 * saved before it is locked too; the templates lock the group around the block themselves.
 *
 * Register ids: SSC-13. See specs/066-stage-2-shop-front, "Preview".
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Structure;

defined('ABSPATH') || exit;

const SCRIPT = 'mizzey-structure-editor';
/** The templates' own blocks. */
const TEMPLATE = ['mizzey/category-listing', 'mizzey/brands-index', 'mizzey/search-results', 'mizzey/not-found', 'mizzey/cart', 'mizzey/checkout', 'mizzey/page-title', 'mizzey/product-buy', 'mizzey/product-details'];
/** Blocks a page's saved content may hold: whoever put one there may take it out. */
const CONTENT = ['mizzey/product-card', 'mizzey/product-rail', 'mizzey/wishlist'];

add_action('init', __NAMESPACE__ . '\\register', 5);
add_filter('register_block_type_args', __NAMESPACE__ . '\\args', 10, 2);

function register(): void
{
    $file = get_theme_file_path('assets/js/structure-editor.js');
    wp_register_script(
        SCRIPT,
        get_theme_file_uri('assets/js/structure-editor.js'),
        ['wp-blocks', 'wp-element', \MizzeySite\Theme\Canvas\SCRIPT],
        is_file($file) ? (string) filemtime($file) : false,
        true
    );
    wp_localize_script(SCRIPT, 'mizzeyStructure', ['blocks' => [...TEMPLATE, ...CONTENT]]);
}

/**
 * @param mixed $args
 * @param mixed $name
 * @return mixed
 */
function args($args, $name)
{
    $template = in_array($name, TEMPLATE, true);
    if (! is_array($args) || (! $template && ! in_array($name, CONTENT, true))) {
        return $args;
    }
    $args['editor_script_handles'] = [SCRIPT];
    if ($template) {
        $args['attributes'] = ['lock' => ['type' => 'object', 'default' => ['move' => true, 'remove' => true]]] + (array) ($args['attributes'] ?? []);
        $args['supports']   = ['lock' => false, 'renaming' => false, 'visibility' => false] + (array) ($args['supports'] ?? []);
    }

    return $args;
}
