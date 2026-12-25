<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Sheet;

defined('ABSPATH') || exit;

use MizzeySite\Catalogue\Import\SkuIndex;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StoreStockSource;

/**
 * The sheet that was uploaded, its rows, and what each of them would do. Two tables of our own hold them; nothing here
 * writes stock: SheetApply does, and marks here what became of each row.
 *
 * One sheet is open at a time. Everything that changes the two tables takes one lock, so two uploads, or a check and a
 * discard, cannot cross. A sheet nobody applied is dropped after a day; one that changed a figure is kept, the last five.
 *
 * A row waits (its kind is empty) until the check reaches it. The check works in batches: the SKUs of a batch are
 * matched to records with the comparison the database itself uses (SkuIndex), each record to its stock identity, so
 * the SKU of a translation is the same item, and the facts and the changes since the count are read for all at once.
 *
 * See specs/093-own-stock-sheet-and-returns, FR-005, FR-006, FR-007, FR-009 to FR-014.
 */
final class SheetRows
{
    public const SCHEMA   = 'mizzey_stock_sheet_schema';
    public const VERSION  = '2';
    public const BATCH    = 200;
    public const SECONDS  = 10;
    public const PER_PAGE = 50;

    /** The kinds an apply would act on, or that already read right. Every other kind is a row that is not applied. */
    public const TAKEN = ['change', 'first', 'zero', 'same'];

    /** What became of a row that is not simply what kept it from being applied. */
    public const ROW_APPLIED = 'applied';
    public const ROW_FAILED  = 'failed';

    /** A sheet's state: its rows are being stored, are being checked, or are all checked. */
    private const LOADING  = 'loading';
    public const CHECKING = 'checking';
    public const CHECKED   = 'checked';

    /** Once it has begun to change figures: under way, all done, stopped part way, being undone, undone. */
    public const APPLYING = 'applying';
    public const APPLIED  = 'applied';
    public const STOPPED  = 'stopped';
    public const UNDOING  = 'undoing';
    public const UNDONE   = 'undone';

    private const BEGUN = "'applying', 'applied', 'stopped', 'undoing', 'undone'";
    private const KEEP  = 5;

    private const COUNT_WITHIN = 7 * 86400;
    private const KEPT_FOR     = 86400;
    private const SKU_MAX      = 100;

    public static function register(): void
    {
        add_action('init', [self::class, 'install'], 1);
    }

    /** The table of sheets. */
    public static function sheets(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_stock_sheets';
    }

    /** The table of their rows. */
    public static function rows(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'mizzey_stock_sheet_rows';
    }

    public static function ready(): bool
    {
        return get_option(self::SCHEMA) === self::VERSION;
    }

