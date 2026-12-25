"""One place for the store's own settings (specs/092, slice 1; ADM-159, ROLE-09).

`MizzeySite\\Admin\\StoreSection` is the one list of the settings screens built for this store, and
`MizzeySite\\Admin\\StoreSectionScreen` is the page that prints it, under the CoreX menu or, without that menu, as a
top entry of its own. The harness stubs the WordPress functions the two call, keeps the admin menu the way WordPress
does (`add_submenu_page()` with its position), and asks for the page as each kind of staff.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from html.parser import HTMLParser
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
SRC = SITE / "src"
SHEET = SITE / "assets" / "admin-store-section.css"

MANAGER = "manage_woocommerce"
OWNER = "manage_options"
TRACKING = "mizzey_manage_tracking"
EDITOR = "edit_pages"
# What each role holds, as WooCommerce and MarketingRole give it.
ROLES = {"administrator": [MANAGER, OWNER, TRACKING, EDITOR, "read"], "shop_manager": [MANAGER, TRACKING, EDITOR, "read"],
         "marketing": [TRACKING, EDITOR, "read"], "customer": ["read"]}

TAB = "admin.php?page=wc-settings&tab="
SHOP, ORDERS, STOCK = "Shop front", "Orders, delivery and payment", "Stock"
MARKETING, OWNERS = "Customers and marketing", "Owner only"
# "The layout" of the spec: group, name, line, address, capability, moved or linked.
LAYOUT = [
    (SHOP, "Store words", "The store's own sentences, in English and Arabic", "admin.php?page=mizzey-store-words", MANAGER, "moved"),
    (SHOP, "Popular now", "The products an empty cart suggests", "admin.php?page=mizzey-popular-now", MANAGER, "moved"),
    (SHOP, "Search synonyms", "Words and spellings that find the same products", "admin.php?page=mizzey-search-synonyms", MANAGER, "moved"),
    (SHOP, "Languages check", "What one language has and the other is missing", "admin.php?page=mizzey-languages-check", MANAGER, "moved"),
    (SHOP, "Product page", "Returns, authenticity and delivery lines, and delivery dates", TAB + "products&section=mizzey_product_page", MANAGER, "linked"),
    (SHOP, "Shop pages", "The default product order and how Quick look opens", TAB + "products", MANAGER, "linked"),
    (SHOP, "Store contact", "The WhatsApp number and greeting", TAB + "general", MANAGER, "linked"),
    (SHOP, "Promotional banners", "The banners, their dates and their places", "edit.php?post_type=mizzey_promo", EDITOR, "linked"),
    (ORDERS, "Carrier statuses", "Which order status each carrier status means", TAB + "shipping&section=mizzey_carrier_statuses", MANAGER, "linked"),
    (ORDERS, "Address list", "The places a customer can choose for delivery", TAB + "shipping&section=mizzey_address_list", MANAGER, "linked"),
    (ORDERS, "Invoices", "The legal name, numbers and note printed on an invoice", TAB + "general", MANAGER, "linked"),
    (ORDERS, "Card payments", "Card payment on or off, and whether it is connected", TAB + "checkout&section=mizzey_paytabs", MANAGER, "linked"),
    (ORDERS, "Cart and promotions", "How long a guest's cart is kept, and whether promotions combine", TAB + "general", MANAGER, "linked"),
    (STOCK, "Stock source and ERP", "Where stock figures come from, and the exchange with the ERP", TAB + "products&section=inventory", MANAGER, "linked"),
    (MARKETING, "Sign-ups", "The email sign-up list, to read and search", "admin.php?page=mizzey-signups", MANAGER, "moved"),
    (MARKETING, "Marketing tags", "The Tag Manager container and the product feeds", "options-general.php?page=mizzey-marketing-tags", TRACKING, "moved"),
    (MARKETING, "Search engines", "Redirects, missing pages, sitemap and verification codes", "options-general.php?page=mizzey-search-engines", MANAGER, "moved"),
    (MARKETING, "Google sign-in", "The keys for \"Continue with Google\"", TAB + "general", MANAGER, "linked"),
    (OWNERS, "Limits and bot check", "How many requests each limit allows, and the bot check keys", "admin.php?page=mizzey-limits", OWNER, "moved"),
    (OWNERS, "Activity log", "What staff changed, and when", "users.php?page=mizzey-activity-log", OWNER, "moved"),
    (OWNERS, "Email delivery", "How email is sent, and a test message", "options-general.php?page=mizzey-email-delivery", OWNER, "moved"),
    (OWNERS, "Second release", "Turns on the second release's customer features", "options-general.php?page=mizzey-second-release", OWNER, "moved"),
    (OWNERS, "Site credit", "The credit line in the browser console and /humans.txt", "options-general.php?page=mizzey-site-credit", OWNER, "moved"),
]

HARNESS = r"""
define('ABSPATH', __DIR__);
$args = json_decode($argv[2], true);
$GLOBALS['args'] = $args; $GLOBALS['hooks'] = []; $GLOBALS['styles'] = [];
$menu = []; $submenu = [];
spl_autoload_register(static function ($class) use ($argv) {
    $file = $argv[1] . '/' . str_replace(['MizzeySite\\', '\\'], ['', '/'], $class) . '.php';
    if (is_file($file)) { require $file; }
});
if ($args['woocommerce']) { eval('class WooCommerce {}'); }
function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][$p][] = $cb; return true; }
function add_filter($h, $cb, $p = 10, $n = 1) { return add_action($h, $cb, $p, $n); }
function __($t, $d = null) { if ($d !== 'mizzey-site') { throw new Exception('wrong text domain: ' . $t); } return $t; }
function esc_html__($t, $d = null) { return esc_html(__($t, $d)); }
function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_url($t) { return str_replace('&', '&#038;', (string) $t); }
function admin_url($p = '') { return 'https://store.test/wp-admin/' . $p; }
function plugins_url($p, $f) { return 'https://store.test/plugins/' . basename(dirname($f)) . '/' . $p; }
function current_user_can($cap) { return in_array($cap, $GLOBALS['args']['caps'], true); }
function wp_enqueue_style($handle, $src, $deps = [], $ver = false) { $GLOBALS['styles'][] = $src; }
// The menu as wp-admin/includes/plugin.php keeps it.
function add_menu_page($page_title, $menu_title, $cap, $slug, $cb = '', $icon = '', $position = null) {
    $GLOBALS['menu'][] = [$menu_title, $cap, $slug, $page_title];
    return 'toplevel_page_' . $slug;
}
function add_submenu_page($parent, $page_title, $menu_title, $cap, $slug, $cb = '', $position = null) {
    if (! current_user_can($cap)) { return false; }
    $entry = [$menu_title, $cap, $slug, $page_title];
    $list = $GLOBALS['submenu'][$parent] ?? [];
    if ($position === null || $position >= count($list)) { $list[] = $entry; } else { array_splice($list, max(0, $position), 0, [$entry]); }
    $GLOBALS['submenu'][$parent] = $list;
    return 'corex-framework_page_' . $slug;
}
use MizzeySite\Admin\StoreSection;
use MizzeySite\Admin\StoreSectionScreen;
StoreSectionScreen::register();
if ($args['corex']) {
    add_action('admin_menu', static function () {
        add_menu_page('COREX FRAMEWORK', 'COREX FRAMEWORK', 'manage_options', 'corex-settings');
        add_submenu_page('corex-settings', 'Overview', 'Overview', 'manage_options', 'corex-settings', '', 0);
        add_submenu_page('corex-settings', 'Add-ons', 'Add-ons', 'manage_options', 'corex-addons', '', 20);
    });
}
// CoreX's Guides is a plugin of its own: it adds its line whether or not the CoreX menu is there.
add_action('admin_menu', static function () { add_submenu_page('corex-settings', 'Guides', 'Guides', 'read', 'corex-guides', '', 60); });
$run = static function (string $hook, ...$with) {
    $found = $GLOBALS['hooks'][$hook] ?? [];
    ksort($found);
    foreach ($found as $callbacks) { foreach ($callbacks as $cb) { $cb(...$with); } }
};
$run('admin_menu');
foreach ($args['screens'] as $screen) { $run('admin_enqueue_scripts', $screen); }
ob_start();
StoreSectionScreen::render();
$page = ob_get_clean();
$cards = [];
foreach (StoreSection::cards() as $card) {
    $cards[] = [StoreSection::groups()[$card['group']], $card['name'], $card['line'], $card['address'], $card['cap'], $card['kind']];
}
echo json_encode(['menu' => $menu, 'submenu' => $submenu, 'styles' => $GLOBALS['styles'], 'page' => $page, 'cards' => $cards]);
"""


def ask(role: str = "administrator", *, caps: list[str] | None = None, corex: bool = True, woocommerce: bool = True,
        screens: tuple[str, ...] = ()) -> dict:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on the path")
    args = {"caps": ROLES[role] if caps is None else caps, "corex": corex, "woocommerce": woocommerce, "screens": list(screens)}
    done = subprocess.run([php, "-r", HARNESS, str(SRC), json.dumps(args)], capture_output=True, text=True,
                          encoding="utf-8", timeout=60)
    if done.returncode != 0:
        raise AssertionError(done.stdout + done.stderr)
    return json.loads(done.stdout)


class Page(HTMLParser):
    """The page's outline: its headings and lists in order, its links, and the text of every element with an id."""

    def __init__(self, html: str) -> None:
        super().__init__()
        self.tags: list[str] = []
        self.links: list[dict] = []
        self.headings: list[tuple[str, str]] = []
        self.ids: dict[str, str] = {}
        self.stack: list[tuple[str, str]] = []
        self.feed(html)

    def handle_starttag(self, tag: str, attrs: list) -> None:
        given = dict(attrs)
        self.tags.append(tag)
        if tag == "a":
            self.links.append({**given, "text": ""})
        if tag in ("h1", "h2", "h3"):
            self.headings.append((tag, ""))
        if tag not in ("hr", "br", "input", "img"):
            self.stack.append((tag, given.get("id") or ""))
            if given.get("id"):
                assert given["id"] not in self.ids, f"the id {given['id']} is printed twice"
                self.ids[given["id"]] = ""

    def handle_endtag(self, tag: str) -> None:
        assert self.stack and self.stack[-1][0] == tag, f"</{tag}> closes {self.stack[-1:]}"
        self.stack.pop()

    def handle_data(self, data: str) -> None:
        for tag, ident in self.stack:
            if ident:
                self.ids[ident] += data
            if tag == "a":
                self.links[-1]["text"] += data
            if tag in ("h1", "h2", "h3"):
                self.headings[-1] = (tag, self.headings[-1][1] + data)

    def names(self) -> list[str]:
        return [link["text"] for link in self.links]


