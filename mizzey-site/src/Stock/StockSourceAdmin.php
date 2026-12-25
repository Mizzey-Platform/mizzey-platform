<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock;

defined('ABSPATH') || exit;

/**
 * The stock source switch in the administration (D-28).
 *
 * - WooCommerce > Settings > Products > Inventory: the store default (ERP or the store's own stock) and the master
 *   switch, "ERP off". WooCommerce's settings screen checks `manage_woocommerce` and its nonce; each change is logged.
 * - The product and variation editors: the item's choice (follow the default, ERP, own stock), and, for an item on its
 *   own stock, its figure, set with a reason, and its last changes. Saved after WooCommerce's own save, which has checked
 *   the editor's nonce; the user must be able to edit the product. The choice and the figure belong to the stock
 *   identity record, so editing either language changes the one item.
 * - There too, for an item on its own stock: its own low stock amount (specs/093 FR-025), kept as WooCommerce's.
 *
 * WooCommerce's own stock fields stay locked on every item (specs/026): the figure of an item on its own stock is
 * changed here, through the store's stock source, which records it (ADM-73).
 *
 * See specs/049-stock-source-switch, FR-003 and FR-004.
 */
final class StockSourceAdmin
{
    public const FIELD_SOURCE = 'mizzey_stock_source';
    public const FIELD_FIGURE = 'mizzey_own_stock';
    public const FIELD_REASON = 'mizzey_own_stock_reason';
    public const FIELD_LOW    = 'mizzey_low_stock_alert';

    /** @var array<int, string> The low stock amount being saved from the panel, by product. */
    private static array $saving = [];

    public static function register(): void
    {
        add_filter('woocommerce_get_settings_products', [self::class, 'settings'], 20, 2);
        add_action('update_option_' . StockMode::DEFAULT_OPTION, [self::class, 'settingChanged'], 10, 3);
        add_action('update_option_' . StockMode::ERP_OFF_OPTION, [self::class, 'settingChanged'], 10, 3);
        add_action('add_option_' . StockMode::DEFAULT_OPTION, [self::class, 'settingAdded'], 10, 2);
        add_action('add_option_' . StockMode::ERP_OFF_OPTION, [self::class, 'settingAdded'], 10, 2);
        add_action('woocommerce_product_options_stock_status', [self::class, 'productPanel'], 20);
        // After the variation's fields, outside WooCommerce's stock fields, which the stock lock hides (specs/026).
        add_action('woocommerce_product_after_variable_attributes', [self::class, 'variationPanel'], 20, 3);
        add_action('woocommerce_process_product_meta', [self::class, 'saveProduct'], 30, 1);
        add_action('woocommerce_save_product_variation', [self::class, 'saveVariation'], 30, 2);
        // Before StockWriteGuard puts the stock fields back, and before TranslationSync notes what changed.
        add_action('woocommerce_before_product_object_save', [self::class, 'keepLowAmount'], 0, 1);
    }

    /**
     * @param mixed $settings
     * @param mixed $section
     * @return mixed
     */
    public static function settings($settings, $section)
    {
        if (! is_array($settings) || $section !== 'inventory') {
            return $settings;
        }
        $settings[] = ['type' => 'title', 'id' => 'mizzey_stock_source', 'title' => __('Stock source', 'mizzey-site'), 'desc' => __('Where each product reads its stock from. A product can also choose for itself, on its Inventory tab.', 'mizzey-site')];
        $settings[] = [
            'type'    => 'select',
            'id'      => StockMode::DEFAULT_OPTION,
            'title'   => __('Store default', 'mizzey-site'),
            'default' => StockMode::ERP,
            'options' => [StockMode::ERP => __('The ERP', 'mizzey-site'), StockMode::STORE => __('The store\'s own stock', 'mizzey-site')],
        ];
        $settings[] = [
            'type'    => 'checkbox',
            'id'      => StockMode::ERP_OFF_OPTION,
            'title'   => __('ERP off', 'mizzey-site'),
            'desc'    => __('Every product reads the store\'s own stock, whatever it is set to. Turn off to return each product to its own setting.', 'mizzey-site'),
            'default' => 'no',
        ];
        $settings[] = ['type' => 'sectionend', 'id' => 'mizzey_stock_source'];

        return $settings;
    }

