"""The checkout's browser units run in Chromium (spec 074).

Runs `mizzey-site/tests/browser/checkout-busy-unit.cjs` (the step buttons, Apply and Place order while they wait),
`mizzey-site/tests/browser/checkout-refused-cash-unit.cjs` (cash on delivery refused on the Payment step),
`mizzey-site/tests/browser/checkout-note-unit.cjs` (the order note when the summary is drawn again),
`mizzey-site/tests/browser/checkout-changed-unit.cjs` (an order that changed since it was reviewed) and
`mizzey-site/tests/browser/order-pay-unit.cjs` (the pay page and its return frames). Each serves the theme's own
CSS and script on a made-up address, so no WordPress database is needed, but they need node, the PHP command line
and Playwright on the developer's machine, so they run only when MIZZEY_BROWSER_TESTS=1 is set:

    MIZZEY_BROWSER_TESTS=1 python -m unittest tools.tests.test_checkout_browser_units
"""

from __future__ import annotations

import os
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
UNITS = ROOT / "mizzey-site" / "tests" / "browser"


@unittest.skipUnless(os.environ.get("MIZZEY_BROWSER_TESTS") == "1", "set MIZZEY_BROWSER_TESTS=1 to run the browser check")
class CheckoutBrowserUnits(unittest.TestCase):
    def run_unit(self, name: str) -> None:
        node = shutil.which("node")
        self.assertIsNotNone(node, "node is needed")
        done = subprocess.run([node, str(UNITS / name)], cwd=ROOT, capture_output=True, text=True, encoding="utf-8", timeout=240)
        self.assertNotIn("SKIP:", done.stdout, "Playwright was not found")
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        self.assertNotIn("not ok", done.stdout, done.stdout)

    def test_busy_buttons(self) -> None:
        self.run_unit("checkout-busy-unit.cjs")

    def test_refused_cash(self) -> None:
        self.run_unit("checkout-refused-cash-unit.cjs")

    def test_order_note(self) -> None:
        self.run_unit("checkout-note-unit.cjs")

    def test_changed_order(self) -> None:
        self.run_unit("checkout-changed-unit.cjs")

    def test_pay_page(self) -> None:
        self.run_unit("order-pay-unit.cjs")


if __name__ == "__main__":
    unittest.main()
