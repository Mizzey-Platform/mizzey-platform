<?php
/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Cart;

use Automattic\WooCommerce\StoreApi\Utilities\QuantityLimits;
use MizzeySite\Catalogue\CanonicalProduct;
use MizzeySite\Marketing\Events;
use MizzeySite\Stock\StockGateway;
use MizzeySite\Stock\StockIdentity;
use MizzeySite\Wishlist\Wishlist;

defined('ABSPATH') || exit;

/**
 * Save for later (spec 076, a change request): a cart line set aside below the cart, kept for the account or for a
 * guest key in a first-party cookie, and brought back, removed or moved to the Wishlist.
 *
 * - A save moves the whole line: the row is written first, and only then does the line leave the cart, without
 *   going to WooCommerce's removed lines, so the cart's own Undo cannot bring it back as well (FR-001).
 * - The newest record for a line wins, and each shopper keeps the newest 50 (FR-002, FR-003). A guest save lasts 30
 *   days and an account save 180 days from the time it was saved, a merge included.
 * - Move to cart checks the combined quantity of the save and the matching cart line through WooCommerce's quantity
 *   rules, then asks 072's stock adapter once. A refusal, or availability that cannot be confirmed, keeps the save
 *   and gives no figure; a lower quantity moves and the rest stays saved (FR-005).
 * - Every action, every answer and the list hold the cart's lock (`inSession()`): the session is read fresh from the
 *   database inside it and written back before letting go, and nothing writes it again at the end of the request, so
 *   two tabs cannot overwrite each other's line. Inside it, the shopper's lock guards the saves. A repeated request id
 *   gets its first successful answer again and records nothing new (FR-008, FR-009). No answer carries a stock figure
 *   (FR-004). WooCommerce's own requests outside this feature still write the session last-writer-wins (spec, limits).
 */
final class SavedForLater
{
    public const COOKIE = 'mizzey_saved';
    public const MOST = 50;
    // How long a notice shows its Undo: 5 seconds, every one (C1-Save-For-Later 6, the owner's answer of 14 December).
    public const UNDO = 5;
    // A notice holds while it has the pointer or the focus, so the server honours an Undo a while past its seconds.
    private const UNDO_HELD = 120;
    // A name in a notice: the sentence stays on two lines (C1-Save-For-Later 6).
    private const SHORT = 24;
    private const NOTE = 'mizzey_saved_merge_note';
    // The keys that stood before each line just saved, by saved id, so an Undo puts the line back in its old place.
    private const PLACES = 'mizzey_saved_places';
    private const GUEST_DAYS = 30;
    private const ACCOUNT_DAYS = 180;
    private const ACTIONS = ['save', 'cart', 'remove', 'undo', 'wishlist'];
    /** The session keys that hold the cart, read fresh inside the lock. */
    private const CART_KEYS = ['cart', 'cart_totals', 'applied_coupons', 'coupon_discount_totals', 'coupon_discount_tax_totals', 'removed_cart_contents'];

    /** A new guest key, given to the browser only once the first save has succeeded. */
    private static string $pending = '';
    /** Whether the work under the cart's lock changed the cart's lines. */
    private static bool $changed = false;
    /**
     * A merge's note and event made before the session was read fresh (the cart's load runs it), given back after the
     * read so a first request after sign-in that is a saved route keeps them.
     *
     * @var array{note: ?array, event: array}|null
     */
    private static ?array $carried = null;

    public static function register(): void
    {
        SavedStore::register();
        // After WooCommerce's own cart merge, which runs as the cart loads (CartMerge).
        add_action('woocommerce_cart_loaded_from_session', [self::class, 'mergeCurrent'], 30);
    }

    // ---- The shopper -----------------------------------------------------------------------------------------------

    /** The account, or the guest key's hash; a new guest key only when `$create` (a guest's first save). */
    public static function owner(bool $create = false): ?array
    {
        $user = get_current_user_id();
        if ($user > 0) {
            self::merge($user);

            return ['type' => 'account', 'id' => (string) $user];
        }
        $key = self::guestKey();
        if ('' === $key && $create) {
            $key = self::$pending = self::$pending ?: bin2hex(random_bytes(32));
        }

        return '' === $key ? null : ['type' => 'guest', 'id' => hash('sha256', $key)];
    }

    /** Who the write limits count: the account, the guest key or, before a guest's first save, the cart session. */
    public static function identity(): string
    {
        $user = get_current_user_id();
        if ($user > 0) {
            return 'account_' . $user;
        }
        $key = self::guestKey();
        if ('' !== $key) {
            return 'guest_' . hash('sha256', $key);
        }

        return 'session_' . (function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '');
    }

