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

use MizzeySite\Accounts\CustomerKey;
use MizzeySite\Accounts\RegistrationForm;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Cart\CartAttention;
use MizzeySite\Cart\CartMerge;
use MizzeySite\Cart\CartStock;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\CheckoutShipping;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Checkout\OrderReceived;
use MizzeySite\Checkout\ReviewMark;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Security\Turnstile;

use function MizzeySite\Theme\CartPage\code_field;
use function MizzeySite\Theme\CartPage\codes;
use function MizzeySite\Theme\CartPage\isolated;
use function MizzeySite\Theme\CartPage\line_total;
use function MizzeySite\Theme\CartPage\money;
use function MizzeySite\Theme\CartPage\options;
use function MizzeySite\Theme\CartPage\regular_each;
use function MizzeySite\Theme\CartPage\row;
use function MizzeySite\Theme\CartPage\totals;
use function MizzeySite\Theme\Components\address_picker_popup;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\check;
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
add_filter('rest_request_after_callbacks', __NAMESPACE__ . '\\fragment', 20, 3);
add_filter('rest_post_dispatch', __NAMESPACE__ . '\\code_refused', 100, 3);
add_filter('mizzey_checkout_parts', __NAMESPACE__ . '\\parts', 10, 4);
add_action('template_redirect', __NAMESPACE__ . '\\away');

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

/** The page's own steps; the order received page and the pay page are their own (order-received.php, order-pay.php). */
function ours(): bool
{
    return function_exists('is_checkout') && is_checkout() && ! is_wc_endpoint_url('order-received') && ! is_wc_endpoint_url('order-pay');
}

/**
 * A cart with a line that holds the order (specs/072 D8: too many, out of stock, not confirmed) goes back to the cart
 * page from the checkout's address, typed or followed: Checkout is held there and in the mini cart, and the cart page
 * says what to put right. Only a plain visit; a step's post keeps its own stock answer.
 */
function away(): void
{
    // The stock is asked only on a plain visit to the checkout's own steps, never on any other page with a cart.
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (! ours() || 'GET' !== strtoupper($method) || ! class_exists(CartAttention::class) || ! class_exists(CartStock::class)
        || ! function_exists('WC') || ! WC()->cart || WC()->cart->is_empty()) {
        return;
    }
    if (held_away(true, $method, CartAttention::lines(WC()->cart, CartStock::states()))) {
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }
}

/**
 * Whether a visit to the checkout goes back to the cart: its own steps, a GET, and a line that holds the order.
 *
 * @param array<string,array{holds:bool}> $lines CartAttention::lines()
 */
function held_away(bool $ours, string $method, array $lines): bool
{
    return $ours && 'GET' === strtoupper($method) && [] !== array_filter($lines, static fn (array $one): bool => ! empty($one['holds']));
}

function assets(): void
{
    // The order received page draws the checkout header and the card return frames from this stylesheet and script.
    if (! ours() && ! is_wc_endpoint_url('order-received') && ! is_wc_endpoint_url('order-pay')) {
        return;
    }
    $file = get_theme_file_path('assets/css/checkout-page.css');
    // The discount code and the summary rows are the cart's (072), drawn by its stylesheet; never a second copy.
    $cart = get_theme_file_path('assets/css/cart-page.css');
    $picker = ours();
    wp_register_style('mizzey-cart-page', get_theme_file_uri('assets/css/cart-page.css'), ['mizzey-header'], is_file($cart) ? (string) filemtime($cart) : null);
    wp_enqueue_style('mizzey-checkout-page', get_theme_file_uri('assets/css/checkout-page.css'), $picker ? ['mizzey-address-picker', 'mizzey-cart-page'] : ['mizzey-cart-page'], is_file($file) ? (string) filemtime($file) : null);
    // The compact footer (inc/compact-footer.php), at the end of all three pages.
    wp_enqueue_style('mizzey-compact-footer', get_theme_file_uri('assets/css/compact-footer.css'), ['mizzey-checkout-page'], (string) filemtime(get_theme_file_path('assets/css/compact-footer.css')));
    // Order confirmed and Pay for your order need none of the steps' scripts: only the card return frames load them.
    if (is_wc_endpoint_url('order-pay') || ! $picker && (! class_exists(OrderReceived::class) || 'return' !== OrderReceived::frame(OrderReceived::order()))) {
        return;
    }
    $script = 'assets/js/checkout-page.js';
    // The governorate, city and district picker, shared with My Account's address form (owner ruling, 14 December 2026);
    // the card return page draws no address, so it loads neither.
    if ($picker) {
        wp_enqueue_script('mizzey-address-picker', get_theme_file_uri('assets/js/address-picker.js'), [], (string) filemtime(get_theme_file_path('assets/js/address-picker.js')), ['strategy' => 'defer', 'in_footer' => true]);
        wp_enqueue_style('mizzey-address-picker', get_theme_file_uri('assets/css/address-picker.css'), ['mizzey-header'], (string) filemtime(get_theme_file_path('assets/css/address-picker.css')));
    }
    // Back and Forward between the steps stay in place: a plain script, run while the page is read and so ahead of the
    // interactivity router's module, takes the steps' own history entries before the router can reload the page.
    wp_enqueue_script('mizzey-checkout-history', get_theme_file_uri('assets/js/checkout-history.js'), [], (string) filemtime(get_theme_file_path('assets/js/checkout-history.js')), ['in_footer' => true]);
    // The phone field with the +20 box corrects as it is typed and takes only an Egyptian mobile (the owner's rulings
    // of 14 December 2026); the page imports its rule, so the module is loaded once, through the import map.
    wp_enqueue_script_module('mizzey-theme/phone', get_theme_file_uri('assets/js/phone.js'), [], (string) filemtime(get_theme_file_path('assets/js/phone.js')));
    // The terms popup is sign-up's (the owner's ruling of 20 December 2026): its module is in the import map but not
    // loaded with the page; checkout-page.js imports it, with its stylesheet, on the first press of the box or a link.
    // So is the guest's bot check (spec 070), imported on the first focus or press.
    $deps = ['mizzey-theme/phone', ...(class_exists(Turnstile::class) ? Turnstile::imports() : [])];
    if ($picker) {
        \MizzeySite\Theme\Account\policies_assets();
        $deps[] = ['id' => 'mizzey-theme/policies', 'import' => 'dynamic'];
        // What the language link keeps for the other language's page (FR-018), imported when the link is wanted.
        wp_register_script_module('mizzey-theme/checkout-language', get_theme_file_uri('assets/js/checkout-language.js'), [], (string) filemtime(get_theme_file_path('assets/js/checkout-language.js')));
        $deps[] = ['id' => 'mizzey-theme/checkout-language', 'import' => 'dynamic'];
        // The picker's sheet above a phone's keyboard, imported by address-picker.js when the sheet opens.
        $deps[] = ['id' => \MizzeySite\Theme\AccountAddresses\sheet_module(), 'import' => 'dynamic'];
    }
    wp_enqueue_script_module('mizzey-theme/checkout-page', get_theme_file_uri($script), $deps, (string) filemtime(get_theme_file_path($script)));
}

