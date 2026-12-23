<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;

defined('ABSPATH') || exit;

/**
 * A guest's cart survives registration and sign-in (CART-13, CART-14, CART-15) and merges predictably with the
 * account's saved cart (CART-18).
 *
 * On the first request after sign-in, WooCommerce moves the guest's session, cart included, to the account
 * (`WC_Session_Handler::migrate_guest_session_to_user_session()`, which fires `woocommerce_guest_session_to_user_id`),
 * and then adds the account's saved cart, but only when `wp_login` fired, and by replacing a saved line with the
 * guest's line of the same item rather than combining them (`WC_Cart_Session::get_cart_from_session()`, 11.1.0). So:
 *
 * - the merge runs only in the request where a guest session was moved to the account, whatever signed the customer
 *   in (the account page, registration, a sign-in link, a social sign-in plugin); a sign-in with no guest session
 *   (another device) restores the account's cart as WooCommerce does and adds nothing;
 * - it runs before WooCommerce's own merge (`woocommerce_load_cart_from_session`), combines quantities of the same
 *   line (CartLines: the same item, whatever path and language added it), keeps every other line of both carts, and
 *   caps them at what can be bought: one for an item sold one at a time, and the stock the stock source confirms,
 *   shared by every line of one stock item (an unanswered question caps nothing here; the cart check then says so,
 *   CartStock). WooCommerce's own stock field is not a limit (D-19). Prices are WooCommerce's own: each line is priced
 *   from its product as the cart loads;
 * - it clears WooCommerce's merge mark, saves the result as the account's cart and keeps which quantities it lowered, until the
 *   cart or the checkout says so on a page the shopper sees (lowered()).
 *
 * Every sign-in still marks the saved cart for WooCommerce's own restore (`set_logged_in_cookie`), as `wp_login` would.
 *
 * Register ids: CART-13, CART-14, CART-15, CART-18. See specs/018-cart.
 */
final class CartMerge
{
    /**
     * The session key of the quantities lowered when the carts joined, still to be said (072 F3), by record id: the name,
     * and whether a line of it was left. Apart from WooCommerce's one-time notices, which any page uses up.
     */
    public const LOWERED = 'mizzey_lowered';

    /** The session mark that a saved cart and a guest cart were just joined, for the cart page's note (072 F2). */
    public const TOGETHER = 'mizzey_cart_together';

    /** The session key holding the product or variation ids a joined saved cart added, named once at the checkout. */
    public const JOINED = 'mizzey_cart_joined';

    public const FLAG = '_woocommerce_load_saved_cart_after_login';

    /** The account a guest session was moved to in this request, if any. */
    private static ?int $migrated = null;

    public static function register(): void
    {
        add_action('set_logged_in_cookie', [self::class, 'mark'], 10, 4);
        add_action('woocommerce_guest_session_to_user_id', [self::class, 'migrated'], 10, 2);
        add_action('woocommerce_load_cart_from_session', [self::class, 'merge'], 1);
        add_action('woocommerce_cart_emptied', [self::class, 'apart'], 10, 0);
        add_action('woocommerce_cart_item_removed', [self::class, 'left'], 10, 0);
    }

    /**
     * F2 is still to be said: the carts were joined less than 24 hours ago and no page has said it yet. An older join
     * is cleared (the owner's ruling of 21 December 2026: said once, for 24 hours at most). Not for a page fetched ahead.
     */
    public static function together(): bool
    {
        if (CartAttention::ahead() || ! function_exists('WC') || ! WC()->session) {
            return false;
        }
        $when = (int) WC()->session->get(self::TOGETHER);
        if ($when > 0 && time() - $when < DAY_IN_SECONDS) {
            return true;
        }
        self::said();

        return false;
    }

    /** F2 has been said (the cart page or the checkout): it is not said again. */
    public static function said(): void
    {
        if (function_exists('WC') && WC()->session && null !== WC()->session->get(self::TOGETHER)) {
            WC()->session->set(self::TOGETHER, null);
        }
    }

    /**
     * The quantities lowered when the carts joined and still to be said, named in the page's language, now said, when the
     * shopper sees it (CartAttention::unseen()). One whose line has left the cart since is not said.
     *
     * @return list<array{0:int,1:string}> record id and name
     */
    public static function lowered(): array
    {
        if (CartAttention::unseen() || ! function_exists('WC') || ! WC()->session) {
            return [];
        }
        $kept = (array) WC()->session->get(self::LOWERED);
        if ([] === $kept) {
            return [];
        }
        WC()->session->set(self::LOWERED, null);
        $here  = static fn (int $id): int => (int) apply_filters('wpml_object_id', $id, get_post_type($id) ?: 'product', true);
        $lines = [];
        foreach (WC()->cart ? WC()->cart->get_cart() : [] as $line) {
            $lines[$here((int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)))] = true;
        }
        $said = [];
        foreach ($kept as $record => $one) {
            // One lowered to none never had a line to leave.
            if (empty($one['line']) || isset($lines[$here((int) $record)])) {
                $said[] = [(int) $record, CartAttention::named((int) $record, (string) ($one['name'] ?? ''))];
            }
        }

