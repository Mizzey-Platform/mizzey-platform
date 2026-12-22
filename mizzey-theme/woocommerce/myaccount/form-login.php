<?php
/**
 * The signed-out account page: the Mizzey sign-in card with its Sign in and Create an account tabs (specs/068,
 * slice 3), in place of WooCommerce's two forms side by side. The forms, their field names, nonces and hooks are
 * WooCommerce's own, as in its myaccount/form-login.php 9.9.0; the parts are in inc/account.php.
 *
 * @package MizzeySite
 * @version 9.9.0
 */

declare(strict_types=1);

use function MizzeySite\Theme\Account\code_card;
use function MizzeySite\Theme\Account\code_step;
use function MizzeySite\Theme\Account\current_mode;
use function MizzeySite\Theme\Account\current_tab;
use function MizzeySite\Theme\Account\envelope;
use function MizzeySite\Theme\Account\finished;
use function MizzeySite\Theme\Account\finished_card;
use function MizzeySite\Theme\Account\layout_close;
use function MizzeySite\Theme\Account\layout_open;
use function MizzeySite\Theme\Account\policies_dialog;
use function MizzeySite\Theme\Account\email_in_use;
use function MizzeySite\Theme\Account\field_errors;
use function MizzeySite\Theme\Account\form_hook;
use function MizzeySite\Theme\Account\link_request;
use function MizzeySite\Theme\Account\member_card;
use function MizzeySite\Theme\Account\messages;
use function MizzeySite\Theme\Account\notices;
use function MizzeySite\Theme\Account\password_field;
use function MizzeySite\Theme\Account\protected_page;
use function MizzeySite\Theme\Account\providers;
use function MizzeySite\Theme\Account\required;
use function MizzeySite\Theme\Account\return_line;
use function MizzeySite\Theme\Account\return_to;
use function MizzeySite\Theme\Account\status_template;
use function MizzeySite\Theme\Account\strength;
use function MizzeySite\Theme\Account\tab_url;
use function MizzeySite\Theme\Account\tabs;
use function MizzeySite\Theme\Components\button;
use function MizzeySite\Theme\Components\field;
use function MizzeySite\Theme\Icons\icon;

if (! defined('ABSPATH')) {
    exit;
}

// WooCommerce can find this template while the theme's functions.php is not loaded (a WP-CLI run with --skip-themes):
// the parts it needs are then loaded here. Each file only declares functions.
if (! function_exists('MizzeySite\Theme\Account\current_tab')) {
    require_once dirname(__DIR__, 2) . '/inc/icons.php';
    require_once dirname(__DIR__, 2) . '/inc/components.php';
    require_once dirname(__DIR__, 2) . '/inc/account.php';
}

// A page of the account that needs sign-in (Orders, an order, Addresses...): sy-sign-in-required, carrying the page.
$mizzey_protected = protected_page();
if ('' !== $mizzey_protected) {
    echo required('sign-in', $mizzey_protected); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
    return;
}

