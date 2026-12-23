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
use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CompleteProfile;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\GoogleSignIn;
use MizzeySite\Accounts\LinkRequestForm;
use MizzeySite\Accounts\PasswordResetForm;
use MizzeySite\Accounts\PasswordRules;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Accounts\SignInLink;
use MizzeySite\Security\Turnstile;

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
 * expired), 'refused' (the bot check said no), 'invalid' (not an email), 'busy' (the store's email cap refused it) or 'sent'
 * (with the address once). This only prints the matching notice.
 *
 * @return array{state: string, email: string}
 */
function link_request(): array
{
    if (! class_exists(LinkRequestForm::class)) {
        return ['state' => 'request', 'email' => ''];
    }
    $answer = LinkRequestForm::state();
    // An invalid address is shown under its field only (the owner's ruling of 7 December 2026: no error summary).
    if ('retry' === $answer['state']) {
        wc_add_notice(esc_html(LinkRequestForm::retryMessage()), 'error');
    }
    if ('refused' === $answer['state']) {
        wc_add_notice(esc_html__('Please try again.', 'mizzey-site'), 'error');
    }
    // The store's email cap refused the link (spec 070 FR-004): nothing is on its way, so nothing is called sent.
    if ('busy' === $answer['state']) {
        wc_add_notice(esc_html(LinkRequestForm::busyMessage()), 'error');
    }
    return $answer;
}

/**
 * The registration errors WooCommerce queued that belong to a field of Create an account, taken out of the notices so
 * each shows under its field only (the owner's ruling of 7 December 2026: no error summary): field id => message. Any
 * other error stays a notice.
 *
 * @return array<string, string>
 */
function field_errors(): array
{
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the outcome of WooCommerce's handler only.
    if (! isset($_POST['register']) || ! function_exists('wc_get_notices')) {
        return [];
    }
    // WooCommerce's own words, matched: they are not ours, so they stay out of the store words list.
    $woo_email    = __('Please provide a valid email address.', 'woocommerce'); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own words, matched.
    $woo_password = __('Please create a password for your account.', 'woocommerce'); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- as above.
    $names        = class_exists(RegistrationForm::class) ? RegistrationForm::nameMessages() : ['first' => '', 'last' => ''];
    $fields       = [
        'reg_mizzey_first_name' => array_filter([$names['first']]),
        'reg_mizzey_last_name'  => array_filter([$names['last']]),
        'reg_mizzey_terms'  => class_exists(RegistrationForm::class) ? [RegistrationForm::termsMessage()] : [],
        'reg_email'         => [$woo_email],
        'reg_password'      => array_merge(
            [$woo_password],
            class_exists(PasswordRules::class) ? array_values(PasswordRules::messages()) : []
        ),
    ];
    $found = [];
    $all   = wc_get_notices();
    $kept  = [];
    foreach ((array) ($all['error'] ?? []) as $one) {
        $text  = is_array($one) ? (string) ($one['notice'] ?? '') : (string) $one;
        $plain = trim((string) preg_replace('/^\s*' . preg_quote(__('Error:', 'woocommerce'), '/') . '\s*/u', '', html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES))); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's prefix, matched.
        $field = '';
        foreach ($fields as $id => $messages) {
            // Two names too long have the same sentence: the second goes under the field still without one.
            if (in_array($plain, $messages, true)) {
                $field = $id;
                if (! isset($found[$id])) {
                    break;
                }
            }
        }
        if ('' === $field || isset($found[$field])) {
            if ('' === $field) {
                $kept[] = $one;
            }
            continue;
        }
        $found[$field] = $plain;
    }
    if ([] !== $found) {
        $all['error'] = $kept;
        wc_set_notices($all);
    }
    return $found;
}

/**
 * The card's frame: the wrapper, the Mizzey card beside it on wide screens, and the card's opening tag. layout_close()
 * closes it.
 */
function layout_open(string $id = '', string $name = ''): string
{
    $frame = attributes(['class' => 'mizzey-auth', 'id' => '' !== $id ? $id : null, 'data-mizzey-auth' => true, 'data-messages' => messages()]);
    return sprintf('<div%s>', $frame)
        . status_template()
        . '<aside class="mizzey-auth__aside">' . member_card($name)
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
        // Shown under the field only (the owner's ruling of 7 December 2026: no error summary).
        wc_clear_notices();
        return ['state' => 'invalid', 'email' => $typed];
    }
    return ['state' => 'refused', 'email' => $typed];
}

/**
 * The drawn message for a new password WooCommerce refused, shown under the field in place of its notices, or an
 * empty string: "Choose a password." when none was typed, the password rules' message when the password does not meet
 * them (PasswordRules), otherwise the policy's "This password can't be used."
 */
