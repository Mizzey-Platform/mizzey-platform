<?php

/**
 * The Mizzey sign-in card (specs/068, slice 3), as C1-Sign-In-Phone and C1-Sign-In-Desktop draw it: the member card,
 * the heading, the Sign in and Create an account tabs, the provider row and the forms, on the signed-out account page.
 *
 * The forms are WooCommerce's (woocommerce/myaccount/form-login.php in this theme): their field names, nonces and
 * hooks are unchanged, so 017's mobile number, consent box and signup check, and 024's Google button, keep working.
 * Each tab is a link (`?tab=register` opens Create an account), so both forms work with no script; account.js only
 * switches the tab in place, shows the password, prints the name on the card and shows the drawn field errors.
 *
 * The parts are functions so the other sign-in screens (lost and reset password, the sign-in link, the checkout entry)
 * can reuse the card.
 *
 * Register ids: AUTH-01, AUTH-03, AUTH-04, AUTH-14, AUTH-16. See specs/068-email-code-sign-in, slice 3.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Account;

use MizzeySite\Accounts\AccountAccess;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\LinkRequestForm;
use MizzeySite\Accounts\PasswordResetForm;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Accounts\SignInLink;

use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Components\zz;
use function MizzeySite\Theme\Icons\icon;

/** The tab names a link may ask for. */
const TABS = ['sign-in', 'register'];

/** The open tab: the one a link names, or Create an account after a failed registration, otherwise Sign in. */
function current_tab(): string
{
    // phpcs:disable WordPress.Security.NonceVerification -- which tab to show, nothing is changed.
    if (isset($_POST['register'])) {
        return 'register';
    }
    $asked = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
    // phpcs:enable
    return in_array($asked, TABS, true) ? $asked : 'sign-in';
}

/** The sign-in link view (017) asked for on the Sign in tab: 'link', or '' for the tabs. */
function current_mode(): string
{
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show, nothing is changed.
    $asked = isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : '';
    return 'link' === $asked && 'sign-in' === current_tab() && class_exists(SignInLink::class) ? 'link' : '';
}

/**
 * The sign-in link view's state, as mizzey-site answered the request (LinkRequestForm): 'request', 'retry' (the form
 * expired), 'invalid' (not an email) or 'sent' (with the address once). This only prints the matching notice.
 *
 * @return array{state: string, email: string}
 */
function link_request(): array
{
    if (! class_exists(LinkRequestForm::class)) {
        return ['state' => 'request', 'email' => ''];
    }
    $answer = LinkRequestForm::state();
    if ('invalid' === $answer['state']) {
        correction(LinkRequestForm::FIELD, __('Enter a valid email address, for example name@example.com.', 'mizzey-site'));
    } elseif ('retry' === $answer['state']) {
        wc_add_notice(esc_html(LinkRequestForm::retryMessage()), 'error');
    }
    return $answer;
}

/** The drawn correction notice, "Please correct the following:" with the message linked to its field. */
function correction(string $field, string $message): void
{
    wc_add_notice(
        '<p class="mizzey-auth__notice-title">' . esc_html__('Please correct the following:', 'mizzey-site') . '</p>'
        . '<ul class="mizzey-auth__notice-list"><li><a href="#' . esc_attr($field) . '">' . esc_html($message) . '</a></li></ul>',
        'error'
    );
}

/**
 * The card's frame: the wrapper, the Mizzey card beside it on wide screens, and the card's opening tag. layout_close()
 * closes it.
 */
