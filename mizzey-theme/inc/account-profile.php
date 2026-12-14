<?php
/** Profile and password, C1-Account boards; specs/069 AC-2 and specs/068 FR-007.
 * @package MizzeySite
 */
declare(strict_types=1);
namespace MizzeySite\Theme\AccountProfile;
use MizzeySite\Accounts\CodeStep;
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

function page(): string
{
    if (! is_user_logged_in()) { return ''; }
    $state = step();
    // One polite region below; the notices inside are built without roles, so they are not announced twice.
    // The page's title is the inner head's on both widths, under the member card and the section pills (C1-Account-Phone,
    // C1-Account-Desktop); on a phone the form stands on the page, on a desktop in its card. The code step has its own card.
    $content = null !== $state ? success(true) . code_card($state, false) : form();
    return element('section', ['class' => 'mizzey-profile', 'data-mizzey-profile' => true,
        'data-mizzey-auth' => true, 'data-messages' => messages()], $content
        . element('span', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'aria-live' => 'polite',
            'aria-atomic' => 'true', 'data-mizzey-auth-attention' => true], ''));
}

/**
 * The saved answer, once. Above the code step only a changed password is told (the email waits for its code); its
 * own answer follows the code.
 */
function success(bool $codeStep = false): string
{
    if ($codeStep && 'password' !== (string) get_user_meta(get_current_user_id(), 'mizzey_profile_success', true)) { return ''; }
    $kind = Profile::takeSuccess();
    $notice = '';
    if ('' !== $kind) {
        // A saved notice leads with its title in bold (C1-Account boards); the changed password adds a line under it.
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
        // The focus goes to the first marked field when there is one, else here (never to a notice above a code step).
        $focus = ! $codeStep && [] === Profile::errors();
        $notice = element('div', ['tabindex' => '-1', 'autofocus' => $focus, 'data-mizzey-focus' => $focus,
            'data-mizzey-profile-success' => true], notice(array_filter(['type' => 'email_refused' === $kind ? 'error' : 'success', 'title' => $title, 'text' => $text, 'close' => false, 'announce' => false], static fn ($v) => null !== $v)));
    }
    return $notice;
}

function form(): string
{
    $notice = success();
    if ('' !== Profile::notice()) {
        // A refusal that belongs to no field: the form's own notice, which takes the focus when no field is marked.
        $focus = [] === Profile::errors();
        $notice .= element('div', ['tabindex' => '-1', 'autofocus' => $focus, 'data-mizzey-focus' => $focus,
            'data-mizzey-profile-notice' => true], notice(['type' => 'error', 'text' => Profile::notice(), 'close' => false, 'announce' => false]));
    }
    $details = element('div', ['class' => 'mizzey-profile__names'], profile_field('account_first_name') . profile_field('account_last_name'))
        . profile_field('billing_phone') . profile_field('account_display_name') . profile_field('account_email');
    $passwords = profile_field('password_current') . profile_field('password_1') . strength('password_1') . profile_field('password_2');
    // The notices sit inside the card, above "Your details" (C1-Account-Desktop draws them there, 560 wide).
    return element('form', ['class' => implode(' ', ['woocommerce-EditAccountForm', 'mizzey-profile__form']),
        'action' => esc_url(wc_get_account_endpoint_url('edit-account')), 'method' => 'post', 'novalidate' => true,
        'data-mizzey-auth-form' => 'profile'],
        $notice
        . element('section', ['class' => 'mizzey-profile__group'],
            element('h2', [], esc_html__('Your details', 'mizzey-site'))
            . element('p', [], esc_html__('All fields are required unless marked optional.', 'mizzey-site'))
            . element('div', ['class' => 'mizzey-profile__fields'], $details))
        . element('section', ['class' => implode(' ', ['mizzey-profile__group', 'mizzey-profile__group--password']), 'aria-labelledby' => 'mizzey-profile-password-heading'],
            element('h2', ['id' => 'mizzey-profile-password-heading'], esc_html__('Change password', 'mizzey-site') . ' ' . element('span', [], esc_html__('Optional', 'mizzey-site')))
            // Without script a refused change asks for the passwords again: the page never carries one back.
            . element('p', Profile::reenter() ? ['data-mizzey-profile-reenter' => true] : [], Profile::reenter()
                ? esc_html__('Enter your passwords again to change your password.', 'mizzey-site')
                : esc_html__('Leave these blank to keep your current password.', 'mizzey-site'))
            . element('div', ['class' => 'mizzey-profile__fields'], $passwords))
        . wp_nonce_field('save_account_details', 'save-account-details-nonce', false, false)
        . '<input type="hidden" name="action" value="save_account_details">'
        . button(['label' => __('Save changes', 'mizzey-site'), 'type' => 'submit',
            'attrs' => ['name' => 'save_account_details', 'value' => '1', 'data-mizzey-busy' => __('Updating', 'mizzey-site')]]));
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
        'billing_phone' => get_user_meta($user->ID, 'billing_phone', true)];
    // First and last name are optional, as the phone is (the owner's ruling of 7 December 2026).
    $helpers = ['account_first_name' => __('Optional', 'mizzey-site'), 'account_last_name' => __('Optional', 'mizzey-site'),
        'billing_phone' => __('Optional', 'mizzey-site'), 'account_display_name' => __('Shown with your reviews.', 'mizzey-site'),
        'account_email' => __('You sign in with it, and we send your order emails to it.', 'mizzey-site'),
        'password_1' => __('At least 10 characters. A few words together work well.', 'mizzey-site')];
    $errors = Profile::errors();
    // A password is never sent back in the page, after any answer; the in-place script restores the two new ones.
    $value = $password ? '' : (Profile::posted() ? Profile::value($name) : (Profile::kept($name) ?? (string) ($saved[$name] ?? '')));
    $args = ['id' => $name, 'name' => $name, 'label' => $labels[$name], 'value' => $value,
        'error' => $errors[$name] ?? '', 'helper' => $helpers[$name] ?? '',
        'autocomplete' => match ($name) { 'account_first_name' => 'given-name', 'account_last_name' => 'family-name',
            'account_email' => 'email', 'billing_phone' => 'tel', 'password_current' => 'current-password',
            'password_1', 'password_2' => 'new-password', default => 'nickname' },
        'required' => in_array($name, ['account_display_name', 'account_email'], true),
        'autofocus' => array_key_first($errors) === $name,
        'type' => 'account_email' === $name ? 'email' : ('billing_phone' === $name ? 'tel' : 'text')];
    return $password ? password_field($args, array_key_first($errors) === $name) : field($args);
}

function assets(): void
{
    if (! \MizzeySite\Accounts\InPlace::allowedEndpoint()) { return; }
    $file = 'assets/css/account-profile.css';
    wp_enqueue_style('mizzey-account-profile', get_theme_file_uri($file), ['mizzey-account-hub'], (string) filemtime(get_theme_file_path($file)));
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
