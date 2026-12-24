<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Wishlist;

use MizzeySite\Storefront\ProductCard;

defined('ABSPATH') || exit;

/**
 * The visitor's saved products on the Wishlist page, built to the C1-Wishlist board: the store's own product cards,
 * most recently saved first, in the request's language, 24 to a page, each with Move to cart (WISH-04, answered in
 * place by the theme's wishlist-page.js through POST mizzey/v1/wishlist/items/{id}/cart, limited by CartLimits; a card
 * with options moves the variation chosen in its sheet in the same one request). The card's heart removes it, with
 * Undo. Inside My Account a banner holds the title and the count; a guest's storefront page says the list is kept for
 * this visit.
 *
 * Register ids: WISH-01 (the heart removes), WISH-03 (the guest card), WISH-04 (Move to cart). See specs/015-wishlist
 * and the C1-Wishlist board.
 */
final class WishlistPage
{
    public const BLOCK = 'mizzey/wishlist';

    public static function register(): void
    {
        add_action('init', [self::class, 'registerBlock']);
    }

    public static function registerBlock(): void
    {
        register_block_type(self::BLOCK, [
            'api_version'     => 3,
            'title'           => __('Wishlist', 'mizzey-site'),
            'category'        => 'theme',
            'supports'        => ['html' => false, 'inserter' => false],
            'render_callback' => [self::class, 'render'],
        ]);
    }

    /** Saved products to a page (C1-Wishlist, long_content). */
    public const PER_PAGE = 24;

    public static function render(): string
    {
        if (! headers_sent()) {
            nocache_headers(); // One visitor's list: never on a stored page.
        }
        // Only the cards that render are counted and paged: a product the store hides (hidden, or out of stock where
        // the store hides those) has no card, so it is not in the count either.
        $items = [];
        foreach (Wishlist::ids() as $id) {
            $product = Wishlist::shown($id);
            $item    = $product !== null ? self::item($product) : '';
            if ($item !== '') {
                $items[] = $item;
            }
        }
        // Inside My Account the banner holds the page's title (C1-Wishlist); the storefront page has its own title.
        $account = function_exists('is_account_page') && is_account_page();
        $total   = count($items);
        if ($total === 0) {
            return self::emptyCard($account);
        }
        $pages = (int) ceil($total / self::PER_PAGE);
        $page  = self::clamp(self::page($account), $pages);
        $from  = ($page - 1) * self::PER_PAGE;
        $cards = implode('', array_slice($items, $from, self::PER_PAGE));
        $counts = [];
        for ($n = 0; $n <= $total; $n++) {
            /* translators: %d: number of saved wishlist products. */
            $counts[] = sprintf(_n('%d saved item', '%d saved items', $n, 'mizzey-site'), $n);
        }
        $head = $account ? self::banner($counts[$total]) : (is_user_logged_in() ? '' : self::guestCard());
        $foot = $pages > 1 ? self::pages($page, $pages, $from, $total, $account) : '';
        $moved = '<template data-mizzey-wishlist-moved>' . self::movedPlace() . '</template>' . self::removedToast();

        return sprintf(
            '<div class="mizzey-wishlist alignwide" data-mizzey-wishlist="%s" data-nonce="%s" data-wishlist-nonce="%s" data-counts="%s" data-failed="%s">%s<ul class="mizzey-wishlist__list" role="list">%s</ul>%s%s%s</div>',
            esc_url(rest_url('mizzey/v1/wishlist/items')),
            esc_attr(wp_create_nonce('wp_rest')),
            esc_attr(WishlistRoutes::nonce()),
            esc_attr((string) wp_json_encode($counts)),
            esc_attr__('Couldn’t move it. Please try again.', 'mizzey-site'),
            $head,
            $cards,
            $foot,
            $moved,
            // Printed for the script: the empty card shown in place once the last card has gone.
            '<template data-mizzey-wishlist-empty>' . self::emptyCard($account) . '</template>'
        );
    }

    /** The page shown: the one asked for, kept between the first and the last (a page past the end shows the last). */
    public static function clamp(int $asked, int $pages): int
    {
        return max(1, min(max(1, $pages), $asked));
    }

    /**
     * The notice after the heart removes a card (C1-Wishlist, 4.9): "Removed from your wishlist" with Undo for 5 s, in
     * the card toasts' region (the product card prints it on every page with cards).
     */
    private static function removedToast(): string
    {
        if (! function_exists('MizzeySite\\Theme\\Components\\notice')) {
            return '';
        }
        $notice = \MizzeySite\Theme\Components\notice([
            'type'   => 'info',
            'text'   => __('Removed from your wishlist', 'mizzey-site'),
            'action' => ['label' => __('Undo', 'mizzey-site'), 'url' => '#undo'],
            'life'   => true,
        ]);

        return '<template id="mizzey-card-toast-removed">' . (string) preg_replace('/\sdata-wp-interactive="[^"]*"/', '', $notice, 1) . '</template>';
    }