function layout_open(string $id = ''): string
{
    $frame = attributes(['class' => 'mizzey-auth', 'id' => '' !== $id ? $id : null, 'data-mizzey-auth' => true, 'data-messages' => messages()]);
    return sprintf('<div%s>', $frame)
        . summary_template()
        . '<aside class="mizzey-auth__aside">' . member_card()
        . element('p', ['class' => 'mizzey-auth__aside-title'], esc_html__('Your Mizzey card', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-auth__aside-text'], esc_html__('Orders, addresses and your wishlist, in one place.', 'mizzey-site'))
        . '</aside><div class="mizzey-auth__card">';
}

/** Closes layout_open(). */
function layout_close(): string
{
    return '</div></div>';
}

/** The back link above a card's title, its arrow mirrored in Arabic. */
function back_link(string $url, string $label): string
{
    return element('a', ['class' => 'mizzey-auth__back', 'href' => esc_url($url)], icon('back', ['size' => 20]) . element('span', [], esc_html($label)));
}

/**
 * A reset link asked for on the lost password page: 'request' (nothing posted), 'invalid' (not an email, or empty: the
 * drawn correction in place of WooCommerce's notice) or 'refused' (WooCommerce's own answer, which it shows).
 * A sent request never renders this page: WooCommerce sends the shopper on to the confirmation.
 *
 * @return array{state: string, email: string}
 */
function lost_request(): array
{
    // phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checked the nonce; this reads the outcome.
    if (! isset($_POST['wc_reset_password'], $_POST['user_login']) || isset($_POST['reset_key']) || ! is_string($_POST['user_login'])) {
        return ['state' => 'request', 'email' => ''];
    }
    $typed = trim(wp_unslash($_POST['user_login']));
    // phpcs:enable
    if ('' === $typed || ! is_email($typed)) {
        wc_clear_notices();
        correction('user_login', __('Enter a valid email address, for example name@example.com.', 'mizzey-site'));
        return ['state' => 'invalid', 'email' => $typed];
    }
    return ['state' => 'refused', 'email' => $typed];
}

/**
 * The drawn message for a new password WooCommerce refused, in place of its notices, or an empty string: "Choose a
 * password." when none was typed, otherwise the policy's "This password can't be used."
 */
function reset_error(): string
{
    // phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checked the nonce; this reads the outcome.
    if (! isset($_POST['wc_reset_password'], $_POST['reset_key']) || 0 === wc_notice_count('error')) {
        return '';
    }
    $empty = ! isset($_POST['password_1']) || '' === $_POST['password_1'];
    // phpcs:enable
    $message = $empty ? __('Choose a password.', 'mizzey-site') : __('This password can’t be used. Choose another one.', 'mizzey-site');
    wc_clear_notices();
    correction('password_1', $message);
    return $message;
}

/**
 * What the reset link in WooCommerce's cookie is ('valid', 'expired', 'used' or 'none'), from 017's side.
 *
 * @return array{state:string,user:?\WP_User}
 */
function reset_link(): array
{
    return class_exists(PasswordResetForm::class) ? PasswordResetForm::linkState() : ['state' => 'none', 'user' => null];
}

/** The address this browser asked a reset link for, or an empty string. */
function reset_requested(): string
{
    return class_exists(PasswordResetForm::class) ? PasswordResetForm::requested() : '';
}

/** The envelope drawn on "Check your email", in the brand's colours (account.css). */
function envelope(): string
{
    return '<svg class="mizzey-auth__envelope" viewBox="0 0 200 180" width="96" height="86" focusable="false" aria-hidden="true">'
        . '<rect class="mizzey-auth__envelope-back" x="20" y="50" width="160" height="100" rx="10"/>'
        . '<path class="mizzey-auth__envelope-body" d="M20 60L100 112l80-52v80a10 10 0 0 1-10 10H30a10 10 0 0 1-10-10z"/>'
        . '<path class="mizzey-auth__envelope-fold" d="M22 148L84 101M178 148l-62-47"/>'
        . '<path class="mizzey-auth__envelope-flap" d="M22 56Q22 50 30 50H170Q178 50 178 56L100 114z"/>'
        . '<circle class="mizzey-auth__envelope-seal" cx="100" cy="112" r="15"/>'
        . '<circle class="mizzey-auth__envelope-ring" cx="100" cy="112" r="10"/>'
        . '</svg>';
}

/** The link to a tab of the card on the account page, keeping the checked return address the card was opened with. */
function tab_url(string $tab): string
{
    $url    = add_query_arg('tab', $tab, wc_get_page_permalink('myaccount'));
    $return = return_to();
    return '' !== $return ? add_query_arg('redirect_to', rawurlencode($return), $url) : $url;
}

/**
 * The two tabs, each a link; the open one is marked as the current page.
 *
 * @param array<string, string> $tabs tab name => label.
 */
function tabs(array $tabs, string $current): string
{
    $links = '';
    $index = 0;
    $i     = 0;
    foreach ($tabs as $tab => $label) {
        $on = $tab === $current;
        if ($on) {
            $index = $i;
        }
        $links .= sprintf(
            '<a class="mizzey-tabs__tab" href="%s" id="mizzey-auth-tab-%s" aria-controls="mizzey-auth-%s"%s data-mizzey-auth-tab="%s">%s</a>',
            esc_url(tab_url($tab)),
            esc_attr($tab),
            esc_attr($tab),
            $on ? ' aria-current="page"' : '',
            esc_attr($tab),
            esc_html($label)
        );
        $i++;
    }
    return element(
        'nav',
        [
            'class'      => implode(' ', ['mizzey-tabs__list', 'mizzey-auth__tabs']),
            'aria-label' => __('Sign in or create an account', 'mizzey-site'),
            'style'      => sprintf('--mizzey-tabs-count:%d;--mizzey-tab-index:%d', count($tabs), $index),
        ],
        $links . element('span', ['class' => 'mizzey-tabs__indicator', 'aria-hidden' => 'true'])
    );
}

/**
 * A member's name for the card: the account's first and last name, else the billing first and last name, else none.
 * Never the display name, which WordPress builds from the email address when no name was typed.
 */
function member_name(\WP_User $member): string
{
    $account = trim($member->first_name . ' ' . $member->last_name);
    if ('' !== $account) {
        return $account;
    }
    return trim(get_user_meta($member->ID, 'billing_first_name', true) . ' ' . get_user_meta($member->ID, 'billing_last_name', true));
}

/** The member card: the brand's deep gradient, "Mizzey member", the name as typed on Create an account, the ZZ. */
function member_card(?\WP_User $member = null): string
{
    $name = null === $member ? __('Your name', 'mizzey-site') : member_name($member);
    $details = element('span', ['class' => 'mizzey-auth__member-name', 'dir' => 'auto', 'data-mizzey-auth-card-name' => null === $member ? esc_attr__('Your name', 'mizzey-site') : null], esc_html($name));
    if (null !== $member) {
        /* translators: %s: the month and year the account was created. */
        $since = sprintf(__('Member since %s', 'mizzey-site'), wp_date(_x('F Y', 'account member date', 'mizzey-site'), (int) strtotime($member->user_registered . ' UTC')));
        $details = element('span', ['class' => 'mizzey-auth__member-details'], $details . element('span', ['class' => 'mizzey-hub__since'], esc_html($since)));
    }
    return element(
        'div',
        ['class' => 'mizzey-auth__member', 'aria-hidden' => null === $member ? 'true' : null],
        element('span', ['class' => 'mizzey-auth__member-mark'], zz())
        . element('span', ['class' => 'mizzey-auth__member-label'], esc_html__('Mizzey member', 'mizzey-site'))
        . element('span', ['class' => 'mizzey-auth__member-dot'])
        . $details
    );
}

/** Google's "G", in Google's own colours (its brand mark, not ours). */
function google_mark(): string
{
    return '<svg class="mizzey-auth__provider-mark" viewBox="0 0 24 24" focusable="false" aria-hidden="true">'
        . '<path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5a5.6 5.6 0 0 1-2.4 3.6v3h3.9c2.2-2.1 3.5-5.1 3.5-8.8z"/>'
        . '<path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1A12 12 0 0 0 12 24z"/>'
        . '<path fill="#FBBC05" d="M5.3 14.3a7.2 7.2 0 0 1 0-4.6V6.6h-4a12 12 0 0 0 0 10.8z"/>'
        . '<path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4A12 12 0 0 0 1.3 6.6l4 3.1c.9-2.9 3.6-4.9 6.7-4.9z"/>'
        . '</svg>';
}

/**
 * The provider row and its "or" divider, when a provider is configured; nothing otherwise (no empty row, no divider).
 * Google's own button (024) is printed inside it, with its mark added; any message Google's return left is kept.
 */
function providers(): string
{
    if (! class_exists(GoogleSignIn::class)) {
        return '';
    }
    ob_start();
    GoogleSignIn::button();
    $printed = (string) ob_get_clean();
    if (! GoogleSignIn::enabled()) {
        return $printed;
    }
    $printed = preg_replace('/(<a class="button"[^>]*>)/', '$1' . google_mark(), $printed, 1);
    // 024's start takes a return address (and checks it again); the card's checked one replaces the account page.
    $return = return_to();
    if ('' !== $return) {
        $printed = preg_replace_callback('/(<a class="button" href="[^"]*?redirect_to=)[^"&#]*/', static fn (array $m): string => $m[1] . rawurlencode($return), (string) $printed, 1);
    }
    return element('div', ['class' => 'mizzey-auth__providers'], (string) $printed)
        . element('p', ['class' => 'mizzey-auth__or'], element('span', [], esc_html__('or', 'mizzey-site')));
}

/**
 * Fire a form hook without Google's button, which the provider row shows at the top instead, and without
 * WooCommerce's own return field, which copies any redirect_to unchecked: the card prints its own, checked by
 * return_to(), and a second field of the same name would win over it.
 */
function form_hook(string $hook): void
{
    global $wp_filter;
    $held = [];
    if (isset($wp_filter[$hook])) {
        foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $callback) {
                $fn     = $callback['function'];
                $google = class_exists(GoogleSignIn::class) && [GoogleSignIn::class, 'button'] === $fn;
                $wc     = is_array($fn) && is_object($fn[0]) && 'redirect_to_field' === $fn[1]
                    && $fn[0] instanceof \Automattic\WooCommerce\Blocks\BlockTypesController;
                if ($google || $wc) {
                    $held[] = [$fn, $priority, $callback['accepted_args']];
                }
            }
        }
    }
    foreach ($held as [$fn, $priority]) {
        remove_action($hook, $fn, $priority);
    }
    do_action($hook);
    foreach ($held as [$fn, $priority, $args]) {
        add_action($hook, $fn, $priority, $args);
    }
}

