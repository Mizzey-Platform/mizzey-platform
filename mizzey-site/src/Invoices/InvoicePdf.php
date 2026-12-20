<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Invoices;

defined('ABSPATH') || exit;

/**
 * The invoice as a PDF file (ADM-92, ACCT-12), rendered by mPDF, the library bundled in `lib/` (D-24: a library inside
 * our own code, not a plugin), with DejaVu Sans, whose OpenType layout shapes Arabic. The library is loaded only here,
 * when an invoice is made. mPDF reads no remote resources: the only image is the logo, read from this plugin's files.
 * The invoice is the A4 receipt card of C1-Invoice (spec 077): its blocks are placed in px at 96 dpi on a page with no
 * margins, and its names are wrapped with mPDF's own measure of the font.
 *
 * See specs/023-invoice and specs/077-emails-invoice-as-drawn.
 */
final class InvoicePdf
{
    private const STYLE = 'body { font-family: dejavusans; font-size: 10pt; color: #1d1d1b; }
        h1 { font-size: 18pt; margin: 0 0 12pt; } h2 { font-size: 11pt; margin: 14pt 0 4pt; }
        table { border-collapse: collapse; } td, th { padding: 4pt 6pt; vertical-align: top; }
        .mizzey-invoice-lines { margin-top: 12pt; } .mizzey-invoice-lines th { background: #eef1f3; text-align: {start}; }
        .mizzey-invoice-lines td { border-bottom: 0.5pt solid #d9dde0; }
        .mizzey-invoice-totals { margin-top: 10pt; } .mizzey-invoice-amount { text-align: {end}; }
        .mizzey-invoice-note { margin-top: 16pt; font-size: 9pt; }';

    /** The PDF's bytes, or '' when the order has no invoice. */
    public static function bytes(\WC_Order $order): string
    {
        $number = InvoiceNumber::of((int) $order->get_id());
        if ($number === '') {
            return '';
        }
        $rtl  = InvoiceDocument::rtl($order);
        $mpdf = self::mpdf($rtl, ['margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0, 'dpi' => 96, 'img_dpi' => 96, 'shrink_tables_to_fit' => 0]);
        // A text's width in px at 96 dpi, from the font mPDF embeds.
        $measure = static function (string $text, float $size, bool $bold) use ($mpdf): float {
            $mpdf->SetFont('dejavusans', $bold ? 'B' : '', $size * 0.75);

            return (float) $mpdf->GetStringWidth($text) * 96 / 25.4;
        };
        $html = InvoiceDocument::html($order, $measure, dirname(__DIR__, 2) . '/assets/email/logo-white.png');
        $mpdf->SetTitle($number);
        $mpdf->WriteHTML('body { font-family: dejavusans; font-size: 13px; line-height: 20px; color: #1e1e1e; } table { border-collapse: collapse; } td { padding: 0; }', \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

        return (string) $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }

    /** @param array<string,mixed> $config */
    private static function mpdf(bool $rtl, array $config): \Mpdf\Mpdf
    {
        require_once dirname(__DIR__, 2) . '/lib/autoload.php';
        $temp = trailingslashit(get_temp_dir()) . 'mizzey-mpdf';
        wp_mkdir_p($temp);

        return new \Mpdf\Mpdf($config + [
            'mode'             => 'utf-8',
            'format'           => 'A4',
            'tempDir'          => $temp,
            'fontdata'         => ['dejavusans' => ['R' => 'DejaVuSans.ttf', 'B' => 'DejaVuSans-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font'     => 'dejavusans',
            'directionality'   => $rtl ? 'rtl' : 'ltr',
            'autoScriptToLang' => true,
            'autoLangToFont'   => false,
        ]);
    }

    /** A document's HTML as a PDF, with the invoice's font and styles: also the packing slip's (ADM-93, specs/030). */
    public static function render(string $html, string $title, bool $rtl): string
    {
        require_once dirname(__DIR__, 2) . '/lib/autoload.php';
        $temp = trailingslashit(get_temp_dir()) . 'mizzey-mpdf';
        wp_mkdir_p($temp);
        $mpdf = new \Mpdf\Mpdf([
            'mode'             => 'utf-8',
            'format'           => 'A4',
            'tempDir'          => $temp,
            'fontdata'         => ['dejavusans' => ['R' => 'DejaVuSans.ttf', 'B' => 'DejaVuSans-Bold.ttf', 'useOTL' => 0xFF, 'useKashida' => 75]],
            'default_font'     => 'dejavusans',
            'directionality'   => $rtl ? 'rtl' : 'ltr',
            'autoScriptToLang' => true,
            'autoLangToFont'   => false,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->WriteHTML(str_replace(['{start}', '{end}'], $rtl ? ['right', 'left'] : ['left', 'right'], self::STYLE), \Mpdf\HTMLParserMode::HEADER_CSS);
        $mpdf->WriteHTML($html, \Mpdf\HTMLParserMode::HTML_BODY);

        return (string) $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
    }
}
