<?php
/**
 * t155: specs/069 AC-2, FR-011/012; specs/068 FR-007. Synthetic users, real HTTP POSTs, both locales.
 * @package MizzeySite\Tests\Integration
 */
namespace MizzeySite\Tests\Integration;

use MizzeySite\Accounts\CodeOutcome;
use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\EmailChange;
use MizzeySite\Accounts\EmailCode;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\MarketingConsent;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\Profile;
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
        $answer['raw'] = $answer['body'];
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

/** One card's form as the page posts it (C1-Profile-Reorganised: each card is its own form, named by its card field). */
function t155_fields(string $html, string $email, string $card = 'details'): array
{
    return ['action' => 'save_account_details', 'save_account_details' => '1', Profile::CARD => $card,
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
/** Emails from Mizzey: the switch alone saves the news choice, in place and without script, and touches nothing else. */
function t155_news(string $url, array $cookies, int $id, string $lang, callable $check): void
{
    $before = get_userdata($id)->first_name;
    $page = t155_http($url, $cookies);
    $news = ['action' => 'save_account_details', 'save-account-details-nonce' => two_factor_field($page['body'], 'save-account-details-nonce'),
        Profile::CARD => 'news', Profile::NEWS => 'on', 'account_first_name' => 'Smuggled'];
    $answer = t155_http($url, $cookies, $news, true);
    clean_user_cache($id);
    $check(MarketingConsent::given($id) && 'profile' === (get_user_meta($id, MarketingConsent::META, true)['source'] ?? '')
        && 1 === preg_match('~aria-checked="true"[^>]*name="' . Profile::NEWS . '" value="off"~', $answer['body'])
        && str_contains($answer['body'], '<span>' . esc_html(t155_say($lang, 'Saved')) . '</span>') && $before === get_userdata($id)->first_name,
        "$lang: the news switch saves on in place, says Saved and changes nothing else");
    $news[Profile::NEWS] = 'off';
    $answer = t155_http($url, $cookies, $news);
    clean_user_cache($id);
    $check(! MarketingConsent::given($id) && 1 === preg_match('~aria-checked="false"[^>]*name="' . Profile::NEWS . '" value="on"~', $answer['body'])
        && 1 === preg_match('~aria-checked="false"~', t155_http($url, $cookies)['body']), "$lang: without script the switch saves off and the page shows it off");
}

/**
 * An account Google sign-in made has no password the shopper knows: "Set a password" asks for the new one twice, never
 * the current one, and the mark ends once it is set. The mark follows Google's own steps (a new customer, then its
 * subject), and any password set later ends it.
 */
function t155_no_password(Scenario $s, string $url, string $lang, callable $check): void
{
    [$google] = two_factor_user($s, 'customer');
    $s->on_finish(static fn () => t155_counters($google->ID));
    delete_user_meta($google->ID, Profile::NO_PASSWORD);
    do_action('woocommerce_created_customer', $google->ID, [], false);
    update_user_meta($google->ID, GoogleSignIn::SUBJECT, 't155-' . $google->ID);
    $marked = Profile::noPassword($google->ID);
    $cookies = [t155_cookie($google->ID)];
    $page = t155_http($url, $cookies);
    $check($marked && str_contains($page['body'], esc_html(t155_say($lang, 'Set a password'))) && ! str_contains($page['body'], 'id="password_current"')
        && str_contains($page['body'], esc_html(t155_say($lang, 'You signed up with Google, so this account has no password yet. Setting one lets you sign in with your email too.'))),
        "$lang: a Google-made account is offered Set a password, without the current one");
    $fields = t155_fields($page['body'], $google->user_email, 'password');
    $fields['password_current'] = 'ignored'; $fields['password_1'] = 'Google155Bright!'; $fields['password_2'] = 'Google155Other!';
    $answer = t155_http($url, $cookies, $fields, true);
    $check(t155_invalid($answer['body'], 'password_2') && ! t155_invalid($answer['body'], 'password_current')
        && str_contains($answer['body'], esc_html(t155_say($lang, 'The two passwords don’t match.'))), "$lang: Set a password refuses two passwords that differ, under Confirm");
    $fields['password_2'] = 'Google155Bright!';
    $answer = t155_http($url, $cookies, $fields, true);
    clean_user_cache($google->ID);
    $check(wp_check_password('Google155Bright!', get_userdata($google->ID)->user_pass, $google->ID) && ! Profile::noPassword($google->ID)
        && str_contains($answer['body'], esc_html(t155_say($lang, 'Your password is changed.'))), "$lang: Set a password saves without the current one and ends the mark");
    update_user_meta($google->ID, Profile::NO_PASSWORD, '1');
    wp_set_password('Google155Reset!', $google->ID);
    $check(! Profile::noPassword($google->ID), "$lang: any password set ends the mark");
}

/**
 * Sends a card's in-place POST while this process holds the account's lock, runs $meanwhile once the request waits on
 * that lock, then releases it and returns the request's answer body.
 */
function t155_while_held(string $url, array $cookies, array $fields, int $id, callable $meanwhile): string
{
    global $wpdb;
    EmailChange::hold($id);
    $handle = curl_init($url);
    curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
        // WooCommerce answers the save with a redirect; the page it leads to is the in-place answer.
        CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEFILE => '',
        CURLOPT_COOKIE => implode('; ', array_map(static fn ($c): string => $c->name . '=' . $c->value, $cookies)),
        CURLOPT_HTTPHEADER => ['X-Mizzey-In-Place: 1', 'Accept: application/json']]);
    $multi = curl_multi_init();
    curl_multi_add_handle($multi, $handle);
    $running = 1;
    $waiting = false;
    $until = microtime(true) + 20;
    try {
        while (! $waiting && $running && microtime(true) < $until) {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);
            foreach ($wpdb->get_results('SHOW FULL PROCESSLIST', ARRAY_A) as $thread) {
                $waiting = $waiting || (str_contains((string) $thread['Info'], 'GET_LOCK') && str_contains((string) $thread['Info'], "account_$id'"));
            }
        }
        if ($waiting) { $meanwhile(); }
    } finally {
        EmailChange::release($id);
    }
    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.1);
    } while ($running);
    $body = (string) curl_multi_getcontent($handle);
    curl_multi_remove_handle($multi, $handle);
    curl_multi_close($multi);
    $data = json_decode($body, true);

    return $waiting ? (string) ($data['html'] ?? '') : 'never waited on the lock';
}

