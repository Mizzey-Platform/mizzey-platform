<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Orders\RefundReference;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Reviews\ReviewInvitation;
use MizzeySite\Reviews\ReviewInvitationEmail;
use MizzeySite\Shipping\BostaCarrier;

defined('ABSPATH') || exit;

/**
 * The order update emails in the shared E1 layout, as the boards draw them: Payment failed (Emails-Main), payment being
 * confirmed (Email-Order-Other, frame 1.5), On its way and the tracking follow-up (Email-Shipped), Delivered with the
 * review ask (Email-Delivered) and the refund, partial or full (Email-Refund). The note staff write and the Order
 * details they send (Email-Order-Other) are read here too and drawn by OrderNote and OrderDetails.
 *
 * WooCommerce's own failed, on-hold, completed, refunded, note and invoice emails stay WooCommerce's (event, recipient, settings, one
 * send per event); only their templates are swapped for templates/emails/order-update.php, as OrderConfirmed does. The
 * store's Shipped email and review invitation draw their content here too, so no second mailer exists.
 *
 * facts() reads the order once; html() and plain() draw those facts, so the drawing needs no WooCommerce.
 *
 * Register ids: NOTF-03, NOTF-04, NOTF-06, NOTF-08, NOTF-11, NOTF-12. See specs/077-emails-invoice-as-drawn, slices 2 and 6.
 */
final class OrderUpdates
{
    /** WooCommerce's email id and the board it is drawn as. */
    public const KINDS = [
        'customer_failed_order'            => 'failed',
        'customer_on_hold_order'           => 'on-hold',
        'customer_completed_order'         => 'delivered',
        'customer_refunded_order'          => 'refunded',
        'customer_partially_refunded_order' => 'refunded',
        'customer_note'                    => 'note',
        'customer_invoice'                 => 'details',
    ];
    private const TEMPLATES = [
        'emails/customer-failed-order.php', 'emails/plain/customer-failed-order.php',
        'emails/customer-on-hold-order.php', 'emails/plain/customer-on-hold-order.php',
        'emails/customer-completed-order.php', 'emails/plain/customer-completed-order.php',
        'emails/customer-refunded-order.php', 'emails/plain/customer-refunded-order.php',
        'emails/customer-note.php', 'emails/plain/customer-note.php',
        'emails/customer-invoice.php', 'emails/plain/customer-invoice.php',
    ];

    /** When the Delivered email went for the order, so a status event sends it once (the completed email or the invitation). */
    public const DELIVERED_SENT = '_mizzey_delivered_emailed';

    /** The emails drawn as Delivered: WooCommerce's completed email and the store's invitation (cash collected). */
    /**
     * The store's own emails by their ids (ShippedEmail::ID, ReviewInvitationEmail::ID): those classes load only with
     * WooCommerce's emails, and naming their constants here would load them before WooCommerce on every request.
     */
    private const SHIPPED = 'mizzey_customer_shipped';
    private const REVIEW = 'mizzey_review_invitation';

    private const DELIVERED = ['customer_completed_order', self::REVIEW];

    /** @var array<int, list<array{name:string,url:string,image:string}>> The review links of an order, read once per request. */
    private static array $reviews = [];

    public static function register(): void
    {
        add_filter('wc_get_template', [self::class, 'template'], 20, 2);
        add_filter('woocommerce_mail_style_inline_callback', [self::class, 'inline'], 10, 3);
        add_filter('woocommerce_email_get_option', [self::class, 'option'], 10, 4);
        add_filter('woocommerce_transactional_emails_for_block_editor', [self::class, 'blockEditor']);
        add_filter('woocommerce_email_enabled_customer_completed_order', [self::class, 'completedOnce'], 20, 3);
        add_action('woocommerce_email_sent', [self::class, 'delivered'], 10, 3);
        // The Order details email has no switch in WooCommerce's settings and reads as off: staff send it, so it is on.
        add_filter('woocommerce_email_enabled_customer_invoice', '__return_true', 20);
    }

    /**
     * Whether the Delivered email goes now: a status event sends it once per order, whichever of the completed email
     * and the cash-collected invitation comes first; staff resending it from the order actions always sends.
     */
    public static function deliveredGoes(bool $staffResend, string $deliveredAt): bool
    {
        return $staffResend || '' === $deliveredAt;
    }

    /**
     * Whether the invitation path sends the Delivered email. Cash collected always sends it: it is the order's
     * Delivered email, transactional, whether the review invitation is on or not. A completed order sends it here only
     * while WooCommerce's completed email is off and the review invitation is on.
     */
    public static function invitationPathSends(string $status, bool $completedEmailOn, bool $invitationOn = true): bool
    {
        return 'completed' !== $status || (! $completedEmailOn && $invitationOn);
    }

    /**
     * The completed email of a status change is left out when the order already had its Delivered email (cash
     * collected first). Anything else that sends it, such as staff resending it from the order, is a resend.
     *
     * @param mixed $enabled
     * @param mixed $order
     * @return mixed
     */
    public static function completedOnce($enabled, $order = null, $email = null)
    {
        if (! $enabled || ! $order instanceof \WC_Order) {
            return $enabled;
        }

        return self::deliveredGoes(! doing_action('woocommerce_order_status_completed_notification'), (string) $order->get_meta(self::DELIVERED_SENT));
    }

