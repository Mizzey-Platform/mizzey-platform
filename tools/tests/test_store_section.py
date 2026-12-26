"""The store's own settings pages (specs/092, slice 2; ADM-159, ROLE-09).

`MizzeySite\\Admin\\StoreSection` is the one list of the pages and their tabs, `MizzeySite\\Admin\\StoreFrame` puts them
in the menu, draws CoreX's or WordPress's frame around a tab and sends the old addresses on, and each tab's screen
prints its content and saves it. The harness stubs the WordPress functions they call, keeps the admin menu, the options
and the registered cleaning rules the way WordPress does, and answers one request the way wp-admin would: the menu,
then the page or the admin-post action.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import parse_qs, urlsplit

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SRC = SITE / "src"
SHEET = SITE / "assets" / "admin-store-section.css"
INVENTORY = SITE / "tests" / "email-inventory.json"

MANAGER = "manage_woocommerce"
OWNER = "manage_options"
TRACKING = "mizzey_manage_tracking"
# What each role holds, as WooCommerce and MarketingRole give it.
ROLES = {"administrator": [MANAGER, OWNER, TRACKING, "read"], "shop_manager": [MANAGER, TRACKING, "read"],
         "marketing": [TRACKING, "read"], "customer": ["read"]}

PAGE = "corex-mizzey-site"
TITLE = "Site and security"
ADMIN = "https://store.test/wp-admin/"
# "The pages" of the spec: tab, name, capability, the address it had before.
TABS = [
    ("limits", "Limits and bot check", OWNER, "admin.php?page=mizzey-limits"),
    ("activity", "Activity log", OWNER, "users.php?page=mizzey-activity-log"),
    ("email", "Email delivery", OWNER, "options-general.php?page=mizzey-email-delivery"),
    ("release", "Second release", OWNER, "options-general.php?page=mizzey-second-release"),
    ("credit", "Site credit", OWNER, "options-general.php?page=mizzey-site-credit"),
]
# Screens of ours that are not a tab yet: they stay where they are, whole, until their own slice moves them. The stock
# sheet is a working screen beside the products, not a setting, and stays.
NOT_MOVED = {
    "admin.php?page=mizzey-store-words": MANAGER,
    "admin.php?page=mizzey-popular-now": MANAGER,
    "admin.php?page=mizzey-search-synonyms": MANAGER,
    "admin.php?page=mizzey-languages-check": MANAGER,
    "admin.php?page=mizzey-signups": MANAGER,
    "options-general.php?page=mizzey-marketing-tags": TRACKING,
    "options-general.php?page=mizzey-search-engines": MANAGER,
}

HARNESS = r"""
namespace Corex\Admin {
    // CoreX 0.47.0's frame, reduced to the parts the store's page relies on.
    if (json_decode($argv[2], true)['frame']) {
        eval('namespace Corex\Admin; final class AdminPage {
            public function open($section, $title, $description, $crumb = "") {
                $links = "";
                foreach ($GLOBALS["submenu"]["corex-settings"] ?? [] as $line) {
                    $links .= sprintf($GLOBALS["args"]["rail"], esc_url(admin_url("admin.php?page=" . $line[2])), esc_html($line[0]));
                }
                return "<div class=\"wrap corex-admin\" data-section=\"" . $section . "\"><nav>" . $links . "</nav><h1>" . esc_html($title) . "</h1><p>" . esc_html($description) . "</p>";
            }
            public function tabs($page, $tabs, $active, $label) {
                $out = "<nav class=\"corex-admin__tabs\" aria-label=\"" . esc_attr($label) . "\">";
                foreach ($tabs as $key => $name) {
                    $out .= "<a class=\"corex-admin__tab" . ($key === $active ? " is-active" : "") . "\" href=\"" . esc_url(admin_url("admin.php?page=" . $page . "&tab=" . $key)) . "\">" . esc_html($name) . "</a>";
                }
                return $out . "</nav>";
            }
            public function close() { return "</div>"; }
        }');
    }
}
namespace Corex\Activity {
    // CoreX's log: the entries given, newest first, filtered by outcome and cut into pages as its repository does.
    if (json_decode($argv[2], true)['log'] !== null) {
        eval('namespace Corex\Activity; final class ActivityService {
            public function query($filters, $page, $size) {
                $found = array_filter($GLOBALS["args"]["log"], static fn ($e) => ($filters["outcome"] ?? $e["outcome"]) === $e["outcome"]);
                return array_map(static fn ($e) => (object) (["occurredAt" => new \DateTimeImmutable($e["at"])] + $e), array_slice($found, ($page - 1) * $size, $size));
            }
        }
        final class App {
            public function container() { return $this; }
            public function make($class) {
                if ($GLOBALS["args"]["log"] === "broken") { throw new \RuntimeException("no such service"); }
                return new $class();
            }
        }');
        eval('namespace Corex; final class Boot { public static function booted() { return true; } public static function app() { return new Activity\App(); } }');
    }
}
namespace {
define('ABSPATH', __DIR__); define('MINUTE_IN_SECONDS', 60); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400);
$args = json_decode($argv[2], true);
$GLOBALS['args'] = $args; $GLOBALS['hooks'] = []; $GLOBALS['styles'] = []; $GLOBALS['rules'] = []; $GLOBALS['cleaned'] = [];
$GLOBALS['options'] = $args['options'] + ['date_format' => 'j F Y', 'time_format' => 'H:i'];
$menu = []; $submenu = [];
$_GET = $args['get']; $_POST = $args['post']; $_SERVER['REQUEST_METHOD'] = $args['method']; $pagenow = $args['script'];
spl_autoload_register(static function ($class) use ($argv) {
    $file = $argv[1] . '/' . str_replace(['MizzeySite\\', '\\'], ['', '/'], $class) . '.php';
    if (str_starts_with($class, 'MizzeySite\\') && is_file($file)) { require $file; }
});
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function apply_filters($h, $v) { return $v; }
function __($t, $d = null) { if ($d !== 'mizzey-site') { throw new Exception('wrong text domain: ' . $t); } return $t; }
function _n($one, $many, $n, $d = null) { return $n === 1 ? $one : $many; }
function esc_html__($t, $d = null) { return esc_html(__($t, $d)); }
function esc_attr__($t, $d = null) { return esc_attr(__($t, $d)); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_url($t) { return str_replace('&', '&#038;', (string) $t); }
function admin_url($p = '') { return 'https://store.test/wp-admin/' . $p; }
function plugins_url($p, $f) { return 'https://store.test/plugins/' . basename(dirname($f)) . '/' . $p; }
function current_user_can($cap) { return in_array($cap, $GLOBALS['args']['caps'], true); }
function wp_enqueue_style($handle, $src, $deps = [], $ver = false) { $GLOBALS['styles'][] = $src; }
function wp_enqueue_script($handle, $src, $deps = [], $ver = false, $footer = false) { $GLOBALS['scripts'][] = [$src, $footer]; }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); }
function sanitize_key($v) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $v)); }
function sanitize_text_field($v) { return trim(preg_replace('/\s+/', ' ', strip_tags((string) $v))); }
function absint($v) { return abs((int) $v); }
function wp_strip_all_tags($t, $breaks = false) { $t = strip_tags((string) $t); return trim($breaks ? preg_replace('/\s+/', ' ', $t) : $t); }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
function checked($a, $b = true, $echo = true) { return (string) $a === (string) $b ? ' checked="checked"' : ''; }
function selected($a, $b = true, $echo = true) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function wp_nonce_field($action) { echo '<input type="hidden" name="_wpnonce" value="nonce-' . $action . '">'; }
function translate_user_role($name) { return $name; }
function get_bloginfo($k = '') { return 'Store'; }
function wp_timezone() { return new DateTimeZone('UTC'); }
function wp_date($f, $t = null) { return gmdate($f, $t ?? time()); }
function mysql2date($f, $d) { return gmdate($f, strtotime($d . ' UTC')); }
function get_transient($k) { return false; }
function remove_query_arg($k) { $left = $_GET; unset($left[$k]); return '/wp-admin/admin.php?' . http_build_query($left); }
function add_query_arg($k, $v, $u) { return $u . '&' . $k . '=' . $v; }
function wc_get_logger() { return new class { public function error($m, $c = []) { $GLOBALS['logged'][] = [$m, $c['source']]; } }; }
function get_user_by($by, $v) { return false; }
function wc_get_order($id) { return false; }
function is_wp_error($v) { return false; }
function sanitize_email($v) { return filter_var((string) $v, FILTER_VALIDATE_EMAIL) ?: ''; }
function is_email($v) { return filter_var((string) $v, FILTER_VALIDATE_EMAIL) ?: false; }
function wp_roles() {
    return (object) ['roles' => ['administrator' => ['name' => 'Administrator', 'capabilities' => ['manage_options' => true]],
        'shop_manager' => ['name' => 'Shop manager', 'capabilities' => ['manage_woocommerce' => true]]]];
}
class WP_User {}
// Options, with the registered rule run on every save as sanitize_option() runs it.
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function register_setting($group, $option, $with = []) { $GLOBALS['rules'][$option] = $with['sanitize_callback']; }
function update_option($k, $v, $autoload = null) {
    if (isset($GLOBALS['rules'][$k])) { $GLOBALS['cleaned'][] = $k; $v = $GLOBALS['rules'][$k]($v); }
    $GLOBALS['options'][$k] = $v; $GLOBALS['saved'][$k] = $v;
    return true;
}
function add_option($k, $v = '', $x = '', $a = null) { return update_option($k, $v); }
function delete_option($k) { unset($GLOBALS['options'][$k]); $GLOBALS['saved'][$k] = null; return true; }
function add_settings_error($setting, $code, $message, $type = 'error') {}
$GLOBALS['wpdb'] = new class {
    public $comments = 'wp_comments'; public $options = 'wp_options'; public $prefix = 'wp_';
    public function esc_like($t) { return $t; }
    public function prepare($q, ...$a) { return $q; }
    public function get_results($q, $o = null) { return str_contains($q, 'order_note') ? array_map(static fn ($n) => (object) $n, $GLOBALS['args']['notes']) : []; }
    public function get_var($q) { return null; }
    public function get_col($q) { return []; }
    public function query($q) { return 0; }
};
// Every way a request ends.
function done(array $with): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    if (error_get_last() !== null) { echo json_encode(error_get_last()), 'a warning'; exit(1); }
    echo json_encode($with + ['menu' => $GLOBALS['menu'], 'submenu' => $GLOBALS['submenu'], 'styles' => $GLOBALS['styles'], 'scripts' => $GLOBALS['scripts'] ?? [],
        'saved' => $GLOBALS['saved'] ?? [], 'cleaned' => $GLOBALS['cleaned'], 'logged' => $GLOBALS['logged'] ?? []]);
    exit(0);
}
function wp_die($m = '', $t = '', $a = []) { done(['status' => $a['response'] ?? 500, 'html' => '']); }
function wp_safe_redirect($to, $status = 302) { done(['status' => $status, 'to' => $to]); }
function check_admin_referer($action) { if (($_POST['_wpnonce'] ?? '') !== 'nonce-' . $action) { wp_die('', '', ['response' => 403]); } return 1; }
// The menu as wp-admin/includes/plugin.php keeps it, and get_plugin_page_hookname() names it.
function add_menu_page($page_title, $menu_title, $cap, $slug, $cb = '', $icon = '', $position = null) {
    $GLOBALS['menu'][] = [$menu_title, $cap, $slug, $page_title];
    $hook = 'toplevel_page_' . $slug;
    if ($cb && current_user_can($cap)) { add_action($hook, $cb); $GLOBALS['opens'][$slug] = $hook; }
    return $hook;
}
function add_submenu_page($parent, $page_title, $menu_title, $cap, $slug, $cb = '', $position = null) {
    if (! current_user_can($cap)) { return false; }
    $entry = [$menu_title, $cap, $slug, $page_title];
    $list = $GLOBALS['submenu'][$parent] ?? [];
    if ($position === null || $position >= count($list)) { $list[] = $entry; } else { array_splice($list, max(0, $position), 0, [$entry]); }
    $GLOBALS['submenu'][$parent] = $list;
    $hook = $parent === $slug ? 'toplevel_page_' . $slug : 'corex-framework_page_' . $slug;
    if ($cb) { $GLOBALS['hooks'][$hook] = [10 => [$cb]]; $GLOBALS['opens'][$slug] = $hook; }
    return $hook;
}
$run = static function (string $hook, ...$with): bool {
    $found = $GLOBALS['hooks'][$hook] ?? [];
    ksort($found);
    foreach ($found as $callbacks) { foreach ($callbacks as $cb) { $cb(...$with); } }
    return $found !== [];
};
use MizzeySite\Admin\StoreFrame;
use MizzeySite\Admin\StoreSection;
StoreFrame::register();
\MizzeySite\Security\LimitsScreen::register();
\MizzeySite\Security\TurnstileSettings::register();
\MizzeySite\Emails\Transport::register();
\MizzeySite\SecondRelease\ReleaseSwitch::register();
\MizzeySite\Security\SiteCredit::register();
if ($args['corex']) {
    add_action('admin_menu', static function () {
        $cap = $GLOBALS['args']['overview'];
        add_menu_page('COREX FRAMEWORK', 'COREX FRAMEWORK', $cap, 'corex-settings');
        add_submenu_page('corex-settings', 'Overview', 'Overview', $cap, 'corex-settings', '', 0);
        add_submenu_page('corex-settings', 'Add-ons', 'Add-ons', 'manage_options', 'corex-addons', '', 20);
    });
}
// CoreX's Guides is a plugin of its own: it adds its line whether or not the CoreX menu is there.
add_action('admin_menu', static function () { add_submenu_page('corex-settings', 'Guides', 'Guides', 'read', 'corex-guides', '', 60); });
if ($args['corex']) {
    add_action('admin_menu', static function () { add_submenu_page('corex-settings', 'Settings', 'Settings', $GLOBALS['args']['settings'], 'corex-settings-config', '', 40); });
}
// A line another plugin adds after CoreX's own.
add_action('admin_menu', static function () { add_submenu_page('corex-settings', 'Later', 'Later', 'read', 'later'); }, 71);
if ($args['ask'] === 'list') {
    $list = [];
    foreach (StoreSection::pages() as $page => $d) {
        $list[$page] = [$d['title'], $d['line'], []];
        foreach ($d['tabs'] as $key => $tab) { $list[$page][2][] = [$key, $tab['name'], $tab['cap'], $tab['old']]; }
    }
    done(['list' => $list]);
}
if ($args['ask'] === 'last') {
    $out = [];
    foreach ($args['ends'] as $end) {
        $asked = 0;
        $out[] = [\MizzeySite\Security\StaffActivityScreen::lastPage(static function (int $n) use ($end, &$asked): bool { ++$asked; return $n <= $end; }), $asked];
    }
    done(['last' => $out]);
}
if ($pagenow === 'admin-post.php') {
    $run('admin_init');
    $run('admin_post_' . ($_POST['action'] ?? ''));
    done(['status' => 200, 'html' => '']);
}
$run('admin_menu');
if ($args['rename']) {
    // wp-admin/includes/menu.php: a menu whose own page is refused takes the address of its first line, and its lines go with it.
    foreach ($menu as $id => $entry) {
        $first = $submenu[$entry[2]][0][2] ?? $entry[2];
        if ($first !== $entry[2]) { $submenu[$first] = $submenu[$entry[2]]; unset($submenu[$entry[2]]); $menu[$id][2] = $first; }
    }
}
$hook = $pagenow === 'admin.php' && is_string($_GET['page'] ?? '') ? ($GLOBALS['opens'][$_GET['page'] ?? ''] ?? null) : null;
if ($hook === null) { $run('admin_enqueue_scripts', 'index.php'); done(['status' => isset($_GET['page']) ? 403 : 200, 'html' => '']); }
$run('admin_init');
$run('load-' . $hook);
$run('admin_enqueue_scripts', $hook);
ob_start();
$run($hook);
done(['status' => 200, 'html' => ob_get_clean()]);
}
"""

# The rail's link as CoreX 0.47.0 prints it.
RAIL = '<a class="corex-admin__nav-item" href="%1$s"><span class="corex-admin__nav-icon"></span>%2$s</a>'


def ask(role: str = "administrator", *, tab: str | None = "limits", get: dict | None = None, corex: bool = True, **more) -> dict:
    """One request. By default the page opened at a tab; `script`, `method` and `post` make it another one."""
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on the path")
    query = {"page": PAGE} | ({"tab": tab} if tab else {}) if "script" not in more else {}
    args = {"caps": ROLES[role], "corex": corex, "frame": corex, "rail": RAIL, "ask": "", "script": "admin.php", "method": "GET",
            "post": {}, "options": {}, "notes": [], "ends": [], "log": None, "overview": OWNER, "settings": OWNER, "rename": False} | more | {"get": query | (get or {})}
    done = subprocess.run([php, "-r", HARNESS, str(SRC), json.dumps(args)], capture_output=True, text=True,
                          encoding="utf-8", timeout=60)
    try:
        return json.loads(done.stdout)
    except ValueError:
        raise AssertionError(done.stdout[-3000:] + done.stderr[-3000:]) from None


def post(action: str, fields: dict, role: str = "administrator", nonce: str | None = None, **more) -> dict:
    return ask(role, script="admin-post.php", method="POST",
               post={"action": action, "_wpnonce": f"nonce-{action}" if nonce is None else nonce, **fields}, **more)


def query(address: str) -> dict[str, str]:
    return {name: values[0] for name, values in parse_qs(urlsplit(address).query).items()}


class Page(HTMLParser):
    """The page's outline: every tag balanced, no id twice, the fields, the links and the text under each heading."""

    def __init__(self, html: str) -> None:
        super().__init__()
        self.tags: list[tuple[str, dict]] = []
        self.texts: dict[str, list[str]] = {}
        self.ids: dict[str, str] = {}
        self.stack: list[tuple[str, str]] = []
        self.feed(html)
        assert not self.stack, f"left open: {self.stack}"

    def handle_starttag(self, tag: str, attrs: list) -> None:
        given = dict(attrs)
        self.tags.append((tag, given))
        if given.get("id"):
            assert given["id"] not in self.ids, f"the id {given['id']} is printed twice"
            self.ids[given["id"]] = ""
        if tag not in ("hr", "br", "input", "img"):
            self.stack.append((tag, given.get("id") or ""))
            self.texts.setdefault(tag, []).append("")

    def handle_endtag(self, tag: str) -> None:
        assert self.stack and self.stack[-1][0] == tag, f"</{tag}> closes {self.stack[-1:]}"
        self.stack.pop()

    def handle_data(self, data: str) -> None:
        for tag, ident in self.stack:
            self.texts[tag][-1] += data
            if ident:
                self.ids[ident] += data

    def all(self, tag: str) -> list[dict]:
        return [attrs for name, attrs in self.tags if name == tag]

    def field(self, name: str) -> dict:
        found = [a for t, a in self.tags if t in ("input", "select") and a.get("name") == name]
        assert len(found) == 1, f"{name} is printed {len(found)} times"
        return found[0]


