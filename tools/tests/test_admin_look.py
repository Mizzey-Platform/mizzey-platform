"""The Mizzey admin colour scheme (specs/094-admin-look-and-orders, slice 1; ADM-159).

`MizzeySite\\Admin\\AdminLook` registers the scheme with its sheet (FR-001), moves each staff account on WordPress's
default scheme to it once (FR-002, OI-2), holds CoreX to its light theme for a person on it (FR-007) and prints the
Inter face with the sheet (FR-004). The class is run here by the PHP command line with the WordPress functions it
calls stubbed. The sheet, `assets/admin-look.css`, is read as text against the rules of FR-004, FR-005, FR-006 and
FR-007, and the sweep's exceptions against FR-010. What the sheet looks like on a page is the sweep's to say, not
this file's.
"""

from __future__ import annotations

import gzip
import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SHEET = SITE / "assets" / "admin-look.css"
TOKENS = ROOT / "design" / "tokens" / "tokens.json"
EXCEPTIONS = SITE / "tests" / "browser" / "admin-look-exceptions.json"
SWEEP = SITE / "tests" / "browser" / "admin-look-sweep.cjs"
SCENARIO = SITE / "tests" / "integration" / "t207-admin-look.php"

# A small block editor page with the rules of WordPress that matter to the keyboard's mark, then the sheet given.
# Prints the sweep's findings after a Tab through it, and whether a tap left a ring on the button.
FOCUS = r"""
const { loadPlaywright } = require( process.argv[ 1 ] + '/_theme-preview.cjs' );
const { rest, mark } = require( process.argv[ 1 ] + '/admin-look-sweep.cjs' );
( async () => {
	const sheet = require( 'fs' ).readFileSync( 0, 'utf8' );
	const { pw, launch } = loadPlaywright();
	if ( ! pw ) {
		return console.log( JSON.stringify( null ) );
	}
	const browser = await pw.chromium.launch( launch );
	const page = await browser.newPage();
	await page.setContent( `<style>
		.button:focus, input:focus, select:focus, textarea:focus, .components-button:focus {
			box-shadow: 0 0 0 1.5px var(--wp-admin-theme-color); outline: 2px solid transparent; }
	</style><style>${ sheet }</style><body class="wp-core-ui block-editor-page admin-color-mizzey">
		<button class="components-button">Publish</button>
		<div class="editor-visual-editor"><a href="#" id="canvas">In the page</a></div>
		<button class="button" id="button">Select</button><input type="checkbox" id="tick"><input type="radio" id="radio">
		<input type="text" id="text"><select id="select"><option>One</option></select><textarea id="area"></textarea>` );
	await page.evaluate( rest );
	const found = {};
	for ( let i = 0; i < 8; i++ ) {
		await page.keyboard.press( 'Tab' );
		const at = await page.evaluate( () => document.activeElement.id || 'component' );
		found[ at ] = [ await page.evaluate( mark, [] ), await page.evaluate( () => getComputedStyle( document.activeElement ).outlineColor ) ];
	}
	await page.click( '#button' );
	found.tapped = await page.$eval( '#button', ( el ) => getComputedStyle( el ).outlineColor );
	await browser.close();
	console.log( JSON.stringify( found ) );
} )();
"""

