<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use Corex\Boot;
use Corex\Config\Security\LoginProtection\ClientIpResolver;
use Corex\Config\Security\LoginProtection\LoginProtectionContext;
use Corex\Config\Security\LoginProtection\LoginProtectionService;
use Throwable;
use WP_Error;
use WP_User;

/**
 * The staff door: WordPress's own sign-in screen dressed as C1-Staff-Sign-In (specs/078, slice 1).
 *
 * Only the supported wp-login hooks are used (FR-001): the stylesheet and script, the words of the form (gettext,
 * domain `default`, on this screen only), the head and the notices, the language link, and a picture of a keycard and
 * a reader printed after the form. The form, its fields, hidden values, checks and redirects stay WordPress's, so with
 * the styles or the script absent the plain screen still signs in, and the 2FA challenge (008) still follows; that
 * challenge is dressed by StaffChallenge (slice 2), not here.
 *
 * Every refusal of the credentials, an unknown email, a wrong password or CoreX's lock, gets one notice under the code
 * WordPress keeps the typed email for (`incorrect_password`), so none says whether the account exists (AC-3, FR-006).
 * The lock names the real remaining wait when CoreX can tell it, else "Try again later" (open design gap 4). A shopper
 * who signs in here is sent to My Account instead of the back office (AC-7, open design gap 6). The language switch is
 * WordPress's own `wp_lang` choice, never read from the typed address (FR-003).
 *
 * Register ids: NFR-05, AUTH-15, ADM-131. See specs/078-staff-sign-in-as-drawn.
 */
final class StaffDoor
{
    /** The drawing's state on this response: '', wrong, locked, signed-out, expired, changed or notice. */
    private static string $state = '';

    /**
     * The email of the account whose signed-in cookie in this browser ran out, or ''. The cookie's signature is checked
     * as WordPress checks it (wp_validate_auth_cookie, without the expiry), so a made-up cookie never shows an email.
     */
    public static function expiredEmail(): string
    {
        $cookie = wp_parse_auth_cookie('', 'logged_in');
        if (! is_array($cookie) || (int) $cookie['expiration'] >= time() || '' === (string) $cookie['username']) {
            return '';
        }
        $user = get_user_by('login', (string) $cookie['username']);
        if (! $user) {
            return '';
        }
        $key = wp_hash($cookie['username'] . '|' . substr((string) $user->user_pass, 8, 4) . '|' . $cookie['expiration'] . '|' . $cookie['token'], 'logged_in');
        $hash = hash_hmac('sha256', $cookie['username'] . '|' . $cookie['expiration'] . '|' . $cookie['token'], $key);

        return hash_equals($hash, (string) $cookie['hmac']) ? (string) $user->user_email : '';
    }

    /** Seconds left on CoreX's lock, when it can be read. */
    private static ?int $wait = null;

    /** The email WordPress keeps in the field after a refusal. */
    private static string $typed = '';

    /** The email kept for a session that ended (his ruling, as drawn): put back in the field by the script. */
    private static string $kept = '';

    private const REFUSED = ['authentication_failed', 'invalid_username', 'invalid_email', 'incorrect_password',
        'empty_password', 'empty_username'];

    public static function register(): void
    {
        add_action('login_init', [self::class, 'init']);
        add_action('login_init', [self::class, 'speak'], 10, 1);
        add_filter('login_redirect', [self::class, 'entrance'], 20, 3);
        // wp-login is the staff door only (spec 070 FR-001): shoppers sign in and reset on My Account, behind the check.
        add_filter('authenticate', [self::class, 'wrongDoor'], 30, 1);
        add_filter('send_retrieve_password_email', [self::class, 'staffLetter'], 10, 3);
        StaffChallenge::register();
        StaffReset::register();
    }

    /** The hooks dressing this response, kept so they can be taken off again once wp_login has fired (B2). */
    /** @var array<int, array{0: string, 1: callable, 2: int, 3: int}> */
    private static array $dressed = [];

