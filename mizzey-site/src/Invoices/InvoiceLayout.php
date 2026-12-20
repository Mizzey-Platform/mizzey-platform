<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Invoices;

defined('ABSPATH') || exit;

/**
 * The A4 receipt card of C1-Invoice (spec 077, slice 4, FR-008), laid out for mPDF, which has no flex or grid: every
 * block is placed at the board's position in px at 96 dpi on a 794 by 1123 page, the 620 px card centred with its fine
 * Indigo outline and rounded corners. The lines are broken over pages here: a page that continues ends with "Continues
 * on page N" and the last page keeps at least KEEP lines with the totals, so amounts never part from their lines
 * (FR-010). Arabic mirrors the columns; Western digits, codes, emails and amounts are kept left to right (bdo), and
 * money stays right aligned in its cells (FR-005). mPDF drops line heights inside nested table cells and cannot size a
 * cell to its content, so the parties, dates and totals are fixed blocks too; only the lines are a table.
 *
 * Every text is set in the board's weight: Latin and figures in Inter, Arabic in Tajawal (it has no 700, so bold
 * Arabic is 500, as in the emails), each run its own font family (family()); InvoicePdf registers the families.
 *
 * The measure is `fn (string $text, float $size, int $weight): float`, a text's width in px, used to wrap names.
 */
final class InvoiceLayout
{
    private const PAGE_W     = 794;
    private const PAGE_H     = 1123;
    private const PAD        = 40;
    private const CARD_W     = 620;
    private const INSET      = 32;
    private const HEAD       = 186;
    private const HEAD_CONT  = 64;
    private const BODY_TOP   = 24;
    private const BODY_BOT   = 28;
    private const GAP        = 20;
    private const DATES      = 44;
    private const TABLE_HEAD = 34;
    private const CONTINUES  = 32;
    private const KEEP       = 4;
    private const COLS       = [248, 48, 112, 112];
    private const COL_GAP    = 12;
    private const PARTY_W    = 262;
    private const NOTE_W     = 520;
    private const NOTE_MIN   = 36;
    private const SLACK      = 4;

    private const INK    = '#1e1e1e';
    private const MUTED  = '#5b6480';
    private const INDIGO = '#263b73';
    private const RULE   = '#dce0e9';
    private const PANEL  = '#eef1fa';

    /** The Arabic letters, their forms and marks: Tajawal sets these, Inter everything else. */
    private const ARABIC = '\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}';

    /**
     * The lines of each page.
     *
     * @param array<string,mixed> $model InvoiceReceipt::model()
     * @return list<array{items:list<array<string,string>>,heights:list<int>}>
     */
    public static function pages(array $model, callable $measure): array
    {
        $g       = self::geometry($model, $measure);
        $items   = $model['items'];
        $heights = array_map(static fn (array $item): int => self::rowHeight($item, $measure), $items);
        $pages   = [];
        $at      = 0;
        $total   = count($items);
        do {
            $top  = $pages === [] ? $g['rows_first'] : $g['rows_cont'];
            $last = self::fit($heights, $at, $g['body_bottom'] - $top - self::GAP - $g['panel']);
            $left = $total - $at;
            if ($last >= $left) {
                $take = $left;
            } else {
                $more = self::fit($heights, $at, $g['body_bottom'] - $top - self::GAP - self::CONTINUES);
                $take = max(1, min($more, $left - min(self::KEEP, $left)));
            }
            $pages[] = ['items' => array_slice($items, $at, $take), 'heights' => array_slice($heights, $at, $take)];
            $at     += $take;
        } while ($at < $total);

        return $pages;
    }

    /**
     * The pages' HTML for mPDF, joined by page breaks.
     *
     * @param array<string,mixed> $model InvoiceReceipt::model()
     * @param string              $logo  The logo file's path or URL, '' for none.
     */
    public static function html(array $model, callable $measure, string $logo): string
    {
        $g     = self::geometry($model, $measure);
        $pages = self::pages($model, $measure);
        $count = count($pages);
        $out   = [];
        foreach ($pages as $index => $page) {
            $out[] = self::page($model, $g, $page, $index + 1, $count, $logo, $measure);
        }

        return implode('<pagebreak />', $out);
    }

