<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Account;

use MizzeySite\Accounts\PhoneSignIn;
use MizzeySite\Accounts\PhoneWords;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Security\InputLengths;

defined('ABSPATH') || exit;

/**
 * The customer's address book (ACCT-04): add, edit, delete, set default.
 *
 * WooCommerce keeps one billing and one shipping address on the account. The book keeps up to ten addresses on the
 * account (`_mizzey_addresses`), each in the Egyptian structure of specs/019 and specs/050 (name, mobile, governorate, city,
 * district, the kind of place, street or compound, building, floor, apartment, landmark). Setting one as the default copies it into WooCommerce's own billing and shipping
 * address, which the checkout prefills (CHK-02); its mobile number goes to the shipping phone only, as the billing phone
 * is the number the customer signs in with (specs/017). Deleting the default leaves WooCommerce's copy as it is. The REST
 * routes act on the signed-in customer's own book only (WordPress's REST cookie sign-in, with its nonce); the designed
 * screen is specs/069 slice 6. The default checkbox is authoritative: adding without choosing a default leaves none;
 * clearing the current default, like deleting it, leaves WooCommerce's last checkout copy unchanged. Every write,
 * including a form's place-choice refresh, shares a 30-request fixed 15-minute limit under the book's lock.
 *
 * - `GET    mizzey/v1/account/addresses`            the book
 * - `POST   mizzey/v1/account/addresses`            add one
 * - `PUT    mizzey/v1/account/addresses/{id}`       edit one
 * - `DELETE mizzey/v1/account/addresses/{id}`       delete one
 * - `POST   mizzey/v1/account/addresses/{id}/default` make it the default
 *
 * Register ids: ACCT-04. See specs/022-my-account.
 */
final class AddressBook
{
    public const META     = '_mizzey_addresses';
    public const CAPACITY = 10;
    public const FIELDS   = ['first_name', 'last_name', 'phone', 'state', 'city', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark'];
    private const REQUIRED = ['first_name', 'last_name', 'phone', 'state', 'city', 'district', 'place', 'address_1', 'building'];
    /** Asked of a flat or an office, not of a villa. */
    private const STACKED = ['floor', 'apartment'];
    /** The longest each part may be, in characters; a longer one is refused, never cut (specs/070, FR-011). */
    public const LENGTHS = ['first_name' => InputLengths::NAME, 'last_name' => InputLengths::NAME, 'phone' => 32, 'state' => 10, 'city' => 80, 'district' => 80, 'place' => 10, 'address_1' => InputLengths::ADDRESS, 'building' => 40, 'floor' => 20, 'apartment' => 20, 'landmark' => 120];
    /** The book's part and the checkout's field it is kept in. */
    private const CHECKOUT = ['district' => EgyptianAddress::DISTRICT, 'place' => EgyptianAddress::PLACE, 'building' => EgyptianAddress::BUILDING, 'floor' => EgyptianAddress::FLOOR, 'apartment' => EgyptianAddress::APARTMENT, 'landmark' => EgyptianAddress::LANDMARK];

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        $own = static fn (): bool => is_user_logged_in();
        $id  = ['id' => ['type' => 'string', 'required' => true, 'pattern' => '^[a-z0-9]{12}$']];
        register_rest_route('mizzey/v1', '/account/addresses', [
            ['methods' => 'GET', 'callback' => [self::class, 'listRoute'], 'permission_callback' => $own],
            ['methods' => 'POST', 'callback' => [self::class, 'addRoute'], 'permission_callback' => $own],
        ]);
        register_rest_route('mizzey/v1', '/account/addresses/(?P<id>[a-z0-9]{12})', [
            ['methods' => 'PUT', 'callback' => [self::class, 'editRoute'], 'permission_callback' => $own, 'args' => $id],
            ['methods' => 'DELETE', 'callback' => [self::class, 'deleteRoute'], 'permission_callback' => $own, 'args' => $id],
        ]);
        register_rest_route('mizzey/v1', '/account/addresses/(?P<id>[a-z0-9]{12})/default', [
            ['methods' => 'POST', 'callback' => [self::class, 'defaultRoute'], 'permission_callback' => $own, 'args' => $id],
        ]);
    }