    private static function guestKey(): string
    {
        $key = $_COOKIE[self::COOKIE] ?? '';

        return is_string($key) && preg_match('/^[a-f0-9]{64}$/', $key) ? $key : '';
    }

    /** First-party, HTTP-only, Lax, Secure over HTTPS; renewed by each guest save, cleared by the merge. */
    private static function cookie(string $key): void
    {
        $expires = '' === $key ? time() - YEAR_IN_SECONDS : time() + self::GUEST_DAYS * DAY_IN_SECONDS;
        if ('' === $key) {
            unset($_COOKIE[self::COOKIE]);
        } else {
            $_COOKIE[self::COOKIE] = $key;
        }
        if (! headers_sent()) {
            setcookie(self::COOKIE, $key, [
                'expires' => $expires, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '',
                'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
    }

    // ---- Reading ---------------------------------------------------------------------------------------------------

    /**
     * The shopper's saves, newest first, as the shopper may see them. With `$glance` (the mini cart's look) nothing about
     * a row's availability is written, so the cart page still gives its "Back in stock" once.
     */
    public static function items(bool $glance = false): array
    {
        $owner = self::owner();
        if (null === $owner || ! SavedStore::ready()) {
            return [];
        }
        SavedStore::expire($owner);
        // One display gateway for the whole list: one attempt for each row, no pause (FR-004).
        $gateway = StockGateway::quick();

        return array_map(static fn (array $row): array => self::present($row, $gateway, $glance), SavedStore::rows($owner));
    }

    /** How many saves the shopper has. It asks nothing about stock, so it never uses up a "Back in stock". */
    public static function count(): int
    {
        $owner = self::owner();

        return null === $owner || ! SavedStore::ready() ? 0 : SavedStore::count($owner);
    }

    /**
     * Which saves have a line under the name (their options, or a quantity over one), newest first: such a card is taller,
     * and the page's placeholder is drawn at its height. From the saved rows alone: no product and no stock is asked.
     *
     * @return list<bool>
     */
    public static function lined(): array
    {
        $owner = self::owner();
        $has = static fn (array $row): bool => (int) $row['quantity'] > 1 || [] !== (array) json_decode((string) $row['attributes'], true);

        return null === $owner || ! SavedStore::ready() ? [] : array_map($has, SavedStore::rows($owner));
    }

    /** One row with its current price and availability, never a stock figure. */
    private static function present(array $row, StockGateway $gateway, bool $glance = false): array
    {
        $found = self::product($row);
        $product = $found['product'];
        $availability = 'no_longer_sold';
        if ($found['sold']) {
            $answer = $gateway->level($product->get_id());
            $availability = ! $answer->isKnown() ? 'unconfirmed' : ($answer->sellable(1) ? 'available' : 'not_available');
        }
        $label = match ($availability) {
            'no_longer_sold' => __('No longer sold', 'mizzey-site'),
            'not_available' => __('Not available now', 'mizzey-site'),
            'unconfirmed' => self::unconfirmed($product),
            default => (int) $row['unavailable'] ? __('Back in stock', 'mizzey-site') : '',
        };
        // An answer that could not be confirmed changes nothing, so no false "Back in stock" follows it.
        $unavailable = match ($availability) {
            'available' => 0,
            'unconfirmed' => (int) $row['unavailable'],
            default => 1,
        };
        if (! $glance && $unavailable !== (int) $row['unavailable']) {
            SavedStore::update((int) $row['id'], ['unavailable' => $unavailable]);
        }
        $saved = (float) $row['unit_price'];
        $now = $found['sold'] ? self::price($product) : null;
        $change = null;
        if (null !== $now && 0 !== self::compare($now, $saved)) {
            $change = self::compare($now, $saved) > 0 ? 'rose' : 'dropped';
        }

        return [
            'id' => (int) $row['id'],
            'product_id' => $found['parent'],
            'variation_id' => $found['variation'],
            'name' => $product instanceof \WC_Product ? $product->get_name() : '',
            'url' => $found['sold'] ? (string) get_permalink($found['parent']) : '',
            'options' => self::labels($row, $found['parent']),
            'quantity' => (int) $row['quantity'],
            'price' => null === $now ? '' : self::money($now),
            'was' => null === $change ? '' : self::money($saved),
            'price_change' => $change,
            'price_note' => match ($change) {
                'rose' => __('Price rose', 'mizzey-site'),
                'dropped' => __('Price dropped', 'mizzey-site'),
                default => '',
            },
            'availability' => $availability,
            'label' => $label,
            'saved_at' => (int) $row['saved_at'],
            'expires_at' => (int) $row['expires_at'],
        ];
    }

    /**
     * A stored name as the shopper reads it (WordPress stores "&" as an entity). A sentence is plain text: whatever
     * prints it as HTML escapes it, once.
     */
    private static function plain(string $name): string
    {
        return html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** 072's sentence for availability that cannot be confirmed now. */
    private static function unconfirmed(\WC_Product $product): string
    {
        /* translators: %s: product name. */
        return sprintf(__('We could not confirm that %s is in stock. Please try again in a few minutes.', 'mizzey-site'), self::plain($product->get_name()));
    }

    /**
     * The product and variation in the language shown, and whether they are still sold. A translation the shopper may
     * not see (a draft) falls back to the default-language record, as the Wishlist does (`Wishlist::shown()`).
     */
    private static function product(array $row): array
    {
        $local = CanonicalProduct::inCurrentLanguage((int) $row['product_id']);
        $translated = Wishlist::viewable($local);
        $parent = $translated ? $local : (wc_get_product((int) $row['product_id']) ?: null);
        $record = $parent;
        if ((int) $row['variation_id']) {
            $record = ($translated ? CanonicalProduct::inCurrentLanguage((int) $row['variation_id']) : null)
                ?? (wc_get_product((int) $row['variation_id']) ?: null);
        }
        $sold = $parent instanceof \WC_Product && $record instanceof \WC_Product && 'publish' === $parent->get_status()
            && ($record === $parent || 'publish' === $record->get_status()) && $record->is_purchasable();

        return [
            'product' => $record instanceof \WC_Product ? $record : null,
            'parent' => $parent instanceof \WC_Product ? $parent->get_id() : (int) $row['product_id'],
            'variation' => $record instanceof \WC_Product && $record !== $parent ? $record->get_id() : 0,
            'sold' => $sold,
        ];
    }

    /** The chosen options in the language shown, by the product's own attribute names. */
    private static function labels(array $row, int $parent): array
    {
        $shown = [];
        foreach (self::options($row, $parent) as $key => $value) {
            $name = substr((string) $key, strlen('attribute_'));
            $term = taxonomy_exists($name) ? get_term_by('slug', $value, $name) : null;
            $shown[] = [
                'label' => (string) wc_attribute_label($name, wc_get_product($parent) ?: ''),
                'value' => (string) ($term instanceof \WP_Term ? $term->name : $value),
            ];
        }

        return $shown;
    }

    /** The chosen options as the cart takes them, in the language shown. */
    private static function options(array $row, int $parent): array
    {
        $options = [];
        foreach ((array) json_decode((string) $row['attributes'], true) as $key => $kept) {
            $options[(string) $key] = Wishlist::option((string) $key, $kept, $parent);
        }

        return $options;
    }

    private static function price(\WC_Product $product): float
    {
        return (float) wc_get_price_to_display($product);
    }

    private static function compare(float $now, float $saved): int
    {
        return round($now, wc_get_price_decimals()) <=> round($saved, wc_get_price_decimals());
    }

    private static function money(float $amount): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount)), ENT_QUOTES, 'UTF-8');
    }

