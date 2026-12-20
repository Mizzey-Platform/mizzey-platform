"""Spec 072 slice 4 (D1 to D8, F3): which sentence a cart line carries and which lines hold Checkout.

`MizzeySite\\Cart\\CartAttention` reads the stock answer CartStock already has for a line (known, enough for its
quantity, enough for one more, any at all) and the price the line was added at, and gives the line one state: too many
(D2), out of stock (D3), not confirmed (D5), the price changed (D6), at its limit (D1) or nothing. Too many, out of stock
and not confirmed hold Checkout (D8); the limit and a changed price do not. The notice above the lines (D7, the closed
14 December round) is one grouped notice when several things need the shopper at once; a lone line says so on its line
only, and an item gone from the shop (D4) or a quantity lowered when carts joined (F3) alone is a notice of its own. No stock figure goes in.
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
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as [$call, $args]) {
    $out[] = A::$call(...$args);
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


class CartAttentionTest(unittest.TestCase):
    def test_d1_d2_d3_d5_stock_states_from_the_answer(self):
        # stock(known, enough for the quantity, enough for one more, any at all)
        got = run([
            ["stock", [True, True, True, True]],
            ["stock", [True, True, False, True]],
            ["stock", [True, False, False, True]],
            ["stock", [True, False, False, False]],
            ["stock", [False, False, False, False]],
        ])
        self.assertEqual(got, ["", "limit", "over", "out", "unconfirmed"])

    def test_d2_d3_d5_hold_checkout_d1_d6_do_not(self):
        got = run([["holds", [s]] for s in ["over", "out", "unconfirmed", "limit", "price", ""]])
        self.assertEqual(got, [True, True, True, False, False, False])

    def test_d1_d2_plus_is_off_d3_has_no_stepper_d5_plus_works(self):
        got = run([["plusOff", [s]] for s in ["limit", "over", "unconfirmed", "price", ""]])
        self.assertEqual(got, [True, True, False, False, False])

    def test_d6_price_changed_since_added_either_way_and_never_without_a_record(self):
        got = run([
            ["changed", [3400.0, 3500.0]],
            ["changed", [3500.0, 3400.0]],
            ["changed", [3500.0, 3500.0]],
            ["changed", [3500.0, 3500.001]],
            ["changed", [None, 3500.0]],
        ])
        self.assertEqual(got, [True, True, False, False, False])

    def test_d6_a_stock_problem_wins_over_the_price_and_the_price_over_the_limit(self):
        got = run([
            ["state", ["over", 3400.0, 3500.0]],
            ["state", ["unconfirmed", 3400.0, 3500.0]],
            ["state", ["limit", 3400.0, 3500.0]],
            ["state", ["limit", 3500.0, 3500.0]],
            ["state", ["", 3400.0, 3500.0]],
            ["state", ["", None, 3500.0]],
        ])
        self.assertEqual(got, ["over", "unconfirmed", "price", "limit", "price", ""])

    def test_d7_rows_are_the_stock_problems_and_the_price_never_the_limit(self):
        got = run([["listed", [s]] for s in ["over", "out", "unconfirmed", "price", "limit", ""]])
        self.assertEqual(got, [True, True, True, True, False, False])

    def test_d7_d4_f3_one_grouped_notice_for_several_a_lone_line_on_its_line_d4_or_f3_alone_their_own(self):
        # form(line rows, items gone from the shop, quantities lowered when carts joined)
        got = run([
            ["form", [0, 0, 0]],
            ["form", [1, 0, 0]],
            ["form", [2, 0, 0]],
            ["form", [0, 1, 0]],
            ["form", [0, 0, 1]],
            ["form", [0, 1, 1]],
            ["form", [0, 0, 2]],
            ["form", [1, 1, 0]],
        ])
        self.assertEqual(got, ["", "", "grouped", "gone", "lowered", "grouped", "grouped", "grouped"])


if __name__ == "__main__":
    unittest.main()