    /**
     * @param array<string,mixed> $model
     * @param array<string,int>   $g
     * @param array{items:list<array<string,string>>,heights:list<int>} $page
     */
    private static function page(array $model, array $g, array $page, int $number, int $count, string $logo, callable $measure): string
    {
        $rtl    = (bool) $model['rtl'];
        $first  = $number === 1;
        $last   = $number === $count;
        $x0     = (int) ((self::PAGE_W - self::CARD_W) / 2);
        $inner  = $x0 + self::INSET;
        $width  = self::CARD_W - 2 * self::INSET;
        $bottom = $g['card_bottom'];
        $head   = $first ? self::HEAD : self::HEAD_CONT;
        $out    = self::box($rtl, $x0, self::PAD, self::CARD_W, $bottom - self::PAD, sprintf('border:%s;border-radius:28px;', self::edge('1.5px', self::INDIGO)), '');
        $out   .= self::box($rtl, $x0, self::PAD, self::CARD_W, $head, sprintf('background:%s;border-radius:%s;', self::INDIGO, implode(' ', ['28px', '28px', '0', '0'])), '');
        $out   .= $first ? self::head($model, $rtl, $inner, $width, $logo) : self::headContinued($model, $rtl, $inner, $width);

        $y = self::PAD + $head + self::BODY_TOP;
        if ($first) {
            $out .= self::parties($model, $rtl, $inner, $y, $g['parties']);
            $y   += $g['parties'] + self::GAP;
            $out .= self::dates($model, $rtl, $inner, $y, $width, $measure);
            $y   += self::DATES + self::GAP;
        }
        $rows = self::TABLE_HEAD + array_sum($page['heights']);
        $out .= self::box($rtl, $inner, $y, $width, $rows, '', self::lines($page['items'], $rtl));

        $end = $bottom - self::BODY_BOT;
        if ($last) {
            $out .= self::panel($model, $rtl, $inner, $end - $g['panel'], $width, $g['panel'], $measure);
        } else {
            /* translators: %s: the next page's number */
            $more = self::run(__('Continues on page %s', 'mizzey-site'), 700, self::iso((string) ($number + 1), 700));
            $out .= self::box($rtl, $inner, $end - self::CONTINUES, $width, self::CONTINUES, sprintf('border-top:%s;', self::edge('1px', self::RULE)), sprintf('<div style="padding-top:12px;font-size:13px;line-height:19px;color:%s;text-align:%s;">%s</div>', self::INDIGO, $rtl ? 'left' : 'right', $more));
        }

        return $out . self::foot($model, $rtl, $x0, $bottom, $number, $count);
    }

    /** @param array<string,mixed> $model */
    private static function head(array $model, bool $rtl, int $inner, int $width, string $logo): string
    {
        $out = '';
        if ($logo !== '') {
            $out .= self::box($rtl, $inner, self::PAD + 28, 200, 44, '', sprintf('<img src="%s" height="44" alt="%s" style="height:44px;" />', esc_url($logo), esc_attr__('Mizzey', 'mizzey-site')));
        }
        $order = sprintf(
            '<div style="font-size:13px;line-height:18px;letter-spacing:0.14em;">%s</div><div style="font-size:39px;line-height:48px;padding-top:2px;">%s %s</div>',
            self::run(mb_strtoupper(__('Invoice', 'mizzey-site')), 700),
            self::run(__('Order', 'mizzey-site'), 900),
            self::iso($model['order'], 900)
        );
        $out .= self::box($rtl, $inner, self::PAD + 92, $width - 200, 68, 'color:#ffffff;', $order);
        $end  = sprintf(
            '<div style="font-size:13px;line-height:20px;text-align:%s;">%s</div><div style="font-size:13px;line-height:20px;padding-top:2px;text-align:%s;">%s</div>',
            $rtl ? 'left' : 'right',
            self::iso($model['number'], 700),
            $rtl ? 'left' : 'right',
            self::run($model['issued'], 400)
        );

        return $out . self::box($rtl, $inner + $width - 200, self::PAD + 118, 200, 42, 'color:#ffffff;', $end);
    }

