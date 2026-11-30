<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Signups;

defined('ABSPATH') || exit;

/**
 * Lists the sign-ups on CoreX's Data screen (SignupSource), where CoreX and its corex-config are active; without them
 * nothing is loaded and nothing changes.
 *
 * CoreX's older export address (`admin-post.php?action=corex_data_export`) writes any registered source without asking
 * what it declares. Nothing prints a link to it, and it is refused for this source all the same.
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class SignupData
{
    private static bool $listed = false;

    public static function register(): void
    {
        add_action('corex_booted', [self::class, 'list'], 20);
        add_action('admin_post_corex_data_export', [self::class, 'refuse'], 1);
        if (class_exists('\Corex\Boot') && \Corex\Boot::booted()) {
            self::list(\Corex\Boot::app());
        }
    }

    /** @param mixed $app */
    public static function list($app = null): void
    {
        $needs = ['DataRegistry', 'DataQuery', 'QueryableDataSource', 'FieldAwareDataSource', 'CapabilityAwareDataSource', 'CategorisedDataSource'];
        $there = static fn (string $name): bool => class_exists('\Corex\Config\Data\\' . $name) || interface_exists('\Corex\Config\Data\\' . $name);
        if (self::$listed || ! is_object($app) || ! method_exists($app, 'container') || array_filter($needs, $there) !== $needs) {
            return;
        }
        self::$listed = true;
        try {
            require_once __DIR__ . '/SignupSource.php';
            $app->container()->make(\Corex\Config\Data\DataRegistry::class)->register(new SignupSource());
        } catch (\Throwable $e) {
            // The staff's own screen does not depend on it.
            if (function_exists('wc_get_logger')) {
                wc_get_logger()->warning('The sign-ups could not be listed on the Data screen: ' . $e->getMessage(), ['source' => SignupService::LOG]);
            }
        }
    }

    public static function refuse(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- it only refuses.
        $source = isset($_GET['source']) && is_string($_GET['source']) ? sanitize_key(wp_unslash($_GET['source'])) : '';
        if ($source === 'mizzey-signups') {
            wp_die(esc_html__('The sign-up list is not exported.', 'mizzey-site'), '', ['response' => 403]);
        }
    }
}
