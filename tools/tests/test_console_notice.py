"""The console warning (specs/085, slice 1, FR-001 to FR-008).

`MizzeySite\\Security\\ConsoleNotice` registers one small script module, `mizzey-site/console`
(`assets/console-warning.js`), and gives it its words as WordPress's script module data: a large "Stop!" in the
store's colours and one sentence saying that pasting something here on someone's word is a scam. The theme's `ui.js`
imports the module once the page has loaded, so it costs the first paint nothing and is in no page's byte budget.

The harness below stubs the few WordPress functions the class calls and prints the data tag as WordPress's
`WP_Script_Modules::print_script_module_data()` does, so the tag is read exactly as a page would carry it; the module
itself is then run in Node's `vm` with a stub `window`, `document` and console.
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
UI = ROOT / "mizzey-theme" / "assets" / "js" / "ui.js"
FUNCTIONS = ROOT / "mizzey-theme" / "functions.php"
MODULE = "mizzey-site/console"
DATA_ID = "wp-script-module-data-" + MODULE

HEADLINE = "Stop!"
SENTENCE = (
    "This is a browser feature for developers. If someone told you to copy and paste something here, it is a scam and "
    "could give them access to your account."
)

HARNESS = r"""
define('ABSPATH', __DIR__);
$args = json_decode($argv[2], true);
$GLOBALS['hooks'] = []; $GLOBALS['args'] = $args; $GLOBALS['options'] = $args['options'] ?? []; $GLOBALS['modules'] = [];
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function apply_filters($h, $value) { foreach ($GLOBALS['hooks'][$h] ?? [] as $cbs) { foreach ($cbs as $cb) { $value = $cb($value); } } return $value; }
function is_admin() { return (bool) ($GLOBALS['args']['admin'] ?? false); }
function __($t, $d = null) { return ($GLOBALS['args']['locale'] ?? 'en') === 'ar' ? ($GLOBALS['args']['ar'][$t] ?? $t) : $t; }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_strip_all_tags($text, $remove_breaks = false) { $text = strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text)); return trim($remove_breaks ? preg_replace('/[\r\n\t ]+/', ' ', $text) : $text); }
function wp_json_encode($data, $flags = 0, $depth = 512) { return json_encode($data, $flags, $depth); }
function plugins_url($path = '', $plugin = '') { return 'https://store.example.com/wp-content/plugins/' . ltrim($path, '/'); }
function wp_register_script_module($id, $src, $deps = [], $version = false) { $GLOBALS['modules'][$id] = [$src, $deps, $version]; }
// As WordPress prints an inline script tag.
function wp_get_inline_script_tag($js, $attrs = []) { $a = ''; foreach ($attrs as $k => $v) { $a .= ' ' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES) . '"'; } return "<script$a>$js</script>\n"; }
function wp_print_inline_script_tag($js, $attrs = []) { echo wp_get_inline_script_tag($js, $attrs); }
foreach ($args['require'] ?? ['Security/SiteCredit.php', 'Security/ConsoleNotice.php'] as $file) { require $argv[1] . '/' . $file; }
\MizzeySite\Security\ConsoleNotice::register();
$init = $GLOBALS['hooks']['init'] ?? []; ksort($init);
foreach ($init as $cbs) { foreach ($cbs as $cb) { $cb(); } }
ob_start();
// WP_Script_Modules::print_script_module_data(), for each module the page can load: the filter, then the tag.
foreach (array_keys($GLOBALS['modules']) as $id) {
    $data = apply_filters("script_module_data_{$id}", []);
    if (is_array($data) && [] !== $data) {
        wp_print_inline_script_tag((string) wp_json_encode($data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS), ['type' => 'application/json', 'id' => "wp-script-module-data-{$id}"]);
    }
}
$out = ob_get_clean();
echo json_encode(['out' => $out, 'hooks' => array_keys($GLOBALS['hooks']), 'init' => array_keys($GLOBALS['hooks']['init'] ?? []), 'modules' => $GLOBALS['modules']]);
"""

# Runs the module in a fresh context, with its data tag as the page holds it. setTimeout runs at once so the calls are seen.
NODE = r"""
const vm = require('vm');
const input = JSON.parse(require('fs').readFileSync(0, 'utf8'));
const calls = [];
const asked = [];
let consoleStub;
if (input.console === 'ok') consoleStub = { log: (...a) => calls.push(a) };
if (input.console === 'no-log') consoleStub = {};
if (input.console === 'throws') consoleStub = { log: () => { throw new Error('replaced'); } };
const win = input.console === 'missing' ? {} : { console: consoleStub };
const doc = { getElementById: (id) => { asked.push(id); return input.data === null ? null : { textContent: input.data }; } };
const context = { window: win, document: doc, setTimeout: (fn) => fn() };
let error = null;
try { for (let i = 0; i < input.runs; i++) vm.runInNewContext(input.script, context); } catch (e) { error = String(e); }
process.stdout.write(JSON.stringify({ calls, error, asked, flag: win.mizzeyConsole === undefined ? null : win.mizzeyConsole }));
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
    """The JSON the module's data tag holds."""
    m = re.search(r'<script type="application/json" id="' + re.escape(DATA_ID) + r'">(.*?)</script>', tag, flags=re.S)
    if not m:
        raise AssertionError(f"no #{DATA_ID} tag in {tag!r}")
    return m.group(1)


