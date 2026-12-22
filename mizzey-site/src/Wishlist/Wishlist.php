<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Wishlist;

use MizzeySite\Catalogue\CanonicalProduct;
use MizzeySite\Stock\StockGateway;

defined('ABSPATH') || exit;

/**
 * One minimal wishlist (B17): save, view, remove and move to cart, keyed to the canonical product or variation, so a
 * product saved in English and in Arabic is one entry. A customer's list is kept on their account (WISH-02), a guest's
 * in a signed cookie for the shopping session, WooCommerce's guest session lifetime (`wc_session_expiration`, two days
 * by default) (WISH-03). On sign-in or registration a guest's list is added to the account's, without duplicates, and
 * the guest's is cleared (US-11-06), by every sign-in route, an email link included; doing it again changes nothing.
 * No sharing, multiple lists or price alerts (P2).
 *
 * WooCommerce has no wishlist (P-015). Register ids: WISH-01 to WISH-04. See specs/015-wishlist.
 */
final class Wishlist
{
    private const CHOICES = '_mizzey_wishlist_choices';
    public const META   = '_mizzey_wishlist';
    public const COOKIE = 'mizzey_wishlist';

    public static function register(): void
    {
        add_action('wp_login', [self::class, 'onLogin'], 10, 2);
        add_action('user_register', [self::class, 'onRegister'], 10, 1);
        // A sign-in by email link fires no `wp_login` (which would count a second sign-in event).
        add_action('mizzey_signed_in_by', [self::class, 'onSignedInBy'], 10, 2);
        add_filter('woocommerce_set_cookie_options', [self::class, 'cookieOptions'], 10, 2);
    }

    /**
     * @param mixed $method
     * @param mixed $userId
     */
    public static function onSignedInBy($method, $userId): void
    {
        if ($method === 'link' && (int) $userId > 0) {
            self::mergeGuestInto((int) $userId);
            RecentlyViewed::mergeGuestInto((int) $userId);
        }
    }

    /**
     * The guest lists' cookies are sent on the store's own requests only (SameSite=Lax), so another site's request
     * cannot read or change a guest's lists with them.
     *
     * @param mixed $options
     * @param mixed $name
     * @return mixed
     */
    public static function cookieOptions($options, $name)
    {
        if (is_array($options) && in_array($name, [self::COOKIE, RecentlyViewed::COOKIE], true)) {
            $options['samesite'] = 'Lax';
        }

        return $options;
    }

    /** @return list<int> The visitor's canonical product ids, most recently saved first; only products they may see. */
    public static function ids(): array
    {
        return array_values(array_filter(self::stored(get_current_user_id()), static fn (int $id): bool => self::viewable(wc_get_product($id))));
    }

    /**
     * The record to show for a canonical product: its translation in the current language when the visitor may see
     * it, otherwise the canonical record itself, so a draft or private translation discloses nothing.
     */
    public static function shown(int $canonicalId): ?\WC_Product
    {
        $local = CanonicalProduct::inCurrentLanguage($canonicalId);
        if (self::viewable($local)) {
            return $local;
        }
        $canonical = wc_get_product($canonicalId);

        return self::viewable($canonical) ? $canonical : null;
    }

    /**
     * Whether the visitor may see the product: published (a variation, and its parent), or readable by them. A draft,
     * private or trashed product is neither saved nor shown, so the wishlist discloses nothing that is not on sale.
     *
     * @param mixed $product
     */
    public static function viewable($product): bool
    {
        if (! $product instanceof \WC_Product) {
            return false;
        }
        $parent = $product->is_type('variation') ? wc_get_product($product->get_parent_id()) : null;
        foreach (array_filter([$product, $parent]) as $record) {
            if ($record->get_status() !== 'publish' && ! current_user_can('read_post', $record->get_id())) {
                return false;
            }
        }

        return true;
    }

