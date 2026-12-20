<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The ERP stock exchange, the store's side: the switch (off by default, the launch state), the ERP's address, and the
 * background sender. A committed change of the store's own stock asks for a send; the request schedules one when it
 * ends (once, outside the stock lock). The sender runs as an Action Scheduler action, one at a time under a database
 * lock, and after every run, even one that dies, schedules the next while changes wait: now when a batch was full, at
 * the end of the wait when the queue is paused, in a minute when another sender held the lock or the run failed. While
 * the switch is on a safety action runs every five minutes and schedules a send when changes wait and none is due, so
 * the chain never stops with changes waiting; switching off removes it. Nothing here runs inside a checkout request's
 * wait for the ERP: a sale only writes its queue row.
 *
 * The adapter is the HTTP one unless the `mizzey_erp_adapter` filter returns another ErpAdapter (the stand-in, in
 * tests).
 *
 * See specs/079-erp-stock-exchange, FR-001, FR-002 and US5.
 */
final class ErpExchange
{
    public const SWITCH_OPTION = 'mizzey_erp_exchange';
    public const URL_OPTION    = 'mizzey_erp_url';
    public const HOOK          = 'mizzey_erp_send';
    public const WATCH_HOOK    = 'mizzey_erp_watch';
    public const GROUP         = 'mizzey-erp';
    public const WATCH_EVERY   = 300;
    public const RETRY_AFTER   = 60;

    private static bool $asked = false;

    public static function register(): void
    {
        add_action('init', [ErpOutbox::class, 'install'], 2);
        add_action(self::HOOK, [self::class, 'send']);
        add_action(self::WATCH_HOOK, [self::class, 'watch']);
        ErpComparison::register();
        foreach (['add_option_', 'update_option_', 'delete_option_'] as $event) {
            add_action($event . self::SWITCH_OPTION, [self::class, 'keepWatch'], 10, 0);
        }
    }

    /** Whether the exchange is on. Off unless staff turned it on. */
    public static function on(): bool
    {
        return get_option(self::SWITCH_OPTION) === 'yes';
    }

    public static function adapter(): ErpAdapter
    {
        $adapter = apply_filters('mizzey_erp_adapter', null);
        if ($adapter instanceof ErpAdapter) {
            return $adapter;
        }

        return new HttpErpAdapter(self::url(), ErpKey::get(), [ErpOutbox::class, 'log']);
    }

    /**
     * The ERP's address. When the key is set in wp-config.php (MIZZEY_ERP_KEY), the address is MIZZEY_ERP_URL when
     * that is defined too, so nobody can point the key at another server from the screen; otherwise the saved one.
     */
    public static function url(): string
    {
        if (ErpKey::fromConstant() && defined('MIZZEY_ERP_URL')) {
            return trim((string) constant('MIZZEY_ERP_URL'));
        }

        return (string) get_option(self::URL_OPTION, '');
    }

    /**
     * Asks for a send when this request ends (a committed stock change calls it inside the stock lock, so it only
     * adds the shutdown hook, once a request). Never fails the caller: the change is already committed and waits.
     */
    public static function nudge(): void
    {
        if (self::$asked) {
            return;
        }
        self::$asked = true;
        add_action('shutdown', [self::class, 'flush'], 10, 0);
    }

    /** The end of a request that queued a change: schedules the send and makes sure the safety action is there. */
    public static function flush(): void
    {
        self::$asked = false;
        self::wake();
        self::keepWatch();
    }

    /**
     * Schedules a send when none is waiting to run: in `$delay` seconds, or when the queue's wait ends if later. Never
     * fails the caller.
     */
    public static function wake(int $delay = 0): void
    {
        if (! self::on() || ! function_exists('as_schedule_single_action') || ! function_exists('as_get_scheduled_actions')) {
            return;
        }
        try {
            $pending = as_get_scheduled_actions(['hook' => self::HOOK, 'group' => self::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1], 'ids');
            if ($pending === []) {
                as_schedule_single_action(max(time() + max(0, $delay), ErpOutbox::state()['until']), self::HOOK, [], self::GROUP);
            }
        } catch (\Throwable $e) {
            self::log('warning', 'the erp sender could not be scheduled: ' . ErpAnswer::clean($e->getMessage()));
        }
    }

    /**
     * The safety action is scheduled every five minutes while the switch is on, and removed when it is off; the
     * nightly comparison (FR-005) follows the switch the same way.
     */
    public static function keepWatch(): void
    {
        if (! function_exists('as_schedule_recurring_action') || ! function_exists('as_next_scheduled_action') || ! function_exists('as_unschedule_all_actions')) {
            return;
        }
        try {
            if (! self::on()) {
                as_unschedule_all_actions(self::WATCH_HOOK, [], self::GROUP);
            } elseif (as_next_scheduled_action(self::WATCH_HOOK, [], self::GROUP) === false) {
                as_schedule_recurring_action(time() + self::WATCH_EVERY, self::WATCH_EVERY, self::WATCH_HOOK, [], self::GROUP);
            }
        } catch (\Throwable $e) {
            self::log('warning', 'the erp safety run could not be scheduled: ' . ErpAnswer::clean($e->getMessage()));
        }
        ErpComparison::keep();
    }

    /**
     * The safety action: a send when changes wait and none is due, the nightly comparison put back if it was lost,
     * and the alert check (FR-007); it removes itself once the switch is off.
     */
    public static function watch(): void
    {
        if (! self::on()) {
            self::keepWatch();

            return;
        }
        if (ErpOutbox::installed() && ErpOutbox::waiting()) {
            self::wake();
        }
        ErpComparison::keep();
        try {
            ErpAlert::check(time());
        } catch (\Throwable $e) {
            self::log('warning', 'the erp alert check failed: ' . ErpAnswer::clean($e->getMessage()));
        }
    }

    /** One sender run (the Action Scheduler action). A run that fails still schedules the next. */
    public static function send(): void
    {
        if (! self::on() || ! ErpOutbox::installed()) {
            return;
        }
        global $wpdb;
        $lock   = substr('mz_' . $wpdb->prefix . 'erp_sender', 0, 64);
        $held   = false;
        $result = null;
        try {
            $sender = new ErpSender(
                new ErpOutbox(),
                self::adapter(),
                static function () use ($wpdb, $lock, &$held): bool {
                    $held = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === 1; // phpcs:ignore WordPress.DB.DirectDatabaseQuery

                    return $held;
                },
                ErpSender::BATCH,
                [ErpOutbox::class, 'log']
            );
            $result = $sender->run(time());
        } finally {
            if ($held) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
            self::follow($result);
        }
    }

    /**
     * The next run after one: in a minute when the lock was taken or the run failed (`$result` null), otherwise now
     * (or at the end of a pause) while changes wait.
     *
     * @param array{locked:bool,paused:bool,sent:int,parked:int,more:bool}|null $result
     */
    private static function follow(?array $result): void
    {
        try {
            if ($result !== null && $result['locked']) {
                self::wake(self::RETRY_AFTER);
            } elseif (ErpOutbox::waiting()) {
                self::wake($result === null ? self::RETRY_AFTER : 0);
            }
        } catch (\Throwable $e) {
            self::log('warning', 'the next erp sender run could not be scheduled: ' . ErpAnswer::clean($e->getMessage()));
        }
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
