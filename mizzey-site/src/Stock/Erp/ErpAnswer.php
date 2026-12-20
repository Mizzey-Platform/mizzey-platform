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
 * the whole queue waits and tries again later). The ERP's code and message are cleaned and cut before they reach a
 * queue row or the log: a code keeps letters, digits, `_`, `.` and `-` (64 at most), a message loses markup and line
 * breaks (200 characters at most).
 *
 * See specs/079-erp-stock-exchange, FR-002.
 */
final class ErpAnswer
{
    public const SENT    = 'sent';
    public const REFUSED = 'refused';
    public const PAUSED  = 'paused';

    public const CODE_MAX    = 64;
    public const MESSAGE_MAX = 200;

    public readonly string $code;
    public readonly string $message;

    private function __construct(
        public readonly string $kind,
        string $code = '',
        string $message = '',
        public readonly string $remoteId = '',
    ) {
        $this->code    = self::code($code);
        $this->message = self::clean($message);
    }

    /** A code as the log may hold it: letters, digits, `_`, `.` and `-`, 64 at most. */
    public static function code(string $code): string
    {
        return substr((string) preg_replace('/[^A-Za-z0-9_.\-]/', '', $code), 0, self::CODE_MAX);
    }

    /** Text from outside as one plain line: no markup, no control characters, `$max` characters at most. */
    public static function clean(string $text, int $max = self::MESSAGE_MAX): string
    {
        $text = (string) preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', ' ', $text);
        $text = str_replace(['<', '>'], ' ', strip_tags($text));
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($text, 'UTF-8'));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, $max);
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
