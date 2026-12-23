"""How a staff notice is sent: to whom, in which language, once, and never in the way of what caused it
(specs/077-emails-invoice-as-drawn, slice 6b: S6-7, S6-8, S6-10, S6-11, A6-9, A6-10, A6-11).

The real `StaffMail`, `StaffNotices`, `StaffWords`, `SafeSend` and `HeldOffEmails` run in both languages, with WordPress's
hooks, accounts and mail function stood in for. What a notice says is in test_staff_emails.
"""

from __future__ import annotations

import json
import re
import shutil
import subprocess
import unittest

from tools.tests.test_email_inventory import DRAW, SITE, shown

STAND_INS = r"""
namespace MizzeySite\Signups {
final class Welcome { public const ID = 'mizzey_signup_welcome'; public static function during(string $l, callable $do) {
    $was = $GLOBALS['mz_lang']; $GLOBALS['mz_lang'] = $l; try { return $do(); } finally { $GLOBALS['mz_lang'] = $was; }
} }
}
namespace {
$GLOBALS['mz_lang'] = 'en';
$GLOBALS['mz_filters'] = $GLOBALS['mail'] = $GLOBALS['log'] = $GLOBALS['options'] = $GLOBALS['removed'] = [];
$GLOBALS['mailer'] = static fn (array $to): bool => true;
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['mz_filters'][$h][$p][] = [$f, $n]; return true; }
function add_action($h, $f, $p = 10, $n = 1) { return add_filter($h, $f, $p, $n); }
function remove_action($h, $f, $p = 10) { $GLOBALS['removed'][] = $h; }
function apply_filters($h, $v = null, ...$more) {
    $all = $GLOBALS['mz_filters'][$h] ?? []; ksort($all);
    foreach ($all as $level) { foreach ($level as [$f, $n]) { $v = $f(...array_slice([$v, ...$more], 0, $n)); } }
    return $v;
}
function do_action($h, ...$more) { apply_filters($h, ...$more); }
function get_option($k, $d = false) { return $GLOBALS['options'][$k] ?? $d; }
function get_transient($k) { return false; }
function __return_true() { return true; } function __return_false() { return false; } function __return_empty_array() { return []; }
function determine_locale() { return $GLOBALS['mz_lang'] === 'ar' ? 'ar' : 'en_US'; }
function admin_url($p = '') { return 'https://store.test/wp-admin/' . $p; }
function translate($s, $d = '') { return $s; }
class WP_User { public function __construct(public int $ID, public string $user_email, public string $role, public string $locale = '', public string $user_login = '') {} }
class WP_Error { public function __construct(public string $code = '', public string $message = '') {} public function get_error_message() { return $this->message; } }
$GLOBALS['accounts'] = [
    new WP_User(1, 'owner@store.test', 'administrator', 'en_US'), new WP_User(2, 'orders@store.test', 'shop_manager', 'ar'),
    new WP_User(3, 'help@store.test', 'agency', 'ar'), new WP_User(4, 'shopper@mail.test', 'customer', 'ar', 'shopper'),
    new WP_User(5, 'plain@store.test', 'editor'),
];
function get_user_by($field, $value) { foreach ($GLOBALS['accounts'] as $a) { if (strcasecmp($a->user_email, (string) $value) === 0) { return $a; } } return false; }
function user_can($user, $ability) {
    return in_array($ability, ['administrator' => ['edit_posts', 'manage_options', 'manage_woocommerce'], 'shop_manager' => ['manage_woocommerce', 'edit_posts'], 'agency' => ['manage_options'], 'editor' => ['edit_posts'], 'customer' => []][$user->role], true);
}
function wc_get_logger() { return new class { public function error($m, $c = []) { $GLOBALS['log'][] = $m; } }; }
function wp_mail($to, $subject, $message, $headers = '', $attachments = []) {
    $sent = ($GLOBALS['mailer'])((array) $to);
    $mailer = new class { public $Body; public $AltBody = ''; public $html = false; public function isHTML($on) { $this->html = $on; } };
    $mailer->Body = $message;
    do_action('phpmailer_init', $mailer);
    $GLOBALS['mail'][] = ['to' => implode(',', (array) $to), 'subject' => $subject, 'html' => $message, 'plain' => $mailer->AltBody, 'headers' => implode("\n", (array) $headers), 'files' => $attachments, 'sent' => $sent];
    return $sent;
}
class WC_Email {
    public $sending = false; public $plugin_id = 'woocommerce_';
    public function __construct(public string $id = '', public $object = null) {}
    public function get_option_key() { return $this->plugin_id . $this->id . '_settings'; }
    public function get_default_subject($variant = false) { return '[{site_title}]: default'; }
}
class WC_Product {
    public function __construct(public int $id = 42, public ?int $left = 2, public int $parent = 0, public $manages = true) {}
    public function get_id() { return $this->id; } public function get_name() { return $GLOBALS['mz_lang'] === 'ar' ? 'مصباح' : 'Lamp <b>one</b>'; }
    public function get_sku() { return 'MZ-' . $this->id; } public function get_stock_quantity() { return $this->left; }
    public function is_type($t) { return $this->parent > 0 && $t === 'variation'; } public function get_parent_id() { return $this->parent; } public function get_manage_stock() { return $this->manages; }
}
class WC_Order { public function get_order_number() { return 'MZ-10482'; } }
function wc_get_product($id) { return $GLOBALS['products'][(int) $id] ?? false; }
function wc_get_order($id) { return (int) $id === 10482 ? new WC_Order() : false; }
class WP_Comment { public $comment_ID = 9; public $comment_post_ID = 42; public $comment_author = 'Mariam'; public $comment_content = "Good.\nArrived in two days."; }
function get_comment($id) { return $id === 9 ? new WP_Comment() : null; }
function get_post_type($id) { return $GLOBALS['post_type'] ?? 'product'; }
function get_the_title($id) { return 'Lamp'; } function get_comment_meta($id, $k, $one) { return '4'; } function get_comments($a) { return 3; }
function wp_user_request_action_description($name) { return $name === 'export_personal_data' ? 'Export Personal Data' : 'Erase Personal Data'; }
spl_autoload_register(static function (string $class) use ($argv): void {
    $file = $argv[1] . '/src/' . str_replace('\\', '/', substr($class, strlen('MizzeySite\\'))) . '.php';
    if (str_starts_with($class, 'MizzeySite\\') && is_file($file)) { require $file; }
});
\MizzeySite\Emails\StaffMail::register();
\MizzeySite\Emails\SafeSend::register();
\MizzeySite\Emails\StaffNotices::register();
$GLOBALS['options'] += ['admin_email' => 'owner@store.test', 'woocommerce_stock_email_recipient' => 'stock@store.test'];
$GLOBALS['products'] = [42 => new WC_Product(), 43 => new WC_Product(43, 0, 42, 'parent')];
$test = static fn (): array => ['url' => 'https://store.test/wp-admin/options-general.php?page=mizzey-email-delivery'];
$low = static fn (string $name): array => ['product' => $name, 'sku' => 'MZ-42', 'left' => 2, 'url' => 'https://store.test/wp-admin/post.php?post=42&action=edit'];
$back = null;
"""


