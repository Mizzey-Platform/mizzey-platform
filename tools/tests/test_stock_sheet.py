"""The stock sheet of specs/093-own-stock-sheet-and-returns, slices 1 and 2: a file read safely, each row told apart,
and a checked sheet applied once, continued and undone.

The PHP classes run under the command line with the few WordPress functions they call stood in for, so these are the
rules themselves: the number in a cell (FR-004, edge cases), the header, the limits on an uploaded file (FR-004), the
files the store writes (FR-002), when counting started (FR-005), the kinds of row (FR-006, FR-010) and the permission
(FR-026). For slice 2 the real sheet and stock classes run over an in-memory SQLite database with products stood in for:
the count against sales (FR-010), once per key (FR-008, FR-011), Undo (FR-013) and what is kept (FR-014). What the
screen does on a running store, and what MySQL's own locks do, is t197's.
"""

from __future__ import annotations

import io
import json
import os
import shutil
import subprocess
import tempfile
import unittest
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
PHP = shutil.which("php")

RUN = r"""<?php
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('MB_IN_BYTES', 1048576);
$GLOBALS['caps'] = [];
$GLOBALS['options'] = [];
$GLOBALS['roles'] = ['administrator' => [], 'shop_manager' => [], 'editor' => []];
$GLOBALS['nonces'] = [];
final class Halt extends \Exception {}
final class Role {
    public function __construct(private string $name) {}
    public function add_cap(string $cap): void { $GLOBALS['roles'][$this->name][$cap] = true; }
}
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return $text; }
function add_action(...$a): void {}
function add_filter(...$a): void {}
function get_role(string $name): ?Role { return isset($GLOBALS['roles'][$name]) ? new Role($name) : null; }
function get_option(string $name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function wp_load_alloptions(): array { return $GLOBALS['options']; }
function wp_set_option_autoload(string $name, bool $on): void {}
function update_option(string $name, $value, $autoload = null): void { $GLOBALS['options'][$name] = $value; }
function current_user_can(string $cap): bool { return in_array($cap, $GLOBALS['caps'], true); }
function check_admin_referer(string $action): int { $GLOBALS['nonces'][] = $action; if (! empty($GLOBALS['stale'])) { throw new Halt('nonce'); } return 1; }
function wp_die($text, $title = '', $args = []): void { throw new Halt((string) ($args['response'] ?? 500)); }
$site = $argv[1];
require $site . '/src/Catalogue/Import/Workbook.php';
require $site . '/src/Stock/StockMode.php';
require $site . '/src/Roles/StockSheetCapability.php';
require $site . '/src/Stock/Sheet/SheetFile.php';
require $site . '/src/Stock/Sheet/SheetItems.php';
require $site . '/src/Stock/Sheet/SheetRows.php';
require $site . '/src/Stock/Sheet/SheetApply.php';
require $site . '/src/Stock/Sheet/StockSheetScreen.php';
use MizzeySite\Catalogue\Import\Workbook;
use MizzeySite\Roles\StockSheetCapability;
use MizzeySite\Stock\Sheet\SheetFile;
use MizzeySite\Stock\Sheet\SheetItems;
use MizzeySite\Stock\Sheet\SheetRows;
use MizzeySite\Stock\Sheet\StockSheetScreen;
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $case) {
    switch ($case['do']) {
        case 'number':
            $out[] = SheetFile::number($case['cell']);
            break;
        case 'read':
            try {
                $out[] = ['rows' => SheetFile::read($case['path'], $case['name'])];
            } catch (\DomainException $e) {
                $out[] = ['refused' => $e->getMessage()];
            }
            break;
        case 'csv':
            $out[] = SheetFile::csv($case['header'], $case['rows']);
            break;
        case 'workbook':
            file_put_contents($case['path'], SheetFile::workbook($case['header'], $case['rows']));
            $out[] = Workbook::read($case['path']);
            break;
        case 'started':
            $out[] = SheetRows::countStarted($case['typed'], new \DateTimeZone('Africa/Cairo'), $case['now']);
            break;
        case 'place':
            $out[] = SheetItems::place($case['item']);
            break;
        case 'kind':
            $out[] = SheetRows::judge($case['count'], $case['repeated'], $case['matches'], $case['item'], $case['moved'], $case['staff']);
            break;
        case 'grant':
            foreach ($case['removed'] as $role) {
                unset($GLOBALS['roles'][$role]['mizzey_stock_sheet']);
            }
            StockSheetCapability::grant();
            $out[] = $GLOBALS['roles'];
            break;
        case 'request':
            $GLOBALS['caps'] = $case['caps'];
            $GLOBALS['nonces'] = [];
            $GLOBALS['stale'] = $case['stale'] ?? false;
            try {
                StockSheetScreen::{$case['handler']}(...$case['args']);
                $out[] = 'answered';
            } catch (Halt $e) {
                $out[] = [$e->getMessage(), $GLOBALS['nonces']];
            }
            break;
    }
}
echo json_encode($out);
"""