    /** The merge's note, given once: how many older saves fell away. Called under the cart's lock (`inSession()`). */
    public static function mergeNote(): ?array
    {
        $session = function_exists('WC') ? WC()->session : null;
        $note = $session ? $session->get(self::NOTE) : null;
        if (! is_array($note)) {
            return null;
        }
        $session->set(self::NOTE, null);

        return $note;
    }

    // ---- Writing ---------------------------------------------------------------------------------------------------

    /**
     * One action, holding the shopper's lock. A request id already answered successfully gets the same answer again,
     * without the Undo token, and records nothing new; a refusal is not kept, so a retry is checked afresh. A move reads
     * the cart from the database first and writes it back before the lock lets go (FR-008). Every answer has a status;
     * a refusal records `saved_action_blocked`.
     */
    public static function change(string $action, array $args): array
    {
        $busy = __('Something went wrong. Please try again.', 'mizzey-site');
        if (! function_exists('WC')) {
            return self::answer(400, $busy);
        }
        self::cart();
        // A lock that cannot be had leaves the session alone: no event, nothing written.
        $answer = self::inSession(static function () use ($action, $args, $busy): array {
            if (! in_array($action, self::ACTIONS, true) || ! SavedStore::ready()) {
                return self::refuse($action, 400, $busy);
            }
            $owner = self::owner('save' === $action);
            if (null === $owner) {
                return self::refuse($action, 404, __('This saved item is no longer here.', 'mizzey-site'));
            }

            return self::act($action, $args, $owner) ?? self::answer(409, $busy, ['code' => 'busy']);
        });

        return $answer ?? self::answer(409, $busy, ['code' => 'busy']);
    }

