<?php
/** Profile and password, C1-Profile-Reorganised; specs/069 AC-2 and specs/068 FR-007.
 * @package MizzeySite
 */
declare(strict_types=1);
namespace MizzeySite\Theme\AccountProfile;
use MizzeySite\Accounts\CodeStep;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\MarketingConsent;
use MizzeySite\Accounts\Profile;
use function MizzeySite\Theme\Account\code_card;
use function MizzeySite\Theme\Account\messages;
use function MizzeySite\Theme\Account\password_field;
use function MizzeySite\Theme\Account\strength;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Components\notice;
defined('ABSPATH') || exit;

/** The query argument that shows the password card open without script ("Change password" is then a link). */
const OPEN = 'password';

/**
 * The email change's code step for this request, read once: CodeStep::state() shows a notice once and forgets it, and
 * the page head asks about the step before the card is drawn.
 */
function step(): ?array
{
    static $state = false;
    if (false === $state) {
        $state = CodeStep::state();
    }
    return $state;
}

/** The saved answer of this request, read once: 'details', 'signin', 'password', 'email', 'email_refused' or ''. */
function saved(): string
{
    static $kind = null;
    $kind ??= Profile::takeSuccess();
    return $kind;
}

/**
 * Four cards, each its own form with its own Save (C1-Profile-Reorganised). From 1024 two columns: Personal details,
 * Sign-in details and Emails from Mizzey on the left (732), Password on the right (516); on a phone one column in that
 * order. The code step of an email change takes the Sign-in card's place; the other cards stay usable.
 */
function page(): string
{
    if (! is_user_logged_in()) { return ''; }
    $state = step();
    $signin = null !== $state ? code_card($state, false) : signin();
    // One polite region below; the notices inside are built without roles, so they are not announced twice.
    return element('section', ['class' => 'mizzey-profile', 'data-mizzey-profile' => true,
        'data-mizzey-auth' => true, 'data-messages' => messages()],
        element('div', ['class' => 'mizzey-profile__main'],
            card('details', personal())
            . card('signin', $signin, null !== $state)
            . card('news', news()))
        . element('div', ['class' => 'mizzey-profile__side'], card('password', password()))
        . element('span', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'aria-live' => 'polite',
            'aria-atomic' => 'true', 'data-mizzey-auth-attention' => true], ''));
}

/**
 * One card. "Your details are saved." stands above the card that saved them, at the inline end (the board's notice,
 * 16 above the card); the password's answer stands inside its card.
 */
function card(string $name, string $content, bool $code = false): string
{
    $kind = saved();
    $above = '';
    if (in_array($kind, ['details', 'signin'], true) && $kind === $name) {
        $above = answer($kind);
    }
    $refusal = '';
    if ('' !== Profile::notice() && $name === (Profile::place() ?: 'details')) {
        // A refusal that belongs to no field: the card's own notice, which takes the focus when no field is marked.
        $focus = [] === Profile::errors();
        $refusal = element('div', ['tabindex' => '-1', 'autofocus' => $focus, 'data-mizzey-focus' => $focus,
            'data-mizzey-profile-notice' => true], notice(['type' => 'error', 'text' => Profile::notice(), 'close' => false, 'announce' => false]));
    }
    if ('signin' === $name && in_array($kind, ['email', 'email_refused'], true)) {
        $refusal = answer($kind) . $refusal;
    }
    return $above . element('section', ['class' => 'mizzey-profile__card' . ($code ? ' mizzey-profile__card--code' : ''),
        'data-mizzey-profile-card' => $name], $refusal . $content);
}

