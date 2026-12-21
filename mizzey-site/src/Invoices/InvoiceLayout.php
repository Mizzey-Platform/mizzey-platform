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
 * money ends at its column's end, as drawn (FR-005). mPDF drops line heights inside nested table cells and cannot
 * size a cell to its content, so the parties, dates and totals are fixed blocks too; only the lines are a table.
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
    private const HEAD       = 188;
    private const HEAD_CONT  = 66;
    private const BODY_TOP   = 24;
    private const BODY_BOT   = 28;
    private const MORE_BOT   = 27;
    private const GAP        = 20;
    private const DATES      = 44;
    private const TABLE_HEAD = 34;
    private const CONTINUES  = 32;
    private const KEEP       = 4;
    private const COLS       = [248, 60, 124, 124];
    private const PARTY_W    = 262;
    private const NOTE_W     = 520;
    private const NOTE_MIN   = 36;
    private const SLACK      = 4;

    private const INK    = '#1e1e1e';
    private const MUTED  = '#5b6480';
    private const INDIGO = '#263b73';
    private const RULE   = '#dce0e9';
    private const PANEL  = '#eef1fa';
    private const DOT    = '#ff6a4a';

    /** The receipt's own direction, set by html(): a text in it needs no isolate (run()). */
    private static string $flow = 'ltr';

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
                $more = self::fit($heights, $at, $g['card_bottom'] - self::MORE_BOT - $top - self::GAP - self::CONTINUES);
                // A first page whose parties leave no room for a line keeps none: the lines start on the next page.
                $take = $pages === [] && $more === 0 ? 0 : max(1, min($more, $left - min(self::KEEP, $left)));
            }
            $pages[] = ['items' => array_slice($items, $at, $take), 'heights' => array_slice($heights, $at, $take)];
            $at     += $take;
        } while ($at < $total);
        // Lines too tall to share their page with the totals panel (one line with a long name, say) leave the panel to a
        // continued page of its own, rather than run under it.
        $top = count($pages) === 1 ? $g['rows_first'] : $g['rows_cont'];
        if (array_sum($pages[count($pages) - 1]['heights']) > $g['body_bottom'] - $top - self::GAP - $g['panel']) {
            $pages[] = ['items' => [], 'heights' => []];
        }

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
        self::$flow = empty($model['rtl']) ? 'ltr' : 'rtl';
        $g          = self::geometry($model, $measure);
        $pages      = self::pages($model, $measure);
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
        $head   = $first ? self::HEAD : self::HEAD_CONT;
        // The rows ($y below) and, on the last page, the panel after them decide where the card ends; a page that
        // continues keeps the card to the page foot.
        $bottom = $last ? self::lastBottom($g, $page, $first) : $g['card_bottom'];
        // The outline is drawn outside the card, as the board's ring: mPDF adds the border to the box, so it starts 1.5 px out,
        // and in Arabic, where the box is mirrored by its width without the border, 1.5 px in from the other side.
        $out    = self::box($rtl, $x0 + ($rtl ? 1.5 : -1.5), self::PAD - 1.5, self::CARD_W, $bottom - self::PAD, sprintf('border:%s;border-radius:29.5px;', self::edge('1.5px', self::INDIGO)), '');
        $out   .= self::box($rtl, $x0, self::PAD, self::CARD_W, $head, sprintf('background:%s;border-radius:%s;', self::INDIGO, implode(' ', ['28px', '28px', '0', '0'])), '');
        $out   .= $first ? self::head($model, $rtl, $inner, $width, $logo) : self::headContinued($model, $rtl, $inner, $width);

        $y = self::PAD + $head + self::BODY_TOP;
        if ($first) {
            $out .= self::parties($model, $rtl, $inner, $y, $g['parties']);
            $y   += $g['parties'] + self::GAP;
            $out .= self::dates($model, $rtl, $inner, $y, $width, $measure);
            $y   += self::DATES + self::GAP;
        }
        if ($page['items'] !== []) {
            $out .= self::box($rtl, $inner, $y, $width, self::TABLE_HEAD + array_sum($page['heights']), '', self::lines($page['items'], $rtl, $measure));
        }

        if ($last) {
            $out .= self::panel($model, $rtl, $inner, $bottom - self::BODY_BOT - $g['panel'], $width, $g['panel'], $measure);
        } else {
            /* translators: %s: the next page's number */
            $more = self::run(__('Continues on page %s', 'mizzey-site'), 700, self::iso((string) ($number + 1), 700));
            $out .= self::box($rtl, $inner, $bottom - self::MORE_BOT - self::CONTINUES, $width, self::CONTINUES, sprintf('border-top:%s;', self::edge('1px', self::RULE)), sprintf('<div style="padding-top:12px;font-size:13px;line-height:19px;color:%s;text-align:%s;">%s</div>', self::INDIGO, $rtl ? 'left' : 'right', $more));
        }

        // The page foot keeps its place at the page's foot on every page, as drawn.
        return $out . self::foot($model, $rtl, $x0, $g['card_bottom'], $number, $count);
    }

    /**
     * The last page's card foot. Owner's ruling, 21 December 2026, departing from C1-Invoice's panel pinned to the card
     * foot: the totals panel follows the last line after the card body's 20 px section gap (GAP, the board's flex gap
     * between the parties, the dates and the lines), and the card ends its 28 px bottom padding (BODY_BOT) after the
     * panel. Without lines on the page the panel takes the lines' place. pages() keeps the panel within the card foot, so
     * this never passes it.
     *
     * @param array<string,int> $g
     * @param array{items:list<array<string,string>>,heights:list<int>} $page
     */
    private static function lastBottom(array $g, array $page, bool $first): int
    {
        // Where the lines' table starts: after the dates and their gap on the first page, at the body's top after.
        $top = $first ? $g['rows_first'] - self::TABLE_HEAD : self::PAD + self::HEAD_CONT + self::BODY_TOP;
        if ($page['items'] !== []) {
            $top += self::TABLE_HEAD + array_sum($page['heights']) + self::GAP;
        }

        return min($g['card_bottom'], $top + $g['panel'] + self::BODY_BOT);
    }

    /** @param array<string,mixed> $model */
    private static function head(array $model, bool $rtl, int $inner, int $width, string $logo): string
    {
        $out = '';
        if ($logo !== '') {
            $out .= self::box($rtl, $inner, self::PAD + 28, 200, 44, '', sprintf('<img src="%s" height="44" alt="%s" style="height:44px;" />', esc_attr($logo), esc_attr__('Mizzey', 'mizzey-site')));
        }
        // The board's Persimmon dot at the head's other end, its top at the logo's: 22 by 20, a little flatter below.
        $out .= self::box($rtl, $inner + $width - 22, self::PAD + 28, 22, 20, sprintf('background:%s;border-radius:%s;', self::DOT, implode(' ', ['11px', '11px', '10.12px', '10.12px', '/', '10px', '10px', '9.2px', '9.2px'])), '');
        // The Latin label is tracked 0.14em as drawn; Arabic letters join, so they are never spaced.
        $order = sprintf(
            '<div style="font-size:13px;line-height:18px;%s">%s</div><div style="font-size:39px;line-height:48px;padding-top:2px;">%s %s</div>',
            $rtl ? '' : 'letter-spacing:0.14em;',
            self::run(mb_strtoupper(__('Invoice', 'mizzey-site')), 700),
            self::run(self::order(), 900),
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
            self::run(self::order(), 900),
            self::iso($model['order'], 900),
            self::run(' · ', 500),
            self::run(__('continued', 'mizzey-site'), 500)
        );
        $out = self::box($rtl, $inner, self::PAD + 18, $width - 200, 28, 'color:#ffffff;', $start);

        return $out . self::box($rtl, $inner + $width - 200, self::PAD + 18, 200, 28, 'color:#ffffff;', sprintf('<div style="font-size:13px;line-height:28px;text-align:%s;">%s</div>', $rtl ? 'left' : 'right', self::iso($model['number'], 700)));
    }

    /** The word before the order number: an order, not the sort order the shop's lists call "Order". */
    private static function order(): string
    {
        return _x('Order', 'invoice', 'mizzey-site');
    }

    /**
     * The seller and the customer side by side, each its own block. A seller with no detail set prints no block and no
     * label: the customer takes the start position (FR-009, empty settings are left off).
     *
     * @param array<string,mixed> $model
     */
    private static function parties(array $model, bool $rtl, int $x, int $y, int $height): string
    {
        $out     = '';
        $parties = [[__('Customer', 'mizzey-site'), $model['customer']]];
        if ($model['seller']['name'] !== '' || $model['seller']['lines'] !== []) {
            array_unshift($parties, [__('Seller', 'mizzey-site'), $model['seller']]);
        }
        foreach ($parties as $i => [$label, $party]) {
            $cell = sprintf('<div style="font-size:12px;line-height:18px;color:%s;">%s</div>', self::MUTED, self::run($label, 500));
            if ($party['name'] !== '') {
                $cell .= sprintf('<div style="font-size:13px;line-height:20px;padding-top:2px;">%s</div>', self::run($party['name'], 700));
            }
            foreach ($party['lines'] as $line) {
                $cell .= sprintf('<div style="font-size:13px;line-height:20px;padding-top:2px;">%s</div>', self::segments($line, $rtl));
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

    /**
     * The lines, in the board's fixed columns (248, 60, 124 and 124 px, 556 in all), the figures at each column's end.
     * Names and options are broken where wrap() breaks them, so a word longer than its cell never makes mPDF shrink the
     * table.
     *
     * @param list<array<string,string>> $items
     */
    private static function lines(array $items, bool $rtl, callable $measure): string
    {
        $end  = $rtl ? 'left' : 'right';
        $cell = static fn (int $col, string $style): string => sprintf('width:%dpx;padding:0;%s', self::COLS[$col], $style);
        $head = '';
        foreach ([__('Item', 'mizzey-site'), __('Qty', 'mizzey-site'), __('Unit price', 'mizzey-site'), __('Amount', 'mizzey-site')] as $col => $label) {
            $head .= sprintf(
                '<td style="%spadding-top:8px;padding-bottom:8px;font-size:12px;line-height:18px;color:%s;">%s</td>',
                $cell($col, $col === 0 ? '' : sprintf('text-align:%s;', $end)),
                self::MUTED,
                self::run($label, 500)
            );
        }
        // mPDF sets every line of a cell at the cell's line height, whatever its blocks say, so the options line has a row of
        // its own at 18 px under the name's 20 px lines; the pair is one line of the order and never parted over pages.
        $broken = static fn (string $text, float $size): string => self::stack(self::broken($text, self::COLS[0], $size, 500, $measure), 500, self::direction($text));
        $rows   = '';
        foreach ($items as $item) {
            $options = $item['options'] !== '';
            $top     = sprintf('border-top:%s;padding-top:9px;padding-bottom:%dpx;vertical-align:top;font-size:13px;line-height:20px;', self::edge('1px', self::RULE), $options ? 0 : 10);
            $rows   .= sprintf(
                '<tr><td style="%s">%s</td><td style="%s">%s</td><td style="%s">%s</td><td style="%s">%s</td></tr>',
                $cell(0, $top),
                $broken($item['name'], 13),
                $cell(1, $top . sprintf('text-align:%s;', $end)),
                self::iso($item['qty'], 400),
                $cell(2, $top . sprintf('text-align:%s;white-space:nowrap;', $end)),
                self::value($item['unit'], 400),
                $cell(3, $top . sprintf('text-align:%s;white-space:nowrap;', $end)),
                self::value($item['amount'], 700)
            );
            if ($options) {
                $rows .= sprintf(
                    '<tr><td style="%s">%s</td><td colspan="3" style="padding:0;"></td></tr>',
                    $cell(0, sprintf('padding-bottom:10px;vertical-align:top;font-size:12px;line-height:18px;color:%s;', self::MUTED)),
                    $broken($item['options'], 12)
                );
            }
        }

        return sprintf('<table dir="%s" style="width:%dpx;border-collapse:collapse;"><tr>%s</tr>%s</table>', $rtl ? 'rtl' : 'ltr', self::CARD_W - 2 * self::INSET, $head, $rows);
    }

    /**
     * The totals panel: each label a block at the start, each amount ending at the panel's end, then the Total
     * under its Indigo rule and the payment pill.
     *
     * @param array<string,mixed> $model
     */
    private static function panel(array $model, bool $rtl, int $x0, int $top, int $width, int $height, callable $measure): string
    {
        $out   = self::box($rtl, $x0, $top, $width, $height, sprintf('background:%s;border-radius:20px;', self::PANEL), '');
        $x     = $x0 + 24;
        $w     = $width - 48;
        $vw    = self::amountWidth($model, $measure);
        $value = $x + $w - $vw;
        $end   = $rtl ? 'left' : 'right';
        $pair  = static function (string $label, string $amount, int $y, int $h, string $style) use ($rtl, $x, $w, $vw, $value, $end): string {
            return self::box($rtl, $x, $y, $w - $vw - 12, $h, sprintf('text-align:%s;%s', $rtl ? 'right' : 'left', $style), $label)
                . self::box($rtl, $value, $y, $vw, $h, sprintf('text-align:%s;white-space:nowrap;', $end) . $style, $amount);
        };
        // A label longer than its column wraps and takes its full height; its amount stays on its first line.
        $label = static fn (string $text): array => self::labelLines($text, $model, $measure);
        $y     = $top + 20;
        foreach ($model['rows'] as $i => $line) {
            $y    += $i === 0 ? 0 : 8;
            $lines = $label($line['label']);
            $out  .= $pair(self::stack($lines, 400, self::direction($line['label'])), self::value($line['value'], 500), $y, 20 * count($lines), 'font-size:13px;line-height:20px;');
            $y    += 20 * count($lines);
        }
        $y   += 16;
        $out .= self::box($rtl, $x, $y, $w, 2, sprintf('background:%s;', self::INDIGO), '');
        $out .= self::box($rtl, $x, $y + 12 + 15, $w - $vw - 12, 24, sprintf('text-align:%s;font-size:16px;line-height:24px;', $rtl ? 'right' : 'left'), self::run(__('Total', 'mizzey-site'), 700));
        $out .= self::box($rtl, $value, $y + 12, $vw, 39, sprintf('text-align:%s;white-space:nowrap;font-size:31px;line-height:39px;color:%s;', $end, self::INDIGO), self::value($model['total'], 900));
        $y   += 51 + 16;
        $out .= self::box($rtl, $x, $y, $w - $vw - 12, 32, sprintf('text-align:%s;font-size:13px;line-height:32px;color:%s;', $rtl ? 'right' : 'left', self::MUTED), self::run(__('Payment method', 'mizzey-site'), 400));
        $out .= self::pill($model['payment'], $rtl, $x + $w, $y, $w - (int) ceil($measure(__('Payment method', 'mizzey-site'), 13, 400)) - 16, $measure);
        $y   += 32;
        foreach ($model['after'] as $line) {
            $lines = $label($line['label']);
            $out  .= $pair(self::stack($lines, 400, self::direction($line['label'])), self::value($line['value'], 500), $y + 8, 20 * count($lines), 'font-size:13px;line-height:20px;');
            $y    += 8 + 20 * count($lines);
        }

        return $out;
    }

    /**
     * The payment pill, ending at $end, 32 px high with its 1.5 px edge: 12 px in from each side, then a 16 px tick and an
     * 8 px gap before the text (after it in Arabic, where the tick leads on the right), the tick only once the payment is
     * confirmed (FR-008). As drawn it is the text plus 48 px with the tick, 126 px for "Paid by card". A title longer than
     * $room, the space the "Payment method" label leaves, is cut with an ellipsis inside the pill.
     *
     * @param array{label:string,tick:bool} $payment
     */
    private static function pill(array $payment, bool $rtl, int $end, int $y, int $room, callable $measure): string
    {
        // The board's tick: a stroke of 2 in a 24 box, set at 16 px.
        $tick  = $payment['tick'] ? sprintf('<img src="data:image/svg+xml;base64,%s" width="16" height="16" style="width:16px;height:16px;vertical-align:middle;margin-%s:8px;" alt="" />', base64_encode(sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="%s" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>', self::INDIGO)), $rtl ? 'left' : 'right') : '';
        $label = self::cut($payment['label'], $room - 24 - ($payment['tick'] ? 24 : 0), 13, 700, $measure);
        $outer = $measure($label, 13, 700) + 24 + ($payment['tick'] ? 24 : 0);
        $width = (int) floor($outer - 3);

        return self::box(
            $rtl,
            $end - $width - ($rtl ? 0 : 3),
            $y,
            $width,
            29,
            sprintf('border:%s;border-radius:16px;text-align:center;white-space:nowrap;font-size:13px;line-height:29px;color:%s;', self::edge('1.5px', self::INDIGO), self::INDIGO),
            $tick . self::run($label, 700)
        );
    }

    /** A text cut at a word with an ellipsis so it fits $room, whole when it fits. */
    private static function cut(string $text, int $room, float $size, int $weight, callable $measure): string
    {
        if ((float) $measure($text, $size, $weight) <= $room) {
            return $text;
        }

        return rtrim(self::broken($text, max(1, (int) floor($room - (float) $measure('…', $size, $weight))), $size, $weight, $measure)[0], " \t,.·") . '…';
    }

    /** @param array<string,mixed> $model */
    private static function foot(array $model, bool $rtl, int $x0, int $bottom, int $number, int $count): string
    {
        /* translators: 1: this page's number, 2: the number of pages */
        $page = self::run(__('Page %1$s of %2$s', 'mizzey-site'), 400, self::iso((string) $number, 400), self::iso((string) $count, 400));
        $html = sprintf(
            '<table dir="%s" style="width:%dpx;border-collapse:collapse;border-top:%s;"><tr><td style="padding:0;padding-top:14px;width:%dpx;vertical-align:bottom;font-size:12px;line-height:18px;color:%s;">%s</td><td style="padding:0;padding-top:14px;vertical-align:bottom;white-space:nowrap;text-align:%s;font-size:12px;line-height:18px;color:%s;">%s</td></tr></table>',
            $rtl ? 'rtl' : 'ltr',
            self::PAGE_W - 2 * self::PAD,
            self::edge('1px', self::RULE),
            self::NOTE_W,
            self::INK,
            nl2br(self::run($model['note'], 400)),
            $rtl ? 'left' : 'right',
            self::INK,
            $page
        );

        // The foot spans the page's padding, 40 to 754, as drawn.
        return self::box($rtl, self::PAD, $bottom + 16, self::PAGE_W - 2 * self::PAD, self::PAGE_H - self::PAD - $bottom - 16, '', $html);
    }

    /** A solid border of the width and colour, built from parts so no style text reads as a sentence. */
    private static function edge(string $width, string $colour): string
    {
        return implode(' ', [$width, 'solid', $colour]);
    }

    /**
     * A block at the board's position, mirrored for Arabic; overflow visible stops mPDF resizing its text to the box. mPDF
     * does not reorder the text of a fixed block itself, so Arabic content sits in an inner right-to-left block: there the
     * words read from the right and each left-to-right part (bdo) keeps its place in the sentence.
     */
    private static function box(bool $rtl, float $x, float $y, int $w, int $h, string $style, string $inner): string
    {
        $left  = $rtl ? self::PAGE_W - $x - $w : $x;
        $inner = $rtl && $inner !== '' ? '<div dir="rtl">' . $inner . '</div>' : $inner;

        return sprintf('<div dir="%s" style="position:fixed;overflow:visible;left:%spx;top:%spx;width:%dpx;height:%dpx;text-align:%s;%s">%s</div>', $rtl ? 'rtl' : 'ltr', round($left, 2), round($y, 2), $w, $h, $rtl ? 'right' : 'left', $style, $inner);
    }

    /**
     * @param list<array{0:string,1:bool}> $line Text, each part isolated left to right when it is a code. In Arabic a
     *   separator between two codes only (an email and a phone) would join them into one left to right run, so it is
     *   held right to left (U+200F each side): the email stands first, on the right, and a broken line keeps it on top.
     */
    private static function segments(array $line, bool $rtl): string
    {
        $mark = $rtl && preg_match('/[' . self::ARABIC . ']/u', implode('', array_column($line, 0))) !== 1 ? "\u{200F}" : '';

        return implode('', array_map(static fn (array $part): string => $part[1] ? self::iso($part[0], 400) : self::run($mark . $part[0] . $mark, 400), $line));
    }

    /**
     * A money value or a word such as Free. Only the figures are held left to right: an Arabic unit stays in the sentence,
     * so "ج.م" reads after the figures, on their left, as the site and the board show it.
     */
    private static function value(string $value, int $weight): string
    {
        if (preg_match('/\d/', $value) !== 1) {
            return self::run($value, $weight);
        }
        // The space between the figures and an Arabic unit stays outside the isolated figures, so it stands between them.
        $out = '';
        foreach (self::runs($value) as [$part, $arabic]) {
            if ($arabic) {
                $out .= self::run($part, $weight);
                continue;
            }
            preg_match('/^([\s\x{00A0}]*)(.*?)([\s\x{00A0}]*)$/us', $part, $m);
            $out .= ($m[1] !== '' ? self::run($m[1], $weight) : '') . ($m[2] !== '' ? self::iso($m[2], $weight) : '') . ($m[3] !== '' ? self::run($m[3], $weight) : '');
        }

        return $out;
    }

    /** Western digits, a code, an email or an amount kept left to right inside either direction (FR-005); mPDF has no glyph for the isolate marks. */
    private static function iso(string $text, int $weight): string
    {
        return '<bdo dir="ltr">' . self::spans($text, $weight, false) . '</bdo>';
    }

    /**
     * A text escaped and set in the weight, each run in its family, isolated in its own direction (direction()): a Latin
     * address or name on an Arabic receipt reads left to right whole, its full stop and brackets where they are written,
     * and an Arabic name on an English one right to left. A template's %s placeholders take the extra parts, already
     * marked up, after the template's own runs are set.
     */
    private static function run(string $text, int $weight, string ...$parts): string
    {
        $out = self::spans($text, $weight, $parts === []);

        return self::isolate($parts === [] ? $out : vsprintf($out, $parts), self::direction($text));
    }

    /** @param list<string> $lines A text's broken lines, each isolated in the whole text's direction. */
    private static function stack(array $lines, int $weight, string $direction): string
    {
        return implode('<br />', array_map(static fn (string $line): string => self::isolate(self::spans($line, $weight, true), $direction), $lines));
    }

    /**
     * The runs of a text, each in its family. In an Arabic text a figure, a rate such as "14%" say, is held left to right
     * as drawn (never "%14"); a template's placeholders are left whole.
     */
    private static function spans(string $text, int $weight, bool $figures): string
    {
        $arabic = $figures && preg_match('/[' . self::ARABIC . ']/u', $text) === 1;
        $out    = '';
        foreach (self::runs($text) as [$part, $isArabic]) {
            $html = esc_html($part);
            if ($arabic && ! $isArabic) {
                $html = '';
                foreach (preg_split('/(\d+(?:[.,]\d+)*%?)/', $part, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $i => $piece) {
                    $html .= $i % 2 === 1 ? '<bdi dir="ltr">' . esc_html($piece) . '</bdi>' : esc_html($piece);
                }
            }
            $out .= sprintf('<span style="font-family:%s;">%s</span>', self::family($weight, $isArabic), $html);
        }

        return $out;
    }

    /** A text's own direction: right to left when it holds Arabic, left to right when it holds other letters, else none. */
    private static function direction(string $text): string
    {
        if (preg_match('/[' . self::ARABIC . ']/u', $text) === 1) {
            return 'rtl';
        }

        return preg_match('/\p{L}/u', $text) === 1 ? 'ltr' : '';
    }

    /**
     * Marked-up text isolated in a direction (mPDF sets the isolate itself), or as it is in the receipt's own direction or
     * with none: only a text against the receipt's direction needs it, and the isolate's marks are left out of the rest.
     */
    private static function isolate(string $html, string $direction): string
    {
        return $direction === '' || $direction === self::$flow ? $html : sprintf('<bdi dir="%s">%s</bdi>', $direction, $html);
    }

    /**
     * A text cut into runs of Arabic and of everything else, the spaces between Arabic words kept with them, and the dots
     * of an abbreviation such as "ج.م".
     *
     * @return list<array{0:string,1:bool}> Each run and whether it is Arabic.
     */
    public static function runs(string $text): array
    {
        $runs = [];
        foreach (preg_split('/([' . self::ARABIC . ']+(?:(?:\s+|\.)[' . self::ARABIC . ']+)*)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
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
        $high  = static fn (array $list): int => 20 * array_sum(array_map(static fn (array $line): int => count(self::labelLines($line['label'], $model, $measure)), $list));
        $panel = 40 + $high($model['rows']) + 59 + 40 + $high($model['after']) + 8 * ($rows + 1 + $after);
        $note  = $model['note'] === '' ? 0 : 18 * array_sum(array_map(static fn (string $l): int => self::wrap($l, self::NOTE_W, 12, 400, $measure), preg_split('/\R/u', $model['note']) ?: []));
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

    /**
     * The totals' amount column, as wide as the widest amount (the Total), each amount at the column's end as drawn: the
     * right in English, the left in Arabic, where "ج.م" leads the figures (FR-005).
     *
     * @param array<string,mixed> $model
     */
    private static function amountWidth(array $model, callable $measure): int
    {
        $vw = (int) ceil($measure(strip_tags($model['total']), 31, 900));
        foreach (array_merge($model['rows'], $model['after']) as $line) {
            $vw = max($vw, (int) ceil($measure($line['value'], 13, 500)));
        }

        return $vw + self::SLACK;
    }

    /**
     * A totals label's lines in the column its amount leaves (the panel's 508 px less the amount column and a 12 px gap).
     *
     * @param array<string,mixed> $model
     * @return list<string>
     */
    private static function labelLines(string $label, array $model, callable $measure): array
    {
        return self::broken($label, self::CARD_W - 2 * self::INSET - 48 - self::amountWidth($model, $measure) - 12, 13, 400, $measure);
    }

    /** @param array<string,string> $item A line's height: its wrapped name and options and padding, the rule taking a px of the top padding as drawn. */
    private static function rowHeight(array $item, callable $measure): int
    {
        $name    = self::wrap($item['name'], self::COLS[0], 13, 500, $measure);
        $options = $item['options'] === '' ? 0 : self::wrap($item['options'], self::COLS[0], 12, 500, $measure);

        return 20 + 20 * $name + 18 * $options;
    }

    /** The number of lines a text takes at a width, as broken(). */
    private static function wrap(string $text, int $width, float $size, int $weight, callable $measure): int
    {
        return count(self::broken($text, $width, $size, $weight, $measure));
    }

    /**
     * A text's lines at a width, wrapped at spaces, a word longer than the width cut where it fills a line. The measure is
     * mPDF's own, so the whole width counts, as mPDF breaks the line: the board's seller name fills its 262 px column to
     * 261. A long word is cut by the width of each of its characters, each measured once, so a long text costs no more
     * than its length.
     *
     * @return list<string>
     */
    public static function broken(string $text, int $width, float $size, int $weight, callable $measure): array
    {
        $lines = [];
        $line  = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($line === '' || (float) $measure($try, $size, $weight) <= $width) {
                $line = $try;
            } else {
                $lines[] = $line;
                $line    = $word;
            }
            if ((float) $measure($line, $size, $weight) <= $width) {
                continue;
            }
            $chunk = '';
            $room  = 0.0;
            foreach (mb_str_split($line) as $char) {
                $w = (float) $measure($char, $size, $weight);
                if ($chunk !== '' && $room + $w > $width) {
                    $lines[] = $chunk;
                    $chunk   = '';
                    $room    = 0.0;
                }
                $chunk .= $char;
                $room  += $w;
            }
            $line = $chunk;
        }
        $lines[] = $line;

        return $lines;
    }
}
