"""Where the account letters go out (specs/077-emails-invoice-as-drawn, slice 5; AUTH-04, AUTH-16, AUTH-12, ACCT-03, NFR-12a, ACCT-13).

`MizzeySite\\Emails\\LetterMail` takes WordPress's and WooCommerce's own account emails over in place: the reset and
set-password emails, password changed, email address changed, the three privacy emails, and the sign-in link that
SignInLink sends through it. Each keeps its recipient, link, key and expiry; the body becomes the drawn HTML with its
plain text part, and the subject the board's, both in the recipient's language. The filters are called here by the PHP command line with WordPress
stubbed, so the take-over is proved without a site. Each test is named after the criterion it proves.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import time
import unittest
from datetime import datetime, timezone

from tools.tests.test_account_emails import text
from tools.tests.test_account_letters import LETTERS
from tools.tests.test_order_confirmed_email import SITE

TAIL = "namespace {\nrequire $argv[1] . '/src/Emails/Layout.php';"
assert LETTERS.count(TAIL) == 1

STUBS = r"""
namespace {
$GLOBALS['mz_users'] = [
    7 => ['first_name' => 'Mariam', 'user_email' => 'mariam@example.com', 'lang' => ''],
    8 => ['first_name' => 'مريم', 'user_email' => 'ar@example.com', 'lang' => 'ar'],
    9 => ['first_name' => '###NEW_EMAIL###', 'user_email' => 'hash@example.com', 'lang' => ''],
];
$GLOBALS['mz_sent'] = [];
class WP_User { public $ID; public $first_name; public $user_email; public $user_login;
    public function __construct($id) { $u = $GLOBALS['mz_users'][$id]; $this->ID = $id; $this->first_name = $u['first_name']; $this->user_email = $u['user_email']; $this->user_login = 'login' . $id; } }
class WP_User_Request { public $user_id = 0; public $email = ''; public $action_name = '';
    public function __construct($id, $email, $action) { $this->user_id = $id; $this->email = $email; $this->action_name = $action; } }
function get_userdata($id) { return isset($GLOBALS['mz_users'][$id]) ? new WP_User($id) : false; }
function get_user_meta($id, $key, $single) { return $GLOBALS['mz_users'][$id]['lang'] ?? ''; }
function get_user_by($field, $value) { foreach ($GLOBALS['mz_users'] as $id => $u) { if ($u['user_email'] === $value) { return new WP_User($id); } } return false; }
function determine_locale() { return $GLOBALS['mz_lang'] === 'ar' ? 'ar' : 'en_US'; }
function date_i18n($format, $ts) { return $GLOBALS['mz_lang'] === 'ar' ? 'AR ' . gmdate('j n Y', $ts) : gmdate('j F Y', $ts); }
function wp_mail($to, $subject, $message, $headers = '') { $GLOBALS['mz_sent'][] = compact('to', 'subject', 'message', 'headers'); return true; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wc_get_page_permalink($page) { return 'https://store.test/my-account/'; }
function wc_get_endpoint_url($endpoint, $value, $base) { return $base . $endpoint . '/'; }
}
namespace MizzeySite\I18n {
final class LanguagePreference {
    public const META = 'mizzey_language';
    public static function valid($value): ?string { return in_array($value, ['en', 'ar'], true) ? $value : null; }
    public static function current(): string { return 'en'; }
}
}
namespace MizzeySite\Emails {
// What staff saved for the reset email; any other option as the other harnesses answer it.
function get_option($key, $default = false) { return 'mz_staff_settings' === $key ? ['subject' => 'Staff words'] : ('mz_unsaved_settings' === $key ? $default : \get_option($key, $default)); }
}
namespace MizzeySite\Security {
// PrivateDoor's own rules are in test_private_door.py: here only that a letter carries the link it answers.
final class PrivateDoor {
    public static function letterLink(string $url, $reader, string $language): string { return $url . '&for=' . ($reader->ID ?? 0) . $language; }
}
}
namespace MizzeySite\Signups {
final class Welcome {
    public static function during(string $language, callable $work) { $was = $GLOBALS['mz_lang']; $GLOBALS['mz_lang'] = $language; try { return $work(); } finally { $GLOBALS['mz_lang'] = $was; } }
}
}
namespace {
require $argv[1] . '/src/Emails/SafeSend.php';
require $argv[1] . '/src/Emails/Layout.php';
require $argv[1] . '/src/Emails/AccountLetters.php';
require $argv[1] . '/src/Emails/SavedSubject.php';
require $argv[1] . '/src/Emails/LetterMail.php';
use MizzeySite\Emails\LetterMail;
function mz_alt($html) { $m = new stdClass(); $m->Body = $html; $m->AltBody = ''; LetterMail::alternative($m); return $m->AltBody; }
$core = "To reset your password, visit the following address:\r\n\r\nhttps://store.test/wp-login.php?login=login7&key=K3yAb&action=rp&wp_lang=en_US\r\n\r\n";
$out = [];
$r = LetterMail::reset(['to' => 'mariam@example.com', 'subject' => '[Mizzey] Password Reset', 'message' => $core, 'headers' => ''], 'K3yAb', 'login7', new WP_User(7));
$out['reset'] = $r + ['alt' => mz_alt($r['message'])];
$s = LetterMail::setPassword(['to' => 'ar@example.com', 'subject' => '[Mizzey] Login Details', 'message' => "x\r\n\r\nhttps://store.test/wp-login.php?login=login8&key=Z9&action=rp\r\n", 'headers' => ''], new WP_User(8));
$out['set'] = $s + ['alt' => mz_alt($s['message'])];
$out['nolink'] = LetterMail::reset(['to' => 'a', 'subject' => 's', 'message' => 'no link here', 'headers' => ''], 'k', 'l', new WP_User(7));
$p = LetterMail::passwordChanged(['to' => 'mariam@example.com', 'subject' => '[%s] Password Changed', 'message' => 'core', 'headers' => ['X-Kept: 1', 'Content-Type: text/plain']], ['ID' => 7, 'user_email' => 'mariam@example.com'], []);
$out['password'] = $p + ['alt' => mz_alt($p['message'])];
$e = LetterMail::emailChanged(['to' => 'hash@example.com', 'subject' => '[%s] Email Changed', 'message' => 'core ###NEW_EMAIL###', 'headers' => ''], ['ID' => 9, 'user_email' => 'hash@example.com'], ['user_email' => 'new-secret@example.com']);
$out['email'] = $e;
$out['email_ar'] = LetterMail::emailChanged(['to' => 'ar@example.com', 'subject' => '[%s] Email Changed', 'message' => 'core', 'headers' => ''], ['ID' => 8, 'user_email' => 'ar@example.com'], [])['subject'];
$data = ['request' => new WP_User_Request(0, 'ar@example.com', 'remove_personal_data'), 'confirm_url' => 'https://store.test/wp-login.php?action=confirmaction&request_id=12&confirm_key=k3y', 'email' => 'ar@example.com'];
$c = LetterMail::confirmRequest('core ###CONFIRM_URL###', $data);
$out['erase'] = ['message' => $c, 'headers' => LetterMail::headers('', 'Confirm', $c), 'alt' => mz_alt($c)];
$data['request'] = new WP_User_Request(7, 'mariam@example.com', 'export_personal_data');
$out['export'] = ['message' => LetterMail::confirmRequest('core', $data)];
$data['request'] = new WP_User_Request(7, 'mariam@example.com', 'something_else');
$out['other'] = ['message' => LetterMail::confirmRequest('core untouched', $data), 'headers' => LetterMail::headers('', 's', 'core untouched')];
$x = LetterMail::exportReady('core', 12, ['request' => new WP_User_Request(7, 'mariam@example.com', 'export_personal_data'), 'export_file_url' => 'https://store.test/exports/file-abc.zip', 'expiration' => 259200, 'expiration_date' => 'December 5, 2026']);
$out['ready'] = ['message' => $x, 'headers' => LetterMail::headers(['X-Kept: 1'], 's', $x)];
$out['erased'] = ['message' => LetterMail::erased('core', ['request' => new WP_User_Request(8, 'ar@example.com', 'remove_personal_data')])];
$out['erased_other'] = LetterMail::erased('core untouched', ['request' => new WP_User_Request(8, 'ar@example.com', 'export_personal_data')]);
$out['old_name'] = LetterMail::emailChanged(['to' => 'mariam@example.com', 'subject' => 's', 'message' => 'core', 'headers' => ''], ['ID' => 7, 'user_email' => 'mariam@example.com', 'first_name' => 'Maryam#'], ['first_name' => 'Free text'])['message'];
$out['subjects'] = [];
foreach ([[7, 'export_personal_data'], [8, 'export_personal_data'], [7, 'remove_personal_data'], [8, 'remove_personal_data'], [7, 'something_else']] as [$id, $action]) {
    $req = ['request' => new WP_User_Request($id, $GLOBALS['mz_users'][$id]['user_email'], $action)];
    $out['subjects'][] = [LetterMail::requestSubject('core', 'Mizzey', $req), LetterMail::exportSubject('core', 'Mizzey', $req), LetterMail::erasedSubject('core', 'Mizzey', $req)];
}
// Like WooCommerce, an unset subject reads as the email's default subject, not as empty.
class MzWcEmail extends WC_Email { public $id = 'customer_reset_password'; public $plugin_id = 'woocommerce_'; public $opts = []; public function get_option_key() { return $this->opts ? 'mz_staff_settings' : 'mz_unsaved_settings'; } public function get_default_subject() { return 'Reset your password for {site_title}'; } public function get_option($k, $d = null) { return $this->opts[$k] ?? ('subject' === $k ? $this->get_default_subject() : $d); } }
$wc = new MzWcEmail(); $staff = new MzWcEmail(); $staff->opts['subject'] = 'Staff words'; $other = new MzWcEmail(); $other->id = 'customer_note';
$out['wc_subject'] = [LetterMail::wcResetSubject('core', new WP_User(8), $wc), LetterMail::wcResetSubject('Staff words', new WP_User(8), $staff), LetterMail::wcResetSubject('core', new WP_User(8), $other), LetterMail::wcResetSubject('core', new WP_User(7), $wc)];
$out['lang_after'] = $GLOBALS['mz_lang'];
LetterMail::send('mariam@example.com', 'Your sign-in link', 'sign-in', ['url' => 'https://store.test/my-account/?mizzey_sign_in=tok40&mizzey_user=7', 'first_name' => 'Mariam', 'minutes' => 15], 'en');
$out['signin'] = $GLOBALS['mz_sent'][0] + ['alt' => mz_alt($GLOBALS['mz_sent'][0]['message'])];
$out['wc'] = ['html' => LetterMail::renderReset(new WP_User(7), 'WcK3y', 'login7', false), 'plain' => LetterMail::renderReset(new WP_User(7), 'WcK3y', 'login7', true)];
echo json_encode($out);
}"""

WIRING = LETTERS[: LETTERS.index(TAIL)] + STUBS.lstrip("\n")
OUT: dict | None = None


def run() -> dict:
    global OUT
    if OUT is None:
        php = shutil.which("php")
        if php is None:
            raise unittest.SkipTest("php is not on PATH")
        done = subprocess.run([php, "-r", "namespace {" + WIRING, str(SITE), "{}", "en"], capture_output=True, text=True, encoding="utf-8")
        if done.returncode != 0 or not done.stdout.startswith("{"):
            raise AssertionError(done.stderr or done.stdout)
        OUT = json.loads(done.stdout)
    return OUT


def html_header(headers: object) -> bool:
    lines = headers if isinstance(headers, list) else str(headers).splitlines()
    return [line for line in lines if line.lower().startswith("content-type:")] == ["Content-Type: text/html; charset=UTF-8"]


class Passwords(unittest.TestCase):
    def test_auth04_wordpress_reset_keeps_its_link_and_recipient_with_the_drawn_subject(self) -> None:
        mail = run()["reset"]
        self.assertEqual(("mariam@example.com", "Reset your password"), (mail["to"], mail["subject"]))
        self.assertIn('href="https://store.test/wp-login.php?login=login7&amp;key=K3yAb&amp;action=rp&amp;wp_lang=en_US&amp;for=7en"', mail["message"])
        self.assertIn("Reset your password.", text(mail["message"]))
        self.assertIn("Hello Mariam.", text(mail["message"]))
        self.assertTrue(html_header(mail["headers"]))

    def test_auth04_the_html_goes_with_its_plain_part(self) -> None:
        for name in ("reset", "set", "password", "erase", "signin"):
            mail = run()[name]
            self.assertTrue(mail["alt"].strip(), name)
            self.assertNotIn("<", mail["alt"], name)

    def test_edge_no_core_link_leaves_the_email_alone(self) -> None:
        self.assertEqual("no link here", run()["nolink"]["message"])

    def test_auth16_set_password_in_the_account_language_with_the_core_link_and_subject(self) -> None:
        mail = run()["set"]
        self.assertIn("تعيين كلمة المرور.", text(mail["message"]))
        self.assertIn("https://store.test/wp-login.php?login=login8&amp;key=Z9&amp;action=rp&amp;for=8ar", mail["message"])
        self.assertEqual("تعيين كلمة المرور", mail["subject"])

    def test_auth04_woocommerce_reset_keeps_its_own_link(self) -> None:
        wc = run()["wc"]
        self.assertIn("https://store.test/my-account/lost-password/?key=WcK3y&amp;id=7&amp;login=login7", wc["html"])
        self.assertIn("https://store.test/my-account/lost-password/?key=WcK3y&id=7&login=login7", wc["plain"])

    def test_auth04_woocommerce_reset_subject_drawn_unless_staff_wrote_one(self) -> None:
        self.assertEqual(["إعادة تعيين كلمة المرور", "Staff words", "core", "Reset your password"], run()["wc_subject"])

    def test_auth04_the_language_is_restored_after_the_letters(self) -> None:
        self.assertEqual("en", run()["lang_after"])


class Letters(unittest.TestCase):
    def test_acct03_password_changed_keeps_other_headers_and_takes_the_drawn_subject(self) -> None:
        mail = run()["password"]
        self.assertIn("Your password was changed.", text(mail["message"]))
        self.assertEqual("Your password was changed", mail["subject"])
        self.assertIn("X-Kept: 1", mail["headers"])
        self.assertTrue(html_header(mail["headers"]))

    def test_ac9_email_changed_never_shows_the_new_address_or_a_placeholder(self) -> None:
        mail = run()["email"]
        self.assertEqual("hash@example.com", mail["to"])
        self.assertEqual("Your email address was changed", mail["subject"])
        self.assertIn("Your email address was changed.", text(mail["message"]))
        self.assertNotIn("new-secret@example.com", mail["message"])
        self.assertNotIn("###", mail["message"])

    def test_ac9_email_changed_greets_with_the_name_before_the_change(self) -> None:
        words = text(run()["old_name"])
        self.assertIn("Hello Maryam.", words)
        self.assertNotIn("Free text", words)
        self.assertNotIn("Mariam", words)

    def test_acct03_change_subjects_in_the_account_language_survive_core_sprintf(self) -> None:
        self.assertEqual("تم تغيير البريد الإلكتروني", run()["email_ar"])
        self.assertNotIn("%", run()["password"]["subject"].replace("%%", ""))

    def test_nfr12a_privacy_confirm_by_request_kind_in_the_owner_language(self) -> None:
        out = run()
        self.assertIn("وصلنا طلب بحذف البيانات الشخصية", text(out["erase"]["message"]))
        self.assertIn("confirm_key=k3y", out["erase"]["message"])
        self.assertTrue(html_header(out["erase"]["headers"]))
        self.assertIn("We received a request for a copy of the personal data", text(out["export"]["message"]))

    def test_nfr12a_privacy_subjects_drawn_by_kind_and_language(self) -> None:
        self.assertEqual([
            ["Confirm your request", "Your data is ready", "core"],
            ["تأكيد الطلب", "بياناتك جاهزة", "core"],
            ["Confirm your request", "core", "Your request is complete"],
            ["تأكيد الطلب", "core", "اكتمل الطلب"],
            ["core", "core", "core"],
        ], run()["subjects"])

    def test_edge_another_request_kind_stays_as_wordpress_wrote_it(self) -> None:
        other = run()["other"]
        self.assertEqual(("core untouched", ""), (other["message"], other["headers"]))
        self.assertEqual("core untouched", run()["erased_other"])

    def test_acct13_data_ready_with_the_expiry_from_the_lifetime_in_seconds(self) -> None:
        ready = run()["ready"]
        due = datetime.fromtimestamp(time.time() + 259200, tz=timezone.utc)
        self.assertIn(f"The link expires on {due.day} {due.strftime('%B')} {due.year}.", text(ready["message"]))
        self.assertIn('href="https://store.test/exports/file-abc.zip"', ready["message"])
        self.assertEqual(["X-Kept: 1", "Content-Type: text/html; charset=UTF-8"], ready["headers"])

    def test_acct13_request_complete(self) -> None:
        self.assertIn("اكتمل الطلب.", text(run()["erased"]["message"]))


class SignIn(unittest.TestCase):
    def test_auth12_the_sign_in_link_goes_as_drawn_html(self) -> None:
        mail = run()["signin"]
        self.assertEqual(("mariam@example.com", "Your sign-in link"), (mail["to"], mail["subject"]))
        self.assertTrue(html_header(mail["headers"]))
        self.assertIn("mizzey_sign_in=tok40&amp;mizzey_user=7", mail["message"])
        self.assertIn("This link works once and expires in 15 minutes.", text(mail["message"]))
        self.assertIn("mizzey_sign_in=tok40&mizzey_user=7", mail["alt"])


if __name__ == "__main__":
    unittest.main()