function render(): string
{
    // WooCommerce's checkout (the empty cart, order pay) only where it is shown: rendering its block
    // loads its checkout scripts, which the page's own steps must not carry.
    $woo = static fn (): string => do_blocks((string) get_post_field('post_content', (int) wc_get_page_id('checkout')));
    // The order received page (slice 4): Order confirmed, payment pending, the card return frames while the order is
    // unpaid, and the revisit gate, each only to whom WooCommerce shows the order.
    if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-received')) {
        return \MizzeySite\Theme\OrderReceived\page();
    }
    // Pay for your order (C1-Pay-For-Order, inc/order-pay.php); WooCommerce's own answer for a visitor it does not let pay.
    if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url('order-pay')) {
        return \MizzeySite\Theme\OrderPay\page($woo);
    }
    if (! ours() || (function_exists('WC') && WC()->cart && WC()->cart->is_empty())) {
        return $woo();
    }
    // A no-script post that failed comes back with what was typed; a plain visit starts from the checkout's customer.
    $posted = 'POST' === ($_SERVER['REQUEST_METHOD'] ?? '') && isset($_POST['_mizzey_checkout']) ? (array) wp_unslash($_POST) : []; // phpcs:ignore WordPress.Security.NonceVerification -- CheckoutAddress verified it.
    $page = CheckoutAddress::page($posted);
    // A no-script post the server refused comes back on the step it came from, its sentence shown there (S2); every
    // step form posts to the bare checkout address, so the step is read from the post, never assumed.
    [$from, $refused, $code] = refusal();
    $asked = '' !== $from ? $from : sanitize_key((string) ($_GET['step'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification
    $open = 'shipping' !== CheckoutAddress::step() || ! in_array($asked, ['shipping', 'payment', 'review'], true);
    // Each step opens only once the ones before it hold on the server.
    $step = 'address';
    if (! $open) {
        $step = 'review' === $asked && CheckoutPayment::ready() ? 'review' : (in_array($asked, ['payment', 'review'], true) && CheckoutShipping::ready() ? 'payment' : 'shipping');
    }
    // A frame that names a step is said in that step; the others (stock, the payment page, an expired form) above them.
    $named = in_array($refused['state'] ?? '', ['address', 'shipping', 'payment'], true) ? (string) ($refused['text'] ?? '') : '';
    if ('address' === ($refused['state'] ?? '') && '' === $page['notice']) {
        $page['notice'] = $named;
    }
    $labels = [__('Address', 'mizzey-site'), __('Shipping', 'mizzey-site'), __('Payment', 'mizzey-site'), __('Review', 'mizzey-site')];
    $order = ['address', 'shipping', 'payment', 'review'];
    $at = (int) array_search($step, $order, true);

    // Every state of the steps line is drawn; the in-place Continue and Change show the one the reload would.
    $body = '';
    foreach ($order as $i => $name) {
        $body .= element('div', ['class' => 'mizzey-checkout__steps', 'data-checkout-steps' => $name, 'hidden' => $name !== $step], steps($labels, $i + 1));
    }
    $body .= element('h1', ['class' => 'mizzey-checkout__title'], esc_html_x('Checkout', 'checkout page title', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-checkout__left-out', 'id' => 'mizzey-checkout-left-out', 'data-checkout-part' => 'left_out'], left_out())
        . problem('' === $named ? $refused : [])
        . ($page['guest'] ? who() : contact($page))
        . address($page, $open)
        . element('div', ['class' => 'mizzey-checkout__shipping-host', 'data-checkout-shipping-host' => ''], shipping('shipping' === $step, 'shipping' === ($refused['state'] ?? '') ? $named : ''))
        . done('shipping', __('Shipping', 'mizzey-site'), shipping_line(), $at < 2)
        . payment('payment' === $step, 'payment' === ($refused['state'] ?? '') ? $named : '')
        . done('payment', __('Payment', 'mizzey-site'), payment_line(), $at < 3)
        // A changed order is read again, not agreed to again: the box comes back ticked, as it was left (FR-004).
        . review('review' === $step, 'terms' === ($refused['state'] ?? '') ? (string) $refused['text'] : '', 'changed' === ($refused['state'] ?? ''));
    // The closed steps after the open one.
    foreach (array_slice($labels, 1) as $i => $label) {
        $body .= element('section', ['class' => 'mizzey-checkout__closed', 'hidden' => $at > $i, 'data-checkout-closed' => $order[$i + 1]], element('span', ['class' => 'mizzey-checkout__number', 'aria-hidden' => 'true'], (string) ($i + 2)) . element('h2', ['class' => 'mizzey-checkout__closed-title'], esc_html($label)));
    }

    $messages = ['villa' => CheckoutAddress::message('building', EgyptianAddress::VILLA), 'office' => CheckoutAddress::message('apartment', EgyptianAddress::OFFICE), 'officeLabel' => CheckoutAddress::label('apartment', EgyptianAddress::OFFICE), 'apartmentLabel' => CheckoutAddress::label('apartment'), 'address_id' => __('Choose a delivery address.', 'mizzey-site'), 'cityHint' => __('Choose a governorate first.', 'mizzey-site'), 'phoneNetwork' => CheckoutAddress::message('phone_network')];
    foreach (CheckoutAddress::FIELDS as $part) {
        $messages[$part] = CheckoutAddress::message($part);
    }

    $messages['wait'] = __('Please wait a minute before changing your cart again.', 'mizzey-site');
    $messages['failed'] = __('That did not work. Please try again.', 'mizzey-site');
    $messages['code'] = __('Enter a code.', 'mizzey-site');
    // Apply waits with the cart's word (072); the step buttons carry theirs in data-mizzey-busy.
    $messages['applying'] = __('Applying', 'mizzey-site');
    $messages['terms'] = __('To place your order, agree to the terms and conditions and the privacy policy.', 'mizzey-site');
    $messages['method'] = __('Choose a payment method.', 'mizzey-site');
    $messages['applied'] = __('Code applied', 'mizzey-site');
    $messages['codeRemoved'] = __('Code removed.', 'mizzey-site');
    /* translators: %s: the order number, as in "#10482" */
    $messages['saved'] = __('Your order is saved: %s', 'mizzey-site');
    // The terms popup's words, as on sign-up (C1-Terms-Popup).
    $messages['policies'] = \MizzeySite\Theme\Account\policies_messages();
    $cart = WC()->cart;

    // The form column at the page's start, the order summary beside it (on the phone: the disclosure above, the bar below).
    return element('div', ['class' => 'mizzey-checkout', 'data-checkout' => '', 'data-step' => $step, 'data-messages' => wp_json_encode($messages), 'data-policies-style' => esc_url(\MizzeySite\Theme\Account\policies_assets()), 'data-cart' => esc_url(rest_url('wc/store/v1/cart')), 'data-store-nonce' => wp_create_nonce('wc_store_api'),
        // Whose checkout this is, for the language link (FR-018): a keyed mark of the session, which changes at sign-in and
        // sign-out and cannot be read back.
        'data-shopper' => substr(wp_hash('mizzey_checkout_language|' . WC()->session->get_customer_id()), 0, 16),
        // Place order sends the method Review shows (the Payment step's choice), and after a lost answer asks where the order went.
        'data-method' => (string) WC()->session->get(CheckoutPayment::CHOSEN, ''), 'data-placed' => esc_url(add_query_arg('mizzey_placed', '1', wc_get_checkout_url()))],
        head()
        // The i-dot loader a waiting button shows alone, named by its busy word (C1-Account-Motion-Additions 5.4).
        . element('template', ['data-checkout-loader' => ''], \MizzeySite\Theme\Components\loader())
        // FR-016: a step, a code or Place order that cannot reach the server says the drawn offline line under its
        // button and stays where it is (a lost Place order answer still looks for the order before the next press).
        . element('template', ['data-checkout-offline' => ''], \MizzeySite\Theme\Components\offline_line())
        . element('div', ['class' => 'mizzey-checkout__page'],
            element('div', ['class' => 'mizzey-checkout__disclosure-host', 'data-checkout-part' => 'disclosure'], disclosure($cart))
            . element('div', ['class' => 'mizzey-checkout__main'], $body)
            . element('div', ['class' => 'mizzey-checkout__summary-host', 'id' => 'mizzey-checkout-summary', 'data-checkout-part' => 'summary'], summary($cart, (array) ($refused['lines'] ?? []), 'review' === $step, $step, $code, sent_mark($refused))))
        . element('div', ['class' => 'mizzey-checkout__bar-host', 'data-checkout-part' => 'bar'], bar($cart, 'review' === $step))
        // What changed in place without moving the focus (a code applied or removed), read out once.
        . element('div', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'data-checkout-live' => ''], '')
        // The terms popup, printed once outside the parts that change in place; its stylesheet is added when it is
        // first wanted (data-policies-style).
        . policies()
        . handoff()
        // The compact footer on every step (FR-016), its two legal links in the popup.
        . \MizzeySite\Theme\CompactFooter\footer(true));
}

/**
 * The terms popup at checkout (the owner's ruling of 20 December 2026): sign-up's popup (C1-Terms-Popup), with the
 * terms and the privacy page in this language. An empty string unless both are published; the links then stay plain.
 */
function policies(): string
{
    $page = static function (int $id): int {
        return $id > 0 ? (int) apply_filters('wpml_object_id', $id, 'page', true) : 0;
    };
    $terms = $page(function_exists('wc_terms_and_conditions_page_id') ? (int) wc_terms_and_conditions_page_id() : 0);
    $privacy = $page(function_exists('wc_privacy_policy_page_id') ? (int) wc_privacy_policy_page_id() : 0);

    return \MizzeySite\Theme\Account\policies_dialog($terms, $privacy);
}

/**
 * The no-script post the server refused, if any: the step it came from, the Place order frame (an expired form gets
 * one too, so its sentence shows), and a refused discount code with what was typed.
 *
 * @return array{0:string,1:array<string,mixed>,2:array{code:string,error:string}|array{}}
 */
function refusal(): array
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- read only to choose the step drawn; the handlers verified the posts.
    if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '')) {
        return ['', [], []];
    }
    $refused = static fn (?array $answer): bool => null !== $answer && 200 !== (int) $answer['status'];
    if (isset($_POST['_mizzey_shipping']) && $refused(CheckoutShipping::$answer)) {
        return ['shipping', [], []];
    }
    if (isset($_POST['_mizzey_payment']) && $refused(CheckoutPayment::$answer)) {
        $body = (array) CheckoutPayment::$answer['body'];
        // No delivery option chosen: the Shipping step opens and says it there.
        if ('shipping' === ($body['state'] ?? '')) {
            return ['shipping', ['state' => 'shipping', 'title' => '', 'text' => (string) ($body['message'] ?? ''), 'lines' => []], []];
        }

        return ['payment', [], []];
    }
    if (isset($_POST['_mizzey_place']) && $refused(CheckoutPayment::$answer)) {
        $body = (array) CheckoutPayment::$answer['body'];
        $frame = isset($body['frame']) ? (array) $body['frame'] : ['state' => 'server_error', 'title' => '', 'text' => (string) ($body['message'] ?? ''), 'lines' => [], 'role' => 'alert'];
        $state = (string) ($frame['state'] ?? '');

        return [in_array($state, ['address', 'shipping', 'payment'], true) ? $state : 'review', $frame, []];
    }
    if (isset($_POST['apply_coupon'])) {
        $typed = isset($_POST['coupon_code']) && is_scalar($_POST['coupon_code']) ? sanitize_text_field(wp_unslash((string) $_POST['coupon_code'])) : '';
        $error = '' === trim($typed) ? __('Enter a code.', 'mizzey-site') : '';
        if (function_exists('wc_get_notices')) {
            foreach ((array) wc_get_notices('error') as $said) {
                $error = '' !== $error ? $error : trim(html_entity_decode(wp_strip_all_tags((string) (is_array($said) ? ($said['notice'] ?? '') : $said)), ENT_QUOTES, 'UTF-8'));
            }
            // The page has no notice area: the code row says it, under the field.
            wc_clear_notices();
        }
        $step = isset($_POST['step']) && is_scalar($_POST['step']) ? sanitize_key((string) $_POST['step']) : '';

        return [$step, [], '' !== $error ? ['code' => $typed, 'error' => $error] : []];
    }
    // phpcs:enable

    return ['', [], []];
}