    /** One action on the saves, holding the shopper's lock; null when it cannot be had. */
    private static function act(string $action, array $args, array $owner): ?array
    {
        $request = is_string($args['request'] ?? null) && preg_match('/^[a-f0-9-]{36}$/', $args['request']) ? $args['request'] : '';
        $receipt = '' === $request ? '' : hash('sha256', $owner['type'] . $owner['id'] . $action . $request);

        return SavedStore::locked($owner, static function () use ($action, $args, $owner, $receipt): array {
            $kept = '' === $receipt ? null : SavedStore::receipt($receipt);
            if (null !== $kept) {
                return $kept;
            }
            $answer = match ($action) {
                'save' => self::save($owner, (string) ($args['key'] ?? '')),
                'cart' => self::toCart($owner, (int) ($args['id'] ?? 0), (int) ($args['quantity'] ?? 0), ! empty($args['undo'])),
                'remove' => self::remove($owner, (int) ($args['id'] ?? 0)),
                'undo' => self::undo($owner, (int) ($args['id'] ?? 0), (string) ($args['token'] ?? '')),
                'wishlist' => self::toWishlist($owner, (int) ($args['id'] ?? 0)),
            };
            self::$changed = in_array($action, ['save', 'cart'], true) && 200 === $answer['status'];
            if (200 !== $answer['status']) {
                Events::queue(['event' => 'saved_action_blocked', 'action' => $action, 'reason' => $answer['code'] ?? '']);
            }
            if ('' !== $receipt && 200 === $answer['status']) {
                // The Undo token is given once and never kept.
                SavedStore::answered($receipt, array_diff_key($answer, ['token' => true]));
            }

            return $answer;
        });
    }

    /**
     * Work on the shopper's session under the cart's lock: the session read from the database first, as the last
     * request left it, and written back before the lock lets go. Nothing writes the session again at the end of this
     * request, so no request of this feature writes back a cart it read before another one changed it (FR-008). Null
     * when the lock cannot be had, and the session is then left alone.
     */
    public static function inSession(callable $work): mixed
    {
        if (! function_exists('WC')) {
            return null;
        }
        self::cart();
        $session = WC()->session;
        if (! $session instanceof \WC_Session_Handler) {
            return null;
        }
        $result = SavedStore::locked(['type' => 'cart', 'id' => (string) $session->get_customer_id()], static function () use ($work): mixed {
            self::fresh();
            if (null !== self::$carried) {
                WC()->session->set(self::NOTE, self::$carried['note']);
                Events::queue(self::$carried['event']);
                self::$carried = null;
            }
            self::$changed = false;
            $result = $work();
            // A merge the work ran itself is already in this session.
            self::$carried = null;
            self::store(self::$changed);

            return $result;
        });
        remove_action('shutdown', [$session, 'save_data'], 20);

        return $result;
    }

    private static function refuse(string $action, int $status, string $message, array $more = []): array
    {
        if (function_exists('WC')) {
            Events::queue(['event' => 'saved_action_blocked', 'action' => $action, 'reason' => (string) $status]);
        }

        return self::answer($status, $message, $more);
    }

    private static function answer(int $status, string $message, array $more = []): array
    {
        $cart = function_exists('WC') ? WC()->cart : null;

        return ['status' => $status, 'message' => $message] + $more + [
            'cart_count' => $cart instanceof \WC_Cart ? $cart->get_cart_contents_count() : 0,
        ];
    }

    private static function cart(): \WC_Cart
    {
        if (! WC()->cart && function_exists('wc_load_cart')) {
            wc_load_cart();
        }
        // Load the visitor's cart before changing it, or WooCommerce's later lazy load replaces the change.
        WC()->cart->get_cart();

        return WC()->cart;
    }

