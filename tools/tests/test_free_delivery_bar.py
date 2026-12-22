"""Spec 072 slice 5 (B1 to B4, C1-Mini-Cart): which free delivery form the cart shows, and which lines it counts.

`MizzeySite\\Cart\\FreeShippingProgress` says what the cart still needs for free delivery (specs/018, CART-07). The
cart page and the mini cart draw it in one of the board's forms: the money rule (B1, "Add EGP 530 more"), the items
rule (B2, "Add 1 more item"), reached under either rule (B3) and no box when no rule is set (B4). The bar's share is
what the cart already has of the rule's minimum: (minimum - needed) / minimum, so EGP 530 short of 1,000 is 47 percent
and 1 item short of 3 is 67. A line out of stock is left out of the subtotal and the total (D3), so the bar leaves it
out too: its amount (after its discount, unless the rule ignores discounts; with its tax where prices show tax) and
its units do not count towards the minimum.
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
require $argv[1] . '/Cart/FreeShippingProgress.php';
use MizzeySite\Cart\FreeShippingProgress as F;
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as [$call, $args]) {
    $out[] = F::$call(...$args);
}
echo json_encode($out);
"""


def run(calls: list[list]) -> list:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SRC)], input=json.dumps(calls), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


def progress(free=False, items=None, items_min=None, amount=None, amount_min=None) -> dict:
    return {"free": free, "items_needed": items, "items_minimum": items_min, "amount_needed": amount, "amount_minimum": amount_min}


class FreeDeliveryBarTest(unittest.TestCase):
    def test_b1_money_rule_far_and_close_with_the_share_of_the_minimum(self):
        got = run([
            ["bar", [progress(amount="530.00", amount_min="1000")]],
            ["bar", [progress(amount="60.00", amount_min="1000")]],
        ])
        self.assertEqual(got, [
            {"form": "amount", "need": "530.00", "percent": 47},
            {"form": "amount", "need": "60.00", "percent": 94},
        ])

    def test_b2_items_rule_one_and_two_more_items_of_three(self):
        got = run([
            ["bar", [progress(items=1, items_min=3)]],
            ["bar", [progress(items=2, items_min=3)]],
        ])
        self.assertEqual(got, [
            {"form": "items", "need": 1, "percent": 67},
            {"form": "items", "need": 2, "percent": 33},
        ])

    def test_b3_reached_under_either_rule_is_full(self):
        got = run([["bar", [progress(free=True)]]])
        self.assertEqual(got, [{"form": "reached", "need": None, "percent": 100}])

    def test_b4_no_rule_no_box(self):
        got = run([["bar", [progress()]], ["bar", [{"free": False, "items_needed": None, "amount_needed": None}]]])
        self.assertEqual(got, [None, None])

    def test_b1_b2_with_both_rules_the_money_rule_is_drawn(self):
        got = run([["bar", [progress(items=1, items_min=3, amount="200.00", amount_min="1000")]]])
        self.assertEqual(got, [{"form": "amount", "need": "200.00", "percent": 80}])

    def test_d3_an_out_of_stock_line_is_not_counted_towards_the_minimum(self):
        lines = {
            "a1": {"quantity": 2, "line_subtotal": 1000.0, "line_subtotal_tax": 140.0, "line_total": 900.0, "line_tax": 126.0},
            "a3": {"quantity": 1, "line_subtotal": 1400.0, "line_subtotal_tax": 196.0, "line_total": 1260.0, "line_tax": 176.4},
        }
        # without(lines, out keys, the rule ignores discounts, prices show tax)
        got = run([
            ["without", [lines, ["a3"], False, False]],
            ["without", [lines, ["a3"], True, False]],
            ["without", [lines, ["a3"], False, True]],
            ["without", [lines, [], False, False]],
            ["unitsWithout", [lines, ["a3"]]],
            ["unitsWithout", [lines, ["a1", "a3"]]],
        ])
        self.assertEqual(got, [1260.0, 1400.0, 1436.4, 0, 1, 3])


if __name__ == "__main__":
    unittest.main()
