<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * The account emails that carry a link or a notice, drawn in the shared layout (board C1-Email): the sign-in link
 * (Email-Sign-In), Reset your password and Set your password (Email-Password), the letters (Email-Letters: password
 * changed, email address changed, confirm a privacy request, request complete, your data is ready) and Stay in touch
 * (Email-Stay-In-Touch). It draws plain facts in the language of the moment; LetterMail and the senders gather them.
 *
 * Facts: kind, language, first_name, url (the link the button and the written-out link carry; for Stay in touch the
 * leave link), minutes (sign-in), expires (export ready, a date already written in the language), email and consent
 * (Stay in touch), heading and subject (optional, the staff's words where the email has settings).
 *
 * Register ids: AUTH-04, AUTH-16 (reset), AUTH-12 (sign-in link), ACCT-03 (change password), HOME-09 (Stay in touch),
 * NFR-12a and ACCT-13 (privacy). See specs/077-emails-invoice-as-drawn, slice 5.
 */
final class AccountLetters
{
    /** The kinds this class draws. */
    public const KINDS = ['sign-in', 'reset', 'set-password', 'password-changed', 'email-changed', 'confirm-export', 'confirm-erase', 'erased', 'export-ready', 'list'];

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $language = (string) ($f['language'] ?? 'en');
        $parts    = self::parts($f);
        $body     = Layout::status($parts['mark'], Layout::INDIGO, $parts['label']) . Layout::heading($language, $parts['heading']);
        if ($parts['kind'] === 'list') {
            $body .= self::listLeads($f, $language);
        } else {
            foreach ($parts['leads'] as $lead) {
                $body .= Layout::text($language, $lead, 'lead', 12, 0, 0);
            }
        }
        if ($parts['button'] !== '') {
            $body .= Layout::button($language, $parts['button'], $parts['url']);
        }
        foreach ($parts['small'] as $line) {
            $body .= Layout::text($language, $line, 'small', 12, 0, 0);
        }
        if ($parts['fallback']) {
            $body .= Layout::fallback($language, $parts['url']);
        }
        if ($parts['kind'] === 'list') {
            $body .= self::leavePanel($language, $parts['url']);
        }

        return Layout::html($language, (string) ($f['subject'] ?? '') !== '' ? (string) $f['subject'] : $parts['heading'], $body, $parts['reason'], $parts['trust'], $parts['preview']);
    }

    /** @param array<string, mixed> $f */
    public static function plain(array $f): string
    {
        $parts = self::parts($f);
        $lines = [$parts['heading'], ...$parts['leads']];
        if ($parts['button'] !== '') {
            $lines[] = Layout::plainLink($parts['button'], $parts['url']);
        }
        $lines = [...$lines, ...$parts['small']];
        if ($parts['kind'] === 'list') {
            // The words end "leave the list here:", so the link follows on its own line, said once.
            $lines[] = self::leaveWords() . "\n" . $parts['url'];
        }

        return Layout::plain((string) ($f['language'] ?? 'en'), implode("\n\n", $lines), $parts['reason'], $parts['trust']);
    }

    /**
     * What an email says, by kind.
     *
     * @param array<string, mixed> $f
     * @return array{kind: string, preview: string, mark: string, label: string, heading: string, leads: list<string>, button: string, url: string, small: list<string>, fallback: bool, reason: string, trust: bool}
     */
    private static function parts(array $f): array
    {
        $kind  = in_array($f['kind'] ?? '', self::KINDS, true) ? (string) $f['kind'] : 'password-changed';
        $rtl   = Layout::rtl((string) ($f['language'] ?? 'en'));
        $hello = self::hello((string) ($f['first_name'] ?? ''));
        $url   = (string) ($f['url'] ?? '');
        $out   = ['kind' => $kind, 'leads' => [], 'button' => '', 'url' => $url, 'small' => [], 'fallback' => false, 'trust' => false,
            'reason' => __('You get this email because it concerns your account or your data at Mizzey.', 'mizzey-site')];
        $ignore = __('If you did not ask for this, you can ignore this email.', 'mizzey-site');
        $expiry = [
            __('This link works once and expires after a while. If it has expired, ask for a new one from the sign-in page.', 'mizzey-site'),
            __('If you did not ask for this, you can ignore this email. Your password stays the same.', 'mizzey-site'),
        ];

        switch ($kind) {
            case 'sign-in':
                $minutes = max(1, (int) ($f['minutes'] ?? 15));

                return [
                    'preview' => _x('Sign in without a password.', 'email preview line', 'mizzey-site'),
                    'mark' => $rtl ? 'status-sign-in-rtl' : 'status-sign-in', 'label' => __('Sign in', 'mizzey-site'),
                    'heading' => __('Sign in to your account.', 'mizzey-site'),
                    'leads' => [$hello . __('Use the button to sign in. You do not need your password.', 'mizzey-site')],
                    'button' => _x('Sign in', 'email button', 'mizzey-site'),
                    'small' => [sprintf(
                        /* translators: %d: how many minutes the sign-in link works. */
                        _n('This link works once and expires in %d minute. If you did not ask for this, you can ignore this email.', 'This link works once and expires in %d minutes. If you did not ask for this, you can ignore this email.', $minutes, 'mizzey-site'),
                        $minutes
                    )],
                    'fallback' => true, 'trust' => true,
                    'reason' => __('You get this email because a sign-in link was requested for this email address.', 'mizzey-site'),
                ] + $out;
            case 'reset':
                return [
                    'preview' => _x('Use this link to choose a new password.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-password', 'label' => __('Password', 'mizzey-site'), 'heading' => __('Reset your password.', 'mizzey-site'),
                    'leads' => [$hello . __('We received a request to reset your password. Use the button to choose a new one.', 'mizzey-site')],
                    'button' => __('Choose a new password', 'mizzey-site'), 'small' => $expiry, 'fallback' => true, 'trust' => true,
                    'reason' => __('You get this email because a password reset was requested for this email address.', 'mizzey-site'),
                ] + $out;
            case 'set-password':
                return [
                    'preview' => _x('Your Mizzey account is ready.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-password', 'label' => __('Password', 'mizzey-site'), 'heading' => __('Set your password.', 'mizzey-site'),
                    'leads' => [__('Your Mizzey account is ready. Choose a password to start using it.', 'mizzey-site')],
                    'button' => _x('Set your password', 'email button', 'mizzey-site'), 'small' => $expiry, 'fallback' => true, 'trust' => true,
                    'reason' => __('You get this email because an account was created with this email address.', 'mizzey-site'),
                ] + $out;
            case 'email-changed':
                return [
                    'preview' => _x('The email address of your Mizzey account was changed.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-email', 'label' => __('Email address', 'mizzey-site'), 'heading' => __('Your email address was changed.', 'mizzey-site'),
                    'leads' => [$hello . __('The email address of your Mizzey account was changed. If you did not change it, contact us.', 'mizzey-site')],
                ] + $out;
            case 'confirm-export':
            case 'confirm-erase':
                return [
                    'preview' => $kind === 'confirm-erase'
                        ? _x('We received a request to erase the personal data of this email address.', 'email preview line', 'mizzey-site')
                        : _x('We received a request for a copy of the personal data of this email address.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-privacy', 'label' => __('Privacy request', 'mizzey-site'), 'heading' => __('Confirm your request.', 'mizzey-site'),
                    'leads' => [
                        $kind === 'confirm-erase'
                            ? __('We received a request to erase the personal data of this email address. Confirm it to continue.', 'mizzey-site')
                            : __('We received a request for a copy of the personal data of this email address. Confirm it to continue.', 'mizzey-site'),
                        $ignore,
                    ],
                    'button' => _x('Confirm', 'email button', 'mizzey-site'),
                ] + $out;
            case 'erased':
                return [
                    'preview' => _x('The personal data of this email address has been erased.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-confirmed', 'label' => __('Complete', 'mizzey-site'), 'heading' => __('Your request is complete.', 'mizzey-site'),
                    'leads' => [__('The personal data of this email address has been erased.', 'mizzey-site')],
                ] + $out;
            case 'export-ready':
                return [
                    'preview' => _x('You can download a copy of your personal data.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-download', 'label' => __('Your data', 'mizzey-site'), 'heading' => __('Your data is ready.', 'mizzey-site'),
                    'leads' => [sprintf(
                        /* translators: %s: the date the download link expires, as in "5 December 2026". */
                        __('You can download a copy of your personal data. The link expires on %s.', 'mizzey-site'),
                        (string) ($f['expires'] ?? '')
                    )],
                    'button' => _x('Download', 'email button', 'mizzey-site'),
                ] + $out;
            case 'list':
                return [
                    'preview' => _x('This confirms your sign-up.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-email', 'label' => __('Mizzey list', 'mizzey-site'),
                    'heading' => (string) ($f['heading'] ?? '') !== '' ? (string) $f['heading'] : __('Welcome to the list.', 'mizzey-site'),
                    'leads' => self::listWords($f), 'trust' => true,
                    'reason' => __('You get this email because this address was signed up on the Mizzey home page.', 'mizzey-site'),
                ] + $out;
            default:
                return [
                    'preview' => _x('The password of your Mizzey account was changed.', 'email preview line', 'mizzey-site'),
                    'mark' => 'status-password', 'label' => __('Password', 'mizzey-site'), 'heading' => __('Your password was changed.', 'mizzey-site'),
                    'leads' => [$hello . __('The password of your Mizzey account was changed. If you did not change it, contact us.', 'mizzey-site')],
                ] + $out;
        }
    }

    /** "Hello Mariam. " before a lead, or nothing when there is no first name. */
    private static function hello(string $first): string
    {
        $first = trim($first);

        /* translators: %s: the customer's first name. */
        return $first !== '' ? sprintf(__('Hello %s.', 'mizzey-site'), $first) . ' ' : '';
    }

    /** @return list<string> Stay in touch's lead lines as plain text: the address confirmed, and the offers line when asked. */
    private static function listWords(array $f): array
    {
        $lines = [sprintf(self::listLead(), (string) ($f['email'] ?? ''))];
        if (! empty($f['consent'])) {
            $lines[] = self::offersLine();
        }

        return $lines;
    }

    /** The same lead lines in HTML: the address in bold, left to right, breaking anywhere (Email-Stay-In-Touch). */
    private static function listLeads(array $f, string $language): string
    {
        $email = sprintf('<b dir="ltr" style="display:inline-block;max-width:100%%;overflow-wrap:anywhere;word-break:break-word;">%s</b>', esc_html((string) ($f['email'] ?? '')));
        $lead  = sprintf('<p class="mz-ink" style="margin:12px 0 0;font-family:%s;font-size:16px;line-height:24px;color:%s;text-align:center;">%s</p>', Layout::font($language), Layout::INK, sprintf(esc_html(self::listLead()), $email));

        return $lead . (! empty($f['consent']) ? Layout::text($language, self::offersLine(), 'lead', 12, 0, 0) : '');
    }

    private static function listLead(): string
    {
        /* translators: %s: the email address that was signed up. */
        return __('Thank you for signing up. This note confirms that %s is on the Mizzey list.', 'mizzey-site');
    }

    private static function offersLine(): string
    {
        return __('You also asked us to email you news and offers.', 'mizzey-site');
    }

    private static function leaveWords(): string
    {
        return __('If you did not sign up, or you want to stop, you can leave the list here:', 'mizzey-site');
    }

    private static function leaveLabel(): string
    {
        return __('Leave the list', 'mizzey-site');
    }

    /** The quiet panel with the leave link once, on a 44 px target (Email-Stay-In-Touch). */
    private static function leavePanel(string $language, string $url): string
    {
        $font = Layout::font($language);

        return sprintf('<div class="mz-box" style="margin-top:24px;padding:16px;border-radius:16px;background:%s;text-align:center;">', Layout::QUIET)
            . sprintf('<p class="mz-ink" style="margin:0;font-family:%s;font-size:14px;line-height:20px;color:%s;">%s</p>', $font, Layout::INK, esc_html(self::leaveWords()))
            . sprintf('<p style="margin:0;"><a class="mz-amt" href="%s" style="display:inline-block;padding:12px 8px;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;text-decoration:underline;">%s</a></p></div>', esc_url($url), $font, Layout::INDIGO, esc_html(self::leaveLabel()));
    }
}