    /**
     * The session as the last request left it in the database, so a second tab's change is not overwritten. A missing
     * row is an empty session. A visitor without a session yet has nothing stored to read.
     */
    private static function fresh(): void
    {
        global $wpdb;
        $session = WC()->session;
        if (! $session instanceof \WC_Session_Handler || ! $session->has_session()) {
            return;
        }
        $value = $wpdb->get_var($wpdb->prepare(
            'SELECT session_value FROM %i WHERE session_key = %s',
            $wpdb->prefix . 'woocommerce_sessions', (string) $session->get_customer_id()
        ));
        $stored = null === $value ? [] : maybe_unserialize((string) $value);
        $stored = is_array($stored) ? $stored : [];
        $keys = array_unique(array_merge(self::CART_KEYS, [Events::SESSION, self::NOTE, 'wc_notices'], array_map('strval', array_keys($stored))));
        foreach ($keys as $key) {
            $session->set($key, isset($stored[$key]) ? maybe_unserialize($stored[$key]) : null);
        }
        // WooCommerce replaces the lines only when the stored cart has some, so an emptied cart must start empty here.
        WC()->cart->set_cart_contents([]);
        (new \WC_Cart_Session(WC()->cart))->get_cart_from_session();
    }

    /** The session written back before the lock ends; a changed cart also to the signed-in shopper's persistent cart. */
    private static function store(bool $changed): void
    {
        $cart = WC()->cart;
        if ($changed) {
            $cart->calculate_totals();
            // Without this a signed-in shopper's emptied cart would load the old persistent cart, saved line included.
            (new \WC_Cart_Session($cart))->persistent_cart_update();
        } else {
            (new \WC_Cart_Session($cart))->set_session();
        }
        $session = WC()->session;
        if ($session instanceof \WC_Session_Handler && $session->has_session()) {
            $session->save_data();
        }
    }

    /** The cart line as a saved line: default-language records, language-neutral options. */
    private static function line(array $line): array
    {
        $productId = (int) $line['product_id'];
        $variationId = (int) $line['variation_id'];
        $attributes = [];
        foreach ((array) ($line['variation'] ?? []) as $key => $value) {
            $attributes[(string) $key] = Wishlist::neutral((string) $key, (string) $value, $productId);
        }
        ksort($attributes);
        $supported = (array) apply_filters('mizzey_saved_line_options', []);
        $options = array_filter(array_intersect_key($line, array_flip($supported)), 'is_scalar');
        ksort($options);

        return [
            'product_id' => CanonicalProduct::of($productId)?->get_id() ?? $productId,
            'variation_id' => $variationId ? (CanonicalProduct::of($variationId)?->get_id() ?? $variationId) : 0,
            // The line named as the cart names it in every language (CartLines), with the supported line options.
            'options_hash' => hash('sha256', CartLines::key($productId, $variationId, (array) ($line['variation'] ?? [])) . wp_json_encode($options)),
            'attributes' => (string) wp_json_encode((object) $attributes),
            'line_options' => (string) wp_json_encode((object) $options),
            'quantity' => max(1, (int) $line['quantity']),
            'unit_price' => $line['data'] instanceof \WC_Product ? self::price($line['data']) : 0,
        ];
    }

    private static function days(array $owner): int
    {
        return ('account' === $owner['type'] ? self::ACCOUNT_DAYS : self::GUEST_DAYS) * DAY_IN_SECONDS;
    }

    private static function dropNote(int $dropped): string
    {
        return $dropped ? __('We kept your 50 most recent saved items.', 'mizzey-site') : '';
    }

    private static function save(array $owner, string $key): array
    {
        $cart = WC()->cart;
        $line = preg_match('/^[a-f0-9]{32}$/', $key) ? $cart->get_cart_item($key) : [];
        if ([] === $line) {
            return self::answer(404, __('This item is not in your cart.', 'mizzey-site'), ['code' => 'not_in_cart']);
        }
        if ('guest' === $owner['type'] && headers_sent() && ! (defined('WP_CLI') && WP_CLI)) {
            // The guest key could no longer reach the browser, so the save would be lost to the shopper.
            return self::answer(500, __('Something went wrong. Please try again.', 'mizzey-site'), ['code' => 'not_saved']);
        }
        $now = time();
        $id = SavedStore::put($owner, self::line($line) + ['saved_at' => $now, 'expires_at' => $now + self::days($owner)]);
        if (! $id) {
            return self::answer(500, __('Something went wrong. Please try again.', 'mizzey-site'), ['code' => 'not_saved']);
        }
        $contents = $cart->get_cart_contents();
        self::remember($id, $key, array_keys($contents));
        unset($contents[$key]);
        $cart->set_cart_contents($contents);
        if ('guest' === $owner['type']) {
            // Set once, and only now the save has succeeded; each guest save renews it.
            self::cookie(self::$pending ?: self::guestKey());
            self::$pending = '';
        }
        $dropped = SavedStore::trim($owner, self::MOST);
        Events::queue(['event' => 'cart_item_saved', 'quantity' => (int) $line['quantity']]);

        /* translators: %s: product name. */
        $said = sprintf(__('%s saved for later.', 'mizzey-site'), self::isolate($line['data'] instanceof \WC_Product ? $line['data']->get_name() : ''));

        return self::answer(200, $said, ['id' => $id, 'dropped' => $dropped, 'note' => self::dropNote($dropped)]);
    }