    /** @param array<string,mixed> $model */
    private static function headContinued(array $model, bool $rtl, int $inner, int $width): string
    {
        $start = sprintf(
            '<span style="font-size:20px;line-height:28px;">%s %s</span><span style="font-size:13px;line-height:28px;">%s%s</span>',
            self::run(__('Order', 'mizzey-site'), 900),
            self::iso($model['order'], 900),
            self::run(' · ', 400),
            self::run(__('continued', 'mizzey-site'), 400)
        );
        $out = self::box($rtl, $inner, self::PAD + 18, $width - 200, 28, 'color:#ffffff;', $start);

        return $out . self::box($rtl, $inner + $width - 200, self::PAD + 18, 200, 28, 'color:#ffffff;', sprintf('<div style="font-size:13px;line-height:28px;text-align:%s;">%s</div>', $rtl ? 'left' : 'right', self::iso($model['number'], 700)));
    }

    /** @param array<string,mixed> $model The seller and the customer side by side, each its own block. */
    private static function parties(array $model, bool $rtl, int $x, int $y, int $height): string
    {
        $out = '';
        foreach ([[__('Seller', 'mizzey-site'), $model['seller']], [__('Customer', 'mizzey-site'), $model['customer']]] as $i => [$label, $party]) {
            $cell = sprintf('<div style="font-size:12px;line-height:18px;color:%s;">%s</div>', self::MUTED, self::run($label, 500));
            if ($party['name'] !== '') {
                $cell .= sprintf('<div style="font-size:13px;line-height:20px;padding-top:2px;">%s</div>', self::run($party['name'], 700));
            }
            foreach ($party['lines'] as $line) {
                $cell .= sprintf('<div style="font-size:13px;line-height:20px;padding-top:2px;">%s</div>', self::segments($line));
            }
            $out .= self::box($rtl, $x + $i * (self::CARD_W - 2 * self::INSET - self::PARTY_W), $y, self::PARTY_W, $height, '', $cell);
        }

        return $out;
    }

    /** @param array<string,mixed> $model The dates between two fine rules, each label and date one block. */
    private static function dates(array $model, bool $rtl, int $x, int $y, int $width, callable $measure): string
    {
        $out = self::box($rtl, $x, $y, $width, self::DATES - 2, sprintf('border-top:%1$s;border-bottom:%1$s;', self::edge('1px', self::RULE)), '');
        foreach ([[__('Date of issue', 'mizzey-site'), $model['issued']], [__('Order date', 'mizzey-site'), $model['created']]] as [$label, $value]) {
            if ($value === '') {
                continue;
            }
            $w    = (int) ceil($measure($label . ' ', 13, 400) + $measure($value, 13, 500)) + self::SLACK;
            $out .= self::box($rtl, $x, $y + 12, $w, 20, '', sprintf('<div style="font-size:13px;line-height:20px;white-space:nowrap;text-align:%s;"><span style="color:%s;">%s</span>%s</div>', $rtl ? 'right' : 'left', self::MUTED, self::run($label . ' ', 400), self::run($value, 500)));
            $x   += $w + 32;
        }

        return $out;
    }

    /** @param list<array<string,string>> $items */
    private static function lines(array $items, bool $rtl): string
    {
        $side = $rtl ? 'right' : 'left';
        $cell = static function (int $col, string $style) use ($side): string {
            return sprintf('width:%dpx;padding:0;%s%s', self::COLS[$col], $col === 0 ? '' : sprintf('padding-%s:%dpx;', $side, self::COL_GAP), $style);
        };
        $head = '';
        foreach ([__('Item', 'mizzey-site'), __('Qty', 'mizzey-site'), __('Unit price', 'mizzey-site'), __('Amount', 'mizzey-site')] as $col => $label) {
            $head .= sprintf(
                '<td style="%spadding-top:8px;padding-bottom:8px;font-size:12px;line-height:18px;color:%s;">%s</td>',
                $cell($col, $col === 0 ? '' : 'text-align:right;'),
                self::MUTED,
                self::run($label, 500)
            );
        }
        $rows = '';
        foreach ($items as $item) {
            $name = sprintf('<div style="font-size:13px;line-height:20px;">%s</div>', self::run($item['name'], 500));
            if ($item['options'] !== '') {
                $name .= sprintf('<div style="font-size:12px;line-height:18px;color:%s;">%s</div>', self::MUTED, self::run($item['options'], 500));
            }
            $top   = sprintf('border-top:%s;padding-top:9px;padding-bottom:10px;vertical-align:top;font-size:13px;line-height:20px;', self::edge('1px', self::RULE));
            $rows .= sprintf(
                '<tr><td style="%s">%s</td><td style="%s">%s</td><td style="%s">%s</td><td style="%s">%s</td></tr>',
                $cell(0, $top),
                $name,
                $cell(1, $top . 'text-align:right;'),
                self::iso($item['qty'], 400),
                $cell(2, $top . 'text-align:right;white-space:nowrap;'),
                self::iso($item['unit'], 400),
                $cell(3, $top . 'text-align:right;white-space:nowrap;'),
                self::iso($item['amount'], 700)
            );
        }

        return sprintf('<table dir="%s" style="width:%dpx;border-collapse:collapse;"><tr>%s</tr>%s</table>', $rtl ? 'rtl' : 'ltr', self::CARD_W - 2 * self::INSET, $head, $rows);
    }