    /** The page asked for: the account endpoint's value (/wishlist/2/), or the storefront page's ?list-page=2. */
    public static function page(bool $account): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a page number to read, nothing changed.
        return $account ? absint(get_query_var('wishlist')) : absint(wp_unslash($_GET['list-page'] ?? 1));
    }

    /** One saved product: the store's card with Move to cart at its foot, unavailable when the card cannot be added. */
    private static function item(\WC_Product $product): string
    {
        $card = ProductCard::block($product->get_id());
        if (str_contains($card, 'is-variable')) {
            $card = self::moveSheet($card);
        }
        $end  = strrpos($card, '</article>');
        if ($card === '' || $end === false) {
            return '';
        }
        $can  = str_contains($card, 'mizzey-card__add');
        $move = sprintf(
            '<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden>%s<span></span></p><button type="button" class="mizzey-button mizzey-button--primary mizzey-wishlist__move" data-mizzey-wishlist-move="%d"%s%s>%s</button></div>',
            self::icon('alert'),
            $product->get_id(),
            str_contains($card, 'is-variable') ? ' data-variable="1"' : '',
            $can ? '' : ' disabled',
            esc_html__('Move to cart', 'mizzey-site')
        );

        return '<li class="mizzey-wishlist__item">' . substr($card, 0, $end) . $move . substr($card, $end) . '</li>';
    }

    /**
     * The card's options sheet as Move to cart opens it (C1-Wishlist, moved_to_cart step 1): nothing chosen to start
     * with, the button saying Move to cart and off, and a line naming the option to choose. wishlist-page.js keeps the
     * line and the button in step with each choice; the same sheet elsewhere keeps its first choice and Add to cart.
     */
    private static function moveSheet(string $card): string
    {
        $tags  = new \WP_HTML_Tag_Processor($card);
        $first = '';
        $stock = [];
        while ($tags->next_tag()) {
            $context = $tags->get_attribute('data-wp-context');
            if (is_string($context) && str_contains($context, '"picker"')) {
                $data = json_decode($context, true);
                if (is_array($data) && isset($data['picker']) && is_array($data['picker'])) {
                    $stock = array_filter((array) ($data['picker']['variations'] ?? []), static fn ($v): bool => is_array($v) && ! empty($v['in']));
                    $first = (string) ($data['picker']['attributes'][0]['label'] ?? '');
                    $data['picker']['chosen'] = new \stdClass();
                    $tags->set_attribute('data-wp-context', (string) wp_json_encode($data));
                }
            }
            if ($tags->get_attribute('role') === 'radio' && $tags->has_class('mizzey-option')) {
                $key   = (string) $tags->get_attribute('data-key');
                $value = (string) $tags->get_attribute('data-value');
                $open  = array_filter($stock, static fn (array $v): bool => in_array((string) ($v['attrs'][$key] ?? ''), ['', $value], true));
                $tags->set_attribute('aria-checked', 'false');
                $tags->set_attribute('aria-disabled', $open ? 'false' : 'true');
            }
            if ($tags->get_tag() === 'BUTTON' && $tags->has_class('mizzey-card-picker__add')) {
                $tags->set_attribute('disabled', true);
            }
        }
        $html = $tags->get_updated_html();
        // Nothing is chosen yet, so no chosen value is named; the button says Move to cart.
        $html = (string) preg_replace('#(<span class="mizzey-card-picker__chosen"[^>]*>)[^<]*(</span>)#', '$1$2', $html);
        $html = (string) preg_replace('#(<span class="mizzey-card-picker__label">)[^<]*(</span>)#', '${1}' . esc_html__('Move to cart', 'mizzey-site') . '$2', $html, 1);
        /* translators: %s: the name of a product option in lower case, for example "size". */
        $choose = __('Choose the %s to move it to your cart.', 'mizzey-site');
        $hint   = sprintf(
            '<p class="mizzey-wishlist__choose" data-choose="%s">%s</p>',
            esc_attr($choose),
            esc_html(sprintf($choose, mb_strtolower($first)))
        );

        return (string) preg_replace('#<div class="mizzey-card-picker__actions"#', $hint . '$0', $html, 1);
    }

    /** The banner over the grid inside My Account: the title, the count and the line, with the heart drawn on the end. */
    private static function banner(string $count): string
    {
        return sprintf(
            '<div class="mizzey-wishlist__banner"><div class="mizzey-wishlist__intro"><div class="mizzey-wishlist__heading"><h1 class="mizzey-wishlist__title">%s</h1><span class="mizzey-wishlist__count" data-mizzey-wishlist-count>%s</span></div><p class="mizzey-wishlist__lead">%s</p></div>%s</div>',
            esc_html(_x('Wishlist', 'account section', 'mizzey-site')),
            esc_html($count),
            esc_html__('Things worth coming back for. They wait here until you’re ready.', 'mizzey-site'),
            self::heart('mizzey-wishlist__heart')
        );
    }

    /** A guest's list lives for the visit (C1-Wishlist, guest): the card above the grid offers to keep it. */
    private static function guestCard(): string
    {
        $account = (string) wc_get_page_permalink('myaccount');
        $back    = rawurlencode((string) get_permalink());

        return sprintf(
            '<div class="mizzey-wishlist__guest" role="status"><span class="mizzey-wishlist__guest-icon" aria-hidden="true">%s</span><span class="mizzey-wishlist__guest-text"><strong>%s</strong><span>%s</span><span class="mizzey-wishlist__guest-links"><a href="%s">%s</a><a href="%s">%s</a></span></span></div>',
            self::icon('info'),
            esc_html__('Your wishlist is kept for this visit only.', 'mizzey-site'),
            esc_html__('Sign in or create an account to keep it. What you saved here moves into your account, without duplicates.', 'mizzey-site'),
            esc_url(add_query_arg(['tab' => 'sign-in', 'redirect_to' => $back], $account)),
            esc_html__('Sign in', 'mizzey-site'),
            esc_url(add_query_arg(['tab' => 'register', 'redirect_to' => $back], $account)),
            esc_html__('Create an account', 'mizzey-site')
        );
    }

    /** What a moved card's place says (C1-Motion-Moments 4.8); the account's Saved for later says the same. */
    public static function movedPlace(): string
    {
        return '<div class="mizzey-wishlist__moved" role="status" tabindex="-1">'
            . '<span class="mizzey-wishlist__moved-icon" aria-hidden="true">' . self::icon('check') . '</span>'
            . '<span class="mizzey-wishlist__moved-title">' . esc_html__('Moved to your cart', 'mizzey-site') . '</span>'
            . '<span class="mizzey-wishlist__moved-name"></span>'
            . sprintf('<a class="mizzey-wishlist__moved-link" href="%s">%s</a>', esc_url((string) wc_get_cart_url()), esc_html__('View cart', 'mizzey-site'))
            . '</div>';
    }

    /** Nothing saved (C1-Wishlist, empty): the card with the heart, the title and the way to shop. */
    private static function emptyCard(bool $account): string
    {
        return self::nothing(
            self::heart('mizzey-wishlist__empty-heart'),
            __('Your wishlist is empty', 'mizzey-site'),
            __('Save a product with the heart on its card or its page, and it will wait for you here.', 'mizzey-site'),
            $account ? 'h1' : 'h2'
        );
    }

    /**
     * A list with nothing in it: one card, for the Wishlist (at most 640 wide) and the account's Saved for later.
     *
     * @param string $picture Printed as it is: the caller's own escaped markup.
     */
    public static function nothing(string $picture, string $title, string $text, string $tag = 'h1'): string
    {
        return sprintf(
            '<div class="mizzey-wishlist mizzey-wishlist--empty alignwide"><div class="mizzey-wishlist__empty">%s<%s class="mizzey-wishlist__empty-title" tabindex="-1">%s</%s><p class="mizzey-wishlist__empty-text">%s</p><a class="mizzey-button mizzey-button--primary mizzey-wishlist__shop" href="%s">%s</a></div></div>',
            $picture,
            $tag,
            esc_html($title),
            $tag,
            esc_html($text),
            esc_url((string) wc_get_page_permalink('shop')),
            esc_html__('Start shopping', 'mizzey-site')
        );
    }

    /** More than one page (C1-Wishlist, long_content): what is shown, then the page numbers. */
    private static function pages(int $page, int $pages, int $from, int $total, bool $account): string
    {
        $url = static fn (int $n): string => $account
            ? ($n === 1 ? (string) wc_get_account_endpoint_url('wishlist') : (string) wc_get_endpoint_url('wishlist', (string) $n, (string) wc_get_page_permalink('myaccount')))
            : ($n === 1 ? (string) remove_query_arg('list-page') : (string) add_query_arg('list-page', $n));
        $numbers = function_exists('MizzeySite\\Theme\\Components\\pagination') ? \MizzeySite\Theme\Components\pagination($page, $pages, $url) : '';

        return sprintf(
            '<div class="mizzey-wishlist__pages"><p class="mizzey-wishlist__showing">%s</p>%s</div>',
            /* translators: 1: the first item shown, 2: the last item shown, 3: the number of saved items. */
            esc_html(sprintf(_n('Showing %1$s-%2$s of %3$s saved item', 'Showing %1$s-%2$s of %3$s saved items', $total, 'mizzey-site'), number_format_i18n($from + 1), number_format_i18n(min($total, $from + self::PER_PAGE)), number_format_i18n($total))),
            $numbers
        );
    }

    /** The drawn heart: two petals leaning together, in the brand's persimmon (its colour is set by the stylesheet). */
    private static function heart(string $class): string
    {
        return sprintf(
            '<svg class="%s" viewBox="6 22 88 74" aria-hidden="true" focusable="false"><g fill="currentColor"><path transform="rotate(-38 50 90)" d="M50 90C41 80 35 64 35 50C35 38 41 30 50 30C59 30 65 38 65 50C65 64 59 80 50 90z"/><path transform="rotate(38 50 90)" d="M50 90C41 80 35 64 35 50C35 38 41 30 50 30C59 30 65 38 65 50C65 64 59 80 50 90z"/></g></svg>',
            esc_attr($class)
        );
    }

    private static function icon(string $name): string
    {
        return function_exists('MizzeySite\\Theme\\Icons\\icon') ? \MizzeySite\Theme\Icons\icon($name, ['size' => 20]) : '';
    }
}
