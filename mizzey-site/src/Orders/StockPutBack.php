<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Orders;

use MizzeySite\Checkout\OrderStock;
use MizzeySite\Roles\RefundCapability;

defined('ABSPATH') || exit;

/**
 * Staff put items of an order back in the store's own stock: with a tick on WooCommerce's refund panel, or with one
 * button when a parcel that was not delivered is back. Nothing goes back by itself: not for a refund recorded from the
 * payment provider, through the REST API or by a status change. `OrderStock::putBack` decides how much each line may
 * give back, whatever the page showed; WooCommerce's own restock stays off (`LocalStockWriters`).
 *
 * A put-back that fails never undoes or blocks a refund: the order's note names the item and why. The admin is English
 * only (ADM-159), and the figures here are printed on the order screen alone.
 *
 * Register ids: RET-08, ADM-73, ADM-124, ERP-06. See specs/093-own-stock-sheet-and-returns, FR-015 to FR-023.
 */
final class StockPutBack
{
    public const ACTION = 'mizzey_put_back_parcel';

    /** Order meta: when and by whom the returned parcel was put back; set once. */
    public const PARCEL = '_mizzey_parcel_put_back';

    private const SCRIPT = 'mizzey-order-put-back';

    /** A line whose put-back stopped on an error, so how it ended is not known here. */
    private const LEFT_ERROR = 'error';

    public static function register(): void
    {
        add_filter('woocommerce_restock_refunded_items', '__return_false', 20);
        add_action('woocommerce_refund_created', [self::class, 'refunded'], 20, 2);
        add_action('woocommerce_order_item_add_action_buttons', [self::class, 'panel'], 20, 1);
        // After NextSteps (9, registered before this one), so the parcel sits under the note that points to it.
        add_action('woocommerce_admin_order_data_after_order_details', [self::class, 'parcel'], 9, 1);
        add_action('wp_ajax_' . self::ACTION, [self::class, 'answer']);
    }

    /**
     * A refund made on the order screen with the box ticked: each line's refunded pieces go back, up to what it holds.
     *
     * @param mixed $refundId
     * @param mixed $args
     */
    public static function refunded($refundId, $args): void
    {
        if (! is_array($args) || empty($args['restock_items']) || ! self::fromOrderScreen((int) ($args['order_id'] ?? 0))) {
            return;
        }
        $order = wc_get_order((int) $args['order_id']);
        if (! $order instanceof \WC_Order) {
            return;
        }
        $wanted = [];
        foreach (is_array($args['line_items'] ?? null) ? $args['line_items'] : [] as $itemId => $line) {
            $qty = (int) ($line['qty'] ?? 0);
            if ($qty > 0) {
                $wanted[(int) $itemId] = $qty;
            }
        }
        $reason = sprintf(
            /* translators: 1: order number, 2: refund number. */
            __('Returned from order %1$s, refund %2$d', 'mizzey-site'),
            $order->get_order_number(),
            (int) $refundId
        );
        if ($wanted === []) {
            self::note($order, __('Nothing was put back in stock: no item quantity was refunded.', 'mizzey-site'));

            return;
        }
        self::put($order, $wanted, 'back-' . (int) $refundId, $reason);
    }

