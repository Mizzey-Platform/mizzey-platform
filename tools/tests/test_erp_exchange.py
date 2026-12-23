"""The ERP stock exchange, the store's side: slices 1 to 3 (specs/079, US1 to US5; FR-001 to FR-008).

The parts that need no WordPress are run here through PHP: which ledger change is queued and as what (FR-001), the
sender with its lock, oldest first, backoff and parking against the stand-in ERP (FR-002, US1, US2), the HTTP adapter's
requests and how it reads each answer (FR-003), and the key held encrypted (FR-008). The few WordPress functions they
call are stubbed in the driver; the queue table and the stock ledger are an in-memory SQLite database behind a small
stand-in for `$wpdb`, so the outbox's own queries run. The key runs through WordPress's sodium polyfill when PHP has no
sodium extension, as on a site without it. Slice 2 adds the feed's "set" less the waiting changes (FR-004), the
settings screen's fields, rendering and actions (FR-006), and the alert (FR-007). The queue table written inside the
ledger's transaction, the switch and a real sale are proved by the integration scenario t168; the feed route, the
screen and the alert on a real site by t169. Slice 3 adds the nightly comparison (FR-005, US4, AC-3): its schedule, the
paged snapshot, the report, its email and the screen's "Last comparison"; on a real site, t170.
"""

from __future__ import annotations

import atexit
import json
import os
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

