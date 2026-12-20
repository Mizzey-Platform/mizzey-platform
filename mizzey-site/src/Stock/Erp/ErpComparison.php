<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSourceUnavailable;

defined('ABSPATH') || exit;

/**
 * The nightly comparison (FR-005, US4): at 03:00 site time (Cairo) it reads the ERP's figures through the adapter's
 * snapshot, page by page with the cursor, and compares each store-source item's figure, less the changes still
 * waiting to reach the ERP (as the feed set counts them), with the ERP's. It only reports, it never changes a figure
 * (AC-3): the result is stored for the settings screen ("Last comparison"), and the alert recipients get one email a
 * run when figures differ. A snapshot that fails, or never ends, fails the whole run; the next night tries again from
 * the first page, and the recipients hear once until a run succeeds.
 *
 * The action is scheduled one night at a time (a single action at the next 03:00 in the site's time zone, so a change
 * of summer time never moves it) while the exchange switch is on, and removed when it is off. The five-minute safety
 * run puts back a lost one. One comparison runs at a time, under a database lock.
 */
final class ErpComparison
{
    public const HOOK          = 'mizzey_erp_compare';
    public const RESULT_OPTION = 'mizzey_erp_comparison';
    public const PAGE_SIZE     = 200;
    public const MAX_PAGES     = 2000;
    public const KEEP          = 500;
    public const AT_HOUR       = 3;
    public const MAIL_MAX      = 20;
    private const SKU_MAX      = 100;

    public static function register(): void
    {
        add_action(self::HOOK, [self::class, 'nightly'], 10, 0);
    }

    /** The next 03:00 in the site's time zone after `$now`. */
    public static function nextNight(int $now): int
    {
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone(wp_timezone());
        $at    = $local->setTime(self::AT_HOUR, 0);
        if ($at->getTimestamp() <= $now) {
            $at = $local->add(new \DateInterval('P1D'))->setTime(self::AT_HOUR, 0);
        }

        return $at->getTimestamp();
    }

    /** The comparison is scheduled while the switch is on and removed when it is off. Never fails the caller. */
    public static function keep(): void
    {
        if (! function_exists('as_schedule_single_action') || ! function_exists('as_get_scheduled_actions') || ! function_exists('as_unschedule_all_actions')) {
            return;
        }
        try {
            if (! ErpExchange::on()) {
                as_unschedule_all_actions(self::HOOK, [], ErpExchange::GROUP);

                return;
            }
            $pending = as_get_scheduled_actions(['hook' => self::HOOK, 'group' => ErpExchange::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1], 'ids');
            if ($pending === []) {
                as_schedule_single_action(self::nextNight(time()), self::HOOK, [], ErpExchange::GROUP);
            }
        } catch (\Throwable $e) {
            self::log('warning', 'the erp comparison could not be scheduled: ' . ErpAnswer::clean($e->getMessage()));
        }
    }

    /** The Action Scheduler action: one run, then the next night (even when the run dies). */
    public static function nightly(): void
    {
        try {
            if (ErpExchange::on()) {
                self::run(time());
            }
        } finally {
            self::keep();
        }
    }

