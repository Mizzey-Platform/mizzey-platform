<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Storefront;

defined('ABSPATH') || exit;

/**
 * The page a shopper reads when PHP fails, as C1-404-Desktop and C1-404-Phone draw it (frames F2): a short header and
 * footer, and nothing that needs the shop.
 *
 * It is loaded by the drop-in `wp-content/php-error.php` (mizzey-site/dropins/php-error.php), at a moment when anything
 * may be broken, so it uses PHP alone:
 *
 * - **No database and no theme.** The styles are inline; the van is read from mizzey-site/dropins/error-page/ and the store's own
 *   logo from the copy SiteLogo keeps in the uploads folder, and both are printed in the page. The fonts are the theme's files, asked for by address: without them the page is in the
 *   system's. A missing file leaves its part out and never stops the page.
 * - **The words.** English here; Arabic from the plugin's own compiled catalogue, read as a file. The language is the
 *   address's (`/ar/`), as WPML reads it.
 * - **The WhatsApp line** shows only when the number is among the options WordPress already holds in memory for this
 *   request; nothing is asked of the database for it.
 * - **No technical detail**, whatever WP_DEBUG says: nothing of the error is printed, and what the failed page had
 *   already written is dropped. The error itself is in PHP's log and in the store's own (specs/039).
 * - Status 500, not indexed, not kept by any cache. "Try again" asks for the same address again; after a form was sent
 *   it asks for its address without sending the form a second time.
 *
 * The values are those of the theme's tokens, written out, because the token file may be what is missing.
 *
 * Register ids: NFR-04, NFR-04a, NFR-11. See specs/066-stage-2-shop-front.
 */
final class ErrorPage
{
    /** The addresses of the pages the short footer and header link to (LanguageSetup's page words; the same in Arabic). */
    private const HELP     = 'help';
    private const SHIPPING = 'shipping-policy';
    private const RETURNS  = 'returns-and-refunds';
    private const PRIVACY  = 'privacy-policy';
    private const TERMS    = 'terms-and-conditions';
    /** Where SiteLogo keeps the copy of the store's logo, inside wp-content and before its kind, and the kinds of picture it may be. */
    public const LOGO_FILE = '/uploads/mizzey-error-page/logo';
    public const LOGO_KINDS  = ['svg' => 'image/svg+xml', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'avif' => 'image/avif'];

