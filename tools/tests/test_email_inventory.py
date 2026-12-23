"""Every email the store can send, against the one list that names them (specs/077-emails-invoice-as-drawn, slice 6).

`mizzey-site/tests/email-inventory.json` is that list (S6-9). This check draws every email a row describes, in English
and Arabic (A6-1), and compares the senders the code really holds with the rows (A6-2). A sender no row names fails, so a
new email cannot appear unseen. The integration scenario t191 reads the same list on a running store: what WooCommerce's
mailer registers there, and whether each email is on or off.

To add an email: add its row, and its `draw` cases when this store builds it. A row marked `due` is not built yet; it is
named by `test_a6_1_rows_not_built_yet_are_marked` and is drawn as soon as the mark is taken away.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from functools import lru_cache
from html import unescape

from tools.tests.test_account_emails import PLURAL
from tools.tests.test_order_confirmed_email import ROOT, RUN, SITE
from tools.tests.test_order_update_emails import NOTE_STUBS

INVENTORY = SITE / "tests" / "email-inventory.json"
NUMBER = "MZ-10482"
STATES = ("on", "off", "setting", "cannot send", "left")
SENDERS = ("wc_email", "call", "wordpress", "option", "feature", "platform")

# One PHP run draws every case: the classes are found by name, so a row needs no code of its own here.
DRAW = (
    RUN.split("namespace MizzeySite\\Storefront {")[0].replace(
        "function get_theme_file_uri($f) { return 'https://store.test/theme/' . $f; }\n", PLURAL + NOTE_STUBS
    )
    + r"""
namespace MizzeySite\Storefront {
final class ContactLinks { public static function whatsappUrl(string $l): string { return 'https://wa.me/201000000000'; } }
final class ProductPage { public const RETURNS_PAGE = 'mizzey_returns_page'; }
}
namespace MizzeySite\Signups {
final class Welcome { public const ID = 'mizzey_signup_welcome'; public static function during(string $l, callable $do) { return $do(); } }
}
namespace {
spl_autoload_register(static function (string $class) use ($argv): void {
    $file = $argv[1] . '/src/' . str_replace('\\', '/', substr($class, strlen('MizzeySite\\'))) . '.php';
    if (str_starts_with($class, 'MizzeySite\\') && is_file($file)) { require $file; }
});
$call = static function (array $do) {
    $name = array_shift($do);
    if (str_contains($name, '->')) {
        [$class, $method] = explode('->', $name);
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor()->$method(...$do);
    }
    return $name(...$do);
};
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $case) {
    $GLOBALS['mz_lang'] = $case['language'];
    $out[] = [
        'html' => $call($case['html']),
        'plain' => isset($case['plain']) ? $call($case['plain']) : '',
        'subject' => isset($case['from']) ? $call($case['from']) : mz_t($case['line'], 'email subject'),
        'subject_plain' => isset($case['from']) ? '' : mz_t($case['line']),
    ];
}
echo json_encode($out);
}
"""
)

# A send: WordPress's and WooCommerce's mail functions, PHP's own, and a mailer's send method.
SEND = re.compile(r"(?<![\w>:$])\\?(?:wp_mail|wc_mail|mail)\s*\(|mailer\(\)\s*->\s*send\s*\(|new\s+\\?PHPMailer\b")
EMAIL_CLASS = re.compile(r"\bclass\s+(\w+)\s+extends\s+\\?(WC_Email\w*)\b")


def inventory() -> dict:
    return json.loads(INVENTORY.read_text(encoding="utf-8"))


def senders(row: dict) -> list[dict]:
    return row["sender"] if isinstance(row["sender"], list) else [row["sender"]]


def named(rows: list[dict], kind: str) -> set[str]:
    return {sender[kind] for row in rows for sender in senders(row) if kind in sender}


def in_language(value: object, language: str, facts: dict) -> object:
    """A row's value for one language: {en, ar} picks, {lang} is the language, `use` starts from shared facts."""
    if isinstance(value, dict):
        if set(value) == {"en", "ar"}:
            return value[language]
        shared = facts[value["use"]] if "use" in value else {}
        merged = {**shared, **{key: part for key, part in value.items() if key != "use"}}
        return {key: in_language(part, language, facts) for key, part in merged.items()}
    if isinstance(value, list):
        return [in_language(part, language, facts) for part in value]
    return language if value == "{lang}" else value


