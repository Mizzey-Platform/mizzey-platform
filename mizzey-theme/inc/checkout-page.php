<?php
/**
 * The checkout page (specs/074 slice 1; C1-Checkout-Desktop and C1-Checkout-Phone, ck-address): the secure header,
 * the four steps, Continue as guest or Sign in, and the Address step (the contact, one address or a saved one). The
 * steps after Address stay WooCommerce's checkout block as it works today; it shows once the address is accepted,
 * its own contact and address sections hidden because the Address step has written them (CheckoutAddress).
 *
 * @package MizzeyTheme
 */

declare(strict_types=1);

namespace MizzeySite\Theme\Checkout;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\EgyptianAddress;

use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Components\steps;
use function MizzeySite\Theme\Icons\icon;

if (! defined('ABSPATH')) {
    exit;
}

const BLOCK = 'mizzey/checkout';

add_action('init', __NAMESPACE__ . '\\register');
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

function register(): void
{
    register_block_type(BLOCK, [
        'api_version'     => 3,
        'title'           => __('Checkout', 'mizzey-site'),
        'category'        => 'theme',
        'icon'            => 'cart',
        'description'     => __('The checkout: the secure header, the steps and the address.', 'mizzey-site'),
        'supports'        => ['html' => false, 'inserter' => false, 'multiple' => false, 'reusable' => false, 'className' => false, 'customClassName' => false],
        'render_callback' => __NAMESPACE__ . '\\render',
    ]);
}

/** The page's own steps; the order received and order pay pages stay WooCommerce's. */
function ours(): bool
{
    return function_exists('is_checkout') && is_checkout() && ! is_wc_endpoint_url('order-received') && ! is_wc_endpoint_url('order-pay');
}

function assets(): void
{
    if (! ours()) {
        return;
    }
    $script = 'assets/js/checkout-page.js';
    // The governorate, city and district picker, shared with My Account's address form (owner ruling, 14 December 2026).
    wp_enqueue_script('mizzey-address-picker', get_theme_file_uri('assets/js/address-picker.js'), [], (string) filemtime(get_theme_file_path('assets/js/address-picker.js')), ['strategy' => 'defer', 'in_footer' => true]);
    wp_enqueue_style('mizzey-address-picker', get_theme_file_uri('assets/css/address-picker.css'), ['mizzey-header'], (string) filemtime(get_theme_file_path('assets/css/address-picker.css')));
    wp_enqueue_script_module('mizzey-theme/checkout-page', get_theme_file_uri($script), [], (string) filemtime(get_theme_file_path($script)));
    $file = get_theme_file_path('assets/css/checkout-page.css');
    wp_enqueue_style('mizzey-checkout-page', get_theme_file_uri('assets/css/checkout-page.css'), ['mizzey-address-picker'], is_file($file) ? (string) filemtime($file) : null);
}

