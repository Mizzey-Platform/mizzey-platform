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
PRODUCT_BUY = SITE / "src" / "Storefront" / "ProductBuy.php"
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
        for own in ("add-item", "variations", "attributes.map", "minInlineSize", "items_count", "mizzey-cart-changed"):
            self.assertNotIn(own, self.js, own)
        self.assertIn("import( 'mizzey-product-buy-view-script-module' )", self.js)
        self.assertIn("export function start(", BUY.read_text(encoding="utf-8"))

    def test_nothing_is_said_added_before_the_answer(self) -> None:
        # The line is written only in answer to the product page's script, which speaks after the server.
        self.assertEqual(1, self.js.count("el.addEventListener( 'mizzey-said'"))
        self.assertEqual(3, len(re.findall(r"\bsay\( el\b", self.js)), "the function, the add's answer and the heart's refusal")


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
        words = {m.group(1).replace("\\'", "'") for m in TRANSLATED.finditer(CLASS.read_text(encoding="utf-8"))}
        self.assertGreater(len(words), 8)
        self.assertEqual([], sorted(w for w in words if not translations.get(w)))

    def test_store_words_lists_them_with_the_product_page(self) -> None:
        # WordsList's place "product" is every file whose name starts so: no list of its own names this one.
        self.assertIn("'src/Storefront/Product'", (SITE / "src" / "StoreWords" / "WordsList.php").read_text(encoding="utf-8"))
        self.assertTrue(CLASS.name.startswith("Product"))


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

    def test_ac4_no_stock_figure_in_any_word_or_attribute(self) -> None:
        for figure in ("get_stock_quantity", "stockPart", "'max'"):
            self.assertNotIn(figure, self.code, figure)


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


STOCK_RUN = r"""
namespace {
    define('ABSPATH', __DIR__);
    function apply_filters($hook, $value = null) { return $value ?? ''; }
    function wc_get_low_stock_amount($product) { return 2; }
    class WC_Product {
        public function __construct(private int $left, private bool $one, private bool $counted = true, private string $status = 'instock') {}
        public function get_id() { return 1; }
        public function is_in_stock() { return $this->status !== 'outofstock'; }
        public function get_stock_status() { return $this->status; }
        public function managing_stock() { return $this->counted; }
        public function backorders_allowed() { return false; }
        public function get_stock_quantity() { return $this->counted ? $this->left : null; }
        public function is_sold_individually() { return $this->one; }
    }
    require $argv[1];
    $of = fn (WC_Product $p): array => \MizzeySite\Storefront\ProductBuy::stock($p);
    echo json_encode([
        'seven'   => $of(new WC_Product(7, false)),
        'two'     => $of(new WC_Product(2, false)),
        'single'  => $of(new WC_Product(7, true)),
        'free'    => $of(new WC_Product(0, false, false)),
        'freeOne' => $of(new WC_Product(0, true, false)),
        'none'    => $of(new WC_Product(0, false, true, 'outofstock')),
    ]);
}
"""


class NoStockFigureIsSentToTheBrowser(unittest.TestCase):
    """The owner's rule (1 December 2026): a shopper never sees a stock figure, in any word, attribute or payload. The
    most a stepper may ask for is a fixed ceiling (or 1 for a product sold one at a time); the add-time check of specs/062
    refuses more than there is, in a sentence with no number. ProductBuy::stock() feeds the product page, its
    variations, the card and Quick Look alike."""

    def test_ac4_seven_left_sends_the_fixed_ceiling_never_seven(self) -> None:
        out = _php(self, STOCK_RUN, str(PRODUCT_BUY))
        self.assertEqual({"state": "in", "max": 99}, out["seven"])
        self.assertEqual({"state": "low", "max": 99}, out["two"])
        self.assertEqual({"state": "in", "max": 1}, out["single"])
        self.assertEqual({"state": "in", "max": 99}, out["free"])
        self.assertEqual({"state": "in", "max": 1}, out["freeOne"])
        self.assertEqual({"state": "out", "max": 0}, out["none"])

    def test_ac4_no_count_is_read_into_a_limit(self) -> None:
        code = re.sub(r"/\*.*?\*/|//[^\n]*", "", PRODUCT_BUY.read_text(encoding="utf-8"), flags=re.S)
        stock = code[code.index("public static function stock("):]
        stock = stock[: stock.index("\n    }\n")]
        self.assertIsNone(re.search(r"min\(\s*99\s*,\s*\$count", stock))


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


if __name__ == "__main__":
    unittest.main()
