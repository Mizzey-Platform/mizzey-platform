<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * The account card's forms answered in place (specs/068 slices 3 and 4, the owner's rule of 7 December 2026).
 *
 * account.js sends the card's forms (sign in, create an account, forgot your password, the sign-in link, the code
 * step) with fetch, marked in place: the header X-Mizzey-In-Place: 1 and Accept: application/json. Nothing here
 * answers a form: WooCommerce's handlers and the card's own (CodeStep, LinkRequestForm, ...) run exactly as for a
 * full page, with the same nonces, limits and locks, and their post, redirect, get is followed by the browser. Only
 * the last answer changes: where the full page would print the account page, an in-place request gets JSON with the
 * part of that page the account shortcode prints (built by the same templates, escaped the same way), the notice, what
 * takes the focus and the address (and, once the answer signs the shopper in, the header's account link and the tab
 * bar's Account item, from the theme's `mizzey_site_in_place_header` filter). A page that is not the signed-out card (a successful sign-in, a page elsewhere) is
 * answered with the address to go to, which the browser opens normally.
 *
 * A request marked in place that comes from another site is refused before any handler runs; there are no CORS headers.
 */
final class InPlace
{
    public const HEADER = 'HTTP_X_MIZZEY_IN_PLACE';

    public static function register(): void
    {
        // Before WooCommerce's form handlers (wp_loaded) and the card's (template_redirect).
        add_action('init', [self::class, 'guard'], 0);
        // After every handler of the page: what is left is the page the full request would print.
        add_action('template_redirect', [self::class, 'answer'], PHP_INT_MAX);
    }

    /** Whether this request is marked in place: the header and a JSON answer asked for. */
    public static function asked(): bool
    {
        $header = isset($_SERVER[self::HEADER]) && is_string($_SERVER[self::HEADER]) ? trim(wp_unslash($_SERVER[self::HEADER])) : '';
        $accept = isset($_SERVER['HTTP_ACCEPT']) && is_string($_SERVER['HTTP_ACCEPT']) ? wp_unslash($_SERVER['HTTP_ACCEPT']) : '';
        return '1' === $header && false !== stripos($accept, 'application/json');
    }

    /**
     * Whether the request comes from this site: Sec-Fetch-Site, when the browser sends it, is same-origin, and Origin,
     * when sent, is the site's own.
     */
    public static function sameOrigin(): bool
    {
        $site = isset($_SERVER['HTTP_SEC_FETCH_SITE']) && is_string($_SERVER['HTTP_SEC_FETCH_SITE']) ? strtolower(trim(wp_unslash($_SERVER['HTTP_SEC_FETCH_SITE']))) : '';
        if ('' !== $site && 'same-origin' !== $site) {
            return false;
        }
        $origin = isset($_SERVER['HTTP_ORIGIN']) && is_string($_SERVER['HTTP_ORIGIN']) ? trim(wp_unslash($_SERVER['HTTP_ORIGIN'])) : '';
        if ('' === $origin) {
            return true;
        }
        return in_array(strtolower(rtrim($origin, '/')), [self::origin(home_url('/')), self::origin(site_url('/'))], true);
    }

    /**
     * The permission of the public REST writes that carry no nonce (a page from the page cache would hold a stale one):
     * the request comes from the store's own pages (specs/070, FR-011).
     */
    public static function fromThisSite(): bool|\WP_Error
    {
        return self::sameOrigin() ? true : new \WP_Error('mizzey_other_site', __('Please reload the page and try again.', 'mizzey-site'), ['status' => 403]);
    }

    /** Refuses a request marked in place from another site, before anything is done with it. */
    public static function guard(): void
    {
        if (! self::asked() || self::sameOrigin()) {
            return;
        }
        self::send(['kind' => 'refused'], 403);
    }

    /** Only this signed-in endpoint may return account markup. Its native handler uses get_current_user_id(). */
    public static function allowedEndpoint(): bool
    {
        return is_user_logged_in() && function_exists('is_account_page') && is_account_page()
            && in_array(WC()->query->get_current_endpoint(), ['edit-account'], true);
    }