/** The code review of 19 Dec 2026 (spec 069 FR-011): each finding's own check. */
function t155_review(Scenario $s, string $url, string $lang, callable $check): void
{
    // B1: a password with ' " and \ is hashed as WordPress and WooCommerce read it everywhere else, so it signs in.
    [$google] = two_factor_user($s, 'customer');
    $s->on_finish(static fn () => t155_counters($google->ID));
    do_action('woocommerce_created_customer', $google->ID, [], false);
    update_user_meta($google->ID, GoogleSignIn::SUBJECT, 't155-quote-' . $google->ID);
    $cookies = [t155_cookie($google->ID)];
    $quoted = 'don\'t forget "milk" 1';
    $setPage = t155_http($url, $cookies)['body'];
    // UI review 7: Set a password has Cancel beside Save, which clears what was typed (closes nothing).
    $check(1 === preg_match('~data-mizzey-profile-form="password".*data-mizzey-profile-save.*data-mizzey-profile-cancel="clear"~s', $setPage),
        "$lang: Set a password has a Cancel that clears");
    // UI review 11: the Arabic email helper reads as one sentence, no comma.
    if ('ar' === $lang) {
        $check(str_contains($setPage, 'تسجّل الدخول به ونرسل إليه رسائل طلباتك.'), 'ar: the email helper without the comma');
    }
    $fields = t155_fields($setPage, $google->user_email, 'password');
    $fields['password_1'] = $fields['password_2'] = $quoted;
    $answer = t155_http($url, $cookies, $fields, true);
    $cookies = $answer['cookies'];
    wp_cache_delete($google->ID, 'user_meta'); // The save ran in another process.
    $check(! Profile::noPassword($google->ID) && sign_in_has_session(sign_in_account($lang, $google->user_login, $quoted)),
        "$lang: a password set with quotes signs in with the same password");
    $slashed = 'back\\slash \'q\' "two" 2';
    $fields = t155_fields(t155_http($url, $cookies)['body'], $google->user_email, 'password');
    $fields['password_current'] = $quoted;
    $fields['password_1'] = $fields['password_2'] = $slashed;
    $answer = t155_http($url, $cookies, $fields, true);
    $cookies = $answer['cookies'];
    $check(sign_in_has_session(sign_in_account($lang, $google->user_login, $slashed)), "$lang: a password changed to one with a backslash and quotes signs in");

    [$user, $password] = two_factor_user($s, 'customer');
    $id = $user->ID;
    $s->on_finish(static fn () => t155_counters($id));
    $cookies = [t155_cookie($id)];
    $page = t155_http($url, $cookies);
    // 8: four forms, four nonce fields, no id shared between them.
    $check(4 === substr_count($page['body'], 'name="save-account-details-nonce"') && 0 === substr_count($page['body'], 'id="save-account-details-nonce"'),
        "$lang: the four nonce fields share no id");
    $check(is_protected_meta(Profile::NO_PASSWORD, 'user'), "$lang: the no-password mark is protected meta");
    // Cards other than Password never change the password, whatever they carry.
    foreach (['details', 'signin'] as $card) {
        $carry = t155_fields($page['body'], $user->user_email, $card);
        $carry['billing_phone'] = '';
        $carry['password_current'] = $password;
        $carry['password_1'] = $carry['password_2'] = 'Carried155Password!';
        t155_http($url, $cookies, $carry, true);
        clean_user_cache($id);
        $check(wp_check_password($password, get_userdata($id)->user_pass, $id), "$lang: the $card card carrying passwords changes no password");
    }
    // 6: the password card posted empty asks for the password under its field, without script.
    $empty = t155_fields($page['body'], $user->user_email, 'password');
    $answer = t155_http($url, $cookies, $empty);
    $check(t155_invalid($answer['body'], 'password_1') && str_contains($answer['body'], esc_html(t155_say($lang, 'Choose a password.')))
        && ! str_contains($answer['body'], 'data-mizzey-profile-success') && ! str_contains($answer['body'], 'data-mizzey-profile-notice'),
        "$lang: an empty password card says Choose a password under the field" . t155_marks($answer['body']));
    // 8: a stale nonce refuses on the card that was posted, the password card open.
    $stale = t155_fields($page['body'], $user->user_email, 'password');
    $stale['save-account-details-nonce'] = 'not-a-nonce';
    $answer = t155_http($url, $cookies, $stale, true);
    $check(1 === preg_match('~data-mizzey-profile-card="password"><div[^>]*data-mizzey-profile-notice~', $answer['body'])
        && ! str_contains($answer['body'], 'data-mizzey-profile-opened hidden'), "$lang: a stale nonce is refused on the password card, open");
    // 7: the news card carries on or off; anything else writes no consent record.
    $sentinel = ['given' => false, 'at' => 1, 'source' => 't155'];
    update_user_meta($id, MarketingConsent::META, $sentinel);
    foreach (['maybe', null] as $value) {
        $news = ['action' => 'save_account_details', 'save-account-details-nonce' => two_factor_field($page['body'], 'save-account-details-nonce'), Profile::CARD => 'news'];
        if (null !== $value) { $news[Profile::NEWS] = $value; }
        $answer = t155_http($url, $cookies, $news, true);
        clean_user_cache($id);
        $check($sentinel === get_user_meta($id, MarketingConsent::META, true) && str_contains($answer['body'], 'data-mizzey-profile-notice')
            && ! str_contains($answer['body'], '<span>' . esc_html(t155_say($lang, 'Saved')) . '</span>'),
            "$lang: a news post with " . ($value ?? 'no value') . ' is refused and records nothing');
    }
    // specs/070 FR-011: a first name of 101 is refused and nothing changes; two names of 100 and both as the shown name save.
    $was = get_userdata($id)->display_name;
    $over = ['account_first_name' => str_repeat('n', 101)] + t155_fields(t155_http($url, $cookies)['body'], $user->user_email);
    $answer = t155_http($url, $cookies, $over, true);
    clean_user_cache($id);
    $check(str_contains($answer['body'], 'data-mizzey-profile-notice') && $was === get_userdata($id)->display_name && 101 !== strlen(get_userdata($id)->first_name),
        "$lang: a first name of 101 characters is refused and nothing is saved");
    [$one, $two] = [str_repeat('n', 100), str_repeat('h', 100)];
    $full = ['account_first_name' => $one, 'account_last_name' => $two, 'account_display_name' => "$one $two"]
        + t155_fields(t155_http($url, $cookies)['body'], $user->user_email);
    $answer = t155_http($url, $cookies, $full, true);
    clean_user_cache($id);
    $check("$one $two" === get_userdata($id)->display_name && $one === get_userdata($id)->first_name,
        "$lang: two names of the longest length, shown together, are saved" . t155_marks($answer['body']));
    // 4: only the Sign-in card judges or writes the phone; Personal details saves beside a saved number it would refuse.
    update_user_meta($id, 'billing_phone', '12345');
    $details = t155_fields(t155_http($url, $cookies)['body'], $user->user_email);
    $answer = t155_http($url, $cookies, $details, true);
    clean_user_cache($id);
    $check('Nour' === get_userdata($id)->first_name && '12345' === get_user_meta($id, 'billing_phone', true)
        && str_contains($answer['body'], 'data-mizzey-profile-success="details"'), "$lang: Personal details saves and leaves a saved phone as it is" . t155_marks($answer['body']));
    // 3: a card reads the other cards' values after the account's lock, so a save that waited never writes old ones back.
    update_user_meta($id, 'billing_phone', '');
    $signin = t155_fields(t155_http($url, $cookies)['body'], $user->user_email, 'signin');
    $signin['billing_phone'] = '';
    $body = t155_while_held($url, $cookies, $signin, $id, static function () use ($id): void {
        update_user_meta($id, 'first_name', 'Newer');
        clean_user_cache($id);
    });
    clean_user_cache($id);
    $check('Newer' === get_userdata($id)->first_name && str_contains($body, 'data-mizzey-profile-success="signin"'),
        "$lang: a Sign-in save that waited on the lock keeps the name saved meanwhile" . ('' === $body || str_contains($body, 'never') ? " ($body)" : ''));
    // A verified account with its own password keeps it when it links Google, and is not marked.
    [$verified, $own] = two_factor_user($s, 'customer');
    wc_get_container()->get('\\Automattic\\WooCommerce\\Internal\\CustomerEmailVerification\\EmailVerificationService')->mark_verified($verified->ID);
    // The link comes in a later request than the account was made in (wp_insert_user sets its password in this one).
    (new \ReflectionProperty(Profile::class, 'fresh'))->setValue(null, []);
    $linked = GoogleSignIn::account(['sub' => 't155-verified-' . $verified->ID, 'email' => $verified->user_email, 'email_verified' => true, 'hd' => 'example.invalid']);
    clean_user_cache($verified->ID);
    $check($linked instanceof \WP_User && $linked->ID === $verified->ID && ! Profile::noPassword($verified->ID)
        && wp_check_password($own, get_userdata($verified->ID)->user_pass, $verified->ID), "$lang: a verified account that links Google keeps its password and is not marked");
}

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
    update_user_meta($id, EmailChange::META, ['id' => wp_generate_uuid4(), 'email' => $email, 'code' => $record]);
}

