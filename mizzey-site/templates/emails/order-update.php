<?php

/**
 * The order update emails, HTML or plain text: WooCommerce's failed, on-hold, completed, refunded, note and invoice templates point
 * here (MizzeySite\Emails\OrderUpdates::template). WooCommerce passes $order, $email and $plain_text, and for a refund
 * $partial_refund and $refund, the refund the email is for; for a note $customer_note.
 *
 * @package MizzeySite
 * See specs/077-emails-invoice-as-drawn, slices 2 and 6.
 */

declare(strict_types=1);

use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Emails\SafeSend;

defined('ABSPATH') || exit;

if (isset($order, $email) && $order instanceof \WC_Order && $email instanceof \WC_Email && isset(OrderUpdates::KINDS[$email->id])) {
    // Escaped as it is built: Layout, OrderConfirmed and OrderUpdates escape every value they print.
    echo SafeSend::draw(static fn (): string => OrderUpdates::render($order, OrderUpdates::KINDS[$email->id], ! empty($plain_text), ! empty($partial_refund), true, isset($refund) && $refund instanceof \WC_Order_Refund ? $refund : null, (string) ($customer_note ?? '')), $email); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
