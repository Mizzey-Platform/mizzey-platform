<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Sheet;

defined('ABSPATH') || exit;

use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockSourceRefused;
use MizzeySite\Stock\StockSourceUnavailable;
use MizzeySite\Stock\StoreStockSource;

/**
 * Applies the checked sheet to the store's own stock, and undoes the last one applied, a batch a request.
 *
 * The preview decides which rows are tried, never the figure: each row's figure is worked out again under the item's
 * own stock lock, from what orders changed by then. Each row has one key in the stock history, and another for its
 * undo, so a request sent twice, two tabs, or a request that died are all one change; the next request goes on with
 * the rows that are not marked yet. The sheet is marked before its first figure is written, so a sheet that changed
 * anything is never dropped as one nobody applied.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-008 to FR-013.
 */
final class SheetApply
{
    public const BATCH      = 50;
    public const REASON_MIN = 3;
    public const REASON_MAX = 150;
    public const UNDO_FOR   = 7 * 86400;

    /** A busy item is waited for this long, so that no request runs far past its time. */
    private const WAIT = 3;

    /**
     * Applies the next rows of the open sheet. The first request must bring a reason and say the preview was read;
     * later ones only continue. When another request is at the sheets, this one does nothing and says `busy`.
     *
     * @return string Why it was refused: `not_open`, `no_reason`, `not_read` or `busy`; empty when it was not.
     *
     * @throws \RuntimeException When what was done could not be stored.
     */
    public static function apply(int $sheet, int $user, string $reason = '', bool $read = false): string
    {
        return (string) (SheetRows::locked(0, static function () use ($sheet, $user, $reason, $read): string {
            $open = SheetRows::current();
            if (($open['id'] ?? 0) !== $sheet) {
                // A press that came after the last row has nothing left to do, and nothing went wrong.
                return self::kept($sheet) === null ? 'not_open' : '';
            }
            if ($open['state'] === SheetRows::CHECKED) {
                $reason = mb_substr(trim(sanitize_text_field($reason)), 0, self::REASON_MAX);
                if (mb_strlen($reason) < self::REASON_MIN) {
                    return 'no_reason';
                }
                if (! $read) {
                    return 'not_read';
                }
                SheetRows::become($sheet, SheetRows::APPLYING, ['reason' => $reason, 'applied_by' => $user, 'applied_at' => gmdate('Y-m-d H:i:s')]);
            } elseif ($open['state'] === SheetRows::APPLYING) {
                $reason = (string) $open['reason'];
            } else {
                return $open['state'] === SheetRows::UNDOING ? '' : 'not_open';
            }
            if (self::batch($sheet, false, static fn (array $row): array => self::applyRow($row, (int) $open['count_started'], $reason, $user))) {
                SheetRows::become($sheet, SheetRows::APPLIED);
            }

            return '';
        }) ?? 'busy');
    }

    /**
     * Undoes the next rows of the last sheet, applied or part applied.
     *
     * @return string `no_undo` or `busy` when it is refused.
     *
     * @throws \RuntimeException When what was done could not be stored.
     */
    public static function undo(int $sheet, int $user): string
    {
        return (string) (SheetRows::locked(0, static function () use ($sheet, $user): string {
            $kept = self::kept($sheet);
            if ($kept === null) {
                return 'no_undo';
            }
            if ($kept['state'] === SheetRows::UNDONE) {
                return '';
            }
            if ($kept['state'] !== SheetRows::UNDOING) {
                if ((self::undoable()['id'] ?? 0) !== $sheet) {
                    return 'no_undo';
                }
                SheetRows::settle($kept);
                SheetRows::become($sheet, SheetRows::UNDOING, ['undone_by' => $user, 'undone_at' => gmdate('Y-m-d H:i:s')]);
            }
            if (self::batch($sheet, true, static fn (array $row): array => self::undoRow($row, (string) $kept['reason'], $user))) {
                SheetRows::endUndo($sheet);
            }

            return '';
        }) ?? 'busy');
    }

