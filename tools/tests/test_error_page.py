"""The page a shopper reads when PHP fails (spec 066: C1-404-Desktop and C1-404-Phone, frames F2; NFR-04a, NFR-11).

WordPress's fatal error handler loads `wp-content/php-error.php` when it exists; the release copies it there from
`mizzey-site/dropins/php-error.php`. This runs that drop-in in a PHP process of its own, inside a handler like
WordPress's, with no database, no theme and no WordPress function: what it prints must not need them. The headers and
the real request are read over HTTP on a rig or on staging, not here.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import tempfile
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
PHP = shutil.which("php")

RUNNER = r"""<?php
$case = json_decode((string) file_get_contents('php://stdin'), true);
foreach ($case['server'] as $k => $v) { $_SERVER[$k] = $v; }
parse_str((string) parse_url('http://x' . $_SERVER['REQUEST_URI'], PHP_URL_QUERY), $_GET);
define('ABSPATH', __DIR__ . '/');
define('WP_CONTENT_DIR', $case['content']);
foreach ($case['define'] ?? [] as $k => $v) { define($k, $v); }
if (isset($case['options'])) {
    function wp_cache_get($key, $group = '') { global $case; return 'alloptions' === $key && 'options' === $group ? $case['options'] : false; }
} elseif (isset($case['cache_throws'])) {
    function wp_cache_get($key, $group = '') { throw new RuntimeException('down'); }
}
class Handler {
    public function show($error, $handled) { require_once WP_CONTENT_DIR . '/php-error.php'; }
    protected function display_default_error_template($error, $handled) { echo 'WORDPRESS DEFAULT'; }
}
ob_start();
echo '<html><body>half a page that must not be sent';
(new Handler())->show(['type' => 1, 'message' => 'Uncaught Error: secret detail', 'file' => '/srv/secret.php', 'line' => 12], false);
fwrite(STDERR, (string) http_response_code());
"""


@unittest.skipIf(PHP is None, "php is not installed")
class TheErrorPage(unittest.TestCase):
    def setUp(self) -> None:
        self.dir = Path(tempfile.mkdtemp(prefix="mizzey-error-page-"))
        self.addCleanup(shutil.rmtree, self.dir, True)
        self.content = self.dir / "wp-content"
        self.plugin = self.content / "plugins" / "mizzey-site"
        for part in ("src/Storefront", "languages", "dropins/error-page"):
            (self.plugin / part).mkdir(parents=True)
        for source in ("src/Storefront/ErrorPage.php", "src/Storefront/ContactLinks.php", "languages/mizzey-site-ar.l10n.php"):
            shutil.copy(ROOT / "mizzey-site" / source, self.plugin / source)
        for drop in (ROOT / "mizzey-site" / "dropins" / "error-page").glob("*"):
            shutil.copy(drop, self.plugin / "dropins" / "error-page" / drop.name)
        shutil.copy(ROOT / "mizzey-site" / "dropins" / "php-error.php", self.content / "php-error.php")
        self.runner = self.dir / "runner.php"
        self.runner.write_text(RUNNER, encoding="utf-8", newline="\n")

    def show(self, uri: str = "/shop/", **case) -> str:
        server = {"REQUEST_URI": uri, "REQUEST_METHOD": "GET", "SCRIPT_NAME": "/index.php", **case.pop("server", {})}
        ran = subprocess.run([PHP, "-d", "display_errors=stderr", str(self.runner)], capture_output=True, encoding="utf-8",
                             input=json.dumps({"server": server, "content": str(self.content), **case}))
        self.assertEqual(0, ran.returncode, ran.stderr + ran.stdout)
        self.status = ran.stderr.strip()
        return ran.stdout

    def test_english_as_the_board_words_it(self) -> None:
        page = self.show()
        self.assertEqual("500", self.status)
        self.assertTrue(page.startswith("<!doctype html>"), page[:80])
        self.assertIn('<html lang="en" dir="ltr">', page)
        self.assertEqual(1, page.count("<h1"))
        for words in ("Something went wrong on our side", "Your cart is safe. Please try again in a moment.", "Try again",
                      "Back to the home page", "Shipping policy", "Return &amp; refund policy", "Privacy policy",
                      "Terms &amp; conditions"):
            self.assertIn(words, page)
        self.assertIn('href="/"', page)
        self.assertIn('href="/shop/"', page)

    def test_arabic_by_the_address(self) -> None:
        for uri in ("/ar/shop/?orderby=price", "/ar", "/shop/?lang=ar"):
            page = self.show(uri)
            self.assertIn('<html lang="ar" dir="rtl">', page, uri)
            self.assertIn("حدث خطأ من جهتنا", page)
            self.assertIn("سلتك بأمان. حاول مجددًا بعد قليل.", page)
            self.assertIn('href="/ar/"', page)
        self.assertIn('<html lang="en"', self.show("/arcade/"))

    def test_no_technical_detail_and_nothing_half_printed(self) -> None:
        page = self.show()
        for leak in ("secret", "Uncaught", "half a page", "WordPress", "wp-admin", "critical error"):
            self.assertNotIn(leak, page)

    def test_it_is_not_indexed(self) -> None:
        self.assertIn('<meta name="robots" content="noindex,nofollow">', self.show())

    def test_the_styles_are_inline_and_no_script_is_loaded(self) -> None:
        page = self.show()
        self.assertIn("<style>", page)
        self.assertNotIn('rel="stylesheet"', page)
        self.assertNotIn("<script", page)

    def test_the_whatsapp_line_only_from_what_is_already_in_memory(self) -> None:
        self.assertNotIn("wa.me", self.show())
        page = self.show(options={"mizzey_whatsapp_number": "+20 100 000 0000", "mizzey_whatsapp_message_en": "Hello & welcome"})
        self.assertIn('href="https://wa.me/201000000000?text=Hello%20%26%20welcome"', page)
        self.assertIn("Still stuck?", page)
        self.assertNotIn("wa.me", self.show(options={"mizzey_whatsapp_number": "12"}))
        self.assertNotIn("wa.me", self.show(cache_throws=True))

    def test_the_address_it_repeats_is_escaped(self) -> None:
        self.assertNotIn("<script>alert", self.show('/x/"><script>alert(1)</script>'))

    def test_it_never_repeats_an_address_of_another_host(self) -> None:
        page = self.show("//evil.example/")
        self.assertNotIn('href="//', page)

    def test_a_form_that_failed_is_not_sent_again(self) -> None:
        page = self.show("/checkout/?x=1", server={"REQUEST_METHOD": "POST"})
        self.assertIn('href="/checkout/"', page)

    def test_an_address_that_does_something_is_not_offered_again(self) -> None:
        for query in ("add-to-cart=123&quantity=2", "s=x&remove_item=abc&_wpnonce=1", "mizzey_buy_now=1"):
            html = self.show("/shop/?" + query)
            self.assertIn('href="/shop/"', html, query)
        html = self.show("/shop/?orderby=price&paged=2")
        self.assertIn('href="/shop/?orderby=price&amp;paged=2"', html)

    def test_without_the_arabic_catalogue_it_still_shows(self) -> None:
        (self.plugin / "languages" / "mizzey-site-ar.l10n.php").unlink()
        self.assertIn("Something went wrong on our side", self.show("/ar/"))

    def test_without_a_logo_the_stores_name_stands_for_it(self) -> None:
        shutil.rmtree(self.plugin / "dropins" / "error-page")
        self.assertRegex(self.show(), r'class="logo"[^>]*><span>Mizzey</span>')
        self.assertRegex(self.show(options={"blogname": "Shop &amp; more <b>"}), r'class="logo"[^>]*><span>Shop &amp; more &lt;b&gt;</span>')
        self.assertRegex(self.show(cache_throws=True), r"<span>Mizzey</span>")

    def test_the_logo_is_the_stores_own_copy(self) -> None:
        folder = self.content / "uploads" / "mizzey-error-page"
        folder.mkdir(parents=True)
        (folder / "logo.webp").write_bytes(b"the logo")
        self.assertIn('<img src="data:image/webp;base64,dGhlIGxvZ28="', self.show())

    def test_no_brand_file_is_in_the_repository(self) -> None:
        self.assertEqual(["van-rtl.webp", "van.webp"], sorted(p.name for p in (ROOT / "mizzey-site" / "dropins" / "error-page").iterdir()))

    def test_without_the_plugin_wordpress_answers(self) -> None:
        shutil.rmtree(self.plugin)
        self.assertIn("WORDPRESS DEFAULT", self.show())

    def test_the_admin_and_programs_keep_wordpress_answer(self) -> None:
        for name in ("WP_ADMIN", "DOING_AJAX", "REST_REQUEST", "DOING_CRON", "XMLRPC_REQUEST"):
            self.assertIn("WORDPRESS DEFAULT", self.show(define={name: True}), name)
        for uri in ("/?wc-ajax=add_to_cart", "/wp-json/wc/store/v1/cart", "/ar/wp-json/wc/store/v1/cart", "/?rest_route=/wp/v2"):
            self.assertIn("WORDPRESS DEFAULT", self.show(uri), uri)
        self.assertIn("WORDPRESS DEFAULT", self.show(server={"SCRIPT_NAME": "/wp-login.php"}))
        self.assertIn("WORDPRESS DEFAULT", self.show(server={"HTTP_ACCEPT": "application/json"}))

    def test_the_drop_in_itself_is_closed_to_a_browser(self) -> None:
        source = (ROOT / "mizzey-site" / "dropins" / "php-error.php").read_text(encoding="utf-8")
        self.assertIn("defined('ABSPATH') || exit;", source)

    def test_every_word_is_in_the_arabic_catalogue(self) -> None:
        source = (ROOT / "mizzey-site" / "src" / "Storefront" / "ErrorPage.php").read_text(encoding="utf-8")
        catalogue = (ROOT / "mizzey-site" / "languages" / "mizzey-site-ar.l10n.php").read_text(encoding="utf-8")
        words = re.findall(r"self::__\('((?:[^'\\]|\\.)*)', 'mizzey-site'\)", source)
        self.assertGreater(len(words), 8)
        self.assertEqual([], [w for w in words if f"'{w}'=>" not in catalogue])


if __name__ == "__main__":
    unittest.main()
