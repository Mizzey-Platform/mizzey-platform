<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments;

defined('ABSPATH') || exit;

/** An unanswered refund may have moved money. Only an approval carries a refund reference (PAY-05, PAY-17). */
final readonly class RefundResult
{
    public const APPROVED = 'approved';
    public const REFUSED  = 'refused';
    public const UNKNOWN  = 'unknown';

    private function __construct(public string $outcome, public ?string $reference = null)
    {
    }

    public static function approved(string $reference): self
    {
        return new self(self::APPROVED, $reference);
    }

    public static function refused(): self
    {
        return new self(self::REFUSED);
    }

    public static function unknown(): self
    {
        return new self(self::UNKNOWN);
    }
}
