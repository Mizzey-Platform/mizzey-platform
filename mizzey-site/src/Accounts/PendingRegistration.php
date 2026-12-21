<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Security\SignupRoutes;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * A registration held until its address is confirmed by an email code (specs/068, FR-001, FR-002; AUTH-05, AUTH-08).
 *
 * hold() keeps what the form gave: the email, the password already hashed with `wp_hash_password` (the plain password
 * is never stored), the name, the mobile number, the marketing choice, the language and where the customer was going,
 * with the newest code's record (EmailCode). No account exists yet. The hold is bound to the browser that made it:
 * hold() answers a random token, the hold keeps only its SHA-256 hash, and confirm(), resend() and cancel() act only
 * with that token. A second registration from the same browser updates the held values; one from another browser
 * replaces the hold only once it is stale (its code spent or expired). confirm() with the right code creates the
 * customer through WooCommerce (`wc_create_new_customer`), as the account page's form does, so 017's hooks run (the
 * welcome discount, the phone claim, the marketing record) on the held values, with the held hash as the account's
 * password, not hashed again; it records the email as verified where WooCommerce keeps it, which links the address's
 * earlier guest orders (only then, never while held), and signs the customer in, which carries the cart, the saved
 * list and the recently viewed list as every other sign-in does (`wp_login`). A hold never confirmed is removed after
 * 24 hours.
 *
 * A hold is a row of its own in the options table (`mizzey_pending_registration_<hash of the email>`, not autoloaded),
 * read and written with SQL, so no object cache keeps a copy. A right code removes the row by name under the address's
 * lock, and only the request whose delete removed it creates the account, so a code is used once. A request the
 * limits refuse changes nothing and is answered exactly as a sent one.
 */
final class PendingRegistration
{
    public const PREFIX = 'mizzey_pending_registration_';
    public const PURPOSE = 'registration';
    public const SWEEP = 'mizzey_pending_registration_sweep';
    private const KEEP = DAY_IN_SECONDS;
    /** How long a hold with no code is kept: one a limit held the code back from, never sent a code. */
    private const BARE = HOUR_IN_SECONDS;

    public static function register(): void
    {
        add_action('init', [self::class, 'schedule']);
        add_action(self::SWEEP, [self::class, 'sweep']);
    }

