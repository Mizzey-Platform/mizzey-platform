<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The list of promotional banners (WooCommerce > Promotional banners): each with its state (Scheduled, Live, Ended or
 * Off), its dates in Cairo time, its places, and Move up and Move down, in the order the shop shows them.
 *
 * Register ids: SSC-09. See specs/066-stage-2-shop-front, "Merchandising by staff".
 */
final class PromotionList
{
    private const ACTION = 'mizzey_promo_move';

    public static function register(): void
    {
        add_filter('manage_' . Promotions::TYPE . '_posts_columns', [self::class, 'columns']);
        add_action('manage_' . Promotions::TYPE . '_posts_custom_column', [self::class, 'cell'], 10, 2);
        add_action('pre_get_posts', [self::class, 'order']);
        add_action('admin_post_' . self::ACTION, [self::class, 'move']);
    }

    /**
     * @param mixed $columns
     * @return mixed
     */
    public static function columns($columns)
    {
        if (! is_array($columns)) {
            return $columns;
        }
        $mine  = ['mizzey_state' => __('State', 'mizzey-site'), 'mizzey_dates' => __('Shown (Cairo time)', 'mizzey-site'), 'mizzey_places' => __('Where', 'mizzey-site'), 'mizzey_move' => __('Order', 'mizzey-site')];
        $after = (int) array_search('title', array_keys($columns), true) + 1;

        return array_slice($columns, 0, $after, true) + $mine + array_slice($columns, $after, null, true);
    }

    /**
     * @param mixed $column
     * @param mixed $postId
     */
    public static function cell($column, $postId): void
    {
        $post = get_post((int) $postId);
        if (! $post instanceof \WP_Post) {
            return;
        }
        $source = Promotions::original((int) $post->ID, Promotions::TYPE);
        switch ($column) {
            case 'mizzey_state':
                $state = Promotions::state($post);
                echo '<strong>' . esc_html(self::stateName($state)) . '</strong>';
                if ($state === 'off') {
                    echo '<br>' . esc_html(Promotions::targets($source) === [] ? __('No place chosen', 'mizzey-site') : __('Not published', 'mizzey-site'));
                }
                break;
            case 'mizzey_dates':
                $start = self::moment((string) get_post_meta($source, Promotions::START, true));
                $end   = self::moment((string) get_post_meta($source, Promotions::END, true));
                if ($start === '' && $end === '') {
                    esc_html_e('Always', 'mizzey-site');
                    break;
                }
                if ($start !== '') {
                    /* translators: %s: a date and time. */
                    echo esc_html(sprintf(__('From %s', 'mizzey-site'), $start)) . '<br>';
                }
                if ($end !== '') {
                    /* translators: %s: a date and time. */
                    echo esc_html(sprintf(__('Until %s', 'mizzey-site'), $end));
                }
                break;
            case 'mizzey_places':
                echo esc_html(implode(', ', self::placeNames(Promotions::targets($source))));
                break;
            case 'mizzey_move':
                if (current_user_can('edit_post', $source)) {
                    $link = static fn (string $way, string $label): string => sprintf('<a class="button button-small" href="%s" aria-label="%s">%s</a>', esc_url(wp_nonce_url(add_query_arg(['action' => self::ACTION, 'banner' => $source, 'way' => $way], admin_url('admin-post.php')), self::ACTION . $source)), esc_attr($label . ': ' . get_the_title($post)), esc_html($label));
                    echo $link('up', __('Move up', 'mizzey-site')) . ' ' . $link('down', __('Move down', 'mizzey-site')); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in $link.
                }
                break;
        }
    }

    public static function stateName(string $state): string
    {
        return match ($state) {
            'scheduled' => __('Scheduled', 'mizzey-site'),
            'live'      => __('Live', 'mizzey-site'),
            'ended'     => __('Ended', 'mizzey-site'),
            default     => __('Off', 'mizzey-site'),
        };
    }

    /** A moment in Cairo time, as the admin writes dates; '' for none. */
    public static function moment(string $at): string
    {
        return $at === '' ? '' : (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $at, Promotions::zone());
    }

    /**
     * @param list<string> $targets
     * @return list<string>
     */
    public static function placeNames(array $targets): array
    {
        $places = ['all' => __('Every page', 'mizzey-site'), 'home' => __('The home page', 'mizzey-site'), 'shop' => __('The shop', 'mizzey-site')];

        return array_map(static function (string $target) use ($places): string {
            if (isset($places[$target])) {
                return $places[$target];
            }
            [$kind, $id] = explode(':', $target, 2) + [1 => '0'];

            return Promotions::placeName($kind, (int) $id);
        }, $targets);
    }

    /** The list in the order the shop shows, unless staff sorted it by a column. */
    public static function order(\WP_Query $query): void
    {
        if (is_admin() && $query->is_main_query() && $query->get('post_type') === Promotions::TYPE && ! isset($_GET['orderby'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $query->set('orderby', ['menu_order' => 'ASC', 'date' => 'DESC', 'ID' => 'DESC']);
        }
    }

    public static function move(): void
    {
        $id = isset($_GET['banner']) ? absint(wp_unslash($_GET['banner'])) : 0;
        check_admin_referer(self::ACTION . $id);
        Promotions::move($id, isset($_GET['way']) && 'up' === sanitize_key(wp_unslash($_GET['way'])) ? 'up' : 'down');
        wp_safe_redirect(wp_get_referer() ?: admin_url('edit.php?post_type=' . Promotions::TYPE));
        exit;
    }
}
