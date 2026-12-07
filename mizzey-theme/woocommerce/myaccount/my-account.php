<?php
/**
 * The account landmark and responsive section layout (specs/069 slice 2).
 * WooCommerce still dispatches every endpoint and checks access to its content.
 *
 * @package MizzeySite
 * @version 3.5.0
 */

defined('ABSPATH') || exit;

// The order owns its head and section links; a refused order shows only the existing access screen.
if ('view-order' === WC()->query->get_current_endpoint()) {
    echo '<main class="mizzey-account mizzey-account--order">';
    do_action('woocommerce_account_content');
    echo '</main>';
    return;
}
?>
<main class="mizzey-account">
    <?php
    if (\MizzeySite\Theme\AccountHub\shows_inner_head()) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes text and URLs.
        echo \MizzeySite\Theme\AccountHub\inner_head();
    }
    do_action('woocommerce_account_navigation');
    ?>
    <div class="woocommerce-MyAccount-content">
        <?php do_action('woocommerce_account_content'); ?>
    </div>
</main>
