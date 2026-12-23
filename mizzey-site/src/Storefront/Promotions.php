<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

use MizzeySite\Performance\PageCachePurge;
use MizzeySite\Shipping\DeliveryDates;

/**
 * Promotional banners (SSC-09): created, scheduled, targeted to a page, and removed by staff, in each language.
 *
 * A banner is a "Promotion" (WooCommerce > Promotional banners): its content is one block, the promotional strip
 * (PromoStrip), written in the editor in each language, with preview and revisions (SSC-12 to SSC-14). It has a start
 * and an end (either may be empty, in Cairo time) and its places: every page, the home page, the shop, given pages,
 * given product categories, picked by name. Outside its dates or off its places it is not shown; removing it is moving
 * it to the bin. The dates, places and order are the main-language banner's and serve its translations; a change of
 * dates or places is in the banner's revisions. Staff set the order of the banners on their list (PromotionList).
 *
 * `live()` answers the banners shown now in a place. The storefront shows the first of them in its place by itself
 * (PromoPlaces), or where staff put the block `mizzey/promo-banners` (server-rendered, no script), which shows the page's
 * banner, or one chosen banner; `GET mizzey/v1/promos?context=` answers the same for a page, the home page, the shop or a category.
 *
 * Every published banner of a language is kept in one transient, read against the clock on each request, so a start or
 * an end is exact. It is dropped on every change to a banner, and a cron event at the next start or end drops it and
 * the stored pages (PageCachePurge).
 *
 * Register ids: SSC-09, SSC-12, SSC-13, SSC-14. See specs/060-store-content and specs/066, "Merchandising by staff".
 */
final class Promotions
{
    public const TYPE    = 'mizzey_promo';
    public const START   = '_mizzey_promo_start';
    public const END     = '_mizzey_promo_end';
    public const TARGETS = '_mizzey_promo_targets';
    /** The kept list of a language's banners: this and the language's code. */
    public const CACHE   = 'mizzey_promos_';
    /** The cron event at the next start or end of a banner. */
    public const EDGE    = 'mizzey_promo_edge';
    public const PLACES  = ['all', 'home', 'shop'];
    /** The places a banner is targeted to by name: the field that picks them, and what they are. */
    public const KINDS   = ['mizzey_promo_pages' => 'page', 'mizzey_promo_categories' => 'product_cat'];
    private const NONCE  = 'mizzey_promo';
    /** A target naming a page or a category: `page` or `product_cat`, a separator, the id. */
    private const SEP    = ':';

    /** A banner whose own content holds the block does not draw itself again. */
    private static bool $drawing = false;