/** A saved (or refused email) notice. The focus goes to the first marked field when there is one, else here. */
function answer(string $kind): string
{
    $title = match ($kind) {
        'password' => __('Your password is changed.', 'mizzey-site'),
        'email', 'email_refused' => null,
        default => __('Your details are saved.', 'mizzey-site'),
    };
    $text = match ($kind) {
        'password' => __('Use your new password the next time you sign in.', 'mizzey-site'),
        /* translators: %s: the confirmed email address, masked. */
        'email' => sprintf(__('Email changed. You now sign in with %s.', 'mizzey-site'), "\u{2066}" . CodeStep::mask(wp_get_current_user()->user_email) . "\u{2069}"),
        'email_refused' => __('This email address could not be used. Enter another email address.', 'mizzey-site'),
        default => '',
    };
    $focus = [] === Profile::errors();
    return element('div', ['class' => 'mizzey-profile__saved', 'tabindex' => '-1', 'autofocus' => $focus, 'data-mizzey-focus' => $focus,
        'data-mizzey-profile-success' => $kind], notice(array_filter(['type' => 'email_refused' === $kind ? 'error' : 'success',
        'title' => $title, 'text' => $text, 'close' => false, 'announce' => false], static fn ($v) => null !== $v)));
}

/** The head of a card: its title and the line under it. */
function head(string $title, string $text, string $id): string
{
    return element('h2', ['id' => $id], esc_html($title)) . ('' === $text ? '' : element('p', ['class' => 'mizzey-profile__text'], esc_html($text)));
}

/**
 * A card's form, posted on its own (each to the same address, named by its hidden card field). Save is quiet until
 * the card changes (account.js); without script it is an ordinary button.
 */
function form(string $card, string $fields, string $after = '', bool $save = true): string
{
    return element('form', ['class' => implode(' ', ['woocommerce-EditAccountForm', 'mizzey-profile__form']), 'action' => esc_url(wc_get_account_endpoint_url('edit-account')),
        'method' => 'post', 'novalidate' => true, 'data-mizzey-auth-form' => 'profile', 'data-mizzey-profile-form' => $card],
        $fields
        // Four forms on one page: the nonce field carries no id (wp_nonce_field's would repeat).
        . element('input', ['type' => 'hidden', 'name' => 'save-account-details-nonce', 'value' => wp_create_nonce('save_account_details')])
        . '<input type="hidden" name="action" value="save_account_details">'
        . element('input', ['type' => 'hidden', 'name' => Profile::CARD, 'value' => $card])
        . ($save || '' !== $after ? element('div', ['class' => 'mizzey-profile__actions'],
            ($save ? button(['label' => __('Save', 'mizzey-site'), 'type' => 'submit',
                'attrs' => ['name' => 'save_account_details', 'value' => '1', 'data-mizzey-profile-save' => true, 'data-mizzey-busy' => __('Saving', 'mizzey-site')]]) : '')
            . $after) : ''));
}

function personal(): string
{
    return head(__('Personal details', 'mizzey-site'), __('Your name on orders and on your Mizzey card.', 'mizzey-site'), 'mizzey-profile-details')
        . form('details', element('div', ['class' => 'mizzey-profile__names'], profile_field('account_first_name') . profile_field('account_last_name'))
            . profile_field('account_display_name'));
}

function signin(): string
{
    return head(__('Sign-in details', 'mizzey-site'), __('How you sign in and where we reach you.', 'mizzey-site'), 'mizzey-profile-signin')
        . form('signin', profile_field('account_email') . profile_field('billing_phone'));
}

/**
 * Emails from Mizzey: one switch for news, saved as it is pressed (no Save). Without script the switch is the form's
 * button and asks for the other state.
 */
function news(): string
{
    $user = wp_get_current_user();
    $on = MarketingConsent::given($user->ID);
    $label = __('News and offers by email', 'mizzey-site');
    $status = Profile::newsSaved()
        ? '<svg class="mizzey-profile__news-tick" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" focusable="false" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>'
            . element('span', [], esc_html__('Saved', 'mizzey-site'))
        : '';
    $row = element('div', ['class' => 'mizzey-profile__news'],
        element('span', ['class' => 'mizzey-profile__news-text'],
            element('span', ['id' => 'mizzey-profile-news-label', 'class' => 'mizzey-profile__news-label'], esc_html($label))
            /* translators: %s: the account's email address. */
            . element('span', ['class' => 'mizzey-profile__news-to'], sprintf(esc_html__('Sent to %s', 'mizzey-site'),
                element('bdi', ['dir' => 'ltr'], esc_html($user->user_email)))))
        . element('button', ['type' => 'submit', 'class' => implode(' ', ['mizzey-switch', 'mizzey-profile__switch']), 'role' => 'switch',
            'aria-checked' => $on ? 'true' : 'false', 'aria-labelledby' => 'mizzey-profile-news-label',
            'name' => Profile::NEWS, 'value' => $on ? 'off' : 'on', 'data-mizzey-profile-news' => true],
            element('span', ['class' => 'mizzey-switch__track', 'aria-hidden' => 'true'], element('span', ['class' => 'mizzey-switch__thumb'], ''))));
    return head(__('Emails from Mizzey', 'mizzey-site'), __('Order emails are always sent. This switch is only for news.', 'mizzey-site'), 'mizzey-profile-news')
        . form('news', $row . element('p', ['class' => 'mizzey-profile__news-status', 'data-mizzey-profile-news-status' => true,
            'data-saving' => __('Saving', 'mizzey-site'), 'data-saved' => __('Saved', 'mizzey-site'),
            'data-offline' => __('We could not reach Mizzey. Check your connection and try again.', 'mizzey-site')], $status), '', false);
}

