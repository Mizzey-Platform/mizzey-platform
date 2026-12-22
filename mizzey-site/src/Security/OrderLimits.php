<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Orders\StatusModel;

/**
 * The limits on orders (spec 070, FR-007 to FR-009), asked by the checkout before stock is taken and payment starts.
 *
 * May this phone or email pay cash now? One question, asked by the Payment step (cash()) and again at Place order
 * (refusal()). It is no in two cases, and neither ever stops a card order:
 *
 * - Open orders (FR-007): the unpaid cash on delivery orders that are placed and not delivered, cancelled or failed,
 *   counted from the orders themselves by phone and by email. For a cash placement the phone and the email are locked
 *   until the request ends, so two sent together cannot both pass at the limit.
 * - Failed deliveries (FR-008): a phone with the number of failed or refused deliveries in the window, read from the
 *   time each order entered "delivery failed" (StatusModel), until staff clear it.
 *
 * Cancellations (FR-009): only the customer's own, which WooCommerce announces with `woocommerce_cancelled_order`; staff,
 * the gateway and the stock timer change the status without it. More than the number stops new orders for the window,
 * however they are paid.
 *
 * Staff, WP-CLI and cron are not limited. What is kept besides the orders is WindowCounter rows under hashed keys.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 5.
 */
final class OrderLimits
{
    /** The checkout's code for a refusal shown in its "limited" notice (CheckoutPayment::failure). */
    public const LIMITED = 'mizzey_checkout_limited';

    /** Placed and not yet delivered, cancelled or failed. */
    public const OPEN = ['processing', 'on-hold', StatusModel::PREPARING, StatusModel::SHIPPED, StatusModel::OUT_FOR_DELIVERY];

    public const COD_LIMIT = 'cod_failed_deliveries';
    public const OPEN_LIMITS = ['phone' => 'open_orders_phone', 'email' => 'open_orders_email'];
    public const CANCEL_LIMITS = ['phone' => 'cancellations_phone', 'email' => 'cancellations_email', 'account' => 'cancellations_account'];

    /** cash(): refused for a reason only the store knows, or for open orders the signed-in account can see itself. */
    public const NO = 'no';
    public const OWN = 'own';

    /** Paid cash orders are left out after the query, so it reads this many more than the number. */
    private const PAID_ROOM = 20;

    /** @var array<string,true> the database locks this request holds */
    private static array $held = [];

    /** @var array<string,string> cash()'s answers in this request, by phone, email and account */
    private static array $answers = [];

    public static function register(): void
    {
        add_action('woocommerce_cancelled_order', [self::class, 'cancelled'], 10, 1);
        add_action('woocommerce_new_order', [self::class, 'forget'], 1, 0);
        add_action('woocommerce_order_status_changed', [self::class, 'forget'], 1, 0);
        add_action('shutdown', [self::class, 'release'], 30);
    }

    /** Staff, the command line and cron are never counted or refused. */
    public static function exempt(): bool
    {
        $exempt = (defined('WP_CLI') && WP_CLI) || wp_doing_cron() || current_user_can('edit_shop_orders');

        /** For the scenarios, which run from the command line. */
        return (bool) apply_filters('mizzey_order_limits_exempt', $exempt);
    }

    /**
     * Whether the order about to be placed is refused, and why. `$exclude` is the order itself, already saved as a draft.
     *
     * @return array{code:string,message:string,status:int,retry_after?:int}|null
     */
    public static function refusal(string $phone, string $email, int $account, string $method, int $exclude, bool $another, ?int $now = null): ?array
    {
        if (self::exempt()) {
            return null;
        }
        $now ??= time();
        $who = ['phone' => $phone, 'email' => $email, 'account' => (string) $account];
        foreach (self::CANCEL_LIMITS as $kind => $name) {
            $until = self::blockedUntil($name, $who[$kind], $now);
            if ($until > $now) {
                self::log($name, $who[$kind], $now);

                return ['code' => self::LIMITED, 'message' => __('We can’t take a new order from you at the moment. Please try again later, or contact us.', 'mizzey-site'), 'status' => 429, 'retry_after' => $until - $now];
            }
        }
        if ('cod' !== $method) {
            return null;
        }
        if (! self::hold($who)) {
            return ['code' => self::LIMITED, 'message' => __('Too many requests. Please try again in a few minutes.', 'mizzey-site'), 'status' => 429, 'retry_after' => Limiter::LOCK_WAIT];
        }
        // Asked again under the locks, never answered from what the page was told.
        self::forget();
        [$answer, $name] = self::ask($who, $exclude, $now);
        if ('' === $answer) {
            return null;
        }
        self::release();
        self::log($name, $who[self::OPEN_LIMITS['email'] === $name ? 'email' : 'phone'], $now);

        return ['code' => 'mizzey_checkout_payment', 'message' => self::codMessage($answer, $another), 'status' => 400];
    }

