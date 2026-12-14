<?php
/**
 * The store's address list from the offline zoning fixture (the courier's shape), restored after the scenario. Every PHP
 * and HTTP reader then sees the same list, with or without the courier plugin.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Address\AddressDirectory;
use MizzeySite\Address\BostaZoningSource;
use MizzeySite\Address\DirectorySource;

return static function (Scenario $s): void {
    $old = [];
    foreach ([AddressDirectory::OPTION, AddressDirectory::RESULT] as $option) {
        $old[$option] = get_option($option, null);
    }
    $s->on_finish(static function () use ($old): void {
        foreach ($old as $option => $value) {
            if ($value === null) {
                delete_option($option);
            } else {
                update_option($option, $value, false);
            }
        }
        WC()->countries->load_country_states();
    });
    $fixture = new class () implements DirectorySource {
        public function id(): string { return 'fixture'; }
        public function available(): bool { return true; }
        public function fetch(): array { return BostaZoningSource::normalise(require __DIR__ . '/t153-zoning.php'); }
    };
    $result = AddressDirectory::refresh($fixture, true);
    if ($result['status'] !== 'updated') {
        throw new \RuntimeException('The address list could not be set from the fixture: ' . $result['status']);
    }
    WC()->countries->load_country_states();
};
