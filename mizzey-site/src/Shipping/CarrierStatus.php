<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Shipping;

use MizzeySite\Emails\Shipped;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Orders\TransitionGuard;

defined('ABSPATH') || exit;

/**
 * The explicit carrier-status-to-order-status mapping (SHIP-13, SHIP-14, SHIP-17; ADR-0002 minimum, D-20 C9).
 *
 * - **The mapping** is a table staff keep in WooCommerce, Settings, Shipping, Carrier statuses: each carrier code to
 *   one Mizzey state. Every code the carrier has sent is listed there, mapped or not. A code with no mapping, or one
 *   whose move the order status model refuses, leaves the order where it is, puts it in "needs review" on the order
 *   and in the list, and notes why: it is never taken as delivered.
 * - **The default** (I-08, D-47): until staff save the table, Bosta's published state codes are mapped by `DEFAULT_MAP`.
 *   Exceptions, cancellations, losses, holds and returns (`DEFAULT_REVIEW`) have no default: staff look at each. Once
 *   staff save the table, their table wins entirely.
 * - **A review** stays until staff clear it, or until every code in it is mapped; a second code adds to it. Codes that
 *   arrive meanwhile do not clear it, and a delivery is never lost behind it: a delivery after a failed attempt (47)
 *   answers it, and behind any other review it is held, then applied when staff mark the order reviewed. The table
 *   never closes a review where a delivery waits and one of the codes now means returned: staff decide that one.
 * - **Returned to origin** is its own state: the order moves to Delivery Failed / Returned to Origin (specs/010).
 * - **Repeats** change nothing: a code is applied once per order. Only a code whose review staff cleared opens a new
 *   review when the carrier reports it again (a second failed attempt), never when the order is merely saved or the
 *   table changes.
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
    /** The codes in the review, each with what it mapped to when it entered: "47=,46=returned". */
    public const REVIEW_CODES = '_mizzey_carrier_review_codes';
    /** The delivery that waits for the review: "code|when|label". */
    public const HELD     = '_mizzey_carrier_held';
    /** The carrier reported the parcel delivered, applied or not; it stays. A cash order with it may have been paid for. */
    public const DELIVERED = '_mizzey_carrier_reported_delivered';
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
        '40' => 'informational', '41' => 'out-for-delivery', '45' => 'delivered',
    ];

    /**
     * Bosta's other codes, listed on the screen with no default so staff can map them: each needs a look. Returned to
     * business (46) is among them: Bosta lists it for an exchange, a customer return pickup and a returning parcel
     * (RTO), and its plugin keeps no delivery type, so the store cannot tell a failed delivery from an expected return.
     * Returned to stock (60) ends the parcel's journey without a delivery.
     */
    public const DEFAULT_REVIEW = ['46', '47', '48', '49', '60', '100', '101', '102', '103', '104', '105'];

    public const REACHED = '_mizzey_carrier_rank';
    public const CLEAR   = 'mizzey_carrier_reviewed';

    /** Bosta's failed delivery attempt: the one review a later delivery answers. */
    private const FAILED_ATTEMPT = '47';

    /** How far along the delivery an order is by its status, whoever set it. */
    private const STATUS_RANK = [
        StatusModel::SHIPPED => 1, StatusModel::OUT_FOR_DELIVERY => 2,
        'completed' => 3, StatusModel::COD_COLLECTED => 3, StatusModel::DELIVERY_FAILED => 3,
    ];

    private static bool $applying = false;

    /** The order the carrier's own request is reporting on, while that request runs. */
    private static int $reported = 0;

    /** @return list<Carrier> */
    public static function carriers(): array
    {
        $carriers = apply_filters('mizzey_carriers', [new BostaCarrier()]);

        return array_values(array_filter((array) $carriers, static fn ($c): bool => $c instanceof Carrier));
    }

    public static function register(): void
    {
        add_action('woocommerce_after_order_object_save', [self::class, 'apply'], 20, 1);
        add_filter('rest_request_before_callbacks', [self::class, 'reporting'], 10, 3);
        add_filter('rest_request_after_callbacks', [self::class, 'reported'], 10, 1);
        add_filter('mizzey_order_shipment', [self::class, 'shipment'], 10, 2);
        add_filter('woocommerce_get_sections_shipping', [self::class, 'section']);
        add_action('woocommerce_settings_shipping', [self::class, 'settings']);
        add_action('woocommerce_settings_save_shipping', [self::class, 'save']);
        add_action('woocommerce_admin_order_data_after_shipping_address', [self::class, 'orderPanel'], 30, 1);
        add_action('woocommerce_process_shop_order_meta', [self::class, 'reviewed'], 0, 1);
        add_filter('is_protected_meta', [self::class, 'protectedMeta'], 10, 2);
    }

    /** What the carrier writes on the order is not typed over in the order screen's Custom Fields box. */
    public static function protectedMeta(bool $protected, string $key): bool
    {
        return $protected || in_array($key, [BostaCarrier::CODE, BostaCarrier::LABEL, BostaCarrier::DELIVERED], true);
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
            self::$applying = true;
            try {
                self::sync($order, $carrier, $status);
            } finally {
                self::$applying = false;
            }
            return;
        }
    }

    /**
     * The carrier's own request about an order starts: a code it repeats is a new report. A plain save is not.
     *
     * @param mixed $response
     * @param mixed $handler
     * @param mixed $request
     * @return mixed
     */
    public static function reporting($response, $handler, $request)
    {
        self::$reported = 0;
        if ($request instanceof \WP_REST_Request) {
            foreach (self::carriers() as $carrier) {
                self::$reported = self::$reported ?: $carrier->reportedOrder($request);
            }
        }

        return $response;
    }

    /**
     * @param mixed $response
     * @return mixed
     */
    public static function reported($response)
    {
        self::$reported = 0;

        return $response;
    }

    /** @param array{code:string,label:string,at:int} $status */
    private static function sync(\WC_Order $order, Carrier $carrier, array $status): void
    {
        $codes = self::codes($order);
        if (self::allMapped($codes) && ! self::returnedOverDelivery($order, $codes)) {
            self::replay($order, $carrier, $status, $codes);
            $codes = self::codes($order);
        }
        $key      = $carrier->id() . ':' . $status['code'];
        $applied  = (string) $order->get_meta(self::APPLIED);
        $inReview = str_starts_with($applied, $key . '|review|');
        if ($applied === $key || ($inReview && isset($codes[$status['code']]))) {
            return; // Applied once, or waiting in the open review.
        }
        if ($inReview && self::$reported !== $order->get_id()) {
            return; // Staff cleared its review: only the carrier reporting it again opens another.
        }
        $held = self::held($order);
        if ($codes !== [] && $held !== null && $held['code'] === $status['code'] && self::stateFor($status['code']) === 'delivered') {
            return; // Held already.
        }
        self::remember($carrier, $status);
        self::move($order, $carrier, $status);
    }

    /**
     * The codes in the open review, each with what it mapped to when it entered ([] while there is no review). A review
     * with no list takes its code from the applied mark, or "?" when another code was applied since.
     *
     * @return array<int|string,string>
     */
    private static function codes(\WC_Order $order): array
    {
        if ((string) $order->get_meta(self::REVIEW) === '') {
            return [];
        }
        $codes = [];
        foreach (array_filter(explode(',', (string) $order->get_meta(self::REVIEW_CODES))) as $pair) {
            [$code, $state] = array_pad(explode('=', $pair, 2), 2, '');
            $codes[$code]   = $state;
        }
        if ($codes === []) {
            $known = preg_match('/^[^:]+:(\d+)\|review\|(.*)$/', (string) $order->get_meta(self::APPLIED), $m) === 1;
            $codes = $known ? [$m[1] => $m[2]] : ['?' => ''];
            self::writeCodes($order, $codes);
        }

        return $codes;
    }

    /** @param array<int|string,string> $codes */
    private static function writeCodes(\WC_Order $order, array $codes): void
    {
        $pairs = array_map(static fn ($code, string $state): string => $code . '=' . $state, array_keys($codes), $codes);
        $order->update_meta_data(self::REVIEW_CODES, implode(',', $pairs));
    }

    /**
     * Whether the table answers the whole review: every code in it is mapped, at least one of them since it entered.
     *
     * @param array<int|string,string> $codes
     */
    private static function allMapped(array $codes): bool
    {
        $changed = false;
        foreach ($codes as $code => $state) {
            $now = self::stateFor((string) $code);
            if ($now === null) {
                return false;
            }
            $changed = $changed || $now !== $state;
        }

        return $changed;
    }

    /**
     * Whether the table would fail an order the carrier has since delivered: a delivery waits behind the review, or in
     * it, and one of the codes now maps to returned.
     *
     * @param array<int|string,string> $codes
     */
    private static function returnedOverDelivery(\WC_Order $order, array $codes): bool
    {
        $states = array_map(static fn ($code): ?string => self::stateFor((string) $code), array_keys($codes));

        return in_array('returned', $states, true) && (self::held($order) !== null || in_array('delivered', $states, true));
    }

    /**
     * The review closes by the table: each of its codes is applied in the order it came, then a delivery held behind it.
     *
     * @param array{code:string,label:string,at:int} $status
     * @param array<int|string,string> $codes
     */
    private static function replay(\WC_Order $order, Carrier $carrier, array $status, array $codes): void
    {
        $order->delete_meta_data(self::REVIEW);
        $order->delete_meta_data(self::REVIEW_CODES);
        $seen = get_option(self::SEEN, []);
        foreach (array_keys($codes) as $code) {
            $label = is_array($seen) ? (string) ($seen[$carrier->id() . ':' . $code]['label'] ?? '') : '';
            self::move($order, $carrier, ['code' => (string) $code, 'label' => $label, 'at' => $status['at']]);
        }
        $held = self::held($order);
        if ($held !== null) {
            $order->delete_meta_data(self::HELD);
            self::move($order, $carrier, $held);
        }
    }

    /** @return array{code:string,label:string,at:int}|null */
    private static function held(\WC_Order $order): ?array
    {
        $parts = explode('|', (string) $order->get_meta(self::HELD), 3);

        return count($parts) === 3 ? ['code' => $parts[0], 'at' => (int) $parts[1], 'label' => $parts[2]] : null;
    }

    /** The code is dealt with. One applied from a review or held does not hide the newer code the order carries now. */
    private static function mark(\WC_Order $order, Carrier $carrier, string $code, string $mark): void
    {
        $now = $carrier->status($order);
        if ($now !== null && $now['code'] === $code) {
            $order->update_meta_data(self::APPLIED, $mark);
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

    /** @param array{code:string,label:string,at:int} $status */
    private static function move(\WC_Order $order, Carrier $carrier, array $status): void
    {
        $code  = $status['code'];
        $key   = $carrier->id() . ':' . $code;
        $codes = self::codes($order);
        $state = self::stateFor($code);
        $label = $status['label'] !== '' ? $status['label'] : '-';
        $from  = (string) $order->get_status();
        if ($state === null) {
            self::mark($order, $carrier, $code, self::reviewMark($key, $status));
            $why = isset(self::DEFAULT_MAP[$code]) || in_array($code, self::DEFAULT_REVIEW, true)
                ? __('%1$s sent status code %2$s (%3$s), which staff look at. The order was not moved: check the parcel with %1$s, mark this reviewed, then set the order status by hand.', 'mizzey-site')
                : __('%1$s sent status code %2$s (%3$s), which has no mapping yet. The order was not moved: map the code in WooCommerce, Settings, Shipping, Carrier statuses.', 'mizzey-site');
            self::review($order, $codes, $status, sprintf($why, $carrier->name(), $code, $label));
            return;
        }
        if ($state === 'delivered') {
            $order->update_meta_data(self::DELIVERED, '1'); // Saved with whatever this report leads to.
        }
        $target = self::STATES[$state];
        $cash   = $state === 'delivered' && StatusModel::isCash($order);
        if ($cash) {
            $target = StatusModel::COD_COLLECTED; // Delivered cash is collected, not yet in hand (SHIP-16).
        }
        $there = $target === null || $from === $target || ($state === 'delivered' && in_array($from, StatusModel::DELIVERED, true));
        $able  = $there || StatusModel::allowed($from, (string) $target);
        // A delivery while a review is open: it answers a failed attempt, and waits for staff behind anything else.
        $answers = $state === 'delivered' && $codes !== [] && array_map('strval', array_keys($codes)) === [self::FAILED_ATTEMPT];
        if ($state === 'delivered' && $codes !== [] && ! $answers) {
            self::hold($order, $carrier, $status);
            return;
        }
        if ($state === 'returned' && self::held($order) !== null) {
            self::mark($order, $carrier, $code, self::reviewMark($key, $status));
            self::review($order, $codes, $status, sprintf(__('%1$s sent status code %2$s (%3$s) after a delivery that waits for this review. The order was not moved: check the parcel with %1$s.', 'mizzey-site'), $carrier->name(), $code, $label));
            return;
        }
        $rank = self::RANK[$state] ?? 0;
        if ($rank > 0 && $rank < max((int) $order->get_meta(self::REACHED), self::STATUS_RANK[$from] ?? 0)) {
            self::mark($order, $carrier, $code, $key);
            $order->save();
            $order->add_order_note(sprintf(__('%1$s status %2$s (%3$s) is older than what the order already reached: not applied.', 'mizzey-site'), $carrier->name(), $code, $label), 0, false);
            return;
        }
        if (! $able) {
            self::mark($order, $carrier, $code, self::reviewMark($key, $status));
            self::review($order, $codes, $status, sprintf(__('%1$s sent status code %2$s (%3$s), mapped to %4$s, but an order in %5$s cannot move there. The order was not moved: set the order status by hand once the order allows it.', 'mizzey-site'), $carrier->name(), $code, $label, $state, wc_get_order_status_name($from)));
            return;
        }
        // What this step writes besides the status, put back if the store refuses the move.
        $written = [self::REVIEW, self::REVIEW_CODES, self::REACHED, CodReconciliation::COLLECTED, CodReconciliation::COLLECTED_AT];
        $before  = array_combine($written, array_map(static fn (string $k): string => (string) $order->get_meta($k), $written));
        self::mark($order, $carrier, $code, $key);
        if ($answers) {
            $order->delete_meta_data(self::REVIEW);
            $order->delete_meta_data(self::REVIEW_CODES);
        }
        if ($there) {
            $order->save();
            $order->add_order_note(sprintf(__('%1$s status %2$s (%3$s): %4$s.', 'mizzey-site'), $carrier->name(), $code, $label, $state), 0, false);
        } else {
            if ($cash) {
                CodReconciliation::collected($order, $status['at']);
            }
            $order->update_meta_data(self::REACHED, (string) $rank);
            // One save: the cash is never recorded on an order that was not moved with it.
            $order->update_status((string) $target, sprintf(__('%1$s status %2$s (%3$s).', 'mizzey-site'), $carrier->name(), $code, $label));
            $stored = wc_get_order($order->get_id());
            $now    = $stored instanceof \WC_Order ? (string) $stored->get_status() : $from;
            if ($now !== $target) {
                foreach ($before as $meta => $value) {
                    $value === '' ? $order->delete_meta_data($meta) : $order->update_meta_data($meta, $value);
                }
                self::mark($order, $carrier, $code, self::reviewMark($key, $status));
                self::review($order, $codes, $status, sprintf(__('%1$s sent status code %2$s (%3$s), mapped to %4$s, but the store refused the move: the order\'s notes say why. The order was not moved.', 'mizzey-site'), $carrier->name(), $code, $label, $state));
                return;
            }
        }
        if ($answers) {
            $order->add_order_note(__('The delivery attempt that needed review was followed by a delivery.', 'mizzey-site'), 0, false);
        }
    }

    /**
     * A code staff look at: its text and its code join the review that is open, or open one.
     *
     * @param array<int|string,string> $codes The codes in the review so far.
     * @param array{code:string,label:string,at:int} $status
     */
    private static function review(\WC_Order $order, array $codes, array $status, string $why): void
    {
        if (! isset($codes[$status['code']])) {
            $open = $codes === [] ? '' : (string) $order->get_meta(self::REVIEW) . "\n";
            $order->update_meta_data(self::REVIEW, $open . $why);
            self::writeCodes($order, $codes + [$status['code'] => self::stateFor($status['code']) ?? '']);
        }
        $order->save();
        $order->add_order_note($why, 0, false);
        self::log($order, $why);
    }

    /**
     * A delivery behind a review: kept with it and named in it. Nothing is collected, reached or applied yet.
     *
     * @param array{code:string,label:string,at:int} $status
     */
    private static function hold(\WC_Order $order, Carrier $carrier, array $status): void
    {
        $line   = sprintf(__('%1$s has since reported %2$s, %3$s. It applies when you mark this reviewed.', 'mizzey-site'), $carrier->name(), $status['code'], $status['label'] !== '' ? $status['label'] : '-');
        $review = (string) $order->get_meta(self::REVIEW);
        $order->update_meta_data(self::HELD, $status['code'] . '|' . $status['at'] . '|' . $status['label']);
        if (! str_contains($review, $line)) {
            $order->update_meta_data(self::REVIEW, $review . "\n" . $line);
        }
        $order->save();
        $order->add_order_note($line, 0, false);
        self::log($order, $line);
    }

    /**
     * A carrier status the store could not apply is logged for operations. A warning, not an error: a code with no
     * mapping (an exception, a cancellation, a loss) lands here by design, and staff see each in review.
     */
    private static function log(\WC_Order $order, string $why): void
    {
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
            printf('<p>%s</p>', esc_html__('These are the starting values from Bosta\'s published status codes. Saving this page keeps the table as you set it. The codes shown as "Needs review" are left to staff on purpose: failed attempts (47), returns (46, 60), cancellations, losses and holds. Bosta sends 46 for an exchange, a customer return pickup and a returned parcel alike.', 'mizzey-site'));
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
     * Staff mark the carrier status reviewed, before the order screen's status change is checked. A delivery held behind
     * the review applies now; the form's status then follows it, since WooCommerce saves the posted one after this. A
     * status staff chose on the same form that a delivery cannot follow (Delivery Failed) stands instead; when the
     * order screen is about to refuse that status, nothing is settled and the review waits with its delivery.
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
        $held   = self::held($order);
        $from   = (string) $order->get_status();
        $chosen = $held === null ? null : self::chosenOver($order, $from);
        if ($chosen !== null && TransitionGuard::check($order, $from, $chosen, TransitionGuard::postedReason(), true) !== null) {
            return; // TransitionGuard::screen() refuses it next and says why.
        }
        $order->delete_meta_data(self::REVIEW);
        $order->delete_meta_data(self::REVIEW_CODES);
        $order->delete_meta_data(self::HELD);
        // WooCommerce saves the whole order after a meta change: apply() must not take the held delivery there, before
        // release() applies it and the form's status follows it.
        self::$applying = true;
        try {
            $order->save_meta_data();
        } finally {
            self::$applying = false;
        }
        $user = wp_get_current_user();
        $order->add_order_note(sprintf(__('Carrier status marked reviewed by %s.', 'mizzey-site'), $user->exists() ? $user->user_login : '-'), 0, false);
        foreach ($held === null ? [] : self::carriers() as $carrier) {
            if ($carrier->ownsOrder($order)) {
                self::release($order, $carrier, $held, $chosen);
                return;
            }
        }
    }

    /** The status staff chose on this save when a delivery cannot follow it, or null when the delivery goes ahead. */
    private static function chosenOver(\WC_Order $order, string $from): ?string
    {
        $chosen = TransitionGuard::postedStatus() ?? $from;
        $target = StatusModel::isCash($order) ? StatusModel::COD_COLLECTED : 'completed';

        return $chosen === $from || in_array($chosen, StatusModel::DELIVERED, true) || StatusModel::allowed($chosen, $target) ? null : $chosen;
    }

    /**
     * @param array{code:string,label:string,at:int} $held
     * @param string|null                            $chosen The status staff chose instead of the delivery.
     */
    private static function release(\WC_Order $order, Carrier $carrier, array $held, ?string $chosen): void
    {
        $from = (string) $order->get_status();
        self::$applying = true;
        try {
            if ($chosen !== null) {
                self::mark($order, $carrier, $held['code'], $carrier->id() . ':' . $held['code']);
                $order->save_meta_data();
                $order->add_order_note(sprintf(__('%1$s status %2$s (%3$s) was not applied: staff chose %4$s.', 'mizzey-site'), $carrier->name(), $held['code'], $held['label'] !== '' ? $held['label'] : '-', wc_get_order_status_name($chosen)), 0, false);
                return;
            }
            self::move($order, $carrier, $held);
        } finally {
            self::$applying = false;
        }
        $stored = wc_get_order($order->get_id());
        if ($stored instanceof \WC_Order && (string) $stored->get_status() !== $from) {
            $_POST['order_status'] = 'wc-' . $stored->get_status();
        }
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
                nl2br(esc_html($review)),
                esc_attr(self::CLEAR),
                esc_html__('Reviewed: I checked the parcel with the carrier', 'mizzey-site')
            );
        }
    }
}