    /**
     * Marks the order once its Delivered email has gone, and only then: the Delivered mark, and the invited mark when
     * the email carried the review ask. Only the order's meta is saved, not the whole order.
     *
     * @param mixed $sent
     * @param mixed $id
     * @param mixed $email
     */
    public static function delivered($sent, $id = '', $email = null): void
    {
        if (! in_array($id, self::DELIVERED, true) || ! $email instanceof \WC_Email || ! $email->object instanceof \WC_Order) {
            return;
        }
        $order  = $email->object;
        $asked  = [] !== (self::$reviews[$order->get_id()] ?? []);
        unset(self::$reviews[$order->get_id()]);
        if (! $sent) {
            return;
        }
        $order->update_meta_data(self::DELIVERED_SENT, (string) time());
        if ($asked) {
            $order->update_meta_data(ReviewInvitation::SENT, (string) time());
        }
        $order->save_meta_data();
    }

    /** The day an order was delivered: when it first entered COD Collected or Completed, never a later day such as the remittance. */
    public static function deliveredTime(\WC_Order $order): int
    {
        $at = StatusModel::deliveredAt($order);
        if (null !== $at) {
            return $at;
        }
        $done = $order->get_date_completed();

        return $done ? $done->getTimestamp() : time();
    }

    /** True for an email this class draws: WooCommerce's emails above and the store's Shipped and review emails. */
    public static function ours($email): bool
    {
        return $email instanceof \WC_Email && (isset(self::KINDS[$email->id]) || in_array($email->id, [self::SHIPPED, self::REVIEW], true));
    }

    /**
     * @param mixed $ids
     * @return mixed
     */
    public static function blockEditor($ids)
    {
        return is_array($ids) ? array_values(array_filter($ids, static fn ($id): bool => ! isset(self::KINDS[$id]))) : $ids;
    }

    public static function template(string $located, string $name): string
    {
        return in_array($name, self::TEMPLATES, true) ? dirname(__DIR__, 2) . '/templates/emails/order-update.php' : $located;
    }

