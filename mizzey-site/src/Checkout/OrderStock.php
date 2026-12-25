<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use MizzeySite\Stock\StockAlerts;
use MizzeySite\Stock\StockAnswer;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSourceUnavailable;
use MizzeySite\Stock\StoreStockSource;

defined('ABSPATH') || exit;

/**
 * Stock at order placement goes through the adapter (CHK-12, D-19 item 5, the Stage 3 build plan's stock safeguard).
 * WooCommerce's own order stock writers are switched off by LocalStockWriters (specs/018).
 *
 * The order keeps a reservation record, one entry per line: the stock record and quantity reserved, the generation of
 * its operation keys, and its state (reserved, reserving, undoing or releasing while a reserve, an undo or a release is
 * being sent, undone, released, refused, unsure when a reserve went unanswered, or unsettled when an undo or a release
 * went unanswered). A resize is numbered per
 * line and written to the record before it is sent, with key `...-g{generation}-resize{n}`, so a quantity changed
 * back and forth asks under a new key each time.
 * A reserve, an undo, a release or a resize is written to the record, with its quantity, before it is sent, so one a
 * crash cut short, or one left unanswered, is sent again as it was, under its own key, which the source applies once,
 * before anything else is asked for the order; an order cancelled with a reserve unanswered asks it again, then gives
 * back what it took. A line whose resize is still unanswered does not count as reserved.
 * Each order's reservation work runs under a lock of its own (MySQL GET_LOCK), on the order loaded again inside it
 * (its lines, status and record as stored), so two payments of one order at once, or a payment's success and failure
 * arriving together, cannot work from a stale copy: a release happens only while the order is still cancelled, failed
 * or unpaid, and a paid status reserves only while the order is still there and holds no reservation.
 * Releases use the record, not the order's current lines, so an order edited after placement releases what was taken.
 * Each line also keeps the source its reserve was sent to (the ERP or the store's own stock, D-28): its retry, undo,
 * release and resizes go to that source, even when the item has been switched to the other one since.
 *
 * - Placement, on the block checkout, the classic checkout and pay-for-order: each line not already reserved is
 *   reserved with key `order-{id}-item-{item}-g{generation}-reserve`. A retried placement re-sends the same keys, so the
 *   source applies each once. If any line is refused or unanswered, the lines reserved in this attempt are undone, the
 *   placement is refused before payment (a 409 on the Store API; a message on the classic checkout and pay-for-order),
 *   and the coupons it held are released. A line undone, or released, moves to a new generation, so a later placement
 *   asks afresh; a line whose answer never came keeps its keys, so asking again cannot take its stock twice.
 * - An order that reaches a paid status without a reservation (a payment callback, staff) is reserved then; if the
 *   source refuses, the order is marked (`UNRESERVED`) with a note for staff, as a payment already taken cannot be
 *   refused here, and the status model (specs/010) decides where it may move next.
 * - A cancelled or failed order, and an order trashed or deleted before it is Shipped, releases what it reserved,
 *   once; restored from the trash to a paid status, it is reserved again or marked for staff.
 * - A line whose undo or release went unanswered stays marked unsettled for reconciliation with the source (PRE-09),
 *   with the change it was sending; a later release (the cancellation's background retry, a removal) sends that change
 *   again under its own key, and a later placement asks for the line with new keys. A cancellation whose release is
 *   still not given back after its retry is marked (`UNRELEASED`) with a note for staff.
 * - An order is not deleted for good while its record is open (an unanswered reserve, undo, release or quantity
 *   change, or a line still held by an order that gives its stock back), decided on the order as stored.
 *
 * Register ids: CHK-12. See specs/019-checkout.
 */
final class OrderStock
{
    public const RECORD     = '_mizzey_stock_reservation';
    /** When a paid order could not be reserved, for staff to check before fulfilling it. */
    public const UNRESERVED = '_mizzey_stock_unreserved';
    /** When a cancelled or failed order's stock could not be given back, after one retry: for staff to reconcile. */
    public const UNRELEASED = '_mizzey_stock_unreleased';
    /** The background retry of a release that could not run (its order's lock was busy). */
    public const RETRY_RELEASE = 'mizzey_order_stock_release';
    /** Lets test fixtures delete their own orders whatever their reservation; the site's own code never sets it. */
    public const FORGET = 'mizzey_order_stock_forget_permitted';

