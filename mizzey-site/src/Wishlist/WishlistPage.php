<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Wishlist;

use MizzeySite\Storefront\ProductCard;

defined('ABSPATH') || exit;

/**
 * The visitor's saved products on the Wishlist page (WISH-01, WISH-03): the store's own product cards, most recently
 * saved first, in the request's language. Server-rendered, no script of its own. It stands in until the account screens
 * of Stage 3 are designed, so the heart in the header never leads to an empty page.
 *
 * Register ids: WISH-01, WISH-03. See specs/015 and specs/066, "Pages of text".
 */
final class WishlistPage
{
    public const BLOCK = 'mizzey/wishlist';

    public static function register(): void
    {
        add_action('init', [self::class, 'registerBlock']);
    }

    public static function registerBlock(): void
    {
        register_block_type(self::BLOCK, [
            'api_version'     => 3,
            'title'           => __('Wishlist', 'mizzey-site'),
            'category'        => 'theme',
            'supports'        => ['html' => false, 'inserter' => false],
            'render_callback' => [self::class, 'render'],
        ]);
    }

    public static function render(): string
    {
        if (! headers_sent()) {
            nocache_headers(); // One visitor's list: never on a stored page.
        }
        $cards = '';
        foreach (Wishlist::ids() as $id) {
            $product = Wishlist::shown($id);
            $card    = $product === null ? '' : ProductCard::block($product->get_id());
            $cards  .= $card === '' ? '' : '<li class="mizzey-wishlist__item">' . $card . '</li>';
        }
        if ($cards === '') {
            return sprintf(
                '<div class="mizzey-wishlist alignwide"><p>%s</p><p><a class="mizzey-button mizzey-button--primary" href="%s">%s</a></p></div>',
                esc_html__('Nothing is saved yet. Press the heart on a product to keep it here.', 'mizzey-site'),
                esc_url((string) wc_get_page_permalink('shop')),
                esc_html__('Start shopping', 'mizzey-site')
            );
        }
        return '<div class="mizzey-wishlist alignwide"><ul class="mizzey-wishlist__list" role="list">' . $cards . '</ul></div>';
    }
}
