"""Spec 072. Count the cart like a storefront listing, with the same D-21 limits and release compression."""
import unittest

from tools.tests.test_byte_budgets import BUDGETS, SITE, THEME, gz, runtime_size, sent, template_files


class CartPageBudget(unittest.TestCase):
    def test_cart_with_suggestions(self):
        # Navigation's entry loads everywhere. Its router is off on cart and checkout (inc/navigation.php).
        common = template_files()["every page"]
        cards = SITE / "src" / "Storefront" / "blocks"
        assets = THEME / "assets"
        styles = common["styles"] + sorted(cards.glob("*/style.css")) + [
            assets / "css" / name for name in ("header.css", "mini-cart.css", "cart-page.css", "cart-only.css")
        ]
        scripts = [p for p in common["scripts"] if p.name != "router.js"] + sorted(cards.glob("*/view.js")) + [
            assets / "js" / name for name in ("header.js", "reveal.js", "stepper.js", "cart-page.js")
        ]
        # The drawer and toast are dynamic imports. The stepper is static and counted up front.
        self.assertLessEqual(sum(gz(sent(p)) for p in styles), BUDGETS["listing"]["styles"])
        self.assertLessEqual(runtime_size()[0] + sum(gz(sent(p)) for p in scripts), BUDGETS["listing"]["scripts"])