    /** Paid or fulfilled statuses: an order there should hold a reservation. */
    private const HOLDING = ['processing', 'on-hold', 'preparing', 'shipped', 'out-for-delivery', 'cod-collected', 'completed'];
    /**
     * Statuses an order trashed or deleted from releases what it reserved: unpaid, and paid but not yet handed to the
     * carrier (a duplicate or a test order). From Shipped on, the stock has left and nothing is given back.
     */
    private const RELEASED_ON_REMOVAL = ['pending', 'failed', 'checkout-draft', 'cancelled', 'on-hold', 'processing', 'preparing'];

    public static function register(): void
    {
        add_action('woocommerce_store_api_checkout_order_processed', [self::class, 'placedThroughStoreApi'], 0, 1);
        add_action('woocommerce_checkout_order_processed', [self::class, 'placedThroughClassic'], 0, 3);
        add_action('woocommerce_before_pay_action', [self::class, 'beforePay'], 0, 1);
        add_action('woocommerce_order_status_changed', [self::class, 'statusChanged'], 20, 4);
        add_action('woocommerce_before_trash_order', [self::class, 'beforeRemoval'], 10, 1);
        add_action('woocommerce_before_delete_order', [self::class, 'beforeRemoval'], 10, 1);
        add_action('untrashed_post', [self::class, 'restored'], 20, 1);
        add_filter('woocommerce_pre_delete_order', [self::class, 'beforePermanentDeletion'], 10, 3);
        add_filter('pre_delete_post', [self::class, 'beforePostDeletion'], 10, 3);
        add_filter('mizzey_cart_stock_held', [self::class, 'heldByVisitor'], 10, 1);
        add_action(self::RETRY_RELEASE, [self::class, 'retryRelease'], 10, 1);
    }

    public static function message(): string
    {
        return __('We could not reserve the stock for your order. Please try again in a few minutes.', 'mizzey-site');
    }

    /**
     * @param mixed $order
     * @throws RouteException When the stock cannot be reserved.
     */
    public static function placedThroughStoreApi($order): void
    {
        if ($order instanceof \WC_Order && ! self::reserve($order, StockGateway::make())) {
            wc_release_coupons_for_order($order);
            throw new RouteException('mizzey_stock_not_reserved', esc_html(self::message()), 409);
        }
    }

    /**
     * @param mixed $orderId
     * @param mixed $posted
     * @param mixed $order
     * @throws \Exception When the stock cannot be reserved; the classic checkout shows the message.
     */
    public static function placedThroughClassic($orderId, $posted, $order): void
    {
        $order = $order instanceof \WC_Order ? $order : wc_get_order((int) $orderId);
        if ($order instanceof \WC_Order && ! self::reserve($order, StockGateway::make())) {
            wc_release_coupons_for_order($order);
            throw new \Exception(esc_html(self::message()));
        }
    }

    /**
     * Pay-for-order: the order is reserved before the gateway is asked to charge it.
     *
     * @param mixed $order
     */
    public static function beforePay($order): void
    {
        if ($order instanceof \WC_Order && ! self::reserve($order, StockGateway::make())) {
            wc_add_notice(self::message(), 'error');
            wp_safe_redirect($order->get_checkout_payment_url());
            exit;
        }
    }

    /**
     * @param mixed $orderId
     * @param mixed $from
     * @param mixed $to
     * @param mixed $order
     */
    public static function statusChanged($orderId, $from, $to, $order): void
    {
        $order = $order instanceof \WC_Order ? $order : wc_get_order((int) $orderId);
        if (! $order instanceof \WC_Order) {
            return;
        }
        $to = (string) $to;
        if (in_array($to, ['cancelled', 'failed'], true)) {
            if (! self::releaseCancelled($order)) {
                // The lock was busy or the release did not finish: tried again shortly, in the background (audit F-15).
                self::queueRetry((int) $order->get_id());
            }

            return;
        }
        if (in_array($to, self::HOLDING, true)) {
            self::hold($order);
        }
    }

    /** Gives back a cancelled or failed order's stock under its lock. False when the lock or the release failed. */
    private static function releaseCancelled(\WC_Order $order): bool
    {
        return self::locked($order, static fn (\WC_Order $fresh): bool => ! in_array($fresh->get_status(), ['cancelled', 'failed'], true) || self::releaseLocked($fresh, StockGateway::make()));
    }