function reset_error(): string
{
    // phpcs:disable WordPress.Security.NonceVerification -- WooCommerce checked the nonce; this reads the outcome.
    if (! isset($_POST['wc_reset_password'], $_POST['reset_key']) || 0 === wc_notice_count('error')) {
        return '';
    }
    $typed = isset($_POST['password_1']) && is_string($_POST['password_1']) ? (string) wp_unslash($_POST['password_1']) : '';
    // phpcs:enable
    if ('' === $typed) {
        $message = __('Choose a password.', 'mizzey-site');
    } elseif (class_exists(PasswordRules::class) && [] !== ($failed = PasswordRules::failed($typed, PasswordRules::inputs(reset_link()['user'])))) {
        $message = PasswordRules::message($failed[0]);
    } else {
        $message = __('This password can’t be used. Choose another one.', 'mizzey-site');
    }
    wc_clear_notices();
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

/**
 * The member card: the brand's deep gradient, "Mizzey member", the name, the ZZ. A signed-in member (account pages)
 * shows their name and "Member since", or "Member since" only without a name (the owner's ruling of 13 December
 * 2026); on the sign-in card it shows "Your name" (string, including empty). With an email (Create an account, the owner's ruling of 8 December 2026),
 * the address as typed stacks under the name, left to right in both languages and empty until typed; the stylesheet
 * shows it on Create an account only.
 */
function member_card(\WP_User|string $member = '', ?string $email = null): string
{
    if ($member instanceof \WP_User) {
        /* translators: %s: the month and year the account was created. */
        $since = sprintf(__('Member since %s', 'mizzey-site'), wp_date(_x('F Y', 'account member date', 'mizzey-site'), (int) strtotime($member->user_registered . ' UTC')));
        // No name yet: "Member since" only (the owner's ruling of 13 December 2026), never the email in its place.
        $name    = member_name($member);
        $details = element('span', ['class' => 'mizzey-auth__member-details'],
            ('' !== $name ? element('span', ['class' => 'mizzey-auth__member-name', 'dir' => 'auto'], esc_html($name)) : '')
            . element('span', ['class' => 'mizzey-hub__since'], esc_html($since)));
    } else {
        $name = trim($member);
        $details = element('span', ['class' => 'mizzey-auth__member-name', 'dir' => 'auto', 'data-mizzey-auth-card-name' => esc_attr__('Your name', 'mizzey-site')],
            '' !== $name ? esc_html($name) : esc_html__('Your name', 'mizzey-site'));
        if (null !== $email) {
            $details = element('span', ['class' => 'mizzey-auth__member-lines'], $details
                . element('span', ['class' => 'mizzey-auth__member-email', 'dir' => 'ltr', 'data-mizzey-auth-card-email' => true], esc_html(trim($email))));
        }
    }
    return element(
        'div',
        ['class' => 'mizzey-auth__member', 'aria-hidden' => $member instanceof \WP_User ? null : 'true'],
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
 * The password meter under a new password field (the owner's ruling of 13 December 2026, as C1-Sign-Up-Flow draws
 * it): four segments, the level word and one hint line. account.js loads WordPress's own zxcvbn script on the
 * field's first focus (never on page load) and scores the password with the same words the server counts against it
 * (PasswordRules::words): "mizzey", and the signed-in account's email, name and phone; account.js adds the email typed
 * on Create an account and the names typed on Profile. On the reset page the owner of the link is given (its key
 * checked); its words are printed without the email address itself. The meter only guides: the server's score decides
 * (PasswordRules); without script the field's helper says the rule. `$more` adds what the server counts on a form
 * with no account yet (the order's email on the account offer of Order confirmed).
 *
 * @param list<string> $more
 */
function strength(string $for, ?\WP_User $owner = null, array $more = []): string
{
    if (! class_exists(PasswordRules::class)) {
        return '';
    }
    $user  = $owner ?? (is_user_logged_in() ? wp_get_current_user() : null);
    $words = PasswordRules::words(PasswordRules::inputs($user instanceof \WP_User && $user->ID > 0 ? $user : null, array_values(array_map('strval', $more))));
    if (null !== $owner) {
        // Words only: never the address itself on a page opened by a link.
        $words = array_values(array_filter($words, static fn (string $word): bool => ! str_contains($word, '@')));
    }
    $bars  = '';
    for ($i = 0; $i < 4; $i++) {
        $bars .= element('span', ['class' => 'mizzey-strength__segment']);
    }
    return element(
        'div',
        [
            'class'                => 'mizzey-strength',
            'id'                   => $for . '-strength',
            'hidden'               => true,
            'data-mizzey-strength' => $for,
            'data-script'          => includes_url('js/zxcvbn.min.js'),
            'data-words'           => (string) wp_json_encode(array_values($words)),
            'data-min'             => (string) PasswordRules::MIN,
        ],
        element('span', ['class' => 'mizzey-strength__bar', 'role' => 'img', 'aria-label' => '', 'data-mizzey-strength-bar' => true], $bars)
        . element(
            'span',
            ['class' => 'mizzey-strength__words', 'aria-live' => 'polite'],
            element('span', ['class' => 'mizzey-strength__level', 'data-mizzey-strength-level' => true], '')
            . element('span', ['class' => 'mizzey-strength__hint', 'data-mizzey-strength-hint' => true], '')
        )
    );
}

/**
 * The terms and the privacy policy in one popup on Create an account (the owner's ruling of 13 December 2026, as
 * C1-Terms-Popup draws it): two tabs, each with its page's text and an end marker, the reading line under the tabs,
 * the status, the button to the next tab and I agree, which policies.js enables only once the end of both tabs was
 * reached. I agree ticks the consent box; closing, Escape or the scrim close without agreeing. The link that opens it
 * is a plain link to the terms page (and a no-script link to the privacy page), so without script the pages open and
 * the box is a normal box. A full-height sheet on the phone, a dialog on desktop (policies.js picks the kind). An empty
 * string unless both pages are published.
 */
function policies_dialog(int $terms, int $privacy): string
{
    $pages = [];
    foreach (['terms' => $terms, 'privacy' => $privacy] as $kind => $id) {
        $post = $id > 0 ? get_post($id) : null;
        if (! $post instanceof \WP_Post || 'publish' !== $post->post_status) {
            return '';
        }
        $pages[$kind] = $post;
    }
    $labels = [
        'terms'   => __('Terms and conditions', 'mizzey-site'),
        'privacy' => __('Privacy policy', 'mizzey-site'),
    ];
    $ends = [
        'terms'   => __('End of the terms and conditions', 'mizzey-site'),
        'privacy' => __('End of the privacy policy', 'mizzey-site'),
    ];
    $tabs   = '';
    $panels = '';
    foreach ($pages as $kind => $post) {
        $first   = 'terms' === $kind;
        $tabs   .= element(
            'button',
            [
                'type'                   => 'button',
                'role'                   => 'tab',
                'class'                  => 'mizzey-policies__tab',
                'id'                     => 'mizzey-policies-tab-' . $kind,
                'aria-controls'          => 'mizzey-policies-' . $kind,
                'aria-selected'          => $first ? 'true' : 'false',
                'tabindex'               => $first ? '0' : '-1',
                'data-mizzey-policy-tab' => $kind,
            ],
            element('span', ['class' => 'mizzey-policies__tick', 'aria-hidden' => 'true'], icon('tick', ['size' => 12]))
            . element('span', [], esc_html($labels[$kind]))
            . element('span', ['class' => 'mizzey-visually-hidden', 'data-mizzey-policy-read' => true], '')
        );
        $panels .= element(
            'div',
            [
                'role'                    => 'tabpanel',
                'class'                   => 'mizzey-policies__panel',
                'id'                      => 'mizzey-policies-' . $kind,
                'aria-labelledby'         => 'mizzey-policies-tab-' . $kind,
                'tabindex'                => '0',
                'hidden'                  => ! $first,
                'data-mizzey-policy-text' => $kind,
            ],
            element('div', ['class' => 'mizzey-policies__text'], wp_kses_post(wpautop(do_blocks((string) $post->post_content))))
            . element(
                'p',
                ['class' => 'mizzey-policies__end', 'data-mizzey-policy-end' => true],
                element('span', ['class' => 'mizzey-policies__rule', 'aria-hidden' => 'true']) . esc_html($ends[$kind]) . element('span', ['class' => 'mizzey-policies__rule', 'aria-hidden' => 'true'])
            )
        );
    }
    $body = element('div', ['class' => 'mizzey-policies__tabs', 'role' => 'tablist', 'aria-label' => __('Terms and privacy', 'mizzey-site')], $tabs)
        . element('div', ['class' => 'mizzey-policies__progress', 'aria-hidden' => 'true'], element('span', ['class' => 'mizzey-policies__progress-fill', 'data-mizzey-policy-progress' => true]))
        . element('div', ['class' => 'mizzey-policies__panels'], $panels);
    $footer = element(
        'p',
        ['class' => 'mizzey-policies__status', 'id' => 'mizzey-policies-status', 'aria-live' => 'polite'],
        icon('info', ['size' => 20])
        . element(
            'span',
            [],
            element('span', ['data-mizzey-policy-status' => true], esc_html__('Read to the end of both to agree', 'mizzey-site'))
            . ' '
            . element('span', ['class' => 'mizzey-policies__count', 'data-mizzey-policy-count' => true], esc_html(policies_count(0)))
        )
    )
        . button(['label' => $labels['privacy'], 'variant' => 'secondary', 'trailing_icon' => 'arrow', 'attrs' => ['hidden' => true, 'data-mizzey-policy-next' => 'privacy']])
        . button(['label' => __('I agree', 'mizzey-site'), 'disabled' => true, 'attrs' => ['hidden' => true, 'data-mizzey-policy-agree' => true, 'aria-describedby' => 'mizzey-policies-status']]);
    return \MizzeySite\Theme\Components\overlay([
        'id'     => 'mizzey-policies',
        'kind'   => 'dialog',
        'title'  => __('Terms and privacy', 'mizzey-site'),
        'close'  => true,
        'body'   => $body,
        'footer' => $footer,
    ]);
}

/** "n of 2 read", the popup's count of tabs read to the end. */
function policies_count(int $read): string
{
    /* translators: %s: how many of the two texts were read to the end (0, 1 or 2). */
    return sprintf(__('%s of 2 read', 'mizzey-site'), number_format_i18n($read));
}

/** The words policies.js shows in the terms popup's status line and tabs (C1-Terms-Popup), on sign-up and at checkout. */
function policies_messages(): array
{
    return [
        'start' => __('Read to the end of both to agree', 'mizzey-site'),
        'terms' => __('Terms and conditions read. Now the privacy policy.', 'mizzey-site'),
        'both'  => __('You have read both.', 'mizzey-site'),
        'count' => [policies_count(0), policies_count(1), policies_count(2)],
        /* translators: the comma and space before "read" on a tab of the terms popup ("Terms and conditions, read"). */
        'comma' => _x(', ', 'before read on a tab of the terms popup', 'mizzey-site'),
        'read'  => _x('read', 'a tab of the terms popup read to the end', 'mizzey-site'),
    ];
}

/**
 * The terms popup's own stylesheet and script module (policies.css, policies.js), registered for the pages that print
 * policies_dialog(): Create an account enqueues the style and imports the module; the checkout imports both only on
 * the first press of its consent box or a terms link (the owner's ruling of 20 December 2026), so they are in no
 * checkout load. Gives back the stylesheet's address, with its version, for the checkout to add when it is wanted.
 */
function policies_assets(array $style_deps = ['mizzey-header']): string
{
    $css = get_theme_file_path('assets/css/policies.css');
    $ver = is_file($css) ? (string) filemtime($css) : null;
    $url = get_theme_file_uri('assets/css/policies.css');
    wp_register_style('mizzey-policies', $url, $style_deps, $ver);
    $js = get_theme_file_path('assets/js/policies.js');
    wp_register_script_module('mizzey-theme/policies', get_theme_file_uri('assets/js/policies.js'), [], is_file($js) ? (string) filemtime($js) : false);
    return null === $ver ? $url : add_query_arg('ver', $ver, $url);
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
function notice(string $type, string $html, bool $announce = true): string
{
    return element(
        'div',
        ['class' => implode(' ', ['mizzey-auth__notice', 'mizzey-auth__notice--' . $type]), 'role' => $announce ? ('error' === $type ? 'alert' : 'status') : null],
        element('span', ['class' => 'mizzey-auth__notice-icon', 'aria-hidden' => 'true'], icon('error' === $type ? 'alert' : ('success' === $type ? 'check' : 'info'), ['size' => 20]))
        . element('div', ['class' => 'mizzey-auth__notice-text'], $html)
    );
}

/**
 * WooCommerce's queued notices in the card's drawn look, then cleared, so each is shown once. The refused sign-in
 * (SignInMessages, the same for a real and an unknown account) is drawn as a title and a line.
 */
function queued_notices(bool $announce = true): string
{
    if (! function_exists('wc_get_notices')) {
        return '';
    }
    $html = '';
    $refused = __('The email address or password is incorrect. Check them and try again, or reset your password.', 'mizzey-site');
    foreach (['error', 'notice', 'success'] as $kind) {
        foreach (wc_get_notices($kind) as $one) {
            $text  = is_array($one) ? (string) ($one['notice'] ?? '') : (string) $one;
            $body  = trim(wp_strip_all_tags($text)) === $refused
                ? element('p', ['class' => 'mizzey-auth__notice-title'], esc_html__('The email address or password is incorrect.', 'mizzey-site'))
                    . "
" . element('p', [], esc_html__('Check them and try again, or reset your password.', 'mizzey-site'))
                : wp_kses_post(wpautop($text));
            $html .= notice('error' === $kind ? 'error' : ('success' === $kind ? 'success' : 'info'), $body, $announce);
        }
    }
    wc_clear_notices();

    return $html;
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
    $html .= queued_notices();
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
    $submit = element('button', ['type' => 'submit', 'class' => 'mizzey-button mizzey-button--primary mizzey-button--block', 'data-mizzey-busy' => __('Checking', 'mizzey-site')],
        element('span', ['class' => 'mizzey-button__label'], esc_html__('Sign in', 'mizzey-site')));
    return notice(
        'info',
        sprintf(
            '<form class="mizzey-sign-in-link" method="post" action="%s" data-mizzey-auth-form="confirm-link"><p class="mizzey-auth__notice-title">%s</p><input type="hidden" name="%s" value="1" />%s%s</form>',
            esc_url(wc_get_page_permalink('myaccount')),
            esc_html__('Sign in with the link from your email?', 'mizzey-site'),
            esc_attr(SignInLink::CONFIRM),
            wp_nonce_field(SignInLink::NONCE, '_wpnonce', false, false),
            $submit
        )
    );
}

/**
 * What account.js needs to mark fields in error (the owner's ruling of 7 December 2026: no error summary, errors under
 * each field only): the alert icon, and the one polite live region that says how many fields need attention after a
 * failed submit, while the first field takes the focus. Without script the browser checks the required fields itself.
 */
function status_template(): string
{
    return element('p', ['class' => 'mizzey-visually-hidden', 'data-mizzey-auth-attention' => true, 'aria-live' => 'polite'], '')
        // The alert icon account.js puts inside a field it marks, the same as field() prints for a server error.
        . '<template data-mizzey-auth-status>' . element('span', ['class' => 'mizzey-field__status', 'aria-hidden' => 'true'], icon('alert')) . '</template>';
}

/**
 * The meter's words (password-meter.js): its four levels (C1-Sign-Up-Flow), each level's one hint line, and the bar's
 * name. `$hints` replaces a level's hint where a board draws another (the account offer's Fair, C1-Order-Confirmed).
 *
 * @param array<string, string> $hints
 * @return array{strength: array<string, string>, hints: array<string, string>, bar: string}
 */
function meter_messages(array $hints = []): array
{
    return [
        'strength' => [
            'weak'   => _x('Weak', 'password strength', 'mizzey-site'),
            'fair'   => _x('Fair', 'password strength', 'mizzey-site'),
            'good'   => _x('Good', 'password strength', 'mizzey-site'),
            'strong' => _x('Strong', 'password strength', 'mizzey-site'),
        ],
        'hints'    => $hints + [
            'weak'   => __('Add another word or a few more characters.', 'mizzey-site'),
            'fair'   => __('Getting there. Add a number or a symbol.', 'mizzey-site'),
            'good'   => __('Good. One more word makes it strong.', 'mizzey-site'),
            'strong' => __('Strong password.', 'mizzey-site'),
        ],
        /* translators: %s: the password's strength, such as Fair. */
        'bar'      => __('Password strength: %s', 'mizzey-site'),
    ];
}

/** The words account.js shows for the drawn field errors. */
function messages(): string
{
    return (string) wp_json_encode([
        // How many fields need attention, said once after a failed submit; 1 to 9, each in its own plural form.
        'attention' => array_combine(range(1, 9), array_map(
            /* translators: %s: how many fields of the form need attention. */
            static fn (int $n): string => sprintf(_n('%s field needs your attention.', '%s fields need your attention.', $n, 'mizzey-site'), number_format_i18n($n)),
            range(1, 9)
        )),
    ] + meter_messages() + [
        'short'    => class_exists(PasswordRules::class) ? PasswordRules::message('length') : '',
        'weak'     => class_exists(PasswordRules::class) ? PasswordRules::message('weak') : '',
        // The terms popup's status line (C1-Terms-Popup).
        'policies' => policies_messages(),
        'email'    => __('Enter a valid email address, for example name@example.com.', 'mizzey-site'),
        'signupEmail' => __('Enter an email address in the format name@example.com.', 'mizzey-site'),
        'login'    => __('Enter your email address or mobile number.', 'mizzey-site'),
        'password' => __('Enter your password.', 'mizzey-site'),
        'choose'   => __('Choose a password.', 'mizzey-site'),
        'terms'    => class_exists(RegistrationForm::class) ? RegistrationForm::termsMessage() : '',
        'first'    => class_exists(RegistrationForm::class) ? RegistrationForm::firstMessage() : '',
        'last'     => class_exists(RegistrationForm::class) ? RegistrationForm::lastMessage() : '',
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
 * The code step of Create an account (specs/068, slice 4), or null when it is not shown: what
 * MizzeySite\Accounts\CodeStep::state() reports for this browser.
 *
 * @return array<string, mixed>|null
 */
function code_step(): ?array
{
    return class_exists(CodeStep::class) ? CodeStep::state() : null;
}

/** Seconds as the boards print a time left: 0:42, 14:32. */
function clock(int $seconds): string
{
    $seconds = max(0, $seconds);
    return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
}

/** A time left, kept left to right in Arabic; the script counts it down. */
function clock_span(int $seconds, string $data): string
{
    return element('span', ['dir' => 'ltr', 'class' => 'mizzey-code__time', $data => (string) max(0, $seconds)], esc_html(clock($seconds)));
}

/**
 * The inside of the card on the code step, as au-email-code draws it: the heading, the masked address, the notice of
 * the state, one numeric field the script draws as six boxes, Confirm, the wait for a new code and Use a different
 * email. Without script the field is a plain six-digit field and every action is a button of one form (post,
 * redirect, get).
 *
 * @param array<string, mixed> $state
 */
function code_card(array $state, bool $announce = true): string
{
    $view   = (string) $state['view'];
    $kind   = (string) $state['notice'];
    $wait   = (int) $state['wait'];
    $typed  = (string) ($state['typed'] ?? '');
    $resting = 'default' !== $view;
    $change = 'email_change' === ($state['context'] ?? '');
    // A code refused (wrong, or Confirm pressed with the boxes empty or short) turns the boxes red until the shopper types.
    $refused = in_array($kind, ['wrong', 'malformed'], true);

    $notice = '';
    if ('locked' === $view) {
        /* translators: %s: the time left before a code can be tried again, such as 14:32. */
        $notice = notice('error', sprintf(esc_html__('Too many wrong codes. You can try again in %s.', 'mizzey-site'), clock_span((int) $state['locked'], 'data-mizzey-lock')), $announce);
    } elseif ('wrong' === $kind) {
        $notice = notice('error', esc_html(CodeStep::wrongMessage((int) $state['tries'])), $announce);
    } elseif ('sent' === $kind) {
        $notice = notice('success', esc_html(CodeStep::noticeMessage('sent')), $announce);
    } elseif ('busy' === $kind) {
        // The store's email cap refused the code (spec 070 FR-004): this wins over an expired code, whose words would
        // tell the shopper to ask for the new code the store just refused.
        $notice = notice('error', esc_html(CodeStep::noticeMessage('busy')), $announce);
    } elseif ('expired' === $view) {
        $notice = notice('warning', esc_html(CodeStep::noticeMessage('expired')), $announce);
    } elseif ('' !== $kind) {
        $notice = notice('error', esc_html(CodeStep::noticeMessage($kind)), $announce);
    }

    $boxes = '';
    for ($i = 0; $i < 6; $i++) {
        $boxes .= element('span', ['class' => 'mizzey-code__box', 'aria-hidden' => 'true'], esc_html(substr($typed, $i, 1)));
    }
    $field = element('label', ['class' => 'mizzey-code__label', 'for' => 'mizzey-code-input'], esc_html__('6-digit code', 'mizzey-site'))
        . element(
            'div',
            ['class' => 'mizzey-code__boxes', 'dir' => 'ltr'],
            $boxes
            . sprintf(
                '<input%s />',
                attributes([
                    'type'         => 'text',
                    'id'           => 'mizzey-code-input',
                    'class'        => 'mizzey-code__input',
                    'name'         => CodeStep::FIELD,
                    'value'        => $typed,
                    'autocomplete' => 'one-time-code',
                    'inputmode'    => 'numeric',
                    'required'     => ! $resting,
                    'disabled'     => $resting,
                    'aria-invalid' => $refused ? 'true' : null,
                    'spellcheck'   => 'false',
                ])
            )
        );

    $confirm = button([
        'label'    => __('Confirm', 'mizzey-site'),
        'block'    => true,
        'type'     => 'submit',
        'disabled' => $resting,
        // Busy, as C1-Sign-In "au-email-code, checking" draws it: three round dots before "Checking" (068 FR-014).
        'attrs'    => ['name' => CodeStep::DO, 'value' => 'confirm', 'data-mizzey-busy' => __('Checking', 'mizzey-site'), 'data-mizzey-busy-dots' => 'round'],
    ]);

    $after = '';
    if ('locked' !== $view) {
        $now = 'expired' === $view || $wait <= 0;
        if (! $now) {
            /* translators: %s: the time left before a new code can be asked for, such as 0:42. */
            $after .= element('p', ['class' => 'mizzey-code__wait'], sprintf($change
                /* translators: %s: the time left before a new code can be asked for, such as 0:42. */
                ? esc_html_x('Send a new code in %s', 'email change', 'mizzey-site')
                : esc_html__('Send a new code in %s', 'mizzey-site'), clock_span($wait, 'data-mizzey-wait')));
        }
        $after .= button([
            'label'   => __('Send a new code', 'mizzey-site'),
            'variant' => 'secondary',
            'block'   => true,
            'type'    => 'submit',
            'attrs'   => ['name' => CodeStep::DO, 'value' => 'resend', 'formnovalidate' => true, 'hidden' => ! $now],
        ]);
    }
    $after .= element('button', ['type' => 'submit', 'class' => 'mizzey-code__cancel', 'name' => CodeStep::DO, 'value' => 'cancel', 'formnovalidate' => true], $change
        ? esc_html_x('Use a different email', 'email change', 'mizzey-site') : esc_html__('Use a different email', 'mizzey-site'));

    $classes = ['mizzey-code', 'mizzey-code--' . $view];
    if ($refused) {
        $classes[] = 'mizzey-code--wrong';
    }

    // The email change (C1-Account boards): the section's name as an eyebrow inside the card, then the step's own title,
    // with no page title above the card; its words are the account board's (a context, so sign-up keeps its own).
    return '<div class="mizzey-code-step">'
        . ($change ? element('p', ['class' => 'mizzey-code-step__eyebrow'], esc_html__('Profile and password', 'mizzey-site')) : '')
        . element('h1', ['class' => implode(' ', ['mizzey-auth__title', 'mizzey-code-step__title']), 'tabindex' => '-1', 'data-mizzey-focus' => true, 'autofocus' => $change],
            $change ? esc_html_x('Check your email', 'email change', 'mizzey-site') : esc_html__('Check your email', 'mizzey-site'))
        /* translators: %s: the email address the code went to, partly hidden, such as n***@gmail.com. */
        . element('p', ['class' => 'mizzey-code-step__lead'], sprintf(esc_html__('We sent a 6-digit code to %s', 'mizzey-site'), element('span', ['dir' => 'ltr', 'class' => 'mizzey-code__address'], esc_html((string) $state['masked']))))
        . ($change ? element('p', ['class' => 'mizzey-code-step__stays'], sprintf(
            /* translators: %s: the current email, masked. */
            esc_html__('Your email stays %s until you confirm the new one.', 'mizzey-site'),
            element('span', ['dir' => 'ltr'], esc_html(CodeStep::mask(wp_get_current_user()->user_email))))) : '')
        . $notice
        // Any other notice WooCommerce queued (a cart message, ...) is shown too, never dropped.
        . queued_notices($announce)
        // The state for the script: the view, the notice, and the seconds before a new code or another try.
        . sprintf(
            '<form method="post"%s>',
            attributes([
                'class'                   => implode(' ', $classes),
                'novalidate'              => true,
                'data-mizzey-code'        => true,
                'data-mizzey-code-state'  => $view,
                'data-mizzey-code-notice' => $kind,
                'data-mizzey-code-wait'   => (string) ('locked' === $view ? 0 : max(0, $wait)),
                'data-mizzey-code-lock'   => (string) max(0, (int) $state['locked']),
            ])
        )
        . $field
        . $confirm
        . element('div', ['class' => 'mizzey-code__after'], $after)
        . wp_nonce_field(CodeStep::ACTION, CodeStep::NONCE, false, false)
        // The email change request this form was drawn for: a form for one since replaced or ended acts on nothing.
        . ('' !== (string) ($state['change'] ?? '') ? sprintf('<input%s />', attributes(['type' => 'hidden', 'name' => CodeStep::CHANGE, 'value' => (string) $state['change']])) : '')
        . '</form></div>';
}

/** Whether the signed-in account page opens on the confirmed moment (specs/068 slice 4, FR-002). */
function confirmed_template(string $template, string $name): string
{
    $refused = class_exists(CompleteProfile::class) && null !== CompleteProfile::refused();
    if ('myaccount/my-account.php' !== $name || ! class_exists(CodeStep::class) || (! $refused && null === CodeStep::confirmed())) {
        return $template;
    }
    $own = get_theme_file_path('woocommerce/myaccount/code-confirmed.php');
    return is_file($own) ? $own : $template;
}
add_filter('wc_get_template', __NAMESPACE__ . '\\confirmed_template', 10, 2);

/**
 * The confirmed moment and the Complete your profile step after it (the owner's ruling of 13 December 2026, as
 * C1-Sign-Up-Flow and C1-Account-Motion-Additions 5.3 draw them): the member card with the seal pressed on it and the
 * date, "Your account is ready.", then the step: first and last name, the phone, Save and continue and Skip for now,
 * both to My account, or to the page the visitor began on (specs/068 AC-4). The name prints on the card as it is
 * typed (account.js); Skip keeps a name typed. A refused
 * phone prints its one sentence under the field, with the typed values kept (CompleteProfile::refused()).
 *
 * @param array{return: string, name: string, since: string, notice?: string} $moment
 */
function confirmed_card(array $moment): string
{
    $refused = class_exists(CompleteProfile::class) ? CompleteProfile::refused() : null;
    $values  = $refused['values'] ?? [];
    $errors  = $refused['errors'] ?? [];
    $typed   = trim($moment['name']);
    $card    = element(
        'div',
        ['class' => 'mizzey-confirmed__card', 'aria-hidden' => 'true'],
        element('span', ['class' => 'mizzey-auth__member-mark'], zz())
        . element('span', ['class' => 'mizzey-confirmed__seal'])
        . element('span', ['class' => 'mizzey-confirmed__label'], esc_html__('Mizzey member', 'mizzey-site'))
        . element(
            'span',
            ['class' => 'mizzey-confirmed__who'],
            element('span', ['class' => 'mizzey-confirmed__name' . ('' === $typed ? ' is-empty' : ''), 'data-mizzey-auth-card-name' => esc_attr__('Your name', 'mizzey-site')], esc_html('' !== $typed ? $typed : __('Your name', 'mizzey-site')))
            /* translators: %s: the month and year the account was made, such as December 2026. */
            . ('' !== $moment['since'] ? element('span', ['class' => 'mizzey-confirmed__since'], esc_html(sprintf(__('Member since %s', 'mizzey-site'), $moment['since']))) : '')
        )
    );
    if (! class_exists(CompleteProfile::class)) {
        return element('div', ['class' => 'mizzey-confirmed', 'data-mizzey-confirmed' => true], $card);
    }
    $first = (string) ($values[CompleteProfile::FIRST] ?? '');
    $last  = (string) ($values[CompleteProfile::LAST] ?? '');
    if (null === $refused && '' !== $typed) {
        $user  = wp_get_current_user();
        $first = (string) $user->first_name;
        $last  = (string) $user->last_name;
    }
    $form_error = (string) ($errors['form'] ?? '');
    $first_error = (string) ($errors[CompleteProfile::FIRST] ?? '');
    $last_error  = (string) ($errors[CompleteProfile::LAST] ?? '');
    $phone_error = (string) ($errors[CompleteProfile::PHONE] ?? '');
    // Create an account asks the names itself (the owner's ruling of 19 December 2026): an account with both is asked
    // only the phone here; one without (made before the ruling, or by Google with none) is asked the names too.
    $asks_names = CompleteProfile::asksNames(get_current_user_id());
    // The first field in error takes the focus; with none, the first field (C1-Sign-Up-Flow 4).
    $focus = '' !== $first_error ? 'first' : ('' !== $last_error ? 'last' : ('' !== $phone_error || ! $asks_names ? 'phone' : 'first'));
    $typed_phone = (string) ($values[CompleteProfile::PHONE] ?? '');
    $fields = ($asks_names ? element(
        'div',
        ['class' => 'mizzey-profile-step__names'],
        field(['id' => CompleteProfile::FIRST, 'label' => __('First name', 'mizzey-site'), 'autocomplete' => 'given-name', 'value' => $first, 'required' => true, 'error' => $first_error, 'autofocus' => 'first' === $focus])
        . field(['id' => CompleteProfile::LAST, 'label' => __('Last name', 'mizzey-site'), 'autocomplete' => 'family-name', 'value' => $last, 'required' => true, 'error' => $last_error, 'autofocus' => 'last' === $focus])
    ) : '')
        // The phone is optional, the +20 component (C1-Components): its own box before the number, left to right in
        // Arabic too, the national number grouped 2-4-4 as typed (phone.js), the helper line under it.
        . field([
            'id'           => 'mizzey_profile_phone',
            'name'         => CompleteProfile::PHONE,
            'type'         => 'tel',
            'label'        => __('Phone number', 'mizzey-site'),
            'note'         => __('Optional', 'mizzey-site'),
            'placeholder'  => '10 1234 5678',
            'autocomplete' => 'tel-national',
            'inputmode'    => 'numeric',
            'phone'        => true,
            'modifier'     => 'mizzey-profile-step__phone',
            'inside'       => element('span', ['class' => 'mizzey-profile-step__prefix', 'dir' => 'ltr'], '+20'),
            'value'        => '' === $typed_phone ? '' : CustomerKey::national($typed_phone),
            'error'        => $phone_error,
            'autofocus'    => 'phone' === $focus,
        ]);
    $actions = element(
        'div',
        ['class' => 'mizzey-profile-step__actions'],
        element('button', ['type' => 'submit', 'class' => 'mizzey-button mizzey-button--primary', 'name' => CompleteProfile::CHOICE, 'value' => 'save', 'data-mizzey-busy' => __('Updating', 'mizzey-site')], element('span', ['class' => 'mizzey-button__label'], esc_html__('Save and continue', 'mizzey-site')))
        . element('button', ['type' => 'submit', 'class' => 'mizzey-button mizzey-button--text', 'name' => CompleteProfile::CHOICE, 'value' => 'skip'], element('span', ['class' => 'mizzey-button__label'], esc_html__('Skip for now', 'mizzey-site')))
    );
    $form = sprintf(
        '<form%s>',
        attributes([
            'class'                   => 'mizzey-profile-step',
            'method'                  => 'post',
            'action'                  => '',
            'novalidate'              => true,
            'data-mizzey-in-place'    => true,
            'data-mizzey-profile-step' => true,
        ])
    )
        . wp_nonce_field(CompleteProfile::ACTION, CompleteProfile::NONCE, false, false)
        . sprintf('<input%s />', attributes(['type' => 'hidden', 'name' => CompleteProfile::RETURN, 'value' => esc_url_raw($moment['return'])]))
        . ('' !== $form_error ? element('div', ['data-mizzey-profile-notice' => true], notice('error', esc_html($form_error))) : '')
        . $fields
        . $actions
        // Shown in place by account.js once Save and continue is answered (C1-Account-Motion-Additions 5.4).
        . element('template', ['data-mizzey-profile-saved' => true], notice('success', esc_html(CompleteProfile::savedMessage())))
        . '</form>';
    // The desktop board: the card in its panel on the start half with its two lines, the step in a white card on the
    // end; the phone board: the compact card above the step, without the panel's lines (account.css).
    $panel = element(
        'div',
        ['class' => 'mizzey-confirmed__panel'],
        $card
        . element(
            'div',
            ['class' => 'mizzey-confirmed__caption'],
            element('p', ['class' => 'mizzey-confirmed__caption-title'], esc_html__('Your Mizzey card', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-confirmed__caption-text'], esc_html__('Orders, addresses and your wishlist, in one place.', 'mizzey-site'))
        )
    );
    return element(
        'div',
        ['class' => 'mizzey-confirmed mizzey-confirmed--profile', 'data-mizzey-confirmed' => true],
        $panel
        . element(
            'div',
            ['class' => 'mizzey-confirmed__step'],
            element(
                'div',
                ['class' => 'mizzey-confirmed__words'],
                element('p', ['class' => 'mizzey-confirmed__ready'], element('span', ['class' => 'mizzey-confirmed__ready-mark', 'aria-hidden' => 'true'], icon('tick', ['size' => 12])) . esc_html__('Your account is ready.', 'mizzey-site'))
                . element('h1', ['class' => 'mizzey-confirmed__title', 'tabindex' => '-1'], esc_html__('Complete your profile', 'mizzey-site'))
                . element('p', ['class' => 'mizzey-confirmed__text'], $asks_names ? esc_html__('Add your name. The phone number is optional.', 'mizzey-site') : esc_html__('Add your phone number so the courier can reach you.', 'mizzey-site'))
            )
            . $form
        )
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

/**
 * The new-password field's Show button and strength meter (password_field(), strength()), registered for every page
 * that sets a password: the account page and the account offer on Order confirmed. One stylesheet and one script.
 */
function password_assets(): void
{
    $css = get_theme_file_path('assets/css/password-meter.css');
    wp_register_style('mizzey-password-meter', get_theme_file_uri('assets/css/password-meter.css'), ['mizzey-header'], is_file($css) ? (string) filemtime($css) : null);
    $js = get_theme_file_path('assets/js/password-meter.js');
    wp_register_script_module('mizzey-theme/password-meter', get_theme_file_uri('assets/js/password-meter.js'), [], is_file($js) ? (string) filemtime($js) : false);
}

/** The account script and the modules it imports, registered only (also named for a page reached in place, specs/071). */
function modules(): void
{
    password_assets();
    foreach (['policies' => [], 'account' => ['mizzey-theme/password-meter', 'mizzey-theme/policies', ...(class_exists(Turnstile::class) ? Turnstile::imports() : [])]] as $name => $deps) {
        $js = get_theme_file_path('assets/js/' . $name . '.js');
        wp_register_script_module('mizzey-theme/' . $name, get_theme_file_uri('assets/js/' . $name . '.js'), $deps, is_file($js) ? (string) filemtime($js) : false);
    }
}

/** The card's style and script, on the account page: the sign-in screens signed out, sy-sign-in-required signed in. */
function assets(): void
{
    if (! function_exists('is_account_page') || ! is_account_page()) {
        return;
    }
    // The terms popup's style comes after the card's, so its press and motion rules win where both style a button.
    policies_assets(['mizzey-account']);
    modules();
    $css = get_theme_file_path('assets/css/account.css');
    wp_enqueue_style('mizzey-account', get_theme_file_uri('assets/css/account.css'), ['mizzey-header', 'mizzey-password-meter'], is_file($css) ? (string) filemtime($css) : null);
    wp_enqueue_style('mizzey-policies');
    // The Complete your profile step's +20 phone field groups the number as typed (phone.js): where the step shows,
    // and signed out, since the code step answers in place and can bring the step in without a page load.
    $step = ! is_user_logged_in() || (class_exists(CompleteProfile::class) && class_exists(CodeStep::class)
        && (null !== CompleteProfile::refused() || null !== CodeStep::confirmed()));
    // Not on the signed-in Wishlist, which has no card or profile form (specs/069 FR-014).
    if ($step || ! is_wc_endpoint_url('wishlist')) {
        wp_enqueue_script_module('mizzey-theme/account');
    }
    if ($step) {
        $phone = get_theme_file_path('assets/js/phone.js');
        wp_enqueue_script_module('mizzey-theme/phone', get_theme_file_uri('assets/js/phone.js'), [], is_file($phone) ? (string) filemtime($phone) : false);
    }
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
