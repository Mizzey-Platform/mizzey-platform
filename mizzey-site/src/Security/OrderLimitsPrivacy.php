<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Accounts\CustomerKey;

/**
 * What the order limits keep about a customer, in WordPress's personal data export and erasure: the count of their
 * cancellations, the stop it led to, and the time staff allowed cash on delivery again. The rows hold hashed keys, so
 * they are found from the email, its account, and the phones of the account and of the email's orders. The orders
 * themselves are WooCommerce's to export and erase; this runs before it, while the phones are still on them.
 *
 * Register id: NFR-05, NFR-10. See specs/070-launch-security, slice 5.
 */
final class OrderLimitsPrivacy
{
    public const KEY = 'mizzey-order-limits';
    /** The email's latest orders read for their phones, at most. */
    private const ORDERS = 50;

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers'], 1);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public static function exporters($exporters)
    {
        if (is_array($exporters)) {
            $exporters[self::KEY] = ['exporter_friendly_name' => __('Order limits', 'mizzey-site'), 'callback' => [self::class, 'export']];
        }

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public static function erasers($erasers)
    {
        return is_array($erasers)
            ? [self::KEY => ['eraser_friendly_name' => __('Order limits', 'mizzey-site'), 'callback' => [self::class, 'erase']]] + $erasers
            : $erasers;
    }

    /**
     * @param mixed $email
     * @return array{data:list<array<string,mixed>>,done:bool}
     */
    public static function export($email): array
    {
        $rows = self::rows(self::identities((string) $email));

        return [
            'data' => [] === $rows ? [] : [['group_id' => self::KEY, 'group_label' => __('Order limits', 'mizzey-site'), 'item_id' => self::KEY, 'data' => $rows]],
            'done' => true,
        ];
    }

    /**
     * @param mixed $email
     * @return array{items_removed:bool,items_retained:bool,messages:list<string>,done:bool}
     */
    public static function erase($email): array
    {
        $who = self::identities((string) $email);
        $kept = [] !== self::rows($who);
        foreach ($who as [$kind, $identity]) {
            OrderLimits::clearCancellations([$kind => $identity]);
            if ('phone' === $kind) {
                OrderLimits::forgetCod($identity);
            }
        }

        return ['items_removed' => $kept, 'items_retained' => false, 'messages' => [], 'done' => true];
    }

    /**
     * @param list<array{0:string,1:string}> $who
     * @return list<array{name:string,value:string}>
     */
    private static function rows(array $who): array
    {
        $rows = [];
        foreach ($who as [$kind, $identity]) {
            $name = OrderLimits::CANCEL_LIMITS[$kind];
            $counted = OrderLimits::cancellations($name, $identity);
            $until = OrderLimits::blockedUntil($name, $identity);
            $cleared = 'phone' === $kind ? OrderLimits::codCleared($identity) : 0;
            if ($counted > 0) {
                $rows[] = ['name' => __('Orders cancelled recently', 'mizzey-site') . ' (' . $kind . ')', 'value' => (string) $counted];
            }
            if ($until > 0) {
                $rows[] = ['name' => __('New orders stopped until', 'mizzey-site') . ' (' . $kind . ')', 'value' => (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $until)];
            }
            if ($cleared > 0) {
                $rows[] = ['name' => __('Cash on delivery allowed again', 'mizzey-site'), 'value' => (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), $cleared)];
            }
        }

        return $rows;
    }

    /** @return list<array{0:string,1:string}> each kind and identity the customer is known by */
    private static function identities(string $email): array
    {
        $email = trim($email);
        if ('' === $email) {
            return [];
        }
        $who = [['email', $email]];
        $phones = [];
        $user = get_user_by('email', $email);
        if ($user instanceof \WP_User) {
            $who[] = ['account', (string) $user->ID];
            $phones[] = (string) get_user_meta($user->ID, 'billing_phone', true);
        }
        $orders = wc_get_orders(['type' => 'shop_order', 'limit' => self::ORDERS, 'meta_query' => [['key' => CustomerKey::EMAIL_META, 'value' => CustomerKey::email($email)]]]); // phpcs:ignore WordPress.DB.SlowDBQuery -- one exact, indexed key.
        foreach ($orders as $order) {
            $phones[] = (string) $order->get_billing_phone();
        }
        foreach (array_unique(array_filter($phones)) as $phone) {
            $who[] = ['phone', $phone];
        }

        return $who;
    }
}
