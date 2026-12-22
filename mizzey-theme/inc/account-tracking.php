<?php
/**
 * ac-tracking, C1-Account boards (specs/069 slice 5, ACCT-07).
 * Only the status components and slice 4's existing tracking block may disclose order data here.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\AccountTracking;

use MizzeySite\Accounts\TrackOrder;
use MizzeySite\Security\Turnstile;
use function MizzeySite\Theme\AccountHub\order_number;
use function MizzeySite\Theme\AccountOrder\tracking;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Icons\icon;
use function MizzeySite\Theme\OrderStatus\status_label;
use function MizzeySite\Theme\OrderStatus\status_timeline;

defined('ABSPATH') || exit;

function register(): void
{
    // The same page and shortcode in both languages; the native handler must not also render its order details.
    add_shortcode('woocommerce_order_tracking', __NAMESPACE__ . '\\page');
}
add_action('init', __NAMESPACE__ . '\\register', 20);

function page(): string
{
    $answer = TrackOrder::current();
    $live = element('span', ['class' => 'mizzey-visually-hidden', 'role' => 'status', 'aria-live' => 'polite',
        'aria-atomic' => 'true', 'data-mizzey-tracking-announcement' => true], '');
    return element('div', ['class' => 'mizzey-tracking', 'data-mizzey-tracking' => true], breadcrumbs()
        . element('div', ['data-mizzey-tracking-result' => true], content($answer)) . $live
        . element('template', ['data-mizzey-tracking-offline' => true], failure_notice(true))
        . element('template', ['data-mizzey-tracking-empty' => true], lookup_form([
            'failed' => false, 'errors' => [], 'values' => ['orderid' => '', 'order_email' => '']])));
}

function breadcrumbs(): string
{
    return element('nav', ['class' => 'mizzey-tracking__crumbs', 'aria-label' => __('Breadcrumb', 'mizzey-site')],
        element('a', ['href' => esc_url((string) apply_filters('wpml_home_url', home_url('/')))], esc_html__('Home', 'mizzey-site'))
        . element('span', ['aria-hidden' => 'true'], '/')
        . element('span', ['aria-current' => 'page'], esc_html__('Track your order', 'mizzey-site')));
}

/** Shared by the fetch response and the ordinary POST, with exactly one h1 in either state. */
function content(array $answer): string
{
    if ($answer['order'] instanceof \WC_Order) {
        return found($answer['order']);
    }
    return lookup_form($answer);
}

function found(\WC_Order $order): string
{
    $head = element('div', ['class' => 'mizzey-tracking__head'],
        element('h1', ['class' => 'mizzey-tracking__title', 'tabindex' => '-1', 'data-mizzey-tracking-focus' => true, 'autofocus' => true], order_number($order))
        . status_label($order, true));
    $route = status_timeline($order);
    $actions = link_to_account(__('Sign in to see the whole order', 'mizzey-site'))
        . element('a', ['href' => esc_url((string) get_permalink()), 'data-mizzey-track-another' => true], esc_html__('Track another order', 'mizzey-site'));
    return element('div', ['class' => 'mizzey-tracking__found'], $head
        . ('' === $route ? '' : element('div', ['class' => 'mizzey-tracking__timeline'], $route))
        . tracking($order) . element('div', ['class' => 'mizzey-tracking__actions'], $actions));
}

function link_to_account(string $label): string
{
    // A generic account route: no link to this order, no key and no email in any address.
    return element('a', ['href' => esc_url(wc_get_page_permalink('myaccount'))], esc_html($label));
}

/** Past the limit (specs/070): when to come back, and never whether the order exists. */
function limited_message(): string
{
    return __('Too many attempts. Try again later.', 'mizzey-site');
}

/**
 * No match, the limit, a refused bot check (spec 070 FR-001: "Please try again."), or (offline) the request never
 * reached the store: only the first says the details were wrong.
 */
function failure_notice(bool $offline = false, bool $limited = false, bool $challenged = false): string
{
    $other = $offline ? __('We could not reach Mizzey. Check your connection and try again.', 'mizzey-site')
        : ($limited ? limited_message() : ($challenged ? __('Please try again.', 'mizzey-site') : ''));
    $text = '' !== $other ? element('strong', [], esc_html($other)) : (element('strong', [], esc_html__('We couldn’t find an order with these details.', 'mizzey-site'))
            . element('span', [], esc_html__('Check the order number and the email address, then try again.', 'mizzey-site')));
    return element('div', ['class' => implode(' ', ['mizzey-notice', 'mizzey-notice--error', 'mizzey-tracking__notice']),
        'tabindex' => '-1', 'data-mizzey-tracking-failure' => true, 'data-mizzey-tracking-focus' => true, 'autofocus' => true],
        element('span', ['class' => 'mizzey-notice__icon', 'aria-hidden' => 'true'], icon('alert', ['size' => 20]))
        . element('span', ['class' => 'mizzey-notice__text'], $text));
}

