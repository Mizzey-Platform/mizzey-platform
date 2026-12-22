<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use MizzeySite\Promotions\AutomaticPromotions;
use MizzeySite\Promotions\PromotionRules;
use MizzeySite\Promotions\PromotionSettings;

defined('ABSPATH') || exit;

/**
 * What the cart still needs for free shipping, for the cart's progress prompt (CART-07: "add one more item to
 * qualify"). The prompt itself is the designed cart's (PRE-03b); this is its data.
 *
 * Two things make shipping free at launch: an automatic free-shipping promotion with an item minimum (BR-002, two
 * units by the recorded example, specs/016) and a free shipping method's minimum amount. For each, the remaining need
 * is measured as WooCommerce measures it: units as the promotion counts them (`PromotionRules::units()`), only for a
 * promotion the cart would otherwise qualify for (its item minimum is the one condition left); the amount as WooCommerce's
 * free shipping method compares it (shown subtotal, less the discount unless the method ignores discounts). The data is
 * on the Store API cart as `extensions.mizzey.free_shipping`.
 *
 * Register ids: CART-07. See specs/018-cart.
 */
final class FreeShippingProgress
{
    public static function register(): void
    {
        add_action('woocommerce_blocks_loaded', [self::class, 'extend']);
    }

    public static function extend(): void
    {
        if (! function_exists('woocommerce_store_api_register_endpoint_data')) {
            return;
        }
        woocommerce_store_api_register_endpoint_data([
            'endpoint'        => CartSchema::IDENTIFIER,
            'namespace'       => 'mizzey',
            'data_callback'   => static fn (): array => ['free_shipping' => self::of(WC()->cart), 'wishlist_nonce' => \MizzeySite\Wishlist\WishlistRoutes::nonce(), 'attention' => CartAttention::store(WC()->cart)],
            'schema_callback' => static fn (): array => [
                'free_shipping' => [
                    'description' => __('What the cart still needs for free shipping.', 'mizzey-site'),
                    'type'        => 'object',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                    'properties'  => [
                        'free'           => ['type' => 'boolean'],
                        'items_needed'   => ['type' => ['integer', 'null']],
                        'items_minimum'  => ['type' => ['integer', 'null']],
                        'amount_needed'  => ['type' => ['string', 'null']],
                        'amount_minimum' => ['type' => ['string', 'null']],
                    ],
                ],
                'wishlist_nonce' => [
                    'description' => __('The nonce for moving a cart line to the wishlist (X-Mizzey-Nonce).', 'mizzey-site'),
                    'type'        => 'string',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                ],
                'attention'      => [
                    'description' => __('The cart lines that need the shopper: each line\'s state, the price a changed line was added at, and whether Checkout is held.', 'mizzey-site'),
                    'type'        => 'object',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                ],
            ],
            'schema_type'     => ARRAY_A,
        ]);
    }

    /**
     * What the cart still needs, counting the lines its total counts: a line out of stock (specs/072 D3) is left out
     * of the subtotal and the total, so its amount and its units do not count towards a minimum either. $out is the
     * out of stock lines' keys; null reads them from this request's stock check (CartStock::states()).
     *
     * @param list<string>|null $out
     * @return array{free:bool,items_needed:?int,items_minimum:?int,amount_needed:?string,amount_minimum:?string}
     */
    public static function of(?\WC_Cart $cart, ?array $out = null): array
    {
        $none = ['free' => false, 'items_needed' => null, 'items_minimum' => null, 'amount_needed' => null, 'amount_minimum' => null];
        if (! $cart instanceof \WC_Cart || $cart->is_empty() || ! $cart->needs_shipping()) {
            return $none;
        }
        $out = array_values(array_intersect(array_map('strval', $out ?? self::outOfStock()), array_map('strval', array_keys($cart->get_cart()))));
        if (self::free($cart, $out)) {
            return ['free' => true] + $none;
        }
        $amount = self::amountNeeded($cart, $out);
        $items  = self::itemsNeeded($cart, $out);

        return [
            'free'           => false,
            'items_needed'   => $items[0] ?? null,
            'items_minimum'  => $items[1] ?? null,
            'amount_needed'  => $amount !== null ? wc_format_decimal($amount[0], wc_get_price_decimals()) : null,
            'amount_minimum' => $amount !== null ? wc_format_decimal($amount[1], wc_get_price_decimals()) : null,
        ];
    }

