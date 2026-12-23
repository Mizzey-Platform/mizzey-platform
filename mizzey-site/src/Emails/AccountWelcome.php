<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Promotions\PromotionSettings;
use MizzeySite\Promotions\WelcomeDiscount;
use MizzeySite\Signups\Welcome;

defined('ABSPATH') || exit;

/**
 * Welcome (board C1-Email, Emails-Main frames 21 to 28, Email-Welcome-States 0 and 1): WooCommerce's own new account email,
 * drawn in the shared layout. It goes once, when WooCommerce creates the customer, which for a sign-up is after the code
 * confirmed the address; WooCommerce keeps its subject, its switch and its settings. Its template points here, in the
 * customer's language. It greets by first name, opens the account, and shows the welcome gift only while the customer
 * can still use it (#290's WelcomeDiscount): what it gives, the code, one use on a first order, the minimum, the most it
 * takes off and how long it lasts, each term only where the coupon has it.
 *
 * Register ids: NOTF-01, AUTH-05. See specs/077-emails-invoice-as-drawn, slice 3.
 */
final class AccountWelcome
{
    public const ID = 'customer_new_account';

    private const TEMPLATES = ['emails/customer-new-account.php', 'emails/plain/customer-new-account.php'];

    public static function register(): void
    {
        add_filter('wc_get_template', [self::class, 'template'], 20, 2);
        add_filter('woocommerce_email_subject_' . self::ID, [self::class, 'subject'], 10, 3);
        add_filter('woocommerce_mail_style_inline_callback', [self::class, 'inline'], 10, 3);
        add_filter('woocommerce_email_get_option', [self::class, 'option'], 10, 4);
        add_filter('woocommerce_transactional_emails_for_block_editor', [self::class, 'blockEditor']);
    }

    public static function template(string $located, string $name): string
    {
        return in_array($name, self::TEMPLATES, true) ? dirname(__DIR__, 2) . '/templates/emails/account-welcome.php' : $located;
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
        return is_array($ids) ? array_values(array_filter($ids, static fn ($id): bool => self::ID !== $id)) : $ids;
    }

    /**
     * The subject in the customer's language; one staff wrote in WooCommerce's settings stays.
     *
     * @param mixed $subject
     * @param mixed $user
     * @param mixed $email
     * @return mixed
     */
    public static function subject($subject, $user = null, $email = null)
    {
        $written = self::ours($email) ? trim((string) $email->get_option('subject', '')) : '';
        if (! self::ours($email) || ! $user instanceof \WP_User || ('' !== $written && $written !== trim((string) $email->get_default_subject()))) {
            return $subject;
        }

        return Welcome::during(self::language($user), static fn (): string => _x('Welcome to Mizzey', 'email subject', 'mizzey-site'));
    }

    private static function language(\WP_User $user): string
    {
        return LanguagePreference::valid(get_user_meta($user->ID, LanguagePreference::META, true)) ?? LanguagePreference::current();
    }

    /** The email for an account in the customer's language; $setPassword is WooCommerce's link when it made the password. */
    public static function render(\WP_User $user, string $setPassword, bool $plain): string
    {
        return Welcome::during(self::language($user), static function () use ($user, $setPassword, $plain): string {
            $facts = self::facts($user, $setPassword);

            return $plain ? self::plain($facts) : self::html($facts);
        });
    }