# The apply and its undo: the real classes over SQLite. `$GLOBALS['on']` runs a piece of work the first time a query
# holds a text, which is how a sale, a staff change or a crash is put at an exact moment.
APPLY = r"""<?php
declare(strict_types=1);
namespace {
define('ABSPATH', __DIR__ . '/');
define('MB_IN_BYTES', 1048576);
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');
@mkdir(ABSPATH . 'wp-admin/includes', 0777, true);
file_put_contents(ABSPATH . 'wp-admin/includes/upgrade.php', '<?php');
$GLOBALS['options'] = ['mizzey_stock_moves_schema' => '3', 'mizzey_stock_default_source' => 'store'];
$GLOBALS['clock'] = null;
$GLOBALS['queued'] = [];
function __($text, $domain = '') { return $text; }
function get_option(string $name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option(string $name, $value, $autoload = null): void { $GLOBALS['options'][$name] = $value; }
function wp_cache_delete(...$a): void {}
function _prime_post_caches(...$a): void {}
function apply_filters(string $hook, $value, ...$a) { return $value; }
/** The two alerts are kept as [hook, item, locks held, figure stored]; what $GLOBALS['hooks'] lists for a hook runs. */
function do_action(string $hook, ...$a): void {
    if (in_array($hook, ['woocommerce_low_stock', 'woocommerce_no_stock'], true)) {
        $GLOBALS['raised'][] = [$hook, $a[0]->get_id(), array_sum($GLOBALS['wpdb']->locks), (int) meta($a[0]->get_id(), '_stock')];
    }
    foreach ($GLOBALS['hooks'][$hook] ?? [] as $work) { $work(...$a); }
}
/** WooCommerce's order: the item's own amount, a variation's product's, the store's. */
function wc_get_low_stock_amount(WC_Product $product): int {
    $own = $product->get_low_stock_amount();
    if ($own === '' && isset($GLOBALS['child_of'][$product->get_id()])) { $own = wc_get_product($GLOBALS['child_of'][$product->get_id()])->get_low_stock_amount(); }
    return $own === '' ? (int) get_option('woocommerce_notify_low_stock_amount', 2) : $own;
}
function sanitize_text_field($s): string { return trim(strip_tags((string) $s)); }
function current_time(string $type, $gmt = 0): string { return gmdate('Y-m-d H:i:s'); }
function absint($n): int { return abs((int) $n); }
function wp_get_post_parent_id(int $id): int { return 0; }
function get_post_type(int $id): string { return 'product'; }
function get_children(array $a): array { return []; }
function delete_transient(string $name): void {}
function meta(int $id, string $key): string { return (string) $GLOBALS['wpdb']->db->query("SELECT meta_value FROM wp_postmeta WHERE post_id = $id AND meta_key = '$key'")->fetchColumn(); }
function get_post_meta(int $id, string $key, bool $single = false): string { return meta($id, $key); }
function put(int $id, string $key, string $value): void { $db = $GLOBALS['wpdb']->db; $db->exec("DELETE FROM wp_postmeta WHERE post_id = $id AND meta_key = '$key'"); $db->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ($id, '$key', '$value')"); }
function dbDelta(string $sql): void {
    $sql = str_replace('bigint(20) unsigned NOT NULL AUTO_INCREMENT', 'INTEGER PRIMARY KEY AUTOINCREMENT', preg_replace('/,\s*PRIMARY KEY\s+\(id\)/', '', $sql));
    $sql = str_replace('(20) unsigned', '', $sql);
    $sql = preg_replace('/,\s*(UNIQUE )?KEY \w+ \([^)]*\)/', '', $sql);
    preg_match('/CREATE TABLE (\w+)/', $sql, $table);
    $there = $GLOBALS['wpdb']->get_col('SHOW COLUMNS FROM ' . $table[1]);
    if ($there === []) { sql($sql); return; }
    // A table that is there gets the columns it lacks, unless the case says that the server refuses them.
    preg_match_all('/^  (\w+) (.+?),?$/m', $sql, $lines, PREG_SET_ORDER);
    foreach (empty($GLOBALS['no_alter']) ? $lines : [] as [, $name, $type]) {
        if (! in_array($name, $there, true)) { sql("ALTER TABLE {$table[1]} ADD COLUMN $name $type"); }
    }
}
class WC_Product {
    private string $manage;
    private string $low;
    public function __construct(protected int $id) { $this->manage = meta($id, '_manage_stock'); $this->low = meta($id, '_low_stock_amount'); }
    public function get_low_stock_amount() { return $this->low === '' ? '' : (int) $this->low; }
    public function set_low_stock_amount($amount): void { $this->low = $amount === '' ? '' : (string) absint($amount); }
    public function get_id(): int { return $this->id; }
    public function get_manage_stock() { return $this->manage === 'yes'; }
    public function set_manage_stock(bool $on): void { $this->manage = $on ? 'yes' : 'no'; }
    /** As WooCommerce saves: a product that is not counted loses its low stock amount before the hook runs. */
    public function save(): void {
        if (! $this->get_manage_stock()) { $this->low = ''; }
        do_action('woocommerce_before_product_object_save', $this);
        put($this->id, '_manage_stock', $this->manage);
        put($this->id, '_low_stock_amount', $this->low);
    }
    public function get_name(): string { return 'Item ' . $this->id; }
    public function get_stock_quantity(): int { return (int) meta($this->id, '_stock'); }
    public function get_backorders(): string { return 'no'; }
    public function is_type(string $type): bool { return $type === 'simple'; }
}
class WC_Product_Variation extends WC_Product {
    public function get_manage_stock() { return $GLOBALS['parents'][$this->id] ?? 0 ? 'parent' : parent::get_manage_stock(); }
    public function get_stock_managed_by_id(): int { return $GLOBALS['parents'][$this->id]; }
}
function wc_get_product(int $id) {
    $at = $GLOBALS['wpdb']->db->query("SELECT post_type FROM wp_posts WHERE ID = $id")->fetchColumn();
    return $at === false ? false : ($at === 'product_variation' ? new WC_Product_Variation($id) : new WC_Product($id));
}
function wc_update_product_stock(WC_Product $product, int $to, string $how): void {
    $id = $product->get_id();
    $GLOBALS['held_at_write'][] = $GLOBALS['wpdb']->locks['mz_wp_stock_' . $id] ?? 0;
    put($id, '_stock', (string) $to);
    $status = $to > (int) get_option('woocommerce_notify_no_stock_amount', 0) ? 'instock' : 'outofstock';
    put($id, '_stock_status', $status);
    $GLOBALS['wpdb']->db->exec("UPDATE wp_wc_product_meta_lookup SET stock_quantity = $to, stock_status = '" . $status . "' WHERE product_id = $id");
}
/** An order with its reservation record: item => [pieces, state]. */
class WC_Order {
    public array $record = [];
    public function __construct(public string $status, array $lines) {
        foreach ($lines as $item => [$pieces, $state]) { $this->record[$item] = ['record' => $item, 'qty' => $pieces, 'gen' => 1, 'state' => $state]; }
    }
}
/** The orders of $GLOBALS['orders'] in the statuses asked for; how many were loaded whole is kept. */
function wc_get_orders(array $asked): array {
    $found = array_filter($GLOBALS['orders'] ?? [], static fn (WC_Order $o, int $id): bool => in_array($o->status, $asked['status'], true)
        && in_array($id, $asked['post__in'] ?? [$id], true)
        && array_filter($asked['meta_query'] ?? [], static fn (array $m): bool => ! str_contains(serialize($o->record), $m['value'])) === [], ARRAY_FILTER_USE_BOTH);
    if (($asked['return'] ?? '') === 'ids') { return array_keys($found); }
    $GLOBALS['loaded'] = ($GLOBALS['loaded'] ?? 0) + count($found);
    return array_values($found);
}
final class Crash extends \Error {}
final class Db {
    public string $prefix = 'wp_';
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public string $terms = 'wp_terms';
    public string $term_taxonomy = 'wp_term_taxonomy';
    public string $term_relationships = 'wp_term_relationships';
    public string $last_error = '';
    public int $insert_id = 0;
    public array $locks = [];
    public array $busy = [];
    public \PDO $db;
    public function __construct() {
        $this->db = new \PDO('sqlite::memory:');
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_SILENT);
        $this->db->sqliteCreateFunction('CONCAT', static fn (...$parts): string => implode('', $parts));
        foreach (['wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_parent INT DEFAULT 0)',
            'wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INT, meta_key TEXT, meta_value TEXT)',
            'wp_terms (term_id INT, slug TEXT)', 'wp_term_taxonomy (term_taxonomy_id INT, term_id INT, taxonomy TEXT)', 'wp_term_relationships (object_id INT, term_taxonomy_id INT)',
            'wp_wc_product_meta_lookup (product_id INT, sku TEXT, virtual INT DEFAULT 0, stock_quantity INT, stock_status TEXT)',
            'wp_mizzey_stock_moves (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INT, operation_key TEXT UNIQUE, delta INT, level_after INT, origin TEXT, reason TEXT, user_id INT, state TEXT, created_at TEXT)'] as $table) {
            $this->db->exec('CREATE TABLE ' . $table);
        }
    }
    public function get_charset_collate(): string { return ''; }
    public function esc_like(string $s): string { return $s; }
    public function prepare(string $sql, ...$args): string {
        $args = isset($args[0]) && is_array($args[0]) ? $args[0] : $args;
        return vsprintf(str_replace('%s', "'%s'", $sql), array_map(static fn ($v) => is_string($v) ? str_replace("'", "''", $v) : $v, $args));
    }
    private function run(string $sql) {
        // MySQL's way to change many rows in one statement, as SQLite has it.
        if (preg_match('/^INSERT INTO (\w+) \(id, ([^)]+)\) VALUES (.+) ON DUPLICATE KEY UPDATE /s', $sql, $m)) {
            $set = array_map(static fn (string $name, int $at): string => $name . ' = v.column' . ($at + 2), explode(', ', $m[2]), array_keys(explode(', ', $m[2])));
            $sql = "UPDATE {$m[1]} SET " . implode(', ', $set) . " FROM (VALUES {$m[3]}) AS v WHERE {$m[1]}.id = v.column1";
        }
        foreach ($GLOBALS['on'] ?? [] as $text => $work) {
            if (str_contains($sql, $text)) { unset($GLOBALS['on'][$text]); $work($sql); }
        }
        $this->last_error = '';
        $done = $this->db->query($sql === 'START TRANSACTION' ? 'BEGIN' : $sql);
        if ($done === false) { $this->last_error = implode(' ', $this->db->errorInfo()); }
        return $done;
    }
    public function get_var(string $sql): ?string {
        if (preg_match("/SELECT GET_LOCK\('([^']+)'/", $sql, $m)) {
            foreach ($GLOBALS['on'] ?? [] as $text => $work) {
                if ($text === 'lock ' . $m[1]) { unset($GLOBALS['on'][$text]); $work($sql); }
            }
            if (isset($this->busy[$m[1]])) { return '0'; }
            $this->locks[$m[1]] = ($this->locks[$m[1]] ?? 0) + 1;
            return '1';
        }
        if (preg_match("/SELECT RELEASE_LOCK\('([^']+)'/", $sql, $m)) { ($GLOBALS['on_release'][$m[1]] ?? static fn () => null)(); $this->locks[$m[1]]--; return '1'; }
        if (preg_match("/SHOW TABLES LIKE '([^']+)'/", $sql, $m)) { return $m[1]; }
        $done = $this->run($sql);
        $value = $done === false ? false : $done->fetchColumn();
        return $value === false || $value === null ? null : (string) $value;
    }
    public function get_col(string $sql): array { $sql = preg_replace('/^SHOW COLUMNS FROM (\w+)$/', "SELECT name FROM pragma_table_info('$1')", $sql); $done = $this->run($sql); return $done === false ? [] : $done->fetchAll(\PDO::FETCH_COLUMN, 0); }
    public function get_results(string $sql, string $as = OBJECT): ?array { $done = $this->run($sql); return $done === false ? null : $done->fetchAll($as === ARRAY_A ? \PDO::FETCH_ASSOC : \PDO::FETCH_OBJ); }
    public function get_row(string $sql, string $as = OBJECT) { return $this->get_results($sql, $as)[0] ?? null; }
    public function query(string $sql) { $done = $this->run($sql); return $done === false ? false : $done->rowCount(); }
    private function values(array $row): string { return implode(', ', array_map(fn ($v): string => $v === null ? 'NULL' : (is_int($v) ? (string) $v : $this->db->quote((string) $v)), $row)); }
    public function insert(string $table, array $row, $f = null) {
        $done = $this->run("INSERT INTO $table (" . implode(', ', array_keys($row)) . ') VALUES (' . $this->values($row) . ')');
        $this->insert_id = (int) $this->db->lastInsertId();
        return $done === false ? false : 1;
    }
    private function pairs(array $row, string $glue): string { return implode($glue, array_map(fn ($k): string => $k . ' = ' . $this->values([$row[$k]]), array_keys($row))); }
    public function update(string $table, array $set, array $where, $f = null, $w = null) { return $this->query("UPDATE $table SET " . $this->pairs($set, ', ') . ' WHERE ' . $this->pairs($where, ' AND ')); }
    public function delete(string $table, array $where, $f = null) { return $this->query("DELETE FROM $table WHERE " . $this->pairs($where, ' AND ')); }
}
}
namespace MizzeySite\Stock {
    final class StockIdentity { public static function resolve(int $id): ?StockItem { return \wc_get_product($id) ? new StockItem($id, 'product', 'S' . $id) : null; } }
    final class StockWriteGuard { public const FIGURE = 'f_'; public static function projection(callable $work) { return $work(); } public static function forgetFigures(): void {} }
    final class StockGateway { public const LOG_SOURCE = 'x'; }
}
namespace MizzeySite\Catalogue\Import {
    final class SkuIndex { public static function build(array $s): self { return new self(); } public function key(string $s): string { return strtolower($s); } }
}
namespace MizzeySite\Checkout {
    final class OrderStock { public const RECORD = '_mizzey_stock_reservation'; public static function record(\WC_Order $order): array { return $order->record; } }
}
namespace MizzeySite\Stock\Erp {
    final class ErpOutbox { public static function record($holder, string $origin, string $key, int $delta, string $note, int $user): int { $GLOBALS['queued'][] = [$key, $delta]; return 0; } public static function withdraw(int $id): void {} }
    final class ErpExchange { public static function nudge(): void {} }
}
namespace MizzeySite\Stock\Sheet {
    function microtime(bool $float = false): float { $GLOBALS['clock'] = ($GLOBALS['clock'] ?? 0.0) + ($GLOBALS['tick'] ?? 0.0); return $GLOBALS['clock']; }
}
namespace {
$site = $argv[1];
foreach (['StockItem', 'StockSource', 'StockSourceUnavailable', 'StockSourceRefused', 'StockMode', 'StoreStockSource', 'StockAlerts', 'Sheet/SheetFile', 'Sheet/SheetItems', 'Sheet/SheetRows', 'Sheet/SheetApply'] as $class) {
    require $site . '/src/Stock/' . $class . '.php';
}
use MizzeySite\Stock\Sheet\SheetApply;
use MizzeySite\Stock\Sheet\SheetRows;
use MizzeySite\Stock\StockItem;
use MizzeySite\Stock\StoreStockSource;
/** A new shop with these figures (null: own stock, no figure yet), by item. */
function shop(array $figures): void {
    $GLOBALS['wpdb'] = new Db();
    $GLOBALS['on'] = $GLOBALS['parents'] = $GLOBALS['queued'] = $GLOBALS['held_at_write'] = $GLOBALS['raised'] = $GLOBALS['hooks'] = $GLOBALS['child_of'] = [];
    $GLOBALS['tick'] = 0.0;
    unset($GLOBALS['options']['mizzey_stock_sheet_schema'], $GLOBALS['options']['woocommerce_notify_no_stock_amount'], $GLOBALS['options']['mizzey_stock_source_changed']);
    $GLOBALS['orders'] = [];
    $GLOBALS['loaded'] = 0;
    SheetRows::install();
    foreach ($figures as $id => $figure) {
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_posts (ID, post_type, post_status) VALUES ($id, 'product', 'publish')");
        $GLOBALS['wpdb']->db->exec("INSERT INTO wp_wc_product_meta_lookup (product_id, sku, stock_quantity, stock_status) VALUES ($id, 'S$id', " . ($figure ?? 'NULL') . ", 'instock')");
        put($id, '_manage_stock', $figure === null ? 'no' : 'yes');
        if ($figure !== null) { put($id, '_stock', (string) $figure); }
    }
}
/** A checked sheet with these counts, by item. */
function sheet(array $counts, int $ago = 3600, string $kind = 'change'): int {
    $id = SheetRows::create(3, 'shelf.xlsx', time() - $ago, array_map(static fn (int $item, $count): array => ['place' => 'Row ' . $item, 'sku' => '', 'counted' => (string) $count], array_keys($counts), $counts));
    $rows = $GLOBALS['wpdb']->get_col('SELECT id FROM ' . SheetRows::rows() . " WHERE sheet_id = $id ORDER BY id");
    foreach (array_keys($counts) as $at => $item) {
        $GLOBALS['wpdb']->db->exec('UPDATE ' . SheetRows::rows() . " SET sku = 'S$item', kind = '$kind', item_id = $item, figure_now = 1, moved = 0, becomes = 999 WHERE id = {$rows[$at]}");
    }
    $GLOBALS['wpdb']->db->exec('UPDATE ' . SheetRows::sheets() . " SET state = 'checked' WHERE id = $id");
    return $id;
}
function item(int $id): StockItem { return new StockItem($id, 'product', 'S' . $id); }
function sale(int $id, int $pieces, string $key): void { (new StoreStockSource())->adjust(item($id), -$pieces, $key); }
function staff(int $id, int $to, string $key): void { (new StoreStockSource())->set(item($id), $to, $key, StoreStockSource::STAFF, 'shelf', 4); }
function apply(int $sheet, int $user = 9): string { return SheetApply::apply($sheet, $user, 'First count', true); }
function figures(): array { return array_map('intval', $GLOBALS['wpdb']->get_col("SELECT meta_value FROM wp_postmeta WHERE meta_key = '_stock' ORDER BY post_id")); }
function moves(string $like = 'sheet-'): array { return array_map(static fn ($r): array => [$r['operation_key'], (int) $r['delta']], $GLOBALS['wpdb']->get_results("SELECT operation_key, delta FROM wp_mizzey_stock_moves WHERE operation_key LIKE '$like%' ORDER BY id", ARRAY_A)); }
function col(string $column): array { return $GLOBALS['wpdb']->get_col("SELECT $column FROM " . SheetRows::rows() . ' ORDER BY id'); }
/** A sheet as it is uploaded, by SKU, and checked to its end. */
function upload(array $counts, int $ago = 3600): int {
    $id = SheetRows::create(3, 'shelf.xlsx', time() - $ago, lines($counts));
    while (SheetRows::current()['state'] === 'checking') { SheetRows::check($id); }
    return $id;
}
function lines(array $counts): array { return array_map(static fn (int $item, int $count): array => ['place' => 'Row ' . $item, 'sku' => 'S' . $item, 'counted' => (string) $count], array_keys($counts), $counts); }
/** Pieces of an order put back in the stock by staff: their origin, under the order's own key. */
function putBack(int $id, int $pieces, int $to, string $step = 'back-1'): void { staff($id, $to, "order-71-item-$id-g1-$step"); }
function state(int $sheet): string { return (string) $GLOBALS['wpdb']->get_var('SELECT state FROM ' . SheetRows::sheets() . " WHERE id = $sheet"); }
function later(string $what, callable $work): void { $GLOBALS['on'][$what] = $work; }
function sql(string $sql): void { if ($GLOBALS['wpdb']->db->exec($sql) === false) { throw new \RuntimeException($sql . implode(' ', $GLOBALS['wpdb']->db->errorInfo())); } }
function run(callable $work): mixed { return $work(); }
$out = run(static function () { __CASE__ });
echo json_encode($out);
}
"""

