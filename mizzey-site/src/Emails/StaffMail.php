<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Accounts\VerificationOnRegistration;
use MizzeySite\I18n\LanguagePreference;
use MizzeySite\Security\StaffActivityLog;
use MizzeySite\Signups\Welcome;
use MizzeySite\Stock\StockFeedRoute;

defined('ABSPATH') || exit;

/**
 * Every notice the store sends to its own team, in one shape (board Email-Staff): what happened, what to do, one button,
 * then the facts, with a plain part holding the same. Each person gets it in the language of their WordPress profile,
 * an address without an account in the store's default language, and an address a shopper confirmed as their own never
 * gets one. What each notice says is StaffWords.
 *
 * Register ids: NOTF-05, NOTF-13. See specs/077-emails-invoice-as-drawn, slice 6 (S6-6, S6-7, S6-10, S6-11).
 */
final class StaffMail
{
    public const HTML = 'Content-Type: text/html; charset=UTF-8';
    private const SUBJECT_MAX = 180;
    /** Tone => its fill and its dot. A tone is never the only carrier: the tag says it in words. */
    private const TONES = [
        'info'    => ['#EEF1FA', '#263B73'],
        'warning' => ['#FDEFD4', '#916300'],
        'danger'  => ['#FBE9ED', '#CD2949'],
        'success' => ['#E6F3EB', '#247B47'],
    ];
    /** A run that reads left to right inside Arabic: from a Latin letter or a figure to the last one before Arabic or a colon. */
    private const RUN = '/(\+?[A-Za-z0-9\x{00C0}-\x{024F}](?:(?:[^\x{0600}-\x{06FF}\x{00A0}«»:\r\n]|:(?! ))*[A-Za-z0-9\x{00C0}-\x{024F})%])?)/u';

    /** @var array<string, string> The plain part of a body on its way out, by the body's md5. */
    private static array $plain = [];

    public static function register(): void
    {
        add_action('phpmailer_init', [self::class, 'alternative'], 30);
    }

    /**
     * Sends one notice. True when at least one of its emails was taken by the mailer.
     *
     * @param string|list<string> $to
     * @param callable(): array<string, mixed> $facts Asked once in each language, so names and dates are in it.
     */
    public static function send(string|array $to, string $kind, callable $facts, string $subject = '', string|array $headers = [], array $attachments = []): bool
    {
        return in_array(true, self::deliver($to, $kind, $facts, $subject, $headers, $attachments), true);
    }

    /**
     * One email for each language among the people; one that fails never stops the next, or what caused the notice.
     *
     * @param string|list<string> $to
     * @param callable(): array<string, mixed> $facts
     * @param string $subject A subject staff wrote themselves in WooCommerce's settings, or ''.
     * @return list<bool>
     */
    public static function deliver(string|array $to, string $kind, callable $facts, string $subject = '', string|array $headers = [], array $attachments = []): array
    {
        $sent = [];
        foreach ((array) SafeSend::attempt(static fn (): array => self::people($to, $kind), []) as $language => $people) {
            $sent[] = (bool) SafeSend::attempt(static function () use ($sent, $people, $language, $kind, $facts, $subject, $headers, $attachments): bool {
                [$line, $html] = self::build($kind, $facts, (string) $language);

                return (bool) wp_mail($people, $subject !== '' ? self::line($subject) : $line, $html, self::headers($headers, ! in_array(true, $sent, true)), $attachments);
            }, false);
        }

        return $sent;
    }

    /**
     * The people a notice may go to, by language. A shopper's address is left out, and recorded with the kind of notice.
     *
     * @param string|list<string> $to
     * @return array<string, list<string>>
     */
    public static function people(string|array $to, string $kind): array
    {
        $people = [];
        $seen   = [];
        foreach (is_array($to) ? $to : (preg_split('/[,;]+/', $to) ?: []) as $address) {
            $address = self::address((string) $address);
            if (! is_email($address) || isset($seen[strtolower($address)])) {
                continue;
            }
            $seen[strtolower($address)] = true;
            if (! self::staff($address)) {
                self::log("a staff notice ({$kind}) was not sent to a customer account");
                continue;
            }
            $people[self::languageOf($address)][] = $address;
        }

        return $people;
    }

    /** One line in the mail log, for whoever looks after the store. It never carries an address. */
    private static function log(string $line): void
    {
        SafeSend::record(new \RuntimeException($line));
    }