function t155_code(string $html, string $do, string $code = ''): array
{
    return [CodeStep::DO => $do, CodeStep::FIELD => $code, CodeStep::NONCE => two_factor_field($html, CodeStep::NONCE),
        'mizzey_change_id' => two_factor_field($html, 'mizzey_change_id')];
}

function t155_counters(int $id): void
{
    foreach (['save', 'password', 'send', 'confirm', 'cancel'] as $action) {
        WindowCounter::forget("profile_{$action}_user_$id");
        foreach (T155_LOOPBACK as $network) {
            WindowCounter::forget("profile_{$action}_network_" . wp_hash($network));
        }
    }
}

/** The loopback addresses a request from the scenario can arrive from. */
const T155_LOOPBACK = ['127.0.0.1', '::1'];

/** Spends EmailCode's per-network allowance of one kind (lookup or network) for every loopback address. */
function t155_spend(string $kind): void
{
    foreach (T155_LOOPBACK as $address) {
        $network = \MizzeySite\Security\VisitorAddress::network($address); // An IPv6 address counts as its /64 (spec 070).
        WindowCounter::write('email_code_' . substr(wp_hash("$kind|$network"), 0, 32), EmailCode::PER_NETWORK, EmailCode::now() + EmailCode::NETWORK_WINDOW);
    }
}

/** Clears EmailCode's per-network counters for every loopback address. */
function t155_forget_network(): void
{
    foreach (T155_LOOPBACK as $address) {
        EmailCode::forgetNetwork($address);
        PasswordRules::forgetNetwork($address);
    }
}

/** Fills (or empties) one action's counters for the scope's keys to their limit. */
function t155_fill(string $action, array $keys, bool $full = true): void
{
    foreach ($keys as $scope) {
        $key = "profile_{$action}_$scope";
        if (! $full) {
            WindowCounter::forget($key);
            continue;
        }
        $own = 'password' === $action ? Profile::LIMIT_PASSWORD : Profile::LIMIT_ACCOUNT;
        WindowCounter::write($key, str_starts_with($scope, 'user_') ? $own : Profile::LIMIT_NETWORK, time() + Profile::WINDOW);
    }
}

