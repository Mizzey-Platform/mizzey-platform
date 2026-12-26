<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\StoreWords;

defined('ABSPATH') || exit;

/**
 * Every sentence of the shop's own code that a customer reads, read from the code itself (StringScanner), so a new one
 * is on the list the moment it is written. A string is a customer's unless the file or the function it stands in is
 * named in STAFF: what staff, the server or a developer read. A string both use is listed.
 *
 * The shipped Arabic comes from the compiled translation the store ships.
 *
 * Register ids: SSC-01. See specs/066-stage-2-shop-front.
 */
final class WordsList
{
    /** The files that hold no customer's string, and the functions of the others that hold none ("file::function"). */
    public const STAFF = [
        'src/Admin/StoreSection.php',
        'src/Admin/StoreFrame.php',
        // The editors' scripts and the administration's.
        'assets/product-order.js',
        'src/Account/CustomerRecords.php::panel',
        'src/Account/CustomerRecords.php::save',
        'src/Address/AddressDirectoryAdmin.php',
        'src/Accounts/GoogleSignIn.php::settings',
        'src/Admin/AdminLook.php',
        'src/Admin/OrderListColumns.php',
        'src/Assistant/',
        'src/Blocks/SectionLibrary.php',
        'src/Cart/FreeShippingProgress.php::extend',
        'src/Cart/GuestCartRetention.php',
        'src/Cart/PopularNow.php::menu',
        'src/Cart/PopularNow.php::save',
        'src/Cart/PopularNow.php::screen',
        'src/Cart/SavedRoutes.php::storeApi',
        'src/Catalogue/AttributeFilter.php',
        'src/Catalogue/AttributeSwatch.php',
        'src/Catalogue/Collections.php',
        'src/Catalogue/ImageHandling.php',
        'src/Catalogue/Import/',
        'src/Catalogue/PriceHistory.php',
        'src/Catalogue/ProductFields.php::extend',
        'src/Catalogue/ProductFields.php::fields',
        'src/Catalogue/ProductFields.php::relabel',
        'src/Checkout/OrderStock.php::finishBack',
        'src/Checkout/OrderStock.php::markUnreserved',
        'src/Checkout/OrderStock.php::retryRelease',
        'src/Checkout/OrderStock.php::settledForDeletion',
        'src/Emails/CodeEmail.php::__construct',
        'src/Emails/LanguageWords.php',
        'src/Emails/ShippedEmail.php::__construct',
        'src/Emails/StaffMail.php',
        'src/Emails/StaffWords.php',
        'src/Emails/Transport.php',
        'src/I18n/Cli/',
        'src/I18n/LanguageSetup.php',
        'src/I18n/LanguagesCheck.php',
        'src/I18n/LanguagesCheckScreen.php',
        'src/I18n/ProductTranslationJob.php',
        'src/I18n/SectionPages.php',
        'src/Invoices/InvoiceRoutes.php::listAction',
        'src/Invoices/InvoiceRoutes.php::orderScreen',
        'src/Invoices/InvoiceSettings.php',
        'src/Marketing/Events.php::fields',
        'src/Marketing/TagManager.php',
        'src/Orders/CancellationField.php',
        'src/Orders/NextSteps.php',
        'src/Orders/OrderFilters.php',
        'src/Orders/PackingSlip.php::listAction',
        'src/Orders/PackingSlip.php::maybeDownload',
        'src/Orders/PackingSlip.php::orderScreen',
        'src/Orders/RefundIntegrity.php',
        'src/Orders/RefundReference.php::field',
        'src/Orders/RefundReference.php::line',
        'src/Orders/ShipmentBox.php::fields',
        'src/Orders/ShipmentBox.php::save',
        'src/Orders/ShipmentBox.php::set',
        'src/Orders/StockPutBack.php',
        'src/Orders/StatusModel.php::routeProblem',
        'src/Orders/StatusModel.php::shortName',
        'src/Orders/TransitionGuard.php',
        'src/Payments/PaymentGate.php::compareRefunds',
        'src/Payments/PaymentGate.php::dashboardRefund',
        'src/Payments/PaymentGate.php::handle',
        'src/Payments/PaymentGate.php::keyNotice',
        'src/Payments/PaymentGate.php::otherMethod',
        'src/Payments/PaymentGate.php::refundSecondPayment',
        'src/Payments/PaymentRecord.php',
        'src/Payments/PayTabs/PayTabsCheckout.php::keyNotice',
        'src/Payments/PayTabs/PayTabsGateway.php::__construct',
        'src/Payments/PayTabs/PayTabsGateway.php::generate_settings_html',
        'src/Payments/PayTabs/PayTabsGateway.php::process_refund',
        'src/Payments/PayTabs/PayTabsProvider.php',
        'src/Payments/RefundLedger.php',
        'src/Promotions/Combination.php',
        'src/Promotions/PromotionSettings.php',
        'src/Promotions/WelcomeDiscount.php::issue',
        'src/Reporting/',
        'src/Reviews/ReviewEligibility.php::checkWooRest',
        'src/Reviews/ReviewEligibility.php::commentsRest',
        'src/Reviews/ReviewEligibility.php::wooRestStatus',
        'src/Reviews/ReviewInvitationEmail.php::__construct',
        'src/Roles/',
        'src/Search/Synonyms.php',
        'src/SecondRelease/CustomerMetrics.php',
        'src/SecondRelease/PrivacyRequests.php::prepareForStaff',
        'src/SecondRelease/PrivacyRequests.php::staffExport',
        'src/SecondRelease/ReleaseSwitch.php',
        'src/Security/ApplicationPasswords.php',
        'src/Security/BaselineReport.php',
        'src/Security/EmailCap.php::where',
        'src/Security/LimitSettings.php::labels',
        'src/Security/LimitsScreen.php',
        'src/Security/RequestLimits.php::limits',
        'src/Security/LimitSettings.php::orders',
        'src/Security/OrderLimitsPanel.php',
        'src/Security/OrderLimitsPrivacy.php',
        'src/Security/TurnstileSettings.php',
        'src/Security/Cli/',
        'src/Security/Monitoring.php',
        'src/Security/RefusalBurst.php',
        'src/Security/SecurityAlerts.php',
        'src/Security/SecuritySummary.php',
        'src/Security/SiteCredit.php',
        'src/Security/StaffActivityScreen.php',
        'src/Security/TwoFactor.php',
        'src/Security/XmlRpc.php',
        'src/Seo/Redirects.php',
        'src/Seo/SearchSettings.php',
        'src/Seo/SeoFields.php',
        'src/Shipping/CarrierStatus.php',
        'src/Shipping/CodReconciliation.php',
        'src/Shipping/BostaQueue.php::sync',
        'src/Shipping/DeliveryDates.php::checkCutoff',
        'src/Shipping/DeliveryDates.php::settings',
        'src/Shipping/DeliveryEstimate.php',
        'src/Signups/SignupData.php',
        'src/Signups/SignupPrivacy.php::erase',
        'src/Signups/SignupPrivacy.php::erasers',
        'src/Signups/SignupPrivacy.php::exporters',
        'src/Signups/SignupScreen.php',
        'src/Signups/SignupSource.php',
        'src/Signups/WelcomeEmail.php::__construct',
        'src/Stock/Erp/ErpComparison.php',
        'src/Stock/Erp/ErpSettings.php',
        'src/Stock/Sheet/',
        'src/Stock/StockFeedRoute.php',
        'src/Stock/StockSourceAdmin.php',
        'src/Stock/StockWriteGuard.php',
        'src/StoreWords/',
        'src/Storefront/ContactLinks.php::settings',
        'src/Storefront/HeaderData.php',
        'src/Storefront/HeaderMenu.php',
        'src/Storefront/HomeSections.php::addFields',
        'src/Storefront/HomeSections.php::column',
        'src/Storefront/HomeSections.php::columns',
        'src/Storefront/HomeSections.php::editFields',
        'src/Storefront/HomeSections.php::listNotice',
        'src/Storefront/HomeSections.php::registerTaxonomy',
        'src/Storefront/Preview.php::button',
        'src/Storefront/Preview.php::ended',
        'src/Storefront/Preview.php::keep',
        'src/Storefront/Preview.php::languageName',
        'src/Storefront/Preview.php::homes',
        'src/Storefront/Preview.php::productLinks',
        'src/Storefront/Preview.php::post',
        'src/Storefront/ProductOrderBox.php',
        'src/Storefront/ProductPage.php::extend',
        'src/Storefront/ProductPage.php::settings',
        'src/Storefront/ProductQuickLook.php::settings',
        'src/Storefront/PromotionList.php',
        'src/Storefront/Promotions.php',
        'src/Storefront/SiteLogo.php',
        'src/Storefront/TermAccess.php',
        'src/Storefront/PictureTurn.php',
        'src/Storefront/TermContent.php',
        'theme/inc/brands-index.php::register',
        'theme/inc/footer.php::register',
        'theme/inc/header.php::register',
        'theme/inc/listing.php::register',
        'theme/inc/search.php::register',
        'theme/inc/strip.php::register',
    ];

