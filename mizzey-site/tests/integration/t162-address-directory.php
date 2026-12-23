<?php
/**
 * t162: the store's own address list (SHIP-08, CHK-01). Run through run.py --only t162 on the disposable local site.
 *
 * The address form and the checkout read the store's copy, never the courier plugin directly; a failed, empty or
 * smaller refresh keeps the copy; an empty site starts from the bundled seed; a district the customer types is kept
 * with a flag staff see; and the courier receives every address whole: the district id for a listed district (once a
 * refresh has given the ids), and otherwise the district and the landmark in the notes, after the customer's own note.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Account\AddressBook;
use MizzeySite\Account\AddressForm;
use MizzeySite\Address\AddressDirectory;
use MizzeySite\Address\AddressDirectoryAdmin;
use MizzeySite\Address\BostaZoningSource;
use MizzeySite\Address\CourierAddress;
use MizzeySite\Address\DirectorySource;
use MizzeySite\Address\SeedSource;
use MizzeySite\Checkout\CheckoutAddress;
use MizzeySite\Checkout\EgyptianAddress;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';

/** A source with a fixed answer: reachable or not, and what it sends. */
function t162_source(bool $available, array $governorates): DirectorySource
{
    return new class ($available, $governorates) implements DirectorySource {
        public function __construct(private bool $available, private array $governorates) {}
        public function id(): string { return 't162'; }
        public function available(): bool { return $this->available; }
        public function fetch(): array { return $this->governorates; }
    };
}

