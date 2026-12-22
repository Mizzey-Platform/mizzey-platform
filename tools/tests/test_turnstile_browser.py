"""The Turnstile script's browser unit runs in Chromium (spec 070, slice 2, FR-001).

Runs `mizzey-site/tests/browser/turnstile-unit.cjs`, which serves the script and a stub of Cloudflare's on a made-up
address, so no WordPress database is needed, but it needs node and Playwright on the developer's machine, so it runs
only when MIZZEY_BROWSER_TESTS=1 is set:

    MIZZEY_BROWSER_TESTS=1 python -m unittest tools.tests.test_turnstile_browser
"""

from __future__ import annotations

import os
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
UNIT = ROOT / "mizzey-site" / "tests" / "browser" / "turnstile-unit.cjs"


@unittest.skipUnless(os.environ.get("MIZZEY_BROWSER_TESTS") == "1", "set MIZZEY_BROWSER_TESTS=1 to run the browser check")
class Fr001TurnstileBrowser(unittest.TestCase):
    def test_lazy_load_held_send_fail_open_and_no_ring_after_touch(self) -> None:
        node = shutil.which("node")
        self.assertIsNotNone(node, "node is needed")
        done = subprocess.run([node, str(UNIT)], cwd=ROOT, capture_output=True, text=True, encoding="utf-8", timeout=240)
        self.assertNotIn("SKIP:", done.stdout, "Playwright was not found")
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        self.assertNotIn("not ok", done.stdout, done.stdout)


if __name__ == "__main__":
    unittest.main()
