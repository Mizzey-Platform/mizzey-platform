<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use WP_Error;
use WP_User;

/**
 * The staff door's password reset (specs/078, slice 3): WordPress's own lost password, check-your-email, reset link and
 * new password screens, dressed as C1-Staff-Sign-In through the supported wp-login hooks only.
 *
 * The request screen is shared with anyone who opens it, so it is dressed by the screen, never by the account, and it
 * answers every address alike (AC-5): an address with no account gets the same redirect to "Check your email" as one
 * with an account, and no email. An account that is not staff keeps WordPress's own letter and its own plain reset
 * screen, so only staff open a dressed link. The recovery limits (RecoveryLimiter, CoreX) run before this and keep
 * their refusal. The duration on "Check your email" is the effective link lifetime (password_reset_expiration), not the
 * drawn 30 minutes unless that is the lifetime (open design gap 4).
 *
 * The new password screen is dressed only after WordPress itself accepted the link (validate_password_reset runs after
 * check_password_reset_key), and only for a staff account. WordPress keeps the key check, the mismatch check, the save
 * and the session rules (the reset never signs anyone in); WP 2FA keeps the second step on the next sign-in. Once the
 * password is saved, staff land on the sign-in form with the "Password changed" notice. A spent, invalid or expired link
 * is WordPress's own redirect to the request screen, drawn as "This link no longer works" (open design gap 3).
 *
 * Register ids: NFR-05, AUTH-15, ADM-131. See specs/078-staff-sign-in-as-drawn.
 */
final class StaffReset
{
    /** The screen being drawn: request, spent, sent, set or mismatch; '' when nothing is dressed. */
    private static string $state = '';

    public static function register(): void
    {
        add_action('login_init', [self::class, 'init']);
    }

    public static function init(): void
    {
        self::$state = '';
        // phpcs:disable WordPress.Security.NonceVerification -- only reads which wp-login screen is printed.
        if (! empty($_REQUEST['interim-login'])) {
            return;
        }
        $action = isset($_REQUEST['action']) ? sanitize_key(wp_unslash((string) $_REQUEST['action'])) : 'login';
        $error = isset($_GET['error']) ? sanitize_key(wp_unslash((string) $_GET['error'])) : '';
        if (in_array($action, ['lostpassword', 'retrievepassword'], true)) {
            add_filter('lostpassword_redirect', [self::class, 'sentAddress'], 20, 1);
            add_filter('lostpassword_errors', [self::class, 'same'], 100, 2);
            self::dress(in_array($error, ['invalidkey', 'expiredkey'], true) ? 'spent' : 'request');
        } elseif (isset($_GET['checkemail']) && 'confirm' === $_GET['checkemail']) {
            self::dress('sent');
        } elseif (in_array($action, ['rp', 'resetpass'], true) && ! isset($_GET['key'])) {
            // After PasswordRules (10): the screen is known only once WordPress accepted the link.
            add_action('validate_password_reset', [self::class, 'decide'], 1000, 2);
        }
        // phpcs:enable WordPress.Security.NonceVerification
    }

    public static function state(): string
    {
        return self::$state;
    }

    /**
     * Whether the request must be answered as if a link was sent although WordPress would refuse it: an address or a
     * username with no account. Any other refusal (empty field, the recovery limit) keeps its own words.
     */
    public static function hidden(WP_Error $errors, mixed $user): bool
    {
        $codes = $errors->get_error_codes();

        return ['invalid_email'] === $codes || ([] === $codes && ! $user instanceof WP_User);
    }

    /** lostpassword_errors: an unknown address goes where a sent link goes, with no email (AC-5). */
    public static function same(mixed $errors, mixed $user = null): mixed
    {
        if (! $errors instanceof WP_Error || ! self::hidden($errors, $user)) {
            return $errors;
        }
        $to = ! empty($_REQUEST['redirect_to']) ? (string) wp_unslash($_REQUEST['redirect_to']) : self::sentAddress(''); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
        wp_safe_redirect($to);
        exit;
    }

