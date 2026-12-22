"""The console warning (specs/085, slice 1, FR-001 to FR-008).

`MizzeySite\\Security\\ConsoleNotice` prints one inline script on `wp_footer`: a large "Stop!" in the store's colours
and one sentence saying that pasting something here on someone's word is a scam. The harness below stubs the few
WordPress functions the class calls, so the printed tag is read exactly as a page would carry it; the script itself is
then run in Node's `vm` with a stub `window` and console.
"""

from __future__ import annotations

import gzip
import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

from tools.release_pack import trim_comments

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
SCRIPT = ROOT / "mizzey-site" / "assets" / "console-warning.js"
PO = ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.po"
TOKENS = ROOT / "mizzey-theme" / "assets" / "css" / "tokens.css"

HEADLINE = "Stop!"
SENTENCE = (
    "This is a browser feature for developers. If someone told you to copy and paste something here, it is a scam and "
    "could give them access to your account."
)

HARNESS = r"""
define('ABSPATH', __DIR__);
$args = json_decode($argv[2], true);
$GLOBALS['hooks'] = []; $GLOBALS['args'] = $args; $GLOBALS['options'] = $args['options'] ?? [];
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function is_admin() { return (bool) ($GLOBALS['args']['admin'] ?? false); }
function __($t, $d = null) { return ($GLOBALS['args']['locale'] ?? 'en') === 'ar' ? ($GLOBALS['args']['ar'][$t] ?? $t) : $t; }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_strip_all_tags($text, $remove_breaks = false) { $text = strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text)); return trim($remove_breaks ? preg_replace('/[\r\n\t ]+/', ' ', $text) : $text); }
function wp_json_encode($data, $flags = 0, $depth = 512) { return ($GLOBALS['args']['json'] ?? '') === 'fails' ? false : json_encode($data, $flags, $depth); }
// As WordPress prints an inline script tag.
function wp_get_inline_script_tag($js, $attrs = []) { $a = ''; foreach ($attrs as $k => $v) { $a .= ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES) . '"'; } return "<script$a>\n$js\n</script>\n"; }
function wp_print_inline_script_tag($js, $attrs = []) { echo wp_get_inline_script_tag($js, $attrs); }
foreach ($args['require'] ?? ['Security/SiteCredit.php', 'Security/ConsoleNotice.php'] as $file) { require $argv[1] . '/' . $file; }
\MizzeySite\Security\ConsoleNotice::register();
ob_start();
for ($i = 0; $i < ($args['footers'] ?? 1); $i++) { foreach ($GLOBALS['hooks']['wp_footer'] ?? [] as $cbs) { foreach ($cbs as $cb) { $cb(); } } }
$out = ob_get_clean();
$priorities = array_keys($GLOBALS['hooks']['wp_footer'] ?? []);
echo json_encode([
    'out' => $out,
    'hooks' => array_keys($GLOBALS['hooks']),
    'priority' => $priorities ? max($priorities) : null,
    'accent' => \MizzeySite\Security\ConsoleNotice::ACCENT,
    'ground' => \MizzeySite\Security\ConsoleNotice::GROUND,
]);
"""

# Runs the printed script in a fresh context. setTimeout runs its callback at once so the calls are seen.
NODE = r"""
const vm = require('vm');
const input = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const calls = [];
let consoleStub;
if (input.console === 'ok') consoleStub = { log: (...a) => calls.push(a) };
if (input.console === 'no-log') consoleStub = {};
if (input.console === 'throws') consoleStub = { log: () => { throw new Error('replaced'); } };
const win = input.console === 'missing' ? {} : { console: consoleStub };
const context = { window: win, setTimeout: (fn) => fn() };
let error = null;
try { for (let i = 0; i < input.runs; i++) vm.runInNewContext(input.script, context); } catch (e) { error = String(e); }
process.stdout.write(JSON.stringify({ calls, error, flag: win.mizzeyConsole === undefined ? null : win.mizzeyConsole }));
"""


