<?php

declare(strict_types=1);

namespace MizzeySite\Security;

/**
 * The staff door's second step (spec 078, slice 2): WP 2FA's own challenge screen dressed as C1-Staff-Sign-In, Concept C
 * (the two-step code and the backup code), through the hooks WordPress and WP 2FA hand it. WP 2FA's form, nonce, fields
 * and limits stay WP 2FA's; nothing here signs anybody in. The screen names nobody before both factors pass: the card
 * keeps the typed email's initials and "Staff member", and the script prints a name only from the signed-in page that
 * WP 2FA's redirect returns (open design gap 1).
 *
 * Only the authenticator code and the backup code are dressed; an email code, an interim sign-in and WP 2FA's grace
 * screen keep WP 2FA's own look. Every printed part waits until WP 2FA is printing its challenge: its `wp-2fa-login`
 * body class, which only the challenge carries, added just before login_header().
 *
 * Which screen is dressed follows the provider WP 2FA itself resolves for the user (its own calls), never the request
 * alone, and every call into WP 2FA is guarded: if one fails, the screen keeps WP 2FA's look and WP 2FA goes on.
 */
final class StaffChallenge
{
    private const PROVIDERS = ['totp', 'backup_codes'];

    private const LOGIN = 'WP2FA\\Authenticator\\Login';

    private const HELPER = 'WP2FA\\Admin\\Helpers\\User_Helper';

    private const BACKUP = 'WP2FA\\Methods\\Backup_Codes';

    private const SETTINGS = 'WP2FA\\WP2FA';

    private static string $provider = '';

    private static bool $on = false;

    private static bool $wrong = false;

    private static string $typed = '';

    private static bool $buffering = false;

    public static function register(): void
    {
        // CoreX serves its custom sign-in address on wp_loaded priority 1 (LoginRouteGuard::serveRequest requires
        // wp-login.php and exits), and WP 2FA checks a code and prints the challenge again from inside that request, so
        // the screen must be known before CoreX's priority, as TwoFactor::guardEarlyWrites is.
        add_action('wp_loaded', [self::class, 'early'], 0);
        // The first challenge is printed by WP 2FA on wp_login (priority 20), after the door takes its dress off (0).
        add_action('wp_login', [self::class, 'afterPassword'], 1, 2);
    }

    /** A code posted back to the challenge, or WP 2FA's link to the backup code (or back to the 6-digit code). */
    public static function early(): void
    {
        if (! self::onLoginScreen()) {
            return;
        }
        try {
            // phpcs:disable WordPress.Security.NonceVerification -- WP 2FA checks its own nonce; this only reads which screen it prints.
            if (isset($_POST['wp-auth-id'], $_POST['wp-auth-nonce'])) {
                self::pending((int) $_POST['wp-auth-id'], (string) wp_unslash($_POST['wp-auth-nonce']), sanitize_key(wp_unslash((string) ($_POST['provider'] ?? ''))));
                // WP 2FA redirects on a right code; printed again after a code was posted, the code was refused. The body
                // class is printed before WP 2FA's error, so the refusal is known here.
                self::$wrong = '' !== self::$provider && ('' !== trim((string) ($_POST['authcode'] ?? '')) || '' !== trim((string) ($_POST['wp-2fa-backup-code'] ?? '')));
            } elseif ('backup_2fa' === sanitize_key(wp_unslash((string) ($_GET['action'] ?? ''))) && isset($_GET['wp-auth-id'], $_GET['wp-auth-nonce'])) {
                self::pending((int) $_GET['wp-auth-id'], (string) wp_unslash($_GET['wp-auth-nonce']), sanitize_key(wp_unslash((string) ($_GET['provider'] ?? ''))));
            }
            // phpcs:enable WordPress.Security.NonceVerification
        } catch (\Throwable $e) {
            self::$provider = '';
        }
    }

