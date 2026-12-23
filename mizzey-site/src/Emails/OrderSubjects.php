<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * The subject of every email about an order, in one place and in the order's language. A subject staff wrote in
 * WooCommerce's settings stays, with one exception: a cash order that was never collected was cancelled or lowered and
 * not refunded, so WooCommerce's refund email never says "refunded" about it. No subject carries an amount, a code or
 * the customer's name.
 *
 * Register ids: NOTF-02, NOTF-03, NOTF-04, NOTF-06, NOTF-08, NOTF-11. See specs/077-emails-invoice-as-drawn, slice 6 (S6-4).
 */
final class OrderSubjects
{
    /** WooCommerce's subject filters (without their prefix): the line, and the setting staff write their own in. */
    private const FILTERS = [
        'customer_processing_order' => ['confirmed', 'subject'],
        'customer_on_hold_order'    => ['received', 'subject'],
        'customer_failed_order'     => ['failed', 'subject'],
        'customer_completed_order'  => ['delivered', 'subject'],
        'customer_refunded_order'   => ['refunded', 'subject_full'],
        'customer_note'             => ['note', 'subject'],
        'customer_invoice'          => ['details', 'subject'],
        'customer_invoice_paid'     => ['details', 'subject_paid'],
    ];

    public static function register(): void
    {
        foreach (self::FILTERS as $filter => [$kind, $setting]) {
            add_filter('woocommerce_email_subject_' . $filter, static fn ($subject, $order = null, $email = null) => self::subject($subject, $order, $email, $kind, $setting), 10, 3);
        }
    }

    /** One subject in the language of the moment. $number is the order's number as the store shows it, or a placeholder. */
    public static function line(string $kind, string $number): string
    {
        $line = match ($kind) {
            /* translators: %s: the order number, as in "MZ-10482". */
            'confirmed' => _x('Order %s is confirmed', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'received'  => _x('We have your order %s', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'failed'    => _x('Payment for order %s did not go through', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'shipped'   => _x('Order %s has shipped', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'tracking'  => _x('Tracking details for order %s', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'delivered' => _x('Order %s was delivered', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'refunded'  => _x('Order %s has been refunded', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'part'      => _x('Part of order %s has been refunded', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'updated'   => _x('Order %s was updated', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'cancelled' => _x('Order %s is cancelled', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'note'      => _x('A note about order %s', 'email subject', 'mizzey-site'),
            /* translators: %s: the order number, as in "MZ-10482". */
            'details'   => _x('Details of order %s', 'email subject', 'mizzey-site'),
            default     => '%s',
        };

        return sprintf($line, $number);
    }

    /**
     * @param mixed $subject
     * @param mixed $order
     * @param mixed $email
     * @return mixed
     */
    private static function subject($subject, $order, $email, string $kind, string $setting)
    {
        if (! $order instanceof \WC_Order || ! $email instanceof \WC_Email) {
            return $subject;
        }
        $part       = 'refunded' === $kind && ! empty($email->partial_refund);
        $uncharged  = 'refunded' === $kind && OrderUpdates::uncollected($order);
        $kind       = $uncharged ? ($part ? 'updated' : 'cancelled') : ($part ? 'part' : $kind);
        if (! $uncharged && self::written($email, $part ? 'subject_partial' : $setting, $part || 'subject_paid' === $setting)) {
            return $subject;
        }

        return OrderLanguage::during($order, static fn (): string => self::line($kind, (string) $order->get_order_number()));
    }

    /** WooCommerce saves its own default into the setting too, so staff wrote one only when it differs from that. */
    private static function written(\WC_Email $email, string $setting, bool $variant): bool
    {
        $words = trim((string) $email->get_option($setting, ''));

        // The refund and the Order details emails have two defaults and take which one as an argument.
        return '' !== $words && $words !== trim((string) $email->get_default_subject($variant));
    }
}
