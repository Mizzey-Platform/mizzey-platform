<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * Cloudflare Turnstile on the six shopper forms (FR-001): sign-in, create account, lost password, the review form and
 * guest order tracking in managed mode, and guest checkout in invisible mode. Each form prints a slot; the form's own
 * script imports our module, which loads Cloudflare's, only when the shopper starts using that form, and the server
 * checks the token with
 * siteverify, once, for that form's action and this store's host. Google sign-in, signed-in checkout and the machine
 * callbacks never pass through these hooks.
 *
 * When Cloudflare cannot be reached, or answers that the fault is ours or its own, the request goes through (the
 * challenge fails open, never the forms' other checks), the fault is logged and the operations role is told, at most
 * once an hour. A form that arrives with no token is refused while this server can reach Cloudflare, and goes
 * through the same way when it cannot (the last outcome, or a probe, kept for a minute). A refused token is kept in
 * the refusal record under the name `turnstile`, keyed by the visitor's network hashed, for the daily summary (FR-014).
 *
 * The review form (ProductDetails) also carries SignupCheck's hidden token and trap field (FR-013), whether or not keys
 * are set, and both doors it posts through check them with the challenge (reviewHolds()).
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

    /** Our script module, registered and never enqueued: the forms' own scripts import it on the first step. */
    public const MODULE = 'mizzey-site/turnstile';
    public const FILE   = 'assets/turnstile.js';

    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Error codes that say the fault is ours or Cloudflare's, not the visitor's: the check fails open. `bad-request` is
     * not one: a visitor's own malformed token can cause it, so it refuses.
     */
    private const OURS = ['missing-input-secret', 'invalid-input-secret', 'internal-error'];

    /**
     * Cloudflare's published test secrets, exactly: they answer with no action and a test host, and every token made
     * with the test site keys is the same one, so those checks and the one-use claim are skipped for them alone.
     */
    private const TEST_SECRET = '/\A[123]x0{31}AA\z/';

    /** The empty slot takes no row and no gap of its form: turnstile.js puts it in the flow when a widget is shown. */
    private const UNSEEN = 'position:absolute;inline-size:0;overflow:hidden';

    /** Where a token's claim is kept (a hash of it, never the token), and for how long: a token lives five minutes. */
    private const CLAIM     = 'mizzey_turnstile_claim_';
    private const CLAIM_TTL = 300;

    /**
     * Whether this server's last try with a secret reached Cloudflare, kept for a minute under a hash of that secret, so
     * one wrong key never opens the forms that use the other pair.
     */
    private const REACH     = 'mizzey_turnstile_reach_';
    private const REACH_TTL = 60;

    /** @var array<string,bool> Verdicts already taken in this request, by form and token: siteverify is asked once. */
    private static array $taken = [];

    public static function register(): void
    {
        TurnstileSettings::register();
        add_action('init', [self::class, 'module'], 9);
        add_action('woocommerce_login_form', static fn () => self::show('sign-in'));
        // After the news box (MarketingConsent, 20), so the slot stands directly above the button.
        add_action('woocommerce_register_form', static fn () => self::show('register'), 100);
        add_action('woocommerce_lostpassword_form', static fn () => self::show('lost-password'));

        add_filter('woocommerce_process_login_errors', [self::class, 'signIn'], 1, 1);
        add_filter('woocommerce_process_registration_errors', [self::class, 'registration'], 1, 1);
        add_filter('woocommerce_add_error', [self::class, 'plain']);
        add_action('lostpassword_post', [self::class, 'lostPassword'], 0, 1);
        // After ReviewEligibility::checkPost (5), so a shopper who may not review is told why, not "Please try again".
        add_filter('preprocess_comment', [self::class, 'review'], 6, 1);
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'checkout'], 4, 2);
        add_action('woocommerce_after_checkout_validation', [self::class, 'classicCheckout'], 4, 2);
    }

    /**
     * Registered on the front end while a pair of keys is set, never enqueued. Before the theme's init callback (10),
     * which names it in every page's import map for the in-place navigation (specs/071).
     */
    public static function module(): void
    {
        if (is_admin() || ! function_exists('wp_register_script_module') || ! (TurnstileSettings::ready('managed') || TurnstileSettings::ready('invisible'))) {
            return;
        }
        $file = dirname(__DIR__, 2) . '/' . self::FILE;
        wp_register_script_module(self::MODULE, plugins_url('mizzey-site/' . self::FILE), [], is_readable($file) ? (string) filemtime($file) : false);
    }

    /**
     * What a form's own script module adds to its dependencies: our module, in the page's import map and not loaded.
     * Nothing when it is not registered, since WordPress drops a module with an unknown dependency.
     *
     * @return list<array{id:string,import:string}>
     */
    public static function imports(): array
    {
        return function_exists('wp_script_modules') && null !== wp_script_modules()->get_registered(self::MODULE)
            ? [['id' => self::MODULE, 'import' => 'dynamic']]
            : [];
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

    /**
     * The slot a form carries: our script renders Cloudflare's widget into it. It takes no focus of its own. With the
     * keys set the challenged forms need script (a decided limit, spec 070), so the slot says so when script is off,
     * in the store's helper text style.
     */
    public static function markup(string $form, string $siteKey, string $language): string
    {
        if (! isset(self::FORMS[$form]) || $siteKey === '') {
            return '';
        }

        return sprintf(
            '<div class="mizzey-turnstile" style="%6$s" data-mizzey-turnstile="%1$s" data-mode="%2$s" data-sitekey="%3$s" data-action="%1$s" data-language="%4$s"></div>'
            . '<noscript><p class="mizzey-field__helper mizzey-turnstile__noscript" style="margin:0">%5$s</p></noscript>',
            esc_attr($form),
            esc_attr(self::FORMS[$form]),
            esc_attr($siteKey),
            esc_attr($language),
            esc_html(__('Turn on JavaScript in your browser to continue.', 'mizzey-site')),
            esc_attr(self::UNSEEN)
        );
    }

    /** A form's slot; empty when the keys are not set. */
    public static function slot(string $form): string
    {
        $mode = self::FORMS[$form] ?? null;
        if ($mode === null || ! TurnstileSettings::ready($mode)) {
            return '';
        }

        return self::markup($form, TurnstileSettings::keys($mode)['site'], self::language(determine_locale()));
    }

    /** Prints a form's slot, for the forms drawn through WooCommerce's hooks. */
    public static function show(string $form): void
    {
        echo self::slot($form); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup() escapes every value.
    }

    /**
     * The review form's checks, through whichever door it came: the product page's form posted to
     * wp-comments-post.php without script, or its script's post to the REST comments route (ReviewEligibility::
     * checkRest). SignupCheck's token and trap (FR-013), then Turnstile; the signup token is spent only when both
     * hold, so a refused challenge can be sent again from the same page.
     */
    public static function reviewHolds(mixed $token, mixed $trap, mixed $challenge): bool
    {
        $valid = SignupCheck::inspect('review', $token, $trap);

        return $valid !== null && ! SignupCheck::spent($valid) && self::verify('review', $challenge) && SignupCheck::spend($valid);
    }

    /**
     * The sentence a refused review reads: a page open past the signup token's life, or whose token a sent review has
     * used, needs a reload, not another try.
     */
    public static function reviewMessage(mixed $token, mixed $trap): string
    {
        $valid = SignupCheck::inspect('review', $token, $trap);

        return SignupCheck::expired('review', $token, $trap) || ($valid !== null && SignupCheck::spent($valid)) ? __('Please reload the page and try again.', 'mizzey-site') : self::message();
    }

    /**
     * Whether a form's token holds. True when the keys are not set, or when the check fails open.
     *
     * A token is claimed (a hash of it, for five minutes) before siteverify is asked, so it serves one request only,
     * and a verdict is remembered in this request for its token and form together: a sign-in token never passes the
     * register form. An empty token is refused only while this server can reach Cloudflare; when it cannot, the
     * shopper's widget could not have loaded either, so the form goes through with the alert, as for a present token.
     */
    public static function verify(string $form, mixed $token): bool
    {
        $mode = self::FORMS[$form] ?? null;
        if ($mode === null || ! TurnstileSettings::ready($mode)) {
            return true;
        }
        $token  = is_string($token) ? trim($token) : '';
        $secret = TurnstileSettings::keys($mode)['secret'];
        if ($token === '' || strlen($token) > 2048) {
            if ($token === '' && ! self::reachable($secret)) {
                self::opened($form, 'unreachable'); // The log line's reason (self::error): no token, Cloudflare unreachable.

                return true;
            }
            self::refused();

            return false;
        }
        $memo = $form . '|' . $token;
        if (isset(self::$taken[$memo])) {
            return self::$taken[$memo];
        }
        if (preg_match(self::TEST_SECRET, $secret) !== 1 && ! self::claim($token)) {
            self::refused();

            return self::$taken[$memo] = false;
        }
        $answer = self::siteverify($secret, $token);
        $verdict = self::judge(self::reply($answer), $form, (string) wp_parse_url(home_url(), PHP_URL_HOST), $secret);
        self::reached($secret, $verdict !== 'open');
        if ($verdict === 'open') {
            self::opened($form, is_wp_error($answer) ? $answer->get_error_message() : 'answer ' . (int) wp_remote_retrieve_response_code($answer));
        } elseif ($verdict === 'refuse') {
            self::refused();
        }

        return self::$taken[$memo] = $verdict !== 'refuse';
    }

    /** @return mixed The HTTP answer, or a WP_Error. */
    private static function siteverify(string $secret, string $token)
    {
        return wp_remote_post(self::VERIFY, [
            'timeout' => 5,
            'body'    => array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => VisitorAddress::current()]),
        ]);
    }

    /**
     * Siteverify's own answer, whatever the HTTP status: Cloudflare sends a bad request and a wrong or missing secret
     * with 400 and the usual JSON. Anything else (no answer, a gateway's page) is null, no answer.
     *
     * @return array<string,mixed>|null
     */
    private static function reply(mixed $answer): ?array
    {
        $reply = is_wp_error($answer) ? null : json_decode((string) wp_remote_retrieve_body($answer), true);

        return is_array($reply) && array_key_exists('success', $reply) ? $reply : null;
    }

    /**
     * Whether this server reached Cloudflare lately: the last siteverify's outcome, kept for a minute, or, when none
     * is kept, a probe (siteverify with a stand-in token; any proper answer means Cloudflare is there).
     */
    private static function reachable(string $secret): bool
    {
        $kept = get_transient(self::reach($secret));
        if ($kept === '1' || $kept === '0') {
            return $kept === '1';
        }
        $answer = self::siteverify($secret, 'probe');
        $up     = self::judge(self::reply($answer), 'probe', 'probe', $secret) !== 'open';
        self::reached($secret, $up);

        return $up;
    }

    private static function reach(string $secret): string
    {
        return self::REACH . substr(hash('sha256', $secret), 0, 16);
    }

    private static function reached(string $secret, bool $up): void
    {
        set_transient(self::reach($secret), $up ? '1' : '0', self::REACH_TTL);
    }

    /** The check failed open: the operations role is told, and the record keeps it. */
    private static function opened(string $form, string $why): void
    {
        self::error('Cloudflare Turnstile', 'Cloudflare Turnstile could not check a ' . $form . ' form (' . $why . '); the form was let through.');
        RefusalLog::record(self::OPENED, self::key(), time());
    }

    /**
     * Claims a token for five minutes (Cloudflare's own life for one), atomically, so two requests carrying the same
     * token cannot both pass. Only a hash of the token is stored.
     */
    private static function claim(string $token): bool
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 50",
            $wpdb->esc_like(self::CLAIM) . '%',
            time(),
        ));
        $inserted = $wpdb->query($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            self::CLAIM . substr(hash('sha256', $token), 0, 40),
            (string) (time() + self::CLAIM_TTL),
        ));

        return $inserted === 1;
    }

    /** Tells the owner role through the site's monitoring (FR-013 fail open); staff-only English. */
    private static function error(string $where, string $line): void
    {
        Monitoring::error('integration', $where, $line, 'error');
    }

    /** The sentence a refused shopper reads. */
    public static function message(): string
    {
        return __('Please try again.', 'mizzey-site');
    }

    /**
     * WooCommerce puts "Error:" before every refusal of its sign-in and registration checks. The store's other
     * refusals answer without it, so this one does too: only this sentence, only with that exact prefix.
     *
     * @param mixed $message
     * @return mixed
     */
    public static function plain($message)
    {
        // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own word, matched as it wrote it.
        $prefixed = '<strong>' . __('Error:', 'woocommerce') . '</strong> ' . self::message();
        return $message === $prefixed ? self::message() : $message;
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
     * The product page's review form, as wp-comments-post.php posts it (no script): the signup token and trap, then
     * Turnstile.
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
        $token  = wp_unslash($_POST[SignupCheck::FIELD_TOKEN] ?? null);
        $trap   = wp_unslash($_POST[SignupCheck::FIELD_TRAP] ?? null);
        $passed = self::reviewHolds($token, $trap, wp_unslash($_POST[self::FIELD] ?? null));
        // phpcs:enable
        if (! $passed) {
            wp_die(esc_html(self::reviewMessage($token, $trap)), esc_html__('Review not accepted', 'mizzey-site'), ['response' => 403, 'back_link' => true]);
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