class TheList(unittest.TestCase):
    """AC-1, FR-001."""

    def test_ac1_the_page_has_its_title_its_line_and_its_five_tabs_in_order(self) -> None:
        self.assertEqual(ask(ask="list")["list"], {
            PAGE: [TITLE, "The limits, the log, email and what is released", [list(tab) for tab in TABS]]})

    def test_ac1_every_screen_of_ours_is_a_tab_or_is_named_as_not_moved(self) -> None:
        """A screen registered later, and neither listed nor named, fails here."""
        parents = {"options": "options-general.php", "users": "users.php", "management": "tools.php"}
        call = re.compile(r"\badd_(submenu|options|users|management|menu|theme|dashboard)_page\((.*)\);")
        found = {}
        for path in sorted(SRC.rglob("*.php")):
            if path.name == "StoreFrame.php":
                continue
            text = path.read_text(encoding="utf-8")
            self.assertEqual(len(re.findall(r"\badd_\w+_page\(", text)), len(call.findall(text)),
                             f"{path.name} adds a page this test cannot read")
            for kind, inner in call.findall(text):
                args = re.split(r",\s*(?![^(\[]*[)\]])", inner)
                if kind == "submenu":
                    parent = "admin.php" if args[0] == "'woocommerce'" else self.value(args[0], text)
                    args = args[1:]
                else:
                    self.assertIn(kind, parents, f"{path.name} adds a page under a menu this test does not know")
                    parent = parents[kind]
                found[f"{parent}{'&' if '?' in parent else '?'}page={self.value(args[3], text)}"] = self.value(args[2], text)
        sheet = {address: cap for address, cap in found.items() if address.startswith("edit.php?post_type=product&page=")}
        self.assertEqual(len(sheet), 1, "the stock sheet")
        self.assertEqual({a: c for a, c in found.items() if a not in sheet}, NOT_MOVED)
        self.assertEqual(set(NOT_MOVED) & {old for *_, old in TABS}, set())

    def value(self, given: str, text: str) -> str:
        """A literal, or the literal behind a class constant."""
        given = given.strip()
        if "::" in given:
            owner, name = given.rsplit("::", 1)
            if owner != "self":
                short = owner.rsplit("\\", 1)[-1]
                files = list(SRC.rglob(f"{short}.php"))
                self.assertEqual(len(files), 1, given)
                text = files[0].read_text(encoding="utf-8")
            match = re.search(rf"\bconst {name}\s*=\s*('[^']*')", text)
            self.assertIsNotNone(match, f"{given} is not a plain constant")
            given = match.group(1)
        self.assertRegex(given, r"^'[^']+'$")
        return given[1:-1]


