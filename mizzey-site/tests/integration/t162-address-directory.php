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

    // An empty site with no courier: the bundled seed.
    delete_option(AddressDirectory::OPTION);
    $seeded = AddressDirectory::governorates();
    $check([] !== $seeded && 'seed' === $stored()['source'] && (new SeedSource())->fetch() === $seeded,
        'an empty site without the courier starts from the bundled seed');
    remove_filter('mizzey_address_directory_source', $missing);
    AddressDirectory::refresh(t162_source(true, $fixture), true);

    // The governorates WooCommerce offers: the courier's own when its plugin is on, the store's list when it is off.
    if ($present) {
        $check(has_filter('woocommerce_states', 'bosta_custom_woocommerce_states') !== false, 'plugin present: the courier plugin keeps supplying the governorates');
    } else {
        WC()->countries->load_country_states();
        $check(isset(WC()->countries->get_states('EG')['EG-01']), 'plugin missing: the governorates come from the store list');
    }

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
            'notes' => trim(trim($order->get_customer_note()) . ' ' . $extra)];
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
            'id' => false, 'notes' => 'District: مدينة نصر. Landmark: بجوار المسجد.'],
    ];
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
        $check($case['note'] === $order->get_customer_note() && $expected['secondLine'] === $order->get_billing_address_2(),
            "the $name order keeps the customer's own note and the composed second line for emails and slips");
        $flagged = 'yes' === $order->get_meta(AddressDirectory::FLAG);
        $check($flagged === ! AddressDirectory::listed($case['state'], $case['city'], $case['district']),
            "the $name order is flagged only when its district is not in the list (" . ($flagged ? 'flagged' : 'not flagged') . ')');
    }

    // Staff chose the district in the plugin's own order field: kept, and the district is not repeated in the notes.
    $staff = $place(['area' => 'staff-district'] + $cases['compound']);
    $got   = $sent($staff);
    $check('staff-district' === $got['districtId'] && 'Call first Landmark: Gate 3.' === $got['notes'],
        'a district id staff set on the order is kept: ' . wp_json_encode($got, JSON_UNESCAPED_UNICODE));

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