    /**
     * Whether this shopper may not pay cash on delivery now: '' when they may, else NO or OWN, which pick the sentence.
     * Asked once a request for a phone, an email and an account, until an order is placed or staff clear the phone.
     */
    public static function cash(string $phone, string $email, int $account): string
    {
        if (self::exempt()) {
            return '';
        }
        $who = ['phone' => $phone, 'email' => $email, 'account' => (string) $account];
        $key = implode('|', [self::key(self::COD_LIMIT, $phone)[1] ?: $phone, strtolower(trim($email)), $account]);

        return self::$answers[$key] ??= self::ask($who, 0, time())[0];
    }

    /** Drops the answers kept in this request: an order was placed or changed, or staff cleared a phone. */
    public static function forget(): void
    {
        self::$answers = [];
    }

    /**
     * @param array{phone:string,email:string,account:string} $who
     * @return array{0:string,1:string} the answer, and the limit that gave it
     */
    private static function ask(array $who, int $exclude, int $now): array
    {
        if (self::codRefused($who['phone'], $now)) {
            return [self::NO, self::COD_LIMIT];
        }
        $by = '';
        foreach (self::OPEN_LIMITS as $kind => $name) {
            $answer = self::open($name, $kind, $who[$kind], (int) $who['account'], $exclude, $now);
            if (self::OWN === $answer) {
                return [self::OWN, $name];
            }
            $by = '' !== $answer && '' === $by ? $name : $by;
        }

        return ['' === $by ? '' : self::NO, $by];
    }

    /** Whether a phone has the number of failed deliveries in the window, counted after the last time staff cleared it. */
    public static function codRefused(string $phone, ?int $now = null): bool
    {
        [$limit, $value] = self::key(self::COD_LIMIT, $phone);
        if (null === $limit || '' === $value) {
            return false;
        }
        $now ??= time();
        // The row keeps the time of the clearing in its count.
        $cleared = WindowCounter::read(self::clearedKey($limit, $value), $now, 0)['count'];
        $ids = wc_get_orders([
            'type' => 'shop_order',
            'billing_phone' => $value,
            // The order may have been refunded or cancelled since; one delivered in the end does not count.
            'status' => array_values(array_diff(
                array_map([StatusModel::class, 'bare'], array_keys(wc_get_order_statuses())),
                StatusModel::DELIVERED,
                ['checkout-draft']
            )),
            'meta_query' => [['key' => StatusModel::ENTERED_PREFIX . StatusModel::DELIVERY_FAILED, 'value' => max($now - $limit->window, $cleared), 'compare' => '>', 'type' => 'NUMERIC']], // phpcs:ignore WordPress.DB.SlowDBQuery -- the phone's index narrows it to one customer's orders.
            'limit' => $limit->number,
            'return' => 'ids',
        ]);

        return count($ids) >= $limit->number;
    }

    /**
     * The sentence cash on delivery is refused with. Only the account that has the open orders is told of them; everybody
     * else reads the same neutral words for every reason, so typing a phone tells nothing. It asks for the card only
     * when there is one to use.
     */
    public static function codMessage(string $answer, bool $another): string
    {
        if (self::OWN === $answer) {
            return $another
                ? __('You already have cash on delivery orders on the way. Please pay by card, or contact us.', 'mizzey-site')
                : __('You already have cash on delivery orders on the way. Please contact us.', 'mizzey-site');
        }

        return $another
            ? __('Cash on delivery is not available for this order. Please pay by card.', 'mizzey-site')
            : __('Cash on delivery is not available for this order. Please contact us.', 'mizzey-site');
    }

    /**
     * The customer cancelled an order: counted for its phone, its email and its account, and past the number new orders
     * from each are stopped for the window. WooCommerce announces it even when the order refused the change
     * (TransitionGuard), so the order is read again and one that is not cancelled is not counted.
     *
     * @param mixed $orderId
     */
    public static function cancelled($orderId): void
    {
        $order = wc_get_order($orderId);
        if (! $order instanceof \WC_Order || 'cancelled' !== $order->get_status() || self::exempt()) {
            return;
        }
        $now = time();
        foreach (self::who($order) as $kind => $identity) {
            $name = self::CANCEL_LIMITS[$kind];
            [$limit, $value] = self::key($name, $identity);
            if (null === $limit || '' === $value) {
                continue;
            }
            Limiter::record($name, $identity, $now);
            $key = Limiter::counter($limit, $value);
            if (WindowCounter::read($key, $now, $limit->window)['count'] > $limit->number) {
                WindowCounter::write($key . '_block', 1, $now + $limit->window);
            }
        }
    }

    /** When the stop after too many cancellations ends for one phone, email or account; 0 when there is none. */
    public static function blockedUntil(string $name, string $identity, ?int $now = null): int
    {
        [$limit, $value] = self::key($name, $identity);
        $row = null === $limit || '' === $value ? ['count' => 0, 'until' => 0] : WindowCounter::read(Limiter::counter($limit, $value) . '_block', $now ?? time(), 0);

        return $row['count'] > 0 ? $row['until'] : 0;
    }

    /** How many of the customer's cancellations are counted now for one phone, email or account. */
    public static function cancellations(string $name, string $identity): int
    {
        [$limit, $value] = self::key($name, $identity);

        return null === $limit || '' === $value ? 0 : WindowCounter::read(Limiter::counter($limit, $value), time(), $limit->window)['count'];
    }