class TheFrame(unittest.TestCase):
    """AC-1, FR-002, FR-003, FR-004."""

    def test_ac1_each_tab_opens_in_the_corex_frame_with_one_title(self) -> None:
        for key, name, _, _ in TABS:
            with self.subTest(tab=key):
                answer = ask(tab=key)
                self.assertEqual(answer["status"], 200)
                page = Page(answer["html"])
                self.assertEqual(page.texts["h1"], [TITLE])
                self.assertIn("The limits, the log, email and what is released", answer["html"])
                links = [a for a in page.all("a") if "corex-admin__tab" in a.get("class", "")]
                self.assertEqual([query(a["href"])["tab"] for a in links], [tab[0] for tab in TABS])
                self.assertEqual([query(a["href"])["tab"] for a in links if "is-active" in a["class"]], [key])
                self.assertIn(name, answer["html"])
                self.assertEqual(answer["html"].count('class="wrap'), 1, "the tab brings no frame of its own")
                self.assertTrue(page.texts["h2"])

    def test_ac1_no_tab_or_an_unknown_one_opens_the_first(self) -> None:
        for tab in (None, "nothing"):
            with self.subTest(tab=tab):
                self.assertIn("Save the limits", ask(tab=tab)["html"])

    def test_fr004_our_line_is_the_one_current_line_of_the_side_list(self) -> None:
        marked = [a for a in Page(ask()["html"]).all("a") if a.get("aria-current") == "page"]
        self.assertEqual([(a["class"], a["href"]) for a in marked], [("corex-admin__nav-item is-active", f"{ADMIN}admin.php?page={PAGE}")])

    def test_fr004_a_side_list_of_another_shape_is_left_as_it_is(self) -> None:
        answer = ask(rail='<a class="other" href="%1$s">%2$s</a>')
        self.assertEqual(answer["status"], 200)
        self.assertNotIn("aria-current", answer["html"])

    def test_the_sheet_is_loaded_on_our_page_only(self) -> None:
        self.assertEqual(ask()["styles"], ["https://store.test/plugins/mizzey-site/assets/admin-store-section.css"])
        self.assertEqual(ask()["scripts"], [["https://store.test/plugins/mizzey-site/assets/admin-store-section.js", True]])
        elsewhere = ask(script="index.php")
        self.assertEqual((elsewhere["styles"], elsewhere["scripts"]), ([], []))

    def test_every_table_scrolls_in_a_frame_the_keyboard_reaches(self) -> None:
        for key in ("limits", "activity"):
            with self.subTest(tab=key):
                html = ask(tab=key)["html"]
                self.assertGreater(html.count("<table"), 0)
                self.assertEqual(html.count("<table"), len(re.findall(r'<div class="mizzey-settings__table" role="region" tabindex="0" aria-label="[^"]+">\s*<table', html)))

    def test_every_field_has_a_name_a_reader_can_say(self) -> None:
        for key, *_ in TABS:
            page = Page(ask(tab=key)["html"])
            labels = {a["for"] for a in page.all("label") if "for" in a}
            for tag in ("input", "select"):
                for field in page.all(tag):
                    if field.get("type") in ("hidden", "checkbox"):
                        continue
                    with self.subTest(tab=key, field=field["name"]):
                        self.assertTrue(field.get("aria-label") or field.get("id") in labels)
                        for ident in field.get("aria-describedby", "").split():
                            self.assertIn(ident, page.ids)


