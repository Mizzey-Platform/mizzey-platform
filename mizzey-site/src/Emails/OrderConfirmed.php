<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\CheckoutPayment;
use MizzeySite\Checkout\OrderReceived;
use MizzeySite\Checkout\OrderWords;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Shipping\DeliveryEstimate;

defined('ABSPATH') || exit;

/**
 * The Order confirmed email (board C1-Email, frames Order confirmed EN and AR at 600 and 375, and Dark mode), in the
 * shared E1 layout. It is WooCommerce's own processing-order email: WooCommerce keeps the event, the recipient, the
 * settings and one send per event, WooCommerce Multilingual keeps the order's language, and only the two templates
 * are swapped for templates/emails/order-confirmed.php. The message goes as HTML with a plain-text part (multipart),
 * and WooCommerce's inline styler is skipped because Layout writes every style inline already.
 *
 * facts() reads the order once; html() and plain() draw those facts, so the drawing needs no WooCommerce. The email
 * draws its own heading and words, so WooCommerce's Heading and Additional content settings for it, and the order
 * details, order meta and customer details hooks, are not used. WooCommerce's block email editor is kept off it
 * (blockEditor()), since that editor would replace these templates.
 *
 * Register id: NOTF-02. See specs/077-emails-invoice-as-drawn, slice 1.
 */
final class OrderConfirmed
{
    public const ID = 'customer_processing_order';
    private const TEMPLATES = ['emails/customer-processing-order.php', 'emails/plain/customer-processing-order.php'];

    public static function register(): void
    {
        add_filter('wc_get_template', [self::class, 'template'], 20, 2);
        add_filter('woocommerce_mail_style_inline_callback', [self::class, 'inline'], 10, 3);
        add_filter('woocommerce_email_get_option', [self::class, 'option'], 10, 4);
        add_filter('woocommerce_transactional_emails_for_block_editor', [self::class, 'blockEditor']);
    }

    /**
     * WooCommerce's block email editor never takes this email: with it on, WooCommerce would render the editor's own
     * template instead of this one.
     *
     * @param mixed $ids
     * @return mixed
     */
    public static function blockEditor($ids)
    {
        return is_array($ids) ? array_values(array_filter($ids, static fn ($id): bool => self::ID !== $id)) : $ids;
    }

    /**
     * What the Payment box may say. "paid" only for a PayTabs payment that came back confirmed (payment_complete()
     * records its transaction), since WooCommerce calls any processing order paid, even one moved there by hand;
     * "waiting" for a PayTabs order without that confirmation; "cod" for cash on delivery; "other" for any other method
     * and for an order with nothing to pay, which shows only the method's name and says nothing about paying.
     */
    public static function payment(\WC_Order $order): string
    {
        $method = (string) $order->get_payment_method();
        if ((float) $order->get_total() <= 0) {
            return 'other';
        }
        if (CheckoutPayment::COD === $method) {
            return 'cod';
        }
        if (PayTabsProvider::ID === $method) {
            return '' !== (string) $order->get_transaction_id() ? 'paid' : 'waiting';
        }

        return 'other';
    }

    /** WooCommerce's processing-order templates, HTML and plain, become this email's one template. */
    public static function template(string $located, string $name): string
    {
        return in_array($name, self::TEMPLATES, true) ? dirname(__DIR__, 2) . '/templates/emails/order-confirmed.php' : $located;
    }

    /**
     * The email is inline-styled already: WooCommerce's styler is skipped, so it adds no styles of its own.
     *
     * @param mixed $callback
     * @return mixed
     */
    public static function inline($callback, $content = '', $email = null)
    {
        return $email instanceof \WC_Email && self::ID === $email->id ? static fn (string $html): string => $html : $callback;
    }