    /**
     * Keeps what stood before the line in the cart, for the few newest saves. A line saved a moment earlier, and still
     * out of the cart, counts too when it stood before this one, so several Undos in any order end in the old order; one
     * whose line is back in the cart does not (where that line stands now is what counts).
     */
    private static function remember(int $id, string $key, array $keys): void
    {
        $places = (array) (WC()->session->get(self::PLACES) ?: []);
        unset($places[$id]);
        $before = array_slice($keys, 0, (int) array_search($key, $keys, true));
        foreach ($places as $other) {
            if (! in_array($other['key'], $keys, true) && ! in_array($key, $other['before'], true)) {
                $before[] = $other['key'];
            }
        }
        WC()->session->set(self::PLACES, array_slice($places + [$id => ['key' => $key, 'before' => $before]], -5, null, true));
    }

    /** The cart's lines with one of them put right after the last of the lines that stood before it. */
    private static function place(array $contents, string $key, array $before): array
    {
        $line = [$key => $contents[$key]];
        unset($contents[$key]);
        $at = 0;
        foreach (array_keys($contents) as $i => $other) {
            $at = in_array($other, $before, true) ? $i + 1 : $at;
        }

        return array_slice($contents, 0, $at, true) + $line + array_slice($contents, $at, null, true);
    }

    /**
     * A product name inside a notice, isolated in the page's direction, as the cart line shows it, and shortened at a
     * word (or inside a first word that is too long by itself) so the notice keeps its two lines.
     */
    private static function isolate(string $name): string
    {
        $name = self::plain($name);
        if (mb_strlen($name) > self::SHORT) {
            $cut  = mb_substr($name, 0, self::SHORT);
            $word = mb_strrpos($cut, ' ');
            $name = rtrim(false !== $word && $word > 0 ? mb_substr($cut, 0, $word) : mb_substr($cut, 0, -1), " ,.;:-|/&(") . "\u{2026}";
        }

        return (is_rtl() ? "\u{2067}" : "\u{2066}") . $name . "\u{2069}";
    }

    /** A visible save of this shopper, or null. */
    private static function visible(array $owner, int $id): ?array
    {
        $row = $id > 0 ? SavedStore::find($owner, $id) : null;

        return $row && null === $row['undo_hash'] ? $row : null;
    }

    private static function gone(): array
    {
        return self::answer(404, __('This saved item is no longer here.', 'mizzey-site'), ['code' => 'not_found']);
    }

    private static function toCart(array $owner, int $id, int $quantity, bool $undo = false): array
    {
        $row = self::visible($owner, $id);
        if (null === $row) {
            return self::gone();
        }
        $found = self::product($row);
        if (! $found['sold']) {
            return self::answer(409, __('No longer sold', 'mizzey-site'), ['code' => 'no_longer_sold']);
        }
        $saved = (int) $row['quantity'];
        $quantity = $quantity > 0 ? min($quantity, $saved) : $saved;
        $cart = WC()->cart;
        $options = self::options($row, $found['parent']);
        $extra = (array) json_decode((string) $row['line_options'], true);
        $refusal = self::refusal($found, $options, $extra, $quantity, $cart);
        if (null !== $refusal) {
            return self::answer(409, $refusal['message'], ['code' => $refusal['code']]);
        }
        $before = $cart->get_cart_contents();
        $key = $cart->add_to_cart($found['parent'], $quantity, $found['variation'], $options, $extra);
        wc_clear_notices();
        $rest = $saved - $quantity;
        // A lower quantity keeps the rest saved, with its time, expiry and price.
        $kept = $key && ($rest > 0 ? SavedStore::update((int) $row['id'], ['quantity' => $rest]) : SavedStore::delete((int) $row['id']));
        if (! $kept) {
            if ($key) {
                $cart->set_cart_contents($before);
                $cart->calculate_totals();
            }

            return self::answer(409, __('Not available now. It stays in your saved items.', 'mizzey-site'), ['code' => 'not_added']);
        }
        $places = (array) (WC()->session->get(self::PLACES) ?: []);
        if ($undo && isset($places[$id]) && ! isset($before[$key])) {
            $cart->set_cart_contents(self::place($cart->get_cart_contents(), (string) $key, (array) $places[$id]['before']));
        }
        WC()->session->set(self::PLACES, array_diff_key($places, [$id => true]) ?: null);
        Events::queue(['event' => 'saved_item_restored', 'quantity' => $quantity]);
        $now = self::price($found['product']);
        $price = (float) $row['unit_price'];
        $message = __('Moved to your cart', 'mizzey-site');
        if (0 !== self::compare($now, $price)) {
            /* translators: 1: the price now, 2: the price when the item was saved. */
            $message = sprintf(__('Moved to your cart. Price changed: %1$s, was %2$s.', 'mizzey-site'), self::money($now), self::money($price));
        }

        return self::answer(200, $message, ['key' => (string) $key, 'remaining' => $rest]);
    }