def php(work: str) -> dict:
    """What the work sent, wrote in the log and answered with ($back)."""
    head = DRAW.split("namespace MizzeySite\\Storefront")[0]
    for name in ("add_filter", "add_action", "apply_filters", "get_option"):
        head = re.sub(rf"^function {name}\(.*\n", "", head, flags=re.M)
    head = re.sub(r"^class WC_Email .*\n", "", head, flags=re.M)
    code = "namespace {\n" + head + STAND_INS + work + "\necho json_encode(['mail' => $GLOBALS['mail'], 'log' => $GLOBALS['log'], 'back' => $back]);\n}\n"
    run = subprocess.run([shutil.which("php") or "php", "-r", code, "--", SITE.as_posix(), "", "en"], capture_output=True, text=True, encoding="utf-8", timeout=60)
    if run.returncode != 0 or not run.stdout.startswith("{"):
        raise AssertionError((run.stdout + run.stderr)[:2000])
    return json.loads(run.stdout)


def arabic(mail: dict) -> bool:
    return 'lang="ar"' in mail["html"]


@unittest.skipUnless(shutil.which("php"), "PHP is needed")
class Recipients(unittest.TestCase):
    """S6-7: each person in the language of their account, else the store's; each language once."""

    def test_s6_7_each_language_is_one_send_to_its_people(self) -> None:
        mail = php("$back = \\MizzeySite\\Emails\\StaffMail::send('owner@store.test, orders@store.test; help@store.test, desk@store.test, OWNER@store.test', 'test', $test);")
        self.assertEqual([("owner@store.test,desk@store.test", False), ("orders@store.test,help@store.test", True)], [(m["to"], arabic(m)) for m in mail["mail"]])
        self.assertEqual("Mizzey: email delivery test", mail["mail"][0]["subject"])
        self.assertRegex(mail["mail"][1]["subject"], "[\u0600-\u06ff]")
        self.assertTrue(mail["back"])

    def test_s6_7_an_address_without_a_language_gets_the_stores(self) -> None:
        for option, filtered, expected in (("ar", "null", True), ("", "null", False), ("", "'ar'", True), ("ar", "'en'", False)):
            with self.subTest(option=option, default=filtered):
                sent = php(f"$GLOBALS['options']['WPLANG'] = '{option}'; add_filter('wpml_default_language', static fn () => {filtered}); \\MizzeySite\\Emails\\StaffMail::send(['desk@store.test', 'plain@store.test'], 'test', $test);")["mail"]
                self.assertEqual([expected], [arabic(m) for m in sent])

    def test_a6_9_a_shoppers_account_never_gets_one(self) -> None:
        run = php("$back = \\MizzeySite\\Emails\\StaffMail::send('Shopper <Shopper@mail.test>, Desk <desk@store.test>', 'test', $test, '', \"Cc: shopper@mail.test, orders@store.test\\nBcc: shopper@mail.test\\nReply-To: a@b.test\");")
        self.assertEqual(["desk@store.test"], [m["to"] for m in run["mail"]])
        self.assertNotIn("shopper", json.dumps(run["mail"]).lower())
        self.assertIn("Cc: orders@store.test\nReply-To: a@b.test\nContent-Type: text/html; charset=UTF-8", run["mail"][0]["headers"])
        self.assertEqual(1, len(run["log"]))
        self.assertNotIn("@", run["log"][0])

    def test_a_person_in_copy_gets_it_once(self) -> None:
        mail = php("\\MizzeySite\\Emails\\StaffMail::send('owner@store.test, orders@store.test', 'test', $test, '', ['Cc: desk@store.test']);")["mail"]
        self.assertEqual([True, False], ["Cc: desk@store.test" in m["headers"] for m in mail])
        mail = php("$GLOBALS['mailer'] = static fn (array $to): bool => ! in_array('owner@store.test', $to, true); \\MizzeySite\\Emails\\StaffMail::send('owner@store.test, orders@store.test', 'test', $test, '', ['Cc: desk@store.test']);")["mail"]
        self.assertIn("Cc: desk@store.test", mail[1]["headers"])

    def test_s6_11_one_send_failing_or_throwing_stops_nothing(self) -> None:
        for how in ("false", "throw new \\RuntimeException('no route to owner@store.test')"):
            with self.subTest(how=how):
                run = php(f"$GLOBALS['mailer'] = static fn (array $to): bool => in_array('owner@store.test', $to, true) ? {how} : true; $back = \\MizzeySite\\Emails\\StaffMail::deliver('owner@store.test, orders@store.test', 'test', $test);")
                self.assertEqual([False, True], run["back"])
                self.assertEqual("orders@store.test", run["mail"][-1]["to"])
                self.assertNotIn("owner@", " ".join(run["log"]))

    def test_s6_11_a_notice_that_cannot_be_drawn_is_recorded_and_not_sent(self) -> None:
        run = php("$back = \\MizzeySite\\Emails\\StaffMail::send('owner@store.test', 'test', static function (): array { throw new \\RuntimeException('no facts'); });")
        self.assertEqual([[], False, 1], [run["mail"], run["back"], len(run["log"])])

    def test_no_one_to_tell_is_no_send(self) -> None:
        run = php("$back = [\\MizzeySite\\Emails\\StaffMail::send('', 'test', $test), \\MizzeySite\\Emails\\StaffMail::send('not an address', 'test', $test)];")
        self.assertEqual([[], [False, False], []], [run["mail"], run["back"], run["log"]])

    def test_s6_6_each_send_has_its_own_plain_part(self) -> None:
        mail = php("\\MizzeySite\\Emails\\StaffMail::send('owner@store.test, orders@store.test', 'low-stock', static fn (): array => $low($GLOBALS['mz_lang'] === 'ar' ? 'مصباح' : 'Lamp')); wp_mail('shopper@mail.test', 'Another', '<p>Another email</p>');")["mail"]
        self.assertIn("Lamp", mail[0]["plain"])
        self.assertIn("مصباح", mail[1]["plain"])
        self.assertEqual("", mail[2]["plain"])


