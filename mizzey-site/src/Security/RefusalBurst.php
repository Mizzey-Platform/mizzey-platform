<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Accounts\SignInLink;

/**
 * The burst alert (spec 070, FR-014): 100 refusals in 10 minutes on one limit tell the named staff at once, once an hour
 * for each limit at most.
 *
 * Counted where a refusal is recorded, in one counter a minute for each limit (WindowCounter), so a refused request adds
 * one small write and reads at most eleven rows by their unique name; the refusal record is never searched. Once staff
 * have been told, a refusal reads one row for the rest of the hour. The ten minutes are the current minute and the nine
 * before it. The message goes out at the end of the request, as the limiter may hold its lock while it records, and after
 * the visitor has the answer (SignInLink::afterAnswer), as an email can take seconds. A lock that was set (Limiter::LOCKED)
 * is no refusal and is not counted.
 *
 * Register ids: NFR-05, NFR-10. See specs/070-launch-security, slice 6.
 */
final class RefusalBurst
{
    public const NUMBER  = 100;
    public const MINUTES = 10;
    public const QUIET   = HOUR_IN_SECONDS;
    /** How soon a message that reached nobody is tried again. */
    private const RETRY = MINUTE_IN_SECONDS;

    /** @var array<string,int> The limits that burst in this request, with the time. */
    private static array $bursts = [];

    /** One refusal on a limit. */
    public static function count(string $limit, int $now): void
    {
        // A form let through because Turnstile could not run is no refusal; Monitoring tells staff of that at once.
        if ($limit === SecuritySummary::TURNSTILE_OPEN || str_ends_with($limit, Limiter::LOCKED) || isset(self::$bursts[$limit])) {
            return;
        }
        if (WindowCounter::read(self::told($limit), $now, 0)['count'] > 0) {
            return;
        }
        $minute = intdiv($now, MINUTE_IN_SECONDS);
        WindowCounter::bump(self::minute($limit, $minute), ($minute + self::MINUTES + 1) * MINUTE_IN_SECONDS);
        $keys = array_map(static fn (int $ago): string => self::minute($limit, $minute - $ago), range(0, self::MINUTES - 1));
        if (WindowCounter::sum($keys) < self::NUMBER) {
            return;
        }
        if (self::$bursts === []) {
            add_action('shutdown', [self::class, 'flush'], 10, 0);
        }
        self::$bursts[$limit] = $now;
    }

    /** Tells staff of the bursts of this request; of several requests that saw one burst, the first to claim it tells. */
    public static function flush(): void
    {
        $bursts       = self::$bursts;
        self::$bursts = [];
        SignInLink::afterAnswer();
        foreach ($bursts as $limit => $now) {
            $limit = (string) $limit;
            if (! WindowCounter::claim(self::told($limit), $now, $now + self::QUIET)) {
                continue;
            }
            $label = SecuritySummary::label($limit);
            $sent  = SecurityAlerts::send(
                'burst',
                /* translators: %s: the limit's name. */
                sprintf(__('Many requests refused: %s', 'mizzey-site'), $label),
                [
                    /* translators: 1: number of requests, 2: number of minutes, 3: the limit's name. */
                    sprintf(__('The store refused %1$d or more requests in %2$d minutes on one limit: %3$s.', 'mizzey-site'), self::NUMBER, self::MINUTES, $label),
                    __('It keeps refusing them while they go on. If this limit bursts again, the next alert comes an hour from now at the earliest.', 'mizzey-site'),
                ],
                $limit . '|' . $now,
                static fn (): array => ['limit' => SecuritySummary::label($limit), 'number' => self::NUMBER, 'minutes' => self::MINUTES]
            );
            if (! $sent) {
                WindowCounter::write(self::told($limit), 1, $now + self::RETRY);
            }
        }
    }

    /** The counter that keeps a limit quiet once staff have been told of its burst. */
    public static function told(string $limit): string
    {
        return 'burst_told_' . $limit;
    }

    /** The counter of a limit's refusals in one minute (Unix time in minutes). */
    public static function minute(string $limit, int $minute): string
    {
        return 'burst_' . $limit . '_' . $minute;
    }
}