run(new Scenario('t162-address-directory', 'SHIP-08, CHK-01: the store keeps its own address list'), function (Scenario $s): bool {
    $ok = true;
    $check = static function (bool $pass, string $message) use (&$ok, $s): void {
        $s->note(($pass ? 'PASS  ' : 'FAIL  ') . $message);
        $ok = $ok && $pass;
    };
    $oldZoning = get_transient('bosta_zoning');
    $zoning    = require __DIR__ . '/fixtures/t153-zoning.php';
    set_transient('bosta_zoning', $zoning, HOUR_IN_SECONDS);
    $s->on_finish(static function () use ($oldZoning): void {
        if (false === $oldZoning) { delete_transient('bosta_zoning'); }
        else { set_transient('bosta_zoning', $oldZoning, HOUR_IN_SECONDS); }
    });
    // Restores the stored list and the last result when the scenario ends, and starts from the fixture.
    (require __DIR__ . '/fixtures/address-directory.php')($s);
    $fixture = BostaZoningSource::normalise($zoning);
    $stored  = static fn (): ?array => AddressDirectory::stored();

    // The option is the store's: not autoloaded, versioned, with the time of the refresh.
    global $wpdb;
    $autoload = (string) $wpdb->get_var($wpdb->prepare("SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", AddressDirectory::OPTION));
    $check(in_array($autoload, ['no', 'off'], true) && $stored()['version'] === AddressDirectory::VERSION && $stored()['refreshed'] > 0,
        "the list is stored in an option that is not autoloaded, with a version and the refresh time (autoload: $autoload)");

    // Plugin present: the courier's source is the default, and its answer is the same list the fixture gives.
    $present = function_exists('bosta_get_zoning');
    if ($present) {
        $check(AddressDirectory::source() instanceof BostaZoningSource && (new BostaZoningSource())->fetch() === $fixture,
            'plugin present: the courier source reads the zoning through the plugin and gives the same list');
    } else {
        $s->note('SKIP  plugin present: the courier plugin is not active on this site');
    }
    $choices = AddressForm::locations(['state' => 'EG-01', 'city' => 'Cairo']);
    $check(['Cairo' => 'Cairo'] === $choices['city'] && isset($choices['district']['Nasr City']),
        'the form reads cities and districts from the store list, in the same shape as before');

    // Plugin missing: the source cannot be reached, the form still lists the stored names.
    $missing = static fn () => t162_source(false, []);
    add_filter('mizzey_address_directory_source', $missing);
    $s->on_finish(static fn () => remove_filter('mizzey_address_directory_source', $missing));
    $result = AddressDirectory::refresh(AddressDirectory::source());
    $check('unavailable' === $result['status'] && AddressForm::locations(['state' => 'EG-12', 'city' => 'Sheikh Zayed'])['district'] === ['District 2' => 'District 2'],
        'plugin missing: the refresh says unavailable and the form still lists the stored names');
    $check(get_option(AddressDirectory::RESULT)['status'] === 'unavailable', 'the last result is kept for staff to see');

    // Failed, empty and smaller answers keep the copy; staff may confirm a smaller list.
    $before = $stored();
    $empty  = AddressDirectory::refresh(t162_source(true, []));
    $check('empty' === $empty['status'] && $stored() === $before, 'an empty answer keeps the stored list');
    $smaller = [array_key_first($fixture) => reset($fixture)];
    $result  = AddressDirectory::refresh(t162_source(true, $smaller));
    $check('smaller' === $result['status'] && $stored() === $before, 'a list with fewer governorates is refused unless staff confirm');
    $result = AddressDirectory::refresh(t162_source(true, $smaller), true);
    $check('updated' === $result['status'] && count($stored()['governorates']) === 1, 'a smaller list replaces the copy once staff confirm');
    AddressDirectory::refresh(t162_source(true, $fixture), true);

    // Every total counts (fixture: 3 governorates, 2 cities, 3 districts): a zero total is refused even when staff
    // confirm, and a drop over a tenth in the cities or the districts alone is refused unless staff confirm.
    $before = $stored();
    $check(['governorates' => 3, 'cities' => 2, 'districts' => 3] === AddressDirectory::size($fixture), 'the fixture totals are the ones these checks assume');
    $edit = static function (callable $change) use ($fixture): array {
        $list = $fixture;
        foreach ($list as $code => $governorate) {
            foreach ((array) ($governorate['cities'] ?? []) as $name => $city) {
                $list[$code]['cities'][$name] = $change($city, (string) $code, (string) $name);
            }
        }
        return $list;
    };
    $noDistricts = $edit(static fn (array $city): array => ['districts' => []] + $city);
    foreach ([false, true] as $confirmed) {
        $result = AddressDirectory::refresh(t162_source(true, $noDistricts), $confirmed);
        $check('empty' === $result['status'] && 0 === $result['size']['districts'] && $stored() === $before,
            'a list with no districts is refused' . ($confirmed ? ', even when staff confirm' : ''));
    }
    $noCities = array_map(static fn (array $governorate): array => ['cities' => []] + $governorate, $fixture);
    $result   = AddressDirectory::refresh(t162_source(true, $noCities), true);
    $check('empty' === $result['status'] && 0 === $result['size']['cities'] && $stored() === $before, 'a list with no cities is refused, even when staff confirm');
    $fewerDistricts = $edit(static function (array $city): array {
        unset($city['districts']['Long district']);
        return $city;
    });
    $result = AddressDirectory::refresh(t162_source(true, $fewerDistricts));
    $check('smaller' === $result['status'] && ['governorates' => 3, 'cities' => 2, 'districts' => 2] === $result['size'] && $stored() === $before,
        'a third fewer districts, with every governorate and city kept, is refused unless staff confirm');
    $check('updated' === AddressDirectory::refresh(t162_source(true, $fewerDistricts), true)['status'] && 2 === AddressDirectory::size($stored()['governorates'])['districts'],
        'fewer districts replace the copy once staff confirm');
    AddressDirectory::refresh(t162_source(true, $fixture), true);
    $before = $stored();
    $fewerCities = $fixture;
    $zayed = $fewerCities['EG-12']['cities']['Sheikh Zayed']['districts'];
    unset($fewerCities['EG-12']['cities']['Sheikh Zayed']);
    $fewerCities['EG-01']['cities']['Cairo']['districts'] += $zayed;
    $result = AddressDirectory::refresh(t162_source(true, $fewerCities));
    $check('smaller' === $result['status'] && ['governorates' => 3, 'cities' => 1, 'districts' => 3] === $result['size'] && $stored() === $before,
        'half the cities, with every district kept, is refused unless staff confirm');

    // Updated only when the copy was written; a source that cannot be reached says so and keeps the copy. The blocked
    // write carries a list that differs from the stored one: the same list in the same second is already stored.
    $block = static fn ($new, $old) => $old;
    add_filter('pre_update_option_' . AddressDirectory::OPTION, $block, 10, 2);
    $result = AddressDirectory::refresh(t162_source(true, $fewerCities), true);
    remove_filter('pre_update_option_' . AddressDirectory::OPTION, $block, 10);
    $check('failed' === $result['status'] && 'failed' === get_option(AddressDirectory::RESULT)['status'] && $stored() === $before,
        'a refresh whose copy could not be written reports failed, not updated');
    $silent = new class () implements DirectorySource {
        public function id(): string { return 't162-silent'; }
        public function available(): bool { return true; }
        public function fetch(): array { throw new \RuntimeException('t162_unreachable'); }
    };
    $check('unreachable' === AddressDirectory::refresh($silent)['status'] && $stored() === $before, 'a courier that cannot be reached is reported as such, and the copy stays');

    // The copy is read once a request and read again after any write to its option.
    $renamed = $before;
    $renamed['governorates']['EG-02']['en'] = 'Alexandria (t162)';
    update_option(AddressDirectory::OPTION, $renamed, false);
    $check('Alexandria (t162)' === ($stored()['governorates']['EG-02']['en'] ?? ''), 'the remembered copy is dropped when its option changes');
    AddressDirectory::refresh(t162_source(true, $fixture), true);

    // An empty site with no courier: the bundled seed.
    delete_option(AddressDirectory::OPTION);
    $seeded = AddressDirectory::governorates();
    $check([] !== $seeded && 'seed' === $stored()['source'] && (new SeedSource())->fetch() === $seeded,
        'an empty site without the courier starts from the bundled seed');
    remove_filter('mizzey_address_directory_source', $missing);
    AddressDirectory::refresh(t162_source(true, $fixture), true);

    // The governorates WooCommerce offers always come from the store's list, after the courier's filter: its English
    // names stay the keys and labels it reads back, and an empty answer from it changes nothing.
    $courier = has_filter('woocommerce_states', 'bosta_custom_woocommerce_states');
    if (false !== $courier) {
        remove_filter('woocommerce_states', 'bosta_custom_woocommerce_states', $courier);
        $s->on_finish(static function () use ($courier): void {
            add_filter('woocommerce_states', 'bosta_custom_woocommerce_states', $courier);
            WC()->countries->load_country_states();
        });
    }
    $check(['EG-01' => 'Cairo', 'EG-02' => 'Alexandria', 'EG-12' => 'Giza'] === (AddressDirectory::states([])['EG'] ?? null),
        'the governorates come from the store list with no courier filter at all');
    WC()->countries->load_country_states();
    $check(isset(WC()->countries->get_states('EG')['EG-01']), 'WooCommerce offers the store list with the courier filter removed');
    $emptyCourier = static fn (array $states): array => ['EG' => []] + $states;
    add_filter('woocommerce_states', $emptyCourier, 10);
    WC()->countries->load_country_states();
    $check('Cairo' === (WC()->countries->get_states('EG')['EG-01'] ?? ''), 'a courier filter that answers empty still leaves the store list');
    remove_filter('woocommerce_states', $emptyCourier, 10);
    $named = AddressDirectory::states(['EG' => ['EG-01' => 'Cairo (courier)']])['EG'];
    $check('Cairo (courier)' === $named['EG-01'] && 'Giza' === $named['EG-12'], "the courier's own label is kept for a governorate it names, the list fills the rest");
    if (false !== $courier) {
        add_filter('woocommerce_states', 'bosta_custom_woocommerce_states', $courier);
    }
    WC()->countries->load_country_states();

    // The Refresh button: capability, nonce and the rate limit.
    $admin = wp_insert_user(['user_login' => 't162-admin-' . wp_rand(), 'user_pass' => wp_generate_password(24, false), 'role' => 'administrator']);
    $customer = wp_insert_user(['user_login' => 't162-customer-' . wp_rand(), 'user_pass' => wp_generate_password(24, false), 'role' => 'customer']);
    foreach ([$admin, $customer] as $id) {
        if (is_wp_error($id)) { throw new \RuntimeException($id->get_error_message()); }
        $s->track_user($id);
    }
    $previous = get_current_user_id();
    $request  = [$_GET, $_POST];
    $s->on_finish(static function () use ($previous, $request): void {
        wp_set_current_user($previous);
        [$_GET, $_POST] = $request;
        WindowCounter::forget('address_list_refresh');
    });
    WindowCounter::forget('address_list_refresh');
    $fixtureSource = static fn () => t162_source(true, $fixture);
    add_filter('mizzey_address_directory_source', $fixtureSource);
    $s->on_finish(static fn () => remove_filter('mizzey_address_directory_source', $fixtureSource));
    $_GET = ['section' => AddressDirectoryAdmin::SECTION];
    wp_set_current_user($customer);
    $_POST = [AddressDirectoryAdmin::BUTTON => '1', AddressDirectoryAdmin::NONCE . '_nonce' => wp_create_nonce(AddressDirectoryAdmin::NONCE)];
    $check(null === AddressDirectoryAdmin::save(), 'a customer cannot refresh the list');
    wp_set_current_user($admin);
    $_POST[AddressDirectoryAdmin::NONCE . '_nonce'] = 'wrong';
    $check(null === AddressDirectoryAdmin::save(), 'a refresh without the nonce is refused');
    $_POST[AddressDirectoryAdmin::NONCE . '_nonce'] = wp_create_nonce(AddressDirectoryAdmin::NONCE);
    $answers = [];
    for ($i = 0; $i <= AddressDirectoryAdmin::LIMIT; $i++) {
        $answers[] = AddressDirectoryAdmin::save()['status'] ?? '';
    }
    $check(array_fill(0, AddressDirectoryAdmin::LIMIT, 'updated') === array_slice($answers, 0, AddressDirectoryAdmin::LIMIT) && end($answers) === 'limited',
        'staff refresh the list from the button, and the button is rate limited: ' . implode(', ', $answers));
    ob_start();
    AddressDirectoryAdmin::settings();
    $screen = (string) ob_get_clean();
    $check(str_contains($screen, 'Refresh now') && str_contains($screen, 'Governorates') && str_contains($screen, 'Last refresh'),
        'the shop settings show the list size, the last refresh and the Refresh button');
    [$_GET, $_POST] = $request;
    wp_set_current_user($previous);

    // "My area is not listed": typed, saved, flagged for staff.
    $shopper = wp_insert_user(['user_login' => 't162-shopper-' . wp_rand(), 'user_pass' => wp_generate_password(24, false), 'role' => 'customer']);
    if (is_wp_error($shopper)) { throw new \RuntimeException($shopper->get_error_message()); }
    $s->track_user($shopper);
    $s->on_finish(static fn () => WindowCounter::forget('address_user_' . $shopper));
    $address = ['first_name' => 'Nour', 'last_name' => 'Hassan', 'phone' => '01001234567', 'state' => 'EG-01', 'city' => 'Cairo',
        'district' => 'Nasr City', 'place' => 'apartment', 'address_1' => 'Street 14', 'building' => '3', 'floor' => '5', 'apartment' => '8', 'landmark' => ''];
    $chosen = AddressBook::add($shopper, $address);
    $choice = AddressBook::add($shopper, ['district' => AddressDirectory::UNLISTED] + $address);
    $typed  = AddressBook::add($shopper, ['district' => 'Zahraa Nasr City'] + $address);
    $book   = [];
    foreach (AddressBook::all($shopper) as $entry) { $book[$entry['id'] ?? ''] = $entry; }
    $check(is_string($chosen) && '' === ($book[$chosen]['unlisted'] ?? null), 'a district from the list is not flagged');
    $check(is_wp_error($choice) && isset($choice->get_error_data()['fields']['district']), 'choosing "not listed" without typing asks for the district');
    $check(is_string($typed) && '1' === ($book[$typed]['unlisted'] ?? null) && 'Zahraa Nasr City' === $book[$typed]['district'],
        'a typed district is saved as typed, with the flag staff see');

    // The account's form as rendered: "My area is not listed" ends the district choices; chosen, the district is a
    // text field with its helper.
    if (function_exists('\\MizzeySite\\Theme\\AccountAddresses\\form_field')) {
        $where = ['state' => 'EG-01', 'city' => 'Cairo'];
        $list  = \MizzeySite\Theme\AccountAddresses\form_field('district', 'District', ['values' => $where + ['district' => ''], 'errors' => []]);
        $typedField = \MizzeySite\Theme\AccountAddresses\form_field('district', 'District', ['values' => $where + ['district' => AddressDirectory::UNLISTED], 'errors' => []]);
        $check(str_contains($list, '<select') && str_contains($list, '<option value="' . AddressDirectory::UNLISTED . '">My area is not listed</option>')
            && preg_match('/<option[^>]*>My area is not listed<\/option><\/select>/', $list) === 1,
            'the rendered form ends the district choices with "My area is not listed"');
        $check(! str_contains($typedField, '<select') && str_contains($typedField, 'name="district"') && str_contains($typedField, 'value=""')
            && str_contains($typedField, 'Not on our list: the courier reads it as you type it.'),
            'with "My area is not listed" chosen, the district is a text field with its helper');
    } else {
        $s->note('SKIP  the rendered form: the theme is not active');
    }

    // The courier mapping: the exact fields the plugin sends, for four addresses, from a list that holds the
    // courier's district ids (as a live refresh gives them).
    $withIds = $zoning;
    foreach ($withIds as $g => $governorate) {
        foreach ($governorate['districts'] ?? [] as $d => $district) {
            $withIds[$g]['districts'][$d]['zoneId']     = 'zone-' . md5($governorate['cityCode'] . $district['zoneName']);
            $withIds[$g]['districts'][$d]['districtId'] = 'district-' . md5($governorate['cityCode'] . $district['zoneName'] . $district['districtName']);
        }
    }
    $idList = BostaZoningSource::normalise($withIds);
    $check('updated' === AddressDirectory::refresh(t162_source(true, $idList), true)['status'], 'a refresh with the courier ids replaces the copy');
    $nasrId = CourierAddress::districtId('EG-01', 'Cairo', 'Nasr City');
    $check(str_starts_with($nasrId, 'district-') && '' !== (string) ($stored()['governorates']['EG-01']['cities']['Cairo']['courier']['bosta']['zoneId'] ?? ''),
        'the list keeps the courier district and zone ids from the refresh');

    // Names with doubled spaces or tabs (the courier's list has them): a form's text is cleaned to single spaces, so the
    // list holds them that way too, and a shopper who picks one is accepted with its id.
    $names = static function (array $governorates): array {
        $all = [];
        foreach ($governorates as $code => $governorate) {
            array_push($all, (string) $code, (string) $governorate['en'], (string) $governorate['ar']);
            foreach ((array) $governorate['cities'] as $key => $city) {
                array_push($all, (string) $key, (string) $city['en'], (string) $city['ar']);
                foreach ((array) $city['districts'] as $name => $district) {
                    array_push($all, (string) $name, (string) $district['en'], (string) $district['ar']);
                }
            }
        }
        return $all;
    };
    $seedNames = $names((new SeedSource())->fetch());
    $changed   = array_values(array_filter($seedNames, static fn (string $name): bool => sanitize_text_field($name) !== $name));
    $check([] !== $seedNames && [] === $changed, 'every name in the store list from the bundled seed survives a form unchanged: ' . wp_json_encode(array_slice($changed, 0, 3), JSON_UNESCAPED_UNICODE));
    $raw = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/src/Address/address-directory-seed.json'), true);
    $rawChanged = [];
    array_walk_recursive($raw, static function ($value) use (&$rawChanged): void {
        if (is_string($value) && sanitize_text_field($value) !== $value) { $rawChanged[] = $value; }
    });
    $check([] === $rawChanged, 'the bundled seed file holds every name as a form gives it back: ' . wp_json_encode(array_slice($rawChanged, 0, 3), JSON_UNESCAPED_UNICODE));
    $spaced = $withIds;
    foreach ($spaced as $g => $governorate) {
        if ('EG-01' === $governorate['cityCode']) {
            $spaced[$g]['districts'][] = ['zoneName' => 'Cairo', 'zoneOtherName' => 'القاهرة', 'zoneId' => 'zone-spaced',
                'districtName' => " Obour Buildings  (Masr\tElGedida) ", 'districtOtherName' => "عرب الحصن  والمسله", 'districtId' => 'district-spaced'];
        }
    }
    $spacedList = BostaZoningSource::normalise($spaced);
    $check(isset($spacedList['EG-01']['cities']['Cairo']['districts']['Obour Buildings (Masr ElGedida)'])
        && 'عرب الحصن والمسله' === ($spacedList['EG-01']['cities']['Cairo']['districts']['Obour Buildings (Masr ElGedida)']['ar'] ?? ''),
        'the courier list is read with its doubled spaces and tabs as single spaces');
    AddressDirectory::refresh(t162_source(true, $spacedList), true);
    $post = ['full_name' => 'Mona Adel', 'state' => 'EG-01', 'city' => 'Cairo', 'district' => "Obour Buildings  (Masr ElGedida)", 'place' => 'apartment',
        'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3', 'apartment' => '8', 'landmark' => '', 'phone' => '1001234567', 'email' => 'mona@example.com'];
    $atCheckout = CheckoutAddress::check($post, true);
    $check(! is_wp_error($atCheckout) && 'Obour Buildings (Masr ElGedida)' === $atCheckout['district']
        && 'district-spaced' === CourierAddress::districtId('EG-01', 'Cairo', $atCheckout['district']),
        'a checkout with a district whose courier name has doubled spaces is accepted with its id: ' . wp_json_encode(is_wp_error($atCheckout) ? $atCheckout->get_error_data() : $atCheckout, JSON_UNESCAPED_UNICODE));
    $atAccount = AddressBook::clean(['first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '01001234567', 'address_1' => '14 Al Nakheel Street', 'building' => '14', 'floor' => '3', 'apartment' => '8',
        'place' => 'apartment', 'state' => 'EG-01', 'city' => 'Cairo', 'district' => "عرب الحصن  والمسله"]);
    $check(! is_wp_error($atAccount) && '' === $atAccount['unlisted'] && 'district-spaced' === CourierAddress::districtId('EG-01', 'Cairo', $atAccount['district']),
        'My Account keeps the Arabic name with doubled spaces as a listed district with its id: ' . wp_json_encode(is_wp_error($atAccount) ? $atAccount->get_error_data() : $atAccount, JSON_UNESCAPED_UNICODE));
    // A copy stored before names were cleaned is cleaned when it is read, its ids kept.
    $old = $stored();
    $old['version'] = 1;
    $old['governorates']['EG-01']['cities']['Cairo']['districts'] = ["Obour Buildings  (Masr\tElGedida)" => ['en' => "Obour Buildings  (Masr\tElGedida)", 'ar' => "عرب الحصن  والمسله", 'courier' => ['bosta' => ['districtId' => 'district-spaced']]]]
        + $old['governorates']['EG-01']['cities']['Cairo']['districts'];
    unset($old['governorates']['EG-01']['cities']['Cairo']['districts']['Obour Buildings (Masr ElGedida)']);
    update_option(AddressDirectory::OPTION, $old, false);
    $check(AddressDirectory::VERSION === ($stored()['version'] ?? null) && 'district-spaced' === CourierAddress::districtId('EG-01', 'Cairo', 'Obour Buildings (Masr ElGedida)')
        && [] === array_filter($names($stored()['governorates']), static fn (string $name): bool => sanitize_text_field($name) !== $name),
        'a copy stored before the names were cleaned is read cleaned, with its ids');
    AddressDirectory::refresh(t162_source(true, $idList), true);

    $plugin  = function_exists('bosta_format_address_details') && function_exists('bosta_format_receiver_details') && function_exists('bosta_format_updated_order');
    if (! $plugin) {
        $s->note('NOTE  the courier plugin is not active: its fields are read from the order as the plugin reads them');
    }
    $states  = (array) WC()->countries->get_states('EG');
    $product = $s->simple_product('t162 Serum ' . wp_rand(), '100', null);
    // What the plugin sends for an order: the receiver, the drop-off address and the notes.
    $sent = static function (\WC_Order $order) use ($plugin, $states): array {
        if ($plugin) {
            $receiver = bosta_format_receiver_details($order);
            $where    = bosta_format_address_details($order);
            $update   = bosta_format_updated_order($order);
            return ['firstName' => $receiver->firstName, 'lastName' => $receiver->lastName, 'phone' => $receiver->phone,
                'firstLine' => $where->firstLine, 'secondLine' => $where->secondLine, 'city' => $where->city ?? null, 'districtId' => $where->districtId ?? null,
                'updateDistrictId' => $update->dropOffAddress->districtId, 'notes' => $update->notes];
        }
        $area  = $order->get_meta(CourierAddress::AREA) ?: null;
        $extra = CourierAddress::extra($order);
        return ['firstName' => mb_substr($order->get_billing_first_name(), 0, 50), 'lastName' => $order->get_billing_last_name(), 'phone' => $order->get_billing_phone(),
            'firstLine' => $order->get_billing_address_1(), 'secondLine' => $order->get_billing_address_2(),
            'city' => $states[$order->get_billing_state()] ?? null, 'districtId' => $area, 'updateDistrictId' => $area,
            'notes' => CourierAddress::capped($order->get_customer_note(), $extra)];
    };
    // The notes of a new courier order, as the plugin builds them when staff send the order.
    $payloadNotes = static function (\WC_Order $order) use ($s): ?string {
        if (! function_exists('bosta_format_order_payload')) {
            return null;
        }
        try {
            return (string) bosta_format_order_payload($order, ['orderType' => 10, 'addressType' => 'dropOffAddress'])->notes;
        } catch (\Throwable $e) {
            $s->note('NOTE  the plugin could not build a new-order payload here: ' . $e->getMessage());
            return null;
        }
    };
    $place = static function (array $case) use ($s, $product): \WC_Order {
        $order = $s->order_for($product, 1);
        $order->set_billing_first_name($case['first']);
        $order->set_billing_last_name($case['last']);
        $order->set_billing_phone('01001234567');
        $order->set_billing_country('EG');
        $order->set_billing_state($case['state']);
        $order->set_billing_city($case['city']);
        $order->set_billing_address_1($case['address_1']);
        $order->set_customer_note($case['note']);
        foreach ([EgyptianAddress::DISTRICT => 'district', EgyptianAddress::PLACE => 'place', EgyptianAddress::BUILDING => 'building',
            EgyptianAddress::FLOOR => 'floor', EgyptianAddress::APARTMENT => 'apartment', EgyptianAddress::LANDMARK => 'landmark'] as $key => $part) {
            $order->update_meta_data('_wc_billing/' . $key, $case[$part]);
        }
        $order->update_meta_data(EgyptianAddress::ONE_ADDRESS, 'yes');
        if (isset($case['area'])) {
            $order->update_meta_data(CourierAddress::AREA, $case['area']);
        }
        $order->save();
        return wc_get_order($order->get_id());
    };
    $cases = [
        'apartment' => ['first' => 'Nour', 'last' => 'Hassan', 'state' => 'EG-01', 'city' => 'Cairo', 'district' => 'Nasr City', 'address_1' => '14 Abbas El Akkad Street',
            'place' => EgyptianAddress::APARTMENTS, 'building' => '3', 'floor' => '5', 'apartment' => '8', 'landmark' => 'Opposite the post office', 'note' => 'Ring twice',
            'id' => true, 'notes' => 'Ring twice Landmark: Opposite the post office.'],
        'villa' => ['first' => 'Omar', 'last' => 'Fathy', 'state' => 'EG-12', 'city' => 'Sheikh Zayed', 'district' => 'District 2', 'address_1' => 'Street 7',
            'place' => EgyptianAddress::VILLA, 'building' => '12', 'floor' => '', 'apartment' => '', 'landmark' => '', 'note' => '',
            'id' => true, 'notes' => ''],
        'compound' => ['first' => 'Laila', 'last' => 'Adel', 'state' => 'EG-12', 'city' => 'Sheikh Zayed', 'district' => 'Beverly Hills compound', 'address_1' => 'Beverly Hills, Street 4',
            'place' => EgyptianAddress::APARTMENTS, 'building' => '21', 'floor' => 'Ground', 'apartment' => '2', 'landmark' => 'Gate 3', 'note' => 'Call first',
            'id' => false, 'notes' => 'Call first District: Beverly Hills compound. Landmark: Gate 3.'],
        'arabic' => ['first' => 'منى', 'last' => 'سعيد', 'state' => 'EG-01', 'city' => 'Cairo', 'district' => 'مدينة نصر', 'address_1' => 'شارع مكرم عبيد ١٤',
            'place' => EgyptianAddress::APARTMENTS, 'building' => '٥', 'floor' => '٤', 'apartment' => '١٨', 'landmark' => 'بجوار المسجد', 'note' => '',
            'id' => true, 'flag' => false, 'notes' => 'Landmark: بجوار المسجد.'],
    ];
    foreach (['apartment' => false, 'villa' => false, 'compound' => true] as $name => $flag) {
        $cases[$name]['flag'] = $flag;
    }
    $orders = [];
    foreach ($cases as $name => $case) {
        $order = $orders[$name] = $place($case);
        $id    = CourierAddress::districtId($case['state'], $case['city'], $case['district']);
        $check($case['id'] === ('' !== $id), "the $name district " . ($case['id'] ? 'has' : 'has no') . ' courier id in the list');
        $expected = ['firstName' => mb_substr($case['first'], 0, 50), 'lastName' => $case['last'], 'phone' => '01001234567',
            'firstLine' => $case['address_1'], 'secondLine' => EgyptianAddress::line($case['place'], $case['building'], $case['floor'], $case['apartment']),
            'city' => $states[$case['state']] ?? null, 'districtId' => $id ?: null, 'updateDistrictId' => $id ?: null, 'notes' => $case['notes']];
        $got = $sent($order);
        $check($got === $expected, "courier fields for the $name address: " . wp_json_encode($got, JSON_UNESCAPED_UNICODE));
        $new = $payloadNotes($order);
        if (null !== $new) {
            $check($case['notes'] === $new, "the notes of a new courier order for the $name address: $new");
        }
        $check($case['note'] === $order->get_customer_note() && $expected['secondLine'] === $order->get_billing_address_2(),
            "the $name order keeps the customer's own note and the composed second line for emails and slips");
        $flagged = 'yes' === $order->get_meta(AddressDirectory::FLAG);
        $check($case['flag'] === $flagged, "the $name order is " . ($case['flag'] ? 'flagged' : 'not flagged') . ' (' . ($flagged ? 'flagged' : 'not flagged') . ')');
    }
    $check(null !== AddressDirectory::district('EG-01', 'Cairo', 'مدينة نصر') && AddressDirectory::listed('EG-01', 'Cairo', 'مدينة نصر'), 'a district typed with its Arabic name is the listed district');

    // An Arabic order with a typed district: the notes are in Arabic, the order's language.
    $arabic = $place(['district' => 'حي الزهور الجديد', 'note' => ''] + $cases['arabic']);
    $arabic->update_meta_data('wpml_language', 'ar');
    $arabic->save();
    $arabic = wc_get_order($arabic->get_id());
    $got    = $sent($arabic);
    $check('yes' === $arabic->get_meta(AddressDirectory::FLAG) && null === $got['districtId'] && 'الحي: حي الزهور الجديد. علامة مميزة: بجوار المسجد.' === $got['notes'],
        'an Arabic order with a typed district is flagged and its notes are in Arabic: ' . wp_json_encode($got, JSON_UNESCAPED_UNICODE));

    // The notes are capped; the customer's note is shortened first, the district and landmark stay whole.
    $capped = CourierAddress::capped(str_repeat('a', 600), 'District: X. Landmark: Y.');
    $check(CourierAddress::NOTES_MAX === mb_strlen($capped) && str_ends_with($capped, ' District: X. Landmark: Y.'), 'the courier notes are capped at ' . CourierAddress::NOTES_MAX . ' characters');

    // The plugin's payload functions: present on this site, and a missing one is named for staff.
    if (function_exists('bosta_get_zoning')) {
        $check([] === CourierAddress::payloadCheck() && ['t162_missing_function'] === CourierAddress::payloadCheck(false, ['bosta_format_order_payload', 't162_missing_function']),
            'with the courier plugin on, a missing payload function is found and named');
    } else {
        $check([] === CourierAddress::payloadCheck(), 'with the courier plugin off, nothing is reported missing');
    }

    // Staff chose the district in the plugin's own order field: kept, and the district is not repeated in the notes.
    $staff = $place(['area' => 'staff-district'] + $cases['compound']);
    $got   = $sent($staff);
    $check('staff-district' === $got['districtId'] && 'Call first Landmark: Gate 3.' === $got['notes'],
        'a district id staff set on the order is kept: ' . wp_json_encode($got, JSON_UNESCAPED_UNICODE));

    // A listed district gets the list's id; staff change it; the plugin's order form then posts an empty area (it reads
    // the post meta, empty with the order tables); staff's choice comes back, and stays on a later save.
    $listed = $place($cases['apartment']);
    $check($nasrId === (string) $listed->get_meta(CourierAddress::AREA), 'a listed district carries the list id');
    $listed->update_meta_data(CourierAddress::AREA, 'staff-choice');
    $listed->save();
    $listed = wc_get_order($listed->get_id());
    $check('staff-choice' === (string) $listed->get_meta(CourierAddress::AREA) && 'staff-choice' === (string) $listed->get_meta(CourierAddress::STAFF), "staff's choice replaces it and is remembered");
    $listed->update_meta_data(CourierAddress::AREA, '');
    $listed->save();
    $listed = wc_get_order($listed->get_id());
    $check('staff-choice' === (string) $listed->get_meta(CourierAddress::AREA), "an empty area from the plugin's order form does not erase staff's choice");
    $listed->set_billing_address_1('16 Abbas El Akkad Street');
    $listed->save();
    $listed = wc_get_order($listed->get_id());
    $check('staff-choice' === $sent($listed)['districtId'], "staff's choice stays on a later save and is what the courier receives");

    // A names-only list (the bundled seed, or a refresh that sent no ids): no district id, the district goes in the notes.
    $check('updated' === AddressDirectory::refresh(t162_source(true, $fixture), true)['status'] && '' === CourierAddress::districtId('EG-01', 'Cairo', 'Nasr City'),
        'a names-only list holds no courier ids');
    $order = $orders['apartment'];
    $order->set_billing_address_1('15 Abbas El Akkad Street');
    $order->save();
    $order = wc_get_order($order->get_id());
    $got   = $sent($order);
    $check(null === $got['districtId'] && null === $got['updateDistrictId'] && '' === (string) $order->get_meta(CourierAddress::AREA)
        && 'Ring twice District: Nasr City. Landmark: Opposite the post office.' === $got['notes'],
        'with a names-only list no district id is sent and the district reaches the courier in the notes: ' . wp_json_encode($got, JSON_UNESCAPED_UNICODE));
    $fresh = $place($cases['villa']);
    $check(null === $sent($fresh)['districtId'] && 'District: District 2.' === $sent($fresh)['notes'],
        'an address picked from a names-only list is still sent whole');

    return $ok;
});