    /** The order screen's own refund request for this order, by a signed-in user who may refund. */
    private static function fromOrderScreen(int $orderId): bool
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked last, on the request it belongs to.
        return $orderId > 0
            && wp_doing_ajax()
            && ($_POST['action'] ?? '') === 'woocommerce_refund_line_items'
            && ($_POST['restock_refunded_items'] ?? '') === 'true'
            && absint($_POST['order_id'] ?? 0) === $orderId
            && get_current_user_id() > 0
            && current_user_can(RefundCapability::CAP)
            && check_ajax_referer('order-item', 'security', false) !== false;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * Puts the pieces back and notes what happened on the order. Never throws: the refund it may belong to stands.
     *
     * @param array<int,int> $wanted Order item id => pieces.
     * @return array{used:bool,back:array<int,int>,left:array<int,array{qty:int,why:string}>,text:string}
     */
    private static function put(\WC_Order $order, array $wanted, string $step, string $reason, string $once = ''): array
    {
        $all = static fn (string $why): array => array_map(static fn (int $qty): array => ['qty' => $qty, 'why' => $why], $wanted);
        try {
            $result = OrderStock::putBack($order, $wanted, $step, $reason, get_current_user_id(), $once)
                ?? ['used' => false, 'back' => [], 'left' => $all(OrderStock::LEFT_BUSY)];
        } catch (\Throwable $e) {
            wc_get_logger()->error('put-back failed: ' . $e->getMessage(), ['source' => 'mizzey-order-stock', 'order_id' => $order->get_id()]);
            $result = ['used' => false, 'back' => [], 'left' => $all(self::LEFT_ERROR)];
        }
        $text = self::describe($order, $result['back'], $result['left']);
        if ($text !== '') {
            self::note($order, $reason . '. ' . $text);
        }

        return $result + ['text' => $text];
    }

    /** A note in the staff member's name; one that cannot be saved never stops a refund. */
    private static function note(\WC_Order $order, string $text): void
    {
        try {
            $order->add_order_note($text, 0, true);
        } catch (\Throwable $e) {
            wc_get_logger()->error('put-back note not saved: ' . $e->getMessage(), ['source' => 'mizzey-order-stock', 'order_id' => $order->get_id()]);
        }
    }

    /**
     * @param array<int,int>                        $back
     * @param array<int,array{qty:int,why:string}>  $left
     */
    private static function describe(\WC_Order $order, array $back, array $left): string
    {
        $parts = [];
        if ($back !== []) {
            $items = [];
            foreach ($back as $itemId => $qty) {
                $items[] = $qty . ' x ' . self::itemName($order, $itemId);
            }
            /* translators: %s: the items and how many of each, for example "1 x Blue mug, 2 x Tray". */
            $parts[] = sprintf(__('Put back in stock: %s.', 'mizzey-site'), implode(', ', $items));
        }
        foreach ($left as $itemId => $line) {
            $parts[] = sprintf(
                /* translators: 1: number of pieces, 2: product name, 3: why it was not put back. */
                __('Not put back in stock: %1$d x %2$s (%3$s).', 'mizzey-site'),
                $line['qty'],
                self::itemName($order, $itemId),
                self::why($line['why'])
            );
        }

        return implode(' ', $parts);
    }

    /** The words for why pieces were not put back (an OrderStock LEFT_ constant), for every note that says so. */
    public static function why(string $why): string
    {
        return match ($why) {
            OrderStock::LEFT_ERP        => __('its stock is not kept by the store', 'mizzey-site'),
            OrderStock::LEFT_UNANSWERED => __('an earlier change to its stock is not finished yet', 'mizzey-site'),
            OrderStock::LEFT_BUSY       => __('its stock was being changed at that moment', 'mizzey-site'),
            OrderStock::LEFT_REFUSED    => __('the store\'s stock refused the change', 'mizzey-site'),
            OrderStock::LEFT_WAITING    => __('the change is not confirmed yet, and is tried again by itself', 'mizzey-site'),
            OrderStock::LEFT_HANDLED    => __('the returned parcel was already handled', 'mizzey-site'),
            self::LEFT_ERROR            => __('an error stopped it, check the item\'s stock history', 'mizzey-site'),
            default                     => __('this order holds no more of it', 'mizzey-site'),
        };
    }

    private static function itemName(\WC_Order $order, int $itemId): string
    {
        $item = $order->get_item($itemId);

        return $item instanceof \WC_Order_Item ? wp_strip_all_tags($item->get_name()) : '#' . $itemId;
    }

