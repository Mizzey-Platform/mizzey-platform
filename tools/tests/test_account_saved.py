"""My Account > Saved for later (specs/076, slice 5: FR-010 as changed, FR-011 to FR-017), with no site.

What the server prints comes from the theme's and the plugin's own code on the theme's test shim
(mizzey-site/tests/browser/_account-saved-server.php). The page in a browser is account-saved-unit.cjs, and the whole on a
site is mizzey-site/tests/browser/account-saved.cjs and mizzey-site/tests/integration/t193-account-saved.php.
"""
from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SERVER = ROOT / "mizzey-site/tests/browser/_account-saved-server.php"
MAPS = ROOT / "mizzey-site/tests/browser/_import-map-server.php"
REFUSED = ROOT / "mizzey-site/tests/browser/_saved-refused-server.php"
THEME = ROOT / "mizzey-theme"
SITE = ROOT / "mizzey-site"


def asked(what: str, lang: str = "en", **given: object) -> dict:
    run = subprocess.run(["php", str(SERVER), what, lang, json.dumps(given)], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if run.returncode:
        raise AssertionError(run.stdout[-1500:] + run.stderr[-1500:])
    return json.loads(run.stdout)


def printed(what: str, lang: str = "en", **given: object) -> str:
    return asked(what, lang, **given)["html"]


def modules(who: str, page: str) -> dict:
    run = subprocess.run(["php", str(MAPS), who, page], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if run.returncode:
        raise AssertionError(run.stdout[-1500:] + run.stderr[-1500:])
    return json.loads(run.stdout)


def posted(lang: str = "en", place: str = "account", **given: object) -> dict:
    post = {"mizzey_saved": "remove", "mizzey_saved_id": "12", "woocommerce-cart-nonce": "a"} | ({"mizzey_saved_place": place} if place else {})
    run = subprocess.run(["php", str(REFUSED), lang, json.dumps({"post": post | given.pop("more", {})} | given)], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if run.returncode:
        raise AssertionError(run.stdout[-1500:] + run.stderr[-1500:])
    return json.loads(run.stdout)


def source(path: str) -> str:
    return (ROOT / path).read_text(encoding="utf-8")


@unittest.skipUnless(shutil.which("php"), "php is not on PATH")
class TheWaysToThePage(unittest.TestCase):
    """FR-011: the pill and the menu's line lead to the page, always there; the number only while something is saved."""

    def way(self, html: str) -> str:
        return re.search(r"<li[^>]*data-saved-way.*?</li>", html, re.S).group(0)

    def test_fr011_both_lead_to_the_saved_page_and_never_to_the_cart(self) -> None:
        for what in ("links", "menu"):
            for lang in ("en", "ar"):
                self.assertIn('href="/my-account/saved/"', self.way(printed(what, lang)), (what, lang))

    def test_fr011_each_way_is_there_once_and_after_the_wishlist(self) -> None:
        for what in ("links", "menu"):
            html = printed(what)
            self.assertEqual(html.count("data-saved-way"), 1, what)
            self.assertEqual(html.count("/my-account/saved/"), 1, what)
            order = [html.index(f"/my-account/{one}/") for one in ("wishlist", "saved", "edit-account")]
            self.assertEqual(order, sorted(order), what)

    def test_fr011_with_nothing_saved_both_stand_without_a_number(self) -> None:
        for what in ("links", "menu"):
            way = self.way(printed(what, count=0))
            self.assertNotRegex(way.split(">")[0], r"\shidden", what)
            self.assertNotIn("bind--hidden", way, what)
            self.assertRegex(way, r"<bdi[^>]*></bdi>", what)

    def test_fr011_with_saves_both_carry_the_number_and_follow_the_count(self) -> None:
        for what in ("links", "menu"):
            self.assertRegex(self.way(printed(what, count=7)), r'<bdi[^>]*data-wp-text="state\.savedCount"[^>]*>7</bdi>', what)

    def test_fr011_the_pill_of_the_page_is_the_current_one(self) -> None:
        self.assertIn('aria-current="page"', self.way(printed("links", current="saved")))
        self.assertNotIn("aria-current", self.way(printed("links", current="orders")))
        self.assertEqual(printed("links", current="saved").count("aria-current"), 1)


@unittest.skipUnless(shutil.which("php"), "php is not on PATH")
class ThePage(unittest.TestCase):
    """FR-012: the cart's own saved box, always open, and the empty card."""

    def test_fr012_the_cards_are_the_carts_own_but_for_the_forms_place(self) -> None:
        own = re.search(r"<ul.*</ul>", printed("cart", count=5), re.S).group(0)
        page = re.search(r"<ul.*</ul>", printed("page", count=5), re.S).group(0)
        self.assertEqual(own, page.replace('<input type="hidden" name="mizzey_saved_place" value="account">', ""))

    def test_fr012_the_lid_is_the_pages_title_and_does_not_fold(self) -> None:
        html = printed("page", count=7)
        self.assertNotIn("<details", html)
        self.assertNotIn("<summary", html)
        self.assertNotIn("mizzey-saved__chevron", html)
        self.assertNotIn("Not part of your order", html)
        self.assertEqual(len(re.findall(r"<h1\b", re.sub(r"<template.*?</template>", "", html, flags=re.S))), 1)
        self.assertRegex(html, r'<h1 class="mizzey-saved__title"[^>]*>Saved for later <span class="mizzey-saved__count"><bdi>\(7\)</bdi></span></h1>')
        self.assertIn("Saved items are kept for 180 days.", html)

    def test_fr012_the_list_folds_at_twelve(self) -> None:
        self.assertNotIn("mizzey-saved__more", printed("page", count=11))
        html = printed("page", count=12)
        self.assertIn("mizzey-saved__list--folded", html)
        self.assertIn("Show all 12 saved items", html)

    def test_fr012_nothing_saved_is_one_card_in_the_wishlists_empty_form(self) -> None:
        html = re.sub(r"<template.*?</template>", "", printed("page", count=0), flags=re.S)
        self.assertNotIn("mizzey-saved__box", html)
        self.assertRegex(html, r'<h1 class="mizzey-wishlist__empty-title" tabindex="-1">Nothing saved for later</h1>')
        self.assertIn("Set an item aside from your cart with “Save for later”, and it will wait for you here.", html)
        self.assertRegex(html, r'<a class="mizzey-button mizzey-button--primary mizzey-wishlist__shop" href="/shop/">Start shopping</a>')
        self.assertIn("coming-soon", html)

    def test_fr012_the_moved_place_says_the_boards_words(self) -> None:
        for lang, words in (("en", ("Moved to your cart", "View cart")), ("ar", ("نُقل إلى سلتك", "عرض السلة"))):
            place = re.search(r"<template data-mizzey-saved-moved>.*?</template>", printed("page", lang), re.S).group(0)
            for word in words:
                self.assertIn(word, place)
            self.assertIn('href="/cart/"', place)

    def test_fr012_the_arabic_of_the_empty_page_is_the_specs(self) -> None:
        html = printed("page", "ar", count=0)
        for word in ("لا توجد منتجات محفوظة لوقت لاحق", "ضع منتجًا جانبًا من سلتك بالضغط على «احفظ لوقت لاحق»، وسيبقى هنا بانتظارك.", "ابدأ التسوق"):
            self.assertIn(word, html)

    def test_fr016_the_carts_box_is_as_it_was(self) -> None:
        html = printed("cart", count=12)
        self.assertTrue(html.startswith('<details class="mizzey-saved" id="saved" open data-saved-count="12"><summary class="mizzey-saved__summary">'), html[:140])
        for part in ("mizzey-saved__chevron", "Not part of your order", '<h2 class="mizzey-saved__title">', 'action="/cart/"'):
            self.assertIn(part, html)
        self.assertNotIn("mizzey_saved_place", html)
        self.assertEqual(printed("cart", count=0), "")

    def test_fr017_the_view_is_recorded_once_with_its_place(self) -> None:
        self.assertEqual(asked("page", count=5)["events"], [{"event": "saved_list_viewed", "count": 5, "place": "account"}])
        self.assertEqual(asked("cart", count=5)["events"], [{"event": "saved_list_viewed", "count": 5}])
        self.assertEqual(asked("page", count=0)["events"], [])


@unittest.skipUnless(shutil.which("php"), "php is not on PATH")
class TheAccountsOwn(unittest.TestCase):
    """FR-013 to FR-015: back to this page without a script, and nothing of an account's kept or shown to another."""

    def test_fr013_a_form_of_this_page_comes_back_to_it(self) -> None:
        self.assertIn('<input type="hidden" name="mizzey_saved_place" value="account">', printed("page", count=1))
        self.assertEqual(printed("back", action="remove", place="account"), "/my-account/saved/")
        self.assertEqual(printed("back", action="cart", code="quantity", id=4, place="account"), "/my-account/saved/?mizzey_fewer=4#mizzey-saved-4")

    def test_fr013_any_other_place_comes_back_to_the_cart(self) -> None:
        for given in ({}, {"place": ""}, {"place": "https://elsewhere.test/"}, {"place": "Account"}):
            self.assertEqual(printed("back", action="remove", **given), "/cart/", given)
        self.assertEqual(printed("back", action="cart", code="quantity", id=4), "/cart/?mizzey_fewer=4#mizzey-saved-4")

    def test_fr014_a_guest_sees_no_save_at_an_account_address(self) -> None:
        got = asked("page", count=5, signed=False)
        self.assertEqual((got["html"], got["events"]), ("", []))
        self.assertEqual(printed("back", action="remove", place="account", signed=False), "/cart/")

    def test_fr015_the_page_is_sent_to_be_kept_nowhere(self) -> None:
        self.assertEqual(asked("page", count=5)["sent"], ["nocache"])
        self.assertEqual(asked("page", count=0)["sent"], ["nocache"])

    def test_fr015_every_answer_of_the_saved_routes_is_no_store_private(self) -> None:
        routes = source("mizzey-site/src/Cart/SavedRoutes.php")
        self.assertEqual(re.findall(r"'Cache-Control', '([^']*)'", routes), ["no-store, private"])
        self.assertNotIn("return new \\WP_REST_Response(", routes)

    def test_fr015_the_page_is_never_asked_for_before_a_press(self) -> None:
        self.assertRegex(source("mizzey-theme/inc/navigation.php"), r"\$except = .*'wishlist', 'saved'")

    def test_fr015_no_id_or_account_is_read_from_the_request_to_show_the_list(self) -> None:
        page = source("mizzey-theme/inc/cart-page.php")
        for name in ("account_saved", "account_box", "saved_items"):
            body = re.search(rf"function {name}\(.*?\n}}\n", page, re.S).group(0)
            # The one word it may read names the card that gets a number field; it chooses no save and no account.
            allowed = re.sub(r"\$_GET\['mizzey_fewer'\]", "", body) if "saved_items" == name else body
            self.assertNotRegex(allowed, r"\$_(GET|POST|REQUEST|COOKIE|SERVER)|\$GLOBALS|get_query_var|filter_input", name)


@unittest.skipUnless(shutil.which("php"), "php is not on PATH")
class ARefusedPostWithoutScript(unittest.TestCase):
    """FR-008, FR-013: a post of the account's page that is refused comes back to that page and changes nothing."""

    WAYS = {"a bad or expired nonce": {"nonce": False}, "another origin": {"origin": "https://other.test"}, "over the limit": {"full": True}}
    AGAIN = {"en": "Please reload the page and try again.", "ar": "يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى."}
    WAIT = {"en": "Please wait a minute before changing your saved items again.", "ar": "يرجى الانتظار دقيقة قبل تعديل منتجاتك المحفوظة مرة أخرى."}

    def test_fr013_a_good_post_is_done_and_comes_back(self) -> None:
        self.assertEqual(posted(), {"changed": ["remove"], "events": [], "notices": [["success", "done"]], "to": "/my-account/saved/"})

    def test_fr013_a_refused_post_comes_back_with_the_notice_and_changes_nothing(self) -> None:
        for way, given in self.WAYS.items():
            for lang in ("en", "ar"):
                did = posted(lang, **given)
                self.assertEqual((did["to"], did["changed"]), ("/my-account/saved/", []), (way, lang))
                words = (self.WAIT if "full" in given else self.AGAIN)[lang]
                self.assertEqual(did["notices"], [["error", words]], (way, lang))
                self.assertEqual(did["events"], [] if "full" in given else ["saved_action_blocked"], (way, lang))

    def test_fr013_a_cart_action_sent_along_with_a_refused_post_is_not_done(self) -> None:
        self.assertEqual(posted(full=True, more={"add-to-cart": "5"})["to"], "/my-account/saved/")

    def test_fr014_signed_out_meanwhile_it_comes_back_to_the_sign_in_there(self) -> None:
        for way, given in self.WAYS.items():
            did = posted(signed=False, **given)
            self.assertEqual((did["to"], did["changed"], did["notices"]), ("/my-account/saved/", [], []), way)
            self.assertEqual(did["events"], [] if "full" in given else ["saved_action_blocked"], way)

    def test_fr016_a_refused_post_of_the_cart_page_still_shows_the_cart(self) -> None:
        for place in ("", "elsewhere"):
            for way, given in self.WAYS.items():
                did = posted(place=place, **given)
                self.assertEqual((did["to"], did["changed"]), (None, []), way)
                self.assertEqual(did["notices"], [["error", self.WAIT["en"]]] if "full" in given else [], way)


class TheEndpoint(unittest.TestCase):
    """FR-011, FR-013: the address, its place in the account and what its page loads."""

    def test_fr011_the_endpoint_is_registered_beside_the_wishlists(self) -> None:
        pages = source("mizzey-site/src/Account/AccountPages.php")
        self.assertIn("public const SAVED = 'saved';", pages)
        for hook in ("'woocommerce_endpoint_' . self::SAVED . '_title'", "'woocommerce_account_' . self::SAVED . '_endpoint'"):
            self.assertIn(hook, pages)

    def test_fr013_the_saved_boxs_script_and_styles_are_this_sections_alone(self) -> None:
        hub = source("mizzey-theme/inc/account-hub.php")
        branch = re.search(r"if \('saved' === current_section\(\)\) \{.*?\n    \}\n", hub, re.S)
        self.assertIsNotNone(branch)
        self.assertIn("account_assets()", branch.group(0))
        self.assertEqual(len(re.findall(r"account_assets\(\)", hub)), 1)

    def test_fr013_a_page_reached_in_place_finds_its_modules_in_the_import_map(self) -> None:
        # spec 071: a page whose map names a module the first page's map does not is loaded in full.
        for who, page, module in (("guest", "wishlist", "move-moment"), ("customer", "wishlist", "move-moment"), ("customer", "saved", "account-saved")):
            there = modules(who, page)
            self.assertIn(f"mizzey-theme/{module}", there["map"] + there["loaded"], (who, page))
            for opened_from in ("home", "shop"):
                here = modules(who, opened_from)
                self.assertIn("in-place-navigation/router", here["loaded"], (who, opened_from))
                self.assertEqual(set(there["map"]) - set(here["map"]), set(), f"{who}: {page} opened from {opened_from}")
                self.assertEqual(here["dropped"] + there["dropped"], [], (who, opened_from, page))

    def test_fr013_the_skeleton_knows_the_page(self) -> None:
        nav = source("mizzey-theme/inc/navigation.php")
        for part in ("'saved' => 'saved'", "'saved'     => [", "'saved' => $frame('saved')"):
            self.assertIn(part, nav)


if __name__ == "__main__":
    unittest.main()