    /**
     * The retry: once more, then the order is marked, with a note, for staff to reconcile with the stock source.
     *
     * @param mixed $orderId
     */
    public static function retryRelease($orderId): void
    {
        $order = wc_get_order((int) $orderId);
        if (! $order instanceof \WC_Order) {
            return;
        }
        // The release and the mark happen under the order's lock, on the order as stored, so two retries at once
        // cannot leave a released order marked.
        $ran = self::locked($order, static function (\WC_Order $fresh): bool {
            $released = ! in_array($fresh->get_status(), ['cancelled', 'failed'], true) || self::releaseLocked($fresh, StockGateway::make());
            $marked   = $fresh->get_meta(self::UNRELEASED) !== '';
            if ($released && $marked) {
                // Given back at last: a mark left by an earlier retry no longer applies.
                $fresh->delete_meta_data(self::UNRELEASED);
                $fresh->save_meta_data();
            } elseif (! $released && ! $marked) {
                $fresh->update_meta_data(self::UNRELEASED, (string) time());
                $fresh->save_meta_data();
                $fresh->add_order_note(__('The stock of this cancelled order could not be given back to the stock source. Check it with the stock source.', 'mizzey-site'));
            }

            return true;
        });
        if (! $ran) {
            // Only the lock was busy (another request is working on the order): the next retry tries again.
            self::queueRetry((int) $order->get_id());
        }
    }

    private static function queueRetry(int $orderId): void
    {
        if (function_exists('as_schedule_single_action')) {
            as_schedule_single_action(time() + 5 * MINUTE_IN_SECONDS, self::RETRY_RELEASE, [$orderId], 'mizzey');
        }
    }

    /** A paid order without a reservation is reserved now; if the source refuses, it is marked for staff. */
    private static function hold(\WC_Order $order): void
    {
        $held = self::locked($order, static function (\WC_Order $fresh): bool {
            if (! in_array($fresh->get_status(), self::HOLDING, true) || self::active($fresh)) {
                return true;
            }
            if (! self::reserveLocked($fresh, StockGateway::make())) {
                return false;
            }
            $fresh->delete_meta_data(self::UNRESERVED);
            $fresh->save_meta_data();

            return true;
        });
        if (! $held) {
            self::markUnreserved((int) $order->get_id());
        }
    }

    /** A paid order the source would not reserve, or whose lock could not be taken: marked once, with a note for staff. */
    private static function markUnreserved(int $orderId): void
    {
        $order = wc_get_order($orderId);
        if ($order instanceof \WC_Order && $order->get_meta(self::UNRESERVED) === '') {
            $order->update_meta_data(self::UNRESERVED, (string) time());
            $order->save_meta_data();
            $order->add_order_note(__('The stock for this order could not be reserved with the stock source. Check it before fulfilling the order.', 'mizzey-site'));
        }
    }

    /** @param mixed $orderId */
    public static function beforeRemoval($orderId): void
    {
        $order = wc_get_order((int) $orderId);
        if ($order instanceof \WC_Order) {
            self::locked($order, static fn (\WC_Order $fresh): bool => ! in_array($fresh->get_status(), self::RELEASED_ON_REMOVAL, true) || self::releaseLocked($fresh, StockGateway::make()));
        }
    }

    /**
     * A permanent deletion through WooCommerce's order object is refused while the order's reservation is not settled.
     *
     * @param mixed $check
     * @param mixed $order
     * @param mixed $force
     * @return mixed
     */
    public static function beforePermanentDeletion($check, $order, $force = false)
    {
        if ($check !== null || ! $force || ! $order instanceof \WC_Order || $order->get_id() <= 0) {
            return $check;
        }

        return self::settledForDeletion($order) ? $check : false;
    }

    /**
     * The same for an order stored as a post and deleted through WordPress (the posts list, the trash emptied on
     * schedule).
     *
     * @param mixed $check
     * @param mixed $post
     * @param mixed $force
     * @return mixed
     */
    public static function beforePostDeletion($check, $post, $force = false)
    {
        if ($check !== null || ! $post instanceof \WP_Post || $post->post_type !== 'shop_order') {
            return $check;
        }
        $order = wc_get_order($post->ID);

        return ! $order instanceof \WC_Order || self::settledForDeletion($order) ? $check : false;
    }

