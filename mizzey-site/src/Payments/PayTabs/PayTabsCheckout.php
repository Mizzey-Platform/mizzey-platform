<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments\PayTabs;

use Corex\Boot;
use Corex\Http\ClientAddress;
use MizzeySite\Payments\PaymentEvent;
use MizzeySite\Payments\PaymentGate;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Signups\SignupService;

defined('ABSPATH') || exit;

/** The hosted card method and the shopper's return (specs/073, PAY-01 to PAY-06, PAY-14, PAY-16). */
final class PayTabsCheckout
{
    private const DISMISS = 'mizzey_paytabs_dismiss';
    private const WINDOW = 10 * MINUTE_IN_SECONDS;

    public static function register(): void
    {
        // Load each subclass when WooCommerce asks for it, after the corresponding base is available.
        add_filter('woocommerce_payment_gateways', static function (array $gateways): array {
            require_once __DIR__ . '/PayTabsGateway.php';
            $gateways[] = PayTabsGateway::class;
            return $gateways;
        });
        add_action('woocommerce_blocks_payment_method_type_registration', static function ($registry): void {
            require_once __DIR__ . '/PayTabsBlocks.php';
            $registry->register(new PayTabsBlocks());
        });
        add_action('mizzey_payment_approved', [self::class, 'complete'], 10, 2);
        add_action('template_redirect', [self::class, 'confirmation'], 1);
        add_action('admin_notices', [self::class, 'keyNotice']);
        add_action('wp_ajax_' . self::DISMISS, static function (): void {
            if (! self::dismiss()) {
                wp_send_json_error(null, 403);
            }
            wp_send_json_success();
        });
        add_action('admin_post_' . self::DISMISS, static function (): void {
            self::dismiss();
            wp_safe_redirect(wp_get_referer() ?: admin_url());
            exit;
        });
    }

    public static function provider(): ?PayTabsProvider
    {
        foreach (PaymentGate::providers() as $provider) {
            if ($provider instanceof PayTabsProvider) {
                return $provider;
            }
        }

        return null;
    }

    public static function gateway(): ?PayTabsGateway
    {
        if (! function_exists('WC')) {
            return null;
        }
        $gateway = WC()->payment_gateways()->payment_gateways()[PayTabsProvider::ID] ?? null;

        return $gateway instanceof PayTabsGateway ? $gateway : null;
    }

    /** Both channels reach this point under the gate's lock. A decline leaves the same order payable. */
    public static function complete(\WC_Order $order, PaymentEvent $event): void
    {
        if ($event->provider === PayTabsProvider::ID && $order->get_payment_method() === PayTabsProvider::ID) {
            $order->payment_complete($event->reference);
        }
    }

    /** Once before either confirmation template reads the order. Only the order key comes from the browser. */
    public static function confirmation(): void
    {
        $id = absint(get_query_var('order-received'));
        if (! $id || ! function_exists('is_order_received_page') || ! is_order_received_page()) {
            return;
        }
        $order = wc_get_order($id);
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the confirmation page's order key.
        $key = is_string($_GET['key'] ?? null) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        if (! $order instanceof \WC_Order || $key === '' || ! hash_equals($order->get_order_key(), $key)
            || ! $order->has_status('pending') || $order->get_payment_method() !== PayTabsProvider::ID) {
            return;
        }
        $provider = PaymentGate::providerFor($order);
        if (! $provider instanceof PayTabsProvider) {
            return;
        }
        // An earlier page may be the one paid. Each question to PayTabs counts against the limits.
        foreach (array_reverse(PayTabsProvider::attempts($order)) as $reference) {
            if (PayTabsProvider::finished($order, $reference)) {
                continue;
            }
            if (! self::allowed(['paytabs_order_' . $id => 5, self::visitorCounter() => 20])) {
                return;
            }
            PaymentGate::handle($provider, PayTabsProvider::QUERY, ['order_id' => $id, 'tran_ref' => $reference], '');
            $order = PaymentGate::freshOrder($id);
            if (! $order instanceof \WC_Order || ! $order->has_status('pending')) {
                return;
            }
        }
    }