RUN = r"""
namespace {
define('ABSPATH', __DIR__);
$GLOBALS['hooks'] = $GLOBALS['schemes'] = $GLOBALS['inline'] = [];
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority]; }
function add_filter($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['hooks'][] = [$hook, $cb[1], $priority]; }
function __($text, $domain = '') { return $text; }
function plugins_url($path) { return 'http://shop.test/wp-content/plugins/' . $path; }
function wp_admin_css_color($key, $name, $url, $colors = [], $icons = []) { $GLOBALS['schemes'][$key] = compact('name', 'url', 'colors', 'icons'); }
function get_current_user_id() { return $GLOBALS['case']['user']['id'] ?? 0; }
function user_can($id, $cap) { return in_array($cap, $GLOBALS['case']['user']['caps'], true); }
function get_user_meta($id, $key, $single = false) { return $GLOBALS['case']['user']['meta'][$key] ?? ''; }
function update_user_meta($id, $key, $value) { $GLOBALS['case']['user']['meta'][$key] = $value; return true; }
function get_user_option($key) { return $GLOBALS['case']['user']['meta'][$key] ?? false; }
function get_theme_file_path($path) { return ($GLOBALS['case']['theme'] ?? '/none') . '/' . $path; }
function get_theme_file_uri($path) { return 'http://shop.test/wp-content/themes/mizzey-theme/' . $path; }
function esc_url($url) { return $url; }
function wp_add_inline_style($handle, $css) { $GLOBALS['inline'][] = [$handle, $css]; }
require $argv[1] . '/src/Admin/AdminLook.php';
use MizzeySite\Admin\AdminLook;

$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $case) {
    $GLOBALS['case'] = $case;
    $GLOBALS['inline'] = [];
    switch ($case['do']) {
        case 'register':
            AdminLook::register();
            $out[] = $GLOBALS['hooks'];
            break;
        case 'scheme':
            AdminLook::scheme();
            $out[] = $GLOBALS['schemes'];
            break;
        case 'move':
            AdminLook::move();
            $first = $GLOBALS['case']['user']['meta'];
            if (isset($case['then'])) {
                $GLOBALS['case']['user']['meta']['admin_color'] = $case['then'];
                AdminLook::move();
            }
            $out[] = [$first, $GLOBALS['case']['user']['meta']];
            break;
        case 'appearance':
            $out[] = AdminLook::appearance($case['given']);
            break;
        case 'face':
            AdminLook::face();
            $out[] = $GLOBALS['inline'];
            break;
    }
}
echo json_encode($out);
}
"""

STAFF = ["edit_posts"]
COREX = """action action-hover action-ink action-subtle link link-hover focus canvas shell surface surface-alt text
text-muted text-subtle border border-soft border-strong radius-sm radius-md radius-lg font-display font-body success
warning error info""".split()


def rules(css: str) -> list[tuple[str, str, str]]:
    """Every rule of the sheet as (the at-rules round it, its selector, its body); comments are out already."""
    out, stack, word = [], [], ""
    for char in css:
        if char == "{":
            stack.append(" ".join(word.split()))
            word = ""
        elif char == "}":
            if stack and not stack[-1].startswith("@"):
                out.append((" ".join(stack[:-1]), stack[-1], word.strip()))
            stack.pop()
            word = ""
        else:
            word += char
    return out


def selectors(text: str) -> list[str]:
    """The selector list split at its own commas, not at those inside :is() and :not()."""
    parts, depth, word = [], 0, ""
    for char in text:
        depth += (char in "([") - (char in ")]")
        if char == "," and depth == 0:
            parts.append(word.strip())
            word = ""
        else:
            word += char
    return parts + [word.strip()]


