<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Security\EmailCap;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * The shared registration and email-change code step (specs/068 slices 4 and 5, FR-006/007).
 *
 * Create an account no longer creates the customer. Once WooCommerce's own checks and the card's (the terms box, the
 * signup check, the mobile number) have passed, intercept() holds the registration (PendingRegistration::hold), keeps
 * the browser's token and the form's values in its WooCommerce session, and sends the browser to the code step
 * (post, redirect, get). handle() answers the step's own form: Confirm, Send a new code and Use a different email. The
 * right code creates the customer, signs them in and leaves a one-time mark for the confirmed moment; the account page
 * shows it once (confirmed()), with the address the shopper was going to.
 *
 * The code itself is never kept here, logged or shown: only the email carries it.
 */
final class CodeStep
{
    public const FIELD   = 'mizzey_code';
    public const DO      = 'mizzey_code_do';
    public const NONCE   = 'mizzey-code-nonce';
    /** The email change's request id, which its code form carries. */
    public const CHANGE  = 'mizzey_change_id';
    /**
     * Begins with "woocommerce" so WooCommerce ties the signed-out nonce to this browser's session
     * (nonce_user_logged_out), as SignInLink's does: a nonce from another browser's page is refused.
     */
    public const ACTION  = 'woocommerce-mizzey-code';
    public const STEP    = 'step';
    public const SESSION = 'mizzey_code_step';
    public const KEPT    = 'mizzey_code_kept';
    public const META    = 'mizzey_code_confirmed';
    /** How long the confirmed moment waits to be shown, in seconds. */
    public const SHOW    = 600;

    /** A refusal answered in this request (retry, limited or malformed), shown without writing anything. */
    private static ?string $refused = null;

    /** The confirmed moment read in this request, so it is shown however many times the template asks. */
    private static ?array $confirmed = null;

    private static function driver(): CodeDriver
    {
        return is_user_logged_in() ? new EmailChangeCodeDriver() : new RegistrationCodeDriver();
    }

    public static function register(): void
    {
        // After RegistrationForm::checked (registered earlier, also last), so it has noted the address first.
        add_filter('woocommerce_process_registration_errors', [self::class, 'intercept'], PHP_INT_MAX, 4);
        add_action('template_redirect', [self::class, 'handle'], 6);
    }

