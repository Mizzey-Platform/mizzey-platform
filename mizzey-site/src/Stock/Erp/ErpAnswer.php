<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * What the ERP made of one call, as the sender needs it: sent (with the ERP's own id), refused for a business reason
 * it names (the change is parked and the queue goes on), or paused (the key was refused or nothing usable came back:
 * the whole queue waits and tries again later).
 *
 * See specs/079-erp-stock-exchange, FR-002.
 */
final class ErpAnswer
{
    public const SENT    = 'sent';
    public const REFUSED = 'refused';
    public const PAUSED  = 'paused';

    private function __construct(
        public readonly string $kind,
        public readonly string $code = '',
        public readonly string $message = '',
        public readonly string $remoteId = '',
    ) {
    }

    public static function sent(string $remoteId = '', string $message = ''): self
    {
        return new self(self::SENT, '', $message, $remoteId);
    }

    public static function refused(string $code, string $message = ''): self
    {
        return new self(self::REFUSED, $code, $message);
    }

    public static function paused(string $code, string $message = ''): self
    {
        return new self(self::PAUSED, $code, $message);
    }

    /** One line for the queue row and the log. */
    public function line(): string
    {
        return trim($this->kind . ' ' . $this->code . ($this->message !== '' ? ': ' . $this->message : ''));
    }
}
