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


THEME = ROOT / "mizzey-theme"


class TheAttentionLookIsInNoPagesLoad(unittest.TestCase):
    """D-21 byte budgets: the D1 to D8 styles load only where they are used, never with every product page or checkout."""

    def test_the_mini_carts_attention_look_is_fetched_by_its_script_at_the_first_cart_that_needs_it(self):
        css = (THEME / "assets" / "css" / "mini-cart.css").read_text(encoding="utf-8")
        self.assertNotIn(".mizzey-minicart__says", css)
        self.assertIn(".mizzey-minicart__says", (THEME / "assets" / "css" / "mini-cart-attention.css").read_text(encoding="utf-8"))
        self.assertIn("'attentionStyle' => esc_url_raw(attention_style())", (THEME / "inc" / "mini-cart.php").read_text(encoding="utf-8"))
        script = (THEME / "assets" / "js" / "mini-cart.js").read_text(encoding="utf-8")
        self.assertIn("link.href = state.attentionStyle;", script)
        self.assertIn("ask( 'cart' ).then( looked )", script)

    def test_the_cart_pages_own_rules_are_enqueued_on_the_cart_page_and_not_the_checkout(self):
        self.assertIn("assets/css/cart-only.css", (THEME / "inc" / "cart-page.php").read_text(encoding="utf-8"))
        self.assertNotIn("cart-only.css", (THEME / "inc" / "checkout-page.php").read_text(encoding="utf-8"))
        page = (THEME / "assets" / "css" / "cart-page.css").read_text(encoding="utf-8")
        for selector in (".mizzey-cart__says", ".mizzey-cart__attention", ".mizzey-cart__delivery", ".mizzey-cart-bar", ".mizzey-cart-page",
                         ".mizzey-cart__line", ".mizzey-cart__summary", ".mizzey-cart__empty", ".mizzey-cart__continue", ".mizzey-stepper"):
            self.assertNotIn(selector, page)


if __name__ == "__main__":
    unittest.main()
