<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use InvalidArgumentException;

/**
 * One limit: its name, what it counts by (the visitor's network address, an account, a phone number, an email, an order number or the whole store), how
 * many requests a window allows, the window in seconds, the label staff read on the Limits screen, and the sentence a
 * shopper reads when it refuses (the service's own sentence when empty).
 *
 * Register id: NFR-05. See specs/070-launch-security, Key Entities and slice 1.
 */
final class Limit
{
    public const ADDRESS = 'address';
    public const ACCOUNT = 'account';
    public const PHONE   = 'phone';
    public const EMAIL   = 'email';
    public const ORDER   = 'order';
    /** One counter for the whole store, such as the cap on every email code and sign-in link sent (FR-004). */
    public const STORE   = 'store';
    public const KEYS    = [self::ADDRESS, self::ACCOUNT, self::PHONE, self::EMAIL, self::ORDER, self::STORE];

    public function __construct(
        public readonly string $name,
        public readonly string $key,
        public readonly int $number,
        public readonly int $window,
        public readonly string $label,
        public readonly string $message = '',
        /** Counted in the request table, with no lock (RequestCounts): the limits of pages and frequent requests. */
        public readonly bool $busy = false,
        /** A busy limit that, once passed, refuses for one full window instead of the rest of its window. */
        public readonly bool $hold = false,
    ) {
        if (preg_match('/^[a-z0-9_]{1,64}$/', $name) !== 1) {
            throw new InvalidArgumentException('limit_name_not_1_to_64_lower_case_letters_digits_or_underscores');
        }
        if (! in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException('limit_key_not_address_account_phone_email_order_or_store');
        }
        if ($number < 1 || $window < 1) {
            throw new InvalidArgumentException('limit_number_or_window_below_one');
        }
    }

    /** The same limit with another number and window, as the store's settings give them. */
    public function with(int $number, int $window): self
    {
        return new self($this->name, $this->key, $number, $window, $this->label, $this->message, $this->busy, $this->hold);
    }
}
