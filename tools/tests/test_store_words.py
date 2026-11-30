"""WooCommerce, Store words: the list of the shop's sentences is complete (SSC-01, US-22-01; specs/066).

The list is read from the code by `MizzeySite\\StoreWords\\WordsList`. This checks it against a second, separate reading
of the same code (a plain search for the translation calls, written here), so a string the plugin's own reader cannot
read fails: every string is a customer's, and on the list, unless its file or its function is named in
`WordsList::STAFF`, or it is an editor's script. A new string in a new file is on the list without anyone adding it.

An exclusion that no longer stands for anything fails too, and so does a file excluded whole that prints on the
storefront, where a customer's string could hide.
"""

from __future__ import annotations

import base64
import json
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
PARTS = ("StringScanner", "WordsList", "WordsRules")
FUNCTIONS = r"(?:__|_e|_x|_ex|_n|_nx|_n_noop|_nx_noop|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_html_x|esc_attr_x)"
QUOTED = r"""(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")"""
CALL = re.compile(r"(?<![\w>:$])" + FUNCTIONS + r"\(\s*" + QUOTED, re.S)

# Places a whole excluded file may not print in: what a customer sees.
STOREFRONT = re.compile(r"'(?:wp_footer|wp_body_open|template_redirect|the_content|render_block\w*|woocommerce_(?:before|after)_(?!settings|order_itemmeta|order_notes|add_attribute|edit_attribute)\w+"
                        r"|woocommerce_(?:account|checkout|cart|email|thankyou|single|login|register|view_order)_(?!get_settings)\w+)'")
# Read, and nothing of theirs prints words there.
JUDGED = {
    "src/Emails/Transport.php::woocommerce_email_from_address", "src/Emails/Transport.php::woocommerce_email_from_name",
    "src/Seo/Redirects.php::template_redirect",
    "src/Shipping/DeliveryEstimate.php::woocommerce_cart_shipping_packages",
}


def php(code: str) -> object:
    with tempfile.TemporaryDirectory() as folder:
        script = Path(folder) / "run.php"
        script.write_text("<?php define('ABSPATH', 'x');\n"
                          "function __($s, $d = '') { return $s; }\n"
                          "function wp_check_invalid_utf8($s) { return $s; }\n"
                          + "".join(f"require {str((SITE / 'src' / 'StoreWords' / (p + '.php')).as_posix())!r};\n" for p in PARTS)
                          + "use MizzeySite\\StoreWords\\{StringScanner, WordsList, WordsRules};\n" + code, encoding="utf-8")
        done = subprocess.run([shutil.which("php") or "php", str(script)], capture_output=True, text=True, encoding="utf-8")
        if done.returncode or not done.stdout.startswith(("[", "{", '"')):
            raise AssertionError(done.stdout[-600:] + done.stderr[-600:])
        return json.loads(done.stdout)


def roots(plugin: Path = SITE, theme: Path = ROOT / "mizzey-theme") -> str:
    return (f"['src' => {(plugin / 'src').as_posix()!r}, 'assets' => {(plugin / 'assets').as_posix()!r}, "
            f"'theme' => {theme.as_posix()!r}]")


def unquote(single: str | None, double: str | None) -> str:
    if single is None:
        return re.sub(r"\\(.)", lambda m: {"n": "\n", "t": "\t"}.get(m.group(1), m.group(1)), double or "")
    return re.sub(r"\\(['\\])", r"\1", single)


def files() -> dict[str, str]:
    out = {}
    for name, folder in (("src", SITE / "src"), ("assets", SITE / "assets"), ("theme", ROOT / "mizzey-theme")):
        for path in sorted(folder.rglob("*")):
            where = f"{name}/{path.relative_to(folder).as_posix()}"
            if path.suffix in (".php", ".js") and not where.startswith("theme/tests/"):
                out[where] = path.read_text(encoding="utf-8")
    return out


