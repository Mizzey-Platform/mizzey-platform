<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Emails\Shipped;
use MizzeySite\Invoices\InvoiceNumber;
use MizzeySite\Orders\NextSteps;
use MizzeySite\Orders\StatusModel;
use MizzeySite\Payments\PayTabs\PayTabsProvider;
use MizzeySite\Shipping\CarrierStatus;
use MizzeySite\Shipping\CodReconciliation;

/**
 * An order as the assistant sees it. A row of a list says whose order it is by a first name and a city and no more.
 * One order opened has what the task needs, with the name part of the email hidden, and never the network address, the
 * device, a payment token, a card or the customer's other orders.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 2.
 */
final class OrderView
{
    /** The statuses of the store's orders, in the order the work goes. */
    public const STATUSES = [
        'pending', 'failed', 'on-hold', 'processing', StatusModel::PREPARING, StatusModel::SHIPPED, StatusModel::OUT_FOR_DELIVERY,
        StatusModel::COD_COLLECTED, 'completed', StatusModel::DELIVERY_FAILED, 'cancelled', 'refunded',
    ];

    /** The most items and the most notes of one order in an answer. */
    public const ITEMS = 50;
    public const NOTES = 20;

    /** A shop order by its number; null for anything else, a refund and an unfinished checkout included. */
    public static function find(int $number): ?\WC_Order
    {
        $order = $number > 0 ? wc_get_order($number) : false;
        if (! $order instanceof \WC_Order || $order->get_type() !== 'shop_order' || ! in_array('wc-' . self::code($order), self::statuses(), true)) {
            return null;
        }

        return $order;
    }

    /** @return list<string> Every status an order can have, without a checkout that was never placed. */
    public static function statuses(): array
    {
        return array_values(array_diff(array_keys(wc_get_order_statuses()), ['wc-checkout-draft']));
    }

    /** @return array<string,mixed> */
    public static function row(\WC_Order $order, string $language): array
    {
        $city = (string) $order->get_shipping_city();

        return self::state($order, $language) + [
            'customer_text' => [
                // The checkout asks for the whole name in one field, so the first word is the first name.
                'first_name' => CustomerText::first((string) $order->get_billing_first_name()),
                'city'       => CustomerText::short($city !== '' ? $city : (string) $order->get_billing_city()),
            ],
        ];
    }

    /** @return array<string,mixed> */
    public static function open(\WC_Order $order, string $language): array
    {
        $shipping = (string) $order->get_formatted_shipping_address();
        $address  = $shipping !== '' ? $shipping : (string) $order->get_formatted_billing_address();
        $phone    = (string) $order->get_shipping_phone();
        $name     = trim((string) $order->get_formatted_shipping_full_name());
        $shipment = Shipped::shipment($order);
        $cash     = CodReconciliation::of($order);
        $refunded = (float) $order->get_total_refunded();
        $items    = $order->get_items();
        $notes    = wc_get_order_notes(['order_id' => $order->get_id()]);
        $view     = self::state($order, $language) + [
            'refunded'   => $refunded > 0 ? self::money($refunded, $order) : '',
            'invoice'    => InvoiceNumber::issuable($order) ? InvoiceNumber::of($order->get_id()) : '',
            'items'      => self::items($items, $order),
            'items_not_shown' => max(0, count($items) - self::ITEMS),
            'shipment'   => $shipment['carrier'] . $shipment['tracking'] . $shipment['url'] === '' ? [] : [
                'carrier'  => CustomerText::own($shipment['carrier']),
                'tracking' => CustomerText::own($shipment['tracking']),
                'link'     => CustomerText::own($shipment['url']),
            ],
            'cash'       => ! StatusModel::isCash($order) ? [] : [
                'collected'    => $cash['collected'],
                'collected_at' => $cash['collected_at'] > 0 ? self::date($cash['collected_at']) : '',
                'remitted'     => $cash['remitted'],
                'remitted_at'  => $cash['remitted_at'],
                'reference'    => CustomerText::own($cash['reference']),
            ],
            'next_moves' => array_map(static fn (array $button): array => [
                'status'      => self::status($button['status'], $language),
                'status_code' => $button['status'],
                'button'      => $button['label'],
            ], NextSteps::buttons($order)),
            'order_page' => ['says' => NextSteps::notes($order), 'address' => $order->get_edit_order_url()],
        ];

        // The empty parts are left out, and what other people wrote comes last.
        return array_filter($view, static fn ($part): bool => ! in_array($part, ['', [], 0], true)) + [
            'customer_text' => array_filter([
                'name'           => CustomerText::clean($name !== '' ? $name : (string) $order->get_formatted_billing_full_name()),
                'phone'          => CustomerText::clean($phone !== '' ? $phone : (string) $order->get_billing_phone()),
                'email'          => CustomerText::email((string) $order->get_billing_email()),
                'address'        => CustomerText::clean((string) preg_replace('/<br\s*\/?>/i', ', ', $address)),
                'customer_note'  => CustomerText::note((string) $order->get_customer_note()),
                'carrier_review' => CustomerText::note((string) $order->get_meta(CarrierStatus::REVIEW)),
            ], static fn (string $text): bool => $text !== ''),
            'notes'         => self::notes($notes),
        ] + (count($notes) > self::NOTES ? ['notes_not_shown' => count($notes) - self::NOTES] : []);
    }