from tools.tests.staff_mail_php import REAL_STAFF_MAIL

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
function __($s, $d = '') { return $s; }
function _n($one, $many, $n, $d = '') { return $n == 1 ? $one : $many; }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_html__($s, $d = '') { return esc_html($s); }
function admin_url($path = '') { return 'https://shop.test/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($args); }
function wp_nonce_url($url, $action) { return $url . '&_wpnonce=nonce-' . $action; }
function is_email($e) { return filter_var($e, FILTER_VALIDATE_EMAIL) !== false ? $e : false; }
function wp_mail($to, $subject, $body, $headers = '') { $GLOBALS['mail'][] = ['to' => $to, 'subject' => $subject, 'body' => mz_plain($body), 'html' => $body]; return empty($GLOBALS['mail_fails']); }
function wp_timezone() { return new DateTimeZone($GLOBALS['tz'] ?? 'UTC'); }
function wp_date($format, $t = null) { return gmdate($format, $t ?? time()); }
function number_format_i18n($n) { return (string) $n; }
function get_current_user_id() { return 7; }
function get_the_title($id) { return $GLOBALS['titles'][$id] ?? ''; }
function wp_get_post_parent_id($id) { return $GLOBALS['parents'][$id] ?? 0; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function wc_get_logger() { return new class { public function log($level, $line, $context = []) { $GLOBALS['logs'][] = $line; } }; }
function get_edit_post_link($id, $context = 'display') { return 'https://shop.test/wp-admin/post.php?post=' . $id . '&action=edit'; }
final class WC_Admin_Settings { public static array $errors = []; public static array $messages = []; public static function add_error($t) { self::$errors[] = $t; } public static function add_message($t) { self::$messages[] = $t; } }
$GLOBALS['mail'] = [];
final class ActionScheduler_Store { public const STATUS_PENDING = 'pending'; }
function as_schedule_single_action($at, $hook, $args = [], $group = '', $unique = false) { $GLOBALS['as'][] = ['hook' => $hook, 'at' => $at, 'every' => 0, 'group' => $group, 'unique' => $unique]; return count($GLOBALS['as']); }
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
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public function __construct() {
        if (! extension_loaded('pdo_sqlite')) { return; }
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $this->db->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT)');
        $this->db->exec('CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INT, meta_key TEXT, meta_value TEXT)');
        $this->db->exec('CREATE TABLE wp_icl_translations (translation_id INTEGER PRIMARY KEY AUTOINCREMENT, element_type TEXT, element_id INT, trid INT, language_code TEXT, source_language_code TEXT)');
        $this->db->exec('CREATE TABLE wp_mizzey_stock_moves (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INT DEFAULT 0, operation_key TEXT UNIQUE, state TEXT, created_at TEXT)');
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
    public function get_col($q) { $st = $this->run($q); return $st === false ? null : $st->fetchAll(PDO::FETCH_COLUMN, 0); }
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
eval('namespace MizzeySite\Stock; final class StockMode { public const STORE = "store"; public const ERP = "erp"; public static function sourceFor(StockItem $item): string { return $GLOBALS["sources"][$item->id] ?? $GLOBALS["source"]; } }');
require $argv[1] . '/../StockItem.php';
// A language copy resolves to its source-language record; the SKU comes from the record's own meta.
eval('namespace MizzeySite\\Stock; final class StockIdentity { public static function resolve(int $id): ?StockItem { $id = $GLOBALS["copies"][$id] ?? $id; return new StockItem($id, "product", $GLOBALS["skus"][$id] ?? ""); } }');
require $argv[1] . '/../StockSourceUnavailable.php';
foreach (['ErpChange', 'ErpAnswer', 'ErpSnapshot', 'ErpAdapter', 'ErpQueue', 'OutgoingPlan', 'ErpSender', 'StandInErp', 'HttpErpAdapter', 'ErpKey', 'ErpOutbox', 'ErpExchange', 'ErpAlert', 'ErpSettings', 'ErpComparison'] as $class) {
    require $argv[1] . '/' . $class . '.php';
}
REAL_STAFF_MAIL
use MizzeySite\Stock\Erp\{ErpAlert, ErpComparison, ErpAnswer, ErpChange, ErpExchange, ErpOutbox, ErpQueue, ErpSender, ErpSettings, HttpErpAdapter, OutgoingPlan, StandInErp, ErpKey};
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
    $GLOBALS['wpdb'] = new FakeWpdb(); $GLOBALS['as'] = []; $GLOBALS['hooks'] = []; $GLOBALS['filters'] = []; $GLOBALS['mail'] = []; $GLOBALS['logs'] = []; $_POST = [];
    WC_Admin_Settings::$errors = []; WC_Admin_Settings::$messages = [];
    $GLOBALS['options'] = [ErpExchange::SWITCH_OPTION => 'yes', ErpOutbox::VERSION_OPTION => ErpOutbox::VERSION];
};
$sends = static fn (): array => array_values(array_map(static fn ($a) => $a['at'] - time(), array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ErpExchange::HOOK)));
$watches = static fn (): array => array_values(array_map(static fn ($a) => $a['every'], array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ErpExchange::WATCH_HOOK)));
$salts = static function (string $site): void {
    foreach (['AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT'] as $name) { define($name, $site . '-' . $name); }
};
$noSqlite = ! extension_loaded('pdo_sqlite');
// A product record with its stock meta, for the comparison; and a queue row with its ledger row for any item.
$product = static function (int $id, string $sku, ?int $stock, string $manage = 'yes', string $status = 'publish') {
    $db = $GLOBALS['wpdb']->db;
    $db->exec("INSERT INTO wp_posts (ID, post_type, post_status) VALUES ($id, 'product', '$status')");
    $db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ($id, '_manage_stock', '$manage')");
    if ($sku !== '') { $db->prepare("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (?, '_sku', ?)")->execute([$id, $sku]); }
    if ($stock !== null) { $db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ($id, '_stock', '$stock.000000')"); }
    $GLOBALS['skus'][$id] = $sku;
};
$queued = static function (string $key, int $item, int $qty, string $state = 'waiting') {
    global $wpdb;
    $wpdb->insert('wp_mizzey_erp_outbox', ['operation_key' => $key, 'item_id' => $item, 'sku' => 'x', 'quantity' => $qty, 'reason' => 'sale', 'state' => $state, 'created_at' => '2026-12-20 00:00:00', 'updated_at' => '2026-12-20 00:00:00']);
    $wpdb->insert('wp_mizzey_stock_moves', ['operation_key' => $key, 'state' => 'done']);
};
$stocks = static fn (): array => array_map('intval', $GLOBALS['wpdb']->get_col("SELECT meta_value FROM wp_postmeta WHERE meta_key = '_stock' ORDER BY post_id"));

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
case 'unsent':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $seed('k1'); $seed('k2');
    $out['two'] = ErpOutbox::feedFigure(5, 10);
    $seed('k3', 'done', 'sent'); $seed('k4', 'done', 'parked', -2); $seed('k5', '', 'waiting', 1, 'restoration'); $seed('k6', 'pending', 'waiting', 3, 'adjustment');
    $GLOBALS['wpdb']->insert('wp_mizzey_erp_outbox', ['operation_key' => 'other', 'item_id' => 6, 'sku' => 'B', 'quantity' => -5, 'reason' => 'sale', 'state' => 'waiting', 'created_at' => '2026-12-20 00:00:00', 'updated_at' => '2026-12-20 00:00:00']);
    $GLOBALS['wpdb']->insert('wp_mizzey_stock_moves', ['operation_key' => 'other', 'state' => 'done']);
    $out['unsent'] = ErpOutbox::unsent(5);
    $out['floor'] = ErpOutbox::feedFigure(5, 0);
    $GLOBALS['wpdb']->failOn = 'SUM(';
    try { ErpOutbox::feedFigure(5, 10); $out['readFails'] = 'read'; } catch (StockSourceUnavailable $e) { $out['readFails'] = 'unavailable'; }
    $GLOBALS['wpdb']->failOn = '';
    $GLOBALS['options'][ErpOutbox::VERSION_OPTION] = '0';
    $out['notInstalled'] = ErpOutbox::feedFigure(5, 10);
    break;
case 'status':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $seed('w1'); $seed('w2'); $seed('p1', 'done', 'parked', -2, 'sale', '<b>X</b>'); $seed('s-today', 'done', 'sent'); $seed('s-old', 'done', 'sent');
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET created_at = '2026-12-19 22:00:00' WHERE operation_key = 'w1'");
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET updated_at = '" . gmdate('Y-m-d H:i:s') . "' WHERE operation_key = 's-today'");
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET updated_at = '2026-01-01 00:00:00' WHERE operation_key = 's-old'");
    $out['counts'] = ErpOutbox::counts(strtotime('today UTC'));
    $out['oldest'] = strtotime('2026-12-19 22:00:00 UTC');
    $out['parked'] = array_map(static fn ($r) => $r->sku, ErpOutbox::parkedRows(50));
    break;
case 'settings':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $salts('site');
    $GLOBALS['options'][ErpExchange::URL_OPTION] = 'https://erp.example/api';
    $out['https'] = ErpSettings::sanitizeUrl('x', [], ' https://erp2.example/api ');
    $out['http'] = ErpSettings::sanitizeUrl('x', [], 'http://erp2.example/api');
    $out['junk'] = ErpSettings::sanitizeUrl('x', [], 'erp2');
    $out['empty'] = ErpSettings::sanitizeUrl('x', [], '');
    $out['urlErrors'] = count(WC_Admin_Settings::$errors);
    $out['keySaved'] = ErpSettings::sanitizeKey('top-secret', [], '  top-secret  ');
    $out['keyRead'] = ErpKey::get();
    $out['keyBlank'] = ErpSettings::sanitizeKey('', [], '');
    $out['keyKept'] = ErpKey::get();
    WC_Admin_Settings::$errors = [];
    $out['to'] = ErpSettings::sanitizeTo('x', [], 'a@shop.test, nope; b@shop.test');
    $out['toErrors'] = count(WC_Admin_Settings::$errors);
    $GLOBALS['options']['admin_email'] = 'admin@shop.test';
    $out['toAdmin'] = ErpAlert::recipients();
    $GLOBALS['options']['woocommerce_stock_email_recipient'] = '';
    $out['toEmpty'] = ErpAlert::recipients();
    $GLOBALS['logs'] = [];
    ErpSettings::changed('https://erp.example/api', 'https://erp2.example/api?token=abc#part', ErpExchange::URL_OPTION);
    ErpSettings::added(ErpExchange::URL_OPTION, 'https://erp2.example/api?token=abc');
    $out['changedLog'] = $GLOBALS['logs'];
    $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $out['toStock'] = ErpAlert::recipients();
    $GLOBALS['options'][ErpAlert::TO_OPTION] = 'a@shop.test, b@shop.test';
    $out['toSet'] = ErpAlert::recipients();
    $fields = ErpSettings::settings([], 'inventory');
    $out['types'] = array_column($fields, 'type', 'id');
    $out['other'] = ErpSettings::settings(['kept'], 'general');
    break;
case 'screen':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $salts('site');
    ErpKey::store('top-secret');
    $seed('w1'); $seed('p1', 'done', 'parked', -2, 'sale', '<b>X</b>');
    ErpExchange::keepWatch();
    $GLOBALS['options'][ErpOutbox::STATE_OPTION] = ['until' => time() + 600, 'failures' => 2, 'last_success' => 0];
    // 11 keeps stock with no SKU; 12 has one; 13 is 11's language copy; 14 does not keep stock; 15 is in the bin.
    foreach ([11 => 'publish', 12 => 'publish', 13 => 'publish', 14 => 'publish', 15 => 'trash'] as $id => $status) {
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_posts (ID, post_type, post_status) VALUES ($id, 'product', '$status')");
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ($id, '_manage_stock', '" . ($id === 14 ? 'no' : 'yes') . "')");
    }
    $GLOBALS['wpdb']->db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (12, '_sku', 'A')");
    $GLOBALS['skus'] = [12 => 'A']; $GLOBALS['copies'] = [13 => 11]; $GLOBALS['titles'] = [11 => 'Lamp <i>'];
    $out['withoutSku'] = ErpSettings::itemsWithoutSku(50);
    ob_start();
    foreach (ErpSettings::settings([], 'inventory') as $field) {
        if (in_array($field['type'], [ErpSettings::KEY_TYPE, ErpSettings::STATUS_TYPE], true)) { $field['type'] === ErpSettings::KEY_TYPE ? ErpSettings::renderKey($field) : ErpSettings::renderStatus($field); }
    }
    $html = ob_get_clean();
    $out += ['html' => $html, 'stored' => (string) get_option(ErpKey::OPTION)];
    break;
case 'actions':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $erp = new StandInErp(['A' => 10]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['test'] = ErpSettings::act('test', time())['ok'];
    $erp->mode = StandInErp::DOWN;
    $out['testDown'] = ErpSettings::act('test', time())['ok'];
    $seed('w1');
    $GLOBALS['options'][ErpOutbox::STATE_OPTION] = ['until' => time() + 1800, 'failures' => 3, 'last_success' => 5];
    $GLOBALS['as'][] = ['hook' => ErpExchange::HOOK, 'at' => time() + 1800, 'every' => 0, 'group' => ErpExchange::GROUP];
    $ok = ErpSettings::act('send', time())['ok'];
    $out['send'] = ['ok' => $ok, 'state' => ErpOutbox::state(), 'sends' => $sends()];
    $fresh(); $seed('p1', 'done', 'parked'); $seed('p2', 'done', 'parked');
    $ok = ErpSettings::act('retry', time())['ok'];
    $out['retry'] = ['ok' => $ok, 'states' => array_column($GLOBALS['wpdb']->get_results('SELECT state FROM wp_mizzey_erp_outbox ORDER BY id'), 'state'), 'sends' => $sends()];
    $out['unknown'] = ErpSettings::act('drop', time())['ok'];
    $fresh(); $seed('p1', 'done', 'parked'); $GLOBALS['wpdb']->failOn = 'SET state';
    $out['retryFails'] = ErpSettings::act('retry', time())['ok'];
    $GLOBALS['wpdb']->failOn = '';
    $fresh(); $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no'; $seed('w1');
    $out['off'] = ['ok' => ErpSettings::act('send', time())['ok'], 'sends' => $sends()];
    break;
case 'address':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $salts('site');
    $GLOBALS['options'][ErpExchange::URL_OPTION] = 'https://erp.example/api';
    ErpKey::store('old-key');
    $out['samePath'] = ErpSettings::sanitizeUrl('x', [], 'https://erp.example/v2');
    $out['sameKept'] = ErpKey::get();
    $out['otherHost'] = ErpSettings::sanitizeUrl('x', [], 'https://collect.example/api');
    $out['otherPort'] = ErpSettings::sanitizeUrl('x', [], 'https://erp.example:8443/api');
    $out['otherErrors'] = count(WC_Admin_Settings::$errors);
    $out['otherKept'] = ErpKey::get();
    $_POST[ErpSettings::KEY_FIELD] = ' typed-key ';
    $out['typed'] = ErpSettings::sanitizeUrl('x', [], 'https://collect.example/api');
    $out['typedOld'] = ErpKey::get();
    ErpSettings::sanitizeKey('x', [], ' typed-key ');
    $out['typedNew'] = ErpKey::get();
    $GLOBALS['options'][ErpExchange::URL_OPTION] = 'https://collect.example/api';
    $_POST = [];
    $out['cleared'] = ErpSettings::sanitizeUrl('x', [], '');
    $GLOBALS['options'][ErpExchange::URL_OPTION] = '';
    WC_Admin_Settings::$errors = [];
    $out['fromEmpty'] = ErpSettings::sanitizeUrl('x', [], 'https://erp.example/api');
    $out['fromEmptyErrors'] = count(WC_Admin_Settings::$errors);
    $out['url'] = ErpExchange::url();
    $fields = array_column(ErpSettings::settings([], 'inventory'), null, 'id');
    $out['disabled'] = $fields[ErpExchange::URL_OPTION]['custom_attributes']['disabled'] ?? '';
    break;
case 'address-constant':
    $fresh();
    define('MIZZEY_ERP_KEY', 'from-constant');
    if (($argv[4] ?? '') === 'url') { define('MIZZEY_ERP_URL', ' https://erp.config/api '); }
    $GLOBALS['options'][ErpExchange::URL_OPTION] = 'https://erp.example/api';
    $out['url'] = ErpExchange::url();
    $out['saved'] = ErpSettings::sanitizeUrl('x', [], 'https://collect.example/api');
    $fields = array_column(ErpSettings::settings([], 'inventory'), null, 'id');
    $out['disabled'] = $fields[ErpExchange::URL_OPTION]['custom_attributes']['disabled'] ?? '';
    $out['shown'] = $fields[ErpExchange::URL_OPTION]['value'] ?? null;
    break;
case 'discard':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $seed('w1'); $seed('p1', 'done', 'parked', -2); $seed('r1', 'done', 'parked', 2, 'restoration'); $seed('r2', 'done', 'waiting', 2, 'restoration');
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET sale_key = 'p1' WHERE operation_key IN ('r1', 'r2')");
    $id = static fn (string $key): int => (int) $GLOBALS['wpdb']->get_var("SELECT id FROM wp_mizzey_erp_outbox WHERE operation_key = '$key'");
    $out['before'] = ErpOutbox::unsent(5);
    $out['waitingRow'] = ErpSettings::act('discard', time(), $id('w1'))['ok'];
    $out['missing'] = ErpSettings::act('discard', time(), 999)['ok'];
    $out['discard'] = ErpSettings::act('discard', time(), $id('p1'))['ok'];
    $out['again'] = ErpSettings::act('discard', time(), $id('p1'))['ok'];
    $out['states'] = array_column($GLOBALS['wpdb']->get_results('SELECT operation_key, state FROM wp_mizzey_erp_outbox ORDER BY id'), 'state', 'operation_key');
    $out['after'] = ErpOutbox::unsent(5);
    $out['parkedCount'] = ErpOutbox::counts(0)['parked'];
    $out['due'] = array_map(static fn ($c) => $c->key, (new ErpOutbox())->due(10));
    $out['logs'] = $GLOBALS['logs'];
    $seed('p2', 'done', 'parked');
    $out['p2'] = $id('p2');
    ob_start(); ErpSettings::renderStatus(['title' => 'Queue']); $out['html'] = ob_get_clean();
    $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no';
    $out['off'] = ErpOutbox::unsent(5);
    $out['offFigure'] = ErpOutbox::feedFigure(5, 10);
    $q = new MemoryQueue(); $erp = new StandInErp(['A' => 10]);
    $q->add($sale('s1', 'A', 1)); $q->rows[0]['state'] = 'discarded';
    $q->add(new ErpChange('s1-release', 'A', 1, ErpChange::RESTORATION, '100', 0, '', 'CANCELLED', 's1'));
    (new ErpSender($q, $erp, $lockFree))->run(1000);
    $out['held'] = ['state' => $q->rows[1]['state'], 'answer' => $q->rows[1]['answer'], 'received' => count($erp->received)];
    break;
case 'alert-close':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $now = 100000;
    $open = ['late' => true, 'parked' => false];
    $flow = ['waiting' => 3, 'parked' => 0, 'oldest' => $now - 100];
    $out['flowing'] = ErpAlert::decide($flow, $open, $now, 0);
    $out['paused'] = ErpAlert::decide($flow, $open, $now, $now + 600);
    $out['stuck'] = ErpAlert::decide(['waiting' => 3, 'parked' => 0, 'oldest' => $now - 1000], $open, $now, 0);
    $t0 = strtotime('2026-12-20 00:00:00 UTC');
    $fresh(); $GLOBALS['options']['admin_email'] = 'owner@shop.test'; $seed('w1');
    ErpAlert::check($t0 + 3601);
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET state = 'sent' WHERE operation_key = 'w1'");
    $seed('w2');
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET created_at = '" . gmdate('Y-m-d H:i:s', $t0 + 3700) . "' WHERE operation_key = 'w2'");
    ErpAlert::check($t0 + 3800);
    $out['mails'] = count($GLOBALS['mail']);
    $out['body'] = $GLOBALS['mail'][1]['body'] ?? '';
    break;
case 'no-sku':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh();
    $GLOBALS['filters']['wpml_default_language'] = static fn () => 'en';
    // 31 to 34 are language copies of 35; 36 takes its stock from the ERP; 37 is a plain source record.
    foreach ([31, 32, 33, 34, 35, 36, 37] as $id) {
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_posts (ID, post_type, post_status) VALUES ($id, 'product', 'publish')");
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ($id, '_manage_stock', 'yes')");
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_icl_translations (element_type, element_id, trid, language_code, source_language_code) VALUES ('post_product', $id, $id, '" . ($id < 35 ? "ar', 'en'" : "en', NULL") . ")");
    }
    $GLOBALS['wpdb']->db->exec("UPDATE wp_icl_translations SET trid = 35 WHERE element_id < 35");
    $GLOBALS['copies'] = [31 => 35, 32 => 35, 33 => 35, 34 => 35]; $GLOBALS['sources'] = [36 => 'erp'];
    $out['one'] = ErpSettings::itemsWithoutSku(1);
    $out['all'] = ErpSettings::itemsWithoutSku(50);
    break;
case 'alert':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $t0 = strtotime('2026-12-20 00:00:00 UTC');
    $mails = static fn (): int => count($GLOBALS['mail']);
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $seed('w1');
    ErpAlert::check($t0 + 600); $out['early'] = $mails();
    ErpAlert::check($t0 + 3601); $out['late'] = $mails();
    $out['lateTo'] = $GLOBALS['mail'][0]['to'] ?? null;
    ErpAlert::check($t0 + 3900); ErpAlert::check($t0 + 7200); $out['again'] = $mails();
    $seed('p1', 'done', 'parked');
    ErpAlert::check($t0 + 7500); $out['parked'] = $mails();
    ErpAlert::check($t0 + 7800); $out['parkedAgain'] = $mails();
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET state = 'sent' WHERE operation_key = 'w1'");
    ErpAlert::check($t0 + 8100); $out['drained'] = $mails();
    ErpAlert::check($t0 + 8400); $out['drainedAgain'] = $mails();
    $seed('w2');
    ErpAlert::check($t0 + 9000); $out['second'] = $mails();
    $out['subjects'] = array_column($GLOBALS['mail'], 'subject');
    $fresh(); $GLOBALS['options']['admin_email'] = 'owner@shop.test'; $seed('w1'); $seed('p1', 'done', 'parked');
    ErpAlert::check($t0 + 3601); $out['both'] = $mails();
    $fresh(); $GLOBALS['options']['admin_email'] = 'owner@shop.test'; $seed('w1'); $GLOBALS['mail_fails'] = true;
    ErpAlert::check($t0 + 3601); $GLOBALS['mail_fails'] = false;
    ErpAlert::check($t0 + 3901); ErpAlert::check($t0 + 4201); $out['retried'] = $mails();
    $fresh(); $GLOBALS['options']['admin_email'] = 'owner@shop.test'; $seed('w1');
    $GLOBALS['wpdb']->query("UPDATE wp_mizzey_erp_outbox SET created_at = '" . gmdate('Y-m-d H:i:s', time() - 7200) . "'");
    ErpExchange::watch(); $out['watch'] = $mails();
    break;
case 'compare':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $GLOBALS['skus'] = []; $GLOBALS['sources'] = []; $GLOBALS['copies'] = [];
    $now = strtotime('2026-12-21 01:00:00 UTC');
    $mails = static fn (): int => count($GLOBALS['mail']);
    $states = static fn (): array => $GLOBALS['wpdb']->get_col('SELECT state FROM wp_mizzey_erp_outbox ORDER BY id');
    // The acceptance set (US4): two differences among items that match, and items each side does not know.
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $product(21, 'A', 10);
    $product(22, 'B', 8); $queued('b1', 22, -1); $queued('b2', 22, -1, 'parked'); $queued('b3', 22, -1, 'sent');
    $product(23, 'C', 5); $GLOBALS['titles'][23] = 'Lamp <i>';
    $product(24, 'D', 3); $queued('d1', 24, -1);
    // 24 is a variation: its name is its own, its edit link is its parent's.
    $GLOBALS['titles'][24] = 'Shirt - Red'; $GLOBALS['parents'][24] = 20;
    $product(25, 'E', 4);
    $product(26, 'F', 0); $GLOBALS['sources'][26] = 'erp';
    $product(27, 'H', null, 'no');
    $product(28, '', 2);
    $product(29, 'T', 6, 'yes', 'trash');
    $erp = new StandInErp(['A' => 10, 'B' => 10, 'C' => 7, 'D' => 1, 'F' => 99, 'H' => 5, 'Z' => 3]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $before = ['erp' => $erp->figures, 'store' => $stocks(), 'queue' => $states()];
    $result = ErpComparison::run($now, 2);
    $out['ac'] = ['result' => $result, 'stored' => get_option(ErpComparison::RESULT_OPTION), 'before' => $before,
        'after' => ['erp' => $erp->figures, 'store' => $stocks(), 'queue' => $states()], 'received' => $erp->received, 'mail' => $GLOBALS['mail']];
    // Everything matches: the report is stored, and nobody is emailed.
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $product(21, 'A', 10); $erp = new StandInErp(['A' => 10]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['clean'] = ['result' => ErpComparison::run($now), 'mail' => $mails()];
    // The ERP does not answer: the run is reported failed, with one alert however many nights it fails.
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $product(21, 'A', 10); $erp = new StandInErp(['A' => 12]); $erp->mode = StandInErp::DOWN;
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $first = ErpComparison::run($now);
    $out['down'] = ['result' => $first, 'stored' => get_option(ErpComparison::RESULT_OPTION), 'mail' => $mails(), 'subject' => $GLOBALS['mail'][0]['subject'] ?? ''];
    ErpComparison::run($now + 86400);
    $out['down']['secondNight'] = $mails();
    $erp->mode = StandInErp::UP;
    $out['down']['back'] = ErpComparison::run($now + 2 * 86400)['state'];
    $out['down']['backMail'] = $mails();
    $erp->mode = StandInErp::DOWN;
    ErpComparison::run($now + 3 * 86400);
    $out['down']['again'] = $mails();
    // A later page fails: the whole run is failed, never a half report.
    $fresh(); $product(21, 'A', 10); $GLOBALS['options']['admin_email'] = 'owner@shop.test';
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => new class implements \MizzeySite\Stock\Erp\ErpAdapter {
        public function send(ErpChange $c): ErpAnswer { return ErpAnswer::sent('x'); }
        public function snapshot(string $cursor, int $pageSize): \MizzeySite\Stock\Erp\ErpSnapshot {
            return $cursor === '' ? new \MizzeySite\Stock\Erp\ErpSnapshot([['sku' => 'A', 'status' => 'OK', 'available' => 1]], 'p2') : \MizzeySite\Stock\Erp\ErpSnapshot::failed(ErpAnswer::paused('NO_ANSWER', 'timed out'));
        }
        public function health(): ErpAnswer { return ErpAnswer::sent(); }
    };
    $out['midway'] = ErpComparison::run($now);
    // A cursor that never ends (the same page again) fails instead of looping.
    $fresh(); $product(21, 'A', 10);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => new class implements \MizzeySite\Stock\Erp\ErpAdapter {
        public function send(ErpChange $c): ErpAnswer { return ErpAnswer::sent('x'); }
        public function snapshot(string $cursor, int $pageSize): \MizzeySite\Stock\Erp\ErpSnapshot { return new \MizzeySite\Stock\Erp\ErpSnapshot([['sku' => 'A', 'status' => 'OK', 'available' => 10]], 'same'); }
        public function health(): ErpAnswer { return ErpAnswer::sent(); }
    };
    $out['loop'] = ErpComparison::run($now);
    // Another comparison holds the lock, or the exchange is off: nothing runs.
    $fresh(); $product(21, 'A', 10); $erp = new StandInErp(['A' => 3]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $GLOBALS['wpdb']->lockFree = false;
    $out['locked'] = ['result' => ErpComparison::run($now), 'stored' => get_option(ErpComparison::RESULT_OPTION)];
    $GLOBALS['wpdb']->lockFree = true; $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no';
    $out['off'] = ['result' => ErpComparison::run($now), 'stored' => get_option(ErpComparison::RESULT_OPTION)];
    // Stock moves while the run reads: an item with a ledger change since the start, or a change sent since, is not a
    // difference; it is counted apart.
    $fresh(); $product(21, 'A', 10); $product(22, 'B', 5); $product(23, 'C', 7);
    $GLOBALS['wpdb']->insert('wp_mizzey_stock_moves', ['item_id' => 21, 'operation_key' => 'm1', 'state' => 'done', 'created_at' => gmdate('Y-m-d H:i:s', $now + 2)]);
    $GLOBALS['wpdb']->insert('wp_mizzey_stock_moves', ['item_id' => 23, 'operation_key' => 'm0', 'state' => 'done', 'created_at' => gmdate('Y-m-d H:i:s', $now - 60)]);
    $queued('s1', 22, -1, 'sent'); $GLOBALS['wpdb']->db->exec("UPDATE wp_mizzey_erp_outbox SET updated_at = '" . gmdate('Y-m-d H:i:s', $now + 3) . "' WHERE operation_key = 's1'");
    $erp = new StandInErp(['A' => 9, 'B' => 4, 'C' => 6]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['moving'] = ErpComparison::run($now);
    // A run past its time ends failed with a clear answer; Compare now on a larger catalogue says to wait for the night.
    $fresh(); $product(21, 'A', 10); $product(22, 'B', 5);
    $erp = new StandInErp(['A' => 10, 'B' => 5]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['deadline'] = ErpComparison::run($now, 1, 0);
    $out['deadlineMail'] = count($GLOBALS['mail']);
    $out['inTime'] = ErpComparison::run($now, 1, 60)['state'];
    $GLOBALS['filters']['mizzey_erp_comparison_seconds'] = static fn () => 0;
    $out['deadlineNow'] = ErpSettings::act('compare', time());
    // An ERP SKU listed twice is a difference; a store record read twice is compared once.
    $fresh(); $product(21, 'A', 10); $product(22, 'B', 4);
    $GLOBALS['wpdb']->db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (22, '_sku', 'B')");
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => new class implements \MizzeySite\Stock\Erp\ErpAdapter {
        public function send(ErpChange $c): ErpAnswer { return ErpAnswer::sent('x'); }
        public function snapshot(string $cursor, int $pageSize): \MizzeySite\Stock\Erp\ErpSnapshot {
            return new \MizzeySite\Stock\Erp\ErpSnapshot([['sku' => 'A', 'status' => 'OK', 'available' => 10], ['sku' => 'B', 'status' => 'OK', 'available' => 4], ['sku' => 'A', 'status' => 'OK', 'available' => 10]], null);
        }
        public function health(): ErpAnswer { return ErpAnswer::sent(); }
    };
    $out['twice'] = ErpComparison::run($now);
    // Many ERP SKUs the store does not have: counted all, the first 500 kept.
    $fresh(); $product(21, 'A', 10); $figures = ['A' => 10];
    for ($i = 1; $i <= 510; $i++) { $figures['X' . $i] = 1; }
    $erp = new StandInErp($figures);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $many = ErpComparison::run($now);
    $out['many'] = ['kept' => count($many['not_in_store']), 'count' => $many['not_in_store_count'], 'read' => $many['read'], 'first' => $many['not_in_store'][0] ?? null];
    // A failure alert that could not be sent is tried again the next failed night, then not again.
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $product(21, 'A', 10); $erp = new StandInErp(['A' => 10]); $erp->mode = StandInErp::DOWN;
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $GLOBALS['mail_fails'] = true;
    $out['untold'] = ['told' => ErpComparison::run($now)['told'] ?? null];
    $GLOBALS['mail_fails'] = false;
    $second = ErpComparison::run($now + 86400);
    $out['untold'] += ['secondTold' => $second['told'] ?? null, 'secondMails' => count($GLOBALS['mail'])];
    ErpComparison::run($now + 2 * 86400);
    $out['untold']['thirdMails'] = count($GLOBALS['mail']);
    // A staff run that fails is answered on the screen, not emailed; the next failed night still alerts.
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $product(21, 'A', 10); $erp = new StandInErp(['A' => 10]); $erp->mode = StandInErp::DOWN;
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['staffFail'] = ['act' => ErpSettings::act('compare', time())['ok'], 'mails' => count($GLOBALS['mail'])];
    ErpComparison::run($now + 86400);
    $out['staffFail']['nightMails'] = count($GLOBALS['mail']);
    break;
case 'compare-schedule':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $GLOBALS['tz'] = 'Africa/Cairo';
    $compares = static fn (): array => array_values(array_map(static fn ($a) => ['at' => $a['at'], 'group' => $a['group'], 'every' => $a['every'], 'unique' => $a['unique'] ?? false], array_filter($GLOBALS['as'], static fn ($a) => $a['hook'] === ErpComparison::HOOK)));
    $cairo = static fn (int $t): string => (new DateTimeImmutable('@' . $t))->setTimezone(new DateTimeZone('Africa/Cairo'))->format('Y-m-d H:i');
    $out['winterBefore'] = $cairo(ErpComparison::nextNight(strtotime('2026-12-21 00:30:00 UTC')));
    $out['winterAt'] = $cairo(ErpComparison::nextNight(strtotime('2026-12-21 01:00:00 UTC')));
    $out['summer'] = $cairo(ErpComparison::nextNight(strtotime('2026-07-01 00:30:00 UTC')));
    $fresh(); unset($GLOBALS['options'][ErpExchange::SWITCH_OPTION]);
    ErpExchange::register();
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    $on = $compares();
    $out['on'] = ['count' => count($on), 'unique' => $on[0]['unique'] ?? false, 'group' => $on[0]['group'] ?? '', 'every' => $on[0]['every'] ?? -1, 'local' => isset($on[0]) ? $cairo($on[0]['at']) : '', 'ahead' => isset($on[0]) ? $on[0]['at'] - time() : -1];
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    $out['twice'] = count($compares());
    update_option(ErpExchange::SWITCH_OPTION, 'no');
    $out['off'] = count($compares());
    // The run, from Action Scheduler, schedules the next night; the safety run puts back a lost one.
    update_option(ErpExchange::SWITCH_OPTION, 'yes');
    $product(21, 'A', 10); $erp = new StandInErp(['A' => 10]);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $GLOBALS['as'] = [];
    do_action(ErpComparison::HOOK);
    $after = $compares();
    $out['nightly'] = ['ran' => (get_option(ErpComparison::RESULT_OPTION)['state'] ?? ''), 'next' => count($after), 'local' => isset($after[0]) ? substr($cairo($after[0]['at']), 11) : ''];
    $GLOBALS['as'] = [];
    do_action(ErpExchange::WATCH_HOOK);
    $out['watch'] = count($compares());
    // Switched off behind the hooks' back: the nightly action does nothing and is not scheduled again.
    $GLOBALS['as'] = []; delete_option(ErpComparison::RESULT_OPTION); $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no';
    do_action(ErpComparison::HOOK);
    $out['offRun'] = ['stored' => get_option(ErpComparison::RESULT_OPTION), 'next' => count($compares())];
    break;
case 'compare-screen':
    if ($noSqlite) { $out = ['skip' => 'pdo_sqlite']; break; }
    $fresh(); $GLOBALS['options']['woocommerce_stock_email_recipient'] = 'stock@shop.test';
    $figures = [];
    for ($i = 1; $i <= 60; $i++) { $product(100 + $i, '<b>S' . $i . '</b>', 1); $figures['<b>S' . $i . '</b>'] = 2; }
    $GLOBALS['titles'][101] = 'Lamp & <u>shade</u>';
    $product(200, 'Q<i>', 1); $figures['Z<i>'] = 4; $GLOBALS['titles'][200] = 'Cup - Blue'; $GLOBALS['parents'][200] = 199;
    $erp = new StandInErp($figures);
    $GLOBALS['filters']['mizzey_erp_adapter'] = static fn () => $erp;
    $out['act'] = ErpSettings::act('compare', time());
    $render = static function (): string {
        ob_start();
        foreach (ErpSettings::settings([], 'inventory') as $field) {
            if ($field['type'] === ErpSettings::COMPARISON_TYPE) { ErpSettings::renderComparison($field); }
        }
        return (string) ob_get_clean();
    };
    $out['html'] = $render();
    $out['mail'] = $GLOBALS['mail'];
    $GLOBALS['options'][ErpExchange::SWITCH_OPTION] = 'no';
    $out['actOff'] = ErpSettings::act('compare', time())['ok'];
    $fresh(); $out['never'] = $render();
    $GLOBALS['options'][ErpComparison::RESULT_OPTION] = ['state' => 'failed', 'started' => time(), 'finished' => time(), 'answer' => 'paused NO_ANSWER <script>'];
    $out['failed'] = $render();
    break;
}
echo json_encode($out);
""".replace("REAL_STAFF_MAIL", REAL_STAFF_MAIL)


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


def driver_file() -> str:
    """The driver as a file: a command line on Windows holds 32,767 characters at most, less than the driver."""
    global _DRIVER_FILE
    if _DRIVER_FILE is None:
        handle, path = tempfile.mkstemp(suffix=".php", prefix="mizzey-erp-driver-")
        with os.fdopen(handle, "w", encoding="utf-8", newline="\n") as out:
            out.write("<?php\n" + DRIVER)
        atexit.register(os.remove, path)
        _DRIVER_FILE = path
    return _DRIVER_FILE


_DRIVER_FILE: str | None = None


def drive(scenario: str, stdin: object = None, *extra: str) -> object:
    done = subprocess.run([php(), driver_file(), str(ERP), scenario, polyfill(), *extra],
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



class FeedSetTest(unittest.TestCase):
    """FR-004, US3: a feed "set" is the ERP's figure, less the store's changes for that item still waiting to reach it."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("unsent")

    def test_us3_a_set_of_10_with_two_unsent_sales_of_one_leaves_8(self) -> None:
        self.assertEqual(8, self.got["two"])

    def test_fr004_waiting_and_parked_changes_of_that_item_count_sent_ones_and_rows_without_a_ledger_change_do_not(self) -> None:
        self.assertEqual(-1, self.got["unsent"])

    def test_fr004_the_figure_never_goes_below_zero(self) -> None:
        self.assertEqual(0, self.got["floor"])

    def test_fr004_a_queue_that_cannot_be_read_refuses_the_set_instead_of_applying_the_erps_figure_whole(self) -> None:
        self.assertEqual("unavailable", self.got["readFails"])

    def test_fr004_without_the_queue_table_the_set_is_applied_as_given(self) -> None:
        self.assertEqual(10, self.got["notInstalled"])

    def test_fr004_the_feed_route_applies_the_set_through_the_queue_under_the_items_stock_lock(self) -> None:
        route = (ROOT / "mizzey-site" / "src" / "Stock" / "StockFeedRoute.php").read_text(encoding="utf-8")
        self.assertRegex(route, r"StoreStockSource::exclusive\([^;]*ErpOutbox::feedFigure\(", "the set reads the queue inside the item's lock")


class ScreenTest(unittest.TestCase):
    """FR-006: the settings screen, its fields, the key never shown back, and its three actions."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("settings")

    def test_fr006_the_address_takes_https_only_and_keeps_the_old_one_otherwise(self) -> None:
        self.assertEqual("https://erp2.example/api", self.got["https"])
        self.assertEqual("https://erp.example/api", self.got["http"])
        self.assertEqual("https://erp.example/api", self.got["junk"])
        self.assertEqual("", self.got["empty"])
        self.assertEqual(2, self.got["urlErrors"])

    def test_fr006_fr008_the_key_is_stored_encrypted_never_saved_by_woocommerce_and_a_blank_field_keeps_it(self) -> None:
        self.assertIsNone(self.got["keySaved"])
        self.assertEqual("top-secret", self.got["keyRead"])
        self.assertIsNone(self.got["keyBlank"])
        self.assertEqual("top-secret", self.got["keyKept"])

    def test_fr007_alert_addresses_keep_valid_addresses_and_default_to_the_stock_notification_recipient(self) -> None:
        self.assertEqual("a@shop.test, b@shop.test", self.got["to"])
        self.assertEqual(1, self.got["toErrors"])
        self.assertEqual(["admin@shop.test"], self.got["toAdmin"])
        self.assertEqual(["stock@shop.test"], self.got["toStock"])
        self.assertEqual(["a@shop.test", "b@shop.test"], self.got["toSet"])

    def test_fr006_the_screen_has_the_switch_the_address_the_key_the_alert_addresses_and_the_queue(self) -> None:
        types = self.got["types"]
        self.assertEqual("checkbox", types["mizzey_erp_exchange"])
        self.assertEqual("text", types["mizzey_erp_url"])
        self.assertEqual("mizzey_erp_key", types["mizzey_erp_key_new"])
        self.assertEqual("text", types["mizzey_erp_alert_to"])
        self.assertIn("mizzey_erp_status", types.values())
        self.assertEqual(["kept"], self.got["other"])

    def test_fr006_fr008_the_rendered_screen_never_shows_the_key(self) -> None:
        got = drive("screen")
        self.assertNotIn("top-secret", got["html"])
        self.assertNotIn(got["stored"][:24], got["html"])
        self.assertRegex(got["html"], r'type="password"[^>]*value=""')

    def test_fr006_the_queue_shows_its_counts_its_parked_rows_escaped_its_pause_and_the_five_minute_watch(self) -> None:
        html = drive("screen")["html"]
        self.assertIn("&lt;b&gt;X&lt;/b&gt;", html)
        self.assertNotIn("<b>X</b>", html)
        self.assertIn("five minutes", html)
        self.assertIn("paused", html.lower())
        for do in ("test", "send", "retry"):
            self.assertIn(f"action=mizzey_erp&amp;do={do}&amp;_wpnonce=nonce-mizzey_erp_{do}", html)

    def test_fr006_items_that_keep_stock_without_a_sku_are_listed_once_as_their_source_language_record(self) -> None:
        got = drive("screen")
        self.assertEqual([11], got["withoutSku"])
        self.assertIn("Lamp &lt;i&gt;", got["html"])
        self.assertEqual(1, got["html"].count("post=11&amp;action=edit"))

    def test_fr006_queue_counts_waiting_parked_sent_today_and_the_oldest_waiting(self) -> None:
        got = drive("status")
        self.assertEqual({"waiting": 2, "parked": 1, "sent": 1, "oldest": got["oldest"]}, got["counts"])
        self.assertEqual(["<b>X</b>"], got["parked"])


class ScreenActionTest(unittest.TestCase):
    """FR-006: test the connection, send now and retry parked."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("actions")

    def test_fr006_the_test_button_calls_health(self) -> None:
        self.assertTrue(self.got["test"])
        self.assertFalse(self.got["testDown"])

    def test_fr006_send_now_ends_the_wait_and_schedules_one_run_now(self) -> None:
        send = self.got["send"]
        self.assertTrue(send["ok"])
        self.assertEqual(0, send["state"]["until"])
        self.assertEqual(3, send["state"]["failures"])
        self.assertEqual(1, len(send["sends"]))
        self.assertLessEqual(abs(send["sends"][0]), 5)

    def test_fr006_retry_parked_puts_parked_changes_back_in_the_queue_and_schedules_a_run(self) -> None:
        retry = self.got["retry"]
        self.assertTrue(retry["ok"])
        self.assertEqual(["waiting", "waiting"], retry["states"])
        self.assertEqual(1, len(retry["sends"]))

    def test_fr006_an_unknown_action_or_send_now_with_the_exchange_off_does_nothing(self) -> None:
        self.assertFalse(self.got["unknown"])
        self.assertEqual({"ok": False, "sends": []}, self.got["off"])


class AlertTest(unittest.TestCase):
    """FR-007, US2: one alert per incident, to the addresses on the screen, and one when the queue drains."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("alert")

    def test_us2_a_change_waiting_longer_than_an_hour_sends_one_alert_to_the_stock_notification_recipient(self) -> None:
        self.assertEqual(0, self.got["early"])
        self.assertEqual(1, self.got["late"])
        self.assertEqual(["stock@shop.test"], self.got["lateTo"])
        self.assertEqual(1, self.got["again"])

    def test_fr007_parked_changes_send_one_alert_not_one_per_row(self) -> None:
        self.assertEqual(2, self.got["parked"])
        self.assertEqual(2, self.got["parkedAgain"])

    def test_us2_one_more_alert_when_the_queue_drains_and_a_new_incident_alerts_again(self) -> None:
        self.assertEqual(3, self.got["drained"])
        self.assertEqual(3, self.got["drainedAgain"])
        self.assertEqual(4, self.got["second"])
        self.assertEqual(3, len(set(self.got["subjects"][:3])), self.got["subjects"])

    def test_fr007_two_incidents_opening_together_send_one_alert(self) -> None:
        self.assertEqual(1, self.got["both"])

    def test_fr007_an_alert_that_could_not_be_sent_is_tried_again_at_the_next_check(self) -> None:
        self.assertEqual(2, self.got["retried"])

    def test_fr007_the_five_minute_watch_checks_the_alert(self) -> None:
        self.assertEqual(1, self.got["watch"])


class AddressKeyTest(unittest.TestCase):
    """FR-006, FR-008: the key never leaves for a server staff did not give it to."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("address")

    def test_fr008_a_new_path_on_the_same_server_keeps_the_key(self) -> None:
        self.assertEqual("https://erp.example/v2", self.got["samePath"])
        self.assertEqual("old-key", self.got["sameKept"])

    def test_fr008_another_server_without_the_key_typed_again_is_refused_and_the_key_kept(self) -> None:
        self.assertEqual("https://erp.example/api", self.got["otherHost"])
        self.assertEqual("https://erp.example/api", self.got["otherPort"])
        self.assertEqual(2, self.got["otherErrors"])
        self.assertEqual("old-key", self.got["otherKept"])

    def test_fr008_another_server_with_the_key_typed_deletes_the_old_key_and_stores_the_typed_one(self) -> None:
        self.assertEqual("https://collect.example/api", self.got["typed"])
        self.assertEqual("", self.got["typedOld"])
        self.assertEqual("typed-key", self.got["typedNew"])

    def test_fr008_clearing_the_address_is_allowed_and_a_new_one_after_it_needs_the_key_again(self) -> None:
        self.assertEqual("", self.got["cleared"])
        self.assertEqual("", self.got["fromEmpty"])
        self.assertEqual(1, self.got["fromEmptyErrors"])

    def test_fr006_without_the_wp_config_key_the_address_is_the_saved_one_and_can_be_edited(self) -> None:
        self.assertEqual("", self.got["url"])
        self.assertEqual("", self.got["disabled"])

    def test_fr008_with_the_key_in_wp_config_the_address_comes_from_mizzey_erp_url_and_the_field_is_locked(self) -> None:
        got = drive("address-constant", None, "url")
        self.assertEqual("https://erp.config/api", got["url"])
        self.assertIsNone(got["saved"])
        self.assertEqual("disabled", got["disabled"])
        self.assertEqual("https://erp.config/api", got["shown"])

    def test_fr008_with_the_key_in_wp_config_and_no_mizzey_erp_url_the_saved_address_stays_and_cannot_be_changed(self) -> None:
        got = drive("address-constant")
        self.assertEqual("https://erp.example/api", got["url"])
        self.assertIsNone(got["saved"])
        self.assertEqual("disabled", got["disabled"])


class DiscardTest(unittest.TestCase):
    """FR-006, FR-004: staff discard a parked change; it is never sent and no longer offsets a feed set."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("discard")

    def test_fr006_only_a_parked_change_can_be_discarded_and_only_once(self) -> None:
        self.assertFalse(self.got["waitingRow"])
        self.assertFalse(self.got["missing"])
        self.assertTrue(self.got["discard"])
        self.assertFalse(self.got["again"])

    def test_fr006_a_discarded_sale_takes_its_queued_restorations_with_it_and_none_is_due(self) -> None:
        self.assertEqual({"w1": "waiting", "p1": "discarded", "r1": "discarded", "r2": "discarded"}, self.got["states"])
        self.assertEqual(["w1"], self.got["due"])
        self.assertEqual(0, self.got["parkedCount"])

    def test_fr004_a_discarded_change_no_longer_offsets_a_set(self) -> None:
        self.assertEqual(1, self.got["before"])
        self.assertEqual(-1, self.got["after"])

    def test_fr006_the_discard_is_logged_with_the_user_and_the_changes_key(self) -> None:
        self.assertTrue(any("p1" in line and "discarded" in line and "user 7" in line for line in self.got["logs"]), self.got["logs"])

    def test_fr006_each_parked_row_has_its_own_discard_link_with_its_own_nonce(self) -> None:
        row = self.got["p2"]
        self.assertIn(f"action=mizzey_erp&amp;do=discard&amp;row={row}&amp;_wpnonce=nonce-mizzey_erp_discard_{row}", self.got["html"])
        self.assertIn("Discard (never sent)", self.got["html"])

    def test_fr004_with_the_exchange_off_nothing_is_unsent_and_a_set_is_applied_as_given(self) -> None:
        self.assertEqual(0, self.got["off"])
        self.assertEqual(10, self.got["offFigure"])

    def test_fr006_a_restoration_of_a_discarded_sale_is_held_never_sent(self) -> None:
        held = self.got["held"]
        self.assertEqual("parked", held["state"])
        self.assertIn("HELD", held["answer"])
        self.assertEqual(0, held["received"])


class AlertCloseTest(unittest.TestCase):
    """FR-007: the late incident closes once changes flow again, not only when the queue is empty."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("alert-close")

    def test_fr007_not_paused_and_the_oldest_waiting_younger_than_the_watch_closes_the_late_incident(self) -> None:
        self.assertEqual({"open": {"late": False, "parked": False}, "news": ["drained"]}, self.got["flowing"])

    def test_fr007_a_paused_queue_or_an_old_waiting_change_keeps_it_open(self) -> None:
        self.assertEqual({"open": {"late": True, "parked": False}, "news": []}, self.got["paused"])
        self.assertEqual({"open": {"late": True, "parked": False}, "news": []}, self.got["stuck"])

    def test_fr007_the_closing_alert_says_changes_still_wait_when_some_do(self) -> None:
        self.assertEqual(2, self.got["mails"])
        self.assertNotIn("Nothing is waiting", self.got["body"])
        self.assertIn("1", self.got["body"])


class ReviewFixTest(unittest.TestCase):
    """FR-006, FR-007: the alert falls back to the site address, the log hides an address's query, retry says when it fails, the no-SKU list."""

    def test_fr007_an_empty_stock_notification_recipient_falls_back_to_the_site_address(self) -> None:
        self.assertEqual(["admin@shop.test"], drive("settings")["toEmpty"])

    def test_fr006_a_changed_address_is_logged_without_its_query(self) -> None:
        logs = drive("settings")["changedLog"]
        self.assertEqual(2, len(logs), logs)
        for line in logs:
            self.assertIn("https://erp2.example/api", line)
            self.assertNotIn("token", line)
            self.assertNotIn("part", line)

    def test_fr006_retry_parked_reports_a_failed_update(self) -> None:
        self.assertFalse(drive("actions")["retryFails"])

    def test_fr006_items_without_a_sku_are_source_language_records_that_take_stock_from_the_store(self) -> None:
        got = drive("no-sku")
        self.assertEqual([35], got["one"])
        self.assertEqual([35, 37], got["all"])


class ComparisonTest(unittest.TestCase):
    """US4, FR-005, AC-3: the nightly comparison reads the ERP's figures page by page and reports, never changes a figure."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("compare")

    def test_ac3_the_stand_in_with_two_differences_reports_exactly_those_two(self) -> None:
        stored = self.got["ac"]["stored"]
        self.assertEqual("done", stored["state"])
        self.assertEqual(2, stored["difference_count"])
        self.assertEqual([
            {"sku": "C", "item": 23, "name": "Lamp", "store": 5, "erp": 7, "waiting": 0, "twice": False},
            {"sku": "D", "item": 24, "name": "Shirt - Red", "store": 3, "erp": 1, "waiting": -1, "twice": False},
        ], stored["differences"])

    def test_ac3_the_comparison_changes_nothing_in_the_store_the_queue_or_the_erp(self) -> None:
        ac = self.got["ac"]
        self.assertEqual(ac["before"], ac["after"])
        self.assertEqual([], ac["received"])

    def test_us4_a_waiting_change_is_taken_off_the_store_figure_before_comparing(self) -> None:
        skus = [d["sku"] for d in self.got["ac"]["stored"]["differences"]]
        self.assertNotIn("B", skus)
        self.assertNotIn("A", skus)

    def test_us4_skus_each_side_does_not_know_are_listed_apart(self) -> None:
        stored = self.got["ac"]["stored"]
        self.assertEqual([{"sku": "E", "item": 25, "name": ""}], stored["not_in_erp"])
        self.assertEqual(1, stored["not_in_erp_count"])
        self.assertEqual(["Z"], stored["not_in_store"])
        self.assertEqual(1, stored["not_in_store_count"])

    def test_us4_only_store_source_items_that_track_stock_are_compared(self) -> None:
        stored = self.got["ac"]["stored"]
        self.assertEqual(5, stored["compared"])
        self.assertEqual(7, stored["read"])

    def test_fr005_the_snapshot_is_read_page_by_page_with_the_cursor(self) -> None:
        self.assertEqual(4, self.got["ac"]["stored"]["pages"])

    def test_fr005_differences_send_one_email_to_the_alert_recipients(self) -> None:
        mail = self.got["ac"]["mail"]
        self.assertEqual(1, len(mail))
        self.assertEqual(["stock@shop.test"], mail[0]["to"])
        self.assertIn("C", mail[0]["body"])
        self.assertIn("2", mail[0]["subject"])

    def test_fr005_a_comparison_without_differences_is_stored_and_emails_nobody(self) -> None:
        self.assertEqual("done", self.got["clean"]["result"]["state"])
        self.assertEqual(0, self.got["clean"]["result"]["difference_count"])
        self.assertEqual(0, self.got["clean"]["mail"])

    def test_fr005_a_failed_snapshot_is_reported_failed_with_one_alert(self) -> None:
        down = self.got["down"]
        self.assertEqual("failed", down["stored"]["state"])
        self.assertIn("NO_ANSWER", down["stored"]["answer"])
        self.assertEqual(1, down["mail"])
        self.assertEqual(1, down["secondNight"])
        self.assertEqual("done", down["back"])
        self.assertEqual(2, down["backMail"])
        self.assertEqual(3, down["again"])

    def test_fr005_a_page_that_fails_midway_fails_the_whole_run(self) -> None:
        self.assertEqual("failed", self.got["midway"]["state"])
        self.assertNotIn("differences", self.got["midway"])

    def test_fr005_a_cursor_that_repeats_fails_instead_of_looping(self) -> None:
        self.assertEqual("failed", self.got["loop"]["state"])

    def test_us4_the_email_names_each_product_with_its_sku(self) -> None:
        body = self.got["ac"]["mail"][0]["body"]
        self.assertIn("Lamp | C", body)
        self.assertIn("Shirt - Red | D", body)
        self.assertNotIn("<i>", body + self.got["ac"]["mail"][0]["html"])

    def test_fr005_stock_that_moves_during_the_run_is_not_a_difference_and_is_counted_apart(self) -> None:
        moving = self.got["moving"]
        self.assertEqual("done", moving["state"])
        self.assertEqual(["C"], [d["sku"] for d in moving["differences"]])
        self.assertEqual(2, moving["changed"])
        self.assertEqual(3, moving["compared"])

    def test_fr005_a_run_past_its_time_fails_with_a_clear_answer(self) -> None:
        self.assertEqual("failed", self.got["deadline"]["state"])
        self.assertIn("seconds", self.got["deadline"]["answer"])
        self.assertEqual("done", self.got["inTime"])

    def test_fr005_compare_now_past_its_time_says_to_wait_for_the_nightly_run(self) -> None:
        act = self.got["deadlineNow"]
        self.assertFalse(act["ok"])
        self.assertIn("nightly", act["message"])

    def test_us4_an_erp_sku_listed_twice_is_a_difference_and_a_store_record_read_twice_is_compared_once(self) -> None:
        twice = self.got["twice"]
        self.assertEqual(2, twice["compared"])
        self.assertEqual([("A", True)], [(d["sku"], d["twice"]) for d in twice["differences"]])

    def test_us4_erp_skus_the_store_does_not_have_are_all_counted_and_the_first_500_kept(self) -> None:
        self.assertEqual({"kept": 500, "count": 510, "read": 511, "first": "X1"}, self.got["many"])

    def test_fr005_a_failure_alert_that_could_not_be_sent_is_tried_again_the_next_night(self) -> None:
        untold = self.got["untold"]
        self.assertIs(False, untold["told"])
        self.assertIs(True, untold["secondTold"])
        self.assertEqual(2, untold["secondMails"])
        self.assertEqual(2, untold["thirdMails"])

    def test_fr005_a_staff_run_that_fails_is_answered_on_the_screen_and_the_night_still_alerts(self) -> None:
        self.assertEqual({"act": False, "mails": 0, "nightMails": 1}, self.got["staffFail"])

    def test_fr005_nothing_runs_while_another_comparison_holds_the_lock_or_the_exchange_is_off(self) -> None:
        self.assertIsNone(self.got["locked"]["result"])
        self.assertFalse(self.got["locked"]["stored"])
        self.assertIsNone(self.got["off"]["result"])
        self.assertFalse(self.got["off"]["stored"])


class ComparisonScheduleTest(unittest.TestCase):
    """FR-005: the comparison runs at 03:00 Cairo time, only while the exchange switch is on."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("compare-schedule")

    def test_fr005_the_next_night_is_at_three_in_the_morning_cairo_time_in_winter_and_summer(self) -> None:
        self.assertEqual("2026-12-21 03:00", self.got["winterBefore"])
        self.assertEqual("2026-12-22 03:00", self.got["winterAt"])
        self.assertEqual("2026-07-02 03:00", self.got["summer"])

    def test_fr005_switching_on_schedules_one_comparison_in_the_erp_group(self) -> None:
        on = self.got["on"]
        self.assertEqual(1, on["count"])
        self.assertEqual("mizzey-erp", on["group"])
        self.assertIs(True, on["unique"])
        self.assertEqual(0, on["every"])
        self.assertTrue(on["local"].endswith("03:00"), on["local"])
        self.assertTrue(0 < on["ahead"] <= 86400, on["ahead"])
        self.assertEqual(1, self.got["twice"])

    def test_fr005_switching_off_removes_it(self) -> None:
        self.assertEqual(0, self.got["off"])

    def test_fr005_a_run_schedules_the_next_night_and_the_safety_run_restores_a_lost_one(self) -> None:
        self.assertEqual({"ran": "done", "next": 1, "local": "03:00"}, self.got["nightly"])
        self.assertEqual(1, self.got["watch"])

    def test_fr005_with_the_switch_off_the_nightly_action_does_nothing(self) -> None:
        self.assertEqual({"stored": False, "next": 0}, self.got["offRun"])


class ComparisonScreenTest(unittest.TestCase):
    """FR-005, FR-006: the last comparison on the settings screen, and running it now."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.got = drive("compare-screen")

    def test_fr005_staff_can_run_the_comparison_now(self) -> None:
        self.assertTrue(self.got["act"]["ok"], self.got["act"])
        self.assertIn("60", self.got["act"]["message"])
        self.assertFalse(self.got["actOff"])

    def test_fr005_the_screen_shows_the_last_comparison_capped_with_the_rest_counted(self) -> None:
        html = self.got["html"]
        self.assertIn("Last comparison", html)
        self.assertEqual(60, html.count("&lt;b&gt;S"), "every difference is on the screen")
        before, _, inside = html.partition("<details>")
        self.assertEqual(50, before.count("&lt;b&gt;S"))
        self.assertEqual(10, inside.split("</details>")[0].count("&lt;b&gt;S"))
        self.assertIn("10 more", html)
        self.assertIn("Q&lt;i&gt;", html)
        self.assertIn("Z&lt;i&gt;", html)
        self.assertNotIn("<b>S", html)
        self.assertNotIn("<i>", html)

    def test_fr005_the_screen_offers_compare_now_behind_a_nonce(self) -> None:
        self.assertIn("nonce-mizzey_erp_compare", self.got["html"])
        self.assertIn("Compare now", self.got["html"])

    def test_fr005_a_screen_that_never_compared_says_so_and_a_failed_one_shows_its_answer_escaped(self) -> None:
        self.assertIn("No comparison yet", self.got["never"])
        self.assertIn("failed", self.got["failed"].lower())
        self.assertIn("&lt;script&gt;", self.got["failed"])
        self.assertNotIn("<script>", self.got["failed"])

    def test_fr005_one_email_for_sixty_differences(self) -> None:
        self.assertEqual(1, len(self.got["mail"]))
        body = self.got["mail"][0]["body"]
        self.assertEqual(20, body.count("Store: 1 | ERP: 2"))
        self.assertIn("and 40 more", body)

    def test_fr005_every_difference_is_stored(self) -> None:
        self.assertIn("60", self.got["act"]["message"])

    def test_us4_the_screen_names_each_product_with_an_edit_link(self) -> None:
        html = self.got["html"]
        self.assertIn("Lamp &amp; shade", html)
        self.assertNotIn("<u>", html)
        self.assertIn("post.php?post=101&amp;action=edit", html)
        self.assertIn("Cup - Blue", html)
        self.assertIn("post.php?post=199&amp;action=edit", html)


if __name__ == "__main__":
    unittest.main()
