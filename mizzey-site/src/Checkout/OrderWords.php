<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use MizzeySite\Account\AddressForm;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Invoices\InvoiceReceipt;

/**
 * What an order's pages, its email and its receipt say from what the order stores, in the language of the page and not
 * the one it was placed in (specs/074): the delivery address as the checkout's done line says it, the name of the
 * delivery method, and a line's name with its options once. The courier, the packing slip and the order screen read the
 * stored fields themselves.
 */
final class OrderWords
{
    /** The delivery names the shop uses, English as the key's words: an order keeps the name in the language it was placed in. */
    private const METHODS = [
        'free-delivery' => 'توصيل مجاني', 'delivery' => 'التوصيل', 'standard-delivery' => 'توصيل عادي', 'express-delivery' => 'توصيل سريع',
    ];

    /**
     * The parts of an order's address, the city and the district in the page's language. Null when the order does not
     * have them (an older order, or one made by staff), or when staff wrote its second line by hand: those print the
     * stored lines.
     *
     * @return array<string,string>|null
     */
    public static function parts(\WC_Order $order, string $type = 'shipping'): ?array
    {
        $meta = static fn (string $key): string => trim((string) $order->get_meta("_wc_{$type}/{$key}"));
        $get = static fn (string $field): string => trim((string) $order->{"get_{$type}_{$field}"}());
        if ('' === $meta(EgyptianAddress::BUILDING) || $get('address_2') !== trim((string) $order->get_meta(EgyptianAddress::LINE . $type))) {
            return null;
        }
        [$city, $district] = AddressDirectory::shown($get('state'), $get('city'), $meta(EgyptianAddress::DISTRICT));

        return [
            'state' => $get('state'), 'city' => $city, 'district' => $district, 'address_1' => $get('address_1'),
            'place' => $meta(EgyptianAddress::PLACE), 'building' => $meta(EgyptianAddress::BUILDING),
            'floor' => $meta(EgyptianAddress::FLOOR), 'apartment' => $meta(EgyptianAddress::APARTMENT),
        ];
    }

    /**
     * The street line and the area line, or null as parts() says. The area line leaves the district out where the street
     * is the district itself, in either language, so an address names its area once (specs/071 FR-024); parts() keeps it.
     *
     * @return array{0:string,1:string}|null
     */
    public static function address(\WC_Order $order, string $type = 'shipping'): ?array
    {
        $parts = self::parts($order, $type);

        if (null === $parts) {
            return null;
        }
        $stored = [
            'state' => $parts['state'], 'city' => trim((string) $order->{"get_{$type}_city"}()),
            'district' => trim((string) $order->get_meta("_wc_{$type}/" . EgyptianAddress::DISTRICT)), 'address_1' => $parts['address_1'],
        ];
        $once = '' === AddressForm::district($stored) || InvoiceReceipt::repeats($parts['address_1'], $parts['district']);

        return [CheckoutAddress::street($parts), CheckoutAddress::area($once ? ['district' => ''] + $parts : $parts)];
    }

    /** A delivery method's name in the page's language; a name the shop does not know is the staff's, kept as written. */
    public static function method(string $name): string
    {
        $name = trim($name);
        $known = [
            'free-delivery' => __('Free delivery', 'mizzey-site'),
            'delivery' => __('Delivery', 'mizzey-site'),
            'standard-delivery' => __('Standard delivery', 'mizzey-site'),
            'express-delivery' => __('Express delivery', 'mizzey-site'),
        ];
        foreach (self::METHODS as $key => $arabic) {
            if (0 === strcasecmp($name, str_replace('-', ' ', $key)) || $name === $arabic) {
                return $known[$key];
            }
        }

        return $name;
    }

    /**
     * An ordered line's name without its options, and its options, said once. An option deleted since prints its slug:
     * the words the ordered name has for it are said instead, while the product keeps its name. With the product gone or
     * renamed too, the slug stays after the name as ordered. The name is returned as stored, a "<" in it included: the
     * page that prints it escapes it.
     *
     * @return array{0:string,1:string}
     */
    public static function item(\WC_Order_Item_Product $item): array
    {
        $values = static fn (array $fields): array => array_values(array_filter(array_map(
            static fn ($field): string => trim(wp_strip_all_tags((string) $field->display_value)),
            $fields
        ), static fn (string $value): bool => '' !== $value));
        $name = trim((string) $item->get_name());
        $all = $values($item->get_formatted_meta_data('_', true));
        $product = $item->get_product();
        // The product's own name while the order still carries it; a product renamed or gone since keeps the name ordered.
        $title = $product instanceof \WC_Product_Variation ? trim((string) $product->get_title()) : '';
        $end = ' - ' . implode(', ', $all);
        if ($name === $title) {
            $name = $title;
        } elseif ([] !== $all && str_ends_with($name, $end)) {
            // Before the title: a product renamed to the start of the ordered name ("Shirt") loses none of its words.
            $name = substr($name, 0, -strlen($end));
        } elseif ('' !== $title && str_starts_with($name, $title . ' - ')) {
            $ordered = explode(', ', substr($name, strlen($title . ' - ')));
            if (count($ordered) === count($all)) {
                $all = array_map(static fn (string $value, string $words): string => rawurldecode(sanitize_title($words)) === $value ? $words : $value, $all, $ordered);
            }
            $name = $title;
        } else {
            // The name says its options in its own way: only what it does not say follows.
            $all = $values($item->get_formatted_meta_data());
        }

        return [$name, implode(_x(', ', 'option values', 'mizzey-site'), $all)];
    }
}
