<?php
/** @package MizzeySite */
declare(strict_types=1);
namespace MizzeySite\Accounts;
defined('ABSPATH') || exit;

/** WooCommerce owns the save, nonce and current user. Only the new email waits (069 AC-2, 068 FR-007). */
final class Profile
{
    private const SUCCESS = 'mizzey_profile_success';
    /** The refused new email, kept for the page after WooCommerce's redirect (never in the address). */
    private const EMAIL_ERROR = 'mizzey_profile_email_error';
    private const FIELDS = ['account_first_name', 'account_last_name', 'billing_phone', 'account_display_name',
        'account_email', 'password_current', 'password_1', 'password_2'];
    private static array $errors = [];
    private static array $kept = [];
    private static string $notice = '';
    private static string $email = '';
    private static ?string $phoneLock = null;
    private static bool $posted = false;
    /** Error notices queued before this form was posted (a cart message, ...): not the form's, given back after it. */
    private static array $stale = [];

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'guard'], -1);
        add_action('woocommerce_save_account_details_errors', [self::class, 'validate'], PHP_INT_MAX, 2);
        add_action('woocommerce_save_account_details', [self::class, 'saved']);
        add_action('template_redirect', [self::class, 'collect'], 11);
        add_filter('woocommerce_add_success', [self::class, 'nativeSuccess']);
        add_action('shutdown', [self::class, 'unlock']);
    }

    public static function value(string $name): string
    {
        // Read only. guard()/WooCommerce check the nonce before validate() or saved() does any work.
        return isset($_POST[$name]) && is_string($_POST[$name]) ? (string) wp_unslash($_POST[$name]) : '';
    }

    public static function guard(): void
    {
        if ('save_account_details' !== self::value('action')) { return; }
        if (! InPlace::allowedEndpoint()) {
            // Only the Profile page saves account details.
            unset($_POST['action']);
            return;
        }
        self::$posted = true;
        self::$stale = wc_get_notices('error');
        if ([] !== self::$stale) {
            $all = wc_get_notices();
            unset($all['error']);
            WC()->session->set('wc_notices', $all);
        }
        if (! InPlace::sameOrigin() || ! wp_verify_nonce(self::value('save-account-details-nonce'), 'save_account_details')) {
            // Refused like any form whose page is stale: the form again with the retry notice, nothing saved.
            self::$notice = CodeStep::noticeMessage('retry');
            unset($_POST['action']);
            return;
        }
        foreach (self::FIELDS as $field) {
            if (isset($_POST[$field]) && ! is_string($_POST[$field])) { $_POST[$field] = ''; }
        }
    }

    /** Native errors are mapped to fields, then left in place until WooCommerce has refused its save. */
    public static function validate(\WP_Error $errors, object $user): void
    {
        if (! self::$posted || (int) $user->ID !== get_current_user_id()) { return; }
        self::nativeErrors($errors);
        self::passwordFields();
        self::phoneError();
        if ([] !== self::$errors || '' !== self::$notice) {
            $errors->add('mizzey_profile_fields', __('Check the marked fields.', 'mizzey-site'));
            self::unlock();
            return;
        }
        $current = wp_get_current_user();
        if (isset($user->user_email) && strtolower($user->user_email) !== strtolower($current->user_email)) {
            self::$email = $user->user_email;
            // Never let the native update change either account or billing email before the code.
            $user->user_email = $current->user_email;
        }
    }

    private static function nativeErrors(\WP_Error $errors): void
    {
        $native = [
            'account_first_name' => __('Enter your first name.', 'mizzey-site'),
            'account_last_name' => __('Enter your last name.', 'mizzey-site'),
            'account_display_name' => __('Enter your display name.', 'mizzey-site'),
            'account_email' => __('Enter an email address in the format name@example.com.', 'mizzey-site'),
        ];
        foreach ($native as $field => $message) {
            if ('' === trim(self::value($field))) { self::$errors[$field] = $message; }
        }
        // WooCommerce's own sentences (its text domain, as it queues them), each mapped to its field below.
        $theirs = [
            'display' => __('Display name cannot be changed to email address due to privacy concern.', 'woocommerce'),
            'invalid' => __('Please provide a valid email address.', 'woocommerce'),
            'taken' => __('This email address is already registered.', 'woocommerce'),
            'all' => __('Please fill out all password fields.', 'woocommerce'),
            'current' => __('Please enter your current password.', 'woocommerce'),
            'wrong' => __('Your current password is incorrect.', 'woocommerce'),
            'again' => __('Please re-enter your password.', 'woocommerce'),
            'mismatch' => __('New passwords do not match.', 'woocommerce'),
        ];
        // ... said in our words.
        $known = [
            $theirs['display'] => ['account_display_name', __('Use a name here, not an email address.', 'mizzey-site')],
            $theirs['invalid'] => ['account_email', $native['account_email']],
            $theirs['taken'] => ['account_email', __('This email address is already registered.', 'mizzey-site')],
            $theirs['all'] => ['password_1', __('Choose a password.', 'mizzey-site')],
            $theirs['current'] => ['password_current', __('Enter your current password to change it.', 'mizzey-site')],
            $theirs['wrong'] => ['password_current', __('Your current password isn’t correct.', 'mizzey-site')],
            $theirs['again'] => ['password_2', __('Confirm your new password.', 'mizzey-site')],
            $theirs['mismatch'] => ['password_2', __('This doesn’t match the new password.', 'mizzey-site')],
        ];
        foreach (wc_get_notices('error') as $notice) {
            $text = (string) $notice['notice'];
            $id = (string) ($notice['data']['id'] ?? '');
            if (isset($known[$text])) {
                [$field, $message] = $known[$text];
                self::$errors[$field] ??= $message;
            } elseif (isset($native[$id])) {
                self::$errors[$id] ??= $native[$id];
            } else {
                self::$notice = self::failed();
            }
        }
        foreach ($errors->get_error_codes() as $code) {
            if (PasswordRules::CODE === $code) {
                self::$errors['password_1'] = $errors->get_error_message($code);
            } else {
                self::$notice = self::failed();
            }
        }
    }

    /** Native validation stops at the first password problem; the board marks each missing/mismatched field. */
    private static function passwordFields(): void
    {
        $current = self::value('password_current');
        $new = self::value('password_1');
        $confirm = self::value('password_2');
        if ('' === $current && '' === $new && '' === $confirm) { return; }
        if ('' === $current) { self::$errors['password_current'] = __('Enter your current password to change it.', 'mizzey-site'); }
        if ('' === $new) { self::$errors['password_1'] = __('Choose a password.', 'mizzey-site'); }
        if ('' === $confirm) {
            self::$errors['password_2'] = __('Confirm your new password.', 'mizzey-site');
        } elseif ($new !== $confirm) {
            self::$errors['password_2'] = __('This doesn’t match the new password.', 'mizzey-site');
        }
    }

    /** A number is judged only when it changes: the customer's own saved number always saves again as it is. */
    private static function phoneError(): void
    {
        $phone = trim(self::value(PhoneSignIn::FIELD));
        if ('' === $phone) { return; }
        $normal = PhoneSignIn::normalise($phone);
        if (null !== $normal && $normal === PhoneSignIn::normalise((string) get_user_meta(get_current_user_id(), PhoneSignIn::FIELD, true))) {
            return;
        }
        if (null === $normal || ! EmailCode::lookup()) {
            // Past the lookup limit every number reads as invalid, so the field cannot be used to find accounts.
            self::$errors[PhoneSignIn::FIELD] = __('Please enter a mobile number such as 01012345678.', 'mizzey-site');
            return;
        }
        // The same number lock as PhoneSignIn's claim, held until the native save has written its phone.
        global $wpdb;
        $lock = PhoneSignIn::lockName($normal);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            self::$errors[PhoneSignIn::FIELD] = CodeStep::noticeMessage('retry');
            return;
        }
        self::$phoneLock = $lock;
        $holder = PhoneSignIn::holder($normal);
        if ((null !== $holder && $holder !== get_current_user_id()) || PhoneSignIn::reserved($normal)) {
            self::$errors[PhoneSignIn::FIELD] = __('This mobile number is already used by another account.', 'mizzey-site');
        }
    }

    public static function saved(int $id): void
    {
        if (! self::$posted || $id !== get_current_user_id()) { return; }
        $normal = PhoneSignIn::normalise(trim(self::value(PhoneSignIn::FIELD)));
        null === $normal ? delete_user_meta($id, PhoneSignIn::FIELD) : update_user_meta($id, PhoneSignIn::FIELD, $normal);
        self::unlock();
        self::restoreStale();
        $password = '' !== self::value('password_1');
        if ('' === self::$email) {
            self::success($password ? 'password' : 'details');
            return;
        }
        EmailChangeCodeDriver::reset();
        $requested = EmailChange::request($id, self::$email);
        if ($password || is_wp_error($requested)) {
            // A changed password is acknowledged too: above the code step, or with the refused email.
            self::success($password ? 'password' : 'details');
        }
        if (is_wp_error($requested)) {
            $message = 'registration-error-email-exists' === $requested->get_error_code()
                ? __('This email address is already registered.', 'mizzey-site')
                : __('This email address could not be used. Enter another email address.', 'mizzey-site');
            // Shown at the email field after WooCommerce's redirect, in place or not.
            update_user_meta($id, self::EMAIL_ERROR, ['message' => $message, 'email' => self::$email]);
        }
    }

    public static function unlock(): void
    {
        if (null !== self::$phoneLock) {
            global $wpdb;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', self::$phoneLock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            self::$phoneLock = null;
        }
    }

    /** After a refused save: the form's own notices are shown at their fields, anything queued earlier stays queued. */
    public static function collect(): void
    {
        if (self::$posted) {
            wc_clear_notices();
            self::restoreStale();
            return;
        }
        if (! InPlace::allowedEndpoint()) { return; }
        $id = get_current_user_id();
        $refused = get_user_meta($id, self::EMAIL_ERROR, true);
        if (is_array($refused)) {
            delete_user_meta($id, self::EMAIL_ERROR);
            self::$errors['account_email'] = (string) ($refused['message'] ?? '');
            self::$kept['account_email'] = (string) ($refused['email'] ?? '');
        }
    }

    private static function restoreStale(): void
    {
        foreach (self::$stale as $notice) {
            wc_add_notice((string) $notice['notice'], 'error', (array) ($notice['data'] ?? []));
        }
        self::$stale = [];
    }

    public static function nativeSuccess(string $message): string
    {
        return self::$posted && __('Account details changed successfully.', 'woocommerce') === $message ? '' : $message;
    }

    private static function failed(): string
    {
        return __('Your changes could not be saved. Please try again.', 'mizzey-site');
    }

    /** Form order decides the first invalid field, even when native checks reported a password problem first. */
    public static function errors(): array
    {
        $ordered = [];
        foreach (self::FIELDS as $field) {
            if (isset(self::$errors[$field])) { $ordered[$field] = self::$errors[$field]; }
        }
        return $ordered;
    }

    /** The form's own notice: a refusal that belongs to no field. */
    public static function notice(): string { return self::$notice; }

    /** A value shown again after the redirect (the refused new email), or null. */
    public static function kept(string $name): ?string { return self::$kept[$name] ?? null; }

    public static function posted(): bool { return self::$posted; }

    public static function success(string $kind): void
    {
        if (get_current_user_id() > 0) { update_user_meta(get_current_user_id(), self::SUCCESS, $kind); }
    }

    public static function takeSuccess(): string
    {
        $kind = (string) get_user_meta(get_current_user_id(), self::SUCCESS, true);
        delete_user_meta(get_current_user_id(), self::SUCCESS);
        return $kind;
    }
}