    /**
     * The sentence, the notice when somebody else's words are in the data, and the data: one line of JSON, so no text
     * in it can start a line of its own.
     *
     * @param array<array-key,mixed> $data
     */
    public static function answer(string $sentence, array $data, bool $carries, string $language): string
    {
        $lines   = [$sentence];
        if ($carries) {
            $lines[] = Words::say('customer_text_notice', $language);
        }
        $lines[] = (string) wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return implode("\n", $lines);
    }

    /** A status in the language of the call; one that another plugin added, by the name the admin shows. */
    public static function status(string $status, string $language): string
    {
        return in_array($status, self::STATUSES, true) ? Words::sentence('status_' . $status, $language) : StatusModel::name($status);
    }

    /** @return array<string,mixed> What a row and an open order both say. */
    private static function state(\WC_Order $order, string $language): array
    {
        $placed = $order->get_date_created();

        return [
            'number'      => (int) $order->get_id(),
            'date'        => $placed === null ? '' : self::date($placed->getTimestamp()),
            'status'      => self::status(self::code($order), $language),
            'status_code' => self::code($order),
            'total'       => self::money((float) $order->get_total(), $order),
            'payment'     => self::payment($order, $language),
        ];
    }

    private static function code(\WC_Order $order): string
    {
        return StatusModel::bare((string) $order->get_status());
    }

    /** How it is paid, never by the title kept on the order: that one can name a card. */
    private static function payment(\WC_Order $order, string $language): string
    {
        $method = (string) $order->get_payment_method();
        if ($method === '') {
            return '';
        }
        if (StatusModel::isCash($order)) {
            return Words::say('payment_cash', $language);
        }
        if ($method === PayTabsProvider::ID) {
            $paid = ! in_array(self::code($order), ['pending', 'failed'], true) && $order->get_date_paid() !== null;

            return Words::say($paid ? 'payment_card' : 'payment_card_unpaid', $language);
        }
        $gateway = WC()->payment_gateways()->payment_gateways()[$method] ?? null;

        return CustomerText::own($gateway === null ? $method : (string) $gateway->get_method_title());
    }

    private static function money(float $amount, \WC_Order $order): string
    {
        return number_format($amount, wc_get_price_decimals(), '.', '') . ' ' . $order->get_currency();
    }

    private static function date(int $at): string
    {
        return (string) wp_date('Y-m-d H:i', $at);
    }

    /**
     * @param array<int,\WC_Order_Item> $all
     * @return list<array<string,mixed>>
     */
    private static function items(array $all, \WC_Order $order): array
    {
        $items = [];
        foreach (array_slice($all, 0, self::ITEMS) as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
            $items[] = [
                'sku'           => $product instanceof \WC_Product ? CustomerText::own((string) $product->get_sku()) : '',
                'quantity'      => (int) $item->get_quantity(),
                'total'         => self::money((float) $item->get_total(), $order),
                'customer_text' => ['name' => CustomerText::clean((string) $item->get_name())],
            ];
        }

        return $items;
    }

    /**
     * The newest notes. Who wrote a note is left out. A note the store wrote itself can still name a staff account in
     * its own sentence, like who reviewed a carrier status.
     *
     * @param array<int,\stdClass> $all
     * @return list<array<string,mixed>>
     */
    private static function notes(array $all): array
    {
        $notes = [];
        foreach (array_slice($all, 0, self::NOTES) as $note) {
            $notes[] = [
                'date'          => $note->date_created === null ? '' : self::date($note->date_created->getTimestamp()),
                'to_customer'   => (bool) $note->customer_note,
                'customer_text' => ['note' => CustomerText::note((string) $note->content)],
            ];
        }

        return $notes;
    }
}