    /**
     * A sign-in waiting for its second step, named by WP 2FA's own wp-auth-id. The card keeps the staff member's
     * initials (from the account's email, never the name) only when WP 2FA's own nonce for that id still holds.
     */
    private static function pending(int $id, string $nonce, string $requested): void
    {
        $user = $id > 0 && function_exists('get_userdata') ? get_userdata($id) : false;
        if (! is_object($user)) {
            return;
        }
        $verified = is_callable([self::LOGIN, 'verify_login_nonce']) && true === (bool) call_user_func([self::LOGIN, 'verify_login_nonce'], $id, $nonce);
        self::dress(self::resolve($user, $requested), $verified ? (string) ($user->user_email ?? '') : '');
    }

    /** The provider WP 2FA prints for this user, by WP 2FA's own rule (Login::login_html): the asked one if allowed, else the user's. */
    private static function resolve(object $user, string $requested): string
    {
        $method = is_callable([self::HELPER, 'get_enabled_method_for_user']) ? (string) call_user_func([self::HELPER, 'get_enabled_method_for_user'], $user) : '';
        if ('' === $requested) {
            return $method;
        }
        if ('backup_codes' === $requested && is_callable([self::BACKUP, 'are_backup_codes_enabled_for_role']) && is_callable([self::HELPER, 'get_user_role'])
            && ! call_user_func([self::BACKUP, 'are_backup_codes_enabled_for_role'], call_user_func([self::HELPER, 'get_user_role'], $user))) {
            return $method;
        }
        if (is_callable([self::LOGIN, 'is_allowed_login_provider']) && ! call_user_func([self::LOGIN, 'is_allowed_login_provider'], $user, $requested)) {
            return $method;
        }

        return $requested;
    }

    /**
     * The password passed: WP 2FA prints the user's own method next, in this same request. This runs after WordPress
     * set the password's cookie and before WP 2FA (priority 20) clears it, so it fails closed: whatever goes wrong
     * here, the request goes on to WP 2FA, only undressed (FR-001).
     */
    public static function afterPassword(mixed $login = '', mixed $user = null): void
    {
        try {
            if (! self::onLoginScreen() || ! is_object($user) || ! is_callable([self::HELPER, 'get_enabled_method_for_user'])) {
                return;
            }
            $method = (string) call_user_func([self::HELPER, 'get_enabled_method_for_user'], $user);
            self::dress($method, isset($_POST['log']) ? (string) wp_unslash($_POST['log']) : ''); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
        } catch (\Throwable $e) {
            self::$provider = '';
        }
    }

    /** False when WP 2FA answers its challenge through its own REST script: then the press stays WP 2FA's. */
    public static function inPlace(): bool
    {
        if (! is_callable([self::SETTINGS, 'get_wp2fa_general_setting'])) {
            return true;
        }
        try {
            $rest = call_user_func([self::SETTINGS, 'get_wp2fa_general_setting'], 'enable_rest');
        } catch (\Throwable $e) {
            return false;
        }

        return ! (is_string($rest) ? ('' !== $rest && ! in_array(strtolower($rest), ['0', 'false', 'no', 'off'], true)) : (bool) $rest);
    }

    /**
     * WP 2FA is printing its challenge. Its login_html adds the `wp-2fa-login` body class just before login_header(), and
     * only the challenge carries it, so before the body is printed (the sheets at login_enqueue_scripts, the title) the
     * screen asks login_body_class what the body will carry. WP 2FA's login script is no signal: it is registered only
     * with WP 2FA's REST setting on, and then only at login_enqueue_scripts PHP_INT_MAX, after the sheets are chosen.
     */
    private static function live(): bool
    {
        if (self::$on || '' === self::$provider || ! function_exists('apply_filters')) {
            return self::$on;
        }
        try {
            apply_filters('login_body_class', [], $GLOBALS['action'] ?? 'login');
        } catch (\Throwable $e) {
            return false;
        }

        return self::$on;
    }

    private static function onLoginScreen(): bool
    {
        return 'wp-login.php' === ($GLOBALS['pagenow'] ?? '') && empty($_REQUEST['interim-login']); // phpcs:ignore WordPress.Security.NonceVerification
    }

