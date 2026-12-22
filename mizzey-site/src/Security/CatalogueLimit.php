<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Cart\CartAttention;
use MizzeySite\Performance\PageCache;
use MizzeySite\Seo\Redirects;
use MizzeySite\Storefront\Listing;

/**
 * How many product, category and search pages one network address may open (spec 070, FR-006): counted when WordPress
 * has read the address and before any query for its products, signed-in visitors left out. A page the page cache
 * answers never reaches this code, so it is not counted; the edge rule (V-02) covers those.
 *
 * A page fetched ahead of a click is served up to half the number and refused past it with no hold, so what nobody
 * opened never closes the store to the person reading. A listing's count of its filters (?mizzey_count=1) is no page.
 *
 * Over the limit the visitor gets the theme's drawn page for an address with nothing to show (inc/not-found.php), with
 * its own words, status 429 and Retry-After, and nobody keeps it. Nothing is queried for it.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 4.
 */
final class CatalogueLimit
{
    private static ?LimitVerdict $refusal = null;

    public static function register(): void
    {
        // Ahead of WordPress's own handlers of a parsed address (10).
        add_action('parse_request', [self::class, 'count'], 5);
    }

    /** The refusal this page answers with, null on every other page. */
    public static function refusal(): ?LimitVerdict
    {
        return self::$refusal;
    }

    /** @param mixed $wp WordPress's request, with the address read into query variables. */
    public static function count($wp): void
    {
        if (! $wp instanceof \WP || is_admin() || is_user_logged_in()) {
            return;
        }
        $vars = array_filter($wp->query_vars, static fn ($value): bool => $value !== '' && $value !== null && $value !== []);
        $named = self::isShopOrProduct($vars);
        if (! self::isCatalogue($vars, self::taxonomyVars(), $named) || self::isTally($vars, $_GET[Listing::COUNT] ?? null, $named) || RequestLimits::exempt()) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }
        $verdict = self::ask(CartAttention::ahead());
        if (! $verdict->allowed) {
            self::refuse($wp, $verdict);
        }
    }

    /** The answer for one page; one fetched ahead is first asked against half the number, which counts and holds nothing. */
    public static function ask(bool $ahead, ?int $now = null): LimitVerdict
    {
        $half = $ahead ? Limiter::check(RequestLimits::CATALOGUE, null, $now, 2) : null;

        return $half !== null && ! $half->allowed ? $half : Limiter::attempt(RequestLimits::CATALOGUE, null, $now);
    }

    /**
     * Whether the address is a listing's own count of its filters, which draws no page (Listing::count). A product's
     * address is never one, so the count's variable cannot carry a product past the limit.
     *
     * @param array<string,mixed> $vars  the variables that carry a value
     * @param mixed               $asked the count's variable as sent
     * @param bool                $named whether the address names the shop page or a product
     */
    public static function isTally(array $vars, $asked, bool $named): bool
    {
        return $asked === '1' && ! isset($vars['product']) && ! isset($vars['name']) && ! isset($vars['p'])
            && ($named || ! isset($vars['page_id']))
            && (! isset($vars['s']) || in_array('product', (array) ($vars['post_type'] ?? []), true));
    }

    /**
     * Whether an address is a product, a list of products or a search, from its query variables alone.
     *
     * @param array<string,mixed> $vars       the variables that carry a value
     * @param list<string>        $taxonomies the variables and names of the product taxonomies
     */
    public static function isCatalogue(array $vars, array $taxonomies, bool $named): bool
    {
        if (isset($vars['rest_route']) || isset($vars['robots']) || isset($vars['sitemap'])) {
            return false;
        }

        return $named || isset($vars['product']) || isset($vars['s'])
            || in_array('product', (array) ($vars['post_type'] ?? []), true)
            || array_intersect($taxonomies, array_keys($vars)) !== []
            || in_array($vars['taxonomy'] ?? '', $taxonomies, true);
    }

    /** @return list<string> */
    private static function taxonomyVars(): array
    {
        $names = [];
        foreach (get_object_taxonomies('product', 'objects') as $taxonomy) {
            $names[] = $taxonomy->name;
            if (is_string($taxonomy->query_var) && $taxonomy->query_var !== '') {
                $names[] = $taxonomy->query_var;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The shop page by its name or number, and a product by its number.
     *
     * @param array<string,mixed> $vars
     */
    private static function isShopOrProduct(array $vars): bool
    {
        $shop = function_exists('wc_get_page_id') ? (int) wc_get_page_id('shop') : 0;
        $id   = (int) (is_scalar($vars['p'] ?? null) ? $vars['p'] : 0) ?: (int) (is_scalar($vars['page_id'] ?? null) ? $vars['page_id'] : 0);
        if ($id > 0) {
            return $id === $shop || get_post_type($id) === 'product';
        }

        return $shop > 0 && is_string($vars['pagename'] ?? null) && trim($vars['pagename'], '/') === get_page_uri($shop);
    }

    private static function refuse(\WP $wp, LimitVerdict $verdict): void
    {
        self::$refusal = $verdict;
        // WordPress's own way to ask for its page with nothing on it; the status is set below, after WordPress set 404.
        $wp->query_vars = ['error' => '404'];
        add_filter('posts_pre_query', [self::class, 'noPosts'], PHP_INT_MAX, 2);
        add_action('wp', [self::class, 'headers'], PHP_INT_MAX, 0);
        add_action('template_redirect', [self::class, 'headers'], PHP_INT_MIN, 0);
        add_filter('document_title_parts', [self::class, 'title'], PHP_INT_MAX);
        // The address exists: nothing to correct, and not a missing page to log.
        remove_action('template_redirect', 'redirect_canonical');
        remove_action('template_redirect', [Redirects::class, 'logMissing'], 99);
        if (class_exists(PageCache::class)) {
            PageCache::doNotStore('limited');
        }
        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
    }

    /**
     * @param mixed $posts
     * @param mixed $query
     * @return mixed
     */
    public static function noPosts($posts, $query)
    {
        return $query instanceof \WP_Query && $query->is_main_query() ? [] : $posts;
    }

    public static function headers(): void
    {
        if (self::$refusal === null || headers_sent()) {
            return;
        }
        status_header(TooManyRequests::STATUS);
        foreach (TooManyRequests::headers(self::$refusal) as $name => $value) {
            header($name . ': ' . $value);
        }
        header('Cache-Control:private,no-store,max-age=0', true);
    }

    /**
     * @param mixed $parts
     * @return mixed
     */
    public static function title($parts)
    {
        return is_array($parts) ? ['title' => self::heading()] + $parts : $parts;
    }

    public static function heading(): string
    {
        return __('Please wait a minute', 'mizzey-site');
    }

    public static function sentence(): string
    {
        return __('Too many pages were opened from your network in a short time. Wait a minute, then open the page again.', 'mizzey-site');
    }
}