    /** Creates the two tables once (idempotent), on a site that already has the plugin too. */
    public static function install(): void
    {
        if (self::ready()) {
            return;
        }
        self::locked(0, static function (): void {
            global $wpdb;
            wp_cache_delete(self::SCHEMA, 'options');
            wp_cache_delete('alloptions', 'options');
            if (self::ready()) {
                return;
            }
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            $charset = $wpdb->get_charset_collate();
            $sheets  = self::sheets();
            $rows    = self::rows();
            dbDelta("CREATE TABLE {$sheets} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  state varchar(10) NOT NULL DEFAULT '',
  file_name varchar(190) NOT NULL DEFAULT '',
  count_started datetime NOT NULL,
  created_at datetime NOT NULL,
  contents varchar(64) NOT NULL DEFAULT '',
  reason varchar(190) NOT NULL DEFAULT '',
  applied_by bigint(20) unsigned NOT NULL DEFAULT 0,
  applied_at datetime DEFAULT NULL,
  undone_by bigint(20) unsigned NOT NULL DEFAULT 0,
  undone_at datetime DEFAULT NULL,
  PRIMARY KEY  (id)
) {$charset};");
            dbDelta("CREATE TABLE {$rows} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  sheet_id bigint(20) unsigned NOT NULL DEFAULT 0,
  place varchar(60) NOT NULL DEFAULT '',
  sku varchar(110) NOT NULL DEFAULT '',
  typed varchar(40) NOT NULL DEFAULT '',
  repeated tinyint(1) NOT NULL DEFAULT 0,
  kind varchar(20) NOT NULL DEFAULT '',
  item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  figure_now int(11) DEFAULT NULL,
  moved int(11) DEFAULT NULL,
  becomes int(11) DEFAULT NULL,
  recount tinyint(1) NOT NULL DEFAULT 0,
  outcome varchar(20) NOT NULL DEFAULT '',
  undo_state varchar(20) NOT NULL DEFAULT '',
  given_back int(11) DEFAULT NULL,
  PRIMARY KEY  (id),
  KEY sheet_kind (sheet_id,kind)
) {$charset};");
            // Saved as done only when it is, or the next admin page tries again: an ALTER that failed says nothing here.
            foreach ([$sheets => ['contents', 'reason', 'applied_by', 'applied_at', 'undone_by', 'undone_at'], $rows => ['outcome', 'undo_state', 'given_back']] as $table => $added) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- a table name of ours.
                $columns = $wpdb->get_col("SHOW COLUMNS FROM {$table}");
                if (array_diff($added, (array) $columns) !== []) {
                    return;
                }
            }
            update_option(self::SCHEMA, self::VERSION, true);
        });
    }

    /**
     * When counting started, from the field's text in the store's own time.
     *
     * @return int|string The moment, or why it is refused: `no_time`, `future` or `too_old`.
     */
    public static function countStarted(string $typed, \DateTimeZone $zone, int $now): int|string
    {
        foreach (['Y-m-d\TH:i:s', 'Y-m-d\TH:i'] as $format) {
            $time = \DateTimeImmutable::createFromFormat('!' . $format, $typed, $zone);
            if ($time === false || $time->format($format) !== $typed) {
                continue;
            }
            $at = $time->getTimestamp();

            return match (true) {
                $at > $now                      => 'future',
                $at < $now - self::COUNT_WITHIN => 'too_old',
                default                         => $at,
            };
        }

        return 'no_time';
    }

    /**
     * What a row is, and the figure the item would get: the count with every order change since it started, never
     * below nothing.
     *
     * @param int|false|null           $count   The cell, as SheetFile::number() reads it.
     * @param int                      $matches How many stock items carry the SKU.
     * @param array<string,mixed>|null $item    The item's facts (SheetItems::items()), when there is one.
     * @param int                      $moved   What orders changed since the count started.
     * @param bool                     $staff   Whether anything but an order changed it since.
     * @return array{kind:string,becomes:?int,recount:bool}
     */
    public static function judge(int|false|null $count, bool $repeated, int $matches, ?array $item, int $moved, bool $staff): array
    {
        $place = $item === null ? '' : SheetItems::place($item);
        $kind  = match (true) {
            $repeated                                => 'repeated',
            $count === null                          => 'blank',
            $count === false                         => 'bad',
            $matches > 1                             => 'shared',
            $matches === 0 || $item === null         => 'unknown',
            $place !== 'row'                         => $place,
            $item['source'] !== StockMode::STORE     => 'erp',
            $staff                                   => 'staff',
            default                                  => '',
        };
        if ($kind !== '') {
            return ['kind' => $kind, 'becomes' => null, 'recount' => false];
        }
        $becomes = max(0, $count + $moved);
        $kind    = match (true) {
            $item['figure'] === $becomes => 'same',
            $becomes === 0               => 'zero',
            $item['figure'] === null     => 'first',
            default                      => 'change',
        };

        return ['kind' => $kind, 'becomes' => $becomes, 'recount' => $count + $moved < 0];
    }

    /**
     * Stores an uploaded sheet to be checked.
     *
     * @param list<array{place:string,sku:string,counted:string}> $lines
     * @return int The sheet, or 0 when another one is open.
     *
     * @throws \RuntimeException When it could not be stored.
     */
    public static function create(int $userId, string $fileName, int $countStarted, array $lines): int
    {
        // A SKU the store cannot hold is matched with nothing, so it is not compared either.
        $index = SkuIndex::build(array_filter(array_column($lines, 'sku'), self::fits(...)));
        $keys  = array_map(static fn (array $line): string => $line['sku'] !== '' && self::fits($line['sku']) ? $index->key($line['sku']) : '', $lines);
        $times = array_count_values($keys);

        $contents = self::contents($lines);

        return (int) self::locked(10, static function () use ($userId, $fileName, $countStarted, $lines, $keys, $times, $contents): int {
            global $wpdb;
            if (! self::ready()) {
                throw new \RuntimeException('the tables are not installed');
            }
            if (self::current() !== null) {
                return 0;
            }
            // Whatever is left is a sheet past its day, or one whose request died while it was being stored.
            self::clear();
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- placeholders only.
            $stored = $wpdb->insert(self::sheets(), [
                'user_id'       => $userId,
                'state'         => self::LOADING,
                'file_name'     => mb_substr(sanitize_text_field($fileName), 0, 190),
                'count_started' => gmdate('Y-m-d H:i:s', $countStarted),
                'created_at'    => gmdate('Y-m-d H:i:s'),
                'contents'      => $contents,
            ], ['%d', '%s', '%s', '%s', '%s', '%s']);
            $sheet = (int) $wpdb->insert_id;
            if ($stored !== 1 || $sheet < 1) {
                throw new \RuntimeException('the sheet was not stored');
            }
            foreach (array_chunk($lines, 500, true) as $part) {
                $values = [];
                foreach ($part as $at => $line) {
                    array_push($values, $sheet, mb_substr($line['place'], 0, 60), self::cut($line['sku'], self::SKU_MAX + 10), self::cut($line['counted'], 40), $keys[$at] !== '' && $times[$keys[$at]] > 1 ? 1 : 0);
                }
                if ($wpdb->query($wpdb->prepare('INSERT INTO ' . self::rows() . ' (sheet_id, place, sku, typed, repeated) VALUES ' . implode(',', array_fill(0, count($part), '(%d, %s, %s, %s, %d)')), $values)) !== count($part)) {
                    self::clear();
                    throw new \RuntimeException('the rows were not stored');
                }
            }
            $wpdb->update(self::sheets(), ['state' => self::CHECKING], ['id' => $sheet], ['%s'], ['%d']);
            // phpcs:enable

            return $sheet;
        });
    }

    /**
     * The open sheet, with how far its check, its apply or its undo is, or null. One that has begun to change figures
     * stays open whatever its age.
     *
     * @return array<string,int|string>|null
     */
    public static function current(): ?array
    {
        if (! self::ready()) {
            return null;
        }
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- the lists are this class's own.
        $sheet = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::sheets() . ' WHERE state IN (%s, %s) OR (state IN (%s, %s) AND created_at > %s) ORDER BY id DESC LIMIT 1', self::APPLYING, self::UNDOING, self::CHECKING, self::CHECKED, gmdate('Y-m-d H:i:s', time() - self::KEPT_FOR)), ARRAY_A);
        if (! is_array($sheet)) {
            return null;
        }
        [$of, $done] = match ($sheet['state']) {
            self::APPLYING => [self::taken(), "outcome <> ''"],
            self::UNDOING  => [self::changed(), "undo_state <> ''"],
            default        => ['1 = 1', "kind <> ''"],
        };
        $rows = (array) $wpdb->get_row($wpdb->prepare('SELECT COUNT(*) AS total, SUM(CASE WHEN ' . $done . ' THEN 1 ELSE 0 END) AS done FROM ' . self::rows() . ' WHERE sheet_id = %d AND ' . $of, $sheet['id']), ARRAY_A);
        // phpcs:enable

        return self::shape($sheet) + ['total' => (int) ($rows['total'] ?? 0), 'done' => (int) ($rows['done'] ?? 0)];
    }

    /**
     * The sheets that changed figures, or began to, newest first: the last five are kept.
     *
     * @return list<array<string,int|string>>
     */
    public static function kept(): array
    {
        if (! self::ready()) {
            return [];
        }
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return array_map(self::shape(...), (array) $wpdb->get_results('SELECT * FROM ' . self::sheets() . ' WHERE state IN (' . self::BEGUN . ') ORDER BY id DESC LIMIT ' . self::KEEP, ARRAY_A));
    }

    /**
     * The kept sheet that already applied these counts for this counting time, or null. One that was undone, stopped
     * or left with a failed row may be uploaded again. The same counts with another counting time are not refused, as
     * a true recount can be identical: likeIt() finds those.
     *
     * @param list<array{place:string,sku:string,counted:string}> $lines
     * @return array<string,int|string>|null
     */
    public static function sameAs(int $countStarted, array $lines): ?array
    {
        $contents = self::contents($lines);
        foreach (self::kept() as $sheet) {
            if ($sheet['state'] === self::APPLIED && $sheet['contents'] === $contents && $sheet['count_started'] === $countStarted && self::tally($sheet['id'])['failed'] === 0) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * The last applied sheet with the same rows as this one and another counting time, or null.
     *
     * @param array<string,int|string> $open
     * @return array<string,int|string>|null
     */
    public static function likeIt(array $open): ?array
    {
        foreach (self::kept() as $sheet) {
            if ($sheet['state'] === self::APPLIED && $sheet['id'] !== $open['id'] && $sheet['contents'] === $open['contents'] && $sheet['count_started'] !== $open['count_started']) {
                return $sheet;
            }
        }

        return null;
    }

    /**
     * What tells the rows of one count from another's: each SKU with its cell. Not the file, whose bytes change each
     * time it is saved.
     *
     * @param list<array{place:string,sku:string,counted:string}> $lines
     */
    public static function contents(array $lines): string
    {
        return hash('sha256', serialize(array_map(static fn (array $line): array => [$line['sku'], $line['counted']], $lines))); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- hashed, never read back.
    }

    /**
     * Closes an open sheet. One that changed nothing yet is dropped with its rows; one part applied stops where it is
     * and is kept, so it can still be undone, but only when that is what was asked for. One that is no longer the open
     * one, or is being undone, is left alone.
     *
     * @param bool $stop Whether a part applied sheet is to stop where it is.
     * @return string Why it was refused, or an empty string.
     *
     * @throws \RuntimeException
     */
    public static function discard(int $sheet, bool $stop = false): string
    {
        return self::locked(SheetRows::SECONDS + 10, static function () use ($sheet, $stop): string {
            $open = self::current();
            if ($open === null || $open['id'] !== $sheet) {
                return 'not_open';
            }
            if ($open['state'] === self::UNDOING) {
                return 'undoing';
            }
            if ($open['state'] === self::APPLYING) {
                if (! $stop) {
                    return 'part_applied';
                }
                self::settle($open);
                self::become($sheet, self::STOPPED);

                return '';
            }
            self::clear();

            return '';
        }) ?? 'busy';
    }

    /**
     * Marks as applied the rows whose change is in the stock history and that were not marked, because the request
     * died between the two. Without it, a sheet that stops there would call them not reached.
     *
     * @param array<string,int|string> $sheet
     *
     * @throws \RuntimeException
     */
    public static function settle(array $sheet): void
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- the conditions are this class's own.
        $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::rows() . " WHERE sheet_id = %d AND outcome IN ('', 'failed') AND " . self::recorded(), $sheet['id']), ARRAY_A);
        foreach ($rows as $row) {
            $done = StoreStockSource::counted((int) $row['item_id'], (int) SheetFile::number((string) $row['typed']), (int) $sheet['count_started'], "sheet-{$row['sheet_id']}-{$row['item_id']}");
            if ($done !== null) {
                self::mark((int) $row['id'], self::applied($done));
            }
        }
    }

    /**
     * What to mark on a row whose count was applied.
     *
     * @param array{before:int,after:int,moved:int,recount:bool} $done
     * @return array<string,int|string>
     */
    public static function applied(array $done): array
    {
        return ['outcome' => self::ROW_APPLIED, 'figure_now' => $done['before'], 'moved' => $done['moved'], 'becomes' => $done['after'], 'recount' => (int) $done['recount']];
    }

    /**
     * Ends an undo. When some rows could not be undone the sheet is stopped, not undone, and their marks are taken
     * off, so Undo is offered again and goes over those rows only.
     *
     * @throws \RuntimeException
     */
    public static function endUndo(int $sheet): void
    {
        global $wpdb;
        $failed = $wpdb->update(self::rows(), ['undo_state' => ''], ['sheet_id' => $sheet, 'undo_state' => self::ROW_FAILED]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ($failed === false) {
            throw new \RuntimeException('the end of the undo was not stored');
        }
        self::become($sheet, $failed > 0 ? self::STOPPED : self::UNDONE);
    }

    /**
     * Moves a sheet to its next state, with what that state records.
     *
     * @param array<string,int|string> $also
     *
     * @throws \RuntimeException
     */
    public static function become(int $sheet, string $state, array $also = []): void
    {
        global $wpdb;
        if ($wpdb->update(self::sheets(), ['state' => $state] + $also, ['id' => $sheet]) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            throw new \RuntimeException('the state of the sheet was not stored');
        }
        if ($state === self::APPLYING) {
            // It is one of the last five from here on.
            self::clear();
        }
    }

    /**
     * The next rows to apply, or to undo.
     *
     * @return list<array<string,string|null>>
     */
    public static function next(int $sheet, bool $undo, int $limit): array
    {
        global $wpdb;
        $which = $undo ? self::changed() . " AND undo_state = ''" : self::taken() . " AND outcome = ''";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::rows() . ' WHERE sheet_id = %d AND ' . $which . ' ORDER BY id LIMIT %d', $sheet, $limit), ARRAY_A);
    }

    /**
     * Writes down what became of a row.
     *
     * @param array<string,int|string|null> $what
     *
     * @throws \RuntimeException
     */
    public static function mark(int $row, array $what): void
    {
        global $wpdb;
        if ($wpdb->update(self::rows(), $what, ['id' => $row]) === false) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            throw new \RuntimeException('what became of the row was not stored');
        }
    }

    /**
     * How many rows of a kept sheet were applied, skipped (at the check or at the apply), failed or never reached,
     * and what an undo gave back and left. `left` is how many leftOut() lists.
     *
     * @return array{applied:int,skipped:int,failed:int,waiting:int,undone:int,kept:int,left:int}
     */
    public static function tally(int $sheet): array
    {
        global $wpdb;
        $taken = self::taken();
        $count = [
            'applied' => "outcome = 'applied'",
            'skipped' => "(NOT {$taken} AND kind <> 'blank') OR outcome NOT IN ('', 'applied', 'failed')",
            'failed'  => "outcome = 'failed'",
            'waiting' => "{$taken} AND outcome = ''",
            'undone'  => "undo_state IN ('undone', 'short')",
            'kept'    => "undo_state NOT IN ('', 'undone', 'short')",
            'left'    => self::left(),
        ];
        $parts = array_map(static fn (string $name): string => "SUM(CASE WHEN {$count[$name]} THEN 1 ELSE 0 END) AS n_{$name}", array_keys($count));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        $row = (array) $wpdb->get_row($wpdb->prepare('SELECT ' . implode(', ', $parts) . ' FROM ' . self::rows() . ' WHERE sheet_id = %d', $sheet), ARRAY_A);

        return array_combine(array_keys($count), array_map(static fn (string $name): int => (int) ($row['n_' . $name] ?? 0), array_keys($count)));
    }

    /**
     * A page of a kept sheet's rows that need a look: not applied, sold past the count, or not given back whole.
     *
     * @return list<array<string,string|null>>
     */
    public static function leftOut(int $sheet, int $page): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::rows() . ' WHERE sheet_id = %d AND (' . self::left() . ') ORDER BY id LIMIT %d OFFSET %d', $sheet, self::PER_PAGE, (max(1, $page) - 1) * self::PER_PAGE), ARRAY_A);
    }

    /**
     * Checks the next rows: a batch at most, and no longer than the time a request may take. When another request is
     * at it, this one does nothing.
     */
    public static function check(int $sheet): void
    {
        self::locked(0, static function () use ($sheet): void {
            global $wpdb;
            $open = self::current();
            if ($open === null || $open['id'] !== $sheet || $open['state'] !== self::CHECKING) {
                return;
            }
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
            $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT id, sku, typed, repeated FROM ' . self::rows() . ' WHERE sheet_id = %d AND kind = %s ORDER BY id LIMIT %d', $sheet, '', self::BATCH), ARRAY_A);
            if ($rows !== []) {
                self::judgeAll($rows, $open['count_started']);

                return;
            }
            // Two SKUs can be one item: a translation may carry its own. No row of such an item is applied.
            $twice = array_map('intval', (array) $wpdb->get_col($wpdb->prepare('SELECT item_id FROM ' . self::rows() . ' WHERE sheet_id = %d AND item_id > 0 GROUP BY item_id HAVING COUNT(*) > 1', $sheet)));
            foreach (array_chunk($twice, 500) as $ids) {
                $wpdb->query($wpdb->prepare('UPDATE ' . self::rows() . ' SET kind = %s, becomes = NULL, recount = 0 WHERE sheet_id = %d AND item_id IN (' . implode(',', $ids) . ')', 'repeated', $sheet));
            }
            $wpdb->update(self::sheets(), ['state' => self::CHECKED], ['id' => $sheet], ['%s'], ['%d']);
            // phpcs:enable
        });
    }

    /** @return array<string,int> How many rows of each kind the sheet has. */
    public static function counts(int $sheet): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return array_map('intval', array_column((array) $wpdb->get_results($wpdb->prepare('SELECT kind, COUNT(*) AS n FROM ' . self::rows() . ' WHERE sheet_id = %d GROUP BY kind', $sheet), ARRAY_A), 'n', 'kind'));
    }

    /** How many rows have more sold since the count than was counted. */
    public static function recounts(int $sheet): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::rows() . ' WHERE sheet_id = %d AND recount = 1', $sheet));
    }

    /**
     * A page of the sheet's rows: those that will not be applied first, a fault before a blank, then the rest, each
     * in the file's order.
     *
     * @return list<array<string,string|null>>
     */
    public static function page(int $sheet, int $page): array
    {
        global $wpdb;
        $taken = "'" . implode("','", self::TAKEN) . "'";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
        return (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::rows() . " WHERE sheet_id = %d ORDER BY CASE WHEN kind IN ({$taken}) THEN 2 WHEN kind = 'blank' THEN 1 ELSE 0 END, id LIMIT %d OFFSET %d", $sheet, self::PER_PAGE, (max(1, $page) - 1) * self::PER_PAGE), ARRAY_A);
    }

    /**
     * Judges these rows, or as many as the time allows, and stores the answers.
     *
     * @param list<array<string,string>> $rows
     *
     * @throws \RuntimeException When the answers could not be stored.
     */
    private static function judgeAll(array $rows, int $countStarted): void
    {
        global $wpdb;
        $until   = microtime(true) + self::SECONDS;
        $records = self::records(array_column($rows, 'sku', 'id'));
        _prime_post_caches(array_values(array_unique(array_merge([], ...array_values($records)))), true, true);
        $known   = [];
        $matched = [];
        foreach ($rows as $row) {
            if ($matched !== [] && microtime(true) > $until) {
                break;
            }
            $items = [];
            foreach ($records[$row['id']] ?? [] as $record) {
                $known[$record] ??= StockIdentity::resolve($record)->id ?? 0;
                $items[$known[$record]] = $known[$record];
            }
            $matched[$row['id']] = array_values(array_filter($items));
        }
        $all   = array_values(array_unique(array_merge([], ...array_values($matched))));
        $items = SheetItems::items($all);
        $since = StoreStockSource::changesSince($all, $countStarted);
        // A switch of the whole store to the ERP or back is in no item's history.
        $erp   = StockMode::switchedSince($countStarted);
        $set   = [];
        foreach ($rows as $row) {
            if (! isset($matched[$row['id']])) {
                continue;
            }
            $ids    = array_values(array_filter($matched[$row['id']], static fn (int $id): bool => isset($items[$id])));
            $item   = count($ids) === 1 ? $items[$ids[0]] : null;
            $change = $item === null ? null : ($since[$item['id']] ?? ['moved' => 0, 'staff' => false]);
            $is     = self::judge(SheetFile::number($row['typed']), (int) $row['repeated'] === 1, count($ids), $item, $change['moved'] ?? 0, $erp || ($change['staff'] ?? false));
            $set[]  = $wpdb->prepare('(%d, %s, %d, ', $row['id'], $is['kind'], $item['id'] ?? 0)
                . implode(', ', array_map(static fn (?int $n): string => $n === null ? 'NULL' : (string) $n, [$item['figure'] ?? null, $change['moved'] ?? null, $is['becomes'], (int) $is['recount']])) . ')';
        }
        // One statement for the batch. The rows exist, and nothing removes them while the lock is held.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- each part is prepared or an integer.
        if ($wpdb->query('INSERT INTO ' . self::rows() . ' (id, kind, item_id, figure_now, moved, becomes, recount) VALUES ' . implode(',', $set) . ' ON DUPLICATE KEY UPDATE kind = VALUES(kind), item_id = VALUES(item_id), figure_now = VALUES(figure_now), moved = VALUES(moved), becomes = VALUES(becomes), recount = VALUES(recount)') === false) {
            throw new \RuntimeException('the check was not stored');
        }
    }

    /**
     * The products and variations carrying each SKU, in any language, compared as the store compares them.
     *
     * @param array<int,string> $skus By row.
     * @return array<int,list<int>> By row.
     */
    private static function records(array $skus): array
    {
        global $wpdb;
        $skus = array_filter($skus, static fn (string $sku): bool => $sku !== '' && self::fits($sku));
        if ($skus === []) {
            return [];
        }
        $wanted = array_values(array_unique($skus));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- placeholders only.
        $found = (array) $wpdb->get_results($wpdb->prepare("SELECT l.product_id AS id, l.sku AS sku FROM {$wpdb->prefix}wc_product_meta_lookup l JOIN {$wpdb->posts} p ON p.ID = l.product_id WHERE p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft') AND l.sku IN (" . implode(',', array_fill(0, count($wanted), '%s')) . ')', $wanted), ARRAY_A);
        $index = SkuIndex::build([...$wanted, ...array_column($found, 'sku')]);
        $byKey = [];
        foreach ($found as $row) {
            $byKey[$index->key((string) $row['sku'])][] = (int) $row['id'];
        }

        return array_map(static fn (string $sku): array => $byKey[$index->key($sku)] ?? [], $skus);
    }

    /** Whether a text can be a SKU of the store: no longer than its column. */
    private static function fits(string $sku): bool
    {
        return mb_strlen($sku) <= self::SKU_MAX;
    }

    /** A text no longer than its column, and never one that reads as another when it was cut. */
    private static function cut(string $text, int $length): string
    {
        return mb_strlen($text) > $length ? mb_substr($text, 0, $length - 3) . '...' : $text;
    }

    /** The rows an apply acts on, as a condition. */
    private static function taken(): string
    {
        return "kind IN ('" . implode("','", self::TAKEN) . "')";
    }

    /**
     * The rows whose figure the sheet changed, as a condition. Read from the stock history, not from the rows: one
     * whose request died after the change and before it was marked is there too.
     */
    private static function changed(): string
    {
        return self::recorded(' AND m.delta <> 0');
    }

    /** The rows the stock history has a change of this sheet for, even one that left the figure as it was. */
    private static function recorded(string $also = ''): string
    {
        $rows = self::rows();

        return self::taken() . ' AND EXISTS (SELECT 1 FROM ' . StoreStockSource::table() . " m WHERE m.operation_key = CONCAT('sheet-', {$rows}.sheet_id, '-', {$rows}.item_id){$also})";
    }

    /** The rows leftOut() lists, as a condition. */
    private static function left(): string
    {
        $taken = self::taken();

        return "(NOT {$taken} AND kind <> 'blank') OR ({$taken} AND (outcome <> 'applied' OR recount = 1 OR undo_state NOT IN ('', 'undone')))";
    }

    /**
     * @param array<string,string|null> $sheet
     * @return array<string,int|string>
     */
    private static function shape(array $sheet): array
    {
        $time = static fn (?string $at): int => $at === null ? 0 : (int) strtotime($at . ' UTC');

        return [
            'id'            => (int) $sheet['id'],
            'user_id'       => (int) $sheet['user_id'],
            'state'         => (string) $sheet['state'],
            'file_name'     => (string) $sheet['file_name'],
            'count_started' => $time($sheet['count_started']),
            'created_at'    => $time($sheet['created_at']),
            'contents'      => (string) $sheet['contents'],
            'reason'        => (string) $sheet['reason'],
            'applied_by'    => (int) $sheet['applied_by'],
            'applied_at'    => $time($sheet['applied_at']),
            'undone_by'     => (int) $sheet['undone_by'],
            'undone_at'     => $time($sheet['undone_at']),
        ];
    }

    /** Removes every sheet that changed nothing, the kept ones older than the last five, and rows without a sheet. */
    private static function clear(): void
    {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- the lists are this class's own.
        $wpdb->query('DELETE FROM ' . self::sheets() . ' WHERE state NOT IN (' . self::BEGUN . ')');
        $last = (int) $wpdb->get_var('SELECT id FROM ' . self::sheets() . ' ORDER BY id DESC LIMIT 1 OFFSET ' . (self::KEEP - 1));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::sheets() . ' WHERE id < %d', $last));
        $wpdb->query('DELETE FROM ' . self::rows() . ' WHERE sheet_id NOT IN (SELECT id FROM ' . self::sheets() . ')');
        // phpcs:enable
    }

    /** Runs the work with the one lock of the sheet; null when it is not free in time. */
    public static function locked(int $wait, callable $work): mixed
    {
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'stock_sheet', 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, $wait)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return null;
        }
        try {
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }
}
