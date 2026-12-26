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
import os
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
	const { pw, launch } = loadPlaywright() || {};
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


# WordPress's and the plugins' own rules for the parts the first real run found wrong, with their weight, then the
# sheet given. `body` holds the scheme's class. Prints the computed values, or what the sweep finds.
PARTS = r"""
const { loadPlaywright } = require( process.argv[ 1 ] + '/_theme-preview.cjs' );
const { audit } = require( process.argv[ 1 ] + '/admin-look-sweep.cjs' );
( async () => {
	const { sheet, scheme, html, read, width } = JSON.parse( require( 'fs' ).readFileSync( 0, 'utf8' ) );
	const { pw, launch } = loadPlaywright() || {};
	if ( ! pw ) {
		return console.log( JSON.stringify( null ) );
	}
	const browser = await pw.chromium.launch( launch );
	const page = await browser.newPage( { viewport: { width: width || 1440, height: 900 } } );
	await page.setContent( `<!doctype html><html style="--wp-admin-theme-color: #3858e9; --wp-components-color-accent: var(--wp-admin-theme-color); --wpds-color-stroke-focus: #3858e9"><style>
		body { margin: 0; }
		.accent { color: var(--wp-components-color-accent, var(--wp-admin-theme-color)); border: 1px solid var(--wpds-color-stroke-focus, #3858e9); }
		.key .form input#wpml_site_key { border: 1px solid rgba(55,55,55,.5); }
		#pass1.short { border-color: #e65054; } #pass1.bad { border-color: #f86368; }
		#pass1.good { border-color: #f0c33c; } #pass1.strong { border-color: #68de7c; }
		.privacy_requests tbody td.check-column { border-left: 4px solid #fff; }
		.privacy_requests tr.status-request-confirmed td.check-column { border-left-color: #3858e9; }
		.notice.otgs-installer-notice { background-repeat: no-repeat; }
		.notice.otgs-installer-notice .otgs-installer-notice-status-item-btn { color: #fff; background-color: #666; }
		.wp2fa-profile__btn--primary, .wp2fa-profile__totp-toggle { background: #2271b1; color: #fff; border: 2px solid #2271b1; }
		.popular-tags a { color: #2271b1; }
		.wp2fa-profile__btn--secondary { background: #fff; color: #2271b1; border: 2px solid #2271b1; }
	</style><style>${ sheet }</style><body class="wp-admin wp-core-ui ${ scheme }">${ html }` );
	await page.evaluate( () => document.querySelector( '[autofocus]' )?.focus() );
	const answer = read ? await page.evaluate( ( wanted ) => wanted.map( ( [ part, name ] ) => name.startsWith( 'box.' ) ? Math.round( document.querySelector( part ).getBoundingClientRect()[ name.slice( 4 ) ] ) : getComputedStyle( document.querySelector( part ) )[ name ] ), read ) : await page.evaluate( audit, [] );
	await browser.close();
	console.log( JSON.stringify( answer ) );
} )();
"""