        return $said;
    }

    /** The shopper removed the last line: nothing lowered in it is left to say. */
    public static function left(): void
    {
        if (function_exists('WC') && WC()->session && WC()->cart && WC()->cart->is_empty()) {
            WC()->session->set(self::LOWERED, null);
        }
    }

    /** An emptied cart is no longer the two carts together: neither note of the join (072 F2, F3) is said. */
    public static function apart(): void
    {
        if (function_exists('WC') && WC()->session) {
            WC()->session->set(self::TOGETHER, null);
            WC()->session->set(self::LOWERED, null);
        }
    }

    /**
     * @param mixed $cookie
     * @param mixed $expire
     * @param mixed $expiration
     * @param mixed $userId
     */
    public static function mark($cookie, $expire, $expiration, $userId): void
    {
        if ((int) $userId > 0) {
            update_user_meta((int) $userId, self::FLAG, 1);
        }
    }

    /**
     * @param mixed $guestId
     * @param mixed $userId
     */
    public static function migrated($guestId, $userId): void
    {
        self::$migrated = (int) $userId > 0 ? (int) $userId : null;
    }

    public static function merge(): void
    {
        $userId = get_current_user_id();
        if ($userId <= 0 || self::$migrated !== $userId || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        // Once per move: a later load in this request, or another request, finds no guest session to add.
        self::$migrated = null;
        $meta   = '_woocommerce_persistent_cart_' . get_current_blog_id();
        $saved  = get_user_meta($userId, $meta, true);
        $saved  = is_array($saved) && is_array($saved['cart'] ?? null) ? $saved['cart'] : [];
        $guest  = WC()->session->get('cart', null);
        $merged = self::combine($saved, is_array($guest) ? $guest : [], StockGateway::make());
        WC()->session->set('cart', $merged['cart']);
        // The account's saved cart is the merged one at once, so another device signing in finds it (CART-09):
        // WooCommerce saves it only when the cart is next recalculated.
        update_user_meta($userId, $meta, ['cart' => $merged['cart']]);
        // WooCommerce's own merge would now add the saved cart again, replacing lines instead of combining them.
        delete_user_meta($userId, self::FLAG);
        // A guest cart joined with a saved one: the checkout names what the saved cart added, once (C1-Checkout, the
        // cart joined, 19 December 2026). Never a stock figure.
        if (is_array($guest) && $guest !== [] && $merged['added'] !== []) {
            WC()->session->set(self::JOINED, $merged['added']);
        }
        if ($merged['lowered'] !== []) {
            $left = array_map(static fn (array $line): int => (int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)), $merged['cart']);
            $kept = [];
            foreach ($merged['lowered'] as $record => $name) {
                $kept[$record] = ['name' => wp_strip_all_tags($name), 'line' => in_array($record, $left, true)];
            }
            WC()->session->set(self::LOWERED, $kept);
        } elseif ($merged['together']) {
            // Two carts became one, a line of each still there after the merge: the cart page says so once (072 F2).
            WC()->session->set(self::TOGETHER, time());
        }
    }

    /**
     * The saved cart and the guest cart as one: the same line's quantities added, the saved lines first, each line
     * capped at what can be bought, and the lines of one stock item sharing its confirmed stock.
     *
     * @param array<string,array<string,mixed>> $saved
     * @param array<string,array<string,mixed>> $guest
     * @return array{cart:array<string,array<string,mixed>>,lowered:array<int,string>,added:list<int>,together:bool}
     *         lowered: names by record id; together: a line of each cart is still there
     */
    public static function combine(array $saved, array $guest, StockGateway $gateway): array
    {
        $cart = CartLines::combine($saved);
        $mine = $cart;
        $guest = CartLines::combine($guest);
        foreach ($guest as $key => $line) {
            if (isset($cart[$key])) {
                $cart[$key]['quantity'] = (int) $cart[$key]['quantity'] + (int) ($line['quantity'] ?? 0);
            } else {
                $cart[$key] = $line;
            }
        }
        $lowered   = [];
        $added     = [];
        $remaining = [];
        $kept_from = ['saved' => false, 'guest' => false];
        foreach ($cart as $key => $line) {
            $record  = (int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0));
            $product = $record > 0 ? wc_get_product($record) : null;
            if (! $product instanceof \WC_Product) {
                continue;
            }
            $item     = StockIdentity::resolve($record);
            $identity = $item !== null ? $item->id : -$record;
            if (! array_key_exists($identity, $remaining)) {
                $answer               = $gateway->level($record);
                $remaining[$identity] = $answer->isKnown() ? (int) $answer->quantity : null;
                // One of an item sold one at a time, for all its lines (its language records) together.
                if ($product->is_sold_individually()) {
                    $remaining[$identity] = $remaining[$identity] === null ? 1 : min($remaining[$identity], 1);
                }
            }
            $cap = $remaining[$identity];
            $wanted = (int) $line['quantity'];
            $kept   = $cap === null ? $wanted : max(0, min($wanted, $cap));
            if ($remaining[$identity] !== null) {
                $remaining[$identity] -= $kept;
            }
            if ($kept < $wanted) {
                $lowered[$record] = $product->get_name();
            }
            if ($kept <= 0) {
                unset($cart[$key]);
                continue;
            }
            $cart[$key]['quantity'] = $kept;
            $kept_from['saved'] = $kept_from['saved'] || isset($mine[$key]);
            $kept_from['guest'] = $kept_from['guest'] || isset($guest[$key]);
            if (! isset($guest[$key])) {
                // By id: the checkout names it in the language it is shown in.
                $added[] = $record;
            }
        }

        return ['cart' => $cart, 'lowered' => $lowered, 'added' => array_values(array_unique($added)), 'together' => $kept_from['saved'] && $kept_from['guest']];
    }
}
