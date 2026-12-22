<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * What a limit answered: served, or refused with the seconds to wait and the sentence the shopper reads. `counted` is
 * false when the limit did not count this request at all: a limit by address with no real visitor address (FR-000),
 * or a key with no value.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class LimitVerdict
{
    public function __construct(
        public readonly bool $allowed,
        public readonly int $retryAfter = 0,
        public readonly string $limit = '',
        public readonly string $message = '',
        public readonly bool $counted = true,
    ) {
    }

    public static function serve(bool $counted = true): self
    {
        return new self(true, 0, '', '', $counted);
    }

    public static function refuse(int $retryAfter): self
    {
        return new self(false, max(1, $retryAfter));
    }

    /** The refusal named after its limit, with the sentence the shopper reads. */
    public function for(Limit $limit, string $message): self
    {
        return new self($this->allowed, $this->retryAfter, $limit->name, $this->allowed ? '' : $message, $this->counted);
    }
}
