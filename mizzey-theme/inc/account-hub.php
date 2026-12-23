<?php

/**
 * The account hub and section links, specs/069 slice 2 (ACCT-01, ACCT-08).
 * WooCommerce owns the routes; 022, 015 and 052 own the customer's records and language preference.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Theme\AccountHub;

use MizzeySite\Account\AddressBook;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Orders\CustomerStatus;
use MizzeySite\Wishlist\Wishlist;
use function MizzeySite\Theme\Account\member_card;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\element;
use function MizzeySite\Theme\MiniCart\plural_forms;
use function MizzeySite\Theme\OrderStatus\status_label;
use function MizzeySite\Theme\OrderStatus\status_timeline;

defined('ABSPATH') || exit;

/**
 * Whether the page shows the section's inner head (breadcrumb and h1). Not on the hub, which has its own head, and
 * not on an order the customer may not view: 068's refusal page there has its own h1.
 */
function shows_inner_head(): bool
{
    if ('dashboard' === current_section()) {
        return false;
    }
    if ('view-order' === WC()->query->get_current_endpoint()) {
        $id = absint(get_query_var('view-order'));
        return $id > 0 && current_user_can('view_order', $id);
    }
    return true;
}

/** The section that owns the current native endpoint, including its inner views. */
function current_section(): string
{
    return match (WC()->query->get_current_endpoint()) {
        'orders', 'view-order' => 'orders',
        'edit-address' => 'edit-address',
        'edit-account' => 'edit-account',
        'wishlist' => 'wishlist',
        'saved' => 'saved',
        default => 'dashboard',
    };
}

/** @return array<string,string> Board wording; endpoint keys and URL resolution remain WooCommerce's. */
function sections(): array
{
    return ['dashboard' => __('Overview', 'mizzey-site'), 'orders' => __('Orders', 'mizzey-site'),
        'edit-address' => __('Addresses', 'mizzey-site'), 'wishlist' => _x('Wishlist', 'account section', 'mizzey-site'),
        'saved' => __('Saved for later', 'mizzey-site'), 'edit-account' => __('Profile', 'mizzey-site')];
}

/** The title of a section's own page: its name, but for Profile (C1-Profile-Reorganised). */
function page_title(string $section): string
{
    return 'edit-account' === $section ? __('Profile and password', 'mizzey-site') : sections()[$section];
}

/**
 * How many items the customer has saved for later, for the way to their page beside Wishlist (specs/076, FR-011). The way
 * always stands; the number stands only while there is one. One query a customer a request, on their every page; a
 * guest's are never counted here.
 */
function saved_items(): int
{
    static $counted = [];
    $user = get_current_user_id();
    if ($user <= 0 || ! class_exists(\MizzeySite\Cart\SavedForLater::class)) {
        return 0;
    }

    return $counted[$user] ??= \MizzeySite\Cart\SavedForLater::count();
}

/**
 * What keeps the number true as items are saved and moved: its item follows the mini cart's own count
 * (state.savedCount), which header-lazy.js keeps in step with every change of the cart, on the cart page too.
 *
 * @return array<string,string>
 */
function saved_live(): array
{
    wp_interactivity_state('mizzey/mini-cart', ['savedCount' => saved_items() ?: '']);

    return ['data-saved-way' => '', 'data-wp-interactive' => 'mizzey/mini-cart'];
}

/** The number in it, seen and heard; $seen leaves the hearing to saved_words(). */
function saved_number(bool $seen = false): string
{
    return element('bdi', ['data-wp-text' => 'state.savedCount', 'aria-hidden' => $seen ? 'true' : null], saved_items() > 0 ? (string) saved_items() : '');
}

/** What the header's menu says for the number, as Wishlist beside it does; header-lazy.js picks the form as it changes. */
function saved_words(): string
{
    $count = saved_items();
    // translators: %d: the number of saved items.
    $words = static fn (int $n): string => ', ' . _n('%d saved item', '%d saved items', $n, 'mizzey-site');

    return element('span', ['class' => 'mizzey-visually-hidden', 'data-saved-words' => (string) wp_json_encode(plural_forms($words))], $count > 0 ? esc_html(sprintf($words($count), $count)) : '');
}

function navigation(): string
{
    if (! is_user_logged_in()) {
        return '';
    }
    return element('div', ['class' => 'mizzey-account-nav'], member_card(wp_get_current_user()) . section_links(current_section()));
}