# The same under WordPress's and WooCommerce's own sheets, in the order a page loads them. `press` taps (or presses with
# a mouse, which then moves away) each part named and prints what still looks different afterwards.
REAL = r"""
const { loadPlaywright } = require( process.argv[ 1 ] + '/_theme-preview.cjs' );
( async () => {
	const { sheets, body, html, width, engine, touch, press, read, away } = JSON.parse( require( 'fs' ).readFileSync( 0, 'utf8' ) );
	const { pw, launch } = loadPlaywright() || {};
	const browser = pw && await ( engine === 'webkit' ? pw.webkit.launch().catch( () => null ) : pw.chromium.launch( launch ) );
	if ( ! browser ) {
		return console.log( JSON.stringify( null ) );
	}
	const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: !! touch, isMobile: !! touch } );
	const page = await context.newPage();
	await page.setContent( '<!doctype html><html><meta name="viewport" content="width=device-width, initial-scale=1">' + sheets.map( ( css ) => `<style>${ css }</style>` ).join( '' )
		+ `<style>*, *::before, *::after { transition: none !important; }</style><body class="wp-admin wp-core-ui ${ body }">${ html }` );
	const looks = ( part ) => {
		const el = document.querySelector( part );
		const at = getComputedStyle( el );
		const own = [ 'color', 'backgroundColor', 'borderTopColor', 'borderBottomColor', 'boxShadow', 'textDecorationLine' ].map( ( name ) => [ name, at[ name ] ] );
		// WordPress's marks of no width and no colour are not seen.
		own[ 4 ][ 1 ] = / 0px 0px 0px 0px$/.test( own[ 4 ][ 1 ] ) ? 'none' : own[ 4 ][ 1 ];
		own.push( [ 'outline', at.outlineStyle === 'none' || at.outlineColor === 'rgba(0, 0, 0, 0)' ? 'none' : at.outlineColor ] );
		// WordPress paints a toolbar item's ground on its list item.
		if ( el.matches( '.ab-item' ) ) {
			own.push( [ 'item', getComputedStyle( el.parentElement ).backgroundColor ] );
		}
		const icon = el.querySelector( '.wp-menu-image' );
		return own.concat( icon ? [ [ 'icon', getComputedStyle( icon, '::before' ).color ] ] : [], [ [ 'after', getComputedStyle( el, '::after' ).display ] ] );
	};
	await page.evaluate( () => [ 'click', 'submit' ].forEach( ( name ) => addEventListener( name, ( event ) => event.preventDefault(), true ) ) );
	const left = [];
	for ( const part of press || [] ) {
		const before = await page.evaluate( looks, part );
		await page.locator( part ).first().scrollIntoViewIfNeeded();
		if ( touch ) {
			await page.tap( part );
		} else {
			await page.click( part );
			await page.mouse.move( 1, 890 );
		}
		const state = await page.evaluate( ( one ) => [ document.querySelector( one ).matches( ':hover' ), document.querySelector( one ).matches( ':focus' ), matchMedia( '(hover: none)' ).matches ], part );
		// A press that reached nothing would prove nothing.
		if ( touch ? ! ( state[ 0 ] && state[ 2 ] ) : ( state[ 0 ] || ! ( state[ 1 ] || away?.includes( part ) ) ) ) {
			left.push( [ part, 'press', ...state ] );
		}
		const after = await page.evaluate( looks, part );
		before.forEach( ( [ name, value ], i ) => value !== after[ i ][ 1 ] && left.push( [ part, name, value, after[ i ][ 1 ] ] ) );
	}
	const found = press ? left : await page.evaluate( ( wanted ) => wanted.map( ( [ part, name, pseudo ] ) => {
		const el = document.querySelector( part );
		return name === 'scroll' ? el.scrollWidth : name.startsWith( 'box.' ) ? Math.round( el.getBoundingClientRect()[ name.slice( 4 ) ] * 10 ) / 10 : getComputedStyle( el, pseudo || null )[ name ];
	} ), read );
	await browser.close();
	console.log( JSON.stringify( found ) );
} )();
"""