    /** Whether the failed request is a page a shopper asked for; every other one keeps WordPress's own answer. */
    public static function answers(): bool
    {
        foreach (['WP_ADMIN', 'DOING_AJAX', 'DOING_CRON', 'REST_REQUEST', 'XMLRPC_REQUEST', 'WP_CLI', 'WP_INSTALLING'] as $flag) {
            if (defined($flag) && constant($flag)) {
                return false;
            }
        }
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if (('' !== $script && 'index.php' !== $script) || (str_contains($accept, 'application/json') && ! str_contains($accept, 'text/html'))) {
            return false;
        }

        return ! isset($_GET['wc-ajax']) && ! isset($_GET['rest_route']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            && 1 !== preg_match('#(^|/)(wp-json|wc-api)(/|$)#', self::path());
    }

    public static function send(): void
    {
        // The status first: what reads the page's output on its way out (the page cache) sees a failed page.
        http_response_code(500);
        while (ob_get_level() > 0 && ob_end_clean()) {
            continue;
        }
        if (! headers_sent()) {
            foreach (['Content-Type' => 'text/html;charset=UTF-8', 'Cache-Control' => 'no-store,private', 'X-Robots-Tag' => 'noindex,nofollow'] as $name => $value) {
                header(sprintf('%s: %s', $name, $value));
            }
            header_remove('Last-Modified');
            header_remove('ETag');
        }
        echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is made.
    }

    /* ---- The request ------------------------------------------------------------------------------------------------ */

    private static function path(): string
    {
        $path = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?#'); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

        return '/' . ltrim($path, '/\\');
    }

    /** The folder the site lives in, with its slashes: `/` at the root of a domain. */
    private static function root(): string
    {
        $folder = trim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/.');

        return '' === $folder ? '/' : '/' . $folder . '/';
    }

    private static function arabic(): bool
    {
        $lang = $_GET['lang'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
        $path = self::path();
        $root = self::root();
        $rest = str_starts_with($path, $root) ? substr($path, strlen($root)) : ltrim($path, '/');

        return 'ar' === $lang || 'ar' === strtok($rest . '/', '/');
    }

    /** A page's address in the page's language. */
    private static function page(string $slug): string
    {
        return self::home(self::arabic()) . $slug . '/';
    }

    private static function home(bool $arabic): string
    {
        return self::root() . ($arabic ? 'ar/' : '');
    }

    /** The same address again; without its query when a form was sent to it or it does something, so nothing is done twice. */
    private static function again(): string
    {
        $query = 'GET' === ($_SERVER['REQUEST_METHOD'] ?? 'GET') ? (string) parse_url('http://x' . self::path() . strstr((string) ($_SERVER['REQUEST_URI'] ?? ''), '?'), PHP_URL_QUERY) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions

        // An address that does something (adds, removes, leaves, signs in) is never offered again: once may be done already.
        if (1 === preg_match('/(^|&)(add-to-cart|buy-now|mizzey_[a-z_]*|remove_item|undo_item|update_cart|remove_coupon|_wpnonce|key|token|action)(=|%5B|\[|&|$)/i', $query)) {
            $query = '';
        }

        return self::path() . ('' !== $query ? '?' . $query : '');
    }

    /* ---- The words -------------------------------------------------------------------------------------------------- */

    /** A word of the page: the Arabic from the compiled catalogue's file, or the English as it is written here. */
    private static function __(string $words, string $domain): string
    {
        static $messages = null;
        static $kept     = null;
        // The staff's own words (Store words), from the options already in this request's memory, when they are there.
        if (null === $kept) {
            $kept = [];
            try {
                $options = function_exists('wp_cache_get') ? wp_cache_get('alloptions', 'options') : null;
                $raw     = is_array($options) ? ($options['mizzey_store_words'] ?? '') : '';
                $all     = is_string($raw) && str_starts_with($raw, 'a:') ? @unserialize($raw, ['allowed_classes' => false]) : []; // phpcs:ignore WordPress.PHP
                $kept    = is_array($all) && is_array($all[self::arabic() ? 'ar' : 'en'] ?? null) ? $all[self::arabic() ? 'ar' : 'en'] : [];
            } catch (\Throwable $e) {
                $kept = [];
            }
        }
        $own = $kept[$words] ?? null;
        if (is_string($own) && '' !== $own) {
            return $own;
        }
        if (! self::arabic()) {
            return $words;
        }
        if (null === $messages) {
            $file     = dirname(__DIR__, 2) . '/languages/' . $domain . '-ar.l10n.php';
            $read     = is_readable($file) ? include $file : null;
            $messages = is_array($read) && is_array($read['messages'] ?? null) ? $read['messages'] : [];
        }

        return is_string($messages[$words] ?? null) && '' !== $messages[$words] ? $messages[$words] : $words;
    }

    private static function text(string $words): string
    {
        return htmlspecialchars($words, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** The WhatsApp chat's address, from the options already in this request's memory; empty when they are not there. */
    private static function whatsapp(): string
    {
        try {
            $options = function_exists('wp_cache_get') ? wp_cache_get('alloptions', 'options') : null;
            $contact = __DIR__ . '/ContactLinks.php';
            if (! class_exists(ContactLinks::class, false) && is_readable($contact)) {
                require_once $contact;
            }
            if (! is_array($options) || ! class_exists(ContactLinks::class, false)) {
                return '';
            }
            $message = (string) ($options[ContactLinks::MESSAGE . (self::arabic() ? 'ar' : 'en')] ?? '');

            return ContactLinks::link((string) ($options[ContactLinks::NUMBER] ?? ''), '' !== trim($message) ? $message : (string) ($options[ContactLinks::MESSAGE . 'en'] ?? ''));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /* ---- The page --------------------------------------------------------------------------------------------------- */

    private static function html(): string
    {
        $arabic   = self::arabic();
        $title    = self::text(self::__('Something went wrong on our side', 'mizzey-site'));
        $whatsapp = self::whatsapp();
        $link     = static fn (string $href, string $words, string $class = ''): string => sprintf('<a href="%s"%s>%s</a>', self::text($href), '' !== $class ? sprintf(' class="%s"', $class) : '', $words);

        $stuck = '' !== $whatsapp
            ? sprintf('<p class="stuck">%s %s</p>', self::text(self::__('Still stuck?', 'mizzey-site')), $link($whatsapp, self::text(self::__('Chat on WhatsApp', 'mizzey-site'))))
            : '';
        $policies = '';
        foreach ([
            [self::SHIPPING, self::__('Shipping policy', 'mizzey-site')],
            [self::RETURNS, self::__('Return & refund policy', 'mizzey-site')],
            [self::PRIVACY, self::__('Privacy policy', 'mizzey-site')],
            [self::TERMS, self::__('Terms & conditions', 'mizzey-site')],
        ] as [$slug, $words]) {
            $policies .= $link(self::page($slug), self::text($words));
        }
        // Each language is named in itself.
        [$code, $named] = $arabic ? ['en', 'English'] : ['ar', 'العربية'];
        $other = sprintf('<a class="language" lang="%s" href="%s">%s</a>', $code, self::text(self::home(! $arabic)), $named);
        $year  = sprintf(self::__('© %d Mizzey. Mizzey is a registered trademark.', 'mizzey-site'), (int) gmdate('Y'));

        return '<!doctype html>' . "\n"
            . sprintf('<html lang="%s" dir="%s">', $arabic ? 'ar' : 'en', $arabic ? 'rtl' : 'ltr')
            . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>' . $title . '</title><style>' . self::fonts() . self::styles() . '</style></head><body>'
            . '<header>' . sprintf('<a class="logo" href="%s" aria-label="%s">%s</a>', self::text(self::home($arabic)), self::text(self::__('Mizzey home', 'mizzey-site')), self::logo())
            . $other . $link(self::page(self::HELP), self::icon() . self::text(self::__('Help', 'mizzey-site')), 'help') . '</header>'
            . '<main><section aria-labelledby="title"><div class="words"><p class="code">500</p><h1 id="title">' . $title . '</h1>'
            . '<p class="line">' . self::text(self::__('Your cart is safe. Please try again in a moment.', 'mizzey-site')) . '</p>'
            . '<div class="ways">' . $link(self::again(), self::text(self::__('Try again', 'mizzey-site')), 'button primary')
            . $link(self::home($arabic), self::text(self::__('Back to the home page', 'mizzey-site')), 'button') . '</div>' . $stuck . '</div>'
            . self::picture($arabic) . '</section></main>'
            . '<footer><nav>' . $policies . '</nav><p>' . self::text($year) . '</p></footer></body></html>' . "\n";
    }

    /** A file of the page printed inside it, or nothing when it is missing. */
    private static function inline(string $name, string $type): string
    {
        $file = str_contains($name, '/') ? $name : dirname(__DIR__, 2) . '/dropins/error-page/' . $name;
        $data = is_readable($file) ? (string) file_get_contents($file) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions

        return '' !== $data ? sprintf('%s:%s;base64,%s', 'data', $type, base64_encode($data)) : '';
    }

    private static function logo(): string
    {
        foreach (defined('WP_CONTENT_DIR') ? self::LOGO_KINDS : [] as $kind => $type) {
            $logo = self::inline(WP_CONTENT_DIR . self::LOGO_FILE . '.' . $kind, $type);
            if ('' !== $logo) {
                return sprintf('<img src="%s" alt="" width="117" height="40">', $logo);
            }
        }

        return '<span>' . self::text(self::name()) . '</span>';
    }

    /** The store's name, from the options already in this request's memory, or its own word. */
    private static function name(): string
    {
        try {
            $options = function_exists('wp_cache_get') ? wp_cache_get('alloptions', 'options') : null;
        } catch (\Throwable $e) {
            $options = null;
        }
        $name = is_array($options) && is_string($options['blogname'] ?? null) ? trim(html_entity_decode($options['blogname'], ENT_QUOTES, 'UTF-8')) : '';

        return '' !== $name ? $name : 'Mizzey';
    }

    private static function icon(): string
    {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.6a2.5 2.5 0 1 1 3.6 2.2c-.8.5-1.2 1-1.2 1.9"/><path d="M12 16.6v.01"/></svg>';
    }

    /** The van standing still before the spot, at the two sizes the boards draw. */
    private static function picture(bool $arabic): string
    {
        $van  = self::inline($arabic ? 'van-rtl.webp' : 'van.webp', 'image/webp');
        $img  = '' !== $van ? sprintf('<img src="%s" alt="">', $van) : '';
        $draw = static fn (string $class, string $box, string $route, int $x, int $y): string => sprintf(
            '<div class="picture %1$s" aria-hidden="true"><svg viewBox="0 0 %2$s"><g class="route">%3$s</g><circle class="spot" cx="%4$d" cy="%5$d" r="35"/>'
            . '<g transform="translate(%6$d %7$d)"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5v5.5"/><circle class="dot" cx="12" cy="16.3" r=".6"/></g></svg>%8$s</div>',
            $class,
            $box,
            $route,
            $x,
            $y,
            $x - 12,
            $y - 12,
            $img
        );

        return $draw('wide', '440 312', '<path d="M0 250C70 250 92 196 172 196L348 196"/>', 384, 196) . $draw('narrow', '326 180', '<path d="M0 140C44 140 60 106 112 106L246 106"/>', 282, 106);
    }

    /** The theme's font files, by address: a page without them is read in the system's font. */
    private static function fonts(): string
    {
        $content = defined('WP_CONTENT_URL') ? (string) constant('WP_CONTENT_URL') : rtrim(self::root(), '/') . '/wp-content';
        $folder  = $content . '/themes/mizzey-theme/assets/fonts/';
        $css     = '';
        foreach ([
            'inter-var-latin'    => ['Inter', '300 900', 'U+0000-00FF,U+2000-206F'],
            'tajawal-400-arabic' => ['Tajawal', '400', 'U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFC,U+200C-200F,U+2010-2011,U+0020-0029,U+002C-002E,U+0030-003A,U+00A0,U+00AB,U+00BB'],
            'tajawal-500-arabic' => ['Tajawal', '500', 'U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFC,U+200C-200F,U+2010-2011,U+0020-0029,U+002C-002E,U+0030-003A,U+00A0,U+00AB,U+00BB'],
            'tajawal-900-arabic' => ['Tajawal', '900', 'U+0600-06FF,U+0750-077F,U+FB50-FDFF,U+FE70-FEFC,U+200C-200F,U+2010-2011,U+0020-0029,U+002C-002E,U+0030-003A,U+00A0,U+00AB,U+00BB'],
        ] as $name => [$family, $weight, $range]) {
            $files = defined('WP_CONTENT_DIR') ? glob(WP_CONTENT_DIR . '/themes/mizzey-theme/assets/fonts/' . $name . '-*.woff2') : false;
            if (is_array($files) && [] !== $files) {
                $source = self::text($folder . basename($files[0]));
                $css   .= <<<CSS
@font-face{font-family:{$family};font-weight:{$weight};font-display:swap;src:url({$source}) format('woff2');unicode-range:{$range}}

CSS;
            }
        }

        return $css;
    }

    private static function styles(): string
    {
        return <<<'CSS'
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%;text-size-adjust:100%;-webkit-tap-highlight-color:transparent}
body{display:flex;flex-direction:column;min-block-size:100vh;min-block-size:100dvh;margin:0;background:radial-gradient(900px 520px at 50% 236px,#e9eef9 0%,rgba(233,238,249,0) 100%),#fff;background-repeat:no-repeat;color:#1e1e1e;font:400 16px/24px Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif}
:lang(ar){font-family:Tajawal,Inter,Tahoma,Arial,sans-serif}
:lang(en){font-family:Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif}
a{color:#263b73;touch-action:manipulation}
a:focus-visible{outline:2px solid #263b73;outline-offset:2px}
header{--edge:16px;position:relative;display:flex;align-items:center;gap:16px;block-size:52px;padding-inline:var(--edge);background:#fff;box-shadow:0 1px 0 rgba(38,59,115,.08)}
header a{display:flex;align-items:center;block-size:44px;font-weight:500;text-decoration:none}
.logo{margin-inline-end:auto}
.logo img{display:block;inline-size:auto;block-size:32px;aspect-ratio:auto 117/40}
.logo span{font-size:25px;font-weight:900}
.language{padding-inline:8px;font-size:16px}
.language:lang(ar){font-size:17px}
.help{gap:8px;padding-inline:4px;font-size:13px}
.help svg{inline-size:20px;block-size:20px}
main{padding:24px 16px 40px}
section{display:flex;flex-direction:column;align-items:flex-start;max-inline-size:1272px;margin-inline:auto;padding:24px 16px;border-radius:24px;background:#eef1fa}
.words{display:flex;flex-direction:column;align-items:flex-start;order:1;inline-size:100%;min-inline-size:0;margin-block-start:16px}
.code{margin:0;color:#5b6480;font:500 13px/20px Inter,system-ui,sans-serif}
h1{margin:4px 0 0;font-size:clamp(31px,21.714px + 2.381vw,56px);line-height:clamp(36px,25.6px + 2.6667vw,64px);font-weight:900;letter-spacing:-.02em;text-wrap:balance}
.line{max-inline-size:560px;margin:12px 0 0;text-wrap:pretty}
.ways{display:flex;flex-direction:column;gap:8px;inline-size:100%;margin-block-start:24px}
.button{display:inline-flex;align-items:center;justify-content:center;block-size:52px;padding-inline:24px;border-radius:999px;background:#fff;color:#263b73;box-shadow:0 1px 2px rgba(38,59,115,.06),0 1px 3px 1px rgba(38,59,115,.04),0 0 0 1px rgba(38,59,115,.08);font-weight:500;line-height:24px;text-decoration:none;white-space:nowrap;transition:transform .12s ease-out}
.button:active{transform:scale(.97)}
.primary{background:#263b73;color:#fff;box-shadow:0 6px 16px rgba(38,59,115,.22)}
@media (hover:hover){.button:hover{background:#eef1fa}.primary:hover{background:#1a2850}}
.stuck{margin:16px 0 0;font-size:13px;line-height:20px}
.stuck a{display:inline-flex;align-items:center;min-block-size:44px;margin-block:-10px;vertical-align:middle;font-weight:500;text-underline-offset:3px}
.picture{position:relative;flex-shrink:0}
.picture svg{display:block;inline-size:100%;block-size:100%;overflow:visible;fill:none;stroke:#263b73;stroke-width:2;stroke-linecap:round}
.route{stroke-dasharray:0 10}
.spot{fill:#fff;stroke:#7b84a0;stroke-dasharray:6 6;stroke-linecap:butt}
.dot{fill:#263b73}
[dir=rtl] .picture svg{transform:scaleX(-1)}
.picture img{position:absolute;object-fit:contain}
.wide{display:none;inline-size:440px;block-size:312px}
.wide img{inset-block-start:119px;inset-inline-start:156px;inline-size:168px;block-size:81px}
.narrow{inline-size:326px;max-inline-size:100%;block-size:180px}
.narrow img{inset-block-start:55px;inset-inline-start:110px;inline-size:112px;block-size:54px}
footer{display:flex;flex-direction:column;gap:4px;margin-block-start:auto;padding:16px 16px 24px;box-shadow:0 -1px 0 rgba(38,59,115,.08);font-size:13px;line-height:20px}
nav{display:flex;flex-wrap:wrap;column-gap:24px}
nav a{display:flex;align-items:center;block-size:44px;font-weight:500;text-underline-offset:3px}
footer p{margin:0;color:#5b6480}
:lang(ar) .line{font-size:17px;line-height:28px}
:lang(ar) .button{font-size:17px}
:lang(ar) .stuck,:lang(ar) footer,:lang(ar) .help{font-size:14px;line-height:22px}
:lang(ar) h1{font-size:clamp(28px,17.229px + 2.7619vw,57px);line-height:clamp(36px,22.629px + 3.4286vw,72px);letter-spacing:0}
@media (min-width:600px){header,footer{padding-inline:24px}main{padding-inline:24px}.ways{flex-direction:row}}
@media (min-width:1024px){
header{block-size:72px;padding-inline:max(clamp(32px,calc((100vw - 1272px)/2),84px),calc((100% - 1272px)/2))}
.logo img{block-size:40px}
.language{display:none}
.help{font-size:16px}
.help svg{inline-size:24px;block-size:24px}
main{padding:40px clamp(32px,calc((100vw - 1272px)/2),84px) 72px}
section{flex-direction:row;align-items:center;justify-content:space-between;gap:56px;min-block-size:424px;padding:56px}
.words{flex:0 1 620px;order:0;margin:0}
footer{padding-inline:max(clamp(32px,calc((100vw - 1272px)/2),84px),calc((100% - 1272px)/2))}
:lang(ar) .help{font-size:16px}
}
@media (min-width:1280px){.wide{display:block}.narrow{display:none}}
@media (prefers-reduced-motion:reduce){.button{transition:none}.button:active{transform:none}}
CSS;
    }
}
