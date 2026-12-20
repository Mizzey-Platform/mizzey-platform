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
 * Stock re-validated through the adapter whenever the cart is checked (CART-10, D-19 item 5): every stock question
 * goes to the stock source through StockGateway, never to WooCommerce's own stock field, and fails closed when the
 * source does not answer.
 *
 * One hook covers both carts: WooCommerce runs `woocommerce_check_cart_items` on the classic cart and checkout pages,
 * and the Store API runs it when it reports the cart's errors and before it places an order, turning each error notice
 * into a cart error that blocks checkout. Lines are counted together by stock identity, so two lines of one item, or
 * the item's two language records, are asked about as one quantity. The adapter's own retries and logs apply
 * (specs/012). Asking the ERP when the cart is viewed is ERP-03's mechanism (E-ERP-4); this is the store side.
 *
 * Register ids: CART-10. See specs/018-cart.
 */
final class CartStock
{
    /** The notice data that names the product whose stock could not be confirmed, so the cart can group those notices. */
    public const UNCONFIRMED = 'mizzey_unconfirmed';

    /** The notice data that marks every finding of this check, so the cart page can show it on its lines instead (072 D7). */
    public const FINDING = 'mizzey_stock';

    /**
     * The last check's stock state of each line, by line key (CartAttention::stock(), 072 D1 to D5): the cart page reads
     * it after `woocommerce_check_cart_items`, so the stock is asked once a view.
     *
     * @var array<string,string>
     */
    private static array $states = [];

    /** The lines and quantities the states were worked out for, so a changed cart is asked about again. */
    private static ?string $for = null;

    public static function register(): void
    {
        add_action('woocommerce_check_cart_items', [self::class, 'check'], 20);
    }

    public static function check(): void
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        if (! $cart instanceof \WC_Cart) {
            return;
        }
        foreach (self::findings($cart, StockGateway::make()) as [$message, $unconfirmed]) {
            wc_add_notice($message, 'error', [self::FINDING => 1] + (null === $unconfirmed ? [] : [self::UNCONFIRMED => $unconfirmed]));
        }
    }

    /**
     * The stock state of each line of the cart in hand. The Store API (the mini cart) stops at WooCommerce's own stock
     * check before it reaches `woocommerce_check_cart_items` when a line is short, so when no check ran for this cart
     * the states are worked out here, with no notice.
     *
     * @return array<string,string>
     */
    public static function states(): array
    {
        $cart = function_exists('WC') ? WC()->cart : null;
        if ($cart instanceof \WC_Cart && self::$for !== self::lines($cart)) {
            self::findings($cart, StockGateway::make());
        }

        return self::$states;
    }

    /** The cart's line keys and quantities, as one string. */
    private static function lines(\WC_Cart $cart): string
    {
        $lines = [];
        foreach ($cart->get_cart() as $key => $line) {
            $lines[] = $key . '=' . (int) ($line['quantity'] ?? 0);
        }

        return implode('|', $lines);
    }

    /**
     * The cart's stock problems, one message per stock item: unknown stock, or less stock than the cart holds.
     *
     * @return list<string>
     */
    public static function problems(\WC_Cart $cart, StockGateway $gateway): array
    {
        return array_map(static fn (array $finding): string => $finding[0], self::findings($cart, $gateway));
    }

    /**
     * The problems with, for stock the source could not confirm, the product's name (null for the others).
     *
     * @return list<array{0: string, 1: ?string}>
     */
    private static function findings(\WC_Cart $cart, StockGateway $gateway): array
    {
        $wanted = [];
        $names  = [];
        $lines  = [];
        self::$states = [];
        self::$for    = self::lines($cart);
        foreach ($cart->get_cart() as $lineKey => $line) {
            $product = $line['data'] ?? null;
            if (! $product instanceof \WC_Product) {
                continue;
            }
            $record = (int) ($line['variation_id'] ?: $line['product_id']);
            $item   = StockIdentity::resolve($record);
            $key    = $item !== null ? $item->id : -$record;
            $wanted[$key] = ($wanted[$key] ?? 0) + (int) $line['quantity'];
            $names[$key]  = [$record, $product->get_name()];
            $lines[$key][] = (string) $lineKey;
        }
        // What the visitor's own unpaid order already reserved counts as theirs, so a retried checkout is not refused for
        // it (`mizzey_cart_stock_held`, specs/019).
        $held = [];
        foreach ((array) apply_filters('mizzey_cart_stock_held', []) as $heldRecord => $heldQuantity) {
            $heldItem = StockIdentity::resolve((int) $heldRecord);
            $heldKey  = $heldItem !== null ? $heldItem->id : -(int) $heldRecord;
            $held[$heldKey] = ($held[$heldKey] ?? 0) + (int) $heldQuantity;
        }
        $problems = [];
        foreach ($wanted as $key => $quantity) {
            [$record, $name] = $names[$key];
            $answer = $gateway->level($record);
            $quantity = max(0, $quantity - ($held[$key] ?? 0));
            $state    = CartAttention::stock($answer->isKnown(), $quantity === 0 || $answer->sellable($quantity), $answer->isKnown() && $answer->sellable($quantity + 1), (int) $answer->quantity > 0);
            foreach ($lines[$key] as $lineKey) {
                self::$states[$lineKey] = $state;
            }
            // All of it already reserved by the visitor's own order: nothing more to confirm.
            if ($quantity === 0 && $answer->isKnown()) {
                continue;
            }
            if (! $answer->isKnown()) {
                /* translators: %s: product name. */
                $problems[] = [sprintf(__('We could not confirm that %s is in stock. Please try again in a few minutes.', 'mizzey-site'), $name), $name];
            } elseif (! $answer->sellable($quantity)) {
                $problems[] = [(int) $answer->quantity > 0
                    /* translators: %s: product name. */
                    ? sprintf(__('We do not have that many of %s. Please lower the quantity in your cart.', 'mizzey-site'), $name)
                    /* translators: %s: product name. */
                    : sprintf(__('%s is out of stock. Please remove it from your cart.', 'mizzey-site'), $name), null];
            }
        }

        return $problems;
    }
}
