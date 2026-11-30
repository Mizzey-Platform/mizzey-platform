"""The sealed letter that answers a home page sign-up can stand twice on a page (spec 066, slice 5; HOME-09).

`MizzeySite\\Blocks\\SignupLetter::render()` draws the envelope with gradients and a pattern, which an SVG names by id.
The section can be placed twice, so every id must start with the section's own, and every tone a drawing uses must be
one it defines itself. The drawing is decoration, so it is hidden from assistive technology, and it carries no address:
the page it is printed in may come from the cache every visitor shares.

The motion's script is fetched only when the field gets the focus, so it must import nothing and stay small.
"""

from __future__ import annotations

import gzip
import re
import shutil
import subprocess
import unittest
from pathlib import Path

from tools.release_pack import trim_comments

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
BLOCK = SRC / "Blocks" / "signup"
MOTION = ROOT / "mizzey-site" / "assets" / "signup-letter.js"

RUN = r"""
define('ABSPATH', __DIR__);
function esc_attr($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
require $argv[1] . '/Storefront/ProductCard.php';
require $argv[1] . '/Blocks/Section.php';
require $argv[1] . '/Blocks/SignupLetter.php';
echo \MizzeySite\Blocks\SignupLetter::render($argv[2]);
"""


def drawn(section: str) -> str:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SRC), section], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return done.stdout


def ids(html: str) -> list[str]:
    return re.findall(r'\bid="([^"]+)"', html)


class TheSealedLetter(unittest.TestCase):
    def test_two_sections_share_no_id(self) -> None:
        one, two = ids(drawn("mizzey-signup")), ids(drawn("mizzey-signup-2"))
        self.assertGreater(len(one), 0, "the drawing names its tones")
        self.assertEqual(len(one), len(set(one)), "an id repeats inside one drawing")
        self.assertEqual(set(), set(one) & set(two))
        self.assertTrue(all(name.startswith("mizzey-signup-2-") for name in two), two)

    def test_every_tone_used_is_the_drawings_own(self) -> None:
        for section in ("mizzey-signup", "mizzey-signup-2"):
            html = drawn(section)
            used = re.findall(r"url\(#([^)]+)\)", html)
            self.assertGreater(len(used), 0)
            self.assertEqual(set(), set(used) - set(ids(html)))

    def test_it_is_hidden_from_assistive_technology_and_empty_of_words(self) -> None:
        html = drawn("mizzey-signup")
        self.assertRegex(html, r'^<span class="mizzey-signup__letter" aria-hidden="true">')
        self.assertEqual("", re.sub(r"<[^>]+>", "", html).strip())

    def test_every_class_is_the_sections(self) -> None:
        names = " ".join(re.findall(r'class="([^"]+)"', drawn("mizzey-signup"))).split()
        self.assertEqual([], [name for name in names if not name.startswith("mizzey-signup__")])

    def test_every_layer_the_motion_moves_is_drawn_and_styled(self) -> None:
        html, css = drawn("mizzey-signup"), (BLOCK / "style.css").read_text(encoding="utf-8")
        for layer in ("stage", "ground", "back", "flap-open", "sheet", "paper", "paper-address", "pocket", "flap", "seal"):
            self.assertIn(f'class="mizzey-signup__{layer}"', html)
            self.assertIn(f".mizzey-signup__{layer} {{", css)


class TheMotion(unittest.TestCase):
    def test_it_is_its_own_small_file_that_the_page_does_not_load(self) -> None:
        source = MOTION.read_text(encoding="utf-8")
        self.assertNotRegex(source, r"\bimport\b\s*[\w{('\"]")
        self.assertLessEqual(len(gzip.compress(trim_comments(source, True).encode(), 9)), 3 * 1024)
        view = (BLOCK / "view.js").read_text(encoding="utf-8")
        self.assertNotRegex(view, r"^import ", "the page's script must not load the motion up front")
        self.assertIn("import( source )", view)

    def test_it_moves_nothing_with_left_or_top(self) -> None:
        # A position animated with left or top counts as a layout shift; translate does not.
        self.assertNotRegex(MOTION.read_text(encoding="utf-8"), r"\{ ?(?:left|top|insetBlockStart|insetInlineStart):")


if __name__ == "__main__":
    unittest.main()