    /**
     * Why the quantity, with the matching cart line's, cannot move now, or null when it can: WooCommerce's quantity
     * rules first, then one question to 072's stock adapter. The answer never carries a figure (FR-004, FR-005).
     */
    private static function refusal(array $found, array $options, array $extra, int $quantity, \WC_Cart $cart): ?array
    {
        $product = $found['product'];
        $matching = $cart->get_cart_item($cart->generate_cart_id($found['parent'], $found['variation'], $options, $extra));
        $combined = $quantity + (int) ($matching['quantity'] ?? 0);
        $fewer = ['code' => 'quantity', 'message' => __('Not that many are available. Choose a lower quantity.', 'mizzey-site')];
        $limits = new QuantityLimits();
        // Nothing more fits beside the cart's line (sold individually, or the line at its most): no lower quantity helps,
        // so the card offers no stepper, only this sentence.
        $held = (int) ($matching['quantity'] ?? 0);
        if ($held > 0 && ($product->is_sold_individually() || $held >= $limits->get_cart_item_quantity_limits(['data' => $product, 'quantity' => $held])['maximum'])) {
            return ['code' => 'full', 'message' => __('Your cart already has as many of this item as it can take. It stays in your saved items.', 'mizzey-site')];
        }
        if (is_wp_error($limits->validate_cart_item_quantity($combined, ['data' => $product, 'quantity' => $combined]))
            || ($product->is_sold_individually() && $combined > 1)) {
            return $fewer;
        }
        $answer = StockGateway::make()->level($product->get_id());
        if (! $answer->isKnown()) {
            return ['code' => 'unconfirmed', 'message' => self::unconfirmed($product)];
        }
        $mine = self::inCart($product->get_id(), $cart);
        if ($answer->sellable($mine + $quantity)) {
            return null;
        }

        return $answer->sellable($mine + 1)
            ? $fewer
            : ['code' => 'unavailable', 'message' => __('Not available now. It stays in your saved items.', 'mizzey-site')];
    }

    /** What the cart holds of the same stock item, less what an order in progress holds, counted as 072 counts it. */
    private static function inCart(int $record, \WC_Cart $cart): int
    {
        $identity = static function (int $id) {
            $item = StockIdentity::resolve($id);

            return null !== $item ? $item->id : -$id;
        };
        $key = $identity($record);
        $mine = 0;
        foreach ($cart->get_cart() as $line) {
            $lineRecord = (int) (($line['variation_id'] ?? 0) ?: ($line['product_id'] ?? 0));
            $mine += $identity($lineRecord) === $key ? (int) ($line['quantity'] ?? 0) : 0;
        }
        foreach ((array) apply_filters('mizzey_cart_stock_held', []) as $heldRecord => $heldQuantity) {
            $mine -= $identity((int) $heldRecord) === $key ? (int) $heldQuantity : 0;
        }

        return max(0, $mine);
    }

    private static function remove(array $owner, int $id): array
    {
        $row = self::visible($owner, $id);
        if (null === $row) {
            return self::gone();
        }
        $token = bin2hex(random_bytes(16));
        if (! SavedStore::update((int) $row['id'], ['undo_hash' => hash('sha256', $token), 'undo_until' => time() + self::UNDO_HELD])) {
            return self::answer(500, __('Something went wrong. Please try again.', 'mizzey-site'), ['code' => 'not_removed']);
        }
        Events::queue(['event' => 'saved_item_removed']);

        $product = self::product($row)['product'];
        /* translators: %s: product name. */
        $said = $product instanceof \WC_Product ? sprintf(__('%s removed from your saved items.', 'mizzey-site'), self::isolate($product->get_name())) : __('Removed', 'mizzey-site');

        return self::answer(200, $said, ['id' => (int) $row['id'], 'token' => $token, 'undo_seconds' => self::UNDO]);
    }