    /**
     * @param mixed $callback
     * @return mixed
     */
    public static function inline($callback, $content = '', $email = null)
    {
        return self::ours($email) ? static fn (string $html): string => $html : $callback;
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    public static function option($value, $email = null, $unused = null, $key = '')
    {
        return 'email_type' === $key && 'html' === $value && self::ours($email) ? 'multipart' : $value;
    }

    /** The email for an order in the order's language; $kind as in KINDS, or 'shipped' and 'tracking'. */
    public static function render(\WC_Order $order, string $kind, bool $plain, bool $partial = false, bool $invite = true, ?\WC_Order_Refund $refund = null, string $note = ''): string
    {
        return OrderLanguage::during($order, static function () use ($order, $kind, $plain, $partial, $invite, $refund, $note): string {
            $facts = self::facts($order, $kind, $partial, $invite, $refund, $note);

            return $plain ? self::plain($facts) : self::html($facts);
        });
    }

    /**
     * What the update says about an order, read in the language of the moment.
     *
     * @return array<string, mixed>
     */
    public static function facts(\WC_Order $order, string $kind, bool $partial = false, bool $invite = true, ?\WC_Order_Refund $refund = null, string $note = ''): array
    {
        $f         = OrderConfirmed::facts($order);
        $f['kind'] = $kind;
        $format    = _x('j F Y', 'order email date format, PHP date letters', 'mizzey-site');
        switch ($kind) {
            case 'failed':
                $f['pay']        = $order->needs_payment() ? (string) $order->get_checkout_payment_url() : '';
                // Another way to pay on this order's pay page: a method the pay form offers, other than the one that failed.
                $f['other_ways'] = '' !== $f['pay'] && CheckoutPayment::another((string) $order->get_payment_method());
                break;
            case 'on-hold':
                $f['payment'] = (float) $order->get_total() <= 0 ? 'other' : 'waiting';
                break;
            case 'shipped':
            case 'tracking':
                $shipment         = Shipped::shipment($order);
                $f['carrier']     = $shipment['carrier'];
                $f['tracking']    = $shipment['tracking'];
                // The tracking page is a carrier's https page; any other address is left out of both parts.
                $f['carrier_url'] = str_starts_with(strtolower($shipment['url']), 'https://') ? $shipment['url'] : '';
                break;
            case 'delivered':
                $f['delivered_date'] = (string) wp_date($format, self::deliveredTime($order));
                $f['reviews']        = $invite ? self::reviews($order) : [];
                break;
            case 'note':
                $f['note'] = $note;
                break;
            case 'details':
                $f = self::detailsPayment($order, $f);
                break;
            case 'refunded':
                $f = self::refundFacts($order, $f, $partial, $refund);
                break;
        }

        return $f;
    }

    /**
     * What Order details says of the payment (slice 6, S6-3): a refund is shown in the summary as the refund email shows
     * it, collected cash reads as the Delivered email says it, and an order that is cancelled or has nothing left to pay
     * names its method only. Nothing asks for money that is not owed.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function detailsPayment(\WC_Order $order, array $f): array
    {
        $left = (float) $order->get_total() - (float) $order->get_total_refunded();
        $over = in_array($order->get_status(), ['cancelled', 'refunded'], true) || $left <= 0;
        if ([] !== $order->get_refunds()) {
            $f = self::refundFacts($order, $f, $left > 0, null);
            // Net paid is told only of money known to have been paid.
            $f['net'] = in_array($f['payment'], ['cod', 'paid'], true) ? $f['net'] : null;
            // An order that is over asks for nothing on delivery either.
            $f['owed'] = $over ? null : $f['owed'];
        }
        $f['pay'] = ! $over && $order->needs_payment() ? (string) $order->get_checkout_payment_url() : '';
        if ('' !== $f['pay']) {
            $f['payment'] = 'unpaid';
        } elseif ('cod' === $f['payment'] && null !== self::collectedAt($order) && $left > 0) {
            $f['method_title'] = self::payText($f);
            $f['payment']      = 'other';
        } elseif ($over && ('paid' !== $f['payment'] || $left <= 0)) {
            $f['payment'] = 'other';
        }

        return $f;
    }

    /**
     * The refunds of an order and what they leave.
     *
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function refundFacts(\WC_Order $order, array $f, bool $partial, ?\WC_Order_Refund $refund): array
    {
        $format  = _x('j F Y', 'order email date format, PHP date letters', 'mizzey-site');
        $refunds = array_reverse($order->get_refunds());
        // The refund WooCommerce sends this email for; the newest one when it names none (a resend).
        $last    = $refund ?? end($refunds);
        // A cash order refunded before its cash was collected paid nothing: no Net paid is claimed, and the
        // email says the order was cancelled or lowered, never that money was returned (slice 2 follow-up).
        // Once collected, an amount taken off before collection is still not a refund: its row says Taken
        // off and it is left out of what the lead says was refunded.
        $cash           = 'cod' === $f['payment'];
        $collected      = $cash ? self::collectedAt($order) : null;
        $f['unpaid']    = $cash && null === $collected;
        $f['partial']   = $partial;
        $f['refunds']   = array_map(static function (\WC_Order_Refund $refund) use ($format, $collected): array {
            $date = $refund->get_date_created();
            $row  = ['date' => $date ? (string) date_i18n($format, $date->getOffsetTimestamp()) : '', 'amount' => (float) $refund->get_amount()];

            return null !== $collected && $date && $date->getTimestamp() < $collected ? $row + ['taken' => true] : $row;
        }, $refunds);
        $taken          = array_sum(array_map(static fn (array $row): float => empty($row['taken']) ? 0.0 : $row['amount'], $f['refunds']));
        $f['refunded']  = $partial && $last instanceof \WC_Order_Refund ? (float) $last->get_amount() : max(0.0, (float) $order->get_total_refunded() - $taken);
        $f['owed']      = max(0.0, (float) $order->get_total() - (float) $order->get_total_refunded());
        $f['net']       = $f['unpaid'] ? null : (float) $order->get_total() - (float) $order->get_total_refunded();
        $f['reference'] = $last instanceof \WC_Order_Refund ? (string) RefundReference::of($last)['reference'] : '';

        return $f;
    }

    /**
     * The products to review, once per order: only while the review invitation email is on, the customer allows it and
     * it was not sent before. Drawing marks nothing; delivered() marks the order once the email has gone.
     *
     * @return list<array{name:string,url:string,image:string}>
     */
    public static function reviews(\WC_Order $order): array
    {
        $id = $order->get_id();
        if (isset(self::$reviews[$id])) {
            return self::$reviews[$id];
        }
        if (! self::invitationOn() || '' !== (string) $order->get_meta(ReviewInvitation::SENT) || false === apply_filters('mizzey_review_invitation_allowed', true, $order)) {
            return self::$reviews[$id] = [];
        }

        return self::$reviews[$id] = array_map(static fn (array $link): array => ['name' => (string) $link[0], 'url' => (string) $link[1], 'image' => (string) ($link[2] ?? '')], ReviewInvitationEmail::links($order));
    }

    /** Whether staff have the review invitation email on (WooCommerce, Settings, Emails). */
    public static function invitationOn(): bool
    {
        $email = function_exists('WC') ? (WC()->mailer()->get_emails()['MizzeySite_Review_Invitation'] ?? null) : null;

        return $email instanceof \WC_Email && $email->is_enabled();
    }

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $l     = (string) $f['language'];
        $first = (string) ($f['first_name'] ?? '');
        $view  = (string) ($f['view'] ?? '');
        switch ((string) $f['kind']) {
            case 'failed':
                $title = __('Your payment did not go through.', 'mizzey-site');
                $pay   = (string) ($f['pay'] ?? '');
                $body  = Layout::status('status-failed', Layout::DANGER_BG)
                    . Layout::heading($l, $title)
                    // The lead promises a quick finish, so it stands only while the order can still be paid.
                    . ('' !== $pay ? Layout::text($l, __('Your order is saved, and it takes a minute to finish it.', 'mizzey-site'), 'lead', 12, 0, 0) : '')
                    . Layout::pill($l, OrderConfirmed::orderLine($f, true))
                    . ('' !== $pay ? self::steps($f) : '')
                    . OrderConfirmed::items($f)
                    . OrderConfirmed::totals($f);
                if ('' !== $pay) {
                    $body .= Layout::button($l, _x('Try again', 'payment failed button', 'mizzey-site'), $pay);
                    $body .= ! empty($f['other_ways']) ? Layout::link($l, __('Choose another way to pay', 'mizzey-site'), $pay) : '';
                } elseif ('' !== $view) {
                    $body .= Layout::link($l, __('View your order', 'mizzey-site'), $view, 24);
                }
                break;
            case 'on-hold':
                $title = self::thanks($first) . ' ' . __('We have your order.', 'mizzey-site');
                $body  = Layout::status('status-waiting')
                    . Layout::heading($l, self::thanks($first), __('We have your order.', 'mizzey-site'))
                    . Layout::text($l, __('We are waiting for your payment to be confirmed. We will get your order ready as soon as it is.', 'mizzey-site'), 'lead', 12, 0, 0)
                    . Layout::pill($l, OrderConfirmed::orderLine($f, true))
                    . OrderConfirmed::items($f)
                    . OrderConfirmed::totals($f)
                    . OrderConfirmed::boxes($f)
                    . ('' !== $view ? Layout::button($l, __('View your order', 'mizzey-site'), $view) : '');
                break;
            case 'shipped':
            case 'tracking':
                $follow  = 'tracking' === $f['kind'];
                $title   = $follow ? __('Your tracking details.', 'mizzey-site') : __('Your order is on its way.', 'mizzey-site');
                $rows    = self::shipmentRows($f, true);
                $button  = self::tracked($f) && '' !== (string) ($f['carrier_url'] ?? '');
                $body    = Layout::status('status-shipped')
                    . Layout::heading($l, $title)
                    . Layout::text($l, $follow ? __('Here are the tracking details we promised for your order.', 'mizzey-site') : self::handedOver($f), 'lead', 12, 0, 0)
                    . Layout::pill($l, self::pillLine($f))
                    . OrderConfirmed::progress($l, 2)
                    . ([] !== $rows ? self::panel($l, self::table($l, $rows, false)) : '')
                    . ($follow ? '' : OrderConfirmed::boxes(['payment' => 'other', 'method_title' => '', 'delivery_lines' => []] + $f))
                    . ($button ? Layout::button($l, __('Track shipment', 'mizzey-site'), (string) $f['carrier_url']) . Layout::text($l, __('Opens the carrier\'s page.', 'mizzey-site'), 'small', 12, 0, 0) : '')
                    // Without a tracking page, View your order is the main action and takes the button (Email-Shipped).
                    . ('' !== $view ? ($button ? Layout::link($l, __('View your order', 'mizzey-site'), $view) : Layout::button($l, __('View your order', 'mizzey-site'), $view)) : '');
                break;
            case 'delivered':
                $title = __('Your order was delivered.', 'mizzey-site');
                $body  = Layout::status('status-confirmed')
                    . Layout::heading($l, $title)
                    /* translators: %s: the customer's first name, as in "Mariam, we hope you enjoy it." */
                    . Layout::text($l, '' !== $first ? sprintf(__('%s, we hope you enjoy it.', 'mizzey-site'), $first) : __('We hope you enjoy it.', 'mizzey-site'), 'lead', 12, 0, 0)
                    . Layout::pill($l, self::deliveredLine($f))
                    . OrderConfirmed::progress($l, 3)
                    . self::reviewBlock($f)
                    . self::withRows(OrderConfirmed::totals($f), self::payRow($f))
                    . ('' !== $view ? Layout::button($l, __('View your order', 'mizzey-site'), $view) : '');
                break;
            case 'note':
                $title = OrderNote::title();
                $body  = OrderNote::html($f);
                break;
            case 'details':
                $title = OrderDetails::title();
                $body  = OrderDetails::html($f);
                break;
            default:
                $title = self::refundTitle($f);
                // The arrow turns back, so it is mirrored in Arabic, as the footer's Returns icon is (Layout::links).
                $body  = Layout::status(Layout::rtl($l) ? 'status-refunded-rtl' : 'status-refunded')
                    . Layout::heading($l, $title)
                    . self::lead($l, self::refundLead($f, true))
                    . Layout::pill($l, OrderConfirmed::orderLine($f, true))
                    . OrderConfirmed::items($f)
                    . self::panel($l, self::table($l, self::refundRows($f, true), true), 16, 20)
                    . ('' !== $view ? Layout::button($l, __('View your order', 'mizzey-site'), $view) : '');
        }

        return Layout::html($l, $title, $body, '', true, self::preview($f));
    }

