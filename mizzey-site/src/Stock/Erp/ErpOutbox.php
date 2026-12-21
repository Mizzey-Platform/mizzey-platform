<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StockMode;
use MizzeySite\Stock\StockSourceUnavailable;
use MizzeySite\Stock\StoreStockSource;

defined('ABSPATH') || exit;

/**
 * The outgoing queue: one row per change of the store's own stock that the ERP must hear of, written inside the stock
 * ledger's transaction with the ledger's operation key (StoreStockSource::change), so a change and its row land or fail
 * together. The ledger is per stock record, so a product with several language copies sends one row. Only rows whose
 * ledger change is done are sent. The queue's own wait (one for the whole queue) is kept in an option.
 *
 * See specs/079-erp-stock-exchange, FR-001 and FR-002.
 */
final class ErpOutbox implements ErpQueue
{
    public const TABLE          = 'mizzey_erp_outbox';
    public const VERSION        = '1';
    public const VERSION_OPTION = 'mizzey_erp_outbox_schema';
    public const STATE_OPTION   = 'mizzey_erp_queue_state';
    public const LOG_SOURCE     = 'mizzey-erp';

    public const WAITING = 'waiting';
    public const SENT    = 'sent';
    public const PARKED  = 'parked';
    /** Dropped by staff from the screen: never sent, never counted against a feed "set". */
    public const DISCARDED = 'discarded';

    private const ANSWER_MAX = 255;

    public static function table(): string
    {
        global $wpdb;

        return $wpdb->prefix . self::TABLE;
    }

    /** Creates or updates the table when its version changes, on the stock ledger's table engine. */
    public static function install(): void
    {
        if (get_option(self::VERSION_OPTION) === self::VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table   = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  operation_key varchar(191) NOT NULL,
  item_id bigint(20) unsigned NOT NULL,
  sku varchar(100) NOT NULL,
  quantity int(11) NOT NULL,
  reason varchar(20) NOT NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_ref varchar(64) NOT NULL DEFAULT '',
  sale_key varchar(191) NOT NULL DEFAULT '',
  erp_reason varchar(40) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note varchar(191) NOT NULL DEFAULT '',
  state varchar(10) NOT NULL DEFAULT 'waiting',
  attempts int(11) unsigned NOT NULL DEFAULT 0,
  last_answer varchar(255) NOT NULL DEFAULT '',
  remote_id varchar(100) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY operation_key (operation_key),
  KEY state_id (state,id),
  KEY sku_state (sku,state)
) {$charset};");
        if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        // Written in the ledger's transaction, so it must live on the same engine as the ledger.
        $ledger  = StoreStockSource::table();
        $engines = self::engines([$ledger, $table]);
        $wanted  = $engines[$ledger] ?? '';
        if (in_array($wanted, ['InnoDB', 'MyISAM', 'Aria'], true) && $wanted !== ($engines[$table] ?? '')) {
            $wpdb->query("ALTER TABLE {$table} ENGINE = {$wanted}"); // phpcs:ignore WordPress.DB
            $engines = self::engines([$ledger, $table]);
        }
        if ($wanted === '' || $wanted !== ($engines[$table] ?? '')) {
            self::log('error', sprintf('outgoing queue %s is on engine "%s", the stock ledger on "%s": with the exchange on, own stock takes no change until they match', $table, $engines[$table] ?? '', $wanted));

            return;
        }
        update_option(self::VERSION_OPTION, self::VERSION, true);
    }

    public static function installed(): bool
    {
        return get_option(self::VERSION_OPTION) === self::VERSION;
    }

    /**
     * @param list<string> $tables
     * @return array<string,string>
     */
    private static function engines(array $tables): array
    {
        global $wpdb;
        $rows    = $wpdb->get_results($wpdb->prepare('SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)', $tables[0], $tables[1])); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $engines = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $engines[(string) $row->name] = (string) $row->engine;
        }