def names_for(*caps: str) -> list[str]:
    return [name for _, name, _, _, cap, _ in LAYOUT if cap in caps]


class TheList(unittest.TestCase):
    """AC-1, AC-3, FR-001."""

    def test_the_list_holds_the_cards_of_the_layout_in_order(self) -> None:
        cards = [tuple(card) for card in ask()["cards"]]
        self.assertEqual(len(cards), 23)
        self.assertEqual(cards, LAYOUT)

    def test_every_screen_of_ours_is_in_the_list_with_the_capability_its_file_uses(self) -> None:
        """AC-1, AC-4: a screen registered later and not listed fails here."""
        parents = {"options": "options-general.php", "users": "users.php", "management": "tools.php"}
        call = re.compile(r"\badd_(submenu|options|users|management|menu|theme|dashboard)_page\((.*)\);")
        found = {}
        for path in sorted(SRC.rglob("*.php")):
            if path.name == "StoreSectionScreen.php":
                continue
            text = path.read_text(encoding="utf-8")
            self.assertEqual(len(re.findall(r"\badd_\w+_page\(", text)), len(call.findall(text)),
                             f"{path.name} adds a page this test cannot read")
            for kind, inner in call.findall(text):
                args = re.split(r",\s*(?![^(\[]*[)\]])", inner)
                if kind == "submenu":
                    parent = "admin.php" if args[0] == "'woocommerce'" else args[0].strip("'")
                    args = args[1:]
                else:
                    self.assertIn(kind, parents, f"{path.name} adds a page under a menu this test does not know")
                    parent = parents[kind]
                found[f"{parent}?page={self.value(args[3], text)}"] = self.value(args[2], text)
        self.assertEqual(found, {address: cap for _, _, _, address, cap, kind in LAYOUT if kind == "moved"})
        self.assertEqual(len(found), 12)

    def value(self, given: str, text: str) -> str:
        """A literal, or the literal behind a class constant."""
        given = given.strip()
        if "::" in given:
            owner, name = given.rsplit("::", 1)
            if owner != "self":
                text = (SRC / (owner.replace("\\MizzeySite\\", "").replace("\\", "/") + ".php")).read_text(encoding="utf-8")
            match = re.search(rf"\bconst {name}\s*=\s*('[^']*')", text)
            self.assertIsNotNone(match, f"{given} is not a plain constant")
            given = match.group(1)
        self.assertRegex(given, r"^'[^']+'$")
        return given[1:-1]