    /**
     * The sheet Undo is offered for: the last one that changed anything, for seven days, and while no newer one is
     * open. Null when there is none.
     *
     * @return array<string,int|string>|null
     */
    public static function undoable(): ?array
    {
        $last = SheetRows::kept()[0] ?? null;
        if ($last === null || ! in_array($last['state'], [SheetRows::APPLYING, SheetRows::APPLIED, SheetRows::STOPPED], true)
            || $last['applied_at'] < time() - self::UNDO_FOR
            || ! in_array(SheetRows::current()['id'] ?? $last['id'], [$last['id']], true)
            || SheetRows::next($last['id'], true, 1) === []) {
            return null;
        }

        return $last;
    }

    /** @return array<string,int|string>|null */
    private static function kept(int $sheet): ?array
    {
        return array_column(SheetRows::kept(), null, 'id')[$sheet] ?? null;
    }

    /**
     * Does the next rows, as many as the time allows, each marked as soon as it is done.
     *
     * @param callable(array<string,string|null>): array<string,int|string|null> $work
     * @return bool Whether none is left.
     */
    private static function batch(int $sheet, bool $undo, callable $work): bool
    {
        $until = microtime(true) + SheetRows::SECONDS;
        foreach (SheetRows::next($sheet, $undo, self::BATCH) as $at => $row) {
            if ($at > 0 && microtime(true) > $until) {
                return false;
            }
            SheetRows::mark((int) $row['id'], $work($row));
        }

        return SheetRows::next($sheet, $undo, 1) === [];
    }

    /**
     * @param array<string,string|null> $row
     * @return array<string,int|string|null> What to mark on it.
     */
    private static function applyRow(array $row, int $since, string $reason, int $user): array
    {
        $key  = self::key($row);
        $done = self::on($row, $key, static fn (StockItem $item): array => (new StoreStockSource())->count($item, (int) SheetFile::number((string) $row['typed']), $since, $key, self::reason(/* translators: %s: the reason staff gave for the sheet. */ __('Stock sheet: %s', 'mizzey-site'), $reason), $user));
        if ($done['outcome'] !== SheetRows::ROW_APPLIED) {
            return ['outcome' => $done['outcome'], 'becomes' => null, 'recount' => 0];
        }

        return SheetRows::applied($done);
    }

    /**
     * @param array<string,string|null> $row
     * @return array<string,int|string|null> What to mark on it.
     */
    private static function undoRow(array $row, string $reason, int $user): array
    {
        $key  = "sheet-{$row['sheet_id']}-undo-{$row['item_id']}";
        $done = self::on($row, $key, static fn (StockItem $item): array => (new StoreStockSource())->takeBack($item, self::key($row), $key, self::reason(/* translators: %s: the reason staff gave for the sheet. */ __('Stock sheet undone: %s', 'mizzey-site'), $reason), $user));

        return ['undo_state' => $done['outcome'], 'given_back' => in_array($done['outcome'], ['undone', 'short'], true) ? $done['delta'] : null];
    }

    /**
     * Runs the work on the row's item, under its lock, when it is still an item of the store's own stock. A change
     * already recorded under the key goes on whatever the item is now: it is finished, not started.
     *
     * @param array<string,string|null> $row
     * @param callable(StockItem): array<string,mixed> $work
     * @return array<string,mixed> With the outcome: the work's own, what the item is now, or `failed`.
     */
    private static function on(array $row, string $key, callable $work): array
    {
        $id = (int) $row['item_id'];
        try {
            $item = StockIdentity::resolve($id);
            if ($item === null || $item->id !== $id) {
                return ['outcome' => 'unknown'];
            }

            return StoreStockSource::exclusive($item, static function () use ($id, $item, $key, $work): array {
                if (StoreStockSource::recorded($key) === null) {
                    $is = SheetRows::judge(0, false, 1, SheetItems::items([$id])[$id] ?? null, 0, false)['kind'];
                    if (! in_array($is, SheetRows::TAKEN, true)) {
                        return ['outcome' => $is];
                    }
                }

                return $work($item);
            }, self::WAIT);
        } catch (StockSourceRefused | StockSourceUnavailable) {
            return ['outcome' => SheetRows::ROW_FAILED];
        }
    }

    /** What the stock history says of a change, no longer than it holds in any language. */
    private static function reason(string $words, string $reason): string
    {
        return mb_substr(sprintf($words, $reason), 0, StoreStockSource::REASON_MAX);
    }

    /** @param array<string,string|null> $row */
    private static function key(array $row): string
    {
        return "sheet-{$row['sheet_id']}-{$row['item_id']}";
    }
}