# What the screen needs on top of APPLY. An answer to the script ends the request, as WordPress does.
SCREEN = r"""<?php
define('HOUR_IN_SECONDS', 3600);
class WP_User { public function __construct(public string $display_name) {} }
class Answer extends \Exception { public function __construct(public array $told) { parent::__construct(); } }
function esc_html($s): string { return htmlspecialchars((string) $s); }
function esc_attr($s): string { return htmlspecialchars((string) $s); }
function esc_url($s): string { return htmlspecialchars((string) $s); }
function esc_html__($s, $d = ''): string { return htmlspecialchars($s); }
function esc_attr__($s, $d = ''): string { return htmlspecialchars($s); }
function _n($one, $many, $n, $d = '') { return $n === 1 ? $one : $many; }
function number_format_i18n($n): string { return number_format((float) $n); }
function get_userdata(int $id) { return $id === 0 ? false : new WP_User('User ' . $id); }
function get_user_meta(...$a): string { return (string) ($GLOBALS['downloaded'] ?? ''); }
function get_current_user_id(): int { return 9; }
function get_the_title(int $id): string { return 'Item ' . $id; }
function get_edit_post_link(int $id): string { return '/edit/' . $id; }
function admin_url(string $path): string { return '/admin/' . $path; }
function add_query_arg(array $args, string $url): string { return $url . '?' . http_build_query($args); }
function wp_nonce_url(string $url, string $action): string { return $url . '&_wpnonce=' . $action; }
function wp_timezone(): \DateTimeZone { return new \DateTimeZone('UTC'); }
// Without date_format and time_format a time reads as the date and the minute.
function wp_date(string $format, ?int $at = null): string { return gmdate(trim($format) === '' ? 'Y-m-d H:i' : $format, $at ?? time()); }
function wp_unslash($v) { return $v; }
function wp_strip_all_tags($s): string { return strip_tags((string) $s); }
function sanitize_key(string $s): string { return $s; }
function current_user_can(string $cap): bool { return true; }
function check_admin_referer(string $action): void {}
function nocache_headers(): void {}
function wp_send_json(array $told): never { throw new Answer($told); }
function wp_safe_redirect(string $to): never { throw new Answer(['to' => $to]); }
function wp_dropdown_categories(array $a): void { printf('<select name="%s" id="%s"><option value="0">All of them</option></select>', $a['name'], $a['id']); }
function page(array $get = []): string { $_GET = $get; ob_start(); \MizzeySite\Stock\Sheet\StockSheetScreen::render(); return (string) ob_get_clean(); }
function part(int $kept = 0): string { return (new \ReflectionMethod(\MizzeySite\Stock\Sheet\StockSheetScreen::class, 'sheetPart'))->invoke(null, 1, $kept); }
function press(string $what, array $fields): array {
    $_POST = $fields;
    try { \MizzeySite\Stock\Sheet\StockSheetScreen::$what(); } catch (Answer $a) { return $a->told; }
}
require $GLOBALS['site'] . '/src/Roles/StockSheetCapability.php';
require $GLOBALS['site'] . '/src/Stock/Sheet/StockSheetScreen.php';
"""

# The page's script over a page small enough to write here: `answers` is what the server says, in turn.
PAGE = r"""
const [script, load, answers] = [require('fs').readFileSync(process.argv[1], 'utf8'), process.argv[2], JSON.parse(process.argv[3])];
const sent = [], waits = [], listen = {};
let html = load, focused = 0;
const bar = { value: 0, max: 1 }, text = {}, said = {};
// A form is its name, or `name@to` when it sends to another form's address.
function form(token) {
  const [how, to] = token.split('@');
  const stopped = { hidden: true, dataset: {}, firstElementChild: { textContent: '' } }, button = { disabled: false, setAttribute() { this.disabled = true; }, removeAttribute() { this.disabled = false; } };
  return { how, stopped, button, action: '/' + (to || how), dataset: { sheetRun: how }, querySelector: () => stopped, matches: (css) => css === 'form[data-sheet-run]' };
}
let forms = [];
const show = (value) => { html = value; forms = value.split(' ').filter(Boolean).map(form); };
const part = {
  set innerHTML(value) { show(value); },
  querySelector: (css) => forms.find((f) => css.includes('"' + f.how + '"')) || null,
  querySelectorAll: () => forms.map((f) => f.button),
  addEventListener: (name, work) => { listen[name] = work; },
};
show(load);
global.document = { getElementById: (id) => ({ 'mizzey-stock-sheet': part, 'mizzey-stock-sheet-bar': bar, 'mizzey-stock-sheet-text': text, 'mizzey-stock-sheet-said': said, 'mizzey-stock-sheet-heading': { focus: () => { focused++; } } })[id] };
global.FormData = class { constructor(f) { this.how = f.how; } append(name, value) { this[name] = value; } };
global.window = { setTimeout: (work, ms) => { waits.push(ms); setImmediate(work); }, fetch: true };
global.fetch = (url, options) => {
  sent.push(options.body.how + ':' + options.body.json + ':' + forms.map((f) => f.button.disabled).join());
  const told = answers.shift();
  return told ? Promise.resolve({ ok: told !== 'refused', json: () => Promise.resolve(told) }) : Promise.reject(new Error('lost'));
};
(0, eval)(script);
let kept = 0;
const press = () => { const f = forms[0]; if (f) { listen.submit({ target: f, preventDefault: () => { kept++; } }); listen.submit({ target: f, preventDefault: () => { kept++; } }); } };
if (process.argv[4] === 'press') { press(); }
setTimeout(() => console.log(JSON.stringify({ sent, waits, html, focused, kept, text: text.textContent, said: said.textContent, stopped: forms.map((f) => [f.stopped.hidden, f.stopped.firstElementChild.textContent || '', f.button.disabled]) })), 60);
"""