/** A field label with the drawn "Optional" mark. */
function optional_label(string $label): string
{
    return esc_html($label) . ' ' . element('span', ['class' => 'mizzey-auth__optional'], esc_html__('Optional', 'mizzey-site'));
}

/**
 * A password field with the Show button (shown by account.js; without script the field is a plain password field).
 *
 * @param array<string, mixed> $args the field() arguments.
 */
function password_field(array $args, bool $focus = false): string
{
    $button = element(
        'button',
        [
            'type'                  => 'button',
            'class'                 => 'mizzey-auth__show',
            'aria-pressed'          => 'false',
            'data-mizzey-auth-show' => true,
            'data-hide'             => _x('Hide', 'password', 'mizzey-site'),
            'hidden'                => true,
        ],
        esc_html_x('Show', 'password', 'mizzey-site')
    );
    return field(['type' => 'password', 'modifier' => 'mizzey-field--password', 'inside' => $button, 'autofocus' => $focus] + $args);
}

/**
 * Whether this request is a registration WooCommerce refused because the email already has an account: WooCommerce's
 * own answer, after its nonce and the signup check, as RegistrationForm reads it (never the posted address).
 */
function email_in_use(): bool
{
    return ! is_user_logged_in() && class_exists(RegistrationForm::class) && RegistrationForm::emailInUse();
}