class WhoSeesIt(unittest.TestCase):
    """AC-4, FR-004."""

    def test_each_capability_prints_exactly_the_cards_it_opens(self) -> None:
        for cap in (MANAGER, OWNER, TRACKING, EDITOR):
            with self.subTest(cap=cap):
                self.assertEqual(Page(ask(caps=[cap])["page"]).names(), names_for(cap))

    def test_each_role_sees_its_own_cards(self) -> None:
        self.assertEqual(len(Page(ask("administrator")["page"]).names()), 23)
        self.assertEqual(Page(ask("shop_manager")["page"]).names(), names_for(MANAGER, TRACKING, EDITOR))
        self.assertEqual(Page(ask("marketing")["page"]).names(), ["Promotional banners", "Marketing tags"])

    def test_a_user_without_the_woocommerce_menu_is_not_sent_through_it(self) -> None:
        self.assertIn("Opens WooCommerce, Promotional banners.", ask("shop_manager")["page"])
        self.assertNotIn("Opens WooCommerce", ask("marketing")["page"])

    def test_a_group_with_no_card_the_user_may_open_prints_nothing(self) -> None:
        manager, marketing = ask("shop_manager")["page"], ask("marketing")["page"]
        self.assertEqual([h[1] for h in Page(manager).headings], ["Mizzey store", SHOP, ORDERS, STOCK, MARKETING])
        self.assertEqual([h[1] for h in Page(marketing).headings], ["Mizzey store", SHOP, MARKETING])
        self.assertEqual(Page(marketing).tags.count("ul"), 2)

    def test_the_entry_uses_the_first_capability_the_user_holds(self) -> None:
        for caps, cap in ((ROLES["administrator"], MANAGER), ([OWNER, TRACKING], OWNER), (ROLES["marketing"], TRACKING)):
            for corex in (True, False):
                with self.subTest(cap=cap, corex=corex):
                    answer = ask(caps=caps, corex=corex)
                    lines = answer["submenu"]["corex-settings"] if corex else answer["menu"]
                    self.assertEqual([e[1] for e in lines if e[2] == "mizzey-store"], [cap])

    def test_a_user_with_none_of_the_three_gets_no_entry(self) -> None:
        for corex in (True, False):
            with self.subTest(corex=corex):
                self.assertNotIn("mizzey-store", json.dumps([ask("customer", corex=corex)[k] for k in ("menu", "submenu")]))


