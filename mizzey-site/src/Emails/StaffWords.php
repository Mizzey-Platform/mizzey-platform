<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * What each staff notice says: its tone, tag, subject, preview line, heading, sentences, button, and the facts under
 * them, from the facts its sender gives, in the language in use (board Email-Staff). StaffMail draws and sends it.
 * Words from outside the store are cleaned and cut here, and escaped where they are drawn.
 *
 * Register ids: NOTF-05, NOTF-13. See specs/077-emails-invoice-as-drawn, slice 6 (S6-6).
 */
final class StaffWords
{
    private const PRODUCT = 120;
    private const PERSON  = 60;
    private const REVIEW  = 500;
    private const TITLE   = 60;
    private const ANSWER  = 200;
    private const SKU     = 100;

    /**
     * @param array<string, mixed> $f
     * @return array{tone: string, tag: string, subject: string, preview: string, heading: string, text: list<string>, button: ?array{0: string, 1: string}, parts: list<array{0: string, 1: mixed}>}
     */
    public static function notice(array $f): array
    {
        return match ((string) $f['kind']) {
            'new-order', 'cancelled', 'failed'   => self::order($f),
            'payment-method'                     => self::paymentMethod($f),
            'low-stock', 'no-stock', 'backorder' => self::stock($f),
            'review'                             => self::review($f),
            'erp'                                => self::erp($f),
            'erp-differences'                    => self::differences($f),
            'erp-failed'                         => self::comparisonFailed($f),
            'burst'                              => self::burst($f),
            'summary'                            => self::summary($f),
            'test'                               => self::test($f),
            'new-user'                           => self::newUser($f),
            'data-request'                       => self::dataRequest($f),
            'report'                             => self::report($f),
        };
    }

    /**
     * @param list<string> $text
     * @param array{0: string, 1: string}|null $button A button without an address is left out.
     * @param list<array{0: string, 1: mixed}> $parts
     * @return array<string, mixed>
     */
    private static function say(string $tone, string $tag, string $subject, string $preview, string $heading, array $text, ?array $button, array $parts = []): array
    {
        return ['tone' => $tone, 'tag' => $tag, 'subject' => $subject, 'preview' => $preview, 'heading' => $heading, 'text' => $text, 'button' => ($button[1] ?? '') !== '' ? $button : null, 'parts' => $parts];
    }