        return $engines;
    }

    /**
     * Records the outgoing change for a ledger change, inside the ledger's transaction. Returns the row id, or 0 when
     * the change is not queued: the exchange is off, the item is routed to the ERP (except a restoration of a sale that
     * was queued: it goes where the sale went), the change came from the feed or a switch to own stock, the line's sale
     * was never queued (a restoration, or a larger line), or the item has no SKU.
     *
     * @throws StockSourceUnavailable When the queue cannot be read or the row cannot be written: the stock change fails
     *                                with it.
     */
    public static function record(StockItem $holder, string $origin, string $key, int $delta, string $note, int $userId): int
    {
        if (! ErpExchange::on()) {
            return 0;
        }
        $plan = OutgoingPlan::for($origin, $key, $delta);
        if ($plan === null) {
            return 0;
        }
        if ($plan['reason'] !== ErpChange::RESTORATION && StockMode::sourceFor($holder) !== StockMode::STORE) {
            return 0;
        }
        if (! self::installed()) {
            throw new StockSourceUnavailable('the outgoing queue is not installed');
        }
        global $wpdb;
        if ($plan['sale'] !== '') {
            $found = $wpdb->get_var($wpdb->prepare('SELECT id FROM ' . self::table() . ' WHERE operation_key = %s', $plan['sale'])); // phpcs:ignore WordPress.DB
            if ($found === null && $wpdb->last_error !== '') {
                throw new StockSourceUnavailable('the outgoing queue could not be read');
            }
            if ($found === null) {
                // The line's sale was made before the exchange was switched on, or while the item was routed to the
                // ERP: the ERP never heard of it from us.
                return 0;
            }
        }
        $sku = $holder->sku !== '' ? $holder->sku : (string) (wc_get_product($holder->id)?->get_sku() ?? '');
        if ($sku === '') {
            self::log('warning', sprintf('stock change %s of item %d not sent to the ERP: the item has no SKU', $key, $holder->id));

            return 0;
        }
        $order = $plan['order'] > 0 && function_exists('wc_get_order') ? wc_get_order($plan['order']) : null;
        $order = $order instanceof \WC_Order ? $order : null;
        $now   = current_time('mysql', true);
        $row   = [
            'operation_key' => $key,
            'item_id'       => $holder->id,
            'sku'           => mb_substr($sku, 0, 100),
            'quantity'      => $delta,
            'reason'        => $plan['reason'],
            'order_id'      => $plan['order'],
            'order_ref'     => $order !== null ? mb_substr((string) $order->get_order_number(), 0, 64) : ($plan['order'] > 0 ? (string) $plan['order'] : ''),
            'sale_key'      => $plan['sale'],
            'erp_reason'    => $plan['reason'] === ErpChange::RESTORATION ? self::restorationReason($order) : '',
            'user_id'       => $plan['reason'] === ErpChange::ADJUSTMENT ? max(0, $userId) : 0,
            'note'          => mb_substr(sanitize_text_field($note), 0, 191),
            'state'         => self::WAITING,
            'created_at'    => $now,
            'updated_at'    => $now,
        ];
        if ($wpdb->insert(self::table(), $row, ['%s', '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s']) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            throw new StockSourceUnavailable('the outgoing change could not be recorded');
        }

        return (int) $wpdb->insert_id;
    }

    /** Withdraws a row whose stock change failed (a table that ignores transactions keeps it). */
    public static function withdraw(int $id): void
    {
        global $wpdb;
        if ($id > 0) {
            $wpdb->delete(self::table(), ['id' => $id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** The ERP's reason for a restoration, from the order's state (ERP Technical Requirements section 11). */
    private static function restorationReason(?\WC_Order $order): string
    {
        $status = $order?->get_status() ?? '';
        if ($status === 'failed') {
            return 'PAYMENT_FAILED';
        }

        return in_array($status, ['pending', 'checkout-draft'], true) ? 'PAYMENT_ABANDONED' : 'CANCELLED';
    }

    public function due(int $limit): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT o.* FROM ' . self::table() . ' o INNER JOIN ' . StoreStockSource::table() . ' l ON l.operation_key = o.operation_key'
            . ' WHERE o.state = %s AND l.state = %s ORDER BY o.id ASC LIMIT %d', // phpcs:ignore WordPress.DB
            self::WAITING,
            StoreStockSource::DONE,
            max(1, min(100, $limit))
        ));
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = new ErpChange(
                (string) $row->operation_key,
                (string) $row->sku,
                (int) $row->quantity,
                (string) $row->reason,
                (string) $row->order_ref,
                (int) $row->user_id,
                (string) $row->note,
                (string) $row->erp_reason,
                (string) $row->sale_key,
                '',
                (int) $row->id
            );
        }

        return $out;
    }

    /** Whether a change waits to be sent (its ledger change done). True when the queue cannot be read. */
    public static function waiting(): bool
    {
        global $wpdb;
        $found = $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT 1 FROM ' . self::table() . ' o INNER JOIN ' . StoreStockSource::table() . ' l ON l.operation_key = o.operation_key'
            . ' WHERE o.state = %s AND l.state = %s LIMIT 1', // phpcs:ignore WordPress.DB
            self::WAITING,
            StoreStockSource::DONE
        ));

        return $found !== null || $wpdb->last_error !== '';
    }

    /**
     * The sum of a stock record's changes the ERP has not taken yet: those waiting and those parked, whose ledger
     * change was written (done, or pending until the record's next change completes it). 0 without the queue table.
     *
     * @throws StockSourceUnavailable When the queue cannot be read.
     */
    public static function unsent(int $holderId): int
    {
        if (! self::installed() || ! ErpExchange::on()) {
            return 0;
        }
        global $wpdb;
        $sum = $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT SUM(o.quantity) FROM ' . self::table() . ' o INNER JOIN ' . StoreStockSource::table() . ' l ON l.operation_key = o.operation_key'
            . ' WHERE o.item_id = %d AND o.state IN (%s, %s)', // phpcs:ignore WordPress.DB
            $holderId,
            self::WAITING,
            self::PARKED
        ));
        if ($wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }

        return (int) $sum;
    }

    /**
     * The changes not yet in the ERP's figures for every item at once, as `unsent()` counts them for one (the
     * nightly comparison, FR-005): item id => sum of the waiting and parked changes whose stock write committed.
     *
     * @return array<int, int>
     * @throws StockSourceUnavailable When the queue cannot be read.
     */
    public static function unsentAll(): array
    {
        if (! self::installed() || ! ErpExchange::on()) {
            return [];
        }
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT o.item_id AS item, SUM(o.quantity) AS total FROM ' . self::table() . ' o INNER JOIN ' . StoreStockSource::table() . ' l ON l.operation_key = o.operation_key'
            . ' WHERE o.state IN (%s, %s) GROUP BY o.item_id', // phpcs:ignore WordPress.DB
            self::WAITING,
            self::PARKED
        ));
        if (! is_array($rows) || $wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->item] = (int) $row->total;
        }

        return $out;
    }

    /**
     * The figure a feed "set" gives the store (FR-004): the ERP's figure has not taken the store's unsent changes yet,
     * so they are applied on top of it, never below zero. Read inside the record's stock lock.
     *
     * @throws StockSourceUnavailable When the queue cannot be read.
     */
    public static function feedFigure(int $holderId, int $erpFigure): int
    {
        return max(0, $erpFigure + self::unsent($holderId));
    }

    /**
     * The queue for the settings screen and the alert: changes waiting, parked, sent since `$since` (a Unix time), and
     * when the oldest waiting one was queued (0 when none waits).
     *
     * @return array{waiting:int,parked:int,sent:int,oldest:int}
     * @throws StockSourceUnavailable When the queue cannot be read.
     */
    public static function counts(int $since): array
    {
        global $wpdb;
        $out  = ['waiting' => 0, 'parked' => 0, 'sent' => 0, 'oldest' => 0];
        $rows = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            'SELECT o.state, COUNT(*) AS n, MIN(o.created_at) AS oldest FROM ' . self::table() . ' o INNER JOIN ' . StoreStockSource::table() . ' l ON l.operation_key = o.operation_key'
            . ' WHERE o.state IN (%s, %s) GROUP BY o.state', // phpcs:ignore WordPress.DB
            self::WAITING,
            self::PARKED
        ));
        if (! is_array($rows) || $wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }
        foreach ($rows as $row) {
            $out[(string) $row->state] = (int) $row->n;
            if ((string) $row->state === self::WAITING) {
                $out['oldest'] = (int) strtotime((string) $row->oldest . ' UTC');
            }
        }
        $sent = $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::table() . ' WHERE state = %s AND updated_at >= %s', self::SENT, gmdate('Y-m-d H:i:s', $since))); // phpcs:ignore WordPress.DB
        if ($wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }
        $out['sent'] = (int) $sent;

        return $out;
    }

    /**
     * The parked changes, oldest first, for the settings screen.
     *
     * @return list<object{id:string,operation_key:string,sku:string,quantity:string,reason:string,order_ref:string,last_answer:string,attempts:string,updated_at:string}>
     * @throws StockSourceUnavailable When the queue cannot be read.
     */
    public static function parkedRows(int $limit): array
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT id, operation_key, sku, quantity, reason, order_ref, last_answer, attempts, updated_at FROM ' . self::table() . ' WHERE state = %s ORDER BY id LIMIT %d', self::PARKED, max(1, min(200, $limit)))); // phpcs:ignore WordPress.DB
        if (! is_array($rows) || $wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }

        return $rows;
    }

    public function sent(int $id, string $remoteId): void
    {
        $this->mark($id, ['state' => self::SENT, 'remote_id' => mb_substr($remoteId, 0, 100), 'last_answer' => 'sent'], true);
    }

    public function park(int $id, string $answer): void
    {
        $this->mark($id, ['state' => self::PARKED, 'last_answer' => mb_substr($answer, 0, self::ANSWER_MAX)], true);
    }

    public function attempted(int $id, string $answer): void
    {
        $this->mark($id, ['last_answer' => mb_substr($answer, 0, self::ANSWER_MAX)], true);
    }

    /** @param array<string,string> $fields */
    private function mark(int $id, array $fields, bool $attempt): void
    {
        global $wpdb;
        $fields['updated_at'] = current_time('mysql', true);
        $wpdb->update(self::table(), $fields, ['id' => $id], array_fill(0, count($fields), '%s'), ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ($attempt) {
            $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . ' SET attempts = attempts + 1 WHERE id = %d', $id)); // phpcs:ignore WordPress.DB
        }
    }

    public function find(string $key): ?array
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT state, remote_id FROM ' . self::table() . ' WHERE operation_key = %s', $key)); // phpcs:ignore WordPress.DB

        return is_object($row) ? ['state' => (string) $row->state, 'remote' => (string) $row->remote_id] : null;
    }

    /** @throws StockSourceUnavailable When the queue cannot be written. */
    public function retryParked(): int
    {
        global $wpdb;
        $count = $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . ' SET state = %s, updated_at = %s WHERE state = %s', self::WAITING, current_time('mysql', true), self::PARKED)); // phpcs:ignore WordPress.DB
        if ($count === false) {
            throw new StockSourceUnavailable('erp queue unwritable');
        }

        return (int) $count;
    }

    /**
     * Discards parked change `$id` for good (FR-006): it is never sent and no longer counted against a feed "set".
     * Its restorations still queued (waiting or parked) go with it, as the ERP never had their sale. A restoration
     * queued later is held by the sender, as for a parked sale. Returns the change's key, or null when no parked change
     * has that id (already discarded, retried or sent).
     *
     * @throws StockSourceUnavailable When the queue cannot be read or written.
     */
    public static function discard(int $id): ?string
    {
        global $wpdb;
        $key = $wpdb->get_var($wpdb->prepare('SELECT operation_key FROM ' . self::table() . ' WHERE id = %d AND state = %s', $id, self::PARKED)); // phpcs:ignore WordPress.DB
        if ($wpdb->last_error !== '') {
            throw new StockSourceUnavailable('erp queue unreadable');
        }
        if (! is_string($key) || $key === '') {
            return null;
        }
        $now  = current_time('mysql', true);
        $done = $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . ' SET state = %s, updated_at = %s WHERE id = %d AND state = %s', self::DISCARDED, $now, $id, self::PARKED)); // phpcs:ignore WordPress.DB
        if ($done === false) {
            throw new StockSourceUnavailable('erp queue unwritable');
        }
        if ($done === 0) {
            return null;
        }
        $wpdb->query($wpdb->prepare('UPDATE ' . self::table() . ' SET state = %s, updated_at = %s WHERE sale_key = %s AND state IN (%s, %s)', self::DISCARDED, $now, $key, self::WAITING, self::PARKED)); // phpcs:ignore WordPress.DB

        return $key;
    }

    /** @return array{until:int,failures:int,last_success:int} */
    public static function state(): array
    {
        $state = get_option(self::STATE_OPTION, []);
        $state = is_array($state) ? $state : [];

        return [
            'until'        => (int) ($state['until'] ?? 0),
            'failures'     => (int) ($state['failures'] ?? 0),
            'last_success' => (int) ($state['last_success'] ?? 0),
        ];
    }

    public function pausedUntil(): int
    {
        return self::state()['until'];
    }

    public function failures(): int
    {
        return self::state()['failures'];
    }

    public function pause(int $until, int $failures): void
    {
        update_option(self::STATE_OPTION, ['until' => $until, 'failures' => $failures] + self::state(), false);
    }

    public function resume(int $now): void
    {
        update_option(self::STATE_OPTION, ['until' => 0, 'failures' => 0, 'last_success' => $now], false);
    }

    public static function log(string $level, string $line): void
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->log($level, $line, ['source' => self::LOG_SOURCE]);
        }
    }
}
