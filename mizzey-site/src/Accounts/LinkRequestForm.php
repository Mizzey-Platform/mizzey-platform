<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

use MizzeySite\Security\Turnstile;

defined('ABSPATH') || exit;

/**
 * The sign-in link request on the card (specs/068 slice 3, US3 AC2): "Sign in with an email link" posts an address to
 * the account page, and this class answers it before the page is drawn (`template_redirect`, after 017's own link
 * handling at 5). The theme only prints the state it gives.
 *
 * - a form whose nonce has expired is not sent and is not called an invalid address: it asks to reload ('retry');
 * - an address that is not an email is refused with the drawn correction, on the same page ('invalid');
 * - a request the bot check refuses (spec 070 FR-001, checked at 017's route) is not sent and asks to try again
 *   ('refused');
 * - a valid address goes to 017's own request (SignInLink::requestRoute, which sends after the answer and says nothing
 *   about whether an account exists); when the store's email cap refuses it (429, spec 070 FR-004) the same page says
 *   "Please try again in a few minutes" ('busy') and nothing is called sent; otherwise the browser is sent on to the sent page (Post/Redirect/Get), so a refresh
 *   sends nothing again. The address is kept in this browser's WooCommerce session, never in the URL, and shown once,
 *   as PasswordResetForm does for the reset link.
 *
 * Register ids: AUTH-03. See specs/068-email-code-sign-in and specs/017-accounts.
 */
final class LinkRequestForm
{
    public const FIELD   = 'mizzey_link_email';
    public const NONCE   = 'mizzey-link-nonce';
    public const ACTION  = 'mizzey-link';
    public const SENT    = 'link-sent';
    public const SESSION = 'mizzey_link_email';

    /** @var array{state: string, email: string}|null The answer to a form posted in this request, when it is drawn here. */
    private static ?array $answer = null;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 6);
    }

    /** Answers a sign-in link request posted to the signed-out account page. */
    public static function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified below, before anything is sent.
        if (is_user_logged_in() || ! function_exists('is_account_page') || ! is_account_page() || ! isset($_POST[self::FIELD])) {
            return;
        }
        $typed = is_string($_POST[self::FIELD]) ? trim(wp_unslash($_POST[self::FIELD])) : '';
        $nonce = isset($_POST[self::NONCE]) && is_string($_POST[self::NONCE]) ? sanitize_text_field(wp_unslash($_POST[self::NONCE])) : '';
        // phpcs:enable
        if (! wp_verify_nonce($nonce, self::ACTION)) {
            self::$answer = ['state' => 'retry', 'email' => $typed];
            return;
        }
        $email = (string) sanitize_email($typed);
        if ('' === $email || ! is_email($email)) {
            self::$answer = ['state' => 'invalid', 'email' => $typed];
            return;
        }
        $request = new \WP_REST_Request('POST', '/mizzey/v1/sign-in-link');
        $request->set_param('email', $email);
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was verified above.
        $request->set_param(Turnstile::FIELD, isset($_POST[Turnstile::FIELD]) && is_string($_POST[Turnstile::FIELD]) ? sanitize_text_field(wp_unslash($_POST[Turnstile::FIELD])) : '');
        $response = SignInLink::requestRoute($request);
        if ($response instanceof \WP_Error) {
            self::$answer = ['state' => 'refused', 'email' => $typed];
            return;
        }
        if ($response instanceof \WP_REST_Response && 429 === $response->get_status()) {
            // FR-004 (spec 070): the store's cap refused the link, so nothing is on its way; the shopper reads the cap's
            // sentence on the same page, never the sent page.
            self::$answer = ['state' => 'busy', 'email' => $email];
            return;
        }
        self::keep($email);
        wp_safe_redirect(self::sentUrl());
        exit;
    }

    /**
     * The state the link view shows: 'request' (nothing asked), 'retry' (the form expired), 'refused' (the bot check
     * said no), 'invalid' (not an email, with the text typed), 'busy' (the store's email cap refused the link) or 'sent'
     * (with the address once, then an empty one on a refresh).
     *
     * @return array{state: string, email: string}
     */
    public static function state(): array
    {
        if (null !== self::$answer) {
            return self::$answer;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which view to show, nothing is changed.
        if (isset($_GET[self::SENT])) {
            return ['state' => 'sent', 'email' => self::requested()];
        }
        return ['state' => 'request', 'email' => ''];
    }

    /** The message for a request whose form has expired. */
    public static function retryMessage(): string
    {
        return __('This page has been open a long time. Reload it and try again.', 'mizzey-site');
    }

    /** The message for a request the store's email cap refused: nothing was sent. */
    public static function busyMessage(): string
    {
        return \MizzeySite\Security\EmailCap::message();
    }

    /** The message for a sent page whose address has already been shown (a refresh). */
    public static function sentMessage(): string
    {
        return __('If an account exists for that email, a sign-in link is on its way.', 'mizzey-site');
    }

    /** The sent page: the link view of the Sign in tab, keeping a checked return address. */
    private static function sentUrl(): string
    {
        $args   = ['tab' => 'sign-in', 'mode' => 'link', self::SENT => 'true'];
        $return = AccountAccess::returnTo();
        if ('' !== $return) {
            $args['redirect_to'] = rawurlencode($return);
        }
        return add_query_arg($args, wc_get_page_permalink('myaccount'));
    }

    /** The address this browser last asked a link for, or an empty string. It is shown once, then forgotten. */
    private static function requested(): string
    {
        if (! function_exists('WC') || null === WC()->session) {
            return '';
        }
        $email = (string) sanitize_email((string) WC()->session->get(self::SESSION, ''));
        if ('' !== $email) {
            WC()->session->__unset(self::SESSION);
        }
        return $email;
    }

    /** Keep an address in this browser's WooCommerce session, for the sent page. */
    private static function keep(string $email): void
    {
        if (! function_exists('WC') || null === WC()->session) {
            return;
        }
        if (! WC()->session->has_session()) {
            WC()->session->set_customer_session_cookie(true);
        }
        WC()->session->set(self::SESSION, $email);
        // Stored now, not at WooCommerce's shutdown save: a mail sent after the answer (fastcgi_finish_request)
        // would otherwise let the redirected page load before the address is in the session.
        if (method_exists(WC()->session, 'save_data')) {
            WC()->session->save_data();
        }
    }
}