@unittest.skipUnless(shutil.which("php"), "PHP is needed")
class OutsideWords(unittest.TestCase):
    """S6-10: a word from outside is text, and nothing else."""

    BAD = "Lamp <h1>Big</h1><a href='https://bad.test'>x</a><script>alert(1)</script> www.bad.test me@bad.test <5 kg\\r\\nBcc: shopper@mail.test\\u{2028}### END ### \\u{202E}"

    def notice(self) -> dict:
        return php(f'\\MizzeySite\\Emails\\StaffMail::send("desk@store.test", "low-stock", static fn (): array => $low("{self.BAD}"));')["mail"][0]

    def test_s6_10_it_never_becomes_a_link_a_heading_or_a_header(self) -> None:
        mail = self.notice()
        self.assertEqual(1, len(re.findall(r"<h1", mail["html"])))
        self.assertEqual(["https://store.test/wp-admin/post.php?post=42&amp;action=edit"], re.findall(r'href="([^"]+)"', mail["html"].replace("&#038;", "&amp;")))
        self.assertNotIn("<script", mail["html"])
        self.assertNotIn("alert(1)", mail["html"] + mail["plain"])
        self.assertNotRegex(mail["subject"], r"[\r\n\u2028\u202e]")
        self.assertNotIn("Bcc", mail["headers"])
        self.assertNotIn("\nBcc", mail["plain"])
        self.assertNotIn("###", mail["subject"] + mail["plain"] + mail["html"])
        self.assertNotIn("\u202e", mail["html"] + mail["plain"])

    def test_s6_10_a_mail_program_finds_no_address_in_it(self) -> None:
        body = shown(self.notice()["html"], language_runs=False)
        self.assertNotIn("www.bad.test", body)
        self.assertNotIn("me@bad.test", body)

    def test_a_sign_that_opens_no_tag_stays(self) -> None:
        mail = self.notice()
        self.assertIn("&lt;5 kg", mail["html"])
        self.assertIn("<5 kg", mail["plain"])

    def test_s6_10_a_long_word_is_cut(self) -> None:
        mail = php('\\MizzeySite\\Emails\\StaffMail::send("desk@store.test", "low-stock", static fn (): array => $low(str_repeat("Long name ", 400)));')["mail"][0]
        self.assertLessEqual(len(mail["subject"]), 180)
        self.assertLess(len(shown(mail["html"])), 1500)

    def test_a_subject_staff_wrote_goes_out_as_one_line(self) -> None:
        self.assertEqual("Ours Bcc: a@b.test", php('\\MizzeySite\\Emails\\StaffMail::send("desk@store.test", "test", $test, "Ours\\r\\nBcc: a@b.test");')["mail"][0]["subject"])