/** Every account section, the current one marked. Inner pages and the Overview (owner's ruling, 7 Dec 2026) share it.
    `data-title` is the title of its page, which the head shows as its link is pressed (going.js), or the placeholder
    where the title stands elsewhere, as the Overview's does (swap.js). The Wishlist's comes with its placeholder,
    and Saved for later's too.
    Profile's link says its kind: its title has a size of its own on a phone (account-hub.css). */
function section_links(string $current): string
{
    $links = '';
    $titles = ['dashboard' => greeting(wp_get_current_user()), 'wishlist' => null, 'saved' => null];
    foreach (sections() as $endpoint => $label) {
        $links .= element('li', 'saved' === $endpoint ? saved_live() : [], element('a', ['href' => esc_url(wc_get_account_endpoint_url($endpoint)),
            'data-title' => array_key_exists($endpoint, $titles) ? $titles[$endpoint] : page_title($endpoint),
            'data-navigation-skeleton' => 'edit-account' === $endpoint ? 'profile' : null, 'aria-current' => $endpoint === $current ? 'page' : null],
            'saved' === $endpoint ? element('span', [], esc_html($label) . ' ' . saved_number()) : esc_html($label)));
    }
    return element('nav', ['class' => 'mizzey-account-nav__links', 'aria-label' => __('My account', 'mizzey-site')], element('ul', [], $links));
}

/** The drawn inner-page head: breadcrumbs on desktop; its title follows the member rail on a phone. */
function inner_head(): string
{
    $profile = 'edit-account' === current_section();
    $title = (string) apply_filters('mizzey_account_inner_title', page_title(current_section()));
    // The breadcrumb names Profile as its link does (C1-Profile-Reorganised); the title above the cards is the long one.
    $crumbs = element('a', ['href' => esc_url((string) apply_filters('wpml_home_url', home_url('/')))], esc_html__('Home', 'mizzey-site'))
        . element('span', ['aria-hidden' => 'true'], '/')
        . element('a', ['href' => esc_url(wc_get_account_endpoint_url('dashboard'))], esc_html__('My account', 'mizzey-site'))
        . element('span', ['aria-hidden' => 'true'], '/')
        . element('span', ['aria-current' => 'page'], esc_html($profile ? sections()['edit-account'] : $title));
    // Profile and password: the title stands in this head at every width (C1-Account-Phone);
    // in the email change's code step the card's eyebrow names the page and no title stands above it (C1-Account).
    $codeStep = $profile && null !== \MizzeySite\Theme\AccountProfile\step();
    return element('header', ['class' => 'mizzey-account__head'],
        element('nav', ['class' => 'mizzey-account__crumbs', 'aria-label' => __('Breadcrumb', 'mizzey-site')], $crumbs)
        // The Wishlist's banner and the saved list's lid hold their titles (C1-Wishlist, C1-Account-Saved): no second one here.
        . ($codeStep || in_array(current_section(), ['wishlist', 'saved'], true) ? '' : element('h1', ['class' => 'mizzey-account__title'], esc_html($title))));
}

/** The hub never accepts an order or customer id from the request. */
function hub(): string
{
    if (! is_user_logged_in()) {
        return '';
    }
    $customer = wp_get_current_user();
    $recent = wc_get_orders(['customer_id' => $customer->ID, 'type' => 'shop_order', 'limit' => 3,
        'status' => array_values(array_diff(array_keys(wc_get_order_statuses()), ['wc-checkout-draft'])), 'orderby' => 'date', 'order' => 'DESC', 'paginate' => true]);
    $orders = $recent->orders;
    $tiles = ([] === $orders ? empty_orders() : latest_order($orders[0])) . wishlist_tile()
        . orders_tile(array_slice($orders, 1), (int) $recent->total) . address_tile($customer->ID) . profile_tile()
        . element('div', ['class' => 'mizzey-hub__sign-out'], button(['label' => __('Sign out', 'mizzey-site'),
            'url' => wc_get_account_endpoint_url('customer-logout'), 'variant' => 'secondary', 'leading_icon' => 'sign-out']));
    // The hub's own member head stands in for the inner pages' member card; the section links follow it.
    return element('div', ['class' => 'mizzey-hub'], page_head($customer, $orders[0] ?? null) . section_links('dashboard')
        . profile_notice($customer) . element('div', ['class' => 'mizzey-hub__grid'], $tiles));
}

