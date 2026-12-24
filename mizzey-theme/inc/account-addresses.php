<?php
/**
 * ACCT-04, specs/069 slice 6. Presentation of 022's one address store; the plugin owns every request and write.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\AccountAddresses;

use MizzeySite\Account\AddressBook;
use MizzeySite\Account\AddressForm;
use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\EgyptianAddress;
use function MizzeySite\Theme\Components\address_picker_popup;
use function MizzeySite\Theme\Components\attributes;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\notice;
use function MizzeySite\Theme\Icons\icon;

defined('ABSPATH') || exit;

function url(string $view = '', string $id = ''): string
{
    $base = wc_get_account_endpoint_url('edit-address');
    return '' === $view ? $base : add_query_arg(array_filter(['address_view' => $view, 'address_id' => $id]), $base);
}

/** Only a display selector and opaque id are read on GET; GET never changes a record. */
function view(): array
{
    if ([] !== AddressForm::state()) { return AddressForm::state(); }
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view selection.
    $asked = isset($_GET['address_view']) && is_string($_GET['address_view']) ? sanitize_key(wp_unslash($_GET['address_view'])) : '';
    $id = isset($_GET['address_id']) && is_string($_GET['address_id']) ? sanitize_key(wp_unslash($_GET['address_id'])) : '';
    // phpcs:enable
    return ['view' => in_array($asked, ['add', 'edit', 'delete'], true) ? $asked : '', 'id' => $id];
}

function title(): string
{
    return match (view()['view']) {
        'add' => __('Add an address', 'mizzey-site'),
        'edit' => __('Edit address', 'mizzey-site'),
        'delete' => __('Delete this address?', 'mizzey-site'),
        default => __('Addresses', 'mizzey-site'),
    };
}

/** Look only in the currently authenticated customer's book, never in global address metadata. */
function owned(string $id): ?array
{
    foreach (AddressBook::all(get_current_user_id()) as $address) {
        if ($address['id'] === $id) { return $address; }
    }
    return null;
}

function success(string $kind): string
{
    return match ($kind) {
        'deleted' => __('Address deleted.', 'mizzey-site'),
        'default' => __('Default address changed.', 'mizzey-site'),
        default => __('Address saved.', 'mizzey-site'),
    };
}

function screen(): string
{
    if (! is_user_logged_in()) { return ''; }
    $state = view();
    if ('' === $state['view'] && empty($state['notice']) && WC()->session) {
        $state['notice'] = (string) WC()->session->get('mizzey_address_notice', '');
        WC()->session->__unset('mizzey_address_notice');
    }
    $mode = $state['view'];
    $address = owned($state['id']);
    $error = $state['error'] ?? '';
    if (in_array($mode, ['edit', 'delete'], true) && null === $address) {
        $mode = '';
        $error = __('This address is not in your address book.', 'mizzey-site');
    }
    $body = '' === $error ? '' : element('p', ['class' => 'mizzey-addresses__error', 'role' => 'alert', 'tabindex' => '-1'], esc_html($error));
    $body .= match ($mode) {
        'add', 'edit' => address_form($state + ['address' => $address ?? []]),
        'delete' => confirmation($address),
        default => book($state['notice'] ?? '', $state['saved_id'] ?? ''),
    };
    return element('div', ['class' => 'mizzey-addresses', 'data-view' => $mode, 'data-book-url' => esc_url(url()),
        'data-title' => title(), 'data-document-title' => wp_get_document_title(), 'data-failure' => __('We couldn’t save your change. Please try again.', 'mizzey-site')], $body);
}

