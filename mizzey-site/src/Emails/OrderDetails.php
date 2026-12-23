<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * The Order details email staff send from an order, as board Email-Order-Other draws it: the items, the totals, the two
 * boxes and one button. An order that needs payment says so and its button opens that order's own payment page; any
 * other order opens the order. OrderUpdates reads the order and draws it here (its kind "details").
 *
 * Register id: NOTF-11. See specs/077-emails-invoice-as-drawn, slice 6.
 */
final class OrderDetails
{
    /** @param array<string, mixed> $f */
    public static function html(array $f): string
    {
        $l = (string) $f['language'];
        [$label, $url] = self::action($f);

        return Layout::status('status-details', Layout::INDIGO, _x('Order details', 'email picture label', 'mizzey-site'))
            . Layout::heading($l, self::title())
            . Layout::text($l, self::lead($f), 'lead', 12, 0, 0)
            . Layout::pill($l, OrderUpdates::pillLine($f))
            . OrderConfirmed::items($f)
            . OrderUpdates::summary($f)
            . OrderConfirmed::boxes(self::quiet($f))
            . ('' !== $url ? Layout::button($l, $label, $url) : '');
    }

    public static function title(): string
    {
        return __('Your order details.', 'mizzey-site');
    }

    public static function preview(): string
    {
        return _x('Here are the details of your order.', 'email preview line', 'mizzey-site');
    }

    /** @param array<string, mixed> $f @return list<string> */
    public static function plain(array $f): array
    {
        [$label, $url] = self::action($f);
        $lines   = array_merge([self::title(), '', self::lead($f), OrderUpdates::pillLine($f, false), ''], OrderUpdates::itemsPlain($f), OrderUpdates::summaryPlain($f));
        $address = OrderConfirmed::addressLines($f);
        if ([] !== $address) {
            array_push($lines, __('Delivery address', 'mizzey-site'), ...$address);
            $lines[] = '';
        }
        $payment = OrderConfirmed::paymentLines(self::quiet($f), false);
        if ([] !== $payment) {
            array_push($lines, __('Payment', 'mizzey-site'), ...$payment);
            $lines[] = '';
        }

        return array_merge($lines, '' !== $url ? [Layout::plainLink($label, $url)] : []);
    }

    /** The Payment box says the payment only, and for cash what is still to be paid: the board leaves the delivery method out of it. @param array<string, mixed> $f @return array<string, mixed> */
    private static function quiet(array $f): array
    {
        return ['delivery_lines' => []] + (! empty($f['unpaid']) && null !== ($f['owed'] ?? null) ? ['total' => $f['owed']] : []) + $f;
    }

    /** @param array<string, mixed> $f */
    private static function lead(array $f): string
    {
        if ('' !== (string) ($f['pay'] ?? '')) {
            return __('An order has been created for you. You can pay for it when you are ready.', 'mizzey-site');
        }
        $date = (string) ($f['date'] ?? '');

        /* translators: %s: the day the order was placed, as in "22 November 2026". */
        return '' !== $date ? sprintf(__('Here are the details of your order placed on %s.', 'mizzey-site'), $date) : self::preview();
    }

    /** @param array<string, mixed> $f @return array{0:string,1:string} The one button: its words and its address. */
    private static function action(array $f): array
    {
        $pay = (string) ($f['pay'] ?? '');

        return '' !== $pay ? [__('Pay for this order', 'mizzey-site'), $pay] : [__('View your order', 'mizzey-site'), (string) ($f['view'] ?? '')];
    }
}