/**
 * After Skip for now, My account asks for what is missing (C1-Sign-Up-Flow): one prompt for the name and one for the
 * phone number, each only while that value is missing. Each link opens Profile with the cursor in its field
 * (account.js reads the part after '#').
 */
function profile_notice(\WP_User $customer): string
{
    $prompts = profile_prompts($customer);
    if ([] === $prompts) {
        return '';
    }
    $url = wc_get_account_endpoint_url('edit-account');
    return element('div', ['class' => 'mizzey-hub__note-card', 'data-mizzey-profile-missing' => true], implode('', array_map(
        static fn (array $prompt): string => \MizzeySite\Theme\Components\notice([
            'type' => 'info', 'text' => $prompt['text'], 'close' => false,
            'action' => ['label' => $prompt['label'], 'url' => $url . '#' . $prompt['field']]]),
        $prompts
    )));
}

/** What the Overview asks for; its placeholder keeps a place for each (navigation.php). @return list<array<string,string>> */
function profile_prompts(\WP_User $customer): array
{
    $prompts = [];
    if ('' === greeting_name($customer)) {
        $prompts[] = ['text' => __('Add your name so we know who the order is for.', 'mizzey-site'), 'label' => __('Add your name', 'mizzey-site'), 'field' => 'account_first_name'];
    }
    if ('' === trim((string) get_user_meta($customer->ID, 'billing_phone', true))) {
        $prompts[] = ['text' => __('Add your phone number so the courier can reach you.', 'mizzey-site'), 'label' => __('Add phone number', 'mizzey-site'), 'field' => 'billing_phone'];
    }
    return $prompts;
}

/** The first name the account knows, or the one of the last order: the greeting and the prompt for a name read the same one. */
function greeting_name(\WP_User $customer): string
{
    $name = trim((string) $customer->first_name);
    return '' === $name ? trim((string) get_user_meta($customer->ID, 'billing_first_name', true)) : $name;
}

/** The Overview's title. */
function greeting(\WP_User $customer): string
{
    $name = greeting_name($customer);
    /* translators: %s: the customer's account first name, or billing first name. Never the email-derived display name. */
    return '' === $name ? __('Hello', 'mizzey-site') : sprintf(__('Hello, %s', 'mizzey-site'), $name);
}

function page_head(\WP_User $customer, ?\WC_Order $latest): string
{
    return element('div', ['class' => 'mizzey-hub__head'], member_card($customer)
        . element('div', ['class' => 'mizzey-hub__greeting'],
            element('h1', ['class' => 'mizzey-hub__title', 'tabindex' => '-1', 'data-mizzey-focus' => true], esc_html(greeting($customer)))
            . element('p', [], esc_html(account_line($latest)))));
}

/** Only handed-over orders contribute to "on its way"; other statuses use slice 1's explanatory line. */
function account_line(?\WC_Order $latest): string
{
    if (null === $latest) {
        return __('No orders yet.', 'mizzey-site');
    }
    $view = CustomerStatus::view($latest);
    $travelling = array_slice(CustomerStatus::ROUTE, 2, 2);
    if (! in_array($view['status'], $travelling, true)) {
        return $view['line'];
    }
    $active = wc_get_orders(['customer_id' => get_current_user_id(), 'type' => 'shop_order',
        'status' => $travelling, 'limit' => 1, 'return' => 'ids', 'paginate' => true]);
    $count = (int) $active->total;
    if (0 === $count) {
        return $view['line'];
    }
    /* translators: %d: number of orders in fulfilment. */
    return sprintf(_n('One order is on its way.', '%d orders are on their way.', $count, 'mizzey-site'), $count);
}

function order_number(\WC_Order $order): string
{
    /* translators: %s: the order number, isolated left to right. */
    return sprintf(esc_html__('Order %s', 'mizzey-site'), element('bdi', ['dir' => 'ltr'], esc_html('#' . $order->get_order_number())));
}

/** The same as plain text: the title of the order's own page, on every link to it (`data-title`, specs/071 FR-025). */
function order_title(\WC_Order $order): string
{
    /* translators: %s: the order number, isolated left to right. */
    return sprintf(__('Order %s', 'mizzey-site'), "\u{2066}#" . $order->get_order_number() . "\u{2069}");
}

