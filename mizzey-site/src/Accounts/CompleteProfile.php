<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\Security\InputLengths;

defined('ABSPATH') || exit;

/**
 * "Complete your profile", the short step straight after a new account is made (the owner's ruling of 13 December
 * 2026, item 2; board C1-Sign-Up-Flow): the phone number, with Save and continue or Skip for now. Both go on to the page
 * the visitor came from (a product or the cart), else My account. Create an account asks the first and last name itself
 * (the owner's ruling of 19 December 2026), so the step asks only the phone; an account without a first or last name
 * (one made before that ruling, or by Google with none) is asked the names here too, required (asksNames()).
 *
 * The step's form is printed on the confirmed moment (the theme's code-confirmed template) and posts to the account
 * page, in place (fetch, an X-Mizzey-In-Place request answered with JSON) or as a normal form without script. The
 * server checks the nonce, that the request comes from this site, the signed-in account and the profile's save limit
 * (Profile::admit). The first and the last name are required (the owner's ruling of 14 December 2026, D-41): either
 * button with a name field empty is refused with one sentence under each empty name field, the typed values kept. Names
 * are kept as plain text (RegistrationForm::clean). The phone is optional; it is judged as the account details form
 * judges it: an Egyptian mobile number, past the lookup limit read as invalid, and refused when another account signs in
 * with it, under the same number lock as the phone claim. A refused number saves nothing and gives the form back with
 * the typed names; Skip for now saves the names and never a phone. Accounts made before the rule keep working: the step
 * is shown only straight after an account is made.
 *
 * Save and continue's answer ("Your profile is saved.") is kept for the account as a word
 * and shown once on the page it leads to, worded in that page's language, in the store's toast (C1-Notices): printed
 * by the server, so it shows without script too, and taken up by the theme's toast script when there is script. No
 * WooCommerce notice is queued for it.
 *
 * Register ids: AUTH-01, AUTH-14. See specs/068-email-code-sign-in.
 */
final class CompleteProfile
{
    public const ACTION = 'mizzey_complete_profile';
    public const NONCE  = 'mizzey_complete_profile_nonce';
    public const CHOICE = 'mizzey_profile_choice';
    public const FIRST  = 'mizzey_first_name';
    public const LAST   = 'mizzey_last_name';
    public const PHONE  = PhoneSignIn::FIELD;
    /** The page the visitor began on (specs/068 AC-4), carried through the step; checked again when posted. */
    public const RETURN = 'mizzey_profile_return';

    /** The account's answer waiting for the next page: "saved". */
    public const SAID = '_mizzey_profile_said';

    /** The answer this page shows on arrival, taken from the account (one of SAID's words), or ''. */
    private static string $arrived = '';

    /** The refused form of this request: its typed values and the message for each field. @var array{values: array<string, string>, errors: array<string, string>}|null */
    private static ?array $refused = null;

    public static function register(): void
    {
        // Before the in-place answer (template_redirect, PHP_INT_MAX), after WooCommerce has signed the request in.
        add_action('template_redirect', [self::class, 'handle'], 5);
        add_action('template_redirect', [self::class, 'arrive'], 20);
        add_action('wp_enqueue_scripts', [self::class, 'script'], 20);
        add_action('wp_footer', [self::class, 'toast']);
    }

    /** On a page opened (not an in-place answer), takes the account's waiting answer, so it is shown once. */
    public static function arrive(): void
    {
        $id = get_current_user_id();
        if ($id <= 0 || 'GET' !== ($_SERVER['REQUEST_METHOD'] ?? '') || InPlace::asked() || is_admin()) {
            return;
        }
        $said = (string) get_user_meta($id, self::SAID, true);
        if ('' === $said) {
            return;
        }
        delete_user_meta($id, self::SAID);
        self::$arrived = 'saved' === $said ? $said : '';
    }

    /** The theme's toast script, for a page that shows the answer. */
    public static function script(): void
    {
        if ('' !== self::$arrived && function_exists('wp_enqueue_script_module')) {
            wp_enqueue_script_module('mizzey-theme/toast');
        }
    }

    /**
     * The answer in the store's toast, standing at the foot as the others do: shown as printed without script, and
     * taken up by the toast script (its life, its close control, its swipe) when there is script.
     */
    public static function toast(): void
    {
        if ('' === self::$arrived || ! function_exists('MizzeySite\Theme\Components\notice')) {
            return;
        }
        $text  = self::savedMessage();
        $strip = static fn (string $html): string => (string) preg_replace('/\sdata-wp-interactive="[^"]*"/', '', $html, 1);
        $shown = $strip(\MizzeySite\Theme\Components\notice(['type' => 'success', 'text' => $text, 'close' => false, 'announce' => false]));
        $whole = $strip(\MizzeySite\Theme\Components\notice(['type' => 'success', 'text' => $text, 'life' => true, 'announce' => false]));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built by the theme's notice(), which escapes.
        echo '<div class="mizzey-account-toasts" aria-live="polite" data-static>' . $shown . '</div>'
            . '<template id="mizzey-account-toast-said">' . $whole . '</template>';
    }

