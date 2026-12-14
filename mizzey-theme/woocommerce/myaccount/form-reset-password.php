<?php
/**
 * Set a new password, in the Mizzey card (specs/068, slice 3), as C1-Sign-In-Phone and C1-Sign-In-Desktop draw
 * au-reset-password "valid_link": the account named, one password field with its Show button, and Save new password.
 * The form is WooCommerce's (its key, login, nonce and hooks, as in its myaccount/form-reset-password.php 9.2.0), so the
 * link stays single-use and time-limited. The one field stands for WooCommerce's two (PasswordResetForm::ONE).
 *
 * @package MizzeySite
 * @version 9.2.0
 */

declare(strict_types=1);

use function MizzeySite\Theme\Account\layout_close;
use function MizzeySite\Theme\Account\layout_open;
use function MizzeySite\Theme\Account\notices;
use function MizzeySite\Theme\Account\password_field;
use function MizzeySite\Theme\Account\reset_error;
use function MizzeySite\Theme\Account\strength;
use function MizzeySite\Theme\Components\button;

if (! defined('ABSPATH')) {
    exit;
}

// WooCommerce can find this template while the theme's functions.php is not loaded (a WP-CLI run with --skip-themes).
if (! function_exists('MizzeySite\Theme\Account\layout_open')) {
    require_once dirname(__DIR__, 2) . '/inc/icons.php';
    require_once dirname(__DIR__, 2) . '/inc/components.php';
    require_once dirname(__DIR__, 2) . '/inc/account.php';
}

$mizzey_login   = isset($args['login']) ? (string) $args['login'] : '';
$mizzey_key     = isset($args['key']) ? (string) $args['key'] : '';
$mizzey_user    = '' !== $mizzey_login ? get_user_by('login', $mizzey_login) : false;
// The link's owner, for the meter's words (R3), only when the key is still good for that login.
$mizzey_owner   = $mizzey_user instanceof WP_User && '' !== $mizzey_key && ! is_wp_error(check_password_reset_key($mizzey_key, $mizzey_login)) ? $mizzey_user : null;
$mizzey_email   = $mizzey_user instanceof WP_User ? (string) $mizzey_user->user_email : '';
$mizzey_error   = reset_error();
$mizzey_notices = notices('woocommerce_before_reset_password_form');

echo layout_open(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
?>
<h1 class="mizzey-auth__title"><?php esc_html_e('Set a new password', 'mizzey-site'); ?></h1>
<?php if ('' !== $mizzey_email) : ?>
<p class="<?php echo esc_attr(implode(' ', ['mizzey-auth__lead', 'mizzey-auth__lead--account'])); ?>">
	<?php
	printf(
		/* translators: %s: the email address of the account whose password is being set. */
		esc_html__('For the account %s', 'mizzey-site'),
		'<span class="mizzey-auth__email" dir="ltr">' . esc_html($mizzey_email) . '</span>'
	);
	?>
</p>
<?php endif; ?>
<div class="mizzey-auth__notices" aria-live="polite"><?php echo $mizzey_notices; // phpcs:ignore WordPress.Security.EscapeOutput -- notices escaped where they are built, or printed by their own hooks. ?></div><!-- /notices -->
<section class="mizzey-auth__panel" id="mizzey-auth-reset" aria-label="<?php esc_attr_e('Set a new password', 'mizzey-site'); ?>">
	<form method="post" class="<?php echo esc_attr(implode(' ', ['woocommerce-ResetPassword', 'lost_reset_password', 'mizzey-auth__form'])); ?>" data-mizzey-auth-form="reset">
		<?php
		echo password_field( // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
			[
				'id'           => 'password_1',
				'name'         => 'password_1',
				'label'        => __('New password', 'mizzey-site'),
				'autocomplete' => 'new-password',
				'required'     => true,
				'helper'       => __('At least 10 characters. A few words together work well.', 'mizzey-site'),
				'error'        => $mizzey_error,
			],
			true
		);
		echo strength('password_1', $mizzey_owner); // phpcs:ignore WordPress.Security.EscapeOutput -- the function escapes.
		?>
		<input type="hidden" name="reset_key" value="<?php echo esc_attr($mizzey_key); ?>" />
		<input type="hidden" name="reset_login" value="<?php echo esc_attr($mizzey_login); ?>" />
		<?php do_action('woocommerce_resetpassword_form'); ?>
		<input type="hidden" name="wc_reset_password" value="true" />
		<?php if (class_exists(MizzeySite\Accounts\PasswordResetForm::class)) : ?>
		<input type="hidden" name="<?php echo esc_attr(MizzeySite\Accounts\PasswordResetForm::ONE); ?>" value="1" />
		<?php endif; ?>
		<?php wp_nonce_field('reset_password', 'woocommerce-reset-password-nonce'); ?>
		<?php echo button(['label' => __('Save new password', 'mizzey-site'), 'type' => 'submit', 'block' => true, 'attrs' => ['data-mizzey-busy' => __('Updating', 'mizzey-site')]]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
	</form>
</section>
<?php
echo layout_close(); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup.

do_action('woocommerce_after_reset_password_form');