    /**
     * Answers a request marked in place with JSON in place of the page: the account card's part of the page while the
     * shopper is signed out (or the confirmed moment, once), otherwise the address to open.
     */
    public static function answer(): void
    {
        if (! self::asked() || is_admin() || wp_doing_ajax()) {
            return;
        }
        $address = self::address();
        $card    = function_exists('is_account_page') && is_account_page() && class_exists('WC_Shortcodes')
            && (! is_user_logged_in() || self::allowedEndpoint() || null !== CodeStep::confirmed());
        if (! $card) {
            $navigate = ['kind' => 'navigate', 'address' => $address];
            $member   = self::member();
            if ([] !== $member) {
                $navigate['member'] = $member;
            }
            self::send($navigate);
        }
        // The same shortcode the account page holds, so the same templates print the same, escaped, markup.
        $html   = (string) \WC_Shortcodes::my_account([]);
        $answer = [
            'kind'    => 'card',
            'html'    => $html,
            'notice'  => self::notice($html),
            'focus'   => self::focus($html),
            'address' => $address,
        ];
        if (is_user_logged_in()) {
            // The answer signed the shopper in (the confirmed moment): the header's account link and the tab bar's
            // Account item as the page now prints them, which the card puts in place once its flight lands.
            $header = apply_filters('mizzey_site_in_place_header', []);
            if (is_array($header) && [] !== $header) {
                $answer['header'] = array_map('strval', array_filter($header, 'is_string'));
            }
        }
        self::send($answer);
    }

    /**
     * The element the full page focuses: a field marked autofocus (the password after a refused sign-in), the first
     * field in error, or the heading marked to take the focus. A CSS selector, or '' for none.
     */
    public static function focus(string $html): string
    {
        foreach (['/<(?:input|select|textarea)\b[^>]*\sautofocus\b[^>]*>/i', '/<(?:input|select|textarea)\b[^>]*\saria-invalid="true"[^>]*>/i'] as $pattern) {
            if (1 === preg_match($pattern, $html, $tag) && 1 === preg_match('/\sid="([A-Za-z][\w-]*)"/', $tag[0], $id)) {
                return '#' . $id[1];
            }
        }
        return false !== strpos($html, 'data-mizzey-focus') ? '[data-mizzey-focus]' : '';
    }

    /**
     * What the sign-in card shows as it carries the shopper in (C1-Motion-Moments 4.4c): the signed-in shopper's own
     * first name ('' for none) and "Member since". Empty when nobody is signed in, so it never tells anyone else
     * anything.
     *
     * @return array<string, string>
     */
    public static function member(): array
    {
        $user = wp_get_current_user();
        if (! is_user_logged_in() || ! $user->exists()) {
            return [];
        }
        $registered = strtotime($user->user_registered . ' UTC');
        return [
            'name'  => trim((string) $user->first_name),
            'since' => false === $registered ? '' : sprintf(
                /* translators: %s: the month and year the account was made, such as December 2026. */
                __('Member since %s', 'mizzey-site'),
                wp_date(_x('F Y', 'account member date', 'mizzey-site'), $registered)
            ),
        ];
    }

    /** The words of the notices shown, as plain text, for the record; the page announces them itself. */
    public static function notice(string $html): string
    {
        $html  = (string) preg_replace('/<template\b.*?<\/template>/is', '', $html);
        $texts = [];
        if (preg_match_all('/<div class="mizzey-auth__notice-text">(.*?)<\/div>/s', $html, $found)) {
            foreach ($found[1] as $one) {
                $texts[] = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(wp_strip_all_tags($one), ENT_QUOTES)));
            }
        }
        return implode(' ', array_filter($texts));
    }

    /** The address of this request on this site, as the browser shows it. */
    private static function address(): string
    {
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
        // The request's own path on the site's origin (home_url() would add a folder the path already carries).
        return esc_url_raw(self::origin(home_url('/')) . '/' . ltrim($uri, '/'));
    }

    private static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (! is_array($parts) || ! isset($parts['host'])) {
            return '';
        }
        return strtolower(($parts['scheme'] ?? 'http') . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : ''));
    }

    /**
     * Sends a JSON answer and ends the request: never stored, never read as anything but JSON, no CORS headers.
     *
     * @param array<string, string|array<string, string>> $data
     */
    private static function send(array $data, int $status = 200): void
    {
        // nocache_headers() sends Cache-Control no-store, private; wp_send_json() the JSON type, the status and the end.
        nocache_headers();
        send_nosniff_header();
        header('Vary:X-Mizzey-In-Place,Accept');
        wp_send_json($data, $status);
    }
}