def wordpress() -> Path | None:
    """The WordPress on this machine, read only, found as the browser checks find it."""
    given = [Path(os.environ["MIZZEY_WP_PATH"])] if os.environ.get("MIZZEY_WP_PATH") else []
    return next((wp for wp in given + [up / "app" / "wp" for up in ROOT.parents] if (wp / "wp-admin/css/common.css").is_file()), None)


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
        self.assertEqual([], [s for media, s, _ in self.rules if ":hover" in s and "(hover: hover)" not in media and "(hover: none)" not in media])
        # Without a pointer a :hover rule may only repeat what a part has at rest: a tap leaves WordPress's hover behind.
        said = lambda body: {d.strip() for d in body.split(";") if d.strip()}
        rest = set().union(*(said(body) for _, s, body in self.rules if ":hover" not in s))
        answers = [(s, said(body) - rest) for media, s, body in self.rules if ":hover" in s and "(hover: none)" in media]
        self.assertTrue(answers)
        self.assertEqual([], [(s, new) for s, new in answers if new])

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

    def test_oi_1_a_wide_list_scrolls_inside_its_card_at_every_width_of_a_computer(self) -> None:
        # The products list needs 1,651 px of screen with its brand, language and collection columns.
        media = [m for m, s, body in self.rules if s == ".admin-color-mizzey table.wp-list-table" and "overflow-x: auto" in body]
        self.assertEqual(1, len(media))
        self.assertRegex(media[0], r"min-width: 783px")
        self.assertNotIn("max-width", media[0])

    def test_fr_005_a_notice_keeps_how_its_own_picture_is_laid(self) -> None:
        # The short form of `background` takes the place and the repeat of a plugin's picture with it.
        short = [s for _, s, body in self.rules if re.search(r"(?<![\w-])background:", body) and re.search(r"\.notice(\.notice-\w+)?(,|$)", s)]
        self.assertEqual([], short)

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
        self.assertRegex(text, r"finally \{\s*\$left\s+= t207_unlock\(")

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

    def page(self, html: str, read: list | None = None, scheme: str = "admin-color-mizzey", width: int = 1440, sheet: str | None = None) -> list:
        if shutil.which("node") is None:
            self.skipTest("node is not on PATH")
        given = {"sheet": SHEET.read_text(encoding="utf-8") if sheet is None else sheet, "scheme": scheme, "html": html, "read": read, "width": width}
        run = subprocess.run(["node", "-e", PARTS, SWEEP.parent.as_posix()], input=json.dumps(given), capture_output=True, text=True, encoding="utf-8", timeout=120)
        self.assertEqual(0, run.returncode, run.stderr)
        answer = json.loads(run.stdout)
        if answer is None:
            self.skipTest("Playwright is not installed")
        return answer

    def test_fr_006_the_editors_wrappers_do_not_bring_the_blue_back(self) -> None:
        # WordPress's theme.js writes the variables inline on each wrapper, and blue for a scheme it does not know.
        blue = 'data-wpds-corner-radius="subtle" style="display: contents; --wp-admin-theme-color: #3858e9; --wp-components-color-accent: var(--wp-admin-theme-color); --wpds-color-stroke-focus: #3858e9"'
        html = f'''<div {blue}><div><i class="accent" id="inside">a</i></div>
            <div {blue}><div><i class="accent" id="dark">b</i><div><div {blue}><div><i class="accent" id="frame">c</i></div></div></div></div></div></div>
            <i class="accent" id="popup">d</i>'''
        read = [[f"#{one}", name] for one in ("inside", "frame", "popup") for name in ("color", "borderTopColor")]
        self.assertEqual({"rgb(38, 59, 115)"}, set(self.page(html, read)))
        # On the site editor's dark side the mark is the light one.
        self.assertEqual(["rgb(186, 192, 210)"], self.page(html, [["#dark", "borderTopColor"]]))
        # SC-005: a person on another scheme keeps WordPress's.
        self.assertEqual({"rgb(56, 88, 233)"}, set(self.page(html, read, "admin-color-modern")))

    def test_oi_1_the_parts_other_sheets_colour_by_name_take_the_stores(self) -> None:
        html = '''<div class="key wpml-site-key-notice-container"><form class="form wpml-register-form"><input type="text" id="wpml_site_key"></form></div>
            <table class="privacy_requests"><tbody><tr class="status-request-confirmed"><td class="check-column">x</td></tr></tbody></table>
            <div class="notice notice-info otgs-installer-notice"><div class="otgs-installer-notice-status"><a class="otgs-installer-notice-status-item-btn">Register</a></div></div>
            <button class="wp2fa-profile__btn wp2fa-profile__btn--primary">a</button><button class="wp2fa-profile__btn wp2fa-profile__btn--secondary">b</button><button class="wp2fa-profile__totp-toggle">c</button>
            <p class="popular-tags"><a class="tag-cloud-link tag-link-button" href="#">button</a></p>
            <div id="wpadminbar"><ul class="ab-top-menu"><li id="wp-admin-bar-woocommerce-site-visibility-badge"><a class="ab-item" href="#" autofocus>Live</a></li></ul></div>'''
        indigo, paper = "rgb(38, 59, 115)", "rgb(255, 255, 255)"
        wanted = [
            ["#wpml_site_key", "borderTopColor", "rgb(123, 132, 160)"],
            [".privacy_requests td", "borderLeftColor", indigo],
            [".otgs-installer-notice", "backgroundRepeat", "no-repeat"],
            [".otgs-installer-notice-status-item-btn", "color", paper],
            [".otgs-installer-notice-status-item-btn", "backgroundColor", indigo],
            [".wp2fa-profile__btn--primary", "backgroundColor", indigo],
            [".wp2fa-profile__btn--secondary", "color", indigo],
            [".wp2fa-profile__totp-toggle", "backgroundColor", indigo],
            # A tag whose own name is "button" is still a link.
            [".popular-tags a", "color", indigo],
            # The store's state in the toolbar has a light ground, where the toolbar's light ring is lost.
            ["#wpadminbar .ab-item", "outlineColor", "rgb(26, 40, 80)"],
            ["#wpadminbar .ab-item", "outlineStyle", "solid"],
        ]
        self.assertEqual([value for _, _, value in wanted], self.page(html, [[part, name] for part, name, _ in wanted]))

    def test_oi_1_the_new_passwords_edge_can_be_seen_at_every_strength(self) -> None:
        for strength in ("short", "bad", "good", "strong"):
            with self.subTest(strength):
                self.assertEqual([], self.page(f'<p><input type="text" id="pass1" class="{strength}" value="x"></p>'))

    def test_oi_1_a_list_wider_than_the_screen_does_not_widen_the_page(self) -> None:
        # As WordPress writes them, with words for a screen reader that stand outside the flow of the cell.
        cells = "".join(f'<td class="column-taxonomy-{i}">A long word<span style="position: absolute; width: 1px">.</span></td>' for i in range(20))
        html = f'<table class="wp-list-table widefat fixed"><tbody><tr><td class="column-primary">One</td>{cells}</tr></tbody></table>'
        self.assertEqual([], [line for line in self.page(html) if line.startswith("width")])
        # A short list still fills its card.
        self.assertEqual(["1440px", "auto"], self.page('<table class="wp-list-table widefat fixed"><tbody><tr><td class="column-primary">One</td></tr></tbody></table>', [["table", "width"], ["table", "overflowX"]]))

    def test_oi_1_the_rows_of_the_orders_list_reach_the_end_of_its_card(self) -> None:
        # The orders list has a sheet of its own, which gives its first column no width of its own.
        both = "".join((SITE / "assets" / name).read_text(encoding="utf-8") for name in ("admin-lists.css", "admin-look.css"))
        html = """<div class="wrap"><table class="wp-list-table widefat fixed" style="margin: 0; border: 0; border-spacing: 0"><tbody><tr>
            <td class="column-mizzey_order column-primary">One</td><td>Two</td></tr></tbody></table></div>"""
        for width in (1300, 1920):
            with self.subTest(width):
                self.assertEqual([f"{width}px"], self.page(html, [["tr", "width"]], "admin-color-mizzey woocommerce_page_wc-orders", width, both))

    def test_oi_1_a_menu_icon_that_is_a_picture_reads_on_the_light_menu(self) -> None:
        # The delivery company's icon is a pale picture, which no text colour reaches.
        html = """<style>#adminmenu .wp-menu-image img { opacity: .6; } #adminmenu li.wp-has-current-submenu .wp-menu-image img { opacity: 1; }</style>
            <ul id="adminmenu"><li class="menu-top toplevel_page_bosta-woocommerce %s"><a class="menu-top"><div class="wp-menu-image"><img alt=""></div></a></li></ul>"""
        read = [["img", "opacity"], ["img", "filter"]]
        rest, now = (self.page(html % state, read) for state in ("wp-not-current-submenu", "wp-has-current-submenu"))
        self.assertEqual(["1", "1"], [rest[0], now[0]])
        self.assertIn("sepia", rest[1])
        self.assertEqual("brightness(0) invert(1)", now[1])

    def test_oi_1_the_columns_of_the_products_list_fit_a_1440_screen(self) -> None:
        cell = {"name": '<strong><a class="row-title">A long name of a product that takes two lines or more of its row</a></strong><div class="row-actions">Edit</div>',
                "sku": "LAMP-1", "is_in_stock": '<mark class="outofstock">Out of stock</mark>', "price": "<del><bdi>1,200.00 EGP</bdi></del> <ins><bdi>1,000.00 EGP</bdi></ins>",
                "featured": "*", "date": "Published<br>2026/12/25 at 10:12 pm", "icl_translations": "ok"}
        cell |= dict.fromkeys(["product_cat", "product_tag", "taxonomy-product_brand", "taxonomy-mizzey_collection"], "Kitchen, Lighting")
        row = "".join(f'<td class="{name} column-{name}{" column-primary" if name == "name" else ""}">{text}</td>' for name, text in cell.items())
        html = f"""<div class="wrap" style="width: 1240px; font: 13px/1.5 Arial"><table class="wp-list-table widefat fixed" style="border-spacing: 0"><tbody><tr>
            <th class="check-column"><input type="checkbox"></th><td class="column-thumb"><img alt="" width="44" height="44"></td>{row}</tr></tbody></table></div>"""
        read = [["tr", "box.width"], [".row-title", "box.top"], [".column-date", "box.height"], [".column-date", "whiteSpace"], [".column-name", "box.width"]]
        wide, title, _, date, name = self.page(html, read, "admin-color-mizzey post-type-product")
        self.assertEqual((1240, "nowrap"), (wide, date))
        self.assertGreaterEqual(name, 176)
        self.assertLessEqual(title, 13)

    def test_oi_1_the_title_of_a_row_is_level_with_its_other_cells(self) -> None:
        html = """<table class="wp-list-table widefat fixed" style="font: 13px/1.5 Arial; border-spacing: 0"><tbody><tr>
            <td class="column-title column-primary"><strong><a class="row-title">One</a></strong><div class="row-actions" style="padding: 2px 0 0">Edit</div></td>
            <td class="column-author"><span id="other">Two</span></td><td class="column-wp-2fa-status">Configured (but not required)</td></tr></tbody></table>"""
        title, other, two = self.page(html, [[".row-title", "box.top"], ["#other", "box.top"], [".column-wp-2fa-status", "box.width"]])
        self.assertAlmostEqual(title, other, delta=3)
        self.assertGreaterEqual(two, 140)

    def test_oi_1_a_dropdown_with_a_search_is_drawn_as_the_other_lists(self) -> None:
        # WooCommerce's own rules, as it prints them on this version of WordPress.
        woo = """<style>.wc-wp-version-gte-53 .select2-container .select2-selection--single { height: 40px; border-color: #7e8993; border-radius: 2px; }
            .wc-wp-version-gte-70 .select2-container .select2-selection--single { height: 40px; border-radius: 2px; }
            .wc-wp-version-gte-70 .select2-container .select2-selection--single .select2-selection__rendered { line-height: 38px; }
            .wc-wp-version-gte-70 .tablenav .select2-container .select2-selection--single { height: 32px; }
            .woocommerce_page_wc-orders .tablenav .select2-container { float: left; margin: 1px 6px 4px 1px; }
            .wc-wp-version-gte-53 .select2-container.select2-container--open .select2-selection--single { border-color: #3858e9; box-shadow: 0 0 0 1px #3858e9; }
            .select2-container--default.select2-container--open.select2-container--below .select2-selection--single { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
            .select2-dropdown--below { border-top: none; border-top-left-radius: 0; border-top-right-radius: 0; }
            .wc-wp-version-gte-53 .select2-dropdown--below { box-shadow: 0 0 0 1px #3858e9; }
            .select2-selection, .select2-container { display: block; box-sizing: border-box; }</style>"""
        box = lambda at: f"""<span id="{at}" class="select2 select2-container select2-container--default select2-container--below select2-container--open"><span class="select2-selection select2-selection--single" tabindex="0"><span class="select2-selection__rendered">One</span></span></span>"""
        html = woo + f"""<form>{box("form")}<div class="tablenav"><div class="actions">{box("bar")}</div></div></form>
            <span class="select2-container select2-container--default select2-container--open"><span class="select2-dropdown select2-dropdown--below">One</span></span>"""
        looks = ["borderBottomLeftRadius", "borderTopColor", "boxShadow"]
        read = [[f"#{at} .select2-selection", look] for at in ("form", "bar") for look in ("box.height", *looks)] + [["#bar", "marginBlockEnd"], ["#bar", "float"]] + [[".select2-dropdown", look] for look in ("borderTopLeftRadius", "borderTopWidth", "marginTop")]
        body = "admin-color-mizzey woocommerce_page_wc-orders wc-wp-version-gte-53 wc-wp-version-gte-70"
        for width, form, bar, under in ((1440, 40, 32, "0px"), (390, 44, 44, "8px")):
            with self.subTest(width):
                line = ["10px", "rgb(38, 59, 115)", "none"]
                self.assertEqual([form, *line, bar, *line, under, "none", "10px", "1px", "4px"], self.page(html, read, body, width))

    def test_oi_1_the_scenario_leaves_no_draft_behind(self) -> None:
        self.assertIn("t207_drafts( $people )", SCENARIO.read_text(encoding="utf-8").split("} finally {")[-1])

    def test_fr_010_the_sweep_leaves_out_what_a_box_cuts_away_and_nothing_else(self) -> None:
        pale = '<input type="text" style="border: 1px solid #eee; background: #fff; margin: 0; width: 100px; height: 30px">'
        cut = f'<div style="position: absolute; width: 1px; height: 1px; overflow: hidden">{pale}</div>'
        scrolled = f'<div style="height: 40px; width: 200px; overflow: auto; position: relative"><div style="height: 300px"></div>{pale}</div>'
        # Fixed to the screen, it is not inside the box that would cut it.
        out = f'<div style="width: 1px; height: 1px; overflow: hidden"><div style="position: fixed; inset: 200px auto auto 200px">{pale}</div></div>'
        self.assertEqual([], self.page(cut, sheet=""))
        self.assertEqual([], [line for line in self.page(scrolled + '<button style="position: relative; inset-block-start: 270px">a</button>', sheet="") if line.startswith("overlap")])
        for seen in (pale, out, f'<div style="height: 40px; overflow: hidden">{pale}</div>', scrolled):
            with self.subTest(seen[:60]):
                self.assertEqual(1, len([line for line in self.page(seen, sheet="") if line.startswith("edge")]))