    /**
     * What the email says, read in the language of the moment.
     *
     * @return array<string, mixed>
     */
    public static function facts(\WP_User $user, string $setPassword): array
    {
        $locale = determine_locale();

        return [
            'language'     => str_starts_with($locale, 'ar') ? 'ar' : 'en',
            'first_name'   => trim((string) $user->first_name),
            'account'      => (string) wc_get_page_permalink('myaccount'),
            'password_url' => $setPassword,
            'gift'         => self::gift($user->ID),
            'currency'     => html_entity_decode((string) get_woocommerce_currency_symbol(get_woocommerce_currency()), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'decimals'     => (int) wc_get_price_decimals(),
        ];
    }

    /**
     * The customer's welcome gift while they can still use it: not expired, not used, and not to someone who has already
     * ordered (BR-001); null otherwise.
     *
     * @return array{type: string, amount: float, code: string, minimum: float, maximum: float|null, days: int|null}|null
     */
    public static function gift(int $userId): ?array
    {
        $code   = $userId > 0 ? WelcomeDiscount::codeFor($userId) : null;
        $coupon = $code !== null ? new \WC_Coupon($code) : null;
        if (! $coupon instanceof \WC_Coupon || ! $coupon->get_id()) {
            return null;
        }
        $expires = $coupon->get_date_expires();
        $left    = $expires ? $expires->getTimestamp() - time() : null;
        $account = get_userdata($userId);
        if (($left !== null && $left <= 0) || ! $account instanceof \WP_User || WelcomeDiscount::hasOrdered($account)) {
            return null;
        }

        return [
            'type'    => $coupon->is_type('percent') ? 'percent' : 'fixed',
            'amount'  => (float) $coupon->get_amount(),
            'code'    => $code,
            'minimum' => (float) $coupon->get_minimum_amount(),
            'maximum' => PromotionSettings::maxDiscount($coupon),
            'days'    => $left !== null ? max(1, (int) ceil($left / DAY_IN_SECONDS)) : null,
        ];
    }

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $language = (string) $f['language'];
        $title    = self::title((string) $f['first_name']);
        $body     = Layout::status('status-welcome')
            . Layout::heading($language, $title)
            . Layout::text($language, self::lead(), 'lead', 12, 0, 0)
            . Layout::button($language, __('Go to your account', 'mizzey-site'), (string) $f['account'])
            . ('' !== (string) $f['password_url'] ? Layout::link($language, __('Set your password', 'mizzey-site'), (string) $f['password_url']) : '')
            . (is_array($f['gift']) ? self::panel($f, $f['gift']) : '');

        return Layout::html($language, $title, $body, '', true, _x('Your account is ready.', 'email preview line', 'mizzey-site'));
    }

    /** @param array<string, mixed> $f */
    public static function plain(array $f): string
    {
        $lines = [self::title((string) $f['first_name']), '', self::lead(), '', Layout::plainLink(__('Go to your account', 'mizzey-site'), (string) $f['account'])];
        if ('' !== (string) $f['password_url']) {
            $lines[] = Layout::plainLink(__('Set your password', 'mizzey-site'), (string) $f['password_url']);
        }
        if (is_array($f['gift'])) {
            array_push($lines, '', __('A gift for your first order', 'mizzey-site'), self::value($f, $f['gift'], false), self::code($f['gift']));
            foreach (self::terms($f, $f['gift'], false) as $term) {
                $lines[] = '- ' . $term;
            }
        }

        return Layout::plain((string) $f['language'], implode("\n", $lines));
    }

    private static function title(string $first): string
    {
        /* translators: %s: the customer's first name. */
        return '' !== $first ? sprintf(__('Welcome to Mizzey, %s.', 'mizzey-site'), $first) : __('Welcome to Mizzey.', 'mizzey-site');
    }

    private static function lead(): string
    {
        return __('Originals from brands you know, chosen with care and delivered across Egypt. Your account is ready.', 'mizzey-site');
    }

