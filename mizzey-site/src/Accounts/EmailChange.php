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

    /** How long a writer waits for the account's lock, in seconds. */
    private const WAIT = 5;

    /** The account locks this request holds, and how many times each is held. @var array<string,int> */
    private static array $held = [];

    /**
     * Asks to change a customer's email and sends a code to the new address. Refuses, with WooCommerce's error codes, an
     * invalid address and one any account uses; otherwise answers true, sent or limited. A new address is a new request
     * with its own id; asking again for the waiting address keeps the id, so its open forms still work.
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
        $result = self::locked($userId, static function () use ($userId, $email): true|WP_Error {
            if (email_exists($email)) {
                return new WP_Error('registration-error-email-exists');
            }
            EmailCode::locked($email, static function () use ($userId, $email): void {
                $last = self::record($userId);
                $same = is_array($last) && strtolower((string) $last['email']) === strtolower($email);
                $id   = $same && '' !== $last['id'] ? $last['id'] : wp_generate_uuid4();
                if (! EmailCode::permits($email, $same ? ($last['code'] ?? null) : null)) {
                    if (! $same) {
                        // The newest address asked for is the one waiting, with no code until the limits allow a resend:
                        // the address left behind keeps no live code, whatever refused the new one.
                        update_user_meta($userId, self::META, ['id' => $id, 'email' => $email, 'code' => null, 'at' => EmailCode::now()]);
                    }

                    return;
                }
                [$record, $code] = EmailCode::issue(self::PURPOSE, $email);
                update_user_meta($userId, self::META, ['id' => $id, 'email' => $email, 'code' => $record]);
                EmailCode::announce($email, $code, self::PURPOSE, LanguagePreference::preferred($userId) ?? LanguagePreference::current());
            });

            return true;
        });

        return $result ?? new WP_Error('mizzey_busy');
    }

    /**
     * Sends a new code to the waiting address, when the limits allow. False when the request named is no longer the one
     * waiting, or the account is busy.
     */
    public static function resend(int $userId, ?string $changeId = null): bool
    {
        return true === self::locked($userId, static function () use ($userId, $changeId): bool {
            $change = self::record($userId);
            if ($change === null || ! self::matches($change, $changeId)) {
                return false;
            }
            self::request($userId, $change['email']);

            return true;
        });
    }

    /**
     * Ends the waiting change and its code. False, and nothing ended, when the request named is no longer the one
     * waiting or the account is busy (a confirmation in progress finishes first).
     */
    public static function cancel(int $userId, ?string $changeId = null): bool
    {
        return true === self::locked($userId, static function () use ($userId, $changeId): bool {
            $change = self::record($userId);
            if ($change !== null && ! self::matches($change, $changeId)) {
                return false;
            }
            delete_user_meta($userId, self::META);

            return true;
        });
    }

    /** The address waiting for its code, or null. */
    public static function pending(int $userId): ?string
    {
        $change = self::record($userId);

        return $change === null ? null : (string) $change['email'];
    }

    /**
     * Checks a typed code for the request named (any waiting one when null); the right one changes the account's email,
     * which stays verified. The address is checked free again under the account's lock, as it is taken. A refused
     * account update ends the request with nothing changed (the customer asks again); after it, the request ends only
     * once the billing email and the verification are written too, so a failure there leaves it and the same code
     * finishes the change.
     */
    public static function confirm(int $userId, string $input, ?string $changeId = null): CodeOutcome
    {
        if (! self::customer($userId)) {
            return new CodeOutcome(CodeOutcome::INVALID);
        }
        $outcome = self::locked($userId, static function () use ($userId, $input, $changeId): ?CodeOutcome {
            $change = self::record($userId);
            if ($change === null || ! self::matches($change, $changeId)) {
                return new CodeOutcome(CodeOutcome::INVALID);
            }
            $email = $change['email'];

            return EmailCode::locked($email, static function () use ($userId, $email, $input, $change): CodeOutcome {
                [$outcome, $record] = EmailCode::attempt(self::PURPOSE, $email, $change['code'] ?? null, $input);
                if ($outcome->status !== CodeOutcome::CONFIRMED) {
                    if ($record !== ($change['code'] ?? null)) {
                        $change['code'] = $record;
                        update_user_meta($userId, self::META, $change);
                    }

                    return $outcome;
                }
                $holder = email_exists($email);
                if (false !== $holder && (int) $holder !== $userId) {
                    // Taken since the code was sent: the request ends and nothing changes.
                    delete_user_meta($userId, self::META);

                    return new CodeOutcome(CodeOutcome::REFUSED, 0, 0, $userId, '', 'registration-error-email-exists');
                }
                $updated = wp_update_user(['ID' => $userId, 'user_email' => $email]);
                if (is_wp_error($updated)) {
                    delete_user_meta($userId, self::META);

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
                delete_user_meta($userId, self::META);

                return new CodeOutcome(CodeOutcome::CONFIRMED, 0, 0, $userId);
            });
        });

        return $outcome ?? new CodeOutcome(CodeOutcome::INVALID);
    }

    /**
     * `id`: the request's own id, which its code form carries; `at`: when the waiting address was asked for, while the
     * limits hold its code back.
     *
     * @return array{id:string,email:string,code:array<string,mixed>|null,at:int}|null
     */
    public static function record(int $userId): ?array
    {
        // From the database, never the request's meta cache: a read under the address lock must see what another
        // request wrote, or parallel requests would each start from the same tries.
        wp_cache_delete($userId, 'user_meta');
        $change = get_user_meta($userId, self::META, true);

        return is_array($change) && is_string($change['email'] ?? null) ? ['id' => is_string($change['id'] ?? null) ? $change['id'] : '',
            'email' => $change['email'], 'code' => is_array($change['code'] ?? null) ? $change['code'] : null, 'at' => (int) ($change['at'] ?? 0)] : null;
    }

    /**
     * Runs the work holding the account's lock, which every writer of the account's email and profile takes: the
     * request, resend, cancel and confirmation here, and the profile save (Profile). Null when the lock cannot be had in
     * time: a writer refused beats two writers at once. The lock is held again freely within one request.
     *
     * @template T
     * @param callable():T $work
     * @return T|null
     */
    public static function locked(int $userId, callable $work)
    {
        if (! self::hold($userId)) {
            return null;
        }
        try {
            return $work();
        } finally {
            self::release($userId);
        }
    }

    /** Takes the account's lock, waiting up to WAIT seconds; false when it could not. */
    public static function hold(int $userId): bool
    {
        $name = self::lockName($userId);
        if (0 === (self::$held[$name] ?? 0)) {
            global $wpdb;
            if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::WAIT))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                return false;
            }
        }
        self::$held[$name] = (self::$held[$name] ?? 0) + 1;

        return true;
    }

    /** Gives back one hold of the account's lock; the last one releases it. */
    public static function release(int $userId): void
    {
        $name = self::lockName($userId);
        if (0 === (self::$held[$name] ?? 0)) {
            return;
        }
        if (0 === --self::$held[$name]) {
            unset(self::$held[$name]);
            global $wpdb;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    private static function lockName(int $userId): string
    {
        global $wpdb;

        return substr('mz_' . $wpdb->prefix . 'account_' . $userId, 0, 64);
    }

    /** Whether the waiting request is the one a form names (any, when the caller names none). */
    private static function matches(array $change, ?string $changeId): bool
    {
        return null === $changeId || ('' !== $change['id'] && hash_equals($change['id'], $changeId));
    }

    /** A customer and nothing else, as Google sign-in reads it: an account that is also staff is not one. */
    private static function customer(int $userId): bool
    {
        $user = $userId > 0 ? get_userdata($userId) : false;

        return $user instanceof \WP_User && array_values((array) $user->roles) === ['customer'];
    }
}