    /**
     * One comparison: null when the exchange is off, the queue is not installed or another comparison runs.
     *
     * @return array<string, mixed>|null The stored result.
     */
    public static function run(int $now, int $pageSize = self::PAGE_SIZE): ?array
    {
        if (! ErpExchange::on() || ! ErpOutbox::installed()) {
            return null;
        }
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'erp_compare', 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return null;
        }
        try {
            $previous = get_option(self::RESULT_OPTION);
            $result   = self::compare($now, max(1, $pageSize));
            update_option(self::RESULT_OPTION, $result, false);
            self::log($result['state'] === 'done' ? 'info' : 'warning', 'erp comparison ' . $result['state'] . ($result['state'] === 'done'
                ? ': ' . $result['compared'] . ' compared, ' . $result['difference_count'] . ' differences'
                : ': ' . $result['answer']));
            self::tell($result, is_array($previous) ? $previous : []);

            return $result;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** @return array<string, mixed> */
    private static function compare(int $now, int $pageSize): array
    {
        $erp   = [];
        $pages = 0;
        try {
            $adapter = ErpExchange::adapter();
            $cursor  = '';
            $seen    = [];
            while (true) {
                $page = $adapter->snapshot($cursor, $pageSize);
                if ($page->failure !== null) {
                    return self::failed($now, $pages, $page->failure->line());
                }
                $pages++;
                foreach ($page->items as $item) {
                    $sku = is_array($item) ? substr(trim((string) ($item['sku'] ?? '')), 0, self::SKU_MAX) : '';
                    if ($sku !== '') {
                        $erp[$sku] = isset($item['available']) && is_numeric($item['available']) ? (int) $item['available'] : null;
                    }
                }
                $next = $page->nextCursor;
                if ($next === null) {
                    break;
                }
                if (isset($seen[$next]) || $next === $cursor || $pages >= self::MAX_PAGES) {
                    return self::failed($now, $pages, __('The ERP did not finish its list of figures.', 'mizzey-site'));
                }
                $seen[$next] = true;
                $cursor      = $next;
            }
            $records = self::records();
            if ($records === null) {
                return self::failed($now, $pages, __('The store\'s figures could not be read.', 'mizzey-site'));
            }
            $unsent = ErpOutbox::unsentAll();
        } catch (StockSourceUnavailable $e) {
            return self::failed($now, $pages, __('The queue could not be read.', 'mizzey-site'));
        } catch (\Throwable $e) {
            return self::failed($now, $pages, ErpAnswer::clean($e->getMessage()));
        }

        $known       = [];
        $compared    = 0;
        $differences = [];
        $notInErp    = [];
        foreach ($records as $row) {
            $id          = (int) $row->id;
            $sku         = substr((string) $row->sku, 0, self::SKU_MAX);
            $known[$sku] = true;
            if ((string) $row->manage !== 'yes') {
                continue;
            }
            $item = StockIdentity::resolve($id);
            if ($item === null || $item->id !== $id || StockMode::sourceFor($item) !== StockMode::STORE) {
                continue;
            }
            $compared++;
            if (! array_key_exists($sku, $erp)) {
                $notInErp[] = $sku;
                continue;
            }
            $store   = (int) round((float) $row->stock);
            $waiting = $unsent[$id] ?? 0;
            if ($erp[$sku] !== $store - $waiting) {
                $differences[] = ['sku' => $sku, 'item' => $id, 'store' => $store, 'erp' => $erp[$sku], 'waiting' => $waiting];
            }
        }
        $notInStore = array_values(array_map('strval', array_keys(array_diff_key($erp, $known))));

        return [
            'state'              => 'done',
            'started'            => $now,
            'finished'           => time(),
            'pages'              => $pages,
            'read'               => count($erp),
            'compared'           => $compared,
            'differences'        => array_slice($differences, 0, self::KEEP),
            'difference_count'   => count($differences),
            'not_in_erp'         => array_slice($notInErp, 0, self::KEEP),
            'not_in_erp_count'   => count($notInErp),
            'not_in_store'       => array_slice($notInStore, 0, self::KEEP),
            'not_in_store_count' => count($notInStore),
        ];
    }

    /** @return array<string, mixed> */
    private static function failed(int $now, int $pages, string $answer): array
    {
        return ['state' => 'failed', 'started' => $now, 'finished' => time(), 'pages' => $pages, 'answer' => ErpAnswer::clean($answer)];
    }

    /**
     * Every record with a SKU that holds stock, source language only under WPML (a copy shares its source's stock):
     * id, SKU, whether it tracks stock, its stock figure. Null when the database cannot be read.
     *
     * @return list<object>|null
     */
    private static function records(): ?array
    {
        global $wpdb;
        $wpml = (string) apply_filters('wpml_default_language', '') !== '';
        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT p.ID AS id, s.meta_value AS sku, m.meta_value AS manage, k.meta_value AS stock FROM {$wpdb->posts} p"
            . " INNER JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_sku' AND s.meta_value <> ''"
            . " LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock'"
            . " LEFT JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = '_stock'"
            . ($wpml ? " LEFT JOIN {$wpdb->prefix}icl_translations t ON t.element_id = p.ID AND t.element_type IN ('post_product', 'post_product_variation')" : '') // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
            . " WHERE p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft')"
            . ($wpml ? ' AND t.source_language_code IS NULL' : '') . ' ORDER BY p.ID' // phpcs:ignore WordPress.DB.PreparedSQL -- fixed text.
        );
        if (! is_array($rows) || $wpdb->last_error !== '') {
            return null;
        }

        return $rows;
    }

