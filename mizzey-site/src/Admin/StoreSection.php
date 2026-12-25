<?php

/**
 * The settings screens built for this store, as one list (ADM-159, ROLE-09; specs/092).
 *
 * The page, its menu entry and the tests all read this list and nothing else. A card is a group, a name, one line, the
 * address it opens and the capability that opens it. "Moved" is a screen of our own; "linked" is a place under
 * WooCommerce, which stays where it is. Each address and capability comes from the screen's own class where it has one.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Admin;

use MizzeySite\Address\AddressDirectoryAdmin;
use MizzeySite\Emails\Transport;
use MizzeySite\I18n\LanguagesCheckScreen;
use MizzeySite\Marketing\TagManager;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Roles\MarketingRole;
use MizzeySite\SecondRelease\ReleaseSwitch;
use MizzeySite\Security\LimitsScreen;
use MizzeySite\Security\SiteCredit;
use MizzeySite\Security\StaffActivityScreen;
use MizzeySite\Seo\SearchSettings;
use MizzeySite\Signups\SignupScreen;
use MizzeySite\Storefront\ProductPage;
use MizzeySite\Storefront\Promotions;
use MizzeySite\StoreWords\StoreWordsScreen;

defined('ABSPATH') || exit;

final class StoreSection
{
    public const MOVED = 'moved';
    public const LINKED = 'linked';

    private const MANAGER = 'manage_woocommerce';
    private const OWNER = 'manage_options';
    /** Banners are edited with the rights of a page, which the marketing account holds too. */
    private const EDITOR = 'edit_pages';

    /** @return array<string, string> group key => its heading, in the page's order */
    public static function groups(): array
    {
        return [
            'shop' => __('Shop front', 'mizzey-site'),
            'orders' => __('Orders, delivery and payment', 'mizzey-site'),
            'stock' => __('Stock', 'mizzey-site'),
            'marketing' => __('Customers and marketing', 'mizzey-site'),
            'owner' => __('Owner only', 'mizzey-site'),
        ];
    }

    /**
     * Every card, in the page's order. `address` is the part after `/wp-admin/`; `where` is empty on a moved card.
     *
     * @return list<array{group: string, name: string, line: string, address: string, cap: string, kind: string, where: string}>
     */
    public static function cards(): array
    {
        $general = __('WooCommerce, Settings, General', 'mizzey-site');

        return [
            self::moved('shop', __('Store words', 'mizzey-site'), __('The store\'s own sentences, in English and Arabic', 'mizzey-site'), 'admin.php', StoreWordsScreen::PAGE, StoreWordsScreen::CAP),
            // Popular now and Search synonyms keep their page name private, so it is written here; a test compares them.
            self::moved('shop', __('Popular now', 'mizzey-site'), __('The products an empty cart suggests', 'mizzey-site'), 'admin.php', 'mizzey-popular-now', self::MANAGER),
            self::moved('shop', __('Search synonyms', 'mizzey-site'), __('Words and spellings that find the same products', 'mizzey-site'), 'admin.php', 'mizzey-search-synonyms', self::MANAGER),
            self::moved('shop', __('Languages check', 'mizzey-site'), __('What one language has and the other is missing', 'mizzey-site'), 'admin.php', LanguagesCheckScreen::PAGE, LanguagesCheckScreen::CAP),
            self::linked('shop', __('Product page', 'mizzey-site'), __('Returns, authenticity and delivery lines, and delivery dates', 'mizzey-site'), self::tab('products', ProductPage::SECTION), __('WooCommerce, Settings, Products, Product page', 'mizzey-site')),
            self::linked('shop', __('Shop pages', 'mizzey-site'), __('The default product order and how Quick look opens', 'mizzey-site'), self::tab('products'), __('WooCommerce, Settings, Products, General', 'mizzey-site'), __('Shop pages', 'mizzey-site')),
            self::linked('shop', __('Store contact', 'mizzey-site'), __('The WhatsApp number and greeting', 'mizzey-site'), self::tab('general'), $general, __('Store contact', 'mizzey-site')),
            self::linked('shop', __('Promotional banners', 'mizzey-site'), __('The banners, their dates and their places', 'mizzey-site'), 'edit.php?post_type=' . Promotions::TYPE, __('WooCommerce, Promotional banners', 'mizzey-site'), cap: self::EDITOR),

            self::linked('orders', __('Carrier statuses', 'mizzey-site'), __('Which order status each carrier status means', 'mizzey-site'), self::tab('shipping', 'mizzey_carrier_statuses'), __('WooCommerce, Settings, Shipping, Carrier statuses', 'mizzey-site')),
            self::linked('orders', __('Address list', 'mizzey-site'), __('The places a customer can choose for delivery', 'mizzey-site'), self::tab('shipping', AddressDirectoryAdmin::SECTION), __('WooCommerce, Settings, Shipping, Address list', 'mizzey-site')),
            self::linked('orders', __('Invoices', 'mizzey-site'), __('The legal name, numbers and note printed on an invoice', 'mizzey-site'), self::tab('general'), $general, __('Invoices', 'mizzey-site')),
            self::linked('orders', __('Card payments', 'mizzey-site'), __('Card payment on or off, and whether it is connected', 'mizzey-site'), self::tab('checkout', PayTabsProvider::ID), __('WooCommerce, Settings, Payments, PayTabs', 'mizzey-site')),
            self::linked('orders', __('Cart and promotions', 'mizzey-site'), __('How long a guest\'s cart is kept, and whether promotions combine', 'mizzey-site'), self::tab('general'), $general, __('Taxes and coupons', 'mizzey-site')),

            self::linked('stock', __('Stock source and ERP', 'mizzey-site'), __('Where stock figures come from, and the exchange with the ERP', 'mizzey-site'), self::tab('products', 'inventory'), __('WooCommerce, Settings, Products, Inventory', 'mizzey-site'), __('Stock source', 'mizzey-site'), __('ERP stock exchange', 'mizzey-site')),

            self::moved('marketing', __('Sign-ups', 'mizzey-site'), __('The email sign-up list, to read and search', 'mizzey-site'), 'admin.php', SignupScreen::SLUG, SignupScreen::CAP),
            self::moved('marketing', __('Marketing tags', 'mizzey-site'), __('The Tag Manager container and the product feeds', 'mizzey-site'), 'options-general.php', TagManager::PAGE, MarketingRole::TRACKING),
            self::moved('marketing', __('Search engines', 'mizzey-site'), __('Redirects, missing pages, sitemap and verification codes', 'mizzey-site'), 'options-general.php', SearchSettings::SLUG, SearchSettings::CAP),
            self::linked('marketing', __('Google sign-in', 'mizzey-site'), __('The keys for "Continue with Google"', 'mizzey-site'), self::tab('general'), $general, __('Google sign-in', 'mizzey-site')),

            self::moved('owner', __('Limits and bot check', 'mizzey-site'), __('How many requests each limit allows, and the bot check keys', 'mizzey-site'), 'admin.php', LimitsScreen::PAGE, LimitsScreen::CAP),
            self::moved('owner', __('Activity log', 'mizzey-site'), __('What staff changed, and when', 'mizzey-site'), 'users.php', StaffActivityScreen::SLUG, StaffActivityScreen::CAP),
            self::moved('owner', __('Email delivery', 'mizzey-site'), __('How email is sent, and a test message', 'mizzey-site'), 'options-general.php', Transport::PAGE, self::OWNER),
            self::moved('owner', __('Second release', 'mizzey-site'), __('Turns on the second release\'s customer features', 'mizzey-site'), 'options-general.php', ReleaseSwitch::PAGE, self::OWNER),
            self::moved('owner', __('Site credit', 'mizzey-site'), __('The credit line in the browser console and /humans.txt', 'mizzey-site'), 'options-general.php', SiteCredit::PAGE, SiteCredit::CAPABILITY),
        ];
    }

    /**
     * The cards the signed-in user may open, by group. A group with none is left out, and so is every WooCommerce
     * address while WooCommerce is off.
     *
     * @return array<string, list<array<string, string>>>
     */
    public static function visible(): array
    {
        $groups = [];
        foreach (self::cards() as $card) {
            if (current_user_can($card['cap']) && ($card['kind'] === self::MOVED || class_exists('WooCommerce'))) {
                // The way through WooCommerce's menu means nothing to someone who does not have that menu.
                $groups[$card['group']][] = current_user_can(self::MANAGER) ? $card : ['where' => ''] + $card;
            }
        }

        return $groups;
    }

    /** The capability the menu entry is registered with: the first of the three the user holds, or null for no entry. */
    public static function entryCapability(): ?string
    {
        foreach ([self::MANAGER, self::OWNER, MarketingRole::TRACKING] as $cap) {
            if (current_user_can($cap)) {
                return $cap;
            }
        }

        return null;
    }

    /** @return array{group: string, name: string, line: string, address: string, cap: string, kind: string, where: string} */
    private static function moved(string $group, string $name, string $line, string $parent, string $page, string $cap): array
    {
        return ['group' => $group, 'name' => $name, 'line' => $line, 'address' => $parent . '?page=' . $page, 'cap' => $cap, 'kind' => self::MOVED, 'where' => ''];
    }

    /** @return array{group: string, name: string, line: string, address: string, cap: string, kind: string, where: string} */
    private static function linked(string $group, string $name, string $line, string $address, string $place, string $heading = '', string $second = '', string $cap = self::MANAGER): array
    {
        /* translators: %s: the path to a settings page, for example "WooCommerce, Settings, General". */
        $where = sprintf(__('Opens %s.', 'mizzey-site'), $place);
        if ($second !== '') {
            /* translators: 1: the first heading on that page, 2: the second heading. */
            $where .= ' ' . sprintf(__('Look for the headings %1$s and %2$s.', 'mizzey-site'), $heading, $second);
        } elseif ($heading !== '') {
            /* translators: %s: the heading on that page. */
            $where .= ' ' . sprintf(__('Look for the heading %s.', 'mizzey-site'), $heading);
        }

        return ['group' => $group, 'name' => $name, 'line' => $line, 'address' => $address, 'cap' => $cap, 'kind' => self::LINKED, 'where' => $where];
    }

    private static function tab(string $tab, string $section = ''): string
    {
        return 'admin.php?page=wc-settings&tab=' . $tab . ($section === '' ? '' : '&section=' . $section);
    }
}