    private static function dress(string $provider, string $typed = ''): void
    {
        self::$provider = '';
        if (! in_array($provider, self::PROVIDERS, true)) {
            return;
        }
        self::$provider = $provider;
        self::$typed = $typed;
        self::$on = false;
        self::$wrong = false;
        $hooks = [
            ['login_enqueue_scripts', [self::class, 'assets'], 10, 1],
            ['login_enqueue_scripts', [self::class, 'quiet'], 21, 1],
            ['login_head', [self::class, 'faces'], 10, 1],
            ['login_headerurl', static fn (mixed $url): mixed => self::live() ? home_url('/') : $url, 10, 1],
            ['login_headertext', static fn (mixed $text): mixed => self::live() ? get_bloginfo('name', 'display') : $text, 10, 1],
            ['login_title', static fn (mixed $title): mixed => self::live() ? sprintf('%s | %s', __('Staff door', 'mizzey-site'), get_bloginfo('name', 'display')) : $title, 10, 1],
            ['login_body_class', [self::class, 'bodyClass'], 20, 1],
            ['login_display_language_dropdown', '__return_false', 10, 1],
            ['gettext', [self::class, 'words'], 10, 3],
            ['wp_2fa_login_button_text', [self::class, 'button'], 10, 1],
            ['login_message', [self::class, 'head'], 20, 1],
            ['login_errors', [self::class, 'shown'], 10, 1],
            ['login_header', [self::class, 'bar'], 10, 1],
            ['login_footer', [self::class, 'footer'], 10, 1],
            ['wp_2fa_login_html_before_end', [self::class, 'hold'], 99, 1],
            ['wp_2fa_login_html_after_backup_providers', [self::class, 'links'], 10, 5],
        ];
        foreach ($hooks as [$hook, $callback, $priority, $args]) {
            add_filter($hook, $callback, $priority, $args);
        }
    }

    /** The staff door's sheets and faces, this screen's own sheet and script; the door's own script is not this screen's. */
    public static function assets(): void
    {
        if (! self::live()) {
            return;
        }
        StaffDoor::assets();
        wp_dequeue_script('mizzey-staff-door');
        $dir = dirname(__DIR__, 2) . '/assets/';
        $main = dirname(__DIR__, 2) . '/mizzey-site.php';
        wp_enqueue_style('mizzey-staff-challenge', plugins_url('assets/staff-challenge.css', $main), ['mizzey-staff-door'], (string) filemtime($dir . 'staff-challenge.css'));
        if (self::inPlace()) {
            wp_enqueue_script('mizzey-staff-challenge', plugins_url('assets/staff-challenge.js', $main), ['mizzey-staff-welcome'], (string) filemtime($dir . 'staff-challenge.js'), ['in_footer' => true, 'strategy' => 'defer']);
        }
    }

    public static function quiet(): void
    {
        if (self::live()) {
            StaffDoor::quietCorex();
        }
    }