class TheMenu(unittest.TestCase):
    """AC-5, AC-6, FR-008, FR-009."""

    def test_ac5_only_the_owner_has_the_page_and_the_others_are_refused(self) -> None:
        for role in ("shop_manager", "marketing", "customer"):
            for corex in (True, False):
                for tab in (None, *(t[0] for t in TABS)):
                    with self.subTest(role=role, corex=corex, tab=tab):
                        answer = ask(role, tab=tab, corex=corex)
                        self.assertEqual(answer["status"], 403)
                        self.assertNotIn(PAGE, json.dumps([answer["menu"], answer["submenu"]]))

    def test_ac1_the_page_stands_right_after_corex_settings(self) -> None:
        lines = [e[2] for e in ask()["submenu"]["corex-settings"]]
        self.assertEqual(lines, ["corex-settings", "corex-addons", "corex-guides", "corex-settings-config", PAGE, "later"])

    def test_ac1_without_the_settings_line_it_stands_after_the_overview(self) -> None:
        lines = [e[2] for e in ask(settings="nobody")["submenu"]["corex-settings"]]
        self.assertEqual(lines, ["corex-settings", PAGE, "corex-addons", "corex-guides", "later"])

    def test_fr008_a_person_without_the_corex_overview_opens_the_page_in_the_same_frame(self) -> None:
        """Their menu opens at our page. The address stays under CoreX's menu, and the side list marks it."""
        answer = ask(overview="nobody")
        self.assertEqual(answer["status"], 200)
        self.assertEqual([e[2] for e in answer["submenu"]["corex-settings"]], [PAGE, "corex-addons", "corex-guides", "corex-settings-config", "later"])
        marked = [a["href"] for a in Page(answer["html"]).all("a") if a.get("class") == "corex-admin__nav-item is-active"]
        self.assertEqual(marked, [f"{ADMIN}admin.php?page={PAGE}"])

    def test_fr009_the_frame_is_the_one_the_menu_was_made_for(self) -> None:
        """WordPress renames a menu whose own page is refused. In 7.1.4 and 7.2 it does so before `admin_menu`, so before
        CoreX's menu is there; were the menu renamed after ours is made, the page would still be CoreX's."""
        answer = ask(overview="nobody", rename=True)
        self.assertEqual([e[2] for e in answer["menu"]], [PAGE])
        self.assertIn('class="wrap corex-admin"', answer["html"])
        self.assertNotIn("nav-tab-wrapper", answer["html"])

    def test_ac6_without_the_corex_menu_the_page_stands_under_mizzey_store(self) -> None:
        answer = ask(corex=False)
        self.assertEqual([(e[0], e[2]) for e in answer["menu"]], [("Mizzey store", PAGE)])
        self.assertEqual([(e[0], e[2]) for e in answer["submenu"][PAGE]], [(TITLE, PAGE)])
        self.assertEqual(answer["styles"], ["https://store.test/plugins/mizzey-site/assets/admin-store-section.css"])

    def test_ac6_each_tab_opens_in_wordpress_own_frame_with_the_same_content(self) -> None:
        content = re.compile(r'<div class="mizzey-settings">.*</div>(?=</div>$)', re.S)
        for key, name, *_ in TABS:
            with self.subTest(tab=key):
                html = ask(tab=key, corex=False)["html"]
                page = Page(html)
                self.assertEqual(page.texts["h1"], [TITLE])
                tabs = [a for a in page.all("a") if "nav-tab" in a.get("class", "")]
                self.assertEqual([a["href"] for a in tabs], [f"{ADMIN}admin.php?page={PAGE}&tab={t[0]}" for t in TABS])
                self.assertEqual([query(a["href"])["tab"] for a in tabs if a.get("aria-current") == "page"], [key])
                self.assertEqual(content.search(html).group(), content.search(ask(tab=key)["html"]).group())

    def test_ac6_a_corex_menu_without_its_frame_is_not_used(self) -> None:
        answer = ask(frame=False)
        self.assertEqual(answer["status"], 200)
        self.assertIn("nav-tab-wrapper", answer["html"])


