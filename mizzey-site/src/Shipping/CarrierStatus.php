<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Shipping;

use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\StatusModel;

defined('ABSPATH') || exit;

/**
 * The explicit carrier-status-to-order-status mapping (SHIP-13, SHIP-14, SHIP-17; ADR-0002 minimum, D-20 C9).
 *
 * - **The mapping** is a table staff keep in WooCommerce, Settings, Shipping, Carrier statuses: each carrier code to
 *   one Mizzey state. Every code the carrier has sent is listed there, mapped or not. A code with no mapping, or one
 *   whose move the order status model refuses, leaves the order where it is, puts it in "needs review" on the order
 *   and in the list, and notes why: it is never taken as delivered.
 * - **The default** (I-08, D-47): until staff save the table, Bosta's published state codes are mapped by `DEFAULT_MAP`,
 *   and code 46 (returned to business) always needs review. Exceptions, cancellations, losses, holds and returns
 *   have no default: staff look at each. A review one code set stays until staff clear it. Once staff save the table, their table wins entirely.
 * - **Returned to origin** is its own state: the order moves to Delivery Failed / Returned to Origin (specs/010).
 * - **Repeats** change nothing: a code is applied once per order.
 * - **Cash on delivery** (SHIP-16): the first time a cash-on-delivery order reaches delivered, the amount collected and
 *   when are kept, once; staff record what Bosta remitted, when, and its reference on the order (`CodReconciliation`).
 * - **Tracking** (SHIP-03, SHIP-09): the carrier's tracking number fills the order's shipment when staff have not
 *   entered one (specs/030), so the customer's order view and the Shipped email show it.
 *
 * Register ids: SHIP-03, SHIP-08, SHIP-09, SHIP-13, SHIP-14, SHIP-17, INT-02. See specs/041-bosta.
 */
final class CarrierStatus
{
    public const MAP      = 'mizzey_carrier_status_map';
    public const SEEN     = 'mizzey_carrier_codes_seen';
    public const APPLIED  = '_mizzey_carrier_code_applied';
    public const REVIEW   = '_mizzey_carrier_needs_review';
    public const LOG_SOURCE = 'mizzey-shipping';
    public const NONCE    = 'mizzey_carrier_map';

    /** The Mizzey states a code can map to, and the order status each one moves the order to (null: none). */
    public const STATES = [
        'in-transit'       => StatusModel::SHIPPED,
        'out-for-delivery' => StatusModel::OUT_FOR_DELIVERY,
        'delivered'        => 'completed',
        'returned'         => StatusModel::DELIVERY_FAILED,
        'informational'    => null,
    ];

    /** How far along the delivery each state is. An older status never moves an order back. */
    public const RANK = ['in-transit' => 1, 'out-for-delivery' => 2, 'delivered' => 3, 'returned' => 3];

    /**
     * Bosta's state codes (docs.bosta.co, "Get Shipment Status via Webhook"; specs/041-bosta/research-states.md) mapped
     * by default, used while staff have saved no table of their own (I-08, D-47).
     */
    public const DEFAULT_MAP = [
        '10' => 'informational', '11' => 'informational', '20' => 'informational',
        '21' => 'in-transit', '22' => 'in-transit', '23' => 'in-transit', '24' => 'in-transit', '25' => 'in-transit', '30' => 'in-transit',
        '40' => 'informational', '41' => 'out-for-delivery', '45' => 'delivered', '60' => 'informational',
    ];

    /**
     * Bosta's other codes, listed on the screen with no default so staff can map them: each needs a look. Returned to
     * business (46) is among them: Bosta lists it for an exchange, a customer return pickup and a returning parcel
     * (RTO), and its plugin keeps no delivery type, so the store cannot tell a failed delivery from an expected return.
     */
    public const DEFAULT_REVIEW = ['46', '47', '48', '49', '100', '101', '102', '103', '104', '105'];

    public const REACHED = '_mizzey_carrier_rank';
    public const CLEAR   = 'mizzey_carrier_reviewed';

    private static bool $applying = false;

    /** @return list<Carrier> */
    public static function carriers(): array
    {
        $carriers = apply_filters('mizzey_carriers', [new BostaCarrier()]);

        return array_values(array_filter((array) $carriers, static fn ($c): bool => $c instanceof Carrier));
    }

    public static function register(): void
    {
        add_action('woocommerce_after_order_object_save', [self::class, 'apply'], 20, 1);
        add_filter('mizzey_order_shipment', [self::class, 'shipment'], 10, 2);
        add_filter('woocommerce_get_sections_shipping', [self::class, 'section']);
        add_action('woocommerce_settings_shipping', [self::class, 'settings']);
        add_action('woocommerce_settings_save_shipping', [self::class, 'save']);
        add_action('woocommerce_admin_order_data_after_shipping_address', [self::class, 'orderPanel'], 30, 1);
        add_action('woocommerce_process_shop_order_meta', [self::class, 'reviewed'], 0, 1);
    }

