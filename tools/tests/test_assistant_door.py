"""The door of the assistant connection (specs/065, slice 1): the address, the key, the narrowed task and the record.

The classes run in plain PHP with stand-ins for WordPress and for the database, so what is judged here is the code's own
decisions. The real requests are t200's (mizzey-site/tests/integration/t200-assistant-door.php).
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

HARNESS = r"""
namespace {
    define('ABSPATH', __DIR__);
    define('ARRAY_A', 'ARRAY_A');
    define('DAY_IN_SECONDS', 86400);
    define('HOUR_IN_SECONDS', 3600);
    error_reporting(E_ALL);
    set_error_handler(static function ($no, $text, $file, $line) { throw new \ErrorException($text, 0, $no, $file, $line); });

    final class T {
        public static array $options = ['mizzey_assistant_on' => 'yes', 'mizzey_assistant_schema' => '2'];
        public static array $hooks = [];
        public static array $claimed = [];
        public static bool $capable = false;
        public static array $users = [];
        public static int $current = 0;
        public static array $filters = [];
        public static array $routes = [];
        public static array $abilities = [];
        public static array $categories = [];
        public static array $staff = [];
        public static array $logged = [];
        public static array $counted = [];
        public static array $refusals = [];
        public static array $refuse = [];
        public static string $environment = 'local';
        public static bool $ssl = true;
        public static bool $second = true;
        public static array $pending = [];
        public static array $seen = [];
        /** Accounts WP 2FA does not ask a second step of: none pending, none finished. */
        public static array $excluded = [];
        public static array $order = [];
    }
    class WP_User {
        public string $user_login;
        public string $user_pass = 'hash:old';
        public function __construct(public int $ID, public array $roles, public array $caps, public array $allcaps) { $this->user_login = 'staff' . $ID; }
        public function add_cap($cap) { $this->caps[$cap] = true; $this->allcaps[$cap] = true; }
        public function remove_cap($cap) { unset($this->caps[$cap], $this->allcaps[$cap]); }
        public function exists() { return $this->ID > 0; }
    }
    class WP_Error {
        public function __construct(public $code = '', public $message = '', public $data = []) {}
        public function get_error_code() { return $this->code; }
        public function get_error_message() { return $this->message; }
    }
    class WP_REST_Response {
        public array $headers = [];
        public function __construct(public $data = null, public int $status = 200) {}
        public function header($k, $v) { $this->headers[$k] = $v; }
    }
    class WP_REST_Request {
        public function __construct(private string $method, private array $headers, private string $body, private string $route = '/mizzey/v1/assistant') {}
        public function get_route() { return $this->route; }
        public function get_method() { return $this->method; }
        public function get_header($k) { return $this->headers[strtolower(str_replace('_', '-', $k))] ?? null; }
        public function get_body() { return $this->body; }
    }
    class WP_Ability {
        public function __construct(public string $name, public array $args) {}
        public function get_name() { return $this->name; }
        public function get_category() { return $this->args['category']; }
        public function validate_input($input = null) {
            $schema = $this->args['input_schema'];
            foreach ((array) $input as $k => $v) {
                if (! isset($schema['properties'][$k])) { return new WP_Error('ability_invalid_input', "SECRET {$k}"); }
                $enum = $schema['properties'][$k]['enum'] ?? null;
                if ($enum !== null && ! in_array($v, $enum, true)) { return new WP_Error('ability_invalid_input', "SECRET {$k}"); }
            }
            return true;
        }
        public function execute($input = null) {
            if (($this->args['permission_callback'])($input) !== true) { return new WP_Error('ability_invalid_permissions', 'no'); }
            // WordPress catches what a callback throws and answers an error that holds the message.
            try { return ($this->args['execute_callback'])($input); } catch (\Throwable $e) { return new WP_Error('ability_callback_exception', 'SECRET ' . $e->getMessage()); }
        }
    }
    final class WP_Abilities_Registry {
        public static function get_instance() { return new self(); }
        public function is_registered($name) { return isset(T::$abilities[$name]); }
        public function register($name, $args) {
            if (isset(T::$abilities[$name]) || ! isset(T::$categories[$args['category']])) { throw new \LogicException('registered twice, or with no category: ' . $name); }
            return T::$abilities[$name] = new WP_Ability($name, $args);
        }
    }
    final class WP_Ability_Categories_Registry {
        public static function get_instance() { return new self(); }
        public function is_registered($slug) { return isset(T::$categories[$slug]); }
        public function register($slug, $args) {
            if (isset(T::$categories[$slug])) { throw new \LogicException('registered twice: ' . $slug); }
            T::$categories[$slug] = $args;
        }
    }
    function wp_get_ability($name) { return T::$abilities[$name] ?? null; }
    function __($t, $d = '') { return $t; }
    function get_option($k, $d = false) { return T::$options[$k] ?? $d; }
    function update_option($k, $v, $a = null) { T::$options[$k] = $v; return true; }
    function wp_get_environment_type() { return T::$environment; }
    function wp_date($f, $t = null) { return (new DateTime('@' . ($t ?? time())))->setTimezone(new DateTimeZone('Africa/Cairo'))->format($f); }
    function get_userdata($id) { return T::$users[$id] ?? false; }
    function get_current_user_id() { return T::$current; }
    function wp_set_current_user($id) {
        T::$current = $id;
        // What listens for the new user, and what it could do at that moment.
        T::$capable = T::$capable || ($id === 1 && user_can($id, 'manage_options'));
    }
    function wp_check_password($p, $hash) { return 'hash:' . $p === $hash; }
    function add_option($k, $v = '', $x = '', $a = null) { if (isset(T::$options[$k])) { return false; } T::$options[$k] = $v; T::$order[] = "option:{$k}:" . json_encode($a); return true; }
    function get_transient($k) { return false; }
    function set_transient(...$a) { T::$order[] = 'install failed'; }
    function wp_cache_delete(...$a) {}
    function dbDelta($sql) {}
    function fire($h, ...$a) { foreach (T::$hooks[$h] ?? [] as [$f, $n]) { $f(...array_slice($a, 0, $n)); } }
    function user_can($user, $cap) {
        $user = $user instanceof WP_User ? $user : get_userdata($user);
        if (! $user) { return false; }
        $all = $user->allcaps;
        foreach (T::$filters['user_has_cap'] ?? [] as $f) { $all = $f($all, [$cap], [$cap, $user->ID], $user); }
        return ! empty($all[$cap]);
    }
    function current_user_can($cap) { return user_can(T::$current, $cap); }
    function add_filter($h, $f, $p = 10, $n = 1) { T::$filters[$h][] = $f; return true; }
    function add_action($h, $f, $p = 10, $n = 1) { T::$hooks[$h][] = [$f, $n]; return true; }
    function remove_filter($h, $f, $p = 10) { T::$filters[$h] = array_values(array_filter(T::$filters[$h] ?? [], static fn ($g) => $g !== $f)); return true; }
    function is_wp_error($x) { return $x instanceof WP_Error; }
    function is_ssl() { return T::$ssl; }
    function home_url($p = '') { return 'https://shop.example' . $p; }
    function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
    function get_bloginfo($k = '') { return 'Mizzey'; }
    function wp_json_encode($v, $f = 0) { return json_encode($v, $f); }
    function wp_strip_all_tags($s) { return strip_tags($s); }
    function number_format_i18n($n) { return number_format($n); }
    function register_rest_route($ns, $r, $a) { T::$routes["/{$ns}{$r}"] = $a; }
    function wp_next_scheduled($e) { return 1; }
    function wp_schedule_event(...$a) {}
    function wc_get_logger() { return new class { public function __call($level, $a) { T::$logged[] = $a; } }; }

