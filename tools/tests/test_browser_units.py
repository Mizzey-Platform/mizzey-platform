"""Every browser unit runs somewhere: the ones no other test names run here.

A browser unit (`mizzey-site/tests/browser/*-unit.cjs`) serves the theme's own CSS and script on a made-up address, so it
needs no WordPress database, but it needs node, the PHP command line and Playwright. A new one is picked up here by its
name alone, so none is forgotten and goes stale. They run only when MIZZEY_BROWSER_TESTS=1 is set:

    MIZZEY_BROWSER_TESTS=1 python -m unittest tools.tests.test_browser_units
"""

from __future__ import annotations

import os
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
UNITS = ROOT / "mizzey-site" / "tests" / "browser"


def named_elsewhere() -> str:
    """The text of every other test that could run a unit: the Python tests and the site scenarios."""
    others = [p for p in (ROOT / "tools" / "tests").glob("test_*.py") if p.name != Path(__file__).name]
    others += (ROOT / "mizzey-site" / "tests" / "integration").glob("*.php")
    return "\n".join(p.read_text(encoding="utf-8") for p in others)


def left_over() -> list[str]:
    elsewhere = named_elsewhere()
    return sorted(p.name for p in UNITS.glob("*-unit.cjs") if p.name not in elsewhere)


@unittest.skipUnless(os.environ.get("MIZZEY_BROWSER_TESTS") == "1", "set MIZZEY_BROWSER_TESTS=1 to run the browser check")
class BrowserUnits(unittest.TestCase):
    def test_each_unit(self) -> None:
        node = shutil.which("node")
        self.assertIsNotNone(node, "node is needed")
        units = left_over()
        self.assertTrue(units, "no browser unit was found, so nothing was checked")
        for name in units:
            with self.subTest(name):
                done = subprocess.run([node, str(UNITS / name)], cwd=ROOT, capture_output=True, text=True, encoding="utf-8", timeout=420)
                self.assertNotIn("SKIP:", done.stdout, "Playwright was not found")
                self.assertEqual(0, done.returncode, done.stdout[-4000:] + done.stderr[-2000:])
                self.assertNotIn("not ok", done.stdout, done.stdout[-4000:])


if __name__ == "__main__":
    unittest.main()