function book(string $message = '', string $savedId = ''): string
{
    $book = AddressBook::all(get_current_user_id());
    // Two stable partitions: sorting must never reorder the remaining entries.
    $book = array_merge(array_filter($book, static fn ($a) => $a['default']), array_filter($book, static fn ($a) => ! $a['default']));
    $html = '' === $message ? '' : element('div', ['class' => 'mizzey-addresses__notice', 'tabindex' => '-1'],
        notice(['type' => 'success', 'title' => success($message), 'text' => 'saved' === $message ? __('It’s ready to use at checkout.', 'mizzey-site') : '', 'life' => true]));
    if ([] === $book) { return $html . empty_book(); }
    $cards = '';
    $dialogs = '';
    foreach ($book as $address) {
        $cards .= element('li', ['data-address-id' => $address['id']], card($address, 'saved' === $message && $address['id'] === $savedId));
        $dialogs .= delete_dialog($address);
    }
    return $html . button(['label' => __('Add an address', 'mizzey-site'), 'url' => url('add'), 'variant' => 'secondary',
        'leading_icon' => 'plus', 'attrs' => ['data-address-nav' => true, 'data-navigation' => 'off']])
        . element('ul', ['class' => 'mizzey-addresses__list', 'role' => 'list'], $cards) . $dialogs;
}

function empty_book(): string
{
    return element('section', ['class' => 'mizzey-addresses__empty'], element('span', ['class' => 'mizzey-addresses__empty-icon', 'aria-hidden' => 'true'], icon('pin', ['size' => 40]))
        . element('h2', [], esc_html__('You have no saved addresses', 'mizzey-site'))
        . element('p', [], esc_html__('Add an address, and it’s offered at checkout next time.', 'mizzey-site'))
        . button(['label' => __('Add an address', 'mizzey-site'), 'url' => url('add'), 'attrs' => ['data-address-nav' => true, 'data-navigation' => 'off']]));
}