    /** The database: the rows are arrays, and only the statements the classes send are understood. */
    final class FakeDb {
        public string $prefix = 'wp_';
        public int $insert_id = 0;
        public array $rows = ['wp_mizzey_assistant_calls' => [], 'wp_mizzey_assistant_approvals' => []];
        public array $days = [];
        public array $sent = [];
        public bool $broken = false;
        public $between = null;
        public function suppress_errors($s = true) { return false; }
        public function prepare($sql, ...$a) { $this->sent[] = [$sql, $a]; return [$sql, $a]; }
        public function query($q) {
            if ($this->broken) { return false; }
            [$sql, $a] = $q;
            if (str_contains($sql, 'ON DUPLICATE KEY UPDATE')) {
                $new = ! isset($this->days[$a[0]]);
                $mine = $this->days[$a[0]] = ($this->days[$a[0]] ?? 0) + 1;
                // Another call comes now, on a connection of its own: this one's insert_id is not touched by it.
                if ($this->between) { $f = $this->between; $this->between = null; $f(); }
                $this->insert_id = $new ? 0 : $mine;
                return $new ? 1 : 2;
            }
            if (str_starts_with($sql, 'DELETE')) { return 0; }
            throw new \RuntimeException('not understood: ' . $sql);
        }
        public function insert($t, $row, $f = null) {
            if ($this->broken) { return false; }
            T::$order[] = 'row:' . ($row['outcome'] ?? '');
            $row['id'] = $this->insert_id = count($this->rows[$t]) + 1;
            $this->rows[$t][$row['id']] = $row;
            return 1;
        }
        public function update($t, $set, $where, $a = null, $b = null) {
            $n = 0;
            foreach ($this->rows[$t] as $id => $row) {
                foreach ($where as $k => $v) { if ((string) $row[$k] !== (string) $v) { continue 2; } }
                $this->rows[$t][$id] = array_merge($row, $set); $n++;
            }
            if ($t === 'wp_mizzey_assistant_calls') { T::$order[] = 'completed'; }
            return $n;
        }
        public function delete($t, $where, $f = null) {
            $n = 0;
            foreach ($this->rows[$t] as $id => $row) {
                foreach ($where as $k => $v) { if ((string) $row[$k] !== (string) $v) { continue 2; } }
                unset($this->rows[$t][$id]); $n++;
            }
            return $n;
        }
        public function get_row($q, $o = null) {
            foreach ($this->rows['wp_mizzey_assistant_approvals'] as $row) { if ($row['key_hash'] === $q[1][0]) { return $row; } }
            return null;
        }
        public function get_results($q, $o = null) {
            return array_values(array_filter($this->rows['wp_mizzey_assistant_approvals'], static fn ($r) => (int) $r['user_id'] === (int) $q[1][0]));
        }
        public function calls(): array { return array_values($this->rows['wp_mizzey_assistant_calls']); }
    }
    $wpdb = new FakeDb();
}
namespace MizzeySite\Security {
    final class TwoFactor {
        public static function active(): bool { return \T::$second; }
        public static function pending(\WP_User $u): bool { return in_array($u->ID, \T::$pending, true); }
        public static function finished(\WP_User $u): bool { return \T::$second && ! in_array($u->ID, \T::$pending, true) && ! in_array($u->ID, \T::$excluded, true); }
    }
    final class WindowCounter {
        public static function claim(string $key, int $now, int $until): bool {
            if ((\T::$claimed[$key] ?? 0) > $now) { return false; }
            \T::$claimed[$key] = $until;
            return true;
        }
    }
    final class StaffActivityLog {
        public static function assistantFailed(int $id, string $reason): void { \T::$staff[] = ['failed', $id, $reason]; }
        public static function assistantRefused(\WP_User $u, string $task, string $reason, string $reference): void { \T::$staff[] = ['refused', $u->ID, $task, $reason, $reference]; }
    }
    final class RequestLimits {
        public const ASSISTANT = 'assistant_calls';
        public const ASSISTANT_DAY = 'assistant_calls_day';
        public const ASSISTANT_KEYS = 'assistant_failed_keys';
        public const ASSISTANT_ORDERS = 'assistant_orders_opened';
        public const ASSISTANT_ORDERS_DAY = 'assistant_orders_opened_day';
        public const ASSISTANT_SEARCHES = 'assistant_order_searches';
        public const ASSISTANT_SEARCHES_DAY = 'assistant_order_searches_day';
    }
    final class Limiter {
        public static function attempt(string $n, ?string $id = null, ?int $now = null): LimitVerdict {
            \T::$counted[] = [$n, $id];
            return isset(\T::$refuse[$n]) ? LimitVerdict::refuse(\T::$refuse[$n]) : LimitVerdict::serve();
        }
        public static function check(string $n, ?string $id = null, ?int $now = null): LimitVerdict {
            return isset(\T::$refuse[$n]) ? LimitVerdict::refuse(\T::$refuse[$n]) : LimitVerdict::serve();
        }
        public static function identity(Limit $l, ?string $id): string { return (string) $id; }
        public static function counter(Limit $l, string $v): string { return "{$l->name}|{$v}"; }
    }
    final class RefusalLog {
        public static function record(string $limit, string $key, int $now): void { \T::$refusals[] = [$limit, $key]; }
    }
    final class LimitSettings {
        public static function get(string $n): ?Limit {
            return ['assistant_calls' => new Limit($n, Limit::ACCOUNT, 60, 60, 'x'), 'assistant_calls_day' => new Limit($n, Limit::ACCOUNT, 2000, 86400, 'x'),
                'assistant_orders_opened' => new Limit($n, Limit::ACCOUNT, 100, 3600, 'x'), 'assistant_orders_opened_day' => new Limit($n, Limit::ACCOUNT, 300, 86400, 'x'),
                'assistant_order_searches' => new Limit($n, Limit::ACCOUNT, 60, 3600, 'x'), 'assistant_order_searches_day' => new Limit($n, Limit::ACCOUNT, 300, 86400, 'x')][$n] ?? null;
        }
    }
}
namespace MizzeySite\Roles { final class MarketingRole { public const ROLE = 'mizzey_marketing'; } }
namespace MizzeySite\Stock { final class StockFeedRoute { public const ROLE = 'mizzey_stock_feed'; public const CAP = 'mizzey_feed_stock'; } }
namespace {
    use MizzeySite\Assistant\{Endpoint, Keys, Record, Runner, Task, Tasks, Words};
    use MizzeySite\Roles\AssistantCapability;

    foreach (['Security/Limit', 'Security/LimitVerdict', 'Roles/AssistantCapability', 'Assistant/Words', 'Assistant/Tables', 'Assistant/Keys', 'Assistant/Record', 'Assistant/Task', 'Assistant/Task/WhatCanYouDo', 'Orders/StatusModel', 'Assistant/CustomerText', 'Assistant/OrdersOpened', 'Assistant/OrderView', 'Assistant/Task/FindOrders', 'Assistant/Task/ShowOrder', 'Assistant/Task/OrdersNeedingAction', 'Assistant/Tasks', 'Assistant/Runner', 'Assistant/Endpoint'] as $f) {
        require $src . '/' . $f . '.php';
    }

    /** A task that changes, since the store has none yet. */
    final class FakeChange implements Task {
        public static int $ran = 0;
        public static $does = null;
        public function name(): string { return 'fake_change'; }
        public function kind(): string { return Task::CHANGES; }
        public function permissions(): array { return ['edit_shop_orders']; }
        public function destructive(): bool { return true; }
        public function inputs(): array { return ['order' => ['type' => 'integer'], 'phone' => ['type' => 'string'], 'email' => ['type' => 'string'], 'search' => ['type' => 'string']]; }
        public function before(array $input): array { return [['object' => 'order:7', 'field' => 'status', 'before' => 'processing']]; }
        public function run(array $input, string $language): array {
            T::$order[] = 'task';
            self::$ran++;
            T::$seen = ['edit' => current_user_can('edit_shop_orders'), 'manage' => current_user_can('manage_options'), 'use' => current_user_can('mizzey_use_assistant'), 'user' => get_current_user_id()];
            return self::$does ? (self::$does)($input) : ['text' => 'RETURNED DATA', 'orders' => [7], 'changes' => [['object' => 'order:7', 'field' => 'status', 'before' => 'processing', 'after' => 'shipped']]];
        }
    }
    function with_fake(): void {
        $p = new ReflectionProperty(Tasks::class, 'tasks');
        $p->setValue(null, [...Tasks::all(), new FakeChange()]);
    }
    function staff(int $id, array $roles = ['shop_manager'], bool $allowed = true, array $caps = ['edit_shop_orders' => true, 'manage_options' => true]): WP_User {
        $u = new WP_User($id, $roles, [], $caps);
        if ($allowed) { $u->add_cap('mizzey_use_assistant'); }
        return T::$users[$id] = $u;
    }
    /** A key, of a test or (as slice 3 will make them) of an app that may change. */
    function key_of(int $id, bool $reads = true, int $life = 86400): string { return (string) Keys::make($id, $reads ? 'test' : 'claude', $life, $reads); }
    function send($body, ?string $key, array $headers = [], string $method = 'POST'): array {
        $h = ['content-type' => 'application/json'] + array_change_key_case($headers);
        if ($key !== null) { $h['authorization'] = 'Bearer ' . $key; }
        $r = Endpoint::handle(new WP_REST_Request($method, $h, is_string($body) ? $body : json_encode($body)));
        return ['status' => $r->status, 'body' => json_decode(json_encode($r->data), true), 'headers' => $r->headers];
    }
    function rpc(string $method, array $params = [], $id = 1): array { return ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method] + ($params ? ['params' => $params] : []); }
    function call(string $name, array $args = []): array { return rpc('tools/call', ['name' => $name, 'arguments' => (object) $args]); }
