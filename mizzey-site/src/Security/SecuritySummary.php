<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The daily summary of the store's limits (spec 070, FR-014): the requests each limit refused, sign-in lockouts by network
 * address and by account, failed Turnstile checks, and the limits reached more than 20 times within an hour, marked. It is
 * built from the refusal record and holds counts only (SC-003). The Limits screen and `wp mizzey security summary` show
 * the same figures for the last 24 hours.
 *
 * The event runs at eight in the morning in the site's time zone and covers eight to eight, so a late run neither drops
 * nor repeats a minute. A day is sent once; a day with nothing to report sends nothing.
 *
 * Lockouts by address are the networks refused while locked (SignInNetwork); a network that was locked and did not come
 * back leaves no refusal, so it is not counted. Lockouts by account are CoreX's own (an account and a network together),
 * read through its LoginLockoutReader, which gives the 100 latest at most.
 *
 * Register ids: NFR-05, NFR-10. See specs/070-launch-security, slice 6.
 */
final class SecuritySummary
{
    public const EVENT = 'mizzey_security_summary';
    public const HOUR  = 8;
    /** A limit reached more than this many times within an hour is marked. */
    public const MARK = 20;

    /** The names the Turnstile check records under: a failed check, and a form let through because none could run. */
    public const TURNSTILE      = 'turnstile';
    public const TURNSTILE_OPEN = 'turnstile_open';

    /** The most lockouts CoreX's reader gives. */
    private const LOCKOUTS = 100;

    public static function register(): void
    {
        add_action('init', [self::class, 'schedule'], 10, 0);
        add_action(self::EVENT, [self::class, 'run'], 10, 0);
    }

    /**
     * Schedules the daily event, once, and moves it back to its hour after the clock or the time zone changed. Two
     * requests that schedule it together name the same time, which WordPress keeps as one event.
     */
    public static function schedule(?int $now = null): void
    {
        $due = wp_next_scheduled(self::EVENT);
        if ($due !== false && wp_date('H:i', (int) $due) === sprintf('%02d:00', self::HOUR)) {
            return;
        }
        if ($due !== false) {
            self::unschedule();
        }
        wp_schedule_event(self::next($now ?? time()), 'daily', self::EVENT);
    }