class TheListIsComplete(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.files = files()
        cls.found = php(f"echo json_encode(WordsList::scan({roots()}));")
        cls.list = php(f"echo json_encode(WordsList::all({roots()}));")
        cls.staff = php("echo json_encode(WordsList::STAFF);")
        cls.formats = re.compile(php("echo json_encode(WordsList::FORMATS);")[1:-1])
        cls.scripts = re.compile(php("echo json_encode(WordsList::STAFF_SCRIPTS);")[1:-1])

    def test_every_call_in_the_code_is_read(self) -> None:
        """US-22-01: no string of the code is missed by the reader the screen uses."""
        read = {(s["file"], s["single"]) for s in self.found}
        missed = []
        for name, code in self.files.items():
            if name == "src/StoreWords/StoreWordsScreen.php" or name == "src/StoreWords/StringScanner.php":
                continue
            # Comments hold examples of calls; the plugin's reader skips them.
            plain = re.sub(r"(?<![:'\"\\])//[^\n]*|/\*.*?\*/", "", code, flags=re.S) if name.endswith(".php") else code
            for m in CALL.finditer(plain):
                rest = plain[m.end():m.end() + 900].split(";")[0]
                if "'mizzey-site'" in rest and (name, unquote(m.group(1), m.group(2))) not in read:
                    missed.append(f"{name}: {unquote(m.group(1), m.group(2))}")
        self.assertEqual([], missed)
        self.assertGreater(len(read), 1200)

    def test_a_string_is_listed_unless_its_file_or_function_is_staff_s(self) -> None:
        """US-22-01: a new customer-facing string cannot be left off the list."""
        listed = {row["single"] for row in self.list.values()}
        missing = []
        for s in self.found:
            at = f"{s['file']}::{s['where']}"
            out = (s["file"] in self.staff or at in self.staff or self.scripts.search(s["file"]) or self.formats.search(s["single"])
                   or any(p.endswith("/") and s["file"].startswith(p) for p in self.staff))
            if not out and s["single"] not in listed:
                missing.append(f"{at}: {s['single']}")
        self.assertEqual([], missing)

    def test_a_new_file_s_string_is_listed_by_itself(self) -> None:
        with tempfile.TemporaryDirectory() as folder:
            (Path(folder) / "src" / "Newcomer").mkdir(parents=True)
            (Path(folder) / "theme").mkdir()
            (Path(folder) / "src" / "Newcomer" / "Block.php").write_text("<?php class B { function r() { return sprintf(esc_html__('Nine %s', 'mizzey-site'), 1); } }", encoding="utf-8")
            (Path(folder) / "src" / "Newcomer" / "view.js").write_text("i18n.__( 'From a script', 'mizzey-site' ); _n( 'one', '%d', n, 'mizzey-site' );", encoding="utf-8")
            rows = php(f"echo json_encode(WordsList::all({roots(Path(folder), Path(folder) / 'theme')}));")
        self.assertEqual({"Nine %s", "From a script", "one"}, {r["single"] for r in rows.values()})
        self.assertEqual([["other"]] * 3, [r["places"] for r in rows.values()])

    def test_every_exclusion_stands_for_something(self) -> None:
        ats = {s["file"] for s in self.found} | {f"{s['file']}::{s['where']}" for s in self.found}
        stale = [p for p in self.staff if not (p in ats or p.endswith("/") and any(a.startswith(p) for a in ats))]
        self.assertEqual([], stale)

    def test_a_file_excluded_whole_prints_nothing_on_the_storefront(self) -> None:
        wrong = []
        for p in self.staff:
            if "::" in p:
                continue
            for name, code in self.files.items():
                if name == p or p.endswith("/") and name.startswith(p):
                    hooks = {f"{name}::{h.strip(chr(39))}" for h in STOREFRONT.findall(code)}
                    wrong += sorted(h for h in hooks - JUDGED if not h.endswith("_object_save"))
        self.assertEqual([], wrong)

    def test_every_listed_sentence_ships_in_arabic(self) -> None:
        """NFR-04a, US-22-01: both columns of the screen have words."""
        self.assertEqual([], [r["key"] for r in self.list.values() if "" in r["ar"]])

    def test_the_places_and_the_staff_s_own_words(self) -> None:
        at = {r["single"]: r["places"] for r in self.list.values()}
        for text, place in (("Add to cart", "product"), ("Accept all", "cookies"), ("Welcome to the list", "emails"),
                            ("You are on the list", "signup"), ("Your cart is empty", "cart"), ("Best selling", "lists")):
            self.assertIn(place, at.get(text, []), text)
        for text in ("Subject (Arabic)", "Synonyms", "Store words", "Email delivery", "D j M"):
            self.assertNotIn(text, at)


class WhatStaffMayWrite(unittest.TestCase):
    def problem(self, words: str, *shipped: str) -> str:
        data = base64.b64encode(json.dumps([words, list(shipped)]).encode()).decode()
        return php(f"[$w, $s] = json_decode(base64_decode('{data}'), true); echo json_encode(WordsRules::problem(WordsRules::clean($w), $s));")

    def test_plain_words_are_kept(self) -> None:
        for words, shipped in (("Put it in the cart", "Add to cart"), ("Save 50%", "Deal"), ("100% sorry", "Sorry"), ("Returns & refunds", "Return policy"),
                               ("Under <1 hour", "Fast"), ("R&D words", "Words"), ("It's \"here\"", "Here")):
            self.assertEqual("", self.problem(words, shipped), words)

    def test_placeholders_stay(self) -> None:
        for words, shipped in (("Adding one", "Only %d left"), ("Only %s left", "Only %d left"), ("%d %d", "Only %d left"), ("%1$s", "%1$s of %2$s"),
                               ("%d of %s", "%s of %d"), ("Take %s", "Take it"), ("Order", "Order {order_number}"), ("50% of %d", "Only %d left"), ("100% %%", "-%d%%")):
            self.assertNotEqual("", self.problem(words, shipped), words)
        for words, shipped in (("%d are left", "Only %d left"), ("%2$s, %1$s", "%1$s of %2$s"), ("%d%% off", "-%d%%"), ("No. {order_number}", "Order {order_number}")):
            self.assertEqual("", self.problem(words, shipped), words)

    def test_no_script_gets_in(self) -> None:
        for words in ("<script>alert(1)</script>", "<img src=x onerror=1>", "<b>x</b>", "</p>", "<!-- x -->", "&lt;script&gt;", "&#60;b", "x <svg/onload=1", "&#x3c;b&#x3e;"):
            self.assertNotEqual("", self.problem(words, "Add to cart"), words)
        self.assertEqual("", self.problem("<strong>New</strong> words", "<strong>Old</strong> words"))
        self.assertNotEqual("", self.problem("<strong onclick=x>New</strong>", "<strong>Old</strong>"))

    def test_a_plural_form_may_follow_the_language_s_own_form(self) -> None:
        self.assertEqual("", self.problem("A single one", "One", "%s thing", "%s things"))
        self.assertEqual("", self.problem("%s thing only", "One", "%s thing", "%s things"))
        self.assertNotEqual("", self.problem("%d thing", "One", "%s thing", "%s things"))


if __name__ == "__main__":
    unittest.main()
