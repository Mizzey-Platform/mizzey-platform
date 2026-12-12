<?php
/** Profile and password, specs/069 slice 7. Native WooCommerce save handler and nonce.
 * Checked against WooCommerce 11.0.0's template: its form hooks (woocommerce_edit_account_form and the rest) are not
 * fired, as no extension on this store adds fields to this form; one added later needs them here.
 * @package MizzeySite
 * @version 11.0.0
 */
defined('ABSPATH') || exit;
echo \MizzeySite\Theme\AccountProfile\page(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shared components escape their arguments.
