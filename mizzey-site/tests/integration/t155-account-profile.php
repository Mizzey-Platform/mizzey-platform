<?php
/**
 * t155: specs/069 AC-2, FR-011/012; specs/068 FR-007. Synthetic users, real HTTP POSTs, both locales.
 * @package MizzeySite\Tests\Integration
 */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\EmailChange;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\VerificationOnRegistration;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

function t155_http(string $url, array $cookies, ?array $fields = null, bool $json = false): array
{
    $headers = $json ? ['X-Mizzey-In-Place' => '1', 'Accept' => 'application/json'] : [];
    $answer = two_factor_http(null === $fields ? 'GET' : 'POST', $url, $fields ?? [], sign_in_jar($cookies), $headers);
    if ('' !== $answer['location']) {
        $answer = two_factor_http('GET', $answer['location'], [], sign_in_jar($answer['cookies']), $headers);
    }
    if ($json) {
        $data = json_decode($answer['body'], true);
        $answer['json'] = $data;
        $answer['body'] = is_array($data) ? ($data['html'] ?? '') : '';
    }
    return $answer;
}

/** A control's value, regardless of the shared component's attribute order. */
function t155_value(string $html, string $name): string
{
    if (preg_match('/<input[^>]*name="' . preg_quote($name, '/') . '"[^>]*>/', $html, $tag)
        && preg_match('/value="([^"]*)"/', $tag[0], $value)) {
        return html_entity_decode($value[1], ENT_QUOTES);
    }
    return '';
}

function t155_fields(string $html, string $email): array
{
    return ['action' => 'save_account_details', 'save_account_details' => 'Save changes',
        'save-account-details-nonce' => two_factor_field($html, 'save-account-details-nonce'),
        'account_first_name' => 'Nour', 'account_last_name' => 'Hassan', 'account_display_name' => 'Nour H',
        'billing_phone' => '01015515515', 'account_email' => $email,
        'password_current' => '', 'password_1' => '', 'password_2' => ''];
}

/** A message in the page's language, from the shipped Arabic catalogue. */
function t155_say(string $lang, string $text): string
{
    static $catalogue = null;
    $catalogue ??= require dirname(__DIR__, 2) . '/languages/mizzey-site-ar.l10n.php';
    return 'ar' === $lang ? (string) ($catalogue['messages'][$text] ?? $text) : $text;
}

/** The hub notice's link label. */
function t155_hub_link(string $html): string
{
    return preg_match('/data-mizzey-profile-missing.*?<a[^>]*>(.*?)<\/a>/s', $html, $m) ? trim(wp_strip_all_tags($m[1])) : '';
}

/** A plain form POST from another site (no in-place header), followed like a browser would. */
function t155_foreign(string $url, array $cookies, array $fields): array
{
    $answer = two_factor_http('POST', $url, $fields, sign_in_jar($cookies), ['Origin' => 'https://evil.example']);
    return '' === $answer['location'] ? $answer : two_factor_http('GET', $answer['location'], [], sign_in_jar($answer['cookies']));
}

/** Whether the control with this id is marked invalid (every field keeps an empty `-message` line, so that id proves nothing). */
function t155_invalid(string $html, string $id): bool
{
    return (bool) preg_match('/<(?:input|textarea)(?=[^>]*\bid="' . preg_quote($id, '/') . '")(?=[^>]*aria-invalid="true")[^>]*>/', $html);
}

/** On failure, what the page marked: the invalid fields' ids and the form notice. */
function t155_marks(string $html): string
{
    preg_match_all('/id="([^"]+)"[^>]*aria-invalid="true"|aria-invalid="true"[^>]*id="([^"]+)"/', $html, $m);
    preg_match_all('/id="([^"]+-message)"[^>]*>([^<]+)</', $html, $msg);
    return ' [' . implode(',', array_filter(array_merge($m[1], $m[2]))) . '; ' . implode(' | ', array_map(static fn ($a, $b) => "$a=$b", $msg[1], $msg[2]))
        . (str_contains($html, 'data-mizzey-profile-notice') ? '; notice' : '') . ']';
}

