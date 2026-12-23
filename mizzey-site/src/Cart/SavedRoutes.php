<?php
/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use MizzeySite\Marketing\Events;

defined('ABSPATH') || exit;

/**
 * Save for later over `mizzey/v1/saved` for in-place answers, and the same actions as a plain form post when scripts
 * are off (076 FR-007, FR-008). Every write carries the cart nonce and comes from this site; CartLimits counts it
 * before either check, so a refused request still counts towards the limits.
 */
final class SavedRoutes
{
    private const REQUEST = ['type' => 'string', 'pattern' => '^[a-f0-9-]{36}$'];

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
        // After CartLimits (14), which may remove the field, and before WooCommerce's cart form handler (20).
        add_action('wp_loaded', [self::class, 'form'], 16);
        add_action('woocommerce_blocks_loaded', [self::class, 'storeApi']);
    }

    /**
     * The saved count on WooCommerce's Store API cart (`extensions.mizzey-saved.count`), for the mini cart's link to
     * the saved section. Only the count query: it asks nothing about stock, so it never uses up a "Back in stock".
     */
    public static function storeApi(): void
    {
        if (! function_exists('woocommerce_store_api_register_endpoint_data')) {
            return;
        }
        woocommerce_store_api_register_endpoint_data([
            'endpoint'        => CartSchema::IDENTIFIER,
            'namespace'       => 'mizzey-saved',
            'data_callback'   => static fn (): array => ['count' => SavedForLater::count()],
            'schema_callback' => static fn (): array => [
                'count' => [
                    'description' => __('How many items the shopper has saved for later.', 'mizzey-site'),
                    'type'        => 'integer',
                    'context'     => ['view', 'edit'],
                    'readonly'    => true,
                ],
            ],
            'schema_type'     => ARRAY_A,
        ]);
    }

    public static function routes(): void
    {
        $id = ['id' => ['type' => 'integer', 'minimum' => 1, 'required' => true]];
        $write = ['methods' => 'POST', 'permission_callback' => [self::class, 'allowed']];
        register_rest_route('mizzey/v1', '/saved', [
            'methods' => 'GET', 'permission_callback' => '__return_true', 'callback' => [self::class, 'list'],
        ]);
        register_rest_route('mizzey/v1', '/saved/save', $write + [
            'callback' => static fn (\WP_REST_Request $r) => self::reply('save', ['key' => $r['key'], 'request' => $r['request']]),
            'args' => [
                'key' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'required' => true],
                'request' => self::REQUEST,
            ],
        ]);
        register_rest_route('mizzey/v1', '/saved/(?P<id>\d+)/cart', $write + [
            'callback' => static fn (\WP_REST_Request $r) => self::reply('cart', ['id' => $r['id'], 'quantity' => $r['quantity'], 'undo' => $r['undo'], 'request' => $r['request']]),
            'args' => $id + ['quantity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999], 'undo' => ['type' => 'boolean', 'default' => false], 'request' => self::REQUEST],
        ]);
        register_rest_route('mizzey/v1', '/saved/(?P<id>\d+)/remove', $write + [
            'callback' => static fn (\WP_REST_Request $r) => self::reply('remove', ['id' => $r['id'], 'request' => $r['request']]),
            'args' => $id + ['request' => self::REQUEST],
        ]);
        register_rest_route('mizzey/v1', '/saved/(?P<id>\d+)/undo', $write + [
            'callback' => static fn (\WP_REST_Request $r) => self::reply('undo', ['id' => $r['id'], 'token' => $r['token'], 'request' => $r['request']]),
            'args' => $id + ['token' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$', 'required' => true], 'request' => self::REQUEST],
        ]);
        register_rest_route('mizzey/v1', '/saved/(?P<id>\d+)/wishlist', $write + [
            'callback' => static fn (\WP_REST_Request $r) => self::reply('wishlist', ['id' => $r['id'], 'request' => $r['request']]),
            'args' => $id + ['request' => self::REQUEST],
        ]);
    }

    /** The cart nonce and this site's origin; a refusal records `saved_action_blocked`. */
    public static function allowed(\WP_REST_Request $request): true|\WP_Error
    {
        $site = strtolower(trim((string) $request->get_header('Sec-Fetch-Site')));
        $origin = trim((string) $request->get_header('Origin'));
        $same = ('' === $site || 'same-origin' === $site) && ('' === $origin || in_array(self::origin($origin), [self::origin(home_url('/')), self::origin(site_url('/'))], true));
        if ($same && wp_verify_nonce((string) $request->get_header('X-Mizzey-Nonce'), 'woocommerce-cart')) {
            return true;
        }
        // Recorded under the cart's lock, so the refused request cannot write back a cart it read before another one.
        SavedForLater::inSession(static fn () => Events::queue(['event' => 'saved_action_blocked', 'action' => 'request', 'reason' => 'checks']));

        return new \WP_Error('mizzey_saved_refused', __('Please reload the page and try again.', 'mizzey-site'), ['status' => 403]);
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
     * The shopper's saves with a fresh nonce; opening the list records `saved_list_viewed` and the cart page's read gives
     * the merge note once. A visitor with no saves gets an empty list at once: no event, no session. The mini cart's
     * read (`X-Mizzey-Mini`) is a glance: it writes no availability and leaves the merge note for the cart page. The
     * session is written only under the cart's lock, read fresh and written back before it lets go (FR-008). When the
     * lock cannot be had, the list still answers and the session is left alone.
     */
    public static function list(\WP_REST_Request $request): \WP_REST_Response
    {
        $mini = (string) $request->get_header('X-Mizzey-Mini');
        $glance = '' !== $mini;
        // The mini cart reads again on each repaint; only its first read after the drawer opens ('open') is a view.
        $viewed = ! $glance || 'open' === $mini;
        if (0 === SavedForLater::count()) {
            $data = ['items' => [], 'note' => ''];
        } else {
            $read = static function () use ($glance, $viewed): array {
                $items = SavedForLater::items($glance);
                if ($viewed) {
                    Events::queue(['event' => 'saved_list_viewed', 'count' => count($items)]);
                }

                return ['items' => $items, 'note' => $glance ? '' : (SavedForLater::mergeNote()['note'] ?? '')];
            };
            $data = SavedForLater::inSession($read) ?? ['items' => SavedForLater::items(true), 'note' => ''];
        }

        return self::answer($data + ['nonce' => wp_create_nonce('woocommerce-cart')]);
    }

    /** A shopper's own list or a change to it: never kept by a browser or a shared cache (FR-015). */
    private static function answer(array $data, int $status = 200): \WP_REST_Response
    {
        $response = new \WP_REST_Response($data, $status);
        $response->header('Cache-Control', 'no-store, private');

        return $response;
    }

    private static function reply(string $action, array $args): \WP_REST_Response
    {
        $args = array_filter($args, static fn ($value) => null !== $value);
        $answer = SavedForLater::change($action, $args);

        return self::answer($answer, (int) $answer['status']);
    }

    /** The same actions without scripts: the cart nonce, this site's origin, then post, redirect, get. */
    public static function form(): void
    {
        if (! isset($_POST['mizzey_saved'])) {
            return;
        }
        if (self::fromAccount() && ! self::checked($_POST)) {
            self::refused(__('Please reload the page and try again.', 'mizzey-site'), ['event' => 'saved_action_blocked', 'action' => 'form', 'reason' => 'checks']);
        }
        $answer = self::submit($_POST);
        if (null === $answer) {
            return;
        }
        // The notice goes to the session under the cart's lock too, since nothing writes it at the end of this request.
        // WooCommerce prints a notice as HTML and the answer is plain text, so it is escaped here.
        SavedForLater::inSession(static fn () => wc_add_notice(esc_html((string) $answer['message']), 200 === $answer['status'] ? 'success' : 'error'));
        wp_safe_redirect(self::back(sanitize_key(wp_unslash((string) $_POST['mizzey_saved'])), $answer, absint($_POST['mizzey_saved_id'] ?? 0), sanitize_key(wp_unslash((string) ($_POST['mizzey_saved_place'] ?? '')))));
        exit;
    }

    /** Whether the form action came from the account's own page (FR-013); the cart page's forms name no place. */
    public static function fromAccount(): bool
    {
        return function_exists('WC') && 'account' === sanitize_key(wp_unslash((string) ($_POST['mizzey_saved_place'] ?? '')));
    }

    /**
     * Back to the account's page from a form refused there before anything is done, instead of the cart its form posts
     * to: with the words, or, signed out meanwhile, to the sign-in that page then is, which needs none. The request
     * ends here, so nothing else posted with it is done either.
     *
     * @param array<string,mixed> $event what the refusal records, if anything
     */
    public static function refused(string $message, array $event = []): never
    {
        if (is_user_logged_in()) {
            SavedForLater::inSession(static function () use ($message, $event): void {
                if ([] !== $event) {
                    Events::queue($event);
                }
                wc_add_notice(esc_html($message), 'error');
            });
        } elseif ([] !== $event) {
            Events::queue($event);
        }
        wp_safe_redirect(wc_get_account_endpoint_url('saved'));
        exit;
    }

    /**
     * Where a form action goes back to: the cart page, or the account's own page for a form printed there (FR-013),
     * naming the card when its move was refused for its quantity, so the card prints a number field to choose a lower
     * one (AC-9 without script). The place is one known word, never an address, and only a signed-in customer's.
     */
    public static function back(string $action, array $answer, int $id, string $place = ''): string
    {
        $cart = 'account' === $place && is_user_logged_in() ? wc_get_account_endpoint_url('saved') : wc_get_cart_url();

        return 'cart' === $action && 'quantity' === ($answer['code'] ?? '') && $id > 0 ? add_query_arg('mizzey_fewer', $id, $cart) . '#mizzey-saved-' . $id : $cart;
    }

    /** The cart nonce and this site's origin, for a form action. */
    private static function checked(array $post): bool
    {
        $nonce = sanitize_text_field(wp_unslash((string) ($post['woocommerce-cart-nonce'] ?? '')));

        return function_exists('WC') && wp_verify_nonce($nonce, 'woocommerce-cart') && \MizzeySite\Accounts\InPlace::sameOrigin();
    }

    /** The checked form action, or null when the request is refused before anything is done. */
    public static function submit(array $post): ?array
    {
        $action = sanitize_key(wp_unslash((string) ($post['mizzey_saved'] ?? '')));
        if (! self::checked($post)) {
            if (function_exists('WC')) {
                Events::queue(['event' => 'saved_action_blocked', 'action' => 'form', 'reason' => 'checks']);
            }
            return null;
        }
        $args = 'save' === $action
            ? ['key' => sanitize_key(wp_unslash((string) ($post['mizzey_saved_key'] ?? '')))]
            : ['id' => absint($post['mizzey_saved_id'] ?? 0)];
        if ('cart' === $action && isset($post['quantity'])) {
            $args['quantity'] = min(9999, absint($post['quantity']));
        }
        if ('undo' === $action) {
            $args['token'] = sanitize_key(wp_unslash((string) ($post['mizzey_saved_token'] ?? '')));
        }
        $request = sanitize_text_field(wp_unslash((string) ($post['mizzey_saved_request'] ?? '')));
        if ('' !== $request) {
            $args['request'] = $request;
        }

        return SavedForLater::change($action, $args);
    }
}