    /**
     * What the refund panel's row says and how many pieces can go back, inside the items box, which WooCommerce prints
     * again after each action there; the script reads it each time. With none, the script removes the row.
     *
     * @param mixed $order
     */
    public static function panel($order): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }
        $total = current_user_can(RefundCapability::CAP) ? self::refundable($order) : 0;
        printf(
            '<span hidden class="mizzey-put-back-refund" data-total="%d" data-label="%s" data-hint="%s"></span>',
            (int) $total,
            esc_attr__('Put the refunded items back in stock', 'mizzey-site'),
            /* translators: %d: how many pieces of the order can go back in stock. */
            esc_attr(sprintf(__('Only pieces that are back with you and fit to sell. Up to %d can go back.', 'mizzey-site'), $total))
        );
    }

    /** How many pieces a refund could still put back: on each line, no more than it holds or has left to refund. */
    private static function refundable(\WC_Order $order): int
    {
        $total = 0;
        foreach (OrderStock::returnable($order) as $itemId => $held) {
            $item = $order->get_item($itemId);
            $left = $item instanceof \WC_Order_Item ? $item->get_quantity() - abs($order->get_qty_refunded_for_item($itemId)) : 0;
            $total += (int) max(0, min($held, $left));
        }

        return $total;
    }

    /**
     * The returned parcel on the order screen, and the script of both. The number fields carry no name and belong to no
     * form, so the order's own save neither sends them nor waits for them.
     *
     * @param mixed $order
     */
    public static function parcel($order): void
    {
        if (! $order instanceof \WC_Order || ! $order->get_id() || ! self::mayEdit($order)) {
            return;
        }
        $path = '/mizzey-site/assets/order-put-back.js';
        wp_enqueue_script(self::SCRIPT, plugins_url(ltrim($path, '/')), [], (string) @filemtime(WP_PLUGIN_DIR . $path), true);
        if (! self::parcelFailed($order)) {
            return;
        }
        $used  = self::usedLine($order);
        $lines = $used === '' ? OrderStock::returnable($order) : [];
        if ($used === '' && $lines === []) {
            return;
        }
        echo '<div class="form-field form-field-wide mizzey-put-back" role="group" aria-labelledby="mizzey-put-back-title">';
        printf('<p id="mizzey-put-back-title" class="mizzey-put-back-title">%s</p>', esc_html__('Returned parcel', 'mizzey-site'));
        if ($used !== '') {
            printf('<p class="description">%s</p></div>', esc_html($used));

            return;
        }
        printf('<p class="description">%s</p>', esc_html__('Lower a number for pieces that are not back with you or not fit to sell.', 'mizzey-site'));
        foreach ($lines as $itemId => $held) {
            printf(
                '<p><label for="mizzey-put-back-%1$d">%2$s</label> <input type="number" id="mizzey-put-back-%1$d" form="mizzey-put-back-none" data-item="%1$d" min="0" max="%3$d" step="1" value="%3$d" inputmode="numeric" autocomplete="off" /></p>',
                (int) $itemId,
                esc_html(self::itemName($order, (int) $itemId)),
                (int) $held
            );
        }
        printf(
            '<p><button type="button" class="button" data-url="%s" data-action="%s" data-order="%d" data-nonce="%s" data-confirm="%s" data-busy="%s" data-none="%s" data-failed="%s">%s</button></p>',
            esc_url(admin_url('admin-ajax.php')),
            esc_attr(self::ACTION),
            (int) $order->get_id(),
            esc_attr(wp_create_nonce(self::ACTION . '_' . $order->get_id())),
            esc_attr__('Put these items back in stock? This can be done once for this order.', 'mizzey-site'),
            esc_attr__('Putting back...', 'mizzey-site'),
            esc_attr__('Enter at least 1 for an item.', 'mizzey-site'),
            esc_attr__('No answer came back. Reload the order to see whether the items were put back.', 'mizzey-site'),
            esc_html__('Put returned items back in stock', 'mizzey-site')
        );
        echo '<div class="mizzey-put-back-answer" role="status" tabindex="-1"></div></div>';
    }

    /** The parcel button's request: answered in place, used once for an order. */
    public static function answer(): void
    {
        $id = absint($_POST['order'] ?? 0);
        if (check_ajax_referer(self::ACTION . '_' . $id, 'nonce', false) === false) {
            wp_send_json_error(['message' => __('This page is out of date. Reload the order and try again.', 'mizzey-site')], 403);
        }
        $order = wc_get_order($id);
        if (! $order instanceof \WC_Order || ! self::mayEdit($order)) {
            wp_send_json_error(['message' => __('You are not allowed to change this order.', 'mizzey-site')], 403);
        }
        if (! self::parcelFailed($order)) {
            wp_send_json_error(['message' => __('This order is not closed as Delivery Failed, so there is no returned parcel to put back.', 'mizzey-site')], 409);
        }
        // Only the order's own items, and never more than each holds, whatever was sent.
        $holding = OrderStock::holding($order);
        $wanted  = [];
        $asked   = false;
        foreach (is_array($_POST['items'] ?? null) ? wp_unslash($_POST['items']) : [] as $itemId => $qty) {
            if (is_string($qty) && ctype_digit($qty) && (int) $qty > 0) {
                $asked = true;
                if (isset($holding[(int) $itemId])) {
                    $wanted[(int) $itemId] = min((int) $qty, $holding[(int) $itemId]);
                }
            }
        }
        if ($wanted === [] && self::usedLine($order) === '') {
            if ($asked) {
                wp_send_json_error(['message' => __('Nothing was put back: this order holds no more of these items.', 'mizzey-site')], 409);
            }
            wp_send_json_error(['message' => __('Nothing was put back: enter at least 1 for an item.', 'mizzey-site')], 400);
        }
        // The lines the form could not offer are asked for too, so the note names them with why.
        $wanted += array_diff_key($holding, OrderStock::returnable($order));
        $reason  = sprintf(
            /* translators: %s: order number. */
            __('Returned from order %s, returned parcel', 'mizzey-site'),
            $order->get_order_number()
        );
        $result = self::put($order, $wanted, 'back-parcel', $reason, self::PARCEL);
        $fresh  = wc_get_order($id);
        $fresh  = $fresh instanceof \WC_Order ? $fresh : $order;
        $fresh->read_meta_data(true);
        $used = self::usedLine($fresh);
        if ($used === '') {
            wp_send_json_error(['message' => $result['text'] !== '' ? $result['text'] : __('Nothing was put back.', 'mizzey-site')], 409);
        }
        wp_send_json_success([
            'message' => $result['text'] !== '' ? $result['text'] : $used,
            'html'    => self::panelHtml($fresh),
        ]);
    }

    /** The refund panel's figure as it stands after the put-back, to replace the one on the page. */
    private static function panelHtml(\WC_Order $order): string
    {
        ob_start();
        self::panel($order);

        return (string) ob_get_clean();
    }

    /** Delivery Failed, or Refunded after it. */
    private static function parcelFailed(\WC_Order $order): bool
    {
        $status = StatusModel::bare((string) $order->get_status());

        return $status === StatusModel::DELIVERY_FAILED
            || ($status === 'refunded' && StatusModel::enteredAt($order, StatusModel::DELIVERY_FAILED) !== null);
    }

    /** Who put the returned parcel back and when, or '' when nobody has. */
    private static function usedLine(\WC_Order $order): string
    {
        $mark = $order->get_meta(self::PARCEL);
        if (! is_array($mark)) {
            return '';
        }

        return sprintf(
            /* translators: 1: date, 2: time, 3: the member of staff. */
            __('Returned parcel handled on %1$s at %2$s by %3$s. The order notes say what was put back in stock.', 'mizzey-site'),
            wp_date(get_option('date_format'), (int) ($mark['at'] ?? 0)),
            wp_date(get_option('time_format'), (int) ($mark['at'] ?? 0)),
            self::staff((int) ($mark['by'] ?? 0))
        );
    }

    /** The member of staff's name for a note. */
    public static function staff(int $userId): string
    {
        $user = get_userdata($userId);

        return $user ? $user->display_name : __('a user since removed', 'mizzey-site');
    }

    /** WooCommerce's own test for opening this order, for staff who may edit orders. */
    private static function mayEdit(\WC_Order $order): bool
    {
        return current_user_can('edit_shop_orders')
            && (current_user_can('edit_shop_order', $order->get_id()) || current_user_can('manage_woocommerce'));
    }
}