    /**
     * Whether nothing of the order's reservation is left open, so its record can go with it. An order that gives its
     * stock back on removal (by its status, or the status it was trashed from) gives it back first; a line still held
     * by such an order, or a reserve, undo or release left unanswered, keeps the order (and its record, which
     * reconciliation with the stock source needs) until it is settled. The refusal is noted on the order.
     */
    private static function settledForDeletion(\WC_Order $order): bool
    {
        if (apply_filters(self::FORGET, false) === true) {
            // Test fixtures removing their own orders, which may be left unsettled on purpose; the site never sets it.
            return true;
        }
        // Decided on the order as stored, inside its lock: a copy loaded earlier may show a status it has since left.
        $settled = self::locked($order, static function (\WC_Order $fresh): bool {
            $status = $fresh->get_status();
            if ($status === 'trash') {
                $before = (string) $fresh->get_meta('_wp_trash_meta_status');
                $before = $before !== '' ? $before : (string) get_post_meta($fresh->get_id(), '_wp_trash_meta_status', true);
                $status = (string) preg_replace('/^wc-/', '', $before);
            }
            $givesBack = in_array($status, self::RELEASED_ON_REMOVAL, true);
            if ($givesBack) {
                self::releaseLocked($fresh, StockGateway::make());
            }
            foreach (self::record($fresh) as $line) {
                // An unanswered change, a quantity change still unanswered included, keeps its key and its record.
                if (self::open($line) || ($givesBack && $line['state'] === 'reserved')) {
                    return false;
                }
            }

            return true;
        });
        if (! $settled) {
            $message = __('Order not deleted: its stock reservation is not settled with the stock source. Reconcile it first.', 'mizzey-site');
            $order->add_order_note($message);
            wc_get_logger()->warning($message, ['source' => 'mizzey-order-stock', 'order_id' => $order->get_id()]);
        }

        return $settled;
    }

    /**
     * An order restored from the trash to a paid status holds a reservation again, or is marked for staff. With the
     * order tables WooCommerce's restore is a status change, handled there; with posts storage it is not, so here.
     *
     * @param mixed $postId
     */
    public static function restored($postId): void
    {
        $order = wc_get_order((int) $postId);
        // The status is read again inside the lock, from storage.
        if ($order instanceof \WC_Order) {
            self::hold($order);
        }
    }

    /** Whether every line of the order holds a reservation now. */
    public static function active(\WC_Order $order): bool
    {
        $record = self::record($order);
        $lines  = self::lines($order);
        if ($record === [] || array_keys($record) != array_keys($lines)) {
            return false;
        }
        foreach ($record as $itemId => $line) {
            if ($line['state'] !== 'reserved' || isset($line['resize']) || $line['record'] !== $lines[$itemId][0] || $line['qty'] !== $lines[$itemId][1]) {
                return false;
            }
        }

        return true;
    }

    /** @return array<int,array{0:int,1:int}> Order item id => [product or variation record, quantity]. */
    private static function lines(\WC_Order $order): array
    {
        $lines = [];
        foreach ($order->get_items() as $itemId => $item) {
            if ($item instanceof \WC_Order_Item_Product && (int) $item->get_quantity() > 0) {
                $lines[(int) $itemId] = [(int) ($item->get_variation_id() ?: $item->get_product_id()), (int) $item->get_quantity()];
            }
        }

        return $lines;
    }

    /** Reserves every line not already reserved; on any failure, undoes this attempt's reservations and answers false. */
    public static function reserve(\WC_Order $order, StockGateway $gateway): bool
    {
        return self::locked($order, static fn (\WC_Order $fresh): bool => self::reserveLocked($fresh, $gateway));
    }

    /** Releases the reserved lines of the record once; answers whether nothing reserved remains. */
    public static function release(\WC_Order $order, StockGateway $gateway): bool
    {
        return self::locked($order, static fn (\WC_Order $fresh): bool => self::releaseLocked($fresh, $gateway));
    }