class ApplyAndUndo(unittest.TestCase):
    def php(self, case: str) -> object:
        folder = Path(tempfile.mkdtemp(prefix="stock-apply-"))
        self.addCleanup(shutil.rmtree, folder, True)
        script = folder / "run.php"
        script.write_text(APPLY.replace("__CASE__", case), encoding="utf-8", newline="\n")
        done = subprocess.run([PHP, "-d", "display_errors=stderr", str(script), str(SITE)], capture_output=True, timeout=120)
        self.assertEqual(done.returncode, 0, (done.stderr + done.stdout).decode(errors="replace")[:1500])
        self.assertEqual(done.stderr, b"")
        return json.loads(done.stdout)

    # The figure is worked out at that moment (FR-008, FR-010, AC-3, AC-4).

    def test_a_sale_after_the_count_is_taken_off_whatever_the_preview_said(self) -> None:
        got = self.php("""shop([1 => 12, 2 => null]); $s = sheet([1 => 10, 2 => 6]); sale(1, 2, 'order-1');
            $said = apply($s); return [$said, state($s), figures(), moves(), col('outcome'), col('becomes'), $GLOBALS['queued']];""")
        self.assertEqual(got, ["", "applied", [8, 6], [["sheet-1-1", -2], ["sheet-1-2", 6]], ["applied", "applied"], [8, 6],
                               [["order-1", -2], ["sheet-1-1", -2], ["sheet-1-2", 6]]])

    def test_a_sale_while_the_apply_runs_is_neither_lost_nor_counted_twice(self) -> None:
        # One lands just before the item's lock is taken, one after the row was written.
        got = self.php("""shop([1 => 12, 2 => 5]); $s = sheet([1 => 10, 2 => 5]);
            later('lock mz_wp_stock_1', static fn () => sale(1, 3, 'order-1')); later('lock mz_wp_stock_2', static fn () => sale(1, 1, 'order-2'));
            apply($s); return [figures(), $GLOBALS['wpdb']->locks['mz_wp_stock_1']];""")
        self.assertEqual(got, [[6, 5], 0])

    def test_a_count_reads_the_sales_and_writes_under_the_items_own_lock(self) -> None:
        got = self.php("""shop([1 => 12]); $held = 0;
            later('AS staff', static function () use (&$held) { $held = $GLOBALS['wpdb']->locks['mz_wp_stock_1'] ?? 0; });
            (new StoreStockSource())->count(item(1), 10, time() - 60, 'sheet-1-1', 'x', 9);
            $back = 0; later('operation_key = \\'sheet-1-undo-1\\'', static function () use (&$back) { $back = $GLOBALS['wpdb']->locks['mz_wp_stock_1'] ?? 0; });
            (new StoreStockSource())->takeBack(item(1), 'sheet-1-1', 'sheet-1-undo-1', 'x', 9);
            return [$held > 0, $back > 0, min($GLOBALS['held_at_write']) > 0, $GLOBALS['wpdb']->locks['mz_wp_stock_1']];""")
        self.assertEqual(got, [True, True, True, 0])

    def test_more_sold_than_counted_is_nothing_left_and_marked_to_count_again(self) -> None:
        got = self.php("""shop([1 => 9]); $s = sheet([1 => 2]); sale(1, 5, 'order-1'); apply($s); return [figures(), col('recount'), col('outcome')];""")
        self.assertEqual(got, [[0], [1], ["applied"]])

    def test_a_cancelled_order_gives_its_pieces_back_to_the_count(self) -> None:
        got = self.php("""shop([1 => 9]); $s = sheet([1 => 7]); sale(1, -2, 'order-1-release'); apply($s); return figures();""")
        self.assertEqual(got, [9])

    def test_the_change_carries_the_reason_and_the_user(self) -> None:
        got = self.php("""shop([1 => 9]); $s = sheet([1 => 7]); apply($s, 9); SheetApply::undo($s, 11);
            return $GLOBALS['wpdb']->get_results('SELECT origin, reason, user_id FROM wp_mizzey_stock_moves ORDER BY id', ARRAY_A);""")
        self.assertEqual(got, [{"origin": "staff", "reason": "Stock sheet: First count", "user_id": 9},
                               {"origin": "staff", "reason": "Stock sheet undone: First count", "user_id": 11}])

    def test_sales_that_cannot_be_read_fail_the_row_and_change_nothing(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); $s = sheet([1 => 7, 2 => 7]); later('AS staff', static fn () => sql('ALTER TABLE wp_mizzey_stock_moves RENAME TO gone'));
            later('lock mz_wp_stock_2', static fn () => sql('ALTER TABLE gone RENAME TO wp_mizzey_stock_moves')); apply($s); return [figures(), col('outcome')];""")
        self.assertEqual(got, [[9, 7], ["failed", "applied"]])

    # Once, whatever happens (FR-008, FR-009, FR-011, AC-5).

    def test_a_row_written_and_not_marked_is_not_written_again(self) -> None:
        got = self.php("""shop([1 => 12, 2 => 4]); $s = sheet([1 => 10, 2 => 3]);
            later("SET outcome", static function () { throw new Crash(); });
            try { apply($s); } catch (Crash) {}
            $cut = [figures(), col('outcome'), state($s)]; sale(1, 1, 'order-1'); $said = SheetApply::apply($s, 9);
            return [$cut, $said, figures(), moves(), col('outcome'), col('becomes'), state($s)];""")
        self.assertEqual(got, [[[10, 4], ["", ""], "applying"], "", [9, 3], [["sheet-1-1", -2], ["sheet-1-2", -1]], ["applied", "applied"], [10, 3], "applied"])

    def test_a_change_cut_before_its_figure_was_written_is_finished_once(self) -> None:
        got = self.php("""shop([1 => 12]); $s = sheet([1 => 10]);
            sql("INSERT INTO wp_mizzey_stock_moves (item_id, operation_key, delta, level_after, origin, reason, user_id, state, created_at) VALUES (1, 'sheet-$s-1', -2, 10, 'staff', '', 9, 'pending', '" . gmdate('Y-m-d H:i:s') . "')");
            apply($s); return [figures(), moves(), col('outcome')];""")
        self.assertEqual(got, [[10], [["sheet-1-1", -2]], ["applied"]])

    def test_the_sheet_is_marked_before_its_first_figure_is_written(self) -> None:
        got = self.php("""shop([1 => 12]); $s = sheet([1 => 10]); $at = ''; later('INSERT INTO wp_mizzey_stock_moves', static function () use (&$at, $s) { $at = state($s); });
            apply($s); return $at;""")
        self.assertEqual(got, "applying")

    def test_fifty_rows_a_request_and_a_later_request_goes_on_from_there(self) -> None:
        got = self.php("""$all = array_fill(1, 60, 5); shop($all); $s = sheet(array_fill(1, 60, 4)); apply($s); $one = SheetRows::current(); $now = array_count_values(figures());
            SheetApply::apply($s, 9); return [[$one['state'], $one['done'], $one['total']], $now, array_count_values(figures()), count(moves()), state($s), SheetRows::current()];""")
        self.assertEqual(got, [["applying", 50, 60], {"4": 50, "5": 10}, {"4": 60}, 60, "applied", None])

    def test_a_request_starts_no_row_after_ten_seconds(self) -> None:
        got = self.php("""shop(array_fill(1, 9, 5)); $s = sheet(array_fill(1, 9, 4)); $GLOBALS['tick'] = 4.0; apply($s); $n = count(moves()); SheetApply::undo($s, 9);
            return [$n, count(moves('sheet-1-undo-'))];""")
        self.assertEqual(got, [3, 3])

    def test_a_second_request_at_the_same_time_does_nothing(self) -> None:
        got = self.php("""shop([1 => 5]); $s = sheet([1 => 4]); $GLOBALS['wpdb']->busy['mz_wp_stock_sheet'] = true; $a = apply($s); $b = SheetApply::undo($s, 9); return [$a, $b, figures(), state($s)];""")
        self.assertEqual(got, ["busy", "busy", [5], "checked"])

    def test_a_press_after_the_last_row_says_nothing_wrong_and_changes_nothing(self) -> None:
        got = self.php("""shop([1 => 5]); $s = sheet([1 => 4]); apply($s); sale(1, 1, 'order-1'); return [apply($s), figures(), count(moves())];""")
        self.assertEqual(got, ["", [3], 1])

    # Only the open, checked sheet, with a reason and the tick (FR-008).

    def test_what_is_not_the_open_checked_sheet_is_not_applied(self) -> None:
        got = self.php("""shop([1 => 5]); $s = sheet([1 => 4]); $said = [apply($s + 1), SheetApply::apply($s, 9), SheetApply::apply($s, 9, 'ab', true), SheetApply::apply($s, 9, 'First count', false)];
            sql('UPDATE ' . SheetRows::sheets() . " SET state = 'checking'"); $said[] = apply($s);
            sql('UPDATE ' . SheetRows::sheets() . " SET state = 'checked', created_at = '" . gmdate('Y-m-d H:i:s', time() - 90000) . "'"); $said[] = apply($s);
            return [$said, figures(), moves()];""")
        self.assertEqual(got, [["not_open", "no_reason", "no_reason", "not_read", "not_open", "not_open"], [5], []])

    def test_a_row_the_check_did_not_accept_is_never_applied(self) -> None:
        got = self.php("""shop([1 => 5]); $s = sheet([1 => 4], 3600, 'repeated'); apply($s); return [figures(), moves(), state($s)];""")
        self.assertEqual(got, [[5], [], "applied"])

    # What changed since the preview is left out, in words (edge cases, FR-010).

    def test_an_item_that_is_no_longer_what_was_checked_is_left_and_named(self) -> None:
        got = self.php("""shop([1 => 5, 2 => 5, 3 => 5, 4 => 5, 5 => 5, 6 => 5]); $s = sheet([1 => 4, 2 => 4, 3 => 4, 4 => 4, 5 => 4, 6 => 4]);
            put(1, '_mizzey_stock_source', 'erp'); staff(2, 7, 'staff-4-a'); sql("UPDATE wp_posts SET post_status = 'trash' WHERE ID = 3"); sql('DELETE FROM wp_posts WHERE ID = 4');
            sql("UPDATE wp_posts SET post_type = 'product_variation', post_parent = 6 WHERE ID = 5"); put(5, '_manage_stock', 'no'); $GLOBALS['parents'][5] = 6;
            $said = apply($s); return [$said, figures(), col('outcome'), col('becomes'), moves()];""")
        self.assertEqual(got, ["", [5, 7, 5, 5, 5, 4], ["erp", "staff", "unknown", "unknown", "on_product", "applied"], [None, None, None, None, None, 4], [["sheet-1-6", -1]]])

    def test_a_count_and_an_undo_refuse_an_item_whose_stock_another_record_holds(self) -> None:
        got = self.php("""shop([5 => 5, 6 => 5]); sql("UPDATE wp_posts SET post_type = 'product_variation', post_parent = 6 WHERE ID = 5"); $GLOBALS['parents'][5] = 6; $store = new StoreStockSource();
            return [$store->count(item(5), 3, time() - 60, 'k', 'x', 9)['outcome'], $store->takeBack(item(5), 'k', 'u', 'x', 9)['outcome'], figures()];""")
        self.assertEqual(got, ["on_product", "on_product", [5, 5]])

    def test_a_staff_change_before_the_count_does_not_stop_it(self) -> None:
        got = self.php("""shop([1 => 5]); staff(1, 6, 'staff-4-a'); sql("UPDATE wp_mizzey_stock_moves SET created_at = '" . gmdate('Y-m-d H:i:s', time() - 7200) . "'"); $s = sheet([1 => 4]); apply($s); return figures();""")
        self.assertEqual(got, [4])

    def test_a_busy_item_fails_alone_and_the_rest_go_on(self) -> None:
        got = self.php("""shop([1 => 5, 2 => 5]); $s = sheet([1 => 4, 2 => 4]); $GLOBALS['wpdb']->busy['mz_wp_stock_1'] = true;
            apply($s); return [figures(), col('outcome'), state($s)];""")
        self.assertEqual(got, [[5, 4], ["failed", "applied"], "applied"])

    # Undo (FR-013, AC-5).

    def test_undo_moves_each_item_by_the_sheets_own_change_and_keeps_the_sales(self) -> None:
        got = self.php("""shop([1 => 12, 2 => null, 3 => 4]); $s = sheet([1 => 10, 2 => 6, 3 => 4]); apply($s); sale(1, 3, 'order-1'); $said = SheetApply::undo($s, 9);
            return [$said, figures(), state($s), col('undo_state'), col('given_back'), moves('sheet-1-undo-')];""")
        self.assertEqual(got, ["", [9, 0, 4], "undone", ["undone", "undone", ""], [2, -6, None], [["sheet-1-undo-1", 2], ["sheet-1-undo-2", -6]]])

    def test_undo_leaves_an_item_changed_since_and_stops_at_nothing(self) -> None:
        got = self.php("""shop([1 => 2, 2 => 2, 3 => 2, 4 => 2]); $s = sheet([1 => 9, 2 => 9, 3 => 9, 4 => 9]); apply($s); staff(1, 9, 'staff-4-a'); sale(2, 5, 'order-2'); put(3, '_mizzey_stock_source', 'erp'); sql("UPDATE wp_posts SET post_status = 'trash' WHERE ID = 4");
            SheetApply::undo($s, 9); return [figures(), col('undo_state'), col('given_back')];""")
        self.assertEqual(got, [[9, 0, 9, 9], ["staff", "short", "erp", "unknown"], [None, -4, None, None]])

    def test_an_undo_cut_short_goes_on_and_is_used_once(self) -> None:
        got = self.php("""shop([1 => 12, 2 => 12]); $s = sheet([1 => 10, 2 => 10]); apply($s); later('SET undo_state', static function () { throw new Crash(); });
            try { SheetApply::undo($s, 9); } catch (Crash) {} $cut = [figures(), state($s), SheetRows::current()['state']]; $said = [SheetApply::undo($s, 9), SheetApply::undo($s, 9)];
            return [$cut, $said, figures(), count(moves('sheet-1-undo-')), SheetApply::undoable()];""")
        self.assertEqual(got, [[[12, 10], "undoing", "undoing"], ["", ""], [12, 12], 2, None])

    def test_a_part_applied_sheet_is_undone_with_the_row_that_was_never_marked(self) -> None:
        got = self.php("""shop([1 => 12, 2 => 12]); $s = sheet([1 => 10, 2 => 10]); later('SET outcome', static function () { throw new Crash(); }); try { apply($s); } catch (Crash) {}
            $said = SheetApply::undo($s, 9); return [$said, figures(), state($s), apply($s), figures()];""")
        self.assertEqual(got, ["", [12, 12], "undone", "", [12, 12]])

    def test_undo_is_for_the_last_sheet_and_for_seven_days(self) -> None:
        got = self.php("""shop([1 => 12, 2 => 12]); $a = sheet([1 => 10]); apply($a); $b = sheet([2 => 10]); $open = SheetApply::undo($a, 9); apply($b); $said = [SheetApply::undo($a, 9)];
            $age = static fn (int $s) => sql('UPDATE ' . SheetRows::sheets() . " SET applied_at = '" . gmdate('Y-m-d H:i:s', time() - $s) . "' WHERE id = $b");
            $age(7 * 86400 + 5); $said[] = SheetApply::undo($b, 9); $age(7 * 86400 - 60); $said[] = SheetApply::undo($b, 9); $said[] = SheetApply::undo($a, 9); return [$open, $said, figures()];""")
        self.assertEqual(got, ["no_undo", ["no_undo", "no_undo", "", "no_undo"], [10, 12]])

    # What is kept, and one sheet at a time (FR-011, FR-012, FR-014).

    def test_an_applied_sheet_is_kept_and_only_the_last_five(self) -> None:
        got = self.php("""shop([1 => 12]); $ids = []; foreach (range(1, 6) as $n) { $s = sheet([1 => $n]); apply($s); $ids[] = $s; } $open = sheet([1 => 3]); SheetRows::discard($open);
            return [$ids, array_column(SheetRows::kept(), 'id'), array_map('intval', col('sheet_id')), SheetRows::current()];""")
        self.assertEqual(got, [[1, 2, 3, 4, 5, 6], [6, 5, 4, 3, 2], [2, 3, 4, 5, 6], None])

    def test_no_sheet_is_taken_while_one_is_part_applied_however_old_it_is(self) -> None:
        got = self.php("""shop(array_fill(1, 60, 5)); $s = sheet(array_fill(1, 60, 4)); apply($s); sql('UPDATE ' . SheetRows::sheets() . " SET created_at = '" . gmdate('Y-m-d H:i:s', time() - 2 * 86400) . "'");
            $new = SheetRows::create(3, 'b.csv', time(), [['place' => '2', 'sku' => '', 'counted' => '1']]); return [$new, SheetRows::current()['id'], SheetApply::apply($s, 9), count(moves())];""")
        self.assertEqual(got, [0, 1, "", 60])

    def test_a_part_applied_sheet_that_is_discarded_stops_and_can_still_be_undone(self) -> None:
        got = self.php("""shop(array_fill(1, 60, 5)); $s = sheet(array_fill(1, 60, 4)); apply($s); SheetRows::discard($s, true); $state = state($s); $said = apply($s); $n = count(moves()); $can = SheetApply::undoable()['id'] ?? 0;
            SheetApply::undo($s, 9); return [$state, $said, $n, $can, array_count_values(figures()), state($s)];""")
        self.assertEqual(got, ["stopped", "", 50, 1, {"5": 60}, "undone"])

    def test_the_same_sheet_again_is_known_until_it_is_undone(self) -> None:
        got = self.php("""shop([1 => 5]); $at = time() - 3600; $lines = [['place' => 'Row 2', 'sku' => 'S1', 'counted' => '4']]; $s = sheet([1 => 4]);
            sql('UPDATE ' . SheetRows::sheets() . " SET contents = '" . SheetRows::contents($lines) . "'"); $before = SheetRows::sameAs($at, $lines); apply($s);
            $said = [SheetRows::sameAs($at, $lines)['id'] ?? 0, SheetRows::sameAs($at + 1, $lines)['id'] ?? 0, SheetRows::sameAs($at, [['place' => 'Row 2', 'sku' => 'S1', 'counted' => '5']])['id'] ?? 0];
            SheetApply::undo($s, 9); return [$before, $said, SheetRows::sameAs($at, $lines)];""")
        self.assertEqual(got, [None, [1, 0, 0], None])

    def test_the_result_counts_applied_skipped_failed_and_lists_what_was_left(self) -> None:
        got = self.php("""shop([1 => 5, 2 => 5, 3 => 5]); $s = sheet([1 => 4, 2 => 4, 3 => 4]); staff(2, 7, 'staff-4-a'); $GLOBALS['wpdb']->busy['mz_wp_stock_3'] = true; apply($s);
            return [SheetRows::tally($s), array_column(SheetRows::leftOut($s, 1), 'sku')];""")
        self.assertEqual(got, [{"applied": 1, "skipped": 1, "failed": 1, "waiting": 0, "undone": 0, "kept": 0, "left": 2}, ["S2", "S3"]])

    # What counts as an order's change, and what an undone sheet leaves (FR-010, FR-013).

    def test_pieces_put_back_from_an_order_are_added_to_the_count(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); putBack(1, 2, 11); $s = upload([1 => 7, 2 => 7]); $seen = [col('kind'), col('moved')]; putBack(2, 1, 10, 'back-2'); apply($s);
            return [$seen, col('outcome'), figures()];""")
        self.assertEqual(got, [[["change", "change"], [2, 0]], ["applied", "applied"], [9, 8]])

    def test_a_staff_change_whose_key_only_looks_like_an_orders_still_skips(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); $s = sheet([1 => 7, 2 => 7]); staff(1, 8, 'staff-order-1'); staff(2, 8, 'order-1'); apply($s); return [col('outcome'), figures()];""")
        self.assertEqual(got, [["staff", "staff"], [8, 8]])

    def test_a_corrected_sheet_applies_once_the_wrong_one_is_undone(self) -> None:
        got = self.php("""shop([1 => 9]); $wrong = upload([1 => 70]); apply($wrong); $on = upload([1 => 7]); $before = col('kind'); SheetRows::discard($on);
            SheetApply::undo($wrong, 9); sale(1, 1, 'order-1'); $right = upload([1 => 7]); $after = col('kind'); apply($right); return [$before, $after, figures(), state($right)];""")
        self.assertEqual(got, [["change", "staff"], ["change", "change"], [6], "applied"])

    def test_a_sheet_that_changed_nothing_still_stops_an_older_count_until_it_is_undone(self) -> None:
        got = self.php("""shop([1 => 9]); $same = sheet([1 => 9]); apply($same); $older = sheet([1 => 7], 7200); apply($older); return [moves(), col('outcome'), figures()];""")
        self.assertEqual(got, [[["sheet-1-1", 0]], ["applied", "staff"], [9]])

    def test_an_undo_that_failed_for_a_row_can_be_tried_again(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9]); $s = sheet([1 => 7, 2 => 7]); apply($s); $GLOBALS['wpdb']->busy['mz_wp_stock_1'] = true; SheetApply::undo($s, 9);
            $first = [state($s), col('undo_state'), figures(), SheetApply::undoable()['id'] ?? 0]; $GLOBALS['wpdb']->busy = []; $said = SheetApply::undo($s, 9);
            return [$first, $said, state($s), col('undo_state'), figures(), count(moves('sheet-1-undo-'))];""")
        self.assertEqual(got, [["stopped", ["", "undone"], [7, 9], 1], "", "undone", ["undone", "undone"], [9, 9], 2])

    def test_a_row_written_and_not_marked_is_told_when_the_rest_is_discarded(self) -> None:
        got = self.php("""shop([1 => 12, 2 => 4]); $s = sheet([1 => 10, 2 => 3]); later('SET outcome', static function () { throw new Crash(); }); try { apply($s); } catch (Crash) {}
            SheetRows::discard($s, true); return [state($s), col('outcome'), col('becomes'), figures()];""")
        self.assertEqual(got, ["stopped", ["applied", ""], [10, 999], [10, 4]])

    def test_a_switch_of_the_whole_store_during_a_count_skips_it(self) -> None:
        got = self.php("""require $GLOBALS['argv'][1] . '/src/Stock/StockSourceAdmin.php'; shop([1 => 9, 2 => 9]); $admin = MizzeySite\\Stock\\StockSourceAdmin::class;
            $admin::settingAdded('mizzey_stock_erp_off', 'no'); $admin::settingChanged('no', 'no', 'mizzey_stock_erp_off'); $none = MizzeySite\\Stock\\StockMode::switchedSince(1);
            $s = upload([1 => 7]); $admin::settingChanged('store', 'erp', 'mizzey_stock_default_source'); $admin::settingChanged('erp', 'store', 'mizzey_stock_default_source');
            apply($s); $late = [col('outcome'), figures()]; $next = upload([2 => 7]); $kinds = col('kind'); SheetRows::discard($next); $after = upload([2 => 7], -5); apply($after);
            return [$none, $late, $kinds, figures()];""")
        self.assertEqual(got, [False, [["staff"], [9, 9]], ["change", "staff"], [9, 7]])

    def test_the_same_rows_with_another_counting_time_are_found_and_not_refused(self) -> None:
        got = self.php("""shop([1 => 9]); $at = time() - 3600; $s = upload([1 => 7]); $at = SheetRows::current()['count_started']; apply($s); $again = upload([1 => 7], 1800);
            $like = SheetRows::likeIt(SheetRows::current())['id'] ?? 0; $same = [SheetRows::sameAs($at, lines([1 => 7]))['id'] ?? 0, SheetRows::sameAs($at + 60, lines([1 => 7]))['id'] ?? 0];
            SheetRows::discard($again); upload([1 => 6], 1800); return [$like, $same, SheetRows::likeIt(SheetRows::current())];""")
        self.assertEqual(got, [1, [1, 0], None])

    # The tables (FR-014).

    def test_the_new_columns_are_there_before_the_version_is_saved(self) -> None:
        got = self.php("""shop([1 => 9]); foreach (['contents', 'reason', 'applied_by', 'applied_at', 'undone_by', 'undone_at'] as $c) { sql('ALTER TABLE ' . SheetRows::sheets() . " DROP COLUMN $c"); }
            foreach (['outcome', 'undo_state', 'given_back'] as $c) { sql('ALTER TABLE ' . SheetRows::rows() . " DROP COLUMN $c"); }
            sql('INSERT INTO ' . SheetRows::sheets() . " (state, count_started, created_at) VALUES ('checked', '2026-01-01', '2026-01-01')");
            $GLOBALS['options']['mizzey_stock_sheet_schema'] = '1'; $GLOBALS['no_alter'] = true; SheetRows::install(); $refused = [$GLOBALS['options']['mizzey_stock_sheet_schema'], SheetRows::ready()];
            $GLOBALS['no_alter'] = false; SheetRows::install(); $kept = $GLOBALS['wpdb']->get_var('SELECT COUNT(*) FROM ' . SheetRows::sheets()); sql('DELETE FROM ' . SheetRows::sheets());
            $s = sheet([1 => 7]); apply($s); return [$refused, $GLOBALS['options']['mizzey_stock_sheet_schema'], SheetRows::ready(), $kept, state($s), figures()];""")
        self.assertEqual(got, [["1", False], "2", True, "1", "applied", [7]])

    # Held for open orders (FR-002).

    def test_held_counts_the_pieces_of_orders_not_yet_shipped(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 9]); $GLOBALS['orders'] = [71 => new WC_Order('processing', [1 => [2, 'reserved'], 2 => [1, 'released']]), 72 => new WC_Order('shipped', [1 => [4, 'reserved']]),
                73 => new WC_Order('on-hold', [1 => [1, 'reserved']]), 74 => new WC_Order('failed', [3 => [5, 'released']])];
            return [MizzeySite\\Stock\\Sheet\\SheetItems::held([1, 2, 3], time() + 1), $GLOBALS['loaded']];""")
        self.assertEqual(got, [{"1": 3}, 2])

    def test_held_is_the_figure_of_the_moment_of_the_download(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 9]); $at = time(); sale(1, -1, 'order-71-release'); $GLOBALS['orders'] = [72 => new WC_Order('processing', [2 => [3, 'reserved']])]; sale(2, 1, 'order-72-reserve'); sale(3, 1, 'order-73-reserve');
            return MizzeySite\\Stock\\Sheet\\SheetItems::held([1, 2, 3], $at);""")
        self.assertEqual(got, {"1": 1, "2": 2, "3": 0})

    def test_what_the_download_leaves_out_is_counted_and_items_without_a_sku_are_listed(self) -> None:
        got = self.php("""shop([1 => 9, 2 => 9, 3 => 9, 4 => 9]); put(2, '_mizzey_stock_source', 'erp'); sql('UPDATE wp_wc_product_meta_lookup SET virtual = 1 WHERE product_id = 3'); sql("UPDATE wp_wc_product_meta_lookup SET sku = '' WHERE product_id = 4");
            $is = MizzeySite\\Stock\\Sheet\\SheetItems::survey(); return [array_column($is['rows'], 'id'), $is['erp'], $is['not_stocked'], $is['no_sku']];""")
        self.assertEqual(got, [[1], 1, 1, [4]])

    # The screen (FR-008, FR-009, FR-011 to FR-014).

    def screen(self, case: str) -> object:
        folder = Path(tempfile.mkdtemp(prefix="stock-screen-"))
        self.addCleanup(shutil.rmtree, folder, True)
        (folder / "screen.php").write_text(SCREEN, encoding="utf-8", newline="\n")
        return self.php(f"$GLOBALS['site'] = $GLOBALS['argv'][1]; require '{(folder / 'screen.php').as_posix()}'; {case}")

    def test_fr011_a_part_applied_sheet_stops_only_when_that_is_asked(self) -> None:
        got = self.screen("""shop(array_fill(1, 60, 9)); $s = sheet(array_fill(1, 60, 7)); apply($s); $f = ['sheet' => (string) $s];
            $all = [press('discard', $f + ['json' => '1']), press('discard', $f), state($s)];
            $GLOBALS['wpdb']->busy['mz_wp_stock_sheet'] = true; $all[] = press('discard', $f + ['stop' => '1', 'json' => '1']); $GLOBALS['wpdb']->busy = [];
            $all[] = press('discard', $f + ['stop' => '1', 'json' => '1']); $all[] = state($s); $all[] = press('discard', $f + ['json' => '1']); return $all;""")
        self.assertIn("so it was not discarded", got[0]["error"])
        self.assertIn("sheet_error=part_applied", got[1]["to"])
        self.assertEqual("applying", got[2])
        self.assertIn("Another request is working", got[3]["error"])
        self.assertIn("The rows applied before that stay applied.", got[4]["html"])
        self.assertIn('id="mizzey-stock-sheet-message" tabindex="-1"', got[4]["html"])
        self.assertEqual("stopped", got[5])
        self.assertIn("not open any more", got[6]["error"])

    def test_fr011_a_discard_says_so_with_and_without_the_script(self) -> None:
        got = self.screen("""shop([1 => 9]); $s = sheet([1 => 7]); $to = press('discard', ['sheet' => (string) $s])['to']; $page = page(['sheet_done' => 'discarded']);
            $s = sheet([1 => 7]); return [$to, $page, press('discard', ['sheet' => (string) $s, 'json' => '1'])['html'], figures()];""")
        self.assertIn("sheet_done=discarded", got[0])
        for html in got[1:3]:
            self.assertIn("The sheet was discarded. No stock figure was changed by it.", html)
        self.assertEqual([9], got[3])

    def test_fr005_the_download_and_the_field_give_the_same_time_by_the_stores_clock(self) -> None:
        got = self.screen("""shop([1 => 9]); $at = gmmktime(9, 0, 5, 12, 24, 2026); $GLOBALS['downloaded'] = (string) $at;
            return [(new \\ReflectionMethod(\\MizzeySite\\Stock\\Sheet\\StockSheetScreen::class, 'started'))->invoke(null, $at), part()];""")
        self.assertEqual("2026-12-24T09:00:05", got[0])
        self.assertIn('name="started" value="2026-12-24T09:00:05"', got[1])

    def test_fr014_an_undone_sheet_names_the_rows_with_nothing_to_undo(self) -> None:
        got = self.screen("shop([1 => 9, 2 => 5]); $s = sheet([1 => 7, 2 => 5]); while (state($s) !== 'applied') { apply($s); } while (state($s) !== 'undone') { SheetApply::undo($s, 9); } return part();")
        self.assertRegex(got, r'data-count="applied"><th scope="row">Applied</th><td>2<')
        self.assertRegex(got, r'data-count="undone"><th scope="row">Undone</th><td>1<')
        self.assertRegex(got, r'data-count="nothing"><th scope="row">Applied with no change, so there was nothing to undo</th><td>1<')

    def test_fr004_a_file_too_large_says_what_to_do(self) -> None:
        self.assertIn("Split it into smaller sheets, or remove the columns you do not need", self.screen("shop([1 => 9]); return page(['sheet_error' => 'too_big']);"))

    def test_a_checked_sheet_says_nothing_changed_and_asks_for_a_reason_and_a_tick(self) -> None:
        got = self.screen("shop([1 => 9]); sheet([1 => 7]); return part();")
        self.assertIn("is not applied. No stock figure has been changed yet.", got)
        self.assertRegex(got, r'<input type="text"[^>]+name="reason" required minlength="3" maxlength="150"')
        self.assertRegex(got, r'<input type="checkbox" name="read" value="1" required')
        self.assertIn("mizzey_stock_sheet_apply&amp;_wpnonce=mizzey_stock_sheet_apply", got)
        self.assertNotIn("Undo", got)
        self.assertNotIn('name="reason"', self.screen("shop([1 => 9]); sheet([1 => 7], 3600, 'staff'); return part();"))

    def test_the_first_press_answers_with_the_bar_and_the_last_batch_with_the_result(self) -> None:
        got = self.screen("""shop(array_fill(1, 60, 9)); $s = sheet(array_fill(1, 60, 7)); $f = ['sheet' => (string) $s, 'json' => 'start'];
            $no = press('apply', $f + ['reason' => 'x', 'read' => '1']); $unread = press('apply', $f + ['reason' => 'Count']); $other = press('apply', ['sheet' => (string) ($s + 1)] + $f + ['reason' => 'Count', 'read' => '1']);
            $one = press('apply', $f + ['reason' => 'Count', 'read' => '1']); $two = press('apply', ['sheet' => (string) $s, 'json' => '1']);
            $back = press('undo', ['sheet' => (string) $s]); return [$no, $unread, $other, $one, $two, $back, press('undo', ['sheet' => (string) $s, 'json' => '1'])];""")
        self.assertEqual([one["busy"] for one in got[:3]], [False] * 3)
        self.assertEqual((got[3]["done"], got[3]["total"], got[3]["text"]), (50, 60, "50 of 60 rows applied"))
        for words in ("Applying was started by User 9", "Reason: Count", "Continue applying", "Undo what was applied", "Stop here and keep what was applied", "50 of 60 rows applied"):
            self.assertIn(words, got[3]["html"])
        self.assertIn('data-count="applied"><th scope="row">Applied</th><td>60</td>', got[4]["html"])
        self.assertEqual(got[5], {"to": "/admin/edit.php?post_type=product&page=mizzey-stock-sheet"})
        self.assertIn('data-count="undone"><th scope="row">Undone</th><td>60</td>', got[6]["html"])
        self.assertNotIn("Undo what was applied", got[6]["html"])

    def test_the_result_names_who_when_why_and_each_row_that_was_left(self) -> None:
        got = self.screen("""shop([1 => 9, 2 => 9, 3 => 9, 4 => 9]); $s = sheet([1 => 7, 2 => 7, 3 => 7, 4 => 7]); staff(1, 8, 'staff-1'); put(2, '_mizzey_stock_source', 'erp');
            sql('DELETE FROM wp_posts WHERE ID = 3'); apply($s); $applied = part(); staff(4, 5, 'staff-2'); SheetApply::undo($s, 11); return [$applied, part()];""")
        for words in ("shelf.xlsx", "Uploaded by User 3", "Applied by User 9", "Reason: First count", "Undo what was applied",
                      "Left as it was: its stock was changed by staff or the ERP", "Left as it was: its stock comes from the ERP now", "Left as it was: the product was deleted"):
            self.assertIn(words, got[0])
        self.assertIn('data-count="skipped"><th scope="row">Skipped</th><td>3</td>', got[0])
        self.assertIn("Undone by User 11", got[1])
        self.assertIn("Applied. Not undone: its stock was changed by staff or the ERP", got[1])
        self.assertNotIn("Undo what was applied", got[1])

    def test_an_undo_under_way_offers_only_to_go_on(self) -> None:
        got = self.screen("shop(array_fill(1, 60, 9)); $s = sheet(array_fill(1, 60, 7)); apply($s); apply($s); SheetApply::undo($s, 9); return part();")
        self.assertIn("50 of 60 rows undone", got)
        self.assertIn("Continue undoing", got)
        self.assertNotIn("mizzey_stock_sheet_discard", got)

    def test_an_older_sheet_kept_is_shown_on_request_without_its_undo(self) -> None:
        got = self.screen("shop([1 => 9]); $a = sheet([1 => 7], 3600); apply($a); $b = sheet([1 => 6], -5); apply($b); return [part(), part($a)];")
        self.assertIn("kept=1", got[0])
        self.assertIn("Undo what was applied", got[0])
        self.assertNotIn("Undo what was applied", got[1])

    def test_a_second_request_is_told_to_try_again(self) -> None:
        got = self.screen("""shop([1 => 9]); $s = sheet([1 => 7]); $GLOBALS['wpdb']->busy['mz_wp_stock_sheet'] = true;
            return [press('apply', ['sheet' => (string) $s, 'json' => 'start', 'reason' => 'Count', 'read' => '1']), press('undo', ['sheet' => (string) $s, 'json' => '1'])];""")
        self.assertEqual(got, [{"error": "Another request is working on this sheet. Try again in a moment.", "busy": True}] * 2)

    def test_the_same_counts_with_another_time_are_warned_about_above_the_form(self) -> None:
        got = self.screen("shop([1 => 9]); $a = upload([1 => 7]); apply($a); upload([1 => 7], -5); $same = part(); SheetRows::discard(2); upload([1 => 6], -5); return [$same, part()];")
        self.assertRegex(got[0], r"(?s)notice-warning inline.*already applied by User 9 on 20[^.]+\. Its counting started on 20[^.]+\. If this is the same count, discard this sheet\..*name=\"reason\"")
        self.assertNotIn("already applied", got[1])

    def test_a_kept_sheet_is_named_by_what_became_of_it(self) -> None:
        got = self.screen("""shop(array_fill(1, 60, 9)); $s = sheet(array_fill(1, 60, 7)); apply($s); SheetRows::discard($s, true); $all = [part()]; $GLOBALS['wpdb']->busy['mz_wp_stock_1'] = true; SheetApply::undo($s, 9); SheetApply::undo($s, 9); $all[] = part();
            $GLOBALS['wpdb']->busy = []; SheetApply::undo($s, 9); $all[] = part(); $b = sheet([1 => 7], -5); apply($b); $all[] = part(); return $all;""")
        words = ("This one was stopped before its last row:", "Some rows of this one could not be undone yet:", "This one was undone:", "This one was applied:")
        self.assertEqual([[one for one in words if one in part] for part in got], [[one] for one in words])
        self.assertIn("Undo what was applied", got[1])
        self.assertIn("Undo was started by User 9", got[1])
        self.assertNotIn("Undone by", got[1])

    def test_the_end_of_a_check_is_told_in_words(self) -> None:
        got = self.screen("""shop([1 => 9, 2 => 9]); $s = SheetRows::create(3, 'a.csv', time() - 60, lines([1 => 7, 2 => 7, 9 => 1])); $f = ['sheet' => (string) $s, 'json' => '1'];
            return [press('check', $f)['said'], press('check', $f)['said']];""")
        self.assertEqual(got, ["", "The sheet was checked. 2 of 3 rows can be applied. Nothing is applied yet."])

    # What staff press, in a browser (FR-005, FR-007, FR-008, FR-011): the screen as PHP prints it, with its own script.

    @unittest.skipUnless(os.environ.get("MIZZEY_BROWSER_TESTS") == "1", "set MIZZEY_BROWSER_TESTS=1 to run the browser check")
    def test_the_screen_in_a_browser(self) -> None:
        rows = "shop(array_fill(1, 60, 9)); $s = sheet(array_fill(1, 60, 7)); "
        pages = {
            "fresh": self.screen("shop([1 => 9]); return page();"),
            "downloaded": self.screen("shop([1 => 9]); $GLOBALS['downloaded'] = gmmktime(9, 0, 5, 12, 24, 2026); return page();"),
            "checked": self.screen(rows + "return page();"),
            "applying": self.screen(rows + "apply($s); return page();"),
            "applied": self.screen(rows + "staff(1, 8, 'staff-1'); apply($s); apply($s); return page();"),
            "applyingPart": self.screen(rows + "apply($s); return part();"),
            "appliedPart": self.screen(rows + "apply($s); apply($s); return part();"),
            "noPart": self.screen("shop([1 => 9]); return part();"),
        }
        folder = Path(tempfile.mkdtemp(prefix="stock-pages-"))
        self.addCleanup(shutil.rmtree, folder, True)
        (folder / "pages.json").write_text(json.dumps(pages), encoding="utf-8", newline="\n")
        done = subprocess.run(["node", str(SITE / "tests/browser/stock-sheet-unit.cjs"), str(folder / "pages.json")], cwd=ROOT, capture_output=True, text=True, encoding="utf-8", timeout=230)
        self.assertNotIn("SKIP:", done.stdout, "Playwright was not found")
        self.assertEqual(0, done.returncode, done.stdout[-4000:] + done.stderr[-2000:])
        self.assertNotIn("not ok", done.stdout)
        self.assertIn("all passed", done.stdout)

    # The page's script (FR-009).

    def page(self, load: str, answers: list, press: bool = False) -> dict:
        done = subprocess.run(["node", "-e", PAGE, str(SITE / "assets/stock-sheet.js"), load, json.dumps(answers), "press" if press else "wait"], capture_output=True, timeout=60)
        self.assertEqual(done.returncode, 0, done.stderr.decode(errors="replace")[:1500])
        return json.loads(done.stdout)

    def test_only_a_check_starts_by_itself(self) -> None:
        self.assertEqual(self.page("itself", [{"html": "first"}])["sent"], ["itself:1:true"])
        self.assertEqual([self.page(one, [])["sent"] for one in ("first", "next")], [[], []])

    def test_a_press_runs_every_batch_in_place_and_a_second_press_sends_nothing(self) -> None:
        got = self.page("first", [{"html": "next@first first"}, {"done": 100, "total": 120, "text": "100"}, {"done": 100, "total": 120, "text": "100"}, {"html": "first"}], True)
        self.assertEqual(got["sent"], ["first:start:true", "next:1:true,true", "next:1:true,true", "next:1:true,true"])
        self.assertEqual((got["waits"], got["kept"], got["focused"], got["html"]), ([0, 2000], 2, 2, "first"))

    def test_a_lost_answer_or_a_refusal_stops_it_and_says_so(self) -> None:
        self.assertEqual(self.page("next", ["refused"], True)["stopped"], [[False, "", False]])
        self.assertEqual(self.page("next", [], True)["stopped"], [[False, "", False]])
        self.assertEqual(self.page("first", [{"error": "Give a reason"}], True)["stopped"], [[False, "Give a reason", False]])

    def test_an_undo_pressed_during_an_apply_never_carries_the_apply_on(self) -> None:
        got = self.page("first@undo", [{"html": "next@apply first@undo"}, {"html": "wrong"}], True)
        self.assertEqual((got["sent"], got["html"]), (["first:start:true"], "next@apply first@undo"))

    def test_a_run_under_way_waits_for_a_busy_sheet_and_a_press_is_told(self) -> None:
        busy = {"error": "Try again in a moment.", "busy": True}
        got = self.page("next", [busy, busy, {"html": "first"}], True)
        self.assertEqual((len(got["sent"]), got["waits"], got["html"]), (3, [2000, 2000], "first"))
        got = self.page("next", [busy] * 9, True)
        self.assertEqual((len(got["sent"]), got["stopped"]), (6, [[False, "Try again in a moment.", False]]))
        got = self.page("first", [busy] * 9, True)
        self.assertEqual((len(got["sent"]), got["stopped"]), (1, [[False, "Try again in a moment.", False]]))

    def test_a_check_that_ends_by_itself_is_announced_and_moves_no_focus(self) -> None:
        got = self.page("itself", [{"html": "first", "said": "The sheet was checked."}])
        self.assertEqual((got["said"], got["focused"]), ("The sheet was checked.", 0))