    /**
     * Sent as HTML with the plain text as its second part, unless the shop chose plain text only.
     *
     * @param mixed $value
     * @return mixed
     */
    public static function option($value, $email = null, $unused = null, $key = '')
    {
        return 'email_type' === $key && 'html' === $value && $email instanceof \WC_Email && self::ID === $email->id ? 'multipart' : $value;
    }

    /** The HTML email for an order, in the order's language. */
    public static function htmlFor(\WC_Order $order): string
    {
        return OrderLanguage::during($order, static fn (): string => self::html(self::facts($order)));
    }

    /** The plain-text email for an order, in the order's language. */
    public static function plainFor(\WC_Order $order): string
    {
        return OrderLanguage::during($order, static fn (): string => self::plain(self::facts($order)));
    }

    /**
     * What the email says about an order, read in the language of the moment.
     *
     * @return array<string, mixed>
     */
    public static function facts(\WC_Order $order): array
    {
        $taxed = 'incl' === get_option('woocommerce_tax_display_cart');
        $items = [];
        $sum   = $saved = 0.0;
        foreach ($order->get_items() as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }
            $qty     = max(1, (int) $item->get_quantity());
            $paid    = (float) $order->get_line_subtotal($item, $taxed);
            $regular = (float) $item->get_meta(OrderReceived::REGULAR);
            $saved  += $regular > $paid / $qty ? ($regular - $paid / $qty) * $qty : 0.0;
            $sum    += $paid;
            $product = $item->get_product();
            $image   = $product instanceof \WC_Product && $product->get_image_id() ? (string) wp_get_attachment_image_url((int) $product->get_image_id(), 'woocommerce_thumbnail') : '';
            [$name, $options] = OrderWords::item($item);
            $items[] = [
                'name'     => $name,
                'options'  => $options,
                'quantity' => $qty,
                'amount'   => $paid,
                'image'    => $image,
            ];
        }
        $discounts = [];
        foreach ($order->get_items('coupon') as $coupon) {
            $amount = $coupon instanceof \WC_Order_Item_Coupon ? (float) $coupon->get_discount() + ($taxed ? (float) $coupon->get_discount_tax() : 0.0) : 0.0;
            if ($amount > 0) {
                /* translators: 1: "Discount"; 2: the discount code, as in "Discount, SAVE10". Only the comma is translated. */
                $discounts[] = [sprintf(_x('%1$s, %2$s', 'discount row and its code', 'mizzey-site'), __('Discount', 'mizzey-site'), wc_strtoupper((string) $coupon->get_code())), $amount];
            }
        }
        $fees = [];
        foreach ($order->get_fees() as $fee) {
            $amount = (float) $fee->get_total() + ($taxed ? (float) $fee->get_total_tax() : 0.0);
            if (0.0 !== $amount) {
                $fees[] = [wp_strip_all_tags((string) $fee->get_name()), $amount];
            }
        }
        foreach ($taxed ? [] : $order->get_tax_totals() as $tax) {
            if ((float) $tax->amount > 0) {
                $fees[] = [wp_strip_all_tags((string) $tax->label), (float) $tax->amount];
            }
        }
        $shipping = $order->get_items('shipping');
        $method   = OrderWords::method(wp_strip_all_tags((string) $order->get_shipping_method()));
        $estimate = '';
        foreach ($shipping as $rate) {
            $estimate = $rate instanceof \WC_Order_Item_Shipping ? trim(wp_strip_all_tags(html_entity_decode((string) $rate->get_meta(DeliveryEstimate::META)))) : '';
            if ('' !== $estimate) {
                break;
            }
        }
        $state = (string) $order->get_shipping_state();
        $city  = (string) $order->get_shipping_city();
        if ('' !== $state && function_exists('WC') && WC()->countries) {
            $country = (string) $order->get_shipping_country() ?: 'EG';
            $state = 'EG' === $country ? AddressDirectory::stateName($state) : (string) (((array) WC()->countries->get_states($country))[$state] ?? $state);
        }
        $created = $order->get_date_created();
        $locale  = function_exists('determine_locale') ? (string) determine_locale() : '';