class OldAddresses(unittest.TestCase):
    """AC-4, FR-007."""

    def old(self, address: str, role: str = "administrator", extra: dict | None = None, **more) -> dict:
        parts = urlsplit(address)
        return ask(role, script=parts.path, get=query(address) | (extra or {}), **more)

    def test_ac4_each_old_address_goes_to_its_tab_with_its_query(self) -> None:
        for key, _, _, address in TABS:
            for corex in (True, False):
                with self.subTest(tab=key, corex=corex):
                    answer = self.old(address, extra={"s": "a b&c=d", "paged": "3", "list": ["x", "y"]}, corex=corex)
                    self.assertEqual(answer["status"], 302)
                    self.assertTrue(answer["to"].startswith(f"{ADMIN}admin.php?page={PAGE}&tab={key}&"), answer["to"])
                    self.assertEqual(query(answer["to"]), {"page": PAGE, "tab": key, "s": "a b&c=d", "paged": "3", "list[0]": "x", "list[1]": "y"})

    def test_ac4_an_old_page_asked_for_at_admin_php_is_sent_on_too(self) -> None:
        for key, _, _, address in TABS:
            other = "admin.php?" + address.split("?")[1]
            with self.subTest(tab=key):
                answer = self.old(other, extra={"s": "a"})
                self.assertEqual((answer["status"], query(answer["to"])), (302, {"page": PAGE, "tab": key, "s": "a"}))
                for role in ("shop_manager", "marketing", "customer"):
                    refused = self.old(other, role)
                    self.assertEqual(refused["status"], 403)
                    self.assertNotIn("to", refused)

    def test_ac4_nothing_carried_changes_the_page_the_tab_or_the_site(self) -> None:
        answer = self.old(TABS[1][3], extra={"tab": "credit", "redirect_to": "https://elsewhere.test/", "x": "\r\nLocation: https://elsewhere.test"})
        self.assertEqual(query(answer["to"])["tab"], "activity")
        self.assertEqual(urlsplit(answer["to"]).netloc, "store.test")
        self.assertNotRegex(answer["to"], r"[\r\n]")

    def test_ac4_ac5_nobody_else_is_sent_on(self) -> None:
        for role in ("shop_manager", "marketing", "customer"):
            for key, _, _, address in TABS:
                with self.subTest(role=role, tab=key):
                    answer = self.old(address, role)
                    self.assertEqual(answer["status"], 403)
                    self.assertNotIn("to", answer)

    def test_ac4_only_a_page_asked_for_at_its_own_old_place_is_sent_on(self) -> None:
        self.assertNotIn("to", self.old(TABS[0][3], method="POST"))
        self.assertNotIn("to", self.old("users.php?page=mizzey-limits"))
        self.assertNotIn("to", ask(script="admin.php", get={"page": ["mizzey-limits"]}))
        self.assertNotIn("to", ask(script="index.php"))

    def test_ac4_no_address_of_ours_is_an_old_one(self) -> None:
        gone = [address.split("?")[1] for *_, address in TABS]
        text = INVENTORY.read_text(encoding="utf-8")
        for part in gone:
            self.assertNotIn(part, text)
        for path in SRC.rglob("*.php"):
            if path.name != "StoreSection.php":
                for part in gone:
                    self.assertNotIn(part, path.read_text(encoding="utf-8"), path.name)