    /**
     * Holds a registration every check passed, and sends the browser to the code step. A refusal of the hold becomes
     * WooCommerce's own error, so WooCommerce shows it and never creates the customer.
     *
     * @param mixed $errors
     * @param mixed $username
     * @param mixed $password
     * @param mixed $email
     * @return mixed
     */
    public static function intercept($errors, $username = '', $password = '', $email = '')
    {
        if (! $errors instanceof WP_Error || $errors->has_errors()) {
            return $errors;
        }
        if (! self::session()) {
            // No session to hold the step in: refused, never created at once (FR-001).
            $errors->add('mizzey_code_step', self::refusal('', ''));
            return $errors;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the registration form's nonce.
        $consent = isset($_POST[MarketingConsent::FIELD]) && is_string($_POST[MarketingConsent::FIELD]) && 'yes' === sanitize_text_field(wp_unslash($_POST[MarketingConsent::FIELD]));
        $return  = isset($_POST['redirect']) && is_string($_POST['redirect']) ? esc_url_raw(wp_unslash($_POST['redirect'])) : AccountAccess::returnTo();
        // phpcs:enable
        // Only an address on this site is held and returned to.
        $return  = (string) wp_validate_redirect($return, '');
        $address = (string) sanitize_email(is_string($email) ? $email : '');
        // Create account asks the first and last name, the email, the password and the terms (the owner's ruling of 19
        // December 2026; RegistrationForm::names() refused it without both names). The names are carried with the
        // held sign-up, as the email and password are, and set on the account when the code makes it. A phone posted
        // with it is not taken: it is asked after the account is made (CompleteProfile).
        $names   = RegistrationForm::postedNames();
        $name    = trim($names['first'] . ' ' . $names['last']);
        $phone   = '';
        $step    = self::step();
        // Asked before hold(), so the request that takes the cap's last allowance still reads as sent.
        $closed  = EmailCap::closed(EmailCap::SIGNUP);
        $token   = PendingRegistration::hold([
            'email'      => $address,
            'password'   => is_string($password) ? $password : '',
            'first_name' => $names['first'],
            'last_name'  => $names['last'],
            'phone'      => $phone,
            'consent'    => $consent,
            'terms'      => RegistrationForm::consent(),
            'language'   => LanguagePreference::current(),
            'return'     => $return,
        ], null !== $step && strtolower($step['email']) === strtolower($address) ? $step['token'] : '');
        if ($token instanceof WP_Error) {
            $errors->add((string) $token->get_error_code(), self::refusal((string) $token->get_error_code(), $address));
            return $errors;
        }
        // Busy whenever the sign-up cap is closed (spec 070, FR-004), also when hold() kept another browser's live
        // code and sent nothing, so an address with a hold reads the same as a fresh one.
        self::keep([
            'email'  => $address,
            'token'  => $token,
            'at'     => EmailCode::now(),
            'return' => $return,
            'kept'   => ['email' => $address, 'name' => $name, 'first' => $names['first'], 'last' => $names['last'], 'phone' => $phone, 'consent' => $consent],
        ] + (EmailCap::refused() || $closed ? ['notice' => ['kind' => 'busy']] : []));
        wp_safe_redirect(self::url($return));
        exit;
    }

    /** Answers the selected driver's code form: Confirm, Send a new code or Use a different email. */
    public static function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified below, before anything is done.
        $driver = self::driver();
        if (! function_exists('is_account_page') || ! is_account_page() || ! isset($_POST[self::DO]) || ! self::session()
            || (is_user_logged_in() && ! InPlace::allowedEndpoint())) {
            return;
        }
        // Every posted value is capped before it is read further: a longer one is refused, never trimmed into another.
        $do     = self::posted(self::DO, 16);
        $nonce  = self::posted(self::NONCE, 64);
        $change = self::posted(self::CHANGE, 64);
        $input  = self::posted(self::FIELD, 64);
        // phpcs:enable
        $step = $driver->step();
        if (null === $step) {
            wp_safe_redirect(is_user_logged_in() ? wc_get_account_endpoint_url('edit-account') : self::formUrl(''));
            exit;
        }
        if (! InPlace::sameOrigin() || null === $nonce || ! wp_verify_nonce(sanitize_text_field($nonce), self::ACTION)) {
            // A post from another site is refused like a stale form: the step again with the retry notice.
            self::refuse($driver, $step, 'retry');
            return;
        }
        $do = null === $do ? '' : sanitize_key($do);
        if (! in_array($do, ['confirm', 'resend', 'cancel'], true)) {
            self::refuse($driver, $step, 'retry');
            return;
        }
        // The email change's form names the request it was drawn for: a form for a request since replaced or ended acts
        // on nothing (EmailChange checks it again under the account's lock).
        if (is_string($step['change'] ?? null) && '' !== $step['change'] && (null === $change || ! hash_equals($step['change'], $change))) {
            self::refuse($driver, $step, 'retry');
            return;
        }
        // Counted per account and network address, as the profile's own changes are (Profile::admit).
        $refused = is_user_logged_in() ? Profile::admit(['resend' => 'send', 'confirm' => 'confirm', 'cancel' => 'cancel'][$do]) : '';
        if ('' !== $refused) {
            self::refuse($driver, $step, $refused);
            return;
        }
        if ('cancel' === $do) {
            // Returns only when nothing was ended (a confirmation still running, or a request replaced meanwhile).
            $driver->cancel($step);
            self::refuse($driver, $step, 'retry');
            return;
        }
        if ('resend' === $do) {
            $driver->send($step);
            $step['at'] = EmailCode::now();
            unset($step['gone']);
            // Past the store-wide cap on email codes (spec 070, FR-004) nothing was sent: say so, never "sent".
            self::answer($step, ['kind' => EmailCap::refused() ? 'busy' : 'sent']);
        }
        if (null === $input) {
            self::refuse($driver, $step, 'malformed');
            return;
        }
        $outcome = $driver->verify($step, $input);
        if ((CodeOutcome::CONFIRMED === $outcome->status && $outcome->userId > 0) || CodeOutcome::REFUSED === $outcome->status) {
            $driver->finish($step, $outcome);
        }
        $notice = match ($outcome->status) {
            // The digits the shopper typed stay in the boxes, as drawn (never the code itself), for a wrong code and for
            // one too short alike.
            CodeOutcome::WRONG     => ['kind' => 'wrong', 'tries' => $outcome->triesLeft, 'typed' => preg_match('/^\d{6}$/', trim($input)) ? trim($input) : ''],
            CodeOutcome::MALFORMED => ['kind' => 'malformed', 'typed' => preg_match('/^\d{1,5}$/', trim($input)) ? trim($input) : ''],
            default                => ['kind' => ''],
        };
        if (CodeOutcome::INVALID === $outcome->status) {
            // No hold this browser owns (used, removed, replaced, or never made): shown as an expired code, which
            // tells no other browser whether a hold exists. Send a new code starts it again.
            $step['gone'] = true;
        }
        self::answer($step, $notice);
    }