    /** The editors' scripts of the section library and of the header's and the footer's settings. */
    public const STAFF_SCRIPTS = '~(^src/(Blocks|Storefront)/[a-z-]+/edit\.js|^src/Blocks/library\.js|-editor\.js)$~';

    /** Formats of a date, not words: changing one would print something else than a date. */
    public const FORMATS = '/^[DjMYdmF](?:\s[DjMYdmF])+$/';

    /** Where a file's words show, the first that fits. What fits none is in "Other places", `other`. */
    private const PLACES = [
        'header'   => ['theme/inc/header.php', 'theme/inc/strip.php'],
        'footer'   => ['theme/inc/footer.php'],
        'cookies'  => ['src/Marketing/ConsentBanner.php', 'theme/inc/consent.php'],
        'emails'   => ['src/Emails/', 'src/Signups/WelcomeEmail.php', 'src/Reviews/ReviewInvitationEmail.php', 'src/Accounts/SignInLink.php::request'],
        'signup'   => ['src/Signups/', 'src/Blocks/Banners.php::renderSignup', 'src/Security/Signup'],
        'home'     => ['src/Blocks/', 'src/Storefront/HomeSections.php', 'src/Storefront/ProductRail.php'],
        'cards'    => ['src/Storefront/ProductCard.php', 'src/Catalogue/ProductFields.php'],
        'reviews'  => ['src/Reviews/', 'src/Storefront/ProductReviews.php'],
        // quick-look/ holds the popup's words (popup.php), read by shoppers on a product's card.
        'product'  => ['src/Storefront/Product', 'src/Storefront/quick-look/', 'src/Shipping/'],
        'lists'    => ['src/Storefront/Listing.php', 'src/Storefront/TermPages.php', 'src/Storefront/BrandsIndex.php', 'src/Storefront/Search', 'src/Search/', 'theme/inc/listing.php', 'theme/inc/search.php', 'theme/inc/term-pages.php', 'theme/inc/brands-index.php'],
        'cart'     => ['src/Cart/', 'src/Promotions/', 'src/Wishlist/', 'theme/inc/mini-cart.php'],
        'account'  => ['src/Account/', 'src/Accounts/', 'src/Checkout/', 'src/Payments/', 'src/Orders/StatusModel.php', 'src/Orders/ShipmentBox.php', 'src/Security/', 'src/SecondRelease/', 'src/I18n/LanguagePreference.php'],
        'invoices' => ['src/Invoices/', 'src/Orders/PackingSlip.php'],
    ];