    /** New payment pages, per order and per visitor, so Place Order cannot ask PayTabs without end. */
    public static function pageAllowed(int $id): bool
    {
        return self::allowed(['paytabs_page_order_' . $id => 5, self::visitorCounter('page') => 10]);
    }

    /** The same proxy resolution and IPv6 network as the store's other visitor limits. */
    public static function visitorCounter(string $kind = 'visitor'): string
    {
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '';
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                $address = Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (\Throwable) {
                // Keep the connection address. Unknown visitors share a bucket.
            }
        }

        return 'paytabs_' . $kind . '_' . wp_hash(SignupService::network($address));
    }

    /**
     * Serialise the counters together, releasing their locks before the network call.
     *
     * @param array<string,int> $limits counter key to its limit in the window
     */
    private static function allowed(array $limits): bool
    {
        global $wpdb;
        $held = [];
        $windows = [];
        try {
            $now = time();
            foreach ($limits as $key => $limit) {
                $lock = 'mizzey_query_' . md5($wpdb->prefix . $key);
                if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock))) {
                    return false;
                }
                $held[] = $lock;
                $windows[$key] = WindowCounter::read($key, $now, self::WINDOW);
                if ($windows[$key]['count'] >= $limit) {
                    return false;
                }
            }
            foreach ($windows as $key => $counter) {
                WindowCounter::write($key, $counter['count'] + 1, $counter['until']);
            }

            return true;
        } finally {
            foreach ($held as $lock) {
                $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
            }
        }
    }

    /** Tells staff what customers lose while the connection is not complete, what is missing and who sets it (specs/087 FR-006). */
    public static function keyNotice(): void
    {
        if (! current_user_can('manage_woocommerce') || self::provider() !== null
            || get_user_meta(get_current_user_id(), self::DISMISS, true) || self::gateway()?->enabled !== 'yes') {
            return;
        }
        $file = 'assets/paytabs-notice.js';
        wp_enqueue_script('mizzey-paytabs-notice', plugins_url('mizzey-site/' . $file), [], (string) filemtime(dirname(__DIR__, 3) . '/' . $file), true);
        $missing = array_intersect_key([
            PayTabsProvider::PROFILE_MISSING    => __('The PayTabs profile ID is missing.', 'mizzey-site'),
            PayTabsProvider::PROFILE_INVALID    => __('The PayTabs profile ID is not a number.', 'mizzey-site'),
            PayTabsProvider::KEY_MISSING        => __('The PayTabs server key is missing.', 'mizzey-site'),
            PayTabsProvider::ADDRESS_NOT_SECURE => __('The PayTabs address is not a secure (https) address.', 'mizzey-site'),
        ], array_flip(PayTabsProvider::problems()));
        printf('<div class="notice notice-warning"><form id="mizzey-paytabs-notice" method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        printf('<p><strong>%s</strong> %s</p>',
            esc_html__('Customers cannot pay by card: the Card method is hidden at checkout.', 'mizzey-site'),
            esc_html(implode(' ', [...$missing, __('Other payment methods are not affected.', 'mizzey-site')])));
        printf('<p>%s %s</p>',
            esc_html__('The PayTabs values are kept on the server and cannot be typed in the dashboard.', 'mizzey-site'),
            esc_html__("Ask the person who manages the store's hosting to set them; the steps are in the handover documentation under PayTabs connection.", 'mizzey-site'));
        printf('<p><a href="%s">%s</a> <button class="button-link" type="submit">%s</button></p>',
            esc_url(admin_url('admin.php?page=wc-settings&tab=checkout&section=' . PayTabsProvider::ID)),
            esc_html__('See what is set in WooCommerce, Settings, Payments, PayTabs', 'mizzey-site'),
            esc_html__('Dismiss this notice', 'mizzey-site'));
        printf('<input type="hidden" name="action" value="%s">', esc_attr(self::DISMISS));
        wp_nonce_field(self::DISMISS);
        echo '</form></div>';
    }

    public static function dismiss(): bool
    {
        $nonce = is_string($_POST['_wpnonce'] ?? null) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        if (! current_user_can('manage_woocommerce') || ! wp_verify_nonce($nonce, self::DISMISS)) {
            return false;
        }
        return (bool) update_user_meta(get_current_user_id(), self::DISMISS, '1');
    }
}
