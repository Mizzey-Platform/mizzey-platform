<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The console warning: a large "Stop!" in the store's colours and one sentence in the browser's developer console,
 * so a shopper who is talked into pasting code there is told it is a scam. It has no setting (DT-5); the site credit,
 * while it is live, is one more plain line after the sentence.
 *
 * The script is a small script module, `mizzey-site/console` (assets/console-warning.js), that the theme's every-page
 * module (ui.js) imports once the page has loaded, so it costs the first paint nothing and is in no page's byte
 * budget (D-21). Its words, in the page's language only, are the module's data: WordPress prints them as a JSON data
 * tag for a module the page can load, escaped so no value can end the tag.
 *
 * Nothing is registered in wp-admin, and both callbacks refuse an admin request. WordPress's sign-in screen loads
 * neither ui.js nor anything that names the module, so neither the module nor its data reaches it.
 *
 * See specs/085-console-warning-and-credit.
 */
final class ConsoleNotice
{
    public const MODULE = 'mizzey-site/console';

    private const FILE = 'assets/console-warning.js';

    public static function register(): void
    {
        // On init before the theme's priority 10, so the theme names it as a dependency of ui.js only when it is here.
        add_action('init', [self::class, 'module'], 9);
        add_filter('script_module_data_' . self::MODULE, [self::class, 'data']);
    }

    /** Registered on the front end, never enqueued: the theme names it as a dynamic import of ui.js. */
    public static function module(): void
    {
        if (is_admin() || ! function_exists('wp_register_script_module')) {
            return;
        }
        $file = dirname(__DIR__, 2) . '/' . self::FILE;
        wp_register_script_module(self::MODULE, plugins_url('mizzey-site/' . self::FILE), [], is_readable($file) ? (string) filemtime($file) : false);
    }

    /**
     * The headline, the sentence and the credit line (or ''), in the page's language.
     *
     * @param array<mixed> $data What other code gave the module (nothing).
     * @return array<mixed>
     */
    public static function data($data = []): array
    {
        if (is_admin()) {
            return is_array($data) ? $data : [];
        }

        return [
            __('Stop!', 'mizzey-site'),
            __('This is a browser feature for developers. If someone told you to copy and paste something here, it is a scam and could give them access to your account.', 'mizzey-site'),
            SiteCredit::line(),
        ];
    }
}