/** A notice in the card, as C1-Notices draws it: the icon in its disc, then the words. */
function notice(string $type, string $html): string
{
    return element(
        'div',
        ['class' => implode(' ', ['mizzey-auth__notice', 'mizzey-auth__notice--' . $type]), 'role' => 'error' === $type ? 'alert' : 'status'],
        element('span', ['class' => 'mizzey-auth__notice-icon', 'aria-hidden' => 'true'], icon('error' === $type ? 'alert' : ('success' === $type ? 'check' : 'info'), ['size' => 20]))
        . element('div', ['class' => 'mizzey-auth__notice-text'], $html)
    );
}

/**
 * The notices for the card: WooCommerce's (the wrong password, the sign-in link's confirmation, ...) in the drawn look,
 * and, for an email that already has an account, the drawn notice with its two ways in, in place of WooCommerce's.
 */
function notices(string $hook = 'woocommerce_before_customer_login_form'): string
{
    $html = '';
    if (email_in_use()) {
        // Only WooCommerce's "already registered" notice gives way to the drawn one; any other stays.
        $in_use  = RegistrationForm::inUseNotice();
        $all     = wc_get_notices();
        $all['error'] = array_values(array_filter((array) ($all['error'] ?? []), static fn ($one): bool => (is_array($one) ? (string) ($one['notice'] ?? '') : (string) $one) !== $in_use));
        wc_set_notices($all);
        $html .= notice(
            'info',
            element('p', ['class' => 'mizzey-auth__notice-title'], esc_html__('An account already uses this email address.', 'mizzey-site'))
            . element('p', [], esc_html__('Sign in to it, or reset the password if you don\'t remember it. If you created it with Google, continue with Google.', 'mizzey-site'))
            . element(
                'p',
                ['class' => 'mizzey-auth__notice-links'],
                sprintf('<a href="%s">%s</a>', esc_url(tab_url('sign-in')), esc_html__('Sign in', 'mizzey-site'))
                . sprintf('<a href="%s">%s</a>', esc_url(wp_lostpassword_url()), esc_html__('Reset your password', 'mizzey-site'))
            )
        );
    }
    // The refused sign-in (SignInMessages, the same for a real and an unknown account) is drawn as a title and a line.
    $refused = __('The email address or password is incorrect. Check them and try again, or reset your password.', 'mizzey-site');
    foreach (['error', 'notice', 'success'] as $kind) {
        foreach (wc_get_notices($kind) as $one) {
            $text  = is_array($one) ? (string) ($one['notice'] ?? '') : (string) $one;
            $body  = trim(wp_strip_all_tags($text)) === $refused
                ? element('p', ['class' => 'mizzey-auth__notice-title'], esc_html__('The email address or password is incorrect.', 'mizzey-site'))
                    . "
" . element('p', [], esc_html__('Check them and try again, or reset your password.', 'mizzey-site'))
                : wp_kses_post(wpautop($text));
            $html .= notice('error' === $kind ? 'error' : ('success' === $kind ? 'success' : 'info'), $body);
        }
    }
    wc_clear_notices();
    // The sign-in link's confirmation (017) is printed here as a notice of the card, in place of 017's bare form.
    $held = class_exists(SignInLink::class) ? has_action($hook, [SignInLink::class, 'confirmation']) : false;
    if (false !== $held) {
        remove_action($hook, [SignInLink::class, 'confirmation'], (int) $held);
        $html .= link_confirmation();
    }
    // What else the page prints before the forms, in the same place.
    ob_start();
    do_action($hook);
    $html .= (string) ob_get_clean();
    if (false !== $held) {
        add_action($hook, [SignInLink::class, 'confirmation'], (int) $held);
    }
    return $html;
}