/** The secure header: the logo, Secure checkout, the other language and Help, across the page as drawn. */
function head(bool $secure = true): string
{
    $logo = \MizzeySite\Theme\Header\logo(0);
    $image = $logo['id'] > 0 ? wp_get_attachment_image($logo['id'], 'medium', false, ['class' => 'mizzey-checkout__logo-image', 'alt' => $logo['alt'], 'loading' => 'eager']) : element('span', ['class' => 'mizzey-checkout__logo-text'], esc_html($logo['alt']));
    $language = \MizzeySite\Theme\Header\language();
    $help = help_url();
    // Order confirmed draws no Secure checkout (C1-Order-Confirmed): the language and Help only.
    $end = ($secure ? element('span', ['class' => 'mizzey-checkout__secure'], icon('lock', ['size' => 20]) . element('span', [], esc_html__('Secure checkout', 'mizzey-site'))) : '')
        . ($language ? element('a', ['class' => 'mizzey-checkout__link', 'href' => esc_url($language['url']), 'lang' => $language['code'], 'hreflang' => $language['code']], esc_html($language['name'])) : '')
        . ('' !== $help ? element('a', ['class' => 'mizzey-checkout__link' . ' mizzey-checkout__help', 'href' => esc_url($help)], icon('help', ['size' => 24]) . element('span', ['class' => 'mizzey-checkout__help-text'], esc_html_x('Help', 'checkout header', 'mizzey-site'))) : '');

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

/**
 * The page drawn again after a refused Continue without script: the first field in error takes the focus, so a screen
 * reader hears its label and its sentence first. A group (the saved addresses, the kind of place) gives it to its first
 * choice.
 */
function first_error(string $html): string
{
    if (1 !== preg_match('~<(input|select|textarea|div|fieldset)\b[^>]*\saria-invalid="true"~', $html, $found, PREG_OFFSET_CAPTURE)) {
        return $html;
    }
    $at = 'div' === $found[1][0] || 'fieldset' === $found[1][0] ? strpos($html, '<input', $found[0][1]) : $found[0][1];
    if (false === $at) {
        return $html;
    }
    $tag = strlen('<' . ('div' === $found[1][0] || 'fieldset' === $found[1][0] ? 'input' : $found[1][0]));

    return substr($html, 0, $at + $tag) . ' autofocus' . substr($html, $at + $tag);
}

/**
 * Back from Sign in with the saved cart joined to this one: one quiet note naming the items it added, said once
 * (C1-Checkout "back from Sign in, the cart joined", 19 December 2026). Never a stock figure.
 */
function joined(bool $open = true): string
{
    // Kept until the Address step is the step shown, so a return to another step (?step=shipping) never spends it unseen.
    // A page fetched ahead may never be seen: the note waits for one that is.
    if (! $open || CartAttention::ahead() || ! function_exists('WC') || ! WC()->session || ! WC()->cart) {
        return '';
    }
    $ids = array_values(array_filter(array_map('intval', (array) WC()->session->get(CartMerge::JOINED, []))));
    if ([] === $ids) {
        return '';
    }
    WC()->session->set(CartMerge::JOINED, null);
    // Said here, the joined carts are not said again on the cart page (072 F2).
    WC()->session->set(CartMerge::TOGETHER, null);
    // Each record in the page's language, so a line added in English is named in Arabic on the Arabic checkout.
    $here = static fn (int $id): int => (int) apply_filters('wpml_object_id', $id, get_post_type($id) ?: 'product', true);
    $lines = [];
    foreach (WC()->cart->get_cart() as $line) {
        $lines[$here((int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0)))] = true;
    }
    $names = [];
    foreach (array_unique(array_map($here, $ids)) as $id) {
        $product = isset($lines[$id]) ? wc_get_product($id) : null;
        if ($product instanceof \WC_Product) {
            $names[] = $product->get_name();
        }
    }
    if ([] === $names) {
        return '';
    }
    $count = count($names);
    $text = 1 === $count
        /* translators: %s: the product's name */
        ? sprintf(__('We added the item from your saved cart: %s.', 'mizzey-site'), $names[0])
        /* translators: 1: how many items, 2: their names, as in "A and B" */
        : sprintf(_n('We added the %1$d item from your saved cart: %2$s.', 'We added the %1$d items from your saved cart: %2$s.', $count, 'mizzey-site'), $count, wp_sprintf_l('%l', $names));

    return said_quietly($text);
}

/**
 * An item WooCommerce dropped (072 D4), or a quantity lowered when the carts joined (F3), said here when the shopper came
 * to the checkout before the cart: the cart page's sentence in the checkout's own quiet note, above the steps, once for
 * each item. joined() names only what the saved cart added, so neither says the other's.
 *
 * @param bool $framed The frame that takes the focus is described by it (problem()), so it is not a status as well.
 */
function left_out(bool $framed = false): string
{
    if (! class_exists(CartAttention::class)) {
        return '';
    }
    $dropped = CartAttention::dropped();
    /* translators: %s: a product's name. */
    $said = array_map(static fn (string $name): string => sprintf(__('%s changed since you added it and was removed from your cart.', 'mizzey-site'), isolated($name)), $dropped['changed']);
    $gone = [] === $dropped['gone'] ? [] : array_fill(0, count($dropped['gone']), __('An item is no longer sold and was removed from your cart.', 'mizzey-site'));
    $cut  = array_map(static fn (array $one): string => sprintf(__('We lowered the quantity of %s to what is available.', 'mizzey-site'), isolated($one[1])), class_exists(CartMerge::class) ? CartMerge::lowered() : []);

    return implode('', array_map(static fn (string $text): string => said_quietly($text, ! $framed), [...$said, ...$gone, ...$cut]));
}

/** The checkout's quiet note: the 16 info mark and one sentence. */
function said_quietly(string $text, bool $status = true): string
{
    return element('p', ['class' => 'mizzey-checkout__joined', 'role' => $status ? 'status' : null], element('span', ['class' => 'mizzey-checkout__joined-icon', 'aria-hidden' => 'true'], icon('info', ['size' => 16])) . element('span', [], \MizzeySite\Theme\Components\sentence($text)));
}

/** @param array<string,mixed> $page */
function address(array $page, bool $open): string
{
    $head = element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => 'mizzey-checkout__number' . ' is-current', 'aria-hidden' => 'true'], '1') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-checkout-address', 'tabindex' => '-1'], esc_html__('Address', 'mizzey-site')));
    // The alert holds only what belongs to no field (an expired session, too many tries). Field errors have no summary
    // box (the owner's ruling of 7 December 2026): one sentence under each field, and the first takes the focus.
    $alert = element('div', ['class' => 'mizzey-checkout__alert', 'role' => 'alert', 'tabindex' => '-1', 'hidden' => '' === $page['notice'], 'data-checkout-alert' => ''], icon('alert', ['size' => 20]) . element('span', ['data-checkout-alert-text' => ''], esc_html($page['notice'])));
    // The done step, as drawn: a tick, the address on one line and Change; Change opens the step again.
    $head .= joined($open);
    $done = element('div', ['class' => 'mizzey-checkout__done', 'data-checkout-done' => '', 'hidden' => $open],
        element('span', ['class' => 'mizzey-checkout__number' . ' is-done', 'aria-hidden' => 'true'], icon('check', ['size' => 16]))
        . element('div', ['class' => 'mizzey-checkout__done-text'],
            element('h2', ['class' => 'mizzey-checkout__done-title'], esc_html__('Address', 'mizzey-site'))
            . element('p', ['class' => 'mizzey-checkout__done-line', 'dir' => 'auto', 'data-checkout-done-line' => ''], esc_html((string) $page['line'])))
        . element('a', ['class' => 'mizzey-checkout__change', 'href' => esc_url(CheckoutAddress::addressUrl()), 'data-checkout-change' => '', 'data-checkout-change-step' => 'address'], esc_html__('Change', 'mizzey-site')));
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
    $button = button(['label' => __('Continue to shipping', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'attrs' => ['data-checkout-continue' => '', 'data-mizzey-busy' => __('Checking', 'mizzey-site')]]);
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
                first_error($alert . $book . $form) . $hidden . $button))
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
    $states = ['' => __('Choose a governorate', 'mizzey-site')] + AddressDirectory::stateNames();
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
    $out .= element('fieldset', ['class' => 'mizzey-checkout__kind' . ('' !== $place_error ? ' is-error' : ''), 'id' => 'mizzey-checkout-place', 'role' => 'radiogroup', 'aria-invalid' => '' !== $place_error ? 'true' : null, 'aria-describedby' => 'mizzey-checkout-place-message'],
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
            . $text('phone', ['type' => 'tel', 'inputmode' => 'numeric', 'autocomplete' => 'tel-national', 'phone' => true, 'value' => CustomerKey::national((string) $v['phone']), 'modifier' => 'mizzey-checkout__phone', 'helper' => __('Required. The courier calls this number.', 'mizzey-site'), 'inside' => element('span', ['class' => 'mizzey-checkout__prefix', 'dir' => 'ltr'], '+20')]));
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
            . element('span', ['class' => 'mizzey-picker__chevron', 'aria-hidden' => 'true'], icon('down'))
            . element('span', ['class' => 'mizzey-field__line', 'aria-hidden' => 'true'])
            . address_picker_popup($id, $part, $label))
        . element('span', ['class' => '' !== $error ? 'mizzey-field__message' : 'mizzey-field__helper', 'id' => $id . '-message', 'data-hint' => '' === $error ? $hint : null], '' !== $error ? said($error) : esc_html($message)));
}

