"""One mobile number normaliser for every write (the owner's ruling of 14 December 2026, CHK-11, AUTH-02).

The phone field shows a fixed +20 box, so it holds only the national number without its leading 0: ten digits
starting 10, 11, 12 or 15. `MizzeySite\\Accounts\\CustomerKey::phone()` is the one function the checkout, the address
book, the Profile, Complete your profile and sign-in by phone call; it reads that national number as well as every
spelling a shopper types or pastes (+20, 0020, 20, a leading 0, separators, Arabic-Indic digits) and keeps the store's
one canonical form (01 and nine digits). `CustomerKey::national()` is the form the field shows: 10 1699 9700.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "mizzey-site" / "src"

RUN = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Accounts/CustomerKey.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $typed) {
    $out[] = [\MizzeySite\Accounts\CustomerKey::phone($typed), \MizzeySite\Accounts\CustomerKey::national($typed)];
}
echo json_encode($out);
"""

CANONICAL = "01016999700"
SHOWN = "10 1699 9700"


def run(cases: list[str]) -> list[list[str | None]]:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-r", RUN, str(SRC)], input=json.dumps(cases), capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0:
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


class PhoneNormaliserTest(unittest.TestCase):
    def test_every_spelling_of_one_mobile_is_one_canonical_number(self) -> None:
        cases = [
            "010 1699 9700",
            "+20 10 1699 9700",
            "0020 10 1699 9700",
            "+2001016999700",
            "+20 010 1699 9700",
            "201016999700",
            "10 1699 9700",
            "1016999700",
            "(010) 1699-9700",
            "١٠١٦٩٩٩٧٠٠",
            "۰۱۰۱۶۹۹۹۷۰۰",
            "‎+20 101 699 9700",
        ]
        for typed, (canonical, shown) in zip(cases, run(cases)):
            with self.subTest(typed=typed):
                self.assertEqual(canonical, CANONICAL)
                self.assertEqual(shown, SHOWN)

    def test_every_mobile_network_prefix_is_a_mobile(self) -> None:
        cases = ["11 2345 6789", "12 2345 6789", "15 2345 6789"]
        self.assertEqual([c for c, _ in run(cases)], ["01123456789", "01223456789", "01523456789"])

    def test_a_number_that_is_not_an_egyptian_mobile_is_refused(self) -> None:
        cases = ["", "13 1699 9700", "10 1699 970", "10 1699 97001", "+44 7700 900123", "0101699970", "12345", "+20", "2 1016999700"]
        for typed, (canonical, shown) in zip(cases, run(cases)):
            with self.subTest(typed=typed):
                self.assertIsNone(canonical)
                # What could not be read is shown as it was typed, for the shopper to correct.
                self.assertEqual(shown, typed)

    def test_a_landline_or_another_prefix_is_refused_in_every_spelling(self) -> None:
        # Egyptian mobile only (the owner's ruling of 14 December 2026): 10, 11, 12 or 15 and eight digits after +20.
        cases = ["02 2345 6789", "0223456789", "+20 2 2345 6789", "0020 2 2345 6789", "13 1699 9700", "013 1699 9700",
                 "+20 13 1699 9700", "14 2345 6789", "16 2345 6789", "19 2345 6789", "٠٢٢٣٤٥٦٧٨٩", "١٣١٦٩٩٩٧٠٠"]
        for typed, (canonical, _) in zip(cases, run(cases)):
            with self.subTest(typed=typed):
                self.assertIsNone(canonical)

    def test_pasted_and_arabic_indic_mobiles_are_stored_in_the_one_form(self) -> None:
        cases = ["+20 11 2345 6789", "0020-12-2345-6789", "٠١٥٢٣٤٥٦٧٨٩", "۰۱۱۲۳۴۵۶۷۸۹", "\u200e+20 15 2345 6789", "(012) 2345 6789"]
        self.assertEqual([c for c, _ in run(cases)], ["01123456789", "01223456789", "01523456789", "01123456789", "01523456789", "01223456789"])


