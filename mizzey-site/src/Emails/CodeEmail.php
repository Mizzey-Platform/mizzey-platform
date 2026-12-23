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
    private string $purpose = 'registration';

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
        return _x('Your Mizzey verification code', 'email subject', 'mizzey-site');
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

    /**
     * Sends the code to an address in the language of the moment; false when switched off or not sent. $purpose is
     * `registration` or `email_change` (EmailCode's), which picks the lead and the footer's reason as the boards draw them.
     */
    public function trigger(string $email, string $code, string $language, string $purpose = 'registration'): bool
    {
        $this->object    = null;
        $this->code      = $code;
        $this->language  = $language === 'ar' ? 'ar' : 'en';
        $this->purpose   = $purpose;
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
        $this->purpose   = 'registration';
        $this->recipient = 'user_preview@example.com';
    }

    /** HTML goes with its plain text part. */
    public function get_email_type()
    {
        $type = parent::get_email_type();

        return 'html' === $type ? 'multipart' : $type;
    }

    /** Already written inline for mail programs: WooCommerce's stylesheet is not mixed into it. */
    public function style_inline($content)
    {
        return $content;
    }

    public function get_content_html(): string
    {
        return SafeSend::draw(fn (): string => self::html($this->language, (string) $this->get_heading(), (string) $this->get_subject(), $this->code, EmailCode::lifetime(), $this->purpose), $this);
    }

    public function get_content_plain(): string
    {
        return SafeSend::draw(fn (): string => self::plain($this->language, (string) $this->get_heading(), $this->code, EmailCode::lifetime(), $this->purpose), $this);
    }

    /**
     * Board C1-Email (Email-Address, frames 0 to 7): the code mark, the heading, the lead for the purpose, the line that
     * names the code, the code once in its box (left to right in Arabic too, its digits one run of text), how long it works and the ignore line. $seconds is the code's lifetime.
     */
    public static function html(string $language, string $heading, string $subject, string $code, int $seconds, string $purpose): string
    {
        $body = Layout::status('status-code')
            . Layout::heading($language, $heading)
            . Layout::text($language, self::lead($purpose), 'lead', 12, 0, 0)
            . Layout::text($language, self::sentence(), 'small', 24, 0, 0)
            . sprintf('<div class="mz-box" dir="ltr" style="margin-top:8px;padding:20px 8px;border-radius:16px;background:%s;text-align:center;unicode-bidi:isolate;">', Layout::QUIET)
            . sprintf('<span class="mz-code" style="white-space:nowrap;font-family:Inter,\'Arial Black\',Arial,sans-serif;font-size:32px;line-height:40px;font-weight:900;letter-spacing:.3em;padding-left:.3em;color:%s;font-variant-numeric:tabular-nums;-webkit-user-select:all;user-select:all;">%s</span></div>', Layout::INDIGO, esc_html($code))
            . Layout::text($language, self::lifetime($seconds), 'small', 16, 0, 0)
            . Layout::text($language, self::ignore(), 'small', 12, 0, 0);

        $preview = 'email_change' === $purpose
            ? _x('Use this code to start using this address.', 'email preview line', 'mizzey-site')
            : _x('Use this code to confirm your email address.', 'email preview line', 'mizzey-site');

        return Layout::html($language, $subject, $body, self::reason($purpose), true, $preview);
    }

    /** The same words as plain text, the code set apart on a line of its own. */
    public static function plain(string $language, string $heading, string $code, int $seconds, string $purpose): string
    {
        return Layout::plain($language, implode("\n\n", [$heading, self::lead($purpose), self::sentence(), $code, self::lifetime($seconds), self::ignore()]), self::reason($purpose));
    }

    private static function lead(string $purpose): string
    {
        return $purpose === 'email_change'
            ? __('Enter this code to start using this address for your account.', 'mizzey-site')
            : __('Enter this code to confirm your email address.', 'mizzey-site');
    }

    /** Right above the code in both parts: what mail apps look for when they offer to copy a code. */
    private static function sentence(): string
    {
        return __('Your verification code is:', 'mizzey-site');
    }

    private static function ignore(): string
    {
        return __('If you did not ask for this code, you can ignore this email.', 'mizzey-site');
    }

    /** Why the address gets the email: it is not (yet) the address of an account, so the shared line would not be true. */
    private static function reason(string $purpose): string
    {
        return $purpose === 'email_change'
            ? __('You get this email because this address was entered as the new email for an account at Mizzey.', 'mizzey-site')
            : __('You get this email because a confirmation was requested for the email address of an account at Mizzey.', 'mizzey-site');
    }

    /** "It works for 10 minutes.", the minutes taken from the code's lifetime in seconds (EmailCode::lifetime()). */
    private static function lifetime(int $seconds): string
    {
        $minutes = max(1, intdiv($seconds, 60));

        return sprintf(
            /* translators: %d: how many minutes the code works. */
            _n('It works for %d minute.', 'It works for %d minutes.', $minutes, 'mizzey-site'),
            $minutes
        );
    }
}
