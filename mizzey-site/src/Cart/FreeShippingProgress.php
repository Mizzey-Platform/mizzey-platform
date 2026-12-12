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
            'data_callback'   => static fn (): array => ['free_shipping' => self::of(WC()->cart), 'wishlist_nonce' => \MizzeySite\Wishlist\WishlistRoutes::nonce()],
            'schema_callback' => static fn (): array => [
                'free_shipping' => [
                    'description' => __('What the cart still needs for free shipping.', 'mizzey-site'),
                    'type'        => 'object',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                    'properties'  => [
                        'free'          => ['type' => 'boolean'],
                        'items_needed'  => ['type' => ['integer', 'null']],
                        'amount_needed' => ['type' => ['string', 'null']],
                    ],
                ],
                'wishlist_nonce' => [
                    'description' => __('The nonce for moving a cart line to the wishlist (X-Mizzey-Nonce).', 'mizzey-site'),
                    'type'        => 'string',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                ],
            ],
            'schema_type'     => ARRAY_A,
        ]);
    }

    /**
     * @return array{free:bool,items_needed:?int,amount_needed:?string}
     */
    public static function of(?\WC_Cart $cart): array
    {
        $none = ['free' => false, 'items_needed' => null, 'amount_needed' => null];
        if (! $cart instanceof \WC_Cart || $cart->is_empty() || ! $cart->needs_shipping()) {
            return $none;
        }
        if (self::free()) {
            return ['free' => true, 'items_needed' => null, 'amount_needed' => null];
        }
        $amount = self::amountNeeded($cart);

        return [
            'free'          => false,
            'items_needed'  => self::itemsNeeded($cart),
            'amount_needed' => $amount !== null ? wc_format_decimal($amount, wc_get_price_decimals()) : null,
        ];
    }

    /**
     * Whether delivery is free wherever the customer turns out to live: every zone that delivers at all has a free
     * shipping method this cart already satisfies. Used before an address is known, when the rate WooCommerce chose
     * is only the one for the shop's own location (specs/072 FR-005: never a guessed delivery price).
     */
    public static function everywhere(?\WC_Cart $cart): bool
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
                $minimum  = round(self::compared($cart, $method), wc_get_price_decimals()) >= (float) $method->get_option('min_amount');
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

    /** Whether what the customer is charged for shipping is nothing: the chosen rate of every package costs nothing. */
    private static function free(): bool
    {
        $packages = WC()->shipping()->get_packages();
        $chosen   = (array) (WC()->session ? WC()->session->get('chosen_shipping_methods', []) : []);
        foreach ($packages as $index => $package) {
            $rate = ((array) ($package['rates'] ?? []))[$chosen[$index] ?? ''] ?? null;
            if (! $rate instanceof \WC_Shipping_Rate || (float) $rate->get_cost() + array_sum(array_map('floatval', (array) $rate->get_taxes())) > 0) {
                return false;
            }
        }

        return $packages !== [];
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
    private static function compared(\WC_Cart $cart, \WC_Shipping_Method $method): float
    {
        $compared = (float) $cart->get_displayed_subtotal();
        if ($method->get_option('ignore_discounts') !== 'yes') {
            $compared -= (float) $cart->get_discount_total() + ($cart->display_prices_including_tax() ? (float) $cart->get_discount_tax() : 0.0);
        }

        return $compared;
    }

    /** The fewest more units an automatic free-shipping promotion needs, or null. */
    private static function itemsNeeded(\WC_Cart $cart): ?int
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
            $short = $minimum - PromotionRules::units($coupon, $discounts);
            if ($short > 0 && ($needed === null || $short < $needed)) {
                $needed = $short;
            }
        }

        return $needed;
    }

    /** The least more amount a free shipping method's minimum needs, or null. */
    private static function amountNeeded(\WC_Cart $cart): ?float
    {
        $needed = null;
        foreach (WC()->shipping()->get_packages() as $package) {
            foreach (\WC_Shipping_Zones::get_zone_matching_package($package)->get_shipping_methods(true) as $method) {
                if ($method->id !== 'free_shipping' || ! in_array($method->get_option('requires'), ['min_amount', 'either'], true)) {
                    continue;
                }
                $short = (float) $method->get_option('min_amount') - round(self::compared($cart, $method), wc_get_price_decimals());
                if ($short > 0 && ($needed === null || $short < $needed)) {
                    $needed = $short;
                }
            }
        }

        return $needed;
    }
}