class NetworkSentenceTest(unittest.TestCase):
    """The checkout says which rule a refused number broke: a wrong network has its own sentence, a short or long
    mobile the board's length sentence (CheckoutAddress::network, the same reading as phone.js's `network`)."""

    RUN = r"""
define('ABSPATH', __DIR__);
require $argv[1] . '/Accounts/CustomerKey.php';
require $argv[1] . '/Checkout/CheckoutAddress.php';
$out = [];
foreach (json_decode(file_get_contents('php://stdin'), true) as $typed) {
    $out[] = \MizzeySite\Checkout\CheckoutAddress::network($typed);
}
echo json_encode($out);
"""

    def test_a_wrong_network_is_told_apart_from_a_wrong_length(self) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        cases = {"02 2345 6789": True, "+20 2 2345 6789": True, "13 1699 9700": True, "٠٢٢٣٤٥٦٧٨٩": True, "3": True,
                 "10 1699 970": False, "10 1699 97001": False, "15": False, "1": False, "2": False, "": False,
                 "+20 10 1699 9700": False, "0020 11 2345 6789": False}
        done = subprocess.run([php, "-r", self.RUN, str(SRC)], input=json.dumps(list(cases)), capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0:
            raise AssertionError(done.stderr or done.stdout)
        self.assertEqual(dict(zip(cases, json.loads(done.stdout))), cases)


class PhoneSentencesTest(unittest.TestCase):
    """C1-Components, final round of 19 December 2026: the three sentences under the +20 field, the same wherever the
    field appears (the checkout, Complete your profile, the Profile). Too short or too long: "Enter the 10 digits after
    +20."; a wrong start: "Enter a mobile number that starts with 10, 11, 12 or 15."; a number another account holds:
    "This number is already used by another account." (the second sentence dropped)."""

    DIGITS = "Enter the 10 digits after +20."
    START = "Enter a mobile number that starts with 10, 11, 12 or 15."
    TAKEN = "This number is already used by another account."

    RUN = r"""
define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);
function __($text, $domain = 'default') { return $text; }
require $argv[1] . '/Accounts/CustomerKey.php';
require $argv[1] . '/Accounts/PhoneWords.php';
require $argv[1] . '/Checkout/CheckoutAddress.php';
$out = ['refused' => [], 'taken' => \MizzeySite\Accounts\PhoneWords::taken(),
    'checkout' => [\MizzeySite\Checkout\CheckoutAddress::message('phone'), \MizzeySite\Checkout\CheckoutAddress::message('phone_network')]];
foreach (json_decode(file_get_contents('php://stdin'), true) as $typed) {
    $out['refused'][] = \MizzeySite\Accounts\PhoneWords::refused($typed);
}
echo json_encode($out);
"""

    def test_too_short_too_long_and_wrong_start_have_the_boards_sentences(self) -> None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        cases = {"10 1699": self.DIGITS, "10 1699 9700 45": self.DIGITS, "+20 10 1699 9700 45": self.DIGITS,
                 "١٠١٦٩٩٩٧٠٠٤٥": self.DIGITS, "18 1699 9700": self.START, "02 2345 6789": self.START, "abc": self.DIGITS}
        done = subprocess.run([php, "-r", self.RUN, str(SRC)], input=json.dumps(list(cases)), capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0:
            raise AssertionError(done.stderr or done.stdout)
        out = json.loads(done.stdout)
        self.assertEqual(dict(zip(cases, out["refused"])), cases)
        self.assertEqual(out["taken"], self.TAKEN)
        self.assertEqual(out["checkout"], [self.DIGITS, self.START])

    def test_no_older_phone_sentence_is_left_where_the_field_appears(self) -> None:
        older = ["Use a different number.", "Enter a mobile number with 10 digits after +20.",
                 "Enter a mobile number that starts with 10, 11, 12 or 15 after +20.",
                 "This mobile number is already used by another account."]
        files = [p for top in ("mizzey-site/src", "mizzey-theme") for p in (ROOT / top).rglob("*") if p.suffix in (".php", ".js")
                 and "tests" not in p.parts]
        for path in files:
            text = path.read_text(encoding="utf-8", errors="replace")
            for sentence in older:
                with self.subTest(path=str(path.relative_to(ROOT)), sentence=sentence):
                    self.assertNotIn(sentence, text)


if __name__ == "__main__":
    unittest.main()