def shipped() -> bytes:
    return trim_comments(SCRIPT.read_text(encoding="utf-8"), True).encode("utf-8")


def node(data: str | None, console: str, runs: int = 1) -> dict:
    exe = shutil.which("node")
    if exe is None:
        raise unittest.SkipTest("node is not on PATH")
    payload = {"script": shipped().decode("utf-8"), "data": data, "console": console, "runs": runs}
    done = subprocess.run([exe, "-e", NODE], input=json.dumps(payload), capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stderr)
    return json.loads(done.stdout)


class TheWarningIsGivenInThePagesLanguage(unittest.TestCase):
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

    def test_fr001_one_module_registered_for_the_storefront_and_never_in_admin(self) -> None:
        result = run(locale="en")
        self.assertEqual(1, result["out"].count(f'id="{DATA_ID}"'))
        self.assertEqual([MODULE], list(result["modules"]))
        src, deps, version = result["modules"][MODULE]
        self.assertTrue(src.endswith("/mizzey-site/assets/console-warning.js"), src)
        self.assertEqual([], deps, "the module imports nothing")
        self.assertTrue(version, "versioned by the file's time")
        self.assertEqual(sorted(["init", "script_module_data_" + MODULE]), sorted(result["hooks"]))
        # On init before the theme's own registrations (priority 10), so the theme can see it is there.
        self.assertEqual(1, len(result["init"]))
        self.assertLess(result["init"][0], 10)
        self.assertNotIn("wp_footer", result["hooks"], "nothing is printed inline any more")
        admin = run(locale="en", admin=True)
        self.assertEqual("", admin["out"])
        self.assertEqual([], admin["modules"])

    def test_fr001_the_theme_imports_the_module_after_the_page_has_loaded(self) -> None:
        # Named in the import map as a dynamic dependency of the theme's every-page module, so never loaded with it.
        # Named only when the plugin has registered it: WordPress drops an enqueued module with an unregistered
        # dependency, so naming it always would lose ui.js with the plugin off (see the core class test below).
        theme = FUNCTIONS.read_text(encoding="utf-8")
        self.assertRegex(theme, r"if \(null !== wp_script_modules\(\)->get_registered\('mizzey-site/console'\)\) \{\s*\$ui\[\] = \['id' => 'mizzey-site/console', 'import' => 'dynamic'\];")
        ui = UI.read_text(encoding="utf-8")
        # Imported in loadFeel, which ui.js runs only after the load event (setTimeout after 'load').
        feel = re.search(r"function loadFeel\(\) \{(.*?)\n\}", ui, flags=re.S)
        self.assertIsNotNone(feel)
        self.assertIn("import( 'mizzey-site/console' ).catch( () => {} )", feel.group(1))
        self.assertEqual(1, ui.count("'mizzey-site/console'"))
        self.assertRegex(ui, r"addEventListener\( 'load', \(\) => setTimeout\( loadFeel \)")

    def test_fr012_strings_that_look_like_code_are_encoded_and_passed_as_values(self) -> None:
        printed = body(run(locale="ar", ar={HEADLINE: "</script><script>alert(1)</script>", SENTENCE: "%c'\"&"})["out"])
        self.assertNotIn("</script", printed.lower())
        self.assertNotIn("<script", printed.lower())
        calls = node(printed, "ok")["calls"]
        self.assertEqual("</script><script>alert(1)</script>", calls[0][2])
        self.assertEqual("%c'\"&", calls[1][2])
        # The headline and the sentence are values after a fixed format string, never joined into it.
        self.assertEqual("%c%s", calls[0][0])
        self.assertEqual("%c%s", calls[1][0])

    def test_fr012_a_line_separator_in_a_translated_headline_stays_a_value(self) -> None:
        headline = "Stop\u2028now\u2029!"
        printed = body(run(locale="ar", ar={HEADLINE: headline})["out"])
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