/**
 * The district: a search over the city's districts and compounds (address-picker.js), or typed when it is not in the
 * list, with the way back to the list in the field. Without script the name is typed and the server takes it when it matches a choice.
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
    $typing = __('Not on our list: the courier reads it as you type it.', 'mizzey-site');
    $choose = __('Choose a district', 'mizzey-site');
    $type = __('Type your district or area', 'mizzey-site');
    if ([] !== $districts) {
        $options .= element('li', ['class' => implode(' ', ['mizzey-picker__option', 'mizzey-picker__option--unlisted']), 'role' => 'option', 'id' => $id . '-option-unlisted', 'aria-selected' => 'false', 'data-value' => AddressDirectory::UNLISTED, 'data-unlisted' => ''], esc_html($notListed));
    }
    $shown = (string) ($districts[(string) $v['district']] ?? $v['district']);
    $waiting = [] === $districts;
    $hint = $waiting ? __('Choose a city first.', 'mizzey-site') : ($unlisted ? $typing : '');
    $control = sprintf('<input%s>', \MizzeySite\Theme\Components\attributes([
        'type' => 'text', 'class' => implode(' ', ['mizzey-field__control', 'mizzey-picker__control']), 'id' => $id, 'name' => 'district', 'value' => $shown,
        'placeholder' => $unlisted ? $type : $choose, 'data-choose' => $choose, 'data-type' => $type, 'autocomplete' => 'address-level3', 'disabled' => $waiting,
        'aria-invalid' => '' === $error ? null : 'true', 'aria-describedby' => $id . '-message', 'data-picker' => '',
        'data-picker-typed' => $unlisted,
    ]));

    return element('div', ['class' => 'mizzey-field mizzey-picker' . ' mizzey-checkout__district' . ('' !== $error ? ' is-error' : ''), 'data-checkout-district' => ''],
        element('label', ['class' => 'mizzey-field__label', 'for' => $id], esc_html(CheckoutAddress::label('district')))
        . element('span', ['class' => 'mizzey-field__box'],
            $control
            . element('span', ['class' => 'mizzey-picker__chevron', 'aria-hidden' => 'true'], icon('down'))
            . element('span', ['class' => 'mizzey-field__line', 'aria-hidden' => 'true'])
            // It shows only while the district is typed, a plain text field then, so the list it opens is closed.
            . element('button', ['type' => 'button', 'class' => 'mizzey-picker__back', 'aria-haspopup' => 'dialog', 'aria-expanded' => 'false', 'aria-controls' => $id . '-popup'], esc_html__('Choose from the list', 'mizzey-site'))
            . address_picker_popup($id, 'district', CheckoutAddress::label('district'), $options))
        . element('span', ['class' => '' !== $error ? 'mizzey-field__message' : 'mizzey-field__helper', 'id' => $id . '-message', 'data-hint' => '' === $error ? $hint : null, 'data-parent-hint' => __('Choose a city first.', 'mizzey-site'), 'data-unlisted-hint' => $typing, 'data-unlisted-label' => $notListed], '' !== $error ? said($error) : esc_html($hint))
        // "Not listed" without script; with it, the list's last row ticks this box and the field's button unticks it.
        // The status line tells a screen reader the field is now typed.
        . element('div', ['class' => 'mizzey-checkout__unlisted', 'hidden' => [] === $districts], check(['name' => 'district_unlisted', 'label' => $notListed, 'checked' => $unlisted]))
        . element('span', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'data-checkout-district-status' => ''], ''));
}

/**
 * The Shipping step (C1 shipping_step): the methods for the address as radio cards, each with its estimate and cost,
 * free delivery with the struck fee, and Continue to payment; the notice when the zone has no method.
 * Choosing a card answers in place (the Store API); the form posts to CheckoutShipping without a script.
 */
function shipping(bool $shown, string $named = ''): string
{
    $o = CheckoutShipping::options();
    $title = element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => implode(' ', ['mizzey-checkout__number', 'is-current']), 'aria-hidden' => 'true'], '2') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-checkout-shipping-title', 'tabindex' => '-1'], esc_html__('Shipping', 'mizzey-site')));
    $said = CheckoutShipping::$answer && 200 !== CheckoutShipping::$answer['status'] ? (string) (CheckoutShipping::$answer['body']['message'] ?? '') : $named;
    $said = '' !== $said ? element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'data-checkout-said' => ''], said($said)) : '';
    if ('none' === $o['state']) {
        $contact = get_page_by_path('contact-us');
        $url = $contact instanceof \WP_Post ? get_permalink((int) apply_filters('wpml_object_id', $contact->ID, 'page', true)) : home_url('/contact-us/');
        $inner = element('div', ['class' => 'mizzey-checkout__no-method', 'role' => 'status'],
            element('span', ['class' => 'mizzey-checkout__no-method-icon', 'aria-hidden' => 'true'], icon('info', ['size' => 20]))
            . element('span', ['class' => 'mizzey-checkout__no-method-text'],
                element('strong', [], esc_html__('We can’t deliver to this address yet.', 'mizzey-site'))
                /* translators: %s: the governorate of the delivery address, as in "Siwa" */
                . element('span', [], esc_html(sprintf(__('There’s no delivery option for %s. Change the address, or contact us and we will help.', 'mizzey-site'), $o['zone']))))
            . element('a', ['class' => 'mizzey-checkout__contact-link', 'href' => esc_url((string) $url)], esc_html__('Contact us', 'mizzey-site')));
    } elseif ('waiting' === $o['state']) {
        $inner = element('p', ['class' => 'mizzey-checkout__waiting'], esc_html__('Choose your governorate above to see the delivery options and their cost.', 'mizzey-site'));
    } else {
        $cards = '';
        foreach ($o['methods'] as $m) {
            $price = $m['cost'] <= 0.0
                ? element('span', ['class' => 'mizzey-checkout__method-free'], esc_html__('Free', 'mizzey-site') . (null !== $m['was'] ? ' ' . element('s', [], money((float) $m['was'])) : ''))
                : money($m['cost']);
            $cards .= element('label', ['class' => 'mizzey-checkout__method', 'data-checkout-line' => method_line($m)],
                element('input', ['type' => 'radio', 'name' => 'rate', 'value' => $m['id'], 'class' => 'mizzey-checkout__method-input', 'checked' => $m['chosen']])
                . element('span', ['class' => 'mizzey-checkout__method-dot', 'aria-hidden' => 'true'])
                . element('span', ['class' => 'mizzey-checkout__method-text'],
                    element('span', ['class' => 'mizzey-checkout__method-name'], esc_html($m['name']))
                    . ('' !== $m['estimate'] ? element('span', ['class' => 'mizzey-checkout__method-estimate'], esc_html(wp_strip_all_tags(html_entity_decode($m['estimate'])))) : ''))
                . element('span', ['class' => 'mizzey-checkout__method-price'], $price));
        }
        $free = '' !== $o['free'] ? element('p', ['class' => 'mizzey-checkout__free'], icon('check', ['size' => 20]) . element('span', [], esc_html(wp_strip_all_tags(html_entity_decode($o['free']))))) : '';
        $inner = element('div', ['class' => 'mizzey-checkout__methods', 'role' => 'radiogroup', 'aria-label' => __('Shipping method', 'mizzey-site')], $cards)
            . $free
            . classed_button(button(['label' => __('Continue to payment', 'mizzey-site'), 'type' => 'submit', 'size' => 'large', 'block' => true, 'attrs' => ['data-checkout-to-payment' => '', 'data-mizzey-busy' => __('Checking', 'mizzey-site')]]), 'mizzey-checkout__continue');
    }

    return element('section', ['class' => implode(' ', ['mizzey-checkout__section', 'mizzey-checkout__shipping']), 'data-checkout-shipping' => '', 'aria-labelledby' => 'mizzey-checkout-shipping-title', 'hidden' => ! $shown],
        $title . $said
        . element('form', ['class' => 'mizzey-checkout__shipping-form', 'method' => 'post', 'action' => esc_url(wc_get_checkout_url()), 'novalidate' => true, 'data-checkout-shipping-form' => ''],
            element('input', ['type' => 'hidden', 'name' => '_mizzey_shipping', 'value' => wp_create_nonce(CheckoutShipping::NONCE)]) . $inner));
}

function classed_button(string $html, string $class): string
{
    return (string) preg_replace('/class="mizzey-button\s/', 'class="mizzey-button ' . $class . ' ', $html, 1);
}

/**
 * The order note on the Review step (the owner's ruling of 14 December 2026; C1 ck-review-place-order, note_entered),
 * as the board draws it: the label "Order notes (optional)" 4 above the field (three rows, the drawn placeholder). It
 * sits in the Place order form, so it posts without script too; it names that form, so the phone's Review can hold it
 * between the code and the sums as drawn (ckp-2) and it still posts. No count under it: the board draws none (C5).
 */