function order_meta(\WC_Order $order): string
{
    $count = $order->get_item_count();
    /* translators: %d: the number of items in an order. */
    $items = sprintf(_nx('%d item', '%d items', $count, 'account order items', 'mizzey-site'), $count);
    $date = $order->get_date_created();
    /* translators: 1: order date, 2: item count. */
    return esc_html(sprintf(__('%1$s · %2$s', 'mizzey-site'), null === $date ? '' : wp_date(_x('j M Y', 'account order date', 'mizzey-site'), $date->getTimestamp()), $items));
}

function latest_order(\WC_Order $order): string
{
    $url = $order->get_view_order_url();
    $title = ['data-title' => order_title($order)];
    $status = CustomerStatus::view($order)['status'];
    $summary = element('div', ['class' => 'mizzey-hub__order-foot'], order_pictures($order)
        . element('span', ['class' => 'mizzey-hub__total'], wp_kses_post(wc_price($order->get_total(), ['currency' => $order->get_currency()]))));
    $actions = button(['label' => __('View order', 'mizzey-site'), 'url' => $url, 'attrs' => $title]);
    if (in_array($status, CustomerStatus::ROUTE, true) && 'completed' !== $status) {
        $actions .= element('span', ['class' => 'mizzey-hub__track'], button(['label' => __('Track your parcel', 'mizzey-site'),
            'url' => $url, 'variant' => 'secondary', 'attrs' => $title]));
    }
    return element('section', ['class' => implode(' ', ['mizzey-hub__tile', 'mizzey-hub__latest']), 'data-order-id' => $order->get_id(), 'aria-label' => __('Your latest order', 'mizzey-site')],
        order_head($order) . status_timeline($order) . $summary . element('div', ['class' => 'mizzey-hub__actions'], $actions));
}

function order_head(\WC_Order $order): string
{
    return element('div', ['class' => 'mizzey-hub__order-head'], element('div', [],
        element('span', ['class' => 'mizzey-hub__eyebrow'], esc_html__('Your latest order', 'mizzey-site'))
        . element('h2', ['class' => 'mizzey-hub__order-number'], order_number($order))
        . element('span', ['class' => 'mizzey-hub__meta'], order_meta($order))) . status_label($order));
}

function order_pictures(\WC_Order $order): string
{
    $pictures = '';
    foreach (array_slice(array_values($order->get_items()), 0, 3) as $line) {
        $pictures .= thumbnail($line->get_product());
    }
    $extra = count($order->get_items()) - 3;
    if ($extra > 0) {
        $pictures .= element('span', ['class' => 'mizzey-hub__more'], element('bdi', ['dir' => 'ltr'], esc_html('+' . $extra)));
    }
    return element('span', ['class' => 'mizzey-hub__pictures', 'aria-hidden' => 'true'], $pictures);
}

/** Product data may have been deleted since an order was placed; the existing image glyph covers that case. */
function thumbnail(\WC_Product|false $product): string
{
    $image = false === $product || ! $product->get_image_id() ? '' : $product->get_image('woocommerce_thumbnail', ['alt' => '', 'loading' => 'lazy']);
    return element('span', ['class' => 'mizzey-hub__thumb'], '' === $image
        ? \MizzeySite\Theme\Icons\icon('image') : wp_kses_post($image));
}

function empty_orders(): string
{
    return element('section', ['class' => implode(' ', ['mizzey-hub__tile', 'mizzey-hub__empty']), 'aria-labelledby' => 'mizzey-first-order'],
        // The drawn picture (the C1-Account board's first-order picture), at the drawn height and twice it; decorative.
        sprintf('<img class="mizzey-hub__empty-art" src="%1$s" srcset="%1$s 400w, %2$s 800w" sizes="(min-width: 1024px) 320px, 100vw" alt="" width="400" height="200" loading="lazy" decoding="async">',
            esc_url(get_theme_file_uri('assets/images/first-order-400.webp')), esc_url(get_theme_file_uri('assets/images/first-order-800.webp')))
        . element('div', ['class' => 'mizzey-hub__empty-text'], element('h2', ['id' => 'mizzey-first-order'], esc_html__('Your first order will show here', 'mizzey-site'))
        . element('p', [], esc_html__('After you order, this is where its status, its pictures and its tracking live.', 'mizzey-site'))
        . button(['label' => __('Start shopping', 'mizzey-site'), 'url' => wc_get_page_permalink('shop')])));
}

