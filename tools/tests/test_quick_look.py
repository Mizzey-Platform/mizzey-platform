"""Quick Look is a gift that can be taken away in one step, and follows the rules of spec 066 (slice 11; D-26, K-3, K-4).

The browser test (t138) proves it on a running site; this check reads the code as checked in and fails when:

- turning it off takes more than the one line that registers it: another file names its class, its modules or its
  control, or its control is in the card's own markup (D-26: a recorded gift, removable);
- its answer holds anything of one visitor's, or is kept without being asked for again (a price or a stock change shows
  at the next opening);
- it has a buying logic of its own: the options, the price, the quantity and the add are the product page's script's;
- its stylesheet holds a literal colour, size, time or font, or a physical side (K-3, AC-14), or a focus ring that is
  not for the keyboard (the owner, 26 November 2026);
- its scripts show a sentence of their own (NFR-04a), need a build, or the one a page loads grows past its few bytes;
- a word it shows has no Arabic translation, or Store words would list it in no place of the shop (K-4, SSC-01).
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
from tools.tests.test_product_card import TRANSLATED, po_translations
from tools.tests.test_section_library import untranslated_sentences
from tools.tests.test_theme_tokens import literal_values, physical_sides

ROOT = Path(__file__).resolve().parents[2]
SITE = ROOT / "mizzey-site"
CLASS = SITE / "src" / "Storefront" / "ProductQuickLook.php"
FOLDER = SITE / "src" / "Storefront" / "quick-look"
BUY = SITE / "src" / "Storefront" / "product" / "buy" / "view.js"
SIGNUPS = SITE / "src" / "Signups" / "SignupService.php"


def _php(test: unittest.TestCase, script: str, *args: str) -> object:
    """Runs a few lines of PHP against the real class files, with only what they call stubbed; its JSON answer."""
    php = shutil.which("php")
    if php is None:
        test.skipTest("php is not on PATH")
    done = subprocess.run([php, "-r", script, *args], capture_output=True, text=True, encoding="utf-8")
    test.assertEqual(0, done.returncode, done.stderr or done.stdout)
    return json.loads(done.stdout)


class ItIsTakenAwayInOneStep(unittest.TestCase):
    def test_one_line_registers_it_and_no_other_code_knows_it(self) -> None:
        main = (SITE / "mizzey-site.php").read_text(encoding="utf-8")
        self.assertEqual(1, main.count("ProductQuickLook::register();"))
        self.assertEqual(1, main.count("ProductQuickLook.php"))
        others = []
        for path in [*(SITE / "src").rglob("*"), *(SITE / "assets").rglob("*"), *(ROOT / "mizzey-theme").rglob("*")]:
            if path.suffix not in (".php", ".js", ".css", ".html") or path == CLASS or FOLDER in path.parents:
                continue
            code = re.sub(r"/\*.*?\*/|^\s*//[^\n]*", "", path.read_text(encoding="utf-8"), flags=re.S | re.M)
            # The two sizes of its window are design tokens, as every size is.
            code = re.sub(r"--mizzey-overlay-quick-look[a-z-]*", "", code)
            # Store words' list names its files by path: a path to a file taken away matches nothing, and asks no code.
            if path.name == "WordsList.php":
                code = code.replace("'src/Storefront/ProductQuickLook.php::settings'", "").replace("'src/Storefront/quick-look/'", "")
            if re.search(r"QuickLook|quick-look|mizzey-look", code):
                others.append(path.name)
        self.assertEqual([], others)


class TheAnswerIsTheSameForEveryVisitor(unittest.TestCase):
    def setUp(self) -> None:
        self.code = re.sub(r"/\*.*?\*/|//[^\n]*", "", CLASS.read_text(encoding="utf-8"), flags=re.S)

    def test_nothing_of_a_visitors_is_read(self) -> None:
        for personal in (r"nonce", r"Wishlist", r"->cart\b", r"->session\b", r"get_current_user_id", r"current_user_can", r"is_user_logged_in", r"_COOKIE"):
            self.assertIsNone(re.search(personal, self.code), personal)

    def test_it_is_public_kept_and_asked_for_again(self) -> None:
        self.assertIn("'Cache-Control', 'public,no-cache'", self.code)
        self.assertIn("'ETag'", self.code)
        self.assertIn("if_none_match", self.code)


class TheBuyingIsTheProductPages(unittest.TestCase):
    def setUp(self) -> None:
        self.js = (FOLDER / "look.js").read_text(encoding="utf-8")

    def test_no_second_copy_of_the_buying(self) -> None:
        # The product page's script buys, prices and draws the choices. Quick Look reads the variations list only to
        # find what is in stock (R1, spec 075 slice 2): it never posts to the cart, formats a price or writes one.
        # Slice 3 listens for the cart's own event to become the mini cart; it never sends one.
        for own in ("add-item", "minInlineSize", "items_count", "CustomEvent( 'mizzey-cart-changed'", "cartApi", "wc/store",
                    "toLocaleString", "NumberFormat", "mizzey-buy__price", "mizzey-buy__old", "v.price", ".price =",
                    "ctx.variations.push", "ctx.variations =", "ctx.attributes ="):
            self.assertNotIn(own, self.js, own)
        reads = re.findall(r"ctx\.variations\b[^\n]*", self.js)
        self.assertTrue(reads, "R1 reads the variations")
        for line in reads:
            self.assertRegex(line, r"ctx\.variations(\?)?\.(filter|find|length)", line)
        self.assertIn("import( 'mizzey-product-buy-view-script-module' )", self.js)
        self.assertIn("export function start(", BUY.read_text(encoding="utf-8"))

    def test_nothing_is_said_added_before_the_answer(self) -> None:
        # The line is written only in answer to the product page's script, which speaks after the server.
        self.assertEqual(1, self.js.count("el.addEventListener( 'mizzey-said'"))
        self.assertEqual(4, len(re.findall(r"\bsay\( el\b", self.js)),
                         "the function, the refusal, the added line where no mini cart is (slice 3) and the heart's refusal")
        self.assertIn("document.addEventListener( 'mizzey-cart-changed', added )", self.js)


class AddedIsTheMiniCartInPlace(unittest.TestCase):
    """AC-6 / FR-007 (slice 3): the header's own mini cart is lent to the panel, never drawn a second time."""

    def setUp(self) -> None:
        self.js = (FOLDER / "look.js").read_text(encoding="utf-8")

    def test_ac6_the_mini_carts_own_nodes_and_store(self) -> None:
        self.assertIn("document.getElementById( 'mizzey-mini-cart' )", self.js)
        self.assertIn("import( 'mizzey-theme/mini-cart' )", self.js)
        self.assertIn("module.showAdded( cart,", self.js)
        # No line, price or subtotal of its own: every mini cart class it names is one it finds or borrows.
        self.assertEqual([], re.findall(r"make\( '[a-z0-9]+', '[^']*mizzey-minicart", self.js))
        self.assertNotIn("innerHTML = '<", self.js)
        php = (SITE / "src" / "Storefront" / "ProductQuickLook.php").read_text(encoding="utf-8")
        self.assertIn("'id' => 'mizzey-theme/mini-cart', 'import' => 'dynamic'", php)

    def test_ac6_the_parts_go_home_on_close(self) -> None:
        close = self.js[self.js.index("dialog.addEventListener( 'close'"):]
        self.assertLess(close.index("home();"), close.index("body().replaceChildren();"))