function render(): string
{
    $woo = do_blocks((string) get_post_field('post_content', (int) wc_get_page_id('checkout')));
    if (! ours() || (function_exists('WC') && WC()->cart && WC()->cart->is_empty())) {
        return $woo;
    }
    // A no-script post that failed comes back with what was typed; a plain visit starts from the checkout's customer.
    $posted = 'POST' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($_POST['_mizzey_checkout']) ? (array) wp_unslash($_POST) : []; // phpcs:ignore WordPress.Security.NonceVerification -- CheckoutAddress verified it.
    $page = CheckoutAddress::page($posted);
    $open = 'shipping' !== CheckoutAddress::step() || 'shipping' !== sanitize_key((string) ($_GET['step'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification
    $labels = [__('Address', 'mizzey-site'), __('Shipping', 'mizzey-site'), __('Payment', 'mizzey-site'), __('Review', 'mizzey-site')];

    // Both states of the steps line are drawn; the in-place Continue and Change show the one the reload would.
    $body = element('div', ['class' => 'mizzey-checkout__steps', 'data-checkout-steps' => 'address', 'hidden' => ! $open], steps($labels, 1))
        . element('div', ['class' => 'mizzey-checkout__steps', 'data-checkout-steps' => 'shipping', 'hidden' => $open], steps($labels, 2))
        . element('h1', ['class' => 'mizzey-checkout__title'], esc_html_x('Checkout', 'checkout page title', 'mizzey-site'))
        . ($page['guest'] ? who() : contact($page))
        . address($page, $open)
        . element('div', ['class' => 'mizzey-checkout__rest', 'hidden' => $open], $woo);
    foreach (array_slice($labels, 1) as $i => $label) {
        $body .= element('section', ['class' => 'mizzey-checkout__closed', 'hidden' => ! $open, 'data-checkout-closed' => ''], element('span', ['class' => 'mizzey-checkout__number', 'aria-hidden' => 'true'], (string) ($i + 2)) . element('h2', ['class' => 'mizzey-checkout__closed-title'], esc_html($label)));
    }

    $messages = ['villa' => CheckoutAddress::message('building', EgyptianAddress::VILLA), 'office' => CheckoutAddress::message('apartment', EgyptianAddress::OFFICE), 'officeLabel' => CheckoutAddress::label('apartment', EgyptianAddress::OFFICE), 'apartmentLabel' => CheckoutAddress::label('apartment'), 'address_id' => __('Choose a delivery address.', 'mizzey-site'), 'cityHint' => __('Choose a governorate first.', 'mizzey-site')];
    foreach (CheckoutAddress::FIELDS as $part) {
        $messages[$part] = CheckoutAddress::message($part);
    }

    // The form column is drawn at the page's start; the order summary beside it comes with slice 2.
    return element('div', ['class' => 'mizzey-checkout', 'data-checkout' => '', 'data-messages' => wp_json_encode($messages), 'data-cart' => esc_url(rest_url('wc/store/v1/cart'))], head() . element('div', ['class' => 'mizzey-checkout__page'], element('div', ['class' => 'mizzey-checkout__main'], $body)));
}

/** The secure header: the logo, Secure checkout, the other language and Help, across the page as drawn. */
function head(): string
{
    $logo = \MizzeySite\Theme\Header\logo(0);
    $image = $logo['id'] > 0 ? wp_get_attachment_image($logo['id'], 'medium', false, ['class' => 'mizzey-checkout__logo-image', 'alt' => $logo['alt'], 'loading' => 'eager']) : element('span', ['class' => 'mizzey-checkout__logo-text'], esc_html($logo['alt']));
    $language = \MizzeySite\Theme\Header\language();
    $help = help_url();
    $end = element('span', ['class' => 'mizzey-checkout__secure'], icon('lock', ['size' => 20]) . element('span', [], esc_html__('Secure checkout', 'mizzey-site')))
        . ($language ? element('a', ['class' => 'mizzey-checkout__link', 'href' => esc_url($language['url']), 'lang' => $language['code'], 'hreflang' => $language['code']], esc_html($language['name'])) : '')
        . ('' !== $help ? element('a', ['class' => 'mizzey-checkout__link' . ' mizzey-checkout__help', 'href' => esc_url($help)], icon('help', ['size' => 24]) . element('span', ['class' => 'mizzey-checkout__help-text'], esc_html__('Help', 'mizzey-site'))) : '');

    return element('header', ['class' => 'mizzey-checkout__head'], element('div', ['class' => 'mizzey-checkout__head-inner'], element('a', ['class' => 'mizzey-checkout__logo', 'href' => esc_url(home_url('/')), 'rel' => 'home'], $image) . element('div', ['class' => 'mizzey-checkout__head-end'], $end)));
}

/** Help leads where the main header's Help leads: the site header block's own setting, in this language. */
function help_url(): string
{
    $part = get_block_template(get_stylesheet() . '//header', 'wp_template_part');
    $find = static function (array $blocks) use (&$find): ?array {
        foreach ($blocks as $block) {
            if ('mizzey/site-header' === ($block['blockName'] ?? '')) {
                return (array) $block['attrs'];
            }
            $inner = $find((array) ($block['innerBlocks'] ?? []));
            if (null !== $inner) {
                return $inner;
            }
        }
        return null;
    };
    $attributes = $part ? (array) $find(parse_blocks((string) $part->content)) : [];
    $ar = trim((string) ($attributes['helpUrlAr'] ?? ''));

    return \MizzeySite\Theme\Header\help('ar' === \MizzeySite\Theme\Footer\language() && '' !== $ar ? $ar : (string) ($attributes['helpUrl'] ?? ''));
}

/** Continue as guest, chosen, beside Sign in. */
function who(): string
{
    $sign_in = add_query_arg('redirect_to', rawurlencode(wc_get_checkout_url()), wc_get_page_permalink('myaccount'));
    $dot = element('span', ['class' => 'mizzey-checkout__pill-dot', 'aria-hidden' => 'true']);

    return element('div', ['class' => 'mizzey-checkout__who'],
        element('div', ['class' => 'mizzey-checkout__pills'],
            element('span', ['class' => 'mizzey-checkout__pill' . ' is-selected', 'aria-current' => 'true'], $dot . esc_html__('Continue as guest', 'mizzey-site'))
            . element('a', ['class' => 'mizzey-checkout__pill', 'href' => esc_url($sign_in)], $dot . esc_html__('Sign in', 'mizzey-site')))
        . element('p', ['class' => 'mizzey-checkout__note'], esc_html__('No account needed. You can create one after your order.', 'mizzey-site')));
}

/** Signed in: who the order is for, above the Address card; the email reads left to right on its own. @param array<string,mixed> $page */
function contact(array $page): string
{
    return element('div', ['class' => 'mizzey-checkout__contact'],
        element('span', ['class' => 'mizzey-checkout__contact-title'], esc_html__('Contact', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-checkout__contact-name'], esc_html($page['name']))
        . element('p', ['class' => 'mizzey-checkout__contact-email'], element('span', ['dir' => 'ltr'], esc_html($page['email']))));
}

/** A field's error sentence, as the field component draws it: a 20 alert, then the words. */
function said(string $error): string
{
    return '' === $error ? '' : element('span', ['class' => 'mizzey-field__message-icon', 'aria-hidden' => 'true'], icon('alert', ['size' => 20])) . element('span', ['class' => 'mizzey-field__message-text'], esc_html($error));
}

/** @param array<string,mixed> $page */
function address(array $page, bool $open): string
{
    $head = element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => 'mizzey-checkout__number' . ' is-current', 'aria-hidden' => 'true'], '1') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-checkout-address'], esc_html__('Address', 'mizzey-site')));
    $alert = element('div', ['class' => 'mizzey-checkout__alert', 'role' => 'alert', 'tabindex' => '-1', 'hidden' => '' === $page['summary'] && '' === $page['notice'], 'data-checkout-alert' => ''], icon('alert', ['size' => 20]) . element('span', ['data-checkout-alert-text' => ''], esc_html($page['summary'] ?: $page['notice'])));
    // The done step, as drawn: a tick, the address on one line and Change; Change opens the step again.
    $done = element('div', ['class' => 'mizzey-checkout__done', 'data-checkout-done' => '', 'hidden' => $open],
        element('span', ['class' => 'mizzey-checkout__number' . ' is-done', 'aria-hidden' => 'true'], icon('check', ['size' => 16]))
        . element('div', ['class' => 'mizzey-checkout__done-text'],
            element('h2', ['class' => 'mizzey-checkout__done-title'], esc_html__('Address', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-checkout__done-line', 'data-checkout-done-line' => ''], esc_html((string) $page['line'])))
        . element('a', ['class' => 'mizzey-checkout__change', 'href' => esc_url(CheckoutAddress::addressUrl()), 'data-checkout-change' => ''], esc_html__('Change', 'mizzey-site')));
    $choices = '';
    $form_open = true;
    if (! $page['guest']) {
        foreach ($page['book'] as $entry) {
            $choices .= saved($entry, $page['selected'] === $entry['id']);
        }
        $form_open = [] === $page['book'] || 'new' === $page['selected'];
        $choice_error = (string) ($page['errors']['address_id'] ?? '');
        $choices .= element('label', ['class' => 'mizzey-checkout__saved' . ' is-new' . ($form_open ? ' is-selected' : '')], sprintf('<input class="mizzey-radio__dot" type="radio" name="address_id" value="new"%s>', $form_open ? ' checked' : '') . element('span', ['class' => 'mizzey-checkout__saved-name'], icon('plus', ['size' => 24]) . esc_html__('Add a new address', 'mizzey-site')));
    }
    $form = element('div', ['class' => 'mizzey-checkout__fields', 'data-checkout-fields' => '', 'hidden' => ! $form_open], fields($page));
    $button = button(['label' => __('Continue to shipping', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'attrs' => ['data-checkout-continue' => '']]);
    $hidden = sprintf('<input type="hidden" name="_mizzey_checkout" value="%s">', esc_attr(wp_create_nonce(CheckoutAddress::NONCE)));
    // The two alerts a sentence set in the page takes: 24 inside the box, 20 before the words.
    $hidden .= element('template', ['data-checkout-icons' => ''], element('span', ['class' => 'mizzey-field__status', 'aria-hidden' => 'true'], icon('alert')) . element('span', ['class' => 'mizzey-field__message-icon', 'aria-hidden' => 'true'], icon('alert', ['size' => 20])));

    $book = '';
    if ('' !== $choices) {
        // A signed-in shopper with saved addresses chooses one; the message belongs to the choice itself.
        $book = element('div', ['class' => 'mizzey-checkout__book' . ('' !== $choice_error ? ' is-error' : ''), 'id' => 'mizzey-checkout-address-id', 'role' => 'radiogroup', 'aria-label' => __('Saved addresses', 'mizzey-site'), 'aria-invalid' => '' !== $choice_error ? 'true' : null, 'aria-describedby' => 'mizzey-checkout-address-id-message'],
            $choices . element('span', ['class' => 'mizzey-field__message', 'id' => 'mizzey-checkout-address-id-message'], said($choice_error)));
    }

    return element('section', ['class' => 'mizzey-checkout__section' . ($open ? '' : ' is-done'), 'aria-labelledby' => 'mizzey-checkout-address', 'data-checkout-address' => ''],
        element('div', ['class' => 'mizzey-checkout__open', 'data-checkout-open' => '', 'hidden' => ! $open],
            $head . element('form', ['class' => 'mizzey-checkout__form', 'method' => 'post', 'action' => esc_url(wc_get_checkout_url()), 'novalidate' => true, 'data-checkout-form' => ''],
                $alert . $book . $form . $hidden . $button))
        . $done);
}

/** A saved address: its radio, its lines and Edit. @param array<string,mixed> $entry */
function saved(array $entry, bool $checked): string
{
    $ltr = static fn (string $text): string => element('bdi', ['dir' => 'ltr'], esc_html($text));
    $phone = CheckoutAddress::grouped((string) $entry['phone']);
    $lines = element('span', [], esc_html(CheckoutAddress::street($entry)))
        . element('span', [], esc_html(CheckoutAddress::area($entry)))
        . ('' !== (string) $entry['landmark'] ? element('span', [], esc_html(sprintf(/* translators: %s: the nearest landmark. */ __('Landmark: %s', 'mizzey-site'), (string) $entry['landmark']))) : '')
        . element('span', [], $ltr($phone));
    $tag = ! empty($entry['default']) ? element('span', ['class' => 'mizzey-checkout__tag'], esc_html__('Default', 'mizzey-site')) : '';
    $edit = element('a', ['class' => 'mizzey-checkout__edit', 'href' => esc_url(CheckoutAddress::editUrl((string) $entry['id']))], esc_html__('Edit', 'mizzey-site'));

    return element('div', ['class' => 'mizzey-checkout__saved' . ($checked ? ' is-selected' : '')],
        element('label', ['class' => 'mizzey-checkout__saved-choice'], sprintf('<input class="mizzey-radio__dot" type="radio" name="address_id" value="%s"%s>', esc_attr((string) $entry['id']), $checked ? ' checked' : '')
            . element('span', ['class' => 'mizzey-checkout__saved-name'], esc_html(trim($entry['first_name'] . ' ' . $entry['last_name'])) . $tag)
            . element('span', ['class' => 'mizzey-checkout__saved-lines'], $lines))
        . $edit);
}

/** The form, in the drawn order. @param array<string,mixed> $page */
function fields(array $page): string
{
    $v = $page['values'];
    $e = $page['errors'];
    // An empty form has no kind of place chosen (C1 ck-address, empty form); it is asked like any other part.
    $place = in_array($v['place'], [EgyptianAddress::APARTMENTS, EgyptianAddress::VILLA, EgyptianAddress::OFFICE], true) ? (string) $v['place'] : '';
    $place_error = (string) ($e['place'] ?? '');
    $places = CheckoutAddress::choices((string) $v['state'], (string) $v['city']);
    $names = AddressDirectory::names(['state' => (string) $v['state'], 'city' => (string) $v['city']]);
    $text = static fn (string $part, array $more = []): string => field($more + [
        'id' => 'mizzey-checkout-' . str_replace('_', '-', $part), 'name' => $part, 'label' => CheckoutAddress::label($part, $place),
        'value' => (string) $v[$part], 'error' => (string) ($e[$part] ?? ''),
    ]);
    $states = ['' => __('Choose a governorate', 'mizzey-site')] + (array) WC()->countries->get_states('EG');
    $out = $text('full_name', ['autocomplete' => 'name', 'required' => true])
        . element('div', ['class' => 'mizzey-checkout__pair'],
            choose('state', CheckoutAddress::label('state'), $states, (string) $v['state'], (string) ($e['state'] ?? ''), '', $names['state'])
            . choose('city', CheckoutAddress::label('city'), ['' => __('Choose a city', 'mizzey-site')] + $places['city'], (string) $v['city'], (string) ($e['city'] ?? ''), '' === $v['state'] ? __('Choose a governorate first.', 'mizzey-site') : '', $names['city']))
        . district($places['district'], $v, (string) ($e['district'] ?? ''), $names['district'])
        . element('noscript', [], element('button', ['type' => 'submit', 'name' => 'mizzey_checkout_refresh', 'value' => '1', 'class' => 'mizzey-checkout__refresh'], esc_html__('Update city and district choices', 'mizzey-site')));
    $chips = '';
    foreach ([EgyptianAddress::APARTMENTS => __('Apartment', 'mizzey-site'), EgyptianAddress::VILLA => __('Villa or house', 'mizzey-site'), EgyptianAddress::OFFICE => __('Office', 'mizzey-site')] as $value => $label) {
        $chips .= element('label', ['class' => 'mizzey-checkout__chip'], sprintf('<input type="radio" name="place" value="%s"%s>', esc_attr($value), $place === $value ? ' checked' : '') . element('span', [], esc_html($label)));
    }
    // Villa or house replaces the number group only (specs/074): the street stays for every kind of place.
    $out .= element('fieldset', ['class' => 'mizzey-checkout__place' . ('' !== $place_error ? ' is-error' : ''), 'id' => 'mizzey-checkout-place', 'role' => 'radiogroup', 'aria-invalid' => '' !== $place_error ? 'true' : null, 'aria-describedby' => 'mizzey-checkout-place-message'],
            element('legend', ['class' => 'mizzey-field__label'], esc_html(CheckoutAddress::label('place'))) . element('div', ['class' => 'mizzey-checkout__chips'], $chips)
            . element('span', ['class' => 'mizzey-field__message', 'id' => 'mizzey-checkout-place-message'], said($place_error)))
        . $text('address_1', ['helper' => __('If there is no street name, write the compound name', 'mizzey-site'), 'autocomplete' => 'address-line1'])
        . element('div', ['class' => 'mizzey-checkout__three', 'data-checkout-flat' => '', 'hidden' => EgyptianAddress::VILLA === $place],
            $text('building', ['dir' => 'ltr', 'inputmode' => 'numeric', 'autocomplete' => 'address-line2', 'label' => CheckoutAddress::label('building'), 'error' => EgyptianAddress::VILLA === $place ? '' : (string) ($e['building'] ?? '')])
            . $text('floor', ['dir' => 'ltr'])
            . $text('apartment', ['dir' => 'ltr', 'label' => CheckoutAddress::label('apartment', $place)]))
        . element('div', ['class' => 'mizzey-checkout__villa', 'data-checkout-villa' => '', 'hidden' => EgyptianAddress::VILLA !== $place],
            field(['id' => 'mizzey-checkout-villa', 'name' => 'villa', 'label' => __('Villa or house number', 'mizzey-site'), 'value' => (string) $v['building'], 'dir' => 'ltr', 'autocomplete' => 'address-line2', 'error' => EgyptianAddress::VILLA === $place ? (string) ($e['building'] ?? '') : '']))
        . element('div', ['class' => 'mizzey-checkout__pair'],
            optional($text('landmark', ['placeholder' => __('A shop, a mosque, a school', 'mizzey-site')]))
            . $text('phone', ['type' => 'tel', 'inputmode' => 'tel', 'autocomplete' => 'tel-national', 'modifier' => 'mizzey-checkout__phone', 'helper' => __('Required. The courier calls this number.', 'mizzey-site'), 'inside' => element('span', ['class' => 'mizzey-checkout__prefix', 'dir' => 'ltr'], '+20')]));
    if ($page['guest']) {
        $out .= $text('email', ['type' => 'email', 'autocomplete' => 'email', 'helper' => __('We send your order confirmation here. Signed-in shoppers use their account email.', 'mizzey-site')]);
    }

    return $out;
}

/** "(optional)" after a field's label, in its own quieter type as drawn. */
function optional(string $field): string
{
    return (string) preg_replace('~</label>~', ' ' . element('span', ['class' => 'mizzey-checkout__optional'], esc_html__('(optional)', 'mizzey-site')) . '</label>', $field, 1);
}

/**
 * A native select in the field's frame, which address-picker.js draws as the district's picker (owner ruling, 14
 * December 2026) and which stays as it is without script; the hint says what to choose first while it waits.
 *
 * @param array<string,string> $options
 * @param array<string,string> $search both names of each choice, for the picker's search
 */
function choose(string $part, string $label, array $options, string $selected, string $error, string $hint, array $search = []): string
{
    $id = 'mizzey-checkout-' . $part;
    $list = '';
    foreach ($options as $value => $name) {
        $list .= element('option', ['value' => (string) $value, 'selected' => (string) $value === $selected, 'data-search' => $search[(string) $value] ?? null], esc_html($name));
    }
    $message = '' !== $error ? $error : $hint;

    return element('div', ['class' => 'mizzey-field mizzey-picker' . ' mizzey-checkout__select' . ('' !== $error ? ' is-error' : '')],
        element('label', ['class' => 'mizzey-field__label', 'for' => $id], esc_html($label))
        . element('span', ['class' => 'mizzey-field__box'], element('select', ['class' => 'mizzey-field__control', 'id' => $id, 'name' => $part, 'autocomplete' => 'address-level' . ('state' === $part ? '1' : '2'), 'disabled' => count($options) < 2, 'aria-invalid' => '' !== $error ? 'true' : null, 'aria-describedby' => $id . '-message', 'data-picker' => ''], $list)
            . element('span', ['class' => 'mizzey-picker__search', 'aria-hidden' => 'true'], icon('search'))
            . element('span', ['class' => 'mizzey-picker__chevron', 'aria-hidden' => 'true'], icon('down')))
        . element('span', ['class' => '' !== $error ? 'mizzey-field__message' : 'mizzey-field__helper', 'id' => $id . '-message', 'data-hint' => '' === $error ? $hint : null], '' !== $error ? said($error) : esc_html($message)));
}

/**
 * The district: a search over the city's districts and compounds, in the combobox pattern (a text box, its listbox,
 * the arrow keys). Without script the name is typed and the server takes it when it matches a choice.
 *
 * @param array<string,string> $districts
 * @param array<string,mixed>  $v
 * @param array<string,string> $search both names of each district, for the picker's search
 */
function district(array $districts, array $v, string $error, array $search = []): string
{
    $id = 'mizzey-checkout-district';
    $options = '';
    $index = 0;
    $unlisted = '1' === (string) ($v['district_unlisted'] ?? '') && [] !== $districts;
    foreach ($districts as $value => $name) {
        // The saved district is the chosen one, as the governorate and the city are, so the list opens whole on it.
        $chosen = ! $unlisted && (string) $value === (string) ($v['district'] ?? '');
        $options .= element('li', ['class' => 'mizzey-picker__option' . ($chosen ? ' is-chosen' : ''), 'role' => 'option', 'id' => $id . '-option-' . $index++, 'aria-selected' => 'false', 'data-value' => (string) $value, 'data-search' => $search[(string) $value] ?? null], esc_html($name));
    }
    // "My area is not listed", last, as in the account's address form: the district is then typed, and kept as typed.
    $notListed = __('My area is not listed', 'mizzey-site');
    $typing = __('Type your district or neighbourhood.', 'mizzey-site');
    if ([] !== $districts) {
        $options .= element('li', ['class' => implode(' ', ['mizzey-picker__option', 'mizzey-picker__option--unlisted']), 'role' => 'option', 'id' => $id . '-option-unlisted', 'aria-selected' => 'false', 'data-value' => AddressDirectory::UNLISTED, 'data-unlisted' => ''], esc_html($notListed));
    }
    $shown = (string) ($districts[(string) $v['district']] ?? $v['district']);
    $waiting = [] === $districts;
    $hint = $waiting ? __('Choose a city first.', 'mizzey-site') : ($unlisted ? $typing : '');
    $control = sprintf('<input%s>', \MizzeySite\Theme\Components\attributes([
        'type' => 'text', 'class' => 'mizzey-field__control', 'id' => $id, 'name' => 'district', 'value' => $shown,
        'placeholder' => __('Choose a district', 'mizzey-site'), 'autocomplete' => 'address-level3', 'disabled' => $waiting,
        'role' => 'combobox', 'aria-autocomplete' => 'list', 'aria-expanded' => 'false', 'aria-controls' => $id . '-list',
        'aria-invalid' => '' === $error ? null : 'true', 'aria-describedby' => $id . '-message', 'data-picker' => '',
    ]));
    $popup = element('div', ['class' => 'mizzey-picker__popup', 'hidden' => true],
        element('ul', ['class' => 'mizzey-picker__options', 'id' => $id . '-list', 'role' => 'listbox', 'aria-label' => CheckoutAddress::label('district')], $options)
        . element('p', ['class' => 'mizzey-picker__hint'], esc_html__('The list follows the governorate you chose. Compounds are in it.', 'mizzey-site')));

    return element('div', ['class' => 'mizzey-field mizzey-picker' . ' mizzey-checkout__district' . ('' !== $error ? ' is-error' : ''), 'data-checkout-district' => ''],
        element('label', ['class' => 'mizzey-field__label', 'for' => $id], esc_html(CheckoutAddress::label('district')))
        . element('span', ['class' => 'mizzey-field__box'],
            element('span', ['class' => 'mizzey-picker__search', 'aria-hidden' => 'true'], icon('search'))
            . $control
            . element('span', ['class' => 'mizzey-picker__chevron', 'aria-hidden' => 'true'], icon('down'))
            . element('span', ['class' => 'mizzey-field__line', 'aria-hidden' => 'true'])
            . $popup)
        // The script's copy of "not listed" waits disabled (checkout-page.js turns it on), so without script only the
        // box below sends it and unticking the box clears it.
        . sprintf('<input%s>', \MizzeySite\Theme\Components\attributes(['type' => 'hidden', 'name' => 'district_unlisted', 'value' => $unlisted ? '1' : '', 'disabled' => true, 'data-checkout-unlisted' => '']))
        . element('span', ['class' => '' !== $error ? 'mizzey-field__message' : 'mizzey-field__helper', 'id' => $id . '-message', 'data-hint' => '' === $error ? $hint : null, 'data-parent-hint' => __('Choose a city first.', 'mizzey-site'), 'data-unlisted-hint' => $typing, 'data-unlisted-label' => $notListed], '' !== $error ? said($error) : esc_html($hint))
        . ([] === $districts ? '' : element('noscript', [], element('label', ['class' => 'mizzey-checkout__unlisted'],
            sprintf('<input%s>', \MizzeySite\Theme\Components\attributes(['type' => 'checkbox', 'name' => 'district_unlisted', 'value' => '1', 'checked' => $unlisted]))
            . ' ' . esc_html($notListed)))));
}
