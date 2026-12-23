<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Accounts\EmailCode;
use MizzeySite\Signups\Welcome;
use MizzeySite\StoreWords\StoreWords;

defined('ABSPATH') || exit;

/**
 * Sends the code email: registers it among WooCommerce's emails, listens to the code service's announcement and sends
 * the code in the customer's language (registration and email change alike), and gives the store's email preview a
 * sample code, so the preview never issues a real one.
 *
 * Register ids: AUTH-05, AUTH-08, ACCT-02. See specs/068-email-code-sign-in, slice 2 (FR-005).
 */
final class CodeMail
{
    /** The key of the email in WooCommerce's list. */
    public const EMAIL = 'MizzeySite_Code_Email';

    public static function register(): void
    {
        add_filter('woocommerce_email_classes', [self::class, 'email']);
        add_action(EmailCode::ACTION, [self::class, 'send'], 10, 4);
        add_filter('woocommerce_prepare_email_for_preview', [self::class, 'preview']);
    }

    /**
     * @param mixed $emails
     * @return mixed
     */
    public static function email($emails)
    {
        if (is_array($emails) && class_exists('\WC_Email')) {
            require_once __DIR__ . '/CodeEmail.php';
            $emails[self::EMAIL] = new CodeEmail();
        }

        return $emails;
    }

    /**
     * The code, to its address, in its language. Whether it went is not told back: the code flow answers the same, even
     * when a mail filter or the relay throws (the code is stored and the customer can ask again).
     */
    public static function send($email, $code, $purpose, $language): void
    {
        try {
            $mail = function_exists('WC') ? WC()->mailer()->get_emails()[self::EMAIL] ?? null : null;
            if (! $mail instanceof CodeEmail) {
                return;
            }
            $language = (string) $language === 'ar' ? 'ar' : 'en';
            Welcome::during($language, static fn (): bool => $mail->trigger((string) $email, (string) $code, $language, (string) $purpose));
        } catch (\Throwable $e) {
            // Nothing of the failure is told back, and it is recorded without the code; the customer's resend is the remedy.
            SafeSend::record($e);
        }
    }

    /**
     * @param mixed $email
     * @return mixed
     */
    public static function preview($email)
    {
        if ($email instanceof CodeEmail) {
            $email->preview(StoreWords::language());
        }

        return $email;
    }
}
