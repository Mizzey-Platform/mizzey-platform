<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Wishlist;

defined('ABSPATH') || exit;

/**
 * The wishlist and recently viewed lists over the REST API, for the storefront's screens (the designed screens wait for
 * PRE-03b). Each request acts on the visitor's own lists: a customer's when signed in (WordPress's REST cookie
 * authentication, with its nonce), a guest's otherwise (the signed cookie). Items come back in the request's language.
 * Every write carries the wishlist's own nonce as X-Mizzey-Nonce (fromVisitorsPage(); specs/070, FR-011).
 *
 * - `GET  mizzey/v1/wishlist`                    the saved items
 * - `POST mizzey/v1/wishlist/items`              `{ "id": n }` saves a product or variation
 * - `DELETE mizzey/v1/wishlist/items/{id}`       removes one
 * - `POST mizzey/v1/wishlist/items/{id}/cart`    moves one to the cart, or says why it stays (409); a product with
 *                                                options names its `variation` (and the open `attributes`);
 *                                                the answer carries the cart's `count` for the header, and the
 *                                                nonce to use now (a guest's first add begins their session)
 * - `POST mizzey/v1/wishlist/from-cart`          `{ "key": "..." }` moves a cart line to the wishlist (CART-04)
 * - `GET  mizzey/v1/recently-viewed`             recently viewed products
 * - `POST mizzey/v1/recently-viewed`             `{ "id": n }` records a guest's view, sent by the product page (RecentlyViewed)
 *
 * Register ids: WISH-01 to WISH-04, WISH-07. See specs/015-wishlist.
 */
final class WishlistRoutes
{
    public const NS = 'mizzey/v1';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        $id = ['id' => ['type' => 'integer', 'required' => true, 'minimum' => 1]];
        register_rest_route(self::NS, '/wishlist', ['methods' => 'GET', 'callback' => [self::class, 'list'], 'permission_callback' => '__return_true']);
        register_rest_route(self::NS, '/wishlist/items', ['methods' => 'POST', 'callback' => [self::class, 'add'], 'permission_callback' => [self::class, 'fromVisitorsPage'], 'args' => $id]);
        register_rest_route(self::NS, '/wishlist/items/(?P<id>\d+)', ['methods' => 'DELETE', 'callback' => [self::class, 'remove'], 'permission_callback' => [self::class, 'fromVisitorsPage'], 'args' => $id]);
        register_rest_route(self::NS, '/wishlist/items/(?P<id>\d+)/cart', ['methods' => 'POST', 'callback' => [self::class, 'move'], 'permission_callback' => [self::class, 'fromVisitorsPage'], 'args' => $id + [
            'variation'  => ['type' => 'integer', 'minimum' => 1],
            'attributes' => ['type' => 'object', 'additionalProperties' => ['type' => 'string', 'maxLength' => 200], 'maxProperties' => 20],
        ]]);
        register_rest_route(self::NS, '/wishlist/from-cart', ['methods' => 'POST', 'callback' => [self::class, 'fromCart'], 'permission_callback' => [self::class, 'fromVisitorsPage'], 'args' => ['key' => ['type' => 'string', 'required' => true, 'pattern' => '^[a-f0-9]{32}$']]]);
        register_rest_route(self::NS, '/recently-viewed', ['methods' => 'GET', 'callback' => [self::class, 'recent'], 'permission_callback' => '__return_true']);
    }

    public static function list(): \WP_REST_Response
    {
        return new \WP_REST_Response(['items' => self::items(Wishlist::ids())], 200);
    }

    public static function add(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        if (Wishlist::add((int) $request['id']) === null) {
            return new \WP_Error('mizzey_wishlist_no_product', __('This product could not be found.', 'mizzey-site'), ['status' => 404]);
        }

        return new \WP_REST_Response(['items' => self::items(Wishlist::ids())], 201);
    }

    public static function remove(\WP_REST_Request $request): \WP_REST_Response
    {
        Wishlist::remove((int) $request['id']);

        return new \WP_REST_Response(['items' => self::items(Wishlist::ids())], 200);
    }

    public static function move(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $moved = Wishlist::moveToCart((int) $request['id'], (int) ($request['variation'] ?? 0), (array) ($request['attributes'] ?? []));

        return $moved === true ? new \WP_REST_Response(['items' => self::items(Wishlist::ids()), 'count' => (int) WC()->cart->get_cart_contents_count()], 200, ['X-Mizzey-Nonce' => self::nonce()]) : $moved;
    }

    /** Starts with "woocommerce", so WooCommerce ties a guest's nonce to their session (`nonce_user_logged_out`). */
    public const NONCE = 'woocommerce-mizzey-wishlist';

    /** The nonce the storefront sends as X-Mizzey-Nonce; on the Store API cart as extensions.mizzey.wishlist_nonce. */
    public static function nonce(): string
    {
        return wp_create_nonce(self::NONCE);
    }

    /**
     * The wishlist and a cart line are changed only by a request from the visitor's own pages: the nonce is tied to the visitor's session
     * (a guest's WooCommerce session, a customer's sign-in), so a page elsewhere cannot use the visitor's cookies to
     * change their list or empty their cart. A refusal carries the nonce to use now, in a header no other site's script
     * can read (WordPress does not expose it), for a page kept in a cache or made before the visitor's session began.
     */
    public static function fromVisitorsPage(\WP_REST_Request $request): bool|\WP_Error
    {
        if (function_exists('wc_load_cart') && ! WC()->session) {
            wc_load_cart();
        }
        $nonce = (string) $request->get_header('x_mizzey_nonce');

        if ($nonce !== '' && wp_verify_nonce($nonce, self::NONCE)) {
            return true;
        }
        if (! headers_sent()) {
            rest_get_server()->send_header('X-Mizzey-Nonce', self::nonce());
        }

        return new \WP_Error('mizzey_wishlist_bad_nonce', __('Please reload the page and try again.', 'mizzey-site'), ['status' => 403]);
    }

    public static function fromCart(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $moved = Wishlist::fromCart((string) $request['key']);

        return $moved === true ? new \WP_REST_Response(['items' => self::items(Wishlist::ids())], 200) : $moved;
    }

    public static function recent(): \WP_REST_Response
    {
        $items = array_map(static fn (\WC_Product $p): array => self::item($p, (int) $p->get_id()), RecentlyViewed::products());

        return new \WP_REST_Response(['items' => $items], 200);
    }

    /**
     * @param list<int> $canonicalIds
     * @return list<array<string,mixed>>
     */
    private static function items(array $canonicalIds): array
    {
        $out = [];
        foreach ($canonicalIds as $id) {
            $shown = Wishlist::shown($id);
            if ($shown instanceof \WC_Product) {
                $out[] = self::item($shown, $id);
            }
        }

        return $out;
    }

    /** @return array<string,mixed> */
    private static function item(\WC_Product $shown, int $canonicalId): array
    {
        return [
            'id'        => $shown->get_id(),
            'canonical' => $canonicalId,
            'name'      => $shown->get_name(),
            'permalink' => $shown->get_permalink(),
            'in_stock'  => $shown->is_in_stock(),
        ];
    }
}
