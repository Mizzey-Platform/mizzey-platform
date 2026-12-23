<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Security\PrivateDoor;
use MizzeySite\Signups\Welcome;

defined('ABSPATH') || exit;

/**
 * Takes over, in place, the account emails WordPress and WooCommerce send, and gives them AccountLetters' body: the
 * password reset (WordPress's and WooCommerce's), the set-password email, password changed, email address changed, and
 * the three privacy emails (confirm a request, your data is ready, request complete). Each keeps its own event,
 * recipient, key and expiry; the body changes to HTML with a plain text part, and the subject to the board's (WooCommerce's
 * reset keeps a subject staff wrote), both in the recipient's language. The sign-in link sends through send().
 *
 * Register ids: AUTH-04, AUTH-16, AUTH-12, ACCT-03, NFR-12a, ACCT-13. See specs/077-emails-invoice-as-drawn, slice 5.
 */
final class LetterMail
{
    public const RESET_ID = 'customer_reset_password';

    private const RESET_TEMPLATES = ['emails/customer-reset-password.php', 'emails/plain/customer-reset-password.php'];

    private const HTML = 'Content-Type' . ': ' . 'text/html' . '; ' . 'charset' . '=' . 'UTF-8';

    /** @var array<string, string> Plain text parts waiting for their HTML body, by the body's hash. */
    private static array $plain = [];

    public static function register(): void
    {
        add_action('phpmailer_init', [self::class, 'alternative'], 30, 1);
        add_filter('retrieve_password_notification_email', [self::class, 'reset'], 20, 4);
        add_filter('wp_new_user_notification_email', [self::class, 'setPassword'], 20, 2);
        add_filter('password_change_email', [self::class, 'passwordChanged'], 20, 2);
        add_filter('email_change_email', [self::class, 'emailChanged'], 20, 2);
        add_filter('user_request_action_email_subject', [self::class, 'requestSubject'], 20, 3);
        add_filter('wp_privacy_personal_data_email_subject', [self::class, 'exportSubject'], 20, 3);
        add_filter('user_erasure_fulfillment_email_subject', [self::class, 'erasedSubject'], 20, 3);
        add_filter('woocommerce_email_subject_' . self::RESET_ID, [self::class, 'wcResetSubject'], 20, 3);
        add_filter('user_request_action_email_content', [self::class, 'confirmRequest'], 20, 2);
        add_filter('user_request_action_email_headers', [self::class, 'headers'], 20, 3);
        add_filter('wp_privacy_personal_data_email_content', [self::class, 'exportReady'], 20, 3);
        add_filter('wp_privacy_personal_data_email_headers', [self::class, 'headers'], 20, 3);
        add_filter('user_erasure_fulfillment_email_content', [self::class, 'erased'], 20, 2);
        add_filter('user_erasure_fulfillment_email_headers', [self::class, 'headers'], 20, 3);
        add_filter('wc_get_template', [self::class, 'template'], 20, 2);
        add_filter('woocommerce_mail_style_inline_callback', [self::class, 'inline'], 10, 3);
        add_filter('woocommerce_email_get_option', [self::class, 'option'], 10, 4);
        add_filter('woocommerce_transactional_emails_for_block_editor', [self::class, 'blockEditor']);
    }

    /** Sends a letter of one kind to one address, HTML with its plain text part (the sign-in link). */
    public static function send(string $to, string $subject, string $kind, array $facts, string $language): bool
    {
        return (bool) SafeSend::attempt(static fn (): bool => (bool) wp_mail($to, $subject, self::body($kind, $facts, $language), [self::HTML]), false);
    }

    /**
     * Draws a letter in a language: HTML and plain text.
     *
     * @param array<string, mixed> $facts
     * @return array{0: string, 1: string}
     */
    public static function both(string $kind, array $facts, string $language): array
    {
        return Welcome::during($language, static function () use ($kind, $facts): array {
            $facts = ['kind' => $kind, 'language' => str_starts_with(determine_locale(), 'ar') ? 'ar' : 'en'] + $facts;
            if (($facts['expires'] ?? null) instanceof \Closure) {
                $facts['expires'] = (string) ($facts['expires'])();
            }

            return [AccountLetters::html($facts), AccountLetters::plain($facts)];
        });
    }