    /** The drawn sentence for a phone number another account signs in with. */
    public static function takenMessage(): string
    {
        return PhoneWords::taken();
    }

    /** The notice on My account after Save and continue. */
    public static function savedMessage(): string
    {
        return __('Your profile is saved.', 'mizzey-site');
    }

    /**
     * The refused form of this request, to print again (null when nothing was refused).
     *
     * @return array{values: array<string, string>, errors: array<string, string>}|null
     */
    public static function refused(): ?array
    {
        return self::$refused;
    }

    /**
     * The step's moment when it is printed again after a refusal: the account's name as typed and its month.
     *
     * @return array{return: string, name: string, notice: string, since: string}|null
     */
    public static function moment(): ?array
    {
        $user = wp_get_current_user();
        if (null === self::$refused || ! $user instanceof \WP_User || $user->ID <= 0) {
            return null;
        }
        $values = self::$refused['values'];
        $name   = self::asksNames($user->ID) ? trim(($values[self::FIRST] ?? '') . ' ' . ($values[self::LAST] ?? '')) : trim((string) $user->first_name . ' ' . (string) $user->last_name);
        return [
            'return' => self::onward(),
            'name'   => $name,
            'notice' => '',
            'since'  => (string) wp_date(_x('F Y', 'the month and year an account was made', 'mizzey-site'), (int) strtotime($user->user_registered . ' UTC')),
        ];
    }

