"""Every picture in every Mizzey email keeps its drawn size when pictures are blocked or fail to load
(specs/077-emails-invoice-as-drawn, FR-003 and the owner's report of 21 December 2026).

Each email is drawn by the PHP command line through the same harnesses as its own unit tests, in English and Arabic.
Every <img> must carry its drawn width and height as attributes and as matching inline sizes, a max-width, an alt text
(empty for a decorative icon), no lazy loading and no srcset or sizes; a picture with words in its alt keeps them small
and inside its box. The boxes that hold a picture (the round status mark, the step mark, the product and review
picture boxes) have a fixed size. Nothing is clipped: slice 6 allows no overflow in an email, so an alt text must fit by
itself. The glyph in the status mark is the one picture without a height: blocked, it takes no room and the mark shows
its plain disc (board Email-Header, section 3).
"""

from __future__ import annotations

import re
import unittest

from tools.tests import test_account_emails as account
from tools.tests import test_account_letters as letters
from tools.tests import test_order_confirmed_email as confirmed
from tools.tests import test_order_update_emails as updates

LANGUAGES = ("en", "ar")
# Stress names for the review rows (re-check of 22 December 2026): a long real name and a 66-character name whose first
# word alone is wider than the name cell at 375 and 320.
LONG_REVIEWS = [
    {"name": "Phosphatidylserine Complex Capsules", "url": "https://store.test/product/ps/#reviews", "image": "https://store.test/a.png"},
    {"name": "Pneumonoultramicroscopicsilicovolcanoconiosis Relief Capsules 60ct", "url": "https://store.test/product/long/#reviews", "image": ""},
]


def every_email() -> list[tuple[str, str]]:
    """(name, html) of each email the shop sends in the shared layout, both languages."""
    out: list[tuple[str, str]] = []
    for language in LANGUAGES:
        for kind in ("sign-in", "reset", "set-password", "password-changed", "email-changed", "confirm-export", "confirm-erase", "erased", "export-ready", "list"):
            out.append((f"letter {kind} {language}", letters.render(kind, language, first_name="Mariam", url=letters.RESET, minutes=15, expires="5 December 2026", email="name@example.com", consent=True)[0]))
        out.append((f"welcome {language}", account.welcome(language, gift=account.GIFT, password_url="https://store.test/set")[0]))
        out.append((f"code registration {language}", account.code(language, "registration")[0]))
        out.append((f"code email change {language}", account.code(language, "email-change")[0]))
        out.append((f"order confirmed {language}", confirmed.render(language)[0]))
        out.append((f"failed {language}", updates.render("failed", language, pay=updates.PAY, other_ways=True)[0]))
        out.append((f"on-hold {language}", updates.render("on-hold", language, payment="waiting", method_title="Card")[0]))
        out.append((f"shipped {language}", updates.render("shipped", language, **updates.SHIPMENT)[0]))
        out.append((f"tracking {language}", updates.render("tracking", language, **updates.SHIPMENT)[0]))
        out.append((f"delivered {language}", updates.render("delivered", language, delivered_date="27 November 2026", reviews=updates.REVIEWS, payment="cod")[0]))
        out.append((f"delivered long names {language}", updates.render("delivered", language, delivered_date="27 November 2026", reviews=LONG_REVIEWS, payment="cod")[0]))
        out.append((f"note {language}", updates.render("note", language, note="We updated your delivery address as you asked.")[0]))
        out.append((f"details {language}", updates.render("details", language)[0]))
        out.append((f"refunded {language}", updates.render("refunded", language, partial=False, refunded=10540, refunds=[{"date": "2 December 2026", "amount": 10540}], net=0, reference="RF-7Q2K9M41")[0]))
    return out


def style_of(tag: str) -> dict[str, str]:
    found = re.search(r'\bstyle="([^"]*)"', tag)
    pairs = [part.split(":", 1) for part in (found.group(1) if found else "").split(";") if ":" in part]
    return {key.strip(): value.strip() for key, value in pairs}


def attribute(tag: str, name: str) -> str | None:
    found = re.search(r"\s" + name + r'="([^"]*)"', tag)
    return found.group(1) if found else None