class TheEntry(unittest.TestCase):
    """AC-1, AC-5, FR-002, FR-009, D-6."""

    def lines(self, role: str) -> list[str]:
        return [e[0] for e in ask(role)["submenu"]["corex-settings"]]

    def test_the_entry_is_second_in_the_corex_menu_for_the_administrator(self) -> None:
        self.assertEqual(self.lines("administrator"), ["Overview", "Mizzey store", "Add-ons", "Guides"])

    def test_the_corex_menu_opens_mizzey_store_for_staff_without_the_overview(self) -> None:
        """WordPress opens a menu at its first line, and Guides is there for everyone who can read."""
        self.assertEqual(self.lines("shop_manager"), ["Mizzey store", "Guides"])
        self.assertEqual(self.lines("marketing"), ["Mizzey store", "Guides"])

    def test_without_the_corex_menu_the_page_is_a_top_entry(self) -> None:
        for role in ("administrator", "shop_manager", "marketing"):
            with self.subTest(role=role):
                answer = ask(role, corex=False)
                self.assertEqual([(e[0], e[2]) for e in answer["menu"]], [("Mizzey store", "mizzey-store")])
                self.assertEqual([e[2] for e in answer["submenu"]["corex-settings"]], ["corex-guides"])

    def test_no_corex_class_is_called(self) -> None:
        for name in ("StoreSection.php", "StoreSectionScreen.php"):
            self.assertNotRegex((SRC / "Admin" / name).read_text(encoding="utf-8"), r"\bCorex\\")

    def test_the_sheet_is_loaded_on_this_page_only(self) -> None:
        for corex, own in ((True, "corex-framework_page_mizzey-store"), (False, "toplevel_page_mizzey-store")):
            with self.subTest(corex=corex):
                self.assertEqual(ask(corex=corex, screens=("index.php", "woocommerce_page_mizzey-store-words"))["styles"], [])
                self.assertEqual(ask(corex=corex, screens=(own,))["styles"],
                                 ["https://store.test/plugins/mizzey-site/assets/admin-store-section.css"])