/**
 * The confirmation for a sign-in link (017) opened by a signed-out visitor: 017's question and its form (the same
 * field and nonce), as a notice of the card with the card's primary button. The board draws no state for it, so it
 * takes the card's notice look. An empty string when no link was opened.
 */
function link_confirmation(): string
{
    if (is_user_logged_in() || ! class_exists(SignInLink::class) || SignInLink::opened()[0] <= 0) {
        return '';
    }
    $submit = '<button type="submit" class="mizzey-button mizzey-button--primary mizzey-button--block">'
        . element('span', ['class' => 'mizzey-button__label'], esc_html__('Sign in', 'mizzey-site')) . '</button>';
    return notice(
        'info',
        sprintf(
            '<form class="mizzey-sign-in-link" method="post" action="%s"><p class="mizzey-auth__notice-title">%s</p><input type="hidden" name="%s" value="1" />%s%s</form>',
            esc_url(wc_get_page_permalink('myaccount')),
            esc_html__('Sign in with the link from your email?', 'mizzey-site'),
            esc_attr(SignInLink::CONFIRM),
            wp_nonce_field(SignInLink::NONCE, '_wpnonce', false, false),
            $submit
        )
    );
}

/**
 * The drawn validation summary ("Please correct the following:"), kept in a template for account.js: when a form is
 * sent with errors it lists each one as a link to its field, in the card's notices, while the first field takes the
 * focus. Without script the browser checks the required fields itself.
 */
