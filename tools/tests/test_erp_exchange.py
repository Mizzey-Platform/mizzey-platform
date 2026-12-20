"""The ERP stock exchange, the store's side: slice 1 (specs/079, US1, US2, US5; FR-001 to FR-003, FR-008).

The parts that need no WordPress are run here through PHP: which ledger change is queued and as what (FR-001), the
sender with its lock, oldest first, backoff and parking against the stand-in ERP (FR-002, US1, US2), the HTTP adapter's
requests and how it reads each answer (FR-003), and the key held encrypted (FR-008). The few WordPress functions they
call are stubbed in the driver. The queue table written inside the ledger's transaction, the switch and a real sale are
proved by the integration scenario t168.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
ERP = ROOT / "mizzey-site" / "src" / "Stock" / "Erp"

DRIVER = r"""
define('ABSPATH', __DIR__);
$GLOBALS['http'] = [];
$GLOBALS['answers'] = [];
$GLOBALS['options'] = [];
function wp_json_encode($v) { return json_encode($v); }
function wp_generate_uuid4() { static $n = 0; $n++; return 'corr-' . $n; }
function is_wp_error($v) { return $v instanceof WP_Error; }
final class WP_Error { public function __construct(public string $code = '', public string $message = '') {} public function get_error_message() { return $this->message; } }
function wp_safe_remote_request($url, $args) {
    $GLOBALS['http'][] = ['url' => $url, 'args' => $args];
    $next = array_shift($GLOBALS['answers']);
    if ($next === null) { return new WP_Error('http_request_failed', 'timed out'); }
    return ['response' => ['code' => $next[0]], 'body' => json_encode($next[1])];
}
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function get_option($name, $default = false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) { $GLOBALS['options'][$name] = $value; return true; }
function delete_option($name) { unset($GLOBALS['options'][$name]); return true; }
function wp_salt($scheme = 'auth') { return $GLOBALS['salt'] . '-' . $scheme; }
$GLOBALS['salt'] = 'site-one';
foreach (['ErpChange', 'ErpAnswer', 'ErpSnapshot', 'ErpAdapter', 'ErpQueue', 'OutgoingPlan', 'ErpSender', 'StandInErp', 'HttpErpAdapter', 'ErpKey'] as $class) {
    require $argv[1] . '/' . $class . '.php';
}
use MizzeySite\Stock\Erp\{ErpAnswer, ErpChange, ErpQueue, ErpSender, HttpErpAdapter, OutgoingPlan, StandInErp, ErpKey};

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
        $runs[] = ['wait' => intdiv($q->pausedUntil() - ($now - 0), 1), 'until' => $q->pausedUntil(), 'failures' => $q->failures()];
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
        [200, ['status' => 'UP', 'environment' => 'test', 'version' => '1']],
        [200, ['items' => [['sku' => 'A', 'status' => 'OK', 'available' => 4]], 'nextCursor' => 'p2']],
    ];
    $got = [];
    $got[] = $adapter->send($sale('order-7-item-3-g1-reserve', 'A', 2, '1007'));
    $got[] = $adapter->send((new ErpChange('order-7-item-3-g1-release', 'A', 2, ErpChange::RESTORATION, '1007', 0, '', 'PAYMENT_FAILED', 'order-7-item-3-g1-reserve'))->withOriginal('C-1'));
    $got[] = $adapter->send(new ErpChange('staff-5-x', 'A', -3, ErpChange::ADJUSTMENT, '', 5, 'counted'));
    for ($i = 0; $i < 8; $i++) { $got[] = $adapter->send($sale('k' . $i, 'A', 1)); }
    $health = $adapter->health();
    $page = $adapter->snapshot('p1', 50);
    $insecure = (new HttpErpAdapter('http://erp.example.test', 'SECRET-KEY-123'))->send($sale('k', 'A', 1));
    $empty = (new HttpErpAdapter('', 'SECRET-KEY-123'))->health();
    $out = [
        'answers' => array_map(static fn (ErpAnswer $a) => [$a->kind, $a->code, $a->remoteId], $got),
        'health' => [$health->kind, $health->message],
        'page' => [$page->items, $page->nextCursor, $page->failure === null],
        'insecure' => [$insecure->kind, $insecure->code], 'empty' => [$empty->kind, $empty->code],
        'requests' => array_map(static fn ($r) => ['url' => $r['url'], 'method' => $r['args']['method'], 'headers' => $r['args']['headers'], 'body' => isset($r['args']['body']) ? json_decode($r['args']['body'], true) : null, 'timeout' => $r['args']['timeout'] ?? null], $GLOBALS['http']),
        'log' => $log,
    ];
    break;
case 'key':
    $stored1 = ErpKey::encrypt('erp-secret-value', 'material-one');
    $stored2 = ErpKey::encrypt('erp-secret-value', 'material-one');
    ErpKey::store('kept-secret');
    $kept = ErpKey::get();
    $raw = get_option(ErpKey::OPTION);
    $GLOBALS['salt'] = 'site-two';
    $moved = ErpKey::get();
    $GLOBALS['salt'] = 'site-one';
    ErpKey::store('');
    $out = [
        'round' => ErpKey::decrypt($stored1, 'material-one'),
        'wrong' => ErpKey::decrypt($stored1, 'material-two'),
        'garbage' => ErpKey::decrypt('v1:not-base64!!', 'material-one'),
        'differs' => $stored1 !== $stored2,
        'plainInStore' => str_contains($stored1, 'erp-secret-value') || str_contains((string) $raw, 'kept-secret'),
        'kept' => $kept, 'moved' => $moved, 'cleared' => get_option(ErpKey::OPTION, null), 'isSet' => ErpKey::isSet(),
    ];
    break;