    /**
     * The gift panel as drawn: the title, what it gives, the code on its dashed chip (left to right in Arabic too, on one
     * line; email.css narrows the chip at 600 and under) and the terms with a tick each.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed> $gift
     */
    private static function panel(array $f, array $gift): string
    {
        $language = (string) $f['language'];
        $font     = Layout::font($language);
        $align    = Layout::rtl($language) ? 'right' : 'left';
        $rows     = '';
        foreach (self::terms($f, $gift, true) as $term) {
            $rows .= '<tr><td width="20" style="width:20px;padding:4px 0;vertical-align:top;line-height:0;">'
                . sprintf('<img class="mz-lt" src="%s" width="16" height="16" alt="" style="display:inline-block;width:16px;height:16px;margin-top:5px;border:0;max-width:16px;max-height:16px;white-space:nowrap;font-size:10px;line-height:16px;">', esc_url(Layout::image('check')))
                . sprintf('<img class="mz-dk" src="%s" width="16" height="16" alt="" style="display:none;width:16px;height:16px;margin-top:5px;border:0;mso-hide:all;max-width:16px;max-height:16px;white-space:nowrap;font-size:10px;line-height:16px;">', esc_url(Layout::image('check-dark')))
                . sprintf('</td><td class="mz-muted" style="padding:4px 0;font-family:%s;font-size:14px;line-height:20px;color:%s;text-align:%s;">%s</td></tr>', $font, Layout::MUTED, $align, $term);
        }

        return sprintf('<div class="mz-box" style="margin-top:24px;padding:16px;border-radius:16px;background:%s;text-align:center;">', Layout::QUIET)
            . sprintf('<p class="mz-ink" style="margin:0;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;">%s</p>', $font, Layout::INK, esc_html__('A gift for your first order', 'mizzey-site'))
            . sprintf('<p class="mz-amt" style="margin:4px 0 0;font-family:%s;font-size:28px;line-height:36px;font-weight:900;color:%s;">%s</p>', $font, Layout::INDIGO, self::value($f, $gift, true))
            . sprintf('<p style="margin:12px 0 0;"><span class="mz-gift" dir="ltr" style="display:inline-block;padding:8px 24px;border:2px dashed %1$s;border-radius:12px;background:%2$s;font-family:Inter,Arial,Helvetica,sans-serif;font-size:18px;line-height:24px;font-weight:bold;letter-spacing:.08em;color:%1$s;white-space:nowrap;unicode-bidi:isolate;">%3$s</span></p>', Layout::INDIGO, Layout::WHITE, esc_html(self::code($gift)))
            . ('' !== $rows ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:16px auto 0;border-collapse:collapse;">' . $rows . '</table>' : '')
            . '</div>';
    }

    /**
     * The code as shown: upper case, as WooCommerce reads a coupon code in any case.
     *
     * @param array<string, mixed> $gift
     */
    private static function code(array $gift): string
    {
        return strtoupper((string) $gift['code']);
    }

    /**
     * "10% off" or "EGP 150 off"; escaped when $html.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed> $gift
     */
    private static function value(array $f, array $gift, bool $html): string
    {
        if ('percent' === $gift['type']) {
            $figure = rtrim(rtrim(number_format((float) $gift['amount'], 2, '.', ''), '0'), '.');
            /* translators: %s: a percentage, such as 10. */
            $words = sprintf(__('%s%% off', 'mizzey-site'), $figure);

            return $html ? esc_html($words) : $words;
        }
        /* translators: %s: an amount of money, such as EGP 150. */
        $words = __('%s off', 'mizzey-site');

        return sprintf($html ? esc_html($words) : $words, OrderConfirmed::money($f, (float) $gift['amount'], $html));
    }

    /**
     * The gift's terms, each only where it applies; escaped when $html.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed> $gift
     * @return list<string>
     */
    private static function terms(array $f, array $gift, bool $html): array
    {
        $terms = [$html ? esc_html__('One use, on your first order', 'mizzey-site') : __('One use, on your first order', 'mizzey-site')];
        if ((float) $gift['minimum'] > 0) {
            /* translators: %s: the smallest order total the gift works on, such as EGP 500. */
            $words   = __('Orders over %s', 'mizzey-site');
            $terms[] = sprintf($html ? esc_html($words) : $words, OrderConfirmed::money($f, (float) $gift['minimum'], $html));
        }
        if (null !== ($gift['maximum'] ?? null)) {
            /* translators: %s: the most the gift takes off an order, such as EGP 200. */
            $words   = __('Up to %s off', 'mizzey-site');
            $terms[] = sprintf($html ? esc_html($words) : $words, OrderConfirmed::money($f, (float) $gift['maximum'], $html));
        }
        if (null !== $gift['days']) {
            $days = (int) $gift['days'];
            /* translators: %d: how many days the gift can still be used. */
            $words   = sprintf(_n('Valid for %d day', 'Valid for %d days', $days, 'mizzey-site'), $days);
            $terms[] = $html ? esc_html($words) : $words;
        }

        return $terms;
    }

    /** @param mixed $email */
    private static function ours($email): bool
    {
        return $email instanceof \WC_Email && self::ID === $email->id;
    }
}