    /**
     * The totals panel: each label a block at the start, each amount right aligned in one column at the end, then the Total
     * under its Indigo rule and the payment pill.
     *
     * @param array<string,mixed> $model
     */
    private static function panel(array $model, bool $rtl, int $x0, int $top, int $width, int $height, callable $measure): string
    {
        $out   = self::box($rtl, $x0, $top, $width, $height, sprintf('background:%s;border-radius:20px;', self::PANEL), '');
        $x     = $x0 + 24;
        $w     = $width - 48;
        // One amount column, as wide as the widest amount (the Total), each amount right aligned in it (FR-005).
        $vw = (int) ceil($measure(strip_tags($model['total']), 31, 900));
        foreach (array_merge($model['rows'], $model['after']) as $line) {
            $vw = max($vw, (int) ceil($measure($line['value'], 13, 500)));
        }
        $vw   += self::SLACK;
        $value = $x + $w - $vw;
        $pair  = static function (string $label, string $amount, int $y, int $h, string $style) use ($rtl, $x, $w, $vw, $value): string {
            return self::box($rtl, $x, $y, $w - $vw - 12, $h, sprintf('text-align:%s;%s', $rtl ? 'right' : 'left', $style), $label)
                . self::box($rtl, $value, $y, $vw, $h, 'text-align:right;white-space:nowrap;' . $style, $amount);
        };
        $y = $top + 20;
        foreach ($model['rows'] as $i => $line) {
            $y   += $i === 0 ? 0 : 8;
            $out .= $pair(self::run($line['label'], 400), self::value($line['value'], 500), $y, 20, 'font-size:13px;line-height:20px;');
            $y   += 20;
        }
        $y   += 16;
        $out .= self::box($rtl, $x, $y, $w, 2, sprintf('background:%s;', self::INDIGO), '');
        $out .= self::box($rtl, $x, $y + 12 + 15, $w - $vw - 12, 24, sprintf('text-align:%s;font-size:16px;line-height:24px;', $rtl ? 'right' : 'left'), self::run(__('Total', 'mizzey-site'), 700));
        $out .= self::box($rtl, $value, $y + 12, $vw, 39, sprintf('text-align:right;white-space:nowrap;font-size:31px;line-height:39px;color:%s;', self::INDIGO), self::iso($model['total'], 900));
        $y   += 51 + 16;
        $out .= self::box($rtl, $x, $y, $w - $vw - 12, 32, sprintf('text-align:%s;font-size:13px;line-height:32px;color:%s;', $rtl ? 'right' : 'left', self::MUTED), self::run(__('Payment method', 'mizzey-site'), 400));
        $out .= self::pill($model['payment'], $rtl, $x + $w, $y, $measure);
        $y   += 32;
        foreach ($model['after'] as $line) {
            $out .= $pair(self::run($line['label'], 400), self::value($line['value'], 500), $y + 8, 20, 'font-size:13px;line-height:20px;');
            $y   += 28;
        }

        return $out;
    }

