<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * Whether a customer's email is verified, as WooCommerce records it (AUTH-05, AUTH-08).
 *
 * WooCommerce 11 keeps the verified state on the account (`_wc_email_verified`, the address that was verified, so it
 * lapses when the email changes) and, once an account is verified, links the customer's earlier guest orders to it
 * (`wc_update_new_customer_past_orders`, B14: only after the email is verified). Since specs/068 (FR-009) the address
 * is confirmed by an email code before the account exists (PendingRegistration) or before its email changes
 * (EmailChange), which then call markVerified(); no verification link is sent when an account is created any more. An
 * account made from a guest's order confirmation is still verified by WooCommerce when its set-password link is used.
 *
 * Register ids: AUTH-05, AUTH-08. See specs/017-accounts and specs/068-email-code-sign-in.
 */
final class VerificationOnRegistration
{
    public static function register(): void
    {
        // FR-009: the link sent at registration is retired; the code confirms the address before the account exists.
    }

    /**
     * Retired by specs/068 (FR-009): sends nothing. Kept because Google sign-in (specs/024) still takes it off and puts
     * it back around the account it creates; that pair can go with it.
     *
     * @param mixed $customerId
     */
    public static function send($customerId): void
    {
    }

    /** Records the account's current email as verified, which links its earlier guest orders (WooCommerce). */
    public static function markVerified(int $userId): void
    {
        $service = self::service();
        if ($service !== null && $userId > 0) {
            clean_user_cache($userId);
            $service->mark_verified($userId);
        }
    }

    /** Whether the account's email is verified, as WooCommerce records it. */
    public static function verified(int $userId): bool
    {
        $service = self::service();

        return $service !== null && $service->is_verified($userId);
    }

    private static function service(): ?object
    {
        $class = '\\Automattic\\WooCommerce\\Internal\\CustomerEmailVerification\\EmailVerificationService';

        return class_exists($class) && function_exists('wc_get_container') ? wc_get_container()->get($class) : null;
    }
}
