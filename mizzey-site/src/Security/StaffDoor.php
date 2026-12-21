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
 * the styles or the script absent the plain screen still signs in, and the 2FA challenge (008) still follows.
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
    /** The drawing's state on this response: '', wrong, locked, signed-out or expired. */
    private static string $state = '';

    /** Seconds left on CoreX's lock, when it can be read. */
    private static ?int $wait = null;

    /** The email WordPress keeps in the field after a refusal. */
    private static string $typed = '';

    private const REFUSED = ['authentication_failed', 'invalid_username', 'invalid_email', 'incorrect_password',
        'empty_password', 'empty_username'];

    public static function register(): void
    {
        add_action('login_init', [self::class, 'init']);
        add_filter('login_redirect', [self::class, 'entrance'], 20, 3);
    }

    /** Dresses the sign-in screen only; recovery, reset and the challenge keep WordPress's look until their slices. */
    public static function init(): void
    {
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash($_REQUEST['action'])) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification
        if (! in_array($action, ['login', ''], true) || ! empty($_REQUEST['interim-login'])) { // phpcs:ignore WordPress.Security.NonceVerification
            return;
        }

        add_action('login_enqueue_scripts', [self::class, 'assets']);
        add_filter('login_headerurl', static fn (): string => home_url('/'));
        add_filter('login_headertext', static fn (): string => get_bloginfo('name', 'display'));
        add_filter('login_title', static fn (): string => sprintf('%s | %s', __('Staff door', 'mizzey-site'), get_bloginfo('name', 'display')));
        add_filter('login_body_class', [self::class, 'bodyClass']);
        add_filter('login_display_language_dropdown', '__return_false');
        add_filter('login_remember_me_help_text', '__return_empty_string');
        add_filter('shake_error_codes', '__return_empty_array');
        add_filter('gettext', [self::class, 'words'], 10, 3);
        add_filter('lost_password_html_link', static fn (): string => sprintf(
            '<a class="wp-login-lost-password" href="%s">%s</a>',
            esc_url(wp_lostpassword_url()),
            esc_html__('Trouble signing in?', 'mizzey-site'),
        ));
        add_filter('wp_login_errors', [self::class, 'errors'], 20);
        add_filter('login_message', [self::class, 'head']);
        add_filter('login_errors', [self::class, 'shown']);
        add_filter('login_messages', [self::class, 'shown']);
        add_action('login_header', [self::class, 'bar']);
        add_action('login_footer', [self::class, 'footer']);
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
        wp_enqueue_script('mizzey-staff-door', plugins_url('assets/staff-door.js', $main), [], (string) filemtime($dir . 'staff-door.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }

    /** @param string[] $classes */
    public static function bodyClass(array $classes): array
    {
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
        [self::$state, $errors] = self::refusal($errors, $locked ? self::remaining() : null);
        self::$wait = $locked ? self::remaining() : null;
        if (in_array(self::$state, ['wrong', 'locked'], true) && isset($_POST['log'])) { // phpcs:ignore WordPress.Security.NonceVerification
            self::$typed = sanitize_text_field(wp_unslash((string) $_POST['log'])); // phpcs:ignore WordPress.Security.NonceVerification
        }

        return $errors;
    }

    /**
     * The staff answer for a wp-login error: [state, errors]. Credential refusals and the lock become one notice under
     * `incorrect_password`, signed out and session expired become quiet messages, and anything else passes unchanged.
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
        if ('expired' === $code) {
            return ['expired', new WP_Error('expired', __('Your session ended after a quiet while. Sign in to carry on where you were.', 'mizzey-site'), 'message')];
        }

        return ['', $errors];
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

    /** The eyebrow, the title and, while no notice stands in its place, the line under it. */
    public static function head(string $message): string
    {
        $intro = '' === self::$state
            ? '<p class="mizzey-staff-head__intro">' . esc_html__('For the Mizzey team. Sign in to start your shift.', 'mizzey-site') . '</p>'
            : '';

        return '<div class="mizzey-staff-head"><p class="mizzey-staff-head__eyebrow">' . esc_html__('Staff entrance', 'mizzey-site') . '</p>'
            . '<h2 class="mizzey-staff-head__title">' . esc_html__('Staff door', 'mizzey-site') . '</h2>' . $intro . '</div>' . $message;
    }

    /** WordPress's error or message text, drawn as the state's notice. */
    public static function shown(string $html): string
    {
        return '' === self::$state ? $html : self::notice(self::$state, wp_strip_all_tags($html));
    }

    /** One notice: an icon tile and the words, announced as an alert for a refusal and as a status otherwise. */
    public static function notice(string $state, string $text): string
    {
        $alert = in_array($state, ['wrong', 'locked'], true);
        $paths = match ($state) {
            'signed-out' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5"/><path d="M12 7.6v.01"/>',
            'expired' => '<path d="M12 4.5l8.5 14.5h-17z"/><path d="M12 10v4"/><path d="M12 16.6v.01"/>',
            default => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5v5.5"/><path d="M12 16.4v.01"/>',
        };

        return sprintf(
            '<div class="mizzey-staff-notice mizzey-staff-notice--%1$s" role="%2$s"><span class="mizzey-staff-notice__icon" aria-hidden="true">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">%3$s</svg>'
            . '</span><p class="mizzey-staff-notice__text">%4$s</p></div>',
            esc_attr($state),
            $alert ? 'alert' : 'status',
            $paths,
            esc_html($text),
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

    /** The other language's link: WordPress's own `wp_lang` choice, keeping the rest of the address. */
    public static function languageLink(string $url, bool $arabic): string
    {
        $url = remove_query_arg('wp_lang', $url);

        return $arabic
            ? sprintf('<a class="mizzey-staff-bar__language" lang="en" hreflang="en" href="%s">%s</a>', esc_url(add_query_arg('wp_lang', 'en_US', $url)), 'English')
            : sprintf('<a class="mizzey-staff-bar__language" lang="ar" hreflang="ar" href="%s">%s</a>', esc_url(add_query_arg('wp_lang', 'ar', $url)), 'العربية');
    }

    public static function footer(): void
    {
        echo self::aside(self::$typed, 'locked' === self::$state ? (self::$wait ?? -1) : null, self::account(), self::logo()); // phpcs:ignore WordPress.Security.EscapeOutput
    }

    /**
     * The keycard and the reader, a picture hidden from assistive technology. The card prints initials from the typed
     * email only (never a name from an account), and the reader shows the lock's wait. A wait of -1 is a lock whose
     * time cannot be read. The data the script needs rides on the picture.
     */
    public static function aside(string $typed, ?int $wait, string $account, string $logo): string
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
            'until' => null !== $seconds ? time() + $seconds : 0,
            'minutes' => $minutes,
        ];
        $watermark = '' !== $logo ? sprintf('<img class="mizzey-staff-card__watermark" src="%s" alt="">', esc_url($logo)) : '';

        return sprintf('<div class="mizzey-staff-aside" aria-hidden="true" data-mizzey-staff="%s">', esc_attr((string) wp_json_encode($data)))
            . sprintf('<div class="%s" dir="ltr">', 'mizzey-staff-card' . ('' !== $initials ? ' is-named' : '')) . $watermark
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
        if (user_can($user, 'edit_posts') || user_can($user, 'manage_woocommerce')) {
            return $redirect;
        }
        if (! str_starts_with($redirect, admin_url())) {
            return $redirect;
        }

        return self::account() ?: $redirect;
    }

    private static function account(): string
    {
        return function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('myaccount') : '';
    }

    /** The logo for the Indigo footer, as the footer block names it, or an empty string (the name stands in). */
    private static function logo(): string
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