    /**
     * One email a run: when figures differ, or when a run fails after one that did not (a failing ERP is reported
     * once, not every night). Items only one side knows are mentioned in that email, never a reason for one.
     *
     * @param array<string, mixed> $result
     * @param array<string, mixed> $previous
     */
    private static function tell(array $result, array $previous): void
    {
        $failed = $result['state'] === 'failed';
        if ($failed ? ($previous['state'] ?? '') === 'failed' : $result['difference_count'] === 0) {
            return;
        }
        $to = ErpAlert::recipients();
        if ($to === []) {
            return;
        }
        $lines = [];
        if ($failed) {
            $subject = __('The nightly stock comparison with the ERP failed', 'mizzey-site');
            /* translators: 1: what the ERP answered, 2: date and time. */
            $lines[] = sprintf(__('The ERP\'s figures could not be read: %1$s. Nothing was changed. The comparison runs again at %2$s.', 'mizzey-site'), $result['answer'], ErpSettings::when(self::nextNight(time())));
        } else {
            $count   = (int) $result['difference_count'];
            /* translators: %d: number of differences. */
            $subject = sprintf(_n('The nightly stock comparison found %d difference with the ERP', 'The nightly stock comparison found %d differences with the ERP', $count, 'mizzey-site'), $count);
            /* translators: %d: number of items compared. */
            $lines[] = sprintf(__('%d items were compared. Nothing was changed: the figures below are for staff to check.', 'mizzey-site'), $result['compared']);
            $list = [];
            foreach (array_slice($result['differences'], 0, self::MAIL_MAX) as $row) {
                /* translators: 1: SKU, 2: the store's figure, 3: the ERP's figure, 4: changes still waiting to reach the ERP. */
                $list[] = sprintf(__('%1$s: store %2$d, ERP %3$s, waiting %4$d', 'mizzey-site'), ErpAnswer::clean($row['sku'], self::SKU_MAX), $row['store'], $row['erp'] === null ? __('no figure', 'mizzey-site') : (string) $row['erp'], $row['waiting']);
            }
            if ($count > self::MAIL_MAX) {
                /* translators: %d: number of differences not listed. */
                $list[] = sprintf(__('and %d more', 'mizzey-site'), $count - self::MAIL_MAX);
            }
            $lines[] = implode("\n", $list);
            if ($result['not_in_erp_count'] > 0 || $result['not_in_store_count'] > 0) {
                /* translators: 1: number of store SKUs the ERP does not know, 2: number of ERP SKUs the store does not have. */
                $lines[] = sprintf(__('%1$d store SKUs are not in the ERP, and %2$d ERP SKUs are not in the store.', 'mizzey-site'), $result['not_in_erp_count'], $result['not_in_store_count']);
            }
        }
        /* translators: %s: link to the settings screen. */
        $lines[] = sprintf(__('The last comparison is on the ERP settings screen: %s', 'mizzey-site'), admin_url(ErpSettings::SCREEN));
        if (! wp_mail($to, $subject, implode("\n\n", $lines))) {
            self::log('warning', 'the erp comparison email could not be sent');
        }
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