class ThePage(unittest.TestCase):
    """AC-1, AC-3, AC-6, FR-002, FR-006, FR-008, FR-010."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.html = ask()["page"]
        cls.page = Page(cls.html)

    def test_one_main_heading_a_heading_a_group_and_each_group_a_list(self) -> None:
        self.assertEqual(self.page.headings, [("h1", "Mizzey store"), *(("h2", g) for g in (SHOP, ORDERS, STOCK, MARKETING, OWNERS))])
        self.assertEqual([t for t in self.page.tags if t in ("h1", "h2", "ul")], ["h1", *["h2", "ul"] * 5])
        self.assertEqual(self.page.tags.count("li"), 23)
        self.assertIn("The settings built for this store. WooCommerce&#039;s own settings stay under WooCommerce.", self.html)

    def test_each_card_is_one_link_to_its_screen_described_by_its_line(self) -> None:
        self.assertEqual(len(self.page.links), 23)
        for link, (_, name, line, address, _, kind) in zip(self.page.links, LAYOUT):
            with self.subTest(card=name):
                self.assertEqual(link["text"], name)
                self.assertEqual(link["href"], "https://store.test/wp-admin/" + address)
                described = [self.page.ids[i] for i in link["aria-describedby"].split()]
                self.assertEqual(described[0], line)
                self.assertEqual(len(described), 2 if kind == "linked" else 1)

    def test_a_linked_card_says_where_it_opens_and_which_heading_to_look_for(self) -> None:
        opens = {link["text"]: " ".join(self.page.ids[i] for i in link["aria-describedby"].split()[1:]) for link in self.page.links}
        self.assertEqual({name: words for name, words in opens.items() if words}, {
            "Product page": "Opens WooCommerce, Settings, Products, Product page.",
            "Shop pages": "Opens WooCommerce, Settings, Products, General. Look for the heading Shop pages.",
            "Store contact": "Opens WooCommerce, Settings, General. Look for the heading Store contact.",
            "Promotional banners": "Opens WooCommerce, Promotional banners.",
            "Carrier statuses": "Opens WooCommerce, Settings, Shipping, Carrier statuses.",
            "Address list": "Opens WooCommerce, Settings, Shipping, Address list.",
            "Invoices": "Opens WooCommerce, Settings, General. Look for the heading Invoices.",
            "Card payments": "Opens WooCommerce, Settings, Payments, PayTabs.",
            "Cart and promotions": "Opens WooCommerce, Settings, General. Look for the heading Taxes and coupons.",
            "Stock source and ERP": "Opens WooCommerce, Settings, Products, Inventory. Look for the headings Stock source and ERP stock exchange.",
            "Google sign-in": "Opens WooCommerce, Settings, General. Look for the heading Google sign-in.",
        })

    def test_the_page_is_an_index_with_no_figure_no_form_and_no_script(self) -> None:
        self.assertNotRegex(re.sub(r"<[^>]+>", " ", self.html).replace("&#039;", "'"), r"\d")
        self.assertEqual(set(self.page.tags) & {"form", "input", "button", "select", "textarea", "script", "table"}, set())
        self.assertNotRegex(self.html, r"tabindex|onclick")

    def test_with_woocommerce_off_only_the_moved_screens_are_printed(self) -> None:
        moved = [name for _, name, _, _, _, kind in LAYOUT if kind == "moved"]
        page = Page(ask(woocommerce=False)["page"])
        self.assertEqual(page.names(), moved)
        self.assertNotIn(("h2", STOCK), page.headings)


class TheSheet(unittest.TestCase):
    """AC-6, FR-010, and the phone width of the edge cases."""

    def setUp(self) -> None:
        self.css = re.sub(r"/\*.*?\*/", "", SHEET.read_text(encoding="utf-8"), flags=re.S)

    def test_the_sheet_uses_logical_properties_only(self) -> None:
        self.assertNotRegex(self.css, r"\b(left|right)\b")

    def test_the_sheet_leaves_the_keyboard_ring_to_wordpress(self) -> None:
        pointer_only = r"\.mizzey-store__card a:focus:not\(:focus-visible\)\s*\{[^}]*\}"
        self.assertRegex(self.css, pointer_only)
        self.assertNotRegex(re.sub(pointer_only, "", self.css), r"outline|:focus|box-shadow")

    def test_the_hover_mark_is_only_for_a_pointer_that_hovers(self) -> None:
        self.assertRegex(self.css, r"@media \(hover: hover\)\s*\{\s*\.mizzey-store__card:hover")
        self.assertEqual(1, self.css.count(":hover"))

    def test_a_card_is_at_least_44_px_high(self) -> None:
        self.assertRegex(self.css, r"\.mizzey-store__card\s*\{[^}]*min-block-size:\s*44px")


if __name__ == "__main__":
    unittest.main()
