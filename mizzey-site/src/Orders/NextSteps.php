<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Orders;

defined('ABSPATH') || exit;

/**
 * The next-step buttons on the order screen, under the status field: one button for each forward step, Cancel order and
 * Refund, offered only where the guard allows the move for this order and this member of staff. The dropdown stays for
 * back steps and payment states.
 *
 * A status button is a submit button of the order form. Its value takes the place of the posted status before the guard
 * reads it, so the save is the dropdown's own save: the same guard, WooCommerce's own handler, timeline note and emails.
 * The server does not check that the value was a shown button (D-5): the guard decides, and a button gives no power the
 * dropdown did not. Refund submits nothing: it opens WooCommerce's own refund panel. The admin is English only (ADM-159).
 *
 * Register ids: ADM-87, ADM-90, ADM-91. See specs/084-orders-admin-tidy, FR-001 to FR-008, FR-015, and
 * specs/087-orders-admin-fixes, FR-011 to FR-013.
 */
final class NextSteps
{
    public const FIELD = 'mizzey_next_status';

    /** The status the row was built for, posted with the form so a press from an out-of-date screen moves nothing. */
    public const FROM = 'mizzey_next_from';

    private const SCRIPT = 'mizzey-order-next-steps';

    /**
     * The buttons each status may offer, in order (FR-002), a subset of the status model's moves. Delivered and COD
     * Collected both stand after Shipped and Out for Delivery; the guard's cash route keeps the one that fits the order.
     */
    public const CANDIDATES = [
        'pending'                           => ['cancelled'],
        'failed'                            => ['cancelled'],
        'on-hold'                           => ['processing', 'cancelled', 'refunded'],
        'processing'                        => [StatusModel::PREPARING, 'cancelled', 'refunded'],
        StatusModel::PREPARING              => [StatusModel::SHIPPED, 'cancelled', 'refunded'],
        StatusModel::SHIPPED                => [StatusModel::OUT_FOR_DELIVERY, 'completed', StatusModel::COD_COLLECTED, StatusModel::DELIVERY_FAILED, 'refunded'],
        StatusModel::OUT_FOR_DELIVERY       => ['completed', StatusModel::COD_COLLECTED, StatusModel::DELIVERY_FAILED, 'refunded'],
        StatusModel::COD_COLLECTED          => ['refunded'],
        'completed'                         => ['refunded'],
        StatusModel::DELIVERY_FAILED        => ['refunded'],
        'cancelled'                         => ['refunded'],
    ];

    /** Steps that are not forward steps: never the primary button. */
    private const NOT_FORWARD = ['cancelled', StatusModel::DELIVERY_FAILED, 'refunded'];

    public static function register(): void
    {
        // Before CancellationField (10), so the row sits directly under the status field.
        add_action('woocommerce_admin_order_data_after_order_details', [self::class, 'render'], 9);
        // Before TransitionGuard::screen (1), so the guard reads the pressed button's status.
        add_action('woocommerce_process_shop_order_meta', [self::class, 'take'], 0, 1);
        add_action('admin_enqueue_scripts', [self::class, 'assets'], 20);
    }

    /**
     * The buttons for the order, in FR-002's order. The first forward step is the primary button.
     *
     * @return list<array{status:string,label:string,primary:bool}>
     */
    public static function buttons(\WC_Order $order): array
    {
        $from    = StatusModel::bare((string) $order->get_status());
        $labels  = self::labels();
        $buttons = [];
        $primary = false;
        foreach (self::CANDIDATES[$from] ?? [] as $to) {
            // The reason is taken as given: the field sits under the buttons and the script asks for it first.
            if (TransitionGuard::check($order, $from, $to, 'given', true) !== null) {
                continue;
            }
            // The guard already asks for the refund permission; Refund is offered only while something is left to refund.
            if ($to === 'refunded' && (float) $order->get_remaining_refund_amount() <= 0) {
                continue;
            }
            $first     = ! $primary && ! in_array($to, self::NOT_FORWARD, true);
            $primary   = $primary || $first;
            $buttons[] = ['status' => $to, 'label' => $labels[$to], 'primary' => $first];
        }

        return $buttons;
    }