    /**
     * Whether a staff notice may go to an address: every one but a shopper's own. Anyone can make an account for an
     * address they do not own, so an account counts as a shopper's only once its owner confirmed the address. One that
     * never did, one from before addresses were confirmed included, stops no notice and has no say in its language.
     */
    public static function staff(string $address): bool
    {
        $user = get_user_by('email', self::address($address));

        return ! $user instanceof \WP_User || self::team($user) || ! VerificationOnRegistration::verified((int) $user->ID);
    }

    /** Whether an account is the team's, or the ERP's own. */
    private static function team(\WP_User $user): bool
    {
        return StaffActivityLog::isStaff($user) || user_can($user, 'manage_options') || user_can($user, StockFeedRoute::CAP);
    }

    /** The language a notice to an address is written in: the profile's of an account of the team, else the store's. */
    public static function languageOf(string $address): string
    {
        $user = get_user_by('email', self::address($address));

        return self::language($user instanceof \WP_User && self::team($user) ? $user : null);
    }

    /** The address in "Name <address>", or the one given. */
    private static function address(string $to): string
    {
        return trim(preg_match('/<([^<>]+)>\s*$/', $to, $found) === 1 ? $found[1] : $to);
    }

    /** The language of the account's WordPress profile, else the store's default. */
    public static function language(?\WP_User $user): string
    {
        $locale = $user instanceof \WP_User ? (string) $user->locale : '';
        if ($locale !== '') {
            return str_starts_with($locale, 'ar') ? 'ar' : 'en';
        }
        $default = LanguagePreference::valid(apply_filters('wpml_default_language', null));

        return $default ?? (str_starts_with((string) get_option('WPLANG', ''), 'ar') ? 'ar' : 'en');
    }

    /**
     * The subject and the body in a language. The plain part waits for the body to go out (alternative()).
     *
     * @param callable(): array<string, mixed> $facts
     * @return array{0: string, 1: string}
     */
    public static function build(string $kind, callable $facts, string $language): array
    {
        return Welcome::during($language, static function () use ($kind, $facts, $language): array {
            $facts = ['kind' => $kind, 'language' => $language] + $facts();
            $html  = self::html($facts);
            self::$plain[md5($html)] = self::plain($facts);

            return [self::subject($facts), $html];
        });
    }

    /** @param array<string, mixed> $f */
    public static function subject(array $f): string
    {
        return self::line((string) StaffWords::notice($f)['subject']);
    }

    /** One line of plain words: nothing in it can start a header or end one. */
    public static function line(string $text): string
    {
        return self::clean(str_replace("\u{00A0}", ' ', $text), self::SUBJECT_MAX);
    }