    /**
     * The payment pill, ending at $end: a tick only once the payment is confirmed (FR-009).
     *
     * @param array{label:string,tick:bool} $payment
     */
    private static function pill(array $payment, bool $rtl, int $end, int $y, callable $measure): string
    {
        $tick  = $payment['tick'] ? sprintf('<img src="data:image/svg+xml;base64,%s" width="16" height="16" style="width:16px;height:16px;vertical-align:middle;" alt="" /> ', base64_encode(sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="%s" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>', self::INDIGO))) : '';
        $width = (int) ceil($measure($payment['label'], 13, 700)) + 24 + 3 + ($payment['tick'] ? 22 : 0) + self::SLACK;

        return self::box(
            $rtl,
            $end - $width,
            $y,
            $width,
            29,
            sprintf('border:%s;border-radius:16px;text-align:center;white-space:nowrap;font-size:13px;line-height:29px;color:%s;', self::edge('1.5px', self::INDIGO), self::INDIGO),
            $tick . self::run($payment['label'], 700)
        );
    }

    /** @param array<string,mixed> $model */
    private static function foot(array $model, bool $rtl, int $x0, int $bottom, int $number, int $count): string
    {
        /* translators: 1: this page's number, 2: the number of pages */
        $page = self::run(__('Page %1$s of %2$s', 'mizzey-site'), 400, self::iso((string) $number, 400), self::iso((string) $count, 400));
        $html = sprintf(
            '<table dir="%s" style="width:%dpx;border-collapse:collapse;border-top:%s;"><tr><td style="padding:0;padding-top:14px;width:%dpx;vertical-align:bottom;font-size:12px;line-height:18px;color:%s;">%s</td><td style="padding:0;padding-top:14px;vertical-align:bottom;white-space:nowrap;text-align:%s;font-size:12px;line-height:18px;color:%s;">%s</td></tr></table>',
            $rtl ? 'rtl' : 'ltr',
            self::CARD_W,
            self::edge('1px', self::RULE),
            self::NOTE_W,
            self::INK,
            nl2br(self::run($model['note'], 400)),
            $rtl ? 'left' : 'right',
            self::INK,
            $page
        );

        return self::box($rtl, $x0, $bottom + 16, self::CARD_W, self::PAGE_H - self::PAD - $bottom - 16, '', $html);
    }

    /** A solid border of the width and colour, built from parts so no style text reads as a sentence. */
    private static function edge(string $width, string $colour): string
    {
        return implode(' ', [$width, 'solid', $colour]);
    }

    /** A block at the board's position, mirrored for Arabic; overflow visible stops mPDF resizing its text to the box. */
    private static function box(bool $rtl, int $x, int $y, int $w, int $h, string $style, string $inner): string
    {
        $left = $rtl ? self::PAGE_W - $x - $w : $x;

        return sprintf('<div dir="%s" style="position:fixed;overflow:visible;left:%dpx;top:%dpx;width:%dpx;height:%dpx;text-align:%s;%s">%s</div>', $rtl ? 'rtl' : 'ltr', $left, $y, $w, $h, $rtl ? 'right' : 'left', $style, $inner);
    }

    /** @param list<array{0:string,1:bool}> $line Text, each part isolated left to right when it is a code. */
    private static function segments(array $line): string
    {
        return implode('', array_map(static fn (array $part): string => $part[1] ? self::iso($part[0], 400) : self::run($part[0], 400), $line));
    }

    /** A money value or a word such as Free. */
    private static function value(string $value, int $weight): string
    {
        return preg_match('/\d/', $value) === 1 ? self::iso($value, $weight) : self::run($value, $weight);
    }

    /** Western digits, a code, an email or an amount kept left to right inside either direction (FR-005); mPDF has no glyph for the isolate marks. */
    private static function iso(string $text, int $weight): string
    {
        return '<bdo dir="ltr">' . self::run($text, $weight) . '</bdo>';
    }

    /**
     * A text escaped and set in the weight, each run in its family. A template's %s placeholders take the extra parts,
     * already marked up, after the template's own runs are set.
     */
    private static function run(string $text, int $weight, string ...$parts): string
    {
        $out = '';
        foreach (self::runs($text) as [$part, $arabic]) {
            $out .= sprintf('<span style="font-family:%s;">%s</span>', self::family($weight, $arabic), esc_html($part));
        }

        return $parts === [] ? $out : vsprintf($out, $parts);
    }

    /**
     * A text cut into runs of Arabic and of everything else, the spaces between Arabic words kept with them.
     *
     * @return list<array{0:string,1:bool}> Each run and whether it is Arabic.
     */
    public static function runs(string $text): array
    {
        $runs = [];
        foreach (preg_split('/([' . self::ARABIC . ']+(?:\s+[' . self::ARABIC . ']+)*)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $runs[] = [$part, preg_match('/[' . self::ARABIC . ']/u', $part) === 1];
        }

        return $runs;
    }

    /** The font family of a weight: Inter at 400, 500, 700 or 900; Tajawal at 400, 500 or 900, its 500 standing for 700. */
    public static function family(int $weight, bool $arabic): string
    {
        if ($arabic) {
            return 'tajawal' . ($weight >= 900 ? 900 : ($weight >= 500 ? 500 : 400));
        }

        return 'inter' . ($weight >= 900 ? 900 : ($weight >= 700 ? 700 : ($weight >= 500 ? 500 : 400)));
    }

    /** @param list<int> $heights The number of lines from $at whose heights fit in $room. */
    private static function fit(array $heights, int $at, int $room): int
    {
        $n = 0;
        for ($i = $at, $c = count($heights); $i < $c && $room >= $heights[$i]; $i++) {
            $room -= $heights[$i];
            $n++;
        }

        return $n;
    }

    /**
     * The heights and positions every page shares.
     *
     * @param array<string,mixed> $model
     * @return array{parties:int,panel:int,card_bottom:int,body_bottom:int,rows_first:int,rows_cont:int}
     */
    private static function geometry(array $model, callable $measure): array
    {
        $party = 0;
        foreach ([$model['seller'], $model['customer']] as $p) {
            // The label, then each block 2 px below the last, 20 px a line: the seller as drawn is 18 + 5 x 2 + 6 x 20 = 148.
            $height = 18 + ($p['name'] !== '' ? 2 + 20 * self::wrap($p['name'], self::PARTY_W, 13, 700, $measure) : 0);
            foreach ($p['lines'] as $line) {
                $height += 2 + 20 * self::wrap(implode('', array_column($line, 0)), self::PARTY_W, 13, 400, $measure);
            }
            $party = max($party, $height);
        }
        $rows  = count($model['rows']);
        $after = count($model['after']);
        $panel = 40 + 20 * $rows + 59 + 40 + 20 * $after + 8 * ($rows + 1 + $after);
        $note  = $model['note'] === '' ? 0 : 18 * array_sum(array_map(static fn (string $l): int => self::wrap($l, self::NOTE_W, 12, 400, $measure), preg_split('/\R/', $model['note']) ?: []));
        $foot  = 16 + 14 + max(self::NOTE_MIN, $note);
        $card  = self::PAGE_H - self::PAD - $foot;

        return [
            'parties'     => $party,
            'panel'       => $panel,
            'card_bottom' => $card,
            'body_bottom' => $card - self::BODY_BOT,
            'rows_first'  => self::PAD + self::HEAD + self::BODY_TOP + $party + self::GAP + self::DATES + self::GAP + self::TABLE_HEAD,
            'rows_cont'   => self::PAD + self::HEAD_CONT + self::BODY_TOP + self::TABLE_HEAD,
        ];
    }

    /** @param array<string,string> $item A line's height: its wrapped name and options and padding, the rule taking a px of the top padding as drawn. */
    private static function rowHeight(array $item, callable $measure): int
    {
        $name    = self::wrap($item['name'], self::COLS[0], 13, 500, $measure);
        $options = $item['options'] === '' ? 0 : self::wrap($item['options'], self::COLS[0], 12, 500, $measure);

        return 20 + 20 * $name + 18 * $options;
    }

    /**
     * The number of lines a text takes at a width, wrapped at spaces, a long word broken. The measure is mPDF's own, so
     * the whole width counts, as mPDF breaks the line: the board's seller name fills its 262 px column to 261.
     */
    private static function wrap(string $text, int $width, float $size, int $weight, callable $measure): int
    {
        $room  = $width;
        $lines = 1;
        $line  = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line === '' || (float) $measure($try, $size, $weight) <= $room) {
                $line = $try;
            } else {
                $lines++;
                $line = $word;
            }
            while ((float) $measure($line, $size, $weight) > $room && mb_strlen($line) > 1) {
                $cut = mb_strlen($line);
                while ($cut > 1 && (float) $measure(mb_substr($line, 0, $cut), $size, $weight) > $room) {
                    $cut--;
                }
                $lines++;
                $line = mb_substr($line, $cut);
            }
        }

        return $lines;
    }
}
