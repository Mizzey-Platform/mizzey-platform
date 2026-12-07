<?php
/**
 * The account hub (specs/069 slice 2, ACCT-01, ACCT-08).
 *
 * @package MizzeySite
 * @version 4.4.0
 */

defined('ABSPATH') || exit;

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes at each output boundary.
echo \MizzeySite\Theme\AccountHub\hub();
do_action('woocommerce_account_dashboard');
do_action('woocommerce_before_my_account');
do_action('woocommerce_after_my_account');
