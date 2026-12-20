<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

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
     * What a check finds: the incidents open after it, and what to tell staff now.
     *
     * @param array{waiting:int,parked:int,oldest:int} $counts
     * @param array{late:bool,parked:bool} $open
     * @return array{open:array{late:bool,parked:bool},news:list<string>}
     */
    public static function decide(array $counts, array $open, int $now): array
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
        if ($open['late'] && $counts['waiting'] === 0) {
            $news[] = self::DRAINED;
        }

        return ['open' => ['late' => $late || ($open['late'] && $counts['waiting'] > 0), 'parked' => $parked], 'news' => $news];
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
        $decision = self::decide($counts, $open, $now);
        if ($decision['news'] !== [] && ! self::mail($decision['news'], $counts)) {
            self::log('warning', 'the erp alert email could not be sent; the next check tries again');

            return;
        }
        if ($decision['open'] !== $open) {
            update_option(self::STATE_OPTION, $decision['open'], false);
        }
    }

    /**
     * The addresses on the screen, or WooCommerce's stock notification recipient when none is set.
     *
     * @return list<string>
     */
    public static function recipients(): array
    {
        $set = self::addresses((string) get_option(self::TO_OPTION, ''));
        if ($set !== []) {
            return $set;
        }

        return self::addresses((string) get_option('woocommerce_stock_email_recipient', get_option('admin_email', '')));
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
        $subjects = [
            self::LATE    => __('Stock changes are waiting to reach the ERP', 'mizzey-site'),
            self::PARKED  => __('The ERP refused stock changes', 'mizzey-site'),
            self::DRAINED => __('Stock changes are reaching the ERP again', 'mizzey-site'),
        ];
        $lines = [];
        if (in_array(self::LATE, $news, true)) {
            $lines[] = sprintf(
                /* translators: 1: number of changes, 2: date and time the oldest was made. */
                __('%1$d stock changes have not reached the ERP yet. The oldest was made on %2$s. The store keeps selling and sends them as soon as the ERP answers.', 'mizzey-site'),
                $counts['waiting'],
                ErpSettings::when($counts['oldest'])
            );
            $until = ErpOutbox::state()['until'];
            if ($until > time()) {
                /* translators: %s: date and time. */
                $lines[] = sprintf(__('The ERP did not answer; the store tries again at %s.', 'mizzey-site'), ErpSettings::when($until));
            }
        }
        if (in_array(self::PARKED, $news, true)) {
            /* translators: %d: number of changes. */
            $lines[] = sprintf(__('The ERP refused %d stock changes. They are kept aside: check them, then choose Retry parked on the settings screen.', 'mizzey-site'), $counts['parked']);
        }
        if (in_array(self::DRAINED, $news, true)) {
            $lines[] = __('Every waiting stock change has reached the ERP. Nothing is waiting now.', 'mizzey-site');
        }
        /* translators: %s: link to the settings screen. */
        $lines[] = sprintf(__('Details: %s', 'mizzey-site'), admin_url(ErpSettings::SCREEN));

        return (bool) wp_mail($to, $subjects[$news[0]], implode("\n\n", $lines));
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