    /**
     * The form the cart page and the mini cart draw (specs/072 B1 to B4): the money rule, the items rule, reached, or
     * null for no box. The share is what the cart has of the minimum, in whole percent. With both rules the money rule
     * is drawn, as the mini cart always has.
     *
     * @param array<string,mixed> $progress What of() gives.
     * @return array{form:string,need:int|string|null,percent:int}|null
     */
    public static function bar(array $progress): ?array
    {
        if (! empty($progress['free'])) {
            return ['form' => 'reached', 'need' => null, 'percent' => 100];
        }
        foreach (['amount' => 'amount', 'items' => 'items'] as $form => $key) {
            $need    = $progress[$key . '_needed'] ?? null;
            $minimum = (float) ($progress[$key . '_minimum'] ?? 0);
            if ($need !== null && $minimum > 0) {
                return ['form' => $form, 'need' => $need, 'percent' => (int) max(0, min(99, round(($minimum - (float) $need) / $minimum * 100)))];
            }
        }

        return null;
    }

    /**
     * What the out of stock lines add to the amount a free delivery minimum is compared with: their price after their
     * discount, or before it when the rule ignores discounts, with their tax where prices show tax.
     *
     * @param array<string,array<string,mixed>> $lines The cart's lines by key.
     * @param list<string> $out
     */
    public static function without(array $lines, array $out, bool $ignoreDiscounts, bool $withTax): float
    {
        $less = 0.0;
        foreach ($out as $key) {
            $line  = $lines[$key] ?? [];
            $less += (float) ($line[$ignoreDiscounts ? 'line_subtotal' : 'line_total'] ?? 0)
                + ($withTax ? (float) ($line[$ignoreDiscounts ? 'line_subtotal_tax' : 'line_tax'] ?? 0) : 0.0);
        }

        return $less;
    }

    /**
     * The units of the out of stock lines.
     *
     * @param array<string,array<string,mixed>> $lines
     * @param list<string> $out
     */
    public static function unitsWithout(array $lines, array $out): int
    {
        return array_sum(array_map(static fn (string $key): int => (int) ($lines[$key]['quantity'] ?? 0), $out));
    }

    /** @return list<string> The keys of the lines this request's stock check found out of stock. */
    private static function outOfStock(): array
    {
        if (! class_exists(CartStock::class) || ! class_exists(CartAttention::class)) {
            return [];
        }

        return array_map('strval', array_keys(array_filter(CartStock::states(), static fn (string $state): bool => CartAttention::OUT === $state)));
    }

    /**
     * Whether delivery is free wherever the customer turns out to live: every zone that delivers at all has a free
     * shipping method this cart already satisfies. Used before an address is known, when the rate WooCommerce chose
     * is only the one for the shop's own location (specs/072 FR-005: never a guessed delivery price).
     */
    /** @param list<string> $out The out of stock lines, not counted (specs/072 D3). */
    public static function everywhere(?\WC_Cart $cart, array $out = []): bool
    {
        if (! $cart instanceof \WC_Cart || $cart->is_empty() || ! $cart->needs_shipping()) {
            return false;
        }
        $coupon = false;
        foreach ($cart->get_coupons() as $applied) {
            $coupon = $coupon || $applied->get_free_shipping();
        }
        $zones = array_map(static fn (array $z): \WC_Shipping_Zone => new \WC_Shipping_Zone((int) $z['zone_id']), \WC_Shipping_Zones::get_zones());
        $zones[] = new \WC_Shipping_Zone(0);
        $delivering = 0;
        foreach ($zones as $zone) {
            $methods = $zone->get_shipping_methods(true);
            if ($methods === []) {
                continue;
            }
            $delivering++;
            $takes = false;
            foreach ($methods as $method) {
                if ($method->id !== 'free_shipping') {
                    continue;
                }
                $requires = (string) $method->get_option('requires');
                $minimum  = round(self::compared($cart, $method, $out), wc_get_price_decimals()) >= (float) $method->get_option('min_amount');
                $takes    = $takes || match ($requires) {
                    ''           => true,
                    'min_amount' => $minimum,
                    'coupon'     => $coupon,
                    'either'     => $coupon || $minimum,
                    'both'       => $coupon && $minimum,
                    default      => false,
                };
            }
            if (! $takes) {
                return false;
            }
        }

        return $delivering > 0;
    }