class TheLookFollowsTheTokens(unittest.TestCase):
    def test_fr006_the_colours_equal_the_theme_tokens(self) -> None:
        css = TOKENS.read_text(encoding="utf-8")
        token = lambda name: re.search(r"--mizzey-color-brand-" + name + r":\s*(#[0-9A-Fa-f]{6})", css).group(1).upper()
        source = shipped().decode("utf-8")
        self.assertIn("'COLOR:" + token("persimmon") + ";BACKGROUND:" + token("royal-indigo") + ";", source.upper())
        self.assertIn("40px", source)
        self.assertIn("16px", source)


class TheScriptStaysSmallAndSafe(unittest.TestCase):
    def test_fr007_the_file_is_inside_its_caps(self) -> None:
        self.assertLessEqual(len(shipped()), 512, "console-warning.js as shipped")
        self.assertLessEqual(len(gzip.compress(shipped(), 9)), 320, "console-warning.js as shipped, gzip")

    def test_fr007_the_arabic_data_tag_is_at_most_1024_bytes(self) -> None:
        self.assertLessEqual(len(run(locale="ar")["out"].encode("utf-8")), 1024)

    def test_fr002_no_import_no_request_no_warn_or_error(self) -> None:
        source = shipped().decode("utf-8")
        for word in ("import", "export", "fetch", "XMLHttpRequest", "console.warn", "console.error", "sendBeacon", "innerHTML", "write("):
            self.assertNotIn(word, source)
        # It reads the page for its own data tag only.
        self.assertEqual(["document.getElementById('" + DATA_ID + "')"], re.findall(r"document\.[^;,)]*\)", source))

    def test_fr003_the_whole_body_is_inside_try_and_catch(self) -> None:
        source = re.sub(r"\s+", "", shipped().decode("utf-8"))
        self.assertRegex(source, r"^try\{.*\}catch\(e\)\{\}$")

    def test_fr007_the_module_is_on_its_own_budget_and_in_no_page(self) -> None:
        from tools.tests.test_byte_budgets import BUDGETS, template_files

        files = template_files()
        self.assertEqual([SCRIPT], files["console warning"]["scripts"])
        for template, kinds in files.items():
            if template != "console warning":
                self.assertNotIn(SCRIPT, kinds["scripts"], template)
        self.assertIn("console warning", BUDGETS)


class TheScriptNeverThrows(unittest.TestCase):
    def data(self) -> str:
        return body(run(locale="en")["out"])

    def test_ac3_with_a_console_it_logs_the_headline_then_the_sentence(self) -> None:
        result = node(self.data(), "ok")
        self.assertIsNone(result["error"])
        self.assertEqual([DATA_ID], result["asked"])
        self.assertEqual(2, len(result["calls"]))
        self.assertEqual(HEADLINE, result["calls"][0][2])
        self.assertTrue(result["calls"][0][1].startswith("color:"))
        self.assertEqual(SENTENCE, result["calls"][1][2])

    def test_fr004_run_twice_it_logs_twice_in_all(self) -> None:
        result = node(self.data(), "ok", runs=2)
        self.assertIsNone(result["error"])
        self.assertEqual(2, len(result["calls"]))
        self.assertEqual(1, result["flag"])

    def test_ac3_missing_lacking_or_throwing_console_raises_nothing(self) -> None:
        for console in ("missing", "no-log", "throws"):
            with self.subTest(console=console):
                self.assertIsNone(node(self.data(), console)["error"])

    def test_ac3_a_missing_or_broken_data_tag_raises_nothing_and_logs_nothing(self) -> None:
        for data in (None, "", "{not json", "[]"):
            with self.subTest(data=data):
                result = node(data, "ok")
                self.assertIsNone(result["error"])
                self.assertEqual([], result["calls"])