// After a step that ended (a new password saved, a sign-in link that can't be used): the drawn card in place of the
// tabs. WooCommerce's notice for it is not shown as well.
$mizzey_finished = finished();
if ('' !== $mizzey_finished) {
    wc_clear_notices();
    echo layout_open('customer_login') . finished_card($mizzey_finished) . layout_close(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
    return;
}

// Create an account's code step (specs/068 slice 4): after a valid form, the code sent to the address, in place of
// the tabs. The step prints its own notices, and after them any other notice WooCommerce queued.
$mizzey_code = code_step();
if (null !== $mizzey_code) {
    echo layout_open('customer_login', (string) $mizzey_code['name']) . code_card($mizzey_code) . layout_close(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
    return;
}
// Use a different email: the form's values come back (never the password).
$mizzey_kept = class_exists(MizzeySite\Accounts\CodeStep::class) ? MizzeySite\Accounts\CodeStep::kept() : [];

$mizzey_open     = 'yes' === get_option('woocommerce_enable_myaccount_registration');
// The page a visitor asked for before signing in (sy-sign-in-required), checked to be on this site.
$mizzey_return   = return_to();
$mizzey_tab      = $mizzey_open ? current_tab() : 'sign-in';
// The sign-in link view (017) takes the place of the tabs and the Sign in form; it answers its own form first.
$mizzey_mode     = current_mode();
$mizzey_link     = 'link' === $mizzey_mode ? link_request() : ['state' => '', 'email' => ''];
// The tabs are printed only with registration open and outside the sign-in link view; a panel names its tab only then.
$mizzey_tabbed   = $mizzey_open && 'link' !== $mizzey_mode;
// A refused registration's errors show under their fields only (the owner's ruling of 7 December 2026: no summary).
$mizzey_errors   = field_errors();
$mizzey_notices  = notices();
$mizzey_in_use   = email_in_use();
$mizzey_failed   = isset($_POST['login']) && '' !== $mizzey_notices; // phpcs:ignore WordPress.Security.NonceVerification -- the outcome only.
// A registration refused with no field in error (the bot check, a limit): its password, emptied, takes the focus as Sign in's does.
$mizzey_again    = isset($_POST['register']) && '' !== $mizzey_notices && [] === $mizzey_errors && ! $mizzey_in_use; // phpcs:ignore WordPress.Security.NonceVerification -- the outcome only.
$mizzey_providers = providers();
// phpcs:disable WordPress.Security.NonceVerification -- values a failed form posted, shown back to the shopper.
$mizzey_username = isset($_POST['username']) && is_string($_POST['username']) ? wp_unslash($_POST['username']) : '';
$mizzey_email    = isset($_POST['email']) && is_string($_POST['email']) ? wp_unslash($_POST['email']) : (string) ($mizzey_kept['email'] ?? '');
// The names typed on Create an account (the owner's ruling of 19 December 2026), or kept by Use a different email.
$mizzey_first    = isset($_POST['mizzey_first_name']) && is_string($_POST['mizzey_first_name']) ? wp_unslash($_POST['mizzey_first_name']) : (string) ($mizzey_kept['first'] ?? '');
$mizzey_last     = isset($_POST['mizzey_last_name']) && is_string($_POST['mizzey_last_name']) ? wp_unslash($_POST['mizzey_last_name']) : (string) ($mizzey_kept['last'] ?? '');
$mizzey_unagreed = isset($mizzey_errors['reg_mizzey_terms']);
$mizzey_agreed   = isset($_POST['register'], $_POST['mizzey_terms']) || [] !== $mizzey_kept;
// phpcs:enable
// The drawn terms line links WooCommerce's privacy page; with it there, WooCommerce's own privacy text is not repeated.
$mizzey_terms_page   = function_exists('wc_terms_and_conditions_page_id') ? (int) wc_terms_and_conditions_page_id() : 0;
$mizzey_privacy_page = function_exists('wc_privacy_policy_page_id') ? (int) wc_privacy_policy_page_id() : 0;
$mizzey_privacy_url  = $mizzey_privacy_page > 0 && 'publish' === get_post_status($mizzey_privacy_page) ? (string) get_permalink($mizzey_privacy_page) : '';
$mizzey_required = '<p class="mizzey-auth__required">' . esc_html__('All fields are required unless marked optional.', 'mizzey-site') . '</p>';
?>
<div class="mizzey-auth" id="customer_login" data-mizzey-auth data-messages="<?php echo esc_attr(messages()); ?>">
	<?php echo status_template(); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
	<aside class="mizzey-auth__aside">
		<?php // The card reads "Your name" and never the email; on Create an account the first and last name print on it as they are typed (the owner's ruling of 19 December 2026, account.js signUpCard()). ?>
		<?php echo member_card(''); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
		<p class="mizzey-auth__aside-title"><?php esc_html_e('Your Mizzey card', 'mizzey-site'); ?></p>
		<p class="mizzey-auth__aside-text"><?php esc_html_e('Orders, addresses and your wishlist, in one place.', 'mizzey-site'); ?></p>
	</aside>
	<div class="mizzey-auth__card">
		<?php if ('sent' === $mizzey_link['state']) : ?>
			<?php echo envelope(); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed drawing. ?>
			<h1 class="mizzey-auth__title" tabindex="-1" data-mizzey-focus><?php esc_html_e('Check your email', 'mizzey-site'); ?></h1>
		<?php elseif ('link' === $mizzey_mode) : ?>
			<a class="mizzey-auth__back" href="<?php echo esc_url(tab_url('sign-in')); ?>"><?php echo icon('back', ['size' => 20]); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed icon. ?><span><?php esc_html_e('Sign in with a password instead', 'mizzey-site'); ?></span></a>
			<h1 class="mizzey-auth__title"><?php esc_html_e('Sign in with an email link', 'mizzey-site'); ?></h1>
			<p class="mizzey-auth__lead"><?php esc_html_e('We’ll email you a link that signs you in, so you don’t need your password. The link works once.', 'mizzey-site'); ?></p>
		<?php else : ?>
		<h1 class="mizzey-auth__title"><?php $mizzey_open ? esc_html_e('Sign in or create an account', 'mizzey-site') : esc_html_e('Sign in', 'mizzey-site'); ?></h1>
		<?php echo '' !== $mizzey_return ? return_line() : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
		<?php
		if ($mizzey_tabbed) {
			echo tabs(['sign-in' => __('Sign in', 'mizzey-site'), 'register' => __('Create an account', 'mizzey-site')], $mizzey_tab); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		}
		?>
		<?php endif; ?>
		<div class="mizzey-auth__notices" aria-live="polite"><?php echo $mizzey_notices; // phpcs:ignore WordPress.Security.EscapeOutput -- notices escaped where they are built, or printed by their own hooks. ?></div><!-- /notices -->

		<section class="mizzey-auth__panel" id="mizzey-auth-sign-in"<?php echo $mizzey_tabbed ? ' aria-labelledby="mizzey-auth-tab-sign-in"' : ''; ?><?php echo 'sign-in' === $mizzey_tab && '' === $mizzey_mode ? '' : ' hidden'; ?>>
			<?php echo $mizzey_providers; // phpcs:ignore WordPress.Security.EscapeOutput -- printed by 024's button and built from escaped parts. ?>
			<?php echo $mizzey_required; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above. ?>
			<form class="<?php echo esc_attr(implode(' ', ['woocommerce-form', 'woocommerce-form-login', 'login', 'mizzey-auth__form'])); ?>" method="post" data-mizzey-auth-form="sign-in">
				<?php do_action('woocommerce_login_form_start'); ?>
				<?php
				echo field(['id' => 'username', 'name' => 'username', 'label' => __('Email address', 'mizzey-site'), 'autocomplete' => 'username', 'value' => $mizzey_username, 'required' => true, 'dir' => 'ltr']); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
				echo password_field(['id' => 'password', 'name' => 'password', 'label' => __('Password', 'mizzey-site'), 'autocomplete' => 'current-password', 'required' => true], $mizzey_failed); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
				?>
				<?php // Keep me signed in, unticked (the owner's ruling of 7 December 2026): WordPress's rememberme, so ticked keeps the shopper signed in on this device and unticked ends the session with the browser. ?>
				<label class="<?php echo esc_attr(implode(' ', ['mizzey-check', 'mizzey-auth__remember'])); ?>">
					<input type="checkbox" class="mizzey-check__box" name="rememberme" id="rememberme" value="forever" />
					<span class="mizzey-check__tick" aria-hidden="true"><?php echo icon('tick', ['size' => 20]); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed icon. ?></span>
					<span><?php esc_html_e('Keep me signed in', 'mizzey-site'); ?></span>
				</label>
				<p class="mizzey-auth__forgot"><a href="<?php echo esc_url(wp_lostpassword_url()); ?>"><?php esc_html_e('Forgot your password?', 'mizzey-site'); ?></a></p>
				<?php // Directly above the button: the bot check's widget (spec 070 FR-001) stands here when it is shown. ?>
				<?php do_action('woocommerce_login_form'); ?>
				<?php if ('' !== $mizzey_return) : ?>
					<input type="hidden" name="redirect" value="<?php echo esc_url($mizzey_return); ?>" />
				<?php endif; ?>
				<?php wp_nonce_field('woocommerce-login', 'woocommerce-login-nonce'); ?>
				<button type="submit" class="<?php echo esc_attr(implode(' ', ['mizzey-button', 'mizzey-button--primary', 'mizzey-button--block', 'woocommerce-form-login__submit'])); ?>" name="login" value="<?php esc_attr_e('Log in', 'woocommerce'); ?>" data-mizzey-busy="<?php esc_attr_e('Checking', 'mizzey-site'); ?>"><span class="mizzey-button__label"><?php esc_html_e('Sign in', 'mizzey-site'); ?></span></button>
				<?php form_hook('woocommerce_login_form_end'); ?>
			</form>
			<?php if (class_exists(MizzeySite\Accounts\SignInLink::class)) : ?>
				<p class="mizzey-auth__link-row"><a class="mizzey-auth__link-entry" href="<?php echo esc_url(add_query_arg('mode', 'link', tab_url('sign-in'))); ?>"><?php esc_html_e('Email me a sign-in link instead', 'mizzey-site'); ?></a></p>
			<?php endif; ?>
		</section>

		<?php if ('link' === $mizzey_mode) : ?>
		<section class="mizzey-auth__panel" id="mizzey-auth-link" aria-label="<?php esc_attr_e('Sign in with an email link', 'mizzey-site'); ?>">
			<?php if ('sent' === $mizzey_link['state']) : ?>
				<p class="mizzey-auth__lead" role="status">
					<?php
					if ('' !== $mizzey_link['email']) {
						printf(
							/* translators: %s: the email address the shopper typed. */
							esc_html__('If an account exists for %s, we’ve sent it a link that signs you in. It works once, for a limited time. Open it on this device or any other.', 'mizzey-site'),
							'<span class="mizzey-auth__email" dir="ltr">' . esc_html($mizzey_link['email']) . '</span>'
						);
					} else {
						// The address is shown once; a refresh of the sent page says the same without it, and sends nothing.
						echo esc_html(MizzeySite\Accounts\LinkRequestForm::sentMessage());
					}
					?>
				</p>
				<?php echo button(['label' => __('Back to sign in', 'mizzey-site'), 'variant' => 'secondary', 'block' => true, 'url' => tab_url('sign-in')]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
			<?php else : ?>
				<form method="post" class="mizzey-auth__form" action="<?php echo esc_url(add_query_arg('mode', 'link', tab_url('sign-in'))); ?>" data-mizzey-auth-form="link">
					<?php echo field(['id' => 'mizzey_link_email', 'name' => 'mizzey_link_email', 'type' => 'email', 'label' => __('Email address', 'mizzey-site'), 'autocomplete' => 'email', 'value' => $mizzey_link['email'], 'required' => true, 'autofocus' => 'request' !== $mizzey_link['state'], 'error' => 'invalid' === $mizzey_link['state'] ? __('Enter a valid email address, for example name@example.com.', 'mizzey-site') : '']); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
					<?php wp_nonce_field('mizzey-link', 'mizzey-link-nonce', false); ?>
					<?php // The bot check's slot (spec 070 FR-001), checked at the sign-in link route. ?>
					<?php echo MizzeySite\Security\Turnstile::slot('sign-in'); // phpcs:ignore WordPress.Security.EscapeOutput -- markup() escapes every value. ?>
					<?php echo button(['label' => __('Email me a link', 'mizzey-site'), 'block' => true, 'type' => 'submit', 'attrs' => ['data-mizzey-busy' => __('Sending', 'mizzey-site')]]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
				</form>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<?php if ($mizzey_open) : ?>
		<section class="mizzey-auth__panel" id="mizzey-auth-register"<?php echo $mizzey_tabbed ? ' aria-labelledby="mizzey-auth-tab-register"' : ''; ?><?php echo 'register' === $mizzey_tab ? '' : ' hidden'; ?>>
			<p class="mizzey-auth__intro"><?php esc_html_e('Your name, an email address and a password are all you need.', 'mizzey-site'); ?></p>
			<?php echo $mizzey_providers; // phpcs:ignore WordPress.Security.EscapeOutput -- as above. ?>
			<?php // No "All fields are required" line here: every field is required, and the news box says Optional itself. ?>
			<form method="post" class="<?php echo esc_attr(implode(' ', ['woocommerce-form', 'woocommerce-form-register', 'register', 'mizzey-auth__form'])); ?>" data-mizzey-auth-form="register" <?php do_action('woocommerce_register_form_tag'); ?>>
				<?php if ('no' === get_option('woocommerce_registration_generate_username')) : ?>
					<?php echo field(['id' => 'reg_username', 'name' => 'username', 'label' => __('Username', 'woocommerce'), 'autocomplete' => 'username', 'value' => $mizzey_username, 'required' => true]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
				<?php endif; ?>
				<?php
				// The first and last name, required (the owner's ruling of 19 December 2026): side by side from 1024 px,
				// stacked on the phone, drawn as the Complete your profile step's name fields (C1-Sign-Up-Flow).
				$mizzey_names = field(['id' => 'reg_mizzey_first_name', 'name' => 'mizzey_first_name', 'label' => __('First name', 'mizzey-site'), 'autocomplete' => 'given-name', 'value' => $mizzey_first, 'required' => true, 'error' => $mizzey_errors['reg_mizzey_first_name'] ?? ''])
					. field(['id' => 'reg_mizzey_last_name', 'name' => 'mizzey_last_name', 'label' => __('Last name', 'mizzey-site'), 'autocomplete' => 'family-name', 'value' => $mizzey_last, 'required' => true, 'error' => $mizzey_errors['reg_mizzey_last_name'] ?? '']);
				echo '<div class="mizzey-auth__names">' . $mizzey_names . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes.
				?>
				<?php echo field(['id' => 'reg_email', 'name' => 'email', 'type' => 'email', 'label' => __('Email address', 'mizzey-site'), 'autocomplete' => 'email', 'value' => $mizzey_email, 'required' => true, 'error' => $mizzey_in_use ? __('This email address is already registered.', 'mizzey-site') : ($mizzey_errors['reg_email'] ?? '')]); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
				<?php if ('no' === get_option('woocommerce_registration_generate_password')) : ?>
					<?php echo password_field(['id' => 'reg_password', 'name' => 'password', 'label' => __('Password', 'mizzey-site'), 'autocomplete' => 'new-password', 'required' => true, 'helper' => __('At least 10 characters. A few words together work well.', 'mizzey-site'), 'error' => $mizzey_errors['reg_password'] ?? ''], $mizzey_again) . strength('reg_password'); // phpcs:ignore WordPress.Security.EscapeOutput -- the component escapes. ?>
				<?php else : ?>
					<p class="mizzey-auth__intro"><?php esc_html_e('A link to set a new password will be sent to your email address.', 'woocommerce'); ?></p>
				<?php endif; ?>
				<?php
				// Create account asks only the email, the password and the terms (the owner's ruling of 13 December 2026):
				// 017's mobile number is asked after the account is made (Complete your profile), so its field is not printed.
				$mizzey_phone_hook = class_exists(MizzeySite\Accounts\PhoneSignIn::class) ? has_action('woocommerce_register_form_start', [MizzeySite\Accounts\PhoneSignIn::class, 'field']) : false;
				if (false !== $mizzey_phone_hook) {
					remove_action('woocommerce_register_form_start', [MizzeySite\Accounts\PhoneSignIn::class, 'field'], (int) $mizzey_phone_hook);
				}
				do_action('woocommerce_register_form_start');
				if (false !== $mizzey_phone_hook) {
					add_action('woocommerce_register_form_start', [MizzeySite\Accounts\PhoneSignIn::class, 'field'], (int) $mizzey_phone_hook);
				}
				?>
				<div class="mizzey-auth__terms">
					<label class="mizzey-check">
						<input type="checkbox" class="mizzey-check__box" name="mizzey_terms" id="reg_mizzey_terms" value="yes" required aria-describedby="reg_mizzey_terms-message"<?php echo $mizzey_agreed ? ' checked' : ''; ?><?php echo $mizzey_unagreed ? ' aria-invalid="true"' : ''; ?> />
						<span class="mizzey-check__tick" aria-hidden="true"><?php echo MizzeySite\Theme\Icons\icon('tick', ['size' => 20]); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed icon. ?></span>
						<span><?php esc_html_e('I agree to the terms and conditions and the privacy policy.', 'mizzey-site'); ?></span>
					</label>
					<span class="mizzey-field__message" id="reg_mizzey_terms-message"><?php if ($mizzey_unagreed) : ?><span class="mizzey-field__message-icon" aria-hidden="true"><?php echo icon('alert', ['size' => 16]); // phpcs:ignore WordPress.Security.EscapeOutput -- a fixed icon. ?></span><span class="mizzey-field__message-text"><?php echo esc_html($mizzey_errors['reg_mizzey_terms']); ?></span><?php endif; ?></span>
					<?php
					// One link opens the terms and the privacy policy together, in one window with two tabs (the owner's ruling
					// of 13 December 2026; board C1-Terms-Popup). Without script it opens the terms page, and the privacy page
					// is linked from the window's own text and from the page footer.
					$mizzey_terms_url = $mizzey_terms_page > 0 && 'publish' === get_post_status($mizzey_terms_page) ? (string) get_permalink($mizzey_terms_page) : '';
					$mizzey_read_url  = '' !== $mizzey_terms_url ? $mizzey_terms_url : $mizzey_privacy_url;
					?>
					<?php if ('' !== $mizzey_read_url) : ?>
						<span class="mizzey-auth__reads">
							<a class="mizzey-auth__read" href="<?php echo esc_url($mizzey_read_url); ?>" data-mizzey-policies><?php esc_html_e('Read the terms and the privacy policy', 'mizzey-site'); ?></a>
						</span>
						<noscript><span class="mizzey-auth__reads">
							<?php if ('' !== $mizzey_terms_url && '' !== $mizzey_privacy_url) : ?>
								<a class="mizzey-auth__read" href="<?php echo esc_url($mizzey_privacy_url); ?>"><?php esc_html_e('Read the privacy policy', 'mizzey-site'); ?></a>
							<?php endif; ?>
						</span></noscript>
					<?php endif; ?>
					<?php echo policies_dialog($mizzey_terms_page, $mizzey_privacy_page); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts. ?>
				</div>
				<?php
				$mizzey_wc_privacy = '' !== $mizzey_privacy_url ? has_action('woocommerce_register_form', 'wc_registration_privacy_policy_text') : false;
				if (false !== $mizzey_wc_privacy) {
					remove_action('woocommerce_register_form', 'wc_registration_privacy_policy_text', (int) $mizzey_wc_privacy);
				}
				do_action('woocommerce_register_form');
				if (false !== $mizzey_wc_privacy) {
					add_action('woocommerce_register_form', 'wc_registration_privacy_policy_text', (int) $mizzey_wc_privacy);
				}
				?>
				<?php if ('' !== $mizzey_return) : ?>
					<input type="hidden" name="redirect" value="<?php echo esc_url($mizzey_return); ?>" />
				<?php endif; ?>
				<?php wp_nonce_field('woocommerce-register', 'woocommerce-register-nonce'); ?>
				<button type="submit" class="<?php echo esc_attr(implode(' ', ['mizzey-button', 'mizzey-button--primary', 'mizzey-button--block', 'woocommerce-form-register__submit'])); ?>" name="register" value="<?php esc_attr_e('Register', 'woocommerce'); ?>" data-mizzey-busy="<?php esc_attr_e('Updating', 'mizzey-site'); ?>"><span class="mizzey-button__label"><?php esc_html_e('Create account', 'mizzey-site'); ?></span></button>
				<?php form_hook('woocommerce_register_form_end'); ?>
			</form>
		</section>
		<?php endif; ?>
	</div>
</div>
<?php do_action('woocommerce_after_customer_login_form'); ?>