function note(): string
{
    return element('div', ['class' => 'mizzey-checkout__order-note', 'data-checkout-note' => ''],
        element('label', ['class' => 'mizzey-checkout__order-note-label', 'for' => 'mizzey-checkout-note'], esc_html__('Order notes', 'mizzey-site') . ' ' . element('span', ['class' => 'mizzey-checkout__optional'], esc_html__('(optional)', 'mizzey-site')))
        . element('textarea', ['class' => 'mizzey-checkout__order-note-field', 'id' => 'mizzey-checkout-note', 'name' => 'note', 'form' => 'mizzey-checkout-place-form', 'rows' => '3', 'maxlength' => (string) CheckoutShipping::NOTE_MAX, 'placeholder' => __('Anything the courier should know?', 'mizzey-site')], esc_textarea(CheckoutShipping::typed())));
}

/** @return array{0:string,1:string,2:string} The Delivery row's value, its class, and the sentence under it, escaped. */
function delivery(): array
{
    $o = CheckoutShipping::options();
    if ('waiting' === $o['state']) {
        return [esc_html__('After the delivery address', 'mizzey-site'), 'mizzey-cart__sum--later', esc_html__('Delivery is added once the delivery address is known.', 'mizzey-site')];
    }
    if ('none' === $o['state']) {
        return [esc_html__('Not available', 'mizzey-site'), 'mizzey-cart__sum--later', ''];
    }
    foreach ($o['methods'] as $m) {
        if ($m['chosen']) {
            return [
                $m['cost'] <= 0.0 ? esc_html__('Free', 'mizzey-site') : money($m['cost']),
                '',
                /* translators: %s: the order amount that earns free delivery, as in "EGP 1,000" */
                null === $o['from'] ? '' : sprintf(esc_html__('Free delivery on orders over %s', 'mizzey-site'), money($o['from'])),
            ];
        }
    }

    return [esc_html__('After the delivery address', 'mizzey-site'), 'mizzey-cart__sum--later', ''];
}

/** What the order costs now: with the chosen delivery once there is one, without a guessed one before. */
function total(\WC_Cart $cart): float
{
    $total = (float) $cart->get_total('edit');

    return 'methods' === CheckoutShipping::options()['state'] ? $total : max(0.0, $total - (float) $cart->get_shipping_total() - (float) $cart->get_shipping_tax());
}

/**
 * The order summary (C1 order_summary): the lines, the code, Subtotal, the discounts, Delivery, Total, Place order.
 *
 * @param array{code?:string,error?:string} $refused A code a no-script post was refused, said under the field.
 * @param string|null $mark The mark a refused Place order keeps (sent_mark()).
 */
function summary(\WC_Cart $cart, array $marked = [], bool $ready = false, string $step = '', array $refused = [], ?string $mark = null): string
{
    $t = totals($cart);
    $lines = '';
    foreach ($cart->get_cart() as $key => $line) {
        $product = $line['data'] ?? null;
        if (! $product instanceof \WC_Product) {
            continue;
        }
        // A line Place order could not cover (C1 ck-stock-failure): its sentence under the name, never a figure.
        $kind = (string) ($marked[(string) $key] ?? '');
        $why = 'unavailable' === $kind ? __('This item is out of stock.', 'mizzey-site') : ('quantity' === $kind ? __('We do not have that many. Please lower the quantity.', 'mizzey-site') : '');
        // As the board draws a line (US2.2): the name, its options, then the price with the price of one when there
        // are more than one and any struck old price, and the quantity at the row's end. The cart's own words and rules.
        $qty = (int) $line['quantity'];
        $total = line_total($line, $cart);
        $each = $total / max(1, $qty);
        $regular = regular_each($product, $cart);
        $options = options($line);
        $under = $qty > 1
            /* translators: %s: the price of one, such as EGP 1,750. */
            ? element('span', ['class' => 'mizzey-cart__each'], sprintf(esc_html__('%s each', 'mizzey-site'), money($each)))
            : '';
        if ($regular > $each + 0.004) {
            $under .= element('s', ['class' => 'mizzey-cart__was'], element('span', ['class' => 'mizzey-visually-hidden'], esc_html__('Was', 'mizzey-site')) . ' ' . money($regular * $qty));
        }
        $lines .= element('li', ['class' => 'mizzey-checkout__line' . ('' !== $kind ? ' is-short' : '') . ('unavailable' === $kind ? ' is-gone' : '')],
            element('span', ['class' => 'mizzey-checkout__line-tile'], $product->get_image('woocommerce_gallery_thumbnail', ['class' => 'mizzey-checkout__line-image', 'alt' => '', 'loading' => 'lazy']))
            . element('span', ['class' => 'mizzey-checkout__line-text'],
                element('span', ['class' => 'mizzey-checkout__line-name'], esc_html($product->get_title()))
                . ('' !== $options ? element('span', ['class' => 'mizzey-checkout__line-options'], esc_html($options)) : '')
                . ('' !== $why ? element('span', ['class' => 'mizzey-checkout__line-why'], icon('alert', ['size' => 16]) . element('span', [], esc_html($why))) : '')
                . element('span', ['class' => 'mizzey-checkout__line-row'],
                    element('span', ['class' => implode(' ', ['mizzey-cart__prices', 'mizzey-checkout__line-prices'])], element('span', ['class' => implode(' ', ['mizzey-cart__price', 'mizzey-checkout__line-price'])], money($total)) . $under)
                    /* translators: %d: how many of this product the order holds */
                    . element('span', ['class' => 'mizzey-checkout__line-qty'], esc_html(sprintf(__('Qty %d', 'mizzey-site'), $qty))))));
    }
    $rows = row(__('Subtotal', 'mizzey-site'), money($t['subtotal']), 'mizzey-cart__sum--subtotal');
    if ($t['saved'] > 0) {
        $rows .= row(_x('Saved on offers', 'checkout summary', 'mizzey-site'), money($t['saved'], true), 'mizzey-cart__sum--saved');
    }
    foreach ($t['codes'] as $code => $amount) {
        if ($amount > 0) {
            /* translators: 1: "Discount"; 2: the discount code, as in "Discount, SAVE10". Only the comma is translated. */
            $label = sprintf(esc_html_x('%1$s, %2$s', 'discount row and its code', 'mizzey-site'), esc_html__('Discount', 'mizzey-site'), element('bdi', ['dir' => 'ltr'], esc_html(wc_strtoupper((string) $code))));
            $rows .= row($label, money($amount, true), 'mizzey-cart__sum--saved', true);
        }
    }
    foreach ($t['offers'] as [$name, $amount]) {
        if ($amount > 0) {
            $rows .= row($name, money($amount, true), 'mizzey-cart__sum--saved');
        }
    }
    [$value, $class, $sentence] = delivery();
    // Its sentence belongs to the row: under it and above the Total's line, on every step.
    $rows .= element('div', ['class' => implode(' ', array_filter(['mizzey-cart__sum', 'mizzey-checkout__sum-delivery', $class]))], element('dt', [], esc_html__('Delivery', 'mizzey-site')) . element('dd', [], $value)
        . ('' !== $sentence ? element('dd', ['class' => 'mizzey-checkout__later'], $sentence) : ''));
    // The code box is the cart's (072); without a script its form and its remove link come back to the checkout.
    $code = str_replace(esc_url(wc_get_cart_url()), esc_url(wc_get_checkout_url()), codes($cart, $t));
    // Without a script the code form says which step it came from, so the page comes back on that step (S2).
    $code = preg_replace('~(<form\b[^>]*class="mizzey-cart__code-form"[^>]*>)~', '$1' . element('input', ['type' => 'hidden', 'name' => 'step', 'value' => $step]), $code, 1) ?? $code;
    if (isset($refused['error'])) {
        $code = str_replace(code_field('', ''), code_field(wc_strtoupper((string) $refused['code']), (string) $refused['error']), $code);
        // The form open with the sentence under its field; "Have a code?" put away, as when it is pressed.
        $code = preg_replace('~(<form\b[^>]*class="mizzey-cart__code-form"[^>]*?)\shidden~', '$1', $code, 1) ?? $code;
        $code = preg_replace_callback('~<button\b[^>]*class="mizzey-cart__code-toggle"~', static fn (array $m): string => implode(' ', [$m[0], 'hidden']), $code, 1) ?? $code;
    }

    return element('aside', ['class' => 'mizzey-checkout__summary', 'aria-labelledby' => 'mizzey-checkout-summary-title'],
        element('h2', ['class' => 'mizzey-checkout__summary-title', 'id' => 'mizzey-checkout-summary-title'], esc_html__('Order summary', 'mizzey-site'))
        . element('ul', ['class' => 'mizzey-checkout__lines'], $lines)
        . $code
        . element('dl', ['class' => 'mizzey-cart__sums'], $rows . row(__('Total', 'mizzey-site'), money(total($cart)), 'mizzey-cart__sum--total'))
        // The mark of these figures, which Place order sends back (FR-004): drawn with them, so never one without the other.
        . review_mark($cart, $mark)
        . place($ready));
}

/** The mark of the order the summary shows (FR-004), of the cart as it is now unless one is kept. */
function review_mark(\WC_Cart $cart, ?string $kept = null): string
{
    return element('input', ['type' => 'hidden', 'name' => ReviewMark::KEY, 'value' => $kept ?? ReviewMark::of($cart), 'form' => 'mizzey-checkout-place-form']);
}

/**
 * Without a script, the mark a refused Place order sent, printed again: the shopper reviewed that order, so a total that
 * moved meanwhile is said at the next press. Null, a new mark, for "Your order changed" and any other page.
 *
 * @param array<string,mixed> $refused
 */