    /**
     * Runs a change of the customer's book under a MySQL named lock, so two requests at once cannot overwrite each
     * other's change; the book is read afresh inside it.
     *
     * @template T
     * @param callable(): T $work
     * @return T|\WP_Error
     */
    private static function locked(int $userId, callable $work)
    {
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . 'address_book_' . $userId, 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return new \WP_Error('mizzey_address_busy', __('Please try again in a moment.', 'mizzey-site'), ['status' => 409]);
        }
        try {
            wp_cache_delete($userId, 'user_meta');
            $limited = AddressForm::limit($userId);
            if (null !== $limited) { return $limited; }
            return $work();
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /** @return list<array<string,mixed>> */
    public static function all(int $userId): array
    {
        $book = get_user_meta($userId, self::META, true);

        $empty = array_fill_keys(self::FIELDS, '') + ['id' => '', 'country' => 'EG', 'default' => false];
        return is_array($book) ? array_map(static fn (array $address): array => $address + $empty, array_values($book)) : [];
    }

    /** A place-choice refresh shares the write budget and checks an edit's ownership before redisplay. */
    public static function refresh(int $userId, string $id): true|\WP_Error
    {
        return self::locked($userId, static fn () => '' === $id || null !== self::find(self::all($userId), $id) ? true : self::missing());
    }

    /**
     * Adds an address; its id, or the reason it was refused.
     *
     * @param array<string,mixed> $input
     */
    public static function add(int $userId, array $input, array $skip = []): string|\WP_Error
    {
        return self::locked($userId, static fn () => self::addUnlocked($userId, $input, $skip));
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string>        $skip Parts the caller does not ask for (the checkout's one-word name has no last name).
     */
    private static function addUnlocked(int $userId, array $input, array $skip = []): string|\WP_Error
    {
        $book = self::all($userId);
        if (count($book) >= self::CAPACITY) {
            /* translators: %d: the most addresses a book holds. */
            return new \WP_Error('mizzey_address_full', sprintf(__('Your address book holds up to %d addresses.', 'mizzey-site'), self::CAPACITY), ['status' => 409]);
        }
        $address = self::clean($input, $skip);
        if ($address instanceof \WP_Error) {
            return $address;
        }
        $address['id']      = strtolower(wp_generate_password(12, false, false));
        $address['default'] = ($input['use_default'] ?? '') === '1';
        if ($address['default']) {
            foreach ($book as &$entry) {
                $entry['default'] = false;
            }
            unset($entry);
        }
        $book[]             = $address;
        self::store($userId, $book);
        if ($address['default']) {
            self::copyToWooCommerce($userId, $address);
        }

        return $address['id'];
    }

    /**
     * Edits an address. A one-word name is a whole name, as at the checkout (spec 074), so the last name may be empty.
     *
     * @param array<string,mixed> $input
     */
    public static function edit(int $userId, string $id, array $input): true|\WP_Error
    {
        return self::locked($userId, static fn () => self::editUnlocked($userId, $id, $input, ['last_name']));
    }

    /**
     * The checkout's address joins the book (specs/074): an entry with the same address is kept as it is, a correction
     * in the same checkout changes the entry that checkout wrote ($wrote), anything else is added. Read and written
     * under the book's lock.
     *
     * @param array<string,mixed> $input
     * @param list<string>        $skip
     * @return array{id:string,wrote:bool}|\WP_Error
     */
    public static function keep(int $userId, array $input, string $wrote, array $skip = []): array|\WP_Error
    {
        return self::locked($userId, static function () use ($userId, $input, $wrote, $skip) {
            $book = self::all($userId);
            $parts = array_diff(self::FIELDS, ['phone']);
            foreach ($book as $entry) {
                $same = true;
                foreach ($parts as $part) {
                    $same = $same && (string) ($entry[$part] ?? '') === (string) ($input[$part] ?? '');
                }
                if ($same) {
                    return ['id' => (string) $entry['id'], 'wrote' => false];
                }
            }
            if ('' !== $wrote && null !== self::find($book, $wrote)) {
                $done = self::editUnlocked($userId, $wrote, $input, $skip);
                return true === $done ? ['id' => $wrote, 'wrote' => true] : $done;
            }
            $id = self::addUnlocked($userId, $input, $skip);
            return is_string($id) ? ['id' => $id, 'wrote' => true] : $id;
        });
    }

    /**
     * @param array<string,mixed> $input
     * @param list<string>        $skip
     */
    private static function editUnlocked(int $userId, string $id, array $input, array $skip = []): true|\WP_Error
    {
        $book  = self::all($userId);
        $index = self::find($book, $id);
        if ($index === null) {
            return self::missing();
        }
        $address = self::clean($input, $skip);
        if ($address instanceof \WP_Error) {
            return $address;
        }
        $default = array_key_exists('use_default', $input) ? '1' === $input['use_default'] : (bool) $book[$index]['default'];
        $book[$index] = array_merge($address, ['id' => $id, 'default' => $default]);
        if (($input['use_default'] ?? '') === '1') {
            foreach ($book as $i => &$entry) {
                $entry['default'] = $i === $index;
            }
            unset($entry);
        }
        self::store($userId, $book);
        if ($book[$index]['default']) {
            self::copyToWooCommerce($userId, $book[$index]);
        }

        return true;
    }

    public static function delete(int $userId, string $id): true|\WP_Error
    {
        return self::locked($userId, static function () use ($userId, $id) {
            $book  = self::all($userId);
            $index = self::find($book, $id);
            if ($index === null) {
                return self::missing();
            }
            array_splice($book, $index, 1);
            // FR-010: no replacement default; WooCommerce keeps its last checkout copy.
            self::store($userId, $book);

            return true;
        });
    }

    public static function makeDefault(int $userId, string $id): true|\WP_Error
    {
        return self::locked($userId, static fn () => self::makeDefaultUnlocked($userId, $id));
    }

    private static function makeDefaultUnlocked(int $userId, string $id): true|\WP_Error
    {
        $book  = self::all($userId);
        $index = self::find($book, $id);
        if ($index === null) {
            return self::missing();
        }
        foreach ($book as $i => $address) {
            $book[$i]['default'] = $i === $index;
        }
        self::store($userId, $book);
        self::copyToWooCommerce($userId, $book[$index]);

        return true;
    }

    public static function listRoute(): \WP_REST_Response
    {
        return new \WP_REST_Response(['addresses' => self::all(get_current_user_id())], 200);
    }

    public static function addRoute(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $id = self::add(get_current_user_id(), (array) $request->get_json_params() + (array) $request->get_body_params());

        return $id instanceof \WP_Error ? $id : new \WP_REST_Response(['id' => $id, 'addresses' => self::all(get_current_user_id())], 201);
    }

    public static function editRoute(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $done = self::edit(get_current_user_id(), (string) $request['id'], (array) $request->get_json_params() + (array) $request->get_body_params());

        return $done instanceof \WP_Error ? $done : new \WP_REST_Response(['addresses' => self::all(get_current_user_id())], 200);
    }

    public static function deleteRoute(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $done = self::delete(get_current_user_id(), (string) $request['id']);

        return $done instanceof \WP_Error ? $done : new \WP_REST_Response(['addresses' => self::all(get_current_user_id())], 200);
    }

    public static function defaultRoute(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $done = self::makeDefault(get_current_user_id(), (string) $request['id']);

        return $done instanceof \WP_Error ? $done : new \WP_REST_Response(['addresses' => self::all(get_current_user_id())], 200);
    }

    /**
     * An address with only its known fields, trimmed, the mobile number in its Egyptian form and the governorate one of
     * Egypt's; or what is wrong with it.
     *
     * The checkout's Address step (specs/074) uses the same rules; it passes the parts it asks for differently in $skip.
     *
     * @param array<string,mixed> $input
     * @param list<string>        $skip required parts the caller checks itself
     * @return array<string,mixed>|\WP_Error
     */
    public static function clean(array $input, array $skip = []): array|\WP_Error
    {
        $address = [];
        foreach (self::FIELDS as $field) {
            // Text only (a list or an object is an empty part).
            $address[$field] = isset($input[$field]) && is_scalar($input[$field]) ? sanitize_text_field((string) $input[$field]) : '';
        }
        // "My area is not listed" chosen but nothing typed yet: the district is still to be given.
        if ($address['district'] === AddressDirectory::UNLISTED) {
            $address['district'] = '';
        }
        if (! in_array($address['place'], [EgyptianAddress::APARTMENTS, EgyptianAddress::VILLA, EgyptianAddress::OFFICE], true)) {
            $address['place'] = '';
        }
        $required = array_diff($address['place'] === EgyptianAddress::VILLA ? self::REQUIRED : array_merge(self::REQUIRED, self::STACKED), $skip);
        $address['floor'] = EgyptianAddress::floor($address['floor']);
        if ($address['place'] === EgyptianAddress::VILLA) {
            $address['floor']     = '';
            $address['apartment'] = '';
        }
        $errors = [];
        foreach ($required as $field) {
            if ($address[$field] === '') {
                $errors[$field] = self::requiredMessage($field);
            }
        }
        foreach (self::LENGTHS as $field => $max) {
            if (InputLengths::tooLong((string) $address[$field], $max)) {
                $errors[$field] = InputLengths::message($max);
            }
        }
        $phone = PhoneSignIn::normalise($address['phone']);
        if ($phone === null && '' !== $address['phone']) {
            // The +20 field's sentences, as at the checkout and on the Profile (C1-Components).
            $errors['phone'] = PhoneWords::refused($address['phone']);
        }
        $address['phone'] = $phone;
        if ('' !== $address['state'] && ! array_key_exists($address['state'], (array) WC()->countries->get_states('EG'))) {
            $errors['state'] = __('Please choose a governorate.', 'mizzey-site');
        }
        if ($errors !== []) {
            $first = array_key_first($errors);
            $code = match ($first) {
                'phone' => 'mizzey_address_phone',
                'state' => 'mizzey_address_governorate',
                default => 'mizzey_address_incomplete',
            };
            return new \WP_Error($code, $errors[$first], ['status' => 400, 'field' => $first, 'fields' => $errors]);
        }
        $address['country'] = 'EG';
        // A district typed by the shopper is kept as typed, flagged for staff (the store's address list, SHIP-08).
        $address['unlisted'] = AddressDirectory::listed($address['state'], $address['city'], $address['district']) ? '' : '1';

        return $address;
    }

    private static function requiredMessage(string $field): string
    {
        return match ($field) {
            'first_name' => __('Enter your first name.', 'mizzey-site'),
            'last_name' => __('Enter your last name.', 'mizzey-site'),
            'phone' => PhoneWords::digits(),
            'state' => __('Choose a governorate.', 'mizzey-site'),
            'city' => __('Choose a city.', 'mizzey-site'),
            'district' => __('Choose a district.', 'mizzey-site'),
            'place' => __('Choose a type of place.', 'mizzey-site'),
            'address_1' => __('Enter the street, building number and floor.', 'mizzey-site'),
            'building' => __('Enter the building or villa number.', 'mizzey-site'),
            'floor' => __('Enter the floor.', 'mizzey-site'),
            'apartment' => __('Enter the apartment or office number.', 'mizzey-site'),
        };
    }

    /** @param array<string,mixed> $address */
    private static function copyToWooCommerce(int $userId, array $address): void
    {
        $customer = new \WC_Customer($userId);
        self::fill($customer, $address);
        $customer->save();
    }

    /**
     * Writes an address into a customer, the account's or the checkout session's (specs/074), without saving it.
     *
     * @param array<string,mixed> $address
     */
    public static function fill(\WC_Customer $customer, array $address): void
    {
        foreach (['billing', 'shipping'] as $type) {
            $fields = $type === 'shipping' ? ['first_name', 'last_name', 'phone', 'state', 'city', 'address_1', 'country'] : ['first_name', 'last_name', 'state', 'city', 'address_1', 'country'];
            foreach ($fields as $field) {
                $setter = "set_{$type}_{$field}";
                if (method_exists($customer, $setter)) {
                    $customer->{$setter}($address[$field] ?? '');
                }
            }
            foreach (self::CHECKOUT as $part => $key) {
                $customer->update_meta_data("_wc_{$type}/{$key}", (string) ($address[$part] ?? ''));
            }
        }
        // The building, floor and apartment as the second line, as an order carries them (specs/050).
        $line = EgyptianAddress::line((string) ($address['place'] ?? ''), (string) ($address['building'] ?? ''), (string) ($address['floor'] ?? ''), (string) ($address['apartment'] ?? ''));
        $customer->set_billing_address_2($line);
        $customer->set_shipping_address_2($line);
    }

    /** @param list<array<string,mixed>> $book */
    private static function find(array $book, string $id): ?int
    {
        foreach ($book as $i => $address) {
            if (($address['id'] ?? '') === $id) {
                return $i;
            }
        }

        return null;
    }

    /** @param list<array<string,mixed>> $book */
    private static function store(int $userId, array $book): void
    {
        update_user_meta($userId, self::META, array_values($book));
    }

    private static function missing(): \WP_Error
    {
        return new \WP_Error('mizzey_address_missing', __('This address is not in your address book.', 'mizzey-site'), ['status' => 404]);
    }
}