    /**
     * @param mixed $old
     * @param mixed $value
     * @param mixed $option
     */
    public static function settingChanged($old, $value, $option): void
    {
        if ((string) $old !== (string) $value) {
            self::log(sprintf('setting %s changed from "%s" to "%s"', (string) $option, (string) $old, (string) $value));
            update_option(StockMode::SWITCHED_OPTION, time(), true);
            StockWriteGuard::forgetFigures();
        }
    }

    /**
     * @param mixed $option
     * @param mixed $value
     */
    public static function settingAdded($option, $value): void
    {
        self::log(sprintf('setting %s set to "%s"', (string) $option, (string) $value));
        // Saved for the first time as it already was, the setting changes nothing.
        if (! in_array((string) $value, [StockMode::ERP, 'no'], true)) {
            update_option(StockMode::SWITCHED_OPTION, time(), true);
        }
        StockWriteGuard::forgetFigures();
    }

    public static function productPanel(): void
    {
        global $product_object;
        if ($product_object instanceof \WC_Product && $product_object->get_id() > 0) {
            self::panel((int) $product_object->get_id(), self::FIELD_SOURCE, self::FIELD_FIGURE, self::FIELD_REASON, self::FIELD_LOW, 'form-field');
        }
    }

    /**
     * @param mixed $loop
     * @param mixed $data
     * @param mixed $variation
     */
    public static function variationPanel($loop, $data, $variation): void
    {
        if ($variation instanceof \WP_Post) {
            $i = (int) $loop;
            self::panel((int) $variation->ID, self::FIELD_SOURCE . "[{$i}]", self::FIELD_FIGURE . "[{$i}]", self::FIELD_REASON . "[{$i}]", self::FIELD_LOW . "[{$i}]", 'form-row form-row-full');
        }
    }