function sent_mark(array $refused): ?string
{
    if (! isset($_POST['_mizzey_place']) || 'changed' === ($refused['state'] ?? '')) { // phpcs:ignore WordPress.Security.NonceVerification -- CheckoutPayment::place() verified it.
        return null;
    }
    $sent = $_POST[ReviewMark::KEY] ?? ''; // phpcs:ignore WordPress.Security -- Printed only as the 64 hex digits it must be.

    return is_string($sent) && preg_match('/^[0-9a-f]{64}$/D', $sent) ? $sent : '';
}

/** Place order: disabled with the sentence that says why until Review, then it places the order in place. */
function place(bool $ready = false): string
{
    return element('div', ['class' => 'mizzey-checkout__place'],
        classed_button(button(['label' => __('Place order', 'mizzey-site'), 'size' => 'large', 'block' => true, 'disabled' => ! $ready, 'type' => 'submit', 'attrs' => ['aria-describedby' => $ready ? null : 'mizzey-checkout-wait', 'data-checkout-wait' => 'mizzey-checkout-wait', 'data-checkout-place' => '', 'form' => 'mizzey-checkout-place-form']]), 'mizzey-checkout__place-button')
        . element('p', ['class' => 'mizzey-checkout__wait', 'id' => 'mizzey-checkout-wait', 'hidden' => $ready], esc_html__('Finish the steps to place your order.', 'mizzey-site')));
}

/** The phone's fixed bar: the total and Place order. */
function bar(\WC_Cart $cart, bool $ready = false): string
{
    return element('div', ['class' => 'mizzey-checkout-bar'],
        element('span', ['class' => 'mizzey-checkout-bar__sum'],
            element('span', ['class' => 'mizzey-checkout-bar__label'], esc_html__('Total', 'mizzey-site'))
            . element('span', ['class' => 'mizzey-checkout-bar__amount'], money(total($cart))))
        . classed_button(button(['label' => __('Place order', 'mizzey-site'), 'disabled' => ! $ready, 'type' => 'submit', 'attrs' => ['aria-describedby' => $ready ? null : 'mizzey-checkout-bar-wait', 'data-checkout-wait' => 'mizzey-checkout-bar-wait', 'data-checkout-place' => '', 'form' => 'mizzey-checkout-place-form']]), 'mizzey-checkout-bar__place')
        . element('p', ['class' => 'mizzey-checkout-bar__wait', 'id' => 'mizzey-checkout-bar-wait', 'hidden' => $ready], esc_html__('Finish the steps to place your order.', 'mizzey-site')));
}

/**
 * The phone's disclosure above the steps, as drawn (ckp-2): the bag, "Order summary, N items" with its chevron after it,
 * and the total at the end; it opens the summary in place.
 */
function disclosure(\WC_Cart $cart): string
{
    $count = (int) $cart->get_cart_contents_count();

    return element('button', ['type' => 'button', 'class' => 'mizzey-checkout__disclosure', 'aria-expanded' => 'false', 'aria-controls' => 'mizzey-checkout-summary', 'data-checkout-disclosure' => ''],
        /* translators: %d: how many items the order holds */
        icon('bag', ['size' => 20])
        . element('span', ['class' => 'mizzey-checkout__disclosure-label'], esc_html(sprintf(_n('Order summary, %d item', 'Order summary, %d items', $count, 'mizzey-site'), $count)))
        . icon('down', ['size' => 20, 'class' => 'mizzey-checkout__disclosure-chevron'])
        . element('span', ['class' => 'mizzey-checkout__disclosure-total'], money(total($cart))));
}

/**
 * The recovery frame above the steps (C1 ck-validation server_error, ck-stock-failure, ck-erp-unavailable,
 * ck-payment-handoff provider_unavailable and timeout): the title, the sentence and the way on; Place order fills it.
 * An order held back is the clock and a status; only a failure is red, the alert mark and an alert (red over the held
 * tone, which stays under it for the next answer the script writes).
 */
function problem(array $frame = []): string
{
    // Without script a refused Place order comes back as a page with its frame shown; the terms one is said at the box.
    $state = (string) ($frame['state'] ?? '');
    $shown = '' !== $state && 'terms' !== $state;

    $role  = (string) ($frame['role'] ?? 'status');
    $way   = (string) ($frame['way'] ?? '');

    return element('div', ['class' => 'mizzey-notice mizzey-notice--warning' . ('alert' === $role ? ' mizzey-notice--error' : '') . ' mizzey-checkout__problem', 'role' => $role, 'tabindex' => '-1', 'hidden' => ! $shown, 'data-checkout-problem' => $shown ? $state : ''],
        element('span', ['class' => 'mizzey-notice__icon', 'aria-hidden' => 'true'], icon('clock', ['size' => 20]) . icon('alert', ['size' => 20]))
        . element('div', ['class' => 'mizzey-notice__text' . ' mizzey-checkout__problem-text'],
            element('strong', ['class' => 'mizzey-checkout__problem-title', 'data-checkout-problem-title' => ''], $shown ? esc_html((string) ($frame['title'] ?? '')) : '')
            . element('p', ['class' => 'mizzey-checkout__problem-body', 'data-checkout-problem-body' => ''], $shown ? esc_html((string) ($frame['text'] ?? '')) : '')
            . element('a', ['class' => 'mizzey-checkout__problem-link', 'href' => esc_url(wc_get_cart_url()), 'hidden' => 'cart' !== $way, 'data-checkout-problem-cart' => ''], esc_html__('Go to your cart', 'mizzey-site'))
            // The way to another method only when one can take a payment now (FR-006).
            . (CheckoutPayment::another((string) (WC()->session ? WC()->session->get(CheckoutPayment::CHOSEN, '') : '') ?: PayTabsProvider::ID)
                ? element('a', ['class' => 'mizzey-checkout__problem-link', 'href' => esc_url(add_query_arg('step', 'payment', wc_get_checkout_url())), 'hidden' => 'method' !== $way, 'data-checkout-problem-method' => ''], esc_html__('Choose another payment method', 'mizzey-site'))
                : '')));
}

/** A done step, as the Address one is drawn: a tick, its title, one line and Change. */
function done(string $step, string $title, string $line, bool $hidden): string
{
    return element('div', ['class' => implode(' ', ['mizzey-checkout__done', 'mizzey-checkout__done--' . $step]), 'data-checkout-done-step' => $step, 'hidden' => $hidden],
        element('span', ['class' => 'mizzey-checkout__number' . ' is-done', 'aria-hidden' => 'true'], icon('check', ['size' => 16]))
        . element('div', ['class' => 'mizzey-checkout__done-text'],
            element('h2', ['class' => 'mizzey-checkout__done-title'], esc_html($title))
            . element('p', ['class' => 'mizzey-checkout__done-line', 'dir' => 'auto', 'data-checkout-done-line' => $step], esc_html($line)))
        . element('a', ['class' => 'mizzey-checkout__change', 'href' => esc_url(add_query_arg('step', $step, wc_get_checkout_url())), 'data-checkout-change-step' => $step], esc_html__('Change', 'mizzey-site')));
}

/** The chosen delivery on one line, as the board's done line: its name, its time when staff gave one, its cost. */
function shipping_line(): string
{
    foreach (CheckoutShipping::options()['methods'] as $m) {
        if ($m['chosen']) {
            return method_line($m);
        }
    }

    return '';
}

/**
 * One delivery as the done line says it (C1 ck-shipping-method done: "Standard, estimated 2 to 4 days, free").
 *
 * @param array<string,mixed> $m
 */
function method_line(array $m): string
{
    $cost = (float) $m['cost'] <= 0.0 ? _x('free', 'delivery cost inside a sentence', 'mizzey-site') : html_entity_decode(wp_strip_all_tags(money((float) $m['cost'])), ENT_QUOTES, 'UTF-8');
    $days = (string) ($m['days'] ?? '');
    if ('' !== $days) {
        /* translators: 1: the delivery method, as in "Standard delivery"; 2: the delivery time staff wrote, as in "2 to 4 days"; 3: its cost, as in "EGP 60" or "free" */
        return sprintf(__('%1$s, estimated %2$s, %3$s', 'mizzey-site'), (string) $m['name'], $days, $cost);
    }

    /* translators: 1: the delivery method, as in "Standard delivery"; 2: its cost, as in "EGP 60" or "free" */
    return sprintf(__('%1$s, %2$s', 'mizzey-site'), (string) $m['name'], $cost);
}

/** The chosen payment method's name. */
function payment_line(): string
{
    foreach (CheckoutPayment::methods() as $m) {
        if ($m['chosen']) {
            return $m['name'];
        }
    }

    return '';
}

/**
 * The Payment step (C1 ck-payment-method): the methods staff switched on as radio cards, one not able to take a
 * payment now dimmed, the notice when none can, and Continue to review. Without script the form posts to
 * CheckoutPayment and the server answers with the same rules.
 */