function lookup_form(array $answer): string
{
    $head = element('div', ['class' => 'mizzey-tracking__form-head'],
        element('h1', ['class' => 'mizzey-tracking__title'], esc_html__('Track your order', 'mizzey-site'))
        . element('p', [], esc_html__('Enter your order number and the email address you used for the order.', 'mizzey-site')));
    $fields = tracking_field('orderid', $answer) . tracking_field('order_email', $answer);
    $form = element('form', ['method' => 'post', 'action' => esc_url((string) get_permalink()), 'novalidate' => true,
        'data-mizzey-tracking-form' => true, 'class' => 'woocommerce-form-track-order'],
        '<input type="hidden" name="mizzey_track_order" value="1">'
        . wp_nonce_field(TrackOrder::NONCE, TrackOrder::NONCE_FIELD, false, false)
        . element('p', ['class' => 'mizzey-tracking__required'], esc_html__('All fields are required unless marked optional.', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-tracking__fields'], $fields)
        // The bot check's slot (spec 070 FR-001): empty until the shopper starts on the form, then Cloudflare's widget.
        . Turnstile::slot('track-order')
        . button(['label' => __('Track order', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'attrs' => ['data-mizzey-busy' => __('Checking', 'mizzey-site')]]));
    return element('div', ['class' => 'mizzey-tracking__form'], $head
        . element('div', ['data-mizzey-tracking-notice' => true], $answer['failed'] ? failure_notice(false, null !== ($answer['refused'] ?? null), ! empty($answer['challenged'])) : '')
        . $form . element('p', ['class' => 'mizzey-tracking__account'], esc_html__('Have an account?', 'mizzey-site')
            . link_to_account(__('Sign in to see all your orders', 'mizzey-site'))));
}

function tracking_field(string $name, array $answer): string
{
    $number = 'orderid' === $name;
    $html = field(['id' => $number ? 'mizzey-track-number' : 'mizzey-track-email', 'name' => $name,
        'label' => $number ? __('Order number', 'mizzey-site') : __('Email address', 'mizzey-site'),
        'type' => $number ? 'text' : 'email', 'autocomplete' => $number ? 'off' : 'email', 'dir' => 'ltr',
        'inputmode' => $number ? 'numeric' : null,
        'autofocus' => array_key_first($answer['errors']) === $name,
        'required' => true, 'value' => $answer['values'][$name], 'error' => $answer['errors'][$name] ?? '',
        'helper' => $number ? __('It’s in your order confirmation email.', 'mizzey-site') : '']);
    // The single polite region announces the answer. Per-field alerts would speak it again and compete for focus.
    return str_replace(' role="alert"', '', $html);
}

/** JSON goes to this page only, after the plugin ran the exact same server checks as a full POST. */
function reply(): void
{
    if (! TrackOrder::isPage() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ! isset($_POST['mizzey_track_order']) || ($_SERVER['HTTP_X_MIZZEY_TRACKING'] ?? '') !== '1') {
        return;
    }
    $answer = TrackOrder::current();
    $announcement = $answer['order'] instanceof \WC_Order ? __('Order found.', 'mizzey-site')
        : (null !== ($answer['refused'] ?? null) ? limited_message() : (! empty($answer['challenged']) ? __('Please try again.', 'mizzey-site')
            : (empty($answer['errors']) ? __('We couldn’t find an order with these details.', 'mizzey-site') : implode(' ', $answer['errors']))));
    wp_send_json(['html' => content($answer), 'announcement' => $announcement]);
}
add_action('template_redirect', __NAMESPACE__ . '\\reply', -9);

/** The shortcode owns the page heading and breadcrumb, including after an in-place answer. */
function page_title(string $html): string
{
    return TrackOrder::isPage() ? '' : $html;
}
add_filter('render_block_mizzey/page-title', __NAMESPACE__ . '\\page_title');

function body_classes(array $classes): array
{
    if (TrackOrder::isPage()) {
        $classes[] = 'mizzey-tracking-page';
    }
    return $classes;
}
add_filter('body_class', __NAMESPACE__ . '\\body_classes');

function assets(): void
{
    if (! TrackOrder::isPage()) {
        return;
    }
    // Load the existing block's styles without loading the order page's behaviour or any account data.
    $order = get_theme_file_path('assets/css/account-order.css');
    wp_enqueue_style('mizzey-account-order', get_theme_file_uri('assets/css/account-order.css'), ['mizzey-components'], (string) filemtime($order));
    $css = get_theme_file_path('assets/css/account-tracking.css');
    wp_enqueue_style('mizzey-account-tracking', get_theme_file_uri('assets/css/account-tracking.css'), ['mizzey-account-order', 'mizzey-order-status'], (string) filemtime($css));
    $js = get_theme_file_path('assets/js/account-tracking.js');
    wp_enqueue_script_module('mizzey-theme/account-tracking', get_theme_file_uri('assets/js/account-tracking.js'), class_exists(Turnstile::class) ? Turnstile::imports() : [], (string) filemtime($js));
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');