RELEASE = "mizzey_second_release_save"
CREDIT = "mizzey_site_credit_save"
constant = lambda file, name: re.search(rf"const {name}\s*=\s*'([^']+)'", (SRC / file).read_text(encoding="utf-8")).group(1)  # noqa: E731


class Saving(unittest.TestCase):
    """AC-2, AC-5, FR-003, FR-005, FR-013, U-6."""

    def setUp(self) -> None:
        self.release = constant("SecondRelease/ReleaseSwitch.php", "OPTION")
        self.credit = constant("Security/SiteCredit.php", "OPTION")
        self.limits = constant("Security/LimitsScreen.php", "ACTION")
        self.keys = constant("Security/TurnstileSettings.php", "ACTION")

    def back(self, answer: dict, tab: str, place: str, **rest: str) -> None:
        self.assertEqual(answer["status"], 302)
        self.assertEqual(query(answer["to"]), {"page": PAGE, "tab": tab, **rest})
        self.assertEqual(urlsplit(answer["to"]).fragment, place)

    def test_ac2_the_second_release_is_cleaned_and_kept_under_its_old_name(self) -> None:
        for given, kept in (({self.release: "yes"}, "yes"), ({}, None), ({self.release: "<b>1"}, None), ({self.release: ["yes"]}, None)):
            with self.subTest(given=given):
                answer = post(RELEASE, given)
                self.back(answer, "release", "mizzey-answer-release", saved="1")
                self.assertEqual(answer["cleaned"], [self.release])
                value = answer["saved"][self.release]
                self.assertEqual(value, kept) if kept else self.assertNotEqual(value, "yes")
                self.assertIsInstance(value, str)

    def test_ac2_the_site_credit_is_cleaned_and_a_refused_link_is_named(self) -> None:
        answer = post(CREDIT, {self.credit: {"on": "yes", "text": " Designed <b>by</b> Example ", "link": "https://example.com", "more": "x"}})
        self.back(answer, "credit", "mizzey-answer-credit", saved="1")
        self.assertEqual(answer["cleaned"], [self.credit])
        self.assertEqual(answer["saved"], {self.credit: {"on": "yes", "text": "Designed by Example", "link": "https://example.com"}})
        refused = post(CREDIT, {self.credit: {"on": "yes", "text": "Line", "link": "javascript:alert(1)"}})
        self.back(refused, "credit", "mizzey-site-credit-link", saved="1", refused="link")
        self.assertEqual(refused["saved"], {self.credit: {"on": "yes", "text": "Line", "link": ""}})
        page = Page(ask(tab="credit", get={"saved": "1", "refused": "link"})["html"])
        field = page.field(f"{self.credit}[link]")
        self.assertEqual(field["aria-invalid"], "true")
        self.assertIn("The web address was not kept.", page.ids[field["aria-describedby"].split()[0]])

    def test_ac5_a_save_without_the_right_or_the_nonce_keeps_nothing(self) -> None:
        test = constant("Emails/Transport.php", "ACTION")
        for action in (RELEASE, CREDIT, self.limits, self.keys, test):
            for role in ("shop_manager", "marketing", "customer"):
                with self.subTest(action=action, role=role):
                    answer = post(action, {self.release: "yes"}, role)
                    self.assertEqual((answer["status"], answer["saved"]), (403, []))
            with self.subTest(action=action, nonce="wrong"):
                answer = post(action, {self.release: "yes"}, nonce="nonce-other")
                self.assertEqual((answer["status"], answer["saved"]), (403, []))

    def test_ac2_a_value_kept_before_is_shown(self) -> None:
        page = Page(ask(tab="credit", options={self.credit: {"on": "yes", "text": "Kept line", "link": ""}})["html"])
        self.assertEqual(page.field(f"{self.credit}[text]")["value"], "Kept line")
        self.assertIn("checked", page.field(f"{self.credit}[on]"))
        self.assertIn("checked", Page(ask(tab="release", options={self.release: "yes"})["html"]).field(self.release))
        self.assertNotIn("checked", Page(ask(tab="release")["html"]).field(self.release))

    def rows(self) -> list[str]:
        return [m for m in re.findall(r'name="limits\[(\w+)\]\[number\]"', ask()["html"])]

    def test_ac2_the_limits_are_kept_from_the_form_as_it_is_printed(self) -> None:
        name = self.rows()[0]
        answer = post(self.limits, {"limits": {name: {"number": "7", "window": "2", "unit": "minutes"}}})
        self.back(answer, "limits", "mizzey-answer-limits", saved="1")
        self.assertIn({"number": 7, "window": 120}, [v.get(name) for v in answer["saved"].values() if isinstance(v, dict)])

    def test_u6_a_refused_limit_is_marked_in_its_row_and_nothing_is_kept(self) -> None:
        first, second = self.rows()[:2]
        answer = post(self.limits, {"limits": {first: {"number": "5", "window": "x", "unit": "minutes"},
                                               second: {"number": "0", "window": "3", "unit": "minutes"}}})
        self.assertEqual(answer["saved"], [])
        self.back(answer, "limits", f"mizzey-limit-{first}-window", invalid="1", refused=f"{first}.window,{second}.number")
        html = ask(get={"invalid": "1", "refused": f"{first}.window,{second}.number,<i>.number"})["html"]
        page = Page(html)
        wrong = [a for a in page.all("input") if a.get("aria-invalid") == "true"]
        self.assertEqual([a["name"] for a in wrong], [f"limits[{first}][window]", f"limits[{second}][number]"])
        for field in wrong:
            self.assertRegex(page.ids[field["aria-describedby"]], r"Write a whole number from 1 to \d+")
        self.assertIn("Nothing was saved.", page.ids["mizzey-answer-limits"])

    def test_ac8_each_cell_of_a_limit_says_its_column_where_the_heading_is_not_shown(self) -> None:
        html = ask()["html"]
        table = html[html.index('<table class="widefat striped mizzey-settings__limits">'):]
        heads = re.findall(r'<th scope="col">([^<]+)</th>', table[:table.index("</thead>")])
        for row in re.findall(r"<tr><td>.*?</tr>", table[:table.index("</table>")], re.S):
            self.assertEqual(re.findall(r'<td data-label="([^"]+)">', row), heads[1:])

    def test_the_keys_save_answers_at_their_own_button_and_never_prints_a_secret(self) -> None:
        self.back(post(self.keys, {"turnstile": {"site": "a", "secret": "b"}}), "limits", "mizzey-answer-keys", saved="keys")
        page = Page(ask(get={"saved": "keys"})["html"])
        self.assertEqual((page.ids["mizzey-answer-keys"], page.ids["mizzey-answer-limits"]), ("Saved.", ""))
        option = constant("Security/TurnstileSettings.php", "OPTION")
        saved = post(self.keys, {"turnstile": {"site": "a", "secret": "b"}})["saved"][option]
        filled = {name: f"kept-{name}" for name in saved} | {"secret": "HIDDENVALUE"}
        self.assertNotIn("HIDDENVALUE", ask(options={option: filled})["html"])

    def test_each_answer_is_a_status_beside_the_button(self) -> None:
        for tab, given, place, words in (("limits", {"saved": "1"}, "limits", "Saved."), ("release", {"saved": "1"}, "release", "Saved."),
                                         ("credit", {"saved": "1"}, "credit", "Saved."),
                                         ("email", {"mizzey_test": "sent"}, "email", "The test message was handed to the relay. Check the inbox."),
                                         ("email", {"mizzey_test": "failed"}, "email", "The test message was not sent. The reason is in WooCommerce, Status, Logs (mizzey-email).")):
            with self.subTest(tab=tab, given=given):
                html = ask(tab=tab, get=given)["html"]
                self.assertEqual(Page(html).ids[f"mizzey-answer-{place}"], words)
                self.assertRegex(html, rf'</button><span class="mizzey-settings__answer[^"]*" id="mizzey-answer-{place}" role="status">')
                self.assertEqual(Page(ask(tab=tab)["html"]).ids[f"mizzey-answer-{place}"], "")

    def test_fr005_the_two_settings_stay_registered(self) -> None:
        for file, group in (("SecondRelease/ReleaseSwitch.php", "mizzey-second-release"), ("Security/SiteCredit.php", "mizzey-site-credit")):
            text = (SRC / file).read_text(encoding="utf-8")
            self.assertIn("register_setting(self::PAGE, self::OPTION", text)
            self.assertEqual(constant(file, "PAGE"), group)
            self.assertNotIn("options.php", text)