    /**
     * Runs the order's reservation work under its lock, on the order loaded again (the caller's copy may hold lines, a
     * status or a record another request has changed since); false when the lock cannot be taken. The low stock alerts
     * of its sales are queued once the lock is let go, and only when the work succeeded (specs/093 FR-024).
     *
     * @param callable(\WC_Order):bool $work
     */
    private static function locked(\WC_Order $order, callable $work): bool
    {
        global $wpdb;
        $name = substr('mz_' . $wpdb->prefix . 'order_stock_' . $order->get_id(), 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $name)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return false;
        }
        $done = false;
        StockAlerts::hold();
        try {
            self::forget((int) $order->get_id());
            $fresh = wc_get_order($order->get_id());
            if (! $fresh instanceof \WC_Order) {
                return false;
            }
            $fresh->read_meta_data(true);

            return $done = $work($fresh);
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            StockAlerts::letGo($done);
        }
    }

    /**
     * Drops what this request holds of the order in memory (WooCommerce's order object cache, its item list, each item
     * and each item's meta, and the order's post cache), so the copy loaded next is the one stored, whatever another
     * request changed since.
     */
    private static function forget(int $orderId): void
    {
        global $wpdb;
        if (class_exists(\Automattic\WooCommerce\Caches\OrderCache::class)) {
            wc_get_container()->get(\Automattic\WooCommerce\Caches\OrderCache::class)->remove($orderId);
        }
        $store = \WC_Data_Store::load('order');
        if (method_exists($store->get_current_class_name(), 'clear_cached_data')) {
            $store->clear_cached_data([$orderId]);
        }
        $itemIds = $wpdb->get_col($wpdb->prepare("SELECT order_item_id FROM {$wpdb->prefix}woocommerce_order_items WHERE order_id = %d", $orderId)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        foreach ($itemIds as $itemId) {
            wp_cache_delete('item-' . (int) $itemId, 'order-items');
            wp_cache_delete((int) $itemId, 'order_item_meta');
        }
        wp_cache_delete('order-items-' . $orderId, 'orders');
        clean_post_cache($orderId);
    }

    private static function reserveLocked(\WC_Order $order, StockGateway $gateway): bool
    {
        // What changed since the last reservation: a line removed, or now another product, gives back what it held; a
        // line whose quantity changed takes or gives back the difference, under keys of its own.
        $before = self::record($order);
        $lines  = self::lines($order);
        foreach (array_keys($before) as $itemId) {
            if (! self::settle($order, $gateway, $itemId, $before[$itemId]) && in_array($before[$itemId]['state'], ['reserved', 'unsure'], true)) {
                self::save($order, $before);

                return false;
            }
            $old = $before[$itemId];
            $now = $lines[$itemId] ?? null;
            if ($old['state'] === 'reserved' && ($now === null || $now[0] !== $old['record'])) {
                $before[$itemId]['state'] = 'releasing';
                self::save($order, $before);
                self::settle($order, $gateway, $itemId, $before[$itemId]);
            } elseif ($old['state'] === 'reserved' && $now[1] !== $old['qty']) {
                $op                        = (int) ($old['op'] ?? 0) + 1;
                $before[$itemId]['op']     = $op;
                $before[$itemId]['resize'] = ['op' => $op, 'to' => $now[1]];
                self::save($order, $before);
                if (! self::settle($order, $gateway, $itemId, $before[$itemId])) {
                    self::save($order, $before);

                    return false;
                }
            }
        }
        self::save($order, $before);
        $record = self::plan($order);
        $taken  = [];
        $ok     = true;
        $current = self::lines($order);
        $sending = [];
        foreach ($record as $itemId => $line) {
            if ($line['state'] !== 'reserved' && isset($current[$itemId])) {
                $sending[] = $itemId;
            }
        }
        foreach ($sending as $index => $itemId) {
            if (self::reserveLine($order, $gateway, $itemId, $record)) {
                $taken[] = $itemId;
                continue;
            }
            // Refused or unanswered: the lines not yet sent were not asked for.
            foreach (array_slice($sending, $index + 1) as $unsent) {
                $record[$unsent]['state'] = 'new';
            }
            $ok = false;
            break;
        }
        if (! $ok) {
            foreach ($taken as $itemId) {
                $record[$itemId]['state'] = 'undoing';
            }
            self::save($order, $record);
            foreach ($taken as $itemId) {
                self::settle($order, $gateway, $itemId, $record[$itemId]);
            }
        }
        self::save($order, $record);

        return $ok;
    }

    /**
     * Sends one line's reserve. Under the item's stock lock (the one a switch of its source takes), the source is
     * chosen from the routing as stored and written to the record with the line marked reserving, before the reserve
     * is sent: its retry, undo, release and resizes go there too, even if the item is switched meanwhile (D-28,
     * specs/049). A line already holding a source (a reserve left unanswered) keeps it, so its key goes where it went.
     * False when the line was not reserved, or the lock could not be taken (the line is then left as it was).
     *
     * @param array<int,array<string,mixed>> $record
     */
    private static function reserveLine(\WC_Order $order, StockGateway $gateway, int $itemId, array &$record): bool
    {
        $send = static function () use ($order, $gateway, $itemId, &$record): bool {
            if (! isset($record[$itemId]['source'])) {
                $item = StockIdentity::resolve((int) $record[$itemId]['record']);
                if ($item !== null) {
                    wp_cache_delete(StockMode::holder($item)->id, 'post_meta');
                }
                $record[$itemId]['source'] = $gateway->sourceName((int) $record[$itemId]['record']);
            }
            $record[$itemId]['state'] = 'reserving';
            self::save($order, $record);

            return self::settle($order, $gateway, $itemId, $record[$itemId]);
        };
        $item = StockIdentity::resolve((int) $record[$itemId]['record']);
        if ($item === null) {
            return $send();
        }
        try {
            return StoreStockSource::exclusive($item, $send);
        } catch (StockSourceUnavailable) {
            return false;
        }
    }

    private static function releaseLocked(\WC_Order $order, StockGateway $gateway): bool
    {
        $record  = self::record($order);
        $sending = [];
        foreach (array_keys($record) as $itemId) {
            // A change left unanswered by an earlier attempt is sent again as it was, under its own key, which the source
            // applies once: an undo or a release, or a quantity change.
            if ($record[$itemId]['state'] === 'unsettled' && isset($record[$itemId]['unanswered'])) {
                $record[$itemId]['state'] = $record[$itemId]['unanswered'] === 'undo' ? 'undoing' : 'releasing';
            } elseif ($record[$itemId]['state'] === 'unsettled' && isset($record[$itemId]['resize'])) {
                $record[$itemId]['state'] = 'reserved';
            }
            // An undo or a release a crash cut short is finished first; left unanswered, something may still be held.
            self::settle($order, $gateway, $itemId, $record[$itemId]);
            $line = $record[$itemId];
            if ($line['state'] !== 'reserved') {
                continue;
            }
            if (isset($line['resize'])) {
                // A resize still unanswered: what the line holds is not known, so it waits for reconciliation (PRE-09).
                $record[$itemId]['state'] = 'unsettled';
                continue;
            }
            $record[$itemId]['state'] = 'releasing';
            $sending[]                = $itemId;
        }
        self::save($order, $record);
        foreach ($sending as $itemId) {
            self::settle($order, $gateway, $itemId, $record[$itemId]);
        }
        self::save($order, $record);
        foreach ($record as $line) {
            if (self::open($line)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a line of the record is still open with the source: a reserve, an undo, a release or a quantity change
     * sent and not answered.
     *
     * @param array{state:string,resize?:array{op:int,to:int}} $line
     */
    private static function open(array $line): bool
    {
        return in_array($line['state'], ['reserving', 'undoing', 'releasing', 'unsure', 'unsettled'], true) || isset($line['resize']);
    }

    /**
     * What the visitor's own unpaid order holds, by stock record, so a retried checkout is not refused for the stock it
     * already reserved (CartStock adds it back).
     *
     * @param mixed $held
     * @return mixed
     */
    public static function heldByVisitor($held)
    {
        if (! is_array($held) || ! function_exists('WC') || ! WC()->session) {
            return $held;
        }
        foreach (['store_api_draft_order', 'order_awaiting_payment'] as $key) {
            $order = wc_get_order((int) WC()->session->get($key));
            if (! $order instanceof \WC_Order || ! in_array($order->get_status(), ['pending', 'failed', 'checkout-draft'], true)) {
                continue;
            }
            foreach (self::record($order) as $line) {
                if ($line['state'] === 'reserved') {
                    $held[$line['record']] = ($held[$line['record']] ?? 0) + $line['qty'];
                }
            }
        }

        return $held;
    }

    /**
     * The record for a placement: the order's current lines, each keeping its state and generation when it is the same
     * line with the same stock and quantity; a line undone or released before asks with a new generation.
     *
     * @return array<int,array{record:int,qty:int,gen:int,state:string}>
     */
    private static function plan(\WC_Order $order): array
    {
        $before = self::record($order);
        $plan   = [];
        foreach (self::lines($order) as $itemId => [$record, $qty]) {
            $old    = $before[$itemId] ?? null;
            $same   = $old !== null && $old['record'] === $record && $old['qty'] === $qty;
            $gen    = $old !== null ? $old['gen'] : 0;
            $state  = 'new';
            if ($same && in_array($old['state'], ['reserved', 'unsure'], true)) {
                // Reserved stays reserved; unsure asks again with the same key, which the source applies once.
                $state = $old['state'] === 'reserved' ? 'reserved' : 'new';
            } elseif ($old !== null) {
                $gen++;
            }
            $plan[$itemId] = ['record' => $record, 'qty' => $qty, 'gen' => $gen, 'state' => $state, 'op' => (int) ($old['op'] ?? 0)];
            if ($old !== null && $gen === $old['gen'] && isset($old['source'])) {
                // The same keys go to the same source.
                $plan[$itemId]['source'] = $old['source'];
            }
        }
        // A line no longer on the order keeps its record, so an unsettled one stays for reconciliation.
        foreach ($before as $itemId => $old) {
            if (! isset($plan[$itemId]) && $old['state'] !== 'released') {
                $plan[$itemId] = $old;
            }
        }

        return $plan;
    }

    /**
     * Sends again what the record says was being sent, under its own key, which the source applies once: a reserve (the
     * line is then reserved, refused, or still unsure), an undo or a release (the line is then undone or released, or
     * unsettled when unanswered) or a resize (the line then holds the new quantity; a refused
     * resize is dropped, an unanswered one kept to send again). Answers whether nothing is left unanswered or refused.
     *
     * @param array{record:int,qty:int,gen:int,state:string,op?:int,resize?:array{op:int,to:int}} $line
     */
    private static function settle(\WC_Order $order, StockGateway $gateway, int $itemId, array &$line): bool
    {
        if ($line['state'] === 'reserving' || $line['state'] === 'unsure') {
            $answer        = $gateway->adjust($line['record'], -$line['qty'], self::key($order, $itemId, $line['gen'], 'reserve'), self::sourceOf($line));
            $line['state'] = $answer->isKnown() ? 'reserved' : (self::refused($answer) ? 'refused' : 'unsure');

            return $answer->isKnown();
        }
        if ($line['state'] === 'undoing' || $line['state'] === 'releasing') {
            $step          = $line['state'] === 'undoing' ? 'undo' : 'release';
            $done          = $gateway->adjust($line['record'], $line['qty'], self::key($order, $itemId, $line['gen'], $step), self::sourceOf($line))->isKnown();
            $line['state'] = $done ? ($step === 'undo' ? 'undone' : 'released') : 'unsettled';
            // Which change went unanswered, so a later release sends it again under the same key.
            if ($done) {
                unset($line['unanswered']);
            } else {
                $line['unanswered'] = $step;
            }

            return $done;
        }
        if ($line['state'] !== 'reserved' || ! isset($line['resize'])) {
            return true;
        }
        $to     = (int) $line['resize']['to'];
        $answer = $gateway->adjust($line['record'], $line['qty'] - $to, self::key($order, $itemId, $line['gen'], 'resize' . (int) $line['resize']['op']), self::sourceOf($line));
        if ($answer->isKnown()) {
            $line['qty'] = $to;
        }
        if ($answer->isKnown() || self::refused($answer)) {
            unset($line['resize']);
        }

        return $answer->isKnown();
    }

    /**
     * The source a line's changes go to. A line reserved before the stock source switch (D-28) has none recorded: the
     * ERP was then the only source.
     *
     * @param array<string,mixed> $line
     */
    private static function sourceOf(array $line): string
    {
        return isset($line['source']) ? (string) $line['source'] : StockMode::ERP;
    }

    private static function refused(StockAnswer $answer): bool
    {
        return $answer->reason === 'refused';
    }

    /** @return array<int,array{record:int,qty:int,gen:int,state:string}> */
    public static function record(\WC_Order $order): array
    {
        $record = $order->get_meta(self::RECORD);

        return is_array($record) ? $record : [];
    }

    /** @param array<int,array{record:int,qty:int,gen:int,state:string}> $record */
    private static function save(\WC_Order $order, array $record): void
    {
        $order->update_meta_data(self::RECORD, $record);
        $order->save_meta_data();
    }

    private static function key(\WC_Order $order, int $itemId, int $gen, string $step): string
    {
        return 'order-' . $order->get_id() . '-item-' . $itemId . '-g' . $gen . '-' . $step;
    }
}
