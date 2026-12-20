<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Invoices;

use MizzeySite\Emails\OrderLanguage;

defined('ABSPATH') || exit;

/**
 * An order's invoice as a document (ADM-92, ACCT-12), in the order's language and direction: the receipt card of
 * C1-Invoice, its facts read by InvoiceReceipt and its pages laid out by InvoiceLayout. The amounts are the order's own,
 * the price snapshot of the sale (BR-005), never the catalogue's current prices. Every value from the order or a setting
 * is escaped.
 *
 * See specs/023-invoice and specs/077-emails-invoice-as-drawn.
 */
final class InvoiceDocument
{
    /** Whether the document is right to left: the order's language is Arabic. */
    public static function rtl(\WC_Order $order): bool
    {
        return str_starts_with((string) $order->get_meta('wpml_language'), 'ar');
    }

    /**
     * The document's HTML, the C1-Invoice receipt card laid out for mPDF (spec 077), or '' when the order has no invoice
     * number. The measure gives a text's width in px (InvoiceLayout); without one, an estimate for Inter is used.
     */
    public static function html(\WC_Order $order, ?callable $measure = null, string $logo = ''): string
    {
        $number = InvoiceNumber::of((int) $order->get_id());
        if ($number === '') {
            return '';
        }
        $measure ??= static fn (string $text, float $size, int $weight): float => mb_strlen($text) * $size * ($weight >= 700 ? 0.6 : 0.56);

        return (string) OrderLanguage::during($order, static function () use ($order, $number, $measure, $logo): string {
            $issued = InvoiceNumber::issuedAt((int) $order->get_id()) ?? time();

            return InvoiceLayout::html(InvoiceReceipt::model($order, $number, $issued), $measure, $logo);
        });
    }

    /** @return list<string> The billing name, street, place and contact, in the Egyptian structure, as the card shows them. */
    private static function customer(\WC_Order $order): array
    {
        $customer = InvoiceReceipt::customer($order);
        $lines    = array_map(static fn (array $line): string => implode('', array_column($line, 0)), $customer['lines']);

        return array_values(array_filter(array_merge([$customer['name']], $lines), static fn (string $line): bool => $line !== ''));
    }

    /** An amount in the order's currency, as plain text, with that currency's number of decimals. */
    public static function money(float $amount, \WC_Order $order): string
    {
        return html_entity_decode(wp_strip_all_tags(wc_price($amount, ['currency' => $order->get_currency(), 'decimals' => self::decimals($order->get_currency())])), ENT_QUOTES, 'UTF-8');
    }

    /**
     * The decimals of a currency, read as stored and not through the viewer's currency (WooCommerce Multilingual
     * filters both wc_get_price_decimals() and the option): the store's own for its currency, WooCommerce
     * Multilingual's setting for another, else the store's own.
     */
    public static function decimals(string $currency): int
    {
        global $wpdb;
        $raw      = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_price_num_decimals')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $store    = is_numeric($raw) ? (int) $raw : 2;
        $base     = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'woocommerce_currency')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $settings = maybe_unserialize((string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", '_wcml_settings'))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $other    = is_array($settings) ? ($settings['currency_options'][$currency]['num_decimals'] ?? null) : null;

        return max(0, $currency !== $base && is_numeric($other) ? (int) $other : $store);
    }
}