    /**
     * Lines under the buttons where the next step is not a button: the remittance of a COD Collected order, the
     * carrier review hold that keeps Delivered back, and how a Delivery Failed order ends.
     *
     * @return list<string>
     */
    public static function notes(\WC_Order $order): array
    {
        $status = StatusModel::bare((string) $order->get_status());
        $notes  = [];
        if ($status === StatusModel::COD_COLLECTED) {
            $notes[] = __('Next: record the cash the carrier remitted under Cash on delivery and update the order. That marks it Delivered.', 'mizzey-site');
        }
        $held = [StatusModel::SHIPPED, StatusModel::OUT_FOR_DELIVERY, StatusModel::COD_COLLECTED];
        if (in_array($status, $held, true) && (string) $order->get_meta('_mizzey_carrier_needs_review') !== '') {
            $notes[] = __('The carrier reported a status that needs review. Tick "Reviewed" on this order and update it before marking it delivered.', 'mizzey-site');
        }
        if ($status === StatusModel::DELIVERY_FAILED) {
            $returns = __('When the parcel is back, its items return to stock through the ERP.', 'mizzey-site');
            $notes[] = TransitionGuard::neverPaid($order, $status)
                ? __('This order is closed: the parcel was not delivered and no payment was taken, so there is nothing to refund.', 'mizzey-site') . ' ' . $returns
                : $returns;
            // Once the button below was used it is gone, so nothing points to it any more.
            if ($order->get_meta(StockPutBack::PARCEL) === '') {
                $notes[] = self::ownStock();
            }
        }

        return $notes;
    }

    /** Where staff put a returned item of the store's own stock back. */
    private static function ownStock(): string
    {
        return __('For an item on the store\'s own stock, use Put returned items back in stock below when the parcel is with you.', 'mizzey-site');
    }

    /** @param mixed $order */
    public static function render($order): void
    {
        if (! $order instanceof \WC_Order || ! $order->get_id() || ! current_user_can('edit_shop_orders')
            || in_array(StatusModel::bare((string) $order->get_status()), StatusModel::STARTING, true)) {
            return;
        }
        $buttons = self::buttons($order);
        $notes   = self::notes($order);
        if ($buttons === [] && $notes === []) {
            return;
        }
        $number = $order->get_order_number();
        echo '<div class="form-field form-field-wide mizzey-next-steps" role="group" aria-labelledby="mizzey-next-steps-title">';
        printf('<p id="mizzey-next-steps-title" class="mizzey-next-steps-title">%s</p>', esc_html__('Next step', 'mizzey-site'));
        printf('<input type="hidden" name="%s" value="%s" />', esc_attr(self::FROM), esc_attr(StatusModel::bare((string) $order->get_status())));
        if ($buttons !== []) {
            echo '<p class="mizzey-next-steps-buttons">';
            foreach ($buttons as $button) {
                echo self::button($order, $button, (string) $number), ' ';
            }
            echo '</p>';
        }
        foreach ($notes as $note) {
            // order-put-back.js takes the pointer to its button away once the button was used.
            printf('<p class="description%s">%s</p>', $note === self::ownStock() ? ' mizzey-put-back-pointer' : '', esc_html($note));
        }
        echo '</div>';
    }

    /**
     * The order form's save: a pressed button's status takes the place of the dropdown's, when it is a registered order
     * status. Runs after WooCommerce's own nonce check and before the guard (priority 1). When the order is no longer in
     * the status the row was built for (another tab, a colleague, the courier), the post does not say which status that
     * was, or the order is already in the pressed status, nothing moves and staff are told what the order is in now.
     */
    public static function take(int $orderId): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the order form's nonce before this action.
        if (! isset($_POST[self::FIELD]) || ! is_string($_POST[self::FIELD])) {
            return;
        }
        $status = StatusModel::bare(wc_clean(wp_unslash($_POST[self::FIELD])));
        if ($status === '' || ! array_key_exists('wc-' . $status, wc_get_order_statuses())) {
            return;
        }
        $_POST['order_status'] = 'wc-' . $status;
        $shown = isset($_POST[self::FROM]) && is_string($_POST[self::FROM]) ? StatusModel::bare(wc_clean(wp_unslash($_POST[self::FROM]))) : '';
        $order = wc_get_order($orderId);
        if (! $order instanceof \WC_Order) {
            return;
        }
        $stored = TransitionGuard::storedStatus($order);
        if ($shown === $stored && $stored !== $status) {
            return;
        }
        $_POST['order_status'] = 'wc-' . $stored;
        TransitionGuard::tell(sprintf(
            /* translators: 1: the status the order is in now, 2: the status of the button pressed. */
            __('Order status not changed: the order is now %1$s, so %2$s was not applied. Check the order and choose again.', 'mizzey-site'),
            StatusModel::name($stored),
            StatusModel::name($status)
        ));
        // Nothing was applied, so the screen after the save shows the red notice alone, without "Order updated.".
        add_filter('woocommerce_redirect_order_location', [self::class, 'withoutUpdated']);
        add_filter('redirect_post_location', [self::class, 'withoutUpdated']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
    }