    /** The inbox preview line each board draws; the failed payment and a cash order cancelled unpaid draw none. */
    private static function preview(array $f): string
    {
        return match ((string) $f['kind']) {
            'failed'    => '',
            'on-hold'   => _x('We are confirming your payment.', 'email preview line', 'mizzey-site'),
            'shipped'   => _x('Your order is on its way.', 'email preview line', 'mizzey-site'),
            'tracking'  => _x('Here is your tracking number.', 'email preview line', 'mizzey-site'),
            // Only with the review block it speaks of.
            'delivered' => ! empty($f['reviews']) ? _x('Tell us what you think of it.', 'email preview line', 'mizzey-site') : '',
            'note'      => OrderNote::preview((string) ($f['note'] ?? '')),
            'details'   => OrderDetails::preview(),
            default     => ! empty($f['unpaid']) ? '' : _x('The refund is recorded on your order.', 'email preview line', 'mizzey-site'),
        };
    }

    /** @param array<string, mixed> $f */
    public static function plain(array $f): string
    {
        $first = (string) ($f['first_name'] ?? '');
        $view  = (string) ($f['view'] ?? '');
        $lines = [];
        switch ((string) $f['kind']) {
            case 'failed':
                $pay   = (string) ($f['pay'] ?? '');
                $lines = array_merge([__('Your payment did not go through.', 'mizzey-site'), ''], '' !== $pay ? [__('Your order is saved, and it takes a minute to finish it.', 'mizzey-site')] : [], [OrderConfirmed::orderLine($f, false), '']);
                $lines = array_merge($lines, self::itemsPlain($f), self::rowsPlain(OrderConfirmed::rows($f, false)));
                if ('' !== $pay) {
                    $lines[] = Layout::plainLink(_x('Try again', 'payment failed button', 'mizzey-site'), $pay);
                    if (! empty($f['other_ways'])) {
                        $lines[] = Layout::plainLink(__('Choose another way to pay', 'mizzey-site'), $pay);
                    }
                } elseif ('' !== $view) {
                    $lines[] = Layout::plainLink(__('View your order', 'mizzey-site'), $view);
                }
                break;
            case 'on-hold':
                $lines = [self::thanks($first), __('We have your order.', 'mizzey-site'), '', __('We are waiting for your payment to be confirmed. We will get your order ready as soon as it is.', 'mizzey-site'), OrderConfirmed::orderLine($f, false), ''];
                $lines = array_merge($lines, self::itemsPlain($f), self::rowsPlain(OrderConfirmed::rows($f, false)));
                $lines[] = __('Payment', 'mizzey-site');
                array_push($lines, ...OrderConfirmed::paymentLines($f, false));
                $lines[] = '';
                break;
            case 'shipped':
            case 'tracking':
                $follow  = 'tracking' === $f['kind'];
                $lines   = [$follow ? __('Your tracking details.', 'mizzey-site') : __('Your order is on its way.', 'mizzey-site'), '', $follow ? __('Here are the tracking details we promised for your order.', 'mizzey-site') : self::handedOver($f), self::pillLine($f, false), ''];
                $lines   = array_merge($lines, self::rowsPlain(self::shipmentRows($f, false)));
                $address = $follow ? [] : OrderConfirmed::addressLines($f);
                if ([] !== $address) {
                    $lines[] = __('Delivery address', 'mizzey-site');
                    array_push($lines, ...$address);
                    $lines[] = '';
                }
                if (self::tracked($f) && '' !== (string) ($f['carrier_url'] ?? '')) {
                    $lines[] = Layout::plainLink(__('Track shipment', 'mizzey-site'), (string) $f['carrier_url']);
                }
                break;
            case 'delivered':
                $lines = [__('Your order was delivered.', 'mizzey-site'), '', '' !== $first ? sprintf(__('%s, we hope you enjoy it.', 'mizzey-site'), $first) : __('We hope you enjoy it.', 'mizzey-site'), self::deliveredLine($f, false), ''];
                if ([] !== (array) ($f['reviews'] ?? [])) {
                    $lines[] = __('How was your order?', 'mizzey-site');
                    foreach ((array) $f['reviews'] as $review) {
                        $lines[] = Layout::plainLink((string) $review['name'], (string) $review['url']);
                    }
                    $lines[] = self::reviewNote();
                    $lines[] = '';
                }
                $lines   = array_merge($lines, self::rowsPlain(OrderConfirmed::rows($f, false)));
                array_splice($lines, -1, 0, [__('Payment', 'mizzey-site') . ': ' . self::payText($f)]);
                break;
            case 'note':
                $lines = OrderNote::plain($f);
                break;
            case 'details':
                $lines = OrderDetails::plain($f);
                break;
            default:
                $lines = [self::refundTitle($f), '', self::refundLead($f, false), OrderConfirmed::orderLine($f, false), ''];
                $lines = array_merge($lines, self::itemsPlain($f), self::rowsPlain(self::refundRows($f, false)));
        }
        if ('' !== $view && ! in_array((string) $f['kind'], ['failed', 'details'], true)) {
            $lines[] = Layout::plainLink(__('View your order', 'mizzey-site'), $view);
        }

        return Layout::plain((string) $f['language'], implode("\n", $lines));
    }

