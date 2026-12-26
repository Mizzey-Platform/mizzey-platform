"""The site credit (specs/085, slice 2, FR-009 to FR-019).

`MizzeySite\\Security\\SiteCredit` keeps one setting, Settings, Site credit, for the Administrator only: off and empty
on every site. While it is on and holds a line, the line is printed in the console after the warning and answered at
`/humans.txt`; otherwise neither exists. The harness stubs the WordPress functions the class calls and asks it the
same questions a request would.

The fixtures use a made-up line, "Designed and built by Example Studio", and https://example.com: no real credit is
written anywhere in the repository (FR-017).
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"
THEME = ROOT / "mizzey-theme"
OPTION = "mizzey_site_credit"
LINE = "Designed and built by Example Studio"
LINK = "https://example.com"

HARNESS = r"""
define('ABSPATH', __DIR__);
$args = json_decode($argv[2], true);
$GLOBALS['hooks'] = []; $GLOBALS['options'] = $args['options'] ?? []; $GLOBALS['args'] = $args;
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function is_admin() { return false; }
function __($t, $d = null) { return $t; }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
$GLOBALS['errors'] = [];
function add_settings_error($setting, $code, $message, $type = 'error') { $GLOBALS['errors'][] = [$setting, $code, $message, $type]; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_json_encode($data, $flags = 0, $depth = 512) { return json_encode($data, $flags, $depth); }
// As WordPress does it.
function wp_strip_all_tags($text, $remove_breaks = false) {
    $text = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text);
    $text = strip_tags($text);
    if ($remove_breaks) { $text = preg_replace('/[\r\n\t ]+/', ' ', $text); }
    return trim($text);
}
function wp_get_inline_script_tag($js, $attrs = []) { return "<script id=\"" . $attrs['id'] . "\">\n$js\n</script>\n"; }
function wp_print_inline_script_tag($js, $attrs = []) { echo wp_get_inline_script_tag($js, $attrs); }
require $argv[1] . '/Security/SiteCredit.php';
require $argv[1] . '/Security/ConsoleNotice.php';
use MizzeySite\Security\SiteCredit;
$out = [];
switch ($args['case']) {
    case 'sanitize':
        foreach ($args['inputs'] as $input) { $out[] = SiteCredit::sanitize($input); }
        break;
    case 'save':
        foreach ($args['inputs'] as $input) { $GLOBALS['errors'] = []; SiteCredit::sanitize($input); $out[] = $GLOBALS['errors']; }
        $GLOBALS['errors'] = []; SiteCredit::get(); SiteCredit::line(); $out[] = $GLOBALS['errors'];
        break;
    case 'state':
        $out = ['live' => SiteCredit::live(), 'line' => SiteCredit::line(), 'humans' => SiteCredit::humans(), 'script' => json_encode(\MizzeySite\Security\ConsoleNotice::data(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS)];
        break;
    case 'answer':
        foreach ($args['requests'] as [$method, $uri]) { $out[] = SiteCredit::answer($method, $uri); }
        break;
    case 'hooks':
        SiteCredit::register();
        foreach ($GLOBALS['hooks'] as $h => $byPriority) { $out[$h] = array_keys($byPriority); }
        $out['constants'] = [SiteCredit::OPTION, SiteCredit::PAGE, SiteCredit::CAPABILITY];
        break;
}
echo json_encode($out);
"""


def run(case: str, **args) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    args["case"] = case
    done = subprocess.run([php, "-r", HARNESS, str(SRC), json.dumps(args)], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0 or not done.stdout.strip()[:1] in "[{":
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


def saved(on: str = "yes", text: str = LINE, link: str = LINK) -> dict:
    return {"options": {OPTION: {"on": on, "text": text, "link": link}}}


class TheSettingIsCleanedOnSave(unittest.TestCase):
    def test_fr009_the_sanitise_callback_over_a_table_of_cases(self) -> None:
        cases = [
            # (input, expected)
            ({}, {"on": "no", "text": "", "link": ""}),
            ("yes", {"on": "no", "text": "", "link": ""}),
            ({"on": "yes", "text": LINE, "link": LINK}, {"on": "yes", "text": LINE, "link": LINK}),
            ({"on": "1", "text": LINE}, {"on": "no", "text": LINE, "link": ""}),
            ({"on": "yes", "text": "<b>" + LINE + "</b>"}, {"on": "yes", "text": LINE, "link": ""}),
            ({"text": "Designed and built\nby Example\r\nStudio"}, {"on": "no", "text": LINE, "link": ""}),
            ({"text": "Designed\x00 and\x07 built\t by\x1b Example \u202eStudio"}, {"on": "no", "text": LINE, "link": ""}),
            ({"text": "%c%s%o 'Example' \"Studio\" & co"}, {"on": "no", "text": "%c%s%o 'Example' \"Studio\" & co", "link": ""}),
            ({"text": "x" * 300}, {"on": "no", "text": "x" * 120, "link": ""}),
            ({"text": "\u0635" * 300}, {"on": "no", "text": "\u0635" * 120, "link": ""}),
            ({"text": ["not", "a", "line"]}, {"on": "no", "text": "", "link": ""}),
            ({"text": "\u200b\u200e\u200f\u061c\u2060\ufeff"}, {"on": "no", "text": "", "link": ""}),
            ({"on": "yes", "text": " \u200b \ufeff "}, {"on": "yes", "text": "", "link": ""}),
            ({"text": "Example\u200bStudio\u2060"}, {"on": "no", "text": "ExampleStudio", "link": ""}),
            ({"text": "\u0645\u200c\u0646 \u0644\u200d"}, {"on": "no", "text": "\u0645\u200c\u0646 \u0644\u200d", "link": ""}),
            ({"text": "x" * 119 + " y"}, {"on": "no", "text": "x" * 119, "link": ""}),
            ({"link": "http://example.com/studio"}, {"on": "no", "text": "", "link": "http://example.com/studio"}),
            ({"link": "  https://example.com  "}, {"on": "no", "text": "", "link": LINK}),
            ({"link": "mailto:studio@example.com"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "tel:+20100000000"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "javascript:alert(1)"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "/about"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "//example.com"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "https://example.com/" + "a" * 200}, {"on": "no", "text": "", "link": ""}),
            ({"link": "https://example.com/a b"}, {"on": "no", "text": "", "link": ""}),
            ({"link": "https://example.com/\"><script>"}, {"on": "no", "text": "", "link": ""}),
        ]
        got = run("sanitize", inputs=[c[0] for c in cases])
        for (given, expected), result in zip(cases, got):
            with self.subTest(given=given):
                self.assertEqual(expected, result)

    def test_fr009_a_typed_link_that_is_dropped_is_named_on_save(self) -> None:
        dropped = ["mailto:studio@example.com", "javascript:alert(1)", "https://example.com/" + "a" * 200, "https://\u0645\u062b\u0627\u0644.com"]
        got = run("save", inputs=[{"link": link} for link in dropped] + [{"link": ""}, {"link": "  "}, {"link": LINK}], **saved(link="tel:+20100000000"))
        for link, errors in zip(dropped, got):
            with self.subTest(link=link):
                self.assertEqual(1, len(errors))
                self.assertEqual(OPTION, errors[0][0])
                self.assertIn("not kept", errors[0][2])
        self.assertEqual([[], [], []], got[len(dropped):-1], "an empty or kept link is not an error")
        self.assertEqual([], got[-1], "reading a stored value never adds a notice")

    def test_fr009_the_hooks_page_and_capability(self) -> None:
        got = run("hooks")
        self.assertEqual([OPTION, "mizzey-site-credit", "manage_options"], got["constants"])
        self.assertIn("admin_post_mizzey_site_credit_save", got)
        self.assertNotIn("admin_menu", got, "its page is a tab of StoreSection")
        self.assertIn("admin_init", got)
        # Early, before WordPress looks the address up.
        self.assertLessEqual(max(got["parse_request"]), 0)
        self.assertNotIn("wp_head", got)
        self.assertNotIn("wp_footer", got)


class TheCreditIsLiveOnlyWhenOnAndWritten(unittest.TestCase):
    def test_fr010_a_fresh_site_has_no_credit(self) -> None:
        got = run("state")
        self.assertFalse(got["live"])
        self.assertEqual("", got["line"])
        self.assertIn(',""]', got["script"], "the console script holds an empty credit")

    def test_fr010_on_with_empty_text_is_not_live(self) -> None:
        self.assertFalse(run("state", **saved(text=""))["live"])

    def test_fr010_off_with_text_is_not_live(self) -> None:
        got = run("state", **saved(on="no"))
        self.assertFalse(got["live"])
        self.assertNotIn("Example Studio", got["script"])

    def test_fr011_the_console_line_is_the_text_then_the_link(self) -> None:
        got = run("state", **saved())
        self.assertTrue(got["live"])
        self.assertEqual(LINE + " " + LINK, got["line"])
        self.assertIn(LINE, got["script"])
        self.assertEqual(LINE, run("state", **saved(link=""))["line"])

    def test_fr012_a_credit_that_looks_like_code_cannot_end_the_script(self) -> None:
        # Stored values are cleaned again when read, and encoded when printed.
        got = run("state", **saved(text="%c Example </script><script>alert(1)</script> & 'co'", link=LINK))
        self.assertNotIn("</script", got["script"].lower())
        self.assertNotIn("<script", got["script"].lower())
        self.assertEqual("%c Example & 'co' " + LINK, json.loads(got["script"])[2])
        script = (ROOT / "mizzey-site" / "assets" / "console-warning.js").read_text(encoding="utf-8")
        self.assertIn("c.log('%s',d[2])", re.sub(r"\s+", "", script))

    def test_fr013_the_humans_body_for_text_alone_and_with_a_link(self) -> None:
        self.assertEqual("/* TEAM */\n" + LINE + "\n" + LINK + "\n", run("state", **saved())["humans"])
        self.assertEqual("/* TEAM */\n" + LINE + "\n", run("state", **saved(link=""))["humans"])
        self.assertEqual("", run("state", **saved(on="no"))["humans"])


class TheHumansFileAnswersOnePath(unittest.TestCase):
    def test_fr013_get_and_head_for_exactly_the_root_path_while_live(self) -> None:
        got = run("answer", requests=[["GET", "/humans.txt"], ["HEAD", "/humans.txt"], ["GET", "/humans.txt?x=1"]], **saved())
        for answer in got:
            self.assertEqual(200, answer["status"])
            self.assertEqual(
                {"Content-Type": "text/plain; charset=utf-8", "X-Robots-Tag": "noindex", "Cache-Control": "no-cache", "X-Content-Type-Options": "nosniff"},
                answer["headers"],
            )
        self.assertEqual("/* TEAM */\n" + LINE + "\n" + LINK + "\n", got[0]["body"])
        self.assertEqual("", got[1]["body"], "HEAD has no body")

    def test_fr013_under_a_home_address_with_a_path(self) -> None:
        options = saved()["options"] | {"home": "https://store.example.com/shop"}
        got = run("answer", requests=[["GET", "/shop/humans.txt"], ["GET", "/humans.txt"]], options=options)
        self.assertEqual(200, got[0]["status"])
        self.assertIsNone(got[1])

    def test_fr014_other_paths_methods_and_states_fall_through(self) -> None:
        requests = [["GET", p] for p in ("/ar/humans.txt", "/humans.txt/", "/HUMANS.TXT", "/humans.txt.bak", "/x/humans.txt")]
        requests += [["POST", "/humans.txt"], ["PUT", "/humans.txt"]]
        self.assertEqual([None] * len(requests), run("answer", requests=requests, **saved()))
        for state in (saved(on="no"), saved(text=""), {}):
            with self.subTest(state=state):
                self.assertEqual([None], run("answer", requests=[["GET", "/humans.txt"]], **state))


class TheCreditIsReadNowhereElse(unittest.TestCase):
    def test_fr016_the_option_name_is_only_in_the_two_classes(self) -> None:
        allowed = {SRC / "Security" / "SiteCredit.php", SRC / "Security" / "ConsoleNotice.php"}
        found = []
        for root in (ROOT / "mizzey-site" / "src", THEME):
            for path in root.rglob("*"):
                if path.is_file() and path.suffix in (".php", ".js", ".html", ".json", ".css") and path not in allowed:
                    if OPTION in path.read_text(encoding="utf-8", errors="ignore"):
                        found.append(str(path.relative_to(ROOT)))
        self.assertEqual([], found)

    def test_fr017_no_credit_name_or_link_is_written_in_the_slices_files(self) -> None:
        files = [
            SRC / "Security" / "SiteCredit.php",
            SRC / "Security" / "ConsoleNotice.php",
            ROOT / "mizzey-site" / "assets" / "console-warning.js",
            ROOT / "mizzey-site" / "tests" / "integration" / "t182-console-warning-and-credit.php",
            Path(__file__),
            ROOT / "tools" / "tests" / "test_console_notice.py",
        ]
        for path in files:
            with self.subTest(path=path.name):
                text = path.read_text(encoding="utf-8")
                hosts = {m.lower() for m in re.findall(r"https?://([^/\s'\"\\):]+)", text)}
                self.assertTrue(hosts <= {"example.com", "store.example.com"}, f"{path.name} names {hosts}")
                # A credit is a capitalised name after "built by"; anything else is prose or this pattern.
                for credit in re.findall(r"built by ([A-Z][^\"'\n]{0,40})", text):
                    self.assertTrue(credit.startswith("Example Studio"), f"{path.name}: built by {credit}")


if __name__ == "__main__":
    unittest.main()
