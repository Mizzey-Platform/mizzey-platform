<?php
/**
 * The account section links (specs/069 slice 2, ACCT-01, ACCT-08).
 *
 * @package MizzeySite
 * @version 9.3.0
 */

defined('ABSPATH') || exit;

do_action('woocommerce_before_account_navigation');
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- all link text and attributes are escaped by the helper.
echo \MizzeySite\Theme\AccountHub\navigation();
do_action('woocommerce_after_account_navigation');