function summary_template(): string
{
    return '<template data-mizzey-auth-summary>'
        . notice('error', element('p', ['class' => 'mizzey-auth__notice-title'], esc_html__('Please correct the following:', 'mizzey-site')) . '<ul class="mizzey-auth__summary"></ul>')
        . '</template>'
        // The alert icon account.js puts inside a field it marks, the same as field() prints for a server error.
        . '<template data-mizzey-auth-status>' . element('span', ['class' => 'mizzey-field__status', 'aria-hidden' => 'true'], icon('alert')) . '</template>';
}

/** The words account.js shows for the drawn field errors. */
function messages(): string
{
    return (string) wp_json_encode([
        'summary'  => __('Please correct the following:', 'mizzey-site'),
        'email'    => __('Enter a valid email address, for example name@example.com.', 'mizzey-site'),
        'login'    => __('Enter your email address or mobile number.', 'mizzey-site'),
        'password' => __('Enter your password.', 'mizzey-site'),
        'choose'   => __('Choose a password.', 'mizzey-site'),
        'terms'    => __('To create an account, agree to the terms and conditions and the privacy policy.', 'mizzey-site'),
    ]);
}

/**
 * The card that stands in for the sign-in card after something ended: 'reset' when WooCommerce saved a new password
 * (it lands here with password-reset=true; WooCommerce 11.1.0 would sign the shopper in, PasswordResetForm::noSession()
 * keeps them signed out, as the board's Sign in button asks), 'link' when a sign-in link (017) was used or has expired.
 * An empty string otherwise.
 */
function finished(): string
{
    if (is_user_logged_in()) {
        return '';
    }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- which card to show; nothing is changed.
    if (isset($_GET['password-reset'])) {
        return 'reset';
    }
    if (class_exists(SignInLink::class) && isset($_GET[SignInLink::FAILED])) {
        return 'link';
    }
    // phpcs:enable
    return '';
}