    /** @param array<string, mixed> $f OrderConfirmed::facts() and what StaffNotices::order() adds. */
    private static function order(array $f): array
    {
        $kind   = (string) $f['kind'];
        $number = (string) $f['number'];
        $money  = static fn (float $amount, bool $less = false): string => str_replace(' ', "\u{00A0}", OrderConfirmed::money($f, $amount, false, $less));
        $total  = $money((float) $f['total']);
        $email  = StaffMail::clean((string) $f['email'], self::PRODUCT);
        $name   = StaffMail::clean((string) $f['customer'], self::PERSON) ?: _x('A customer', 'staff email', 'mizzey-site');
        $phone  = StaffMail::clean((string) $f['phone'], self::PERSON);
        $title  = StaffMail::clean((string) $f['method_title'], self::TITLE);
        $card   = _x('Card', 'staff email', 'mizzey-site');
        $paid   = (string) $f['payment'];

        // The payment, as the facts row says it and as a sentence does.
        [$payment, $by] = match (true) {
            $kind === 'failed'  => [[$paid === 'other' || $paid === 'cod' ? $title : $card, _x('Not paid', 'staff email', 'mizzey-site')], $title],
            $paid === 'cod'     => [
                $kind === 'new-order'
                    /* translators: %s: the amount the courier collects, as in "EGP 9,235". */
                    ? [_x('Cash on delivery', 'staff email', 'mizzey-site'), sprintf(_x('To collect: %s', 'staff email', 'mizzey-site'), $total)]
                    : [_x('Cash on delivery', 'staff email', 'mizzey-site')],
                _x('cash on delivery', 'staff email, inside a sentence', 'mizzey-site'),
            ],
            $paid === 'paid'    => [[__('Paid by card', 'mizzey-site')], _x('card', 'staff email, inside a sentence', 'mizzey-site')],
            $paid === 'waiting' => [[$card, __('Waiting for confirmation', 'mizzey-site')], _x('card', 'staff email, inside a sentence', 'mizzey-site')],
            default             => [[$title], $title],
        };

        $count = 0;
        $rows  = [];
        foreach (array_values((array) $f['items']) as $i => $item) {
            $count += (int) $item['quantity'];
            $rows[] = [
                [StaffMail::clean(implode(Layout::comma(), array_filter([(string) $item['name'], (string) $item['options']], static fn (string $v): bool => $v !== '')), self::PRODUCT), StaffMail::clean((string) ($f['skus'][$i] ?? ''), self::SKU)],
                number_format((int) $item['quantity']),
                $money((float) $item['amount']),
            ];
        }
        /* translators: %d: number of items in an order. */
        $items = sprintf(_nx('%d item', '%d items', $count, 'staff email', 'mizzey-site'), $count);

        $foot = [[_x('Subtotal', 'staff email', 'mizzey-site'), $money((float) $f['subtotal'] - (float) $f['saved'])]];
        foreach ((array) $f['discounts'] as [$label, $amount]) {
            $foot[] = [StaffMail::clean((string) $label, self::TITLE), $money((float) $amount, true)];
        }
        if ($f['delivery'] !== null) {
            $foot[] = [_x('Delivery', 'staff email', 'mizzey-site'), (float) $f['delivery'] > 0 ? $money((float) $f['delivery']) : _x('Free', 'staff email', 'mizzey-site')];
        }
        foreach ((array) $f['fees'] as [$label, $amount]) {
            $foot[] = [StaffMail::clean((string) $label, self::TITLE), $money((float) $amount, (float) $amount < 0)];
        }
        $foot[] = [_x('Total', 'staff email', 'mizzey-site'), $total];

        // Who receives it is named again only when it is not the customer.
        $to       = StaffMail::clean((string) ($f['address']['name'] ?? ''), self::PERSON);
        $toPhone  = StaffMail::clean((string) ($f['address']['phone'] ?? ''), self::PERSON);
        $address  = array_map(static fn ($line): string => StaffMail::clean((string) $line, 200), (array) ($f['address']['lines'] ?? []));
        $delivery = [StaffMail::clean((string) $f['method'], self::TITLE), $to !== $name ? $to : '', ...$address, $toPhone !== $phone ? $toPhone : ''];
        $facts    = [];
        foreach ([
            [_x('Customer', 'staff email', 'mizzey-site'), [$name, $phone, $email]],
            [_x('Payment', 'staff email', 'mizzey-site'), $payment],
            [_x('Delivery', 'staff email', 'mizzey-site'), $delivery],
            [_x('Placed', 'staff email', 'mizzey-site'), [(string) $f['placed']]],
            [_x('Customer note', 'staff email', 'mizzey-site'), [StaffMail::clean((string) $f['note'], self::REVIEW)]],
        ] as [$label, $values]) {
            $values = array_values(array_filter($values, static fn (string $v): bool => $v !== ''));
            if ($values !== []) {
                $facts[] = [$label, $values];
            }
        }
        $parts = [
            ['facts', $facts],
            ['table', ['head' => [[_x('Item', 'staff email', 'mizzey-site'), 62], [_x('Qty', 'staff email', 'mizzey-site'), 12], [_x('Total', 'staff email', 'mizzey-site'), 26]], 'rows' => $rows, 'foot' => $foot]],
        ];
        $button = [_x('Open the order', 'staff email', 'mizzey-site'), (string) $f['url']];

        if ($kind === 'cancelled') {
            /* translators: %s: order number. */
            $line = sprintf(_x('Order %s was cancelled', 'staff email', 'mizzey-site'), $number);

            return self::say('warning', _x('Order cancelled', 'staff email', 'mizzey-site'), $line, _x('Do not pack or ship it.', 'staff email', 'mizzey-site'), $line, [
                /* translators: 1: customer, 2: amount. */
                sprintf(_x('This order from %1$s, %2$s, was cancelled. Do not pack or ship it.', 'staff email', 'mizzey-site'), $name, $total),
            ], $button, $parts);
        }
        if ($kind === 'failed') {
            /* translators: %s: order number. */
            $line = sprintf(_x('Payment failed for order %s', 'staff email', 'mizzey-site'), $number);

            return self::say('danger', _x('Payment failed', 'staff email', 'mizzey-site'), $line, _x('Do not pack or ship it until it is paid.', 'staff email', 'mizzey-site'), $line, [
                sprintf(
                    $paid === 'other' || $paid === 'cod'
                        /* translators: 1: amount, 2: customer. */
                        ? _x('The payment of %1$s from %2$s did not go through. Do not pack or ship the order until it is paid.', 'staff email', 'mizzey-site')
                        /* translators: 1: amount, 2: customer. */
                        : _x('The card payment of %1$s from %2$s did not go through. Do not pack or ship the order until it is paid.', 'staff email', 'mizzey-site'),
                    $total,
                    $name
                ),
            ], $button, $parts);
        }

        return self::say(
            'info',
            _x('New order', 'staff email', 'mizzey-site'),
            /* translators: 1: order number, 2: amount. */
            sprintf(_x('New order %1$s, %2$s', 'staff email', 'mizzey-site'), $number, $total),
            /* translators: 1: customer, 2: "4 items", 3: payment method, as in "cash on delivery". */
            $by !== '' ? sprintf(_x('%1$s, %2$s, %3$s.', 'staff email', 'mizzey-site'), $name, $items, $by)
                /* translators: 1: customer, 2: "4 items". For an order with no payment method. */
                : sprintf(_x('%1$s, %2$s.', 'staff email', 'mizzey-site'), $name, $items),
            /* translators: 1: order number, 2: amount. */
            sprintf(_x('Order %1$s, %2$s', 'staff email', 'mizzey-site'), $number, $total),
            /* translators: 1: customer, 2: "4 items", 3: payment method, as in "cash on delivery". */
            [$by !== '' ? sprintf(_x('%1$s ordered %2$s. Payment: %3$s.', 'staff email', 'mizzey-site'), $name, $items, $by)
                /* translators: 1: customer, 2: "4 items". For an order with no payment method. */
                : sprintf(_x('%1$s ordered %2$s.', 'staff email', 'mizzey-site'), $name, $items)],
            $button,
            $parts
        );
    }

