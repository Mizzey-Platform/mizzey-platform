"""The carrier's remittance on the order screen (specs/087-orders-admin-fixes, FR-001 and FR-002; SHIP-16).

The real `CodReconciliation` is run by the PHP command line through the order screen's own save, with the order, the
request and WooCommerce's notices stubbed. A remittance that differs from the cash collected is recorded and said; an
amount left out or emptied is never dropped in silence. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import html
import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"

RUN = r"""
define('ABSPATH', __DIR__);
function __($t, $d = '') { return $d === 'mizzey-site' ? $t : "[no domain] $t"; }
function esc_html__($t, $d = '') { return esc_html(__($t, $d)); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function wp_unslash($v) { return $v; }
function sanitize_text_field($t) { return trim(preg_replace('/\s+/', ' ', strip_tags((string) $t))); }
function wp_verify_nonce($n, $a) { return $n === 'nonce'; }
function wp_nonce_field(...$a) {}
function current_user_can($c) { return true; }
function get_option($k, $d = false) { return 'Y-m-d'; }
function wp_date($f, $t) { return gmdate($f, $t); }
function wp_get_current_user() { return new class { public $user_login = 'staff'; public function exists() { return true; } }; }
// As WooCommerce's: two places when asked for them.
function wc_format_decimal($v, $dp = false) { return $dp === false ? (string) $v : number_format((float) $v, (int) $dp, '.', ''); }
function wc_get_order($id) { return $GLOBALS['order']; }
class WC_Admin_Meta_Boxes { public static function add_error($t) { $GLOBALS['notices'][] = $t; } }
class WC_Order {
    public array $notes = [];
    public function __construct(public string $status, public string $method, public array $meta) {}
    public function get_id() { return 7; }
    public function get_status() { return $this->status; }
    public function has_status($s) { return in_array($this->status, (array) $s, true); }
    public function get_payment_method() { return $this->method; }
    public function get_meta($k, $single = true) { return $this->meta[$k] ?? ''; }
    public function update_meta_data($k, $v) { $this->meta[$k] = $v; }
    public function save() { return 7; }
    public function update_status($s, $note = '', $manual = false) { $this->status = $s; return true; }
    public function add_order_note($n, $c = 0, $u = false) { $this->notes[] = $n; }
}
foreach (['Orders/StatusModel', 'Shipping/CarrierStatus', 'Shipping/CodReconciliation'] as $class) {
    require $argv[1] . '/src/' . $class . '.php';
}
use MizzeySite\Shipping\CodReconciliation;
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['notices'] = [];
    $GLOBALS['order'] = $order = new WC_Order($case['status'], $case['method'], $case['meta']);
    $_POST = $case['post'] + ['mizzey_cod_remittance_nonce' => 'nonce', 'order_status' => 'wc-' . $case['status']];
    CodReconciliation::save(7);
    ob_start();
    CodReconciliation::panel($order);
    $out[] = ['status' => $order->status, 'posted' => $_POST['order_status'], 'meta' => (object) $order->meta, 'notes' => $order->notes, 'notices' => $GLOBALS['notices'], 'panel' => ob_get_clean()];
}
echo json_encode($out);
"""

COLLECTED, REMITTED, AT, REFERENCE = "_mizzey_cod_collected", "_mizzey_cod_remitted", "_mizzey_cod_remitted_at", "_mizzey_cod_remittance_ref"
ASK = "Give the amount remitted and its date."
UNREAD = "Type the amount remitted in figures with no comma and at most two decimals, for example 1250.50."
KEPT = "The recorded remittance was not changed. To correct it, type the right amount and date."
DAY = "2026-12-20"


def save(amount: str | None, day: str = "", reference: str = "", collected: str = "1000.00", recorded: str = "", status: str = "cod-collected", method: str = "cod") -> dict:
    """The order after one save of its screen, with these values in the panel."""
    exe = shutil.which("php")
    if exe is None:
        raise unittest.SkipTest("php is not on PATH")
    post = {"mizzey_cod_remitted_at": day, "mizzey_cod_reference": reference} | ({} if amount is None else {"mizzey_cod_remitted": amount})
    meta = {COLLECTED: collected, "_mizzey_cod_collected_at": "1793627100"} if collected else {}
    if recorded:
        meta |= {REMITTED: recorded, AT: DAY, REFERENCE: "R1"}
    case = {"status": status, "method": method, "meta": meta, "post": post}
    done = subprocess.run([exe, "-r", RUN, str(SITE)], input=json.dumps([case]), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stdout + done.stderr)
    got = json.loads(done.stdout)[0]
    got["panel"] = html.unescape(re.sub(r"<[^>]+>", " ", got["panel"]))
    return got


class RemittedAgainstCollected(unittest.TestCase):
    def differs(self, amount: str, shown: str, gap: str, way: str, collected: str = "1000.00", held: str = "1000.00") -> None:
        got = save(amount, DAY, "R1", collected)
        fact = f"The amount remitted ({shown}) is {gap} {way} than the amount collected ({held}). Check it with the carrier."
        self.assertEqual(got["meta"][REMITTED], shown)
        self.assertEqual((got["status"], got["posted"]), ("completed", "wc-completed"), "the order still moves")
        self.assertEqual(got["notices"], ["Recorded. " + fact])
        self.assertIn(fact, got["panel"])
        self.assertNotIn("Recorded.", got["panel"])
        self.assertEqual(len(got["notes"]), 1)
        self.assertTrue(got["notes"][0].startswith(f"Cash remitted by the carrier: {shown} on {DAY}, reference R1 (recorded by staff)."))
        self.assertIn(held, got["notes"][0])
        self.assertIn(f"{gap} {way}", got["notes"][0])

    def test_ac1_less_than_collected_is_recorded_and_said(self) -> None:
        self.differs("950", "950.00", "50.00", "less")

    def test_ac1_more_than_collected_is_recorded_and_said(self) -> None:
        self.differs("1000.5", "1000.50", "0.50", "more")

    def test_ac1_one_piastre_is_a_difference_and_float_dust_is_not(self) -> None:
        self.differs("1000.10", "1000.10", "0.01", "less", collected="1000.11", held="1000.11")
        self.assertEqual(save("0.3", DAY, collected=str(0.1 + 0.2))["notices"], [])

    def test_ac1_the_same_amount_says_nothing(self) -> None:
        for amount, collected in (("950", "950.00"), ("950.00", "950"), ("950.5", "950.50")):
            with self.subTest(amount=amount, collected=collected):
                got = save(amount, DAY, "", collected)
                self.assertEqual(got["status"], "completed")
                self.assertEqual(got["notices"], [])
                self.assertEqual(len(got["notes"]), 1)
                self.assertTrue(got["notes"][0].endswith("(recorded by staff)."))
                self.assertNotIn("Check it with the carrier", got["panel"])

    def test_ac1_the_panel_keeps_the_fact_until_the_amount_is_corrected(self) -> None:
        later = save("950.00", DAY, "R1", recorded="950.00", status="completed")
        self.assertEqual((later["notices"], later["notes"]), ([], []), "an unchanged panel records nothing again")
        self.assertIn("(950.00) is 50.00 less than the amount collected (1000.00)", later["panel"])
        corrected = save("1000", DAY, "R1", recorded="950.00", status="completed")
        self.assertEqual(corrected["meta"][REMITTED], "1000.00")
        self.assertNotIn("Check it with the carrier", corrected["panel"])


class NothingDroppedInSilence(unittest.TestCase):
    def test_ac2_an_emptied_amount_keeps_the_recorded_remittance_and_says_so(self) -> None:
        for day, reference in ((DAY, "R1"), ("", ""), ("2026-12-21", "R2")):
            with self.subTest(day=day, reference=reference):
                got = save("", day, reference, recorded="950.00", status="completed")
                self.assertEqual([got["meta"][k] for k in (REMITTED, AT, REFERENCE)], ["950.00", DAY, "R1"])
                self.assertEqual(got["notices"], [KEPT])
                self.assertEqual(got["notes"], [])

    def test_ac2_a_date_or_a_reference_with_no_amount_asks_for_the_amount(self) -> None:
        for amount, day, reference in (("", DAY, ""), ("", "", "R1"), ("  ", DAY, "R1")):
            with self.subTest(amount=amount, day=day, reference=reference):
                got = save(amount, day, reference)
                self.assertNotIn(REMITTED, got["meta"])
                self.assertNotIn(AT, got["meta"])
                self.assertEqual((got["status"], got["notices"], got["notes"]), ("cod-collected", [ASK], []))

    def test_ac2_an_amount_the_panel_cannot_read_is_refused_with_how_to_type_it(self) -> None:
        for amount in ("1,000", "950.005", "-5", "950 EGP"):
            with self.subTest(amount=amount):
                got = save(amount, DAY)
                self.assertEqual((got["status"], got["notices"], got["notes"]), ("cod-collected", [UNREAD], []))
                self.assertNotIn(REMITTED, got["meta"])

    def test_ac2_zero_is_refused_and_not_dropped(self) -> None:
        got = save("0", DAY)
        self.assertEqual((got["status"], got["notices"]), ("cod-collected", [ASK]))
        self.assertNotIn(REMITTED, got["meta"])

    def test_ac2_nothing_typed_says_nothing(self) -> None:
        for got in (save(""), save(None), save("", collected="", status="processing"), save("", DAY, method="paytabs_all")):
            self.assertEqual((got["notices"], got["notes"]), ([], []))


if __name__ == "__main__":
    unittest.main()