# The theme's init callback that registers ui.js, run on WordPress's own script modules class, then the page's three
# prints. The plugin's module is registered first (as on init priority 9) or not at all (plugin off or older).
CORE = r"""
$wp = $argv[1]; $with = '1' === $argv[3];
define('ABSPATH', $wp . '/');
function __($t, $d = null) { return $t; }
function _doing_it_wrong($f, $m, $v) { echo "DOING_IT_WRONG: $m\n"; }
function wp_get_list_item_separator() { return ', '; }
function apply_filters($h, $v) { return $v; }
function esc_url($u) { return $u; }
function esc_attr($u) { return $u; }
function add_query_arg($k, $v, $u) { return $u . '?' . $k . '=' . $v; }
function get_bloginfo($k) { return '7.2'; }
function wp_json_encode($d, $f = 0) { return json_encode($d, $f); }
function wp_print_script_tag($a) { echo '<script ' . json_encode($a) . "></script>\n"; }
function wp_print_inline_script_tag($js, $a = []) { echo '<script ' . json_encode($a) . '>' . $js . "</script>\n"; }
function wp_array_slice_assoc($a, $k) { return array_intersect_key($a, array_flip($k)); }
function wp_list_pluck($l, $f) { return array_map(fn($i) => $i[$f], $l); }
function is_utf8_charset() { return true; }
function get_theme_file_path($f) { return __FILE__ . '/missing/' . $f; }
function get_theme_file_uri($f) { return 'https://example.com/' . $f; }
function wp_script_modules() { static $m = null; return $m ??= new WP_Script_Modules(); }
function wp_register_script_module($id, $src, $deps = [], $version = false) { wp_script_modules()->register($id, $src, $deps, $version); }
require $wp . '/wp-includes/class-wp-script-modules.php';
wp_script_modules()->register('@wordpress/interactivity', 'https://example.com/interactivity.js');
if ($with) { wp_register_script_module('mizzey-site/console', 'https://example.com/console-warning.js', [], '1'); }
$init = eval('return ' . file_get_contents($argv[2]) . ';');
$init();
wp_script_modules()->enqueue('mizzey-theme/ui');
wp_script_modules()->print_import_map();
wp_script_modules()->print_script_module_preloads();
wp_script_modules()->print_enqueued_script_modules();
"""


def core_class() -> Path | None:
    """WordPress's script modules class in the local install the worktree sits beside, if there is one."""
    for parent in ROOT.parents:
        path = parent / "app" / "wp" / "wp-includes" / "class-wp-script-modules.php"
        if path.is_file():
            return path.parents[1]
    return None


def theme_page(with_plugin: bool, tmp: Path) -> str:
    php = shutil.which("php")
    wp = core_class()
    if php is None or wp is None:
        raise unittest.SkipTest("php or the local WordPress install is not here")
    theme = FUNCTIONS.read_text(encoding="utf-8")
    callbacks = re.findall(r"add_action\(\s*'init',\s*(static function \(\): void \{.*?\n    \})\s*\);", theme, flags=re.S)
    found = [c for c in callbacks if "'mizzey-theme/ui'" in c]
    if len(found) != 1:
        raise AssertionError("the theme's init callback that registers mizzey-theme/ui was not found")
    tmp.write_text(found[0], encoding="utf-8")
    done = subprocess.run([php, "-r", CORE, str(wp), str(tmp), "1" if with_plugin else "0"], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stdout + done.stderr)
    return done.stdout


class TheThemeNeverLosesItsScript(unittest.TestCase):
    def setUp(self) -> None:
        import tempfile

        handle = tempfile.NamedTemporaryFile(suffix=".php", delete=False)
        handle.close()
        self.tmp = Path(handle.name)
        self.addCleanup(self.tmp.unlink)

    def test_fr001_without_the_plugins_module_ui_js_is_still_printed(self) -> None:
        page = theme_page(False, self.tmp)
        self.assertNotIn("DOING_IT_WRONG", page)
        self.assertIn('"id":"mizzey-theme\\/ui-js-module"', page, "ui.js is printed")
        self.assertNotIn("mizzey-site/console", page)

    def test_fr001_with_the_plugins_module_ui_js_is_printed_and_the_module_only_mapped(self) -> None:
        page = theme_page(True, self.tmp)
        self.assertNotIn("DOING_IT_WRONG", page)
        self.assertIn('"id":"mizzey-theme\\/ui-js-module"', page, "ui.js is printed")
        self.assertIn('"mizzey-site/console":"https://example.com/console-warning.js?ver=1"', page)
        # Only in the import map: never preloaded and never loaded with the page.
        self.assertEqual(1, page.count("console-warning.js"))


if __name__ == "__main__":
    unittest.main()