/** A route's heading links to the section; secondary links and Language sit above its stretched hit area. */
function tile_heading(string $endpoint, string $title, string $summary = ''): string
{
    return element('div', ['class' => 'mizzey-hub__tile-head'], element('h2', [], element('a',
        ['class' => 'mizzey-hub__route', 'href' => esc_url(wc_get_account_endpoint_url($endpoint))], esc_html($title)))
        . ('' === $summary ? '' : element('span', ['class' => 'mizzey-hub__meta'], esc_html($summary))));
}

function wishlist_tile(): string
{
    $ids = Wishlist::ids();
    $count = count($ids);
    /* translators: %d: number of saved wishlist products. */
    $summary = 0 === $count ? '' : sprintf(_n('%d saved item', '%d saved items', $count, 'mizzey-site'), $count);
    $body = '';
    foreach (array_slice($ids, 0, 3) as $id) {
        $body .= thumbnail(Wishlist::shown($id) ?? false);
    }
    $body = '' === $body ? element('p', ['class' => 'mizzey-hub__summary'], esc_html__('Nothing saved yet.', 'mizzey-site'))
        : element('div', ['class' => 'mizzey-hub__pictures', 'aria-hidden' => 'true'], $body);
    return element('section', ['class' => implode(' ', ['mizzey-hub__tile', 'mizzey-hub__wishlist'])], tile_heading('wishlist', _x('Wishlist', 'account section', 'mizzey-site'), $summary) . $body);
}

/** @param list<\WC_Order> $orders The two orders following the latest. */
function orders_tile(array $orders, int $count): string
{
    /* translators: %d: total number of this customer's orders. */
    $summary = 0 === $count ? '' : sprintf(_n('%d order', '%d orders', $count, 'mizzey-site'), $count);
    $body = 0 === $count ? element('p', ['class' => 'mizzey-hub__summary'], esc_html__('No orders yet.', 'mizzey-site')) : '';
    foreach ($orders as $order) {
        $body .= element('a', ['class' => 'mizzey-hub__recent', 'href' => esc_url($order->get_view_order_url()), 'data-title' => order_title($order)],
            element('span', ['class' => 'mizzey-hub__recent-text'], element('span', [], order_number($order))
                . element('span', ['class' => 'mizzey-hub__note'], order_meta($order))) . status_label($order));
    }
    if ($count > 0) {
        $body .= element('a', ['class' => 'mizzey-hub__link', 'href' => esc_url(wc_get_account_endpoint_url('orders'))], esc_html__('All orders', 'mizzey-site'));
    }
    return element('section', ['class' => 'mizzey-hub__tile'], tile_heading('orders', __('Orders', 'mizzey-site'), $summary) . $body);
}

function address_tile(int $customerId): string
{
    $book = AddressBook::all($customerId);
    $default = null;
    foreach ($book as $address) {
        if ($address['default']) {
            $default = $address;
            break;
        }
    }
    // A book with addresses but no default (FR-010: deleting the default leaves none) asks for a choice, not an address.
    $empty = [] === $book;
    $body = null === $default ? element('p', ['class' => 'mizzey-hub__summary'], $empty ? esc_html__('No address yet.', 'mizzey-site') : esc_html__('No default address yet.', 'mizzey-site'))
        . element('a', ['class' => 'mizzey-hub__link', 'href' => esc_url(wc_get_account_endpoint_url('edit-address'))], $empty ? esc_html__('Add an address', 'mizzey-site') : esc_html__('Choose a default address', 'mizzey-site'))
        : address_summary($default);
    if ([] !== $book) {
        /* translators: %d: number of saved addresses. */
        $body .= element('span', ['class' => 'mizzey-hub__note'], esc_html(sprintf(_n('%d saved address', '%d saved addresses', count($book), 'mizzey-site'), count($book))));
    }
    return element('section', ['class' => 'mizzey-hub__tile'], tile_heading('edit-address', __('Default address', 'mizzey-site')) . $body);
}

/** @param array<string,mixed> $address A record from 022's address book, never WooCommerce's stale checkout copy. */
function address_summary(array $address): string
{
    $address += array_fill_keys(AddressBook::FIELDS, '');
    $places = \MizzeySite\Account\AddressForm::locations($address);
    $line = EgyptianAddress::line($address['place'], $address['building'], $address['floor'], $address['apartment']);
    $street = array_filter([$address['address_1'], $line], static fn (string $part): bool => '' !== $part);
    $area = array_filter([\MizzeySite\Account\AddressForm::district($address),
        $places['city'][$address['city']] ?? $address['city'], AddressDirectory::stateName((string) $address['state'])]);
    return element('p', ['class' => 'mizzey-hub__address'], element('strong', [], esc_html(trim($address['first_name'] . ' ' . $address['last_name'])))
        . '<br>' . esc_html(implode(_x(', ', 'address parts', 'mizzey-site'), $street)) . '<br>'
        . esc_html(implode(_x(', ', 'address parts', 'mizzey-site'), $area)));
}