/**
 * Password: closed to its row until "Change password" opens it in place (a link without script). An account made by
 * Google sign-in has no password: "Set a password", open, with the new password and its confirmation only.
 */
function password(): string
{
    $none = Profile::noPassword(get_current_user_id());
    $kind = saved();
    $errors = array_intersect_key(Profile::errors(), array_flip(Profile::CARDS['password']));
    $open = $none || [] !== $errors || ('password' === Profile::place() && '' !== Profile::notice() && 'password' !== $kind)
        || (isset($_GET[OPEN]) && 'open' === $_GET[OPEN] && 'password' !== $kind); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $address = wc_get_account_endpoint_url('edit-account');
    $row = element('div', ['class' => 'mizzey-profile__password-row', 'data-mizzey-profile-closed' => true, 'hidden' => $open],
        element('span', ['class' => 'mizzey-profile__password-head'],
            element('h2', [], esc_html__('Password', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-profile__dots', 'aria-hidden' => 'true'], str_repeat("\u{2022}", 10)))
        . button(['label' => __('Change password', 'mizzey-site'), 'variant' => 'secondary', 'url' => add_query_arg(OPEN, 'open', $address),
            'attrs' => ['data-mizzey-profile-open' => true]]));
    $fields = ($none ? '' : profile_field('password_current')) . profile_field('password_1') . strength('password_1') . profile_field('password_2');
    $text = $none ? __('You signed up with Google, so this account has no password yet. Setting one lets you sign in with your email too.', 'mizzey-site')
        : (Profile::reenter() ? __('Enter your passwords again to change your password.', 'mizzey-site') : __('Use a password you don’t use on other sites.', 'mizzey-site'));
    // Set a password has nothing to close to: its Cancel clears what was typed (account.js), a link to the page without script.
    $cancel = button(['label' => __('Cancel', 'mizzey-site'), 'variant' => 'tertiary', 'url' => $address,
        'attrs' => ['data-mizzey-profile-cancel' => $none ? 'clear' : true]]);
    $openPart = element('div', ['class' => 'mizzey-profile__password-open', 'data-mizzey-profile-opened' => true, 'hidden' => ! $open],
        element('h2', ['id' => 'mizzey-profile-password'], esc_html($none ? __('Set a password', 'mizzey-site') : __('Password', 'mizzey-site')))
        . element('p', array_filter(['class' => 'mizzey-profile__text', 'data-mizzey-profile-reenter' => Profile::reenter() ?: null]), esc_html($text))
        . form('password', element('div', ['class' => 'mizzey-profile__fields'], $fields), $cancel));
    return ('password' === $kind ? answer('password') : '') . $row . $openPart;
}

function profile_field(string $name): string
{
    $user = wp_get_current_user();
    $password = str_starts_with($name, 'password_');
    $labels = ['account_first_name' => __('First name', 'mizzey-site'), 'account_last_name' => __('Last name', 'mizzey-site'),
        'account_display_name' => __('Display name', 'mizzey-site'), 'account_email' => __('Email address', 'mizzey-site'),
        'billing_phone' => __('Phone number', 'mizzey-site'), 'password_current' => __('Current password', 'mizzey-site'),
        'password_1' => __('New password', 'mizzey-site'), 'password_2' => __('Confirm new password', 'mizzey-site')];
    $saved = ['account_first_name' => $user->first_name, 'account_last_name' => $user->last_name,
        'account_display_name' => $user->display_name, 'account_email' => $user->user_email,
        'billing_phone' => CustomerKey::national((string) get_user_meta($user->ID, 'billing_phone', true))];
    $errors = Profile::errors();
    // Only the posted card shows what was typed; the others show the saved values. A password is never sent back.
    $posted = Profile::posted() && in_array($name, Profile::CARDS[Profile::card()] ?? [], true);
    $value = $password ? '' : ($posted ? Profile::value($name) : (Profile::kept($name) ?? (string) ($saved[$name] ?? '')));
    $args = ['id' => $name, 'name' => $name, 'label' => $labels[$name], 'value' => $value, 'error' => $errors[$name] ?? '',
        'autocomplete' => match ($name) { 'account_first_name' => 'given-name', 'account_last_name' => 'family-name',
            'account_email' => 'email', 'billing_phone' => 'tel-national', 'password_current' => 'current-password',
            'password_1', 'password_2' => 'new-password', default => 'nickname' },
        'required' => in_array($name, ['account_first_name', 'account_last_name', 'account_display_name', 'account_email'], true),
        'autofocus' => array_key_first($errors) === $name,
        'type' => 'account_email' === $name ? 'email' : ('billing_phone' === $name ? 'tel' : 'text')];
    if ('account_email' === $name) {
        $args['helper'] = __('You sign in with it, and we send your order emails to it.', 'mizzey-site');
    } elseif ('password_1' === $name) {
        $args['helper'] = __('At least 10 characters. A few words together work well.', 'mizzey-site');
    } elseif ('account_display_name' === $name) {
        $args['note'] = __('Shown with your reviews', 'mizzey-site');
    } elseif ('billing_phone' === $name) {
        // The +20 box before the national number, as on Complete your profile (phone.js keeps it).
        $args += ['modifier' => 'mizzey-profile-step__phone', 'phone' => true, 'inputmode' => 'tel', 'placeholder' => '10 0123 4567',
            'inside' => element('span', ['class' => 'mizzey-profile-step__prefix', 'aria-hidden' => 'true'], '+20')];
    }
    $html = $password ? password_field($args, array_key_first($errors) === $name) : field($args);
    if (in_array($name, ['account_display_name', 'billing_phone'], true)) {
        // "Optional" at the label's inline end, on its first line.
        $html = preg_replace('~</label>~', element('span', ['class' => 'mizzey-profile__optional'], esc_html__('Optional', 'mizzey-site')) . '</label>', $html, 1) ?? $html;
    }
    return $html;
}

function assets(): void
{
    if (! \MizzeySite\Accounts\InPlace::allowedEndpoint()) { return; }
    $file = 'assets/css/account-profile.css';
    wp_enqueue_style('mizzey-account-profile', get_theme_file_uri($file), ['mizzey-account-hub'], (string) filemtime(get_theme_file_path($file)));
    // The phone box's script (the +20 prefix, the 2-4-4 grouping), as Complete your profile loads it.
    $phone = get_theme_file_path('assets/js/phone.js');
    wp_enqueue_script_module('mizzey-theme/phone', get_theme_file_uri('assets/js/phone.js'), [], is_file($phone) ? (string) filemtime($phone) : false);
    wp_dequeue_script('wc-password-strength-meter');
    wp_dequeue_script('wc-account-i18n');
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets', 25);

// The browser tab names the page as its heading does (specs/069): "Profile and password", never WooCommerce's
// "Account details". The endpoint is read by its key, as the heading reads it: is_wc_endpoint_url() compares the
// language's slug, so the Arabic page reached by the English slug (/ar/my-account/edit-account/) would miss it.
add_filter('document_title_parts', static function (array $parts): array {
    if (is_user_logged_in() && function_exists('is_account_page') && is_account_page() && 'edit-account' === WC()->query->get_current_endpoint()) {
        $parts['title'] = __('Profile and password', 'mizzey-site');
    }
    return $parts;
});
