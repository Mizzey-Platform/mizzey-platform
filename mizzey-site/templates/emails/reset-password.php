<?php

/**
 * Reset your password, HTML or plain text: WooCommerce's reset templates point here (MizzeySite\Emails\LetterMail::template).
 * WooCommerce passes $email (its object is the account), $user_login, $reset_key and $plain_text.
 *
 * @package MizzeySite
 * See specs/077-emails-invoice-as-drawn, slice 5.
 */

declare(strict_types=1);

use MizzeySite\Emails\LetterMail;
use MizzeySite\Emails\SafeSend;

defined('ABSPATH') || exit;

if (isset($email, $reset_key, $user_login) && $email instanceof \WC_Email && $email->object instanceof \WP_User) {
    // Escaped as it is built: Layout and AccountLetters escape every value they print.
    echo SafeSend::draw(static fn (): string => LetterMail::renderReset($email->object, (string) $reset_key, (string) $user_login, ! empty($plain_text)), $email); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