    public static function register(): void
    {
        add_action('init', [self::class, 'registerType']);
        add_action('add_meta_boxes_' . self::TYPE, [self::class, 'metaBox']);
        add_action('save_post_' . self::TYPE, [self::class, 'save'], 10, 1);
        add_action('rest_api_init', [self::class, 'routes']);
        add_filter('_wp_post_revision_fields', [self::class, 'historyFields'], 10, 2);
        foreach ([self::START, self::END, self::TARGETS] as $key) {
            add_filter('_wp_post_revision_field_' . $key, [self::class, 'historyValue'], 10, 3);
        }
        foreach (['save_post_' . self::TYPE, 'trashed_post', 'untrashed_post', 'deleted_post', 'transition_post_status'] as $hook) {
            add_action($hook, [self::class, 'changed'], 20, 3);
        }
        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [self::class, 'metaChanged'], 10, 3);
        }
        add_action('wpml_translation_update', [self::class, 'translationChanged']);
        add_action(self::EDGE, [self::class, 'edge']);
        add_action('enqueue_block_editor_assets', [self::class, 'editorAssets']);
    }

    public static function registerType(): void
    {
        register_post_type(self::TYPE, [
            'labels'       => [
                'name'          => __('Promotional banners', 'mizzey-site'),
                'singular_name' => __('Promotional banner', 'mizzey-site'),
                'add_new_item'  => __('Add promotional banner', 'mizzey-site'),
                'edit_item'     => __('Edit promotional banner', 'mizzey-site'),
            ],
            'public'       => false,
            'show_ui'      => true,
            'show_in_menu' => 'woocommerce',
            'show_in_rest' => true,
            'supports'     => ['title', 'editor', 'revisions'],
            'map_meta_cap' => true,
            'capability_type' => 'page',
        ]);
        foreach ([self::START => 'string', self::END => 'string', self::TARGETS => 'array'] as $key => $type) {
            register_post_meta(self::TYPE, $key, ['type' => $type, 'single' => true, 'show_in_rest' => false, 'revisions_enabled' => true]);
        }
        PromoStrip::registerBlock();
        register_block_type(__DIR__ . '/promo-banners', ['render_callback' => [self::class, 'render']]);
        wp_set_script_translations(generate_block_asset_handle('mizzey/promo-banners', 'editorScript'), 'mizzey-site', dirname(__DIR__, 2) . '/languages');
    }

    public static function zone(): \DateTimeZone
    {
        return new \DateTimeZone(DeliveryDates::ZONE);
    }

    /* ---- The banner's screen ------------------------------------------------------------------------------------- */

    public static function metaBox(): void
    {
        add_meta_box('mizzey_promo_schedule', __('Schedule and places', 'mizzey-site'), [self::class, 'box'], self::TYPE, 'side');
    }

    /** @param mixed $post */
    public static function box($post): void
    {
        if (! $post instanceof \WP_Post) {
            return;
        }
        $source = self::original((int) $post->ID, self::TYPE);
        if ($source !== (int) $post->ID) {
            printf(
                '<p>%s</p><p><a href="%s">%s</a></p>',
                esc_html__('The dates, the places and the order are set on the main-language banner and serve this one too.', 'mizzey-site'),
                esc_url((string) get_edit_post_link($source, 'raw')),
                esc_html__('Open the main-language banner', 'mizzey-site'),
            );

            return;
        }
        $start   = (string) get_post_meta($post->ID, self::START, true);
        $end     = (string) get_post_meta($post->ID, self::END, true);
        $targets = self::targets((int) $post->ID);
        wp_nonce_field(self::NONCE, 'mizzey_promo_nonce');
        printf('<p><strong>%s</strong> %s</p>', esc_html__('Now:', 'mizzey-site'), esc_html(PromotionList::stateName(self::state($post))));
        $local = static fn (string $at): string => $at === '' ? '' : (string) wp_date('Y-m-d\TH:i', (int) $at, self::zone());
        printf('<p><label>%s<br><input type="datetime-local" name="mizzey_promo_start" value="%s"></label></p>', esc_html__('Shown from', 'mizzey-site'), esc_attr($local($start)));
        printf('<p><label>%s<br><input type="datetime-local" name="mizzey_promo_end" value="%s"></label></p>', esc_html__('Shown until', 'mizzey-site'), esc_attr($local($end)));
        echo '<p>' . esc_html__('Cairo time. Leave either empty for no limit.', 'mizzey-site') . '</p>';
        echo '<fieldset><legend>' . esc_html__('Where it is shown', 'mizzey-site') . '</legend>';
        foreach (['all' => __('Every page', 'mizzey-site'), 'home' => __('The home page', 'mizzey-site'), 'shop' => __('The shop', 'mizzey-site')] as $key => $label) {
            printf('<label><input type="checkbox" name="mizzey_promo_targets[]" value="%s"%s> %s</label><br>', esc_attr($key), checked(in_array($key, $targets, true), true, false), esc_html($label)); // phpcs:ignore WordPress.Security.EscapeOutput
        }
        $labels = ['page' => __('Pages', 'mizzey-site'), 'product_cat' => __('Product categories', 'mizzey-site')];
        foreach (self::KINDS as $field => $kind) {
            $picked = [];
            foreach ($targets as $target) {
                if (str_starts_with($target, $kind . self::SEP)) {
                    $picked[] = (int) substr($target, strlen($kind . self::SEP));
                }
            }
            printf('<p><label for="%1$s">%2$s</label><br><select multiple class="wc-enhanced-select" style="width:100%%" id="%1$s" name="%1$s[]" data-placeholder="%3$s">', esc_attr($field), esc_html($labels[$kind]), esc_attr__('Choose by name', 'mizzey-site'));
            foreach (self::choices($kind) as $id => $name) {
                printf('<option value="%d"%s>%s</option>', (int) $id, selected(in_array($id, $picked, true), true, false), esc_html($name)); // phpcs:ignore WordPress.Security.EscapeOutput
            }
            echo '</select></p>';
        }
        echo '</fieldset>';
        $revisions = wp_revisions_enabled($post) ? wp_get_latest_revision_id_and_total_count($post) : null;
        if (is_array($revisions) && (int) $revisions['count'] > 1) {
            printf('<p><a href="%s">%s</a></p>', esc_url((string) get_edit_post_link((int) $revisions['latest_id'], 'raw')), esc_html__('History of the dates, places and words', 'mizzey-site'));
        }
    }

    /**
     * What a picker offers: every page, or every category with its parents' names, by its main-language id, named in
     * the language the admin works in.
     *
     * @return array<int,string>
     */
    private static function choices(string $kind): array
    {
        $current = apply_filters('wpml_current_language', null);
        $main    = apply_filters('wpml_default_language', null);
        do_action('wpml_switch_language', $main);
        $ids = $kind === 'page'
            ? array_map('intval', get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'private', 'future'], 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => false]))
            : array_map('intval', (array) get_terms(['taxonomy' => $kind, 'hide_empty' => false, 'fields' => 'ids']));
        do_action('wpml_switch_language', $current);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::placeName($kind, $id);
        }
        natcasesort($out);

        return $out;
    }

    /** A place's name in the current language. */
    public static function placeName(string $kind, int $id): string
    {
        $local = (int) apply_filters('wpml_object_id', $id, $kind, true);
        if ($kind === 'page') {
            return html_entity_decode(get_the_title($local), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $names = [];
        foreach (array_reverse([$local, ...get_ancestors($local, $kind, 'taxonomy')]) as $term) {
            $term = get_term((int) $term, $kind);
            if ($term instanceof \WP_Term) {
                $names[] = html_entity_decode($term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return implode(' > ', $names);
    }

    /** @return list<string> The places of a banner. */
    public static function targets(int $id): array
    {
        return array_values(array_filter((array) get_post_meta($id, self::TARGETS, true), static fn ($target): bool => is_string($target) && $target !== ''));
    }

    public static function save(int $postId): void
    {
        $nonce = isset($_POST['mizzey_promo_nonce']) ? sanitize_text_field(wp_unslash($_POST['mizzey_promo_nonce'])) : '';
        if ($nonce === '' || wp_verify_nonce($nonce, self::NONCE) === false || ! current_user_can('edit_post', $postId) || wp_is_post_revision($postId)) {
            return;
        }
        if (self::original($postId, self::TYPE) !== $postId) {
            return; // A translation's dates and places are its original's.
        }
        $utc = static function (string $field): string {
            $value = isset($_POST[$field]) ? sanitize_text_field(wp_unslash($_POST[$field])) : ''; // phpcs:ignore WordPress.Security.NonceVerification
            if ($value === '') {
                return '';
            }
            $date = date_create_immutable($value, self::zone());

            return $date === false ? '' : (string) $date->getTimestamp();
        };
        update_post_meta($postId, self::START, $utc('mizzey_promo_start'));
        update_post_meta($postId, self::END, $utc('mizzey_promo_end'));
        $targets = array_values(array_intersect(self::PLACES, array_map('sanitize_key', (array) wp_unslash($_POST['mizzey_promo_targets'] ?? [])))); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
        foreach (self::KINDS as $field => $kind) {
            foreach (wp_parse_id_list(wp_unslash($_POST[$field] ?? [])) as $id) { // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
                $exists = $kind === 'page' ? get_post_type($id) === 'page' : get_term($id, $kind) instanceof \WP_Term;
                if ($exists) {
                    $targets[] = $kind . self::SEP . self::original($id, $kind);
                }
            }
        }
        update_post_meta($postId, self::TARGETS, array_values(array_unique($targets)));
    }

    /**
     * The dates and places in the banner's history, beside its words (SSC-14).
     *
     * @param mixed $fields
     * @param mixed $post
     * @return mixed
     */
    public static function historyFields($fields, $post = [])
    {
        $post = (array) $post;
        $type = (string) ($post['post_type'] ?? '');
        $type = $type === 'revision' ? (string) get_post_type((int) ($post['post_parent'] ?? 0)) : $type;
        if (! is_array($fields) || $type !== self::TYPE) {
            return $fields;
        }

        return $fields + [self::START => __('Shown from', 'mizzey-site'), self::END => __('Shown until', 'mizzey-site'), self::TARGETS => __('Where it is shown', 'mizzey-site')];
    }

    /**
     * @param mixed $value
     * @param mixed $field
     * @param mixed $revision
     */
    public static function historyValue($value, $field = '', $revision = null): string
    {
        if ($field === self::TARGETS) {
            return implode("\n", PromotionList::placeNames(array_values(array_filter((array) $value, static fn ($target): bool => is_string($target) && $target !== ''))));
        }

        return is_scalar($value) ? PromotionList::moment((string) $value) : '';
    }

    /** The banners staff can choose in the block, by the language of the editor, only where an editor loads. */
    public static function editorAssets(): void
    {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen !== null && $screen->post_type === self::TYPE && function_exists('WC')) {
            wp_enqueue_script('wc-enhanced-select'); // The pickers of the schedule box.
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }

    /* ---- Reading --------------------------------------------------------------------------------------------------- */

    /**
     * The context of the page being viewed, as targets name it.
     *
     * @return list<string>
     */
    public static function currentContext(): array
    {
        $context = ['all'];
        if (is_front_page()) {
            $context[] = 'home';
        }
        if (function_exists('is_shop') && is_shop()) {
            $context[] = 'shop';
        }
        if (is_page()) {
            $context[] = 'page' . self::SEP . self::original((int) get_queried_object_id(), 'page');
        }
        if (function_exists('is_product_category') && is_product_category()) {
            $context[] = 'product_cat' . self::SEP . self::original((int) get_queried_object_id(), 'product_cat');
        }

        return $context;
    }

    /** Targets name the main-language page or category, so one banner's targets serve both languages. */
    public static function original(int $id, string $type): int
    {
        $default = (string) apply_filters('wpml_default_language', null);
        $orig    = $default !== '' ? (int) apply_filters('wpml_object_id', $id, $type, true, $default) : 0;

        return $orig > 0 ? $orig : $id;
    }

    /**
     * The contexts a place's name stands for: the place, and every page. A page or category may be named by its id in
     * either language.
     *
     * @return list<string>
     */
    private static function context(string $place): array
    {
        $context = ['all'];
        if (in_array($place, ['home', 'shop'], true)) {
            $context[] = $place;
        } elseif (preg_match('/^(' . implode('|', self::KINDS) . ')' . self::SEP . '(\d+)$/', $place, $m) === 1) {
            $context[] = $m[1] . self::SEP . self::original((int) $m[2], $m[1]);
        }

        return $context;
    }

    /**
     * The banners shown now in a place, in a language (the request's by default), in the staff's order: for the shop
     * front to draw.
     *
     * @param string $place `all`, `home`, `shop`, `page:<id>` or `product_cat:<id>`; those for every page are included.
     * @return list<array{id:int,title:string,content:string,start:int|null,end:int|null}> The content is the stored
     *         blocks, not rendered.
     */
    public static function live(string $place, ?string $language = null, ?int $now = null): array
    {
        $out = [];
        foreach (self::entries(self::context($place), $language, $now) as $entry) {
            $post = get_post($entry['id']);
            if ($post instanceof \WP_Post) {
                $out[] = ['id' => $entry['id'], 'title' => html_entity_decode(get_the_title($post), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'content' => (string) $post->post_content, 'start' => $entry['start'], 'end' => $entry['end']];
            }
        }

        return $out;
    }

    /**
     * The banners shown now for a context, in the request's language, in the staff's order.
     *
     * @param list<string> $context
     * @return list<\WP_Post>
     */
    public static function active(array $context, ?int $now = null): array
    {
        return array_values(array_filter(array_map(static fn (array $entry) => get_post($entry['id']), self::entries($context, null, $now)), static fn ($post): bool => $post instanceof \WP_Post));
    }

    /**
     * @param list<string> $context
     * @return list<array{id:int,source:int,start:int|null,end:int|null,targets:list<string>}>
     */
    private static function entries(array $context, ?string $language, ?int $now): array
    {
        $now ??= time();

        return array_values(array_filter(self::all($language), static fn (array $entry): bool => self::within($entry['start'], $entry['end'], $now) && array_intersect($entry['targets'], $context) !== []));
    }

    /** Whether a moment is inside a banner's dates: from its start, until its end. */
    private static function within(?int $start, ?int $end, int $now): bool
    {
        return ($start === null || $start <= $now) && ($end === null || $end > $now);
    }

    /** @return array{0:int|null,1:int|null} A banner's start and end. */
    private static function dates(int $source): array
    {
        $read = static function (string $key) use ($source): ?int {
            $at = (string) get_post_meta($source, $key, true);

            return $at === '' ? null : (int) $at;
        };

        return [$read(self::START), $read(self::END)];
    }

    /**
     * Every published banner of a language, in the staff's order, kept until a banner changes.
     *
     * @return list<array{id:int,source:int,start:int|null,end:int|null,targets:list<string>}>
     */
    private static function all(?string $language): array
    {
        $current  = (string) apply_filters('wpml_current_language', null);
        $language = $language ?? $current;
        $kept     = get_transient(self::CACHE . $language);
        if (is_array($kept)) {
            return $kept;
        }
        if ($language !== $current) {
            do_action('wpml_switch_language', $language);
        }
        // The language is named: WPML would else take it from a `post_id` in the address, and the answer is kept.
        $posts = get_posts(['lang' => $language, 'post_type' => self::TYPE, 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => ['menu_order' => 'ASC', 'date' => 'DESC', 'ID' => 'DESC'], 'suppress_filters' => false]);
        if ($language !== $current) {
            do_action('wpml_switch_language', $current);
        }
        $all = [];
        foreach ($posts as $post) {
            $source        = self::original((int) $post->ID, self::TYPE);
            [$start, $end] = self::dates($source);
            $all[]         = ['id' => (int) $post->ID, 'source' => $source, 'start' => $start, 'end' => $end, 'targets' => self::targets($source)];
        }
        set_transient(self::CACHE . $language, $all, DAY_IN_SECONDS);

        return $all;
    }

    /** A banner's state for staff: `scheduled`, `live`, `ended`, or `off` (not published, or with no place chosen). */
    public static function state(\WP_Post $post, ?int $now = null): string
    {
        $now ??= time();
        $source = self::original((int) $post->ID, self::TYPE);
        if (! in_array($post->post_status, ['publish', 'future'], true) || self::targets($source) === []) {
            return 'off';
        }
        [$start, $end] = self::dates($source);

        return match (true) {
            $end !== null && $end <= $now                                             => 'ended',
            $post->post_status === 'future' || ($start !== null && $start > $now)     => 'scheduled',
            default                                                                   => 'live',
        };
    }

    /**
     * Moves a banner one step before or after the next one in the staff's order, in both languages. False when it may
     * not be moved, or cannot.
     */
    public static function move(int $id, string $direction): bool
    {
        global $wpdb;
        $id = self::original($id, self::TYPE);
        if (get_post_type($id) !== self::TYPE || ! current_user_can('edit_post', $id)) {
            return false;
        }
        $current = apply_filters('wpml_current_language', null);
        do_action('wpml_switch_language', apply_filters('wpml_default_language', null));
        $order = array_map('intval', get_posts(['post_type' => self::TYPE, 'post_status' => ['publish', 'future', 'draft', 'pending', 'private'], 'numberposts' => -1, 'fields' => 'ids', 'orderby' => ['menu_order' => 'ASC', 'date' => 'DESC', 'ID' => 'DESC'], 'suppress_filters' => false]));
        do_action('wpml_switch_language', $current);
        $from = array_search($id, $order, true);
        $to   = $from === false ? -1 : $from + ($direction === 'up' ? -1 : 1);
        if ($from === false || ! isset($order[$to])) {
            return false;
        }
        [$order[$from], $order[$to]] = [$order[$to], $order[$from]];
        foreach ($order as $i => $banner) {
            $translations = (array) apply_filters('wpml_get_element_translations', null, apply_filters('wpml_element_trid', null, $banner, 'post_' . self::TYPE), 'post_' . self::TYPE);
            foreach (array_unique([$banner, ...array_map(static fn ($t): int => (int) ($t->element_id ?? 0), $translations)]) as $record) {
                // Only the order, as WooCommerce writes its products': no revision, no save of the words.
                $wpdb->update($wpdb->posts, ['menu_order' => $i + 1], ['ID' => (int) $record]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                clean_post_cache((int) $record);
            }
        }
        self::forget();

        return true;
    }

    /* ---- What is kept, and when it is dropped ---------------------------------------------------------------------- */

    /** Drops the kept lists and the stored pages, and puts the next start or end on the clock. */
    public static function forget(): void
    {
        $languages = array_keys((array) apply_filters('wpml_active_languages', [], 'skip_missing=0'));
        foreach (array_unique([...$languages, (string) apply_filters('wpml_current_language', null), '']) as $language) {
            delete_transient(self::CACHE . $language);
        }
        PageCachePurge::purge();
        if (! has_action('shutdown', [self::class, 'schedule'])) {
            add_action('shutdown', [self::class, 'schedule']);
        }
    }

    /** One cron event, at the next moment a published banner starts or ends. */
    public static function schedule(): void
    {
        $next = 0;
        foreach (self::all((string) apply_filters('wpml_default_language', null)) as $entry) {
            foreach ([$entry['start'], $entry['end']] as $at) {
                if ($at !== null && $at > time() && ($next === 0 || $at < $next)) {
                    $next = $at;
                }
            }
        }
        if ((int) wp_next_scheduled(self::EDGE) !== $next) {
            wp_clear_scheduled_hook(self::EDGE);
            if ($next > 0) {
                wp_schedule_single_event($next, self::EDGE);
            }
        }
    }

    /** A banner starts or ends now. */
    public static function edge(): void
    {
        self::forget();
        self::schedule();
    }

    /** A banner saved, published, taken down, binned, put back or deleted. @param mixed ...$args */
    public static function changed(...$args): void
    {
        $post = $args[2] ?? null; // transition_post_status: the new status, the old one, the post.
        $id   = $post instanceof \WP_Post ? $post->ID : (is_numeric($args[0] ?? null) ? (int) $args[0] : 0);
        $type = ($args[1] ?? null) instanceof \WP_Post ? $args[1]->post_type : get_post_type($id);
        if ($type === self::TYPE) {
            self::forget();
        }
    }

    /**
     * @param mixed $metaId
     * @param mixed $postId
     * @param mixed $key
     */
    public static function metaChanged($metaId, $postId, $key): void
    {
        if (in_array($key, [self::START, self::END, self::TARGETS], true)) {
            self::forget();
        }
    }

    /** @param mixed $change */
    public static function translationChanged($change): void
    {
        if (is_array($change) && ($change['element_type'] ?? '') === 'post_' . self::TYPE) {
            self::forget();
        }
    }

    /* ---- The block and the route ------------------------------------------------------------------------------------ */

    /** @param mixed $attributes */
    public static function render($attributes = []): string
    {
        if (self::$drawing) {
            return '';
        }
        $chosen = is_array($attributes) ? (int) ($attributes['banner'] ?? 0) : 0;
        if ($chosen > 0) {
            // One banner placed by hand: whatever its places, within its dates.
            $source  = self::original($chosen, self::TYPE);
            $entries = array_values(array_filter(self::all(null), static fn (array $entry): bool => $entry['source'] === $source && self::within($entry['start'], $entry['end'], time())));

            return PromoPlaces::wrap(self::draw($entries, false));
        }

        return PromoPlaces::wrap(self::first(self::currentContext(), false));
    }

    /**
     * The first banner shown now for a context, in the staff's order, drawn, or ''.
     *
     * @param list<string> $context
     * @param bool         $top     Above the fold.
     * @param list<int>    $except  Banners (their main-language ids) the page shows elsewhere.
     */
    public static function first(array $context, bool $top, array $except = []): string
    {
        return self::draw(array_values(array_filter(self::entries($context, null, null), static fn (array $entry): bool => ! in_array($entry['source'], $except, true))), $top);
    }

    /** The first of these that says something. @param list<array{id:int}> $entries */
    private static function draw(array $entries, bool $top): string
    {
        if (self::$drawing) {
            return '';
        }
        self::$drawing = true;
        $html          = '';
        foreach ($entries as $entry) {
            $post = get_post($entry['id']);
            $html = $post instanceof \WP_Post ? PromoStrip::banner($post, $top) : '';
            if ($html !== '') {
                break;
            }
        }
        self::$drawing = false;

        return $html;
    }

    public static function routes(): void
    {
        register_rest_route('mizzey/v1', '/promos', [
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'args'                => ['context' => ['type' => 'string', 'default' => 'all']],
            'callback'            => static function (\WP_REST_Request $request): \WP_REST_Response {
                $context = self::context(sanitize_text_field((string) $request->get_param('context')));
                $out     = array_map(static fn (\WP_Post $post): array => ['id' => (int) $post->ID, 'title' => get_the_title($post), 'content' => do_blocks((string) $post->post_content)], self::active($context));

                return new \WP_REST_Response(['promos' => $out]);
            },
        ]);
    }
}