    /** @return array<string,string> code => state: the table staff saved, or the default while they have saved none. */
    public static function map(): array
    {
        $map = self::saved() ?? self::DEFAULT_MAP;

        return array_filter(array_map('strval', $map), static fn (string $s): bool => array_key_exists($s, self::STATES));
    }

    /** @return array<string,mixed>|null The table staff saved (an empty one included), or null while there is none. */
    private static function saved(): ?array
    {
        $map = get_option(self::MAP, null);
        if ($map === null || $map === false) {
            return null;
        }

        return is_array($map) ? $map : [];
    }

    /** The Mizzey state a carrier code maps to, or null: needs review. */
    public static function stateFor(string $code): ?string
    {
        return self::map()[$code] ?? null;
    }

    /**
     * After any save of an order (the carrier plugin saves it when Bosta's webhook arrives): a new carrier code is
     * mapped and applied once.
     *
     * @param mixed $order
     */
    public static function apply($order): void
    {
        if (self::$applying || ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund) {
            return;
        }
        foreach (self::carriers() as $carrier) {
            if (! $carrier->ownsOrder($order)) {
                continue;
            }
            $status = $carrier->status($order);
            if ($status === null) {
                return;
            }
            // Applied once; a code left in review is looked at again only when its mapping has changed.
            $applied = (string) $order->get_meta(self::APPLIED);
            $key     = $carrier->id() . ':' . $status['code'];
            if ($applied === $key || $applied === self::reviewMark($key, $status)) {
                return;
            }
            self::$applying = true;
            try {
                self::remember($carrier, $status);
                self::move($order, $carrier, $status);
            } finally {
                self::$applying = false;
            }
            return;
        }
    }

    /** @param array{code:string,label:string,at:int} $status */
    private static function remember(Carrier $carrier, array $status): void
    {
        $seen = get_option(self::SEEN, []);
        $seen = is_array($seen) ? $seen : [];
        $seen[$carrier->id() . ':' . $status['code']] = ['carrier' => $carrier->name(), 'code' => $status['code'], 'label' => $status['label'], 'last' => time()];
        update_option(self::SEEN, $seen, false);
    }

    /** @param array{code:string,label:string,at:int} $status */
    private static function reviewMark(string $key, array $status): string
    {
        return $key . '|review|' . (self::stateFor($status['code']) ?? '');
    }

    private static function move(\WC_Order $order, Carrier $carrier, array $status): void
    {
        $key      = $carrier->id() . ':' . $status['code'];
        $previous = (string) $order->get_meta(self::APPLIED);
        $order->update_meta_data(self::APPLIED, $key);
        $state = self::stateFor($status['code']);
        $label = $status['label'] !== '' ? $status['label'] : '-';
        if ($state === null) {
            $order->update_meta_data(self::APPLIED, self::reviewMark($key, $status));
            self::review($order, sprintf(__('%1$s sent status code %2$s (%3$s), which has no mapping yet. The order was not moved: map the code in Settings, Shipping, Carrier statuses.', 'mizzey-site'), $carrier->name(), $status['code'], $label));
            return;
        }
        $target = self::STATES[$state];
        $rank   = self::RANK[$state] ?? 0;
        if ($rank > 0 && $rank < (int) $order->get_meta(self::REACHED)) {
            $order->save();
            $order->add_order_note(sprintf(__('%1$s status %2$s (%3$s) is older than what the order already reached: not applied.', 'mizzey-site'), $carrier->name(), $status['code'], $label), 0, false);
            return;
        }
        if ($target === null || $order->has_status($target)) {
            if (self::ownReview($previous, $key)) {
                $order->delete_meta_data(self::REVIEW);
            }
            $order->save();
            $order->add_order_note(sprintf(__('%1$s status %2$s (%3$s): %4$s.', 'mizzey-site'), $carrier->name(), $status['code'], $label, $state), 0, false);
            return;
        }
        $cash = $state === 'delivered' && StatusModel::isCash($order);
        if ($cash) {
            $target = StatusModel::COD_COLLECTED; // Delivered cash is collected, not yet in hand (SHIP-16).
        }
        $from = (string) $order->get_status();
        if (! StatusModel::allowed($from, $target)) {
            $order->update_meta_data(self::APPLIED, self::reviewMark($key, $status));
            self::review($order, sprintf(__('%1$s sent status code %2$s (%3$s), mapped to %4$s, but an order in %5$s cannot move there. The order was not moved.', 'mizzey-site'), $carrier->name(), $status['code'], $label, $state, wc_get_order_status_name($from)));
            return;
        }
        if ($cash) {
            CodReconciliation::collected($order, $status['at']);
        }
        if (self::ownReview($previous, $key)) {
            $order->delete_meta_data(self::REVIEW);
        }
        $order->update_meta_data(self::REACHED, (string) $rank);
        $order->save();
        $order->update_status($target, sprintf(__('%1$s status %2$s (%3$s).', 'mizzey-site'), $carrier->name(), $status['code'], $label));
    }