class EmailPictures(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.emails = every_email()

    def test_fr003_owner_2026_12_21_every_picture_has_its_drawn_size_alt_and_no_lazy_loading(self) -> None:
        for name, html in self.emails:
            pictures = re.findall(r"<img\b[^>]*>", html)
            self.assertTrue(pictures, name)
            for img in pictures:
                with self.subTest(email=name, img=img[:120]):
                    width, height = attribute(img, "width"), attribute(img, "height")
                    if "/status-" in img:
                        css = style_of(img)
                        self.assertEqual(["56", None, ""], [width, height, attribute(img, "alt")])
                        self.assertEqual(["block", "56px", "auto", "0", "0", "#263B73"], [css.get(k) for k in ("display", "width", "height", "border", "font-size", "color")])
                        continue
                    self.assertRegex(width or "", r"^[1-9]\d*$", "a width attribute in pixels")
                    self.assertRegex(height or "", r"^[1-9]\d*$", "a height attribute in pixels")
                    self.assertIsNotNone(attribute(img, "alt"), "an alt text, empty for a decorative icon")
                    for gone in ("loading", "srcset", "sizes"):
                        self.assertIsNone(attribute(img, gone), f"no {gone} in email markup")
                    css = style_of(img)
                    self.assertEqual(css.get("width"), f"{width}px")
                    self.assertEqual(css.get("height"), f"{height}px", "the drawn height, never auto")
                    self.assertEqual(css.get("max-width"), f"{width}px")
                    self.assertEqual(css.get("border"), "0")
                    self.assertIsNone(css.get("overflow"), "nothing is clipped (slice 6)")
                    size = re.fullmatch(r"(\d+)px", css.get("font-size", ""))
                    self.assertIsNotNone(size, "the alt text has its own small size")
                    self.assertLessEqual(int(size.group(1)), 20 if attribute(img, "width") == "112" else 16)
                    if attribute(img, "alt"):
                        self.assertEqual(css.get("white-space"), "nowrap", "an alt text never wraps to a taller box")

    def test_fr003_owner_2026_12_21_boxes_that_hold_a_picture_have_a_fixed_size(self) -> None:
        seen = 0
        for name, html in self.emails:
            for box in re.findall(r"<span\b[^>]*>(?=<img\b)", html):
                seen += 1
                with self.subTest(email=name, box=box[:160]):
                    css = style_of(box)
                    self.assertRegex(css.get("width", ""), r"^\d+px$")
                    self.assertRegex(css.get("height", ""), r"^\d+px$")
                    self.assertEqual(css.get("max-width"), css.get("width"))
                    self.assertEqual(css.get("max-height"), css.get("height"))
                    self.assertIsNone(css.get("overflow"))
        self.assertGreater(seen, 0)

    def test_fr003_owner_2026_12_21_the_status_circle_is_56_and_round(self) -> None:
        for name, html in self.emails:
            mark = re.search(r'<span role="img"[^>]*>', html)
            if mark is None:
                continue
            css = style_of(mark.group(0))
            with self.subTest(email=name):
                self.assertEqual([css.get(k) for k in ("width", "height", "max-width", "max-height", "border-radius")],
                                 ["56px", "56px", "56px", "56px", "999px"])

    def test_owner_2026_12_21_text_breaks_at_spaces_first_and_a_word_only_when_it_is_wider_than_its_cell(self) -> None:
        """Fix round 2: the page cell breaks at spaces first (word-break normal) and splits a word only when that word alone
        is wider than its cell (overflow-wrap break-word, which unlike "anywhere" never narrows a label column)."""
        for name, html in self.emails:
            page = re.search(r'<td class="mz-page"[^>]*>', html)
            with self.subTest(email=name):
                self.assertIsNotNone(page)
                css = style_of(page.group(0))
                self.assertEqual([css.get("word-break"), css.get("overflow-wrap")], ["normal", "break-word"])

    def test_owner_2026_12_21_an_item_without_a_picture_keeps_the_empty_64_box_so_its_name_stays_in_its_column(self) -> None:
        """Board Email-Order-Long: the unpictured row was the real cause of the 376 to 382 px overflow (two cells, the
        name in the 64 px picture column). Every row has the 64 column with its 62x62 box, pictured or not."""
        for name, html in self.emails:
            if not name.startswith(("order confirmed", "failed", "on-hold", "shipped", "tracking", "refunded")) or "LOKDLAWEN" not in html:
                continue
            with self.subTest(email=name):
                rows = re.findall(r"<tr><td class=\"mz-bd\" width=\"64\"[^>]*>(.*?)</tr>", html)
                self.assertEqual(3, len(rows), "three items, three rows with the picture column")
                unpictured = [row for row in rows if "LOKDLAWEN" in row][0]
                self.assertRegex(unpictured, r'^<span class="mz-bd" style="display:block;width:62px;height:62px;[^"]*">&nbsp;</span></td>')
                self.assertNotIn("<img", unpictured.split("</td>", 1)[0])
                self.assertEqual(2, unpictured.count("<td"), "after the picture cell: name and amount, as the pictured rows")

    def test_owner_2026_12_21_amounts_codes_numbers_and_dates_never_split(self) -> None:
        for name, html in self.emails:
            with self.subTest(email=name):
                if name.startswith(("order", "failed", "on-hold", "shipped", "tracking", "delivered", "refunded")):
                    self.assertIn('<span dir="ltr" style="white-space:nowrap;">MZ-10482</span>', html, "the order number")
                    self.assertNotIn('<span dir="ltr">MZ-10482</span>', html)
                for match in re.finditer(r"(EGP 10,540|EGP 5,640|EGP 3,500|10,540</span> ج\.م|5,640</span> ج\.م)", html):
                    before = html[: match.start()]
                    self.assertRegex(before[-140:], r'<span style="white-space:nowrap;">(?:-|<span dir="ltr">-</span>)?(?:<span dir="ltr" style="unicode-bidi:isolate">)?$', f"an amount sits in a nowrap span: {html[match.start() - 90: match.end()]}")
                if name.startswith("refunded"):
                    self.assertIn('<span dir="ltr" style="white-space:nowrap;">RF-7Q2K9M41</span>', html)
                if name.startswith(("shipped", "tracking")):
                    self.assertIn('<span dir="ltr" style="white-space:nowrap;">48213907</span>', html)
                if name.startswith("order confirmed"):
                    self.assertIn('<span style="white-space:nowrap;">22 November 2026</span>', html)
                if name.startswith("code"):
                    self.assertRegex(html, r'<span class="mz-code" style="white-space:nowrap;')

    def test_owner_2026_12_22_a_review_name_may_split_a_word_wider_than_its_cell_like_the_item_name(self) -> None:
        for name, html in self.emails:
            if not name.startswith("delivered"):
                continue
            with self.subTest(email=name):
                cells = re.findall(r'<span class="mz-rn mz-ink" dir="auto" style="([^"]*)">(?:Peach Perfect|MySweetSmile|Phosphatidylserine|Pneumono)', html)
                self.assertEqual(len(cells), 2)
                for css in cells:
                    self.assertIn("overflow-wrap:anywhere;", css)

    def test_owner_2026_12_21_the_vans_are_decorative_and_the_footer_logo_alt_is_in_the_emails_own_font(self) -> None:
        for name, html in self.emails:
            with self.subTest(email=name):
                for van in re.findall(r'<img[^>]*(?:promise-van|van)[^>]*\.png"[^>]*>', html):
                    self.assertEqual("", attribute(van, "alt"), van)
                for chip in re.findall(r'<img class="mz-chip-s"[^>]*>', html):
                    self.assertEqual("", attribute(chip, "alt"), chip)
                foot = html[html.index('class="mz-foot'):]
                for cls, colour in (("mz-lt", "#1E1E1E"), ("mz-dk", "#FFFFFF")):
                    logo = re.search(r'<img class="' + cls + r'" src="[^"]*logo-[a-z]+\.png"[^>]*>', foot).group(0)
                    css = style_of(logo)
                    self.assertTrue(attribute(logo, "alt"), logo)
                    self.assertEqual(colour, css.get("color"), logo)
                    self.assertEqual("Tajawal,Inter,Tahoma,Arial,sans-serif" if 'dir="rtl"' in html[:80] else "Inter,Arial,Helvetica,sans-serif", css.get("font-family"), logo)
                    self.assertGreaterEqual(int(css.get("font-size", "0px")[:-2]), 14, "legible")
                    self.assertLessEqual(int(css.get("font-size", "99px")[:-2]), int(css["height"][:-2]), "inside its box")


if __name__ == "__main__":
    unittest.main()