    /** The language an account chose, or the store's current one. */
    public static function language(int $userId): string
    {
        $chosen = $userId > 0 ? LanguagePreference::valid(get_user_meta($userId, LanguagePreference::META, true)) : null;

        return $chosen ?? LanguagePreference::current();
    }

    /**
     * A letter's subject as the board draws it, in a language (kinds: reset, set-password, password-changed, email-changed,
     * confirm, erased, export-ready).
     */
    public static function subject(string $kind, string $language): string
    {
        return (string) Welcome::during($language, static function () use ($kind): string {
            return match ($kind) {
                'reset'            => _x('Reset your password', 'email subject', 'mizzey-site'),
                'set-password'     => _x('Set your password', 'email subject', 'mizzey-site'),
                'password-changed' => _x('Your password was changed', 'email subject', 'mizzey-site'),
                'email-changed'    => _x('Your email address was changed', 'email subject', 'mizzey-site'),
                'confirm'          => _x('Confirm your request', 'email subject', 'mizzey-site'),
                'erased'           => _x('Your request is complete', 'email subject', 'mizzey-site'),
                'export-ready'     => _x('Your data is ready', 'email subject', 'mizzey-site'),
                default            => '',
            };
        });
    }

    /** The account's first name, without WordPress's ###PLACEHOLDER### marks so nothing can be swapped into it. */
    public static function firstName(int $userId): string
    {
        $user = $userId > 0 ? get_userdata($userId) : false;

        return $user instanceof \WP_User ? trim(str_replace('#', '', (string) $user->first_name)) : '';
    }

    /** Gives the HTML body its plain text part when it goes out. */
    public static function alternative($mailer): void
    {
        if (! is_object($mailer) || ! isset($mailer->Body)) {
            return;
        }
        $hash = md5((string) $mailer->Body);
        if (isset(self::$plain[$hash])) {
            $mailer->AltBody = self::$plain[$hash];
            unset(self::$plain[$hash]);
        }
    }

    /**
     * WordPress's own reset email: its key and expiry, in the drawn body. Only a member of staff is sent to wp-login.php
     * (PrivateDoor); a customer's link is My Account's.
     *
     * @param array<string, mixed> $email
     * @return array<string, mixed>
     */
    public static function reset($email, $key = '', $login = '', $user = null)
    {
        $url = self::coreLink((string) ($email['message'] ?? ''));

        return $user instanceof \WP_User && $url !== '' ? self::take($email, 'reset', ['url' => PrivateDoor::letterLink($url, $user, self::language($user->ID)), 'first_name' => self::firstName($user->ID)], $user->ID, false) : $email;
    }

    /**
     * WordPress's set-password email for an account made for someone: its link, in the drawn body.
     *
     * @param array<string, mixed> $email
     * @return array<string, mixed>
     */
    public static function setPassword($email, $user = null)
    {
        $url = self::coreLink((string) ($email['message'] ?? ''));

        return $user instanceof \WP_User && $url !== '' ? self::take($email, 'set-password', ['url' => PrivateDoor::letterLink($url, $user, self::language($user->ID)), 'first_name' => self::firstName($user->ID)], $user->ID, true) : $email;
    }

    /**
     * Password changed, to the account's address.
     *
     * @param array<string, mixed> $email
     * @param array<string, mixed> $user  The account as it was.
     * @return array<string, mixed>
     */
    public static function passwordChanged($email, $user = [])
    {
        $id = (int) ($user['ID'] ?? 0);

        return $id > 0 ? self::take($email, 'password-changed', ['first_name' => self::oldName($user)], $id, true) : $email;
    }

    /**
     * Email address changed, to the old address: the new one is never written in it, and the greeting is the first name
     * as it was before the change.
     *
     * @param array<string, mixed> $email
     * @param array<string, mixed> $user  The account as it was.
     * @return array<string, mixed>
     */
    public static function emailChanged($email, $user = [])
    {
        $id = (int) ($user['ID'] ?? 0);

        return $id > 0 ? self::take($email, 'email-changed', ['first_name' => self::oldName($user)], $id, true) : $email;
    }

