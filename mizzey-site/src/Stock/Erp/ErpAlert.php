<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

use MizzeySite\Emails\StaffMail;
use MizzeySite\Stock\StockSourceUnavailable;

defined('ABSPATH') || exit;

/**
 * The alert to the people Mizzey names on the settings screen (FR-007), never to a developer. It is about incidents,
 * not rows: one email when a change has waited longer than an hour (the queue paused or slow), one more when nothing
 * waits any more, and one when changes are parked (refused by the ERP), however many rows each holds. Two incidents
 * opening in the same check share one email. The five-minute safety run checks it while the exchange is on; an email
 * that could not be sent is tried again at the next check.
 *
 * The addresses default to WooCommerce's stock notification recipient (WooCommerce > Settings > Products > Inventory).
 *
 * See specs/079-erp-stock-exchange, FR-007 and US2.
 */
final class ErpAlert
{
    public const TO_OPTION    = 'mizzey_erp_alert_to';
    public const STATE_OPTION = 'mizzey_erp_alert_state';
    /** How long the oldest change may wait before staff hear of it, in seconds (the spec's default alert time). */
    public const AFTER = 3600;

    public const LATE    = 'late';
    public const PARKED  = 'parked';
    public const DRAINED = 'drained';

    /**
     * What a check finds: the incidents open after it, and what to tell staff now. The late incident opens when the
     * oldest waiting change is older than AFTER, and closes (one more email) when the queue is empty, or when it is not
     * paused and the oldest waiting change is younger than one safety check: changes reach the ERP again.
     *
     * @param array{waiting:int,parked:int,oldest:int} $counts
     * @param array{late:bool,parked:bool} $open
     * @param int $pausedUntil Until when (a Unix time) the queue waits; 0 when it does not.
     * @return array{open:array{late:bool,parked:bool},news:list<string>}
     */
    public static function decide(array $counts, array $open, int $now, int $pausedUntil): array
    {
        $late   = $counts['waiting'] > 0 && $counts['oldest'] > 0 && $now - $counts['oldest'] > self::AFTER;
        $parked = $counts['parked'] > 0;
        $news   = [];
        if ($late && ! $open['late']) {
            $news[] = self::LATE;
        }
        if ($parked && ! $open['parked']) {
            $news[] = self::PARKED;
        }
        $flowing = $counts['waiting'] === 0 || ($pausedUntil <= $now && $counts['oldest'] > 0 && $now - $counts['oldest'] < ErpExchange::WATCH_EVERY);
        if ($open['late'] && $flowing) {
            $news[] = self::DRAINED;
        }

        return ['open' => ['late' => $late || ($open['late'] && ! $flowing), 'parked' => $parked], 'news' => $news];
    }

    /** One check, from the safety run: reads the queue, emails what is new, and keeps the incidents open. */
    public static function check(int $now): void
    {
        if (! ErpOutbox::installed()) {
            return;
        }
        try {
            $counts = ErpOutbox::counts($now);
        } catch (StockSourceUnavailable $e) {
            self::log('warning', 'the erp alert could not read the queue');

            return;
        }
        $open     = self::open();
        $decision = self::decide($counts, $open, $now, ErpOutbox::state()['until']);
        if ($decision['news'] !== [] && ! self::mail($decision['news'], $counts)) {
            self::log('warning', 'the erp alert email could not be sent; the next check tries again');

            return;
        }
        if ($decision['open'] !== $open) {
            update_option(self::STATE_OPTION, $decision['open'], false);
        }
    }

    /**
     * The addresses on the screen, or WooCommerce's stock notification recipient when none is set, or the site's
     * address when that is empty too.
     *
     * @return list<string>
     */
    public static function recipients(): array
    {
        $set = self::addresses((string) get_option(self::TO_OPTION, ''));
        if ($set !== []) {
            return $set;
        }

        $stock = self::addresses((string) get_option('woocommerce_stock_email_recipient', ''));

        return $stock !== [] ? $stock : self::addresses((string) get_option('admin_email', ''));
    }

    /**
     * The valid addresses in a list separated by commas, semicolons or spaces.
     *
     * @return list<string>
     */
    public static function addresses(string $list): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
            if (is_email($address) && ! in_array($address, $out, true)) {
                $out[] = $address;
            }
        }

        return $out;
    }

    /** @return array{late:bool,parked:bool} */
    private static function open(): array
    {
        $open = get_option(self::STATE_OPTION, []);
        $open = is_array($open) ? $open : [];

        return ['late' => ! empty($open['late']), 'parked' => ! empty($open['parked'])];
    }

    /**
     * @param list<string> $news
     * @param array{waiting:int,parked:int,sent:int,oldest:int} $counts
     */
    private static function mail(array $news, array $counts): bool
    {
        $to = self::recipients();
        if ($to === []) {
            return false;
        }
        return StaffMail::send($to, 'erp', static function () use ($news, $counts): array {
            $until = (int) ErpOutbox::state()['until'];

            return [
                'news'    => $news,
                'waiting' => $counts['waiting'],
                'parked'  => $counts['parked'],
                'oldest'  => $counts['oldest'],
                'retry'   => $until > time() ? $until : 0,
                'url'     => admin_url(ErpSettings::SCREEN),
            ];
        });
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