    /** @param array<string, mixed> $f title, when, url */
    private static function paymentMethod(array $f): array
    {
        $title = StaffMail::clean((string) $f['title'], self::TITLE);

        return self::say(
            'warning',
            _x('Payments', 'staff email', 'mizzey-site'),
            /* translators: %s: payment method. */
            sprintf(_x('A payment method was switched on: %s', 'staff email', 'mizzey-site'), $title),
            _x('Shoppers can now choose it at checkout.', 'staff email', 'mizzey-site'),
            /* translators: %s: payment method. */
            sprintf(_x('%s was switched on', 'staff email', 'mizzey-site'), $title),
            [_x('Shoppers can now choose it at checkout. If nobody on the team did this, switch it off and change the admin passwords.', 'staff email', 'mizzey-site')],
            [_x('Open payment settings', 'staff email', 'mizzey-site'), (string) $f['url']],
            [['facts', [[_x('Payment method', 'staff email', 'mizzey-site'), [$title]], [_x('Switched on', 'staff email', 'mizzey-site'), [self::at((int) $f['when'])]]]]]
        );
    }

    /** @param array<string, mixed> $f product, sku, url; left (low stock); order and quantity (backorder) */
    private static function stock(array $f): array
    {
        $product = StaffMail::clean((string) $f['product'], self::PRODUCT);
        $sku     = StaffMail::clean((string) $f['sku'], self::SKU);
        $facts   = $sku !== '' ? [[_x('SKU', 'staff email', 'mizzey-site'), [$sku], true]] : [];
        $button  = [_x('Open the product', 'staff email', 'mizzey-site'), (string) $f['url']];

        if ($f['kind'] === 'low-stock') {
            $left    = number_format((int) $f['left']);
            $line    = _x('This product has reached its low stock level.', 'staff email', 'mizzey-site');
            $facts[] = [_x('In stock', 'staff email', 'mizzey-site'), [$left]];

            return self::say(
                'warning',
                _x('Low stock', 'staff email', 'mizzey-site'),
                /* translators: 1: product, 2: number left. */
                sprintf(_x('Low stock: %1$s, %2$s left', 'staff email', 'mizzey-site'), $product, $left),
                $line,
                /* translators: 1: number left, 2: product. */
                sprintf(_x('%1$s left: %2$s', 'staff email', 'mizzey-site'), $left, $product),
                [$line],
                $button,
                [['facts', $facts]]
            );
        }
        if ($f['kind'] === 'no-stock') {
            /* translators: %s: product. */
            $line = sprintf(_x('Out of stock: %s', 'staff email', 'mizzey-site'), $product);

            return self::say('danger', _x('Out of stock', 'staff email', 'mizzey-site'), $line, _x('Shoppers cannot order it until new stock is recorded.', 'staff email preview line', 'mizzey-site'), $line, [_x('Shoppers cannot order it until new stock is recorded.', 'staff email', 'mizzey-site')], $button, $facts !== [] ? [['facts', $facts]] : []);
        }
        $quantity = number_format((int) $f['quantity']);
        $order    = (string) $f['order'];
        $facts[]  = [_x('Order', 'staff email', 'mizzey-site'), [$order]];
        $facts[]  = [_x('On backorder', 'staff email', 'mizzey-site'), [$quantity]];

        return self::say(
            'warning',
            _x('Backorder', 'staff email', 'mizzey-site'),
            /* translators: 1: product, 2: number, 3: order number. */
            sprintf(_x('On backorder: %1$s, %2$s in order %3$s', 'staff email', 'mizzey-site'), $product, $quantity, $order),
            _x('Ship them when the stock arrives.', 'staff email', 'mizzey-site'),
            /* translators: 1: number, 2: product. */
            sprintf(_x('%1$s on backorder: %2$s', 'staff email', 'mizzey-site'), $quantity, $product),
            /* translators: 1: order number, 2: number. */
            [sprintf(_x('Order %1$s includes %2$s that are not in stock yet. Ship them when the stock arrives.', 'staff email', 'mizzey-site'), $order, $quantity)],
            $button,
            [['facts', $facts]]
        );
    }