    /**
     * What the selected driver's code step shows, or null without a step this browser/account owns.
     * `view`: default, expired or locked; `notice`: wrong, sent, malformed, retry, limited or ''; `change`: the email change's request id, or ''; `wait`: seconds before a new
     * code can be asked for; `locked`: seconds before a code can be tried again.
     *
     * @return array{email: string, masked: string, name: string, view: string, notice: string, tries: int, typed: string, wait: int, locked: int, return: string, change: string}|null
     */
    public static function state(): ?array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show, nothing is changed.
        if (is_user_logged_in() ? ! InPlace::allowedEndpoint() : (! isset($_GET[self::STEP]) || 'code' !== $_GET[self::STEP])) {
            return null;
        }
        $driver = self::driver();
        $step = $driver->step();
        if (null === $step) {
            return null;
        }
        $now    = EmailCode::now();
        $owned = $step['owned'];
        $code = $step['code'];
        $locked = EmailCode::lockedFor($step['email']);
        $view   = 'default';
        if ($locked > 0) {
            $view = 'locked';
        } elseif (! empty($step['gone']) || (! $owned && ! self::recent($step, $now))) {
            // A code was refused with no hold or code this browser owns (it was used, removed or replaced, or the
            // step was started again inside the wait): nothing to confirm, as an expired code is.
            $view = 'expired';
        } elseif (null !== $code && ((int) ($code['until'] ?? 0) <= $now || (int) ($code['tries'] ?? 0) <= 0)) {
            $view = 'expired';
        }
        $notice = (array) ($step['notice'] ?? []);
        if (null !== self::$refused) {
            // A refusal made in this request is shown from it alone: nothing was written for it.
            $notice = ['kind' => self::$refused];
        } elseif ([] !== $notice) {
            // A notice is shown once; a refresh shows the step as it stands.
            unset($step['notice']);
            $driver->keep($step);
        }
        $kind = (string) ($notice['kind'] ?? '');
        if ('sent' === $kind && ! $owned && 'locked' !== $view) {
            // Send a new code with no hold this browser owns sent nothing: never "sent", the step's expired state.
            $view = 'expired';
            $kind = '';
        }
        if ('locked' === $view || ('expired' === $view && 'wrong' === $kind)) {
            $kind = '';
        }