    public static function faces(): void
    {
        if (self::live()) {
            StaffDoor::faces();
        }
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    public static function bodyClass(array $classes): array
    {
        if (! in_array('wp-2fa-login', $classes, true)) {
            return $classes;
        }
        self::$on = true;
        $classes = array_values(array_filter($classes, static fn ($name): bool => 'corex-login' !== $name && ! str_starts_with((string) $name, 'corex-appearance-')));
        $classes[] = 'mizzey-staff';
        $classes[] = 'mizzey-staff--challenge';
        if ('backup_codes' === self::$provider) {
            $classes[] = 'mizzey-staff--backup';
        }
        if (self::$wrong) {
            $classes[] = 'mizzey-staff--wrong';
        }

        return $classes;
    }

    /** WP 2FA's field label and the drawn link words, on the dressed challenge only. */
    public static function words(string $translation, string $text, string $domain): string
    {
        if ('wp-2fa' !== $domain || ! self::$on) {
            return $translation;
        }

        return match ($text) {
            'Verification Code:' => 'backup_codes' === self::$provider ? __('Backup code', 'mizzey-site') : __('6-digit code', 'mizzey-site'),
            default => $translation,
        };
    }

    public static function button(mixed $text): mixed
    {
        return self::live() ? __('Confirm', 'mizzey-site') : $text;
    }

    public static function head(string $message): string
    {
        if (! self::$on) {
            return $message;
        }
        $message = (string) preg_replace(
            ['#<p class="corex-login__subtitle">.*?</p>#s', '#<div class="corex-login__sso">.*?<div class="corex-login__divider">.*?</div></div>#s'],
            '',
            $message,
        );
        $backup = 'backup_codes' === self::$provider;

        return '<div class="mizzey-staff-head"><p class="mizzey-staff-head__eyebrow">' . esc_html__('Staff entrance', 'mizzey-site') . '</p>'
            . '<h2 class="mizzey-staff-head__title">' . ($backup ? esc_html__('Enter a backup code', 'mizzey-site') : esc_html__('Enter your code', 'mizzey-site')) . '</h2>'
            . '<p class="mizzey-staff-head__intro">' . ($backup
                ? esc_html__('Type one of the backup codes you saved. Each code works once.', 'mizzey-site')
                : esc_html__('Open your authenticator app and type the 6-digit code.', 'mizzey-site')) . '</p></div>' . $message;
    }

    /**
     * WP 2FA's refusal as the drawn line under the code: a code was posted and the challenge came back, whatever WP 2FA's
     * words for it in the site's language. WP 2FA says only that a code is invalid, so an expired code and a used backup
     * code read as a wrong one (the board's other two lines have no answer to come from).
     */
    public static function shown(mixed $html): mixed
    {
        if (! self::$on) {
            return $html;
        }
        $text = trim(wp_strip_all_tags((string) $html));
        if (self::$wrong) {
            $text = 'backup_codes' === self::$provider
                ? __('That backup code is not right. Check it and try again.', 'mizzey-site')
                : __('That code is not right. Check the app and try again.', 'mizzey-site');
        }

        return '<span class="mizzey-staff-alert" role="alert"><span class="mizzey-staff-alert__icon" aria-hidden="true"></span>'
            . '<span class="mizzey-staff-alert__text">' . esc_html($text) . '</span></span>';
    }

    public static function bar(): void
    {
        if (self::$on) {
            StaffDoor::bar();
        }
    }

    public static function footer(): void
    {
        if (self::$on) {
            echo StaffDoor::aside(self::$typed, null, '', StaffDoor::logo()); // phpcs:ignore WordPress.Security.EscapeOutput
        }
    }

    /** Holds what WP 2FA prints between the end of its form and its own hook, so its backup link can take the drawn words. */
    public static function hold(): void
    {
        if (self::$on && ! self::$buffering) {
            self::$buffering = ob_start();
        }
    }

    /**
     * The links under Confirm: WP 2FA's own backup link (its address, its nonce) with the drawn words, the way back to
     * the 6-digit code from the backup screen, and the way to sign in as someone else.
     */
    public static function links(mixed $user = null, mixed $provider = '', mixed $nonce = '', mixed $redirect = '', mixed $remember = false): void
    {
        if (! self::$on) {
            return;
        }
        $held = self::$buffering ? (string) ob_get_clean() : '';
        self::$buffering = false;
        echo preg_replace( // phpcs:ignore WordPress.Security.EscapeOutput
            '#(<p class="backup-methods">\s*<a [^>]*>).*?(</a>)#s',
            '$1' . esc_html__('Use a backup code', 'mizzey-site') . '$2',
            $held,
        );
        $links = [];
        if ('backup_codes' === $provider && is_object($user) && isset($user->ID)) {
            $back = wp_login_url();
            foreach (['action' => 'backup_2fa', 'provider' => 'totp', 'wp-auth-id' => (string) $user->ID, 'wp-auth-nonce' => (string) $nonce,
                'redirect_to' => (string) $redirect, 'rememberme' => (string) (int) $remember] as $key => $value) {
                $back = add_query_arg($key, rawurlencode($value), $back);
            }
            $links[] = sprintf('<a class="mizzey-staff-links__link" href="%s">%s</a>', esc_url($back), esc_html__('Use the 6-digit code instead', 'mizzey-site'));
        }
        $links[] = sprintf('<a class="mizzey-staff-links__link" href="%s">%s</a>', esc_url(wp_login_url()), esc_html__('Sign in as someone else', 'mizzey-site'));
        echo '<p class="mizzey-staff-links">' . implode('', $links) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
