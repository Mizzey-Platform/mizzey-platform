<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use MizzeySite\Account\AddressBook;
use MizzeySite\Account\AddressForm;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;

/**
 * The checkout's Address step (specs/074 slice 1): the contact, one address or a saved one, checked on the server
 * with the address book's rules (specs/050, specs/069) and written into the checkout's customer, so the shipping,
 * payment and review steps that follow start from it. One answer serves the in-place request (JSON) and the
 * no-script form post (303 to the Shipping step). Every post is counted in the shared limiter.
 */
final class CheckoutAddress
{
    public const NONCE  = 'mizzey_checkout_address';
    public const LIMIT  = 20;
    private const WINDOW = 10 * MINUTE_IN_SECONDS;
    private const IP_LIMIT = 60;

    /** The form's parts, in the drawn order. */
    public const FIELDS = ['full_name', 'state', 'city', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark', 'phone', 'email'];

    /** @var array{status:int,headers:array<string,string>,body:array<string,mixed>}|null */
    private static ?array $answer = null;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 5);
        add_filter('woocommerce_get_country_locale', [self::class, 'oneWordName'], 20, 1);
    }

    /**
     * A one-word name is a whole name (owner ruling, spec 074): the Address step keeps it in the first name, so the
     * checkout block behind the step must not ask for a last name before it places the order.
     *
     * @param mixed $locale
     * @return mixed
     */
    public static function oneWordName($locale)
    {
        if (is_array($locale)) {
            $locale['EG'] = array_replace_recursive((array) ($locale['EG'] ?? []), ['last_name' => ['required' => false]]);
        }

        return $locale;
    }

    /** The posted step on the checkout page: JSON for the in-place request, a 303 to Shipping without script. */
    public static function handle(): void
    {
        if ('POST' !== ($_SERVER['REQUEST_METHOD'] ?? '') || ! isset($_POST['_mizzey_checkout']) || ! function_exists('is_checkout') || ! is_checkout()) {
            return;
        }
        nocache_headers();
        $input = wp_unslash($_POST); // phpcs:ignore WordPress.Security.NonceVerification -- submit() verifies the nonce.
        if (isset($input['mizzey_checkout_refresh'])) {
            // The city and district choices for a new governorate or city: a read, answered without a change.
            if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
                wp_send_json(self::choices(sanitize_text_field((string) ($input['state'] ?? '')), sanitize_text_field((string) ($input['city'] ?? ''))));
            }
            return;
        }
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $answer = self::submit((array) $input);
            foreach ($answer['headers'] as $name => $value) {
                header($name . ': ' . $value);
            }
            wp_send_json($answer['body'], $answer['status']);
        }
        $url = self::noscript((array) $input);
        if (null !== $url) {
            wp_safe_redirect($url, 303);
            exit;
        }
        status_header(self::$answer['status'] ?? 400);
    }

    /** The no-script post: the Shipping step's address, or null with the answer kept for the page. */
    public static function noscript(array $input): ?string
    {
        self::$answer = self::submit($input);

        return 200 === self::$answer['status'] ? (string) self::$answer['body']['url'] : null;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{status:int,headers:array<string,string>,body:array<string,mixed>}
     */
    public static function submit(array $input): array
    {
        $retry = self::limited();
        if (null !== $retry) {
            return self::refuse(429, __('Too many changes in a short time. Please wait a few minutes and try again.', 'mizzey-site'), ['Retry-After' => (string) $retry]);
        }
        if (! self::sameOrigin() || ! wp_verify_nonce((string) ($input['_mizzey_checkout'] ?? ''), self::NONCE)) {
            return self::refuse(403, __('Your session has expired. Refresh the page and try again.', 'mizzey-site'));
        }
        $userId = get_current_user_id();
        $chosen = $userId > 0 ? (string) ($input['address_id'] ?? '') : '';
        if ('' !== $chosen && 'new' !== $chosen) {
            $address = null;
            foreach (AddressBook::all($userId) as $entry) {
                if (($entry['id'] ?? '') === $chosen) {
                    $address = $entry;
                }
            }
            if (null === $address) {
                return self::refuse(400, __('This address is not in your address book.', 'mizzey-site'));
            }
        } else {
            $address = self::check($input, 0 === $userId);
            if ($address instanceof \WP_Error) {
                $fields = $address->get_error_data()['fields'];
                $summary = self::summary(array_keys($fields), (string) ($input['place'] ?? ''));
                return ['status' => 400, 'headers' => [], 'body' => ['ok' => false, 'errors' => $fields, 'summary' => $summary, 'message' => $summary]];
            }
            if ($userId > 0) {
                self::keep($userId, $address);
            }
        }
        self::apply($address, $userId);

        return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => add_query_arg('step', 'shipping', wc_get_checkout_url()), 'customer' => self::storeCustomer()]];
    }

    /**
     * The checkout customer as WooCommerce's Store API writes it, so the checkout block's store can hold this address
     * even when one of its own requests, sent before Continue, saves the older session after this one.
     *
     * @return array<string,mixed>
     */
    public static function storeCustomer(): array
    {
        $schemas = \Automattic\WooCommerce\StoreApi\StoreApi::container()->get(\Automattic\WooCommerce\StoreApi\SchemaController::class);

        return [
            'billing_address' => (array) $schemas->get('billing-address')->get_item_response(WC()->customer),
            'shipping_address' => (array) $schemas->get('shipping-address')->get_item_response(WC()->customer),
        ];
    }

    /**
     * The address in the book's form, or every problem keyed by the form's parts with the checkout's words.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed>|\WP_Error
     */
    public static function check(array $input, bool $guest): array|\WP_Error
    {
        $text = static fn (string $key): string => isset($input[$key]) && is_scalar($input[$key]) ? trim(sanitize_text_field((string) $input[$key])) : '';
        $name = preg_split('/\s+/u', $text('full_name'), 2) ?: [''];
        $digits = preg_replace('/\D+/', '', strtr($text('phone'), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])) ?? '';
        $book = ['first_name' => $name[0] ?? '', 'last_name' => $name[1] ?? '', 'phone' => '' === $digits ? '' : '0' . $digits];
        foreach (['state', 'city', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark'] as $key) {
            $book[$key] = $text($key);
        }
        if (EgyptianAddress::VILLA === $book['place']) {
            // Villa or house replaces the number group only (specs/074): the street stays, the villa number is the building.
            $book['building'] = $text('villa');
        }
        $places = self::choices($book['state'], $book['city']);
        if ('' !== $book['district'] && ! isset($places['district'][$book['district']])) {
            // Without script the district is typed: a name that matches a choice, in either case, is that choice.
            foreach ($places['district'] as $value => $label) {
                if (0 === strcasecmp((string) $label, $book['district']) || 0 === strcasecmp((string) $value, $book['district'])) {
                    $book['district'] = (string) $value;
                }
            }
        }
        $clean = AddressBook::clean($book, ['last_name']);
        $errors = [];
        if ($clean instanceof \WP_Error) {
            foreach ($clean->get_error_data()['fields'] as $field => $unused) {
                $part = 'first_name' === $field ? 'full_name' : $field;
                $errors[$part] = self::message($part, $book['place']);
            }
            $clean = null;
        }
        if (10 !== strlen($digits)) {
            $errors['phone'] = self::message('phone', $book['place']);
        }
        if ('' !== $book['city'] && [] !== $places['city'] && ! isset($places['city'][$book['city']])) {
            $errors['city'] = self::message('city', $book['place']);
        }
        if ('' !== $book['district'] && [] !== $places['district'] && ! isset($places['district'][$book['district']])) {
            $errors['district'] = self::message('district', $book['place']);
        }
        $email = $text('email');
        if ($guest && ! is_email($email)) {
            $errors['email'] = self::message('email', $book['place']);
        }
        if ([] !== $errors) {
            $ordered = array_intersect_key(array_flip(self::FIELDS), $errors);
            $errors = array_merge($ordered, $errors);
            return new \WP_Error('mizzey_checkout_address', (string) reset($errors), ['status' => 400, 'fields' => $errors]);
        }

        return $clean + ['email' => $guest ? sanitize_email($email) : ''];
    }

    /** The message under a part, in the checkout's words (C1 Checkout, ck-address). */
    public static function message(string $part, string $place = ''): string
    {
        return match ($part) {
            'full_name' => __('Enter your full name.', 'mizzey-site'),
            'state' => __('Choose a governorate.', 'mizzey-site'),
            'city' => __('Choose a city.', 'mizzey-site'),
            'district' => __('Choose a district.', 'mizzey-site'),
            'place' => __('Choose the kind of place.', 'mizzey-site'),
            'address_1' => __('Enter the street or compound name.', 'mizzey-site'),
            'building' => EgyptianAddress::VILLA === $place ? __('Enter the villa or house number.', 'mizzey-site') : __('Enter the building number.', 'mizzey-site'),
            'floor' => __('Enter the floor.', 'mizzey-site'),
            'apartment' => EgyptianAddress::OFFICE === $place ? __('Enter the office number.', 'mizzey-site') : __('Enter the apartment number.', 'mizzey-site'),
            'phone' => __('Enter a mobile number with 10 digits after +20.', 'mizzey-site'),
            'email' => __('Enter a valid email address, for example name@example.com.', 'mizzey-site'),
            default => '',
        };
    }

    /** A part's label, as the form shows it. */
    public static function label(string $part, string $place = ''): string
    {
        return match ($part) {
            'full_name' => __('Full name', 'mizzey-site'),
            'state' => __('Governorate', 'mizzey-site'),
            'city' => __('City or area', 'mizzey-site'),
            'district' => __('District or neighbourhood', 'mizzey-site'),
            'place' => __('Kind of place', 'mizzey-site'),
            'address_1' => __('Street or compound', 'mizzey-site'),
            'building' => EgyptianAddress::VILLA === $place ? __('Villa or house number', 'mizzey-site') : __('Building number', 'mizzey-site'),
            'floor' => __('Floor', 'mizzey-site'),
            'apartment' => EgyptianAddress::OFFICE === $place ? __('Office number', 'mizzey-site') : __('Apartment number', 'mizzey-site'),
            'landmark' => __('Nearest landmark', 'mizzey-site'),
            'phone' => __('Mobile number', 'mizzey-site'),
            'email' => __('Email address', 'mizzey-site'),
            default => '',
        };
    }

    /**
     * The one alert on Continue: how many parts need attention and which.
     *
     * @param list<string> $parts
     */
    public static function summary(array $parts, string $place = ''): string
    {
        $names = array_map(static fn (string $part): string => self::label($part, $place), $parts);
        $list = 1 === count($names) ? (string) reset($names) : implode(', ', array_slice($names, 0, -1)) . ' ' . __('and', 'mizzey-site') . ' ' . end($names);
        if (1 === count($names)) {
            /* translators: %s: the name of the field. */
            return sprintf(__('One field needs your attention: %s.', 'mizzey-site'), $list);
        }
        $words = [2 => __('Two', 'mizzey-site'), 3 => __('Three', 'mizzey-site'), 4 => __('Four', 'mizzey-site'), 5 => __('Five', 'mizzey-site'), 6 => __('Six', 'mizzey-site'), 7 => __('Seven', 'mizzey-site'), 8 => __('Eight', 'mizzey-site'), 9 => __('Nine', 'mizzey-site'), 10 => __('Ten', 'mizzey-site')];

        /* translators: 1: how many fields, in words. 2: their names. */
        return sprintf(__('%1$s fields need your attention: %2$s.', 'mizzey-site'), $words[count($names)] ?? number_format_i18n(count($names)), $list);
    }

    /**
     * The cities of a governorate and the districts of a city, as the carrier names them (specs/050).
     *
     * @return array{city:array<string,string>,district:array<string,string>}
     */
    public static function choices(string $state, string $city): array
    {
        return '' === $state ? ['city' => [], 'district' => []] : AddressForm::locations(['state' => $state, 'city' => $city]);
    }

    /**
     * The step the shopper has reached: 'address' until the checkout's customer holds an address that passes the
     * step's checks. It is read from the customer, not kept as a flag of its own, because a Store API request sent
     * before Continue can save the older session after it; the checkout block sends the address back, not a flag.
     */
    public static function step(): string
    {
        if (! function_exists('WC') || ! WC()->customer instanceof \WC_Customer) {
            return 'address';
        }
        $saved = self::saved();

        return '' !== $saved['address_1'] && is_array(self::check($saved, 0 === get_current_user_id())) ? 'shipping' : 'address';
    }

    /**
     * What the Address step shows: guest or signed in, the contact, the saved addresses and which is chosen, the
     * values and any problems from a no-script post.
     *
     * @param array<string,mixed> $posted
     * @return array<string,mixed>
     */
    public static function page(array $posted): array
    {
        $userId = get_current_user_id();
        $book = $userId > 0 ? AddressBook::all($userId) : [];
        $selected = '';
        foreach ($book as $entry) {
            if (! empty($entry['default'])) {
                $selected = (string) $entry['id'];
            }
        }
        if (isset($posted['address_id']) && is_string($posted['address_id'])) {
            $selected = sanitize_key($posted['address_id']);
        }
        $user = $userId > 0 ? get_userdata($userId) : null;
        $answer = self::$answer && 200 !== self::$answer['status'] ? self::$answer['body'] : [];

        return [
            'guest' => 0 === $userId,
            'name' => $user ? trim($user->first_name . ' ' . $user->last_name) ?: $user->display_name : '',
            'email' => $user ? (string) $user->user_email : '',
            'book' => $book,
            'selected' => $selected,
            'values' => [] !== $posted ? self::posted($posted) : self::saved(),
            'errors' => (array) ($answer['errors'] ?? []),
            'summary' => (string) ($answer['summary'] ?? ''),
            'notice' => isset($answer['errors']) ? '' : (string) ($answer['message'] ?? ''),
        ];
    }

    /** The shared counter's key for this shopper, or for this network address. */
    public static function key(bool $ip = false): string
    {
        if ($ip) {
            return 'checkout_address_ip_' . substr(wp_hash(RecoveryLimiter::address()), 0, 24);
        }
        $id = get_current_user_id() ?: (function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '');

        return 'checkout_address_' . substr(wp_hash('checkout|' . $id), 0, 24);
    }

    /** Seconds to wait, or null and the post counted. */
    private static function limited(): ?int
    {
        $now = time();
        foreach ([[self::key(), self::LIMIT], [self::key(true), self::IP_LIMIT]] as [$key, $limit]) {
            $counter = WindowCounter::read($key, $now, self::WINDOW);
            if ($counter['count'] >= $limit) {
                return max(1, $counter['until'] - $now);
            }
        }
        foreach ([self::key(), self::key(true)] as $key) {
            WindowCounter::raise($key, $now, self::WINDOW);
        }

        return null;
    }

    /**
     * A new address typed by a signed-in shopper joins the book (069's book is the one address source), never as the
     * default; the same address twice is kept once, and a full book still lets the order go on.
     *
     * @param array<string,mixed> $address
     */
    private static function keep(int $userId, array $address): void
    {
        $parts = array_diff(AddressBook::FIELDS, ['phone']);
        foreach (AddressBook::all($userId) as $entry) {
            $same = true;
            foreach ($parts as $part) {
                $same = $same && (string) ($entry[$part] ?? '') === (string) ($address[$part] ?? '');
            }
            if ($same) {
                return;
            }
        }
        AddressBook::add($userId, array_intersect_key($address, array_flip(AddressBook::FIELDS)), ['last_name']);
    }

    /** @param array<string,mixed> $address */
    private static function apply(array $address, int $userId): void
    {
        $customer = WC()->customer;
        AddressBook::fill($customer, $address);
        $customer->set_billing_phone((string) $address['phone']);
        $customer->set_shipping_phone((string) $address['phone']);
        $user = $userId > 0 ? get_userdata($userId) : null;
        $customer->set_billing_email($user ? (string) $user->user_email : (string) ($address['email'] ?? ''));
        $customer->save();
    }

    /** @return array{status:int,headers:array<string,string>,body:array<string,mixed>} */
    private static function refuse(int $status, string $message, array $headers = []): array
    {
        return ['status' => $status, 'headers' => $headers, 'body' => ['ok' => false, 'message' => $message]];
    }

    /** @return array<string,string> */
    private static function posted(array $posted): array
    {
        $values = [];
        foreach (self::FIELDS as $part) {
            $values[$part] = isset($posted[$part]) && is_scalar($posted[$part]) ? sanitize_text_field((string) $posted[$part]) : '';
        }

        return $values;
    }

    /** The checkout customer's address, so Back shows the step as it was left. @return array<string,string> */
    private static function saved(): array
    {
        $values = array_fill_keys(self::FIELDS, '');
        $customer = function_exists('WC') ? WC()->customer : null;
        if (! $customer instanceof \WC_Customer || '' === $customer->get_shipping_address_1()) {
            return ['place' => EgyptianAddress::APARTMENTS] + $values;
        }
        $meta = static fn (string $key): string => (string) $customer->get_meta("_wc_shipping/$key");
        $phone = (string) $customer->get_billing_phone();

        return [
            'full_name' => trim($customer->get_shipping_first_name() . ' ' . $customer->get_shipping_last_name()),
            'state' => $customer->get_shipping_state(), 'city' => $customer->get_shipping_city(),
            'district' => $meta(EgyptianAddress::DISTRICT), 'place' => $meta(EgyptianAddress::PLACE) ?: EgyptianAddress::APARTMENTS,
            'address_1' => $customer->get_shipping_address_1(), 'building' => $meta(EgyptianAddress::BUILDING),
            'floor' => $meta(EgyptianAddress::FLOOR), 'apartment' => $meta(EgyptianAddress::APARTMENT),
            'landmark' => $meta(EgyptianAddress::LANDMARK), 'phone' => str_starts_with($phone, '0') ? substr($phone, 1) : $phone,
            'email' => get_current_user_id() > 0 ? '' : (string) $customer->get_billing_email(),
        ];
    }

    private static function sameOrigin(): bool
    {
        if (! isset($_SERVER['HTTP_ORIGIN'])) {
            return true;
        }
        $origin = wp_parse_url(sanitize_url(wp_unslash($_SERVER['HTTP_ORIGIN'])));
        $site = wp_parse_url(home_url('/'));

        return is_array($origin) && is_array($site) && ($origin['host'] ?? '') === ($site['host'] ?? '')
            && ($origin['scheme'] ?? '') === ($site['scheme'] ?? '') && ($origin['port'] ?? null) === ($site['port'] ?? null);
    }
}