    /** Words from outside (a product, a customer, a review, the ERP) as one line of text of a sensible length. */
    public static function clean(string $text, int $max): string
    {
        // Tags go, a "<" that opens none stays: "<5 kg" is what somebody wrote. Everything is escaped where it is printed.
        $text = (string) preg_replace(['~<(script|style)\b[^>]*>.*?</\1>~is', '~</?[a-z!][^<>]*>~i'], '', mb_scrub($text, 'UTF-8'));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/#{3,}/', '', (string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\x{202A}-\x{202E}\x{2066}-\x{2069} ]+/u', ' ', $text)));

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 3)) . '...' : $text;
    }

    /**
     * The headers a sender gave, always as HTML, whatever the type WooCommerce's setting names. Someone in copy gets the
     * notice once, with the first language it is sent in, and never a customer's account. A new order is the exception:
     * the multilingual plugin triggers that email once for each recipient, so someone in copy gets it each time.
     *
     * @param string|list<string> $headers
     * @return list<string>
     */
    public static function headers(string|array $headers, bool $first = true): array
    {
        $headers = is_array($headers) ? $headers : (preg_split('/\r\n|\r|\n/', $headers) ?: []);
        $kept    = [];
        foreach ($headers as $line) {
            $line = trim((string) $line);
            if (preg_match('/^(b?cc):(.*)$/is', $line, $copy) === 1) {
                $people = $first ? array_filter(array_map([self::class, 'address'], explode(',', $copy[2])), static fn (string $address): bool => (bool) is_email($address) && self::staff($address)) : [];
                $line   = $people === [] ? '' : $copy[1] . ': ' . implode(', ', $people);
            }
            if ($line !== '' && stripos($line, 'content-type:') !== 0) {
                $kept[] = $line;
            }
        }

        return [...$kept, self::HTML];
    }

    /** Gives a notice its plain part when it goes out. @param mixed $mailer */
    public static function alternative($mailer): void
    {
        $hash = is_object($mailer) && isset($mailer->Body) ? md5((string) $mailer->Body) : '';
        if (isset(self::$plain[$hash])) {
            $mailer->isHTML(true);
            $mailer->AltBody = self::$plain[$hash];
            unset(self::$plain[$hash]);
        }
    }

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $l     = (string) $f['language'];
        $n     = StaffWords::notice($f);
        $ar    = Layout::rtl($l);
        $start = $ar ? 'right' : 'left';
        $end   = $ar ? 'left' : 'right';
        $line  = Layout::INDIGO_100;
        $text  = static fn (string $words, int $top, string $class, string $color, string $size): string => sprintf('<p class="%s" style="margin:%s 0 0;font-size:%s;color:%s;">%s</p>', $class, Layout::px($top), $size, $color, self::words($words, $ar));

        [$fill, $dot] = self::TONES[$n['tone']];
        $body = sprintf('<p style="margin:0;"><span style="display:inline-block;padding:4px 10px;border-radius:999px;background:%s;font-size:%s;font-weight:bold;color:%s;"><span style="display:inline-block;width:8px;height:8px;margin-%s:6px;border-radius:999px;background:%s;"></span>%s</span></p>', $fill, self::small($ar), Layout::INK, $end, $dot, self::words($n['tag'], $ar))
            . sprintf('<h1 class="mz-ink" style="margin:12px 0 0;font-family:%s;font-size:20px;line-height:28px;font-weight:900;letter-spacing:%s;color:%s;">%s</h1>', $ar ? Layout::font($l) : "Inter,'Arial Black',Arial,sans-serif", $ar ? '0' : '-0.01em', Layout::INK, self::words($n['heading'], $ar));
        foreach ($n['text'] as $words) {
            $body .= $text($words, 8, 'mz-ink', Layout::INK, '16px;line-height:24px');
        }
        if ($n['button'] !== null) {
            $body .= sprintf('<p style="margin:16px 0 0;"><a class="mz-btn" href="%s" style="display:inline-block;padding:12px 20px;border-radius:999px;background:%s;font-size:16px;line-height:24px;font-weight:500;color:%s;text-decoration:none;">%s</a></p>', esc_url($n['button'][1]), Layout::INDIGO, Layout::WHITE, self::words($n['button'][0], $ar));
        }
        foreach ($n['parts'] as [$part, $value]) {
            $body .= match ($part) {
                'facts' => self::facts($value, $ar),
                'table' => self::table($value, $ar),
                'quote' => sprintf('<table role="presentation" width="100%%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;border-collapse:separate;border-spacing:0;"><tr><td class="mz-box" style="padding:12px 16px;border-radius:16px;background:%s;">%s%s</td></tr></table>', Layout::QUIET, $text($value[0], 0, 'mz-ink', Layout::INK, '16px;line-height:24px'), $value[1] === '' ? '' : $text($value[1], 4, 'mz-muted', Layout::MUTED, '14px;line-height:20px')),
                'note'  => $text($value, 12, 'mz-muted', Layout::MUTED, '14px;line-height:20px'),
            };
        }

        $strip = sprintf('<td style="padding:0;text-align:%s;vertical-align:middle;"><img src="%s" width="96" height="33" alt="%s" style="display:block;width:96px;height:33px;border:0;white-space:nowrap;font-size:16px;line-height:33px;font-weight:bold;color:%s;"></td>', $start, esc_url(Layout::image('logo-white')), esc_attr__('Mizzey', 'mizzey-site'), Layout::WHITE)
            . sprintf('<td style="padding:0;text-align:%s;vertical-align:middle;font-size:13px;line-height:20px;font-weight:500;color:%s;">%s</td>', $end, Layout::WHITE, esc_html_x('Staff notice', 'staff email', 'mizzey-site'));
        $font  = Layout::font($l);

        return Layout::frame(
            $l,
            $n['heading'],
            sprintf('<tr><td class="mz-strip" bgcolor="%1$s" style="padding:16px 23px;border-radius:24px 24px 0 0;background-color:%1$s;background-image:linear-gradient(135deg,%2$s 0%%,%1$s 55%%,%3$s 100%%);"><table role="presentation" width="100%%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;font-family:%4$s;"><tr>%5$s</tr></table></td></tr>', Layout::INDIGO, Layout::INDIGO_700, Layout::INDIGO_500, $font, $strip)
            . sprintf('<tr><td class="mz-sin mz-line" style="padding:24px 31px;background:%1$s;border-left:1px solid %2$s;border-right:1px solid %2$s;text-align:%3$s;font-family:%4$s;">%5$s</td></tr>', Layout::WHITE, $line, $start, $font, $body)
            . sprintf('<tr><td class="mz-sfoot mz-line mz-muted" style="padding:12px 31px;background:%1$s;border:1px solid %2$s;border-top:0;border-radius:0 0 24px 24px;text-align:%3$s;font-family:%4$s;font-size:%5$s;color:%6$s;">%7$s</td></tr>', Layout::QUIET, $line, $start, $font, self::small($ar), Layout::MUTED, esc_html(self::reason())),
            $n['preview']
        );
    }

    /** The same words, facts and link, as text. @param array<string, mixed> $f */
    public static function plain(array $f): string
    {
        $n    = StaffWords::notice($f);
        $text = [$n['tag'], $n['heading'], implode("\n", $n['text'])];
        if ($n['button'] !== null) {
            $text[] = Layout::plainLink($n['button'][0], $n['button'][1]);
        }
        foreach ($n['parts'] as [$part, $value]) {
            $lines = [];
            if ($part === 'facts') {
                foreach ($value as $fact) {
                    $lines[] = $fact[0] . ': ' . implode("\n  ", empty($fact[2]) ? array_map([self::class, 'inert'], $fact[1]) : $fact[1]);
                }
            } elseif ($part === 'table') {
                foreach ($value['rows'] as $row) {
                    $cells = [];
                    foreach (array_slice($row, 1) as $i => $cell) {
                        $cells[] = $value['head'][$i + 1][0] . ': ' . $cell;
                    }
                    $lines[] = '- ' . implode(' | ', array_filter([self::inert((string) $row[0][0]), (string) ($row[0][1] ?? '')])) . "\n  " . implode(' | ', $cells);
                }
                foreach ($value['foot'] ?? [] as [$label, $amount]) {
                    $lines[] = $label . ': ' . $amount;
                }
            } else {
                $lines = array_map([self::class, 'inert'], (array) $value);
            }
            $text[] = implode("\n", $lines);
        }
        $text[] = self::reason();

        return implode("\n\n", array_filter(array_map([self::class, 'inert'], array_slice($text, 0, 3)))) . "\n\n" . implode("\n\n", array_slice($text, 3)) . "\n";
    }

    private static function reason(): string
    {
        return _x('Mizzey sent this to its team. You get it because your address is on the store\'s notice list.', 'staff email', 'mizzey-site');
    }

    private static function small(bool $ar): string
    {
        return $ar ? '13px;line-height:20px' : '12px;line-height:18px';
    }

    /** Words as text only: escaped, no address in them turned into a link, and Latin runs kept whole inside Arabic. An item code is copied into a search, so it carries no mark. */
    private static function words(string $text, bool $ar, bool $code = false): string
    {
        $text = $code ? $text : self::inert($text);
        if (! $ar) {
            return esc_html($text);
        }
        if (! preg_match('/\p{Arabic}/u', $text)) { // A name or a code wholly in Latin letters is one run, whatever is in it.
            return preg_match('/[\p{L}\p{N}]/u', $text) ? '<span dir="ltr">' . esc_html($text) . '</span>' : esc_html($text);
        }
        $out = '';
        foreach (preg_split(self::RUN, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $piece) {
            $out .= $i % 2 ? '<span dir="ltr">' . esc_html($piece) . '</span>' : esc_html($piece);
        }

        return $out;
    }

    /** Mail programs make a link of anything shaped like an address: an unseen mark after the dot stops them. An email address stays one. */
    private static function inert(string $text): string
    {
        return is_email($text) ? $text : (string) preg_replace('~:(?=//)|(?<=[\p{L}\p{N}])\.(?=[A-Za-z]{2,}(?![\p{L}\p{N}]))~u', "$0\u{200C}", $text);
    }

    /** @param list<array{0: string, 1: list<string>, 2?: bool}> $facts Label, values, and whether they are item codes. */
    private static function facts(array $facts, bool $ar): string
    {
        $start = $ar ? 'right' : 'left';
        $rule  = '1px solid #E3E7F0';
        $rows  = '';
        foreach ($facts as $fact) {
            [$label, $values] = $fact;
            $rows .= sprintf('<tr><td class="mz-muted mz-bd" width="34%%" style="padding:8px 0;border-top:%1$s;font-size:14px;line-height:20px;color:%2$s;text-align:%3$s;vertical-align:top;">%4$s</td>', $rule, Layout::MUTED, $start, self::words($label, $ar))
                . sprintf('<td class="mz-ink mz-bd" style="padding:8px 0;padding-%1$s:12px;border-top:%2$s;font-size:14px;line-height:20px;color:%3$s;text-align:%1$s;vertical-align:top;word-break:break-word;">%4$s</td></tr>', $start, $rule, Layout::INK, implode('<br>', array_map(static fn (string $v): string => self::words($v, $ar, ! empty($fact[2])), $values)));
        }

        return sprintf('<table role="presentation" class="mz-bd" width="100%%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;border-collapse:collapse;border-bottom:%s;">%s</table>', $rule, $rows);
    }

    /** A row starts with a name and its item code, or the code alone. @param array{head: list<array{0: string, 1: int}>, rows: list<list<mixed>>, foot?: list<array{0: string, 1: string}>} $t */
    private static function table(array $t, bool $ar): string
    {
        $start = $ar ? 'right' : 'left';
        $end   = $ar ? 'left' : 'right';
        $rule  = 'border-bottom:1px solid #E3E7F0;';
        $last  = count($t['head']) - 1;
        $side  = static fn (int $i): string => $i === 0 ? $start : $end;
        $cell  = 'font-size:14px;line-height:20px;font-weight:%s;color:%s;text-align:%s;vertical-align:top;';
        $head  = '';
        foreach ($t['head'] as $i => [$label, $width]) {
            $left   = $i === ($ar ? $last : 0) ? '8px' : '0';
            $right  = $i === ($ar ? 0 : $last) ? '8px' : '0';
            $head  .= sprintf('<th scope="col" class="mz-box mz-muted" width="%d%%" style="padding:6px 8px;border-radius:%s %s %s %s;background:%s;font-size:%s;font-weight:bold;color:%s;text-align:%s;vertical-align:bottom;">%s</th>', $width, $left, $right, $right, $left, Layout::QUIET, self::small($ar), Layout::MUTED, $side($i), self::words($label, $ar));
        }
        $rows = '';
        foreach ($t['rows'] as $row) {
            $rows .= '<tr>';
            foreach ($row as $i => $value) {
                if ($i === 0) {
                    [$name, $sku] = [self::words((string) $value[0], $ar), self::words((string) ($value[1] ?? ''), $ar, true)];
                    $rows .= sprintf('<th scope="row" class="mz-ink mz-bd" style="padding:8px;%sword-break:break-word;">%s%s</th>', $rule . sprintf($cell, 'normal', Layout::INK, $start), $name === '' ? $sku : $name, $name !== '' && $sku !== '' ? sprintf('<br><span class="mz-muted" style="color:%s;">%s</span>', Layout::MUTED, $sku) : '');
                } else {
                    $rows .= sprintf('<td class="mz-ink mz-bd" style="padding:8px;%swhite-space:nowrap;">%s</td>', $rule . sprintf($cell, 'normal', Layout::INK, $end), self::words((string) $value, $ar));
                }
            }
            $rows .= '</tr>';
        }
        $foot  = '';
        $lines = $t['foot'] ?? [];
        foreach ($lines as $i => [$label, $amount]) {
            $total = $i === count($lines) - 1;
            $pad   = $i === 0 ? '8px 8px 2px' : '2px 8px';
            $foot .= sprintf('<tr><th scope="row" class="mz-ink" style="padding:%s;%s">%s</th>', $pad, sprintf($cell, $total ? 'bold' : 'normal', Layout::INK, $start), self::words($label, $ar))
                . str_repeat('<td></td>', $last - 1)
                . sprintf('<td class="%s" style="padding:%s;%swhite-space:nowrap;">%s</td></tr>', $total ? 'mz-amt' : 'mz-ink', $pad, sprintf($cell, $total ? 'bold' : 'normal', $total ? Layout::INDIGO : Layout::INK, $end), self::words($amount, $ar));
        }

        return sprintf('<table width="100%%" cellpadding="0" cellspacing="0" border="0" style="margin-top:20px;width:100%%;border-collapse:separate;border-spacing:0;"><thead><tr>%s</tr></thead><tbody>%s</tbody>%s</table>', $head, $rows, $foot !== '' ? '<tfoot>' . $foot . '</tfoot>' : '');
    }
}