class StylesAndScripts(unittest.TestCase):
    def test_tokens_and_logical_sides(self) -> None:
        css = (FOLDER / "look.css").read_text(encoding="utf-8")
        self.assertEqual([], literal_values(css) + physical_sides(css))

    def test_rings_are_the_keyboards(self) -> None:
        css = re.sub(r"/\*.*?\*/", "", (FOLDER / "look.css").read_text(encoding="utf-8"), flags=re.S)
        rings = [sel for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", css) if re.search(r"outline:\s*var", body)]
        self.assertTrue(rings)
        self.assertTrue(all(":focus-visible" in part for sel in rings for part in sel.split(",\n")), rings)

    def test_no_sentence_of_their_own_and_no_build(self) -> None:
        for name in ("open.js", "look.js"):
            js = (FOLDER / name).read_text(encoding="utf-8")
            self.assertEqual([], untranslated_sentences(js), name)
        self.assertEqual([], re.findall(r"^\s*import .*", (FOLDER / "open.js").read_text(encoding="utf-8"), re.M))

    def test_what_a_page_loads_is_small(self) -> None:
        sent = trim_comments((FOLDER / "open.js").read_text(encoding="utf-8"), True).encode()
        self.assertLessEqual(len(gzip.compress(sent, 9)), 1300)


class EveryWordIsTranslated(unittest.TestCase):
    def test_every_word_has_an_arabic_translation(self) -> None:
        translations = po_translations()
        code = CLASS.read_text(encoding="utf-8")
        # The setting's words (settings()) are the admin's, in English: Store words does not list them (STAFF).
        start = code.index("public static function settings(")
        admin = code[start:code.index("\n    }\n", start)]
        words = {m.group(1).replace("\\'", "'") for m in TRANSLATED.finditer(code.replace(admin, ""))}
        self.assertGreater(len(words), 8)
        self.assertEqual([], sorted(w for w in words if not translations.get(w)))
        staff = {m.group(1) for m in TRANSLATED.finditer(admin)} - words
        self.assertEqual(["Centred popup", "How a product opens from its card without leaving the list.", "Side panel"], sorted(staff))
        self.assertEqual([], sorted(w for w in staff if translations.get(w)))

    def test_store_words_lists_them_with_the_product_page(self) -> None:
        # WordsList's place "product" is every file whose name starts so: no list of its own names this one.
        self.assertIn("'src/Storefront/Product'", (SITE / "src" / "StoreWords" / "WordsList.php").read_text(encoding="utf-8"))
        self.assertTrue(CLASS.name.startswith("Product"))

    def test_r21_store_words_lists_the_popups_words_with_the_product_page_and_the_setting_as_staffs(self) -> None:
        # The owner's ruling of 21 Dec 2026: the popup's words (quick-look/popup.php) are a shopper's, in the product
        # page's place; the setting's words are the admin's, not on Store words' list.
        from tools.tests.test_store_words import php
        got = php("echo json_encode([WordsList::place('src/Storefront/quick-look/popup.php', 'popupData'), WordsList::place('src/Storefront/ProductQuickLook.php', 'data'),"
                  " WordsList::staff('src/Storefront/ProductQuickLook.php', 'settings'), WordsList::staff('src/Storefront/ProductQuickLook.php', 'data'), WordsList::staff('src/Storefront/quick-look/popup.php', 'popupData')]);")
        self.assertEqual(["product", "product", True, False, False], got)

    def test_ac3_r3_the_arabic_sold_out_chip_says_nafad_here_and_the_product_pages_own_word_there(self) -> None:
        # R3: the Quick Look board's Arabic chip word is "نفد"; the product page keeps its own "نفدت الكمية".
        po = (SITE / "languages" / "mizzey-site-ar.po").read_text(encoding="utf-8")
        compiled = (SITE / "languages" / "mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        self.assertRegex(po, r'msgctxt "quick look"\nmsgid "Sold out"\nmsgstr "نفد"\n')
        self.assertRegex(po, r'\n\n(?:#[^\n]*\n)*msgid "Sold out"\nmsgstr "نفدت الكمية"\n')
        self.assertIn("quick look\x04Sold out'=>'نفد'", compiled)
        self.assertIn("'Sold out'=>'نفدت الكمية'", compiled)
        self.assertIn("esc_html__('Sold out', 'mizzey-site') . '</span>', $note . esc_html_x('Sold out', 'quick look', 'mizzey-site')", _code())
        self.assertIn("esc_html__('Sold out', 'mizzey-site')", (SITE / "src" / "Storefront" / "ProductBuy.php").read_text(encoding="utf-8"))


def _code() -> str:
    return re.sub(r"/\*.*?\*/|//[^\n]*", "", CLASS.read_text(encoding="utf-8"), flags=re.S)


class TheReadIsLimitedAtEachAddress(unittest.TestCase):
    """Spec 075, FR-011 and AC-10: read only, public only, and a limit per visitor address (launch security)."""

    def setUp(self) -> None:
        self.code = _code()

    def test_ac10_each_address_has_its_own_count_and_an_answer_429_with_its_wait(self) -> None:
        self.assertIn("RecoveryLimiter::address()", self.code)
        self.assertRegex(self.code, r"WindowCounter::read\(")
        self.assertRegex(self.code, r"WindowCounter::write\(")
        self.assertIn("SignupService::network(", self.code)
        self.assertRegex(self.code, r"429,\s*\['Retry-After'")
        self.assertRegex(self.code, r"GET_LOCK")

    def test_ac10_the_limit_is_counted_before_any_product_is_read(self) -> None:
        answer = self.code[self.code.index("function answer("):]
        self.assertLess(answer.index("self::limited("), answer.index("wc_get_product("))

    def test_fr011_it_reads_and_never_writes(self) -> None:
        self.assertEqual(["'GET'"], re.findall(r"'methods'\s*=>\s*([^,]+),", self.code))


class ThePanelIsTheBoards(unittest.TestCase):
    """Spec 075, AC-2 and the Simple product frames: a body that scrolls, a footer that stays, the board's parts only."""

    def setUp(self) -> None:
        self.code = _code()

    def test_ac2_the_body_scrolls_and_the_footer_holds_add_and_the_heart(self) -> None:
        for part in ("mizzey-overlay__body", "mizzey-overlay__footer", "ProductBuy::quantity(", "ProductBuy::addButton(", "mizzey-look__trust", "mizzey-look__heart"):
            self.assertIn(part, self.code, part)
        self.assertNotIn("ProductBuy::actions(", self.code)

    def test_ac2_no_brand_rating_features_or_tooltip_the_board_does_not_draw(self) -> None:
        for gone in ("ProductBuy::brand(", "ProductReviews", "mizzey-tooltip", "get_short_description", "mizzey-look__column"):
            self.assertNotIn(gone, self.code, gone)

    def test_ac2_the_trust_lines_are_the_stores_own_facts(self) -> None:
        self.assertIn("ProductBuy::freeDeliveryFrom()", self.code)
        self.assertIn("ProductPage::statements()", self.code)
        self.assertIn("['returns']", self.code)

    def test_ac2_the_seller_line_is_the_stores_authenticity_statement_not_a_board_specimen(self) -> None:
        # PDP-16: the staff's own statement, as the product page shows it, and nothing when there is none.
        self.assertNotIn("Original product, sold by", self.code)
        self.assertIn("['authenticity']", self.code)
        # The narrow reading: the two statements, never the shopper's shipping destination.
        self.assertNotIn("ProductPage::data(", self.code)
        page = (SITE / "src" / "Storefront" / "ProductPage.php").read_text(encoding="utf-8")
        statements = page[page.index("function statements("):]
        statements = statements[: statements.index("\n    }\n") + 6]
        self.assertNotIn("destination", statements)
        self.assertIn("self::AUTHENTIC", statements)
        self.assertIn("self::RETURNS", statements)

    def test_ac2_the_first_two_trust_lines_carry_the_boards_tick(self) -> None:
        trust = self.code[self.code.index("function trust("):]
        self.assertEqual(2, trust.count("'tick'"), "delivery and the authenticity statement")
        self.assertIn("'returns'", trust)
        self.assertNotIn("'shield'", trust)
        self.assertNotIn("'status-out-for-delivery'", trust)

    def test_fix21_no_trust_list_when_the_store_has_none_of_its_three_facts(self) -> None:
        trust = self.code[self.code.index("function trust("):]
        self.assertRegex(trust, r"if \(\$items === ''\) \{\s*return '';\s*\}", "an empty list draws an empty 372 by 32 bar")
        self.assertLess(trust.index("$items === ''"), trust.index("'mizzey-look__trust'"))

    def test_ac4_no_stock_figure_in_any_word_or_attribute(self) -> None:
        # The product page's stock line is there only for its state (hidden by the stylesheet), which says whether
        # "Only a few left" shows; no figure is read and no limit is written.
        for figure in ("get_stock_quantity", "'max'", "stock_quantity"):
            self.assertNotIn(figure, self.code, figure)
        self.assertIn("ProductBuy::stockPart($view)", self.code)
        # Quick Look's own sentence, in its own context (R3); the page keeps its "Only a few left".
        self.assertIn("esc_html_x('Only a few left', 'quick look', 'mizzey-site')", self.code)
        self.assertNotRegex(self.code, r"Only \d|\d+ left|%d left|%s left")
        css = (FOLDER / "look.css").read_text(encoding="utf-8")
        self.assertRegex(css, r"\.mizzey-look \.mizzey-buy__stock,\s*\.mizzey-look__few\s*\{\s*display:\s*none")
        self.assertIn('[data-state="low"]', css)

    def test_ac4_out_of_stock_says_the_boards_notice_with_its_info_icon_and_no_restock_promise(self) -> None:
        self.assertIn("This product is out of stock right now. Save it to your wishlist and we will keep it there for you.", self.code)
        self.assertNotIn("Out of stock. Add it to your wishlist to find it again.", self.code)
        self.assertRegex(self.code, r"'class' => 'mizzey-look__out', 'role' => 'status'")
        self.assertIn("self::icon('info', 20)", self.code)
        self.assertNotRegex(self.code.lower(), r"restock|back in stock|notify")

    def test_ac3_a_sold_out_choice_cannot_be_chosen_and_says_so(self) -> None:
        js = (FOLDER / "look.js").read_text(encoding="utf-8")
        self.assertIn("aria-disabled", js)
        # R1: blocked only when no variation in stock has the value, in the capture phase, before the page's script.
        self.assertRegex(js, r"const gone = \( chip \) => ! stocked\( ctx \)\.some\(")
        self.assertRegex(js, r"el\.addEventListener\( 'click', \( e \) => \{[^}]*\}\s*if \( gone\( chip \) \) \{\s*e\.preventDefault\(\);\s*e\.stopPropagation\(\);\s*return;\s*\}[\s\S]*?\}, true \);")
        self.assertRegex(js, r"o\.setAttribute\( 'aria-disabled', String\( out \) \)")


LIMIT_RUN = r"""
namespace MizzeySite\Security {
    class RecoveryLimiter { public static string $at = ''; public static function address(): string { return self::$at; } }
    class WindowCounter {
        public static array $c = [];
        public static function read($k, $now, $w): array { return ['count' => self::$c[$k] ?? 0, 'until' => $now + $w]; }
        public static function write($k, $n, $u): void { self::$c[$k] = $n; }
        public static function raise($k, $now, $w): void { self::$c[$k] = (self::$c[$k] ?? 0) + 1; }
    }
}
namespace {
    define('ABSPATH', __DIR__);
    define('MINUTE_IN_SECONDS', 60);
    function wp_hash($s) { return md5('salt|' . $s); }
    class FakeDb {
        public $prefix = 'wp_';
        public array $locks = [];
        public function prepare($q, ...$a) { return vsprintf(str_replace(['%s', '%d'], ["'%s'", '%d'], $q), $a); }
        public function get_var($q) { if (preg_match("~GET_LOCK\\('([^']*)'~", $q, $m)) { $this->locks[] = $m[1]; } return '1'; }
        public function query($q) { return true; }
    }
    $wpdb = new FakeDb();
    require $argv[1];
    require $argv[2];
    $limited = new ReflectionMethod(\MizzeySite\Storefront\ProductQuickLook::class, 'limited');
    $ask = function (string $address) use ($limited, $wpdb): array {
        \MizzeySite\Security\RecoveryLimiter::$at = $address;
        $before = count($wpdb->locks);
        $wait = $limited->invoke(null);
        return ['wait' => $wait, 'lock' => $wpdb->locks[$before] ?? null];
    };
    $out = ['first' => $ask('198.51.100.7'), 'other' => $ask('198.51.100.8'), 'empty' => $ask('')];
    for ($i = 0; $i < 200; $i++) { $ask('2001:db8:1:2::' . dechex($i + 1)); }
    $out['same64'] = $ask('2001:db8:1:2:ffff::9');
    $out['next64'] = $ask('2001:db8:1:3::1');
    $out['counters'] = \MizzeySite\Security\WindowCounter::$c;
    echo json_encode($out);
}
"""


class EachAddressHasItsOwnCountAndLock(unittest.TestCase):
    """Spec 075 AC-10 (launch security): the real limit, its storage stubbed. One visitor never waits on another's lock,
    an IPv6 visitor is one /64, as the search suggestions count it, and a request with no address is not counted."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.run_ = None

    def setUp(self) -> None:
        if EachAddressHasItsOwnCountAndLock.run_ is None:
            EachAddressHasItsOwnCountAndLock.run_ = _php(self, LIMIT_RUN, str(SIGNUPS), str(CLASS))
        self.out = EachAddressHasItsOwnCountAndLock.run_

    def test_ac10_each_address_takes_its_own_lock(self) -> None:
        self.assertEqual(0, self.out["first"]["wait"])
        self.assertIsNotNone(self.out["first"]["lock"])
        self.assertNotEqual(self.out["first"]["lock"], self.out["other"]["lock"])
        self.assertLessEqual(len(self.out["first"]["lock"]), 64)

    def test_ac10_an_ipv6_visitor_is_counted_by_its_64(self) -> None:
        self.assertGreater(self.out["same64"]["wait"], 0, "200 asks from one /64 are past the limit")
        self.assertEqual(0, self.out["next64"]["wait"], "the next /64 still reads")

    def test_ac10_no_address_is_not_counted_and_takes_no_lock(self) -> None:
        self.assertEqual({"wait": 0, "lock": None}, self.out["empty"])
        self.assertEqual(4, len(self.out["counters"]), "two IPv4 addresses and two /64s, nothing for the empty one")


class ThePanelMirrorsAndKeepsTheThemesWayOut(unittest.TestCase):
    """Spec 075, AC-2 and AC-6: the head mirrors in Arabic, the way out is the theme's, the scrim is the board's."""

    def setUp(self) -> None:
        self.css = re.sub(r"/\*.*?\*/", "", (FOLDER / "look.css").read_text(encoding="utf-8"), flags=re.S)

    def test_ac2_no_shorthand_with_two_different_inline_sides(self) -> None:
        # A four-value padding, margin or inset names left and right: it does not mirror in Arabic.
        mixed = []
        for name, value in re.findall(r"(?<![-\w])(padding|margin|inset)\s*:\s*([^;}]+)", self.css):
            parts = re.findall(r"(?:[^\s()]|\((?:[^()]|\([^()]*\))*\))+", value)
            if len(parts) == 4 and parts[1] != parts[3]:
                mixed.append(f"{name}: {value.strip()}")
        self.assertEqual([], mixed)

    def test_ac6_the_entry_timing_leaves_the_closing_to_the_theme(self) -> None:
        timed = [sel for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", self.css) if "animation-duration" in body or "animation-timing-function" in body]
        self.assertTrue(timed)
        self.assertTrue(all(":not(.is-closing)" in sel for sel in timed), timed)

    def test_ac6_the_scrim_is_the_boards_light_scrim_from_a_token(self) -> None:
        rules = dict((sel.strip(), body) for sel, body in re.findall(r"([^{}]+)\{([^{}]*)\}", self.css))
        backdrop = [body for sel, body in rules.items() if "::backdrop" in sel and "mizzey-look" in sel]
        self.assertTrue(backdrop)
        self.assertTrue(any("var(--mizzey-color-role-scrim-light)" in body for body in backdrop))
        tokens = json.loads((ROOT / "design" / "tokens" / "tokens.json").read_text(encoding="utf-8"))
        self.assertEqual("rgba(16,24,48,.24)", tokens["color"]["neutral"]["scrim-light"]["$value"])


class APageWithCardsLoadsOnlyTheOpener(unittest.TestCase):
    """Spec 075, K-6 and the byte budget: on a touch screen too, the panel's script comes with the first press and its
    stylesheet when the visitor first acts or the page is idle; nothing more on load."""

    def setUp(self) -> None:
        self.js = re.sub(r"/\*.*?\*/|^\s*//[^\n]*", "", (FOLDER / "open.js").read_text(encoding="utf-8"), flags=re.S | re.M)

    def test_k6_the_stylesheet_does_not_bring_the_script(self) -> None:
        dressed = self.js[self.js.index("dressed = () =>"):]
        dressed = dressed[: dressed.index("\n} ) );\n")]
        self.assertNotIn("load()", dressed)

    def test_k6_a_touch_screen_waits_for_the_first_act_or_idle(self) -> None:
        self.assertIn("requestIdleCallback", self.js)


LOOK_RUN = r"""
namespace MizzeySite\Storefront {
    class AssetVersions { public static function source($url) { return $url; } }
}
namespace {
    define('ABSPATH', __DIR__);
    function rest_url($path) { return '/wp-json/' . $path; }
    function apply_filters($name, $value = null) { return $value; }
    function wp_styles() { return new class { public function query($h) { return false; } }; }
    function esc_url_raw($url) { return $url; }
    function _x($text, $context, $domain = '') { return $text; }
    $GLOBALS['saved'] = null;
    $GLOBALS['made'] = [];
    function get_option($name, $default = false) { return $GLOBALS['saved'] ?? $default; }
    function plugins_url($path, $file) { return '/' . $path; }
    function wp_register_script_module($id, $src, $deps = [], $version = '') { $GLOBALS['made'][$id] = $src; }
    function __($text, $domain = '') { return $text; }
    function add_action(...$a) {}
    function add_filter(...$a) {}
    require $argv[1];
    $out = [];
    foreach (['panel', 'popup', 'other', null] as $saved) {
        $GLOBALS['saved'] = $saved;
        $GLOBALS['made'] = [];
        \MizzeySite\Storefront\ProductQuickLook::scripts();
        $out[] = ['look' => \MizzeySite\Storefront\ProductQuickLook::look(), 'made' => $GLOBALS['made'], 'css' => \MizzeySite\Storefront\ProductQuickLook::data([])['css']];
    }
    $GLOBALS['saved'] = null;
    $tab = \MizzeySite\Storefront\ProductQuickLook::settings([['type' => 'title', 'id' => 'catalog_options'], ['type' => 'sectionend', 'id' => 'catalog_options']], '');
    $out[] = $tab;
    $out[] = \MizzeySite\Storefront\ProductQuickLook::settings([['type' => 'sectionend', 'id' => 'catalog_options']], 'downloadable');
    echo json_encode($out);
}
"""


class TheLookIsTheStoresChoice(unittest.TestCase):
    """The owner's ruling of 21 Dec 2026: a WooCommerce setting chooses the look, the side panel (075, the default) or
    the centred popup (066 slice 11); each look's script and stylesheet come only when it is the one chosen."""

    @classmethod
    def setUpClass(cls) -> None:
        cls.run_ = None

    def setUp(self) -> None:
        if TheLookIsTheStoresChoice.run_ is None:
            TheLookIsTheStoresChoice.run_ = _php(self, LOOK_RUN, str(CLASS))
        self.out = TheLookIsTheStoresChoice.run_

    def test_r21_the_side_panel_is_the_default_and_an_unknown_value_is_the_side_panel(self) -> None:
        self.assertEqual(["panel", "popup", "panel", "panel"], [run["look"] for run in self.out[:4]])

    def test_r21_each_look_registers_only_its_own_scripts(self) -> None:
        panel, popup = self.out[0]["made"], self.out[1]["made"]
        shared = {"mizzey-site/quick-look-shared": "/quick-look/shared.js"}
        self.assertEqual({**shared, "mizzey-site/quick-look": "/quick-look/look.js", "mizzey-site/quick-look-open": "/quick-look/open.js"}, panel)
        self.assertEqual({**shared, "mizzey-site/quick-look": "/quick-look/popup.js", "mizzey-site/quick-look-open": "/quick-look/popup-open.js"}, popup)

    def test_r21_the_setting_is_on_the_products_tab_after_the_shop_pages_options(self) -> None:
        tab = self.out[4]
        field = tab[1]
        self.assertEqual(("select", "mizzey_quick_look_look", "panel"), (field["type"], field["id"], field["default"]))
        self.assertEqual(["panel", "popup"], list(field["options"]))
        self.assertEqual("sectionend", tab[2]["type"])
        self.assertEqual(1, len(self.out[5]))

    def test_r21_the_popup_stylesheet_comes_only_with_the_popup(self) -> None:
        self.assertEqual(["/quick-look/look.css", "/quick-look/popup.css", "/quick-look/look.css", "/quick-look/look.css"], [run["css"] for run in self.out[:4]])
        for name in ("popup.js", "popup.css", "popup-open.js", "popup.php"):
            self.assertTrue((FOLDER / name).is_file(), name)

    def test_r21_the_popups_tokens_rings_words_and_small_opener(self) -> None:
        css = (FOLDER / "popup.css").read_text(encoding="utf-8")
        self.assertEqual([], literal_values(css) + physical_sides(css))
        for name in ("popup-open.js", "popup.js"):
            self.assertEqual([], untranslated_sentences((FOLDER / name).read_text(encoding="utf-8")), name)
        sent = trim_comments((FOLDER / "popup-open.js").read_text(encoding="utf-8"), True).encode()
        self.assertLessEqual(len(gzip.compress(sent, 9)), 1400)

    def test_r21_every_popup_word_has_an_arabic_translation(self) -> None:
        translations = po_translations()
        words = {m.group(1).replace("\\'", "'") for m in TRANSLATED.finditer((FOLDER / "popup.php").read_text(encoding="utf-8"))}
        self.assertGreater(len(words), 3)
        self.assertEqual([], sorted(w for w in words if not translations.get(w)))

    def test_r21_the_way_out_is_one_file_both_looks_import_and_the_lens_is_the_product_pages(self) -> None:
        buy = FOLDER.parent / "product" / "buy"
        view = (buy / "view.js").read_text(encoding="utf-8")
        self.assertIn("import( state.lensModule )", view)
        self.assertIn("(hover: hover) and (pointer: fine)", view)
        self.assertIn("'mizzey-lens'", (buy / "lens.js").read_text(encoding="utf-8"))
        shared = (FOLDER / "shared.js").read_text(encoding="utf-8")
        self.assertNotIn("lens", shared)
        self.assertIn("import { settled } from 'mizzey-theme/overlay-motion';", shared)
        for name in ("look", "popup"):
            js = (FOLDER / f"{name}.js").read_text(encoding="utf-8")
            css = (FOLDER / f"{name}.css").read_text(encoding="utf-8")
            self.assertIn("from 'mizzey-site/quick-look-shared';", js, name)
            self.assertNotIn("history.state", js, name)
            self.assertNotIn("mizzey-lens", js + css, name)
            self.assertNotIn("__lens", js + css, name)
            self.assertIn("(hover: hover) and (pointer: fine)", css, name)

    def test_r21_every_token_either_look_uses_is_in_the_themes_tokens(self) -> None:
        tokens = (ROOT / "mizzey-theme" / "assets" / "css" / "tokens.css").read_text(encoding="utf-8")
        defined = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", tokens))
        for name in ("look.css", "popup.css"):
            used = set(re.findall(r"var\(\s*(--mizzey-[a-z0-9-]+)", (FOLDER / name).read_text(encoding="utf-8")))
            # A property the file, or its script, sets itself is not the theme's.
            own = set(re.findall(r"(--mizzey-[a-z0-9-]+)\s*:", (FOLDER / name).read_text(encoding="utf-8")))
            own |= set(re.findall(r"setProperty\( '(--mizzey-[a-z0-9-]+)'", (FOLDER / name.replace(".css", ".js")).read_text(encoding="utf-8")))
            self.assertGreater(len(used), 5, name)
            self.assertEqual([], sorted(used - defined - own), name)


if __name__ == "__main__":
    unittest.main()
