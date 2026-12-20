<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The ERP stock exchange, the store's side: the switch (off by default, the launch state), the ERP's address, and the
 * background sender. A committed change of the store's own stock nudges the sender; the sender runs as an Action
 * Scheduler action, one at a time under a database lock, and schedules itself again while changes wait or the queue is
 * paused. Nothing here runs inside a checkout request's wait for the ERP: a sale only writes its queue row.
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
    public const GROUP         = 'mizzey-erp';

    public static function register(): void
    {
        add_action('init', [ErpOutbox::class, 'install'], 2);
        add_action(self::HOOK, [self::class, 'send']);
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

        return new HttpErpAdapter((string) get_option(self::URL_OPTION, ''), ErpKey::get(), [ErpOutbox::class, 'log']);
    }

    /**
     * Schedules a send when none is waiting to run: now, or when the queue's wait ends. Never fails the caller: the
     * change is already committed and waits in the queue.
     */
    public static function nudge(): void
    {
        if (! self::on() || ! function_exists('as_schedule_single_action') || ! function_exists('as_get_scheduled_actions')) {
            return;
        }
        try {
            $pending = as_get_scheduled_actions(['hook' => self::HOOK, 'group' => self::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1], 'ids');
            if ($pending === []) {
                as_schedule_single_action(max(time(), ErpOutbox::state()['until']), self::HOOK, [], self::GROUP);
            }
        } catch (\Throwable $e) {
            self::log('warning', 'the erp sender could not be scheduled: ' . $e->getMessage());
        }
    }

    /** One sender run (the Action Scheduler action). */
    public static function send(): void
    {
        if (! self::on() || ! ErpOutbox::installed()) {
            return;
        }
        global $wpdb;
        $lock   = substr('mz_' . $wpdb->prefix . 'erp_sender', 0, 64);
        $held   = false;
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
        try {
            $result = $sender->run(time());
        } finally {
            if ($held) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            }
        }
        if (! $result['locked'] && ($result['more'] || $result['paused'])) {
            self::nudge();
        }
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
