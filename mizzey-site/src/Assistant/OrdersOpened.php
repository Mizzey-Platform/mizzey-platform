<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Security\Limiter;
use MizzeySite\Security\RequestLimits;

/**
 * How many orders an account opened, in the hour and in the day. Opening one counts; while a window is full, no task
 * that reads orders answers, a list included.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class OrdersOpened
{
    public const LIMITS = [RequestLimits::ASSISTANT_ORDERS, RequestLimits::ASSISTANT_ORDERS_DAY];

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

    /** @return array{text:string,outcome:string,reason:string}|null */
    private static function ask(string $language, bool $count): ?array
    {
        $user = (string) get_current_user_id();
        foreach (self::LIMITS as $name) {
            $verdict = $count ? Limiter::attempt($name, $user) : Limiter::check($name, $user);
            if (! $verdict->allowed) {
                return [
                    'text'    => $verdict->retryAfter > 120
                        ? Words::say('orders_wait_minutes', $language, (int) ceil($verdict->retryAfter / 60))
                        : Words::say('orders_wait_seconds', $language, $verdict->retryAfter),
                    'outcome' => Record::LIMIT,
                    'reason'  => $name,
                ];
            }
        }

        return null;
    }
}
