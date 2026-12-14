<?php
/**
 * The lost password page in the Mizzey card (specs/068, slice 3), as C1-Sign-In-Phone and C1-Sign-In-Desktop draw
 * au-lost-password: "Reset your password" with one email field. The form is WooCommerce's (its field name, nonce and
 * hooks, as in its myaccount/form-lost-password.php 9.2.0), so the reset stays its single-use, time-limited link.
 *
 * WooCommerce also shows this page when a reset link no longer works. The card then shows au-reset-password's drawn
 * page for that link, "This link has expired" or "This link has already been used", in place of its notice.
 *
 * @package MizzeySite
 * @version 9.2.0
 */

declare(strict_types=1);

use function MizzeySite\Theme\Account\back_link;
use function MizzeySite\Theme\Account\layout_close;
use function MizzeySite\Theme\Account\layout_open;
use function MizzeySite\Theme\Account\lost_request;
use function MizzeySite\Theme\Account\notices;
use function MizzeySite\Theme\Account\reset_link;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\field;

if (! defined('ABSPATH')) {
    exit;
}

// WooCommerce can find this template while the theme's functions.php is not loaded (a WP-CLI run with --skip-themes).
if (! function_exists('MizzeySite\Theme\Account\layout_open')) {
    require_once dirname(__DIR__, 2) . '/inc/icons.php';
    require_once dirname(__DIR__, 2) . '/inc/components.php';
    require_once dirname(__DIR__, 2) . '/inc/account.php';
}

$mizzey_account = (string) wc_get_page_permalink('myaccount');
$mizzey_lost    = (string) wc_lostpassword_url();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WooCommerce's own flag for a link it moved into its cookie.
$mizzey_from_link = isset($_GET['show-reset-form']);
$mizzey_link      = $mizzey_from_link ? reset_link() : ['state' => 'none', 'user' => null];

echo layout_open(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.

if ($mizzey_from_link && 'valid' !== $mizzey_link['state']) :
    // The link no longer works: WooCommerce's "This key is invalid" notice gives way to the drawn page.
    wc_clear_notices();
    $mizzey_expired = 'expired' === $mizzey_link['state'];
    ?>
	<h1 class="mizzey-auth__title"><?php $mizzey_expired ? esc_html_e('This link has expired', 'mizzey-site') : esc_html_e('This link has already been used', 'mizzey-site'); ?></h1>
	<p class="mizzey-auth__lead"><?php $mizzey_expired ? esc_html_e('Reset links work for a limited time. Ask for a new one and use it soon.', 'mizzey-site') : esc_html_e('Each reset link works once. If you still need to change your password, ask for a new link.', 'mizzey-site'); ?></p>
	<section class="<?php echo esc_attr(implode(' ', ['mizzey-auth__panel', 'mizzey-auth__actions'])); ?>" id="mizzey-auth-reset" aria-label="<?php esc_attr_e('Reset your password', 'mizzey-site'); ?>">
		<?php
		echo button(['label' => __('Send a new link', 'mizzey-site'), 'block' => true, 'url' => $mizzey_lost]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
		echo button(['label' => __('Sign in', 'mizzey-site'), 'variant' => 'secondary', 'block' => true, 'url' => $mizzey_account]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
		?>
	</section>
    <?php
else :
    $mizzey_request = lost_request();
    $mizzey_notices = notices('woocommerce_before_lost_password_form');
    ?>
	<?php echo back_link($mizzey_account, __('Back to sign in', 'mizzey-site')); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
	<h1 class="mizzey-auth__title"><?php esc_html_e('Reset your password', 'mizzey-site'); ?></h1>
	<p class="mizzey-auth__lead"><?php esc_html_e('Enter the email address of your account and we’ll send you a link to set a new password.', 'mizzey-site'); ?></p>
	<div class="mizzey-auth__notices" aria-live="polite"><?php echo $mizzey_notices; // phpcs:ignore WordPress.Security.EscapeOutput -- notices escaped where they are built, or printed by their own hooks. ?></div><!-- /notices -->
	<section class="mizzey-auth__panel" id="mizzey-auth-lost" aria-label="<?php esc_attr_e('Reset your password', 'mizzey-site'); ?>">
		<form method="post" class="<?php echo esc_attr(implode(' ', ['woocommerce-ResetPassword', 'lost_reset_password', 'mizzey-auth__form'])); ?>" data-mizzey-auth-form="lost">
			<?php
			echo field( // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
				[
					'id'           => 'user_login',
					'name'         => 'user_login',
					'type'         => 'email',
					'label'        => __('Email address', 'mizzey-site'),
					'autocomplete' => 'email',
					'value'        => $mizzey_request['email'],
					'required'     => true,
					'autofocus'    => 'request' !== $mizzey_request['state'],
					'error'        => 'invalid' === $mizzey_request['state'] ? __('Enter a valid email address, for example name@example.com.', 'mizzey-site') : '',
				]
			);
			?>
			<?php do_action('woocommerce_lostpassword_form'); ?>
			<input type="hidden" name="wc_reset_password" value="true" />
			<?php wp_nonce_field('lost_password', 'woocommerce-lost-password-nonce'); ?>
			<?php echo button(['label' => __('Send reset link', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'attrs' => ['data-mizzey-busy' => __('Sending', 'mizzey-site')]]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
		</form>
	</section>
    <?php
endif;

echo layout_close(); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.

do_action('woocommerce_after_lost_password_form');
