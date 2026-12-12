<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Payments\PayTabs;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined('ABSPATH') || exit;

/** The checkout block shares the gateway's switch, availability and Store words (specs/073 FR-001). */
final class PayTabsBlocks extends AbstractPaymentMethodType
{
    protected $name = PayTabsProvider::ID;

    public function initialize(): void
    {
        // WooCommerce already loads the gateway's settings.
    }

    public function is_active(): bool
    {
        return PayTabsCheckout::gateway()?->is_available() ?? false;
    }

    public function get_payment_method_script_handles(): array
    {
        $file = 'assets/paytabs.js';
        wp_register_script('mizzey-paytabs', plugins_url('mizzey-site/' . $file),
            ['wc-blocks-registry', 'wc-settings', 'wp-element'], (string) filemtime(dirname(__DIR__, 3) . '/' . $file), true);

        return ['mizzey-paytabs'];
    }

    public function get_payment_method_data(): array
    {
        $gateway = PayTabsCheckout::gateway();

        return $gateway ? ['title' => $gateway->get_title(), 'description' => $gateway->get_description()] : [];
    }
}