    /** Removes the daily event when the plugin is deactivated. */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::EVENT);
    }

    /** The next time the summary is due, after `$now`. */
    public static function next(int $now): int
    {
        $at = self::local($now)->setTime(self::HOUR, 0);

        return $at->getTimestamp() > $now ? $at->getTimestamp() : self::dayFrom($at, 1)->getTimestamp();
    }

    /** The daily run: sends the day that ended last, once. Says whether it was sent. */
    public static function run(?int $now = null): bool
    {
        $now     = $now ?? time();
        $end     = self::dayFrom(self::local(self::next($now)), -1);
        $day     = $end->format('Y-m-d');
        $key     = self::sent($day);
        if (WindowCounter::read($key, $now, 0)['count'] > 0) {
            return false;
        }
        $summary = self::collect(self::dayFrom($end, -1)->getTimestamp(), $end->getTimestamp());
        if (self::isEmpty($summary)) {
            return false;
        }
        if (! WindowCounter::claim($key, $now, $now + 2 * DAY_IN_SECONDS)) {
            return false;
        }
        /* translators: %s: date. */
        if (SecurityAlerts::send('summary', sprintf(__('Store limits: daily summary, %s', 'mizzey-site'), $day), self::lines($summary), $day)) {
            return true;
        }
        WindowCounter::forget($key); // It reached nobody: a run made again may still send it.

        return false;
    }

    /** The counter that says a day's summary was sent. */
    public static function sent(string $day): string
    {
        return 'security_summary_' . $day;
    }

    /** @return array{from:int,to:int,limits:array<string,array{label:string,refusals:int,peak:int,marked:bool}>,networks:int,accounts:?int} */
    public static function last24Hours(int $now): array
    {
        return self::collect($now - DAY_IN_SECONDS, $now + 1);
    }

    /**
     * The figures of a period, `$to` not included.
     *
     * @return array{from:int,to:int,limits:array<string,array{label:string,refusals:int,peak:int,marked:bool}>,networks:int,accounts:?int}
     */
    public static function collect(int $from, int $to): array
    {
        return self::summarise(RefusalLog::minutes($from, $to), RefusalLog::keys('sign_in_network', $from, $to), self::accounts($from, $to), $from, $to);
    }

    /**
     * @param array<string,array<int,int>> $minutes limit => (minute => refusals)
     * @param int|null $accounts null when CoreX cannot tell
     * @return array{from:int,to:int,limits:array<string,array{label:string,refusals:int,peak:int,marked:bool}>,networks:int,accounts:?int}
     */
    public static function summarise(array $minutes, int $networks, ?int $accounts, int $from, int $to): array
    {
        $limits = [];
        foreach ($minutes as $name => $counts) {
            $peak                   = self::peak($counts);
            $limits[(string) $name] = [
                'label'    => self::label((string) $name),
                'refusals' => array_sum($counts),
                'peak'     => $peak,
                'marked'   => $peak > self::MARK,
            ];
        }
        uasort($limits, static fn (array $a, array $b): int => $b['refusals'] <=> $a['refusals']);

        return ['from' => $from, 'to' => $to, 'limits' => $limits, 'networks' => $networks, 'accounts' => $accounts];
    }

    /** @param array{limits:array<string,mixed>,networks:int,accounts:?int} $summary */
    public static function isEmpty(array $summary): bool
    {
        return $summary['limits'] === [] && $summary['networks'] === 0 && ! $summary['accounts'];
    }

    /** @param array<string,mixed> $summary */
    public static function text(array $summary): string
    {
        return implode("\n\n", self::lines($summary));
    }

    /**
     * The summary's paragraphs.
     *
     * @param array{from:int,to:int,limits:array<string,array{label:string,refusals:int,peak:int,marked:bool}>,networks:int,accounts:?int} $summary
     * @return list<string>
     */
    public static function lines(array $summary): array
    {
        $limits = $summary['limits'];
        $open   = $limits[self::TURNSTILE_OPEN]['refusals'] ?? 0;
        $failed = $limits[self::TURNSTILE]['refusals'] ?? 0;
        unset($limits[self::TURNSTILE_OPEN]); // Let through, so not a refusal: only in the Turnstile line.
        $lines = [sprintf(
            /* translators: 1 and 2: date and time, 3: number of requests. */
            __('Requests the store refused from %1$s to %2$s: %3$d', 'mizzey-site'),
            self::when($summary['from']),
            self::when($summary['to']),
            array_sum(array_column($limits, 'refusals'))
        )];
        if ($limits !== []) {
            $rows = [__('Refused by each limit:', 'mizzey-site')];
            foreach ($limits as $limit) {
                $rows[] = '- ' . $limit['label'] . ': ' . $limit['refusals'] . ($limit['marked'] ? ' (' . self::mark($limit['peak']) . ')' : '');
            }
            $lines[] = implode("\n", $rows);
        }
        $lines[] = self::lockouts($summary);
        /* translators: 1: number of failed checks, 2: number of forms. */
        $lines[] = sprintf(__('Turnstile: %1$d failed checks, %2$d forms let through because the check could not run.', 'mizzey-site'), $failed, $open);

        return $lines;
    }

    /** The words beside a limit reached more than 20 times within an hour. */
    public static function mark(int $peak): string
    {
        /* translators: 1: the number that marks a limit, 2: the most refusals within an hour. */
        return sprintf(__('more than %1$d within an hour: up to %2$d', 'mizzey-site'), self::MARK, $peak);
    }

    /** @param array{networks:int,accounts:?int} $summary */
    public static function lockouts(array $summary): string
    {
        $accounts = $summary['accounts'];
        if ($accounts === null) {
            /* translators: %d: number of networks. */
            return sprintf(__('Sign-in lockouts: %d by network address; by account: not available, as CoreX\'s sign-in records could not be read.', 'mizzey-site'), $summary['networks']);
        }

        return sprintf(
            $accounts >= self::LOCKOUTS
                /* translators: 1: number of networks, 2: number of lockouts. */
                ? __('Sign-in lockouts: %1$d by network address, %2$d or more by account.', 'mizzey-site')
                /* translators: 1: number of networks, 2: number of lockouts. */
                : __('Sign-in lockouts: %1$d by network address, %2$d by account.', 'mizzey-site'),
            $summary['networks'],
            $accounts
        );
    }

    /** A limit's name for staff. */
    public static function label(string $name): string
    {
        return match ($name) {
            self::TURNSTILE      => __('Turnstile check failed', 'mizzey-site'),
            self::TURNSTILE_OPEN => __('Forms let through because the Turnstile check could not run', 'mizzey-site'),
            default              => LimitSettings::get($name)?->label ?? $name,
        };
    }

    /**
     * The most refusals within any 60 minutes.
     *
     * @param array<int,int> $counts minute (Unix time) => refusals
     */
    private static function peak(array $counts): int
    {
        ksort($counts);
        $peak = 0;
        $sum  = 0;
        $held = [];
        foreach ($counts as $at => $count) {
            $held[$at] = $count;
            $sum      += $count;
            while (($first = (int) array_key_first($held)) <= $at - HOUR_IN_SECONDS) {
                $sum -= $held[$first];
                unset($held[$first]);
            }
            $peak = max($peak, $sum);
        }

        return $peak;
    }

    /** The account lockouts CoreX's login protection made in the period; null when it cannot be read. */
    private static function accounts(int $from, int $to): ?int
    {
        $reader = 'Corex\Config\Security\LoginProtection\LoginLockoutReader';
        try {
            if (! class_exists('\Corex\Boot') || ! \Corex\Boot::booted() || ! interface_exists($reader)) {
                return null;
            }
            $found = 0;
            foreach (\Corex\Boot::app()->container()->make($reader)->recentLockouts(new \DateTimeImmutable('@' . $to), self::LOCKOUTS) as $lockout) {
                $at     = $lockout->occurredAt->getTimestamp();
                $found += $at >= $from && $at < $to ? 1 : 0;
            }

            return $found;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A time as staff read it, in the site's time zone. */
    private static function when(int $time): string
    {
        return (string) wp_date('Y-m-d' . ' ' . 'H:i', $time);
    }

    private static function local(int $time): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $time))->setTimezone(wp_timezone());
    }

    /** The summary's hour on the day before or after, whatever the clock did between them. */
    private static function dayFrom(\DateTimeImmutable $at, int $days): \DateTimeImmutable
    {
        $day = new \DateInterval('P1D');

        return ($days > 0 ? $at->add($day) : $at->sub($day))->setTime(self::HOUR, 0);
    }
}
