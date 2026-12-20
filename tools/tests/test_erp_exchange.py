"""The ERP stock exchange, the store's side: slice 1 (specs/079, US1, US2, US5; FR-001 to FR-003, FR-008).

The parts that need no WordPress are run here through PHP: which ledger change is queued and as what (FR-001), the
sender with its lock, oldest first, backoff and parking against the stand-in ERP (FR-002, US1, US2), the HTTP adapter's
requests and how it reads each answer (FR-003), and the key held encrypted (FR-008). The few WordPress functions they
call are stubbed in the driver; the queue table and the stock ledger are an in-memory SQLite database behind a small
stand-in for `$wpdb`, so the outbox's own queries run. The key runs through WordPress's sodium polyfill when PHP has no
sodium extension, as on a site without it. The queue table written inside the ledger's transaction, the switch and a
real sale are proved by the integration scenario t168.
"""

from __future__ import annotations

import json
import os
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
ERP = ROOT / "mizzey-site" / "src" / "Stock" / "Erp"

DRIVER = r"""
define('ABSPATH', __DIR__);
// WordPress loads its sodium polyfill when PHP has no sodium extension; so does this driver.
$GLOBALS['polyfill'] = false;
if (! extension_loaded('sodium') && ($argv[3] ?? '') !== '') { require $argv[3]; $GLOBALS['polyfill'] = true; }
$GLOBALS['http'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['options'] = [];
$GLOBALS['hooks'] = [];
$GLOBALS['filters'] = [];
$GLOBALS['as'] = [];
$GLOBALS['source'] = 'store';
function wp_json_encode($v) { return json_encode($v); }
function wp_generate_uuid4() { static $n = 0; $n++; return 'corr-' . $n; }
function is_wp_error($v) { return $v instanceof WP_Error; }
final class WP_Error { public function __construct(public string $code = '', public string $message = '') {} public function get_error_message() { return $this->message; } }
function wp_safe_remote_request($url, $args) {
    $GLOBALS['http'][] = ['url' => $url, 'args' => $args];
    $next = array_shift($GLOBALS['answers']);
    if ($next === null) { return new WP_Error('http_request_failed', 'timed out'); }
    return ['response' => ['code' => $next[0]], 'body' => is_string($next[1]) ? $next[1] : json_encode($next[1])];
}
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function get_option($name, $default = false) {
    if (! empty($GLOBALS['options_throw'])) { throw new RuntimeException('the options table is gone'); }
    return $GLOBALS['options'][$name] ?? $default;
}
function update_option($name, $value, $autoload = null) {
    $had = array_key_exists($name, $GLOBALS['options']); $old = $GLOBALS['options'][$name] ?? false;
    if ($had && $old === $value) { return false; }
    $GLOBALS['options'][$name] = $value;
    $had ? do_action("update_option_{$name}", $old, $value, $name) : do_action("add_option_{$name}", $name, $value);
    return true;
}
function delete_option($name) { unset($GLOBALS['options'][$name]); do_action("delete_option_{$name}", $name); return true; }
// What wp_salt() falls back to when wp-config defines no salts: values kept in the database.
function wp_salt($scheme = 'auth') { return 'database-' . $scheme; }
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][$hook][] = $cb; return true; }
function do_action($hook, ...$args) { foreach ($GLOBALS['hooks'][$hook] ?? [] as $cb) { $cb(...($args === [] ? [''] : $args)); } }
function apply_filters($hook, $value, ...$args) { $f = $GLOBALS['filters'][$hook] ?? null; return $f ? $f($value) : $value; }
function current_time($type, $gmt = 0) { return gmdate('Y-m-d H:i:s'); }
function sanitize_text_field($s) { return trim(strip_tags((string) $s)); }
final class ActionScheduler_Store { public const STATUS_PENDING = 'pending'; }
function as_schedule_single_action($at, $hook, $args = [], $group = '', $unique = false) { $GLOBALS['as'][] = ['hook' => $hook, 'at' => $at, 'every' => 0, 'group' => $group]; return count($GLOBALS['as']); }
function as_schedule_recurring_action($at, $every, $hook, $args = [], $group = '', $unique = false) { $GLOBALS['as'][] = ['hook' => $hook, 'at' => $at, 'every' => $every, 'group' => $group]; return count($GLOBALS['as']); }
function as_get_scheduled_actions($query = [], $return = 'objects') { return array_keys(array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ($query['hook'] ?? ''))); }
function as_next_scheduled_action($hook, $args = null, $group = '') { foreach ($GLOBALS['as'] as $a) { if ($a['hook'] === $hook) { return $a['at']; } } return false; }
function as_has_scheduled_action($hook, $args = null, $group = '') { return as_next_scheduled_action($hook) !== false; }
function as_unschedule_all_actions($hook, $args = [], $group = '') { $GLOBALS['as'] = array_values(array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] !== $hook)); }

/** `$wpdb` over an in-memory SQLite database holding the stock ledger and the outgoing queue. */
final class FakeWpdb {
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;
    public bool $lockFree = true;
    public int $released = 0;
    public string $failOn = '';
    public ?PDO $db = null;
    public function __construct() {
        if (! extension_loaded('pdo_sqlite')) { return; }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $this->db->exec('CREATE TABLE wp_mizzey_stock_moves (id INTEGER PRIMARY KEY AUTOINCREMENT, operation_key TEXT UNIQUE, state TEXT)');
        $this->db->exec("CREATE TABLE wp_mizzey_erp_outbox (id INTEGER PRIMARY KEY AUTOINCREMENT, operation_key TEXT UNIQUE, item_id INT, sku TEXT, quantity INT, reason TEXT,
            order_id INT DEFAULT 0, order_ref TEXT DEFAULT '', sale_key TEXT DEFAULT '', erp_reason TEXT DEFAULT '', user_id INT DEFAULT 0, note TEXT DEFAULT '',
            state TEXT DEFAULT 'waiting', attempts INT DEFAULT 0, last_answer TEXT DEFAULT '', remote_id TEXT DEFAULT '', created_at TEXT, updated_at TEXT)");
    }
    public function prepare($query, ...$args) {
        $args = isset($args[0]) && is_array($args[0]) ? $args[0] : $args;
        return vsprintf(str_replace('%s', "'%s'", $query), array_map(static fn ($v) => is_string($v) ? str_replace("'", "''", $v) : $v, $args));
    }
    private function run(string $q) {
        $this->last_error = '';
        if ($this->failOn !== '' && str_contains($q, $this->failOn)) { $this->last_error = 'MySQL server has gone away'; return false; }
        $st = $this->db->query($q);
        if ($st === false) { $this->last_error = implode(' ', $this->db->errorInfo()); }
        return $st;
    }
    public function get_var($q) {
        if (str_contains($q, 'GET_LOCK')) { return $this->lockFree ? '1' : '0'; }
        if (str_contains($q, 'RELEASE_LOCK')) { $this->released++; return '1'; }
        $st = $this->run($q);
        $v = $st === false ? false : $st->fetchColumn();
        return $v === false || $v === null ? null : (string) $v;
    }
    public function get_results($q) { $st = $this->run($q); return $st === false ? null : $st->fetchAll(PDO::FETCH_OBJ); }
    public function get_row($q) { $st = $this->run($q); $r = $st === false ? false : $st->fetch(PDO::FETCH_OBJ); return $r === false ? null : $r; }
    public function query($q) { $st = $this->run($q); return $st === false ? false : $st->rowCount(); }
    public function insert($table, $row, $format = null) {
        $this->last_error = '';
        $st = $this->db->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', array_keys($row)), implode(', ', array_fill(0, count($row), '?'))));
        if (! $st->execute(array_values($row))) { $this->last_error = 'Duplicate entry'; return false; }
        $this->insert_id = (int) $this->db->lastInsertId();
        return 1;
    }
    public function update($table, $fields, $where, $format = null, $whereFormat = null) {
        $set = implode(', ', array_map(static fn ($c) => "{$c} = ?", array_keys($fields)));
        $cond = implode(' AND ', array_map(static fn ($c) => "{$c} = ?", array_keys($where)));
        $st = $this->db->prepare("UPDATE {$table} SET {$set} WHERE {$cond}");
        return $st->execute([...array_values($fields), ...array_values($where)]) ? $st->rowCount() : false;
    }
    public function delete($table, $where, $format = null) {
        $st = $this->db->prepare("DELETE FROM {$table} WHERE " . implode(' AND ', array_map(static fn ($c) => "{$c} = ?", array_keys($where))));
        return $st->execute(array_values($where)) ? $st->rowCount() : false;
    }
}
$GLOBALS['wpdb'] = new FakeWpdb();
eval('namespace MizzeySite\Stock; final class StoreStockSource { public const DONE = "done"; public const PENDING = "pending"; public static function table(): string { global $wpdb; return $wpdb->prefix . "mizzey_stock_moves"; } }');
eval('namespace MizzeySite\Stock; final class StockMode { public const STORE = "store"; public const ERP = "erp"; public static function sourceFor(StockItem $item): string { return $GLOBALS["source"]; } }');
require $argv[1] . '/../StockItem.php';
require $argv[1] . '/../StockSourceUnavailable.php';
foreach (['ErpChange', 'ErpAnswer', 'ErpSnapshot', 'ErpAdapter', 'ErpQueue', 'OutgoingPlan', 'ErpSender', 'StandInErp', 'HttpErpAdapter', 'ErpKey', 'ErpOutbox', 'ErpExchange'] as $class) {
    require $argv[1] . '/' . $class . '.php';
}
use MizzeySite\Stock\Erp\{ErpAnswer, ErpChange, ErpExchange, ErpOutbox, ErpQueue, ErpSender, HttpErpAdapter, OutgoingPlan, StandInErp, ErpKey};
use MizzeySite\Stock\{StockItem, StockSourceUnavailable};

/** The queue in memory: what the outbox table holds, for the sender. */
final class MemoryQueue implements ErpQueue {
    public array $rows = [];
    public int $until = 0;
    public int $failures = 0;
    public int $lastSuccess = 0;
    public function add(ErpChange $c): void { $this->rows[] = ['change' => $c, 'state' => 'waiting', 'remote' => '', 'answer' => '', 'attempts' => 0]; }
    public function due(int $limit): array {
        $out = [];
        foreach ($this->rows as $i => $row) {
            if ($row['state'] === 'waiting' && count($out) < $limit) { $out[] = $row['change']->withId($i + 1); }
        }
        return $out;
    }
    public function sent(int $id, string $remoteId): void { $this->rows[$id - 1]['state'] = 'sent'; $this->rows[$id - 1]['remote'] = $remoteId; $this->rows[$id - 1]['attempts']++; }
    public function park(int $id, string $answer): void { $this->rows[$id - 1]['state'] = 'parked'; $this->rows[$id - 1]['answer'] = $answer; $this->rows[$id - 1]['attempts']++; }
    public function attempted(int $id, string $answer): void { $this->rows[$id - 1]['answer'] = $answer; $this->rows[$id - 1]['attempts']++; }
    public function find(string $key): ?array {
        foreach ($this->rows as $row) { if ($row['change']->key === $key) { return ['state' => $row['state'], 'remote' => $row['remote']]; } }
        return null;
    }
    public function retryParked(): int { $n = 0; foreach ($this->rows as $i => $row) { if ($row['state'] === 'parked') { $this->rows[$i]['state'] = 'waiting'; $n++; } } return $n; }
    public function pausedUntil(): int { return $this->until; }
    public function failures(): int { return $this->failures; }
    public function pause(int $until, int $failures): void { $this->until = $until; $this->failures = $failures; }
    public function resume(int $now): void { $this->until = 0; $this->failures = 0; $this->lastSuccess = $now; }
}
$sale = static fn (string $key, string $sku, int $qty, string $order = '100') => new ErpChange($key, $sku, -$qty, ErpChange::SALE, $order);
$lockFree = static fn (): bool => true;
$states = static fn (MemoryQueue $q): array => array_map(static fn ($r) => $r['state'], $q->rows);
// A queue row (and its ledger row unless `$ledger` is '') in the SQLite tables.
$seed = static function (string $key, string $ledger = 'done', string $state = 'waiting', int $qty = -1, string $reason = 'sale', string $sku = 'A') {
    global $wpdb;
    $wpdb->insert('wp_mizzey_erp_outbox', ['operation_key' => $key, 'item_id' => 5, 'sku' => $sku, 'quantity' => $qty, 'reason' => $reason, 'state' => $state, 'created_at' => '2026-12-20 00:00:00', 'updated_at' => '2026-12-20 00:00:00']);
    if ($ledger !== '') { $wpdb->insert('wp_mizzey_stock_moves', ['operation_key' => $key, 'state' => $ledger]); }
};
// A fresh site with the exchange on and the queue installed.
$fresh = static function () {
    $GLOBALS['wpdb'] = new FakeWpdb(); $GLOBALS['as'] = []; $GLOBALS['hooks'] = []; $GLOBALS['filters'] = [];
    $GLOBALS['options'] = [ErpExchange::SWITCH_OPTION => 'yes', ErpOutbox::VERSION_OPTION => ErpOutbox::VERSION];
};
$sends = static fn (): array => array_values(array_map(static fn ($a) => $a['at'] - time(), array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ErpExchange::HOOK)));
$watches = static fn (): array => array_values(array_map(static fn ($a) => $a['every'], array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ErpExchange::WATCH_HOOK)));
$salts = static function (string $site): void {
    foreach (['AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT'] as $name) { define($name, $site . '-' . $name); }
};
$noSqlite = ! extension_loaded('pdo_sqlite');

$out = [];
switch ($argv[2]) {
case 'plan':
    foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
        $out[] = OutgoingPlan::for($case[0], $case[1], $case[2]);
    }
    break;
case 'once':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10, 'B' => 5]);
    $q->add($sale('order-1-item-1-g1-reserve', 'A', 2)); $q->add($sale('order-1-item-2-g1-reserve', 'B', 1));
    $first = (new ErpSender($q, $erp, $lockFree))->run(1000);
    $replay = (new ErpSender($q, $erp, $lockFree))->run(1001);
    // The same change sent twice, as a lost answer would make the sender do: the ERP applies it once.
    $erp->send($q->rows[0]['change']);
    $out = ['first' => $first, 'replay' => $replay, 'received' => $erp->received, 'figures' => $erp->figures, 'states' => $states($q), 'keys' => $erp->keys];
    break;
case 'down':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10]); $erp->mode = StandInErp::DOWN;
    $runs = []; $now = 1000;
    $q->add($sale('order-1-item-1-g1-reserve', 'A', 1));
    for ($i = 0; $i < 8; $i++) {
        $q->add($sale('order-' . (2 + $i) . '-item-1-g1-reserve', 'A', 1, (string) (2 + $i)));
        $early = (new ErpSender($q, $erp, $lockFree))->run($now);
        $now = $q->pausedUntil();
        $runs[] = ['until' => $q->pausedUntil(), 'failures' => $q->failures()];
    }
    $waits = []; $prev = 1000; foreach ($runs as $r) { $waits[] = intdiv($r['until'] - $prev, 60); $prev = $r['until']; }
    $blocked = (new ErpSender($q, $erp, $lockFree))->run($now - 1);
    $erp->mode = StandInErp::UP;
    $done = (new ErpSender($q, $erp, $lockFree, 50))->run($now);
    $out = ['waits' => $waits, 'blocked' => $blocked, 'done' => $done, 'received' => array_map(static fn ($r) => $r['key'], $erp->received), 'figures' => $erp->figures, 'states' => $states($q), 'failures' => $q->failures(), 'last' => $q->lastSuccess];
    break;
case 'auth':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10]); $erp->mode = StandInErp::AUTH;
    $q->add($sale('k1', 'A', 1));
    $run = (new ErpSender($q, $erp, $lockFree))->run(1000);
    $out = ['run' => $run, 'states' => $states($q), 'until' => $q->pausedUntil()];
    break;
case 'parked':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10]);
    $q->add($sale('order-1-item-1-g1-reserve', 'GONE', 1));
    $q->add($sale('order-2-item-1-g1-reserve', 'A', 1, '2'));
    $q->add(new ErpChange('order-1-item-1-g1-release', 'GONE', 1, ErpChange::RESTORATION, '100', 0, '', 'CANCELLED', 'order-1-item-1-g1-reserve'));
    $q->add(new ErpChange('order-2-item-1-g1-release', 'A', 1, ErpChange::RESTORATION, '2', 0, '', 'CANCELLED', 'order-2-item-1-g1-reserve'));
    $run = (new ErpSender($q, $erp, $lockFree))->run(1000);
    $parkedAnswer = $q->rows[0]['answer'];
    $states1 = $states($q);
    $erp->figures['GONE'] = 3;
    $back = $q->retryParked();
    $again = (new ErpSender($q, $erp, $lockFree))->run(1001);
    $out = ['run' => $run, 'states1' => $states1, 'answer' => $parkedAnswer, 'back' => $back, 'again' => $again, 'states2' => $states($q), 'received' => $erp->received, 'figures' => $erp->figures];
    break;
case 'locked':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10]);
    $q->add($sale('k1', 'A', 1));
    $run = (new ErpSender($q, $erp, static fn (): bool => false))->run(1000);
    $out = ['run' => $run, 'received' => $erp->received];
    break;
case 'batch':
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 100]);
    for ($i = 0; $i < 25; $i++) { $q->add($sale('k' . $i, 'A', 1)); }
    $run = (new ErpSender($q, $erp, $lockFree))->run(1000);
    $out = ['run' => $run, 'received' => count($erp->received)];
    break;
case 'waits':
    foreach (range(1, 9) as $n) { $out[] = ErpSender::wait($n); }
    break;
case 'clean':
    $log = [];
    $q = new MemoryQueue(); $q->add($sale('k1', 'A', 1));
    $loud = new class implements \MizzeySite\Stock\Erp\ErpAdapter {
        public function send(ErpChange $c): ErpAnswer { return ErpAnswer::paused("CODE\n<b>" . str_repeat('X', 300), "first line\r\nsecond <script>x</script> " . str_repeat('m', 500)); }
        public function snapshot(string $cursor, int $pageSize): \MizzeySite\Stock\Erp\ErpSnapshot { return new \MizzeySite\Stock\Erp\ErpSnapshot([], null); }
        public function health(): ErpAnswer { return ErpAnswer::sent(); }
    };
    (new ErpSender($q, $loud, $lockFree, ErpSender::BATCH, static function (string $level, string $line) use (&$log) { $log[] = $line; }))->run(1000);
    $out = ['log' => $log, 'answer' => $q->rows[0]['answer']];
    break;
case 'http':
    $log = [];
    $adapter = new HttpErpAdapter('https://erp.example.test/api/', 'SECRET-KEY-123', static function (string $level, string $line) use (&$log) { $log[] = $line; });
    $GLOBALS['answers'] = [
        [201, ['commitmentId' => 'C-1', 'status' => 'COMMITTED']],
        [201, ['restorationId' => 'R-1']],
        [201, ['adjustmentId' => 'J-1']],
        [422, ['code' => 'UNKNOWN_SKU', 'message' => 'no such sku', 'retryable' => false]],
        [409, ['code' => 'IDEMPOTENCY_KEY_CONFLICT', 'retryable' => false]],
        [401, ['code' => 'UNAUTHORIZED']],
        [403, []],
        [503, ['code' => 'UNAVAILABLE', 'retryable' => true]],
        [429, ['code' => 'RATE_LIMITED', 'retryable' => true]],
        [409, ['code' => 'SOMETHING', 'retryable' => true]],
        null,
        [200, '<html><body>Sign in to the proxy</body></html>'],
        [204, ''],
        [201, ['status' => 'COMMITTED']],
        [201, ['C-9']],
        [201, ['commitmentId' => 77]],
        [302, []],
        [408, ['code' => 'REQUEST_TIMEOUT', 'message' => "slow\n<i>" . str_repeat('w', 400), 'retryable' => false]],
        [422, ['code' => "BAD\nCODE<b>" . str_repeat('Z', 300), 'message' => 'x']],
        [200, ['status' => 'UP', 'environment' => 'test', 'version' => '1']],
        [200, ['items' => [['sku' => 'A', 'status' => 'OK', 'available' => 4]], 'nextCursor' => 'p2']],
        [200, 'not json'],
    ];
    $got = [];
    $got[] = $adapter->send($sale('order-7-item-3-g1-reserve', 'A', 2, '1007'));
    $got[] = $adapter->send((new ErpChange('order-7-item-3-g1-release', 'A', 2, ErpChange::RESTORATION, '1007', 0, '', 'PAYMENT_FAILED', 'order-7-item-3-g1-reserve'))->withOriginal('C-1'));
    $got[] = $adapter->send(new ErpChange('staff-5-x', 'A', -3, ErpChange::ADJUSTMENT, '', 5, 'counted'));
    for ($i = 0; $i < 16; $i++) { $got[] = $adapter->send($sale('k' . $i, 'A', 1)); }
    $health = $adapter->health();
    $page = $adapter->snapshot('p1', 50);
    $badHealth = $adapter->health();
    $insecure = (new HttpErpAdapter('http://erp.example.test', 'SECRET-KEY-123'))->send($sale('k', 'A', 1));
    $empty = (new HttpErpAdapter('', 'SECRET-KEY-123'))->health();
    $out = [
        'answers' => array_map(static fn (ErpAnswer $a) => [$a->kind, $a->code, $a->remoteId], $got),
        'messages' => array_map(static fn (ErpAnswer $a) => $a->message, $got),
        'health' => [$health->kind, $health->message], 'badHealth' => [$badHealth->kind, $badHealth->code],
        'page' => [$page->items, $page->nextCursor, $page->failure === null],
        'insecure' => [$insecure->kind, $insecure->code], 'empty' => [$empty->kind, $empty->code],
        'requests' => array_map(static fn ($r) => ['url' => $r['url'], 'method' => $r['args']['method'], 'headers' => $r['args']['headers'], 'body' => isset($r['args']['body']) ? json_decode($r['args']['body'], true) : null, 'timeout' => $r['args']['timeout'] ?? null, 'redirection' => $r['args']['redirection'] ?? null, 'limit' => $r['args']['limit_response_size'] ?? null], $GLOBALS['http']),
        'log' => $log,
    ];
    break;
case 'key':
    $salts('site-one');
    $stored1 = ErpKey::encrypt('erp-secret-value', 'material-one');
    $stored2 = ErpKey::encrypt('erp-secret-value', 'material-one');
    $saved = ErpKey::store('kept-secret');
    $kept = ErpKey::get();
    $raw = get_option(ErpKey::OPTION);
    ErpKey::store('');
    $out = [
        'native' => extension_loaded('sodium'), 'polyfill' => $GLOBALS['polyfill'],
        'round' => ErpKey::decrypt($stored1, 'material-one'),
        'wrong' => ErpKey::decrypt($stored1, 'material-two'),
        'garbage' => ErpKey::decrypt('v1:not-base64!!', 'material-one'),
        'differs' => $stored1 !== $stored2,
        'plainInStore' => str_contains($stored1, 'erp-secret-value') || str_contains((string) $raw, 'kept-secret'),
        'saved' => $saved, 'kept' => $kept, 'raw' => $raw, 'cleared' => get_option(ErpKey::OPTION, null), 'isSet' => ErpKey::isSet(),
    ];
    break;
case 'key-read':
    // Another request on a site with the salts named on stdin, reading the key a first request stored.
    $given = json_decode(file_get_contents('php://stdin'), true);
    $salts($given['site']);
    $GLOBALS['options'][ErpKey::OPTION] = $given['raw'];
    $out = ['get' => ErpKey::get()];
    break;
case 'key-no-salts':
    // wp-config defines no salts, or leaves the sample phrase: wp_salt() would hand back values kept in the database.
    if (($argv[4] ?? '') === 'sample') { foreach (['AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT'] as $name) { define($name, 'put your unique phrase here'); } }
    $saved = ErpKey::store('kept-secret');
    $out = ['saved' => $saved, 'stored' => get_option(ErpKey::OPTION, null), 'isSet' => ErpKey::isSet()];
    break;
case 'key-unreadable':
    $salts('site-one');
    ErpKey::store('kept-secret');
    $GLOBALS['options_throw'] = true;
    try { $out = ['get' => ErpKey::get(), 'isSet' => ErpKey::isSet()]; } catch (\Throwable $e) { $out = ['threw' => $e->getMessage()]; }
    break;
case 'constant':
    define('MIZZEY_ERP_KEY', 'from-constant');
    ErpKey::store('from-option');
    $out = ['get' => ErpKey::get(), 'fromConstant' => ErpKey::fromConstant()];
    break;
case 'due':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $seed('k-done'); $seed('k-pending', 'pending'); $seed('k-no-ledger', ''); $seed('k-sent', 'done', 'sent');
    $outbox = new ErpOutbox();
    $due = array_map(static fn (ErpChange $c) => $c->key, $outbox->due(10));
    $before = ErpOutbox::waiting();
    $outbox->sent($outbox->due(10)[0]->id, 'S-1');
    $out = ['due' => $due, 'waiting' => $before, 'after' => ErpOutbox::waiting()];
    break;
case 'exchange':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    // The adapter cannot be built (a key the polyfill could not open, a broken filter): the run dies.
    $fresh(); $seed('k1');
    $GLOBALS['filters']['mizzey_erp_adapter'] = static function () { throw new RuntimeException('the adapter could not be built'); };
    try { ErpExchange::send(); $threw = ''; } catch (\Throwable $e) { $threw = $e->getMessage(); }
    $out['dies'] = ['threw' => $threw, 'sends' => $sends(), 'released' => $GLOBALS['wpdb']->released];
    // Another sender holds the lock.
    $fresh(); $seed('k1'); $GLOBALS['wpdb']->lockFree = false;
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => new StandInErp(['A' => 10]);
    ErpExchange::send();
    $out['locked'] = ['sends' => $sends()];
    // The ERP is down: the queue pauses and the next run is at the end of the wait.
    $fresh(); $seed('k1'); $erp = new StandInErp(['A' => 10]); $erp->mode = StandInErp::DOWN;
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    ErpExchange::send();
    $out['paused'] = ['sends' => $sends(), 'until' => ErpOutbox::state()['until'] - time()];
    // More than a batch waits: the next run is now.
    $fresh(); for ($i = 0; $i < 12; $i++) { $seed('k' . $i); } $erp = new StandInErp(['A' => 100]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    ErpExchange::send();
    $out['more'] = ['sends' => $sends(), 'received' => count($erp->received), 'released' => $GLOBALS['wpdb']->released];
    // Everything went: nothing is scheduled.
    $fresh(); $seed('k1'); $erp = new StandInErp(['A' => 10]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    ErpExchange::send();
    $out['idle'] = ['sends' => $sends(), 'received' => count($erp->received)];
    break;
case 'watch':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); unset($GLOBALS['options'][ErpExchange::SWITCH_OPTION]);
    ErpExchange::register();
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    $on = $watches();
    update_option(ErpExchange::SWITCH_OPTION, 'no');
    $off = $watches();
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    $again = $watches();
    // The safety run finds a waiting change and no send scheduled: it schedules one.
    $seed('k1');
    do_action(ErpExchange::WATCH_HOOK);
    $woke = $sends();
    // Switched off behind the hooks' back: the safety run removes itself.
    $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no';
    do_action(ErpExchange::WATCH_HOOK);
    $out = ['on' => $on, 'off' => $off, 'again' => $again, 'woke' => $woke, 'gone' => $watches()];
    break;
case 'nudge':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $seed('k1');
    ErpExchange::nudge(); ErpExchange::nudge(); ErpExchange::nudge();
    $during = $sends();
    $hooked = count($GLOBALS['hooks']['shutdown'] ?? []);
    do_action('shutdown');
    $out = ['during' => $during, 'hooked' => $hooked, 'after' => $sends()];
    break;
case 'record':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $item = new StockItem(5, 'product', 'A');
    $try = static function (string $key, int $delta, string $source = 'store') use ($item) {
        $GLOBALS['source'] = $source;
        try { $id = ErpOutbox::record($item, 'order', $key, $delta, '', 0); } catch (StockSourceUnavailable $e) { return 'unavailable'; }
        if ($id === 0) { return 0; }
        $row = $GLOBALS['wpdb']->get_row("SELECT reason, sale_key FROM wp_mizzey_erp_outbox WHERE id = {$id}");
        return [$row->reason, $row->sale_key];
    };
    $fresh();
    $GLOBALS['wpdb']->failOn = "operation_key = 'order-5-item-1-g1-reserve'";
    $out['readFails'] = $try('order-5-item-1-g1-release', 1);
    $GLOBALS['wpdb']->failOn = '';
    $out['resizeNoSale'] = $try('order-6-item-1-g1-resize2', -1);
    $seed('order-7-item-1-g1-reserve');
    $out['resizeWithSale'] = $try('order-7-item-1-g1-resize2', -1);
    $seed('order-8-item-1-g1-reserve');
    $out['restoreRoutedSince'] = $try('order-8-item-1-g1-release', 1, 'erp');
    $out['saleRouted'] = $try('order-9-item-1-g1-reserve', -1, 'erp');
    $out['restoreRoutedUnknown'] = $try('order-11-item-1-g1-release', 1, 'erp');
    $seed('order-10-item-1-g1-reserve', '');
    $out['taken'] = $try('order-10-item-1-g1-reserve', -1);
    $GLOBALS['options'][ErpOutbox::VERSION_OPTION] = '0';
    $out['stale'] = $try('order-12-item-1-g1-reserve', -1);
    break;
}
echo json_encode($out);
"""