    /**
     * Confirm a privacy request (export or erasure), with WordPress's own key; a customer confirms on My Account.
     *
     * @param array<string, mixed> $data
     */
    public static function confirmRequest($content, $data = [])
    {
        $request = $data['request'] ?? null;
        $url     = (string) ($data['confirm_url'] ?? '');
        if (! $request instanceof \WP_User_Request || $url === '') {
            return $content;
        }
        $kind = match ($request->action_name) {
            'export_personal_data' => 'confirm-export',
            'remove_personal_data' => 'confirm-erase',
            default                => '',
        };

        if ($kind === '') {
            return $content;
        }
        $language = self::requestLanguage($request);
        $reader   = get_user_by('email', (string) $request->email);

        return SafeSend::attempt(static fn (): string => self::body($kind, ['url' => PrivateDoor::letterLink($url, $reader instanceof \WP_User ? $reader : null, $language)], $language), $content);
    }

    /**
     * Your data is ready: WordPress's own download link and expiry, the date written in the recipient's language.
     *
     * @param array<string, mixed> $data
     */
    public static function exportReady($content, $requestId = 0, $data = [])
    {
        $request = $data['request'] ?? null;
        $url     = (string) ($data['export_file_url'] ?? '');
        if (! $request instanceof \WP_User_Request || $url === '') {
            return $content;
        }
        $lifetime = (int) ($data['expiration'] ?? 0); // WordPress passes how long the file lives, in seconds.
        $when     = static fn (): string => $lifetime > 0 ? (string) date_i18n(_x('j F Y', 'order email date format, PHP date letters', 'mizzey-site'), time() + $lifetime) : (string) ($data['expiration_date'] ?? '');

        return SafeSend::attempt(static fn (): string => self::body('export-ready', ['url' => $url, 'expires' => $when], self::requestLanguage($request)), $content);
    }

    /**
     * Request complete, after an erasure.
     *
     * @param array<string, mixed> $data
     */
    public static function erased($content, $data = [])
    {
        $request = $data['request'] ?? null;

        return $request instanceof \WP_User_Request && 'remove_personal_data' === $request->action_name
            ? SafeSend::attempt(static fn (): string => self::body('erased', [], self::requestLanguage($request)), $content) : $content;
    }

    /**
     * Confirm your request, for an export or erasure request only, in the request's language.
     *
     * @param mixed $subject
     * @param array<string, mixed> $data
     * @return mixed
     */
    public static function requestSubject($subject, $site = '', $data = [])
    {
        $request = $data['request'] ?? null;

        return $request instanceof \WP_User_Request && in_array($request->action_name, ['export_personal_data', 'remove_personal_data'], true)
            ? self::subject('confirm', self::requestLanguage($request)) : $subject;
    }

    /**
     * Your data is ready, in the request's language.
     *
     * @param mixed $subject
     * @param array<string, mixed> $data
     * @return mixed
     */
    public static function exportSubject($subject, $site = '', $data = [])
    {
        $request = $data['request'] ?? null;

        return $request instanceof \WP_User_Request && 'export_personal_data' === $request->action_name ? self::subject('export-ready', self::requestLanguage($request)) : $subject;
    }

    /**
     * Your request is complete, in the request's language.
     *
     * @param mixed $subject
     * @param array<string, mixed> $data
     * @return mixed
     */
    public static function erasedSubject($subject, $site = '', $data = [])
    {
        $request = $data['request'] ?? null;

        return $request instanceof \WP_User_Request && 'remove_personal_data' === $request->action_name ? self::subject('erased', self::requestLanguage($request)) : $subject;
    }

    /**
     * WooCommerce's reset subject: the board's, in the account's language, unless staff wrote one of their own.
     *
     * @param mixed $subject
     * @param mixed $user
     * @return mixed
     */
    public static function wcResetSubject($subject, $user = null, $email = null)
    {
        // WooCommerce reads an unset subject as its own default subject, so staff wrote one only when it differs from that.
        $written = self::ours($email) ? trim((string) $email->get_option('subject', '')) : '';
        if (! self::ours($email) || ! $user instanceof \WP_User || ('' !== $written && $written !== trim((string) $email->get_default_subject()))) {
            return $subject;
        }

        return self::subject('reset', self::language($user->ID));
    }

    /**
     * The privacy emails go as HTML when their body is ours.
     *
     * @param mixed $headers
     * @return mixed
     */
    public static function headers($headers, $subject = '', $content = '')
    {
        return isset(self::$plain[md5((string) $content)]) ? self::withHtml($headers) : $headers;
    }

    public static function template(string $located, string $name): string
    {
        return in_array($name, self::RESET_TEMPLATES, true) ? dirname(__DIR__, 2) . '/templates/emails/reset-password.php' : $located;
    }