case 'constant':
    define('MIZZEY_ERP_KEY', 'from-constant');
    ErpKey::store('from-option');
    $out = ['get' => ErpKey::get(), 'fromConstant' => ErpKey::fromConstant()];
    break;
}
echo json_encode($out);
"""


def php_args() -> list[str]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    loaded = subprocess.run([php, "-m"], capture_output=True, text=True).stdout.lower().split()
    # Sodium is part of PHP since 7.2; a Windows build may ship it as an extension that is not switched on.
    return [php] + ([] if "sodium" in loaded else ["-d", "extension=sodium"])


def drive(scenario: str, stdin: object = None) -> object:
    done = subprocess.run([*php_args(), "-r", DRIVER, str(ERP), scenario], input=json.dumps(stdin) if stdin is not None else "",
                          capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.strip().startswith(("{", "[")):
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class OutgoingPlanTest(unittest.TestCase):
    """FR-001, AC-4, US5: which change of the store's own stock is queued, and as what."""

    def test_fr001_each_change_is_queued_as_a_sale_restoration_or_adjustment_and_feed_changes_never(self) -> None:
        cases = [
            ["order", "order-41-item-7-g2-reserve", -2],
            ["order", "order-41-item-7-g2-release", 2],
            ["order", "order-41-item-7-g2-undo", 2],
            ["order", "order-41-item-7-g2-resize3", 1],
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
            None,
            {"reason": "adjustment", "order": 0, "sale": ""},
            None,
            None,
        ], drive("plan", cases))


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


ErpBatch = 10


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

    def test_fr003_every_request_carries_the_key_a_correlation_id_and_json(self) -> None:
        for request in self.got["requests"]:
            self.assertEqual("Bearer SECRET-KEY-123", request["headers"]["Authorization"])
            self.assertTrue(request["headers"]["X-Correlation-Id"].startswith("corr-"))
            self.assertLessEqual(request["timeout"], 15)
        self.assertEqual("application/json", self.got["requests"][0]["headers"]["Content-Type"])

    def test_fr003_each_answer_is_read_as_sent_refused_or_paused(self) -> None:
        self.assertEqual([
            ["sent", "", "C-1"], ["sent", "", "R-1"], ["sent", "", "J-1"],
            ["refused", "UNKNOWN_SKU", ""], ["refused", "IDEMPOTENCY_KEY_CONFLICT", ""],
            ["paused", "UNAUTHORIZED", ""], ["paused", "UNAUTHORIZED", ""],
            ["paused", "UNAVAILABLE", ""], ["paused", "RATE_LIMITED", ""], ["paused", "SOMETHING", ""],
            ["paused", "NO_ANSWER", ""],
        ], self.got["answers"])

    def test_fr003_health_and_the_paged_snapshot(self) -> None:
        self.assertEqual("sent", self.got["health"][0])
        self.assertIn("test", self.got["health"][1])
        health, page = self.got["requests"][-2:]
        self.assertEqual(("https://erp.example.test/api/health", "GET"), (health["url"], health["method"]))
        self.assertEqual("https://erp.example.test/api/stock/availability?cursor=p1&pageSize=50", page["url"])
        self.assertEqual([[{"sku": "A", "status": "OK", "available": 4}], "p2", True], self.got["page"])

    def test_fr003_https_only_and_nothing_sent_without_an_address(self) -> None:
        self.assertEqual(["paused", "NOT_CONFIGURED"], self.got["insecure"])
        self.assertEqual(["paused", "NOT_CONFIGURED"], self.got["empty"])
        self.assertEqual(13, len(self.got["requests"]))

    def test_fr003_fr008_the_log_has_each_status_and_never_the_key(self) -> None:
        self.assertEqual(13, len(self.got["log"]))
        self.assertTrue(any("201" in line and "corr-1" in line for line in self.got["log"]))
        self.assertFalse(any("SECRET-KEY-123" in line for line in self.got["log"]))


class KeyTest(unittest.TestCase):
    """FR-008, S-3: the key from the constant, else encrypted at rest under the site's salts."""

    def test_fr008_the_key_is_encrypted_at_rest_and_read_back_only_under_the_same_salts(self) -> None:
        got = drive("key")
        self.assertEqual("erp-secret-value", got["round"])
        self.assertEqual("", got["wrong"])
        self.assertEqual("", got["garbage"])
        self.assertTrue(got["differs"])
        self.assertFalse(got["plainInStore"])
        self.assertEqual("kept-secret", got["kept"])
        self.assertEqual("", got["moved"])
        self.assertIsNone(got["cleared"])
        self.assertFalse(got["isSet"])

    def test_fr008_the_constant_wins(self) -> None:
        self.assertEqual({"get": "from-constant", "fromConstant": True}, drive("constant"))


if __name__ == "__main__":
    unittest.main()