    public static function schedule(): void
    {
        if (! wp_next_scheduled(self::SWEEP)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::SWEEP);
        }
    }

    /**
     * Holds a registration and sends its code. `$fields`: email, password (plain, hashed here), first_name, last_name,
     * phone, consent (bool), language, return. `$token`: the one this browser was given for the address, if any.
     * Refuses, with WooCommerce's own error codes, an invalid address, one that has an account, an empty password, a
     * malformed mobile number and one another account holds; `terms` is the consent record kept for the account; otherwise answers the browser's token, whether the code was sent, kept or limited.
     *
     * @param array<string,mixed> $fields
     */
    public static function hold(array $fields, string $token = ''): string|WP_Error
    {
        $email = sanitize_email((string) ($fields['email'] ?? ''));
        if ($email === '' || ! is_email($email)) {
            return new WP_Error('registration-error-invalid-email');
        }
        if (email_exists($email)) {
            return new WP_Error('registration-error-email-exists');
        }
        $password = (string) ($fields['password'] ?? '');
        if ($password === '') {
            return new WP_Error('registration-error-missing-password');
        }
        $given = trim((string) ($fields['phone'] ?? ''));
        $phone = $given === '' ? '' : PhoneSignIn::normalise($given);
        if ($phone === null) {
            return new WP_Error('mizzey_phone_invalid');
        }
        // One account per mobile number (the owner's ruling of 7 December 2026): refused as the address in use is,
        // under the same limits, and the answer names no account.
        // The answer is a lookup a script could repeat: counted per network address, and past the limit it reads as
        // any invalid number.
        if ($phone !== '' && ! EmailCode::lookup()) {
            return new WP_Error('mizzey_phone_invalid');
        }
        if ($phone !== '' && PhoneSignIn::holder($phone) !== null) {
            return new WP_Error('mizzey_phone_in_use');
        }
        $hold = [
            'email'      => $email,
            'password'   => wp_hash_password($password),
            'first_name' => sanitize_text_field((string) ($fields['first_name'] ?? '')),
            'last_name'  => sanitize_text_field((string) ($fields['last_name'] ?? '')),
            'phone'      => $phone,
            'consent'    => ! empty($fields['consent']),
            'terms'      => is_array($fields['terms'] ?? null) ? array_map('strval', (array) $fields['terms']) : [],
            'language'   => LanguagePreference::valid($fields['language'] ?? null) ?? LanguagePreference::current(),
            'return'     => wp_validate_redirect((string) ($fields['return'] ?? ''), ''),
        ];
        unset($password, $fields);
        $fresh  = bin2hex(random_bytes(32));
        $answer = EmailCode::locked($email, static function () use ($email, $hold, $token, $fresh): string {
            $last = self::read($email);
            if ($last !== null && self::owns($last, $token)) {
                // The same browser sent the form again: its newest values are held; the code is kept, or replaced
                // when the limits would send a new one anyway.
                $hold['token']   = (string) $last['token'];
                $hold['code']    = $last['code'] ?? null;
                $hold['created'] = (int) ($last['created'] ?? EmailCode::now());
                $code            = null;
                if (EmailCode::permits($email, is_array($hold['code']) ? $hold['code'] : null)) {
                    [$hold['code'], $code] = EmailCode::issue(self::PURPOSE, $email);
                }
                self::write($email, $hold);
                if ($code !== null) {
                    EmailCode::announce($email, $code, self::PURPOSE, $hold['language']);
                }

                return $token;
            }
            if ($last !== null && self::live($last)) {
                // Another browser's live hold is never replaced, or anyone knowing the address could swap in their own
                // password. The request is answered as a held one, with a token bound to nothing, so the answer does
                // not say a hold exists; nothing is written, sent or counted.
                return $fresh;
            }
            if (! EmailCode::permits($email, is_array($last) && is_array($last['code'] ?? null) ? $last['code'] : null)) {
                if (EmailCode::lockedFor($email) === 0 && ! EmailCode::networkSpent()) {
                    // A code went to the address inside the wait (the customer chose "Use a different email" and came
                    // back), or the address limit held the first code back: the hold is kept with no code, and a
                    // resend once the wait or the limit ends sends one. Past the network limit nothing is held, so
                    // one network cannot fill the table; the answer is the same either way.
                    $hold['token']   = hash('sha256', $fresh);
                    $hold['code']    = null;
                    $hold['created'] = EmailCode::now();
                    self::write($email, $hold);
                }

                return $fresh;
            }
            [$record, $code] = EmailCode::issue(self::PURPOSE, $email);
            $hold['token']   = hash('sha256', $fresh);
            $hold['code']    = $record;
            $hold['created'] = EmailCode::now();
            self::write($email, $hold);
            EmailCode::announce($email, $code, self::PURPOSE, $hold['language']);

            return $fresh;
        });

        return is_string($answer) ? $answer : $fresh;
    }

    /** Sends a new code for this browser's held registration, when the limits allow. Answers true either way. */
    public static function resend(string $email, string $token): bool
    {
        EmailCode::locked($email, static function () use ($email, $token): void {
            $hold = self::read($email);
            if ($hold === null || ! self::owns($hold, $token) || ! EmailCode::permits($email, is_array($hold['code'] ?? null) ? $hold['code'] : null)) {
                return;
            }
            [$record, $code] = EmailCode::issue(self::PURPOSE, $email);
            $hold['code']    = $record;
            self::write($email, $hold);
            EmailCode::announce($email, $code, self::PURPOSE, (string) $hold['language']);
        });

        return true;
    }

    /** Ends this browser's held registration and its code ("Use a different email"). */
    public static function cancel(string $email, string $token): void
    {
        EmailCode::locked($email, static function () use ($email, $token): void {
            $hold = self::read($email);
            if ($hold !== null && self::owns($hold, $token)) {
                self::claim($email);
            }
        });
    }

    /** Removes an address's hold whatever browser made it. For the scenarios' clean-up. */
    public static function forget(string $email): void
    {
        self::claim($email);
    }

    /**
     * The held registration for an address, or null. For the screens and the scenarios: it holds the password's hash,
     * the token's hash and the code's record, never any of them in plain.
     *
     * @return array<string,mixed>|null
     */
    public static function held(string $email): ?array
    {
        return self::read($email);
    }

    /**
     * Checks a typed code; the right one creates the verified customer and signs them in. A token that is not the
     * hold's, or no hold, reads INVALID before the code is looked at, so no answer tells another browser a hold exists.
     */
    public static function confirm(string $email, string $token, string $input): CodeOutcome
    {
        $outcome = EmailCode::locked($email, static function () use ($email, $token, $input): CodeOutcome {
            $hold = self::read($email);
            if ($hold === null || ! self::owns($hold, $token)) {
                return new CodeOutcome(CodeOutcome::INVALID);
            }
            $last = is_array($hold['code'] ?? null) ? $hold['code'] : null;
            [$outcome, $record] = EmailCode::attempt(self::PURPOSE, $email, $last, $input);
            if ($outcome->status !== CodeOutcome::CONFIRMED) {
                if ($record !== $last) {
                    $hold['code'] = $record;
                    self::write($email, $hold);
                }

                return $outcome;
            }
            if (! self::claim($email)) {
                return new CodeOutcome(CodeOutcome::INVALID);
            }

            return self::create($hold);
        });

        return $outcome ?? new CodeOutcome(CodeOutcome::INVALID);
    }

    /**
     * Removes holds older than 24 hours, and a hold with no code (a limit held its code back) older than an hour.
     * Hourly.
     */
    public static function sweep(): void
    {
        global $wpdb;
        $now    = EmailCode::now();
        $rows   = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500",
            $wpdb->esc_like(self::PREFIX) . '%'
        ));
        foreach ((array) $rows as $row) {
            $hold = json_decode((string) $row->option_value, true);
            $keep = is_array($hold) && is_array($hold['code'] ?? null) ? self::KEEP : self::BARE;
            if (! is_array($hold) || (int) ($hold['created'] ?? 0) <= $now - $keep) {
                $wpdb->delete($wpdb->options, ['option_name' => $row->option_name, 'option_value' => $row->option_value]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }
    }

    /**
     * Creates the customer from a claimed hold, as the account page's form would with the held values. The request's
     * own posted fields are set aside meanwhile and the form's fields are given from the hold (the mobile number, the
     * marketing choice, the registration marker), so 017's hooks judge the welcome discount, the phone claim and the
     * marketing record by what was held, never by the request or a shared browser's session; the mobile number is also
     * stored before `user_register` (`meta_input`). The held hash is put in place of the throwaway password.
     *
     * @param array<string,mixed> $hold
     */
    private static function create(array $hold): CodeOutcome
    {
        $email  = (string) $hold['email'];
        $phone  = (string) $hold['phone'];
        // One account per mobile number: another sign-up with the same number may have confirmed since this one was
        // held. The account is made without it, and the confirmed step says so.
        $dropped = $phone !== '' && PhoneSignIn::holder($phone) !== null;
        if ($dropped) {
            $phone = '';
        }
        $posted = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $swap   = static function ($data, $update) use ($hold) {
            if (! $update && is_array($data) && strtolower((string) ($data['user_email'] ?? '')) === strtolower((string) $hold['email'])) {
                $data['user_pass'] = (string) $hold['password'];
            }

            return $data;
        };
        $_POST = array_filter([
            'woocommerce-register-nonce' => wp_create_nonce('woocommerce-register'),
            PhoneSignIn::FIELD           => $phone,
            MarketingConsent::FIELD      => ! empty($hold['consent']) ? 'yes' : '',
        ], static fn ($value): bool => $value !== '');
        add_filter('wp_pre_insert_user_data', $swap, 10, 2);
        if (SignupRoutes::openFrames()['frames'] > 0) {
            SignupRoutes::grantVerifiedIdentity($email);
        } else {
            SignupRoutes::grant('account', $email);
        }
        try {
            // The names typed on Create an account go on the account and on its WooCommerce billing names. The login
            // name is made from the email, as before the names were asked here: WooCommerce would build it from the
            // names, and a long name (up to 60 characters each) makes a login name WordPress refuses.
            $login = wc_create_new_customer_username($email);
            $id = wc_create_new_customer($email, $login, wp_generate_password(32, true, true), array_filter([
                'first_name' => (string) $hold['first_name'],
                'last_name'  => (string) $hold['last_name'],
                // The language is saved with the account, before WooCommerce sends the Welcome email, so the Welcome
                // is written in the language the shopper signed up in.
                'meta_input' => array_filter([
                    PhoneSignIn::FIELD         => $phone,
                    'billing_first_name'       => (string) $hold['first_name'],
                    'billing_last_name'        => (string) $hold['last_name'],
                    LanguagePreference::META   => (string) $hold['language'],
                ], static fn (string $value): bool => $value !== ''),
            ]));
        } finally {
            remove_filter('wp_pre_insert_user_data', $swap, 10);
            $_POST = $posted;
        }
        if (is_wp_error($id)) {
            return new CodeOutcome(CodeOutcome::REFUSED, 0, 0, 0, '', (string) $id->get_error_code());
        }
        $id = (int) $id;
        if ($phone !== '' && PhoneSignIn::holder($phone) !== $id) {
            // Claimed by the other sign-up between the check and the account (the claim is one insert only one wins).
            delete_user_meta($id, PhoneSignIn::FIELD);
            $dropped = true;
        }
        if (get_user_meta($id, MarketingConsent::META, true) === '') {
            MarketingConsent::record($id, (bool) $hold['consent'], 'registration');
        }
        update_user_meta($id, LanguagePreference::META, (string) $hold['language']);
        if (is_array($hold['terms'] ?? null) && [] !== $hold['terms']) {
            update_user_meta($id, RegistrationForm::CONSENT_META, $hold['terms']);
        }
        VerificationOnRegistration::markVerified($id);
        $user = get_userdata($id);
        if ($user instanceof \WP_User) {
            wp_set_current_user($id);
            wp_set_auth_cookie($id, false);
            do_action('wp_login', $user->user_login, $user);
        }

        return new CodeOutcome(CodeOutcome::CONFIRMED, 0, 0, $id, (string) $hold['return'], '', $dropped ? CodeOutcome::PHONE_DROPPED : '');
    }

    /** @param array<string,mixed> $hold */
    private static function owns(array $hold, string $token): bool
    {
        return $token !== '' && is_string($hold['token'] ?? null) && hash_equals((string) $hold['token'], hash('sha256', $token));
    }

    /**
     * Whether the hold's code can still be used.
     *
     * @param array<string,mixed> $hold
     */
    private static function live(array $hold): bool
    {
        $code = $hold['code'] ?? null;

        return is_array($code) && (int) ($code['tries'] ?? 0) > 0 && (int) ($code['until'] ?? 0) > EmailCode::now();
    }

    /** @return array<string,mixed>|null */
    private static function read(string $email): ?array
    {
        global $wpdb;
        $stored = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::name($email))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $hold   = is_string($stored) ? json_decode($stored, true) : null;

        return is_array($hold) ? $hold : null;
    }

    /** @param array<string,mixed> $hold */
    private static function write(string $email, array $hold): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)",
            self::name($email),
            (string) wp_json_encode($hold)
        ));
    }

    /** Removes the hold by name; true only for the request that removed it, so a code creates one account. */
    private static function claim(string $email): bool
    {
        global $wpdb;

        return (int) $wpdb->delete($wpdb->options, ['option_name' => self::name($email)]) === 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    private static function name(string $email): string
    {
        return self::PREFIX . substr(hash_hmac('sha256', strtolower(trim($email)), wp_salt('auth')), 0, 32);
    }
}