    /** Whether the review on the order is this same code's: a review another code set stays until staff clear it. */
    private static function ownReview(string $previous, string $key): bool
    {
        return str_starts_with($previous, $key . '|review|');
    }

    private static function review(\WC_Order $order, string $why): void
    {
        $order->update_meta_data(self::REVIEW, $why);
        $order->save();
        $order->add_order_note($why, 0, false);
        // A carrier status the store could not apply is logged for operations. A warning, not an error: a code with no
        // mapping (an exception, a cancellation, a loss) lands here by design, and staff see each in review.
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->warning(sprintf('carrier status not applied (order %d): %s', $order->get_id(), $why), ['source' => self::LOG_SOURCE]);
        }
    }

    /**
     * The carrier's tracking number, when staff have not entered a shipment by hand.
     *
     * @param mixed $shipment
     * @param mixed $order
     * @return mixed
     */
    public static function shipment($shipment, $order)
    {
        if (! is_array($shipment) || ! $order instanceof \WC_Order || ($shipment['tracking'] ?? '') !== '') {
            return $shipment;
        }
        foreach (self::carriers() as $carrier) {
            if ($carrier->ownsOrder($order) && $carrier->tracking($order) !== '') {
                $shipment['carrier']  = $carrier->name();
                $shipment['tracking'] = $carrier->tracking($order);
                break;
            }
        }

        return $shipment;
    }

    /**
     * @param mixed $sections
     * @return mixed
     */
    public static function section($sections)
    {
        if (is_array($sections)) {
            $sections['mizzey_carrier_statuses'] = __('Carrier statuses', 'mizzey-site');
        }

        return $sections;
    }

    private static function onSection(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings section is shown.
        return isset($_GET['section']) && sanitize_key(wp_unslash((string) $_GET['section'])) === 'mizzey_carrier_statuses';
    }

    /** The mapping, visible and editable in the administration (SHIP-14). */
    public static function settings(): void
    {
        if (! self::onSection()) {
            return;
        }
        $map  = self::map();
        $seen = get_option(self::SEEN, []);
        $seen = is_array($seen) ? $seen : [];
        $codes = [];
        foreach ($seen as $row) {
            $codes[(string) $row['code']] = $row;
        }
        foreach ([...array_keys(self::DEFAULT_MAP), ...self::DEFAULT_REVIEW, ...array_keys($map)] as $code) {
            $codes[(string) $code] = $codes[(string) $code] ?? ['carrier' => 'Bosta', 'code' => (string) $code, 'label' => '', 'last' => 0];
        }
        ksort($codes, SORT_NATURAL);
        wp_nonce_field(self::NONCE, self::NONCE . '_nonce');
        printf('<h2>%s</h2><p>%s</p>', esc_html__('Carrier statuses', 'mizzey-site'), esc_html__('How each status code the carrier sends moves an order. A code with no mapping never moves an order: the order is marked for review. Returned to origin is its own state and is never taken as delivered.', 'mizzey-site'));
        if (self::saved() === null) {
            printf('<p>%s</p>', esc_html__('These are the starting values from Bosta\'s published status codes. Saving this page keeps the table as you set it. Until then, code 46 (returned to business) always needs review: Bosta sends it for an exchange, a customer return pickup and a returned parcel alike.', 'mizzey-site'));
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__('Carrier', 'mizzey-site') . '</th><th>' . esc_html__('Code', 'mizzey-site') . '</th><th>' . esc_html__('Carrier description', 'mizzey-site') . '</th><th>' . esc_html__('Maps to', 'mizzey-site') . '</th></tr></thead><tbody>';
        $labels = self::labels();
        foreach ($codes as $code => $row) {
            echo '<tr><td>' . esc_html((string) $row['carrier']) . '</td><td>' . esc_html((string) $code) . '</td><td>' . esc_html((string) $row['label']) . '</td><td>';
            printf('<select name="mizzey_carrier_map[%s]"><option value="">%s</option>', esc_attr((string) $code), esc_html__('Needs review (no mapping)', 'mizzey-site'));
            foreach ($labels as $state => $label) {
                printf('<option value="%s"%s>%s</option>', esc_attr($state), selected($map[(string) $code] ?? '', $state, false), esc_html($label));
            }
            echo '</select></td></tr>';
        }
        echo '</tbody></table>';
        printf('<p><label>%s <input type="text" name="mizzey_carrier_new_code" pattern="\d{1,4}" size="6" /></label></p>', esc_html__('Add a code from the carrier\'s legend:', 'mizzey-site'));
    }

    /** @return array<string,string> */
    public static function labels(): array
    {
        return [
            'in-transit'       => __('In transit (Shipped)', 'mizzey-site'),
            'out-for-delivery' => __('Out for delivery', 'mizzey-site'),
            'delivered'        => __('Delivered (COD: collected)', 'mizzey-site'),
            'returned'         => __('Delivery failed / returned to origin', 'mizzey-site'),
            'informational'    => __('Informational: no change', 'mizzey-site'),
        ];
    }

    public static function save(): void
    {
        $nonce = isset($_POST[self::NONCE . '_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST[self::NONCE . '_nonce'])) : '';
        if (! self::onSection() || $nonce === '' || ! wp_verify_nonce($nonce, self::NONCE) || ! current_user_can('manage_woocommerce')) {
            return;
        }
        $posted = isset($_POST['mizzey_carrier_map']) && is_array($_POST['mizzey_carrier_map']) ? wp_unslash($_POST['mizzey_carrier_map']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked below.
        $map    = [];
        foreach ((array) $posted as $code => $state) {
            $code  = (string) $code;
            $state = sanitize_key((string) $state);
            if (preg_match('/^\d{1,4}$/', $code) === 1 && array_key_exists($state, self::STATES)) {
                $map[$code] = $state;
            }
        }
        $new = isset($_POST['mizzey_carrier_new_code']) ? sanitize_text_field(wp_unslash((string) $_POST['mizzey_carrier_new_code'])) : '';
        if (preg_match('/^\d{1,4}$/', $new) === 1) {
            $seen = get_option(self::SEEN, []);
            $seen = is_array($seen) ? $seen : [];
            $key        = (new BostaCarrier())->id() . ':' . $new;
            $seen[$key] = $seen[$key] ?? ['carrier' => 'Bosta', 'code' => $new, 'label' => '', 'last' => 0];
            update_option(self::SEEN, $seen, false);
        }
        update_option(self::MAP, $map, false);
        self::recheck();
    }

    /** Orders waiting in review are looked at again once the table changes. */
    public static function recheck(): void
    {
        $ids = wc_get_orders(['limit' => 5000, 'return' => 'ids', 'type' => 'shop_order', 'meta_query' => [['key' => self::REVIEW, 'compare' => 'EXISTS']]]); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        foreach ((array) $ids as $id) {
            $order = wc_get_order((int) $id);
            if ($order instanceof \WC_Order) {
                self::apply($order);
            }
        }
    }

    /**
     * Staff mark the carrier status reviewed, before the order screen's status change is checked.
     *
     * @param mixed $orderId
     */
    public static function reviewed($orderId): void
    {
        $nonce = isset($_POST[self::CLEAR . '_nonce']) ? sanitize_text_field(wp_unslash((string) $_POST[self::CLEAR . '_nonce'])) : '';
        if (empty($_POST[self::CLEAR]) || $nonce === '' || ! wp_verify_nonce($nonce, self::CLEAR) || ! current_user_can('edit_shop_orders')) {
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (! $order instanceof \WC_Order || (string) $order->get_meta(self::REVIEW) === '') {
            return;
        }
        $order->delete_meta_data(self::REVIEW);
        $order->save_meta_data();
        $user = wp_get_current_user();
        $order->add_order_note(sprintf(__('Carrier status marked reviewed by %s.', 'mizzey-site'), $user->exists() ? $user->user_login : '-'), 0, false);
    }

    /** @param mixed $order */
    public static function orderPanel($order): void
    {
        if (! $order instanceof \WC_Order) {
            return;
        }
        $review = (string) $order->get_meta(self::REVIEW);
        if ($review !== '') {
            wp_nonce_field(self::CLEAR, self::CLEAR . '_nonce');
            printf(
                '<p class="form-field form-field-wide"><strong>%s</strong> %s</p><p class="form-field form-field-wide"><label><input type="checkbox" name="%s" value="1" /> %s</label></p>',
                esc_html__('Carrier status needs review:', 'mizzey-site'),
                esc_html($review),
                esc_attr(self::CLEAR),
                esc_html__('Reviewed: I checked the parcel with the carrier', 'mizzey-site')
            );
        }
    }
}