    /** @param array<string, mixed> $f product, reviewer, rating (0 for none), review, waiting, url */
    private static function review(array $f): array
    {
        $product = StaffMail::clean((string) $f['product'], self::PRODUCT);
        $name    = StaffMail::clean((string) $f['reviewer'], self::PERSON) ?: _x('A customer', 'staff email', 'mizzey-site');
        $review  = StaffMail::clean((string) $f['review'], self::REVIEW);
        $stars   = (int) $f['rating'];
        $waiting = (int) $f['waiting'];
        /* translators: 1: reviewer, 2: stars given. */
        $by = $stars > 0 ? sprintf(_x('%1$s, %2$d of 5 stars', 'staff email', 'mizzey-site'), $name, $stars) : $name;

        return self::say(
            'info',
            _x('Review', 'staff email', 'mizzey-site'),
            /* translators: %s: product. */
            sprintf(_x('A review is waiting for approval: %s', 'staff email', 'mizzey-site'), $product),
            _x('It does not show in the store until it is approved.', 'staff email', 'mizzey-site'),
            _x('A review is waiting for approval', 'staff email', 'mizzey-site'),
            /* translators: 1: reviewer, 2: product. */
            [sprintf(_x('%1$s reviewed %2$s. It does not show in the store until it is approved.', 'staff email', 'mizzey-site'), $name, $product)],
            [_x('Open the waiting reviews', 'staff email', 'mizzey-site'), (string) $f['url']],
            array_merge(
                [['quote', $review !== '' ? [$review, $by] : [$by, '']]],
                /* translators: %d: number of reviews. */
                $waiting > 0 ? [['note', sprintf(_nx('%d review is waiting in total.', '%d reviews are waiting in total.', $waiting, 'staff email', 'mizzey-site'), $waiting)]] : []
            )
        );
    }

