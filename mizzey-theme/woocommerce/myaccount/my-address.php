<?php
/**
 * The customer's one address book, replacing WooCommerce's two address columns (ACCT-04).
 *
 * @package MizzeySite
 * @version 9.3.0
 */
defined('ABSPATH') || exit;
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helpers escape every customer value.
echo \MizzeySite\Theme\AccountAddresses\screen();