    /** Answers a posted step: refused, saved or skipped. Anything else is left alone. */
    public static function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified below, before anything is done.
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST[self::NONCE], $_POST[self::CHOICE])) {
            return;
        }
        $choice = is_string($_POST[self::CHOICE]) && 'skip' === $_POST[self::CHOICE] ? 'skip' : 'save';
        $first  = self::text(self::FIRST);
        $last   = self::text(self::LAST);
        $phone  = isset($_POST[self::PHONE]) && is_string($_POST[self::PHONE]) ? trim(sanitize_text_field(wp_unslash($_POST[self::PHONE]))) : '';
        $nonce  = is_string($_POST[self::NONCE]) ? sanitize_text_field(wp_unslash($_POST[self::NONCE])) : '';
        // phpcs:enable
        $id = get_current_user_id();
        if (! InPlace::sameOrigin()) {
            self::answer(['kind' => 'refused'], 403);
            return;
        }
        if ($id <= 0 || ! wp_verify_nonce($nonce, self::ACTION)) {
            // A form left open past its nonce, or after signing out: the page is opened again.
            self::finish(self::account(), '');
            return;
        }
        $admitted = Profile::admit('save');
        if ('' !== $admitted) {
            self::refuse(['values' => self::values($first, $last, $phone), 'errors' => ['form' => CodeStep::noticeMessage('limited' === $admitted ? 'limited' : 'retry')]]);
            return;
        }
        // An account with both names (made by Create an account since the owner's ruling of 19 December 2026) is asked
        // only the phone: a name posted with it is not taken.
        $asks = self::asksNames($id);
        if (! $asks) {
            $first = '';
            $last  = '';
        }
        // Otherwise the name is required (the owner's ruling of 14 December 2026, D-41): either button with a name field
        // empty is refused with one sentence under each empty name field, the typed values kept; the phone is not
        // looked at yet.
        $missing = $asks ? self::missing($first, $last) : [];
        if ([] !== $missing) {
            self::refuse(['values' => self::values($first, $last, $phone), 'errors' => $missing]);
            return;
        }
        if ('skip' === $choice) {
            // Skip for now saves the name when it was asked, never a phone.
            if ($asks) {
                self::names($id, $first, $last);
            }
            self::finish(self::onward(), '');
            return;
        }
        $error = '' === $phone ? '' : self::phone($id, $phone);
        if ('' !== $error) {
            self::refuse(['values' => self::values($first, $last, $phone), 'errors' => [self::PHONE => $error]]);
            return;
        }
        if ($asks) {
            self::names($id, $first, $last);
        }
        self::finish(self::onward(), self::savedMessage());
    }

    /**
     * Whether the step asks this account's first and last name: only when it lacks either (an account made before the
     * names moved onto Create an account, or by Google with none).
     */
    public static function asksNames(int $id): bool
    {
        $user = $id > 0 ? get_userdata($id) : false;
        if (! $user instanceof \WP_User) {
            return true;
        }
        return '' === trim((string) $user->first_name) || '' === trim((string) $user->last_name);
    }

    /** A posted name as plain text, or ''. */
    private static function text(string $field): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only; handle() verifies the nonce before use.
        return isset($_POST[$field]) && is_string($_POST[$field]) ? RegistrationForm::clean((string) wp_unslash($_POST[$field])) : '';
    }

    /**
     * The sentence under each name field left empty (C1-Sign-Up-Flow 4) or too long, or none.
     *
     * @return array<string, string>
     */
    private static function missing(string $first, string $last): array
    {
        $missing = [];
        if ('' === $first) {
            $missing[self::FIRST] = RegistrationForm::firstMessage();
        } elseif (InputLengths::tooLong($first, InputLengths::NAME)) {
            $missing[self::FIRST] = InputLengths::message(InputLengths::NAME);
        }
        if ('' === $last) {
            $missing[self::LAST] = RegistrationForm::lastMessage();
        } elseif (InputLengths::tooLong($last, InputLengths::NAME)) {
            $missing[self::LAST] = InputLengths::message(InputLengths::NAME);
        }
        return $missing;
    }

    /** @return array<string, string> */
    private static function values(string $first, string $last, string $phone): array
    {
        return [self::FIRST => $first, self::LAST => $last, self::PHONE => $phone];
    }

    /** Saves the two names, both given (missing() is checked first). */
    private static function names(int $id, string $first, string $last): void
    {
        $customer = new \WC_Customer($id);
        $customer->set_first_name($first);
        $customer->set_last_name($last);
        $customer->save();
        // The display name WordPress made from the email follows the saved name (DisplayName).
        DisplayName::follow($id);
    }

    /**
     * Saves a phone number for the account, or gives the message under the field: '' when saved.
     */
    private static function phone(int $id, string $phone): string
    {
        $normal = PhoneSignIn::normalise($phone);
        if (null === $normal || ! EmailCode::lookup()) {
            // Past the lookup limit every number reads as invalid, so the field cannot be used to find accounts.
            return PhoneWords::refused($phone);
        }
        global $wpdb;
        $lock = PhoneSignIn::lockName($normal);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return CodeStep::noticeMessage('retry');
        }
        try {
            $holder = PhoneSignIn::holder($normal);
            if ((null !== $holder && $holder !== $id) || PhoneSignIn::reserved($normal)) {
                return self::takenMessage();
            }
            // Through WooCommerce's customer, so its save hooks run; PhoneSignIn's claim follows the saved meta.
            $customer = new \WC_Customer($id);
            $customer->set_billing_phone($normal);
            $customer->save();
            return '';
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** @param array{values: array<string, string>, errors: array<string, string>} $refused */
    private static function refuse(array $refused): void
    {
        self::$refused = $refused;
        if (InPlace::asked()) {
            self::answer(['kind' => 'refused', 'errors' => $refused['errors']], 200);
        }
        // Without script the account page prints the step again with the message (the theme's confirmed template).
    }

    /**
     * Leads to the next page, the answer kept for it when there is one (shown there in the toast, never as a WooCommerce
     * notice): JSON in place, a redirect otherwise.
     */
    private static function finish(string $address, string $notice): void
    {
        $id = get_current_user_id();
        if ('' !== $notice && $id > 0) {
            update_user_meta($id, self::SAID, 'saved');
        }
        if (InPlace::asked()) {
            self::answer(['kind' => 'navigate', 'address' => $address, 'notice' => $notice], 200);
            return;
        }
        wp_safe_redirect($address);
        exit;
    }

    /**
     * Where Save and Skip lead: the page the visitor began on when one was carried (specs/068 AC-4: the checkout, or
     * Orders), My account otherwise. An address on another site is never followed.
     */
    private static function onward(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read only; handle() verifies the nonce before use.
        $posted = isset($_POST[self::RETURN]) && is_string($_POST[self::RETURN]) ? esc_url_raw(wp_unslash($_POST[self::RETURN])) : '';
        $shop   = function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('shop') : '';
        $return = (string) wp_validate_redirect($posted, '');
        return '' !== $return && $return !== $shop ? $return : self::account();
    }

    /** My account's address. */
    private static function account(): string
    {
        return function_exists('wc_get_page_permalink') ? (string) wc_get_page_permalink('myaccount') : home_url('/');
    }

    /**
     * Sends a JSON answer and ends the request, as InPlace answers: never stored, never read as anything but JSON.
     *
     * @param array<string, string|array<string, string>> $data
     */
    private static function answer(array $data, int $status): void
    {
        nocache_headers();
        send_nosniff_header();
        header('Vary:X-Mizzey-In-Place,Accept');
        wp_send_json($data, $status);
    }
}
