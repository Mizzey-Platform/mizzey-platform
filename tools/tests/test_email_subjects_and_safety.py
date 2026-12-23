"""The subjects, the emails held off and the safety of a send of spec 077 slice 6 (S6-4, S6-5, S6-8, S6-11).

The PHP command line runs the shipped classes against a small WordPress and WooCommerce of its own: hooks that really
fire, an email class that sends the way WooCommerce's does, an order with a language and a logger that keeps its lines.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import unittest

from tools.tests.test_order_confirmed_email import SITE

STORE = r"""
define('ABSPATH', __DIR__);
$GLOBALS['mz_lang'] = 'en';
$GLOBALS['mz_ar']   = (require $argv[1] . '/languages/mizzey-site-ar.l10n.php')['messages'];
$GLOBALS['mz_log']  = [];
$GLOBALS['mz_sent'] = [];
$GLOBALS['mz_hook'] = [];
function __($t, $d = '') { return 'ar' === $GLOBALS['mz_lang'] ? ($GLOBALS['mz_ar'][$t] ?? $t) : $t; }
function _x($t, $c, $d = '') { return 'ar' === $GLOBALS['mz_lang'] ? ($GLOBALS['mz_ar'][$c . "\4" . $t] ?? $t) : $t; }
function add_filter($h, $f, $p = 10, $n = 1) { $GLOBALS['mz_hook'][$h][$p][] = [$f, $n]; }
function add_action($h, $f, $p = 10, $n = 1) { add_filter($h, $f, $p, $n); }
function apply_filters($h, ...$a) {
    $all = $GLOBALS['mz_hook'][$h] ?? [];
    ksort($all);
    foreach ($all as $hooks) { foreach ($hooks as [$f, $n]) { $a[0] = $f(...array_slice($a, 0, $n)); } }
    return $a[0];
}
function wp_strip_all_tags($t) { return strip_tags((string) $t); }
function get_option($k, $d = false) { return $d; }
class MzLogger { public function error($m, $c = []) { $GLOBALS['mz_log'][] = [$c['source'] ?? '', $m]; } }
function wc_get_logger() { return new MzLogger(); }
function wp_mail($to, $subject, $html) { if ($GLOBALS['mz_throw'] ?? false) { throw new \Error('refused for mariam@example.test'); } $GLOBALS['mz_sent'][] = $subject; return true; }
class WP_Error { public function __construct(public string $c, public string $m) {} public function get_error_message() { return $this->m; } }
class WC_Order {
    public string $lang = 'en'; public string $method = 'paytabs_all'; public array $meta = [];
    public function get_order_number() { return 'MZ-10482'; }
    public function get_payment_method() { return $this->method; }
    public function get_meta($k) { return $this->meta[$k] ?? ''; }
}
class WC_Email {
    public $id = ''; public $object = null; public array $own = []; public bool $on = true; public $partial_refund = false;
    public $body = null; public string $default = 'default #{order_number}';
    public function get_default_subject() { return $this->default; }
    public function get_option($k, $d = null) { return $this->own[$k] ?? ''; }
    public function get_subject() { return apply_filters('woocommerce_email_subject_' . $this->id, $this->own['subject'] ?? $this->default, $this->object, $this); }
    public function is_enabled() { return apply_filters('woocommerce_email_enabled_' . $this->id, $this->on, $this->object, $this); }
    public function get_recipient() { return apply_filters('woocommerce_email_recipient_' . $this->id, 'mariam@example.test', $this->object, $this); }
    public function send() {
        $html = $this->body ? \MizzeySite\Emails\SafeSend::draw($this->body, $this) : 'words';
        $call = apply_filters('woocommerce_mail_callback', 'wp_mail', $this);
        return $call($this->get_recipient(), $this->get_subject(), $html);
    }
}
}
namespace MizzeySite\Emails {
final class OrderLanguage { public static function during($order, callable $w) { $was = $GLOBALS['mz_lang']; $GLOBALS['mz_lang'] = $order->lang; try { return $w(); } finally { $GLOBALS['mz_lang'] = $was; } } }
final class OrderUpdates { public static function uncollected($order): bool { return 'cod' === $order->get_payment_method() && '' === $order->get_meta('collected'); } }
}
namespace {
foreach (['Transport', 'SafeSend', 'OrderSubjects', 'HeldOffEmails'] as $class) { require $argv[1] . '/src/Emails/' . $class . '.php'; }
\MizzeySite\Emails\SafeSend::register();
\MizzeySite\Emails\OrderSubjects::register();
\MizzeySite\Emails\HeldOffEmails::register();
function email($id, $lang = 'en') { $e = new WC_Email(); $e->id = $id; $e->object = new WC_Order(); $e->object->lang = $lang; return $e; }
echo json_encode((static function () { %s })());
}
"""


def store(code: str) -> object:
    php = shutil.which("php")
    if php is None:
        raise unittest.SkipTest("php is not on PATH")
    done = subprocess.run([php, "-d", "display_errors=stderr", "-r", "namespace {" + STORE.replace("%s", code), str(SITE)], capture_output=True, text=True, encoding="utf-8")
    if done.returncode != 0 or not done.stdout.strip():
        raise AssertionError(done.stderr or done.stdout)
    return json.loads(done.stdout)


# The subject table of the spec for WooCommerce's own emails: id, English, Arabic.
SUBJECTS = (
    ("customer_processing_order", "Order MZ-10482 is confirmed", "تم تأكيد الطلب MZ-10482"),
    ("customer_on_hold_order", "We have your order MZ-10482", "وصلنا الطلب MZ-10482"),
    ("customer_failed_order", "Payment for order MZ-10482 did not go through", "لم يكتمل دفع الطلب MZ-10482"),
    ("customer_completed_order", "Order MZ-10482 was delivered", "تم توصيل الطلب MZ-10482"),
    ("customer_refunded_order", "Order MZ-10482 has been refunded", "تم استرداد قيمة الطلب MZ-10482"),
    ("customer_note", "A note about order MZ-10482", "ملاحظة بخصوص الطلب MZ-10482"),
    ("customer_invoice", "Details of order MZ-10482", "تفاصيل الطلب MZ-10482"),
    ("customer_invoice_paid", "Details of order MZ-10482", "تفاصيل الطلب MZ-10482"),
)


class Subjects(unittest.TestCase):
    def test_a6_6_every_order_email_takes_the_tables_subject_in_the_orders_language(self) -> None:
        for kind, english, arabic in SUBJECTS:
            self.assertEqual(store(f"return [email('{kind}')->get_subject(), email('{kind}', 'ar')->get_subject()];"), [english, arabic], kind)

    def test_a6_6_a_part_refund_and_an_uncollected_cash_order_say_what_happened(self) -> None:
        partial = "$e = email('customer_refunded_order', '%s'); $e->partial_refund = true;"
        self.assertEqual(store(partial % "en" + " return $e->get_subject();"), "Part of order MZ-10482 has been refunded")
        self.assertEqual(store(partial % "ar" + " return $e->get_subject();"), "تم استرداد جزء من قيمة الطلب MZ-10482")
        cash = "$e = email('customer_refunded_order', '%s'); $e->object->method = 'cod'; $a = $e->get_subject(); $e->partial_refund = true; return [$a, $e->get_subject()];"
        self.assertEqual(store(cash % "en"), ["Order MZ-10482 is cancelled", "Order MZ-10482 was updated"])
        self.assertEqual(store(cash % "ar"), ["تم إلغاء الطلب MZ-10482", "تم تعديل الطلب MZ-10482"])
        self.assertEqual(store("$e = email('customer_refunded_order'); $e->object->method = 'cod'; $e->object->meta['collected'] = '1'; return $e->get_subject();"),
                         "Order MZ-10482 has been refunded")

    def test_a6_6_a_subject_staff_wrote_in_the_settings_wins(self) -> None:
        self.assertEqual(store("$e = email('customer_note'); $e->own['subject'] = 'Staff words'; return $e->get_subject();"), "Staff words")
        self.assertEqual(store("$e = email('customer_refunded_order'); $e->own = ['subject_full' => 'Staff words', 'subject' => 'Staff words']; return $e->get_subject();"), "Staff words")
        self.assertEqual(store("$e = email('customer_invoice_paid'); $e->own = ['subject_paid' => 'Paid words', 'subject' => 'Paid words']; return $e->get_subject();"), "Paid words")
        # WooCommerce keeps its own default in the setting once staff save the screen: that is not staff's subject.
        self.assertEqual(store("$e = email('customer_note'); $e->own['subject'] = $e->default; return $e->get_subject();"), "A note about order MZ-10482")

    def test_a6_6_the_stores_own_emails_take_theirs_from_the_same_table(self) -> None:
        line = r"\MizzeySite\Emails\OrderSubjects::line"
        self.assertEqual(store(f"return [{line}('shipped', 'MZ-1'), {line}('tracking', 'MZ-1'), {line}('delivered', 'MZ-1')];"),
                         ["Order MZ-1 has shipped", "Tracking details for order MZ-1", "Order MZ-1 was delivered"])
        self.assertEqual(store(f"$GLOBALS['mz_lang'] = 'ar'; return [{line}('shipped', 'MZ-1'), {line}('tracking', 'MZ-1')];"),
                         ["تم شحن الطلب MZ-1", "تفاصيل تتبّع الطلب MZ-1"])
        for name in ("Emails/ShippedEmail.php", "Reviews/ReviewInvitationEmail.php"):
            self.assertIn("OrderSubjects::line(", (SITE / "src" / name).read_text(encoding="utf-8"), name)


class HeldOff(unittest.TestCase):
    def test_a6_10_an_email_the_store_does_not_use_stays_off_with_its_setting_on(self) -> None:
        for kind in ("customer_cancelled_order", "customer_pos_completed_order", "customer_pos_refunded_order", "customer_verify_email"):
            self.assertEqual(store(f"$e = email('{kind}'); return [$e->is_enabled(), $e->get_recipient()];"), [False, ""], kind)

    def test_a6_10_the_emails_the_store_does_use_are_untouched(self) -> None:
        self.assertEqual(store("$e = email('customer_completed_order'); return [$e->is_enabled(), $e->get_recipient()];"), [True, "mariam@example.test"])


class SafeSends(unittest.TestCase):
    def test_a6_11_a_mailer_that_throws_does_not_escape_and_is_recorded_masked(self) -> None:
        sent, log = store("$GLOBALS['mz_throw'] = true; $r = email('customer_note')->send(); return [$r, $GLOBALS['mz_log']];")
        self.assertIs(sent, False)
        self.assertEqual(log, [["mizzey-email", "mail not sent: refused for [email]"]])

    def test_a6_11_an_email_that_cannot_be_drawn_is_not_sent_empty(self) -> None:
        sent, mails, log = store("$e = email('customer_note'); $e->body = static function () { throw new \\RuntimeException('no picture'); };"
                                 " $r = $e->send(); return [$r, $GLOBALS['mz_sent'], $GLOBALS['mz_log']];")
        self.assertIs(sent, False)
        self.assertEqual(mails, [])
        self.assertEqual(log, [["mizzey-email", "mail not sent: no picture"]])

    def test_a6_11_the_next_email_goes_after_a_failed_one(self) -> None:
        self.assertEqual(store("$e = email('customer_note'); $e->body = static function () { throw new \\RuntimeException('no'); }; $e->send();"
                               " $e->body = static fn () => 'drawn'; return [$e->send(), count($GLOBALS['mz_sent'])];"), [True, 1])

    def test_a6_11_any_work_is_guarded_with_its_fallback(self) -> None:
        self.assertEqual(store(r"return [\MizzeySite\Emails\SafeSend::attempt(static fn () => 5, 0), \MizzeySite\Emails\SafeSend::attempt(static function () { throw new \Error('x'); }, 0)];"), [5, 0])

    def test_a6_11_every_customer_drawing_and_send_goes_through_the_guard(self) -> None:
        for name in ("templates/emails/order-confirmed.php", "templates/emails/order-update.php", "templates/emails/account-welcome.php", "src/Emails/ShippedEmail.php",
                     "src/Reviews/ReviewInvitationEmail.php", "src/Emails/CodeEmail.php", "src/Signups/WelcomeEmail.php", "templates/emails/reset-password.php"):
            self.assertIn("SafeSend::draw(", (SITE / name).read_text(encoding="utf-8"), name)
        for name in ("src/Emails/Shipped.php", "src/Emails/CodeMail.php", "src/Emails/LetterMail.php", "src/Reviews/ReviewInvitation.php"):
            self.assertRegex((SITE / name).read_text(encoding="utf-8"), r"SafeSend::(attempt|record)\(", name)


if __name__ == "__main__":
    unittest.main()
