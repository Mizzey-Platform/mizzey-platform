<?php
/**
 * The account's responsive section layout (specs/069 slice 2). The page's one main landmark, and the target of the skip
 * link, is the template's content (templates/index.html), signed in or out.
 * WooCommerce still dispatches every endpoint and checks access to its content.
 *
 * @package MizzeySite
 * @version 3.5.0
 */

defined('ABSPATH') || exit;

// The order owns its head and section links; a refused order shows only the existing access screen.
if ('view-order' === WC()->query->get_current_endpoint()) {
    echo '<div class="mizzey-account mizzey-account--order">';
    do_action('woocommerce_account_content');
    echo '</div>';
    return;
}
?>
<div class="mizzey-account">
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
</div>
