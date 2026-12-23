"""The real staff mail classes for a PHP harness that stands in for WordPress itself.

A harness puts this after its own stand-ins: only what it left out is added, then the real classes are loaded, so what a
sender tells its notice and what the notice says are tested together. English only; both languages are in
test_staff_emails.
"""
from pathlib import Path

EMAILS = (Path(__file__).resolve().parents[2] / "mizzey-site" / "src" / "Emails").as_posix()

REAL_STAFF_MAIL = r"""
foreach ([
    '__' => '($s, $d = "") { return $s; }', '_x' => '($s, $c = "", $d = "") { return $s; }',
    '_n' => '($one, $many, $n, $d = "") { return $n == 1 ? $one : $many; }', '_nx' => '($one, $many, $n, $c = "", $d = "") { return $n == 1 ? $one : $many; }',
    'translate' => '($s, $d = "") { return $s; }',
    'esc_html' => '($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }', 'esc_attr' => '($s) { return esc_html($s); }', 'esc_url' => '($s) { return esc_html($s); }',
    'esc_html__' => '($s, $d = "") { return esc_html($s); }', 'esc_attr__' => '($s, $d = "") { return esc_html($s); }', 'esc_html_x' => '($s, $c = "", $d = "") { return esc_html($s); }',
    'wp_strip_all_tags' => '($s) { return trim(strip_tags((string) $s)); }', 'number_format_i18n' => '($n, $d = 0) { return number_format((float) $n, $d); }',
    'plugins_url' => '($path = "", $file = "") { return "https://store.invalid/" . $path; }', 'home_url' => '($path = "") { return "https://store.invalid" . $path; }',
    'get_user_by' => '($field, $value) { return false; }', 'user_can' => '($user, $ability) { return false; }',
] as $name => $code) {
    if (! function_exists($name)) { eval("function {$name}{$code}"); }
}
if (! class_exists('WP_User')) { eval('class WP_User { public int $ID = 0; public string $locale = ""; }'); }
eval('namespace MizzeySite\Signups; final class Welcome { public static function during(string $language, callable $do) { return $do(); } }');
eval('namespace MizzeySite\I18n; final class LanguagePreference { public static function valid($l): ?string { return in_array($l, ["en", "ar"], true) ? $l : null; } }');
if (! class_exists('MizzeySite\Security\StaffActivityLog')) { eval('namespace MizzeySite\Security; final class StaffActivityLog { public static function isStaff($u): bool { return true; } }'); }
/** The plain part a notice goes out with; its HTML part must be there too. */
function mz_plain(string $html): string {
    $mailer = new class { public string $Body = ''; public string $AltBody = ''; public function isHTML($on) {} };
    $mailer->Body = $html;
    \MizzeySite\Emails\StaffMail::alternative($mailer);
    return str_starts_with($html, '<!DOCTYPE html>') ? $mailer->AltBody : 'NOT HTML: ' . $html;
}
foreach (['Layout', 'SafeSend', 'StaffWords', 'StaffMail'] as $class) { require_once 'EMAILS_DIR/' . $class . '.php'; }
""".replace("EMAILS_DIR", EMAILS)