/** All customer input is escaped here, including records written before validation existed. */
function address_part(string $text): string
{
    $html = '';
    foreach (preg_split('/([0-9٠-٩]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
        $html .= preg_match('/^[0-9٠-٩]+$/u', $part) ? element('bdi', ['dir' => 'ltr'], esc_html($part)) : esc_html($part);
    }
    return $html;
}

function address_text(array $a): string
{
    $line = EgyptianAddress::line($a['place'] ?? '', $a['building'] ?? '', $a['floor'] ?? '', $a['apartment'] ?? '');
    $join = _x(', ', 'address parts', 'mizzey-site');
    $places = AddressForm::locations($a);
    $city = $places['city'][$a['city']] ?? $a['city'];
    $parts = [implode($join, array_filter([$a['address_1'], $line])), implode($join, array_filter([AddressForm::district($a), $city, AddressDirectory::stateName((string) $a['state'])]))];
    $html = element('strong', [], esc_html(trim($a['first_name'] . ' ' . $a['last_name'])));
    foreach ($parts as $part) { $html .= element('span', [], address_part($part)); }
    if ('' !== ($a['landmark'] ?? '')) {
        /* translators: %s: an address landmark. */
        $html .= element('span', ['class' => 'mizzey-addresses__landmark'], esc_html(sprintf(__('Landmark: %s', 'mizzey-site'), $a['landmark'])));
    }
    return $html . phone_text((string) $a['phone']);
}

/** The card's number as the +20 field groups it (+20 10 1699 9700), kept left to right in Arabic too. */
function phone_text(string $phone): string
{
    return element('bdi', ['dir' => 'ltr', 'class' => 'mizzey-addresses__phone'], esc_html(CheckoutAddress::grouped($phone)));
}

function card(array $a, bool $saved = false): string
{
    $tag = $a['default'] ? element('span', ['class' => 'mizzey-addresses__tag'], esc_html__('Default', 'mizzey-site')) : '';
    if ($saved) {
        $tag .= element('span', ['class' => 'mizzey-addresses__saved'], icon('check', ['size' => 16]) . esc_html__('Saved', 'mizzey-site'));
    }
    return element('article', ['class' => 'mizzey-addresses__card', 'data-address-saved' => $saved],
        element('div', ['class' => 'mizzey-addresses__card-head'], element('div', ['class' => 'mizzey-addresses__text'], address_text($a)) . element('span', ['class' => 'mizzey-addresses__tags'], $tag))
        . element('div', ['class' => 'mizzey-addresses__actions'],
            element('a', ['href' => esc_url(url('edit', $a['id'])), 'data-address-nav' => true, 'data-navigation' => 'off'], esc_html__('Edit', 'mizzey-site'))
            . element('a', ['href' => esc_url(url('delete', $a['id'])), 'data-address-delete' => $a['id'], 'data-navigation' => 'off',
                'aria-haspopup' => 'dialog', 'aria-controls' => 'mizzey-delete-' . $a['id']], esc_html__('Delete', 'mizzey-site'))));
}

function hidden_fields(string $action, string $id = ''): string
{
    return '<input' . attributes(['type' => 'hidden', 'name' => 'mizzey_address_action', 'value' => $action]) . '>'
        . '<input' . attributes(['type' => 'hidden', 'name' => 'address_id', 'value' => $id]) . '>'
        . '<input' . attributes(['type' => 'hidden', 'name' => '_wpnonce', 'value' => wp_create_nonce('wp_rest')]) . '>';
}

function confirmation(array $a): string
{
    $prefix = 'mizzey-delete-' . $a['id'];
    $body = element('div', ['class' => 'mizzey-addresses__delete-address', 'id' => $prefix . '-address'], address_text($a))
        . element('p', ['id' => $prefix . '-history'], esc_html__('Orders you’ve already placed keep the address they were sent to.', 'mizzey-site'));
    if ($a['default']) {
        $body .= element('p', ['data-default-warning' => true, 'id' => $prefix . '-default'], esc_html__('You won’t have a default address until you choose one.', 'mizzey-site'));
    }
    return element('form', ['method' => 'post', 'action' => esc_url(url()), 'data-address-form' => true, 'class' => 'mizzey-addresses__delete-form'],
        hidden_fields('delete', $a['id']) . $body . element('p', ['class' => 'mizzey-addresses__request-error', 'role' => 'alert', 'hidden' => true])
        . element('div', ['class' => 'mizzey-addresses__delete-actions'],
            button(['label' => __('Keep address', 'mizzey-site'), 'url' => url(), 'variant' => 'secondary', 'attrs' => ['data-address-keep' => true, 'data-navigation' => 'off']])
            . button(['label' => __('Delete address', 'mizzey-site'), 'type' => 'submit', 'attrs' => ['data-mizzey-busy' => __('Working', 'mizzey-site')]])));
}

function delete_dialog(array $a): string
{
    $id = 'mizzey-delete-' . $a['id'];
    return element('dialog', ['id' => $id, 'class' => implode(' ', ['mizzey-overlay', 'mizzey-overlay--sheet', 'mizzey-addresses__dialog']),
        'aria-labelledby' => $id . '-title', 'aria-describedby' => $id . '-address ' . $id . '-history' . ($a['default'] ? ' ' . $id . '-default' : '')], element('div', ['class' => 'mizzey-overlay__panel'],
            element('span', ['class' => 'mizzey-overlay__handle', 'aria-hidden' => 'true'])
            . element('div', ['class' => 'mizzey-overlay__header'], element('h2', ['id' => $id . '-title'], esc_html__('Delete this address?', 'mizzey-site'))
                . element('button', ['type' => 'button', 'class' => 'mizzey-button mizzey-button--icon', 'data-address-close' => true,
                    'aria-label' => __('Close', 'mizzey-site')], icon('close')))
            . element('div', ['class' => 'mizzey-overlay__body'], confirmation($a))));
}

/** Form fields share 050's labels and AddressBook's validation and lengths. */
function field_definitions(): array
{
    return ['first_name' => __('First name', 'mizzey-site'), 'last_name' => __('Last name', 'mizzey-site'),
        'phone' => __('Phone number', 'mizzey-site'), 'state' => __('Governorate', 'mizzey-site'),
        'city' => __('City or area', 'mizzey-site'), 'district' => __('District or neighbourhood', 'mizzey-site'),
        'place' => __('Type of place', 'mizzey-site'), 'address_1' => __('Street or compound', 'mizzey-site'),
        'building' => __('Building or villa number', 'mizzey-site'), 'floor' => __('Floor', 'mizzey-site'),
        'apartment' => __('Apartment or office number', 'mizzey-site'), 'landmark' => __('Landmark', 'mizzey-site')];
}

function address_form(array $state): string
{
    $values = $state['values'] ?? $state['address'];
    $errors = $state['errors'] ?? [];
    $fields = '';
    foreach (field_definitions() as $key => $label) {
        $fields .= form_field($key, $label, ['values' => $values, 'errors' => $errors]);
    }
    $checked = isset($values['use_default']) ? '1' === $values['use_default'] : (! empty($values['default']) || ('add' === $state['view'] && [] === AddressBook::all(get_current_user_id())));
    $check = element('label', ['class' => 'mizzey-addresses__default'], '<input' . attributes(['type' => 'checkbox', 'name' => 'use_default', 'value' => '1', 'checked' => $checked]) . '>'
        . element('span', [], esc_html__('Use as my default address', 'mizzey-site')))
        . element('p', ['class' => 'mizzey-addresses__hint'], esc_html__('The default address is selected first at checkout.', 'mizzey-site'));
    return element('form', ['class' => 'mizzey-addresses__form', 'method' => 'post', 'action' => esc_url(url()), 'novalidate' => true, 'data-address-form' => true],
        hidden_fields($state['view'], $state['id'])
        . element('p', ['class' => 'mizzey-addresses__intro'], esc_html__('All fields are required unless marked optional.', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-addresses__fields'], $fields) . element('div', [], $check)
        . element('p', ['class' => 'mizzey-addresses__request-error', 'role' => 'alert', 'hidden' => true])
        . element('div', ['class' => 'mizzey-addresses__form-actions'], button(['label' => __('Save address', 'mizzey-site'), 'type' => 'submit', 'attrs' => ['data-mizzey-busy' => __('Saving', 'mizzey-site')]])
            . button(['label' => __('Cancel', 'mizzey-site'), 'url' => url(), 'variant' => 'secondary', 'attrs' => ['data-address-nav' => true, 'data-navigation' => 'off']]))
        . element('noscript', [], element('button', ['type' => 'submit', 'name' => 'mizzey_address_refresh', 'value' => '1'], esc_html__('Update city and district choices', 'mizzey-site'))));
}

function form_field(string $key, string $label, array $state): string
{
    $value = (string) ($state['values'][$key] ?? '');
    $error = $state['errors'][$key] ?? '';
    $id = 'mizzey-address-' . $key;
    $optional = 'landmark' === $key || ('villa' === ($state['values']['place'] ?? '') && in_array($key, ['floor', 'apartment'], true));
    $attrs = ['id' => $id, 'name' => $key, 'class' => 'mizzey-field__control', 'required' => ! $optional,
        'aria-invalid' => '' !== $error ? 'true' : null,
        'aria-describedby' => $id . '-message', 'autofocus' => $key === array_key_first(array_intersect_key(field_definitions(), $state['errors']))];
    $options = match ($key) {
        'state' => ['' => __('Choose a governorate', 'mizzey-site')] + AddressDirectory::stateNames(),
        'place' => ['' => __('Choose a type of place', 'mizzey-site'), 'apartment' => __('Apartment', 'mizzey-site'), 'villa' => __('Villa or house', 'mizzey-site'), 'office' => __('Office', 'mizzey-site')],
        default => [],
    };
    if (in_array($key, ['city', 'district'], true)) {
        $choices = AddressForm::locations($state['values']);
        $parent = 'city' === $key ? 'state' : 'city';
        $freeDistrict = 'district' === $key && [] === $choices['city'] && '' !== ($state['values']['state'] ?? '');
        // "My area is not listed": the district is typed, and the address is kept with a flag staff can see.
        $typedDistrict = 'district' === $key && AddressDirectory::UNLISTED === $value;
        if ($typedDistrict) {
            $value = '';
            $attrs['placeholder'] = __('Type your district or area', 'mizzey-site');
            $attrs['data-picker-typed'] = true;
            $attrs['class'] .= ' mizzey-picker__control';
            $attrs['disabled'] = '' === ($state['values']['city'] ?? '');
        } elseif ($freeDistrict) {
            $attrs['disabled'] = '' === ($state['values']['city'] ?? '');
        } elseif ([] !== $choices['city'] || '' === ($state['values'][$parent] ?? '')) {
            $placeholder = 'city' === $key ? __('Choose a city', 'mizzey-site') : __('Choose a district', 'mizzey-site');
            $options = ['' => $placeholder] + $choices[$key];
            // Old free-text addresses remain editable without losing their original parts.
            if ('' !== $value && ! isset($options[$value])) { $options[$value] = $value; }
            if ('district' === $key && '' !== ($state['values']['city'] ?? '')) { $options[AddressDirectory::UNLISTED] = __('My area is not listed', 'mizzey-site'); }
            $attrs['disabled'] = '' === ($state['values'][$parent] ?? '');
        }
    }
    $phone = 'phone' === $key;
    if ($phone) {
        // The +20 field (the owner's ruling of 14 December 2026, C1-Components), as at the checkout and on Complete your
        // profile: its own box before the national number, grouped 2-4-4 as typed (phone.js). No maxlength, which would
        // cut a pasted +20 number before phone.js corrects it; the server still cuts the part to its length.
        $attrs += ['inputmode' => 'numeric', 'placeholder' => '10 1234 5678', 'data-mizzey-phone' => true];
        $value = CustomerKey::national($value);
    }
    $control = '<input' . attributes($attrs + ['maxlength' => $phone ? null : AddressBook::LENGTHS[$key], 'type' => $phone ? 'tel' : 'text', 'value' => $value,
        'dir' => in_array($key, ['phone', 'building', 'floor', 'apartment'], true) ? 'ltr' : null,
        'autocomplete' => match ($key) { 'first_name' => 'given-name', 'last_name' => 'family-name', 'phone' => 'tel-national', default => null }]) . '>'
        . ($phone ? element('span', ['class' => 'mizzey-profile-step__prefix', 'dir' => 'ltr'], '+20') : '');
    // The governorate, the city and the district are address-picker.js's picker, as at checkout (owner ruling, 14
    // December 2026); the select stays the field, and the form without script.
    $picker = [] !== $options && in_array($key, ['state', 'city', 'district'], true);
    if ([] !== $options) {
        $names = $picker ? AddressDirectory::names($state['values'])[$key] : [];
        $items = '';
        foreach ($options as $option => $text) {
            $items .= element('option', ['value' => $option, 'selected' => $value === (string) $option, 'data-search' => $names[(string) $option] ?? null], esc_html($text));
        }
        $control = element('select', $attrs + ['data-picker' => $picker ? '' : null], $items)
            . element('span', ['class' => $picker ? 'mizzey-picker__chevron' : 'mizzey-addresses__chevron', 'aria-hidden' => 'true'], icon('down'))
            . ($picker ? address_picker_popup($id, $key, $label) : '');
    } elseif ($typedDistrict ?? false) {
        $control .= element('button', ['type' => 'button', 'class' => 'mizzey-picker__back', 'data-address-listed' => '', 'aria-haspopup' => 'dialog'], esc_html__('Choose from the list', 'mizzey-site'));
    }
    $helper = match ($key) {
        'phone' => __('For the courier, on the day of delivery.', 'mizzey-site'),
        'landmark' => __('A nearby place that helps the courier find you.', 'mizzey-site'),
        'city' => empty($state['values']['state']) ? __('Choose a governorate first.', 'mizzey-site') : '',
        'district' => empty($state['values']['city']) ? __('Choose a city first.', 'mizzey-site') : ($typedDistrict ?? false ? __('Not on our list: the courier reads it as you type it.', 'mizzey-site') : ''),
        default => '',
    };
    return element('div', ['class' => implode(' ', array_filter(['mizzey-field', 'mizzey-addresses__field', $phone ? 'mizzey-profile-step__phone' : null, $picker || ($typedDistrict ?? false) ? 'mizzey-picker' : null, '' === $error ? null : 'is-error', '' === $error ? null : 'mizzey-field--status'])), 'data-field' => $key],
        element('label', ['class' => 'mizzey-field__label', 'for' => $id], esc_html($label)
            . ($optional ? element('span', ['class' => 'mizzey-addresses__optional'], esc_html__('Optional', 'mizzey-site')) : ''))
        . element('span', ['class' => 'mizzey-field__box'], $control . element('span', ['class' => 'mizzey-field__line', 'aria-hidden' => 'true']) . ('' === $error ? '' : element('span', ['class' => 'mizzey-field__status', 'aria-hidden' => 'true'], icon('alert'))))
        . element('span', ['id' => $id . '-message', 'class' => '' === $error ? 'mizzey-field__helper' : 'mizzey-field__message',
            'data-parent-hint' => 'district' === $key ? __('Choose a city first.', 'mizzey-site') : null,
            // The helper comes back once the field is put right (account-addresses.js).
            'data-helper' => '' === $error || '' === $helper ? null : $helper,
            'role' => '' === $error ? null : 'alert'], ('' === $error ? '' : icon('alert', ['size' => 16])) . esc_html('' === $error ? $helper : $error)));
}

/** The picker's sheet above a phone's keyboard, which address-picker.js imports when it opens: registered, not loaded. */
function sheet_module(): string
{
    $file = 'assets/js/address-sheet.js';
    wp_register_script_module('mizzey-theme/address-sheet', get_theme_file_uri($file), [], (string) filemtime(get_theme_file_path($file)));
    return 'mizzey-theme/address-sheet';
}
// Named in every page's import map for a signed-in shopper, as the account's other modules are (section_modules()):
// a section whose map names one the page before lacks would load in full (specs/071 FR-025).
add_filter('mizzey_navigation_modules', static fn(array $ids): array => is_user_logged_in() ? [...$ids, sheet_module()] : $ids);

function assets(): void
{
    if (! is_account_page() || ! on_addresses() || ! is_user_logged_in()) { return; }
    $css = 'assets/css/account-addresses.css';
    $js = 'assets/js/account-addresses.js';
    // The governorate, city and district picker, shared with the checkout's Address step.
    wp_enqueue_style('mizzey-address-picker', get_theme_file_uri('assets/css/address-picker.css'), ['mizzey-account-hub'], (string) filemtime(get_theme_file_path('assets/css/address-picker.css')));
    wp_enqueue_script('mizzey-address-picker', get_theme_file_uri('assets/js/address-picker.js'), [], (string) filemtime(get_theme_file_path('assets/js/address-picker.js')), ['strategy' => 'defer', 'in_footer' => true]);
    wp_enqueue_style('mizzey-account-addresses', get_theme_file_uri($css), ['mizzey-address-picker'], (string) filemtime(get_theme_file_path($css)));
    wp_enqueue_script('mizzey-account-addresses', get_theme_file_uri($js), [], (string) filemtime(get_theme_file_path($js)), ['strategy' => 'defer', 'in_footer' => true]);
    // The +20 phone field's shared script, as at the checkout (the form is fetched in place, so it loads with the list).
    wp_enqueue_script_module('mizzey-theme/phone', get_theme_file_uri('assets/js/phone.js'), [], (string) filemtime(get_theme_file_path('assets/js/phone.js')));
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
// WPML serves the English endpoint slug under /ar/ too, which is_wc_endpoint_url() does not match: ask the query.
function on_addresses(): bool
{
    return function_exists('WC') && WC()->query && 'edit-address' === WC()->query->get_current_endpoint();
}
add_filter('mizzey_account_inner_title', static fn (string $title): string => on_addresses() ? title() : $title);
add_filter('document_title_parts', static function (array $parts): array {
    if (is_account_page() && on_addresses()) { $parts['title'] = title(); }
    return $parts;
});

// Both normal and fetched requests use this presentation; no theme request handler.
add_filter('mizzey_address_response', static fn (array $answer): array => $answer + ['html' => screen(), 'title' => title(), 'document_title' => wp_get_document_title()]);