"""


def run(code: str) -> object:
    script = "$src = " + json.dumps(SRC.as_posix()) + ";\n"
    head, sep, tail = HARNESS.partition("namespace {\n    define")
    php = "<?php\ndeclare(strict_types=1);\n" + sep + tail + "\n" + code + "\n}\n"
    php = php.replace("    foreach (['Security/Limit'", "    " + script + "    foreach (['Security/Limit'")
    done = subprocess.run(["php"], input=php, capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError((done.stdout + done.stderr)[-2500:])
    try:
        return json.loads(done.stdout)
    except json.JSONDecodeError as error:
        raise AssertionError(done.stdout[-2500:]) from error


MODERN = "2026-07-28"
META = "['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) []]]"


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheSwitch(unittest.TestCase):
    def test_fr004_off_by_default_no_address_is_registered(self) -> None:
        out = run("""
            $try = static function (): array { T::$routes = []; Endpoint::routes(); return array_keys(T::$routes); };
            $on = $try(); unset(T::$options['mizzey_assistant_on']); $default = $try();
            T::$options['mizzey_assistant_on'] = 'yes'; define('MIZZEY_ASSISTANT_OFF', true); $constant = $try();
            echo json_encode([$on, $default, $constant, Endpoint::on()]);""")
        self.assertEqual([["/mizzey/v1/assistant"], [], [], False], out)

    def test_fr004_a_key_is_refused_while_the_connection_is_off(self) -> None:
        out = run("staff(1); $k = key_of(1); T::$options['mizzey_assistant_on'] = 'no'; echo json_encode(send(call('what_can_you_do'), $k));")
        self.assertEqual(404, out["status"])
        self.assertEqual("rest_no_route", out["body"]["code"])

    def test_fr001_the_address_is_not_in_the_rest_index(self) -> None:
        self.assertIs(False, run("Endpoint::routes(); echo json_encode(T::$routes['/mizzey/v1/assistant']['show_in_index']);"))


    def test_the_switch_is_saved_as_off_when_the_tables_are_made(self) -> None:
        out = run("""use MizzeySite\Assistant\Tables;
            $db = static fn () => new class { public $prefix = 'wp_'; public function prepare($s, ...$a) { return [$s, $a]; } public function esc_like($t) { return $t; } public function get_charset_collate() { return ''; }
                public function get_var($q) { return str_starts_with($q[0], 'SHOW') ? $q[1][0] : 1; } };
            $wpdb = $db(); $r = [];
            foreach ([null, 'yes'] as $was) { T::$options = $was ? ['mizzey_assistant_on' => $was, 'mizzey_assistant_schema' => '1'] : []; T::$order = []; Tables::install(); $r[] = [T::$options, T::$order]; }
            echo json_encode($r);""".replace("use MizzeySite\\Assistant\\Tables;", "").replace("Tables::install", "\\MizzeySite\\Assistant\\Tables::install"))
        self.assertEqual([{"mizzey_assistant_on": "no", "mizzey_assistant_schema": "2"}, ["option:mizzey_assistant_on:true"]], out[0])
        self.assertEqual([{"mizzey_assistant_on": "yes", "mizzey_assistant_schema": "2"}, []], out[1], "a site that has it on keeps it on")

@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheDoor(unittest.TestCase):
    def test_fr001_get_and_delete_answer_405(self) -> None:
        out = run("staff(1); $k = key_of(1); echo json_encode([send('', $k, [], 'GET'), send('', $k, [], 'DELETE')]);")
        self.assertEqual([405, 405], [o["status"] for o in out])
        self.assertEqual("POST", out[0]["headers"]["Allow"])

    def test_fr001_https_only_except_on_a_local_site(self) -> None:
        out = run("staff(1); $k = key_of(1); T::$ssl = false; $a = send(rpc('ping'), $k); T::$environment = 'staging'; $b = send(rpc('ping'), $k); echo json_encode([$a['status'], $b['status']]);")
        self.assertEqual([200, 403], out)

    def test_fr002_the_first_exchange_of_the_two_older_revisions(self) -> None:
        out = run("""staff(1); $k = key_of(1); $r = [];
            foreach (['2025-06-18', '2025-11-25', '2024-11-05'] as $v) {
                $a = send(rpc('initialize', ['protocolVersion' => $v, 'capabilities' => (object) [], 'clientInfo' => ['name' => 'x', 'version' => '1']]), $k);
                $n = send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $k, ['MCP-Protocol-Version' => '2025-11-25']);
                $r[] = [$a['status'], $a['body']['result']['protocolVersion'], array_keys($a['body']['result']['capabilities']), $n['status'], $n['body'], array_filter(array_keys($a['headers']), static fn ($h) => stripos($h, 'session') !== false)];
            }
            echo json_encode($r);""")
        self.assertEqual([200, "2025-06-18", ["tools"], 202, None, []], out[0])
        self.assertEqual("2025-11-25", out[1][1])
        self.assertEqual("2025-11-25", out[2][1], "a revision it does not speak is answered with one it does")

    def test_fr002_the_first_exchange_of_the_newest_revision(self) -> None:
        out = run(f"""staff(1); $k = key_of(1); $h = ['MCP-Protocol-Version' => '{MODERN}'];
            $d = send(rpc('server/discover', {META}), $k, $h + ['Mcp-Method' => 'server/discover']);
            $l = send(rpc('tools/list', {META}), $k, $h + ['Mcp-Method' => 'tools/list']);
            $c = send(rpc('tools/call', ['name' => 'what_can_you_do', 'arguments' => (object) []] + {META}), $k, $h + ['Mcp-Method' => 'tools/call', 'Mcp-Name' => 'what_can_you_do']);
            $p = send(rpc('ping', {META}), $k, $h + ['Mcp-Method' => 'ping']);
            $wrong = send(rpc('tools/call', ['name' => 'what_can_you_do'] + {META}), $k, $h + ['Mcp-Method' => 'tools/call', 'Mcp-Name' => 'other']);
            $none = send(rpc('tools/list', {META}), $k);
            $old = send(rpc('initialize', {META}), $k, $h + ['Mcp-Method' => 'initialize']);
            $unknown = send(rpc('ping'), $k, ['MCP-Protocol-Version' => '1900-01-01']);
            echo json_encode([$d, $l, $c, $p, $wrong, $none, $old, $unknown]);""")
        discover, listed, called, ping, wrong, none, old, unknown = out
        self.assertEqual([MODERN, "2025-11-25", "2025-06-18"], discover["body"]["result"]["supportedVersions"])
        for answer in (discover, listed, called, ping):
            self.assertEqual((200, "complete"), (answer["status"], answer["body"]["result"]["resultType"]))
        self.assertEqual("private", listed["body"]["result"]["cacheScope"])
        self.assertEqual((400, -32020), (wrong["status"], wrong["body"]["error"]["code"]))
        self.assertEqual((400, -32020), (none["status"], none["body"]["error"]["code"]))
        self.assertEqual((404, -32601), (old["status"], old["body"]["error"]["code"]))
        self.assertEqual((400, -32022), (unknown["status"], unknown["body"]["error"]["code"]))

    def test_fr002_the_newest_revision_names_the_apps_abilities_in_every_request(self) -> None:
        out = run(f"""staff(1); $m = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '{MODERN}']]; echo json_encode(send(rpc('tools/list', $m, 5), key_of(1), ['MCP-Protocol-Version' => '{MODERN}', 'Mcp-Method' => 'tools/list']));""")
        self.assertEqual((400, -32602, 5), (out["status"], out["body"]["error"]["code"], out["body"]["id"]))

    def test_fr002_an_id_that_is_not_known_is_left_out(self) -> None:
        out = run("staff(1); echo json_encode([send('{', key_of(1))['body'], send(rpc('ping'), null)['body'], send(rpc('ping', [], 7), key_of(1))['body']]);")
        self.assertNotIn("id", out[0])
        self.assertNotIn("id", out[1])
        self.assertEqual(7, out[2]["id"])

    def test_fr005_broken_json_is_answered_here_before_wordpress_says_anything(self) -> None:
        out = run("""staff(1); $k = key_of(1); Endpoint::routes();
            $ask = static function (string $body, ?string $key, string $route = '/mizzey/v1/assistant', string $method = 'POST', $earlier = null) {
                $r = $earlier; $q = new WP_REST_Request($method, ['content-type' => 'application/json'] + ($key ? ['authorization' => "Bearer {$key}"] : []), $body, $route);
                foreach (T::$filters['rest_pre_dispatch'] ?? [] as $f) { $r = $f($r, null, $q); }
                return $r instanceof WP_REST_Response ? [$r->status, $r->data['error']['code']] : $r;
            };
            $r = [$ask('{', null), $ask('{', $k), $ask('{}', null), $ask('{', null, '/wp/v2/posts'), $ask('{', null, '/mizzey/v1/assistant', 'POST', 'earlier')];
            T::$filters = []; T::$options['mizzey_assistant_on'] = 'no'; Endpoint::routes(); $r[] = T::$filters;
            echo json_encode($r);""")
        self.assertEqual([[401, -32000], [400, -32700], None, None, "earlier", []], out)

    def test_fr002_any_other_method_is_not_found(self) -> None:
        out = run("""staff(1); $k = key_of(1); $r = [];
            foreach (['resources/list', 'prompts/list', 'sampling/createMessage', 'server/discover', 'nothing'] as $m) { $r[] = send(rpc($m), $k)['body']['error']['code']; }
            echo json_encode($r);""")
        self.assertEqual([-32601] * 5, out)

    def test_fr002_a_batch_more_than_64_kb_and_broken_json_are_refused(self) -> None:
        out = run("""staff(1); $k = key_of(1);
            $fits = str_pad(json_encode(rpc('ping')), 65536);
            echo json_encode(array_map(static fn ($b) => send($b, $k), [[rpc('ping')], $fits, $fits . ' ', '{"jsonrpc"', '3', ['jsonrpc' => '1.0', 'id' => 1, 'method' => 'ping'], ['jsonrpc' => '2.0', 'id' => null, 'method' => 'ping']]));""")
        self.assertEqual([400, 200, 413, 400, 400, 400, 400], [o["status"] for o in out])
        self.assertEqual(-32600, out[0]["body"]["error"]["code"])
        self.assertEqual(-32700, out[3]["body"]["error"]["code"])

    def test_fr003_each_origin(self) -> None:
        origins = {None: 200, "https://shop.example": 200, "https://claude.ai": 200, "https://claude.com": 200, "https://chatgpt.com": 200,
                   "http://claude.ai": 403, "https://claude.ai.evil.example": 403, "https://evil.example": 403, "null": 403, "https://shop.example:8443": 403}
        out = run("staff(1); $k = key_of(1); $r = []; foreach (json_decode(" + json.dumps(json.dumps(list(origins))).replace("$", "\\$") + ") as $o) { $r[] = send(rpc('ping'), $k, $o === null ? [] : ['Origin' => $o])['status']; } echo json_encode($r);")
        self.assertEqual(list(origins.values()), out)

    def test_fr005_no_key_and_a_wrong_key_name_the_metadata_address(self) -> None:
        out = run("staff(1); $r = [send(rpc('ping'), null), send(rpc('ping'), str_repeat('a', 64)), send(rpc('ping'), 'x')]; echo json_encode([$r, T::$staff, T::$counted]);")
        for answer in out[0]:
            self.assertEqual(401, answer["status"])
            self.assertIn('resource_metadata="https://shop.example/.well-known/oauth-protected-resource/wp-json/mizzey/v1/assistant"', answer["headers"]["WWW-Authenticate"])
        self.assertEqual([["failed", 0, "unknown"]], out[1], "FR-040 a wrong key is in the staff log, no key is not")
        self.assertEqual([["assistant_failed_keys", None]] * 3, out[2])

    def test_fr043_past_the_failed_calls_an_address_waits_and_the_log_is_not_filled(self) -> None:
        out = run("staff(1); $k = key_of(1); T::$refuse['assistant_failed_keys'] = 90; $r = send(rpc('ping'), str_repeat('a', 64)); $good = send(rpc('ping'), $k); echo json_encode([$r['status'], $r['headers']['Retry-After'], T::$staff, $good['status']]);")
        self.assertEqual([429, "90", [], 200], out)


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheKey(unittest.TestCase):
    def test_fr040_wrong_keys_are_one_line_an_hour_in_the_staff_log(self) -> None:
        out = run("for ($i = 0; $i < 5; $i++) { $r = send(rpc('ping'), str_repeat('a', 63) . $i); } echo json_encode([$r['status'], T::$staff]);")
        self.assertEqual([401, [["failed", 0, "unknown"]]], out, "each is refused, and they cannot fill the log")

    def test_fr006_the_key_is_32_random_bytes_and_only_its_hash_is_kept(self) -> None:
        out = run("staff(1); $a = key_of(1); $b = key_of(1); echo json_encode([$a, $b, $wpdb->rows['wp_mizzey_assistant_approvals']]);")
        self.assertRegex(out[0], r"^[0-9a-f]{64}$")
        self.assertNotEqual(out[0], out[1])
        self.assertNotIn(out[0], json.dumps(out[2]))
        import hashlib
        self.assertEqual(hashlib.sha256(out[0].encode()).hexdigest(), out[2]["1"]["key_hash"])

    def test_fr006_the_hash_is_compared_in_constant_time(self) -> None:
        text = (SRC / "Assistant" / "Keys.php").read_text(encoding="utf-8")
        self.assertIn("hash_equals(", text)
        # A database that compares loosely (a collation) must not open the door.
        out = run("""staff(1); $k = key_of(1); $wpdb->rows['wp_mizzey_assistant_approvals'][1]['key_hash'] = strtoupper(hash('sha256', $k));
            $wpdb = new class($wpdb) { public $prefix = 'wp_'; public function __construct(private $d) {} public function __call($m, $a) { return $this->d->$m(...$a); } public function get_row($q, $o = null) { return $this->d->rows['wp_mizzey_assistant_approvals'][1]; } };
            echo json_encode(Keys::check($k)['approval']);""")
        self.assertIsNone(out)

    def test_fr013_a_test_key_lives_24_hours_reads_only_and_is_refused_in_production(self) -> None:
        out = run("""$u = staff(1); $now = time(); $made = Keys::test($u); $k = $made['key'];
            $row = Keys::check($k)['approval'];
            $r = [$row['reads_only'], $row['app'], Keys::check($k, $now + 86390)['approval'] !== null, Keys::check($k, $now + 86410)['reason']];
            T::$environment = 'production'; $r[] = Keys::check($k)['reason']; $r[] = Keys::test($u);
            echo json_encode($r);""")
        self.assertEqual([1, "test", True, "expired", "production"], out[:5])
        self.assertEqual({"refused": "production"}, out[5])

    def test_fr011_a_test_key_is_made_only_for_an_account_that_may(self) -> None:
        self.assertEqual({"refused": "permission"}, run("echo json_encode(Keys::test(staff(1, ['shop_manager'], false)));"))

    def test_fr009_at_most_five_for_one_account_and_each_is_removed_on_its_own(self) -> None:
        out = run("""$u = staff(1); for ($i = 0; $i < 5; $i++) { $k[] = Keys::test($u)['key']; } $sixth = Keys::test($u);
            $gone = Keys::remove(1, 1); $other = Keys::remove(2, 99);
            echo json_encode([$sixth, $gone, $other, Keys::check($k[0])['reason'], Keys::check($k[1])['reason'], Keys::removeAll(1), Keys::check($k[1])['reason']]);""")
        self.assertEqual([{"refused": "too_many"}, True, False, "unknown", "", 4, "unknown"], out)

    def test_fr010_nothing_signs_a_request_in_with_the_key_but_the_endpoint(self) -> None:
        code = "".join(p.read_text(encoding="utf-8") for p in (SRC / "Assistant").rglob("*.php"))
        self.assertNotIn("determine_current_user", code)
        self.assertNotIn("rest_authentication_errors", code)
        out = run("staff(1); T::$current = 5; $a = send(call('what_can_you_do'), key_of(1)); echo json_encode([$a['status'], get_current_user_id()]);")
        self.assertEqual([200, 5], out, "whoever was signed in before the call is again after it")


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class WhoMay(unittest.TestCase):
    CASES = """
        $cases = [
            'manager' => [1, ['shop_manager'], true], 'administrator' => [2, ['administrator'], true],
            'not allowed' => [3, ['shop_manager'], false], 'customer' => [4, ['customer'], true],
            'marketing' => [5, ['mizzey_marketing'], true], 'both' => [6, ['shop_manager', 'mizzey_marketing'], true],
            'feed' => [7, ['shop_manager', 'mizzey_stock_feed'], true], 'second step' => [8, ['shop_manager'], true],
        ];
        T::$pending = [8];
        foreach ($cases as [$id, $roles, $may]) { staff($id, $roles, $may); }
    """

    def test_fr011_account_permission_role_and_second_step_are_checked_at_every_call_before_the_task(self) -> None:
        out = run("with_fake();" + self.CASES + """
            foreach ($cases as $name => [$id]) { $k = key_of($id, false); $r[$name] = [send(call('fake_change'), $k)['body']['result']['isError'] ?? null, send(call('no_such_task'), $k)['body'], send(rpc('tools/list'), $k)['status'], send(rpc('initialize'), $k)['status']]; }
            echo json_encode([$r, FakeChange::$ran, T::$staff, $wpdb->calls()]);""")
        answers, ran, staff, rows = out
        for name in ("manager", "administrator"):
            self.assertEqual([False, 200, 200], [answers[name][0], *answers[name][2:]], name)
        self.assertEqual(2, ran)
        for name in ("not allowed", "customer", "marketing", "both", "feed", "second step"):
            self.assertEqual([True, 403, 403], [answers[name][0], *answers[name][2:]], name)
            text = json.dumps(answers[name][1])
            self.assertNotIn("no_such_task", text)
            self.assertNotIn("error", answers[name][1], f"{name}: the task was looked up before the account was checked")
        refused = [r for r in rows if r["user_id"] == 3]
        self.assertEqual({"refused_permission"}, {r["outcome"] for r in refused})
        self.assertIn(["refused", 3, "fake_change", "permission", refused[0]["reference"]], staff)
        self.assertIn(["refused", 8, "fake_change", "second_step", next(r["reference"] for r in rows if r["user_id"] == 8)], staff)

    def test_fr011_a_right_taken_away_ends_the_next_call(self) -> None:
        out = run("$u = staff(1); $k = key_of(1); $a = send(rpc('tools/list'), $k)['status']; $u->remove_cap('mizzey_use_assistant'); $b = send(rpc('tools/list'), $k)['status']; unset(T::$users[1]); $c = send(rpc('tools/list'), $k)['status']; echo json_encode([$a, $b, $c]);")
        self.assertEqual([200, 403, 401], out)

    def test_fr011_with_two_step_sign_in_switched_off_nobody_passes(self) -> None:
        self.assertEqual(403, run("staff(1); T::$second = false; echo json_encode(send(rpc('tools/list'), key_of(1))['status']);"))

    def test_fr008_an_account_wp_2fa_asks_nothing_of_does_not_pass(self) -> None:
        self.assertEqual(403, run("staff(1); T::$excluded = [1]; echo json_encode(send(rpc('tools/list'), key_of(1))['status']);"))

    def test_fr008_the_second_step_is_finished_only_when_wp_2fa_says_so(self) -> None:
        guard = json.dumps((SRC / "Security" / "TwoFactor.php").as_posix())
        code = "<?php\nnamespace { define('ABSPATH', __DIR__); class WP_User { public $ID = 1; } require " + guard + r""";
            $u = new WP_User(); $r = [MizzeySite\Security\TwoFactor::finished($u)]; define('WP_2FA_VERSION', '4'); $r[] = MizzeySite\Security\TwoFactor::finished($u);
            eval('namespace WP2FA\Admin\Helpers; class User_Helper { public static $does; public static function is_enforced(...$a) { return false; } public static function is_user_using_two_factor($u) { return (self::$does)(); } }');
            foreach ([fn () => true, fn () => false, fn () => null, fn () => throw new Exception('x')] as $f) { WP2FA\Admin\Helpers\User_Helper::$does = $f; $r[] = MizzeySite\Security\TwoFactor::finished($u); }
            define('DISABLE_2FA_LOGIN', true); WP2FA\Admin\Helpers\User_Helper::$does = fn () => true; $r[] = MizzeySite\Security\TwoFactor::finished($u);
            echo json_encode($r); }"""
        done = subprocess.run(["php"], input=code, capture_output=True, text=True, encoding="utf-8", timeout=60)
        self.assertEqual([False, False, True, False, False, False, False], json.loads(done.stdout or json.dumps(done.stderr)), done.stdout)

    def test_fr045_what_takes_the_permission_away_and_ends_every_key(self) -> None:
        out = run("""AssistantCapability::register(); $r = [];
            $try = static function (string $what, callable $do, array $roles = ['shop_manager']) use (&$r) {
                $u = staff(1, $roles); $other = staff(2); key_of(1); key_of(1); $k = key_of(2);
                $do($u);
                $r[$what] = [AssistantCapability::holds($u), count(Keys::of(1)), count(Keys::of(2)), AssistantCapability::holds($other)];
                Keys::removeAll(1); Keys::removeAll(2);
            };
            $try('nothing', static fn ($u) => null);
            foreach (['set_user_role', 'add_user_role', 'remove_user_role'] as $h) { $try($h, static fn ($u) => fire($h, 1, 'editor', [])); }
            $old = static function (string $p) { $o = new WP_User(1, [], [], []); $o->user_pass = 'hash:' . $p; return $o; };
            $try('password', static fn ($u) => fire('wp_set_password', 'new', 1, $old('old')));
            $try('password, old account not given', static fn ($u) => fire('wp_set_password', 'new', 1));
            $try('rehash at sign-in', static fn ($u) => fire('wp_set_password', 'old', 1, $old('old')));
            $try('second step', static fn ($u) => fire('wp_2fa_after_method_is_removed', $u));
            $try('second step, by the owner', static fn ($u) => fire('wp_2fa_method_has_been_removed', $u));
            $try('deleted', static function ($u) { unset(T::$users[1]); fire('deleted_user', 1, null, $u); });
            $try('removed by hand', static fn ($u) => AssistantCapability::remove($u));
            echo json_encode($r);""")
        for kept in ("nothing", "rehash at sign-in"):
            self.assertEqual([True, 2, 1, True], out.pop(kept), kept)
        self.assertEqual(0, out["deleted"][1])
        self.assertEqual([1, True], out.pop("deleted")[2:])
        self.assertEqual({"set_user_role", "add_user_role", "remove_user_role", "password", "password, old account not given", "second step", "second step, by the owner", "removed by hand"}, set(out))
        for what, state in out.items():
            self.assertEqual([False, 0, 1, True], state, what)

    def test_fr045_an_account_without_the_permission_costs_no_query(self) -> None:
        out = run("AssistantCapability::register(); staff(1, ['customer'], false); $wpdb = null; foreach (['set_user_role', 'wp_set_password'] as $h) { fire($h, $h === 'wp_set_password' ? 'new' : 1, $h === 'wp_set_password' ? 1 : 'customer', null); } echo json_encode(count(T::$hooks));")
        self.assertGreater(out, 1)

    def test_fr011_a_role_that_holds_the_permission_opens_nothing(self) -> None:
        self.assertIs(False, run("$u = staff(1, ['shop_manager'], false, ['mizzey_use_assistant' => true]); echo json_encode(AssistantCapability::holds($u));"))

    def test_fr011_only_an_administrator_or_a_shop_manager_is_given_it(self) -> None:
        out = run("$r = []; foreach ([['administrator'], ['shop_manager'], ['customer'], ['mizzey_marketing'], ['mizzey_stock_feed']] as $i => $roles) { $u = staff($i + 1, $roles, false); $r[] = [AssistantCapability::allow($u), AssistantCapability::holds($u)]; } echo json_encode($r);")
        self.assertEqual([[True, True]] * 2 + [[False, False]] * 3, out)

    def test_fr011_a_task_needs_the_admins_own_permission_too(self) -> None:
        out = run("with_fake(); staff(1, ['shop_manager'], true, []); $k = key_of(1, false); $a = send(call('fake_change'), $k); $l = send(rpc('tools/list'), $k); echo json_encode([$a['body']['result']['isError'], FakeChange::$ran, array_column($l['body']['result']['tools'], 'name'), $wpdb->calls()[0]['outcome'], count(T::$staff)]);")
        self.assertEqual([True, 0, ["what_can_you_do"], "refused_permission", 1], out)

    def test_d10_a_test_key_reaches_no_changing_task(self) -> None:
        out = run("with_fake(); staff(1); $k = key_of(1); $a = send(call('fake_change'), $k); $l = send(rpc('tools/list'), $k); echo json_encode([$a['body']['result']['isError'], FakeChange::$ran, array_column($l['body']['result']['tools'], 'name'), $wpdb->calls()[0]['outcome']]);")
        self.assertEqual([True, 0, ["what_can_you_do", "find_orders", "show_order", "orders_needing_action"], "refused_rule"], out)


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheTask(unittest.TestCase):
    def test_fr012_while_a_task_runs_only_its_permissions_are_held(self) -> None:
        out = run("with_fake(); $u = staff(1); send(call('fake_change'), key_of(1, false)); echo json_encode([T::$seen, user_can($u, 'manage_options'), user_can($u, 'edit_shop_orders'), T::$filters['user_has_cap']]);")
        self.assertEqual([{"edit": True, "manage": False, "use": False, "user": 1}, True, True, []], out)

    def test_fr012_the_rest_comes_back_when_the_task_fails(self) -> None:
        out = run("""with_fake(); $u = staff(1); T::$current = 9;
            FakeChange::$does = static function () { echo 'C:/secret/output.php'; throw new RuntimeException('SELECT * FROM secret in C:/secret/path.php'); };
            $a = send(call('fake_change'), key_of(1, false));
            echo json_encode([$a, user_can($u, 'manage_options'), T::$filters['user_has_cap'], get_current_user_id(), $wpdb->calls(), T::$logged]);""")
        answer, manage, filters, current, rows, logged = out
        self.assertEqual([True, [], 9], [manage, filters, current])
        self.assertTrue(answer["body"]["result"]["isError"])
        self.assertEqual("failed", rows[0]["outcome"])
        self.assertIn(rows[0]["reference"], json.dumps(answer["body"]))
        for told in (answer, rows, logged):
            self.assertNotRegex(json.dumps(told), r"(?i)select|secret|\.php|RuntimeException\(")

    def test_the_log_names_the_kind_of_error_a_task_broke_with(self) -> None:
        out = run("""with_fake(); staff(1); $k = key_of(1, false);
            FakeChange::$does = static fn () => throw new DomainException('SELECT secret'); send(call('fake_change'), $k);
            FakeChange::$does = static fn () => new WP_Error('its_own_code', 'secret'); try { send(call('fake_change'), $k); } catch (Throwable) {}
            echo json_encode(T::$logged);""")
        self.assertIn("task failed: DomainException:", out[0][0])
        self.assertNotIn("DomainException", json.dumps(out[1:]), "the kind of one call is not carried to the next")
        self.assertNotRegex(json.dumps(out), r"(?i)select|secret")

    def test_fr012_the_account_is_narrow_before_it_is_the_current_one(self) -> None:
        out = run("with_fake(); staff(1); send(call('fake_change'), key_of(1, false)); echo json_encode([T::$capable, FakeChange::$ran]);")
        self.assertEqual([False, 1], out)

    def test_errors_outside_a_task_say_nothing_of_the_code(self) -> None:
        out = run("staff(1); $k = key_of(1); $wpdb = new class { public $prefix = 'wp_'; public function __call($m, $a) { throw new RuntimeException('SELECT secret C:/secret/path.php'); } }; echo json_encode([send(rpc('ping'), $k), T::$logged]);")
        self.assertEqual((500, -32603), (out[0]["status"], out[0]["body"]["error"]["code"]))
        self.assertNotRegex(json.dumps(out), r"(?i)select|secret|\.php")

    def test_fr039_the_row_is_written_before_the_task_and_completed_after(self) -> None:
        out = run("with_fake(); staff(1); $k = key_of(1, false); T::$order = []; send(call('fake_change'), $k); echo json_encode([T::$order, $wpdb->calls()[0]]);")
        self.assertEqual(["row:", "task", "completed"], out[0])
        self.assertEqual(("done", "change", "fake_change", "claude", 1), tuple(out[1][k] for k in ("outcome", "kind", "task", "app", "approval_id")))
        self.assertEqual([{"object": "order:7", "field": "status", "before": "processing", "after": "shipped"}], json.loads(out[1]["changes"]))
        self.assertEqual([7], json.loads(out[1]["orders"]))
        self.assertNotIn("RETURNED DATA", json.dumps(out[1]), "FR-038 the data returned is never kept")

    def test_fr039_a_row_that_cannot_be_written_stops_the_change(self) -> None:
        out = run("with_fake(); staff(1); $k = key_of(1, false); $wpdb->broken = true; $a = send(call('fake_change'), $k); echo json_encode([$a['body']['result'], FakeChange::$ran, $wpdb->calls()]);")
        self.assertTrue(out[0]["isError"])
        self.assertEqual([0, []], out[1:])

    def test_fr039_an_unfinished_change_keeps_the_values_before_it(self) -> None:
        out = run("""with_fake(); staff(1); $k = key_of(1, false); FakeChange::$does = static function () { echo json_encode($GLOBALS['wpdb']->calls()[0]); T::$logged[] = ob_get_contents(); return ['text' => '']; };
            send(call('fake_change'), $k); echo T::$logged[0];""")
        self.assertEqual("", out["outcome"])
        self.assertEqual("processing", json.loads(out["changes"])[0]["before"])

    def test_ac2_a_finished_row_is_not_written_again(self) -> None:
        out = run("with_fake(); staff(1); send(call('fake_change'), key_of(1, false)); $row = $wpdb->calls()[0]; $again = Record::close($row['reference'], Record::FAILED); echo json_encode([$again, $wpdb->calls()[0]['outcome']]);")
        self.assertEqual([False, "done"], out)

    def test_fr043_an_unknown_task_is_refused_and_recorded(self) -> None:
        out = run("staff(1); $a = send(call('delete_everything', ['x' => 'private words']), key_of(1)); echo json_encode([$a['body'], $wpdb->calls()]);")
        self.assertEqual(-32602, out[0]["error"]["code"])
        self.assertEqual(("refused_outside", "delete_everything"), (out[1][0]["outcome"], out[1][0]["task"]))
        self.assertNotIn("private words", json.dumps(out[1]))

    def test_an_input_the_task_does_not_take_is_refused_in_plain_words(self) -> None:
        out = run("staff(1); $a = send(call('what_can_you_do', ['language' => 'fr']), key_of(1)); echo json_encode([$a['body']['result'], $wpdb->calls()[0]['outcome']]);")
        self.assertTrue(out[0]["isError"])
        self.assertNotIn("SECRET", json.dumps(out[0]))
        self.assertEqual("refused_rule", out[1])

    def test_fr043_a_refused_call_says_when_to_try_again_and_is_recorded(self) -> None:
        out = run("staff(1); $k = key_of(1); T::$refuse['assistant_calls'] = 42; $a = send(call('what_can_you_do', ['language' => 'ar']), $k); $l = send(rpc('tools/list'), $k); echo json_encode([$a, $l['status'], $l['headers']['Retry-After'], $wpdb->calls(), T::$counted]);")
        self.assertTrue(out[0]["body"]["result"]["isError"])
        self.assertIn("42", out[0]["body"]["result"]["content"][0]["text"])
        self.assertEqual([429, "42"], out[1:3])
        self.assertEqual(["refused_limit"], [r["outcome"] for r in out[3]])
        self.assertEqual(["assistant_calls", "1"], out[4][0])

    def test_fr043_one_row_for_an_account_a_limit_and_a_window(self) -> None:
        out = run("""staff(1); staff(2); $k = key_of(1); $o = key_of(2); T::$refuse['assistant_calls'] = 42;
            $a = []; for ($i = 0; $i < 5; $i++) { $a[] = send(call('what_can_you_do'), $k)['body']['result']['content'][0]['text']; $s = send(rpc('tools/list'), $k)['status']; }
            $one = [count($wpdb->calls()), array_sum($wpdb->days)];
            send(call('what_can_you_do'), $o); $two = count($wpdb->calls());
            unset(T::$refuse['assistant_calls']); T::$refuse['assistant_calls_day'] = 900; send(call('what_can_you_do'), $k); send(call('what_can_you_do'), $k); $three = count($wpdb->calls());
            T::$claimed = array_map(static fn ($until) => time() - 1, T::$claimed); send(call('what_can_you_do'), $k); $four = count($wpdb->calls());
            echo json_encode([$one, $two, $three, $four, $a, $s, T::$staff]);""")
        self.assertEqual([[1, 1], 2, 3, 4], out[:4])
        self.assertRegex(out[4][0], r"A-\d{8}-\d{4}")
        for later in out[4][1:]:
            self.assertIn("42", later)
            self.assertNotRegex(later, r"A-\d{8}-\d{4}")
        self.assertEqual([429, []], out[5:])

    def test_fr040_every_refused_method_is_in_the_record_and_the_staff_log_once_a_window(self) -> None:
        out = run("""$r = [];
            foreach (['initialize', 'tools/list', 'ping', 'notifications/initialized', 'broken', 'params'] as $i => $m) {
                $id = $i + 1; staff($id, ['shop_manager'], false); $k = key_of($id);
                $body = ['broken' => '{', 'params' => rpc('tools/call', ['name' => 7]), 'notifications/initialized' => ['jsonrpc' => '2.0', 'method' => $m]][$m] ?? rpc($m);
                for ($n = 0; $n < 4; $n++) { $s = send($body, $k)['status']; }
                $rows = array_values(array_filter($wpdb->calls(), static fn ($row) => $row['user_id'] === $id));
                $staff = array_values(array_filter(T::$staff, static fn ($line) => $line[1] === $id));
                $r[$m] = [$s, array_column($rows, 'task'), array_column($rows, 'outcome'), count($staff), $staff[0][2] ?? '', ($staff[0][4] ?? '') === ($rows[0]['reference'] ?? null)];
            }
            echo json_encode($r);""")
        names = {"broken": "message", "params": "tools/call"}
        for method, answer in out.items():
            name = names.get(method, method)
            self.assertEqual([403, [name], ["refused_permission"], 1, name, True], answer, method)

    def test_fr040_a_task_the_admin_may_not_use_is_logged_once_a_window(self) -> None:
        out = run("with_fake(); staff(1, ['shop_manager'], true, []); $k = key_of(1, false); for ($i = 0; $i < 4; $i++) { $t = send(call('fake_change'), $k)['body']['result']['isError']; } echo json_encode([$t, count($wpdb->calls()), count(T::$staff), array_sum($wpdb->days)]);")
        self.assertEqual([True, 1, 1, 1], out)

    def test_fr043_an_answer_is_cut_at_60000_characters(self) -> None:
        out = run("with_fake(); staff(1); FakeChange::$does = static fn () => ['text' => str_repeat('\u0645', 70000)]; $t = send(call('fake_change'), key_of(1, false))['body']['result']['content'][0]['text']; echo json_encode([mb_strlen($t), str_contains($t, $wpdb->calls()[0]['reference'])]);".replace("'\\u0645'", '"\\u{0645}"'))
        self.assertLessEqual(out[0], 60000)
        self.assertTrue(out[1])

    def test_nothing_is_registered_before_a_call_of_a_task(self) -> None:
        out = run("""Endpoint::register(); Endpoint::routes(); staff(1); $k = key_of(1); $hooks = array_keys(T::$hooks);
            send(rpc('tools/list'), $k); send(rpc('tools/list'), null); $before = [T::$categories, T::$abilities];
            send(call('what_can_you_do'), $k); $ok = send(call('what_can_you_do'), $k)['body']['result']['isError'];
            echo json_encode([$hooks, $before, array_keys(T::$categories), array_keys(T::$abilities), $ok]);""")
        self.assertEqual([[[], []], ["mizzey-assistant"], ["mizzey-assistant/what-can-you-do", "mizzey-assistant/find-orders", "mizzey-assistant/show-order", "mizzey-assistant/orders-needing-action"], False], out[1:])
        self.assertEqual([], [h for h in out[0] if "abilities" in h])
        source = (SRC / "Assistant" / "Tasks.php").read_text(encoding="utf-8")
        self.assertNotIn("add_action(", source, "a hook would show the category to every signed-in visitor")

    def test_a_task_cannot_be_run_past_the_runner(self) -> None:
        out = run("staff(1); T::$current = 1; Tasks::open(); Tasks::open(); echo json_encode([wp_get_ability('mizzey-assistant/what-can-you-do')->execute([])->code, T::$abilities['mizzey-assistant/what-can-you-do']->args['meta']['show_in_rest'], T::$abilities['mizzey-assistant/what-can-you-do']->args['category']]);")
        self.assertEqual(["ability_invalid_permissions", False, "mizzey-assistant"], out)

    def test_fr035_the_hints(self) -> None:
        out = run("with_fake(); staff(1); $t = send(rpc('tools/list'), key_of(1, false))['body']['result']['tools']; echo json_encode(array_column($t, 'annotations', 'name'));")
        self.assertIs(True, out["what_can_you_do"]["readOnlyHint"])
        self.assertNotIn("readOnlyHint", out["fake_change"])
        self.assertIs(True, out["fake_change"]["destructiveHint"])


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheRecord(unittest.TestCase):
    def test_fr037_the_references_form_and_its_counter_across_midnight(self) -> None:
        # 21:59 and 22:00 UTC on 4 December are 23:59 and midnight in Cairo.
        out = run("""$n = strtotime('2026-12-04 21:59:00 UTC'); $r = [Record::reference($n), Record::reference($n + 1), Record::reference($n + 60), Record::reference($n + 61)];
            $wpdb->days['20261206'] = 9999; $r[] = Record::reference($n + 2 * 86400); echo json_encode($r);""")
        self.assertEqual(["A-20261204-0001", "A-20261204-0002", "A-20261205-0001", "A-20261205-0002", "A-20261206-10000"], out)

    def test_fr037_two_calls_at_the_same_moment_never_share_a_reference(self) -> None:
        out = run("""$n = strtotime('2026-12-04 12:00 UTC'); $other = null;
            $wpdb->between = static function () use (&$other, $n) { $other = Record::reference($n); }; $first = Record::reference($n);
            $wpdb->between = static function () use (&$third, $n) { $third = Record::reference($n); }; $second = Record::reference($n);
            echo json_encode([[$first, $other, $second, $third], array_unique(array_column($wpdb->sent, 0))]);""")
        self.assertEqual(4, len(set(out[0])), out[0])
        self.assertEqual(1, len(out[1]), "one statement raises the counter and reads it: nothing is read apart")
        self.assertRegex(out[1][0], r"ON DUPLICATE KEY UPDATE \w+ = LAST_INSERT_ID\(\w+ \+ 1\)")

    def test_fr038_a_phone_or_an_email_is_kept_as_its_last_four_characters(self) -> None:
        out = run("""with_fake(); staff(1); $k = key_of(1, false); $r = [];
            foreach ([['phone' => '+20 100 123 4567'], ['email' => 'someone@example.com'], ['search' => '01001234567'], ['search' => "\\u{0660}\\u{0661}\\u{0660}\\u{0660}\\u{0661}\\u{0662}\\u{0663}\\u{0664}\\u{0665}\\u{0666}\\u{0667}"], ['search' => 'orders of someone@example.com'], ['search' => $k], ['search' => 'blue mug'], ['order' => 5021]] as $i) { send(call('fake_change', $i), $k); }
            echo json_encode([array_column($wpdb->calls(), 'inputs'), $k, T::$logged]);""")
        kept = [json.loads(i) for i in out[0]]
        self.assertEqual("...4567", kept[0]["phone"])
        self.assertEqual("....com", kept[1]["email"])
        self.assertEqual("...4567", kept[2]["search"])
        self.assertEqual("...٤٥٦٧".replace("٤٥٦٧", "\u0664\u0665\u0666\u0667"), kept[3]["search"])
        self.assertEqual("orders of ....com", kept[4]["search"])
        self.assertEqual("[key]", kept[5]["search"])
        self.assertEqual(["blue mug", 5021], [kept[6]["search"], kept[7]["order"]])
        self.assertNotIn(out[1], json.dumps([out[0], out[2]]))

    def test_fr038_every_way_a_number_can_be_written_is_masked(self) -> None:
        cases = {"01001234567 01117654321": "01001234567|01117654321", "2026-12-25 01001234567": "01001234567", "2026-12-25/01001234567": "01001234567",
                 "\u062a01001234567": "01001234567", "tel01001234567": "01001234567", "0100-123-4567": "4567", "(0100) 123 4567": "123 4567", "01001234567890123456": "010012345678",
                 "0100\u200e1234567": "1234567", "A-20261204-01001234567": "01001234567"}
        out = run("with_fake(); staff(1); $k = key_of(1, false); foreach (json_decode(" + json.dumps(json.dumps(list(cases))).replace("$", "\\$").replace("\\\\u", "\\\\u") + ") as $t) { send(call('fake_change', ['search' => $t]), $k); } echo json_encode(array_column($wpdb->calls(), 'inputs'));")
        self.assertEqual(len(cases), len(out))
        for (text, hidden), kept in zip(cases.items(), out):
            kept = json.loads(kept)["search"]
            self.assertIn("...", kept, text)
            for part in hidden.split("|"):
                self.assertNotIn(part if part != "4567" else "123", kept, text)

    def test_fr038_what_is_no_number_of_a_person_stays(self) -> None:
        texts = ["A-20261204-0001", "2026-12-25", "from 2026-12-01 to 2026-12-25", "order 5021", "8 GB 256 GB"]
        out = run("with_fake(); staff(1); $k = key_of(1, false); foreach (" + json.dumps(texts) + " as $t) { send(call('fake_change', ['search' => $t]), $k); } echo json_encode(array_column($wpdb->calls(), 'inputs'));")
        self.assertEqual(texts, [json.loads(kept)["search"] for kept in out])

    def test_fr038_keys_of_a_list_numbers_and_nested_values_are_masked_too(self) -> None:
        out = run("""$a = ['id' => 0, 'user_id' => 1, 'app' => 'test', 'reads_only' => 1];
            Record::open($a, 'x', 'read', ['order' => 201001234567, 'price' => 201001234567.0, 'low' => 12.5, 'list' => ['01001234567' => 1, 201001234567 => 2, 'a@example.com' => 3], 'phone' => ['0100', '1234567'], 'on' => true]);
            echo $wpdb->calls()[0]['inputs'];""")
        self.assertEqual(["...4567", "...4567", 12.5, True, ["...0100", "...4567"]], [out[k] for k in ("order", "price", "low", "on", "phone")])
        self.assertEqual(3, len(out["list"]))
        self.assertNotRegex(json.dumps(out), r"\d{5}|example")

    def test_fr038_a_refused_input_keeps_its_known_names_and_a_short_cut(self) -> None:
        out = run("""with_fake(); staff(1); $k = key_of(1, false);
            send(call('fake_change', ['search' => 'call 01001234567 ' . str_repeat('private words ', 50), 'order' => ['deep' => str_repeat('y', 500)], 'phone' => '01001234567', 'stranger' => 'unknown field']), $k);
            echo json_encode($wpdb->calls()[0]);""")
        self.assertEqual("refused_rule", out["outcome"])
        kept = json.loads(out["inputs"])
        self.assertEqual({"search", "order", "phone"}, set(kept))
        self.assertEqual("...4567", kept["phone"])
        for value in kept.values():
            self.assertLessEqual(len(value), 40)
        self.assertNotIn("01001234567", out["inputs"])

    def test_fr038_the_inputs_of_a_row_have_a_size(self) -> None:
        out = run("""$a = ['id' => 0, 'user_id' => 1, 'app' => 'test', 'reads_only' => 1];
            Record::open($a, 'x', 'read', ['search' => 'blue mug', 'many' => array_fill(0, 500, str_repeat("\\u{0645}", 150))]);
            echo json_encode($wpdb->calls()[0]['inputs']);""")
        self.assertLessEqual(len(out.encode("utf-8")), 4096)
        self.assertEqual({"search", "many"}, set(json.loads(out)))

    def test_fr040_rows_are_kept_a_year(self) -> None:
        out = run("Record::sweep(1800000000); echo json_encode($wpdb->sent);")
        self.assertEqual(1800000000 - 365 * 86400, next(a[0] for sql, a in out if "assistant_calls" in sql))


@unittest.skipUnless(shutil.which("php"), "php is not installed")
class TheWords(unittest.TestCase):
    def test_fr033_every_sentence_is_there_in_both_languages(self) -> None:
        out = run("echo json_encode(Words::all());")
        self.assertGreater(len(out), 15)
        for name, pair in out.items():
            self.assertEqual(2, len(pair), name)
            self.assertRegex(pair[0], r"[A-Za-z]{2}", name)
            self.assertRegex(pair[1], r"[\u0600-\u06FF]{2}", name)
            self.assertEqual(sorted(re.findall(r"%\d\$[sd]|%[sd]", pair[0])), sorted(re.findall(r"%\d\$[sd]|%[sd]", pair[1])), name)
        used = set(re.findall(r"Words::say\('([a-z_0-9]+)'", "".join(p.read_text(encoding="utf-8") for p in (SRC / "Assistant").rglob("*.php"))))
        self.assertTrue(used)
        self.assertEqual(set(), used - set(out))
        for task in run("echo json_encode(array_map(static fn ($t) => $t->name(), Tasks::all()));"):
            self.assertIn(f"task_{task}", out)
            self.assertIn(f"about_{task}", out)

    def test_fr032_what_can_you_do_in_english_and_arabic(self) -> None:
        out = run("with_fake(); staff(1); $k = key_of(1); $r = []; foreach ([[], ['language' => 'ar']] as $i) { $r[] = send(call('what_can_you_do', $i), $k)['body']['result']; } echo json_encode($r, JSON_UNESCAPED_UNICODE);")
        english, arabic = (o["content"][0]["text"] for o in out)
        self.assertEqual([False, False], [o["isError"] for o in out])
        for part in ("60", "2,000", "What can you do", "refund", "stock", "delete"):
            self.assertIn(part, english)
        self.assertNotIn("fake", english.lower(), "a test key is not told of a task it cannot use")
        self.assertRegex(english, r"A-\d{8}-\d{4}")
        self.assertRegex(arabic, r"[\u0600-\u06FF]{4}")
        for line in arabic.splitlines():
            self.assertNotRegex(re.sub(r"A-\d{8}-\d{4}|Mizzey|SKU", "", line), r"[A-Za-z]{3}", line)


class TheWiring(unittest.TestCase):
    def test_the_limits_are_on_the_limits_screen(self) -> None:
        text = (SRC / "Security" / "RequestLimits.php").read_text(encoding="utf-8")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT, Limit::ACCOUNT, 60, 60,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_DAY, Limit::ACCOUNT, 2000, 86400,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_KEYS, Limit::ADDRESS, 60, 600,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_ORDERS, Limit::ACCOUNT, 100, 3600,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_ORDERS_DAY, Limit::ACCOUNT, 300, 86400,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_SEARCHES, Limit::ACCOUNT, 60, 3600,")
        self.assertRegex(text, r"new Limit\(self::ASSISTANT_SEARCHES_DAY, Limit::ACCOUNT, 300, 86400,")

    def test_fr046_the_security_check_reports_woocommerces_own_connection(self) -> None:
        text = (SRC / "Security" / "BaselineReport.php").read_text(encoding="utf-8")
        self.assertRegex(text, r"CONTROLS\s*=\s*\[[^\]]*'woocommerce_mcp'")
        self.assertIn("self::row('woocommerce_mcp'", text)

    def test_fr013_the_key_is_printed_once_and_by_the_command_only(self) -> None:
        command = (SRC / "Assistant" / "Cli" / "AssistantCommand.php").read_text(encoding="utf-8")
        self.assertEqual(1, len(re.findall(r"WP_CLI::(?:line|log|success)\([^;]*\$made\['key'\]", command)))


if __name__ == "__main__":
    unittest.main()