class TheLog(unittest.TestCase):
    """U-8, U-10."""

    # 51 entries, one more than a page holds. The first is written by someone who typed markup into the sign-in form.
    TYPED = "<script>alert(1)</script>"
    ENTRIES = [{"kind": "mizzey.unknown<i>", "actorLabel": "<b>actor</b>", "targetLabel": TYPED, "outcome": "denied",
                "at": "2026-12-05 14:30:00 UTC", "context": {"address": "<u>1.2.3.4</u>", "reason": "<em>why</em>", "locked_until": "<s>then</s>"}}]
    ENTRIES += [{"kind": "mizzey.signin.failed", "actorLabel": "", "targetLabel": f"person-{n}", "outcome": "success",
                 "at": "2026-12-04 09:05:00 UTC", "context": {}} for n in range(2, 52)]

    def rows(self, answer: dict) -> list[list[str]]:
        self.assertEqual(answer["status"], 200)
        body = re.search(r"<tbody>(.*?)</tbody>", answer["html"], re.S).group(1)
        return [re.findall(r"<td[^>]*>(.*?)</td>", row, re.S) for row in body.split("</tr>")[:-1]]

    def test_ac1_an_entry_is_printed_in_words_with_the_sites_date_and_every_outside_text_escaped(self) -> None:
        rows = self.rows(ask(tab="activity", log=self.ENTRIES))
        self.assertEqual(rows[0], ["5 December 2026 14:30", "mizzey.unknown&lt;i&gt;", "&lt;b&gt;actor&lt;/b&gt;",
                                   "&lt;script&gt;alert(1)&lt;/script&gt;", "Refused", "&lt;u&gt;1.2.3.4&lt;/u&gt;",
                                   "&lt;em&gt;why&lt;/em&gt;, until &lt;s&gt;then&lt;/s&gt;"])
        self.assertEqual((rows[1][1], rows[1][3], rows[1][4]), ("Failed sign-in", "person-2", "Succeeded"))

    def test_ac1_the_filter_says_the_words_the_entries_say(self) -> None:
        html = ask(tab="activity", log=self.ENTRIES, get={"outcome": "denied"})
        self.assertEqual([row[4] for row in self.rows(html)], ["Refused"])
        chosen = re.search(r'<select id="mizzey-log-outcome".*?</select>', html["html"]).group()
        self.assertEqual(re.findall(r">([^<]+)</option>", chosen), ["Any", "Succeeded", "Failed", "Refused"])
        self.assertIn('<option value="denied" selected="selected">Refused</option>', chosen)

    def test_u10_the_pages_say_where_they_are_and_a_page_past_the_end_is_the_last(self) -> None:
        first = ask(tab="activity", log=self.ENTRIES)
        self.assertEqual(len(self.rows(first)), 50)
        self.assertIn("<span>Page 1 of 2</span>", first["html"])
        self.assertEqual((first["html"].count(">Older<"), first["html"].count(">Newer<")), (1, 0))
        for asked in ("2", "9"):
            with self.subTest(paged=asked):
                last = ask(tab="activity", log=self.ENTRIES, get={"paged": asked})
                self.assertEqual([row[3] for row in self.rows(last)], ["person-51"])
                self.assertIn("<span>Page 2 of 2</span>", last["html"])
                self.assertIn("paged=1", re.search(r'href="([^"]*)">Newer<', last["html"]).group(1))
                self.assertNotIn(">Older<", last["html"])
        self.assertNotIn("Page 1 of 1", ask(tab="activity", log=self.ENTRIES[:50])["html"])

    def test_a_log_that_cannot_be_read_is_said_and_the_page_still_opens(self) -> None:
        answer = ask(tab="activity", log="broken")
        self.assertEqual(answer["status"], 200)
        page = Page(answer["html"])
        self.assertIn("The log cannot be read.", " ".join(page.texts["p"]))
        self.assertNotIn("No entries match.", answer["html"])
        self.assertIn("Order notes", page.texts["h2"])
        self.assertEqual(answer["logged"], [["staff log: cannot be read: no such service", "mizzey-staff-log"]])

    def test_u10_the_last_page_is_found_without_a_count(self) -> None:
        ends = [0, 1, 2, 3, 7, 8, 9, 100, 2000]
        got = ask(ask="last", ends=ends)["last"]
        self.assertEqual([last for last, _ in got], [max(1, end) for end in ends])
        self.assertLessEqual(max(asked for _, asked in got), 22)

    def test_u8_an_order_note_has_the_date_as_the_site_writes_it(self) -> None:
        note = {"comment_ID": "1", "comment_post_ID": "9", "comment_date": "2026-12-05 14:30:00", "comment_author": "Staff", "comment_content": "left <b>there</b>"}
        html = ask(tab="activity", get={"notes": "left"}, notes=[note])["html"]
        self.assertIn("<td>5 December 2026 14:30</td>", html)
        self.assertIn("<td>left there</td>", html)

    def test_the_filters_ask_for_the_same_tab_and_keep_what_was_asked(self) -> None:
        page = Page(ask(tab="activity", get={"account": "a", "outcome": "denied", "from": "2026-02-30"})["html"])
        forms = page.all("form")
        self.assertEqual([(f["method"], f["action"]) for f in forms], [("get", f"{ADMIN}admin.php")] * 2)
        self.assertEqual([a["value"] for a in page.all("input") if a["name"] in ("page", "tab")], [PAGE, "activity"] * 2)
        self.assertEqual(page.field("from")["value"], "")
        self.assertIn("No account has that username or email.", " ".join(page.texts["p"]))

    def test_the_log_offers_nothing_that_changes_an_entry(self) -> None:
        self.assertNotRegex(ask(tab="activity")["html"], r'(?i)<(a|button|input|form)[^>]*(delete|remove|trash|clear|method="post")')