    /**
     * Whether what the customer is charged for shipping is nothing: the chosen rate of every package costs nothing. A
     * free shipping rate whose minimum only the out of stock lines meet is not counted as free.
     *
     * @param list<string> $out
     */
    private static function free(\WC_Cart $cart, array $out = []): bool
    {
        $packages = WC()->shipping()->get_packages();
        $chosen   = (array) (WC()->session ? WC()->session->get('chosen_shipping_methods', []) : []);
        foreach ($packages as $index => $package) {
            $rate = ((array) ($package['rates'] ?? []))[$chosen[$index] ?? ''] ?? null;
            if (! $rate instanceof \WC_Shipping_Rate || (float) $rate->get_cost() + array_sum(array_map('floatval', (array) $rate->get_taxes())) > 0) {
                return false;
            }
            if ($out !== [] && $rate->get_method_id() === 'free_shipping' && ! self::stillFree($cart, $rate, $out)) {
                return false;
            }
        }

        return $packages !== [];
    }

    /**
     * Whether a free shipping rate still holds without the out of stock lines: its minimum met by the rest, or a
     * free-shipping code that does not rest on an item minimum only those lines meet.
     *
     * @param list<string> $out
     */
    private static function stillFree(\WC_Cart $cart, \WC_Shipping_Rate $rate, array $out): bool
    {
        $method = \WC_Shipping_Zones::get_shipping_method($rate->get_instance_id());
        if (! $method instanceof \WC_Shipping_Method) {
            return true;
        }
        $minimum = round(self::compared($cart, $method, $out), wc_get_price_decimals()) >= (float) $method->get_option('min_amount');
        $coupon  = false;
        foreach ($cart->get_coupons() as $applied) {
            $least  = class_exists(PromotionSettings::class) ? PromotionSettings::minItems($applied) : 0;
            $coupon = $coupon || ($applied->get_free_shipping()
                && ($least <= 0 || PromotionRules::units($applied, new \WC_Discounts($cart)) - self::outUnits($cart, $applied, $out) >= $least));
        }

        return match ((string) $method->get_option('requires')) {
            ''           => true,
            'min_amount' => $minimum,
            'coupon'     => $coupon,
            'either'     => $coupon || $minimum,
            'both'       => $coupon && $minimum,
            default      => true,
        };
    }

    /**
     * The out of stock units a promotion counts.
     *
     * @param list<string> $out
     */
    private static function outUnits(\WC_Cart $cart, \WC_Coupon $coupon, array $out): int
    {
        $lines = array_filter($cart->get_cart(), static fn ($line): bool => ! $coupon->is_type(wc_get_product_coupon_types())
            || (($line['data'] ?? null) instanceof \WC_Product && $coupon->is_valid_for_product($line['data'], $line)));

        return self::unitsWithout($lines, array_values(array_filter($out, static fn (string $key): bool => isset($lines[$key]))));
    }

    /**
     * Whether a free-shipping promotion would make shipping free here: every package's zone has a free shipping method
     * that a coupon satisfies (requires a coupon, or a coupon or the minimum, or both with the minimum met). When more
     * discount may join at the target ($moreDiscount), a minimum that counts discounts is not taken as met, as the
     * discount may take the cart under it.
     */
    private static function couponsShipFree(\WC_Cart $cart, bool $moreDiscount = false): bool
    {
        $packages = WC()->shipping()->get_packages();
        foreach ($packages as $package) {
            $takes = false;
            foreach (\WC_Shipping_Zones::get_zone_matching_package($package)->get_shipping_methods(true) as $method) {
                $requires = $method->id === 'free_shipping' ? (string) $method->get_option('requires') : '';
                $takes    = $takes || in_array($requires, ['coupon', 'either'], true)
                    || ($requires === 'both' && ! ($moreDiscount && $method->get_option('ignore_discounts') !== 'yes')
                        && round(self::compared($cart, $method), wc_get_price_decimals()) >= (float) $method->get_option('min_amount'));
            }
            if (! $takes) {
                return false;
            }
        }

        return $packages !== [];
    }