    /** Saves a product or variation (any language record); the canonical id, or null for no such product. */
    public static function add(int $productId): ?int
    {
        $canonical = CanonicalProduct::of($productId);
        if ($canonical === null || ! self::viewable($canonical) || ! self::viewable(wc_get_product($productId))) {
            return null;
        }
        $id   = $canonical->get_id();
        $list = array_values(array_diff(self::stored(get_current_user_id()), [$id]));
        array_unshift($list, $id);
        self::store(get_current_user_id(), array_slice($list, 0, self::capacity()));
        do_action('mizzey_wishlist_added', $productId);

        return $id;
    }

    public static function remove(int $productId): bool
    {
        $canonical = CanonicalProduct::of($productId);
        $id        = $canonical ? $canonical->get_id() : $productId;
        $list      = self::stored(get_current_user_id());
        if (! in_array($id, $list, true)) {
            return false;
        }
        self::store(get_current_user_id(), array_values(array_diff($list, [$id])));

        return true;
    }

    /**
     * Moves a saved item into the cart in one action (WISH-04): added, then taken off the wishlist. An item the stock
     * source says is sold out, or one the cart refuses, stays saved and the reason is given. A saved product with options
     * moves as the variation chosen for it in the Wishlist's options sheet (`$variationId`, one of its own variations;
     * `$chosen` names an option the variation leaves open), in the same one request.
     *
     * @param array<string,string> $chosen
     */
    public static function moveToCart(int $productId, int $variationId = 0, array $chosen = []): true|\WP_Error
    {
        $canonical = CanonicalProduct::of($productId);
        if ($canonical === null || ! in_array($canonical->get_id(), self::stored(get_current_user_id()), true)) {
            return new \WP_Error('mizzey_wishlist_not_saved', __('This item is not in your wishlist.', 'mizzey-site'), ['status' => 404]);
        }
        $shown = self::shown($canonical->get_id()) ?? $canonical;
        if ($variationId > 0) {
            $picked = wc_get_product($variationId);
            $parent = $picked instanceof \WC_Product_Variation ? CanonicalProduct::of($picked->get_parent_id()) : null;
            if ($parent === null || $parent->get_id() !== $canonical->get_id() || ! self::viewable($picked)) {
                return new \WP_Error('mizzey_wishlist_bad_option', __('This item could not be added to your cart, so it stays in your wishlist.', 'mizzey-site'), ['status' => 409]);
            }
            $shown = $picked;
        }
        // The stock source is the authority (D-19); WooCommerce's own field only when the source does not answer, as the
        // cart's check then fails closed at checkout (CartStock).
        $answer = StockGateway::make()->level($shown->get_id());
        if (! ($answer->isKnown() ? $answer->sellable(1) : $shown->is_in_stock())) {
            return new \WP_Error('mizzey_wishlist_out_of_stock', __('This item is out of stock, so it stays in your wishlist.', 'mizzey-site'), ['status' => 409]);
        }
        if (! WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        // Load the visitor's cart before adding, or WooCommerce's later lazy load from the session replaces the line just
        // added (a REST request starts with the cart unloaded).
        WC()->cart->get_cart();
        $variation = $shown->is_type('variation') ? $shown->get_id() : 0;
        $parent    = $variation ? $shown->get_parent_id() : $shown->get_id();
        $options = $variation ? $shown->get_variation_attributes() : [];
        foreach (self::choices(get_current_user_id())[$canonical->get_id()] ?? [] as $key => $value) {
            if (isset($options[$key]) && '' === $options[$key]) {
                $options[$key] = self::option((string) $key, $value, $parent);
            }
        }
        // An option the chosen variation leaves open ("Any"), as the sheet chose it.
        foreach ($chosen as $key => $value) {
            $key = 'attribute_' . sanitize_title((string) preg_replace('/^attribute_/', '', (string) $key));
            if (isset($options[$key]) && '' === $options[$key] && is_scalar($value)) {
                $options[$key] = wc_clean((string) $value);
            }
        }
        $key = WC()->cart->add_to_cart($parent, 1, $variation, $options);
        if (! $key) {
            // The cart's own reason, such as WooCommerce's stock field saying out of stock while the stock source holds
            // units (that field follows the source only once PRE-09's projection exists; specs/015 FR-009).
            $said = '';
            foreach ((array) wc_get_notices('error') as $notice) {
                $said = trim(html_entity_decode(wp_strip_all_tags((string) (is_array($notice) ? ($notice['notice'] ?? '') : $notice)), ENT_QUOTES, 'UTF-8'));
                if ($said !== '') {
                    break;
                }
            }
            wc_clear_notices();
            $message = $said !== ''
                /* translators: %s: the cart's reason for refusing the item. */
                ? sprintf(__('%s It stays in your wishlist.', 'mizzey-site'), $said)
                : __('This item could not be added to your cart, so it stays in your wishlist.', 'mizzey-site');

            return new \WP_Error('mizzey_wishlist_not_added', $message, ['status' => 409]);
        }
        self::remove($canonical->get_id());

        return true;
    }

    /**
     * Moves a cart line to the wishlist in one action (CART-04): saved, then taken out of the cart. A line that is not
     * in the cart, or a product that cannot be saved, changes nothing.
     */
    public static function fromCart(string $cartKey): true|\WP_Error
    {
        if (! WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        WC()->cart->get_cart();
        $line = WC()->cart->get_cart_item($cartKey);
        if ($line === []) {
            return new \WP_Error('mizzey_cart_no_line', __('This item is not in your cart.', 'mizzey-site'), ['status' => 404]);
        }
        $id = self::add((int) ($line['variation_id'] ?: $line['product_id']));
        if ($id === null) {
            return new \WP_Error('mizzey_wishlist_no_product', __('This product could not be found.', 'mizzey-site'), ['status' => 404]);
        }
        // A variation id fixes most choices. An "Any" attribute belongs only to this cart line.
        if ($line['variation_id']) {
            $open = array_filter($line['data']->get_variation_attributes(), static fn ($value) => '' === $value);
            $choices = [];
            foreach (array_intersect_key($line['variation'], $open) as $key => $value) {
                $choices[$key] = self::neutral((string) $key, (string) $value, (int) $line['product_id']);
            }
            if ($choices) {
                $user = get_current_user_id();
                self::saveChoices($user, [$id => $choices] + self::choices($user));
            }
        }
        WC()->cart->remove_cart_item($cartKey);

        return true;
    }

    /**
     * An open option kept so it reads the same in every language (FR-008): a global attribute's term as its
     * default-language id, a product's own attribute as its place in the product's list (translations keep the order).
     */
    public static function neutral(string $key, string $value, int $parent): array|string
    {
        $name = substr($key, strlen('attribute_'));
        if (taxonomy_exists($name)) {
            $term = get_term_by('slug', $value, $name);
            if ($term instanceof \WP_Term) {
                return ['t' => (int) apply_filters('wpml_object_id', $term->term_id, $name, true, apply_filters('wpml_default_language', null))];
            }
            return $value;
        }
        $product = wc_get_product($parent);
        // A product deleted since keeps its stored option, so it still reads, and stays removable.
        $attribute = $product instanceof \WC_Product ? ($product->get_attributes()[sanitize_title($name)] ?? null) : null;
        $index = $attribute instanceof \WC_Product_Attribute ? array_search($value, $attribute->get_options(), true) : false;
        return false === $index ? $value : ['i' => (int) $index, 'v' => $value];
    }

    /** The kept option in the language now shown. A plain string, as saved before, is used as it is. */
    public static function option(string $key, mixed $kept, int $parent): string
    {
        if (! is_array($kept)) {
            return (string) $kept;
        }
        $name = substr($key, strlen('attribute_'));
        if (isset($kept['t'])) {
            $term = get_term((int) apply_filters('wpml_object_id', (int) $kept['t'], $name, true), $name);
            return $term instanceof \WP_Term ? $term->slug : '';
        }
        $product = wc_get_product($parent);
        // A product deleted since keeps its stored option, so it still reads, and stays removable.
        $attribute = $product instanceof \WC_Product ? ($product->get_attributes()[sanitize_title($name)] ?? null) : null;
        $options = $attribute instanceof \WC_Product_Attribute ? $attribute->get_options() : [];
        return (string) ($options[(int) ($kept['i'] ?? -1)] ?? ($kept['v'] ?? ''));
    }

    /**
     * Keeps the options chosen for a saved product of the signed-in shopper, as `neutral()` gives them (076 FR-006:
     * a save moved to the Wishlist keeps its exact options).
     *
     * @param array<string, array|string> $choices Attribute key => language-neutral option.
     */
    public static function keep(int $canonicalId, array $choices): void
    {
        $user = get_current_user_id();
        if ($user <= 0 || $choices === [] || ! in_array($canonicalId, self::stored($user), true)) {
            return;
        }
        self::saveChoices($user, [$canonicalId => $choices] + self::choices($user));
    }

    /** Adds a guest's list to the account's, without duplicates, and clears the guest's. Idempotent. */
    public static function mergeGuestInto(int $userId): void
    {
        $guest = self::guest()->read();
        if ($userId <= 0 || $guest === []) {
            return;
        }
        $account = self::stored($userId);
        $merged  = array_values(array_unique(array_merge(array_diff($guest, $account), $account)));
        self::store($userId, array_slice($merged, 0, self::capacity()));
        $choices = array_intersect_key(self::choices(0), array_flip(array_diff($guest, $account)));
        if ($choices) {
            self::saveChoices($userId, $choices + self::choices($userId));
        }
        self::saveChoices(0, []);
        self::guest()->write([]);
    }

    /**
     * @param mixed $login
     * @param mixed $user
     */
    public static function onLogin($login, $user): void
    {
        if ($user instanceof \WP_User) {
            self::mergeGuestInto($user->ID);
            RecentlyViewed::mergeGuestInto($user->ID);
        }
    }

    /** @param mixed $userId */
    public static function onRegister($userId): void
    {
        self::mergeGuestInto((int) $userId);
        RecentlyViewed::mergeGuestInto((int) $userId);
    }

    public static function capacity(): int
    {
        return max(1, (int) apply_filters('mizzey_wishlist_capacity', 100));
    }

    /** The guest cookie, for the lifetime of WooCommerce's guest session. */
    public static function guest(): GuestCookie
    {
        return new GuestCookie(self::COOKIE, (int) apply_filters('wc_session_expiration', 2 * DAY_IN_SECONDS));
    }

    /** @return list<int> */
    private static function stored(int $userId): array
    {
        if ($userId > 0) {
            $meta = get_user_meta($userId, self::META, true);

            return is_array($meta) ? array_values(array_filter(array_map('intval', $meta))) : [];
        }

        return self::guest()->read();
    }

    /** Guest choices stay server-side, in the same WooCommerce session that supplied the cart line. */
    private static function choices(int $user): array
    {
        return (array) ($user ? (get_user_meta($user, self::CHOICES, true) ?: []) : WC()->session?->get(self::CHOICES, []));
    }

    private static function saveChoices(int $user, array $choices): void
    {
        if ($user) {
            update_user_meta($user, self::CHOICES, $choices);
        } else {
            WC()->session?->set(self::CHOICES, $choices ?: null);
        }
    }

    /** @param list<int> $ids */
    private static function store(int $userId, array $ids): void
    {
        $choices = self::choices($userId);
        if (array_diff_key($choices, array_flip($ids))) {
            self::saveChoices($userId, array_intersect_key($choices, array_flip($ids)));
        }
        if ($userId > 0) {
            update_user_meta($userId, self::META, $ids);

            return;
        }
        self::guest()->write($ids);
    }
}
