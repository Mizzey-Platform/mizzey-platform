<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Promotions;

use MizzeySite\Accounts\CustomerKey;

defined('ABSPATH') || exit;

/**
 * The promotion conditions WooCommerce's coupons lack, checked where WooCommerce checks every coupon
 * (`woocommerce_coupon_is_valid`). A failed condition throws, as WooCommerce's own Brands check does, so the customer
 * sees the reason in their language. The Store API updates the customer from the checkout request before it validates
 * the cart, so a guest's billing email is known when "first order only" is checked at checkout.
 *
 * Register ids: PROMO-05, PROMO-09, PROMO-15. See specs/011-promotion-engine, FR-002, FR-003, FR-005, FR-008.
 */
final class PromotionRules
{
    /** Orders that do not make a customer a returning one. */
    private const NOT_AN_ORDER = ['wc-cancelled', 'wc-failed', 'wc-pending', 'wc-checkout-draft'];

    /**
     * Error numbers of these rules, outside WooCommerce's own (100 to 201) and its Brands' (301), so the cart's
     * wording (Cart\CartChanges::sentence) can tell each rule from WooCommerce's errors.
     */
    public const E_NOT_YET       = 9101;
    public const E_PAUSED        = 9102;
    public const E_TEMPLATE      = 9103;
    public const E_NOT_OWNER     = 9104;
    public const E_MIN_ITEMS     = 9105;
    public const E_FIRST_ORDER   = 9106;
    public const E_ONE_PROMOTION = 9107;

    public static function register(): void
    {
        add_filter('woocommerce_coupon_is_valid', [self::class, 'valid'], 10, 3);
    }

    /**
     * @param mixed $valid
     * @param mixed $discounts
     * @throws \Exception When a condition fails; WooCommerce turns it into the customer's error message.
     */
    public static function valid($valid, \WC_Coupon $coupon, $discounts = null): bool
    {
        if (! $valid) {
            return false;
        }
        if (WelcomeDiscount::isTemplate($coupon)) {
            // The template stands for the welcome discount; each customer gets their own copy (BR-001).
            throw new \Exception(esc_html__('This coupon cannot be used.', 'mizzey-site'), self::E_TEMPLATE);
        }
        $owner = WelcomeDiscount::owner($coupon);
        if ($owner > 0) {
            // A welcome discount is its customer's alone, whatever email is given (BR-001).
            $who = $discounts instanceof \WC_Discounts && $discounts->get_object() instanceof \WC_Order ? (int) $discounts->get_object()->get_customer_id() : get_current_user_id();
            if ($who !== $owner) {
                throw new \Exception(esc_html__('This coupon cannot be used.', 'mizzey-site'), self::E_NOT_OWNER);
            }
        }
        if (PromotionSettings::paused($coupon)) {
            throw new \Exception(esc_html__('This coupon is paused.', 'mizzey-site'), self::E_PAUSED);
        }
        $starts = PromotionSettings::starts($coupon);
        if ($starts !== null && time() < $starts) {
            throw new \Exception(esc_html__('This coupon is not active yet.', 'mizzey-site'), self::E_NOT_YET);
        }
        if (! $discounts instanceof \WC_Discounts) {
            return true;
        }
        $object = $discounts->get_object();
        $minItems = PromotionSettings::minItems($coupon);
        if ($minItems > 0 && self::units($coupon, $discounts) < $minItems) {
            throw new \Exception(esc_html(sprintf(
                /* translators: %d: the minimum number of items. */
                _n('This coupon needs at least %d item in your cart.', 'This coupon needs at least %d items in your cart.', $minItems, 'mizzey-site'),
                $minItems
            )), self::E_MIN_ITEMS);
        }
        if (PromotionSettings::firstOrder($coupon) && self::hasEarlierOrder($object)) {
            throw new \Exception(esc_html__('This coupon is for a first order only.', 'mizzey-site'), self::E_FIRST_ORDER);
        }
        if (Combination::conflicts($coupon, $object)) {
            throw new \Exception(esc_html__('Only one promotion applies per order.', 'mizzey-site'), self::E_ONE_PROMOTION);
        }

        return true;
    }

    /** Units in the cart or order that the promotion applies to; every unit for a cart-wide promotion. */
    public static function units(\WC_Coupon $coupon, \WC_Discounts $discounts): int
    {
        $productTypes = $coupon->is_type(wc_get_product_coupon_types());
        $units        = 0;
        foreach ($discounts->get_items_to_validate() as $item) {
            if (! $productTypes || ($item->product && $coupon->is_valid_for_product($item->product, $item->object))) {
                $units += (int) $item->quantity;
            }
        }

        return $units;
    }

    /**
     * Whether the customer already has an order, ignoring the order being placed: by account, by the account's email and
     * the billing email, by either email under another spelling of the same mailbox, and by the billing mobile number.
     * A guest's earlier order under the account's email counts, whatever billing email is given.
     *
     * @param mixed $object The cart or order the coupon is checked against.
     */
    public static function hasEarlierOrder($object): bool
    {
        if ($object instanceof \WC_Order) {
            return self::customerHasOrder($object->get_customer_id(), [$object->get_billing_email()], $object->get_billing_phone(), [$object->get_id()]);
        }
        $userId   = get_current_user_id();
        $customer = function_exists('WC') && WC()->customer ? WC()->customer : null;
        $email    = $customer ? (string) $customer->get_billing_email() : '';
        $phone    = $customer ? (string) $customer->get_billing_phone() : '';

        return self::customerHasOrder($userId, [$email], $phone);
    }

    /**
     * Whether a customer has an order that makes them a returning customer: by account id, by each email and the account's
     * email exactly, by the mailbox those emails reach (`CustomerKey`, kept on each order), and by the mobile number.
     *
     * @param list<string>        $emails
     * @param string|list<string> $phones  The customer's mobile numbers, in any spelling.
     * @param list<int>           $exclude Orders not to count, such as the one being placed.
     */
    public static function customerHasOrder(int $userId, array $emails, string|array $phones = '', array $exclude = []): bool
    {
        $account = $userId > 0 ? get_userdata($userId) : false;
        if ($account instanceof \WP_User) {
            $emails[] = $account->user_email;
        }
        $emails  = array_values(array_unique(array_filter(array_map('strval', $emails), static fn (string $e): bool => $e !== '')));
        $queries = [];
        foreach (array_merge($userId > 0 ? [$userId] : [], $emails) as $customer) {
            $queries[] = ['customer' => $customer];
        }
        $keys = array_values(array_unique(array_map([CustomerKey::class, 'email'], $emails)));
        if ($keys !== []) {
            $queries[] = ['meta_query' => [['key' => CustomerKey::EMAIL_META, 'value' => $keys, 'compare' => 'IN']]]; // phpcs:ignore WordPress.DB.SlowDBQuery
        }
        $normals = [];
        foreach ((array) $phones as $phone) {
            $normal = is_string($phone) && $phone !== '' ? CustomerKey::phone($phone) : null;
            if ($normal !== null) {
                $normals[$normal] = true;
            }
        }
        foreach (array_keys($normals) as $normal) {
            $queries[] = ['billing_phone' => (string) $normal];
        }
        $base = [
            'status'  => array_values(array_diff(array_keys(wc_get_order_statuses()), self::NOT_AN_ORDER)),
            'exclude' => array_values(array_filter(array_map('intval', $exclude))),
            'limit'   => 1,
            'return'  => 'ids',
            'type'    => 'shop_order',
        ];
        foreach ($queries as $query) {
            if (wc_get_orders($base + $query) !== []) {
                return true;
            }
        }

        return false;
    }
}