    /** The title of a place, in plain words, for the screen. */
    public static function placeName(string $place): string
    {
        return match ($place) {
            'header'   => __('Header and menu', 'mizzey-site'),
            'footer'   => __('Footer', 'mizzey-site'),
            'cookies'  => __('Cookies', 'mizzey-site'),
            'emails'   => __('Emails', 'mizzey-site'),
            'signup'   => __('Sign-up', 'mizzey-site'),
            'home'     => __('Home', 'mizzey-site'),
            'cards'    => __('Product cards', 'mizzey-site'),
            'reviews'  => __('Reviews', 'mizzey-site'),
            'product'  => __('Product page', 'mizzey-site'),
            'lists'    => __('Lists and search', 'mizzey-site'),
            'cart'     => __('Cart drawer and notices', 'mizzey-site'),
            'account'  => __('Account and checkout', 'mizzey-site'),
            'invoices' => __('Invoices and packing slips', 'mizzey-site'),
            default    => __('Other places', 'mizzey-site'),
        };
    }

    /** @return list<string> */
    public static function places(): array
    {
        return [...array_keys(self::PLACES), 'other'];
    }

    public static function place(string $file, string $where): string
    {
        foreach (self::PLACES as $place => $paths) {
            foreach ($paths as $path) {
                if (str_starts_with("{$file}::{$where}", $path)) {
                    return $place;
                }
            }
        }

        return 'other';
    }