    /**
     * The order screen's address after a save, less its "Order updated." message (the `message` argument). Hooked only
     * when a press was refused.
     *
     * @param mixed $location
     * @return mixed
     */
    public static function withoutUpdated($location)
    {
        return is_string($location) ? remove_query_arg('message', $location) : $location;
    }

    /**
     * The confirmations, the reason check and the refund panel opener, on the order edit screen only.
     *
     * @param mixed $hook
     */
    public static function assets($hook): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (! $screen instanceof \WP_Screen || ! current_user_can('edit_shop_orders')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which screen this is, not an action.
        $action = isset($_GET['action']) && is_string($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
        $edit   = ($screen->id === 'woocommerce_page_wc-orders' && $action === 'edit') || ($screen->id === 'shop_order' && $hook === 'post.php');
        if (! $edit) {
            return;
        }
        $file = WP_PLUGIN_DIR . '/mizzey-site/assets/order-next-steps.js';
        wp_enqueue_script(self::SCRIPT, plugins_url('mizzey-site/assets/order-next-steps.js'), [], is_readable($file) ? (string) filemtime($file) : null, true);
    }

    /** One attribute of a button, its value escaped, with the space before it. */
    private static function attribute(string $name, string $value): string
    {
        return sprintf(' %s="%s"', $name, esc_attr($value));
    }

    /** @param array{status:string,label:string,primary:bool} $button */
    private static function button(\WC_Order $order, array $button, string $number): string
    {
        if ($button['status'] === 'refunded') {
            return sprintf('<button type="button" class="button mizzey-next-refund">%s</button>', esc_html($button['label']));
        }
        $extra = '';
        if ($button['status'] === 'cancelled') {
            /* translators: %s: the order number. */
            $extra = self::attribute('data-mizzey-confirm', sprintf(__('Cancel order %s with the reason you gave?', 'mizzey-site'), $number))
                . self::attribute('data-mizzey-needs-reason', __('Give the reason for the cancellation first.', 'mizzey-site'));
        } elseif ($button['status'] === StatusModel::DELIVERY_FAILED) {
            $question = TransitionGuard::neverPaid($order, (string) $order->get_status())
                /* translators: %s: the order number. */
                ? __('Mark order %s as Delivery Failed? This closes the order: no payment was taken, so there is nothing to refund.', 'mizzey-site')
                /* translators: %s: the order number. */
                : __('Mark order %s as Delivery Failed? After this the order can only be refunded.', 'mizzey-site');
            $extra = self::attribute('data-mizzey-confirm', sprintf($question, $number));
        }

        return sprintf(
            '<button type="submit" class="%s" name="%s" value="%s"%s>%s</button>',
            $button['primary'] ? 'button button-primary' : 'button',
            esc_attr(self::FIELD),
            esc_attr($button['status']),
            $extra,
            esc_html($button['label'])
        );
    }

    /** @return array<string,string> */
    private static function labels(): array
    {
        return [
            'processing'                  => __('Mark as confirmed', 'mizzey-site'),
            StatusModel::PREPARING        => __('Mark as preparing', 'mizzey-site'),
            StatusModel::SHIPPED          => __('Mark as shipped', 'mizzey-site'),
            StatusModel::OUT_FOR_DELIVERY => __('Mark as out for delivery', 'mizzey-site'),
            'completed'                   => __('Mark as delivered', 'mizzey-site'),
            StatusModel::COD_COLLECTED    => __('Mark as COD collected, awaiting remittance', 'mizzey-site'),
            StatusModel::DELIVERY_FAILED  => __('Delivery failed', 'mizzey-site'),
            'cancelled'                   => __('Cancel order', 'mizzey-site'),
            'refunded'                    => __('Refund', 'mizzey-site'),
        ];
    }
}
