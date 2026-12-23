<?php

/**
 * The Order confirmed email, HTML or plain text: WooCommerce's processing-order templates point here
 * (MizzeySite\Emails\OrderConfirmed::template). WooCommerce passes $order and $plain_text.
 *
 * @package MizzeySite
 * See specs/077-emails-invoice-as-drawn, slice 1.
 */

declare(strict_types=1);

use MizzeySite\Emails\OrderConfirmed;
use MizzeySite\Emails\SafeSend;

defined('ABSPATH') || exit;

if (isset($order) && $order instanceof \WC_Order) {
    // Escaped as it is built: Layout and OrderConfirmed escape every value they print.
    echo SafeSend::draw(static fn (): string => empty($plain_text) ? OrderConfirmed::htmlFor($order) : OrderConfirmed::plainFor($order), $email ?? $order); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