    /**
     * What the stock queue's check found, one email whatever the number of things: the first is the subject, the others
     * are paragraphs under it.
     *
     * @param array<string, mixed> $f news (late, parked, drained), waiting, parked, oldest, retry (0 when it does not wait), url
     */
    private static function erp(array $f): array
    {
        $first = null;
        $text  = [];
        foreach ((array) $f['news'] as $news) {
            $part = self::erpNews((string) $news, $f);
            if ($first === null) {
                $first = $part;
                $text  = $part['text'];
                continue;
            }
            $text[] = $part['heading'] . '. ' . implode(' ', $part['text']);
        }

        return self::say($first['tone'], _x('ERP', 'staff email', 'mizzey-site'), $first['subject'], $first['preview'], $first['heading'], $text, self::erpButton($f));
    }

    /** @param array<string, mixed> $f */
    private static function erpNews(string $news, array $f): array
    {
        $waiting = (int) $f['waiting'];
        if ($news === 'late') {
            $go   = _x('The store keeps selling and sends them as soon as the ERP answers.', 'staff email', 'mizzey-site');
            /* translators: 1: date, 2: time. */
            $text = [sprintf(_x('The oldest was made on %1$s at %2$s.', 'staff email', 'mizzey-site'), self::date((int) $f['oldest']), self::time((int) $f['oldest'])) . ' ' . $go];
            if ((int) $f['retry'] > 0) {
                /* translators: %s: date and time. */
                $text[] = sprintf(_x('The ERP did not answer. The store tries again on %s.', 'staff email', 'mizzey-site'), self::at((int) $f['retry']));
            }

            return [
                'tone'    => 'warning',
                'subject' => _x('Stock changes are waiting to reach the ERP', 'staff email', 'mizzey-site'),
                'preview' => $go,
                /* translators: %s: number of stock changes. */
                'heading' => sprintf(_nx('%s stock change is waiting to reach the ERP', '%s stock changes are waiting to reach the ERP', $waiting, 'staff email', 'mizzey-site'), number_format($waiting)),
                'text'    => $text,
            ];
        }
        if ($news === 'parked') {
            $parked = (int) $f['parked'];

            return [
                'tone'    => 'danger',
                'subject' => _x('The ERP refused stock changes', 'staff email', 'mizzey-site'),
                'preview' => _x('They are kept aside for the team to check.', 'staff email', 'mizzey-site'),
                /* translators: %s: number of stock changes. */
                'heading' => sprintf(_nx('The ERP refused %s stock change', 'The ERP refused %s stock changes', $parked, 'staff email', 'mizzey-site'), number_format($parked)),
                // The names of the two buttons are the ERP screen's own (ErpSettings), so the words match what staff see.
                /* translators: 1 and 2: the names of two buttons on the ERP settings screen. */
                'text'    => [sprintf(_x('They are kept aside. Check them, then choose %1$s or %2$s on the ERP settings screen.', 'staff email', 'mizzey-site'), __('Retry parked', 'mizzey-site'), __('Discard (never sent)', 'mizzey-site'))],
            ];
        }
        $none = _x('Nothing is waiting now.', 'staff email', 'mizzey-site');
        /* translators: %s: number of stock changes. */
        $some = sprintf(_nx('%s recent change is still on its way.', '%s recent changes are still on their way.', $waiting, 'staff email', 'mizzey-site'), number_format($waiting));
        $line = _x('Stock changes are reaching the ERP again', 'staff email', 'mizzey-site');

        return [
            'tone'    => 'success',
            'subject' => $line,
            'preview' => $waiting === 0 ? $none : $some,
            'heading' => $line,
            'text'    => [$waiting === 0 ? _x('Every waiting stock change has reached the ERP.', 'staff email', 'mizzey-site') . ' ' . $none : $some],
        ];
    }

