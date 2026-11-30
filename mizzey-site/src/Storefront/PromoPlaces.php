<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Performance\PageCache;

/**
 * Where a promotional banner stands on the shop front (SSC-09), by itself: under the title card of a product list (the
 * shop, a category; a collection or a brand for a banner on every page), under the home page's hero, and at the top of
 * an ordinary page, after its title. Not on a search, a product, the cart, the checkout, the account or a page that is
 * not there. A page or a home page where staff placed the block `mizzey/promo-banners` shows it there instead.
 *
 * One strip a page: of several live banners, the first in the staff's order that says something.
 *
 * **Preview** (SSC-13): WordPress's own Preview of a banner opens a page of its first place (the home page for one on
 * every page) with the banner in it, whatever its dates, with what is written and not saved yet. Only for an account
 * that may edit it; for anyone else the address is the page as it is. A banner has no page of its own.
 *
 * Register ids: SSC-09, SSC-13. See specs/066-stage-2-shop-front, slice 7.
 */
final class PromoPlaces
{
    /** The top of the listing, to which its strip is added (mizzey-theme/inc/listing.php). */
    public const LISTING = 'mizzey_listing_top';
    /** The address parameter that names the banner being previewed. */
    public const PREVIEW = 'mizzey_banner';

    private static bool $printed = false;

    public static function register(): void
    {
        add_filter(self::LISTING, [self::class, 'inListing']);
        add_filter('render_block_mizzey/hero', [self::class, 'underHero']);
        add_filter('render_block_mizzey/page-title', [self::class, 'underTitle']);
        add_filter('render_block_core/post-content', [self::class, 'inPage'], 10, 3);
        add_filter('block_editor_settings_all', [self::class, 'editor'], 10, 2);
        add_filter('is_post_type_viewable', [self::class, 'viewable'], 10, 2);
        add_filter('post_type_link', [self::class, 'address'], 10, 2);
        add_filter('preview_post_link', [self::class, 'address'], 10, 2);
    }

    /* ---- The places ------------------------------------------------------------------------------------------------- */

    /** The top of a list: the strip straight after its title card, which is its one section, before the chips. @param mixed $html */
    public static function inListing($html = ''): string
    {
        $html  = (string) $html;
        $strip = self::strip(true, true);
        $end   = strpos($html, '</section>');
        $at    = $end === false ? strlen($html) : $end + strlen('</section>');

        return substr($html, 0, $at) . $strip . substr($html, $at);
    }

    /** @param mixed $html */
    public static function underHero($html)
    {
        return is_string($html) && is_front_page() && is_page() ? $html . self::strip(false, false) : $html;
    }

    /** The page's title, where its template prints one. @param mixed $html */
    public static function underTitle($html)
    {
        return is_string($html) && self::isTextPage() && str_contains($html, '<h1') ? $html . self::strip(true, false) : $html;
    }

    /**
     * The page's own content: after the title it opens with, or before everything. The home page's only when it has no
     * hero to stand under.
     *
     * @param mixed $html
     * @param mixed $parsed
     * @param mixed $block
     * @return mixed
     */
    public static function inPage($html, $parsed = [], $block = null)
    {
        $of = $block instanceof \WP_Block ? (int) ($block->context['postId'] ?? 0) : 0;
        if (! is_string($html) || self::$printed || ($of > 0 && $of !== (int) get_queried_object_id()) || ! (self::isTextPage() || (is_front_page() && is_page()))) {
            return $html;
        }
        // The content's wrapper, then a heading of level 1 when that is what it opens with.
        if (preg_match('#^\s*<[a-z]+[^>]*>\s*(?:<h1\b[^>]*>.*?</h1>)?#s', $html, $open) !== 1) {
            return $html;
        }

        return $open[0] . self::strip(true, false) . substr($html, strlen($open[0]));
    }

    private static function isTextPage(): bool
    {
        $woo = function_exists('is_account_page') && (is_account_page() || is_cart() || is_checkout());

        return is_page() && ! is_front_page() && ! $woo;
    }

    /** The strip of the page being viewed, once. */
    private static function strip(bool $first, bool $inset): string
    {
        if (self::$printed || (function_exists('is_search') && is_search())) {
            return '';
        }
        self::$printed = true;
        $post          = self::previewed();
        if ($post instanceof \WP_Post) {
            return self::wrap(PromoStrip::banner($post, $first), $inset);
        }
        $placed = is_page() ? self::placed(parse_blocks((string) get_post_field('post_content', get_queried_object_id(), 'raw'))) : [];

        return in_array(0, $placed, true) ? '' : self::wrap(Promotions::first(Promotions::currentContext(), $first, $placed), $inset);
    }