ITEM = {"id": 7, "type": "simple", "virtual": False, "manage": True, "pooled": False, "shares": False,
        "source": "store", "figure": 4}


def workbook(rows: list[list[object]], parts: dict[str, bytes] | None = None, sheet: str | None = None) -> bytes:
    """A small workbook made without the code under test: a number as a number, anything else as text."""
    def cell(value: object) -> str:
        if isinstance(value, (int, float)):
            return f"<c><v>{value}</v></c>"
        return f'<c t="inlineStr"><is><t>{value}</t></is></c>'

    main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
    body = "".join("<row>" + "".join(cell(v) for v in row) + "</row>" for row in rows)
    files = {
        "xl/workbook.xml": f'<workbook {main} xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/'
                           'relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/></sheets></workbook>',
        "xl/_rels/workbook.xml.rels": '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/'
                                      'relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/>'
                                      "</Relationships>",
        "xl/worksheets/sheet1.xml": sheet or f"<worksheet {main}><sheetData>{body}</sheetData></worksheet>",
    }
    files.update(parts or {})
    out = io.BytesIO()
    with zipfile.ZipFile(out, "w", zipfile.ZIP_DEFLATED) as bundle:
        for name, content in files.items():
            bundle.writestr(name, content)
    return out.getvalue()