@lru_cache(maxsize=1)
def drawn() -> list[dict]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    data = inventory()
    cases = []
    for row in data["emails"]:
        for draw in row.get("draw", []):
            for language in ("en", "ar"):
                subject = draw["subject"]
                case = {"id": row["id"], "case": draw["case"], "language": language, "in": subject.get("in"), "line": subject["en"]}
                for part, value in (("html", draw["html"]), ("plain", draw.get("plain")), ("from", subject.get("from"))):
                    if value is not None:
                        case[part] = in_language(value, language, data["facts"])
                case["subject_expected"] = subject[language].replace("{n}", NUMBER)
                case["preview_expected"] = draw["preview"][language] if draw.get("preview") else None
                cases.append(case)
    done = subprocess.run([php, "-r", "namespace {" + DRAW, str(SITE), "", "en"], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.startswith("["):
        raise AssertionError(done.stderr or done.stdout[:2000])
    return [{**case, **out} for case, out in zip(cases, json.loads(done.stdout))]


def without_comments(source: str) -> str:
    """PHP with its comments blanked, so a mention of wp_mail() in words is no sender."""
    return re.sub(r"/\*.*?\*/|(?<![:'\"])//[^\n]*", " ", source, flags=re.S)


def found_senders(sources: dict[str, str]) -> tuple[set[str], set[str]]:
    """The files that send mail themselves, and the ids of our own WooCommerce email classes."""
    calls, ids = set(), set()
    for name, source in sources.items():
        code = without_comments(source)
        if SEND.search(code):
            calls.add(name)
        if EMAIL_CLASS.search(code):
            const = re.search(r"const ID\s*=\s*(?:'([^']+)'|(\w+)::ID)", code)
            if const and const.group(2):
                other = next((text for path, text in sources.items() if path.endswith(f"/{const.group(2)}.php")), "")
                const = re.search(r"const ID\s*=\s*'([^']+)'()", other)
            ids.add(const.group(1) if const else f"no id in {name}")
    return calls, ids


def sources() -> dict[str, str]:
    out = {}
    for base in (SITE, ROOT / "mizzey-theme"):
        for path in base.rglob("*.php"):
            relative = path.relative_to(base).as_posix()
            if relative.split("/")[0] in ("tests", "vendor", "node_modules", "languages"):
                continue
            out[relative if base == SITE else f"mizzey-theme/{relative}"] = path.read_text(encoding="utf-8")
    return out


def styles(html: str) -> str:
    """Every declaration an email carries: its style block and its inline styles."""
    return "\n".join(re.findall(r"<style[^>]*>(.*?)</style>", html, flags=re.S) + [unescape(s) for s in re.findall(r'style="([^"]*)"', html)])


def shown(html: str, language_runs: bool = True) -> str:
    """What the email says, with the parts set left to right (names, codes, numbers, addresses) taken out when asked."""
    html = re.sub(r"<(style|title)\b.*?</\1>", " ", html, flags=re.S)
    if not language_runs:
        html = re.sub(r'<(\w+)[^>]*\bdir="ltr"[^>]*>.*?</\1>', " ", html, flags=re.S)
    return unescape(re.sub(r"<[^>]+>", " ", html))


def label(case: dict) -> str:
    return f"{case['id']} {case['case']} ({case['language']})"


FORBIDDEN = {
    "a negative margin": r"margin[\w-]*\s*:[^;}\"]*(?<![\w.])-\s*[\d.]",
    "position": r"(?<![\w-])position\s*:",
    "overflow": r"(?<![\w-])overflow(?:-[xy])?\s*:",
    "flex or grid": r"display\s*:\s*(?:inline-)?(?:flex|grid)\b",
    "a background picture": r"background[\w-]*\s*:[^;}]*url\(",
}


class EveryEmail(unittest.TestCase):
    """A6-1: each email this store builds, drawn in both languages."""

    def test_a6_1_every_email_this_store_builds_is_drawn(self) -> None:
        for row in inventory()["emails"]:
            with self.subTest(row=row["id"]):
                if row["state"] == "on" and "due" not in row:
                    self.assertTrue(row.get("draw"), "this email has no draw case")
        self.assertGreaterEqual(len(drawn()), 50)

    def test_a6_1_nothing_in_an_email_depends_on_overlap(self) -> None:
        for case in drawn():
            with self.subTest(email=label(case)):
                for name, pattern in FORBIDDEN.items():
                    self.assertIsNone(re.search(pattern, styles(case["html"])), name)

    def test_a6_1_an_arabic_email_holds_latin_letters_only_left_to_right(self) -> None:
        for case in drawn():
            with self.subTest(email=label(case)):
                if case["language"] == "ar":
                    self.assertEqual([], re.findall(r"[A-Za-z]{2,}", shown(case["html"], language_runs=False)))

    def test_a6_1_an_english_email_holds_no_arabic(self) -> None:
        for case in drawn():
            with self.subTest(email=label(case)):
                if case["language"] == "en":
                    self.assertEqual([], re.findall(r"[\u0600-\u06FF]+", shown(case["html"]) + case["plain"]))

    def test_a6_1_every_email_has_a_plain_text_part(self) -> None:
        for case in drawn():
            with self.subTest(email=label(case)):
                self.assertGreater(len(case["plain"].strip()), 40)
                self.assertNotRegex(case["plain"], r"</?(?:table|td|p|div|span|a|b)\b")

    def test_a6_1_every_subject_and_preview_is_the_one_the_list_gives(self) -> None:
        for case in drawn():
            with self.subTest(email=label(case)):
                if case["in"]:
                    self.assertIn(f"'{case['line']}'", (SITE / case["in"]).read_text(encoding="utf-8"))
                    subject = case["subject"] if case["subject"] != case["line"] else case["subject_plain"]
                else:
                    subject = case["subject"]
                self.assertEqual(case["subject_expected"], subject)
                preview = re.search(r'<div class="mz-pre"[^>]*>(.*?)</div>', case["html"], flags=re.S)
                self.assertEqual(case["preview_expected"], re.split(r"[\u034f\u200c\u00a0]", unescape(preview.group(1)))[0].strip() if preview else None)

    def test_a6_1_rows_not_built_yet_are_marked(self) -> None:
        for row in inventory()["emails"]:
            with self.subTest(row=row["id"]):
                self.assertFalse("due" in row and "draw" in row, "built: take the due mark away")
                self.assertIn(row.get("due", "6b"), ("6b",))
                if "due" in row:
                    self.assertEqual("staff", row["audience"])


class EverySender(unittest.TestCase):
    """A6-2, the part the code itself can answer; t191 asks the running store for the rest."""

    def test_a6_2_every_send_in_the_code_is_in_the_list(self) -> None:
        rows = inventory()["emails"]
        calls, ids = found_senders(sources())
        self.assertGreaterEqual(len(calls), 5)
        self.assertEqual(set(), calls - named(rows, "call"), "sends mail and no row names it")
        self.assertEqual(set(), ids - named(rows, "wc_email"), "an email class no row names")

    def test_a6_2_no_row_names_a_sender_that_is_gone(self) -> None:
        rows = inventory()["emails"]
        calls, ids = found_senders(sources())
        self.assertEqual(set(), named(rows, "call") - calls)
        self.assertEqual(set(), {name for name in named(rows, "wc_email") if name.startswith("mizzey_")} - ids)

    def test_a6_2_a_new_send_is_seen_wherever_it_is_written(self) -> None:
        for code in (
            "wp_mail($to, 'New', 'x');", "\\wp_mail ($to, 'New', 'x');", "return wc_mail($to, 'New', 'x');",
            "WC()->mailer()->send($to, 'New', 'x');", "mail($to, 'New', 'x');", "$m = new PHPMailer(true);",
        ):
            with self.subTest(code=code):
                self.assertEqual({"src/New.php"}, found_senders({"src/New.php": f"<?php {code}"})[0])
        self.assertEqual({"mizzey_new"}, found_senders({"src/New.php": "<?php final class New extends \\WC_Email { public const ID = 'mizzey_new'; }"})[1])
        for code in ("// wp_mail($to)", "/* wp_mail() */", "add_filter('pre_wp_mail', $f);", "$this->mail($to);", "pre_wp_mail($x);"):
            with self.subTest(code=code):
                self.assertEqual(set(), found_senders({"src/New.php": f"<?php {code}\n"})[0])

    def test_a6_2_every_row_is_complete(self) -> None:
        rows = inventory()["emails"]
        self.assertEqual(len(rows), len({row["id"] for row in rows}))
        for row in rows:
            with self.subTest(row=row["id"]):
                self.assertIn(row["audience"], ("customer", "staff"))
                self.assertIn(row["state"], STATES)
                self.assertTrue(row["name"] and row["note"])
                for sender in senders(row):
                    self.assertEqual(1, len(set(sender) & set(SENDERS)), sender)


if __name__ == "__main__":
    unittest.main()