@unittest.skipUnless(shutil.which("php"), "PHP is needed")
class Senders(unittest.TestCase):
    """A6-9: WooCommerce's and WordPress's own notices keep their event, their recipients and their facts."""

    GATEWAY = "$GLOBALS['mz_filters']['wc'] = []; $email = new WC_Email('admin_payment_gateway_enabled', new class { public function get_method_title() { return 'Cash on delivery'; } }); \\MizzeySite\\Emails\\StaffNotices::render($email, ['gateway_settings_url' => 'https://store.test/wp-admin/admin.php?page=wc-settings'], false); "
    SEND = "$back = apply_filters('woocommerce_mail_callback', 'wp_mail', $email)('owner@store.test,orders@store.test', 'Saved words', 'theirs', \"Content-Type: multipart/alternative\\r\\nReply-To: desk@store.test\\r\\n\", ['report.csv']);"

    def test_woocommerces_email_goes_out_as_ours(self) -> None:
        run = php(self.GATEWAY + self.SEND)
        self.assertTrue(run["back"])
        self.assertEqual([False, True], [arabic(m) for m in run["mail"]])
        for mail in run["mail"]:
            self.assertIn("Cash on delivery", mail["html"])
            self.assertIn("https://store.test/wp-admin/admin.php?page=wc-settings", mail["plain"])
            self.assertEqual(["report.csv"], mail["files"])
            self.assertEqual("Reply-To: desk@store.test\nContent-Type: text/html; charset=UTF-8", mail["headers"])
            self.assertNotEqual("Saved words", mail["subject"])

    def test_a_subject_staff_saved_stays_theirs(self) -> None:
        run = php("$GLOBALS['options']['woocommerce_admin_payment_gateway_enabled_settings'] = ['subject' => 'Saved words']; " + self.GATEWAY + self.SEND)
        self.assertEqual({"Saved words"}, {m["subject"] for m in run["mail"]})

    def test_the_customers_emails_are_left_alone(self) -> None:
        run = php("$email = new WC_Email('customer_note'); $GLOBALS['options']['x'] = 1; $back = [apply_filters('wc_get_template', '/theirs.php', 'emails/customer-note.php'), basename(apply_filters('wc_get_template', '/theirs.php', 'emails/admin-new-order.php')), apply_filters('woocommerce_email_get_option', 'html', $email, 'html', 'email_type'), apply_filters('woocommerce_email_get_option', 'html', new WC_Email('new_order'), 'html', 'email_type')]; apply_filters('woocommerce_mail_callback', 'wp_mail', $email)('shopper@mail.test', 'Theirs', 'theirs');")
        self.assertEqual(["/theirs.php", "staff.php", "html", "multipart"], run["back"])
        self.assertEqual(["Theirs"], [m["subject"] for m in run["mail"]])

    def test_low_and_out_of_stock_replace_woocommerces(self) -> None:
        for which, words in (("low", "Low stock"), ("no", "Out of stock")):
            with self.subTest(which=which):
                run = php(f"$back = apply_filters('woocommerce_should_send_{which}_stock_notification', true, 42);")
                self.assertIs(False, run["back"])
                self.assertEqual(["stock@store.test"], [m["to"] for m in run["mail"]])
                self.assertTrue(run["mail"][0]["subject"].startswith(words), run["mail"][0]["subject"])
                self.assertIn("MZ-42", run["mail"][0]["plain"])

    def test_a_stock_notice_told_not_to_go_does_not(self) -> None:
        run = php("$back = [apply_filters('woocommerce_should_send_low_stock_notification', false, 42), apply_filters('woocommerce_should_send_low_stock_notification', true, 999)];")
        self.assertEqual([[False, True], []], [run["back"], run["mail"]])

    def test_the_recipient_filter_of_the_stock_notices_still_counts(self) -> None:
        run = php("add_filter('woocommerce_email_recipient_no_stock', static fn ($to, $product) => $product->get_id() === 42 ? 'orders@store.test' : $to, 10, 2); apply_filters('woocommerce_should_send_no_stock_notification', true, 43);")
        self.assertEqual([("orders@store.test", True)], [(m["to"], arabic(m)) for m in run["mail"]])

    def test_a_backorder_names_the_order_and_what_is_owed(self) -> None:
        run = php("$GLOBALS['products'][42]->left = -2; do_action('woocommerce_product_on_backorder_notification', ['product' => $GLOBALS['products'][42], 'order_id' => 10482, 'quantity' => 5]); $back = [apply_filters('woocommerce_should_send_backorder_notification', true), apply_filters('woocommerce_should_send_backorder_notification', true)];")
        self.assertEqual([False, True], run["back"])
        self.assertEqual(1, len(run["mail"]))
        self.assertIn("MZ-10482", run["mail"][0]["plain"])
        self.assertRegex(run["mail"][0]["plain"], r"On backorder: 2\b")

    def test_a_held_review_goes_once_to_its_people(self) -> None:
        run = php("$back = apply_filters('comment_moderation_recipients', ['owner@store.test', 'orders@store.test'], 9);")
        self.assertEqual([], run["back"])
        self.assertEqual([("owner@store.test", False), ("orders@store.test", True)], [(m["to"], arabic(m)) for m in run["mail"]])
        self.assertIn("Good. Arrived in two days.", run["mail"][0]["plain"])
        self.assertIn("4 of 5", run["mail"][0]["plain"])

    def test_a_held_comment_on_a_page_stays_wordpresss(self) -> None:
        run = php("$GLOBALS['post_type'] = 'page'; $back = apply_filters('comment_moderation_recipients', ['owner@store.test'], 9);")
        self.assertEqual([["owner@store.test"], []], [run["back"], run["mail"]])

    def test_a_new_account_is_told_to_staff_only(self) -> None:
        work = "$back = [apply_filters('wp_send_new_user_notification_to_admin', true), apply_filters('wp_new_user_notification_email_admin', ['to' => get_option('admin_email'), 'subject' => 'S', 'message' => 'M', 'headers' => ''], new WP_User(8, 'mariam@mail.test', 'customer', '', '100% me'), 'Store')];"
        run = php(work)["back"]
        self.assertTrue(run[0])
        self.assertEqual("owner@store.test", run[1]["to"])
        self.assertIn("mariam@mail.test", run[1]["message"])
        self.assertIn("user-edit.php?user_id=8", run[1]["message"])
        self.assertNotRegex(run[1]["subject"].replace("%%", ""), "%")
        self.assertIs(False, php("$GLOBALS['options']['admin_email'] = 'shopper@mail.test'; " + work)["back"][0])

    def test_a_data_request_is_told_to_staff_only(self) -> None:
        ask = "$data = ['request' => (object) ['ID' => 3, 'action_name' => 'export_personal_data'], 'user_email' => 'mariam@mail.test', 'admin_email' => '%s', 'manage_url' => 'https://store.test/wp-admin/export-personal-data.php']; $back = [apply_filters('user_request_confirmed_email_to', '%s', $data['request']), apply_filters('user_request_confirmed_email_subject', 'S', 'Store', $data), apply_filters('user_request_confirmed_email_content', 'C', $data), apply_filters('user_request_confirmed_email_headers', '', 'S', 'C', 3, $data)];"
        to, subject, content, headers = php(ask.replace("%s", "orders@store.test"))["back"]
        self.assertEqual("orders@store.test", to)
        self.assertRegex(subject, "[\u0600-\u06ff]")
        self.assertIn("mariam@mail.test", content)
        self.assertIn("export-personal-data.php", content)
        self.assertEqual(["Content-Type: text/html; charset=UTF-8"], headers)
        self.assertEqual("", php(ask.replace("%s", "shopper@mail.test"))["back"][0])

    def test_s6_11_a_mailer_that_throws_never_reaches_the_shop(self) -> None:
        run = php("$GLOBALS['mailer'] = static function (array $to): bool { throw new \\RuntimeException('down'); }; " + self.GATEWAY + self.SEND + " $back = [$back, apply_filters('woocommerce_should_send_low_stock_notification', true, 42), apply_filters('comment_moderation_recipients', ['owner@store.test'], 9)];")
        self.assertEqual([[False, False, []], []], [run["back"], run["mail"]])
        self.assertGreaterEqual(len(run["log"]), 4)


@unittest.skipUnless(shutil.which("php"), "PHP is needed")
class HeldOff(unittest.TestCase):
    """S6-8, A6-10: S19 and S20 go to no one, whatever their switches say."""

    def test_a6_10_a_changed_password_and_a_published_comment_tell_no_one(self) -> None:
        run = php("\\MizzeySite\\Emails\\HeldOffEmails::register(); $back = [apply_filters('woocommerce_disable_password_change_notification', false), apply_filters('wp_password_change_notification_email', ['to' => 'owner@store.test', 'subject' => 'S']), apply_filters('notify_post_author', true, 9), apply_filters('comment_notification_recipients', ['owner@store.test'], 9), $GLOBALS['removed']];")
        self.assertEqual([True, {"to": "", "subject": "S"}, False, [], ["after_password_reset"]], run["back"])


if __name__ == "__main__":
    unittest.main()