    /** @param array<string, mixed> $f count, compared, rows (name, sku, store, erp, waiting), not_in_erp, not_in_store, url */
    private static function differences(array $f): array
    {
        $count = (int) $f['count'];
        $rows  = [];
        foreach ((array) $f['rows'] as $row) {
            $name   = StaffMail::clean((string) $row['name'], self::PRODUCT);
            $sku    = StaffMail::clean((string) $row['sku'], self::SKU);
            $rows[] = [[$name, $sku], number_format((int) $row['store']), (string) $row['erp'], number_format((int) $row['waiting'])];
        }
        $parts = [['table', ['head' => [[_x('Item', 'staff email', 'mizzey-site'), 52], [_x('Store', 'staff email', 'mizzey-site'), 16], [_x('ERP', 'staff email table header', 'mizzey-site'), 16], [_x('Waiting', 'staff email', 'mizzey-site'), 16]], 'rows' => $rows]]];
        if ($count > count($rows)) {
            /* translators: %s: number of differences not listed. */
            $parts[] = ['note', sprintf(_x('and %s more', 'staff email', 'mizzey-site'), number_format($count - count($rows)))];
        }
        if ((int) $f['not_in_erp'] > 0 || (int) $f['not_in_store'] > 0) {
            /* translators: 1: number of store SKUs, 2: number of ERP SKUs. */
            $parts[] = ['note', sprintf(_x('%1$s store SKUs are not in the ERP, and %2$s ERP SKUs are not in the store.', 'staff email', 'mizzey-site'), number_format((int) $f['not_in_erp']), number_format((int) $f['not_in_store']))];
        }

        return self::say(
            'warning',
            _x('ERP', 'staff email', 'mizzey-site'),
            /* translators: %s: number of differences. */
            sprintf(_nx('The nightly stock comparison found %s difference with the ERP', 'The nightly stock comparison found %s differences with the ERP', $count, 'staff email', 'mizzey-site'), number_format($count)),
            _x('Nothing was changed. The figures are for the team to check.', 'staff email', 'mizzey-site'),
            /* translators: %s: number of differences. */
            sprintf(_nx('%s difference in the nightly stock comparison', '%s differences in the nightly stock comparison', $count, 'staff email', 'mizzey-site'), number_format($count)),
            /* translators: %s: number of items compared. */
            [sprintf(_nx('%s item was compared. Nothing was changed: the figures below are for the team to check.', '%s items were compared. Nothing was changed: the figures below are for the team to check.', (int) $f['compared'], 'staff email', 'mizzey-site'), number_format((int) $f['compared']))],
            self::erpButton($f),
            $parts
        );
    }

    /** @param array<string, mixed> $f answer, again, url */
    private static function comparisonFailed(array $f): array
    {
        return self::say(
            'danger',
            _x('ERP', 'staff email', 'mizzey-site'),
            _x('The nightly stock comparison with the ERP failed', 'staff email', 'mizzey-site'),
            _x('Nothing was changed. It runs again tomorrow night.', 'staff email', 'mizzey-site'),
            _x('The nightly stock comparison could not be completed', 'staff email', 'mizzey-site'),
            [
                rtrim(StaffMail::clean((string) $f['answer'], self::ANSWER), ' .') . '. '
                /* translators: 1: date, 2: time. */
                . sprintf(_x('Nothing was changed. The comparison runs again on %1$s at %2$s.', 'staff email', 'mizzey-site'), self::date((int) $f['again']), self::time((int) $f['again'])),
            ],
            self::erpButton($f)
        );
    }