class RealTests(unittest.TestCase):
    """The look under WordPress's and WooCommerce's own sheets."""

    ORDERS = """<div id="wpbody-content"><div class="wrap"><h1 class="wp-heading-inline">Orders</h1><a href="#" class="page-title-action">Add order</a>
        <ul class="subsubsub"><li><a href="#" class="current">All <span class="count">3</span></a></li><li><a href="#" id="queue">Failed <span class="count">3</span></a></li></ul>
        <table class="wp-list-table widefat fixed striped wc-orders-list-table"><thead><tr><th class="column-mizzey_total sortable"><a href="#">Total</a></th></tr></thead><tbody>%s</tbody></table></div></div>"""
    ROW = """<tr class="order-%s is-expanded"><th class="check-column"><input type="checkbox"></th><td class="mizzey_order column-mizzey_order column-primary"><a href="#" class="order-preview">Preview</a><a href="#" class="order-view"><strong><span class="mizzey-number">#12</span> <span class="mizzey-name">A name</span></strong></a><span class="mizzey-sub">Cairo</span></td>
        <td class="column-mizzey_total"><span class="mizzey-amount"><span class="woocommerce-Price-amount amount"><bdi>1,111.00&nbsp;<span class="woocommerce-Price-currencySymbol">EGP</span></bdi></span></span><span class="mizzey-sub">PayTabs</span></td>
        <td class="column-bosta_tracking_number">---<span class="mizzey-none"><span aria-hidden="true">&#8211;</span></span></td>
        <td class="mizzey_next column-mizzey_next"><span class="mizzey-next"><a href="#" class="button">Next step</a></span></td></tr>"""
    MENU = """<style>html { padding-top: 46px; }</style><div id="adminmenumain"><div id="adminmenuback"></div><div id="adminmenuwrap"><ul id="adminmenu">
        <li class="wp-not-current-submenu menu-top menu-icon-posts"><a href="#" id="posts" class="wp-not-current-submenu menu-top"><div class="wp-menu-image dashicons-before dashicons-admin-post"></div><div class="wp-menu-name">Posts</div></a></li>
        <li class="wp-has-submenu wp-has-current-submenu wp-menu-open menu-top"><a href="#" id="woo" class="wp-has-submenu wp-has-current-submenu wp-menu-open menu-top"><div class="wp-menu-image dashicons-before dashicons-cart"></div><div class="wp-menu-name">WooCommerce</div></a>
            <ul class="wp-submenu wp-submenu-wrap"><li class="wp-submenu-head">WooCommerce</li><li class="wp-first-item"><a href="#" class="wp-first-item" id="home">Home</a></li><li class="current"><a href="#" class="current" id="orders">Orders</a></li></ul></li>
        <li id="collapse-menu" class="hide-if-no-js"><button type="button" id="collapse-button"><span class="collapse-button-icon"></span><span class="collapse-button-label">Collapse</span></button></li></ul></div></div>
        <div id="wpadminbar"><div class="quicklinks" id="wp-toolbar"><ul id="wp-admin-bar-root-default" class="ab-top-menu"><li id="wp-admin-bar-site-name"><a class="ab-item" href="#">Mizzey</a></li></ul></div></div>"""
    PARTS = """<div class="wrap"><p><a href="#" id="link">A link</a> <button type="button" class="button" id="button">Apply</button> <a href="#" class="button" id="abutton">Add</a>
        <button type="button" class="button-secondary" id="second">Clear</button> <button type="button" class="button button-primary" id="primary">Save</button> <button type="button" class="button-link" id="blink">More</button> <button type="button" class="button-link button-link-delete" id="bdelete">Delete</button></p>
        <nav class="nav-tab-wrapper"><a href="#" class="nav-tab nav-tab-active" id="tabon">One</a><a href="#" class="nav-tab" id="tab">Two</a></nav>
        <nav class="nav-tab-wrapper woo-nav-tab-wrapper"><a href="#" class="nav-tab nav-tab-active" id="wootabon">One</a><a href="#" class="nav-tab" id="wootab">Two</a></nav>
        <ul class="subsubsub"><li><a href="#" id="view">All</a></li></ul><div class="submitbox"><a href="#" class="submitdelete" id="bin">Bin</a></div>
        <table class="wp-list-table widefat"><tbody><tr><td class="column-title column-primary"><strong><a class="row-title" href="#" id="title">A title</a></strong><div class="row-actions visible"><span class="edit"><a href="#" id="edit">Edit</a> | </span><span class="trash"><a href="#" id="trash">Bin</a></span></div></td></tr></tbody></table></div>"""

    def real(self, html: str, body: str = "admin-color-mizzey", width: int = 1440, look: bool = True, **more) -> list:
        wp = wordpress()
        if wp is None or shutil.which("node") is None:
            self.skipTest("node or WordPress is not on this machine")
        names = [f"wp-admin/css/{name}.css" for name in ("common", "forms", "admin-menu", "list-tables", "edit", "themes")] + ["wp-includes/css/buttons.css", "wp-includes/css/admin-bar.css"]
        woo = wp / "wp-content/plugins/woocommerce/assets/css/admin.css"
        sheets = [(wp / name).read_text(encoding="utf-8") for name in names] + ([SHEET.read_text(encoding="utf-8")] if look else [])
        sheets += [woo.read_text(encoding="utf-8")] if woo.is_file() else []
        sheets += [(SITE / "assets" / "admin-lists.css").read_text(encoding="utf-8")] if "wc-orders" in body else []
        given = {"sheets": sheets, "body": body, "html": html, "width": width, **more}
        run = subprocess.run(["node", "-e", REAL, SWEEP.parent.as_posix()], input=json.dumps(given), capture_output=True, text=True, encoding="utf-8", timeout=120)
        self.assertEqual(0, run.returncode, run.stderr)
        answer = json.loads(run.stdout)
        if answer is None:
            self.skipTest("Playwright or its browser is not installed")
        return answer

    LISTS = ["#queue", ".subsubsub .current", ".mizzey-next .button", "a.order-view", "a.order-preview", ".page-title-action"]
    LOOSE = ["#link", "#button", "#abutton", "#second", "#primary", "#blink", "#bdelete", "#tab", "#tabon", "#wootab", "#wootabon", "#view", "#bin", "#title", "#edit", "#trash"]
    BARS = ["#posts", "#woo", "#home", "#orders", "#collapse-button", "#wp-admin-bar-site-name .ab-item"]

    def test_fr_004_nothing_stays_marked_after_a_tap(self) -> None:
        row = self.ROW % 1
        for engine in ("webkit", "chromium"):
            for body, html, press in (("admin-color-mizzey", self.PARTS, self.LOOSE), ("admin-color-mizzey woocommerce_page_wc-orders", self.ORDERS % row, self.LISTS),
                                      ("admin-color-mizzey auto-fold wp-responsive-open", self.MENU, [part for part in self.BARS if part != "#collapse-button"])):
                with self.subTest(engine=engine, body=body):
                    self.assertEqual([], self.real(html, body, 390, engine=engine, touch=True, press=press))

    def test_fr_004_nothing_stays_marked_after_a_mouse_press(self) -> None:
        for body, html, press in (("admin-color-mizzey", self.PARTS, self.LOOSE), ("admin-color-mizzey woocommerce_page_wc-orders", self.ORDERS % (self.ROW % 1), self.LISTS),
                                  ("admin-color-mizzey", self.MENU, self.BARS)):
            with self.subTest(body=body, press=press[0]):
                self.assertEqual([], self.real(html, body, press=press))

    def test_sc_005_the_lists_sheet_leaves_no_mark_on_another_scheme(self) -> None:
        body = "admin-color-modern woocommerce_page_wc-orders"
        ground = [line for line in self.real(self.ORDERS % (self.ROW % 1), body, 390, look=False, touch=True, press=["#queue"]) if line[1] == "backgroundColor"]
        self.assertEqual([], ground)

    def test_oi_1_no_form_is_wider_than_a_phone(self) -> None:
        # WooCommerce gives its lists 400 px, on the element for a person's address and in its sheet for its settings.
        chosen = lambda own: f'<select {own}><option>One</option></select><span class="select2 select2-container" {own}><span class="selection"><span class="select2-selection select2-selection--single">One</span></span></span>'
        rows = f"""<tr><th><label>Country</label></th><td>{chosen('style="width: 25em; font-size: 16px"')}<p class="description">Words</p></td></tr>
            <tr><th><label>Currency</label></th><td>{chosen('style="min-width: 350px"')}</td></tr>
            <tr><th><label>Address</label></th><td><input type="text" class="regular-text"></td></tr><tr><th>Words</th><td class="forminp"><textarea class="input-text" cols="60"></textarea></td></tr>"""
        profile = f'<div id="wpwrap"><div id="wpcontent"><div id="wpbody-content"><div class="wrap"><form id="your-profile"><h2>Address</h2><table class="form-table">{rows}</table></form></div></div></div></div>'
        settings = f'<div id="wpwrap"><div id="wpcontent"><div id="wpbody-content"><div class="wrap woocommerce"><form id="mainform"><table class="form-table">{rows}</table></form></div></div></div></div>'
        for html in (profile, settings):
            for engine in ("chromium", "webkit"):
                with self.subTest(html[80:130], engine=engine):
                    self.assertEqual([390], self.real(html, "admin-color-mizzey auto-fold", 390, engine=engine, touch=True, read=[["html", "scroll"]]))

    def test_oi_1_the_orders_list_is_drawn_as_its_approved_picture(self) -> None:
        body = "admin-color-mizzey woocommerce_page_wc-orders"
        html = self.MENU + '<div id="wpcontent">' + self.ORDERS % (self.ROW % 1 + self.ROW % 2) + "</div>"
        paper, clear = "rgb(255, 255, 255)", "rgba(0, 0, 0, 0)"
        read = [["tr.order-1", "backgroundColor"], ["tr.order-1 td", "backgroundColor"], ["tr.order-1", "box.height"], ["tr.order-2", "box.height"], [".amount bdi", "fontVariantNumeric"],
                [".mizzey-none span", "color"], ["#orders", "color"], ["#orders", "fontWeight"], ["#woo", "display", "::after"], ["#orders", "display", "::after"]]
        ground, cell, one, two, figures, dash, now, weight, notch, under = self.real(html, body, read=read)
        self.assertIn(ground, (paper, clear))
        self.assertIn(cell, (paper, clear))
        self.assertEqual((64, 64), (one, two))
        self.assertEqual("tabular-nums", figures)
        self.assertEqual("rgb(91, 100, 128)", dash)
        self.assertEqual(("rgb(30, 30, 30)", "700"), (now, weight))
        self.assertEqual("none", notch)
        self.assertIn(under, ("none", "inline"))
        # The courier writes "---" in the cell; only the quiet dash is seen.
        self.assertEqual(["0px", "14px"], self.real(html, body, read=[[".column-bosta_tracking_number", "fontSize"], [".mizzey-none", "fontSize"]]))

    def test_oi_1_the_quiet_dash_can_be_read(self) -> None:
        def light(colour: str) -> float:
            parts = [int(colour[i:i + 2], 16) / 255 for i in (1, 3, 5)]
            return sum(w * (c / 12.92 if c <= .04045 else ((c + .055) / 1.055) ** 2.4) for w, c in zip((.2126, .7152, .0722), parts))

        css = SHEET.read_text(encoding="utf-8")
        name = re.search(r'\.wp-list-table \.na,[^{]*\{ color: var\((--mz-[\w-]+)\)', css).group(1)
        value = re.search(rf"{name}: (#[0-9A-F]{{6}});", css).group(1)
        self.assertGreaterEqual(1.05 / (light(value) + .05), 4.5)


if __name__ == "__main__":
    unittest.main()
