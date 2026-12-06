<?php
/**
 * The page after a reset link is asked for, in the Mizzey card (specs/068, slice 3), as C1-Sign-In-Phone and
 * C1-Sign-In-Desktop draw au-lost-password "sent": the envelope, "Check your email" and the address the link went to.
 * The hooks are WooCommerce's, as in its myaccount/lost-password-confirmation.php 3.9.0.
 *
 * @package MizzeySite
 * @version 3.9.0
 */

declare(strict_types=1);

use function MizzeySite\Theme\Account\back_link;
use function MizzeySite\Theme\Account\envelope;
use function MizzeySite\Theme\Account\layout_close;
use function MizzeySite\Theme\Account\layout_open;
use function MizzeySite\Theme\Account\reset_requested;

if (! defined('ABSPATH')) {
    exit;
}

// WooCommerce can find this template while the theme's functions.php is not loaded (a WP-CLI run with --skip-themes).
if (! function_exists('MizzeySite\Theme\Account\layout_open')) {
    require_once dirname(__DIR__, 2) . '/inc/icons.php';
    require_once dirname(__DIR__, 2) . '/inc/components.php';
    require_once dirname(__DIR__, 2) . '/inc/account.php';
}

// WooCommerce prints its "Password reset email has been sent." notice here; the drawn page says it in its own words.
wc_clear_notices();
$mizzey_email = reset_requested();

echo layout_open(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
echo back_link((string) wc_get_page_permalink('myaccount'), __('Back to sign in', 'mizzey-site')); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
echo envelope(); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed drawing.
?>
<h1 class="mizzey-auth__title" tabindex="-1" data-mizzey-focus><?php esc_html_e('Check your email', 'mizzey-site'); ?></h1>
<?php do_action('woocommerce_before_lost_password_confirmation_message'); ?>
<p class="mizzey-auth__lead" role="status">
	<?php
	if ('' !== $mizzey_email) {
		printf(
			/* translators: %s: the email address the reset link was asked for. */
			esc_html__('If an account exists for %s, we’ve sent it a link to set a new password. It can be used once, for a limited time. If nothing arrives, check your spam folder.', 'mizzey-site'),
			'<span class="mizzey-auth__email" dir="ltr">' . esc_html($mizzey_email) . '</span>'
		);
	} else {
		esc_html_e('If an account exists for that address, we’ve sent it a link to set a new password. It can be used once, for a limited time. If nothing arrives, check your spam folder.', 'mizzey-site');
	}
	?>
</p>
<?php
do_action('woocommerce_after_lost_password_confirmation_message');
echo layout_close(); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.