function profile_tile(): string
{
    return element('section', ['class' => 'mizzey-hub__tile'], tile_heading('edit-account', __('Profile and password', 'mizzey-site'))
        . element('span', ['class' => 'mizzey-hub__meta'], esc_html__('Name, email and password', 'mizzey-site')) . language_row());
}

/** 052's existing nonce-protected switcher links; no second preference writer or form. */
function language_row(): string
{
    $current = LanguagePreference::current();
    $choices = '';
    foreach (['en' => _x('English', 'language self-name', 'mizzey-site'), 'ar' => __('العربية', 'mizzey-site')] as $code => $label) {
        $choices .= element($code === $current ? 'span' : 'a', ['lang' => $code,
            'class' => $code === $current ? 'is-current' : null, 'aria-current' => $code === $current ? 'true' : null,
            'href' => $code === $current ? null : esc_url(LanguagePreference::switchUrl($code)),
            'hreflang' => $code === $current ? null : $code], esc_html($label));
    }
    return element('div', ['class' => 'mizzey-hub__language'], element('span', ['id' => 'mizzey-hub-language'], esc_html__('Language', 'mizzey-site'))
        . element('div', ['class' => 'mizzey-hub__language-choices', 'role' => 'group', 'aria-labelledby' => 'mizzey-hub-language'], $choices)
        . element('p', [], esc_html__('The shop’s language when you sign in, and the language of our emails to you.', 'mizzey-site')));
}

function assets(): void
{
    if (! function_exists('is_account_page') || ! is_user_logged_in()) {
        return;
    }
    if (! is_account_page()) {
        if (\InPlaceNavigation\runs_here()) {
            section_modules();
        }
        return;
    }
    section_modules();
    $file = get_theme_file_path('assets/css/account-hub.css');
    wp_enqueue_style('mizzey-account-hub', get_theme_file_uri('assets/css/account-hub.css'), ['mizzey-account', 'mizzey-order-status'], is_file($file) ? (string) filemtime($file) : null);
    if ('wishlist' === current_section()) {
        // The list as the Wishlist page draws it (specs/069 FR-014): its grid lives in the page's stylesheet.
        $page = get_theme_file_path('assets/css/page.css');
        wp_enqueue_style('mizzey-page', get_theme_file_uri('assets/css/page.css'), ['mizzey-header'], is_file($page) ? (string) filemtime($page) : null);
        \MizzeySite\Theme\PageTitle\wishlist_script();
    }
    if ('saved' === current_section()) {
        \MizzeySite\Theme\CartPage\account_assets();
    }
    wp_enqueue_script_module('mizzey-theme/account-hub');
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\assets');

/**
 * The script modules of the account's sections, registered for a signed-in shopper on every page that changes in place:
 * a section reached in place loads only modules the first page's import map names (specs/071 FR-025). Registered and
 * named is not loaded; each section's page still enqueues its own.
 */
function section_modules(): void
{
    \MizzeySite\Theme\Account\modules();
    \MizzeySite\Theme\PageTitle\wishlist_script(false);
    \MizzeySite\Theme\CartPage\account_modules();
    foreach (['account-hub', 'account-order', 'account-orders', 'phone'] as $name) {
        $file = get_theme_file_path('assets/js/' . $name . '.js');
        wp_register_script_module('mizzey-theme/' . $name, get_theme_file_uri('assets/js/' . $name . '.js'), [], is_file($file) ? (string) filemtime($file) : false);
    }
}
add_filter('mizzey_navigation_modules', static fn(array $ids): array => ! is_user_logged_in() ? $ids : array_merge(
    $ids,
    ['mizzey-theme/account', 'mizzey-theme/account-hub', 'mizzey-theme/account-order', 'mizzey-theme/account-orders', 'mizzey-theme/phone', 'mizzey-theme/wishlist-page',
        'mizzey-theme/move-moment', 'mizzey-theme/account-saved', 'mizzey-theme/saved-refusal']
));
