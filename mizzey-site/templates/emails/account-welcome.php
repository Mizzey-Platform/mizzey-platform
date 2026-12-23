<?php

/**
 * Welcome, HTML or plain text: WooCommerce's new account templates point here (MizzeySite\Emails\AccountWelcome::template).
 * WooCommerce passes $email (its object is the new customer), $plain_text, and $password_generated with $set_password_url
 * when it made the password itself.
 *
 * @package MizzeySite
 * See specs/077-emails-invoice-as-drawn, slice 3.
 */

declare(strict_types=1);

use MizzeySite\Emails\AccountWelcome;
use MizzeySite\Emails\SafeSend;

defined('ABSPATH') || exit;

if (isset($email) && $email instanceof \WC_Email && $email->object instanceof \WP_User) {
    $mizzey_set_password = ! empty($password_generated) && ! empty($set_password_url) ? (string) $set_password_url : '';
    // Escaped as it is built: Layout, OrderConfirmed and AccountWelcome escape every value they print.
    echo SafeSend::draw(static fn (): string => AccountWelcome::render($email->object, $mizzey_set_password, ! empty($plain_text)), $email); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