function t155_limits(string $url, array $cookies, int $id, callable $check): void
{
    $page = t155_http($url, $cookies);
    $email = get_userdata($id)->user_email;
    $fields = t155_fields($page['body'], $email);
    $fields['billing_phone'] = '';
    $fields['account_first_name'] = 'Over limit';
    $target = "t155-limit-$id@example.invalid";
    $password = ['password_current' => 'wrong', 'password_1' => 'Test155Password!', 'password_2' => 'Test155Password!'];
    $limited = 'Too many changes in a short time. Please wait a few minutes and try again.';
    // The loopback request reaches the site from 127.0.0.1 or ::1, so the network scope fills both addresses' counters.
    $scopes = ['user_' . $id => ['user_' . $id], 'network' => array_map(static fn (string $address): string => 'network_' . wp_hash($address), T155_LOOPBACK)];
    foreach ($scopes as $scope => $keys) {
        foreach (['save' => $fields, 'password' => [Profile::CARD => 'password'] + $password + $fields, 'send' => [Profile::CARD => 'signin', 'account_email' => $target] + $fields] as $action => $post) {
            t155_fill($action, $keys);
            $result = t155_http($url, $cookies, $post, true);
            clean_user_cache($id);
            $check(str_contains($result['body'], $limited) && 'Over limit' !== get_userdata($id)->first_name
                && null === EmailChange::pending($id), "exhausted $scope refuses $action before validation or persistence");
            t155_fill($action, $keys, false);
        }
        t155_seed($id, $target);
        $page = t155_http($url, $cookies);
        $pending = EmailChange::record($id);
        foreach (['cancel', 'confirm', 'resend'] as $do) {
            $action = 'resend' === $do ? 'send' : $do;
            t155_fill($action, $keys);
            $result = t155_http($url, $cookies, t155_code($page['body'], $do, '493817'), true);
            $check(str_contains($result['body'], $limited) && $pending === EmailChange::record($id), "exhausted $scope refuses $do");
            t155_fill($action, $keys, false);
        }
        EmailChange::cancel($id);
    }
    EmailCode::forgetAddress($target);
    $all = array_merge(['user_' . $id], $scopes['network']);
    $count = static function (string $action) use ($id, $scopes): array {
        $network = 0;
        foreach ($scopes['network'] as $scope) { $network += WindowCounter::read("profile_{$action}_$scope", time(), Profile::WINDOW)['count']; }
        return [WindowCounter::read("profile_{$action}_user_$id", time(), Profile::WINDOW)['count'], $network];
    };
    // A wrong current password is a guess: one account has ten tries in the window, the other kinds keep their 60.
    WindowCounter::write("profile_password_user_$id", 10, time() + Profile::WINDOW);
    WindowCounter::write("profile_save_user_$id", 10, time() + Profile::WINDOW);
    $result = t155_http($url, $cookies, [Profile::CARD => 'password'] + $password + $fields, true);
    $saved = t155_http($url, $cookies, ['account_first_name' => ''] + $fields, true);
    clean_user_cache($id);
    $check(str_contains($result['body'], $limited) && 'Over limit' !== get_userdata($id)->first_name
        && ! str_contains($saved['body'], $limited) && [11, 1] === $count('save'), 'ten password tries on one account refuse the eleventh; a save at ten still passes');
    t155_fill('password', $all, false);
    t155_fill('save', $all, false);
    // admit() counts each real request on the account and on its address.
    $same = ['account_first_name' => ''] + $fields;
    for ($i = 0; $i < 3; $i++) { t155_http($url, $cookies, $same, true); }
    $check([3, 3] === $count('save'), 'three real saves move the account and network save counters by three');
    t155_fill('save', $all, false);
    // The address's counters are shared by every account on it, so they are counted under their own lock: while another
    // connection holds it, a change waits, then is refused with the retry notice and counts nothing.
    global $wpdb;
    $locks = array_map([Profile::class, 'networkLock'], T155_LOOPBACK);
    foreach ($locks as $lock) { $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $lock)); }
    try {
        $result = t155_http($url, $cookies, $fields, true);
    } finally {
        foreach ($locks as $lock) { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
    }
    clean_user_cache($id);
    $check(str_contains($result['body'], esc_html(CodeStep::noticeMessage('retry'))) && 'Over limit' !== get_userdata($id)->first_name
        && [0, 0] === $count('save'), 'network counter lock held elsewhere: the change waits, is refused and counts nothing');
}

/** A second database connection tries to cancel while the first is inside wp_update_user(). */
function t155_mail_and_race(Scenario $s, string $url, callable $check): void
{
    [$owner] = two_factor_user($s, 'customer');
    $id = $owner->ID;
    $target = "t155-mail-$id@example.invalid";
    $cookies = [t155_cookie($id)];
    $mails = [];
    $capture = static function ($short, array $mail) use (&$mails): bool {
        foreach ((array) $mail['to'] as $to) { $mails[$to] = $mail; }
        return true;
    };
    add_filter('pre_wp_mail', $capture, 10, 2);
    $s->on_finish(static function () use ($id, $target, $capture): void {
        remove_filter('pre_wp_mail', $capture, 10);
        EmailCode::forgetAddress($target);
        t155_counters($id);
    });
    $order = wc_create_order();
    $s->track_order($order->get_id());
    $order->set_billing_email($target);
    $order->set_status('processing');
    $order->save();
    $mails = [];
    EmailChange::request($id, $target);
    $mail = $mails[$target] ?? [];
    // The stripped body runs words into the code ("address.083947It"), so digits bound the match, not word edges.
    preg_match('/(?<![0-9])[0-9]{6}(?![0-9])/', wp_strip_all_tags($mail['message'] ?? ''), $match);
    $code = $match[0] ?? '';
    $check('' !== $code && ! str_contains($mail['subject'], $code) && 0 === (int) wc_get_order($order->get_id())->get_customer_id(),
        'FR-007 code reaches the new mailbox in the body only, guest order still unlinked');
    $page = t155_http($url, $cookies);
    $cancel = t155_code($page['body'], 'cancel');
    $blocked = false;
    $race = static function ($data) use ($id, $url, $cookies, $cancel, $target, &$blocked) {
        if ($target === ($data['user_email'] ?? '') && ! $blocked) {
            $response = t155_http($url, $cookies, $cancel, true);
            $blocked = str_contains($response['body'], 'data-mizzey-code-notice="retry"') && $target === EmailChange::pending($id);
        }
        return $data;
    };
    add_filter('wp_pre_insert_user_data', $race);
    try {
        $result = EmailChange::confirm($id, $code);
    } finally {
        remove_filter('wp_pre_insert_user_data', $race);
        remove_filter('pre_wp_mail', $capture, 10);
    }
    clean_user_cache($id);
    $check($blocked && CodeOutcome::CONFIRMED === $result->status && null === EmailChange::pending($id)
        && $target === get_userdata($id)->user_email && $target === (new \WC_Customer($id))->get_billing_email()
        && VerificationOnRegistration::verified($id), 'cancel during confirmation cannot remove the live request or split the saved emails');
    $check(isset($mails[$owner->user_email]) && $id === (int) wc_get_order($order->get_id())->get_customer_id(),
        'WordPress notifies the old mailbox and WooCommerce links the guest order on verification');
    $check(CodeOutcome::INVALID === EmailChange::confirm($id, $code)->status, 'SC-001 spent code cannot be replayed');
}

