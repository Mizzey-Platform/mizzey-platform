"""Scenarios and their browser scripts run on either of the two local test sites, and on no other host.

The two helpers are run as they are (PHP and node, no site, database or browser), and the scenario and browser sources
are read for a guard that names the first site alone.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
INTEGRATION = ROOT / "mizzey-site" / "tests" / "integration"
BROWSER = ROOT / "mizzey-site" / "tests" / "browser"
PHP = shutil.which("php")
NODE = shutil.which("node")

SITES = ["http://mizzey.local/cart/", "http://mizzey2.localhost:8082/ar/cart/"]
OTHERS = [
    "http://mizzey.localhost/cart/",  # a preview copy, not a test site
    "http://mizzey2.local/cart/",
    "http://mizzey.local.example.com/cart/",
    "http://shop.mizzey.local/cart/",
    "http://localhost:8082/cart/",
    "https://staging.mizzey.com/cart/",
    "https://mizzey.com/cart/",
]

# The scenarios whose guard was tied to the first site, and the browser scripts they run.
SCENARIOS = [
    "t159-cart-page", "t160-cart-changes", "t161-checkout-address", "t164-checkout-shipping",
    "t165-checkout-payment", "t167-order-received", "t187-save-for-later-page", "t193-account-saved",
]
SCRIPTS = [
    "cart-changes", "save-for-later", "checkout-address", "checkout-shipping", "checkout-payment", "order-received",
    "account-saved",
]

FIRST_SITE = re.compile(r"mizzey\\*\.local(?![a-z])")
# Not guards: a default an environment variable replaces, and a probe address a filter hands back.
ALLOWED = ["process.env.MIZZEY_BASE || 'http://mizzey.local'", "'http://mizzey.local/t23-override-probe/'"]


def read(path: Path) -> str:
    return path.read_text(encoding="utf-8")


@unittest.skipUnless(PHP, "php is needed")
class ScenarioGuard(unittest.TestCase):
    def answer(self, address: str) -> bool:
        code = (
            "function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }"
            f"function home_url() {{ return {json.dumps(address)}; }}"
            f"require {json.dumps((INTEGRATION / '_local_site.php').as_posix())};"
            "echo json_encode(\\MizzeySite\\Tests\\Integration\\is_local_test_site());"
        )
        done = subprocess.run([PHP, "-r", code], capture_output=True, text=True, encoding="utf-8", timeout=30)
        self.assertEqual(0, done.returncode, done.stdout + done.stderr)
        return json.loads(done.stdout)

    def test_both_local_test_sites_are_accepted(self) -> None:
        for address in SITES:
            self.assertIs(True, self.answer(address), address)

    def test_every_other_host_is_refused(self) -> None:
        for address in OTHERS:
            self.assertIs(False, self.answer(address), address)


@unittest.skipUnless(NODE, "node is needed")
class BrowserGuard(unittest.TestCase):
    def run_node(self, code: str) -> subprocess.CompletedProcess:
        load = f"const {{ localSite }} = require({json.dumps((BROWSER / '_local.cjs').as_posix())});"
        return subprocess.run([NODE, "-e", load + code], capture_output=True, text=True, encoding="utf-8", timeout=30)

    def test_the_origin_keeps_its_port_and_the_cookie_domain_does_not(self) -> None:
        done = self.run_node(
            "const s = localSite('http://mizzey2.localhost:8082/ar/cart/');"
            "console.log(JSON.stringify([s.origin, s.hostname]));"
        )
        self.assertEqual(0, done.returncode, done.stderr)
        self.assertEqual(["http://mizzey2.localhost:8082", "mizzey2.localhost"], json.loads(done.stdout))

    def test_only_requests_that_leave_the_site_are_stopped(self) -> None:
        for address in SITES:
            origin = address.split("/ar/")[0].split("/cart/")[0]
            host = origin.removeprefix("http://")
            own = [origin + "/", address]
            away = [
                "https://example.com/", f"http://{host}.example.com/", f"http://example.com/{host}/",
                "http://mizzey2.localhost/" if ":" in host else "http://mizzey.local:8082/",
            ]
            done = self.run_node(
                f"const s = localSite({json.dumps(address)});"
                f"console.log(JSON.stringify({json.dumps(own + away)}.map((u) => s.outside.test(u))));"
            )
            self.assertEqual(0, done.returncode, done.stderr)
            self.assertEqual([False] * len(own) + [True] * len(away), json.loads(done.stdout), address)

    def test_a_plan_for_any_other_host_is_refused(self) -> None:
        for address in OTHERS:
            done = self.run_node(f"localSite({json.dumps(address)});")
            self.assertNotEqual(0, done.returncode, address)
            self.assertIn("Not a local test site", done.stderr, address)


class NoFirstSiteOnlyGuard(unittest.TestCase):
    def test_no_scenario_or_browser_script_names_the_first_site_in_its_code(self) -> None:
        found = []
        for path in [*INTEGRATION.glob("*.php"), *BROWSER.glob("*.cjs")]:
            if path.name in ("_local_site.php", "_local.cjs"):
                continue
            for number, line in enumerate(read(path).splitlines(), 1):
                if line.lstrip().startswith(("//", "*", "/*")):
                    continue
                for allowed in ALLOWED:
                    line = line.replace(allowed, "")
                if FIRST_SITE.search(line):
                    found.append(f"{path.name}:{number}")
        self.assertEqual([], sorted(found))

    def test_each_of_the_scenarios_asks_the_shared_guard(self) -> None:
        for name in SCENARIOS:
            self.assertIn("is_local_test_site()", read(INTEGRATION / f"{name}.php"), name)

    def test_the_cart_page_scenario_fails_on_another_host_instead_of_skipping(self) -> None:
        self.assertIn("$check( is_local_test_site(),", read(INTEGRATION / "t159-cart-page.php"))

    def test_each_of_the_browser_scripts_takes_its_site_from_the_plan(self) -> None:
        for name in SCRIPTS:
            self.assertIn("localSite(", read(BROWSER / f"{name}.cjs"), name)


if __name__ == "__main__":
    unittest.main()