    private static function thanks(string $first): string
    {
        /* translators: %s: the customer's first name, as in "Thank you, Mariam." */
        return '' !== $first ? sprintf(__('Thank you, %s.', 'mizzey-site'), $first) : __('Thank you.', 'mizzey-site');
    }

    /** @param array<string, mixed> $f */
    private static function handedOver(array $f): string
    {
        $first = (string) ($f['first_name'] ?? '');
        /* translators: %s: the customer's first name, as in "Mariam, we have handed your order to the carrier." */
        $lead = '' !== $first ? sprintf(__('%s, we have handed your order to the carrier.', 'mizzey-site'), $first) : __('We have handed your order to the carrier.', 'mizzey-site');

        return $lead . ' ' . (self::tracked($f) ? __('You can follow it with the tracking number below.', 'mizzey-site') : __('We will email you the tracking details as soon as the carrier gives them to us.', 'mizzey-site'));
    }

    /** Whether the tracking is told: the carrier and the tracking number are both known, as the Shipped email always held. @param array<string, mixed> $f */
    private static function tracked(array $f): bool
    {
        return '' !== (string) ($f['carrier'] ?? '') && '' !== (string) ($f['tracking'] ?? '');
    }

    /** A refund reference or tracking number stays on one line up to 16 characters; a longer one may break anywhere (a code, no words to keep). */
    private static function reference(string $reference): string
    {
        return sprintf('<span dir="ltr" style="%s">%s</span>', strlen($reference) <= 16 ? 'white-space:nowrap;' : 'word-break:break-all;', esc_html($reference));
    }

    /** The pill without the date, as Email-Shipped draws it. @param array<string, mixed> $f */
    public static function pillLine(array $f, bool $html = true): string
    {
        $number = $html ? '<span dir="ltr" style="white-space:nowrap;">' . esc_html((string) $f['number']) . '</span>' : (string) $f['number'];

        /* translators: %s: the order number, as in "MZ-10482". */
        return sprintf($html ? esc_html_x('Order %s', 'order email pill', 'mizzey-site') : _x('Order %s', 'order email pill', 'mizzey-site'), $number);
    }

    /** @param array<string, mixed> $f */
    private static function deliveredLine(array $f, bool $html = true): string
    {
        $number = $html ? '<span dir="ltr" style="white-space:nowrap;">' . esc_html((string) $f['number']) . '</span>' : (string) $f['number'];
        $date   = (string) ($f['delivered_date'] ?? '');

        /* translators: 1: the order number, as in "MZ-10482"; 2: the day it was delivered, as in "27 November 2026". */
        return sprintf($html ? esc_html__('Order %1$s, delivered %2$s', 'mizzey-site') : __('Order %1$s, delivered %2$s', 'mizzey-site'), $number, $html ? esc_html($date) : $date);
    }