    /**
     * Dresses the sign-in form only: not the check-your-email or reset screens, not an interim sign-in, and, through
     * `wp_login`, not the WP 2FA challenge or grace screen printed in the same request. The challenge is StaffChallenge's
     * (slice 2), which dresses it on its own hooks; the grace screen keeps WordPress's look.
     */
    public static function init(): void
    {
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification
        if (! in_array($action, ['login', ''], true) || ! empty($_REQUEST['interim-login']) // phpcs:ignore WordPress.Security.NonceVerification
            || isset($_REQUEST['checkemail']) || isset($_REQUEST['key']) || did_action('wp_login')) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }

        self::$dressed = [
            ['login_enqueue_scripts', [self::class, 'assets'], 10, 1],
            // CoreX's own sign-in branding (AdminBranding) is set aside here, never edited: its sheet and script after
            // it enqueues them at 20, its body classes and its "Sign in to your workspace" line.
            ['login_enqueue_scripts', [self::class, 'quietCorex'], 21, 1],
            ['login_head', [self::class, 'faces'], 10, 1],
            ['login_headerurl', static fn (): string => home_url('/'), 10, 1],
            ['login_headertext', static fn (): string => get_bloginfo('name', 'display'), 10, 1],
            ['login_title', static fn (): string => sprintf('%s | %s', __('Staff door', 'mizzey-site'), get_bloginfo('name', 'display')), 10, 1],
            ['login_body_class', [self::class, 'bodyClass'], 20, 1],
            ['login_display_language_dropdown', '__return_false', 10, 1],
            ['login_remember_me_help_text', '__return_empty_string', 10, 1],
            ['shake_error_codes', '__return_empty_array', 10, 1],
            ['gettext', [self::class, 'words'], 10, 3],
            ['lost_password_html_link', static fn (): string => sprintf(
                '<a class="wp-login-lost-password" href="%s">%s</a>',
                esc_url(wp_lostpassword_url()),
                esc_html__('Trouble signing in?', 'mizzey-site'),
            ), 10, 1],
            ['wp_login_errors', [self::class, 'errors'], 20, 1],
            ['login_message', [self::class, 'head'], 20, 1],
            ['login_errors', [self::class, 'shown'], 10, 1],
            ['login_messages', [self::class, 'shown'], 10, 1],
            ['login_header', [self::class, 'bar'], 10, 1],
            ['login_footer', [self::class, 'footer'], 10, 1],
        ];
        foreach (self::$dressed as [$hook, $callback, $priority, $args]) {
            add_filter($hook, $callback, $priority, $args);
        }
        add_action('wp_login', [self::class, 'undress'], 0);
    }

    /** Takes the dress off once the password is accepted: what wp-login prints next (2FA) is not the sign-in form. */
    public static function undress(): void
    {
        foreach (self::$dressed as [$hook, $callback, $priority]) {
            remove_filter($hook, $callback, $priority);
        }
        self::$dressed = [];
    }

    /** CoreX's sign-in sheet and script are not this screen's: dequeued after CoreX enqueues them (priority 20). */
    public static function quietCorex(): void
    {
        wp_dequeue_style('corex-admin-login');
        wp_dequeue_script('corex-admin-login');
    }

    /** The theme's own Inter and Tajawal faces (theme.json): wp-login has no wp_head, where WordPress prints them. */
    public static function faces(): void
    {
        if (function_exists('wp_print_font_faces')) {
            wp_print_font_faces();
        }
    }

    public static function assets(): void
    {
        $theme = get_stylesheet_directory();
        $first = ['login'];
        // The shared layer, then the staff door's own tokens (scoped in design/tokens, so no storefront page carries them).
        foreach (['fonts', 'tokens', 'tokens-staff'] as $name) {
            if (is_readable($theme . '/assets/css/' . $name . '.css')) {
                wp_enqueue_style('mizzey-staff-' . $name, get_stylesheet_directory_uri() . '/assets/css/' . $name . '.css', [], (string) filemtime($theme . '/assets/css/' . $name . '.css'));
                $first[] = 'mizzey-staff-' . $name;
            }
        }
        $dir = dirname(__DIR__, 2) . '/assets/';
        $main = dirname(__DIR__, 2) . '/mizzey-site.php';
        wp_enqueue_style('mizzey-staff-door', plugins_url('assets/staff-door.css', $main), $first, (string) filemtime($dir . 'staff-door.css'));
        // The Signed in welcome, shared with WP 2FA's challenge; printed only for a script that needs it.
        wp_register_script('mizzey-staff-welcome', plugins_url('assets/staff-welcome.js', $main), [], (string) filemtime($dir . 'staff-welcome.js'), ['in_footer' => true, 'strategy' => 'defer']);
        wp_enqueue_script('mizzey-staff-door', plugins_url('assets/staff-door.js', $main), ['mizzey-staff-welcome'], (string) filemtime($dir . 'staff-door.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }

    /** @param string[] $classes */
    public static function bodyClass(array $classes): array
    {
        $classes = array_values(array_filter($classes, static fn ($name): bool => 'corex-login' !== $name && ! str_starts_with((string) $name, 'corex-appearance-')));
        $classes[] = 'mizzey-staff';
        if ('' !== self::$state) {
            $classes[] = 'mizzey-staff--' . self::$state;
        }

        return $classes;
    }

    /** The drawn words for WordPress's own labels, on the staff door only. */
    public static function words(string $translation, string $text, string $domain): string
    {
        if ('default' !== $domain) {
            return $translation;
        }

        return match ($text) {
            'Username or Email Address' => __('Work email', 'mizzey-site'),
            'Remember Me' => __('Keep me signed in on this device', 'mizzey-site'),
            'Log In' => __('Sign in', 'mizzey-site'),
            default => $translation,
        };
    }

    /** Applied to wp-login's errors before the screen is drawn: the staff notices, and the drawing's state. */
    public static function errors(mixed $errors): mixed
    {
        if (! $errors instanceof WP_Error) {
            return $errors;
        }
        $locked = SignInMessages::LOCKED === $errors->get_error_code();
        if (! $errors->has_errors() && ! empty($_REQUEST['reauth']) && self::expiredCookie()) { // phpcs:ignore WordPress.Security.NonceVerification
            $errors = new WP_Error('expired', 'expired', 'message');
        }
        // A password just saved through the staff reset (StaffReset::changed): the sign-in form says so.
        if (! $errors->has_errors() && isset($_GET['password']) && 'changed' === $_GET['password']) { // phpcs:ignore WordPress.Security.NonceVerification
            $errors = new WP_Error('changed', 'changed', 'message');
        }
        self::$wait = $locked ? self::remaining() : null;
        [self::$state, $errors] = self::refusal($errors, self::$wait);
        if (in_array(self::$state, ['wrong', 'locked'], true) && isset($_POST['log'])) { // phpcs:ignore WordPress.Security.NonceVerification
            self::$typed = sanitize_text_field(wp_unslash((string) $_POST['log'])); // phpcs:ignore WordPress.Security.NonceVerification
        }
        if ('expired' === self::$state) {
            self::$kept = self::expiredEmail();
        }

        return $errors;
    }

    /**
     * The staff answer for a wp-login error: [state, errors]. Credential refusals and the lock become one notice under
     * `incorrect_password`, signed out and session expired become quiet messages, and anything else (suspended, cookies
     * blocked, WordPress's own expired session) passes unchanged in the same styled notice.
     *
     * @return array{0: string, 1: WP_Error}
     */
    public static function refusal(WP_Error $errors, ?int $wait): array
    {
        $code = (string) $errors->get_error_code();
        if (SignInMessages::LOCKED === $code) {
            return ['locked', new WP_Error('incorrect_password', self::lockWords($wait))];
        }
        if (in_array($code, self::REFUSED, true)) {
            return ['wrong', new WP_Error('incorrect_password', __('Those details do not match. Check both and try again.', 'mizzey-site'))];
        }
        if ('loggedout' === $code) {
            return ['signed-out', new WP_Error('loggedout', __('You are signed out. See you next shift.', 'mizzey-site'), 'message')];
        }
        if ('changed' === $code) {
            return ['changed', new WP_Error('changed', __('Password changed. Sign in with the new one.', 'mizzey-site'), 'message')];
        }
        if ('expired' === $code) {
            return ['expired', new WP_Error('expired', __('Your session ended after a quiet while. Sign in to carry on where you were.', 'mizzey-site'), 'message')];
        }

        return [$errors->has_errors() ? 'notice' : '', $errors];
    }

    /** The lock notice: the wait rounded up to the whole minute, or "later" when it cannot be read. */
    public static function lockWords(?int $seconds): string
    {
        if (null === $seconds) {
            return __('Too many attempts. Try again later.', 'mizzey-site');
        }
        if ($seconds < 60) {
            return __('Too many attempts. Try again in less than a minute.', 'mizzey-site');
        }
        $minutes = (int) ceil($seconds / 60);

        /* translators: %d: whole minutes left before signing in is allowed again. */
        return sprintf(_n('Too many attempts. Try again in %d minute.', 'Too many attempts. Try again in %d minutes.', $minutes, 'mizzey-site'), $minutes);
    }

    /** The reader's line: "Staff only", or the wait while locked. */
    public static function readerWords(?int $seconds): string
    {
        if (null === $seconds) {
            return __('Try again later', 'mizzey-site');
        }
        if ($seconds < 60) {
            return __('Try again in less than a minute', 'mizzey-site');
        }
        $minutes = (int) ceil($seconds / 60);

        /* translators: %d: whole minutes left before signing in is allowed again. */
        return sprintf(_n('Try again in %d minute', 'Try again in %d minutes', $minutes, 'mizzey-site'), $minutes);
    }

    /**
     * The eyebrow, the title and, while no notice stands in its place, the line under it. Runs after CoreX's
     * login_message (priority 10) and drops its subtitle and single sign-on block: the drawn head replaces them.
     */
    public static function head(string $message): string
    {
        $message = (string) preg_replace(
            ['#<p class="corex-login__subtitle">.*?</p>#s', '#<div class="corex-login__sso">.*?<div class="corex-login__divider">.*?</div></div>#s'],
            '',
            $message,
        );
        $intro = '' === self::$state
            ? '<p class="mizzey-staff-head__intro">' . esc_html__('For the Mizzey team. Sign in to start your shift.', 'mizzey-site') . '</p>'
            : '';

        return '<div class="mizzey-staff-head"><p class="mizzey-staff-head__eyebrow">' . esc_html__('Staff entrance', 'mizzey-site') . '</p>'
            . '<h2 class="mizzey-staff-head__title">' . esc_html__('Staff door', 'mizzey-site') . '</h2>' . $intro . '</div>' . $message;
    }

    /** WordPress's error or message text, drawn as the state's notice; another error keeps its own words and links. */
    public static function shown(string $html): string
    {
        if ('' === self::$state) {
            return $html;
        }
        if ('notice' === self::$state) {
            return self::box('notice', trim((string) preg_replace('#<br\s*/?>\s*$#i', '', trim($html))));
        }

        return self::notice(self::$state, wp_strip_all_tags($html));
    }

    /**
     * One notice: an icon tile and the words, announced as an alert for a refusal and as a status otherwise. The icon
     * is drawn by the stylesheet (a mask), as wp-login prints notices through wp_kses_post, which strips an inline SVG.
     */
    public static function notice(string $state, string $text): string
    {
        return self::box($state, esc_html($text));
    }

    private static function box(string $state, string $html): string
    {
        return sprintf(
            '<div class="mizzey-staff-notice mizzey-staff-notice--%1$s" role="%2$s"><span class="mizzey-staff-notice__icon" aria-hidden="true"></span>'
            . '<p class="mizzey-staff-notice__text">%3$s</p></div>',
            esc_attr($state),
            in_array($state, ['signed-out', 'expired', 'changed'], true) ? 'status' : 'alert',
            $html,
        );
    }

    /** The top bar: the logo for the Indigo room and the other language. */
    public static function bar(): void
    {
        $logo = self::logo();
        $mark = '' !== $logo
            ? sprintf('<img class="mizzey-staff-bar__logo" src="%s" alt="%s">', esc_url($logo), esc_attr(get_bloginfo('name', 'display')))
            : '<span class="mizzey-staff-bar__name">' . esc_html(get_bloginfo('name', 'display')) . '</span>';
        $here = set_url_scheme('http://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '')); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

        printf( // phpcs:ignore WordPress.Security.EscapeOutput
            '<header class="mizzey-staff-bar"><a class="mizzey-staff-bar__home" href="%s">%s</a>%s</header>',
            esc_url(home_url('/')),
            $mark, // phpcs:ignore WordPress.Security.EscapeOutput
            self::languageLink(remove_query_arg(['loggedout', 'reauth'], $here), is_rtl()) // phpcs:ignore WordPress.Security.EscapeOutput
        );
    }

    /**
     * The sign-in screens print the language they speak. WordPress picks it from `wp_lang` (determine_locale), but WPML
     * reads `wp_lang` only on an address that names wp-login.php, so at the sign-in slug it sets lang="en-US" on an
     * Arabic page. Last on language_attributes, the lang is the one the words are in.
     */
    public static function speak(): void
    {
        add_filter('language_attributes', [self::class, 'lang'], PHP_INT_MAX, 1);
    }

    public static function lang(mixed $output): string
    {
        $lang = str_replace('_', '-', (string) determine_locale());

        return '' === $lang ? (string) $output : (string) preg_replace('/\blang="[^"]*"/', 'lang="' . esc_attr($lang) . '"', (string) $output);
    }

    /**
     * The other language's link: WordPress's own `wp_lang` choice on the same address. WPML cannot route /ar/ in front
     * of the sign-in slug (CoreX serves the door from the raw path before WPML reads it, so /ar/<slug>/ is the theme's
     * 404); `wp_lang` also sets WordPress's cookie on the door's path, so the next screens (a spent link, a saved
     * password) stay in the language chosen, and the reset cookie, on the same path, is kept.
     */
    public static function languageLink(string $url, bool $arabic): string
    {
        $other = add_query_arg('wp_lang', $arabic ? 'en_US' : 'ar', remove_query_arg('wp_lang', $url));

        return $arabic
            ? sprintf('<a class="mizzey-staff-bar__language" lang="en" hreflang="en" href="%s">%s</a>', esc_url($other), 'English')
            : sprintf('<a class="mizzey-staff-bar__language" lang="ar" hreflang="ar" href="%s">%s</a>', esc_url($other), 'العربية');
    }

    public static function footer(): void
    {
        $typed = '' !== self::$kept ? self::$kept : self::$typed;
        echo self::aside($typed, 'locked' === self::$state ? (self::$wait ?? -1) : null, self::account(), self::logo(), self::$kept); // phpcs:ignore WordPress.Security.EscapeOutput
    }

    /**
     * The keycard and the reader, a picture hidden from assistive technology. The card prints initials from the typed
     * email only (never a name from an account), and the reader shows the lock's wait. A wait of -1 is a lock whose
     * time cannot be read. The data the script needs rides on the picture.
     */
    public static function aside(string $typed, ?int $wait, string $account, string $logo, string $keep = ''): string
    {
        $initials = self::initials($typed);
        $locked = null !== $wait;
        $seconds = $locked && $wait >= 0 ? $wait : null;
        $reader = $locked ? self::readerWords($seconds) : __('Staff only', 'mizzey-site');
        $minutes = [];
        if (null !== $seconds) {
            for ($left = (int) ceil($seconds / 60); $left >= 0; $left--) {
                $minutes[$left] = [self::lockWords($left > 0 ? $left * 60 : 0), self::readerWords($left > 0 ? $left * 60 : 0)];
            }
        }
        $data = [
            'member' => __('Staff member', 'mizzey-site'),
            'nobody' => _x('Your name', 'staff keycard', 'mizzey-site'),
            'show' => _x('Show', 'password', 'mizzey-site'),
            'hide' => _x('Hide', 'password', 'mizzey-site'),
            'entrance' => __('This entrance is for the Mizzey team. We are taking you to your account.', 'mizzey-site'),
            'account' => $account,
            'placeholder' => 'name@mizzey.com',
            'ready' => __('Staff only', 'mizzey-site'),
            'welcome' => __('Welcome in', 'mizzey-site'),
            // The Sign in button's busy word while the server answers (the shopper sign-in's word).
            'busy' => __('Checking', 'mizzey-site'),
            // Where WordPress sends a sign-in when the form names no destination: only arriving there is a sign-in.
            'admin' => admin_url(),
            'intro' => __('For the Mizzey team. Sign in to start your shift.', 'mizzey-site'),
            'offline' => __('We could not reach the store. Check your connection and try again.', 'mizzey-site'),
            'wait' => $seconds ?? 0,
            'keep' => $keep,
            'minutes' => $minutes,
        ];
        // The square ZZ mark, as the theme draws it; the footer logo only if the theme is not there.
        $zz = 'MizzeySite\\Theme\\Components\\zz';
        $watermark = function_exists($zz)
            ? '<span class="mizzey-staff-card__watermark">' . $zz() . '</span>'
            : ('' !== $logo ? sprintf('<img class="mizzey-staff-card__watermark" src="%s" alt="">', esc_url($logo)) : '');

        return sprintf('<div class="mizzey-staff-aside" aria-hidden="true" data-mizzey-staff="%s">', esc_attr((string) wp_json_encode($data)))
            . sprintf('<div class="%s" dir="%s">', 'mizzey-staff-card' . ('' !== $initials ? ' is-named' : ''), function_exists('is_rtl') && is_rtl() ? 'rtl' : 'ltr') . $watermark
            . '<span class="mizzey-staff-card__slot"></span><span class="mizzey-staff-card__label">' . esc_html__('Mizzey staff', 'mizzey-site') . '</span>'
            . '<span class="mizzey-staff-card__mark"></span><span class="mizzey-staff-card__who"><span class="mizzey-staff-card__avatar">' . esc_html($initials) . '</span>'
            . '<span class="mizzey-staff-card__name">' . esc_html('' !== $initials ? __('Staff member', 'mizzey-site') : _x('Your name', 'staff keycard', 'mizzey-site')) . '</span></span></div>'
            . sprintf('<div class="%s"><span class="mizzey-staff-reader__slot"></span>', 'mizzey-staff-reader' . ($locked ? ' is-locked' : ''))
            . '<span class="mizzey-staff-reader__status"><span class="mizzey-staff-reader__dot"></span><span class="mizzey-staff-reader__words">' . esc_html($reader) . '</span></span></div>'
            . '</div>';
    }

    /** Up to two initials from the typed address's name part: "nour.hassan@..." gives NH. */
    public static function initials(string $typed): string
    {
        $name = explode('@', $typed, 2)[0];
        $parts = array_values(array_filter(preg_split('/[._\-+\s]+/', $name) ?: [], static fn (string $part): bool => '' !== $part));
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= mb_strtoupper(mb_substr($part, 0, 1));
        }

        return $letters;
    }

    /**
     * Where a successful sign-in goes: a shopper bound for the back office lands on My Account (the wrong entrance);
     * staff, and any other requested page, keep WordPress's way.
     */
    public static function entrance(mixed $redirect, mixed $requested = '', mixed $user = null): mixed
    {
        $user ??= $requested;
        if (! $user instanceof WP_User || ! is_string($redirect)) {
            return $redirect;
        }
        // The same staff test as the activity log (StaffActivityLog::isStaff).
        if (user_can($user, 'edit_posts') || user_can($user, 'manage_woocommerce') || user_can($user, 'edit_shop_orders')) {
            return $redirect;
        }
        $path = (string) preg_replace('#^https?://[^/]+#i', '', $redirect);
        $admin = (string) preg_replace('#^https?://[^/]+#i', '', admin_url());
        if (! str_starts_with($path, $admin) && ! str_starts_with($redirect, admin_url())) {
            return $redirect;
        }

        return self::account() ?: $redirect;
    }

    /**
     * A shopper's right password at wp-login gives no session (spec 070 FR-001): this door has no bot check, so it is
     * the team's only, and the notice sends the shopper to My Account's sign-in. Only after WordPress has checked the
     * password (20), so a wrong password still gets the one staff notice and nothing here tells an account apart.
     * WooCommerce's own sign-in, application passwords and WP-CLI never reach wp-login.php and are left alone.
     */
    public static function wrongDoor(mixed $user): mixed
    {
        if (! $user instanceof WP_User || 'wp-login.php' !== ($GLOBALS['pagenow'] ?? '') || ! did_action('login_init')
            || StaffReset::staff($user)) {
            return $user;
        }
        $account = self::account();

        return new WP_Error('mizzey_shopper_door', '' === $account
            ? esc_html__('This sign-in is for the Mizzey team. Sign in to your account on the store instead.', 'mizzey-site')
            : sprintf(
                /* translators: %s: a link to the My Account sign-in, its words "sign in to your account". */
                esc_html__('This sign-in is for the Mizzey team. Please %s on the store instead.', 'mizzey-site'),
                sprintf('<a href="%s">%s</a>', esc_url($account), esc_html__('sign in to your account', 'mizzey-site')),
            ));
    }

    /**
     * wp-login's lost password sends its letter to staff only (spec 070 FR-001); a shopper's address gets the same
     * "check your email" screen and no letter, so the screen tells no one which addresses are shoppers. Shoppers reset
     * on My Account, behind the check.
     */
    public static function staffLetter(mixed $send, mixed $login = '', mixed $user = null): mixed
    {
        if (! $send || 'wp-login.php' !== ($GLOBALS['pagenow'] ?? '') || ! $user instanceof WP_User) {
            return $send;
        }

        return StaffReset::staff($user);
    }

    private static function account(): string
    {
        return function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('myaccount') : '';
    }

    /** The logo for the Indigo footer, as the footer block names it, or an empty string (the name stands in). */
    public static function logo(): string
    {
        $part = function_exists('get_block_template') ? get_block_template(get_stylesheet() . '//footer', 'wp_template_part') : null;
        if (! $part || ! preg_match('/"darkLogo":(\d+)/', (string) $part->content, $match)) {
            return '';
        }

        return (string) wp_get_attachment_image_url((int) $match[1], 'medium');
    }

    /** Whether the browser still holds a signed-in cookie whose time ran out (the session ended, not a first visit). */
    private static function expiredCookie(): bool
    {
        $cookie = wp_parse_auth_cookie('', 'logged_in');

        return is_array($cookie) && (int) $cookie['expiration'] < time();
    }

    /** Seconds left on CoreX's lock for the typed identity and this address, or null when CoreX cannot tell. */
    private static function remaining(): ?int
    {
        $identity = isset($_POST['log']) ? sanitize_user(wp_unslash((string) $_POST['log'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        if ('' === $identity || ! class_exists(Boot::class) || ! Boot::booted()) {
            return null;
        }
        try {
            $container = Boot::app()->container();
            $agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : 'unknown';
            $decision = $container->make(LoginProtectionService::class)->assess(new LoginProtectionContext(
                identity: $identity,
                clientIp: $container->make(ClientIpResolver::class)->resolve($_SERVER),
                userAgent: substr('' === $agent ? 'unknown' : $agent, 0, 255),
            ), new \DateTimeImmutable('now'));
            if (! $decision->locked || null === $decision->lockedUntil) {
                return null;
            }

            return max(0, $decision->lockedUntil->getTimestamp() - time());
        } catch (Throwable) {
            return null;
        }
    }
}