    /** The strip in its place. A block theme builds the page before its head, so its stylesheet is printed there. */
    public static function wrap(string $html, bool $inset = false): string
    {
        if ($html === '') {
            return '';
        }
        wp_enqueue_style(PromoStrip::STYLE);

        return sprintf('<div class="mizzey-promos%s alignfull">%s</div>', $inset ? ' mizzey-promos--inset' : '', $html);
    }

    /**
     * The banners a page's own blocks place by hand: 0 for the page's banner, else the one chosen.
     *
     * @return list<int>
     */
    private static function placed(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            if (($block['blockName'] ?? '') === 'mizzey/promo-banners') {
                $chosen = (int) ($block['attrs']['banner'] ?? 0);
                $out[]  = $chosen > 0 ? Promotions::original($chosen, Promotions::TYPE) : 0;
            }
            $out = array_merge($out, self::placed((array) ($block['innerBlocks'] ?? [])));
        }

        return $out;
    }

    /* ---- The editor -------------------------------------------------------------------------------------------------- */

    /**
     * A new banner starts with the strip, locked as its single block; so does one made of it. One written in other
     * blocks stays the staff's to edit.
     *
     * @param mixed $settings
     * @param mixed $context
     * @return mixed
     */
    public static function editor($settings, $context = null)
    {
        $post = is_object($context) && isset($context->post) ? $context->post : null;
        if (! is_array($settings) || ! $post instanceof \WP_Post || $post->post_type !== Promotions::TYPE) {
            return $settings;
        }
        $new = $post->post_status === 'auto-draft' && trim($post->post_content) === '';
        if ($new) {
            $settings['template'] = [[PromoStrip::BLOCK]];
        }
        if ($new || PromoStrip::only($post->post_content) !== null) {
            $settings['templateLock'] = 'all';
        }

        return $settings;
    }

    /* ---- The preview -------------------------------------------------------------------------------------------------- */

    /** Staff's screens offer Preview and View of a banner; nothing else treats it as a page. @param mixed $viewable */
    public static function viewable($viewable, $type = null): bool
    {
        $staff = (is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) && current_user_can('edit_pages');

        return (bool) $viewable || ($staff && is_object($type) && ($type->name ?? '') === Promotions::TYPE);
    }

    /**
     * A banner's address: a page of its first place, in the banner's language, with the banner in it.
     *
     * @param mixed $link
     * @param mixed $post
     * @return mixed
     */
    public static function address($link, $post = null)
    {
        if (! $post instanceof \WP_Post || $post->post_type !== Promotions::TYPE) {
            return $link;
        }
        $current  = apply_filters('wpml_current_language', null);
        $language = apply_filters('wpml_element_language_code', null, ['element_id' => (int) $post->ID, 'element_type' => Promotions::TYPE]);
        do_action('wpml_switch_language', is_string($language) && $language !== '' ? $language : $current);
        $page = '';
        foreach (Promotions::targets(Promotions::original((int) $post->ID, Promotions::TYPE)) as $target) {
            [$kind, $id] = array_pad(explode(':', $target, 2), 2, '');
            $local       = $id !== '' ? (int) apply_filters('wpml_object_id', (int) $id, $kind, true) : 0;
            $found       = match ($kind) {
                'product_cat' => get_term_link($local, 'product_cat'),
                'page'        => get_permalink($local),
                'shop'        => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '',
                'home', 'all' => apply_filters('wpml_permalink', home_url('/'), apply_filters('wpml_current_language', null)),
                default       => '',
            };
            if (is_string($found) && $found !== '') {
                $page = $found;
                break;
            }
        }
        if ($page === '') {
            $page = (string) apply_filters('wpml_permalink', home_url('/'), apply_filters('wpml_current_language', null));
        }
        do_action('wpml_switch_language', $current);

        return add_query_arg(self::PREVIEW, (int) $post->ID, $page);
    }

    /** The banner the address previews, with what is written and not saved yet, for an account that may edit it. */
    private static function previewed(): ?\WP_Post
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, and only for who may edit it.
        $id   = isset($_GET[self::PREVIEW]) && is_scalar($_GET[self::PREVIEW]) ? absint(wp_unslash($_GET[self::PREVIEW])) : 0;
        $post = $id > 0 ? get_post($id) : null;
        if (! $post instanceof \WP_Post || $post->post_type !== Promotions::TYPE || $post->post_status === 'trash' || ! current_user_can('edit_post', $id)) {
            return null;
        }
        PageCache::doNotStore('banner-preview');
        $written = wp_get_post_autosave($id, get_current_user_id());
        if ($written instanceof \WP_Post && $written->post_modified_gmt >= $post->post_modified_gmt) {
            $post               = clone $post;
            $post->post_title   = $written->post_title;
            $post->post_content = $written->post_content;
        }

        return $post;
    }
}