class TheSheet(unittest.TestCase):
    """The phone width, touch and reading direction the pages promise."""

    def setUp(self) -> None:
        self.css = re.sub(r"/\*.*?\*/", "", SHEET.read_text(encoding="utf-8"), flags=re.S)

    def test_the_sheet_uses_logical_properties_only(self) -> None:
        self.assertNotRegex(self.css, r"(?m)^\s*[\w-]*\b(left|right|top|bottom|width|height)\s*:")
        self.assertNotRegex(self.css, r"\b(left|right)\b")

    def test_the_sheet_leaves_the_keyboards_ring_and_the_mouses_hover_to_the_frame(self) -> None:
        self.assertNotRegex(self.css, r"outline|box-shadow: (?!none;)")
        self.assertNotRegex(re.sub(r":focus:not\(:focus-visible(, :hover)?\)|:not\((\.is-active, )?:focus-visible\)", "", self.css), r":focus")
        mouse, finger = self.css.split("@media (hover: none)")
        self.assertNotIn(":hover", mouse.replace(":focus:not(:focus-visible, :hover)", ""))
        self.assertIn(":hover:not(:focus-visible)", finger)

    def test_a_pressed_line_or_tab_is_left_as_it_was_on_our_pages_only(self) -> None:
        rules = re.findall(r"([^{}]*(?::focus|:hover)[^{}]*)\{", self.css)
        self.assertEqual(len(rules), 4)
        self.assertRegex(self.css, r":focus:not\(:focus-visible\) \{\s*box-shadow: none;")
        for rule in rules:
            self.assertTrue(rule.strip().startswith(".corex-admin.corex-admin--mizzey "), rule)

    def test_a_field_is_never_brought_under_the_toolbar_or_the_save_row(self) -> None:
        """The document scrolls: its padding is the toolbar's height, and the row's as the script measures it."""
        self.assertRegex(self.css, r"html:has\(\.mizzey-settings__form\) \{\s*scroll-padding-block: calc\(var\(--wp-admin--admin-bar--height, 32px\) \+ \d+px\) "
                                   r"calc\(var\(--mizzey-save-row, \d+px\) \+ \d+px\);")
        script = SHEET.with_suffix(".js").read_text(encoding="utf-8")
        self.assertIn("'--mizzey-save-row'", script)
        self.assertRegex(script, r"'focusin'[\s\S]*:focus-visible[\s\S]*scrollIntoView\(\{ block: 'nearest' \}\)")

    def test_every_colour_is_the_frames_first(self) -> None:
        self.assertEqual(re.sub(r"var\(--corex-admin-[\w-]+, #[0-9a-f]{3,6}\)", "", self.css).count("#"), 0)

    def test_a_press_target_is_44_px_at_phone_width(self) -> None:
        self.assertRegex(self.css, r"@media \(max-width: 782px\)[\s\S]*\.button, \.mizzey-settings__tick, select, input[\s\S]*min-block-size: 44px")


if __name__ == "__main__":
    unittest.main()