function t155_cookie(int $id): \WP_Http_Cookie
{
    $token = \WP_Session_Tokens::get_instance($id)->create(time() + HOUR_IN_SECONDS);
    return new \WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($id, time() + HOUR_IN_SECONDS, 'logged_in', $token)]);
}

function t155_seed(int $id, string $email, bool $expired = false): void
{
    [$record] = EmailCode::issue(EmailChange::PURPOSE, $email);
    $record['hash'] = hash_hmac('sha256', EmailChange::PURPOSE . '|' . strtolower($email) . '|493817', wp_salt('auth'));
    // Use the service's own record format; the hash is set below from its implementation's public issue contract.
    $record['until'] = $expired ? EmailCode::now() - 1 : EmailCode::now() + 600;
    update_user_meta($id, EmailChange::META, ['email' => $email, 'code' => $record]);
}

run(new Scenario('t155-account-profile', '069 slice 7 and 068 slice 5: own profile, password and email code, EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        EmailCode::forgetNetwork('127.0.0.1');
        $s->on_finish(static fn () => EmailCode::forgetNetwork('127.0.0.1'));
        $plan = ['pages' => []];
        $ownedEmails = [];
        $s->on_finish(static function () use (&$ownedEmails): void {
            global $wpdb;
            foreach ($ownedEmails as $email) { EmailCode::forgetAddress($email); }
        });
        foreach (['en', 'ar'] as $lang) {
            EmailCode::forgetNetwork('127.0.0.1');
            [$user, $password] = two_factor_user($s, 'customer');
            [$other] = two_factor_user($s, 'customer');
            update_user_meta($other->ID, 'billing_phone', '01115515515');
            $email = $user->user_email;
            $new = 't155-' . $lang . '-' . wp_rand() . '@example.invalid';
            $ownedEmails[] = $new;
            $token = \WP_Session_Tokens::get_instance($user->ID)->create(time() + HOUR_IN_SECONDS);
            $cookie = new \WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($user->ID, time() + HOUR_IN_SECONDS, 'logged_in', $token)]);
            $cookies = [$cookie];
            $url = trailingslashit(sign_in_account_url($lang)) . 'edit-account/';
            $page = t155_http($url, $cookies);
            $check(1 === substr_count($page['body'], 'name="save_account_details"')
                && str_contains($page['body'], 'name="billing_phone"') && str_contains($page['body'], 'data-mizzey-strength'), "$lang: one Save, phone and the shared password rules");
            $hub = t155_http(sign_in_account_url($lang), $cookies);
            $check(str_contains($hub['body'], 'data-mizzey-profile-missing') && t155_say($lang, 'Add them') === t155_hub_link($hub['body']), "$lang: missing name and phone notice, link Add them");
            $fields = t155_fields($page['body'], $email);
            $outside = two_factor_http('POST', $url, $fields, $cookies,
                ['X-Mizzey-In-Place' => '1', 'Accept' => 'application/json', 'Origin' => 'https://evil.example']);
            clean_user_cache($user->ID);
            $check(403 === $outside['status'] && '' === get_userdata($user->ID)->first_name, "$lang: cross-origin fetch refused before saving");
            $notListed = t155_http(trailingslashit(sign_in_account_url($lang)) . 'orders/', $cookies, null, true);
            $check('navigate' === ($notListed['json']['kind'] ?? '') && '' === $notListed['body'], "$lang: an endpoint outside the allow-list returns no account markup");
            $invalidNonce = $fields; $invalidNonce['save-account-details-nonce'] = 'not-a-nonce';
            t155_http($url, $cookies, $invalidNonce);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name, "$lang: a wrong nonce cannot save");
            $plain = t155_foreign($url, $cookies, $fields);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && str_contains($plain['body'], 'data-mizzey-profile-notice')
                && str_contains($plain['body'], esc_html(t155_say($lang, CodeStep::noticeMessage('retry')))) && str_contains($plain['body'], 'name="account_email"'),
                "$lang: a plain POST from another origin saves nothing and shows the form with the retry notice");
            $foreign = t155_http($url, []);
            $check(! str_contains($foreign['body'], 'name="account_email"') && ! str_contains($foreign['body'], $email), "$lang: signed-out page reveals no account details");
            $bad = $fields;
            $bad['password_current'] = 'Wrong155'; $bad['password_1'] = $bad['password_2'] = 'New155Password!';
            $answer = t155_http($url, $cookies, $bad, true);
            $check('card' === ($answer['json']['kind'] ?? '') && 1 === substr_count($answer['body'], 'aria-invalid="true"')
                && str_contains($answer['body'], 'id="password_current"') && '' === t155_value($answer['body'], 'password_current')
                && 'New155Password!' === t155_value($answer['body'], 'password_1')
                && 'New155Password!' === t155_value($answer['body'], 'password_2'), "$lang: wrong current password alone marked and emptied, new values kept in place");
            $bad['password_current'] = $password; $bad['password_1'] = $bad['password_2'] = 'password123';
            $answer = t155_http($url, $cookies, $bad);
            $check(str_contains($answer['body'], 'id="password_1-message"') && str_contains($answer['body'], 'aria-invalid="true"')
                && ! wp_check_password('password123', get_userdata($user->ID)->user_pass), "$lang: no-script weak password refused by server");
            $bad = $fields; $bad['billing_phone'] = '01115515515';
            $answer = t155_http($url, $cookies, $bad);
            $catalogue = require dirname(__DIR__, 2) . '/languages/mizzey-site-ar.l10n.php';
            $phoneInUse = 'This mobile number is already used by another account.';
            if ('ar' === $lang) { $phoneInUse = $catalogue['messages'][$phoneInUse]; }
            $check(str_contains($answer['body'], 'id="billing_phone-message"') && str_contains($answer['body'], 'aria-invalid="true"')
                && str_contains($answer['body'], esc_html($phoneInUse)) && PhoneSignIn::holder('01115515515') === $other->ID,
                "$lang: another customer's phone refused in the same words as sign-up");
            $bad = $fields; $bad['password_1'] = 'New155Password!'; $bad['password_2'] = 'Different155Password!';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(2 === substr_count($answer['body'], 'aria-invalid="true"'), "$lang: missing current password and mismatched confirmation both marked");
            $bad = $fields; $bad['account_first_name'] = ''; $bad['account_email'] = 'not-an-email';
            $answer = t155_http($url, $cookies, $bad);
            $check(2 === substr_count($answer['body'], 'aria-invalid="true"') && ! str_contains($answer['body'], 'woocommerce-error'), "$lang: required fields have messages with no summary");
            $bad = $fields; $bad['account_email'] = $other->user_email;
            $answer = t155_http($url, $cookies, $bad, true);
            $check(1 === substr_count($answer['body'], 'aria-invalid="true"') && t155_invalid($answer['body'], 'account_email')
                && str_contains($answer['body'], esc_html(t155_say($lang, 'This email address is already registered.'))), "$lang: an email another account uses is refused at Email with 068's words");
            $bad = $fields; $bad['account_display_name'] = 'shown-' . $lang . '@example.invalid';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(1 === substr_count($answer['body'], 'aria-invalid="true"') && t155_invalid($answer['body'], 'account_display_name')
                && ! t155_invalid($answer['body'], 'account_email') && ! str_contains($answer['body'], 'data-mizzey-profile-notice')
                && str_contains($answer['body'], esc_html(t155_say($lang, 'Use a name here, not an email address.'))), "$lang: a display name that is an email is marked at Display name, not Email" . t155_marks($answer['body']));
            $fields['user_id'] = $other->ID;
            $answer = t155_http($url, $cookies, $fields, true);
            clean_user_cache($user->ID);
            $saved = get_userdata($user->ID);
            $check('Nour' === $saved->first_name && 'Hassan' === $saved->last_name && 'Nour H' === $saved->display_name
                && PhoneSignIn::holder('01015515515') === $user->ID && '' === get_userdata($other->ID)->first_name, "$lang: names, display name and sign-in phone saved for the current user only");
            $hub = t155_http(sign_in_account_url($lang), $cookies);
            $check(! str_contains($hub['body'], 'data-mizzey-profile-missing'), "$lang: completion notice disappears");
            // Finding 1: a customer whose own saved number is held for sign-in by another account still saves.
            [$third, $thirdPassword] = two_factor_user($s, 'customer');
            update_user_meta($third->ID, 'billing_phone', '01115515515');
            $thirdCookies = [t155_cookie($third->ID)];
            $thirdPage = t155_http($url, $thirdCookies);
            $thirdNew = 't155-third-' . $lang . '-' . wp_rand() . '@example.invalid'; $ownedEmails[] = $thirdNew;
            $thirdFields = t155_fields($thirdPage['body'], $thirdNew);
            $thirdFields['billing_phone'] = '01115515515'; $thirdFields['account_display_name'] = 'Third ' . $lang;
            $thirdFields['password_current'] = $thirdPassword; $thirdFields['password_1'] = $thirdFields['password_2'] = 'Third155Password!';
            $answer = t155_http($url, $thirdCookies, $thirdFields, true);
            clean_user_cache($third->ID);
            $check('Third ' . $lang === get_userdata($third->ID)->display_name && wp_check_password('Third155Password!', get_userdata($third->ID)->user_pass, $third->ID)
                && PhoneSignIn::holder('01115515515') === $other->ID && '01115515515' === get_user_meta($third->ID, 'billing_phone', true),
                "$lang: an unchanged saved phone held by another account is not judged again; name and password save");
            $check($thirdNew === EmailChange::pending($third->ID) && str_contains($answer['body'], 'data-mizzey-profile-success')
                && str_contains($answer['body'], '<strong>' . esc_html(t155_say($lang, 'Your password is changed.')) . '</strong><span>' . esc_html(t155_say($lang, 'Use your new password the next time you sign in.')) . '</span>')
                && str_contains($answer['body'], 'data-mizzey-code'), "$lang: a password and an email changed in one save are both acknowledged");
            EmailChange::cancel($third->ID);
            // The lookup limit (10 in 15 minutes for a network): past it any new number reads as invalid.
            WindowCounter::write('email_code_' . substr(wp_hash('lookup|127.0.0.1'), 0, 32), EmailCode::PER_NETWORK, EmailCode::now() + EmailCode::NETWORK_WINDOW);
            $page = t155_http($url, $cookies);
            $bad = t155_fields($page['body'], $email); $bad['billing_phone'] = '01215515515';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(t155_invalid($answer['body'], 'billing_phone') && str_contains($answer['body'], esc_html(t155_say($lang, 'Please enter a mobile number such as 01012345678.')))
                && '01015515515' === get_user_meta($user->ID, 'billing_phone', true), "$lang: past the lookup limit an unused number reads as invalid");
            EmailCode::forgetNetwork('127.0.0.1');
            foreach (['first_name', 'billing_phone'] as $missing) {
                $before = get_user_meta($user->ID, $missing, true);
                delete_user_meta($user->ID, $missing);
                $hub = t155_http(sign_in_account_url($lang), $cookies);
                $label = t155_say($lang, 'first_name' === $missing ? 'Add name' : 'Add phone number');
                $check(str_contains($hub['body'], 'data-mizzey-profile-missing') && $label === t155_hub_link($hub['body']), "$lang: notice for missing $missing alone names it");
                update_user_meta($user->ID, $missing, $before);
            }
            $fields['account_email'] = $new;
            $fields['account_first_name'] = 'Changed';
            $answer = t155_http($url, $cookies, $fields, true);
            clean_user_cache($user->ID);
            $check($email === get_userdata($user->ID)->user_email && 'Changed' === get_userdata($user->ID)->first_name
                && $new === EmailChange::pending($user->ID) && str_contains($answer['body'], 'data-mizzey-code'), "$lang: other details save but email waits for its code");
            $outsider = t155_http($url, [new \WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($other->ID, time() + HOUR_IN_SECONDS, 'logged_in')])]);
            $check(! str_contains($outsider['body'], CodeStep::mask($new)), "$lang: another account never sees the pending address");
            $codeFields = static fn (string $html, string $do, string $code = ''): array => [CodeStep::DO => $do, CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field($html, CodeStep::NONCE)];
            $beforeCode = EmailChange::record($user->ID);
            $invalidCodeNonce = $codeFields($answer['body'], 'confirm', '493817'); $invalidCodeNonce[CodeStep::NONCE] = 'not-a-nonce';
            $answer = t155_http($url, $cookies, $invalidCodeNonce, true);
            $check($beforeCode === EmailChange::record($user->ID), "$lang: a wrong code nonce cannot spend a try or change email");
            $plain = t155_foreign($url, $cookies, $codeFields($answer['body'], 'confirm', '493817'));
            $check($beforeCode === EmailChange::record($user->ID) && str_contains($plain['body'], 'data-mizzey-code-notice="retry"'),
                "$lang: a plain code POST from another origin spends nothing and shows the step with the retry notice");
            $ordersUrl = trailingslashit(sign_in_account_url($lang)) . 'orders/';
            $elsewhere = t155_http($ordersUrl, $cookies, $codeFields($answer['body'], 'confirm', '493817'), true);
            $plainElsewhere = t155_http($ordersUrl, $cookies, $codeFields($answer['body'], 'confirm', '493817'));
            clean_user_cache($user->ID);
            $check($beforeCode === EmailChange::record($user->ID) && $email === get_userdata($user->ID)->user_email
                && ! str_contains($elsewhere['body'], 'data-mizzey-code') && ! str_contains($plainElsewhere['body'], 'data-mizzey-code'),
                "$lang: a code posted to an endpoint outside the allow-list is refused");
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'resend'), true);
            $check($beforeCode === EmailChange::record($user->ID) && str_contains($answer['body'], 'data-mizzey-code-notice="sent"'),
                "$lang: resend in place observes the service wait without issuing another code");
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'cancel'), true);
            $check(null === EmailChange::pending($user->ID) && str_contains($answer['body'], 'name="account_email"')
                && $email === get_userdata($user->ID)->user_email, "$lang: use a different email cancels in place and retains the old address");
            // Finding 2: a request the limits hold back opens the step as sign-up does, never as expired.
            $answer = t155_http($url, $cookies, t155_fields($answer['body'], $new), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="default"') && ! str_contains($answer['body'], 'data-mizzey-code-state="expired"')
                && $new === EmailChange::pending($user->ID) && null === EmailChange::record($user->ID)['code'], "$lang: the same address again within 60 seconds opens the step, not expired");
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'cancel'), true);
            WindowCounter::write('email_code_' . substr(wp_hash('network|127.0.0.1'), 0, 32), EmailCode::PER_NETWORK, EmailCode::now() + EmailCode::NETWORK_WINDOW);
            $limited = 't155-limited-' . $lang . '-' . wp_rand() . '@example.invalid'; $ownedEmails[] = $limited;
            $answer = t155_http($url, $cookies, t155_fields($answer['body'], $limited), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="default"') && ! str_contains($answer['body'], 'data-mizzey-code-state="expired"')
                && $limited === EmailChange::pending($user->ID) && null === EmailChange::record($user->ID)['code'], "$lang: the eleventh request from one network opens the step, not expired");
            EmailCode::forgetNetwork('127.0.0.1');
            EmailChange::cancel($user->ID);
            // Seed a known code using the same HMAC as EmailCode; never obtain a real sent code from mail or logs.
            t155_seed($user->ID, $new);
            $answer = t155_http($url, $cookies);
            // 069 slice 7 design fixes, items 4 and 9: the card's eyebrow, no page title above it, the account board's words.
            $say = static fn (string $text): string => esc_html('ar' === $lang ? t155_say($lang, "email change\x04" . $text) : $text);
            $check(str_contains($answer['body'], '<p class="mizzey-code-step__eyebrow">' . esc_html(t155_say($lang, 'Profile and password')) . '</p>')
                && ! str_contains($answer['body'], 'class="mizzey-account__title"')
                && str_contains($answer['body'], $say('Check your email') . '</h1>') && str_contains($answer['body'], $say('Use a different email') . '</button>')
                && str_contains($answer['body'], explode('%s', $say('Send a new code in %s'))[0])
                && ('en' === $lang || (str_contains($answer['body'], 'تحقّق من بريدك') && str_contains($answer['body'], 'استخدام بريد آخر') && str_contains($answer['body'], 'خلال'))),
                "$lang: the email change's code step names the page in its card, with the account board's words");
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'confirm', '111111'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-notice="wrong"'), "$lang: wrong code");
            t155_seed($user->ID, $new, true);
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'confirm', '493817'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="expired"'), "$lang: expired code");
            t155_seed($user->ID, $new);
            for ($i = 0; $i < 5; $i++) { $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'confirm', '111111'), true); }
            $check(str_contains($answer['body'], 'data-mizzey-code-state="locked"') && $email === get_userdata($user->ID)->user_email, "$lang: fifth wrong code locks without changing email");
            global $wpdb;
            $wpdb->delete($wpdb->options, ['option_name' => WindowCounter::PREFIX . ('email_code_' . substr(wp_hash('lock|' . strtolower($new)), 0, 32))]);
            t155_seed($user->ID, $new);
            $answer = t155_http($url, $cookies);
            $answer = t155_http($url, $cookies, $codeFields($answer['body'], 'confirm', '493817'));
            clean_user_cache($user->ID);
            $check($new === get_userdata($user->ID)->user_email && VerificationOnRegistration::verified($user->ID)
                && str_contains($answer['body'], 'name="account_email"'), "$lang: no-script right code changes email, keeps verification and session");
            $fields = t155_fields($answer['body'], $new);
            $fields['password_current'] = $password; $fields['password_1'] = $fields['password_2'] = 'New155Password!';
            $answer = t155_http($url, $cookies, $fields, true);
            $cookies = $answer['cookies'];
            clean_user_cache($user->ID);
            $check(wp_check_password('New155Password!', get_userdata($user->ID)->user_pass, $user->ID)
                && str_contains($answer['body'], 'name="account_email"'), "$lang: password changes and session stays signed in");
            $hostile = t155_fields($answer['body'], $new); $hostile['account_display_name'] = '\"><img src=x onerror=alert(155)>';
            $hostile['account_first_name'] = '';
            $answer = t155_http($url, $cookies, $hostile);
            $check(! str_contains($answer['body'], '<img src=x'), "$lang: hostile values escaped");
            // A separate customer per browser lane avoids state sharing and permits a real code confirmation.
            foreach (['chromium', 'webkit'] as $engine) {
                foreach ([390, 1440] as $width) {
                    [$browserUser, $browserPassword] = two_factor_user($s, 'customer');
                    $expires = time() + HOUR_IN_SECONDS;
                    $session = \WP_Session_Tokens::get_instance($browserUser->ID)->create($expires);
                    $target = 't155-browser-' . $browserUser->ID . '@example.invalid'; $ownedEmails[] = $target;
                    t155_seed($browserUser->ID, $target);
                    $lane = ['url' => $url, 'lang' => $lang, 'engine' => $engine, 'width' => $width, 'password' => $browserPassword, 'email' => $browserUser->user_email,
                        'hub' => sign_in_account_url($lang), 'labels' => ['both' => t155_say($lang, 'Add them'), 'phone' => t155_say($lang, 'Add phone number')],
                        'cookie' => ['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($browserUser->ID, $expires, 'logged_in', $session), 'url' => home_url('/')], 'states' => []];
                    foreach (['expired', 'locked'] as $state) {
                        [$stateUser] = two_factor_user($s, 'customer');
                        $target = 't155-' . $state . '-' . $stateUser->ID . '@example.invalid'; $ownedEmails[] = $target;
                        t155_seed($stateUser->ID, $target, 'expired' === $state);
                        if ('locked' === $state) {
                            for ($i = 0; $i < 5; $i++) { EmailChange::confirm($stateUser->ID, '111111'); }
                        }
                        $stateToken = \WP_Session_Tokens::get_instance($stateUser->ID)->create($expires);
                        $lane['states'][$state] = ['name' => LOGGED_IN_COOKIE,
                            'value' => wp_generate_auth_cookie($stateUser->ID, $expires, 'logged_in', $stateToken), 'url' => home_url('/')];
                    }
                    $plan['pages'][] = $lane;
                }
            }
            delete_user_meta($user->ID, 'billing_phone');
            delete_user_meta($other->ID, 'billing_phone');
        }
        $file = wp_tempnam('t155-plan'); file_put_contents($file, wp_json_encode($plan));
        $output = []; $code = 0;
        exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/account-profile.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        wp_delete_file($file);
        $check(0 === $code && str_contains(implode("\n", $output), '"pass":true'), 'browser: ' . implode(' | ', array_slice($output, -12)));
        return $ok;
    }
);