        return [
            'language'       => str_starts_with($locale, 'ar') ? 'ar' : 'en',
            'first_name'     => trim((string) ($order->get_shipping_first_name() ?: $order->get_billing_first_name())),
            'number'         => (string) $order->get_order_number(),
            'date'           => $created ? (string) date_i18n(_x('j F Y', 'order email date format, PHP date letters', 'mizzey-site'), $created->getOffsetTimestamp()) : '',
            'currency'       => html_entity_decode((string) get_woocommerce_currency_symbol($order->get_currency()), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'decimals'       => (int) wc_get_price_decimals(),
            'items'          => $items,
            'subtotal'       => $sum + $saved,
            'saved'          => round($saved, wc_get_price_decimals()),
            'discounts'      => $discounts,
            'delivery'       => [] === $shipping ? null : (float) $order->get_shipping_total() + ($taxed ? (float) $order->get_shipping_tax() : 0.0),
            'fees'           => $fees,
            'total'          => (float) $order->get_total(),
            'address'        => [
                'name'  => trim($order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name()),
                'lines' => OrderWords::address($order) ?? array_values(array_filter([
                    trim(implode(Layout::comma(), array_filter([(string) $order->get_shipping_address_1(), (string) $order->get_shipping_address_2()]))),
                    /* translators: the comma between a city and its governorate, as in "Sheikh Zayed, Giza". */
                    implode(_x(', ', 'city and governorate', 'mizzey-site'), array_filter([$city, $state])),
                ])),
                'phone' => (string) ($order->get_shipping_phone() ?: $order->get_billing_phone()),
            ],
            'payment'        => self::payment($order),
            'method_title'   => wp_strip_all_tags((string) $order->get_payment_method_title()),
            'delivery_lines' => '' === $method ? [] : [
                '' === $estimate ? $method
                    /* translators: 1: the delivery method, as in "Standard delivery"; 2: its time, as in "2 to 4 days". */
                    : sprintf(_x('%1$s, %2$s', 'delivery method and time', 'mizzey-site'), $method, $estimate),
            ],
            'track'          => self::trackPage(str_starts_with($locale, 'ar') ? 'ar' : 'en'),
            'view'           => $order->get_customer_id() > 0 ? (string) $order->get_view_order_url() : '',
        ];
    }

    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $language = (string) $f['language'];
        $first    = (string) ($f['first_name'] ?? '');
        /* translators: %s: the customer's first name, as in "Thank you, Mariam." */
        $thanks = '' !== $first ? sprintf(__('Thank you, %s.', 'mizzey-site'), $first) : __('Thank you.', 'mizzey-site');
        $body   = Layout::status('status-confirmed')
            . Layout::heading($language, $thanks, __('Your order is confirmed.', 'mizzey-site'))
            . Layout::text($language, __('We are getting it ready. We will email you when it ships.', 'mizzey-site'), 'lead', 12, 0, 0)
            . Layout::pill($language, self::orderLine($f, true))
            . self::progress($language)
            . self::items($f)
            . self::totals($f)
            . self::boxes($f);
        if ('' !== (string) $f['track']) {
            $body .= Layout::button($language, _x('Track your order', 'order email button', 'mizzey-site'), (string) $f['track']);
        }
        if ('' !== (string) $f['view']) {
            $body .= Layout::link($language, __('View order details', 'mizzey-site'), (string) $f['view'], '' !== (string) $f['track'] ? 12 : 24);
        }

