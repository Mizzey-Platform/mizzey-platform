<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The console warning: a large "Stop!" in the store's colours and one sentence in the browser's developer console,
 * so a shopper who is talked into pasting code there is told it is a scam. Printed inline in the footer of every
 * page the theme renders, in the page's language only, once per document. It has no setting (DT-5); the site credit,
 * while it is live, is one more plain line after the sentence.
 *
 * Nothing is printed in wp-admin or on WordPress's sign-in screen: neither fires `wp_footer`, and the callback
 * refuses an admin request as well.
 *
 * See specs/085-console-warning-and-credit.
 */
final class ConsoleNotice
{
    /** The headline's text and ground: the theme's --mizzey-color-brand-persimmon and --mizzey-color-brand-royal-indigo. */
    public const ACCENT = '#FF6A4A';
    public const GROUND = '#263B73';

    /** Late, after the page's own footer scripts. */
    private const PRIORITY = 100;

    private static bool $printed = false;

    public static function register(): void
    {
        add_action('wp_footer', [self::class, 'render'], self::PRIORITY);
    }

    public static function render(): void
    {
        if (self::$printed || is_admin()) {
            return;
        }
        $script = self::script();
        if ($script === '') {
            return;
        }
        self::$printed = true;
        wp_print_inline_script_tag($script, ['id' => 'mizzey-console']);
    }

    /** The script with its data and colours in place, or '' when the file cannot be read. */
    public static function script(): string
    {
        $file   = dirname(__DIR__, 2) . '/assets/console-warning.js';
        $source = is_readable($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a bundled file.
        $source = trim((string) preg_replace('#^\s*/\*.*?\*/#s', '', $source));
        if ($source === '') {
            return '';
        }
        // Escaped so no value can end the script tag; the Arabic stays as UTF-8 to keep the page small.
        $data = wp_json_encode(
            [__('Stop!', 'mizzey-site'), __('This is a browser feature for developers. If someone told you to copy and paste something here, it is a scam and could give them access to your account.', 'mizzey-site'), self::credit()],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if (! is_string($data) || $data === '') {
            return '';
        }

        // One pass, so a typed value that looks like a placeholder is printed as typed.
        return strtr($source, ['__DATA__' => $data, '__ACCENT__' => self::ACCENT, '__GROUND__' => self::GROUND]);
    }

    /** The credit line while it is live (SiteCredit), else ''. */
    private static function credit(): string
    {
        return SiteCredit::line();
    }
}
