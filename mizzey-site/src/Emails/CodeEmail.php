<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Accounts\EmailCode;

defined('ABSPATH') || exit;

/**
 * The code email (board C1-Email, "Confirm your email, the code"): the six digits that confirm an address, for a
 * registration held until it is confirmed and for an email change alike, in the customer's language (CodeMail switches
 * it). The code is in the body only, never in the subject or a header. Staff see it in WooCommerce, Settings, Emails,
 * can change its subject and heading in each language, or switch it off; the store's email preview shows a sample code.
 *
 * Register ids: AUTH-05, AUTH-08, ACCT-02. See specs/068-email-code-sign-in, slice 2 (FR-005, FR-010).
 */
final class CodeEmail extends \WC_Email
{
    use LanguageWords;

    public const ID = 'mizzey_email_code';
    /** The code the store's preview shows (the board's example); never a code that confirms anything. */
    public const SAMPLE = '493817';

    private string $code = '';
    private string $language = 'en';

    public function __construct()
    {
        $this->id             = self::ID;
        $this->customer_email = true;
        $this->title          = __('Email code', 'mizzey-site');
        $this->description    = __('Sent when a customer creates an account or changes their email: the six-digit code that confirms the address, in their language.', 'mizzey-site');
        $this->placeholders   = [];
        parent::__construct();
    }

    public function get_default_subject(): string
    {
        return __('Confirm your email for Mizzey', 'mizzey-site');
    }

    public function get_default_heading(): string
    {
        return __('Your Mizzey code', 'mizzey-site');
    }

    public function get_subject()
    {
        $own = $this->ownWords('subject');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_subject_' . $this->id, $this->format_string($this->get_default_subject()), $this->object, $this);
    }

    public function get_heading()
    {
        $own = $this->ownWords('heading');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_heading_' . $this->id, $this->format_string($this->get_default_heading()), $this->object, $this);
    }

    /** The language is the customer's, set by CodeMail before sending; not the site's, as WC_Email would set. */
    public function setup_locale()
    {
    }

    public function restore_locale()
    {
    }

    /** Sends the code to an address in the language of the moment; false when switched off or not sent. */
    public function trigger(string $email, string $code, string $language): bool
    {
        $this->object    = null;
        $this->code      = $code;
        $this->language  = $language === 'ar' ? 'ar' : 'en';
        $this->recipient = $email;
        try {
            return $this->is_enabled() && $this->get_recipient() !== '' && $code !== ''
                && (bool) $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        } finally {
            $this->code = '';
        }
    }

    /** The store's email preview: the sample code, in the language of the moment, to the preview's address. */
    public function preview(string $language): void
    {
        $this->object    = null;
        $this->code      = self::SAMPLE;
        $this->language  = $language === 'ar' ? 'ar' : 'en';
        $this->recipient = 'user_preview@example.com';
    }

    /** Already written inline for mail programs: WooCommerce's stylesheet is not mixed into it. */
    public function style_inline($content)
    {
        return $content;
    }

    public function get_content_html(): string
    {
        $in = $this->language;
        $body = Layout::status('status-code')
            . Layout::heading($in, (string) $this->get_heading())
            . Layout::text($in, __('Enter this code to confirm your email address.', 'mizzey-site'), 'lead', 12, 0, 0)
            . sprintf('<div class="mz-box" dir="ltr" style="margin-top:24px;padding:20px 8px;border-radius:16px;background:%s;text-align:center;unicode-bidi:isolate;">', Layout::QUIET)
            . sprintf('<span class="mz-code" style="font-family:Inter,\'Arial Black\',Arial,sans-serif;font-size:40px;line-height:48px;font-weight:900;letter-spacing:.3em;margin-inline-end:-.3em;color:%s;font-variant-numeric:tabular-nums;">%s</span></div>', Layout::INDIGO, esc_html($this->code))
            . Layout::text($in, $this->lifetime(), 'small', 16, 0, 0)
            . Layout::text($in, __('If you did not ask for this, you can ignore this email.', 'mizzey-site'), 'small', 12, 0, 0);

        return Layout::html($in, (string) $this->get_subject(), $body);
    }

    public function get_content_plain(): string
    {
        return Layout::plain($this->language, implode("\n\n", [
            (string) $this->get_heading(),
            __('Enter this code to confirm your email address.', 'mizzey-site'),
            $this->code,
            $this->lifetime(),
            __('If you did not ask for this, you can ignore this email.', 'mizzey-site'),
        ]));
    }

    /** "It works for 10 minutes.", the minutes taken from the code's lifetime. */
    private function lifetime(): string
    {
        $minutes = max(1, intdiv(EmailCode::lifetime(), 60));

        return sprintf(
            /* translators: %d: how many minutes the code works. */
            _n('It works for %d minute.', 'It works for %d minutes.', $minutes, 'mizzey-site'),
            $minutes
        );
    }
}
