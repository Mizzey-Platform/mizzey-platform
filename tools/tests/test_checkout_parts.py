"""Two rules about the parts of the checkout page (specs/074).

FR-021: a district typed by hand is a plain text field, so it is "Choose from the list" beside it that says it opens a
list and that the list is closed; the button shows only while the district is typed, so that is always true.
FR-016: the site scenarios run without the theme and load its parts themselves; the page's end is the compact footer,
so a scenario that loads the checkout page loads that part before it.
"""

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]

RUN = r"""
namespace MizzeySite\Checkout { final class CheckoutAddress { public static function label(string $key): string { return 'District'; } } }
namespace MizzeySite\Address { final class AddressDirectory { public const UNLISTED = '__unlisted'; } }
namespace {
const ABSPATH = '/';
function __($t, $d = null) { return $t; }
function esc_html__($t, $d = null) { return $t; }
function esc_attr__($t, $d = null) { return $t; }
function esc_html($t) { return htmlspecialchars((string) $t); }
function esc_attr($t) { return htmlspecialchars((string) $t); }
function add_action(...$a) {}
function add_filter(...$a) {}
foreach (['icons', 'components', 'checkout-page'] as $part) { require $argv[1] . "/mizzey-theme/inc/{$part}.php"; }
$draw = static fn (array $values): string => \MizzeySite\Theme\Checkout\district(['Maadi' => 'Maadi'], $values, '');
echo json_encode(['typed' => $draw(['district' => 'New Quarter', 'district_unlisted' => '1']), 'listed' => $draw(['district' => 'Maadi'])]);
}
"""


class CheckoutParts(unittest.TestCase):
    def test_fr021_the_way_back_to_the_list_says_the_list_is_closed(self) -> None:
        php = shutil.which("php")
        if php is None:
            self.skipTest("php is not on PATH")
        run = subprocess.run([php, "-r", RUN, "--", str(ROOT)], capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(0, run.returncode, run.stdout + run.stderr)
        for case, drawn in json.loads(run.stdout).items():
            with self.subTest(case=case):
                button = re.search(r'<button [^>]*class="mizzey-picker__back"[^>]*>', drawn)
                self.assertIsNotNone(button)
                says = dict(re.findall(r'(aria-[a-z]+)="([^"]*)"', button.group(0)))
                self.assertEqual({"aria-haspopup": "dialog", "aria-expanded": "false", "aria-controls": "mizzey-checkout-district-popup"}, says)
                self.assertEqual(1, drawn.count('<dialog class="mizzey-picker__popup" id="mizzey-checkout-district-popup"'))
                # The field itself says nothing of a list before the picker's script gives it one.
                self.assertNotRegex(re.search(r'<input [^>]*id="mizzey-checkout-district"[^>]*>', drawn).group(0), r"aria-expanded|role=")

    def test_fr016_a_scenario_that_loads_the_checkout_page_loads_its_footer_first(self) -> None:
        loads = {}
        for file in sorted((ROOT / "mizzey-site/tests/integration").glob("t*.php")):
            code = file.read_text(encoding="utf-8")
            for parts in re.findall(r"foreach \( array\(([^)]*'checkout-page'[^)]*)\)", code):
                loads.setdefault(file.name, []).append(re.findall(r"'([\w-]+)'", parts))
            direct = re.findall(r"require_once [^;]*/mizzey-theme/inc/([\w-]+)\.php'", code)
            if "checkout-page" in direct:
                loads.setdefault(file.name, []).append(direct)
        self.assertGreaterEqual(len(loads), 5)
        for name, lists in loads.items():
            for parts in lists:
                with self.subTest(scenario=name):
                    self.assertIn("compact-footer", parts[: parts.index("checkout-page")])


if __name__ == "__main__":
    unittest.main()