        return Layout::html($language, $thanks . ' ' . __('Your order is confirmed.', 'mizzey-site'), $body, '', true, _x('We are getting it ready.', 'email preview line', 'mizzey-site'));
    }

    /** @param array<string, mixed> $f */
    public static function plain(array $f): string
    {
        $first  = (string) ($f['first_name'] ?? '');
        $lines  = ['' !== $first ? sprintf(__('Thank you, %s.', 'mizzey-site'), $first) : __('Thank you.', 'mizzey-site'), __('Your order is confirmed.', 'mizzey-site'), ''];
        $lines[] = __('We are getting it ready. We will email you when it ships.', 'mizzey-site');
        $lines[] = self::orderLine($f, false);
        $lines[] = '';
        foreach ((array) $f['items'] as $item) {
            $lines[] = (string) $item['name'];
            if ('' !== (string) $item['options']) {
                $lines[] = (string) $item['options'];
            }
            /* translators: %d: how many of the product were ordered. */
            $lines[] = sprintf(__('Quantity %d', 'mizzey-site'), (int) $item['quantity']);
            $lines[] = self::money($f, (float) $item['amount'], false);
            $lines[] = '';
        }
        foreach (self::rows($f, false) as [$label, $value]) {
            $lines[] = $label . ': ' . $value;
        }
        $lines[] = '';
        $address = self::addressLines($f);
        if ([] !== $address) {
            $lines[] = __('Delivery address', 'mizzey-site');
            array_push($lines, ...$address);
            $lines[] = '';
        }
        $payment = self::paymentLines($f, false);
        if ([] !== $payment) {
            $lines[] = __('Payment', 'mizzey-site');
            array_push($lines, ...$payment);
            $lines[] = '';
        }
        if ('' !== (string) $f['track']) {
            $lines[] = Layout::plainLink(_x('Track your order', 'order email button', 'mizzey-site'), (string) $f['track']);
        }
        if ('' !== (string) $f['view']) {
            $lines[] = Layout::plainLink(__('View order details', 'mizzey-site'), (string) $f['view']);
        }

        return Layout::plain((string) $f['language'], implode("\n", $lines));
    }

    /**
     * An amount as the board writes it: "EGP 5,640", in Arabic the figure kept left to right, then "ج.م". A whole amount
     * drops its zero fraction and any other keeps the store's decimals ("EGP 99.50"), as the site does (CurrencyFormat).
     * $html marks the figure for the mail program; a saving is written with a plain hyphen before it.
     *
     * @param array<string, mixed> $f
     */
    public static function money(array $f, float $amount, bool $html, bool $less = false): string
    {
        $decimals = max(0, (int) ($f['decimals'] ?? 0));
        $amount   = round(abs($amount), $decimals);
        $figure   = number_format($amount, floor($amount) === $amount ? 0 : $decimals, '.', ',');
        $currency = (string) ($f['currency'] ?? 'EGP');
        $minus    = $less ? ($html ? '<span dir="ltr">-</span>' : '-') : '';
        if (! $html) {
            return $minus . (Layout::rtl((string) $f['language']) ? $figure . ' ' . $currency : $currency . ' ' . $figure);
        }
        // One unit wherever it sits, in a cell or inside a sentence: an amount never splits across lines.
        $amount = Layout::rtl((string) $f['language'])
            ? '<span dir="ltr" style="unicode-bidi:isolate">' . $figure . '</span> ' . esc_html($currency)
            : esc_html($currency) . ' ' . $figure;

        return '<span style="white-space:nowrap;">' . $minus . $amount . '</span>';
    }

    /** @param array<string, mixed> $f */
    public static function orderLine(array $f, bool $html): string
    {
        $number = $html ? '<span dir="ltr" style="white-space:nowrap;">' . esc_html((string) $f['number']) . '</span>' : (string) $f['number'];
        $date   = $html ? '<span style="white-space:nowrap;">' . esc_html((string) $f['date']) . '</span>' : (string) $f['date'];

        /* translators: 1: the order number, as in "MZ-10482"; 2: the date it was placed, as in "22 November 2026". */
        return '' !== (string) $f['date'] ? sprintf($html ? esc_html__('Order %1$s, %2$s', 'mizzey-site') : __('Order %1$s, %2$s', 'mizzey-site'), $number, $date)
            /* translators: %s: the order number, as in "MZ-10482". */
            : sprintf($html ? esc_html__('Order %s', 'mizzey-site') : __('Order %s', 'mizzey-site'), $number);
    }

    /**
     * The four steps up to $current (0 Confirmed, 2 On its way, 3 Delivered), as Emails-Main draws Confirmed and
     * Email-Shipped and Email-Delivered draw the later ones: the van over the current step only, each step reached a
     * 24 px Indigo mark with a white check 29 px down (27 in Arabic: the boards leave the gap under the van to the line's
     * fallback font, 6 px in Inter and 4 in Tahoma); the steps not reached are 20 px rings in Indigo 300 with nothing inside, 28 px down; the line runs behind
     * the marks, 39 px down and 75 % wide; the names 57 px down, the row 75 tall. With images off the van's words stay
     * inside its 48 by 23 box. In dark mode the van sits on a white chip 56 by 32 with the current mark right under it
     * (email.css .mz-chip-s and .mz-mark), as Email-Shipped's dark frame draws it.
     */
    public static function progress(string $language, int $current = 0): string
    {
        $font  = Layout::font($language);
        $rtl   = Layout::rtl($language);
        $steps = [
            _x('Confirmed', 'order progress', 'mizzey-site'),
            _x('Packed', 'order progress', 'mizzey-site'),
            _x('On its way', 'order progress', 'mizzey-site'),
            _x('Delivered', 'order progress', 'mizzey-site'),
        ];
        $out = sprintf('<table role="presentation" class="mz-track" width="100%%" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;border-collapse:collapse;background:linear-gradient(%1$s,%1$s) center 39px/75%% 2px no-repeat;">', Layout::LINE);
        // The marks and their labels stand in rows of their own, so a label on two lines moves no mark.
        $marks  = '';
        $labels = '';
        foreach ($steps as $index => $label) {
            $now  = $current === $index;
            $done = $index <= $current;
            $marks .= sprintf('<td class="mz-at" width="25%%" style="padding:0;text-align:center;vertical-align:bottom;font-family:%s;font-size:12px;line-height:18px;">', $font);
            if ($done) {
                $marks .= ($now ? sprintf('<img class="mz-chip-s" src="%s" width="48" height="23" alt="%s" style="display:inline-block;width:48px;height:23px;border:0;white-space:nowrap;line-height:23px;font-size:10px;vertical-align:bottom;max-width:48px;max-height:23px;">', esc_url(Layout::image($rtl ? 'promise-van-rtl' : 'promise-van')), '')
                    : sprintf('<span style="display:inline-block;height:23px;vertical-align:bottom;">%s</span>', '&nbsp;'))
                    . sprintf('<br><span%s style="display:inline-block;width:24px;height:24px;margin-top:%dpx;line-height:22px;border-radius:999px;background:%s;text-align:center;vertical-align:top;max-width:24px;max-height:24px;"><img src="%s" width="14" height="14" alt="" style="display:inline-block;width:14px;height:14px;border:0;vertical-align:middle;max-width:14px;max-height:14px;white-space:nowrap;font-size:10px;line-height:14px;"></span>', $now ? ' class="mz-mark"' : '', $rtl ? 4 : 6, Layout::INDIGO, esc_url(Layout::image('step-confirmed')));
            } else {
                $marks .= sprintf('<span style="display:inline-block;height:23px;vertical-align:bottom;">%s</span><br><span class="mz-dot" style="display:inline-block;width:16px;height:16px;border-radius:999px;border:2px solid %s;background:%s;margin-bottom:5px;vertical-align:top;font-size:0;line-height:0;">%s</span>', '&nbsp;', Layout::INDIGO_300, Layout::WHITE, '&nbsp;');
            }
            $marks  .= '</td>';
            $labels .= sprintf('<td class="mz-step%s" width="25%%" style="padding:4px 0 0;text-align:center;vertical-align:top;font-family:%s;font-size:12px;line-height:18px;font-weight:%s;color:%s;">%s</td>', $done ? ' mz-ink' : ' mz-muted', $font, $now ? 'bold' : 'normal', $done ? Layout::INK : Layout::MUTED, esc_html($label));
        }

        return $out . '<tr>' . $marks . '</tr><tr>' . $labels . '</tr></table>';
    }

    /** @param array<string, mixed> $f */
    public static function items(array $f): string
    {
        $language = (string) $f['language'];
        $font     = Layout::font($language);
        [$start, $end] = Layout::rtl($language) ? ['right', 'left'] : ['left', 'right'];
        $border   = Layout::LINE;
        $out      = sprintf('<table role="presentation" class="mz-bd" width="100%%" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;border-collapse:collapse;border-bottom:1px solid %s;">', Layout::LINE);
        foreach ((array) $f['items'] as $item) {
            $out .= '<tr>';
            $out .= sprintf('<td class="mz-bd" width="64" style="padding:12px 0;vertical-align:top;border-top:1px solid %s;"><span class="mz-bd" style="display:block;width:62px;height:62px;border-radius:12px;border:1px solid %s;background:%s;text-align:center;max-width:62px;max-height:62px;">', $border, Layout::LINE, Layout::WHITE);
            if ('' === (string) $item['image']) {
                // Board Email-Order-Long: an item without a picture keeps the empty box, so its name stays in its column.
                $out .= '&nbsp;</span></td>';
            } else {
                $out .= sprintf('<img src="%s" width="48" height="48" alt="" style="display:inline-block;width:48px;height:48px;margin-top:8px;border:0;object-fit:contain;max-width:48px;max-height:48px;white-space:nowrap;font-size:10px;line-height:48px;"></span></td>', esc_url((string) $item['image']));
            }
            /* translators: %d: how many of the product were ordered. */
            $quantity = sprintf(__('Quantity %d', 'mizzey-site'), (int) $item['quantity']);
            // The name may split a word only when that word alone is wider than the cell (a 320 screen): the cell gives
            // way, the amount beside it stays whole.
            $out     .= sprintf('<td class="mz-ink mz-bd" style="padding:12px;vertical-align:top;overflow-wrap:anywhere;border-top:1px solid %s;font-family:%s;font-size:14px;line-height:20px;color:%s;text-align:%s;">', $border, $font, Layout::INK, $start)
                . '<span dir="auto" style="font-weight:bold;">' . esc_html(Layout::shortName((string) $item['name'])) . '</span><br>'
                . sprintf('<span class="mz-muted" style="color:%s;">', Layout::MUTED)
                . ('' !== (string) $item['options'] ? esc_html((string) $item['options']) . '<br>' : '') . esc_html($quantity) . '</span></td>'
                . sprintf('<td class="mz-amt mz-bd" style="padding:12px 0;vertical-align:top;border-top:1px solid %s;font-family:%s;font-size:14px;line-height:20px;font-weight:bold;color:%s;text-align:%s;white-space:nowrap;">%s</td>', $border, $font, Layout::INDIGO, $end, self::money($f, (float) $item['amount'], true))
                . '</tr>';
        }

        return $out . '</table>';
    }

    /**
     * The rows that add up to the total: Subtotal at the regular prices, Saved on offers, each discount, Delivery (Free
     * when the order has delivery and it costs nothing), fees and tax, then Total.
     *
     * @param array<string, mixed> $f
     * @return list<array{0:string,1:string,2:bool}> Label, amount, is the total.
     */
    public static function rows(array $f, bool $html): array
    {
        $rows = [[__('Subtotal', 'mizzey-site'), self::money($f, (float) $f['subtotal'], $html), false]];
        if ((float) $f['saved'] > 0) {
            $rows[] = [_x('Saved on offers', 'order email summary', 'mizzey-site'), self::money($f, (float) $f['saved'], $html, true), false];
        }
        foreach ((array) ($f['discounts'] ?? []) as [$label, $amount]) {
            $rows[] = [(string) $label, self::money($f, (float) $amount, $html, true), false];
        }
        if (null !== $f['delivery']) {
            $rows[] = [__('Delivery', 'mizzey-site'), (float) $f['delivery'] > 0 ? self::money($f, (float) $f['delivery'], $html) : ($html ? esc_html__('Free', 'mizzey-site') : __('Free', 'mizzey-site')), false];
        }
        foreach ((array) ($f['fees'] ?? []) as [$label, $amount]) {
            $rows[] = [(string) $label, self::money($f, (float) $amount, $html, (float) $amount < 0), false];
        }
        $rows[] = [__('Total', 'mizzey-site'), self::money($f, (float) $f['total'], $html), true];

        return $rows;
    }

    /** @param array<string, mixed> $f */
    public static function totals(array $f): string
    {
        $language = (string) $f['language'];
        $font     = Layout::font($language);
        [$start, $end] = Layout::rtl($language) ? ['right', 'left'] : ['left', 'right'];
        $out      = sprintf('<div class="mz-total mz-box" style="margin-top:16px;padding:16px;border-radius:20px;background:%s;">', Layout::QUIET);
        foreach (self::rows($f, true) as [$label, $value, $total]) {
            $size = $total ? 'font-size:18px;line-height:24px;font-weight:bold;' : 'font-size:14px;line-height:24px;';
            $out .= Layout::row(sprintf('<td class="mz-ink" style="padding:4px 0;font-family:%s;%scolor:%s;text-align:%s;">%s</td>', $font, $size, Layout::INK, $start, esc_html($label))
                . sprintf('<td class="%s" style="padding:4px 0;padding-inline-start:12px;font-family:%s;%scolor:%s;text-align:%s;white-space:nowrap;">%s</td>', $total ? 'mz-amt' : 'mz-ink', $font, $size, $total ? Layout::INDIGO : Layout::INK, $end, $value));
        }

        return $out . '</div>';
    }

    /** @param array<string, mixed> $f @return list<string> Escaped lines. */
    public static function addressLines(array $f, bool $html = false): array
    {
        $address = (array) $f['address'];
        $lines   = array_values(array_filter(array_merge([(string) ($address['name'] ?? '')], array_map('strval', (array) ($address['lines'] ?? []))), static fn (string $v): bool => '' !== trim($v)));
        $lines   = $html ? array_map('esc_html', $lines) : $lines;
        $phone   = (string) ($address['phone'] ?? '');
        if ('' !== $phone) {
            $lines[] = $html ? '<span dir="ltr">' . esc_html($phone) . '</span>' : $phone;
        }

        return $lines;
    }

    /**
     * Payment as it stands (payment()): cash on delivery and what is due, a card payment that is confirmed, a card
     * payment still waiting for its confirmation, an order not paid yet (Order details), or only the method's name. Paid is never said before the payment is.
     *
     * @param array<string, mixed> $f
     * @return list<string>
     */
    public static function paymentLines(array $f, bool $html): array
    {
        $total = self::money($f, (float) $f['total'], $html);
        $text  = static fn (string $t): string => $html ? esc_html($t) : $t;
        switch ((string) $f['payment']) {
            case 'cod':
                /* translators: %s: the amount due, as in "EGP 10,540". */
                $lines = [$text(__('Cash on delivery', 'mizzey-site')), sprintf($text(__('Pay %s when it arrives', 'mizzey-site')), $total)];
                break;
            case 'paid':
                /* translators: %s: the amount paid, as in "EGP 10,540" */
                $lines = [$text(__('Paid by card', 'mizzey-site')), sprintf($text(__('%s paid on the secure payment page', 'mizzey-site')), $total)];
                break;
            case 'unpaid':
                $lines = [$text(__('Not paid yet', 'mizzey-site'))];
                break;
            case 'waiting':
                $lines = [$text((string) $f['method_title']), $text(__('Waiting for confirmation', 'mizzey-site'))];
                break;
            default:
                $lines = [$text((string) $f['method_title'])];
        }
        foreach ((array) $f['delivery_lines'] as $line) {
            $lines[] = $text((string) $line);
        }

        return array_values(array_filter($lines, static fn (string $v): bool => '' !== $v));
    }

    /**
     * The two boxes, Delivery address and Payment, side by side; stacked where there is no room. A box with nothing to say
     * is left out: an order with nothing to pay and no method has no Payment box.
     *
     * @param array<string, mixed> $f
     */
    public static function boxes(array $f): string
    {
        $language = (string) $f['language'];
        $address  = self::addressLines($f, true);
        $boxes    = [];
        if ([] !== $address) {
            $boxes[] = [__('Delivery address', 'mizzey-site'), 'box-address', $address];
        }
        $payment = self::paymentLines($f, true);
        if ([] !== $payment) {
            $boxes[] = [__('Payment', 'mizzey-site'), 'box-payment', $payment];
        }
        if ([] === $boxes) {
            return '';
        }
        $rtl    = Layout::rtl($language);
        $single = 1 === count($boxes);
        // Side by side from 440 px of room and one under the other below it, by their own widths: no media query is
        // needed. A program that does not know calc() stacks them; Outlook on a computer reads the table in comments.
        $out   = '<div style="margin-top:16px;font-size:0;line-height:0;">';
        foreach ($boxes as $index => [$title, $icon, $lines]) {
            if (! $single) {
                $out .= 0 === $index ? '<!--[if mso]><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td width="48%" valign="top"><![endif]-->'
                    : '<!--[if mso]></td><td width="4%"></td><td width="48%" valign="top"><![endif]-->' . '<span style="display:inline-block;width:3.38%;height:12px;vertical-align:top;mso-hide:all;"></span>';
            }
            $out .= ($single ? '<div class="mz-col" style="display:block;">'
                : sprintf('<div class="mz-col%s" style="display:inline-block;width:100%%;width:calc((440px - 100%%) * 1000);min-width:48.3%%;max-width:100%%;vertical-align:top;">', 0 === $index ? '' : ' mz-col2'))
                . sprintf('<div class="mz-box mz-ink" style="padding:16px;border-radius:16px;background:%s;font-family:%s;font-size:14px;line-height:20px;color:%s;text-align:%s;overflow-wrap:anywhere;">', Layout::QUIET, Layout::font($language), Layout::INK, $rtl ? 'right' : 'left')
                . sprintf('<img class="mz-lt" src="%s" width="20" height="20" alt="" style="display:inline-block;width:20px;height:20px;border:0;vertical-align:middle;max-width:20px;max-height:20px;white-space:nowrap;font-size:10px;line-height:20px;">', esc_url(Layout::image($icon)))
                . sprintf('<img class="mz-dk" src="%s" width="20" height="20" alt="" style="display:none;width:20px;height:20px;border:0;vertical-align:middle;mso-hide:all;max-width:20px;max-height:20px;white-space:nowrap;font-size:10px;line-height:20px;">', esc_url(Layout::image($icon . '-dark')))
                . ' <span style="font-weight:bold;">' . esc_html($title) . '</span><br>'
                . sprintf('<span class="mz-muted" style="display:inline-block;margin-top:4px;color:%s;">%s</span></div></div>', Layout::MUTED, implode('<br>', $lines));
        }

        return $out . ($single ? '' : '<!--[if mso]></td></tr></table><![endif]-->') . '</div>';
    }

    /**
     * The Track your order page (IA-21) in $language, or nothing when the site has none published; a translation that
     * is not published is never linked (Layout::page()).
     */
    public static function trackPage(string $language): string
    {
        $page = get_page_by_path('track-your-order');

        return $page instanceof \WP_Post ? Layout::page((int) $page->ID, $language) : '';
    }
}
