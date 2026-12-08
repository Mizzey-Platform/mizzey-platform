<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * What became of a typed email code (specs/068, FR-003, FR-004). The screen (slice 4) chooses the words; this carries
 * only the facts: the status, the tries left after a wrong code, the seconds until a locked address may try again, and,
 * once confirmed, the account and where the customer was going.
 */
final class CodeOutcome
{
    /** The code was right: the registration or the email change is done. */
    public const CONFIRMED = 'confirmed';
    /** The code was wrong; `triesLeft` more may be typed. */
    public const WRONG = 'wrong';
    /** The code was right in form but past its lifetime: a new one may be sent at once. */
    public const EXPIRED = 'expired';
    /** Five wrong codes: the address is locked for `retryAfter` seconds. */
    public const LOCKED = 'locked';
    /** The text held no six-digit code; it costs no try. */
    public const MALFORMED = 'malformed';
    /** No code is waiting: never sent, already used, replaced by a cancelled request, or ended. */
    public const INVALID = 'invalid';
    /** The code was right but the change could not be made (`error` is WooCommerce's or WordPress's error code). */
    public const REFUSED = 'refused';
    /** Confirmed, but the mobile number was not added: another account holds it (`notice`). */
    public const PHONE_DROPPED = 'phone_dropped';

    public function __construct(
        public readonly string $status,
        public readonly int $triesLeft = 0,
        public readonly int $retryAfter = 0,
        public readonly int $userId = 0,
        public readonly string $returnTo = '',
        public readonly string $error = '',
        public readonly string $notice = ''
    ) {
    }
}