    /** @param array<string, mixed> $f limit, number, minutes, url ('' for people who cannot open the screen) */
    private static function burst(array $f): array
    {
        $limit = StaffMail::clean((string) $f['limit'], self::PRODUCT);

        return self::say(
            'danger',
            _x('Security', 'staff email', 'mizzey-site'),
            /* translators: %s: the limit's name. */
            sprintf(_x('Many requests refused: %s', 'staff email', 'mizzey-site'), $limit),
            _x('The store keeps refusing them while they go on.', 'staff email', 'mizzey-site'),
            /* translators: 1: number of requests, 2: number of minutes. */
            sprintf(_x('%1$d or more requests refused in %2$d minutes', 'staff email', 'mizzey-site'), $f['number'], $f['minutes']),
            /* translators: %s: the limit's name. */
            [sprintf(_x('Limit: %s. The store keeps refusing them while they go on. If this limit bursts again, the next alert comes an hour from now at the earliest.', 'staff email', 'mizzey-site'), $limit)],
            [_x('Open the store limits', 'staff email', 'mizzey-site'), (string) $f['url']]
        );
    }

    /** @param array<string, mixed> $f from, to, limits (label, refusals, peak), networks, accounts (null: not known), more, failed, open, last (0 when no day was left out), url */
    private static function summary(array $f): array
    {
        $rows = [];
        $all  = 0;
        foreach ((array) $f['limits'] as $limit) {
            $all   += (int) $limit['refusals'];
            $rows[] = [[StaffMail::clean((string) $limit['label'], self::PRODUCT), ''], number_format((int) $limit['refusals']), number_format((int) $limit['peak'])];
        }
        $networks = number_format((int) $f['networks']);
        $lockouts = match (true) {
            /* translators: %s: number of lockouts. */
            $f['accounts'] === null => sprintf(_x('%s by network address; by account: not available, as the sign-in records could not be read', 'staff email', 'mizzey-site'), $networks),
            /* translators: 1 and 2: number of lockouts. */
            (bool) $f['more']       => sprintf(_x('%1$s by network address, %2$s or more by account', 'staff email', 'mizzey-site'), $networks, number_format((int) $f['accounts'])),
            /* translators: 1 and 2: number of lockouts. */
            default                 => sprintf(_x('%1$s by network address, %2$s by account', 'staff email', 'mizzey-site'), $networks, number_format((int) $f['accounts'])),
        };
        $facts = [
            [_x('Sign-in lockouts', 'staff email', 'mizzey-site'), [$lockouts]],
            /* translators: 1: number of failed checks, 2: number of forms. */
            [_x('Turnstile', 'staff email', 'mizzey-site'), [sprintf(_x('%1$s failed checks, %2$s forms let through because the check could not run', 'staff email', 'mizzey-site'), number_format((int) $f['failed']), number_format((int) $f['open']))]],
        ];
        /* translators: 1 and 2: date and time. */
        $text = [sprintf(_x('From %1$s to %2$s.', 'staff email', 'mizzey-site'), self::at((int) $f['from']), self::at((int) $f['to']))];
        if ((int) $f['last'] > 0) {
            /* translators: 1 and 2: date and time. */
            $text[] = sprintf(_x('The time from %1$s to %2$s is not in any summary: the daily task ran late, or the message reached nobody.', 'staff email', 'mizzey-site'), self::at((int) $f['last']), self::at((int) $f['from']));
        }
        /* translators: %s: number of requests. */
        $line = sprintf(_nx('%s request refused in the last day', '%s requests refused in the last day', $all, 'staff email', 'mizzey-site'), number_format($all));

        return self::say(
            'info',
            _x('Security', 'staff email', 'mizzey-site'),
            /* translators: %s: date. */
            sprintf(_x('Store limits: daily summary, %s', 'staff email', 'mizzey-site'), self::date((int) $f['to'])),
            /* translators: %s: number of requests. */
            sprintf(_nx('%s request refused in the last day.', '%s requests refused in the last day.', $all, 'staff email preview line', 'mizzey-site'), number_format($all)),
            $line,
            $text,
            [_x('Open the store limits', 'staff email', 'mizzey-site'), (string) $f['url']],
            [
                ...($rows !== [] ? [['table', ['head' => [[_x('Limit', 'staff email', 'mizzey-site'), 52], [_x('Refused', 'staff email', 'mizzey-site'), 22], [_x('Most in an hour', 'staff email', 'mizzey-site'), 26]], 'rows' => $rows]]] : []),
                ['facts', $facts],
            ]
        );
    }

