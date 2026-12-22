<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * Cloudflare Turnstile on the six shopper forms (FR-001): sign-in, create account, lost password, the review form and
 * guest order tracking in managed mode, and guest checkout in invisible mode. Each form prints a slot; our script
 * loads Cloudflare's only when the shopper starts using a form that has one, and the server checks the token with
 * siteverify, once, for that form's action and this store's host. Google sign-in, signed-in checkout and the machine
 * callbacks never pass through these hooks.
 *
 * When Cloudflare cannot be reached, or answers that the fault is ours or its own, the request goes through (the
 * challenge fails open, never the forms' other checks), the fault is logged and the operations role is told, at most
 * once an hour. A refused token is kept in the refusal record under the name `turnstile`, keyed by the visitor's
 * network hashed, for the daily summary (FR-014).
 *
 * The review form also carries SignupCheck's hidden token and trap field (FR-013), whether or not keys are set.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 2.
 */
final class Turnstile
{
    public const FORMS = [
        'sign-in'       => 'managed',
        'register'      => 'managed',
        'lost-password' => 'managed',
        'review'        => 'managed',
        'track-order'   => 'managed',
        'checkout'      => 'invisible',
    ];

    /** The field Cloudflare's widget adds to a form. */
    public const FIELD = 'cf-turnstile-response';

    /** The Store API payment_data key the checkout script sends the token in. */
    public const PAYMENT_KEY = 'mizzey_turnstile';

    /** The refusal record's names: a refused token, and a check that failed open. */
    public const REFUSED = 'turnstile';
    public const OPENED  = 'turnstile_open';

    public const SCRIPT = 'mizzey-turnstile';

    private const API    = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** Error codes that say the fault is ours or Cloudflare's, not the visitor's: the check fails open. */
    private const OURS = ['missing-input-secret', 'invalid-input-secret', 'internal-error', 'bad-request'];

    /** Cloudflare's published test secrets answer with no action and a test host: those checks are skipped. */
    private const TEST_SECRET = '/^[123]x0{31}AA$/';

    /** @var array<string,bool> Verdicts already taken in this request, by token: siteverify is asked once. */
    private static array $taken = [];

    public static function register(): void
    {
        TurnstileSettings::register();
        add_action('woocommerce_login_form', static fn () => self::show('sign-in'));
        add_action('woocommerce_register_form', static fn () => self::show('register'));
        add_action('woocommerce_lostpassword_form', static fn () => self::show('lost-password'));
        add_action('comment_form_logged_in_after', [self::class, 'reviewSlot']);
        add_action('comment_form_after_fields', [self::class, 'reviewSlot']);

        add_filter('woocommerce_process_login_errors', [self::class, 'signIn'], 1, 1);
        add_filter('woocommerce_process_registration_errors', [self::class, 'registration'], 1, 1);
        add_action('lostpassword_post', [self::class, 'lostPassword'], 0, 1);
        add_filter('preprocess_comment', [self::class, 'review'], 4, 1);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'checkout'], 4, 2);
        add_action('woocommerce_after_checkout_validation', [self::class, 'classicCheckout'], 4, 2);
    }

    /**
     * The verdict from siteverify's answer: 'pass', 'refuse', or 'open' when no answer came or the fault is not the
     * visitor's.
     *
     * @param array<string,mixed>|null $reply
     */
    public static function judge(?array $reply, string $form, string $host, string $secret): string
    {
        if ($reply === null) {
            return 'open';
        }
        $codes = is_array($reply['error-codes'] ?? null) ? $reply['error-codes'] : [];
        if (array_intersect($codes, self::OURS) !== []) {
            return 'open';
        }
        if (($reply['success'] ?? false) !== true) {
            return 'refuse';
        }
        if (preg_match(self::TEST_SECRET, $secret) === 1) {
            return 'pass';
        }
        $same = static fn ($name): string => rtrim(strtolower(is_string($name) ? $name : ''), '.');

        return ($reply['action'] ?? null) === $form && $same($reply['hostname'] ?? '') === $same($host) && $same($host) !== ''
            ? 'pass'
            : 'refuse';
    }

    /** The widget's language, from the page's locale: Arabic or English. */
    public static function language(string $locale): string
    {
        return str_starts_with(strtolower($locale), 'ar') ? 'ar-eg' : 'en';
    }

    /** The slot a form carries: our script renders Cloudflare's widget into it. It takes no focus of its own. */
    public static function markup(string $form, string $siteKey, string $language): string
    {
        if (! isset(self::FORMS[$form]) || $siteKey === '') {
            return '';
        }

        return sprintf(
            '<div class="mizzey-turnstile" data-mizzey-turnstile="%1$s" data-mode="%2$s" data-sitekey="%3$s" data-action="%1$s" data-language="%4$s"></div>',
            esc_attr($form),
            esc_attr(self::FORMS[$form]),
            esc_attr($siteKey),
            esc_attr($language)
        );
    }

    /** A form's slot, with our script queued; empty when the keys are not set. */
    public static function slot(string $form): string
    {
        $mode = self::FORMS[$form] ?? null;
        if ($mode === null || ! TurnstileSettings::ready($mode)) {
            return '';
        }
        self::script();

        return self::markup($form, TurnstileSettings::keys($mode)['site'], self::language(determine_locale()));
    }

    /** Prints a form's slot, for the forms drawn through WooCommerce's hooks. */
    public static function show(string $form): void
    {
        echo self::slot($form); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes every value.
    }

    public static function reviewSlot(): void
    {
        if (get_post_type() !== 'product') {
            return;
        }
        echo SignupCheck::fields('review'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fields() escapes every value.
        self::show('review');
    }

    /**
     * Whether a form's token holds. True when the keys are not set, or when the check fails open.
     */
    public static function verify(string $form, mixed $token): bool
    {
        $mode = self::FORMS[$form] ?? null;
        if ($mode === null || ! TurnstileSettings::ready($mode)) {
            return true;
        }
        $token = is_string($token) ? trim($token) : '';
        if ($token === '' || strlen($token) > 2048) {
            self::refused();

            return false;
        }
        if (isset(self::$taken[$token])) {
            return self::$taken[$token];
        }
        $secret = TurnstileSettings::keys($mode)['secret'];
        $answer = wp_remote_post(self::VERIFY, [
            'timeout' => 5,
            'body'    => array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => VisitorAddress::current()]),
        ]);
        $reply = null;
        if (! is_wp_error($answer) && (int) wp_remote_retrieve_response_code($answer) === 200) {
            $decoded = json_decode((string) wp_remote_retrieve_body($answer), true);
            $reply   = is_array($decoded) ? $decoded : null;
        }
        $verdict = self::judge($reply, $form, (string) wp_parse_url(home_url(), PHP_URL_HOST), $secret);
        if ($verdict === 'open') {
            $why = is_wp_error($answer) ? $answer->get_error_message() : 'answer ' . (int) wp_remote_retrieve_response_code($answer);
            self::error('Cloudflare Turnstile', 'Cloudflare Turnstile could not check a ' . $form . ' form (' . $why . '); the form was let through.');
            RefusalLog::record(self::OPENED, self::key(), time());
        } elseif ($verdict === 'refuse') {
            self::refused();
        }

        return self::$taken[$token] = $verdict !== 'refuse';
    }

    /** The sentence a refused shopper reads. */
    /** Tells the owner role through the site's monitoring (FR-013 fail open); staff-only English. */
    private static function error(string $where, string $line): void
    {
        Monitoring::error('integration', $where, $line, 'error');
    }

    public static function message(): string
    {
        return __('Please try again.', 'mizzey-site');
    }

    /** @param mixed $errors */
    public static function signIn($errors)
    {
        return self::onForm('sign-in', $errors);
    }

    /** @param mixed $errors */
    public static function registration($errors)
    {
        return self::onForm('register', $errors);
    }

    /** WooCommerce's lost-password form only; WordPress's own screen and the reset link's form are not this form. */
    public static function lostPassword($errors): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce before this hook.
        if (! isset($_POST['wc_reset_password']) || isset($_POST['reset_key'])) {
            return;
        }
        self::onForm('lost-password', $errors);
    }

    /**
     * The product page's review form, as wp-comments-post.php posts it: the signup token and trap, then Turnstile.
     * Staff who moderate, replies from the admin and reviews made by WP-CLI are not this form.
     *
     * @param mixed $data
     * @return mixed
     */
    public static function review($data)
    {
        if (! is_array($data) || ! did_action('pre_comment_on_post') || (defined('WP_CLI') && WP_CLI)
            || get_post_type((int) ($data['comment_post_ID'] ?? 0)) !== 'product' || current_user_can('moderate_comments')) {
            return $data;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the review form has no nonce; these are its checks.
        $passed = SignupCheck::verify('review', wp_unslash($_POST[SignupCheck::FIELD_TOKEN] ?? null), wp_unslash($_POST[SignupCheck::FIELD_TRAP] ?? null))
            && self::verify('review', wp_unslash($_POST[self::FIELD] ?? null));
        // phpcs:enable
        if (! $passed) {
            wp_die(esc_html(self::message()), esc_html__('Review not accepted', 'mizzey-site'), ['response' => 403, 'back_link' => true]);
        }

        return $data;
    }

    /**
     * Guest checkout through the Store API: the token travels in payment_data. Signed-in shoppers and paying an order
     * that already exists are not challenged.
     *
     * @param mixed $order
     * @param mixed $request
     * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the token does not hold.
     */
    public static function checkout($order, $request): void
    {
        if (! $request instanceof \WP_REST_Request || is_user_logged_in()
            || preg_match('#^/wc/store(?:/v1)?/checkout/\d+#', (string) $request->get_route()) === 1) {
            return;
        }
        $token = '';
        foreach ((array) $request->get_param('payment_data') as $item) {
            if (is_array($item) && ($item['key'] ?? null) === self::PAYMENT_KEY) {
                $token = $item['value'] ?? '';
            }
        }
        if (! self::verify('checkout', $token)) {
            throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException('mizzey_turnstile', esc_html(self::message()), 403);
        }
    }

    /**
     * Guest checkout through WooCommerce's classic form.
     *
     * @param mixed $data
     * @param mixed $errors
     */
    public static function classicCheckout($data, $errors): void
    {
        if (! $errors instanceof \WP_Error || is_user_logged_in()) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
        if (! self::verify('checkout', wp_unslash($_POST[self::FIELD] ?? null))) {
            $errors->add('mizzey_turnstile', self::message(), ['status' => 403]);
        }
    }

    /**
     * @param mixed $errors
     * @return mixed
     */
    private static function onForm(string $form, $errors)
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the form's nonce before this hook.
        if ($errors instanceof \WP_Error && ! $errors->has_errors() && ! self::verify($form, wp_unslash($_POST[self::FIELD] ?? null))) {
            $errors->add('mizzey_turnstile', self::message());
        }

        return $errors;
    }

    private static function script(): void
    {
        if (wp_script_is(self::SCRIPT, 'enqueued')) {
            return;
        }
        $file = WP_PLUGIN_DIR . '/mizzey-site/assets/turnstile.js';
        wp_enqueue_script(self::SCRIPT, plugins_url('mizzey-site/assets/turnstile.js'), [], is_readable($file) ? (string) filemtime($file) : null, ['in_footer' => true, 'strategy' => 'defer']);
        wp_localize_script(self::SCRIPT, 'mizzeyTurnstile', ['src' => self::API]);
    }

    private static function refused(): void
    {
        RefusalLog::record(self::REFUSED, self::key(), time());
    }

    /** The refusal record's key: the visitor's network, hashed with the site's salt, never the raw address. */
    private static function key(): string
    {
        $address = VisitorAddress::current();
        $value   = VisitorAddress::isReal($address) ? VisitorAddress::network($address) : '';

        return 'limit_' . substr(wp_hash(self::REFUSED . '|address|' . $value), 0, 32);
    }
}
