"""Every picture in every Mizzey email keeps its drawn size when pictures are blocked or fail to load
(specs/077-emails-invoice-as-drawn, FR-003 and the owner's report of 21 December 2026).

Each email is drawn by the PHP command line through the same harnesses as its own unit tests, in English and Arabic.
Every <img> must carry its drawn width and height as attributes and as matching inline sizes, a max-width, an alt text
(empty for a decorative icon), no lazy loading and no srcset or sizes; a picture with words in its alt keeps them small
and inside its box. The boxes that hold a picture (the round status mark, the step mark, the product and review
picture boxes) have a fixed size and hide what spills out, so an alt text or a broken-picture icon cannot widen them.
"""

from __future__ import annotations

import re
import unittest

from tools.tests import test_account_emails as account
from tools.tests import test_account_letters as letters
from tools.tests import test_order_confirmed_email as confirmed
from tools.tests import test_order_update_emails as updates

LANGUAGES = ("en", "ar")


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
                    self.assertEqual(css.get("overflow"), "hidden", "an alt text or a broken-picture icon stays in the box")
                    size = re.fullmatch(r"(\d+)px", css.get("font-size", ""))
                    self.assertIsNotNone(size, "the alt text has its own small size")
                    self.assertLessEqual(int(size.group(1)), 16)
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
                    self.assertEqual(css.get("overflow"), "hidden")
        self.assertGreater(seen, 0)

    def test_fr003_owner_2026_12_21_the_status_circle_is_56_round_and_clips(self) -> None:
        for name, html in self.emails:
            mark = re.search(r'<span role="img"[^>]*>', html)
            if mark is None:
                continue
            css = style_of(mark.group(0))
            with self.subTest(email=name):
                self.assertEqual([css.get(k) for k in ("width", "height", "max-width", "max-height", "overflow", "border-radius")],
                                 ["56px", "56px", "56px", "56px", "hidden", "999px"])

    def test_owner_2026_12_21_a_long_word_wraps_so_the_email_fits_a_phone(self) -> None:
        """A long product name ("LOKDLAWEN") once made the order emails 376 to 382 px wide without web fonts; every
        text cell inherits the wrap from the page cell, and amounts stay whole with their own nowrap."""
        for name, html in self.emails:
            page = re.search(r'<td class="mz-page"[^>]*>', html)
            with self.subTest(email=name):
                self.assertIsNotNone(page)
                css = style_of(page.group(0))
                self.assertEqual([css.get("overflow-wrap"), css.get("word-break")], ["anywhere", "break-word"])


if __name__ == "__main__":
    unittest.main()
