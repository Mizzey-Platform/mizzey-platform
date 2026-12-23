<?php
/**
 * Whether a scenario is on one of the two local test sites, by exact host name. A scenario that makes real requests or
 * drives a browser refuses to run anywhere else.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

function is_local_test_site(): bool {
	return in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'mizzey.local', 'mizzey2.localhost' ), true );
}