    /** A lead paragraph of escaped markup (Layout::text escapes its text, and the refund lead holds an amount). */
    private static function lead(string $language, string $html): string
    {
        return sprintf('<p class="mz-ink" style="margin:12px 0 0;font-family:%s;font-size:16px;line-height:24px;color:%s;text-align:center;">%s</p>', Layout::font($language), Layout::INK, $html);
    }

    /** The quiet panel the boards draw for the steps, the shipment, the review ask and the refund. */
    public static function panel(string $language, string $inner, int $top = 24, int $radius = 16): string
    {
        return sprintf('<div class="mz-box" style="margin-top:%dpx;padding:16px;border-radius:%dpx;background:%s;text-align:%s;">%s</div>', $top, $radius, Layout::QUIET, Layout::rtl($language) ? 'right' : 'left', $inner);
    }

    /** @param array<string, mixed> $f */
    private static function steps(array $f): string
    {
        $l    = (string) $f['language'];
        $font = Layout::font($l);
        $rows = [__('Try again: your order is saved as you left it.', 'mizzey-site')];
        if (! empty($f['other_ways'])) {
            $rows[] = __('Or choose another way to pay.', 'mizzey-site');
        }
        $out = sprintf('<p class="mz-ink" style="margin:0 0 4px;font-family:%s;font-size:16px;line-height:24px;font-weight:bold;color:%s;">%s</p><table role="presentation" width="100%%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">', $font, Layout::INK, esc_html__('What to do', 'mizzey-site'));
        foreach ($rows as $index => $row) {
            $out .= sprintf('<tr><td class="mz-amt" width="28" style="padding:4px 0;vertical-align:top;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;"><span dir="ltr">%s</span></td><td class="mz-ink" style="padding:4px 0;vertical-align:top;font-family:%s;font-size:14px;line-height:20px;color:%s;">%s</td></tr>', $font, Layout::INDIGO, ($index + 1) . '.', $font, Layout::INK, esc_html($row));
        }

        return self::panel($l, $out . '</table>');
    }

    /**
     * The carrier when known, and the tracking number only with its carrier.
     *
     * @param array<string, mixed> $f
     * @return list<array{0:string,1:string,2:string,3?:bool}> Label, value, kind, and whether a long value may break.
     */
    private static function shipmentRows(array $f, bool $html): array
    {
        $rows = [];
        if ('' !== (string) ($f['carrier'] ?? '')) {
            $rows[] = [__('Carrier', 'mizzey-site'), $html ? esc_html((string) $f['carrier']) : (string) $f['carrier'], ''];
        }
        if (self::tracked($f)) {
            $rows[] = [_x('Tracking number', 'order email', 'mizzey-site'), $html ? self::reference((string) $f['tracking']) : (string) $f['tracking'], '', true];
        }

        return $rows;
    }

    /**
     * The summary of a refunded order: the rows up to Total, a row for each refund, then Net paid and the reference.
     *
     * @param array<string, mixed> $f
     * @return list<array{0:string,1:string,2:string,3?:bool}> Label, value, kind ('' plain, 'bold', 'first' refund, 'net', 'ruled'), and whether a long value may break.
     */
    private static function refundRows(array $f, bool $html): array
    {
        $rows = array_map(static fn (array $row): array => [$row[0], $row[1], $row[2] ? 'bold' : ''], OrderConfirmed::rows($f, $html));
        if (! empty($f['unpaid'])) {
            // Nothing was paid: a whole cancellation shows the order only; a part taken off lowers what is paid on delivery.
            if (empty($f['partial'])) {
                return $rows;
            }
            foreach (array_values((array) ($f['refunds'] ?? [])) as $index => $refund) {
                /* translators: %s: the day an amount was taken off an order not yet paid, as in "2 December 2026". */
                $rows[] = [sprintf(_x('Taken off, %s', 'amount taken off an unpaid order and its date', 'mizzey-site'), (string) $refund['date']), OrderConfirmed::money($f, (float) $refund['amount'], $html, true), 0 === $index ? 'first' : ''];
            }
            if (null !== ($f['owed'] ?? null)) {
                $rows[] = [__('To pay on delivery', 'mizzey-site'), OrderConfirmed::money($f, (float) $f['owed'], $html), 'net'];
            }

            return $rows;
        }
        foreach (array_values((array) ($f['refunds'] ?? [])) as $index => $refund) {
            $label  = empty($refund['taken'])
                /* translators: %s: the day of the refund, as in "2 December 2026". */
                ? _x('Refund, %s', 'refund row and its date', 'mizzey-site')
                /* translators: %s: the day an amount was taken off an order not yet paid, as in "2 December 2026". */
                : _x('Taken off, %s', 'amount taken off an unpaid order and its date', 'mizzey-site');
            $rows[] = [sprintf($label, (string) $refund['date']), OrderConfirmed::money($f, (float) $refund['amount'], $html, true), 0 === $index ? 'first' : ''];
        }
        if (null !== ($f['net'] ?? null)) {
            $rows[] = [__('Net paid', 'mizzey-site'), OrderConfirmed::money($f, (float) $f['net'], $html), 'net'];
        }
        if ('' !== (string) ($f['reference'] ?? '')) {
            $rows[] = [__('Refund reference', 'mizzey-site'), $html ? self::reference((string) $f['reference']) : (string) $f['reference'], 'ruled', true];
        }

        return $rows;
    }

    /** The totals of an order, with its refunds when it has any. @param array<string, mixed> $f */
    public static function summary(array $f): string
    {
        return empty($f['refunds']) ? OrderConfirmed::totals($f) : self::panel((string) $f['language'], self::table((string) $f['language'], self::refundRows($f, true), true), 16, 20);
    }

    /** @param array<string, mixed> $f @return list<string> */
    public static function summaryPlain(array $f): array
    {
        return self::rowsPlain(self::refundRows($f, false));
    }

