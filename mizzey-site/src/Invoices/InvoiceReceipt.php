<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Invoices;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Checkout\OrderWords;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Payments\PayTabs\PayTabsProvider;

defined('ABSPATH') || exit;

/**
 * The facts of an order's invoice as the C1-Invoice receipt card shows them (ADM-92, ACCT-12, spec 077 slice 4): the
 * seller from the invoice settings with each empty line left off, the billing customer in the Egyptian structure, each
 * line with its options and the price charged, the totals rows, the payment pill and the refunds. Every amount is the
 * order's own in its currency and precision (BR-005, FR-010). No SKU and no stock figure (FR-006). Values are plain
 * text: the layout escapes them. Called inside the order's language, so the labels are the order's.
 */
final class InvoiceReceipt
{
    /** The longest party field set on the card, in characters: five full lines of the party column. */
    private const FIELD_MAX = 200;

    /**
     * @return array{rtl:bool,number:string,order:string,issued:string,created:string,
     *   seller:array{name:string,lines:list<list<array{0:string,1:bool}>>},
     *   customer:array{name:string,lines:list<list<array{0:string,1:bool}>>},
     *   items:list<array{name:string,options:string,qty:string,unit:string,amount:string}>,
     *   rows:list<array{label:string,value:string}>,total:string,payment:array{label:string,tick:bool},
     *   after:list<array{label:string,value:string}>,note:string}
     */
    public static function model(\WC_Order $order, string $number, int $issued): array
    {
        $seller   = InvoiceSettings::seller();
        $included = (bool) $order->get_prices_include_tax();
        $format   = (string) get_option('date_format');
        $created  = $order->get_date_created();
        $refunded = (float) $order->get_total_refunded();
        $after    = [];
        if ($refunded > 0) {
            $after[] = ['label' => __('Refunded', 'mizzey-site'), 'value' => self::money(-$refunded, $order)];
            $after[] = ['label' => __('Net paid', 'mizzey-site'), 'value' => self::money((float) $order->get_total() - $refunded, $order)];
        }

        return [
            'rtl'      => InvoiceDocument::rtl($order),
            'number'   => $number,
            'order'    => '#' . $order->get_order_number(),
            'issued'   => (string) wp_date($format, $issued),
            'created'  => $created ? (string) wp_date($format, $created->getTimestamp()) : '',
            'seller'   => ['name' => self::cap($seller['name']), 'lines' => self::sellerLines($seller)],
            'customer' => self::customer($order),
            'items'    => self::items($order, $included),
            'rows'     => self::rows($order, $included),
            'total'    => self::money((float) $order->get_total(), $order),
            'payment'  => self::payment($order),
            'after'    => $after,
            'note'     => $seller['note'],
        ];
    }