def wp_roots() -> list[Path]:
    roots = [Path(os.environ["MIZZEY_WP_PATH"])] if os.environ.get("MIZZEY_WP_PATH") else []
    return roots + [d / "app" / "wp" for d in ROOT.parents]


def polyfill() -> str:
    """WordPress's sodium polyfill, used by the driver only when PHP has no sodium extension (as WordPress does)."""
    for root in wp_roots():
        found = root / "wp-includes" / "sodium_compat" / "autoload.php"
        if found.is_file():
            return str(found)
    return ""


def php() -> str:
    found = shutil.which("php")
    if found is None:
        raise unittest.SkipTest("php is not on PATH")
    return found


def has_sodium() -> bool:
    return "sodium" in subprocess.run([php(), "-m"], capture_output=True, text=True).stdout.lower().split()


def drive(scenario: str, stdin: object = None, *extra: str) -> object:
    done = subprocess.run([php(), "-r", DRIVER, str(ERP), scenario, polyfill(), *extra],
                          input=json.dumps(stdin) if stdin is not None else "", capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.strip().startswith(("{", "[")):
        raise AssertionError(done.stderr or done.stdout)
    got = json.loads(done.stdout)
    if isinstance(got, dict) and "skip" in got:
        raise unittest.SkipTest(f"{got['skip']} is not loaded")
    return got


class OutgoingPlanTest(unittest.TestCase):
    """FR-001, AC-4, US5: which change of the store's own stock is queued, and as what."""

    def test_fr001_each_change_is_queued_as_a_sale_restoration_or_adjustment_and_feed_changes_never(self) -> None:
        cases = [
            ["order", "order-41-item-7-g2-reserve", -2],
            ["order", "order-41-item-7-g2-release", 2],
            ["order", "order-41-item-7-g2-undo", 2],
            ["order", "order-41-item-7-g2-resize3", 1],
            ["order", "order-41-item-7-g2-resize4", -1],
            ["order", "some-other-key", 1],
            ["staff", "staff-5-abc", -3],
            ["staff", "switch-5-abc", 9],
            ["feed", "feed-key-1", -1],
        ]
        self.assertEqual([
            {"reason": "sale", "order": 41, "sale": ""},
            {"reason": "restoration", "order": 41, "sale": "order-41-item-7-g2-reserve"},
            {"reason": "restoration", "order": 41, "sale": "order-41-item-7-g2-reserve"},
            {"reason": "restoration", "order": 41, "sale": "order-41-item-7-g2-reserve"},
            # A line made larger takes more stock: a sale, tied to the line's sale so it goes only when that one went.
            {"reason": "sale", "order": 41, "sale": "order-41-item-7-g2-reserve"},
            None,
            {"reason": "adjustment", "order": 0, "sale": ""},
            None,
            None,
        ], drive("plan", cases))


class OutboxTest(unittest.TestCase):
    """FR-001, FR-002: the queue's own queries, on the in-memory tables."""

    def test_fr002_only_changes_whose_ledger_change_is_done_are_sent(self) -> None:
        got = drive("due")
        self.assertEqual(["k-done"], got["due"])
        self.assertTrue(got["waiting"])
        self.assertFalse(got["after"])

    def test_fr001_a_queue_that_cannot_be_read_fails_the_change_instead_of_reading_as_never_queued(self) -> None:
        self.assertEqual("unavailable", drive("record")["readFails"])

    def test_fr001_a_larger_line_is_queued_only_when_its_sale_was(self) -> None:
        got = drive("record")
        self.assertEqual(0, got["resizeNoSale"])
        self.assertEqual(["sale", "order-7-item-1-g1-reserve"], got["resizeWithSale"])

    def test_us5_a_restoration_of_a_queued_sale_is_queued_even_when_the_item_was_routed_to_the_erp_since(self) -> None:
        got = drive("record")
        self.assertEqual(["restoration", "order-8-item-1-g1-reserve"], got["restoreRoutedSince"])
        self.assertEqual(0, got["saleRouted"])
        self.assertEqual(0, got["restoreRoutedUnknown"])

    def test_m7_a_key_already_queued_or_a_stale_queue_refuses_the_change(self) -> None:
        got = drive("record")
        self.assertEqual("unavailable", got["taken"])
        self.assertEqual("unavailable", got["stale"])


class SenderTest(unittest.TestCase):
    """FR-002, US1, US2: the sender with its lock, oldest first, backoff and parking."""

    def test_us1_each_ledger_change_reaches_the_erp_once_and_a_replay_sends_nothing_new(self) -> None:
        got = drive("once")
        self.assertEqual(2, len(got["received"]))
        self.assertEqual({"A": 8, "B": 4}, got["figures"])
        self.assertEqual(["sent", "sent"], got["states"])
        self.assertEqual(0, got["replay"]["sent"])
        self.assertEqual(["order-1-item-1-g1-reserve", "order-1-item-2-g1-reserve"], got["keys"][:2])

    def test_us2_erp_down_the_queue_backs_off_1_2_4_to_60_minutes_then_drains_oldest_first_once(self) -> None:
        got = drive("down")
        self.assertEqual([1, 2, 4, 8, 16, 32, 60, 60], got["waits"])
        self.assertEqual(0, got["blocked"]["sent"])
        self.assertEqual(["order-1-item-1-g1-reserve"] + [f"order-{n}-item-1-g1-reserve" for n in range(2, 10)], got["received"])
        self.assertEqual({"A": 1}, got["figures"])
        self.assertEqual(["sent"] * 9, got["states"])
        self.assertEqual(0, got["failures"])
        self.assertGreater(got["last"], 0)

    def test_fr002_an_auth_refusal_pauses_the_queue_and_parks_nothing(self) -> None:
        got = drive("auth")
        self.assertEqual(["waiting"], got["states"])
        self.assertTrue(got["run"]["paused"])
        self.assertEqual(1060, got["until"])

    def test_fr002_a_business_refusal_parks_that_change_the_queue_goes_on_and_retry_parked_resends_its_key(self) -> None:
        got = drive("parked")
        self.assertEqual(["parked", "sent", "parked", "sent"], got["states1"])
        self.assertIn("UNKNOWN_SKU", got["answer"])
        self.assertEqual(2, got["back"])
        self.assertEqual(["sent"] * 4, got["states2"])
        keys = [r["key"] for r in got["received"]]
        self.assertEqual(["order-2-item-1-g1-reserve", "order-2-item-1-g1-release", "order-1-item-1-g1-reserve", "order-1-item-1-g1-release"], keys)
        # The restoration names the sale it reverses by the ERP's own id.
        self.assertTrue(all(r["original"] != "" for r in got["received"] if r["reason"] == "restoration"))
        self.assertEqual({"A": 10, "GONE": 3}, got["figures"])

    def test_fr002_one_sender_at_a_time(self) -> None:
        got = drive("locked")
        self.assertTrue(got["run"]["locked"])
        self.assertEqual([], got["received"])

    def test_fr002_small_batches(self) -> None:
        got = drive("batch")
        self.assertEqual(ErpBatch, got["received"])
        self.assertTrue(got["run"]["more"])

    def test_fr002_the_wait_doubles_and_is_capped_at_60_minutes(self) -> None:
        self.assertEqual([1, 2, 4, 8, 16, 32, 60, 60, 60], drive("waits"))

    def test_fr002_the_erps_code_and_message_are_cut_and_cleaned_before_the_log_and_the_row(self) -> None:
        got = drive("clean")
        for line in got["log"] + [got["answer"]]:
            self.assertNotIn("\n", line)
            self.assertNotIn("<", line)
            self.assertLessEqual(len(line), 400)
        self.assertLessEqual(len(got["answer"]), 280)


ErpBatch = 10


class ExchangeTest(unittest.TestCase):
    """FR-002: the sender's runs keep going until the queue is empty, whatever stops one run."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("exchange")

    def test_fr002_a_run_that_dies_still_schedules_the_next_a_minute_later_while_changes_wait(self) -> None:
        dies = self.got["dies"]
        self.assertIn("could not be built", dies["threw"])
        self.assertEqual(1, len(dies["sends"]))
        self.assertTrue(55 <= dies["sends"][0] <= 65, dies["sends"])

    def test_fr002_a_run_that_finds_the_lock_taken_tries_again_in_60_seconds(self) -> None:
        sends = self.got["locked"]["sends"]
        self.assertEqual(1, len(sends))
        self.assertTrue(55 <= sends[0] <= 65, sends)

    def test_fr002_a_paused_queue_runs_again_at_the_end_of_its_wait(self) -> None:
        paused = self.got["paused"]
        self.assertEqual(1, len(paused["sends"]))
        self.assertLessEqual(abs(paused["sends"][0] - paused["until"]), 2)

    def test_fr002_more_than_a_batch_runs_again_now_and_the_lock_is_released(self) -> None:
        more = self.got["more"]
        self.assertEqual(10, more["received"])
        self.assertEqual(1, len(more["sends"]))
        self.assertLessEqual(abs(more["sends"][0]), 5)
        self.assertEqual(1, more["released"])

    def test_fr002_an_empty_queue_schedules_nothing(self) -> None:
        self.assertEqual({"sends": [], "received": 1}, self.got["idle"])

    def test_fr002_us5_switching_on_adds_a_five_minute_safety_run_and_switching_off_removes_it(self) -> None:
        got = drive("watch")
        self.assertEqual([300], got["on"])
        self.assertEqual([], got["off"])
        self.assertEqual([300], got["again"])
        self.assertEqual(1, len(got["woke"]))
        self.assertEqual([], got["gone"])

    def test_fr002_a_stock_change_schedules_the_sender_once_at_the_end_of_the_request(self) -> None:
        got = drive("nudge")
        self.assertEqual([], got["during"])
        self.assertEqual(1, got["hooked"])
        self.assertEqual(1, len(got["after"]))


class HttpAdapterTest(unittest.TestCase):
    """FR-003: the HTTP adapter speaks the proposed operations (ERP Technical Requirements, section 11)."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("http")

    def test_fr003_a_sale_is_a_commitment_a_restoration_and_an_adjustment_with_their_keys(self) -> None:
        sale, restore, adjust = self.got["requests"][:3]
        self.assertEqual(("https://erp.example.test/api/stock/commitments", "POST"), (sale["url"], sale["method"]))
        self.assertEqual({"orderReference": "1007", "lines": [{"sku": "A", "quantity": 2}]}, sale["body"])
        self.assertEqual("order-7-item-3-g1-reserve", sale["headers"]["Idempotency-Key"])
        self.assertEqual("https://erp.example.test/api/stock/restorations", restore["url"])
        self.assertEqual({"orderReference": "1007", "originalId": "C-1", "reason": "PAYMENT_FAILED", "lines": [{"sku": "A", "quantity": 2}]}, restore["body"])
        self.assertEqual("https://erp.example.test/api/stock/adjustments", adjust["url"])
        self.assertEqual({"sku": "A", "type": "ADJUST", "quantity": -3, "reasonCode": "STORE_ADJUSTMENT", "note": "counted", "userReference": "5"}, adjust["body"])

    def test_fr003_every_request_carries_the_key_a_correlation_id_and_json_follows_no_redirect_and_caps_the_answer(self) -> None:
        for request in self.got["requests"]:
            self.assertEqual("Bearer SECRET-KEY-123", request["headers"]["Authorization"])
            self.assertTrue(request["headers"]["X-Correlation-Id"].startswith("corr-"))
            self.assertLessEqual(request["timeout"], 15)
            self.assertEqual(0, request["redirection"])
            self.assertTrue(request["limit"] and request["limit"] <= 2 * 1024 * 1024, request["limit"])
        self.assertEqual("application/json", self.got["requests"][0]["headers"]["Content-Type"])

    def test_fr003_each_answer_is_read_as_sent_refused_or_paused(self) -> None:
        self.assertEqual([
            ["sent", "", "C-1"], ["sent", "", "R-1"], ["sent", "", "J-1"],
            ["refused", "UNKNOWN_SKU", ""], ["refused", "IDEMPOTENCY_KEY_CONFLICT", ""],
            ["paused", "UNAUTHORIZED", ""], ["paused", "UNAUTHORIZED", ""],
            ["paused", "UNAVAILABLE", ""], ["paused", "RATE_LIMITED", ""], ["paused", "SOMETHING", ""],
            ["paused", "NO_ANSWER", ""],
        ], self.got["answers"][:11])

    def test_fr003_a_success_without_a_json_object_naming_the_erps_id_is_not_sent(self) -> None:
        self.assertEqual([
            ["paused", "BAD_ANSWER", ""],  # a 200 with a page of HTML (a proxy's sign-in page)
            ["paused", "BAD_ANSWER", ""],  # a 204 with no body
            ["paused", "BAD_ANSWER", ""],  # a JSON object without the commitment's id
            ["paused", "BAD_ANSWER", ""],  # a JSON list
            ["sent", "", "77"],            # a numeric id
        ], self.got["answers"][11:16])
        self.assertEqual(["paused", "BAD_ANSWER"], self.got["badHealth"])

    def test_fr003_a_redirect_and_a_request_timeout_pause_the_queue(self) -> None:
        self.assertEqual([["paused", "HTTP_302", ""], ["paused", "REQUEST_TIMEOUT", ""]], self.got["answers"][16:18])

    def test_fr003_the_erps_code_and_message_are_cut_and_cleaned(self) -> None:
        refused = self.got["answers"][18]
        self.assertEqual("refused", refused[0])
        self.assertRegex(refused[1], r"^[A-Za-z0-9_.\-]{1,64}$")
        for message in self.got["messages"]:
            self.assertNotIn("\n", message)
            self.assertNotIn("<", message)
            self.assertLessEqual(len(message), 200)

    def test_fr003_health_and_the_paged_snapshot(self) -> None:
        self.assertEqual("sent", self.got["health"][0])
        self.assertIn("test", self.got["health"][1])
        health, page = self.got["requests"][-3:-1]
        self.assertEqual(("https://erp.example.test/api/health", "GET"), (health["url"], health["method"]))
        self.assertEqual("https://erp.example.test/api/stock/availability?cursor=p1&pageSize=50", page["url"])
        self.assertEqual([[{"sku": "A", "status": "OK", "available": 4}], "p2", True], self.got["page"])

    def test_fr003_https_only_and_nothing_sent_without_an_address(self) -> None:
        self.assertEqual(["paused", "NOT_CONFIGURED"], self.got["insecure"])
        self.assertEqual(["paused", "NOT_CONFIGURED"], self.got["empty"])
        self.assertEqual(22, len(self.got["requests"]))

    def test_fr003_fr008_the_log_has_each_status_and_never_the_key(self) -> None:
        self.assertEqual(22, len(self.got["log"]))
        self.assertTrue(any("201" in line and "corr-1" in line for line in self.got["log"]))
        self.assertFalse(any("SECRET-KEY-123" in line for line in self.got["log"]))
        self.assertFalse(any("\n" in line or "<" in line for line in self.got["log"]))


class KeyTest(unittest.TestCase):
    """FR-008, S-3: the key from the constant, else encrypted at rest under the salts wp-config defines."""

    @classmethod
    def setUpClass(cls) -> None:
        if not has_sodium() and polyfill() == "":
            raise unittest.SkipTest("PHP has no sodium extension and no WordPress install with its polyfill was found")
        cls.got = drive("key")

    def test_fr008_the_key_is_encrypted_at_rest_and_read_back_only_under_the_same_salts(self) -> None:
        got = self.got
        self.assertEqual("erp-secret-value", got["round"])
        self.assertEqual("", got["wrong"])
        self.assertEqual("", got["garbage"])
        self.assertTrue(got["differs"])
        self.assertFalse(got["plainInStore"])
        self.assertTrue(got["saved"])
        self.assertEqual("kept-secret", got["kept"])
        self.assertIsNone(got["cleared"])
        self.assertFalse(got["isSet"])
        self.assertEqual({"get": "kept-secret"}, drive("key-read", {"site": "site-one", "raw": got["raw"]}))
        self.assertEqual({"get": ""}, drive("key-read", {"site": "site-two", "raw": got["raw"]}))

    def test_fr008_the_key_works_through_wordpress_sodium_polyfill(self) -> None:
        # On a PHP without the sodium extension WordPress's polyfill does the work, and it cannot wipe memory.
        if self.got["native"]:
            self.skipTest("PHP has the sodium extension here; the polyfill is not in use")
        self.assertTrue(self.got["polyfill"])
        self.assertEqual("kept-secret", self.got["kept"])

    def test_fr008_without_salts_in_wp_config_the_key_is_not_stored(self) -> None:
        for variant in ("none", "sample"):
            self.assertEqual({"saved": False, "stored": None, "isSet": False}, drive("key-no-salts", None, variant), variant)

    def test_fr008_a_key_that_cannot_be_read_reads_as_not_set(self) -> None:
        self.assertEqual({"get": "", "isSet": False}, drive("key-unreadable"))

    def test_fr008_the_constant_wins(self) -> None:
        self.assertEqual({"get": "from-constant", "fromConstant": True}, drive("constant"))


if __name__ == "__main__":
    unittest.main()