function payment(bool $shown, string $named = ''): string
{
    $methods = CheckoutPayment::methods();
    $title = element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => implode(' ', ['mizzey-checkout__number', 'is-current']), 'aria-hidden' => 'true'], '3') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-checkout-payment-title', 'tabindex' => '-1'], esc_html__('Payment', 'mizzey-site')));
    $said = CheckoutPayment::$answer && 200 !== CheckoutPayment::$answer['status'] && isset($_POST['_mizzey_payment']) && 'shipping' !== (CheckoutPayment::$answer['body']['state'] ?? '') ? (string) (CheckoutPayment::$answer['body']['message'] ?? '') : $named; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $said = '' !== $said ? element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'data-checkout-said' => ''], said($said)) : '';
    $cards = '';
    foreach ($methods as $m) {
        $cards .= element('label', ['class' => 'mizzey-checkout__method' . ($m['usable'] ? '' : ' is-unavailable' . ($m['said'] ? ' is-refused' : ''))],
            element('input', ['type' => 'radio', 'name' => 'method', 'value' => $m['id'], 'class' => 'mizzey-checkout__method-input', 'checked' => $m['chosen'], 'disabled' => ! $m['usable']])
            . element('span', ['class' => 'mizzey-checkout__method-dot', 'aria-hidden' => 'true'])
            // The drawn 24 mark of the method, 12 after the radio (C1-Checkout, Payment).
            . (isset([PayTabsProvider::ID => 1, CheckoutPayment::COD => 1][$m['id']]) ? element('span', ['class' => 'mizzey-checkout__method-icon', 'aria-hidden' => 'true'], icon(PayTabsProvider::ID === $m['id'] ? 'card' : 'cash', ['size' => 24])) : '')
            . element('span', ['class' => 'mizzey-checkout__method-text'],
                element('span', ['class' => 'mizzey-checkout__method-name'], esc_html($m['name']))
                . element('span', ['class' => 'mizzey-checkout__method-estimate', 'id' => $m['usable'] ? null : 'mizzey-method-' . $m['id']], esc_html($m['usable'] ? $m['line'] : ($m['said'] ?: __('Not available at the moment.', 'mizzey-site'))))));
    }
    if (! in_array(true, array_column($methods, 'usable'), true)) {
        // Cash on delivery refused to this shopper says so (CheckoutPayment::methods), and never "try again later".
        $refused = implode('', array_column($methods, 'said'));
        $inner = $cards . element('div', ['class' => 'mizzey-checkout__no-method', 'role' => 'status'],
            element('span', ['class' => 'mizzey-checkout__no-method-icon', 'aria-hidden' => 'true'], icon('info', ['size' => 20]))
            . element('span', ['class' => 'mizzey-checkout__no-method-text'],
                element('strong', [], esc_html($refused ?: __('Payment isn’t available at the moment.', 'mizzey-site')))
                . ($refused ? '' : element('span', [], esc_html__('Your cart and your details are kept. Please try again later.', 'mizzey-site')))
                . element('span', [], esc_html__('Place order is blocked until payment is available.', 'mizzey-site'))));
    } else {
        // A screen reader skips a switched off option, so the group is described by the line that says why.
        $off = array_map(static fn (array $m): string => 'mizzey-method-' . $m['id'], array_filter($methods, static fn (array $m): bool => ! $m['usable']));
        $inner = element('div', ['class' => 'mizzey-checkout__methods', 'role' => 'radiogroup', 'aria-label' => __('Payment method', 'mizzey-site'), 'aria-describedby' => $off ? implode(' ', $off) : null], $cards)
            . classed_button(button(['label' => __('Continue to review', 'mizzey-site'), 'type' => 'submit', 'size' => 'large', 'block' => true, 'attrs' => ['data-checkout-to-review' => '', 'data-mizzey-busy' => __('Checking', 'mizzey-site')]]), 'mizzey-checkout__continue');
    }

    return element('section', ['class' => implode(' ', ['mizzey-checkout__section', 'mizzey-checkout__payment']), 'data-checkout-payment' => '', 'aria-labelledby' => 'mizzey-checkout-payment-title', 'hidden' => ! $shown],
        $title . $said
        . element('form', ['class' => 'mizzey-checkout__payment-form', 'method' => 'post', 'action' => esc_url(wc_get_checkout_url()), 'novalidate' => true, 'data-checkout-payment-form' => ''],
            element('input', ['type' => 'hidden', 'name' => '_mizzey_payment', 'value' => wp_create_nonce(CheckoutPayment::NONCE)]) . $inner));
}

/** The terms page and the privacy page, in this language. @return array{0:string,1:string} */
function legal(): array
{
    $terms = function_exists('wc_terms_and_conditions_page_id') ? (int) wc_terms_and_conditions_page_id() : 0;
    $terms = $terms > 0 ? (int) apply_filters('wpml_object_id', $terms, 'page', true) : 0;

    return [$terms > 0 ? (string) get_permalink($terms) : '', (string) get_privacy_policy_url()];
}

/**
 * The Review step (C1 ck-review-place-order): what to check, the order note, and the terms box Place order needs. The items and the
 * totals are the summary's; the address, delivery and payment are the done steps above.
 */
function review(bool $shown, string $unticked = '', bool $ticked = false): string
{
    [$terms, $privacy] = legal();
    $title = element('div', ['class' => 'mizzey-checkout__section-head'], element('span', ['class' => implode(' ', ['mizzey-checkout__number', 'is-current', 'is-final']), 'aria-hidden' => 'true'], '4') . element('h2', ['class' => 'mizzey-checkout__section-title', 'id' => 'mizzey-checkout-review-title', 'tabindex' => '-1'], esc_html__('Review', 'mizzey-site')));
    // Both links open the terms popup on the tab of their page (the owner's ruling of 20 December 2026); without
    // script they open the page itself.
    $links = ('' !== $terms ? element('a', ['class' => 'mizzey-checkout__legal-link', 'href' => esc_url($terms), 'target' => '_blank', 'rel' => 'noopener', 'data-mizzey-policies' => 'terms'], esc_html__('Read the terms and conditions', 'mizzey-site')) : '')
        . ('' !== $privacy ? element('a', ['class' => 'mizzey-checkout__legal-link', 'href' => esc_url($privacy), 'target' => '_blank', 'rel' => 'noopener', 'data-mizzey-policies' => 'privacy'], esc_html__('Read the privacy policy', 'mizzey-site')) : '');
    // A signed-in shopper whose consent to the current versions of both pages is recorded ticks the box directly.
    $recorded = is_user_logged_in() && class_exists(RegistrationForm::class) && RegistrationForm::recorded(get_current_user_id());

    return element('section', ['class' => implode(' ', ['mizzey-checkout__section', 'mizzey-checkout__review']), 'data-checkout-review' => '', 'aria-labelledby' => 'mizzey-checkout-review-title', 'hidden' => ! $shown],
        $title
        . element('p', ['class' => 'mizzey-checkout__review-intro'], esc_html__('Check your address, delivery and payment above, and your items in the summary. Then place your order.', 'mizzey-site'))
        // Place order (the summary's and the bar's) submits this form; with a script the page places the order in place.
        . element('form', ['class' => 'mizzey-checkout__place-form', 'id' => 'mizzey-checkout-place-form', 'method' => 'post', 'action' => esc_url(wc_get_checkout_url()), 'novalidate' => true, 'data-checkout-place-form' => ''],
            element('input', ['type' => 'hidden', 'name' => '_mizzey_place', 'value' => wp_create_nonce(CheckoutPayment::PLACE)])
            . note()
            . element('div', ['class' => 'mizzey-checkout__terms' . ('' !== $unticked ? ' is-error' : ''), 'data-checkout-terms' => '', 'data-checkout-terms-recorded' => $recorded],
                element('label', ['class' => 'mizzey-checkout__terms-label'],
                    element('input', ['type' => 'checkbox', 'class' => 'mizzey-checkout__terms-box', 'name' => 'terms', 'value' => 'yes', 'checked' => $ticked, 'aria-describedby' => 'mizzey-checkout-terms-message', 'aria-invalid' => '' !== $unticked ? 'true' : null])
                    . element('span', [], esc_html__('I agree to the terms and conditions and the privacy policy.', 'mizzey-site')))
                . element('span', ['class' => 'mizzey-field__message', 'id' => 'mizzey-checkout-terms-message', 'data-checkout-terms-message' => ''], esc_html($unticked))
                . ('' !== $links ? element('p', ['class' => 'mizzey-checkout__legal'], $links) : ''))
            // Guest checkout's invisible bot check (spec 070 FR-001); Place order asks it for a token. Signed in, none.
            . (is_user_logged_in() ? '' : Turnstile::slot('checkout')))
        . element('template', ['data-checkout-busy' => ''], button(['label' => __('Place order', 'mizzey-site'), 'busy' => true, 'busy_label' => __('Placing your order', 'mizzey-site')])));
}

/** The secure payment page is opening (C1 ck-payment-handoff): the page gives way to this until the browser leaves. */
function handoff(): string
{
    return element('section', ['class' => 'mizzey-checkout__handoff', 'id' => 'mizzey-checkout-handoff', 'tabindex' => '-1', 'data-checkout-handoff' => '', 'hidden' => true, 'role' => 'status', 'aria-live' => 'polite'],
        \MizzeySite\Theme\Components\loader(['label' => __('Working', 'mizzey-site')])
        . element('h2', ['class' => 'mizzey-checkout__handoff-title'], esc_html__('Taking you to the secure payment page', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-checkout__handoff-text'], esc_html__('Keep this page open. It takes a few seconds.', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-checkout__handoff-order', 'data-checkout-handoff-order' => ''], ''));
}

/**
 * The card return page while the order is not paid (C1 ck-payment-failed): failed, cancelled, or still waiting for
 * the payment page's answer. The cart is kept (CheckoutPayment::keepCart); Try again and Pay now open a new payment
 * page for the same order, Choose another method returns to the Payment step.
 */