@unittest.skipUnless(PHP, "PHP is not on the path")
class StockSheet(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = Path(tempfile.mkdtemp(prefix="stock-sheet-"))
        self.addCleanup(shutil.rmtree, self.dir, True)

    def run_php(self, cases: list[dict]) -> list:
        script = self.dir / "run.php"
        script.write_text(RUN, encoding="utf-8", newline="\n")
        done = subprocess.run([PHP, "-d", "display_errors=stderr", "-d", "memory_limit=256M", str(script), str(SITE)], input=json.dumps(cases).encode(),
                              capture_output=True, timeout=120)
        self.assertEqual(done.returncode, 0, done.stderr.decode(errors="replace") + done.stdout.decode(errors="replace")[:500])
        return json.loads(done.stdout)

    def read(self, content: bytes, name: str) -> dict:
        path = self.dir / "upload"
        path.write_bytes(content)
        return self.run_php([{"do": "read", "path": str(path), "name": name}])[0]

    # The number in a cell.

    def test_a_counted_cell_reads_the_ways_people_write_a_whole_number(self) -> None:
        cells = {"12": 12, "0": 0, "007": 7, "١٢": 12, "۱۲": 12, " 12 ": 12, "\u00a012\t": 12, "10.0": 10, "999999": 999999,
                 "": None, "   ": None, "\u00a0": None}
        got = self.run_php([{"do": "number", "cell": cell} for cell in cells])
        self.assertEqual(dict(zip(cells, got)), cells)

    def test_a_cell_that_is_not_a_count_is_a_bad_number(self) -> None:
        cells = ["-1", "1.5", "1,000", "1,0", "12 pcs", "abc", "1000000", "99999999999999999999", "1 000", "+5", "1e3", "=5", "٫5", "10."]
        got = self.run_php([{"do": "number", "cell": cell} for cell in cells])
        self.assertEqual(dict(zip(cells, got)), dict.fromkeys(cells, False))

    # The header and the separators.

    def test_the_two_columns_are_found_in_any_case_and_order_and_the_rest_is_ignored(self) -> None:
        wanted = [{"place": "2", "sku": "A-1", "counted": "5"}]
        for text in ("sku,counted\nA-1,5\n", "Product, COUNTED ,Stock now,Sku\nSoap,5,9,A-1\n", "Quantity,SKU\n5,A-1\n",
                     "\ufeffSKU,Quantity,Counted\nA-1,9,5\n"):
            with self.subTest(text=text):
                self.assertEqual(self.read(text.encode(), "count.csv"), {"rows": wanted})

    def test_a_file_without_both_columns_is_refused(self) -> None:
        for text in ("SKU,Stock\nA,1\n", "Counted\n1\n", "", "A-1,5\n"):
            with self.subTest(text=text):
                self.assertEqual(self.read(text.encode(), "count.csv"), {"refused": "no_columns"})
        self.assertEqual(self.read(b"SKU,Counted,Counted\nA,1,2\n", "count.csv"), {"refused": "two_columns"})

    def test_a_csv_may_be_separated_by_a_comma_a_semicolon_or_a_tab(self) -> None:
        for mark in (",", ";", "\t"):
            text = mark.join(["SKU", "Product", "Counted"]) + "\r\n" + mark.join(["A-1", '"Soap, 2; big"', "5"]) + "\r\n\r\n" + mark.join(["B", "x", ""])
            with self.subTest(mark=mark):
                self.assertEqual(self.read(text.encode(), "count.csv"),
                                 {"rows": [{"place": "2", "sku": "A-1", "counted": "5"}, {"place": "4", "sku": "B", "counted": ""}]})

    def test_a_workbook_is_read_by_the_same_two_columns(self) -> None:
        got = self.read(workbook([["Product", "Counted", "SKU"], ["Soap", 10.0, "007"], ["Oil", "٣", "B"]]), "Count.XLSX")
        self.assertEqual(got, {"rows": [{"place": "2", "sku": "007", "counted": "10"}, {"place": "3", "sku": "B", "counted": "٣"}]})

    # The limits on a file.

    def test_a_file_over_two_megabytes_is_refused(self) -> None:
        self.assertEqual(self.read(b"SKU,Counted\n" + b"A,1\n" + b" " * (2 * 1024 * 1024), "count.csv"), {"refused": "too_big"})

    def test_a_file_over_five_thousand_rows_is_refused(self) -> None:
        def csv(rows: int) -> bytes:
            return ("SKU,Counted\n" + "".join(f"S{i},1\n" for i in range(rows))).encode()

        self.assertEqual(len(self.read(csv(5000), "count.csv")["rows"]), 5000)
        self.assertEqual(self.read(csv(5001), "count.csv"), {"refused": "too_many_rows"})
        rows = [["SKU", "Counted"]] + [[f"S{i}", 1] for i in range(5001)]
        self.assertEqual(self.read(workbook(rows), "count.xlsx"), {"refused": "too_many_rows"})

    def test_a_workbook_that_unpacks_to_over_25_megabytes_is_refused(self) -> None:
        rows = [["SKU", "Counted"], ["A", 1]]
        small = workbook(rows, {"xl/media/a.bin": b"0" * (24 * 1024 * 1024)})
        self.assertIn("rows", self.read(small, "count.xlsx"))
        large = workbook(rows, {"xl/media/a.bin": b"0" * (13 * 1024 * 1024), "xl/media/b.bin": b"0" * (13 * 1024 * 1024)})
        self.assertLess(len(large), 2 * 1024 * 1024)
        self.assertEqual(self.read(large, "count.xlsx"), {"refused": "too_large_unpacked"})
        many = workbook(rows, {f"xl/media/{i}.bin": b"" for i in range(600)})
        self.assertEqual(self.read(many, "count.xlsx"), {"refused": "too_large_unpacked"})

    def test_a_workbook_with_an_entity_or_another_encoding_is_refused(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        secret = self.dir / "secret.txt"
        secret.write_text("SECRET", encoding="utf-8")
        body = f'<worksheet {main}><sheetData><row><c t="inlineStr"><is><t>SKU</t></is></c><c t="inlineStr"><is><t>Counted</t></is></c></row><row><c t="inlineStr"><is><t>&x;</t></is></c></row></sheetData></worksheet>'
        doctype = f'<!DOCTYPE a [<!ENTITY x SYSTEM "{secret.as_uri()}">]>'
        for sheet in (doctype + body, doctype.replace("DOCTYPE", "doctype") + body):
            self.assertEqual(self.read(workbook([], sheet=sheet), "count.xlsx"), {"refused": "unreadable"})
        hidden = {"xl/sharedStrings.xml": ('<?xml version="1.0" encoding="UTF-16"?>' + doctype + "<sst/>").encode("utf-16")}
        self.assertEqual(self.read(workbook([["SKU", "Counted"]], hidden), "count.xlsx"), {"refused": "unreadable"})
        named = {"xl/sharedStrings.xml": b'<?xml version="1.0" encoding="UTF-7"?><sst/>'}
        self.assertEqual(self.read(workbook([["SKU", "Counted"]], named), "count.xlsx"), {"refused": "unreadable"})

    def test_a_cell_far_to_the_right_is_refused_before_the_row_is_filled_up_to_it(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        for reference in ("XFD1", "ZZZZZZZ1", "&#65;AAAAAA1"):
            sheet = f'<worksheet {main}><sheetData><row><c r="{reference}"><v>1</v></c></row></sheetData></worksheet>'
            with self.subTest(reference=reference):
                self.assertEqual(self.read(workbook([], sheet=sheet), "count.xlsx"), {"refused": "unreadable"})

    def test_many_rows_with_one_far_cell_are_refused_before_they_take_the_memory(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        def sheet(row: str, times: int) -> bytes:
            return workbook([], sheet=f"<worksheet {main}><sheetData>{row * times}</sheetData></worksheet>")
        far = sheet('<row><c r="ZZ1"><v>1</v></c></row>', 20000)
        self.assertLess(len(far), 96 * 1024)
        self.assertEqual(self.read(far, "count.xlsx"), {"refused": "too_large_unpacked"})
        for place in ("DA1", "z1z", "1ZZ"):
            with self.subTest(place=place):
                self.assertEqual(self.read(sheet(f'<row><c s="1" r="{place}"><v>1</v></c></row>', 3), "count.xlsx"), {"refused": "too_large_unpacked"})
        self.assertEqual(self.read(sheet('<row r="1"/>', 20000), "count.xlsx"), {"refused": "too_many_rows"})
        # The most that passes, in the usual 256 MB: the reader answers, whatever it answers.
        self.assertEqual(self.read(sheet('<row><c r="CZ1"><v>1</v></c></row>', 9999), "count.xlsx"), {"refused": "too_many_rows"})

    def test_a_second_tab_with_other_columns_is_refused_in_its_own_words(self) -> None:
        main = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        types = "http://schemas.openxmlformats.org"
        def book(second: str) -> bytes:
            cells = "".join(f'<c t="inlineStr"><is><t>{one}</t></is></c>' for one in second.split(","))
            return workbook([["SKU", "Counted"], ["A", 1]], {
                "xl/workbook.xml": f'<workbook {main} xmlns:r="{types}/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId1"/><sheet name="Notes" sheetId="2" r:id="rId2"/></sheets></workbook>'.encode(),
                "xl/_rels/workbook.xml.rels": f'<Relationships xmlns="{types}/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="worksheets/sheet2.xml"/></Relationships>'.encode(),
                "xl/worksheets/sheet2.xml": f"<worksheet {main}><sheetData><row>{cells}</row><row>{cells}</row></sheetData></worksheet>".encode()})
        self.assertEqual(self.read(book("Name,Phone"), "count.xlsx"), {"refused": "other_tab"})

    def test_a_guarded_sku_in_a_csv_is_read_back_as_it_was(self) -> None:
        skus = ["-AB1", "=X", "+1", "@a", "AB'1"]
        text = self.run_php([{"do": "csv", "header": ["SKU", "Counted"], "rows": [[one, 1] for one in skus]}])[0]
        self.assertIn("'-AB1", text)
        self.assertEqual([one["sku"] for one in self.read(text.encode(), "count.csv")["rows"]], skus)
        self.assertEqual(self.read(b"SKU,Counted\n'AB1,1\n''-A,1\n", "count.csv")["rows"][0]["sku"], "'AB1")

    def test_a_file_that_is_not_what_its_name_says_is_refused(self) -> None:
        self.assertEqual(self.read(b"SKU,Counted\nA,1\n", "count.xlsx"), {"refused": "unreadable"})
        self.assertEqual(self.read(b"PK\x03\x04 broken", "count.xlsx"), {"refused": "unreadable"})
        self.assertEqual(self.read(workbook([["SKU", "Counted"], ["A", 1]]), "count.csv"), {"refused": "wrong_type"})
        for name in ("count.xls", "count.php", "count", "count.csv.php"):
            self.assertEqual(self.read(b"SKU,Counted\nA,1\n", name), {"refused": "wrong_type"})

    # The files the store writes.

    def test_a_written_workbook_reads_back_with_its_text_unchanged(self) -> None:
        header = ["SKU", "Product", "Stock now", "Held for open orders", "Counted"]
        rows = [["00123", "=1+1 & <b>\"x\"</b>", None, 0, None], ["1E5", "صابون - أحمر", 12, 3, None], ["-5", " two  spaces\u0001 ", 0, 1, None]]
        got = self.run_php([{"do": "workbook", "path": str(self.dir / "out.xlsx"), "header": header, "rows": rows}])[0]
        self.assertEqual(got["header"], header)
        cells = [(row["cells"] + [""] * 5)[:5] for row in got["rows"]]
        self.assertEqual(cells, [["00123", "=1+1 & <b>\"x\"</b>", "", "0", ""], ["1E5", "صابون - أحمر", "12", "3", ""],
                                 ["-5", " two  spaces ", "0", "1", ""]])
        with zipfile.ZipFile(self.dir / "out.xlsx") as bundle:
            sheet = bundle.read("xl/worksheets/sheet1.xml").decode()
            self.assertIsNone(bundle.testzip())
        self.assertNotIn("<f", sheet)
        self.assertIn('t="inlineStr"', sheet)

    def test_a_written_csv_guards_a_cell_a_spreadsheet_would_run(self) -> None:
        cells = ["=1+1", "+1", "-1", "@a", "\ta", "\ra", "\na", "a=b", "00123"]
        text = self.run_php([{"do": "csv", "header": ["SKU", "Counted"], "rows": [[cell, -3] for cell in cells]}])[0]
        self.assertTrue(text.startswith("\ufeffSKU,Counted"))
        for cell in cells[:7]:
            self.assertIn("'" + cell, text)
        self.assertNotIn("'a=b", text)
        self.assertNotIn("'00123", text)
        self.assertIn("00123,-3", text)

    # When counting started.

    def test_the_counting_time_is_the_stores_own_and_within_seven_days(self) -> None:
        now = 1766664000  # 25 December 2025, 12:00 UTC, 14:00 in Cairo.
        cases = {"2025-12-25T14:00": now, "2025-12-25T13:59:30": now - 30, "2025-12-18T14:00:00": now - 7 * 86400,
                 "2025-12-25T14:01": "future", "2025-12-18T13:59:59": "too_old", "": "no_time", "yesterday": "no_time",
                 "2025-02-31T10:00": "no_time"}
        got = self.run_php([{"do": "started", "typed": typed, "now": now} for typed in cases])
        self.assertEqual(dict(zip(cases, got)), cases)

    # The kinds of row.

    def test_only_what_holds_its_own_stock_has_a_row(self) -> None:
        cases = [({}, "row"), ({"virtual": True}, "not_stocked"), ({"type": "grouped"}, "not_stocked"), ({"type": "external"}, "not_stocked"),
                 ({"type": "variation"}, "row"), ({"type": "variation", "manage": False}, "row"),
                 ({"type": "variation", "manage": False, "pooled": True}, "on_product"), ({"type": "variation", "pooled": True}, "row"),
                 ({"type": "variable", "manage": False}, "has_variations"), ({"type": "variable"}, "has_variations"),
                 ({"type": "variable", "shares": True}, "row")]
        got = self.run_php([{"do": "place", "item": ITEM | change} for change, _ in cases])
        self.assertEqual(got, [wanted for _, wanted in cases])

    def judge(self, count: object = 6, repeated: bool = False, matches: int = 1, item: dict | None = None, moved: int = 0, staff: bool = False) -> dict:
        case = {"do": "kind", "count": count, "repeated": repeated, "matches": matches, "item": item, "moved": moved, "staff": staff}
        return self.run_php([case])[0]

    def test_each_row_is_one_of_the_kinds(self) -> None:
        none = ITEM | {"figure": None}
        cases = [
            ({"item": ITEM}, ("change", 6, False)),
            ({"item": ITEM, "count": 4}, ("same", 4, False)),
            ({"item": ITEM, "count": 0}, ("zero", 0, False)),
            ({"item": none}, ("first", 6, False)),
            ({"item": none, "count": 0}, ("zero", 0, False)),
            ({"item": ITEM, "count": None}, ("blank", None, False)),
            ({"item": ITEM, "count": False}, ("bad", None, False)),
            ({"item": ITEM, "repeated": True}, ("repeated", None, False)),
            ({"item": ITEM, "repeated": True, "count": None}, ("repeated", None, False)),
            ({"matches": 0}, ("unknown", None, False)),
            ({"matches": 2}, ("shared", None, False)),
            ({"item": ITEM | {"source": "erp"}}, ("erp", None, False)),
            ({"item": ITEM | {"type": "variation", "manage": False, "pooled": True}}, ("on_product", None, False)),
            ({"item": ITEM | {"type": "variable"}}, ("has_variations", None, False)),
            ({"item": ITEM | {"virtual": True}}, ("not_stocked", None, False)),
            ({"item": ITEM, "staff": True}, ("staff", None, False)),
        ]
        for case, (kind, becomes, recount) in cases:
            with self.subTest(case=case):
                self.assertEqual(self.judge(**case), {"kind": kind, "becomes": becomes, "recount": recount})

    def test_what_sold_since_the_count_comes_off_it_and_never_below_nothing(self) -> None:
        self.assertEqual(self.judge(count=10, item=ITEM, moved=-2), {"kind": "change", "becomes": 8, "recount": False})
        self.assertEqual(self.judge(count=10, item=ITEM, moved=3), {"kind": "change", "becomes": 13, "recount": False})
        self.assertEqual(self.judge(count=2, item=ITEM, moved=-3), {"kind": "zero", "becomes": 0, "recount": True})
        self.assertEqual(self.judge(count=3, item=ITEM, moved=-3), {"kind": "zero", "becomes": 0, "recount": False})
        self.assertEqual(self.judge(count=0, item=ITEM, moved=2), {"kind": "change", "becomes": 2, "recount": False})

    # The permission.

    def test_the_permission_is_given_once_and_a_later_removal_is_kept(self) -> None:
        first, second = self.run_php([{"do": "grant", "removed": []}, {"do": "grant", "removed": ["shop_manager"]}])
        self.assertEqual(first, {"administrator": {"mizzey_stock_sheet": True}, "shop_manager": {"mizzey_stock_sheet": True}, "editor": []})
        self.assertEqual(second["shop_manager"], [])

    def test_every_request_refuses_a_user_without_the_permission(self) -> None:
        handlers = [("render", []), ("download", []), ("upload", []), ("check", []), ("discard", []),
                    ("apply", []), ("undo", []), ("bulkDownload", ["/", "mizzey_stock_sheet", [1]])]
        got = self.run_php([{"do": "request", "handler": name, "args": args, "caps": ["edit_products", "manage_woocommerce"]}
                            for name, args in handlers])
        self.assertEqual(got, [["403", []]] * len(handlers))

    def test_every_request_that_changes_something_asks_for_its_own_nonce(self) -> None:
        handlers = ["download", "upload", "check", "discard", "apply", "undo"]
        got = self.run_php([{"do": "request", "handler": name, "args": [], "caps": ["mizzey_stock_sheet"], "stale": True} for name in handlers])
        self.assertEqual(got, [["nonce", [f"mizzey_stock_sheet_{name}"]] for name in handlers])

    def test_the_sheet_changes_stock_only_through_the_count_and_its_undo(self) -> None:
        for file in sorted((SITE / "src/Stock/Sheet").glob("*.php")):
            text = file.read_text(encoding="utf-8")
            for call in ("set_stock_quantity", "wc_update_product_stock", "update_post_meta", "->save(", "StockWriteGuard", "move_uploaded_file", "->set(", "->move(", "->adjust("):
                self.assertNotIn(call, text, file.name)
            self.assertEqual("StoreStockSource()" in text, file.name == "SheetApply.php", file.name)


if __name__ == "__main__":
    unittest.main()