    /** Whether a string standing in this function of this file is read by staff only. */
    public static function staff(string $file, string $where): bool
    {
        return in_array($file, self::STAFF, true)
            || in_array("{$file}::{$where}", self::STAFF, true)
            || array_filter(self::STAFF, static fn (string $path): bool => str_ends_with($path, '/') && str_starts_with($file, $path)) !== []
            || preg_match(self::STAFF_SCRIPTS, $file) === 1;
    }

    /** The name a string is kept under, the same for the filters (Overrides) and the list. */
    public static function key(string $context, string $single, string $plural = ''): string
    {
        return ($context !== '' ? $context . '|c|' : '') . $single . ($plural !== '' ? '|n|' . $plural : '');
    }

    /**
     * Every string the code holds, with where it stands; staff's included.
     *
     * @param array<string,string> $roots The folder each part is in: 'src', 'assets' and 'theme'.
     * @return list<array{file:string,context:string,single:string,plural:string,where:string,note:string}>
     */
    public static function scan(array $roots): array
    {
        $all = [];
        foreach ($roots as $name => $root) {
            if (! is_dir($root)) {
                continue;
            }
            $paths = [];
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = $name . '/' . ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
                if (in_array($file->getExtension(), ['php', 'js'], true) && ! str_starts_with($path, 'theme/tests/')) {
                    $paths[$path] = $file->getPathname();
                }
            }
            ksort($paths);
            foreach ($paths as $path => $full) {
                $code = (string) file_get_contents($full); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the site's own file.
                foreach (str_ends_with($path, '.php') ? StringScanner::php($code) : StringScanner::script($code) as $string) {
                    $all[] = ['file' => $path] + $string;
                }
            }
        }

        return $all;
    }

    /** @return array<string,string> */
    public static function roots(): array
    {
        $plugin = dirname(__DIR__, 2);

        return ['src' => $plugin . '/src', 'assets' => $plugin . '/assets', 'theme' => get_stylesheet_directory()];
    }

    /**
     * The customers' strings, by place and then in the code's order.
     *
     * @param array<string,string>|null $roots
     * @return array<string,array{key:string,context:string,single:string,plural:string,note:string,places:list<string>,en:list<string>,ar:list<string>}>
     *         By id. `en` and `ar` are the shipped words: one, or every plural form.
     */
    public static function all(?array $roots = null): array
    {
        $arabic = self::arabic();
        $list   = [];
        foreach (self::scan($roots ?? self::roots()) as $s) {
            if (self::staff($s['file'], $s['where']) || preg_match(self::FORMATS, $s['single']) === 1) {
                continue;
            }
            $key   = self::key($s['context'], $s['single'], $s['plural']);
            $id    = md5($key);
            $place = self::place($s['file'], $s['where']);
            if (! isset($list[$id])) {
                $english   = $s['plural'] === '' ? [$s['single']] : [$s['single'], $s['plural']];
                $list[$id] = ['key' => $key, 'context' => $s['context'], 'single' => $s['single'], 'plural' => $s['plural'], 'note' => '', 'places' => [], 'en' => $english, 'ar' => self::shipped($arabic, $s)];
            }
            $list[$id]['note'] = $list[$id]['note'] !== '' ? $list[$id]['note'] : $s['note'];
            if (! in_array($place, $list[$id]['places'], true)) {
                $list[$id]['places'][] = $place;
            }
        }
        $order = array_flip(self::places());
        uasort($list, static fn (array $a, array $b): int => $order[$a['places'][0]] <=> $order[$b['places'][0]]);

        return $list;
    }

    /** @return array<string,string> The compiled Arabic, by WordPress's own keys. */
    private static function arabic(): array
    {
        $file = dirname(__DIR__, 2) . '/languages/mizzey-site-ar.l10n.php';
        $data = is_readable($file) ? include $file : [];

        return is_array($data) && is_array($data['messages'] ?? null) ? $data['messages'] : [];
    }

    /**
     * @param array<string,string>                              $arabic
     * @param array{context:string,single:string,plural:string} $s
     * @return list<string>
     */
    private static function shipped(array $arabic, array $s): array
    {
        $at    = ($s['context'] !== '' ? $s['context'] . "\4" : '') . $s['single'];
        $words = $arabic[$s['plural'] !== '' ? $at . "\0" . $s['plural'] : $at] ?? $arabic[$at] ?? '';
        $forms = explode("\0", (string) $words);
        if ($s['plural'] !== '') {
            return array_values(array_pad(array_slice($forms, 0, 6), 6, ''));
        }

        return [$forms[0]];
    }
}
