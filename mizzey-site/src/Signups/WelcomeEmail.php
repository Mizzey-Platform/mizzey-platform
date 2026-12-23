<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Signups;

use MizzeySite\Emails\AccountLetters;
use MizzeySite\Emails\SafeSend;

defined('ABSPATH') || exit;

/**
 * The sign-up welcome (HOME-09): a WooCommerce email sent to the address that signed up on the home page, in the
 * language it signed up in (Welcome switches it), confirming the sign-up and giving the leave link. The link is also
 * named in the List-Unsubscribe headers, so a mail program can offer leaving in one click (SignupRoutes accepts that
 * request). Staff can change its subject and heading, or switch it off, in WooCommerce's email settings.
 *
 * Drawn as Email-Stay-In-Touch through AccountLetters (specs/077-emails-invoice-as-drawn, slice 5).
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class WelcomeEmail extends \WC_Email
{
    use \MizzeySite\Emails\LanguageWords;

    public const ID = Welcome::ID;

    /** @var array<string,mixed> */
    private array $record = [];

    public function __construct()
    {
        $this->id             = self::ID;
        $this->customer_email = true;
        $this->title          = __('Sign-up welcome', 'mizzey-site');
        $this->description    = __('Sent once to an address that signs up on the home page, in its language, with the link to leave the list.', 'mizzey-site');
        parent::__construct();
    }

    public function get_default_subject(): string
    {
        return __('You are on the Mizzey list', 'mizzey-site');
    }

    public function get_default_heading(): string
    {
        return __('Welcome to the list', 'mizzey-site');
    }

    /** A subject staff set goes through WooCommerce's own path; the default follows the language of the moment. */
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

    /** The language is the sign-up's, set by Welcome before sending; not the site's, as WC_Email would set. */
    public function setup_locale()
    {
    }

    public function restore_locale()
    {
    }

    /** @param array<string,mixed> $record */
    public function trigger(array $record): bool
    {
        $this->record    = $record;
        $this->object    = null;
        $this->recipient = (string) ($record['email'] ?? '');

        return $this->is_enabled() && $this->get_recipient() !== ''
            && (bool) $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
    }

    public function get_headers()
    {
        $headers = (string) parent::get_headers();
        $leave   = $this->leaveUrl();
        if ($leave !== '') {
            // RFC 2369 and RFC 8058: the leave link, and that one POST to it leaves.
            $headers .= sprintf('%s: <%s>', 'List-Unsubscribe', $leave) . "\r\n" . sprintf('%s: %s', 'List-Unsubscribe-Post', 'List-Unsubscribe=One-Click') . "\r\n";
        }

        return $headers;
    }

    private function leaveUrl(): string
    {
        return $this->record === [] ? '' : SignupService::leaveUrl($this->record);
    }

    /**
     * What the email says (Email-Stay-In-Touch), in the language of the moment: the address, the offers line only with
     * consent, the leave link, and the staff's heading and subject where they set their own.
     *
     * @return array<string, mixed>
     */
    private function facts(): array
    {
        $heading = $this->ownWords('heading');

        return [
            'kind'     => 'list',
            'language' => str_starts_with(determine_locale(), 'ar') ? 'ar' : 'en',
            'email'    => (string) ($this->record['email'] ?? ''),
            'consent'  => (int) ($this->record['consent'] ?? 0) === 1,
            'url'      => $this->leaveUrl(),
            'subject'  => (string) $this->get_subject(),
        ] + ($heading !== null ? ['heading' => $heading] : []);
    }

    public function get_content_html(): string
    {
        return SafeSend::draw(fn (): string => AccountLetters::html($this->facts()), $this);
    }

    public function get_content_plain(): string
    {
        return SafeSend::draw(fn (): string => AccountLetters::plain($this->facts()), $this);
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
}
