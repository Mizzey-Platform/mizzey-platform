"""The tracking address on the order screen (specs/087-orders-admin-fixes, FR-004; ADM-89).

The real `ShipmentBox` is run by the PHP command line through the order screen's own save, with the order, the request
and WooCommerce's notices stubbed. An address that is not accepted never wipes the one on the order. Each test is named
after the criterion it proves.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

SITE = Path(__file__).resolve().parents[2] / "mizzey-site"

RUN = r"""
namespace MizzeySite\Emails {
    // The metas are the real class's; the late email is not part of this.
    class Shipped {
        public const CARRIER = 'carrier';
        public const TRACKING = 'tracking';
        public const URL = 'url';
        public static function followUp($order) { $GLOBALS['followed']++; }
    }
}
namespace {
define('ABSPATH', __DIR__);
function __($t, $d = '') { return $d === 'mizzey-site' ? $t : "[no domain] $t"; }
function wp_unslash($v) { return $v; }
function sanitize_text_field($t) { return trim(preg_replace('/\s+/', ' ', strip_tags((string) $t))); }
function wp_verify_nonce($n, $a) { return $n === 'nonce'; }
function current_user_can($c) { return true; }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function esc_url_raw($u, $p = null) { return $u; }
function wp_get_current_user() { return new class { public $user_login = 'staff'; public function exists() { return true; } }; }
class WC_Admin_Meta_Boxes { public static function add_error($t) { $GLOBALS['notices'][] = $t; } }
class WC_Order {
    public array $notes = [];
    public function __construct(public array $meta) {}
    public function get_meta($k, $single = true) { return $this->meta[$k] ?? ''; }
    public function update_meta_data($k, $v) { $this->meta[$k] = $v; }
    public function save_meta_data() {}
    public function add_order_note($n, $c = 0, $u = false) { $this->notes[] = $n; }
}
require $argv[1] . '/src/Orders/ShipmentBox.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['notices'] = [];
    $GLOBALS['followed'] = 0;
    $order = new WC_Order($case['meta']);
    $_POST = ['mizzey_shipment_nonce' => 'nonce', 'mizzey_shipment' => $case['post']];
    MizzeySite\Orders\ShipmentBox::save(7, $order);
    $out[] = ['meta' => $order->meta, 'notes' => $order->notes, 'notices' => $GLOBALS['notices'], 'followed' => $GLOBALS['followed']];
}
echo json_encode($out);
}
"""

GOOD = "https://carrier.example/track/1"
NOT_SAVED = ("The tracking address was not saved: it must be a full web address that starts with http:// or https://, for example https://carrier.com/track/123. "
             "The address already on the order was kept.")
NOTHING_KEPT = NOT_SAVED.removesuffix(" The address already on the order was kept.")
REFUSED = {
    "another scheme": "ftp://carrier.example/1",
    "a script": "javascript:alert(1)",
    "no scheme": "carrier.example/1",
    "no dotted host": "https://carrier/1",
    "over 500 characters": "https://carrier.example/" + "a" * 480,
}


def save(typed: str, stored: str = GOOD, carrier: str = "Bosta", tracking: str = "X1") -> dict:
    """An order with a shipment on it, after one save of its screen."""
    exe = shutil.which("php")
    if exe is None:
        raise unittest.SkipTest("php is not on PATH")
    case = {"meta": {"carrier": "Bosta", "tracking": "X1", "url": stored}, "post": {"carrier": carrier, "tracking": tracking, "url": typed}}
    done = subprocess.run([exe, "-r", RUN, str(SITE)], input=json.dumps([case]), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)[0]


class TrackingAddress(unittest.TestCase):
    def test_ac4_an_address_not_accepted_keeps_the_stored_one_and_saves_the_rest(self) -> None:
        for why, typed in REFUSED.items():
            with self.subTest(why=why):
                got = save(typed, carrier="Aramex", tracking="Y2")
                self.assertEqual(got["meta"], {"carrier": "Aramex", "tracking": "Y2", "url": GOOD})
                self.assertEqual(got["notices"], [NOT_SAVED])
                self.assertEqual(got["notes"], ["Shipment corrected by staff: carrier Bosta to Aramex, tracking number X1 to Y2."])

    def test_ac4_an_address_not_accepted_alone_changes_nothing_but_is_said(self) -> None:
        got = save(REFUSED["another scheme"])
        self.assertEqual((got["meta"]["url"], got["notices"], got["notes"], got["followed"]), (GOOD, [NOT_SAVED], [], 0))

    def test_ac4_with_no_address_on_the_order_the_message_does_not_say_one_was_kept(self) -> None:
        got = save(REFUSED["another scheme"], stored="")
        self.assertEqual((got["meta"]["url"], got["notices"]), ("", [NOTHING_KEPT]))

    def test_ac4_an_empty_field_clears_the_address_and_the_note_says_so(self) -> None:
        for typed in ("", "  "):
            got = save(typed)
            self.assertEqual((got["meta"]["url"], got["notices"]), ("", []))
            self.assertEqual(len(got["notes"]), 1)
            self.assertIn("Tracking address removed.", got["notes"][0])

    def test_ac4_a_new_address_is_saved_and_the_note_names_it(self) -> None:
        got = save("  https://carrier.example/track/2 ")
        self.assertEqual((got["meta"]["url"], got["notices"]), ("https://carrier.example/track/2", []))
        self.assertIn("Tracking address: https://carrier.example/track/2", got["notes"][0])

    def test_ac4_an_unchanged_screen_says_nothing(self) -> None:
        # A stored address the rule would refuse today came from elsewhere: staff did not type it, so it is not refused.
        for stored in (GOOD, "https://carrier/1"):
            with self.subTest(stored=stored):
                got = save(stored, stored=stored)
                self.assertEqual((got["meta"]["url"], got["notices"], got["notes"]), (stored, [], []))


if __name__ == "__main__":
    unittest.main()
