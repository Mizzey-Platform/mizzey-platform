<?php
/**
 * WooCommerce keeps the lines a shopper removed in the session, for its own Undo, and empties them on the next page
 * view. That made the page view save its whole session as it ended, with the cart it had read at its start: a removal
 * saved in between came back. Here a page view leaves the removed lines alone, and the next removal keeps them few.
 *
 * Register ids: CART-05 (072 FR-003).
 */
declare(strict_types=1);

namespace MizzeySite\Cart;

defined('ABSPATH') || exit;

final class RemovedLines
{
    /** @var array<int, \WC_Cart_Session> the cart sessions WooCommerce hooked in this request */
    private static array $sessions = [];

    public static function register(): void
    {
        add_filter('woocommerce_cart_session_initialize', [self::class, 'remember'], 10, 2);
        add_action('template_redirect', [self::class, 'leaveAlone'], 0);
        // After the readers of the removed line (CartMerge, Marketing), before the totals save the session.
        add_action('woocommerce_cart_item_removed', [self::class, 'keepNewest'], 30, 2);
        add_action('woocommerce_add_to_cart', [self::class, 'addedAgain']);
    }

    /**
     * WooCommerce hands over the object it is about to hook; its answer is not changed.
     *
     * @param mixed $hook
     * @param mixed $session
     * @return mixed
     */
    public static function remember($hook, $session = null)
    {
        if ($session instanceof \WC_Cart_Session) {
            self::$sessions[spl_object_id($session)] = $session;
        }
        return $hook;
    }

    /** Should WooCommerce rename the callback, this takes nothing off and breaks nothing; scenario t195 says so. */
    public static function leaveAlone(): void
    {
        foreach (self::$sessions as $session) {
            remove_action('template_redirect', [$session, 'clean_up_removed_cart_contents']);
        }
    }

    /**
     * The newest are kept, as many as one Undo may ask for. A line removed again counts as new.
     *
     * @param mixed $key
     * @param mixed $cart
     */
    public static function keepNewest($key, $cart): void
    {
        if (! $cart instanceof \WC_Cart) {
            return;
        }
        $lines = $cart->get_removed_cart_contents();
        if (! isset($lines[$key])) {
            return;
        }
        $line = $lines[$key];
        unset($lines[$key]);
        $lines[$key] = $line;
        $cart->set_removed_cart_contents(array_slice($lines, -CartChanges::MOST, null, true));
    }

    /**
     * A line added again is no longer a removed one: an older Undo link would put its old quantity over the new.
     *
     * @param mixed $key
     */
    public static function addedAgain($key): void
    {
        $cart  = WC()->cart;
        $lines = $cart ? $cart->get_removed_cart_contents() : [];
        if (isset($lines[$key])) {
            unset($lines[$key]);
            $cart->set_removed_cart_contents($lines);
        }
    }
}