/** The inside of the card finished() names, as the boards draw it: the heading takes the focus. */
function finished_card(string $state): string
{
    $sign_in = tab_url('sign-in');
    if ('reset' === $state) {
        return element('h1', ['class' => 'mizzey-auth__title', 'tabindex' => '-1', 'data-mizzey-focus' => true], esc_html__('Your password has been changed', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-auth__lead'], esc_html__('Sign in with your new password.', 'mizzey-site'))
            . element('div', ['class' => implode(' ', ['mizzey-auth__panel', 'mizzey-auth__actions'])], button(['label' => __('Sign in', 'mizzey-site'), 'block' => true, 'url' => $sign_in]));
    }
    return element('h1', ['class' => 'mizzey-auth__title', 'tabindex' => '-1', 'data-mizzey-focus' => true], esc_html__('This sign-in link can’t be used', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-auth__lead'], esc_html__('It has expired or has already been used. Ask for a new one, or sign in with your password.', 'mizzey-site'))
        . element(
            'div',
            ['class' => implode(' ', ['mizzey-auth__panel', 'mizzey-auth__actions'])],
            button(['label' => __('Send a new link', 'mizzey-site'), 'block' => true, 'url' => add_query_arg('mode', 'link', $sign_in)])
            . button(['label' => __('Sign in with a password', 'mizzey-site'), 'variant' => 'secondary', 'block' => true, 'url' => $sign_in])
        );
}

/**
 * The page of the account a signed-out visitor asked for (Orders, an order, Addresses...), to send them back to after
 * they sign in; an empty string on the card's own pages (the dashboard, lost password).
 */
function protected_page(): string
{
    return class_exists(AccountAccess::class) ? AccountAccess::protectedPage() : '';
}

/** The page to return to after signing in, from the card's address; empty when there is none or it leaves the site. */
function return_to(): string
{
    return class_exists(AccountAccess::class) ? AccountAccess::returnTo() : '';
}

/** The line under the heading when the card was opened from a page that needs sign-in, with its return arrow. */
function return_line(): string
{
    $arrow = '<svg class="mizzey-auth__return-mark" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg>';
    return element('p', ['class' => 'mizzey-auth__return'], $arrow . esc_html__('You’ll return to the page you asked for.', 'mizzey-site'));
}

/**
 * sy-sign-in-required, as drawn: 'sign-in' for a signed-out visitor at a page of the account, 'not-permitted' for a
 * signed-in shopper at a page that belongs to another account. It says nothing about the page or whose it is.
 */
function required(string $state, string $return = ''): string
{
    $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
    if ('not-permitted' === $state) {
        $title   = __('This page isn’t available to your account', 'mizzey-site');
        $lead    = __('It may belong to another account. Check that you are signed in with the right one.', 'mizzey-site');
        $primary = button(['label' => __('Go to my account', 'mizzey-site'), 'url' => wc_get_page_permalink('myaccount')]);
    } else {
        $title   = __('Sign in to see this page', 'mizzey-site');
        $lead    = __('This page is part of your account.', 'mizzey-site');
        $url     = '' !== $return ? add_query_arg('redirect_to', rawurlencode($return), tab_url('sign-in')) : tab_url('sign-in');
        $primary = button(['label' => __('Sign in', 'mizzey-site'), 'url' => $url]);
    }
    return element(
        'div',
        ['class' => 'mizzey-required', 'data-mizzey-required' => $state],
        element('h1', ['class' => 'mizzey-required__title', 'tabindex' => '-1', 'data-mizzey-focus' => true], esc_html($title))
        . element('p', ['class' => 'mizzey-required__lead'], esc_html($lead))
        . element('div', ['class' => 'mizzey-required__actions'], $primary . button(['label' => __('Continue shopping', 'mizzey-site'), 'variant' => 'secondary', 'url' => $shop]))
    );
}

/**
 * An order of the account (view-order): another account's order, or one that does not exist, gets the drawn
 * not_permitted screen in place of WooCommerce's "Invalid order." notice; the shopper's own order opens as before.
 *
 * @param int|string $order_id The order asked for.
 */
function view_order($order_id): void
{
    if (! AccountAccess::mayViewOrder($order_id)) {
        echo required('not-permitted'); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
        return;
    }
    woocommerce_account_view_order($order_id);
}

/** Puts view_order() in place of WooCommerce's own for the view-order endpoint. */
function swap_view_order(): void
{
    if (class_exists(AccountAccess::class) && false !== has_action('woocommerce_account_view-order_endpoint', 'woocommerce_account_view_order')) {
        remove_action('woocommerce_account_view-order_endpoint', 'woocommerce_account_view_order');
        add_action('woocommerce_account_view-order_endpoint', __NAMESPACE__ . '\\view_order');
    }
}
add_action('wp', __NAMESPACE__ . '\\swap_view_order');

/** The card's style and script, on the account page: the sign-in screens signed out, sy-sign-in-required signed in. */
function assets(): void
{
    if (! function_exists('is_account_page') || ! is_account_page()) {
        return;
    }
    $css = get_theme_file_path('assets/css/account.css');
    wp_enqueue_style('mizzey-account', get_theme_file_uri('assets/css/account.css'), ['mizzey-header'], is_file($css) ? (string) filemtime($css) : null);
    $js = get_theme_file_path('assets/js/account.js');
    wp_register_script_module('mizzey-theme/account', get_theme_file_uri('assets/js/account.js'), [], is_file($js) ? (string) filemtime($js) : false);
    wp_enqueue_script_module('mizzey-theme/account');
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

/**
 * WooCommerce's password strength meter binds to the register form, draws a meter the board does not draw and disables
 * Create an account until the password is "strong". It is not loaded on the signed-out card (after WooCommerce's own
 * enqueue at the default priority), nor are WooCommerce's lost-password script and, after a refused sign-in, its
 * account script (below).
 */
function no_strength_meter(): void
{
    if (function_exists('is_account_page') && is_account_page() && ! is_user_logged_in()) {
        wp_dequeue_script('wc-password-strength-meter');
        // WooCommerce's lost-password script disables the submit button of every .lost_reset_password form on submit,
        // also when account.js stops the submit to draw the errors, and the button then stays disabled. account.js
        // disables it only when the form is really sent.
        wp_dequeue_script('wc-lost-password');
        // After a refused sign-in the password field has the focus, as the board notes (P9); WooCommerce's account
        // script would move it to the notice, which is announced anyway (role alert).
        if (isset($_POST['login'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- which script loads; nothing is changed.
            wp_dequeue_script('wc-account-i18n');
        }
    }
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\no_strength_meter', 20);