    /**
     * Already written inline for mail programs: WooCommerce's stylesheet is not mixed into it.
     *
     * @param mixed $callback
     * @return mixed
     */
    public static function inline($callback, $content = '', $email = null)
    {
        return self::ours($email) ? static fn (string $html): string => $html : $callback;
    }

    /**
     * HTML goes with its plain text part.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function option($value, $email = null, $unused = null, $key = '')
    {
        return 'email_type' === $key && 'html' === $value && self::ours($email) ? 'multipart' : $value;
    }

    /**
     * WooCommerce's block email editor would draw its own body; this email keeps the board's.
     *
     * @param mixed $ids
     * @return mixed
     */
    public static function blockEditor($ids)
    {
        return is_array($ids) ? array_values(array_filter($ids, static fn ($id): bool => self::RESET_ID !== $id)) : $ids;
    }

    /** WooCommerce's reset email (My Account), from its template: WooCommerce's own link, key and expiry. */
    public static function renderReset(\WP_User $user, string $key, string $login, bool $plain): string
    {
        $url = add_query_arg(['key' => $key, 'id' => $user->ID, 'login' => rawurlencode($login)], wc_get_endpoint_url('lost-password', '', wc_get_page_permalink('myaccount')));
        [$html, $text] = self::both('reset', ['url' => (string) $url, 'first_name' => self::firstName($user->ID)], self::language($user->ID));

        return $plain ? $text : $html;
    }

    /**
     * Ours in place of WordPress's; WordPress's own stays when ours cannot be drawn, so the link in it still arrives.
     *
     * @param array<string, mixed> $email
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private static function take(array $email, string $kind, array $facts, int $userId, bool $formatted): array
    {
        return SafeSend::attempt(static function () use ($email, $kind, $facts, $userId, $formatted): array {
            $language         = self::language($userId);
            $subject          = self::subject($kind, $language);
            $email['message'] = self::body($kind, $facts, $language);
            $email['headers'] = self::withHtml($email['headers'] ?? '');
            // WordPress runs sprintf over these subjects after the filter, so a % in the words is doubled.
            $email['subject'] = $formatted ? str_replace('%', '%%', $subject) : $subject;

            return $email;
        }, $email);
    }

    /** @param array<string, mixed> $facts */
    private static function body(string $kind, array $facts, string $language): string
    {
        [$html, $plain] = self::both($kind, $facts, $language);

        return self::remember($html, $plain);
    }

    private static function remember(string $html, string $plain): string
    {
        self::$plain[md5($html)] = $plain;

        return $html;
    }

    /**
     * @param mixed $headers
     * @return list<string>|string
     */
    private static function withHtml($headers)
    {
        if (is_array($headers)) {
            $kept = array_values(array_filter($headers, static fn ($line): bool => preg_match('/^content-type\s*:/i', (string) $line) !== 1));

            return [...$kept, self::HTML];
        }
        $kept = preg_replace('/^content-type:[^\n]*\n?/im', '', (string) $headers);

        return rtrim((string) $kept, "\r\n") === '' ? self::HTML . "\r\n" : rtrim((string) $kept, "\r\n") . "\r\n" . self::HTML . "\r\n";
    }

    /**
     * The first name in the account as it was before a change (WordPress passes it with the old account), never the new
     * free text; without WordPress's ###PLACEHOLDER### marks.
     *
     * @param array<string, mixed> $user
     */
    private static function oldName(array $user): string
    {
        return array_key_exists('first_name', $user) ? trim(str_replace('#', '', (string) $user['first_name'])) : self::firstName((int) ($user['ID'] ?? 0));
    }

    /** The reset or set-password link WordPress wrote into its own message, kept exactly. */
    private static function coreLink(string $message): string
    {
        return preg_match('~https?://\S*action=rp\S*~', $message, $match) === 1 ? rtrim($match[0], '<>') : '';
    }

    /** A privacy request in its account's language, else the store's. */
    private static function requestLanguage(\WP_User_Request $request): string
    {
        $id = (int) $request->user_id;
        if ($id <= 0) {
            $user = get_user_by('email', (string) $request->email);
            $id   = $user instanceof \WP_User ? $user->ID : 0;
        }

        return self::language($id);
    }

    private static function ours($email): bool
    {
        return $email instanceof \WC_Email && self::RESET_ID === $email->id;
    }
}
