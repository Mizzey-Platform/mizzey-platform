<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The site logo, set from the header's settings in the Site Editor (NAV-01, G11's global brand controls).
 *
 * It is WordPress's own site logo (the `custom_logo` every place reads), one value for both languages; this keeps none
 * of its own. WordPress lets only `manage_options` write it through its settings route, so a store manager who may edit
 * the header could not: `GET` and `PUT mizzey/v1/site-logo/site` read and set that one value for `edit_theme_options`.
 *
 * The page a shopper reads when PHP fails has no database to read it from: `copy()` keeps a copy of the picture in a
 * folder of its own under uploads (ErrorPage::LOGO_FILE), made again when the logo is saved, whoever saves it, once
 * after an update, and by `wp mizzey error-page logo`.
 *
 * Register ids: NAV-01. See specs/066-stage-2-shop-front, slice 2.
 */
final class SiteLogo
{
    /** Which logo the error page's copy is of. A new VERSION makes it again once after an update. */
    private const COPIED  = 'mizzey_error_page_logo';
    private const VERSION = '1';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
        foreach (['add_option_site_logo', 'update_option_site_logo', 'delete_option_site_logo', 'update_option_theme_mods_' . get_option('stylesheet')] as $hook) {
            add_action($hook, [self::class, 'saved']);
        }
        add_action('admin_init', [self::class, 'updated']);
    }

    /** The copy is made when the request ends: the logo is two records, and both are written by then. */
    public static function saved(): void
    {
        has_action('shutdown', [self::class, 'copy']) || add_action('shutdown', [self::class, 'copy']);
    }

    /** After an update, or when the copy is of another picture: made once, from the administration. */
    public static function updated(): void
    {
        if (! wp_doing_ajax() && (string) get_option(self::COPIED, '') !== self::VERSION . ':' . self::current()) {
            self::copy();
        }
    }

    /** The logo as it is kept now: WPML answers an option's first value for the rest of the request. */
    private static function current(): int
    {
        global $wpdb;
        $read = static fn (string $name): string => (string) $wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $mods = maybe_unserialize($read('theme_mods_' . get_option('stylesheet')));

        return (int) $read('site_logo') ?: (int) (is_array($mods) ? $mods['custom_logo'] ?? 0 : 0);
    }

    /** Puts the store's logo where the error page reads it; takes the copy away when the store has none. */
    public static function copy(): bool
    {
        require_once __DIR__ . '/ErrorPage.php';
        $logo   = self::current();
        $place  = WP_CONTENT_DIR . ErrorPage::LOGO_FILE;
        $file   = $logo > 0 ? (string) get_attached_file($logo) : '';
        // A smaller file of the same shape when there is one: it is printed inside the page.
        $medium = $file !== '' ? image_get_intermediate_size($logo, 'medium') : false;
        $small  = is_array($medium) ? dirname($file) . '/' . $medium['file'] : '';
        $file   = $small !== '' && is_file($small) ? $small : $file;
        $kind   = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $data   = isset(ErrorPage::LOGO_KINDS[$kind]) && is_readable($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
        update_option(self::COPIED, self::VERSION . ':' . $logo, true);
        $kept = $data !== '' && wp_mkdir_p(dirname($place))
            && copy(dirname(__DIR__, 2) . '/assets/review-photos.htaccess', dirname($place) . '/.htaccess')
            && file_put_contents($place . '.' . $kind, $data, LOCK_EX) !== false; // phpcs:ignore WordPress.WP.AlternativeFunctions
        foreach (array_keys(ErrorPage::LOGO_KINDS) as $other) {
            if ((! $kept || $other !== $kind) && is_file($place . '.' . $other)) {
                wp_delete_file($place . '.' . $other);
            }
        }

        return $kept;
    }

    public static function routes(): void
    {
        $may = static fn (): bool => current_user_can('edit_theme_options');
        register_rest_route('mizzey/v1', '/site-logo/site', [
            ['methods' => 'GET', 'permission_callback' => $may, 'callback' => static fn (): \WP_REST_Response => self::answer()],
            [
                'methods'             => \WP_REST_Server::EDITABLE,
                'permission_callback' => $may,
                'args'                => ['logo' => ['type' => 'integer', 'required' => true, 'minimum' => 0]],
                'callback'            => [self::class, 'set'],
            ],
        ]);
    }

    /** @param int|null $logo What was just set: WPML keeps the option's first answer for the rest of the request. */
    private static function answer(?int $logo = null): \WP_REST_Response
    {
        return new \WP_REST_Response(['id' => 'site', 'logo' => $logo ?? ((int) get_theme_mod('custom_logo') ?: (int) get_option('site_logo'))]);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public static function set(\WP_REST_Request $request)
    {
        $id = (int) $request->get_param('logo');
        if ($id > 0 && ! wp_attachment_is_image($id)) {
            return new \WP_Error('mizzey_not_a_picture', __('The logo is a picture from the media library.', 'mizzey-site'), ['status' => 400]);
        }
        if ($id > 0) {
            update_option('site_logo', $id);
            set_theme_mod('custom_logo', $id);
        } else {
            delete_option('site_logo');
            remove_theme_mod('custom_logo');
        }

        return self::answer($id);
    }
}
