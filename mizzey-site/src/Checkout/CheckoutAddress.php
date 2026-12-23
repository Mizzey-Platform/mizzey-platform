<?php

declare(strict_types=1);

namespace MizzeySite\Checkout;

use MizzeySite\Account\AddressBook;
use MizzeySite\Account\AddressForm;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Security\RecoveryLimiter;
use MizzeySite\Security\WindowCounter;
use MizzeySite\Security\InputLengths;

/**
 * The checkout's Address step (specs/074 slice 1): the contact, one address or a saved one, checked on the server
 * with the address book's rules (specs/050, specs/069) and written into the checkout's customer, so the shipping,
 * payment and review steps that follow start from it. One answer serves the in-place request (JSON) and the
 * no-script form post (303 to the Shipping step). Every post is counted in the shared limiter.
 */
final class CheckoutAddress
{
    /** After a building number: not a letter or digit, and not a date's month ("26 July Street", "6 of October"). */
    private const NOT_A_DATE = '(?![\p{L}\p{N}])(?! (?:of )?(?:' . self::MONTHS . ')(?!\p{L}))';

    /** Street names that begin with a date: 26 July, 6 October, 23 يوليو. */
    private const MONTHS = 'january|february|march|april|may|june|july|august|september|october|november|december|يناير|فبراير|مارس|[أا]بريل|مايو|يونيو|يوليو|[أا]غسطس|سبتمبر|[أا]كتوبر|نوفمبر|ديسمبر';

    public const NONCE  = 'mizzey_checkout_address';
    public const LIMIT  = 20;
    private const WINDOW = 10 * MINUTE_IN_SECONDS;
    private const IP_LIMIT = 60;