    /** The amount a free shipping method compares with its minimum, as WC_Shipping_Free_Shipping::is_available() does (11.1.0). */
    /** @param list<string> $out The out of stock lines, not counted (specs/072 D3). */
    private static function compared(\WC_Cart $cart, \WC_Shipping_Method $method, array $out = []): float
    {
        $ignore   = $method->get_option('ignore_discounts') === 'yes';
        $compared = (float) $cart->get_displayed_subtotal();
        if (! $ignore) {
            $compared -= (float) $cart->get_discount_total() + ($cart->display_prices_including_tax() ? (float) $cart->get_discount_tax() : 0.0);
        }

        return $compared - self::without($cart->get_cart(), $out, $ignore, $cart->display_prices_including_tax());
    }

    /**
     * The fewest more units an automatic free-shipping promotion needs, with its minimum, or null.
     *
     * @param list<string> $out
     * @return array{0:int,1:int}|null
     */
    private static function itemsNeeded(\WC_Cart $cart, array $out = []): ?array
    {
        // An automatic promotion does not stand beside a code the customer entered when promotions do not combine, nor
        // beside an entered individual-use code; an individual-use promotion stands beside no entered code
        // (AutomaticPromotions::winners(), specs/016).
        $automatic = AutomaticPromotions::automaticCodes();
        $entered   = array_values(array_diff(array_map('wc_format_coupon_code', $cart->get_applied_coupons()), $automatic));
        $blocked   = $entered !== [] && (! \MizzeySite\Promotions\Combination::allowed()
            || array_filter($entered, static fn (string $code): bool => (new \WC_Coupon($code))->get_individual_use()) !== []);
        // One automatic promotion applies, the one worth most, when promotions do not combine or when either of two is
        // individual-use: while the store runs another automatic promotion it cannot stand beside, that one may be
        // chosen at the target instead, so no item target is promised for this one.
        $others      = array_values(array_filter(AutomaticPromotions::codes(), static fn (string $code): bool => ! (new \WC_Coupon($code))->get_free_shipping()));
        $combining   = \MizzeySite\Promotions\Combination::allowed();
        $exclusive   = array_filter($others, static fn (string $code): bool => (new \WC_Coupon($code))->get_individual_use()) !== [];
        if ($blocked) {
            return null;
        }
        $needed = null;
        foreach (AutomaticPromotions::codes() as $code) {
            $coupon  = new \WC_Coupon($code);
            $minimum = PromotionSettings::minItems($coupon);
            $competed = $others !== [] && (! $combining || $exclusive || $coupon->get_individual_use());
            // A discount may join at the target, this promotion's own or another automatic one's (free shipping or not),
            // and take a minimum that counts discounts out of reach.
            $discount = (float) $coupon->get_amount() > 0
                || array_filter(AutomaticPromotions::codes(), static fn (string $other): bool => $other !== $code && (float) (new \WC_Coupon($other))->get_amount() > 0) !== [];
            if (! $coupon->get_free_shipping() || $minimum <= 0 || $competed || ($entered !== [] && $coupon->get_individual_use())
                || ! self::couponsShipFree($cart, $discount)) {
                continue;
            }
            // The promotion as it would stand with its item minimum met: valid then, the units are what is missing.
            $probe = new \WC_Coupon($code);
            $probe->update_meta_data(PromotionSettings::MIN_ITEMS, '0');
            $discounts = new \WC_Discounts($cart);
            if ($discounts->is_coupon_valid($probe) !== true) {
                continue;
            }
            $short = $minimum - PromotionRules::units($coupon, $discounts) + self::outUnits($cart, $coupon, $out);
            if ($short > 0 && ($needed === null || $short < $needed[0])) {
                $needed = [$short, $minimum];
            }
        }

        return $needed;
    }

    /**
     * The least more amount a free shipping method's minimum needs, with that minimum, or null.
     *
     * @param list<string> $out
     * @return array{0:float,1:float}|null
     */
    private static function amountNeeded(\WC_Cart $cart, array $out = []): ?array
    {
        $needed = null;
        foreach (WC()->shipping()->get_packages() as $package) {
            foreach (\WC_Shipping_Zones::get_zone_matching_package($package)->get_shipping_methods(true) as $method) {
                if ($method->id !== 'free_shipping' || ! in_array($method->get_option('requires'), ['min_amount', 'either'], true)) {
                    continue;
                }
                $least = (float) $method->get_option('min_amount');
                $short = $least - round(self::compared($cart, $method, $out), wc_get_price_decimals());
                if ($short > 0 && ($needed === null || $short < $needed[0])) {
                    $needed = [$short, $least];
                }
            }
        }

        return $needed;
    }
}