        return [
            'context' => is_user_logged_in() ? 'email_change' : 'registration',
            'email'  => $step['email'],
            'masked' => self::mask($step['email']),
            'name'   => (string) ($step['kept']['name'] ?? ''),
            'view'   => $view,
            'notice' => $kind,
            'tries'  => (int) ($notice['tries'] ?? 0),
            'typed'  => in_array($kind, ['wrong', 'malformed'], true) ? (string) ($notice['typed'] ?? '') : '',
            'wait'   => 'locked' === $view ? 0 : max(0, (int) $step['at'] + EmailCode::WAIT - $now),
            'locked' => $locked,
            'return' => $step['return'],
            'change' => is_string($step['change'] ?? null) ? $step['change'] : '',
        ];
    }

    /**
     * The form's values kept by Use a different email (never the password), shown once, or an empty array.
     *
     * @return array{email?: string, name?: string, first?: string, last?: string, phone?: string, consent?: bool}
     */
    public static function kept(): array
    {
        static $kept = null;
        if (null !== $kept) {
            return $kept;
        }
        $kept = [];
        if (is_user_logged_in() || ! self::session()) {
            return $kept;
        }
        $stored = WC()->session->get(self::KEPT, null);
        if (is_array($stored)) {
            WC()->session->__unset(self::KEPT);
            // Only in the browser that kept them: a session copied to another browser carries none.
            if (self::sid() === ($stored['sid'] ?? null)) {
                unset($stored['sid']);
                $kept = $stored;
            }
        }
        return $kept;
    }

    /**
     * The confirmed moment for the signed-in customer, once, within ten minutes of the code: the address they were
     * going to (or the shop) and their name. Null otherwise.
     *
     * @return array{return: string, name: string, notice: string, since: string}|null
     */
    public static function confirmed(): ?array
    {
        if (null !== self::$confirmed) {
            return self::$confirmed;
        }
        $id = get_current_user_id();
        if ($id <= 0) {
            return null;
        }
        $mark = get_user_meta($id, self::META, true);
        if (! is_array($mark)) {
            return null;
        }
        delete_user_meta($id, self::META);
        if ((int) ($mark['until'] ?? 0) < EmailCode::now()) {
            return null;
        }
        $user   = get_userdata($id);
        $return = (string) wp_validate_redirect((string) ($mark['return'] ?? ''), '');
        $name   = $user instanceof \WP_User ? trim((string) $user->first_name . ' ' . (string) $user->last_name) : '';
        self::$confirmed = [
            'return' => '' !== $return ? $return : (string) (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/')),
            'name'   => $name,
            'notice' => CodeOutcome::PHONE_DROPPED === ($mark['notice'] ?? '') ? __('The mobile number you gave is already used by another account, so we did not add it to yours.', 'mizzey-site') : '',
            'since'  => $user instanceof \WP_User ? (string) wp_date(_x('F Y', 'the month and year an account was made', 'mizzey-site'), (int) strtotime($user->user_registered . ' UTC')) : '',
        ];
        return self::$confirmed;
    }

    /** An address as the step shows it: the first character, three stars and the domain (n***@gmail.com). */
    public static function mask(string $email): string
    {
        $at = strrpos($email, '@');
        if (false === $at || $at < 1) {
            return '';
        }
        return mb_substr($email, 0, 1) . '***' . substr($email, $at);
    }

    /** The message for a wrong code, with the tries left. */
    public static function wrongMessage(int $tries): string
    {
        /* translators: %d: how many more codes can be tried. */
        return sprintf(_n('That code is not right. You have %d try left.', 'That code is not right. You have %d tries left.', $tries, 'mizzey-site'), $tries);
    }

    /** The answer when the code step's form expired, or a code was not six digits. */
    public static function noticeMessage(string $kind): string
    {
        return match ($kind) {
            'sent'      => __('We sent a new code. The earlier code no longer works.', 'mizzey-site'),
            'malformed' => __('Enter the 6-digit code from the email.', 'mizzey-site'),
            'retry'     => __('This page has been open a long time. Reload it and try again.', 'mizzey-site'),
            'limited'   => __('Too many changes in a short time. Please wait a few minutes and try again.', 'mizzey-site'),
            'expired'   => __('This code has expired. A code works for 10 minutes.', 'mizzey-site'),
            'busy'      => EmailCap::message(),
            default     => '',
        };
    }

    /** WooCommerce's own message for a refused registration, as its form would show it. */
    public static function refusal(string $code, string $email): string
    {
        // WooCommerce's own words, each its own statement, so the store-words reader keeps the two text domains apart.
        if ('registration-error-invalid-email' === $code) {
            // C1-Sign-Up-Flow's sentence, the same as the meter's form shows before it posts.
            return __('Enter an email address in the format name@example.com.', 'mizzey-site');
        }
        if ('registration-error-email-exists' === $code) {
            // Word for word as wc_create_new_customer() writes it, so RegistrationForm::inUseNotice() still finds it.
            /* translators: %s: the email address. */
            return sprintf(esc_html__('An account is already registered with %s. Please log in or use a different email address.', 'woocommerce'), esc_html($email));
        }
        if ('registration-error-missing-password' === $code) {
            return __('Please create a password for your account.', 'woocommerce');
        }
        if ('mizzey_phone_invalid' === $code) {
            // The +20 field's own sentence (PhoneWords): the typed number is not known here (a held sign-up, or the
            // lookup limit that reads as any invalid number), so the length sentence, which fits every refusal.
            return PhoneWords::digits();
        }
        if ('mizzey_phone_in_use' === $code) {
            return PhoneWords::taken();
        }
        return __('Your account could not be created. Please try again.', 'mizzey-site');
    }

    /** Whether the step was answered within the wait, when a browser without a hold of its own is told nothing yet. */
    private static function recent(array $step, int $now): bool
    {
        return $now - (int) $step['at'] < EmailCode::lifetime();
    }

    /** Keeps the step with a notice, and shows it again (post, redirect, get). */
    /**
     * Refuses a code post. Signed in, the step is shown again from this request with the notice, and nothing is kept:
     * a refused post writes nothing. The sign-up step keeps its post, redirect, get answer.
     */
    private static function refuse(CodeDriver $driver, array $step, string $kind): void
    {
        if (! is_user_logged_in()) {
            self::answer($step, ['kind' => $kind]);
        }
        self::$refused = $kind;
    }

    /** A posted string no longer than $max characters, '' when absent, null when it is not a string or too long. */
    private static function posted(string $name, int $max): ?string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only to be checked; handle() verifies the nonce.
        $value = $_POST[$name] ?? '';
        if (! is_string($value)) {
            return null;
        }
        $value = wp_unslash($value);

        return strlen($value) > $max ? null : $value;
    }

    private static function answer(array $step, array $notice): void
    {
        $step['notice'] = $notice;
        $driver = self::driver();
        $driver->keep($step);
        wp_safe_redirect($driver->url($step));
        exit;
    }

    /** The code step's address, carrying the checked return address. */
    public static function url(string $return): string
    {
        $args = ['tab' => 'register', self::STEP => 'code'];
        if ('' !== $return) {
            $args['redirect_to'] = rawurlencode($return);
        }
        return add_query_arg($args, wc_get_page_permalink('myaccount'));
    }

    /** The registration form's address, carrying the checked return address. */
    public static function formUrl(string $return): string
    {
        $args = ['tab' => 'register'];
        if ('' !== $return) {
            $args['redirect_to'] = rawurlencode($return);
        }
        return add_query_arg($args, wc_get_page_permalink('myaccount'));
    }

    /**
     * This browser's step, or null.
     *
     * @return array{email: string, token: string, at: int, return: string, kept: array<string,mixed>, notice?: array<string,mixed>, gone?: bool}|null
     */
    public static function step(): ?array
    {
        if (! self::session()) {
            return null;
        }
        $step = WC()->session->get(self::SESSION, null);
        if (! is_array($step) || ! is_string($step['email'] ?? null) || ! is_string($step['token'] ?? null) || '' === $step['token']) {
            return null;
        }
        if (self::sid() !== ($step['sid'] ?? null)) {
            // Kept under another session id: the session was copied into this browser (WooCommerce's ?session= gives
            // a copy a new id), so the step is not this browser's.
            return null;
        }
        return [
            'email'  => (string) $step['email'],
            'token'  => (string) $step['token'],
            'at'     => (int) ($step['at'] ?? 0),
            'return' => (string) ($step['return'] ?? ''),
            'kept'   => is_array($step['kept'] ?? null) ? $step['kept'] : [],
        ] + (is_array($step['notice'] ?? null) ? ['notice' => $step['notice']] : []) + (! empty($step['gone']) ? ['gone' => true] : []);
    }

    /** Keeps the step in this browser's WooCommerce session, stored now, before the redirect is answered. */
    public static function keep(array $step): void
    {
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
        $step['sid'] = self::sid();
        WC()->session->set(self::SESSION, $step);
        self::save();
    }

    /** Keeps the form's values for Use a different email, under this session's id. */
    public static function keepValues(array $kept): void
    {
        $kept['sid'] = self::sid();
        WC()->session->set(self::KEPT, $kept);
        self::save();
    }

    /** The WooCommerce session's customer id, which a copy of the session never shares. */
    private static function sid(): string
    {
        return (string) WC()->session->get_customer_id();
    }

    public static function clear(): void
    {
        WC()->session->__unset(self::SESSION);
        self::save();
    }

    private static function save(): void
    {
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }
    }

    private static function session(): bool
    {
        if (! function_exists('WC')) {
            return false;
        }
        if (null === WC()->session && method_exists(WC(), 'initialize_session')) {
            WC()->initialize_session();
        }
        return null !== WC()->session;
    }
}
