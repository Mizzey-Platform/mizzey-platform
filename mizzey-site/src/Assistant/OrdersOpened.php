<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\RequestLimits;

/**
 * How many orders an account opened, in the hour and in the day. Opening one counts; while a window is full, no task
 * that reads orders answers, a list included. A search for orders counts too, in a pair of its own.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class OrdersOpened
{
    public const LIMITS   = [RequestLimits::ASSISTANT_ORDERS, RequestLimits::ASSISTANT_ORDERS_DAY];
    public const SEARCHES = [RequestLimits::ASSISTANT_SEARCHES, RequestLimits::ASSISTANT_SEARCHES_DAY];

    /**
     * The refusal of a read of orders while a window is full; null when it may go on. Counts nothing.
     *
     * @return array{text:string,outcome:string,reason:string}|null
     */
    public static function full(string $language): ?array
    {
        return self::ask($language, false);
    }

    /**
     * Counts one order opened; the refusal when there is no room for it.
     *
     * @return array{text:string,outcome:string,reason:string}|null
     */
    public static function count(string $language): ?array
    {
        return self::ask($language, true);
    }

    /**
     * Counts one search for orders; the refusal when there is no room for it. A list opens no order, so it has numbers
     * of its own: without them a stolen key could read the whole order book, one page after another.
     *
     * @return array{text:string,outcome:string,reason:string}|null
     */
    public static function searched(string $language): ?array
    {
        $user = (string) get_current_user_id();
        foreach (self::SEARCHES as $name) {
            $verdict = Limiter::attempt($name, $user);
            if (! $verdict->allowed) {
                return self::refusal('searches_wait_', $name, $verdict->retryAfter, $language);
            }
        }

        return null;
    }

    /** @return array{text:string,outcome:string,reason:string}|null */
    private static function ask(string $language, bool $count): ?array
    {
        $user = (string) get_current_user_id();
        foreach (self::LIMITS as $name) {
            $verdict = $count ? Limiter::attempt($name, $user) : Limiter::check($name, $user);
            if (! $verdict->allowed) {
                if (! $count) {
                    self::told($name, $user);
                }

                return self::refusal('orders_wait_', $name, $verdict->retryAfter, $language);
            }
        }

        return null;
    }

    /** @return array{text:string,outcome:string,reason:string} */
    private static function refusal(string $sentence, string $name, int $seconds, string $language): array
    {
        return [
            'text'    => $seconds > 120
                ? Words::say($sentence . 'minutes', $language, (int) ceil($seconds / 60))
                : Words::say($sentence . 'seconds', $language, $seconds),
            'outcome' => Record::LIMIT,
            'reason'  => $name,
        ];
    }

    /** A look at a window keeps no refusal of its own, and the owner is told of this one like of any other (FR-044). */
    private static function told(string $name, string $user): void
    {
        try {
            $limit = LimitSettings::get($name);
            if ($limit !== null) {
                RefusalLog::record($name, Limiter::counter($limit, Limiter::identity($limit, $user)), time());
            }
        } catch (\Throwable) {
            // The refusal stands without its record.
        }
    }
}