    /** @param list<array{0:string,1:string,2:string,3?:bool}> $rows Label (text), value (markup), kind, and whether a long value may break (a code: no widening at 375). */
    private static function table(string $language, array $rows, bool $summary): string
    {
        $font = Layout::font($language);
        [$start, $end] = Layout::rtl($language) ? ['right', 'left'] : ['left', 'right'];
        $out  = '';
        foreach ($rows as $row) {
            [$label, $value, $kind] = $row;
            // An amount stays whole and its label may wrap; a long value wraps and its label stays whole.
            [$whole, $wrap] = empty($row[3]) ? ['', 'white-space:nowrap;'] : ['white-space:nowrap;', 'overflow-wrap:anywhere;'];
            $line   = in_array($kind, ['first', 'ruled'], true) ? sprintf('border-top-style:solid;border-top-width:1px;border-top-color:%s;padding-top:8px;', Layout::LINE) : '';
            $size   = 'net' === $kind ? 'font-size:18px;line-height:24px;font-weight:bold;' : ($summary ? 'font-size:14px;line-height:24px;' . ('bold' === $kind ? 'font-weight:bold;' : '') : 'font-size:14px;line-height:20px;');
            $muted  = ! $summary;
            $out   .= Layout::row(sprintf('<td class="%s" style="padding:4px 0;%sfont-family:%s;%scolor:%s;text-align:%s;%s">%s</td>', ($muted ? 'mz-muted' : 'mz-ink') . ('' !== $line ? ' mz-bd' : ''), $line, $font, $size, $muted ? Layout::MUTED : Layout::INK, $start, $whole, esc_html($label))
                . sprintf('<td class="%s" style="padding:4px 0;padding-inline-start:12px;%sfont-family:%s;%s%scolor:%s;text-align:%s;%s">%s</td>', ('net' === $kind ? 'mz-amt' : 'mz-ink') . ('' !== $line ? ' mz-bd' : ''), $line, $font, $size, $summary ? '' : 'font-weight:bold;', 'net' === $kind ? Layout::INDIGO : Layout::INK, $end, $wrap, $value));
        }

        return $out;
    }

    /** A cash order whose cash was never collected: it was cancelled or lowered, never refunded (OrderSubjects). */
    public static function uncollected(\WC_Order $order): bool
    {
        return 'cod' === (string) $order->get_payment_method() && null === self::collectedAt($order);
    }

    /**
     * When a cash order's cash was collected: the earliest of the store's own delivered statuses and Bosta's delivery
     * time, so an order Bosta delivered counts as collected before staff move its status. Null while not delivered.
     */
    private static function collectedAt(\WC_Order $order): ?int
    {
        $times = array_filter([StatusModel::deliveredAt($order), BostaCarrier::deliveredAt($order)], static fn (?int $at): bool => null !== $at);

        return $times === [] ? null : min($times);
    }

    /** @param array<string, mixed> $f */
    private static function refundTitle(array $f): string
    {
        if (! empty($f['unpaid'])) {
            return empty($f['partial']) ? __('Your order is cancelled.', 'mizzey-site') : __('Your order was updated.', 'mizzey-site');
        }

        return __('Your refund is complete.', 'mizzey-site');
    }

    /** @param array<string, mixed> $f */
    private static function refundLead(array $f, bool $html): string
    {
        $first  = (string) ($f['first_name'] ?? '');
        $amount = OrderConfirmed::money($f, (float) ($f['refunded'] ?? 0), $html);
        $part   = ! empty($f['partial']);
        if (! empty($f['unpaid'])) {
            if ('' !== $first) {
                $format = $part
                    /* translators: 1: the customer's first name; 2: the amount taken off an order paid on delivery, as in "EGP 940". */
                    ? __('%1$s, %2$s was taken off your order. Nothing has been paid yet, so you pay the new total on delivery.', 'mizzey-site')
                    /* translators: %1$s: the customer's first name, as in "Mariam, your order is cancelled." */
                    : __('%1$s, your order is cancelled. It was to be paid on delivery, so nothing is owed.', 'mizzey-site');

                return sprintf($html ? esc_html($format) : $format, $html ? esc_html($first) : $first, $amount);
            }
            $format = $part
                /* translators: %1$s: the amount taken off an order paid on delivery, as in "EGP 940". */
                ? __('%1$s was taken off your order. Nothing has been paid yet, so you pay the new total on delivery.', 'mizzey-site')
                : __('Your order is cancelled. It was to be paid on delivery, so nothing is owed.', 'mizzey-site');

            return sprintf($html ? esc_html($format) : $format, $amount);
        }
        if ('' !== $first) {
            $format = $part
                /* translators: 1: the customer's first name; 2: the amount refunded, as in "EGP 940". */
                ? __('%1$s, we have refunded %2$s of your order. The rest of your order stays as it is.', 'mizzey-site')
                /* translators: 1: the customer's first name; 2: the amount refunded, as in "EGP 10,540". */
                : __('%1$s, we have refunded %2$s for your order. The details are below.', 'mizzey-site');

            return sprintf($html ? esc_html($format) : $format, $html ? esc_html($first) : $first, $amount);
        }
        $format = $part
            /* translators: %s: the amount refunded, as in "EGP 940". */
            ? __('We have refunded %s of your order. The rest of your order stays as it is.', 'mizzey-site')
            /* translators: %s: the amount refunded, as in "EGP 10,540". */
            : __('We have refunded %s for your order. The details are below.', 'mizzey-site');

        return sprintf($html ? esc_html($format) : $format, $amount);
    }

