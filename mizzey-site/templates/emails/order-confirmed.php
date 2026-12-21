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

defined('ABSPATH') || exit;

if (isset($order) && $order instanceof \WC_Order) {
    // Escaped as it is built: Layout and OrderConfirmed escape every value they print.
    echo empty($plain_text) ? OrderConfirmed::htmlFor($order) : OrderConfirmed::plainFor($order); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