    private static function panel(int $productId, string $sourceName, string $figureName, string $reasonName, string $lowName, string $class): void
    {
        $item = StockIdentity::resolve($productId);
        if ($item === null) {
            return;
        }
        if (StockMode::holder($item)->id !== $item->id) {
            printf('<div class="mizzey-stock-switch"><p class="%s"><em>%s</em></p></div>', esc_attr($class), esc_html__('This variation\'s stock is kept on its product: its stock source and figure are set there.', 'mizzey-site'));

            return;
        }
        $choice  = StockMode::choice($item->id);
        $options = [
            ''               => sprintf(
                /* translators: %s: the store default, "the ERP" or "the store's own stock". */
                __('Store default (%s)', 'mizzey-site'),
                StockMode::storeDefault() === StockMode::STORE ? __('the store\'s own stock', 'mizzey-site') : __('the ERP', 'mizzey-site')
            ),
            StockMode::ERP   => __('The ERP', 'mizzey-site'),
            StockMode::STORE => __('The store\'s own stock', 'mizzey-site'),
        ];
        echo '<div class="mizzey-stock-switch">';
        printf('<p class="%s"><label>%s</label><select name="%s">', esc_attr($class), esc_html__('Stock source', 'mizzey-site'), esc_attr($sourceName));
        foreach ($options as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($choice, $value, false), esc_html($label));
        }
        echo '</select></p>';
        if (StockMode::erpOff()) {
            printf('<p class="%s"><em>%s</em></p>', esc_attr($class), esc_html__('The ERP is switched off: this product reads the store\'s own stock.', 'mizzey-site'));
        }
        if (StockMode::sourceFor($item) === StockMode::STORE) {
            $level = (new StoreStockSource())->level($item);
            printf(
                '<p class="%1$s"><label for="%5$s">%2$s</label><input type="text" inputmode="numeric" id="%5$s" name="%3$s" value="" placeholder="%4$s"></p>',
                esc_attr($class),
                esc_html__('Set own stock to', 'mizzey-site'),
                esc_attr($figureName),
                esc_attr((string) $level),
                esc_attr('mizzey_own_stock_' . $item->id)
            );
            printf(
                '<p class="%1$s"><label for="%5$s">%2$s</label><input type="text" maxlength="%3$d" id="%5$s" name="%4$s" value=""></p>',
                esc_attr($class),
                esc_html__('Reason for the change', 'mizzey-site'),
                StoreStockSource::REASON_MAX,
                esc_attr($reasonName),
                esc_attr('mizzey_own_stock_reason_' . $item->id)
            );
            self::lowField($item->id, $lowName, $class);
            self::history($item->id, $class);
        }
        echo '</div>';
    }

    private static function lowField(int $itemId, string $name, string $class): void
    {
        $product = wc_get_product($itemId);
        if (! $product instanceof \WC_Product) {
            return;
        }
        // What blank would give is asked of a copy: the product itself may be shared by the rest of the request.
        $blank = clone $product;
        $blank->set_low_stock_amount('');
        $field = 'mizzey_low_stock_alert_' . $itemId;
        // Text and not a number field: the browser would refuse a wrong one without a word when its tab is closed, and
        // the save would do nothing. saveLowAmount() refuses it with a message.
        printf(
            '<p class="%s"><label for="%s">%s</label><input type="text" inputmode="numeric" id="%s" name="%s" value="%s"><span class="description">%s</span></p>',
            esc_attr($class),
            esc_attr($field),
            esc_html__('Low stock alert at', 'mizzey-site'),
            esc_attr($field),
            esc_attr($name),
            esc_attr((string) $product->get_low_stock_amount()),
            esc_html(sprintf(
                $product instanceof \WC_Product_Variation
                    /* translators: %d: the number used when the field is blank. */
                    ? __('The team gets an email when an order brings the stock down to this number, and from then on shoppers read "Only a few left". Leave it blank to use the product\'s number, or the store\'s, now %d.', 'mizzey-site')
                    /* translators: %d: the number used when the field is blank. */
                    : __('The team gets an email when an order brings the stock down to this number, and from then on shoppers read "Only a few left". Leave it blank to use the store\'s number, now %d.', 'mizzey-site'),
                (int) wc_get_low_stock_amount($blank)
            ))
        );
    }

    private static function history(int $itemId, string $class): void
    {
        $rows = StoreStockSource::history($itemId, 5);
        if ($rows === []) {
            return;
        }
        printf('<div class="%s"><strong>%s</strong><ul>', esc_attr($class), esc_html__('Last stock changes', 'mizzey-site'));
        foreach ($rows as $row) {
            $user = (int) $row->user_id > 0 ? get_userdata((int) $row->user_id) : false;
            printf(
                '<li>%s</li>',
                esc_html(sprintf(
                    /* translators: 1: date and time, 2: the change, 3: the figure after it, 4: where it came from, 5: who, 6: the reason. */
                    __('%1$s: %2$+d to %3$d (%4$s, %5$s) %6$s', 'mizzey-site'),
                    get_date_from_gmt((string) $row->created_at, get_option('date_format') . ' ' . get_option('time_format')),
                    (int) $row->delta,
                    (int) $row->level_after,
                    (string) $row->origin,
                    $user ? $user->user_login : __('the store', 'mizzey-site'),
                    (string) $row->reason
                ))
            );
        }
        echo '</ul></div>';
    }

    /**
     * After WooCommerce has saved the product and checked the editor's nonce.
     *
     * @param mixed $postId
     */
    public static function saveProduct($postId): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified woocommerce_meta_nonce.
        $source = isset($_POST[self::FIELD_SOURCE]) && ! is_array($_POST[self::FIELD_SOURCE]) ? sanitize_key(wp_unslash($_POST[self::FIELD_SOURCE])) : null;
        $figure = isset($_POST[self::FIELD_FIGURE]) && ! is_array($_POST[self::FIELD_FIGURE]) ? trim((string) wp_unslash($_POST[self::FIELD_FIGURE])) : '';
        $reason = isset($_POST[self::FIELD_REASON]) && ! is_array($_POST[self::FIELD_REASON]) ? sanitize_text_field(wp_unslash($_POST[self::FIELD_REASON])) : '';
        $low    = isset($_POST[self::FIELD_LOW]) && ! is_array($_POST[self::FIELD_LOW]) ? trim((string) wp_unslash($_POST[self::FIELD_LOW])) : null;
        // phpcs:enable
        self::save((int) $postId, $source, $figure, $reason, $low);
    }

    /**
     * @param mixed $variationId
     * @param mixed $loop
     */
    public static function saveVariation($variationId, $loop): void
    {
        $i = (int) $loop;
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified save-variations.
        $source = isset($_POST[self::FIELD_SOURCE][$i]) && ! is_array($_POST[self::FIELD_SOURCE][$i]) ? sanitize_key(wp_unslash($_POST[self::FIELD_SOURCE][$i])) : null;
        $figure = isset($_POST[self::FIELD_FIGURE][$i]) && ! is_array($_POST[self::FIELD_FIGURE][$i]) ? trim((string) wp_unslash($_POST[self::FIELD_FIGURE][$i])) : '';
        $reason = isset($_POST[self::FIELD_REASON][$i]) && ! is_array($_POST[self::FIELD_REASON][$i]) ? sanitize_text_field(wp_unslash($_POST[self::FIELD_REASON][$i])) : '';
        $low    = isset($_POST[self::FIELD_LOW][$i]) && ! is_array($_POST[self::FIELD_LOW][$i]) ? trim((string) wp_unslash($_POST[self::FIELD_LOW][$i])) : null;
        // phpcs:enable
        self::save((int) $variationId, $source, $figure, $reason, $low);
    }

    /**
     * Applies an editor's choice, figure and low stock amount for one item (null: not sent). Returns the errors shown
     * to staff, or '' when nothing failed.
     */
    public static function save(int $productId, ?string $source, string $figure, string $reason, ?string $low = null): string
    {
        if ($productId <= 0 || ! current_user_can('edit_product', $productId)) {
            return '';
        }
        $item = StockIdentity::resolve($productId);
        if ($item === null || StockMode::holder($item)->id !== $item->id) {
            // A variation whose stock its product keeps is set on the product.
            return '';
        }
        $errors = array_filter([self::saveStock($item, $source, $figure, $reason), $low === null ? '' : self::saveLowAmount($item, $low)]);
        if (class_exists(\WC_Admin_Meta_Boxes::class)) {
            array_map([\WC_Admin_Meta_Boxes::class, 'add_error'], $errors);
        }

        return implode(' ', $errors);
    }

    private static function saveStock(StockItem $item, ?string $source, string $figure, string $reason): string
    {
        $error = '';
        if ($source !== null && in_array($source, ['', StockMode::ERP, StockMode::STORE], true)) {
            try {
                // Decided and done under the lock every stock change of the item takes, on the choice as stored, so two
                // switches at once, or a sale between the starting figure and the switch, cannot interleave.
                $error = StoreStockSource::exclusive($item, static fn (): string => self::switchSource($item, $source));
            } catch (StockSourceUnavailable $e) {
                /* translators: %s: why the stock source refused the change. */
                $error = sprintf(__('The stock source was not changed: %s.', 'mizzey-site'), $e->getMessage());
            }
        }
        if ($figure === '') {
            return $error;
        }
        if (StockMode::sourceFor($item) !== StockMode::STORE) {
            $error = __('Stock was not changed: this product reads the ERP\'s stock.', 'mizzey-site');
        } elseif (! preg_match('/^\d{1,6}$/', $figure)) {
            $error = __('Stock was not changed: give a whole number from 0 to 999999.', 'mizzey-site');
        } elseif ($reason === '') {
            $error = __('Stock was not changed: give a reason for the change.', 'mizzey-site');
        } else {
            try {
                (new StoreStockSource())->set($item, (int) $figure, 'staff-' . get_current_user_id() . '-' . wp_generate_uuid4(), StoreStockSource::STAFF, $reason, get_current_user_id());
                $error = ''; // The figure given replaces a starting figure that could not be set.
            } catch (StockSourceRefused | StockSourceUnavailable $e) {
                /* translators: %s: why the stock source refused the change. */
                $error = sprintf(__('Stock was not changed: %s.', 'mizzey-site'), $e->getMessage());
            }
        }

        return $error;
    }

    private static function saveLowAmount(StockItem $item, string $low): string
    {
        if (StockMode::sourceFor($item) !== StockMode::STORE) {
            // Switched to the ERP in this save, or in another window: the field is not for it.
            return '';
        }
        if ($low !== '' && ! preg_match('/^\d{1,6}$/', $low)) {
            return __('The low stock alert was not changed: give a whole number of 0 or more, or leave it blank.', 'mizzey-site');
        }
        $low     = $low === '' ? '' : (string) (int) $low;
        $product = wc_get_product($item->id);
        if (! $product instanceof \WC_Product || (string) $product->get_low_stock_amount() === $low) {
            return '';
        }
        self::$saving[$item->id] = $low;
        try {
            $product->set_low_stock_amount($low);
            $product->save();
        } finally {
            unset(self::$saving[$item->id]);
        }

        return '';
    }

    /**
     * WooCommerce blanks the low stock amount of a product it does not count, and of every product saved in the
     * editor, where its own stock fields are locked and so not sent. The amount stored, or the one given in the panel,
     * is put back before the save.
     *
     * @param mixed $product
     */
    public static function keepLowAmount($product): void
    {
        if ($product instanceof \WC_Product && $product->get_id() > 0 && $product->get_manage_stock() !== true) {
            $id = $product->get_id();
            $product->set_low_stock_amount(self::$saving[$id] ?? (string) get_post_meta($id, '_low_stock_amount', true));
        }
    }

    /**
     * Switches an item's source, under its stock lock. Switched from the ERP to its own stock, its starting figure is
     * set first, while it still reads the ERP, so no sale reaches the store's figure before it is there; if it cannot
     * be set, the item stays on the ERP. Returns the error shown to staff, or ''.
     */
    private static function switchSource(StockItem $item, string $source): string
    {
        wp_cache_delete($item->id, 'post_meta');
        $was = StockMode::choice($item->id);
        if ($source === $was) {
            return '';
        }
        $will = StockMode::erpOff() ? StockMode::STORE : ($source !== '' ? $source : StockMode::storeDefault());
        if (StockMode::sourceFor($item) === StockMode::ERP && $will === StockMode::STORE) {
            $error = self::seed($item, StockWriteGuard::figure($item->id));
            if ($error !== '') {
                return $error;
            }
        }
        StockMode::choose($item, $source);
        self::log(sprintf('%s source changed from "%s" to "%s" by user %d', $item->label(), $was === '' ? 'default' : $was, $source === '' ? 'default' : $source, get_current_user_id()));

        return '';
    }

    /**
     * An item switched from the ERP to its own stock starts from the figure the store last showed for it, recorded as
     * a change; when that figure is not known it starts from nothing, and is not sellable until staff or the feed give
     * one. Returns the error shown to staff, or ''.
     */
    private static function seed(StockItem $item, ?int $figure): string
    {
        $reason = $figure === null
            ? 'switched to own stock with no known figure'
            : 'switched to own stock';
        try {
            (new StoreStockSource())->set($item, max(0, (int) $figure), 'switch-' . get_current_user_id() . '-' . wp_generate_uuid4(), StoreStockSource::STAFF, $reason, get_current_user_id());
        } catch (StockSourceRefused | StockSourceUnavailable $e) {
            /* translators: %s: why the stock source refused the change. */
            return sprintf(__('The product still reads the ERP: its starting own stock figure could not be set (%s).', 'mizzey-site'), $e->getMessage());
        }

        return '';
    }

    private static function log(string $line): void
    {
        if (function_exists('wc_get_logger')) {
            wc_get_logger()->notice('stock source: ' . $line, ['source' => StockGateway::LOG_SOURCE]);
        }
    }
}