    /** @param array<string, mixed> $f */
    private static function payText(array $f): string
    {
        switch ((string) $f['payment']) {
            case 'cod':
                return _x('Cash on delivery, paid', 'delivered order payment', 'mizzey-site');
            case 'paid':
                return __('Paid by card', 'mizzey-site');
            default:
                return (string) $f['method_title'];
        }
    }

    /** The Payment row under the total of a delivered order, ruled off as Email-Delivered draws it. @param array<string, mixed> $f */
    private static function payRow(array $f): string
    {
        $text = self::payText($f);
        if ('' === $text) {
            return '';
        }
        $l    = (string) $f['language'];
        $font = Layout::font($l);
        [$start, $end] = Layout::rtl($l) ? ['right', 'left'] : ['left', 'right'];

        return Layout::row(sprintf('<td class="mz-ink mz-bd" style="padding:4px 0;padding-top:8px;border-top:1px solid %s;font-family:%s;font-size:14px;line-height:24px;color:%s;text-align:%s;white-space:nowrap;">%s</td><td class="mz-ink mz-bd" style="padding:4px 0;padding-top:8px;padding-inline-start:12px;border-top:1px solid %s;font-family:%s;font-size:14px;line-height:24px;color:%s;text-align:%s;overflow-wrap:anywhere;">%s</td>', Layout::LINE, $font, Layout::INK, $start, esc_html__('Payment', 'mizzey-site'), Layout::LINE, $font, Layout::INK, $end, esc_html($text)));
    }

    /** OrderConfirmed::totals() with more rows at its foot. */
    private static function withRows(string $totals, string $rows): string
    {
        $foot = '</div>';

        return str_ends_with($totals, $foot) ? substr($totals, 0, -strlen($foot)) . $rows . $foot : $totals;
    }

    private static function reviewNote(): string
    {
        return __('Each link opens that product\'s review form. To write a review, sign in to the account that holds this order. Checked out as a guest? Create an account with this email address and confirm it, and the order is linked to it.', 'mizzey-site');
    }

    /** The review ask of Email-Delivered: each product with its picture and a Write a review link, then the note. @param array<string, mixed> $f */
    private static function reviewBlock(array $f): string
    {
        $reviews = (array) ($f['reviews'] ?? []);
        if ([] === $reviews) {
            return '';
        }
        $l    = (string) $f['language'];
        $font = Layout::font($l);
        $start = Layout::rtl($l) ? 'right' : 'left';
        $out  = sprintf('<p class="mz-ink" style="margin:0 0 8px;font-family:%s;font-size:16px;line-height:24px;font-weight:bold;color:%s;">%s</p><table role="presentation" width="100%%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">', $font, Layout::INK, esc_html__('How was your order?', 'mizzey-site'));
        foreach (array_values($reviews) as $index => $review) {
            $line   = $index > 0 ? sprintf('border-top-style:solid;border-top-width:1px;border-top-color:%s;', Layout::LINE) : '';
            $bd     = $index > 0 ? ' mz-bd' : '';
            $image  = '' !== (string) $review['image']
                ? sprintf('<span class="mz-bd" style="display:block;width:46px;height:46px;border-radius:10px;border:1px solid %s;background:%s;text-align:center;max-width:46px;max-height:46px;"><img src="%s" width="40" height="40" alt="" style="display:inline-block;width:40px;height:40px;margin-top:3px;border:0;object-fit:contain;max-width:40px;max-height:40px;white-space:nowrap;font-size:10px;line-height:40px;"></span>', Layout::LINE, Layout::WHITE, esc_url((string) $review['image']))
                : '&nbsp;';
            $out .= sprintf('<tr><td class="%s" width="48" style="padding:8px 0;%svertical-align:top;">%s</td>', trim('mz-rp' . $bd), $line, $image)
                . sprintf('<td class="mz-rb%s" style="padding:8px 0 0;padding-%s:12px;%svertical-align:top;text-align:%s;font-family:%s;font-size:14px;line-height:20px;"><span class="mz-rc" style="display:block;">', $bd, $start, $line, $start, $font)
                . sprintf('<span class="mz-rn mz-ink" dir="auto" style="display:block;overflow-wrap:anywhere;color:%s;font-weight:bold;">%s</span>', Layout::INK, esc_html(Layout::shortName((string) $review['name'])))
                . sprintf('<a class="mz-amt mz-rv" href="%s" style="display:block;padding:12px 0;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;text-decoration:underline;white-space:nowrap;">%s</a></span></td></tr>', esc_url((string) $review['url']), $font, Layout::INDIGO, esc_html_x('Write a review', 'order email review link', 'mizzey-site'));
        }
        $out .= sprintf('</table><p class="mz-muted" style="margin:8px 0 0;font-family:%s;font-size:12px;line-height:18px;color:%s;">%s</p>', $font, Layout::MUTED, esc_html(self::reviewNote()));

        return self::panel($l, $out);
    }

    /** @param array<string, mixed> $f @return list<string> */
    public static function itemsPlain(array $f): array
    {
        $lines = [];
        foreach ((array) $f['items'] as $item) {
            $lines[] = (string) $item['name'];
            if ('' !== (string) $item['options']) {
                $lines[] = (string) $item['options'];
            }
            /* translators: %d: how many of the product were ordered. */
            $lines[] = sprintf(__('Quantity %d', 'mizzey-site'), (int) $item['quantity']);
            $lines[] = OrderConfirmed::money($f, (float) $item['amount'], false);
            $lines[] = '';
        }

        return $lines;
    }

    /** @param list<array{0:string,1:string}> $rows @return list<string> */
    public static function rowsPlain(array $rows): array
    {
        $lines = array_map(static fn (array $row): string => $row[0] . ': ' . $row[1], $rows);
        $lines[] = '';

        return $lines;
    }
}