    /** @param array<string, mixed> $f url */
    private static function test(array $f): array
    {
        return self::say(
            'success',
            _x('Email', 'staff email', 'mizzey-site'),
            _x('Mizzey: email delivery test', 'staff email', 'mizzey-site'),
            _x('Email is working.', 'staff email', 'mizzey-site'),
            _x('Email is working', 'staff email', 'mizzey-site'),
            [_x('This test was sent from the store\'s email settings. If you can read it, the store\'s emails are being delivered.', 'staff email', 'mizzey-site')],
            [_x('Open email settings', 'staff email', 'mizzey-site'), (string) $f['url']]
        );
    }

    /** @param array<string, mixed> $f username, email, url */
    private static function newUser(array $f): array
    {
        $username = StaffMail::clean((string) $f['username'], self::PERSON);

        return self::say(
            'info',
            _x('Accounts', 'staff email', 'mizzey-site'),
            /* translators: %s: username. */
            sprintf(_x('A new account was made: %s', 'staff email', 'mizzey-site'), $username),
            _x('An account was added to the store.', 'staff email', 'mizzey-site'),
            _x('A new account was made', 'staff email', 'mizzey-site'),
            [_x('An account was added to the store. If nobody on the team expected it, open the user and check it.', 'staff email', 'mizzey-site')],
            [_x('Open the user', 'staff email', 'mizzey-site'), (string) $f['url']],
            [['facts', [[_x('Username', 'staff email', 'mizzey-site'), [$username]], [_x('Email', 'staff email label', 'mizzey-site'), [StaffMail::clean((string) $f['email'], self::PRODUCT)]]]]]
        );
    }

    /** @param array<string, mixed> $f request, email, url */
    private static function dataRequest(array $f): array
    {
        $line = _x('A customer confirmed a personal data request', 'staff email', 'mizzey-site');

        return self::say(
            'info',
            _x('Privacy', 'staff email', 'mizzey-site'),
            $line,
            _x('It is waiting for the team to complete it.', 'staff email', 'mizzey-site'),
            $line,
            [_x('The request is waiting for the team to complete it on the privacy requests screen.', 'staff email', 'mizzey-site')],
            [_x('Open privacy requests', 'staff email', 'mizzey-site'), (string) $f['url']],
            [['facts', [[_x('Request', 'staff email', 'mizzey-site'), [StaffMail::clean((string) $f['request'], self::PRODUCT)]], [_x('Customer', 'staff email', 'mizzey-site'), [StaffMail::clean((string) $f['email'], self::PRODUCT)]]]]]
        );
    }

    /** @param array<string, mixed> $f name, url */
    private static function report(array $f): array
    {
        $name = StaffMail::clean((string) $f['name'], self::TITLE);

        return self::say(
            'info',
            _x('Reports', 'staff email', 'mizzey-site'),
            /* translators: %s: report name. */
            sprintf(_x('Your report is ready to download: %s', 'staff email', 'mizzey-site'), $name),
            _x('The export you asked for is ready.', 'staff email', 'mizzey-site'),
            /* translators: %s: report name. */
            sprintf(_x('Your %s report is ready', 'staff email', 'mizzey-site'), $name),
            [_x('The export you asked for is ready to download.', 'staff email', 'mizzey-site')],
            [_x('Download the report', 'staff email', 'mizzey-site'), (string) $f['url']]
        );
    }

    /** @param array<string, mixed> $f @return array{0: string, 1: string} */
    private static function erpButton(array $f): array
    {
        return [_x('Open the ERP settings', 'staff email', 'mizzey-site'), (string) $f['url']];
    }

    /** "23 December 2026, 10:49", in the site's time zone. */
    public static function at(int $time): string
    {
        return self::date($time) . Layout::comma() . self::time($time);
    }

    private static function date(int $time): string
    {
        return (string) wp_date(_x('j F Y', 'order email date format, PHP date letters', 'mizzey-site'), $time);
    }

    private static function time(int $time): string
    {
        return (string) wp_date('H:i', $time);
    }
}