@unittest.skipUnless(shutil.which("php"), "php is not on this machine")
class SchemeTests(unittest.TestCase):
    def run_php(self, *cases: dict) -> list:
        done = subprocess.run(["php", "-r", RUN, str(SITE)], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
        self.assertEqual(0, done.returncode, done.stderr + done.stdout)
        return json.loads(done.stdout)

    @staticmethod
    def user(scheme: str | None, caps: list[str], **meta: str) -> dict:
        return {"id": 7, "caps": caps, "meta": {**({} if scheme is None else {"admin_color": scheme}), **meta}}

    def test_fr_001_the_scheme_is_registered_with_its_sheet(self) -> None:
        hooks, schemes = self.run_php({"do": "register"}, {"do": "scheme"})
        names = [(hook, method) for hook, method, _ in hooks]
        self.assertIn(("admin_init", "scheme"), names)
        self.assertIn(("admin_init", "move"), names)
        self.assertEqual(["mizzey"], list(schemes))
        self.assertEqual("Mizzey", schemes["mizzey"]["name"])
        self.assertRegex(schemes["mizzey"]["url"], r"/mizzey-site/assets/admin-look\.css\?m=\d+$")
        self.assertEqual({"base", "focus", "current"}, set(schemes["mizzey"]["icons"]))

    def test_oi_2_staff_on_the_default_scheme_or_none_are_moved(self) -> None:
        got = self.run_php(*({"do": "move", "user": self.user(s, STAFF)} for s in ("modern", "fresh", "", None)))
        self.assertEqual(["mizzey"] * 4, [first["admin_color"] for first, _ in got])

    def test_oi_2_every_kind_of_staff_is_moved(self) -> None:
        got = self.run_php(*({"do": "move", "user": self.user("modern", [c])} for c in ("edit_posts", "manage_woocommerce", "view_admin_dashboard")))
        self.assertEqual(["mizzey"] * 3, [first["admin_color"] for first, _ in got])

    def test_oi_2_another_scheme_and_a_customer_are_left_alone(self) -> None:
        got = self.run_php({"do": "move", "user": self.user("midnight", STAFF)}, {"do": "move", "user": self.user("modern", ["read"])},
                           {"do": "move", "user": {"id": 0, "caps": [], "meta": {}}})
        self.assertEqual("midnight", got[0][0]["admin_color"])
        self.assertEqual({"admin_color": "modern"}, got[1][0])
        self.assertEqual([], got[2][0])

    def test_oi_2_the_move_runs_once_and_a_later_choice_is_kept(self) -> None:
        got = self.run_php({"do": "move", "user": self.user("modern", STAFF), "then": "modern"},
                           {"do": "move", "user": self.user("midnight", STAFF), "then": "modern"})
        self.assertEqual("mizzey", got[0][0]["admin_color"])
        self.assertEqual(["modern", "modern"], [after["admin_color"] for _, after in got])

    def test_fr_007_corex_is_light_for_a_person_on_the_scheme_only(self) -> None:
        got = self.run_php({"do": "appearance", "given": "system", "user": self.user("mizzey", STAFF)},
                           {"do": "appearance", "given": "dark", "user": self.user("mizzey", STAFF)},
                           {"do": "appearance", "given": "system", "user": self.user("modern", STAFF)},
                           {"do": "register"})
        self.assertEqual(["light", "light", "system"], got[:3])
        self.assertIn(["corex_admin_appearance", "appearance", 20], got[3])

    def test_fr_004_the_face_is_the_themes_own_and_only_for_the_scheme(self) -> None:
        theme = str(ROOT / "mizzey-theme")
        mine, other, without = self.run_php({"do": "face", "theme": theme, "user": self.user("mizzey", STAFF)},
                                            {"do": "face", "theme": theme, "user": self.user("modern", STAFF)},
                                            {"do": "face", "user": self.user("mizzey", STAFF)})
        self.assertEqual("colors", mine[0][0])
        self.assertRegex(mine[0][1], r'^@font-face\{font-family:"Inter";font-weight:300 900;.*url\("http://shop\.test/wp-content/themes/mizzey-theme/assets/fonts/inter-var-latin-[0-9a-f]+\.woff2"\)')
        self.assertEqual([[], []], [other, without])


class SheetTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.raw = SHEET.read_text(encoding="utf-8")
        cls.css = re.sub(r"/\*.*?\*/", "", cls.raw, flags=re.S)
        cls.rules = rules(cls.css)

    def test_fr_004_size(self) -> None:
        self.assertLessEqual(len(self.raw.encode()), 64 * 1024)
        self.assertLessEqual(len(gzip.compress(self.raw.encode(), 9)), 12 * 1024)

    def test_fr_004_colours_come_from_the_tokens_and_stand_once_at_the_top(self) -> None:
        tokens = TOKENS.read_text(encoding="utf-8").lower()
        known = set(re.findall(r"#[0-9a-f]{6}\b", tokens)) | {re.sub(r"\s", "", c) for c in re.findall(r"rgba?\([^)]*\)", tokens)}
        value = r"#[0-9a-fA-F]{3,8}\b|(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch)\([^)]*\)"
        first = self.rules[0]
        self.assertEqual(".admin-color-mizzey", first[1])
        here = [re.sub(r"\s", "", c).lower() for c in re.findall(value, first[2])]
        self.assertEqual([], [c for c in here if c not in known])
        self.assertEqual(len(here), len(set(here)), "a colour is declared twice")
        rest = [(s, c) for _, s, body in self.rules[1:] for c in re.findall(value, body)]
        self.assertEqual([], rest)
        named = [(s, d) for _, s, body in self.rules for d in body.split(";") if re.search(r"(?<![\w-])(white|black|red|blue|gold|gr[ae]y)(?![\w-])", d)]
        self.assertEqual([], named)

    def test_fr_004_the_theme_variable_in_numbers_is_the_token(self) -> None:
        indigo = json.loads(TOKENS.read_text(encoding="utf-8"))["color"]["brand"]["royal-indigo"]["$value"]
        rgb = ", ".join(str(int(indigo[i:i + 2], 16)) for i in (1, 3, 5))
        self.assertIn(f"--wp-admin-theme-color--rgb: {rgb};", self.css)

    def test_fr_004_no_physical_property(self) -> None:
        bad = re.compile(r"^(left|right|top|bottom|(margin|padding|border|inset|scroll-margin|scroll-padding)-(left|right|top|bottom)\b.*)$")
        found = []
        for _, selector, body in self.rules:
            for line in filter(None, (d.strip() for d in body.split(";"))):
                name, _, value = line.partition(":")
                name, value = name.strip(), value.strip()
                parts = re.sub(r"\([^()]*\)", "x", re.sub(r"\([^()]*\)", "x", value)).split()
                if bad.match(name) or (name in ("float", "clear", "text-align") and re.search(r"\b(left|right)\b", value)):
                    found.append((selector, line))
                if name in ("margin", "padding", "inset", "border-width", "border-style", "border-color") and len(parts) == 4 and parts[1] != parts[3]:
                    found.append((selector, line))
                if name == "border-radius" and (len(parts) == 3 or len(parts) == 4 and (parts[0], parts[3]) != (parts[1], parts[2])):
                    found.append((selector, line))
        self.assertEqual([], found)

    def test_fr_004_every_important_names_the_plugin_rule_it_answers(self) -> None:
        lone = []
        for match in re.finditer(r"!important", self.raw):
            before = self.raw[:match.start()]
            comment = before[before.rfind("/*"):]
            if "}" in comment.split("*/", 1)[-1] or not re.match(r"/\* answers [\w./-]+\.css: \S", comment):
                lone.append(before[-90:])
        self.assertEqual([], lone)

    def test_fr_004_hover_only_where_there_is_a_pointer(self) -> None:
        self.assertEqual([], [s for media, s, _ in self.rules if ":hover" in s and "(hover: hover)" not in media])

    def test_fr_004_focus_is_marked_for_the_keyboard_only(self) -> None:
        # The one plain :focus allowed is the one that takes WordPress's mark off after a touch or a press.
        plain = [s for _, s, _ in self.rules if re.search(r":focus(?![\w-])", s.replace(":focus:not(:focus-visible)", ""))]
        self.assertEqual([], plain)
        ring = [body for _, s, body in self.rules if ":focus-visible" in s and "outline: 2px solid var(--mz-ring)" in body]
        self.assertTrue(ring)
        self.assertIn("--mz-ring: var(--mz-indigo);", self.css)

    def test_oi_1_only_a_table_is_cut_at_its_card(self) -> None:
        # WordPress puts `widefat` on text areas too, and one that is cut cannot be scrolled.
        cut = [one for _, s, body in self.rules if "overflow: hidden" in body for one in selectors(s) if re.search(r"(?<!table)\.widefat$", one)]
        self.assertEqual([], cut)
        self.assertTrue([s for _, s, body in self.rules if "table.widefat" in s and "overflow: hidden" in body])

    def test_oi_1_the_welcome_panel_reads_on_its_dark_ground(self) -> None:
        self.assertTrue([s for _, s, body in self.rules if ".welcome-panel-header :is(h2, p, a)" in s and "color: var(--mz-paper)" in body])

    def test_oi_1_a_cancellation_without_its_reason_keeps_the_red_field(self) -> None:
        red = [s for _, s, body in self.rules if ".mizzey-cancellation-reason.form-invalid" in s and "border-color: var(--mz-danger)" in body and "box-shadow" in body]
        self.assertTrue(red)
        # An id outweighs the field's own rule, however many classes that one grows.
        self.assertIn(":not(#mz)", red[0])

    def test_oi_1_a_wide_list_scrolls_inside_its_card_up_to_1400(self) -> None:
        # Products with its Tags column needs 1,348 px of screen.
        media = [m for m, s, body in self.rules if s == ".admin-color-mizzey .wp-list-table" and "overflow-x: auto" in body]
        self.assertTrue(media)
        self.assertGreaterEqual(int(re.search(r"max-width: (\d+)px", media[0]).group(1)), 1400)

    def test_fr_004_no_file_address(self) -> None:
        self.assertEqual([], re.findall(r"url\([^)]*\)|@import[^;]*|@font-face", self.css))

    def test_ac_1_every_selector_starts_from_the_scheme(self) -> None:
        wrong = [s for _, text, _ in self.rules for s in selectors(text) if not re.match(r"\.admin-color-mizzey(?![\w-])", s)]
        self.assertEqual([], wrong)

    def test_oi_2_the_page_being_edited_is_never_named(self) -> None:
        self.assertNotIn("editor-styles-wrapper", self.raw)

    def test_fr_005_the_base_covers_what_the_specification_lists(self) -> None:
        for part in """#adminmenu #wpadminbar #wpbody-content .button .button-primary .page-title-action .wp-list-table
                .subsubsub .tablenav .search-box .notice .notice-error .notice-warning .notice-success .notice-info
                .postbox .form-table .nav-tab .card .inline-edit-row .media-modal #TB_window .wp-pointer .ui-dialog
                .ui-datepicker .select2-container .plugin-card .theme-browser input[type="checkbox"] input[type="radio"]
                select textarea --wp-admin-theme-color: --wp-admin-theme-color--rgb: --wp-admin-theme-color-darker-10:
                --wp-admin-theme-color-darker-20:""".split():
            self.assertIn(part, self.css, part)

    def test_fr_007_every_corex_variable_is_set(self) -> None:
        body = "".join(b for _, s, b in self.rules if 'data-corex-theme="light"' in s and "corex-appearance-light" in s)
        self.assertEqual([], [name for name in COREX if f"--corex-admin-{name}:" not in body])


class SweepTests(unittest.TestCase):
    def test_oi_1_every_exception_has_its_screen_its_part_and_its_reason(self) -> None:
        entries = json.loads(EXCEPTIONS.read_text(encoding="utf-8"))
        self.assertTrue(entries)
        for entry in entries:
            for key in ("screen", "part", "reason"):
                self.assertTrue(str(entry.get(key, "")).strip(), entry)

    def test_oi_1_no_exception_takes_a_page_that_is_swept_out_of_the_sweep(self) -> None:
        # The redirects plugin is not installed, and the sign-in page wears no scheme.
        for entry in json.loads(EXCEPTIONS.read_text(encoding="utf-8")):
            if entry["screen"] in ("page=redirection.php", "wp-login.php"):
                continue
            parts = [part.strip() for part in entry["part"].split(",")]
            for wide in ("body", "#wpbody-content", ".wrap", '[class*="wpml-"]', '[class*="otgs-"]'):
                self.assertNotIn(wide, parts, entry["screen"])
            if ".wpml-section" in parts:
                self.assertTrue(entry.get("own"), entry)

    def test_oi_1_the_scenario_shows_the_welcome_panel_and_leaves_no_page_locked(self) -> None:
        text = SCENARIO.read_text(encoding="utf-8")
        self.assertIn("'show_welcome_panel', 1", text)
        self.assertRegex(text, r"finally \{\s*\$left = t207_unlock\(")

    def test_ac_1_the_block_editors_other_controls_show_the_keyboard(self) -> None:
        if shutil.which("node") is None:
            self.skipTest("node is not on PATH")
        sheet = SHEET.read_text(encoding="utf-8")

        def tab(css: str) -> dict:
            run = subprocess.run(["node", "-e", FOCUS, SWEEP.parent.as_posix()], input=css, capture_output=True, text=True, encoding="utf-8", timeout=120)
            self.assertEqual(0, run.returncode, run.stderr)
            answer = json.loads(run.stdout)
            if answer is None:
                self.skipTest("Playwright is not installed")
            return answer

        ours = ("button", "tick", "radio", "text", "select", "area")
        found = tab(sheet)
        self.assertEqual([], [name for name in ours if found[name][0]], found)
        self.assertEqual({"rgb(38, 59, 115)"}, {found[name][1] for name in ours})
        # A component and the page being edited keep WordPress's own mark, and a press leaves none.
        for name in ("component", "canvas"):
            self.assertNotEqual("rgb(38, 59, 115)", found[name][1], name)
        self.assertNotEqual("rgb(38, 59, 115)", found["tapped"])
        # The sweep sees it when the ring is gone: a transparent outline and a shadow that was always there are no mark.
        bare = tab(sheet.replace("outline: 2px solid var(--mz-ring)", ""))
        self.assertEqual([], [name for name in ("button", "tick", "radio", "area") if not bare[name][0]], bare)


if __name__ == "__main__":
    unittest.main()
