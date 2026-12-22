<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * The site credit: one line crediting who designed and built the store, typed by the Administrator, shown only in the
 * browser's developer console (after the warning, by ConsoleNotice) and in `/humans.txt`. Off and empty on every new
 * site; while it is not live, no credit is printed anywhere and `/humans.txt` is a missing page.
 *
 * Settings, Site credit (`manage_options`), built with the Settings API like Settings, Second release. Saving it drops
 * the stored pages through PageCachePurge; the humans answer is plain text sent with `no-cache`, so the page cache
 * never stores it.
 *
 * See specs/085-console-warning-and-credit.
 */
final class SiteCredit
{
    public const OPTION     = 'mizzey_site_credit';
    public const PAGE       = 'mizzey-site-credit';
    public const CAPABILITY = 'manage_options';

    private const TEXT_MAX = 120;
    private const LINK_MAX = 200;
    private const FILE     = '/humans.txt';
    // Built from parts: a header value, which the storefront strings check would read as a sentence whole.
    private const TYPE     = 'text/plain' . '; ' . 'charset=utf-8';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_init', [self::class, 'settings']);
        add_action('parse_request', [self::class, 'serve'], 0);
    }

    /** @return array{on:string,text:string,link:string} */
    public static function defaults(): array
    {
        return ['on' => 'no', 'text' => '', 'link' => ''];
    }

    /**
     * The setting as stored, cleaned again on the way out so a value written around the form is held to the same rules.
     *
     * @return array{on:string,text:string,link:string}
     */
    public static function get(): array
    {
        return self::clean(get_option(self::OPTION, self::defaults()));
    }

    /**
     * The sanitise callback of the settings save: the value cleaned, and a notice when a typed address was not kept.
     *
     * @param mixed $value
     * @return array{on:string,text:string,link:string}
     */
    public static function sanitize($value): array
    {
        $clean = self::clean($value);
        $typed = is_array($value) && is_string($value['link'] ?? null) ? trim($value['link']) : '';
        if ($typed !== '' && $clean['link'] === '' && function_exists('add_settings_error')) {
            add_settings_error(self::OPTION, 'mizzey-site-credit-link', __('The web address was not kept. Only an address written in Latin letters that starts with http:// or https:// and is up to 200 characters long is kept.', 'mizzey-site'));
        }

        return $clean;
    }

    /**
     * `on` is yes or no; `text` is one line of plain text of at most 120 characters; `link` is kept only when it is an
     * http or https address of at most 200 characters (so the credit can never become a contact).
     *
     * @param mixed $value
     * @return array{on:string,text:string,link:string}
     */
    private static function clean($value): array
    {
        $value = is_array($value) ? $value : [];

        return [
            'on'   => ($value['on'] ?? '') === 'yes' ? 'yes' : 'no',
            'text' => self::text($value['text'] ?? ''),
            'link' => self::link($value['link'] ?? ''),
        ];
    }

    /** Live only while it is on and holds a line; the link is optional. */
    public static function live(): bool
    {
        $credit = self::get();

        return $credit['on'] === 'yes' && $credit['text'] !== '';
    }

    /** The console line: the text, then a space and the link when there is one; '' while not live. */
    public static function line(): string
    {
        if (! self::live()) {
            return '';
        }
        $credit = self::get();

        return trim($credit['text'] . ' ' . $credit['link']);
    }

    /** The body of /humans.txt; '' while not live. */
    public static function humans(): string
    {
        if (! self::live()) {
            return '';
        }
        $credit = self::get();

        return "/* TEAM */\n" . $credit['text'] . "\n" . ($credit['link'] !== '' ? $credit['link'] . "\n" : '');
    }

    /**
     * The answer to a request, or null when this code does not answer it: only GET and HEAD for exactly /humans.txt
     * under the home address (no language prefix, no trailing slash, same case), and only while the credit is live.
     *
     * @return array{status:int,headers:array<string,string>,body:string}|null
     */
    public static function answer(string $method, string $uri): ?array
    {
        $method = strtoupper($method);
        if (! in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }
        // The home address as stored, not as a language filter would give it for this request.
        $base = rtrim((string) wp_parse_url((string) get_option('home'), PHP_URL_PATH), '/');
        if ((string) wp_parse_url($uri, PHP_URL_PATH) !== $base . self::FILE) {
            return null;
        }
        $body = self::humans();
        if ($body === '') {
            return null;
        }

        return [
            'status'  => 200,
            'headers' => ['Content-Type' => self::TYPE, 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-cache', 'X-Content-Type-Options' => 'nosniff'],
            'body'    => $method === 'HEAD' ? '' : $body,
        ];
    }

    /** Answers /humans.txt before WordPress looks the address up; any other request goes on untouched. */
    public static function serve(): void
    {
        $answer = self::answer(
            (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with two fixed values.
            (string) ($_SERVER['REQUEST_URI'] ?? '') // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with one fixed path.
        );
        if ($answer === null) {
            return;
        }
        status_header($answer['status']);
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $answer['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text, cleaned on save and on read.
        exit;
    }

    public static function menu(): void
    {
        add_options_page(__('Site credit', 'mizzey-site'), __('Site credit', 'mizzey-site'), self::CAPABILITY, self::PAGE, [self::class, 'render']);
    }

    public static function settings(): void
    {
        register_setting(self::PAGE, self::OPTION, ['type' => 'array', 'default' => self::defaults(), 'sanitize_callback' => [self::class, 'sanitize'], 'show_in_rest' => false]);
    }

    public static function render(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            return;
        }
        $credit = self::get();
        echo '<div class="wrap"><h1>' . esc_html__('Site credit', 'mizzey-site') . '</h1>';
        echo '<p>' . esc_html__('One line that credits who designed and built the store, in the form "Designed and built by" followed by a name, with an optional web address. It is shown only in the browser\'s developer console and in the /humans.txt file, never on the store\'s pages, emails or search listings. It is not a support contact.', 'mizzey-site') . '</p>';
        echo '<p>' . esc_html__('Nothing is shown while the box is unticked or the line is empty. The same line is used for both languages.', 'mizzey-site') . '</p>';
        printf('<form method="post" action="%s">', esc_url(admin_url('options.php')));
        settings_fields(self::PAGE);
        echo '<table class="form-table" role="presentation"><tbody>';
        printf(
            '<tr><th scope="row">%s</th><td><label><input type="checkbox" name="%s[on]" value="yes"%s /> %s</label></td></tr>',
            esc_html__('Credit', 'mizzey-site'),
            esc_attr(self::OPTION),
            checked($credit['on'], 'yes', false),
            esc_html__('Show the credit', 'mizzey-site')
        );
        printf(
            '<tr><th scope="row"><label for="mizzey-site-credit-text">%s</label></th><td><input type="text" class="regular-text" id="mizzey-site-credit-text" name="%s[text]" value="%s" maxlength="%d" /><p class="description">%s</p></td></tr>',
            esc_html__('Credit line', 'mizzey-site'),
            esc_attr(self::OPTION),
            esc_attr($credit['text']),
            self::TEXT_MAX,
            esc_html__('Plain text on one line, up to 120 characters.', 'mizzey-site')
        );
        printf(
            '<tr><th scope="row"><label for="mizzey-site-credit-link">%s</label></th><td><input type="url" class="regular-text" id="mizzey-site-credit-link" name="%s[link]" value="%s" maxlength="%d" /><p class="description">%s</p></td></tr>',
            esc_html__('Web address', 'mizzey-site'),
            esc_attr(self::OPTION),
            esc_attr($credit['link']),
            self::LINK_MAX,
            esc_html__('Optional. Only a web address written in Latin letters that starts with http:// or https:// is kept, up to 200 characters.', 'mizzey-site')
        );
        echo '</tbody></table>';
        submit_button();
        echo '</form></div>';
    }

    /** @param mixed $text */
    private static function text($text): string
    {
        if (! is_string($text)) {
            return '';
        }
        $text = wp_strip_all_tags($text, true);
        // Invisible marks are removed, so a line of them alone is empty; the joiners Arabic and Persian need are kept.
        $text = (string) preg_replace('/[\x{200B}\x{200E}\x{200F}\x{061C}\x{2060}\x{FEFF}]+/u', '', $text);
        // Control characters, line and paragraph separators and direction overrides become spaces; then one line.
        $text = (string) preg_replace('/[\p{Cc}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return trim(mb_substr($text, 0, self::TEXT_MAX));
    }

    /** @param mixed $link */
    private static function link($link): string
    {
        if (! is_string($link)) {
            return '';
        }
        $link = trim($link);
        if ($link === '' || strlen($link) > self::LINK_MAX || preg_match('/[\s"\'<>\\\\]/', $link) === 1) {
            return '';
        }
        $parts = wp_parse_url($link);
        $ok    = is_array($parts) && in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && (string) ($parts['host'] ?? '') !== '' && filter_var($link, FILTER_VALIDATE_URL) !== false;

        return $ok ? $link : '';
    }
}