function returned(\WC_Order $order): string
{
    $outcome = CheckoutPayment::outcome($order);
    $retry = static fn (string $label): string => element('form', ['class' => 'mizzey-return__form', 'method' => 'post', 'action' => esc_url($order->get_checkout_order_received_url()), 'data-return-retry' => '', 'data-failed' => __('That did not work. Please try again.', 'mizzey-site')],
        element('input', ['type' => 'hidden', 'name' => '_mizzey_retry', 'value' => wp_create_nonce(CheckoutPayment::RETRY)])
        . button(['label' => $label, 'type' => 'submit', 'size' => 'large', 'block' => true]));
    /* translators: 1: the order number, as in "10482"; 2: the order's status, as in "Pending payment" */
    $status = sprintf(__('Order #%1$s · Status: %2$s', 'mizzey-site'), $order->get_order_number(), \MizzeySite\Orders\CustomerStatus::get($order->get_status())['label']);
    $other = element('a', ['class' => 'mizzey-button mizzey-button--secondary mizzey-button--large mizzey-button--block', 'href' => esc_url(add_query_arg('step', 'payment', wc_get_checkout_url()))], element('span', ['class' => 'mizzey-button__label'], esc_html__('Choose another method', 'mizzey-site')));
    $cart = element('a', ['class' => 'mizzey-return__link', 'href' => esc_url(wc_get_cart_url())], esc_html__('Go to your cart', 'mizzey-site'));
    // A refused Try again or Pay now says why here: filled by the server without script, in place with it.
    $refused = CheckoutPayment::$answer && 200 !== CheckoutPayment::$answer['status'];
    $said = element('p', ['class' => 'mizzey-checkout__said', 'role' => 'alert', 'data-return-said' => '', 'hidden' => ! $refused], $refused ? esc_html((string) (CheckoutPayment::$answer['body']['message'] ?? '')) : '');
    if ('failed' === $outcome) {
        // Another method only when the Payment step has one that can take a payment now (FR-006).
        $frame = CheckoutPayment::another(PayTabsProvider::ID)
            ? [__('The payment did not go through', 'mizzey-site'), __('No money was taken. Your cart and your address are saved. Try again, or pay another way.', 'mizzey-site'), '', $retry(_x('Try again', 'payment failed', 'mizzey-site')) . $other]
            : [__('The payment did not go through', 'mizzey-site'), __('No money was taken. Your cart and your address are saved. Try again.', 'mizzey-site'), '', $retry(_x('Try again', 'payment failed', 'mizzey-site'))];
    } elseif ('cancelled' === $outcome) {
        $frame = [__('You cancelled the payment', 'mizzey-site'), __('Your order is saved but not paid. Pay now to complete it, or leave it: nothing has been charged.', 'mizzey-site'), $status, $retry(__('Pay now', 'mizzey-site')) . $cart];
    } else {
        $check = element('a', ['class' => 'mizzey-button mizzey-button--secondary mizzey-button--large mizzey-button--block', 'href' => esc_url($order->get_checkout_order_received_url()), 'data-return-check' => ''], element('span', ['class' => 'mizzey-button__label'], esc_html__('Check again', 'mizzey-site')));
        $frame = [__('We’re still confirming your payment', 'mizzey-site'), __('We haven’t received a confirmed result for this order yet. Please don’t pay again. We’ll email you as soon as it’s confirmed.', 'mizzey-site'), $status, $check];
    }
    // Confirming your payment (ckp-11, ckp-63, ckd-35): no card, the white 80 disc holding the three marks, the title,
    // the sentence and the order box.
    $verifying = element('div', ['class' => 'mizzey-pay__frame is-confirming', 'data-return-verifying' => '', 'hidden' => true, 'role' => 'status'],
        element('span', ['class' => 'mizzey-pay__disc', 'aria-hidden' => 'true'], \MizzeySite\Theme\Components\loader(['label' => __('Working', 'mizzey-site')]))
        . element('h1', ['class' => 'mizzey-pay__frame-title', 'tabindex' => '-1'], esc_html__('Confirming your payment…', 'mizzey-site'))
        . element('p', ['class' => 'mizzey-pay__frame-text'], esc_html__('We’re waiting for the secure payment page to confirm. Please don’t pay again or close this page.', 'mizzey-site'))
        // The order it is confirming, as drawn (C1 verifying_return, US5.1): its number and its total.
        . element('dl', ['class' => 'mizzey-return__order', 'data-return-order' => ''],
            element('div', ['class' => 'mizzey-return__order-part'],
                element('dt', [], esc_html_x('Order', 'order number label', 'mizzey-site'))
                // The number sign and the number, as the handoff frame writes it; nothing in it to translate.
                . element('dd', [], esc_html('#' . $order->get_order_number())))
            . element('div', ['class' => implode(' ', ['mizzey-return__order-part', 'mizzey-return__order-part--total'])],
                element('dt', [], esc_html__('Total', 'mizzey-site'))
                . element('dd', [], money((float) $order->get_total())))));

    return element('div', ['class' => 'mizzey-checkout mizzey-return'],
        head()
        . element('template', ['data-checkout-offline' => ''], \MizzeySite\Theme\Components\offline_line())
        // Check again draws this part again in place; the header and the footer keep their own bindings.
        . element('div', ['class' => 'mizzey-return__page', 'data-return' => $outcome],
            // The pay page's frame and 80 disc (ckd-4, ckd-38, ckd-40): a cross for failed, the circled i for cancelled, a clock
            // for a result not yet confirmed; the disc shakes once.
            element('div', ['class' => 'mizzey-pay__frame is-' . $outcome, 'data-return-frame' => ''],
                element('span', ['class' => 'mizzey-pay__disc', 'aria-hidden' => 'true'], icon(['failed' => 'close', 'cancelled' => 'info'][$outcome] ?? 'clock', ['size' => 40]))
                . element('h1', ['class' => 'mizzey-pay__frame-title', 'tabindex' => '-1'], esc_html($frame[0]))
                . element('p', ['class' => 'mizzey-pay__frame-text'], esc_html($frame[1]))
                . ('' !== $frame[2] ? element('p', ['class' => 'mizzey-return__status'], esc_html($frame[2])) : '')
                . $said
                . element('div', ['class' => 'mizzey-pay__actions'], $frame[3]))
            . $verifying)
        . \MizzeySite\Theme\CompactFooter\footer());
}

/**
 * The summary, the bar and the disclosure drawn again for a refused Place order, the lines it could not cover marked,
 * the Shipping step, whose cost may be what changed, and the closed Payment step, whose methods may be what refused it.
 * An item WooCommerce dropped is said in the page's own answer; without a script render() says it, and with the cart
 * empty the cart page does.
 *
 * @param mixed $parts
 * @param mixed $cart
 * @param array<string,string> $lines
 * @param string $state The refusal's: the terms and a step's own are said there, any other in the frame (problem()).
 * @return mixed
 */
function parts($parts, $cart, array $lines = [], string $state = '')
{
    if (! $cart instanceof \WC_Cart) {
        return $parts;
    }
    $cart->calculate_totals();
    // Sent only when there is one to say, so an earlier sentence stays where it is read.
    $left = '1' === ($_SERVER['HTTP_X_MIZZEY_CHECKOUT'] ?? '') && ! $cart->is_empty() ? left_out(! in_array($state, ['terms', 'address', 'shipping', 'payment'], true)) : '';

    return ['summary' => summary($cart, $lines, true), 'bar' => bar($cart, true), 'disclosure' => disclosure($cart), 'shipping' => shipping(false), 'payment' => payment(false)]
        + ('' === $left ? [] : ['left_out' => $left]);
}

/**
 * A discount code or a delivery method refused to the checkout page (X-Mizzey-Checkout), by WooCommerce or by a limit,
 * is served as a 200 that carries the refusal and its status in `mizzey_refused`: the page says it in place, and the
 * browser writes no failed request in its console. It is the last word on the answer: the request is checked, counted
 * and worded before (specs/072), and Retry-After stays. Every other request keeps its status, and so do Place order
 * (/checkout) and a failed nonce (401, 403) (specs/074 FR-022).
 */
function code_refused($response, $server, \WP_REST_Request $request)
{
    if ('1' !== $request->get_header('X-Mizzey-Checkout') || ! $response instanceof \WP_REST_Response || ! in_array($response->get_status(), [400, 429], true)
        || ! preg_match('~^/wc/store/v1/cart/(?:(?:apply|remove)-coupon|select-shipping-rate)/?$~', $request->get_route())) {
        return $response;
    }
    $response->set_data((array) $response->get_data() + ['mizzey_refused' => $response->get_status()]);
    $response->set_status(200);
    // A limit's refusal is answered before WooCommerce, which would have said no-store; nothing may keep it.
    $response->header('Cache-Control', 'no-store');

    return $response;
}

/**
 * The checkout's in-place answers: a Store API cart write sent with X-Mizzey-Checkout (choosing a method, the code)
 * comes back with the summary, the bar, the disclosure and the Shipping step as the server now works them out. The cart
 * read again after a step also brings the closed Payment step, for the phone and email saved by then.
 */
function fragment($response, $handler, \WP_REST_Request $request)
{
    if ('1' !== $request->get_header('X-Mizzey-Checkout') || ! $response instanceof \WP_REST_Response || $response->get_status() >= 400
        || ! preg_match('~^/wc/store/v1/cart(?:/(?:select-shipping-rate|apply-coupon|remove-coupon))?/?$~', $request->get_route())
        || ! function_exists('WC') || ! WC()->cart) {
        return $response;
    }
    $cart = WC()->cart;
    $cart->calculate_totals();
    $response->set_data((array) $response->get_data() + ['mizzey_checkout' => [
        'summary' => summary($cart), 'bar' => bar($cart), 'disclosure' => disclosure($cart), 'shipping' => shipping(true),
    ] + (preg_match('~/cart/?$~', $request->get_route()) ? ['payment' => payment(false)] : [])]);

    return $response;
}