def arabic() -> dict[str, str]:
    """The two strings' Arabic, as the plugin's language file holds them ('' when it does not)."""
    po = PO.read_text(encoding="utf-8")
    out = {}
    for msgid in (HEADLINE, SENTENCE):
        m = re.search(r'^msgid "' + re.escape(msgid) + r'"\nmsgstr "(.*)"$', po, flags=re.M)
        out[msgid] = m.group(1) if m else ""
    return out


def run(**args) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    args.setdefault("ar", arabic())
    done = subprocess.run([php, "-r", HARNESS, str(SRC), json.dumps(args)], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0 or not done.stdout.strip().startswith("{"):
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


def body(tag: str) -> str:
    m = re.search(r'<script id="mizzey-console">\n(.*)\n</script>', tag, flags=re.S)
    if not m:
        raise AssertionError(f"no #mizzey-console tag in {tag!r}")
    return m.group(1)


def node(script: str, console: str, runs: int = 1) -> dict:
    exe = shutil.which("node")
    if exe is None:
        raise unittest.SkipTest("node is not on PATH")
    done = subprocess.run([exe, "-e", NODE], input=json.dumps({"script": script, "console": console, "runs": runs}), capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stderr)
    return json.loads(done.stdout)


def shipped() -> bytes:
    return trim_comments(SCRIPT.read_text(encoding="utf-8"), True).encode("utf-8")


class TheWarningIsPrintedInThePagesLanguage(unittest.TestCase):
    def test_ac2_an_english_page_carries_the_english_strings_only(self) -> None:
        printed = body(run(locale="en")["out"])
        self.assertIn(json.dumps(HEADLINE), printed)
        self.assertIn(SENTENCE.split(".")[0], printed)
        for word in arabic().values():
            if word:
                self.assertNotIn(word, printed)

    def test_ac2_an_arabic_page_carries_the_arabic_strings_only(self) -> None:
        words = arabic()
        self.assertTrue(all(words.values()), "the two strings have their Arabic in mizzey-site-ar.po")
        printed = body(run(locale="ar")["out"])
        for word in words.values():
            self.assertIn(word, printed)
        self.assertNotIn(HEADLINE, printed)
        self.assertNotIn("browser feature", printed)

    def test_fr001_one_tag_late_on_wp_footer_and_never_in_admin_or_sign_in(self) -> None:
        result = run(locale="en", footers=2)
        self.assertEqual(1, result["out"].count('id="mizzey-console"'), "once per request, even if the footer runs twice")
        self.assertGreaterEqual(result["priority"], 100)
        self.assertEqual(["wp_footer"], result["hooks"])
        self.assertEqual("", run(locale="en", admin=True)["out"])

    def test_fr012_strings_that_look_like_code_are_encoded_and_passed_as_values(self) -> None:
        printed = body(run(locale="ar", ar={HEADLINE: "</script><script>alert(1)</script>", SENTENCE: "%c'\"&"})["out"])
        self.assertNotIn("</script", printed.lower())
        self.assertNotIn("<script", printed.lower())
        self.assertNotIn("%c'", printed)
        # The headline and the sentence are values after a fixed format string, never joined into it.
        self.assertIn("'%c%s'", printed)
        calls = node(printed, "ok")["calls"]
        self.assertEqual("</script><script>alert(1)</script>", calls[0][2])
        self.assertEqual("%c'\"&", calls[1][2])

    def test_fr012_typed_text_that_looks_like_a_placeholder_is_printed_as_typed(self) -> None:
        typed = "x __ACCENT__ __GROUND__ __DATA__"
        credit = {"mizzey_site_credit": {"on": "yes", "text": typed, "link": ""}}
        printed = body(run(locale="en", options=credit)["out"])
        calls = node(printed, "ok")["calls"]
        self.assertEqual(3, len(calls))
        self.assertEqual(typed, calls[2][1])

    def test_fr012_a_line_separator_in_a_translated_headline_is_escaped(self) -> None:
        headline = "Stop\u2028now\u2029!"
        printed = body(run(locale="ar", ar={HEADLINE: headline})["out"])
        self.assertNotIn("\u2028", printed)
        self.assertNotIn("\u2029", printed)
        result = node(printed, "ok")
        self.assertIsNone(result["error"])
        self.assertEqual(headline, result["calls"][0][2])

    def test_fr012_a_direction_override_in_a_translated_headline_stays_a_value(self) -> None:
        headline = "\u202e!fpots\u202c"
        printed = body(run(locale="ar", ar={HEADLINE: headline})["out"])
        result = node(printed, "ok")
        self.assertIsNone(result["error"])
        self.assertEqual("%c%s", result["calls"][0][0])
        self.assertEqual(headline, result["calls"][0][2])
        self.assertTrue(result["calls"][0][1].startswith("color:"))

    def test_fr003_nothing_is_printed_when_the_words_cannot_be_encoded(self) -> None:
        self.assertEqual("", run(locale="en", json="fails")["out"])


class TheLookFollowsTheTokens(unittest.TestCase):
    def test_fr006_the_colours_equal_the_theme_tokens(self) -> None:
        css = TOKENS.read_text(encoding="utf-8")
        token = lambda name: re.search(r"--mizzey-color-brand-" + name + r":\s*(#[0-9A-Fa-f]{6})", css).group(1).upper()
        result = run(locale="en")
        self.assertEqual(token("persimmon"), result["accent"].upper())
        self.assertEqual(token("royal-indigo"), result["ground"].upper())
        printed = body(result["out"])
        self.assertIn(result["accent"], printed)
        self.assertIn(result["ground"], printed)
        self.assertIn("40px", printed)
        self.assertIn("16px", printed)


class TheScriptStaysSmallAndSafe(unittest.TestCase):
    def test_fr007_the_file_is_inside_its_caps(self) -> None:
        self.assertLessEqual(len(shipped()), 512, "console-warning.js as shipped")
        self.assertLessEqual(len(gzip.compress(shipped(), 9)), 320, "console-warning.js as shipped, gzip")

    def test_fr007_the_printed_arabic_tag_is_at_most_1024_bytes(self) -> None:
        self.assertLessEqual(len(run(locale="ar")["out"].encode("utf-8")), 1024)

    def test_fr002_no_import_no_request_no_warn_or_error(self) -> None:
        source = shipped().decode("utf-8")
        for word in ("import", "fetch", "XMLHttpRequest", "console.warn", "console.error", "sendBeacon", "document"):
            self.assertNotIn(word, source)

    def test_fr003_the_whole_body_is_inside_try_and_catch(self) -> None:
        source = re.sub(r"\s+", "", shipped().decode("utf-8"))
        self.assertRegex(source, r"^\(function\(w,d\)\{try\{.*\}catch\(e\)\{\}\}\)\(window,__DATA__\);$")

    def test_fr007_the_file_is_counted_on_every_page(self) -> None:
        from tools.tests.test_byte_budgets import template_files

        self.assertIn(SCRIPT, template_files()["every page"]["scripts"])


class TheScriptNeverThrows(unittest.TestCase):
    def script(self) -> str:
        return body(run(locale="en")["out"])

    def test_ac3_with_a_console_it_logs_the_headline_then_the_sentence(self) -> None:
        result = node(self.script(), "ok")
        self.assertIsNone(result["error"])
        self.assertEqual(2, len(result["calls"]))
        self.assertEqual(HEADLINE, result["calls"][0][2])
        self.assertTrue(result["calls"][0][1].startswith("color:"))
        self.assertEqual(SENTENCE, result["calls"][1][2])

    def test_fr004_run_twice_it_logs_twice_in_all(self) -> None:
        result = node(self.script(), "ok", runs=2)
        self.assertIsNone(result["error"])
        self.assertEqual(2, len(result["calls"]))
        self.assertEqual(1, result["flag"])

    def test_ac3_missing_lacking_or_throwing_console_raises_nothing(self) -> None:
        for console in ("missing", "no-log", "throws"):
            with self.subTest(console=console):
                self.assertIsNone(node(self.script(), console)["error"])


if __name__ == "__main__":
    unittest.main()
