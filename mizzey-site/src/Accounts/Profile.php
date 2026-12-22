<?php
/** @package MizzeySite */
declare(strict_types=1);
namespace MizzeySite\Accounts;
use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Security\EmailCap;
use MizzeySite\Security\WindowCounter;
use Throwable;
defined('ABSPATH') || exit;

/**
 * WooCommerce owns the save. Only the new email waits (069 AC-2, 068 FR-007).
 *
 * The page is four cards, each its own form with its own Save (C1-Profile-Reorganised): a card changes only its own
 * fields. guard() puts the saved value in place of every field the posted card does not hold, so a form cannot reach
 * past its card. The news card never reaches WooCommerce: it records the marketing choice and is answered here.
 *
 * Before WooCommerce reads anything, guard() checks the nonce and origin, the account, every field's length and the
 * limits, and takes the account's lock (EmailChange) for the rest of the request, so a save never runs beside an email
 * change's request, confirmation or cancel. The save never writes an email: a new one becomes a code request.
 */
final class Profile
{
    /** Changes one account may make in WINDOW seconds, per kind (save, send, confirm, cancel). */
    public const LIMIT_ACCOUNT = 60;
    /** Password changes one account may try in WINDOW seconds: fewer, as each one tests a guess at the current password. */
    public const LIMIT_PASSWORD = 10;
    /**
     * Changes one network address may make in WINDOW seconds, per kind: higher than one account's, as a household or
     * office shares an address.
     */
    public const LIMIT_NETWORK = 120;
    public const WINDOW = 900;
    /** The longest value each field takes, in characters; a longer one is refused, never cut. */
    private const LONGEST = ['account_first_name' => 100, 'account_last_name' => 100, 'account_display_name' => 250,
        'account_email' => 100, 'billing_phone' => 32, 'password_current' => 256, 'password_1' => 256, 'password_2' => 256];
    private const SUCCESS = 'mizzey_profile_success';
    /** The refused new email, kept for the page after WooCommerce's redirect (never in the address). */
    private const EMAIL_ERROR = 'mizzey_profile_email_error';
    private const FIELDS = ['account_first_name', 'account_last_name', 'billing_phone', 'account_display_name',
        'account_email', 'password_current', 'password_1', 'password_2'];
    /** The hidden field naming the card a form belongs to, and the fields each card may change. */
    public const CARD = 'mizzey_profile_card';
    public const CARDS = ['details' => ['account_first_name', 'account_last_name', 'account_display_name'],
        'signin' => ['account_email', 'billing_phone'], 'password' => ['password_current', 'password_1', 'password_2'],
        'news' => []];
    /** The news switch's field: 'on' or 'off', the state asked for. */
    public const NEWS = 'mizzey_profile_news';
    /** Marks an account made by Google sign-in, whose password nobody knows, until a password is set for it. */
    public const NO_PASSWORD = 'mizzey_no_password';
    private static array $errors = [];
    private static array $kept = [];
    private static string $card = '';
    /** The card the form names, read before the nonce is checked: only where a refusal shows, never what is saved. */
    private static string $place = '';
    private static bool $newsSaved = false;
    /** Accounts made, or given an unknown password, during this request (see mark()). */
    private static array $fresh = [];
    private static string $notice = '';
    private static string $email = '';
    private static ?string $phoneLock = null;
    private static bool $posted = false;
    /** The account whose lock this request holds, or 0. */
    private static int $held = 0;
    private static bool $reenter = false;
    /** Error notices queued before this form was posted (a cart message, ...): not the form's, given back after it. */
    private static array $stale = [];

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'guard'], -1);
        add_action('woocommerce_save_account_details_errors', [self::class, 'validate'], PHP_INT_MAX, 2);
        // First and last name are required on the Personal details card (D-41); the other cards leave them alone.
        add_filter('woocommerce_save_account_details_required_fields', [self::class, 'required']);
        add_action('woocommerce_save_account_details', [self::class, 'saved']);
        add_action('template_redirect', [self::class, 'collect'], 11);
        add_filter('woocommerce_add_success', [self::class, 'nativeSuccess']);
        add_action('shutdown', [self::class, 'unlock']);
        // An account Google sign-in makes, or whose unproven password it replaces, has no password the shopper knows.
        add_action('woocommerce_created_customer', [self::class, 'fresh']);
        add_action('wp_set_password', [self::class, 'passwordSet'], 10, 2);
        add_action('added_user_meta', [self::class, 'mark'], 10, 3);
        add_action('updated_user_meta', [self::class, 'mark'], 10, 3);
        // The mark is the site's own: never edited as a custom field.
        add_filter('is_protected_meta', [self::class, 'protectedMeta'], 10, 2);
    }

    public static function protectedMeta(bool $protected, string $key): bool
    {
        return self::NO_PASSWORD === $key ? true : $protected;
    }

    public static function fresh(int $id): void { self::$fresh[$id] = true; }

    /** Any password set (a reset, a new one) ends the mark; Google's unknown one marks it again below. */
    public static function passwordSet(string $password, int $id): void
    {
        delete_user_meta($id, self::NO_PASSWORD);
        self::$fresh[$id] = true;
    }

    public static function mark(int $metaId, int $id, string $key): void
    {
        if (GoogleSignIn::SUBJECT === $key && isset(self::$fresh[$id])) {
            update_user_meta($id, self::NO_PASSWORD, '1');
        }
    }

    /** Whether the account has no password the shopper knows: Profile offers "Set a password", without the current one. */
    public static function noPassword(int $id): bool
    {
        return '1' === (string) get_user_meta($id, self::NO_PASSWORD, true);
    }

    /** The card this request saved, or ''. */
    public static function card(): string { return self::$card; }

    /** The card a refusal shows on: the saved card, else the one the form named, else ''. */
    public static function place(): string { return '' !== self::$card ? self::$card : self::$place; }

    /** Whether this request saved the news switch (the line under it says "Saved"). */
    public static function newsSaved(): bool { return self::$newsSaved; }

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
        // Nothing is read, counted or written before the nonce and origin pass; the card's name only places a refusal.
        $named = self::value(self::CARD);
        self::$place = isset(self::CARDS[$named]) ? $named : '';
        if (! InPlace::sameOrigin() || ! wp_verify_nonce(self::value('save-account-details-nonce'), 'save_account_details')) {
            // Refused like any form whose page is stale: the form again with the retry notice, nothing saved, and the saved
            // values in it, never the posted ones (another site must not choose what the page shows).
            self::restore(get_current_user_id());
            self::refuse(CodeStep::noticeMessage('retry'));
            return;
        }
        $id = get_current_user_id();
        if ($id <= 0 || ! current_user_can('edit_user', $id)) {
            self::restore($id);
            self::refuse(self::failed());
            return;
        }
        foreach (self::FIELDS as $field) {
            if (isset($_POST[$field]) && ! is_string($_POST[$field])) { $_POST[$field] = ''; }
        }
        $card = self::value(self::CARD);
        if (! isset(self::CARDS[$card])) {
            self::restore($id);
            self::refuse(self::failed());
            return;
        }
        self::$card = $card;
        if (self::oversized($id, $card)) {
            self::refuse(self::failed());
            return;
        }
        if (! EmailChange::hold($id)) {
            self::restore($id);
            self::refuse(CodeStep::noticeMessage('retry'));
            return;
        }
        // Held until the request ends (unlock): the save reads the account fresh, and no email change runs beside it.
        self::$held = $id;
        clean_user_cache($id);
        // The other cards' values are read under the lock, so a save that waited never writes back older ones.
        self::keepOthers($id, $card);
        if ('news' === $card && ! in_array(self::value(self::NEWS), ['on', 'off'], true)) {
            // The switch asks for on or off; anything else records nothing.
            self::refuse(self::failed());
            self::unlock();
            return;
        }
        $actions = ['save'];
        if ('' !== self::value('password_current') . self::value('password_1') . self::value('password_2')) {
            $actions[] = 'password';
        }
        $user = get_userdata($id);
        $email = strtolower(sanitize_email(self::value('account_email')));
        if ('' !== $email && $user instanceof \WP_User && strtolower($user->user_email) !== $email) {
            $actions[] = 'send';
        }
        $refused = self::admit($actions);
        if ('' !== $refused) {
            self::refuse(CodeStep::noticeMessage($refused));
            return;
        }
        if ('news' === $card) {
            // Only the marketing choice: WooCommerce saves nothing, the page answers with the switch as now saved.
            MarketingConsent::record($id, 'on' === self::value(self::NEWS), 'profile');
            self::$newsSaved = true;
            unset($_POST['action']);
            self::unlock();
        }
    }

    /** Every field outside the posted card takes its saved value: a card's form changes only its own fields. */
    private static function keepOthers(int $id, string $card): void
    {
        $user = get_userdata($id);
        if (! $user instanceof \WP_User) { return; }
        $saved = ['account_first_name' => $user->first_name, 'account_last_name' => $user->last_name,
            'account_display_name' => $user->display_name, 'account_email' => $user->user_email,
            'billing_phone' => (string) get_user_meta($id, PhoneSignIn::FIELD, true)];
        foreach (self::FIELDS as $field) {
            if (! in_array($field, self::CARDS[$card], true)) {
                // Slashed as PHP gives $_POST: WooCommerce unslashes what it reads.
                $_POST[$field] = wp_slash((string) ($saved[$field] ?? ''));
            }
        }
        // No current password exists to give: whatever was posted for it is not read.
        if (self::noPassword($id)) {
            $_POST['password_current'] = '';
        }
    }

    /** The answer when a change is refused before WooCommerce sees it: nothing is saved. */
    private static function refuse(string $notice): void
    {
        self::$notice = $notice;
        unset($_POST['action']);
    }

    /** A field of the card longer than it may be refuses the save; the form shows the saved values again, never the long one. */
    private static function oversized(int $id, string $card): bool
    {
        $long = false;
        foreach (self::CARDS[$card] as $field) {
            $long = $long || mb_strlen(self::value($field)) > self::LONGEST[$field];
        }
        if (! $long) {
            return false;
        }
        self::restore($id);

        return true;
    }

    /** Puts the account's saved values in place of the posted ones, the passwords empty, for a refused form. */
    private static function restore(int $id): void
    {
        $user = $id > 0 ? get_userdata($id) : false;
        $saved = $user instanceof \WP_User ? ['account_first_name' => $user->first_name, 'account_last_name' => $user->last_name,
            'account_display_name' => $user->display_name, 'account_email' => $user->user_email,
            'billing_phone' => (string) get_user_meta($id, PhoneSignIn::FIELD, true)] : [];
        foreach (array_keys(self::LONGEST) as $field) {
            $_POST[$field] = wp_slash((string) ($saved[$field] ?? ''));
        }
    }

    /**
     * Counts a change of each kind for the signed-in account and its network address: '' when allowed (and counted),
     * 'limited' past a limit (nothing counted), 'retry' when the account is busy. A kind is save, password, send,
     * confirm or cancel.
     *
     * @param string|list<string> $actions
     */
    public static function admit(string|array $actions): string
    {
        $id = get_current_user_id();
        if ($id <= 0) {
            return 'retry';
        }

        // Under the account's lock, so two requests of one account cannot both pass the last count, and under the network
        // counter's own lock, as requests of several accounts on one address share it.
        return EmailChange::locked($id, static function () use ($id, $actions): string {
            $address = self::address();
            $network = wp_hash($address);

            return self::named(self::networkLock($address), static function () use ($id, $network, $actions): string {
                $now = time();
                $counters = [];
                foreach ((array) $actions as $action) {
                    $own = 'password' === $action ? self::LIMIT_PASSWORD : self::LIMIT_ACCOUNT;
                    foreach (["profile_{$action}_user_$id" => $own, "profile_{$action}_network_$network" => self::LIMIT_NETWORK] as $key => $limit) {
                        $counters[$key] = WindowCounter::read($key, $now, self::WINDOW);
                        if ($counters[$key]['count'] >= $limit) {
                            return 'limited';
                        }
                    }
                }
                foreach ($counters as $key => $counter) {
                    WindowCounter::write($key, $counter['count'] + 1, $counter['until']);
                }

                return '';
            }) ?? 'retry';
        }) ?? 'retry';
    }

    /** The name of the lock a network address's counters are read and written under. Public for the scenarios. */
    public static function networkLock(string $address): string
    {
        global $wpdb;

        return substr('mz_' . $wpdb->prefix . 'profile_network_' . wp_hash($address), 0, 64);
    }

    /**
     * Runs the work under a named database lock, waiting up to 5 seconds; null when it could not be taken.
     *
     * @param callable(): string $work
     */
    private static function named(string $lock, callable $work): ?string
    {
        global $wpdb;
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return null;
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** The network address the limits count, as EmailCode reads it. */
    private static function address(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // Fall through to the connection address: a limit on the wrong address beats no limit.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return $address === false ? '' : (string) $address;
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    public static function required(array $fields): array
    {
        // First and last name are required (D-41) where they are typed, the Personal details card; another card saves
        // the account's names as they are, even empty (an account made at checkout may have none yet).
        if (self::$posted && 'details' !== self::$card) {
            unset($fields['account_first_name'], $fields['account_last_name']);
        }

        return $fields;
    }

    /** Native errors are mapped to fields, then left in place until WooCommerce has refused its save. */
    public static function validate(\WP_Error $errors, object $user): void
    {
        if (! self::$posted || (int) $user->ID !== get_current_user_id()) { return; }
        $setting = 'password' === self::$card && self::noPassword((int) $user->ID);
        if ($setting) {
            self::dropCurrentPassword();
        }
        self::nativeErrors($errors);
        self::passwordFields();
        if ('signin' === self::$card) {
            // Only the Sign-in card holds the phone: another card neither judges nor writes it.
            self::phoneError();
        }
        if ([] !== self::$errors || '' !== self::$notice) {
            $errors->add('mizzey_profile_fields', __('Check the marked fields.', 'mizzey-site'));
            self::unlock();
            return;
        }
        if ($setting && '' !== self::value('password_1')) {
            // Set a password: no current one to check (WooCommerce refused it for that alone, its notice is gone).
            // Raw, as WooCommerce reads password_1 to change a password and WordPress reads it to sign in.
            $user->user_pass = (string) $_POST['password_1']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.Security.NonceVerification.Missing
        }
        $email = isset($user->user_email) ? (string) $user->user_email : '';
        // Never let the native update write an email, the current one included: a value read before the account's lock
        // could put back an address an email change has just replaced. Without it WooCommerce leaves billing as it is.
        unset($user->user_email);
        clean_user_cache((int) $user->ID);
        $saved = get_userdata((int) $user->ID);
        if ('' !== $email && $saved instanceof \WP_User && strtolower($email) !== strtolower($saved->user_email)) {
            self::$email = $email;
        }
    }

    /** WooCommerce asks for the current password of an account that has none: that notice is not the shopper's. */
    private static function dropCurrentPassword(): void
    {
        $theirs = [__('Please enter your current password.', 'woocommerce'), __('Your current password is incorrect.', 'woocommerce')];
        $all = wc_get_notices();
        $all['error'] = array_values(array_filter($all['error'] ?? [], static fn ($notice): bool => ! in_array((string) $notice['notice'], $theirs, true)));
        WC()->session->set('wc_notices', $all);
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
            // Only the posted card's fields are typed; the others carry saved values.
            if (in_array($field, self::CARDS[self::$card] ?? [], true) && '' === trim(self::value($field))) { self::$errors[$field] = $message; }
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
            $theirs['mismatch'] => ['password_2', __('The two passwords don’t match.', 'mizzey-site')],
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
        if ('' === $current && '' === $new && '' === $confirm) {
            // The Password card posted empty: nothing to save, said under the new password.
            if ('password' === self::$card) { self::$errors['password_1'] = __('Choose a password.', 'mizzey-site'); }
            return;
        }
        if ('' === $current && ! self::noPassword(get_current_user_id())) { self::$errors['password_current'] = __('Enter your current password to change it.', 'mizzey-site'); }
        if ('' === $new) { self::$errors['password_1'] = __('Choose a password.', 'mizzey-site'); }
        if ('' === $confirm) {
            self::$errors['password_2'] = __('Confirm your new password.', 'mizzey-site');
        } elseif ($new !== $confirm) {
            self::$errors['password_2'] = __('The two passwords don’t match.', 'mizzey-site');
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
            self::$errors[PhoneSignIn::FIELD] = PhoneWords::refused($phone);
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
            self::$errors[PhoneSignIn::FIELD] = CompleteProfile::takenMessage();
        }
    }

    public static function saved(int $id): void
    {
        if (! self::$posted || $id !== get_current_user_id()) { return; }
        if ('signin' === self::$card) {
            $normal = PhoneSignIn::normalise(trim(self::value(PhoneSignIn::FIELD)));
            // Through WooCommerce's customer, so its setters and save hooks run; PhoneSignIn's claim follows the saved meta.
            $customer = new \WC_Customer($id);
            $customer->set_billing_phone($normal ?? '');
            $customer->save();
        }
        self::unlock();
        self::restoreStale();
        $password = '' !== self::value('password_1');
        if ($password) {
            delete_user_meta($id, self::NO_PASSWORD);
        }
        $kind = $password ? 'password' : ('signin' === self::$card ? 'signin' : 'details');
        if ('' === self::$email) {
            self::success($kind);
            return;
        }
        EmailChangeCodeDriver::reset();
        $requested = EmailChange::request($id, self::$email);
        $change    = EmailChange::record($id);
        if (! is_wp_error($requested) && EmailCap::refused() && null !== $change) {
            // Past the store-wide cap on email codes (spec 070, FR-004) the code waits: the step says so.
            (new EmailChangeCodeDriver())->keep(['email' => $change['email'], 'notice' => ['kind' => 'busy']]);
        }
        if (is_wp_error($requested)) {
            self::success($kind);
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
        if (self::$held > 0) {
            EmailChange::release(self::$held);
            self::$held = 0;
        }
    }

    /** After a refused save: the form's own notices are shown at their fields, anything queued earlier stays queued. */
    public static function collect(): void
    {
        if (self::$posted) {
            // Without script, a refused change asks for the passwords again: none is ever sent back in the page.
            self::$reenter = ! InPlace::asked() && '' !== self::value('password_current') . self::value('password_1') . self::value('password_2');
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

    /** Whether the page asks for the passwords again after a refused change (the form without script). */
    public static function reenter(): bool { return self::$reenter; }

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
