<?php
/**
 * The cart lines that need the shopper (specs/072-cart-screens, slice 4, D1 to D8 and F3; FR-006, FR-007).
 *
 * - A line's state comes from the stock answer CartStock already has for it, and from the price the line was added at:
 *   too many (D2), out of stock (D3), not confirmed (D5), the price changed (D6), at its limit (D1), or nothing. Too
 *   many, out of stock and not confirmed hold Checkout (D8). No stock figure is ever part of a state.
 * - The price when added is new (FR-007): kept on the cart line under PRICE when the line is first added, without
 *   changing the line's key, and filled on view for a line that came before this record.
 * - An item WooCommerce takes out of the cart because it is no longer sold (D4), or because the product changed since
 *   it was added, is said in the site's sentence and WooCommerce's own goes. It is kept in the session apart from
 *   WooCommerce's one-time notices, which the next page to print them (a product page, one fetched ahead too) uses up,
 *   until the cart or the checkout says it on a page the shopper sees (dropped()).
 * - The notice above the lines (D7, the closed 14 December round) is one grouped notice whenever a line needs the
 *   shopper; D4 and F3 are notices of their own only when they come alone.
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

defined('ABSPATH') || exit;

final class CartAttention
{
    public const LIMIT = 'limit';
    public const OVER = 'over';
    public const OUT = 'out';
    public const UNCONFIRMED = 'unconfirmed';
    public const PRICE = 'price';

    /** The line's price for one when it was added, in the product's own price (FR-007). */
    public const ADDED = 'mizzey_price';

    /** The items WooCommerce dropped, still to be said, in the session by line key: why, the record and its name. */
    public const DROPPED = 'mizzey_cart_dropped';
    /** Why: no longer sold (D4), or its product changed since it was added. */
    public const GONE = 'gone';
    public const CHANGED = 'changed';

    /** The session's lines a Store API read lowered, by line key and name, still to be said: 'page' and 'mini'. */
    public const CUT = 'mizzey_cart_cut';

    /** The Store API request being answered, so a quantity it lowers on its own read can be told from the shopper's. */
    private static ?\WP_REST_Request $asked = null;

    public static function register(): void
    {
        add_action('woocommerce_add_to_cart', [self::class, 'added'], 10, 2);
        add_action('woocommerce_remove_cart_item_from_session', [self::class, 'gone'], 10, 2);
        add_filter('woocommerce_cart_item_removed_because_modified_message', [self::class, 'modified'], 10, 2);
        add_action('woocommerce_cart_emptied', [self::class, 'forget'], 10, 0);
        add_action('woocommerce_cart_loaded_from_session', [self::class, 'deleted'], 10, 1);
        add_filter('rest_request_before_callbacks', [self::class, 'asked'], 10, 3);
        add_action('woocommerce_after_cart_item_quantity_update', [self::class, 'cut'], 10, 3);
    }

    /** @return mixed The response, untouched. */
    public static function asked($response, $handler, $request)
    {
        self::$asked = $request instanceof \WP_REST_Request && str_starts_with($request->get_route(), '/wc/store/') ? $request : null;
        // The shopper changing or removing a line: a lowered quantity still to be said for it is no longer news (U3).
        $key = null !== self::$asked && preg_match('~/cart/(?:update|remove)-item/?$~', self::$asked->get_route()) ? (string) self::$asked['key'] : '';
        if ('' !== $key && function_exists('WC') && WC()->session) {
            $said = (array) WC()->session->get(self::CUT);
            foreach ($said as $where => $lines) {
                unset($lines[$key]);
                $said[$where] = $lines;
            }
            $said = array_filter($said);
            WC()->session->set(self::CUT, [] === $said ? null : $said);
        }

        return $response;
    }

    /** A prefetched or prerendered page may never be shown: what is said once waits for the page that is (as Events). */
    public static function ahead(): bool
    {
        return 'prefetch' === ($_SERVER['HTTP_X_IN_PLACE_NAVIGATION'] ?? '')
            || str_contains(strtolower((string) ($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '')), 'prefetch');
    }

    /**
     * A Store API read lowers a line to what may be bought before it answers (U3). That is said once on the cart page
     * and once in the mini cart, in the F3 sentence, never with a figure. The shopper's own change is not: one asking
     * for no more than the line now holds (a least quantity or a step may raise what they asked).
     */
    public static function cut($key, $quantity, $old = 0): void
    {
        $request = self::$asked;
        if (null === $request || (int) $quantity >= (int) $old || ! function_exists('WC') || ! WC()->session || ! WC()->cart) {
            return;
        }
        if (str_ends_with(rtrim($request->get_route(), '/'), '/update-item') && (string) $request['key'] === (string) $key
            && (int) $request['quantity'] <= (int) $quantity) {
            return;
        }
        $product = WC()->cart->cart_contents[(string) $key]['data'] ?? null;
        $name    = $product instanceof \WC_Product ? wp_strip_all_tags($product->get_title()) : '';
        $said    = (array) WC()->session->get(self::CUT);
        foreach (['page', 'mini'] as $where) {
            $said[$where] = (array) ($said[$where] ?? []);
            $said[$where][(string) $key] = $name;
        }
        WC()->session->set(self::CUT, $said);
    }

    /**
     * The lowered lines still to be said in one place ('page' or 'mini'), by line key and name, now said there.
     *
     * @return array<string,string>
     */
    public static function take(string $where): array
    {
        if (self::ahead() || ! function_exists('WC') || ! WC()->session) {
            return [];
        }
        $said = (array) WC()->session->get(self::CUT);
        $mine = (array) ($said[$where] ?? []);
        unset($said[$where]);
        WC()->session->set(self::CUT, [] === $said ? null : $said);
        $lines = WC()->cart instanceof \WC_Cart ? WC()->cart->cart_contents : [];

        return array_intersect_key(array_map('strval', $mine), $lines);
    }

    /**
     * Once a changed price has been shown, it is the price the line keeps (C9): the sentence and the notice clear on
     * the next view. Kept in the session at once.
     *
     * @param array<string,array{state:string,now:float}> $lines CartAttention::lines()
     */
    public static function seen(\WC_Cart $cart, array $lines): void
    {
        if (self::ahead()) {
            return;
        }
        $changed = false;
        foreach ($lines as $key => $one) {
            if (self::PRICE === $one['state'] && isset($cart->cart_contents[$key])) {
                $cart->cart_contents[$key][self::ADDED] = $one['now'];
                $changed = true;
            }
        }
        if ($changed) {
            $cart->set_session();
        }
    }

    /** The first price a line was added at stays: adding more of it later does not start it again. */
    public static function added($key, $productId = 0): void
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        // Added again, an item dropped before is no longer gone.
        $kept = function_exists('WC') && WC()->session ? (array) WC()->session->get(self::DROPPED) : [];
        if (isset($kept[(string) $key])) {
            unset($kept[(string) $key]);
            WC()->session->set(self::DROPPED, [] === $kept ? null : $kept);
        }
        $line = $cart instanceof \WC_Cart ? ($cart->cart_contents[(string) $key] ?? null) : null;
        if (is_array($line) && ! isset($line[self::ADDED]) && ($line['data'] ?? null) instanceof \WC_Product) {
            $cart->cart_contents[(string) $key][self::ADDED] = (float) $line['data']->get_price();
        }
    }

    /**
     * A line WooCommerce dropped while loading the cart: its product is no longer sold (D4; deleted() too), or it changed
     * since it was added. WooCommerce adds its "no longer be purchased" error just before this action, so that error is
     * the last one and gives way to the board's sentence.
     */
    public static function gone($key, $values): void
    {
        if (! is_array($values) || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        $product = wc_get_product((int) (($values['variation_id'] ?? 0) ?: ($values['product_id'] ?? 0)));
        $sold    = $product instanceof \WC_Product && $product->is_purchasable();
        if ($product instanceof \WC_Product && ! $sold) {
            $all = wc_get_notices();
            if (! empty($all['error'])) {
                array_pop($all['error']);
                wc_set_notices($all);
            }
        }
        $kept = (array) WC()->session->get(self::DROPPED);
        $kept[(string) $key] = [
            'why'    => $sold ? self::CHANGED : self::GONE,
            'record' => $product instanceof \WC_Product ? $product->get_id() : 0,
            'name'   => $product instanceof \WC_Product ? wp_strip_all_tags($product->get_name()) : '-',
        ];
        WC()->session->set(self::DROPPED, $kept);
    }

    /** WooCommerce's sentence for a changed product, never said: gone() keeps the item, and an empty one adds no notice. */
    public static function modified($message, $product = null): string
    {
        return $product instanceof \WC_Product ? '' : (string) $message;
    }

    /**
     * No shopper sees this answer, so nothing kept to be said once is spent on it: a page fetched ahead, a REST or AJAX
     * answer, or any other request a script made, but for the cart page's own (X-Mizzey-Cart), whose answer it paints,
     * and Place order, the checkout's own post to /checkout (X-Mizzey-Checkout), whose refusal says it (left_out(),
     * specs/074). The checkout's other posts, a code or a delivery, draw no such sentence.
     */
    public static function unseen(): bool
    {
        $script = (defined('REST_REQUEST') && REST_REQUEST) || wp_doing_ajax()
            || ('empty' === ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') && ! isset($_SERVER['HTTP_X_IN_PLACE_NAVIGATION']));

        $painted = '1' === ($_SERVER['HTTP_X_MIZZEY_CART'] ?? '')
            || ('1' === ($_SERVER['HTTP_X_MIZZEY_CHECKOUT'] ?? '') && null !== self::$asked && 'POST' === self::$asked->get_method() && 1 === preg_match('~^/wc/store(?:/v\d+)?/checkout/?$~', self::$asked->get_route()));

        return self::ahead() || ($script && ! $painted);
    }

    /** A record's name in the page's language, or the name kept for it when it is no longer there. */
    public static function named(int $record, string $kept): string
    {
        $product = $record > 0 ? wc_get_product((int) apply_filters('wpml_object_id', $record, get_post_type($record) ?: 'product', true)) : null;

        return $product instanceof \WC_Product ? wp_strip_all_tags($product->get_name()) : $kept;
    }

    /**
     * The names of the items dropped and still to be said, in the page's language, now said, when the shopper sees it.
     *
     * @return array{changed:list<string>,gone:list<string>}
     */
    public static function dropped(): array
    {
        $names = [self::CHANGED => [], self::GONE => []];
        if (self::unseen() || ! function_exists('WC') || ! WC()->session) {
            return $names;
        }
        foreach ((array) WC()->session->get(self::DROPPED) as $one) {
            $names[self::CHANGED === ($one['why'] ?? '') ? self::CHANGED : self::GONE][] = self::named((int) ($one['record'] ?? 0), (string) ($one['name'] ?? '-'));
        }
        self::forget();

        return $names;
    }

    /** Nothing dropped is left to say: it was said, or the cart it left is emptied. */
    public static function forget(): void
    {
        if (function_exists('WC') && WC()->session && null !== WC()->session->get(self::DROPPED)) {
            WC()->session->set(self::DROPPED, null);
        }
    }

    /**
     * A line whose product is deleted for good: WooCommerce skips it as the cart loads, with no word and no action, and
     * the session's own copy still holds it until the cart is written again.
     *
     * @param mixed $cart
     */
    public static function deleted($cart): void
    {
        if (! $cart instanceof \WC_Cart || ! function_exists('WC') || ! WC()->session) {
            return;
        }
        foreach (array_diff_key((array) WC()->session->get('cart', []), $cart->cart_contents) as $key => $line) {
            if (is_array($line) && (float) ($line['quantity'] ?? 0) > 0 && ! wc_get_product((int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)))) {
                self::gone($key, $line);
            }
        }
    }

    /**
     * Every line's attention, by line key: its state, whether "+" is off, and the two prices for one when it changed.
     *
     * @param array<string,string> $stock CartStock::states(), the stock state by line key.
     * @return array<string,array{state:string,plus_off:bool,holds:bool,added:?float,now:float}>
     */
    public static function lines(\WC_Cart $cart, array $stock): array
    {
        $out = [];
        foreach ($cart->cart_contents as $key => $line) {
            $product = $line['data'] ?? null;
            if (! $product instanceof \WC_Product) {
                continue;
            }
            $now = (float) $product->get_price();
            if (! isset($line[self::ADDED])) {
                // A line from before this record: from now on is when it was added.
                $cart->cart_contents[$key][self::ADDED] = $now;
            }
            $added = isset($line[self::ADDED]) ? (float) $line[self::ADDED] : null;
            $own   = $stock[(string) $key] ?? '';
            // An item sold one at a time is at its limit with one. WooCommerce's stock field is never asked (D-19).
            if ('' === $own && $product->is_sold_individually() && (int) $line['quantity'] >= 1) {
                $own = self::LIMIT;
            }
            $state = self::state($own, $added, $now);
            $out[(string) $key] = ['state' => $state, 'plus_off' => self::plusOff($own), 'holds' => self::holds($state), 'added' => $added, 'now' => $now];
        }

        return $out;
    }

    /** The stock answer's facts as one state: not confirmed, out of stock, too many, at its limit, or nothing. */
    public static function stock(bool $known, bool $enough, bool $more, bool $any): string
    {
        if (! $known) {
            return self::UNCONFIRMED;
        }
        if (! $enough) {
            return $any ? self::OVER : self::OUT;
        }

        return $more ? '' : self::LIMIT;
    }

    /** One sentence a line: a stock problem first, then a changed price, then the quiet limit. */
    public static function state(string $stock, ?float $added, float $now): string
    {
        if (self::holds($stock)) {
            return $stock;
        }

        return self::changed($added, $now) ? self::PRICE : $stock;
    }

    public static function holds(string $state): bool
    {
        return in_array($state, [self::OVER, self::OUT, self::UNCONFIRMED], true);
    }

    /** "+" is off at the limit and with too many; out of stock has no stepper; not confirmed keeps it. */
    public static function plusOff(string $stock): bool
    {
        return in_array($stock, [self::LIMIT, self::OVER], true);
    }

    public static function changed(?float $added, float $now): bool
    {
        return null !== $added && abs($added - $now) >= 0.005;
    }

    /** A row in the grouped notice: the stock problems and a changed price, never the limit. */
    public static function listed(string $state): bool
    {
        return self::holds($state) || self::PRICE === $state;
    }

    /**
     * What the mini cart reads from the Store API (C1-Mini-Cart, the 14 December round): each line's state by key,
     * the price a changed line was added at in minor units as the cart shows prices, and whether Checkout is held.
     *
     * @param array<string,array{state:string,holds:bool,added:?float}> $lines CartAttention::lines()
     * @param callable(string,float):float $shown the price for one as the cart shows it (with or without tax)
     * @return array{lines:array<string,string>,was:array<string,string>,held:bool}
     */
    public static function payload(array $lines, callable $shown, int $decimals): array
    {
        $out = ['lines' => [], 'was' => [], 'held' => false];
        foreach ($lines as $key => $one) {
            if ('' === $one['state']) {
                continue;
            }
            $out['lines'][(string) $key] = $one['state'];
            $out['held'] = $out['held'] || $one['holds'];
            if (self::PRICE === $one['state'] && null !== $one['added']) {
                $out['was'][(string) $key] = (string) (int) round($shown((string) $key, (float) $one['added']) * 10 ** $decimals);
            }
        }

        return $out;
    }

    /** The payload for the cart in hand, from this request's stock check, or one made now (CartStock::states()). */
    public static function store(?\WC_Cart $cart): array
    {
        if (! $cart instanceof \WC_Cart || ! class_exists(CartStock::class)) {
            return self::payload([], static fn (): float => 0.0, 0);
        }
        $tax      = 'incl' === get_option('woocommerce_tax_display_cart');
        $products = array_map(static fn (array $line) => $line['data'] ?? null, $cart->get_cart());
        $shown    = static function (string $key, float $price) use ($products, $tax): float {
            $product = $products[$key] ?? null;
            if (! $product instanceof \WC_Product) {
                return $price;
            }
            $args = ['qty' => 1, 'price' => $price];
            return (float) ($tax ? wc_get_price_including_tax($product, $args) : wc_get_price_excluding_tax($product, $args));
        };

        $lines = self::lines($cart, CartStock::states());
        $out   = self::payload($lines, $shown, wc_get_price_decimals());
        // Only what the mini cart asks: the cart page reads the same answer, then draws its own (U3, C9).
        if ('1' === (string) ($_SERVER['HTTP_X_MIZZEY_MINI'] ?? '')) {
            $out['cut'] = self::take('mini');
            self::seen($cart, $lines);
        }

        return $out;
    }

    /** Which notice: none (a lone line says it on its line), one grouped for several, or D4 or F3 alone in its own. */
    public static function form(int $lines, int $gone, int $lowered): string
    {
        $rows = $lines + $gone + $lowered;
        if (0 === $rows) {
            return '';
        }
        if (1 === $rows) {
            // One line alone says it on its line (D1 to D6); an item gone or a quantity lowered alone has its own.
            return 1 === $lines ? '' : (1 === $gone ? 'gone' : 'lowered');
        }

        return 'grouped';
    }

    /**
     * The summary's discount rows without what the lines out of stock would have saved (D3: those lines are not
     * counted), so the rows add up to the total. Each row gives up its share by its size; the rounding stays on the
     * last row with an amount, so together they come to exactly what is left.
     *
     * @param list<float> $amounts The rows' amounts, codes then offers.
     * @param float       $less    What the out lines' discount came to.
     * @return list<float>
     */
    public static function shares(array $amounts, float $less, int $decimals): array
    {
        $amounts = array_map('floatval', array_values($amounts));
        $all     = array_sum($amounts);
        if ($less <= 0.0 || $all <= 0.0) {
            return $amounts;
        }
        $left = round(max(0.0, $all - $less), $decimals);
        $last = null;
        $sum  = 0.0;
        foreach ($amounts as $at => $amount) {
            if ($amount > 0.0) {
                $amounts[$at] = round($amount * $left / $all, $decimals);
                $sum += $amounts[$at];
                $last = $at;
            }
        }
        if (null !== $last) {
            $amounts[$last] = round($amounts[$last] + $left - $sum, $decimals);
        }

        return $amounts;
    }
}