    /** "Check your email" at the address this screen was opened on (the sign-in slug and its language). */
    public static function sentAddress(mixed $redirect = ''): string
    {
        return is_string($redirect) && '' !== $redirect ? $redirect : self::door(['checkemail' => 'confirm']);
    }

    /** The door's own address, as this request reached it, with the given query values only. */
    public static function door(array $args = []): string
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $path = isset($_SERVER['REQUEST_URI']) ? strtok((string) $_SERVER['REQUEST_URI'], '?') : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $url = '' !== $host && is_string($path) && '' !== $path ? set_url_scheme('http://' . $host . $path) : wp_login_url();
        foreach ($args as $key => $value) {
            $url = add_query_arg($key, $value, $url);
        }

        return $url;
    }

    /** validate_password_reset: WordPress accepted the link; a staff account gets the drawn screen. */
    public static function decide(mixed $errors, mixed $user = null): void
    {
        if (! $user instanceof WP_User || ! self::staff($user) || '' !== self::$state) {
            return;
        }
        $mismatch = $errors instanceof WP_Error && in_array('password_reset_mismatch', $errors->get_error_codes(), true);
        self::dress($mismatch ? 'mismatch' : 'set');
        add_action('after_password_reset', [self::class, 'changed'], PHP_INT_MAX, 1);
    }

    /** The same staff test as the door's entrance and the activity log. */
    public static function staff(WP_User $user): bool
    {
        return user_can($user, 'edit_posts') || user_can($user, 'manage_woocommerce') || user_can($user, 'edit_shop_orders');
    }

    /** The password is saved (after every other after_password_reset hook): the sign-in form, with its notice. */
    public static function changed(): void
    {
        wp_safe_redirect(self::door(['password' => 'changed']));
        exit;
    }

    /** How long the link works, from the lifetime WordPress applies; '' when there is none to say. */
    public static function lifetime(int $seconds): string
    {
        if ($seconds <= 0) {
            return '';
        }
        if (0 === $seconds % HOUR_IN_SECONDS) {
            $hours = intdiv($seconds, HOUR_IN_SECONDS);

            /* translators: %d: whole hours a password reset link keeps working. */
            return sprintf(_nx('It works for %d hour.', 'It works for %d hours.', $hours, 'staff reset link', 'mizzey-site'), $hours);
        }
        $minutes = (int) ceil($seconds / MINUTE_IN_SECONDS);

        /* translators: %d: minutes a password reset link keeps working. */
        return sprintf(_nx('It works for %d minute.', 'It works for %d minutes.', $minutes, 'staff reset link', 'mizzey-site'), $minutes);
    }

    private static function dress(string $state): void
    {
        self::$state = $state;
        $hooks = [
            ['login_enqueue_scripts', [self::class, 'assets'], 10, 1],
            ['login_enqueue_scripts', [StaffDoor::class, 'quietCorex'], 21, 1],
            ['login_head', [StaffDoor::class, 'faces'], 10, 1],
            ['login_headerurl', static fn (): string => home_url('/'), 10, 1],
            ['login_headertext', static fn (): string => get_bloginfo('name', 'display'), 10, 1],
            ['login_title', static fn (): string => sprintf('%s | %s', __('Staff door', 'mizzey-site'), get_bloginfo('name', 'display')), 10, 1],
            ['login_body_class', [self::class, 'bodyClass'], 20, 1],
            ['login_display_language_dropdown', '__return_false', 10, 1],
            ['shake_error_codes', '__return_empty_array', 10, 1],
            ['gettext', [self::class, 'words'], 10, 3],
            ['login_url', static fn (): string => self::door(), 10, 1],
            ['wp_login_errors', [self::class, 'quiet'], 20, 1],
            ['login_message', [self::class, 'head'], 20, 1],
            ['login_errors', [self::class, 'shown'], 10, 1],
            ['login_header', [StaffDoor::class, 'bar'], 10, 1],
            ['login_footer', [self::class, 'footer'], 10, 1],
            ['password_hint', [self::class, 'guidance'], 20, 1],
            ['resetpass_form', [self::class, 'correction'], 10, 1],
        ];
        foreach ($hooks as [$hook, $callback, $priority, $args]) {
            add_filter($hook, $callback, $priority, $args);
        }
    }

    /** The door's sheets and faces, this screen's sheet and script; WordPress's password script is replaced on Set. */
    public static function assets(): void
    {
        StaffDoor::assets();
        wp_dequeue_script('mizzey-staff-door');
        $dir = dirname(__DIR__, 2) . '/assets/';
        $main = dirname(__DIR__, 2) . '/mizzey-site.php';
        $deps = [];
        if (in_array(self::$state, ['set', 'mismatch'], true)) {
            // user-profile.js fills in a generated password in plain text and hides Type it again, which the board
            // does not draw; the strength meter it uses (WordPress's zxcvbn) stays, and so does its weak password check.
            wp_dequeue_script('user-profile');
            $deps = ['password-strength-meter'];
        }
        wp_enqueue_style('mizzey-staff-reset', plugins_url('assets/staff-reset.css', $main), ['mizzey-staff-door'], (string) filemtime($dir . 'staff-reset.css'));
        wp_enqueue_script('mizzey-staff-reset', plugins_url('assets/staff-reset.js', $main), $deps, (string) filemtime($dir . 'staff-reset.js'), ['in_footer' => true, 'strategy' => 'defer']);
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    public static function bodyClass(array $classes): array
    {
        $classes = array_values(array_filter($classes, static fn ($name): bool => 'corex-login' !== $name && ! str_starts_with((string) $name, 'corex-appearance-')));
        $classes[] = 'mizzey-staff';
        $classes[] = 'mizzey-staff--reset';
        $classes[] = 'mizzey-staff--' . self::$state;

        return $classes;
    }

    /** The drawn words for WordPress's own labels on these screens. */
    public static function words(string $translation, string $text, string $domain): string
    {
        if ('default' !== $domain) {
            return $translation;
        }

        return match ($text) {
            'Username or Email Address' => __('Work email', 'mizzey-site'),
            'Get New Password' => __('Send the link', 'mizzey-site'),
            'Log in' => __('Go to sign in', 'mizzey-site'),
            'New password' => __('New password', 'mizzey-site'),
            'Confirm new password' => __('Type it again', 'mizzey-site'),
            'Save Password' => __('Save password', 'mizzey-site'),
            default => $translation,
        };
    }

    /** "Check your email": WordPress's confirmation line gives way to the drawn head. */
    public static function quiet(mixed $errors): mixed
    {
        if ('sent' !== self::$state || ! $errors instanceof WP_Error || ['confirm'] !== $errors->get_error_codes()) {
            return $errors;
        }

        return new WP_Error();
    }

    /** The eyebrow, the title and the drawn line (with its link on the two screens that have no form). */
    public static function head(mixed $message): string
    {
        $intro = '';
        $link = '';
        switch (self::$state) {
            case 'request':
                $title = __('Reset your password', 'mizzey-site');
                $intro = __('Type your work email. If it belongs to a staff account, we send a link to set a new password.', 'mizzey-site');
                break;
            case 'spent':
                $title = __('This link no longer works', 'mizzey-site');
                $intro = __('It has expired or was already used. Ask for a new one.', 'mizzey-site');
                $link = sprintf('<p class="mizzey-staff-head__action"><a class="mizzey-staff-button" href="%s">%s</a></p>', esc_url(self::door(['action' => 'lostpassword'])), esc_html_x('Send a new link', 'staff reset', 'mizzey-site'));
                break;
            case 'sent':
                $title = __('Check your email', 'mizzey-site');
                $intro = trim(__('If that address belongs to a staff account, a link is on its way.', 'mizzey-site') . ' '
                    . self::lifetime((int) apply_filters('password_reset_expiration', DAY_IN_SECONDS)));
                $link = sprintf('<p class="mizzey-staff-head__back"><a class="mizzey-staff-back" href="%s">%s</a></p>', esc_url(self::door()), esc_html__('Go to sign in', 'mizzey-site'));
                break;
            default:
                $title = __('Set a new password', 'mizzey-site');
        }

        return '<div class="mizzey-staff-head"><p class="mizzey-staff-head__eyebrow">' . esc_html__('Staff entrance', 'mizzey-site') . '</p>'
            . '<h2 class="mizzey-staff-head__title">' . esc_html($title) . '</h2>'
            . ('' !== $intro ? '<p class="mizzey-staff-head__intro">' . esc_html($intro) . '</p>' : '') . $link . '</div>';
    }

    /**
     * WordPress's refusal, drawn as the alert above the button. The spent link's own error is said by the head; the
     * mismatch is said under Type it again (correction()), so neither repeats here.
     */
    public static function shown(mixed $html): string
    {
        if (in_array(self::$state, ['spent', 'mismatch', 'sent'], true)) {
            return '';
        }
        $text = trim(wp_strip_all_tags(str_replace(['<strong>', '</strong>'], '', (string) $html)));
        $typed = isset($_POST['user_login']) && is_string($_POST['user_login']) ? trim(wp_unslash($_POST['user_login'])) : null; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
        if ('' === $text || ('request' === self::$state && '' === $typed)) {
            $text = __('Type your work email.', 'mizzey-site');
        }

        return '<span class="mizzey-staff-alert" role="alert"><span class="mizzey-staff-alert__icon" aria-hidden="true"></span>'
            . '<span class="mizzey-staff-alert__text">' . esc_html($text) . '</span></span>';
    }

    /** The current guidance under New password (open design gap 5): advice only, it adds no rule. */
    public static function guidance(mixed $hint): string
    {
        return in_array(self::$state, ['set', 'mismatch'], true) ? __('At least 12 characters, with a number.', 'mizzey-site') : (string) $hint;
    }

    /** The correction under Type it again, for a mismatch WordPress refused (open design gap 3). */
    public static function correction(): void
    {
        if ('mismatch' !== self::$state) {
            return;
        }
        echo '<p class="mizzey-staff-correction" id="mizzey-staff-correction"><span class="mizzey-staff-alert" role="alert"><span class="mizzey-staff-alert__icon" aria-hidden="true"></span>'
            . '<span class="mizzey-staff-alert__text">' . esc_html__('The two passwords do not match. Type it again.', 'mizzey-site') . '</span></span></p>';
    }

    /** The keycard with no name, the reader at rest; then the words the script needs, on a hidden element of their own. */
    public static function footer(): void
    {
        $aside = StaffDoor::aside('', null, '', StaffDoor::logo());
        $data = [
            'strength' => [
                'weak' => _x('Weak', 'password strength', 'mizzey-site'),
                'fair' => _x('Fair', 'password strength', 'mizzey-site'),
                'good' => _x('Good', 'password strength', 'mizzey-site'),
                'strong' => _x('Strong', 'password strength', 'mizzey-site'),
            ],
            'guidance' => __('At least 12 characters, with a number.', 'mizzey-site'),
            'mismatch' => __('The two passwords do not match. Type it again.', 'mizzey-site'),
            'empty' => __('Type your work email.', 'mizzey-site'),
            'offline' => __('We could not reach the store. Check your connection and try again.', 'mizzey-site'),
        ];
        echo $aside . sprintf('<div hidden data-mizzey-reset="%s"></div>', esc_attr((string) wp_json_encode($data))); // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
