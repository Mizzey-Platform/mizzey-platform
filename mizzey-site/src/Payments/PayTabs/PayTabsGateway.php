<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments\PayTabs;

use MizzeySite\Payments\PaymentGate;

defined('ABSPATH') || exit;

/** The classic checkout and the Store API both ask this gateway for the hosted page (specs/073 FR-001 to FR-004). */
final class PayTabsGateway extends \WC_Payment_Gateway
{
    public function __construct()
    {
        $this->id = PayTabsProvider::ID;
        $this->method_title = 'PayTabs';
        // The Store API copies the property directly when it saves the order. WooCommerce can build the gateway before
        // the shopper's language is set, so the property is read through __get() and translated at that moment.
        unset($this->title);
        $this->has_fields = false;
        $this->supports = ['products', 'refunds'];
        $this->form_fields = [
            'enabled' => [
                'type'    => 'checkbox',
                'label'   => __('Enable card payments through PayTabs', 'mizzey-site'),
                'default' => 'yes',
            ],
        ];
        $this->init_settings();
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, [$this, 'process_admin_options']);
    }

    /**
     * The settings form, with what the server holds for the connection above it (specs/087 FR-007). It is not a field of
     * the form, because WooCommerce saves every field; it names each value's state and never shows a key or a profile id.
     */
    public function generate_settings_html($form_fields = [], $echo = true)
    {
        $problems = PayTabsProvider::problems();
        $set = __('Set', 'mizzey-site');
        $missing = __('Missing', 'mizzey-site');
        $host = PayTabsProvider::host();
        $rows = [
            __('Profile ID', 'mizzey-site') => match (true) {
                in_array(PayTabsProvider::PROFILE_MISSING, $problems, true) => $missing,
                in_array(PayTabsProvider::PROFILE_INVALID, $problems, true) => __('Not a number', 'mizzey-site'),
                default => $set,
            },
            __('Server key', 'mizzey-site') => in_array(PayTabsProvider::KEY_MISSING, $problems, true) ? $missing : $set,
            __('Address', 'mizzey-site')    => $host !== '' ? $host : __('Not a secure address', 'mizzey-site'),
            __('Mode', 'mizzey-site')       => PayTabsProvider::isLive() ? __('Live', 'mizzey-site') : __('Test', 'mizzey-site'),
        ];
        $html = $this->generate_title_html('connection', [
            'title'       => esc_html__('Connection', 'mizzey-site'),
            'description' => esc_html__('The PayTabs values are kept on the server and cannot be typed in the dashboard.', 'mizzey-site'),
        ]);
        foreach ($rows as $name => $state) {
            $html .= sprintf('<tr><th scope="row" class="titledesc">%s</th><td class="forminp">%s</td></tr>', esc_html($name), esc_html($state));
        }
        $html .= '</table><table class="form-table">' . parent::generate_settings_html($form_fields, false);
        if ($echo) {
            echo $html; // Every part is escaped above or by WooCommerce.
        }

        return $html;
    }

    /** The method's name in the current language, recorded on the order in the shopper's language. */
    public function __get(string $name): mixed
    {
        return $name === 'title' ? __('Card', 'mizzey-site') : null;
    }

    public function __isset(string $name): bool
    {
        return $name === 'title';
    }

    /** The name is the store's word for the method (specs/073 FR-001), never a stored setting. */
    public function __set(string $name, mixed $value): void
    {
        if ($name !== 'title') {
            $this->{$name} = $value;
        }
    }

    public function get_description(): string
    {
        $this->description = __('You’ll enter your card details on the secure PayTabs page.', 'mizzey-site');

        return parent::get_description();
    }

    public function is_available(): bool
    {
        if (! parent::is_available() || PayTabsCheckout::provider() === null) {
            return false;
        }
        $id = absint(get_query_var('order-pay'));
        if ($id === 0) {
            return get_woocommerce_currency() === 'EGP';
        }
        $order = wc_get_order($id);

        return $order instanceof \WC_Order && $order->get_currency('edit') === 'EGP';
    }

    /** @return array{result:string,redirect?:string} */
    public function process_payment($order_id): array
    {
        $id = absint($order_id);
        $order = $id && 'yes' === $this->enabled && PaymentGate::lock('o' . $id) ? PaymentGate::freshOrder($id) : null;
        $provider = $order ? PaymentGate::providerFor($order) : null;
        if ($provider instanceof PayTabsProvider && 'EGP' === $order->get_currency('edit') && $order->needs_payment()) {
            if ($order->has_status('failed')) {
                $order->update_status('pending');
            }
            $url = $order->has_status('pending') ? $provider->openPage($order) : null;
            if ($url === null && $order->has_status('pending')) {
                if (! PayTabsCheckout::pageAllowed($id)) {
                    wc_add_notice(__('Too many payment attempts. Please wait a few minutes and try again.', 'mizzey-site'), 'error');

                    return ['result' => 'failure'];
                }
                $url = $provider->paymentPage($order);
            }
            if ($url !== null) {
                return ['result' => 'success', 'redirect' => $url];
            }
        }

        // The Store API converts this same checkout notice into its in-place error.
        wc_add_notice(__('We could not open the payment page. Please try again.', 'mizzey-site'), 'error');

        return ['result' => 'failure'];
    }

    public function process_refund($order_id, $amount = null, $reason = ''): bool|\WP_Error
    {
        $order = wc_get_order($order_id);
        $provider = $order instanceof \WC_Order ? PaymentGate::providerFor($order) : null;
        $reference = $provider instanceof PayTabsProvider
            ? $provider->refund($order, (string) $order->get_transaction_id('edit'), (int) round((float) $amount * 100))
            : null;
        if ($reference === null) {
            return new \WP_Error('mizzey_paytabs_refund', __('Refund not confirmed. Check the order notes before trying again.', 'mizzey-site'));
        }
        $order->add_order_note(PayTabsProvider::refundNote($reference));

        return true;
    }
}
