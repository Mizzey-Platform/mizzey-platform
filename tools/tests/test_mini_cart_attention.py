"""Spec 072 slice 5, C1-Mini-Cart final round (14 December 2026): the mini cart's lines that need the shopper.

The drawer shows the cart page's single grouped notice under its head, each line's sentence, an out of stock line
"Not counted in your total" and left out of the subtotal, and Checkout held with its sentence. The mini cart reads the
Store API, so the cart's `extensions.mizzey.attention` carries what the cart page knows from CartAttention::lines():
each line's state by key (never a stock figure), for a changed price the price it was added at in minor units as the
cart shows prices, and whether a line holds Checkout (D8).
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

RUN = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Cart/CartAttention.php';
use MizzeySite\Cart\CartAttention as A;
[$lines, $decimals] = json_decode(file_get_contents('php://stdin'), true);
// The shown price: the stored price with a 14 percent tax, as a cart that shows prices with tax would.
echo json_encode(A::payload($lines, static fn (string $key, float $price): float => $price * 1.14, $decimals), JSON_FORCE_OBJECT);
"""


def payload(lines: dict, decimals: int = 2) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SRC)], input=json.dumps([lines, decimals]), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def line(state: str, holds: bool = False, added: float | None = None, now: float = 0.0) -> dict:
    return {"state": state, "plus_off": False, "holds": holds, "added": added, "now": now}


class MiniCartAttentionTest(unittest.TestCase):
    def test_grouped_notice_two_reasons_holds_checkout_and_names_each_state(self):
        got = payload({"a": line(""), "b": line("over", True), "c": line("out", True), "d": line("limit")})
        self.assertEqual(got, {"lines": {"b": "over", "c": "out", "d": "limit"}, "was": {}, "held": True})

    def test_a_changed_price_alone_does_not_hold_and_carries_the_price_it_was_added_at(self):
        got = payload({"e": line("price", False, 3000.0, 3070.0)})
        self.assertEqual(got, {"lines": {"e": "price"}, "was": {"e": "342000"}, "held": False})

    def test_nothing_to_say_is_empty_lists_and_not_held(self):
        got = payload({"a": line(""), "b": line("")}, 0)
        self.assertEqual(got, {"lines": {}, "was": {}, "held": False})

    def test_not_confirmed_holds_and_minor_units_follow_the_store_decimals(self):
        got = payload({"f": line("unconfirmed", True), "g": line("price", False, 99.5, 100.0)}, 0)
        self.assertEqual(got, {"lines": {"f": "unconfirmed", "g": "price"}, "was": {"g": "113"}, "held": True})


if __name__ == "__main__":
    unittest.main()