run(new Scenario('t155-account-profile', '069 slice 7 and 068 slice 5: own profile, password and email code, EN/AR'),
    function (Scenario $s): bool {
        $ok = true;
        $check = static function (bool $condition, string $message) use (&$ok, $s): void {
            $s->note(($condition ? 'PASS  ' : 'FAIL  ') . $message);
            $ok = $ok && $condition;
        };
        t155_forget_network();
        $s->on_finish(static fn () => t155_forget_network());
        $plan = ['pages' => []];
        t155_mail_and_race($s, trailingslashit(sign_in_account_url('en')) . 'edit-account/', $check);
        $ownedEmails = [];
        $s->on_finish(static function () use (&$ownedEmails): void {
            global $wpdb;
            foreach ($ownedEmails as $email) { EmailCode::forgetAddress($email); }
        });
        foreach (['en', 'ar'] as $lang) {
            t155_forget_network();
            [$user, $password] = two_factor_user($s, 'customer');
            t155_counters($user->ID);
            $s->on_finish(static fn () => t155_counters($user->ID));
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
            // C1-Profile-Reorganised: four cards, three with their own Save, the news card a switch alone.
            $check(3 === substr_count($page['body'], 'name="save_account_details"') && 4 === substr_count($page['body'], 'data-mizzey-profile-card=')
                && 1 === preg_match('~data-mizzey-profile-card="details".*data-mizzey-profile-card="signin".*data-mizzey-profile-card="news".*data-mizzey-profile-card="password"~s', $page['body'])
                && str_contains($page['body'], 'role="switch"') && str_contains($page['body'], 'name="' . Profile::NEWS . '"')
                && str_contains($page['body'], 'name="billing_phone"') && str_contains($page['body'], 'mizzey-profile-step__prefix') && str_contains($page['body'], 'data-mizzey-strength'),
                "$lang: four cards in the board's order, three Saves, the news switch, the +20 phone and the shared password rules");
            $check(str_contains($page['body'], 'data-mizzey-profile-closed') && ! str_contains($page['body'], 'data-mizzey-profile-closed hidden')
                && str_contains($page['body'], 'data-mizzey-profile-opened hidden') && str_contains($page['body'], esc_html(t155_say($lang, 'Change password')))
                && ! str_contains($page['body'], 'So you can sign in with your phone') && 1 === preg_match('~<input[^>]*name="account_first_name"[^>]*required~', $page['body']),
                "$lang: the password card closed with Change password, names required, no phone sign-in helper");
            // Account fixes 4: the browser tab names the page as its h1 does, in both languages.
            $heading = esc_html(t155_say($lang, 'Profile and password'));
            $check(1 === preg_match('~<title>([^<]*)</title>~', $page['body'], $tab) && str_starts_with(html_entity_decode($tab[1], ENT_QUOTES, 'UTF-8'), t155_say($lang, 'Profile and password'))
                && str_contains($page['body'], '<h1 class="mizzey-account__title">' . $heading . '</h1>'), "$lang: tab title matches the h1");
            $hub = t155_http(sign_in_account_url($lang), $cookies);
            $check(str_contains($hub['body'], 'data-mizzey-profile-missing') && t155_say($lang, 'Add your name') === t155_hub_link($hub['body']) && 2 === substr_count($hub['body'], 'mizzey-notice__action'), "$lang: missing name and phone, two prompts, the first Add your name");
            $fields = t155_fields($page['body'], $email);
            if ('en' === $lang) { t155_limits($url, $cookies, $user->ID, $check); }
            $outside = two_factor_http('POST', $url, $fields, $cookies,
                ['X-Mizzey-In-Place' => '1', 'Accept' => 'application/json', 'Origin' => 'https://evil.example']);
            clean_user_cache($user->ID);
            $check(403 === $outside['status'] && '' === get_userdata($user->ID)->first_name, "$lang: cross-origin fetch refused before saving");
            $notListed = t155_http(trailingslashit(sign_in_account_url($lang)) . 'orders/', $cookies, null, true);
            $check('navigate' === ($notListed['json']['kind'] ?? '') && '' === $notListed['body'], "$lang: an endpoint outside the allow-list returns no account markup");
            // Values another site would plant: a refused form shows the saved values, never these.
            $planted = ['account_first_name' => 'Foreign155', 'account_last_name' => 'Planted155', 'account_display_name' => 'Foreign155 Display',
                'account_email' => "foreign155-$lang@example.invalid", 'billing_phone' => '01099155155'] + $fields;
            $leaks = static fn (string $body): bool => str_contains($body, 'Foreign155') || str_contains($body, 'Planted155')
                || str_contains($body, 'foreign155-') || str_contains($body, '01099155155');
            $invalidNonce = $planted; $invalidNonce['save-account-details-nonce'] = 'not-a-nonce';
            $stale = t155_http($url, $cookies, $invalidNonce);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && str_contains($stale['body'], 'name="account_email"') && ! $leaks($stale['body'])
                && $email === t155_value($stale['body'], 'account_email'), "$lang: a wrong nonce cannot save and the form shows the saved values, not the posted ones");
            $plain = t155_foreign($url, $cookies, $planted);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && str_contains($plain['body'], 'data-mizzey-profile-notice')
                && str_contains($plain['body'], esc_html(t155_say($lang, CodeStep::noticeMessage('retry')))) && str_contains($plain['body'], 'name="account_email"')
                && ! $leaks($plain['body']) && $email === t155_value($plain['body'], 'account_email'),
                "$lang: a plain POST from another origin saves nothing and shows the form with the retry notice and the saved values");
            $foreign = t155_http($url, []);
            $check(! str_contains($foreign['body'], 'name="account_email"') && ! str_contains($foreign['body'], $email), "$lang: signed-out page reveals no account details");
            t155_http($url, [], $fields);
            $large = str_repeat('Z', 4097);
            $refused = t155_http($url, $cookies, ['account_first_name' => $large] + $fields, true);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && ! str_contains($refused['body'], $large)
                && str_contains($refused['body'], 'data-mizzey-profile-notice'), "$lang: signed-out and oversized saves refused without reflecting oversized input");
            // D-41: first and last name are required where they are typed, the Personal details card.
            $blank = ['account_first_name' => '', 'account_last_name' => '', 'account_display_name' => 'Nameless'] + $fields;
            $answer = t155_http($url, $cookies, $blank);
            clean_user_cache($user->ID);
            $check('Nameless' !== get_userdata($user->ID)->display_name && t155_invalid($answer['body'], 'account_first_name') && t155_invalid($answer['body'], 'account_last_name')
                && str_contains($answer['body'], esc_html(t155_say($lang, 'Enter your first name.'))) && str_contains($answer['body'], esc_html(t155_say($lang, 'Enter your last name.')))
                && ! str_contains($answer['body'], 'woocommerce-error'), "$lang: Personal details refuses empty names under each field, no summary");
            // Each card changes only its own fields: Sign-in saves with the account's names still empty, and what it
            // posts for another card is not read.
            $answer = t155_http($url, $cookies, [Profile::CARD => 'signin', 'billing_phone' => '', 'account_first_name' => 'Smuggled', 'account_display_name' => 'Smuggled'] + $fields, true);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && 'Smuggled' !== get_userdata($user->ID)->display_name
                && str_contains($answer['body'], 'data-mizzey-profile-success="signin"'), "$lang: Sign-in saves alone and never writes the names it carried");
            $answer = t155_http($url, $cookies, ['account_email' => "smuggled-$lang@example.invalid"] + $fields, true);
            clean_user_cache($user->ID);
            $check($email === get_userdata($user->ID)->user_email && null === EmailChange::pending($user->ID) && 'Nour' === get_userdata($user->ID)->first_name
                && 1 === preg_match('~data-mizzey-profile-success="details"[^§]*data-mizzey-profile-card="details"~u', $answer['body']), "$lang: Personal details saves alone, its notice above its card, the email it carried ignored");
            update_user_meta($user->ID, 'first_name', ''); update_user_meta($user->ID, 'last_name', '');
            $answer = t155_http($url, $cookies, [Profile::CARD => 'other'] + $fields, true);
            clean_user_cache($user->ID);
            $check('' === get_userdata($user->ID)->first_name && str_contains($answer['body'], 'data-mizzey-profile-notice'), "$lang: an unknown card is refused and saves nothing");
            $bad = [Profile::CARD => 'password'] + $fields;
            $bad['password_current'] = 'Wrong155'; $bad['password_1'] = $bad['password_2'] = 'New155Password!';
            $answer = t155_http($url, $cookies, $bad, true);
            $check('card' === ($answer['json']['kind'] ?? '') && 1 === substr_count($answer['body'], 'aria-invalid="true"')
                && str_contains($answer['body'], 'id="password_current"') && '' === t155_value($answer['body'], 'password_current')
                && ! str_contains($answer['raw'], 'Wrong155') && ! str_contains($answer['raw'], 'New155Password!'),
                "$lang: wrong current password alone marked, no posted password anywhere in JSON");
            // Too short, and not a word of the common-password list the page carries for the strength meter.
            $bad['password_current'] = $password; $bad['password_1'] = $bad['password_2'] = 'Weak155';
            $answer = t155_http($url, $cookies, $bad);
            $check(! str_contains($answer['body'], $password) && ! str_contains($answer['body'], 'Weak155')
                && str_contains($answer['body'], t155_say($lang, 'Enter your passwords again to change your password.')),
                "$lang: no-script error asks for re-entry without returning the valid current or new password");
            $check(str_contains($answer['body'], 'id="password_1-message"') && str_contains($answer['body'], 'aria-invalid="true"')
                && ! wp_check_password('Weak155', get_userdata($user->ID)->user_pass, $user->ID), "$lang: no-script weak password refused by server");
            $bad = [Profile::CARD => 'signin'] + $fields; $bad['billing_phone'] = '01115515515';
            $answer = t155_http($url, $cookies, $bad);
            $catalogue = require dirname(__DIR__, 2) . '/languages/mizzey-site-ar.l10n.php';
            $phoneInUse = 'This number is already used by another account.';
            if ('ar' === $lang) { $phoneInUse = $catalogue['messages'][$phoneInUse]; }
            $check(str_contains($answer['body'], 'id="billing_phone-message"') && str_contains($answer['body'], 'aria-invalid="true"')
                && str_contains($answer['body'], esc_html($phoneInUse)) && PhoneSignIn::holder('01115515515') === $other->ID,
                "$lang: another customer's phone refused in the same words as sign-up");
            $bad = [Profile::CARD => 'password'] + $fields; $bad['password_1'] = 'New155Password!'; $bad['password_2'] = 'Different155Password!';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(2 === substr_count($answer['body'], 'aria-invalid="true"'), "$lang: missing current password and mismatched confirmation both marked");
            $bad = [Profile::CARD => 'signin'] + $fields; $bad['account_first_name'] = ''; $bad['account_email'] = 'not-an-email';
            $answer = t155_http($url, $cookies, $bad);
            $check(1 === substr_count($answer['body'], 'aria-invalid="true"') && t155_invalid($answer['body'], 'account_email')
                && ! str_contains($answer['body'], 'woocommerce-error'), "$lang: only the invalid email is required, no summary");
            $bad = [Profile::CARD => 'signin'] + $fields; $bad['account_email'] = $other->user_email;
            $answer = t155_http($url, $cookies, $bad, true);
            $check(1 === substr_count($answer['body'], 'aria-invalid="true"') && t155_invalid($answer['body'], 'account_email')
                && str_contains($answer['body'], esc_html(t155_say($lang, 'This email address is already registered.'))), "$lang: an email another account uses is refused at Email with 068's words");
            $bad = $fields; $bad['account_display_name'] = 'shown-' . $lang . '@example.invalid';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(1 === substr_count($answer['body'], 'aria-invalid="true"') && t155_invalid($answer['body'], 'account_display_name')
                && ! t155_invalid($answer['body'], 'account_email') && ! str_contains($answer['body'], 'data-mizzey-profile-notice')
                && str_contains($answer['body'], esc_html(t155_say($lang, 'Use a name here, not an email address.'))), "$lang: a display name that is an email is marked at Display name, not Email" . t155_marks($answer['body']));
            $fields['user_id'] = $other->ID;
            t155_http($url, $cookies, $fields, true);
            $answer = t155_http($url, $cookies, [Profile::CARD => 'signin'] + $fields, true);
            clean_user_cache($user->ID);
            $saved = get_userdata($user->ID);
            $check('Nour' === $saved->first_name && 'Hassan' === $saved->last_name && 'Nour H' === $saved->display_name
                && PhoneSignIn::holder('01015515515') === $user->ID && '' === get_userdata($other->ID)->first_name, "$lang: names, display name and sign-in phone saved for the current user only");
            $hub = t155_http(sign_in_account_url($lang), $cookies);
            $check(! str_contains($hub['body'], 'data-mizzey-profile-missing'), "$lang: completion notice disappears");
            $answer = t155_http($url, $cookies, [Profile::CARD => 'signin', 'billing_phone' => ''] + $fields, true);
            clean_user_cache($user->ID);
            $check('Nour' === get_userdata($user->ID)->first_name && null === PhoneSignIn::holder('01015515515') && str_contains($answer['body'], 'data-mizzey-profile-success'),
                "$lang: clearing the optional phone saves and releases the sign-in claim");
            t155_http($url, $cookies, [Profile::CARD => 'signin'] + $fields);
            t155_news($url, $cookies, $user->ID, $lang, $check);
            t155_no_password($s, $url, $lang, $check);
            t155_review($s, $url, $lang, $check);
            clean_user_cache($user->ID);
            // Finding 1: a customer whose own saved number is held for sign-in by another account still saves.
            [$third, $thirdPassword] = two_factor_user($s, 'customer');
            $s->on_finish(static fn () => t155_counters($third->ID));
            update_user_meta($third->ID, 'billing_phone', '01115515515');
            $thirdCookies = [t155_cookie($third->ID)];
            $thirdPage = t155_http($url, $thirdCookies);
            $thirdNew = 't155-third-' . $lang . '-' . wp_rand() . '@example.invalid'; $ownedEmails[] = $thirdNew;
            $thirdFields = t155_fields($thirdPage['body'], $thirdNew, 'password');
            $thirdFields['password_current'] = $thirdPassword; $thirdFields['password_1'] = $thirdFields['password_2'] = 'Third155Password!';
            $answer = t155_http($url, $thirdCookies, $thirdFields, true);
            $thirdCookies = $answer['cookies'];
            clean_user_cache($third->ID);
            $check(wp_check_password('Third155Password!', get_userdata($third->ID)->user_pass, $third->ID)
                && 1 === preg_match('~data-mizzey-profile-card="password"><div class="mizzey-profile__saved"[^>]*data-mizzey-profile-success="password"~', $answer['body'])
                && str_contains($answer['body'], '<strong>' . esc_html(t155_say($lang, 'Your password is changed.')) . '</strong><span>' . esc_html(t155_say($lang, 'Use your new password the next time you sign in.')) . '</span>'),
                "$lang: the password card saves alone and tells it inside the card");
            $thirdFields = t155_fields(t155_http($url, $thirdCookies)['body'], $thirdNew, 'signin');
            $thirdFields['billing_phone'] = '01115515515';
            $answer = t155_http($url, $thirdCookies, $thirdFields, true);
            clean_user_cache($third->ID);
            $check(PhoneSignIn::holder('01115515515') === $other->ID && '01115515515' === get_user_meta($third->ID, 'billing_phone', true)
                && $thirdNew === EmailChange::pending($third->ID) && str_contains($answer['body'], 'data-mizzey-code') && str_contains($answer['body'], 'data-mizzey-profile-form="details"'),
                "$lang: an unchanged saved phone held by another account is not judged again; the new email waits for its code in the Sign-in card, the other cards stay");
            EmailChange::cancel($third->ID);
            // The lookup limit (10 in 15 minutes for a network): past it any new number reads as invalid.
            t155_spend('lookup');
            $page = t155_http($url, $cookies);
            $bad = t155_fields($page['body'], $email, 'signin'); $bad['billing_phone'] = '01215515515';
            $answer = t155_http($url, $cookies, $bad, true);
            $check(t155_invalid($answer['body'], 'billing_phone') && str_contains($answer['body'], esc_html(t155_say($lang, 'Enter the 10 digits after +20.')))
                && '01015515515' === get_user_meta($user->ID, 'billing_phone', true), "$lang: past the lookup limit an unused number reads as invalid");
            t155_forget_network();
            foreach (['first_name', 'billing_phone'] as $missing) {
                $before = get_user_meta($user->ID, $missing, true);
                delete_user_meta($user->ID, $missing);
                // The name of the last order counts as a name (account-hub.php greeting_name).
                $ordered = get_user_meta($user->ID, 'billing_first_name', true);
                if ('first_name' === $missing) {
                    delete_user_meta($user->ID, 'billing_first_name');
                }
                $hub = t155_http(sign_in_account_url($lang), $cookies);
                $label = t155_say($lang, 'first_name' === $missing ? 'Add your name' : 'Add phone number');
                $check(str_contains($hub['body'], 'data-mizzey-profile-missing') && $label === t155_hub_link($hub['body']), "$lang: notice for missing $missing alone names it");
                update_user_meta($user->ID, $missing, $before);
                if ('' !== $ordered) {
                    update_user_meta($user->ID, 'billing_first_name', $ordered);
                }
            }
            $fields['account_email'] = $new;
            $answer = t155_http($url, $cookies, [Profile::CARD => 'signin'] + $fields, true);
            clean_user_cache($user->ID);
            $check($email === get_userdata($user->ID)->user_email && 'Nour' === get_userdata($user->ID)->first_name
                && $new === EmailChange::pending($user->ID) && str_contains($answer['body'], 'data-mizzey-code'), "$lang: other details save but email waits for its code");
            $outsider = t155_http($url, [new \WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($other->ID, time() + HOUR_IN_SECONDS, 'logged_in')])]);
            $check(! str_contains($outsider['body'], CodeStep::mask($new)), "$lang: another account never sees the pending address");
            $beforeCode = EmailChange::record($user->ID);
            $viewBefore = get_user_meta($user->ID, '_mizzey_email_code_view', true);
            $invalidCodeNonce = t155_code($answer['body'], 'confirm', '493817'); $invalidCodeNonce[CodeStep::NONCE] = 'not-a-nonce';
            $answer = t155_http($url, $cookies, $invalidCodeNonce, true);
            $check($beforeCode === EmailChange::record($user->ID) && $viewBefore === get_user_meta($user->ID, '_mizzey_email_code_view', true)
                && str_contains($answer['body'], 'data-mizzey-code-notice="retry"'), "$lang: refused nonce returns retry without persisting any view or spending a try");
            foreach (['other' => '111111', 'confirm' => str_repeat(' ', 4097) . '111111'] as $do => $input) {
                t155_http($url, $cookies, t155_code($answer['body'], $do, $input), true);
                $check($beforeCode === EmailChange::record($user->ID), "$lang: unknown action or oversized code spends no try ($do)");
            }
            $plain = t155_foreign($url, $cookies, t155_code($answer['body'], 'confirm', '493817'));
            $check($beforeCode === EmailChange::record($user->ID) && str_contains($plain['body'], 'data-mizzey-code-notice="retry"'),
                "$lang: a plain code POST from another origin spends nothing and shows the step with the retry notice");
            $ordersUrl = trailingslashit(sign_in_account_url($lang)) . 'orders/';
            $elsewhere = t155_http($ordersUrl, $cookies, t155_code($answer['body'], 'confirm', '493817'), true);
            $plainElsewhere = t155_http($ordersUrl, $cookies, t155_code($answer['body'], 'confirm', '493817'));
            clean_user_cache($user->ID);
            $check($beforeCode === EmailChange::record($user->ID) && $email === get_userdata($user->ID)->user_email
                && ! str_contains($elsewhere['body'], 'data-mizzey-code') && ! str_contains($plainElsewhere['body'], 'data-mizzey-code'),
                "$lang: a code posted to an endpoint outside the allow-list is refused");
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'resend'), true);
            $check($beforeCode === EmailChange::record($user->ID) && str_contains($answer['body'], 'data-mizzey-code-notice="sent"'),
                "$lang: resend in place observes the service wait without issuing another code");
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'cancel'), true);
            $check(null === EmailChange::pending($user->ID) && str_contains($answer['body'], 'name="account_email"')
                && $email === get_userdata($user->ID)->user_email, "$lang: use a different email cancels in place and retains the old address");
            // Finding 2: a request the limits hold back opens the step as sign-up does, never as expired.
            $answer = t155_http($url, $cookies, t155_fields($answer['body'], $new, 'signin'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="default"') && ! str_contains($answer['body'], 'data-mizzey-code-state="expired"')
                && $new === EmailChange::pending($user->ID) && null === EmailChange::record($user->ID)['code'], "$lang: the same address again within 60 seconds opens the step, not expired");
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'cancel'), true);
            t155_spend('network');
            $limited = 't155-limited-' . $lang . '-' . wp_rand() . '@example.invalid'; $ownedEmails[] = $limited;
            $answer = t155_http($url, $cookies, t155_fields($answer['body'], $limited, 'signin'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="default"') && ! str_contains($answer['body'], 'data-mizzey-code-state="expired"')
                && $limited === EmailChange::pending($user->ID) && null === EmailChange::record($user->ID)['code'], "$lang: the eleventh request from one network opens the step, not expired");
            t155_forget_network();
            EmailChange::cancel($user->ID);
            t155_seed($user->ID, $limited);
            $stale = t155_http($url, $cookies);
            t155_seed($user->ID, $new);
            $fresh = EmailChange::record($user->ID);
            foreach (['confirm', 'cancel', 'resend'] as $do) {
                $oldForm = t155_code($stale['body'], $do, '493817');
                $reply = t155_http($url, $cookies, $oldForm, true);
                clean_user_cache($user->ID);
                $check('' !== $oldForm['mizzey_change_id'] && $fresh === EmailChange::record($user->ID)
                    && $email === get_userdata($user->ID)->user_email && str_contains($reply['body'], 'data-mizzey-code-notice="retry"'),
                    "$lang: superseded $do cannot act on the replacement even with its correct digits");
            }
            $another = [t155_cookie($other->ID)];
            t155_seed($other->ID, $limited);
            $otherPage = t155_http($url, $another);
            $otherForm = t155_code($otherPage['body'], 'confirm', '493817');
            $otherForm['mizzey_change_id'] = $fresh['id'];
            t155_http($url, $another, $otherForm, true);
            clean_user_cache($other->ID);
            $check($limited === EmailChange::pending($other->ID) && $fresh === EmailChange::record($user->ID)
                && $other->user_email === get_userdata($other->ID)->user_email, "$lang: another account's request ID cannot confirm either change");
            EmailChange::cancel($other->ID);
            $s->on_finish(static fn () => t155_counters($other->ID));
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
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'confirm', '111111'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-notice="wrong"'), "$lang: wrong code");
            t155_seed($user->ID, $new, true);
            $answer = t155_http($url, $cookies);
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'confirm', '493817'), true);
            $check(str_contains($answer['body'], 'data-mizzey-code-state="expired"'), "$lang: expired code");
            t155_seed($user->ID, $new);
            $answer = t155_http($url, $cookies);
            for ($i = 0; $i < 5; $i++) { $answer = t155_http($url, $cookies, t155_code($answer['body'], 'confirm', '111111'), true); }
            $check(str_contains($answer['body'], 'data-mizzey-code-state="locked"') && $email === get_userdata($user->ID)->user_email, "$lang: fifth wrong code locks without changing email");
            $second = [t155_cookie($user->ID)];
            $check(str_contains(t155_http($url, $second)['body'], 'data-mizzey-code-state="locked"'), "$lang: lock survives a second session");
            EmailCode::forgetAddress($new);
            t155_seed($user->ID, $new);
            $answer = t155_http($url, $cookies);
            $answer = t155_http($url, $cookies, t155_code($answer['body'], 'confirm', '493817'));
            clean_user_cache($user->ID);
            $check($new === get_userdata($user->ID)->user_email && VerificationOnRegistration::verified($user->ID)
                && $new === t155_value($answer['body'], 'account_email') && $new === (new \WC_Customer($user->ID))->get_billing_email()
                && str_contains($answer['body'], CodeStep::mask($new)) && $new === t155_value(t155_http($url, $second)['body'], 'account_email'),
                "$lang: no-script confirmation synchronises billing, shows the new address and keeps both sessions");
            $fields = t155_fields($answer['body'], $new, 'password');
            $fields['password_current'] = $password; $fields['password_1'] = $fields['password_2'] = 'New155Password!';
            $answer = t155_http($url, $cookies, $fields, true);
            $cookies = $answer['cookies'];
            clean_user_cache($user->ID);
            $check(wp_check_password('New155Password!', get_userdata($user->ID)->user_pass, $user->ID)
                && str_contains($answer['body'], 'name="account_email"'), "$lang: password changes and session stays signed in");
            $check(! str_contains(t155_http($url, $second)['body'], 'name="account_email"'), "$lang: the other password-based session no longer works");
            $hostile = t155_fields($answer['body'], $new); $hostile['account_display_name'] = '\"><img src=x onerror=alert(155)>';
            $hostile['account_first_name'] = '';
            $answer = t155_http($url, $cookies, $hostile);
            $check(! str_contains($answer['body'], '<img src=x'), "$lang: hostile values escaped");
            // A separate customer per browser lane avoids state sharing and permits a real code confirmation.
            foreach (['chromium', 'webkit'] as $engine) {
                foreach ([390, 1440] as $width) {
                    [$browserUser, $browserPassword] = two_factor_user($s, 'customer');
                    $s->on_finish(static fn () => t155_counters($browserUser->ID));
                    $expires = time() + HOUR_IN_SECONDS;
                    $session = \WP_Session_Tokens::get_instance($browserUser->ID)->create($expires);
                    $target = 't155-browser-' . $browserUser->ID . '@example.invalid'; $ownedEmails[] = $target;
                    t155_seed($browserUser->ID, $target);
                    $lane = ['url' => $url, 'lang' => $lang, 'engine' => $engine, 'width' => $width, 'password' => $browserPassword, 'email' => $browserUser->user_email,
                        'hub' => sign_in_account_url($lang), 'offline' => t155_say($lang, 'We could not reach Mizzey. Check your connection and try again.'), 'labels' => ['both' => t155_say($lang, 'Add your name'), 'phone' => t155_say($lang, 'Add phone number')],
                        'cookie' => ['name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie($browserUser->ID, $expires, 'logged_in', $session), 'url' => home_url('/')], 'states' => []];
                    foreach (['expired', 'locked'] as $state) {
                        [$stateUser] = two_factor_user($s, 'customer');
                        $s->on_finish(static fn () => t155_counters($stateUser->ID));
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
        t155_counters(0);
        $file = wp_tempnam('t155-plan'); file_put_contents($file, wp_json_encode($plan));
        $output = []; $code = 0;
        exec('node ' . escapeshellarg(dirname(__DIR__) . '/browser/account-profile.cjs') . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
        wp_delete_file($file);
        $check(0 === $code && str_contains(implode("\n", $output), '"pass":true'), 'browser: ' . implode(' | ', array_merge(array_slice($output, 0, 10), ['...'], array_slice($output, -4))));
        return $ok;
    }
);
