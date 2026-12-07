<?php
/**
 * The account landmark and responsive section layout (specs/069 slice 2).
 * WooCommerce still dispatches every endpoint and checks access to its content.
 *
 * @package MizzeySite
 * @version 3.5.0
 */

defined('ABSPATH') || exit;
?>
<main class="mizzey-account">
    <?php
    if ('dashboard' !== \MizzeySite\Theme\AccountHub\current_section()) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes text and URLs.
        echo \MizzeySite\Theme\AccountHub\inner_head();
    }
    do_action('woocommerce_account_navigation');
    ?>
    <div class="woocommerce-MyAccount-content">
        <?php do_action('woocommerce_account_content'); ?>
    </div>
</main>
