<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use MizzeySite\Accounts\PasswordRules;
use WP_Error;
use WP_User;

/**
 * The staff door's password reset (specs/078, slice 3): WordPress's own lost password, check-your-email, reset link and
 * new password screens, dressed as C1-Staff-Sign-In through the supported wp-login hooks only.
 *
 * The request screen is shared with anyone who opens it, so it is dressed by the screen, never by the account, and it
 * answers every address alike (AC-5): an address with no account gets the same redirect to "Check your email" as one
 * with an account, and no email, through WordPress's own redirect expression, so both Location headers are the same. A
 * request the recovery limit stops (RecoveryLimiter, which still counts it) gets the same answer and no letter, so no
 * limit tells an account exists (his ruling on S1). Any other refusal reads the same for an account and for none. An
 * account that is not staff gets the same screens and no letter from here (StaffDoor::staffLetter, specs/070): shoppers
 * reset on My Account, whose link opens there, so only staff open a dressed link. The duration on "Check your email" is the effective link lifetime (password_reset_expiration), not the
 * drawn 30 minutes unless that is the lifetime (open design gap 4).
 *
 * The new password screen is dressed only after WordPress itself accepted the link (validate_password_reset runs after
 * check_password_reset_key), and only for a staff account. WordPress keeps the key check, the mismatch check, the save
 * and the session rules; the store's password rule (PasswordRules, on pass1) refuses a weak password, so the dressed
 * screen offers no weak-password override (the reset never signs anyone in); WP 2FA keeps the second step on the next sign-in. Once the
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
            add_action('lost_password', [self::class, 'undelivered'], 1, 1);
            self::dress(in_array($error, ['invalidkey', 'expiredkey'], true) ? 'spent' : 'request');
        } elseif (isset($_GET['checkemail']) && 'confirm' === $_GET['checkemail']) {
            self::dress('sent');
        } elseif (in_array($action, ['rp', 'resetpass'], true) && ! isset($_GET['key'])) {
            // After every other check (PasswordRules at 10): the screen is known only once WordPress accepted the link.
            add_action('validate_password_reset', [self::class, 'decide'], 1000, 2);
        }
        // phpcs:enable WordPress.Security.NonceVerification
    }

    public static function state(): string
    {
        return self::$state;
    }

    /** WordPress's own words for "no such account", which never reach the screen. */
    private const UNKNOWN = ['invalid_email', 'invalidcombo'];

    /**
     * Whether the request must be answered as if a link was sent although WordPress would not send one: an address or
     * a username with no account, or a request the recovery limit stopped (with or without an account). An empty field
     * keeps its own words, and so does any other refusal.
     */
    public static function hidden(WP_Error $errors, mixed $user): bool
    {
        $codes = array_values(array_diff($errors->get_error_codes(), self::UNKNOWN));
        if (in_array(RecoveryLimiter::ERROR, $codes, true)) {
            return true;
        }

        return [] === $codes && ! $user instanceof WP_User;
    }

    /**
     * lostpassword_errors: an unknown address, or a limited request, goes where a sent link goes, with no email (AC-5).
     * The address is core's own expression for a sent link (wp-login.php, retrievepassword), so the Location headers
     * of an account and of none are the same bytes. Any other refusal loses the "no account" words, so it reads the
     * same for an account and for none.
     */
    public static function same(mixed $errors, mixed $user = null): mixed
    {
        if (! $errors instanceof WP_Error) {
            return $errors;
        }
        if (self::hidden($errors, $user)) {
            self::answer();
        }
        if (array_diff($errors->get_error_codes(), self::UNKNOWN) !== $errors->get_error_codes()) {
            foreach (self::UNKNOWN as $code) {
                $errors->remove($code);
            }
        }

        return $errors;
    }

    /**
     * lost_password, after a posted request: a letter WordPress could not send (wp_mail failed, its
     * retrieve_password_email_failure) gets the same answer as a sent one, never core's mail error, which only an
     * account can earn and so would tell that it exists (AC-5). The failure is logged for the shop instead.
     */
    public static function undelivered(mixed $errors): void
    {
        if (! $errors instanceof WP_Error || 'POST' !== strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            || ['retrieve_password_email_failure'] !== $errors->get_error_codes()) {
            return;
        }
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->error('A password reset letter could not be sent (wp_mail failed). The request was answered with Check your email as usual.', ['source' => 'mizzey-staff-reset']);
        } else {
            error_log('mizzey-staff-reset: a password reset letter could not be sent (wp_mail failed).'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
        }
        self::answer();
    }

    /** WordPress's own answer to a sent link, the same bytes for every address: the posted redirect_to, else its own. */
    private static function answer(): never
    {
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- core's own expression, checked by wp_safe_redirect.
        $redirect_to = ! empty($_REQUEST['redirect_to']) ? $_REQUEST['redirect_to'] : 'wp-login.php?checkemail=confirm';
        wp_safe_redirect($redirect_to);
        exit;
    }

    /** "Check your email" at the address this screen was opened on (the sign-in slug and its language). */
    public static function sentAddress(mixed $redirect = ''): string
    {
        return is_string($redirect) && '' !== $redirect ? $redirect : self::door(['checkemail' => 'confirm']);
    }

    /**
     * The door's own address on the site's own host (never the Host header), at the path this request came by (the
     * sign-in slug), with the given query values only. The language is WordPress's wp_lang cookie, set by the door.
     */
    public static function door(array $args = []): string
    {
        $path = isset($_SERVER['REQUEST_URI']) ? strtok((string) $_SERVER['REQUEST_URI'], '?') : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $url = is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//') ? home_url($path) : wp_login_url();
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
        add_action('after_password_reset', [self::class, 'endSessions'], 1, 1);
        add_action('after_password_reset', [self::class, 'changed'], PHP_INT_MAX, 1);
    }

    /**
     * A staff password reset through the link ends every session the account had: WordPress saves the password but
     * leaves earlier sessions standing, so a session opened by whoever knew the old password would outlive it.
     */
    public static function endSessions(mixed $user): void
    {
        if ($user instanceof WP_User && class_exists(\WP_Session_Tokens::class)) {
            \WP_Session_Tokens::get_instance((int) $user->ID)->destroy_all();
        }
    }

    /** Who is staff: the door's refusal of shoppers, its lost password letter and this screen. The activity log applies the same test. */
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
            // does not draw; the strength meter it uses (WordPress's zxcvbn) stays; PasswordRules refuses a weak password (no override).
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

    /** The guidance under New password (open design gap 5): the store's real rule, read from PasswordRules. */
    public static function guidance(mixed $hint): string
    {
        return in_array(self::$state, ['set', 'mismatch'], true) ? self::rule() : (string) $hint;
    }

    /** PasswordRules' minimum length and score, in words: the score is named as the meter names it. */
    public static function rule(): string
    {
        $levels = [
            _x('Weak', 'password strength', 'mizzey-site'),
            _x('Weak', 'password strength', 'mizzey-site'),
            _x('Fair', 'password strength', 'mizzey-site'),
            _x('Good', 'password strength', 'mizzey-site'),
            _x('Strong', 'password strength', 'mizzey-site'),
        ];

        /* translators: 1: the fewest characters a password may have, 2: the lowest strength the meter may show (Good). */
        return sprintf(__('At least %1$d characters, rated %2$s or better on the meter.', 'mizzey-site'), PasswordRules::MIN, $levels[min(PasswordRules::SCORE, 4)]);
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
            'guidance' => self::rule(),
            'score' => PasswordRules::SCORE,
            'mismatch' => __('The two passwords do not match. Type it again.', 'mizzey-site'),
            'empty' => __('Type your work email.', 'mizzey-site'),
            'offline' => __('We could not reach the store. Check your connection and try again.', 'mizzey-site'),
        ];
        echo $aside . sprintf('<div hidden data-mizzey-reset="%s"></div>', esc_attr((string) wp_json_encode($data))); // phpcs:ignore WordPress.Security.EscapeOutput
    }
}