    /** Within the Undo seconds, with the token Remove gave: the row comes back as it was, expiry included. */
    private static function undo(array $owner, int $id, string $token): array
    {
        $row = $id > 0 ? SavedStore::find($owner, $id) : null;
        if (null === $row || null === $row['undo_hash'] || (int) $row['undo_until'] <= time()
            || ! hash_equals((string) $row['undo_hash'], hash('sha256', $token))) {
            return self::answer(410, __('Undo is no longer available.', 'mizzey-site'), ['code' => 'undo_expired']);
        }
        SavedStore::update((int) $row['id'], ['undo_hash' => null, 'undo_until' => null]);
        $dropped = SavedStore::trim($owner, self::MOST, (int) $row['id']);
        Events::queue(['event' => 'remove_undone']);

        return self::answer(200, __('Saved for later', 'mizzey-site'), ['id' => (int) $row['id'], 'dropped' => $dropped, 'note' => self::dropNote($dropped)]);
    }

    /** Signed in only: the product or variation joins the Wishlist with the options chosen, then the save leaves. */
    private static function toWishlist(array $owner, int $id): array
    {
        if ('account' !== $owner['type']) {
            return self::answer(403, __('Please sign in to move items to your Wishlist.', 'mizzey-site'), ['code' => 'sign_in']);
        }
        $row = self::visible($owner, $id);
        if (null === $row) {
            return self::gone();
        }
        $canonical = Wishlist::add((int) ($row['variation_id'] ?: $row['product_id']));
        if (null === $canonical) {
            return self::answer(409, __('No longer sold', 'mizzey-site'), ['code' => 'no_longer_sold']);
        }
        Wishlist::keep($canonical, (array) json_decode((string) $row['attributes'], true));
        if (! SavedStore::delete((int) $row['id'])) {
            return self::answer(500, __('Something went wrong. Please try again.', 'mizzey-site'), ['code' => 'not_moved']);
        }
        Events::queue(['event' => 'item_moved_to_wishlist']);

        $product = self::product($row)['product'];
        /* translators: %s: product name. */
        $said = sprintf(__('%s moved to your wishlist.', 'mizzey-site'), self::isolate($product instanceof \WC_Product ? $product->get_name() : ''));

        return self::answer(200, $said, ['id' => (int) $row['id']]);
    }

    // ---- Sign-in and registration -----------------------------------------------------------------------------------

    /** As the signed-in shopper's cart loads: join the guest's saves, once. */
    public static function mergeCurrent(): void
    {
        if (is_user_logged_in()) {
            self::merge(get_current_user_id());
        }
    }

    /**
     * Joins the guest's saves to the account once, keeping the newest record in full for each line across languages
     * and the newest 50, then clears the guest's saves and key. The number of guest saves joined.
     */
    public static function merge(int $userId): int
    {
        $key = self::guestKey();
        if ($userId <= 0 || '' === $key || ! SavedStore::ready()) {
            return 0;
        }
        $account = ['type' => 'account', 'id' => (string) $userId];
        $guest = ['type' => 'guest', 'id' => hash('sha256', $key)];
        $joined = SavedStore::locked($account, static fn () => SavedStore::locked($guest, static function () use ($account, $guest): array {
            global $wpdb;
            SavedStore::expire($guest);
            $rows = SavedStore::rows($guest);
            foreach ($rows as $row) {
                $same = SavedStore::same($account, (int) $row['product_id'], (int) $row['variation_id'], (string) $row['options_hash']);
                if ($same && null === $same['undo_hash'] && (int) $same['saved_at'] > (int) $row['saved_at']) {
                    continue;
                }
                $line = array_intersect_key($row, array_flip(['product_id', 'variation_id', 'options_hash', 'attributes', 'line_options', 'quantity', 'unit_price', 'saved_at']));
                SavedStore::put($account, $line + ['expires_at' => (int) $row['saved_at'] + self::ACCOUNT_DAYS * DAY_IN_SECONDS]);
            }
            $wpdb->delete(SavedStore::table(), ['owner_type' => 'guest', 'owner_id' => $guest['id']]);

            return [count($rows), SavedStore::trim($account, self::MOST)];
        }));
        if (! is_array($joined)) {
            return 0;
        }
        self::cookie('');
        [$count, $dropped] = $joined;
        if ($count) {
            $event = ['event' => 'guest_saves_merged', 'count' => $count, 'dropped' => $dropped];
            $note = $dropped ? ['dropped' => $dropped, 'note' => self::dropNote($dropped)] : null;
            Events::queue($event);
            WC()->session?->set(self::NOTE, $note);
            self::$carried = ['note' => $note, 'event' => $event];
        }

        return $count;
    }
}