    /** When staff last allowed cash on delivery again for a phone; 0 when they did not. */
    public static function codCleared(string $phone): int
    {
        [$limit, $value] = self::key(self::COD_LIMIT, $phone);

        return null === $limit || '' === $value ? 0 : WindowCounter::read(self::clearedKey($limit, $value), time(), 0)['count'];
    }

    /** Staff allow cash on delivery again for a phone: the failed deliveries up to now no longer count. */
    public static function clearCod(string $phone, ?int $now = null): void
    {
        self::forget();
        [$limit, $value] = self::key(self::COD_LIMIT, $phone);
        if (null !== $limit && '' !== $value) {
            $now ??= time();
            WindowCounter::write(self::clearedKey($limit, $value), $now, $now + LimitSettings::MAX_WINDOW);
        }
    }

    public static function forgetCod(string $phone): void
    {
        self::forget();
        [$limit, $value] = self::key(self::COD_LIMIT, $phone);
        if (null !== $limit && '' !== $value) {
            WindowCounter::forget(self::clearedKey($limit, $value));
        }
    }

    /**
     * Forgets the cancellations and the stop they led to.
     *
     * @param array<string,string> $who phone, email, account
     */
    public static function clearCancellations(array $who): void
    {
        foreach (array_intersect_key(self::CANCEL_LIMITS, $who) as $kind => $name) {
            [$limit, $value] = self::key($name, $who[$kind]);
            if (null !== $limit && '' !== $value) {
                Limiter::forget($name, $who[$kind]);
                WindowCounter::forget(Limiter::counter($limit, $value) . '_block');
            }
        }
    }

    /** @return array{phone:string,email:string,account:string} the customer of an order */
    public static function who(\WC_Order $order): array
    {
        return ['phone' => (string) $order->get_billing_phone(), 'email' => (string) $order->get_billing_email(), 'account' => (string) $order->get_customer_id()];
    }

    /** Frees the phone's and the email's locks; the request's end does it when the order went through. */
    public static function release(): void
    {
        global $wpdb;
        foreach (array_keys(self::$held) as $lock) {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        self::$held = [];
    }

    /** Whether one phone or email has the number of open, unpaid cash orders: '', NO, or OWN when the account has them. */
    private static function open(string $name, string $kind, string $identity, int $account, int $exclude, int $now): string
    {
        [$limit, $value] = self::key($name, $identity);
        if (null === $limit || '' === $value) {
            return '';
        }
        $by = 'phone' === $kind
            ? ['billing_phone' => $value]
            : ['meta_query' => [['key' => CustomerKey::EMAIL_META, 'value' => $value]]]; // phpcs:ignore WordPress.DB.SlowDBQuery -- one exact, indexed key.
        $orders = wc_get_orders($by + [
            'type' => 'shop_order',
            'payment_method' => 'cod',
            'status' => self::OPEN,
            'date_created' => '>' . ($now - $limit->window),
            'exclude' => $exclude > 0 ? [$exclude] : [],
            'limit' => $limit->number + self::PAID_ROOM,
            'return' => 'objects',
        ]);
        $unpaid = array_filter($orders, static fn (\WC_Order $order): bool => ! $order->get_date_paid());
        if (count($unpaid) < $limit->number) {
            return '';
        }
        $own = $account > 0 ? array_filter($unpaid, static fn (\WC_Order $order): bool => $account === (int) $order->get_customer_id()) : [];

        return count($own) >= $limit->number ? self::OWN : self::NO;
    }

    /**
     * Takes the locks of the phone and the email, always in that order, and keeps them until the request ends: by then
     * the order has the status the next count reads. A lock that is not free in time refuses, as every limit does.
     *
     * @param array<string,string> $who
     */
    private static function hold(array $who): bool
    {
        global $wpdb;
        $locks = [];
        foreach (self::OPEN_LIMITS as $kind => $name) {
            [$limit, $value] = self::key($name, $who[$kind]);
            if (null !== $limit && '' !== $value) {
                $locks[] = Limiter::lock(Limiter::counter($limit, $value));
            }
        }
        foreach ($locks as $lock) {
            if (isset(self::$held[$lock])) {
                continue;
            }
            if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, Limiter::LOCK_WAIT))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                self::release();

                return false;
            }
            self::$held[$lock] = true;
        }

        return true;
    }

    /** @return array{0:?Limit,1:string} the limit and the identity in the one form it counts by */
    private static function key(string $name, string $identity): array
    {
        $limit = LimitSettings::get($name);

        return [$limit, null === $limit ? '' : Limiter::identity($limit, $identity)];
    }

    private static function clearedKey(Limit $limit, string $value): string
    {
        return Limiter::counter($limit, $value) . '_cleared';
    }

    /** A refusal in the refusal record, its key hashed. */
    private static function log(string $name, string $identity, int $now): void
    {
        [$limit, $value] = self::key($name, $identity);
        if (null === $limit || '' === $value) {
            return;
        }
        try {
            RefusalLog::record($name, Limiter::counter($limit, $value), $now);
        } catch (\Throwable) {
            // The record serves the summary; the refusal stands without it.
        }
    }
}
