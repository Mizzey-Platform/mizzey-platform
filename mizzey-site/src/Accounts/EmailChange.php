<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\I18n\LanguagePreference;
use WP_Error;

defined('ABSPATH') || exit;

/**
 * A customer's new email, waiting for the code sent to it (specs/068, FR-007; ACCT-02, AUTH-08).
 *
 * request() keeps the new address on the account with the newest code's record (EmailCode) and sends the code to the
 * new address; the account's email does not change. confirm() with the right code changes it, records it as verified
 * where WooCommerce keeps it, so it stays verified and the new address's earlier guest orders are linked, and ends the
 * request; the billing email follows it, as WooCommerce's own account form keeps it. The code's limits are the
 * registration's, counted on the new address. Customer accounts only (the customer role alone): staff change
 * their email through WordPress's own confirmation.
 */
final class EmailChange
{
    public const META = '_mizzey_email_change';
    public const PURPOSE = 'email_change';

    /**
     * Asks to change a customer's email and sends a code to the new address. Refuses, with WooCommerce's error codes, an
     * invalid address and one any account uses; otherwise answers true, sent or limited.
     */
    public static function request(int $userId, string $email): true|WP_Error
    {
        $email = sanitize_email($email);
        if (! self::customer($userId)) {
            return new WP_Error('mizzey_not_customer');
        }
        if ($email === '' || ! is_email($email)) {
            return new WP_Error('registration-error-invalid-email');
        }
        if (email_exists($email)) {
            return new WP_Error('registration-error-email-exists');
        }
        EmailCode::locked($email, static function () use ($userId, $email): void {
            $last = self::record($userId);
            $same = is_array($last) && strtolower((string) $last['email']) === strtolower($email);
            if (! EmailCode::permits($email, $same ? ($last['code'] ?? null) : null)) {
                if (! $same) {
                    // The newest address asked for is the one waiting, with no code until the limits allow a resend:
                    // the address left behind keeps no live code, whatever refused the new one.
                    update_user_meta($userId, self::META, ['email' => $email, 'code' => null, 'at' => EmailCode::now()]);
                }

                return;
            }
            [$record, $code] = EmailCode::issue(self::PURPOSE, $email);
            update_user_meta($userId, self::META, ['email' => $email, 'code' => $record]);
            EmailCode::announce($email, $code, self::PURPOSE, LanguagePreference::preferred($userId) ?? LanguagePreference::current());
        });

        return true;
    }

    /** Sends a new code to the waiting address, when the limits allow. Answers true either way. */
    public static function resend(int $userId): bool
    {
        $pending = self::pending($userId);
        if ($pending !== null) {
            self::request($userId, $pending);
        }

        return true;
    }

    /** Ends the waiting change and its code. */
    public static function cancel(int $userId): void
    {
        delete_user_meta($userId, self::META);
    }

    /** The address waiting for its code, or null. */
    public static function pending(int $userId): ?string
    {
        $change = self::record($userId);

        return $change === null ? null : (string) $change['email'];
    }

    /** Checks a typed code; the right one changes the account's email, which stays verified. */
    public static function confirm(int $userId, string $input): CodeOutcome
    {
        $change = self::customer($userId) ? self::record($userId) : null;
        if ($change === null) {
            return new CodeOutcome(CodeOutcome::INVALID);
        }
        $email   = (string) $change['email'];
        $outcome = EmailCode::locked($email, static function () use ($userId, $email, $input): CodeOutcome {
            $change = self::record($userId);
            if ($change === null || (string) $change['email'] !== $email) {
                return new CodeOutcome(CodeOutcome::INVALID);
            }
            [$outcome, $record] = EmailCode::attempt(self::PURPOSE, $email, $change['code'] ?? null, $input);
            if ($outcome->status !== CodeOutcome::CONFIRMED) {
                if ($record !== ($change['code'] ?? null)) {
                    $change['code'] = $record;
                    update_user_meta($userId, self::META, $change);
                }

                return $outcome;
            }
            delete_user_meta($userId, self::META);
            $updated = wp_update_user(['ID' => $userId, 'user_email' => $email]);
            if (is_wp_error($updated)) {
                return new CodeOutcome(CodeOutcome::REFUSED, 0, 0, $userId, '', (string) $updated->get_error_code());
            }
            clean_user_cache($userId);
            // WooCommerce's own account form sets the billing email to the new address whenever the email changes.
            if (class_exists('WC_Customer')) {
                $customer = new \WC_Customer($userId);
                $customer->set_billing_email($email);
                $customer->save();
            }
            VerificationOnRegistration::markVerified($userId);

            return new CodeOutcome(CodeOutcome::CONFIRMED, 0, 0, $userId);
        });

        return $outcome ?? new CodeOutcome(CodeOutcome::INVALID);
    }

    /** `at`: when the waiting address was asked for, while the limits hold its code back. @return array{email:string,code:array<string,mixed>|null,at:int}|null */
    public static function record(int $userId): ?array
    {
        // From the database, never the request's meta cache: a read under the address lock must see what another
        // request wrote, or parallel requests would each start from the same tries.
        wp_cache_delete($userId, 'user_meta');
        $change = get_user_meta($userId, self::META, true);

        return is_array($change) && is_string($change['email'] ?? null) ? ['email' => $change['email'], 'code' => is_array($change['code'] ?? null) ? $change['code'] : null, 'at' => (int) ($change['at'] ?? 0)] : null;
    }

    /** A customer and nothing else, as Google sign-in reads it: an account that is also staff is not one. */
    private static function customer(int $userId): bool
    {
        $user = $userId > 0 ? get_userdata($userId) : false;

        return $user instanceof \WP_User && array_values((array) $user->roles) === ['customer'];
    }
}
