<?php
/**
 * Orders as the ac-orders cards (specs/069 slice 3). WooCommerce supplies the scoped, paged result.
 *
 * @package MizzeySite
 * @version 9.5.0
 */

defined('ABSPATH') || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes text, prices and URLs.
echo \MizzeySite\Theme\AccountOrders\orders($customer_orders, (int) $current_page);