    /** The form's parts, in the drawn order. */
    public const FIELDS = ['full_name', 'state', 'city', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark', 'phone', 'email'];

    /** The book entry this checkout wrote or chose, kept in the shopper's session. */
    public const SESSION = 'mizzey_checkout_address';

    /** Arabic first names of two words keep their first word with the next one (عبد الرحمن, أبو بكر, أم كلثوم). */
    private const NAME_PREFIXES = ['عبد', 'أبو', 'ابو', 'أبي', 'أم', 'ام', 'abd', 'abdel', 'abdul', 'abu', 'umm'];

    /** @var array{status:int,headers:array<string,string>,body:array<string,mixed>}|null */
    private static ?array $answer = null;

    /** True while the Store API places an order, so the account's sign-in phone is kept (signSafe). */
    private static bool $placing = false;

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'handle'], 5);
        add_filter('woocommerce_get_country_locale', [self::class, 'oneWordName'], 20, 1);
        add_action('woocommerce_store_api_checkout_update_customer_from_request', [self::class, 'placing'], 10, 0);
        add_action('woocommerce_before_customer_object_save', [self::class, 'keepSignInPhone'], 10, 1);
        add_action('template_redirect', [self::class, 'leaving'], 4);
        add_filter('mizzey_address_response', [self::class, 'returnAnswer']);
        add_filter('wp_redirect', [self::class, 'returnRedirect']);
    }

    /** Edit on a saved address: the account's own edit form, with the way back to this step. */
    public static function editUrl(string $id): string
    {
        return add_query_arg(['address_view' => 'edit', 'address_id' => $id, 'mizzey_return' => 'checkout'], wc_get_account_endpoint_url('edit-address'));
    }

    /** The checkout's Address step, where a saved edit returns. */
    public static function addressUrl(): string
    {
        return add_query_arg('step', 'address', wc_get_checkout_url());
    }

    /** Opening an address from the checkout remembers which one, so saving it returns to the checkout. */
    public static function leaving(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read: which address the form opened.
        if ('checkout' !== ($_GET['mizzey_return'] ?? '') || ! is_user_logged_in() || ! function_exists('WC') || ! WC()->session || ! is_wc_endpoint_url('edit-address')) {
            return;
        }
        WC()->session->set(self::SESSION . '_return', sanitize_key(wp_unslash((string) ($_GET['address_id'] ?? '')))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    /** True once, when the address saved now is the one opened from the checkout. */
    private static function returning(): bool
    {
        if (! function_exists('WC') || ! WC()->session || ! isset($_POST['mizzey_address_action']) || 'edit' !== $_POST['mizzey_address_action'] || '' !== (string) ($_POST['mizzey_address_refresh'] ?? '')) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AddressForm verified it.
            return false;
        }
        $id = (string) WC()->session->get(self::SESSION . '_return', '');
        if ('' === $id || $id !== (string) ($_POST['address_id'] ?? '')) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return false;
        }
        WC()->session->set(self::SESSION . '_return', '');

        return true;
    }

    /** @param array<string,mixed> $answer */
    public static function returnAnswer(array $answer): array
    {
        if (! empty($answer['ok']) && self::returning()) {
            $answer['return'] = self::addressUrl();
        }

        return $answer;
    }

    public static function returnRedirect(string $location): string
    {
        if (isset($_POST['mizzey_address_action']) && function_exists('wc_get_account_endpoint_url') && str_starts_with($location, wc_get_account_endpoint_url('edit-address')) && self::returning()) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return self::addressUrl();
        }

        return $location;
    }

    /** The Store API has started to place an order: from here its copy of the order to the account is watched. */
    public static function placing(): void
    {
        self::$placing = true;
    }

    /**
     * The account's billing phone is the number the shopper signs in with (specs/017). Placing an order copies the
     * order's billing phone, the chosen address's mobile, to the account; that copy keeps the sign-in number. The
     * checkout's session customer is not the account and keeps the address's mobile for the order.
     */
    public static function keepSignInPhone($customer): void
    {
        if (! self::$placing || ! $customer instanceof \WC_Customer || $customer->get_id() <= 0) {
            return;
        }
        $store = $customer->get_data_store();
        if ($store && str_contains(strtolower((string) $store->get_current_class_name()), 'session')) {
            return;
        }
        $customer->set_billing_phone((string) get_user_meta($customer->get_id(), \MizzeySite\Accounts\PhoneSignIn::FIELD, true));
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
                $state = sanitize_text_field((string) ($input['state'] ?? ''));
                $city  = sanitize_text_field((string) ($input['city'] ?? ''));
                // Both names of each choice ride along, so the pickers find a place by its English or Arabic name.
                $names = AddressDirectory::names(['state' => $state, 'city' => $city]);
                wp_send_json(self::choices($state, $city) + ['search' => ['city' => $names['city'], 'district' => $names['district']]]);
            }
            return;
        }
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            $answer = self::submit((array) $input);
            self::reply($answer);
        }
        $url = self::noscript((array) $input);
        if (null !== $url) {
            wp_safe_redirect($url, 303);
            exit;
        }
        status_header(self::$answer['status'] ?? 400);
    }

    /**
     * A step's answer to the page that asked for it in place. A refusal is a 200 too, `ok` false with its words: the page
     * says it where it belongs, and the browser writes no failed request in its console. Without script the page keeps
     * the refusal's own status.
     *
     * @param array{status:int,headers:array<string,string>,body:array<string,mixed>} $answer
     */
    public static function reply(array $answer): void
    {
        foreach ($answer['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        wp_send_json($answer['body']);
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
        $book = $userId > 0 ? AddressBook::all($userId) : [];
        if ('' === $chosen && [] !== $book) {
            // A signed-in shopper with saved addresses chooses one of them or Add a new address.
            $message = __('Choose a delivery address.', 'mizzey-site');
            return ['status' => 400, 'headers' => [], 'body' => ['ok' => false, 'errors' => ['address_id' => $message], 'message' => $message]];
        }
        $kept = '';
        if ('' !== $chosen && 'new' !== $chosen) {
            $address = null;
            foreach ($book as $entry) {
                if (($entry['id'] ?? '') === $chosen) {
                    $address = $entry;
                }
            }
            if (null === $address) {
                return self::refuse(400, __('This address is not in your address book.', 'mizzey-site'));
            }
            $kept = $chosen;
        } else {
            $address = self::check($input, 0 === $userId);
            if ($address instanceof \WP_Error) {
                // No summary box (the owner's ruling of 7 December 2026): one sentence under each field, the first
                // field in error takes the focus; the message is the first field's sentence, for a caller without the page.
                $fields = $address->get_error_data()['fields'];
                return ['status' => 400, 'headers' => [], 'body' => ['ok' => false, 'errors' => $fields, 'message' => (string) reset($fields)]];
            }
            if ($userId > 0) {
                $kept = self::keep($userId, $address);
            }
        }
        // A delivery already chosen for another address is confirmed again, and the payment with it (S11).
        $before = 'shipping' === self::step() ? self::saved() : null;
        self::apply($address, $userId);
        if (null !== $before && $before !== self::saved()) {
            CheckoutShipping::reconfirm();
        }
        if ($userId > 0 && WC()->session) {
            WC()->session->set(self::SESSION, $kept);
        }

        return ['status' => 200, 'headers' => [], 'body' => ['ok' => true, 'url' => add_query_arg('step', 'shipping', wc_get_checkout_url()), 'line' => self::line($address), 'customer' => self::storeCustomer()]];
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
        $name = self::name($text('full_name'));
        $phone = self::mobile($text('phone'));
        $book = ['first_name' => $name[0], 'last_name' => $name[1], 'phone' => $phone ?? $text('phone')];
        foreach (['state', 'city', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark'] as $key) {
            $book[$key] = $text($key);
        }
        if (EgyptianAddress::VILLA === $book['place']) {
            // Villa or house replaces the number group only (specs/074): the street stays, the villa number is the building.
            $book['building'] = isset($input['villa']) ? $text('villa') : $text('building');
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
        // "My area is not listed" (as in the account's form): a typed district is kept as typed and the order is flagged.
        $unlisted = '1' === $text('district_unlisted');
        $clean = AddressBook::clean($book, ['last_name']);
        $errors = [];
        if ($clean instanceof \WP_Error) {
            foreach ($clean->get_error_data()['fields'] as $field => $unused) {
                $part = in_array($field, ['first_name', 'last_name'], true) ? 'full_name' : $field;
                $max = AddressBook::LENGTHS[$field] ?? InputLengths::ADDRESS;
                $long = ! in_array($field, ['phone', 'state', 'place'], true) && InputLengths::tooLong((string) ($book[$field] ?? ''), $max);
                $errors[$part] = $long ? InputLengths::message($max) : self::message($part, $book['place']);
            }
            $clean = null;
        }
        if (InputLengths::tooLong($text('full_name'), InputLengths::FULL_NAME)) {
            $errors['full_name'] = InputLengths::message(InputLengths::FULL_NAME);
        }
        if (null === $phone) {
            $errors['phone'] = self::message(self::network($text('phone')) ? 'phone_network' : 'phone');
        }
        if ('' !== $book['city'] && [] !== $places['city'] && ! isset($places['city'][$book['city']])) {
            $errors['city'] = self::message('city', $book['place']);
        }
        if ('' !== $book['district'] && [] !== $places['district'] && ! isset($places['district'][$book['district']]) && ! $unlisted) {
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

    /**
     * A full name as the first and the last name. One word is a whole name; an Arabic first name of two words
     * (عبد الرحمن, أبو بكر) stays together. When the rest is longer than a last name may be, its first words go to
     * the first name while they fit, so two names each within the cap always split into two that are.
     *
     * @return array{0:string,1:string}
     */
    public static function name(string $full): array
    {
        $words = preg_split('/\s+/u', trim($full), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = (string) array_shift($words);
        if ([] !== $words && in_array(mb_strtolower($first), self::NAME_PREFIXES, true)) {
            $first .= ' ' . array_shift($words);
        }
        $split = [$first, $words];
        while ([] !== $words && InputLengths::tooLong(implode(' ', $words), InputLengths::NAME)) {
            $first .= ' ' . array_shift($words);
        }
        if (InputLengths::tooLong($first, InputLengths::NAME)) {
            [$first, $words] = $split;
        }

        return [$first, implode(' ', $words)];
    }

    /**
     * A mobile number in its stored form (01xxxxxxxxx), from the ten digits after +20 or any spelling the one
     * normaliser reads (CustomerKey::phone); null when it is not an Egyptian mobile number.
     */
    public static function mobile(string $typed): ?string
    {
        return \MizzeySite\Accounts\CustomerKey::phone($typed);
    }

    /**
     * Typed digits that are no Egyptian mobile network whatever their length: a landline (02 and the rest) or a
     * prefix other than 10, 11, 12 or 15, read as phone.js reads it (+20, 0020 or 20 and a leading 0 dropped).
     */
    public static function network(string $typed): bool
    {
        return \MizzeySite\Accounts\CustomerKey::network($typed);
    }

    /**
     * A stored mobile number as the page shows it, grouped as the field with the +20 box groups it: +20 10 1699 9700
     * (the owner's ruling of 14 December 2026). A number that is not an Egyptian mobile shows as stored.
     */
    public static function grouped(string $phone): string
    {
        $phone = trim($phone);

        return null === \MizzeySite\Accounts\CustomerKey::phone($phone) ? $phone : '+20 ' . \MizzeySite\Accounts\CustomerKey::national($phone);
    }

    /**
     * The street line of an address: "12 Al Nakheel Street, floor 3, apartment 8", "Villa 22, Street 9", with the
     * office's own word for an office. A street typed with its building's number in front says the number once; a date
     * in a street's name ("26 July Street") is not the building's number.
     *
     * @param array<string,mixed> $address
     */
    public static function street(array $address): string
    {
        $place = (string) ($address['place'] ?? '');
        $street = (string) ($address['address_1'] ?? '');
        $building = (string) ($address['building'] ?? '');
        $said = '' !== trim($building) && 1 === preg_match('/^' . preg_quote(self::plain($building), '/') . self::NOT_A_DATE . '/u', self::plain($street));
        if (EgyptianAddress::VILLA === $place) {
            /* translators: %s: the villa or house number. */
            $parts = $said ? [sprintf(__('Villa %s', 'mizzey-site'), $street)] : ['' !== $building ? sprintf(__('Villa %s', 'mizzey-site'), $building) : '', $street];
        } else {
            /* translators: 1: the building number. 2: the street or compound. */
            $parts = ['' !== $building && ! $said ? sprintf(_x('%1$s %2$s', 'building number and street', 'mizzey-site'), $building, $street) : $street];
            if ('' !== (string) ($address['floor'] ?? '')) {
                $parts[] = EgyptianAddress::spokenFloor((string) $address['floor']);
            }
            if ('' !== (string) ($address['apartment'] ?? '')) {
                $parts[] = EgyptianAddress::OFFICE === $place
                    /* translators: %s: the office number. */
                    ? sprintf(__('office %s', 'mizzey-site'), (string) $address['apartment'])
                    /* translators: %s: the apartment number. */
                    : sprintf(__('apartment %s', 'mizzey-site'), (string) $address['apartment']);
            }
        }

        return self::join($parts);
    }

    /**
     * The district, the city and the governorate of an address, on one line, by the page language's names of them
     * whatever language they were stored in; a district named as its city is said once.
     *
     * @param array<string,mixed> $address
     */
    public static function area(array $address): string
    {
        $state = (string) ($address['state'] ?? '');
        [$city, $district] = AddressDirectory::shown($state, (string) ($address['city'] ?? ''), (string) ($address['district'] ?? ''));

        return self::join([self::plain($district) === self::plain($city) ? '' : $district, $city, AddressDirectory::stateName($state)]);
    }

    /** A part as compared, never as printed: small letters, single spaces, Latin digits. */
    private static function plain(string $part): string
    {
        $digits = array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), array_map('strval', range(0, 9)));

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', strtr($part, $digits))));
    }

    /** The done Address step's one line: the name, the street line and the area. @param array<string,mixed> $address */
    public static function line(array $address): string
    {
        $name = (string) ($address['full_name'] ?? trim((string) ($address['first_name'] ?? '') . ' ' . (string) ($address['last_name'] ?? '')));

        return self::join([$name, self::street($address), self::area($address)]);
    }

    /** @param list<string> $parts */
    private static function join(array $parts): string
    {
        return implode(_x(', ', 'between the parts of an address', 'mizzey-site'), array_filter($parts, static fn (string $part): bool => '' !== trim($part)));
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
            // The field's sentences, the same wherever it appears (C1-Components, final round of 19 December 2026).
            'phone' => \MizzeySite\Accounts\PhoneWords::digits(),
            // Egyptian mobile only (the owner's ruling of 14 December 2026): a landline or another prefix.
            'phone_network' => \MizzeySite\Accounts\PhoneWords::start(),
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
            'district' => _x('District or neighbourhood', 'checkout', 'mizzey-site'),
            'place' => __('Kind of place', 'mizzey-site'),
            'address_1' => __('Street or compound', 'mizzey-site'),
            'building' => EgyptianAddress::VILLA === $place ? __('Villa or house number', 'mizzey-site') : __('Building number', 'mizzey-site'),
            'floor' => _x('Floor', 'checkout', 'mizzey-site'),
            'apartment' => EgyptianAddress::OFFICE === $place ? __('Office number', 'mizzey-site') : __('Apartment number', 'mizzey-site'),
            'landmark' => __('Nearest landmark', 'mizzey-site'),
            'phone' => __('Mobile number', 'mizzey-site'),
            'email' => __('Email address', 'mizzey-site'),
            default => '',
        };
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
        // The entry this checkout last wrote or chose, else the default; a failed post keeps what was chosen.
        $kept = $userId > 0 && function_exists('WC') && WC()->session ? (string) WC()->session->get(self::SESSION, '') : '';
        // The default is chosen; with no default, none is (US1.4, the owner's rule of 20 October, fix round C4).
        $selected = '';
        foreach ($book as $entry) {
            if (! empty($entry['default']) && '' === $selected) {
                $selected = (string) $entry['id'];
            }
        }
        foreach ($book as $entry) {
            if ('' !== $kept && $kept === $entry['id']) {
                $selected = $kept;
            }
        }
        if (isset($posted['address_id']) && is_string($posted['address_id'])) {
            $selected = sanitize_key($posted['address_id']);
        }
        // With saved addresses, Add a new address opens an empty form; a guest or an empty book starts from the checkout.
        $values = [] !== $posted ? self::posted($posted) : ([] !== $book ? array_fill_keys(self::FIELDS, '') + ['district_unlisted' => ''] : self::saved());
        $user = $userId > 0 ? get_userdata($userId) : null;
        $answer = self::$answer && 200 !== self::$answer['status'] ? self::$answer['body'] : [];

        return [
            'guest' => 0 === $userId,
            // The saved name only, never the display name, which WordPress makes from the email (DisplayName).
            'name' => $user ? trim($user->first_name . ' ' . $user->last_name) : '',
            'email' => $user ? (string) $user->user_email : '',
            'book' => $book,
            'selected' => $selected,
            'values' => $values,
            'line' => self::line(self::saved()),
            'errors' => (array) ($answer['errors'] ?? []),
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

    /** Seconds to wait, or null and the post counted. The Shipping step (CheckoutShipping) counts in the same limit. */
    public static function limited(): ?int
    {
        global $wpdb;
        // The read and the raise run under one database lock, so posts sent at once cannot pass the limit together.
        $lock = substr('mizzey_checkout_' . $wpdb->prefix, 0, 64);
        if (1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock))) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return MINUTE_IN_SECONDS;
        }
        try {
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
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * A new address typed by a signed-in shopper joins the book (069's book is the one address source), never as the
     * default; the same address twice is kept once, a correction in the same checkout changes the entry it wrote,
     * and a full book still lets the order go on. The id of the entry that holds it, or '' when none does.
     *
     * @param array<string,mixed> $address
     */
    private static function keep(int $userId, array $address): string
    {
        $wrote = function_exists('WC') && WC()->session ? (string) WC()->session->get(self::SESSION . '_new', '') : '';
        $kept = AddressBook::keep($userId, array_intersect_key($address, array_flip(AddressBook::FIELDS)), $wrote, ['last_name']);
        if (! is_array($kept)) {
            return '';
        }
        if ($kept['wrote'] && function_exists('WC') && WC()->session) {
            WC()->session->set(self::SESSION . '_new', $kept['id']);
        }

        return $kept['id'];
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
        if (EgyptianAddress::VILLA === $values['place'] && isset($posted['villa']) && is_scalar($posted['villa'])) {
            // The villa number is the building number of a villa: the form shows it again in the villa field.
            $values['building'] = sanitize_text_field((string) $posted['villa']);
        }
        $values['district_unlisted'] = '1' === ($posted['district_unlisted'] ?? '') ? '1' : '';

        return $values;
    }

    /**
     * The checkout customer's address, so Back shows the step as it was left. A district the list does not hold was
     * typed under "My area is not listed" (here or in the address book), and is shown and checked that way again.
     *
     * @return array<string,string>
     */
    private static function saved(): array
    {
        $values = array_fill_keys(self::FIELDS, '') + ['district_unlisted' => ''];
        $customer = function_exists('WC') ? WC()->customer : null;
        if (! $customer instanceof \WC_Customer || '' === $customer->get_shipping_address_1()) {
            return $values;
        }
        $meta = static fn (string $key): string => (string) $customer->get_meta("_wc_shipping/$key");
        $phone = (string) $customer->get_billing_phone();
        $district = $meta(EgyptianAddress::DISTRICT);
        $unlisted = '' !== $district && ! AddressDirectory::listed($customer->get_shipping_state(), $customer->get_shipping_city(), $district);

        return ['district_unlisted' => $unlisted ? '1' : '',
            'full_name' => trim($customer->get_shipping_first_name() . ' ' . $customer->get_shipping_last_name()),
            'state' => $customer->get_shipping_state(), 'city' => $customer->get_shipping_city(),
            'district' => $meta(EgyptianAddress::DISTRICT), 'place' => $meta(EgyptianAddress::PLACE) ?: EgyptianAddress::APARTMENTS,
            'address_1' => $customer->get_shipping_address_1(), 'building' => $meta(EgyptianAddress::BUILDING),
            'floor' => $meta(EgyptianAddress::FLOOR), 'apartment' => $meta(EgyptianAddress::APARTMENT),
            'landmark' => $meta(EgyptianAddress::LANDMARK), 'phone' => str_starts_with($phone, '0') ? substr($phone, 1) : $phone,
            'email' => get_current_user_id() > 0 ? '' : (string) $customer->get_billing_email(),
        ];
    }

    public static function sameOrigin(): bool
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