    /** @param array<string,string> $seller @return list<list<array{0:string,1:bool}>> */
    private static function sellerLines(array $seller): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $seller['address']) ?: [] as $line) {
            if (trim($line) !== '') {
                $lines[] = [[self::cap(trim($line)), false]];
            }
        }
        $contact = self::contact([$seller['email'] ?? '', $seller['phone'] ?? '']);
        if ($contact !== []) {
            $lines[] = $contact;
        }
        if ($seller['tax'] !== '') {
            $lines[] = [[__('Tax registration number', 'mizzey-site') . ' ', false], [$seller['tax'], true]];
        }
        if ($seller['register'] !== '') {
            $lines[] = [[__('Commercial register number', 'mizzey-site') . ' ', false], [$seller['register'], true]];
        }

        return $lines;
    }

    /** @param list<string> $values @return list<array{0:string,1:bool}> Email and phone, each kept left to right. */
    private static function contact(array $values): array
    {
        $line = [];
        foreach (array_filter(array_map('trim', $values), static fn (string $v): bool => $v !== '') as $value) {
            if ($line !== []) {
                $line[] = [' · ', false];
            }
            $line[] = [self::cap($value), true];
        }

        return $line;
    }

    /**
     * Whether the street line is the district alone, whatever its capitals, dashes and spaces, so an address names it
     * once: on the invoice and on the account's address card, which gives the district's name in each language. An
     * empty street line, or one of dashes alone, names nothing.
     */
    public static function repeats(string $street, string ...$names): bool
    {
        $street = self::plain($street);

        return '' !== $street && in_array($street, array_map([self::class, 'plain'], $names), true);
    }

    /** A place's name as compared, never as printed. */
    private static function plain(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/[\s\p{Pd}]+/u', ' ', html_entity_decode($name, ENT_QUOTES, 'UTF-8'))));
    }

    /** @return array{name:string,lines:list<list<array{0:string,1:bool}>>} The billing name, street, place and contact. */
    public static function customer(\WC_Order $order): array
    {
        $district = (string) $order->get_meta('_wc_billing/' . EgyptianAddress::DISTRICT);
        if (self::repeats((string) $order->get_billing_address_1(), $district)) {
            $district = '';
        }
        // The governorate in the order's language, as its city and district; another country's is WooCommerce's.
        $country  = (string) $order->get_billing_country();
        $state    = (string) $order->get_billing_state();
        $state    = 'EG' === $country ? AddressDirectory::stateName($state) : (string) (((array) WC()->countries->get_states($country))[$state] ?? $state);
        $rtl      = InvoiceDocument::rtl($order);
        // The street as the checkout's done line says it; an order without its parts prints its stored lines.
        $parts    = OrderWords::parts($order, 'billing');
        $lead     = $parts === null ? [$order->get_billing_address_1(), $order->get_billing_address_2()] : [CheckoutAddress::street($parts)];
        $street   = self::join([$order->get_billing_company(), ...$lead], $rtl);
        $city     = (string) ($parts['city'] ?? $order->get_billing_city());
        $district = $district === '' ? '' : (string) ($parts['district'] ?? $district);
        // A district named as its city is said once.
        $place    = self::join([self::plain($district) === self::plain($city) ? '' : $district, $city, $state], $rtl);
        $lines    = [];
        foreach ([$street, $place] as $line) {
            if ($line !== '') {
                $lines[] = [[self::cap($line), false]];
            }
        }
        $contact = self::contact([(string) $order->get_billing_email(), (string) $order->get_billing_phone()]);
        if ($contact !== []) {
            $lines[] = $contact;
        }

        return ['name' => self::cap(trim((string) $order->get_formatted_billing_full_name())), 'lines' => $lines];
    }

    /**
     * A party field cut to a length no card shows whole: the seller's settings and a customer's billing fields are free text,
     * and a 2,000 character field would only cost the layout time and push the lines off the page.
     */
    private static function cap(string $text): string
    {
        return mb_strlen($text) > self::FIELD_MAX ? rtrim(mb_substr($text, 0, self::FIELD_MAX - 1)) . '…' : $text;
    }

    /** @param list<mixed> $parts Joined with the order language's comma: the Arabic one in Arabic, as drawn. */
    private static function join(array $parts, bool $rtl): string
    {
        return implode($rtl ? '، ' : ', ', array_filter(array_map(static fn ($p): string => trim((string) $p), $parts), static fn (string $p): bool => $p !== ''));
    }

    /** @return list<array{name:string,options:string,qty:string,unit:string,amount:string}> */
    private static function items(\WC_Order $order, bool $included): array
    {
        $hidden = (string) apply_filters('woocommerce_backordered_item_meta_name', __('Backordered', 'woocommerce'));
        $lines  = [];
        foreach ($order->get_items() as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }
            $qty     = max(1, (int) $item->get_quantity());
            $amount  = (float) $item->get_subtotal() + ($included ? (float) $item->get_subtotal_tax() : 0.0);
            $options = [];
            foreach ((array) $item->get_formatted_meta_data('_', false) as $meta) {
                $key = (string) ($meta->display_key ?? '');
                if ($key === $hidden || str_starts_with((string) ($meta->key ?? ''), '_')) {
                    continue;
                }
                $value = trim(wp_strip_all_tags((string) ($meta->display_value ?? '')));
                if ($value !== '') {
                    $options[] = $value;
                }
            }
            $lines[] = [
                'name'    => (string) $item->get_name(),
                'options' => implode(', ', $options),
                'qty'     => (string) $qty,
                'unit'    => self::money($amount / $qty, $order),
                'amount'  => self::money($amount, $order),
            ];
        }

        return $lines;
    }

    /** @return list<array{label:string,value:string}> Subtotal, discount, delivery, fees and tax, as recorded. */
    private static function rows(\WC_Order $order, bool $included): array
    {
        $subtotal = 0.0;
        foreach ($order->get_items() as $item) {
            if ($item instanceof \WC_Order_Item_Product) {
                $subtotal += (float) $item->get_subtotal() + ($included ? (float) $item->get_subtotal_tax() : 0.0);
            }
        }
        $rows     = [['label' => __('Subtotal', 'mizzey-site'), 'value' => self::money($subtotal, $order)]];
        $discount = (float) $order->get_discount_total() + ($included ? (float) $order->get_discount_tax() : 0.0);
        if ($discount > 0) {
            $codes  = self::coupons($order);
            /* translators: %s: the coupon code and its rate, for example WELCOME10, 10% */
            $label  = $codes === '' ? __('Discount', 'mizzey-site') : sprintf(__('Discount · %s', 'mizzey-site'), $codes);
            $rows[] = ['label' => $label, 'value' => self::money(-$discount, $order)];
        }
        $shipping = (float) $order->get_shipping_total() + ($included ? (float) $order->get_shipping_tax() : 0.0);
        if ($shipping > 0 || (string) $order->get_shipping_method() !== '') {
            $rows[] = ['label' => __('Delivery', 'mizzey-site'), 'value' => $shipping > 0 ? self::money($shipping, $order) : __('Free', 'mizzey-site')];
        }
        foreach ($order->get_fees() as $fee) {
            $amount = (float) $fee->get_total() + ($included ? (float) $fee->get_total_tax() : 0.0);
            $rows[] = ['label' => (string) $fee->get_name(), 'value' => self::money($amount, $order)];
        }
        foreach ($order->get_items('tax') as $tax) {
            $amount = (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total();
            if ($amount <= 0) {
                continue;
            }
            $rate = (string) $tax->get_rate_percent();
            $name = trim((string) $tax->get_label() . ($rate !== '' && is_numeric($rate) ? ' ' . (0 + $rate) . '%' : ''));
            /* translators: %s: the tax's name and rate, for example VAT 14% */
            $label  = $included ? sprintf(__('Tax · %s, included', 'mizzey-site'), $name) : sprintf(__('Tax · %s', 'mizzey-site'), $name);
            $rows[] = ['label' => $label, 'value' => self::money($amount, $order)];
        }

        return $rows;
    }

    /** The order's coupon codes, each with its rate when it is a percentage, for example "WELCOME10, 10%". */
    private static function coupons(\WC_Order $order): string
    {
        $codes = [];
        foreach ($order->get_items('coupon') as $coupon) {
            $code = strtoupper((string) $coupon->get_code());
            $info = json_decode((string) $coupon->get_meta('coupon_info'), true);
            if (is_array($info) && ($info[2] ?? '') === 'percent' && is_numeric($info[3] ?? null)) {
                $code .= ', ' . (0 + $info[3]) . '%';
            }
            if ($code !== '') {
                $codes[] = $code;
            }
        }

        return implode(' + ', $codes);
    }

    /**
     * The payment pill. It says paid, and carries the tick, only once the payment is confirmed: a card payment PayTabs
     * confirmed with its transaction reference, or cash collected on delivery. Any other method shows its own title.
     *
     * @return array{label:string,tick:bool}
     */
    private static function payment(\WC_Order $order): array
    {
        if (StatusModel::isCash($order)) {
            return ['label' => __('Cash on delivery', 'mizzey-site'), 'tick' => StatusModel::isDelivered($order)];
        }
        if ($order->get_payment_method() === PayTabsProvider::ID && (string) $order->get_transaction_id() !== '') {
            return ['label' => __('Paid by card', 'mizzey-site'), 'tick' => true];
        }

        return ['label' => (string) $order->get_payment_method_title(), 'tick' => false];
    }

    private static function money(float $amount, \WC_Order $order): string
    {
        return InvoiceDocument::money($amount, $order);
    }
}
