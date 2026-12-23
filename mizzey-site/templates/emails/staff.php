<?php

/**
 * Every staff email WooCommerce sends, HTML or plain text: its staff templates point here
 * (MizzeySite\Emails\StaffNotices::template). WooCommerce passes $email and $plain_text, with the payment method's
 * settings address, or the report's name and address.
 *
 * @package MizzeySite
 * See specs/077-emails-invoice-as-drawn, slice 6 (S6-6).
 */

declare(strict_types=1);

use MizzeySite\Emails\SafeSend;
use MizzeySite\Emails\StaffNotices;

defined('ABSPATH') || exit;

if (isset($email) && $email instanceof \WC_Email) {
    $mizzey_given = [
        'gateway_title'        => $gateway_title ?? '',
        'gateway_settings_url' => $gateway_settings_url ?? '',
        'report_name'          => $report_name ?? '',
        'download_url'         => $download_url ?? '',
    ];
    // Escaped as it is built: Layout, StaffWords and StaffMail escape every value they print.
    echo SafeSend::draw(static fn (): string => StaffNotices::render($email, $mizzey_given, ! empty($plain_text)), $email); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
