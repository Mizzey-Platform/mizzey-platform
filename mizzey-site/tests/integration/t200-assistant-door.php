<?php
/**
 * t200, spec 065 slice 1: the assistant connection's door, its key, its record and "what can you do" (D-30).
 *
 * Real requests, on a local test site only:
 *
 * - off, every address of it answers as an address that does not exist; on, no key answers 401 with the metadata address;
 * - a test key lists exactly the tasks built, answers "what can you do" in Arabic, and signs in no other route;
 * - an account without the permission, or without its second step, is refused, and the refusal is recorded;
 * - a changed role ends the key; a signed-in customer finds nothing of it in WordPress's lists of abilities;
 * - no route changes or deletes a row; calls at one moment get a reference each; the calls of a minute are limited;
 * - WooCommerce's own connection is off and its address answers 404.
 *
 * The accounts are made here and removed with their approvals and rows; the switch goes back to what it was. The
 * counter of the day's references and the staff log keep what the run added.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Assistant\Endpoint;
use MizzeySite\Assistant\Keys;
use MizzeySite\Assistant\Tables;
use MizzeySite\Assistant\Tasks;
use MizzeySite\Assistant\Words;
use MizzeySite\Roles\AssistantCapability;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\RequestLimits;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_local_site.php';
require_once __DIR__ . '/_two_factor.php';

/**
 * Sends requests at one moment and waits for them all.
 *
 * @param list<array{url:string,method?:string,key?:string,headers?:list<string>,raw?:string,body?:array<string,mixed>}> $requests
 * @return list<array{status:int,body:string,json:mixed,headers:array<string,string>}>
 */
function t200_send( array $requests ): array {
	$multi   = curl_multi_init();
	$handles = array();
	$headers = array();
	foreach ( $requests as $i => $one ) {
		$send = array( 'Content-Type: application/json', 'Accept: application/json, text/event-stream' );
		if ( isset( $one['key'] ) ) {
			$send[] = 'Authorization: Bearer ' . $one['key'];
		}
		$send          = array_merge( $send, $one['headers'] ?? array() );
		$headers[ $i ] = array();
		$handle        = curl_init( $one['url'] );
		curl_setopt_array( $handle, array(
			CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
			CURLOPT_CUSTOMREQUEST  => $one['method'] ?? 'POST',
			CURLOPT_HTTPHEADER     => $send,
			CURLOPT_HEADERFUNCTION => static function ( $h, string $line ) use ( &$headers, $i ): int {
				list( $name, $value ) = array_pad( explode( ':', $line, 2 ), 2, '' );
				$headers[ $i ][ strtolower( trim( $name ) ) ] = trim( $value );
				return strlen( $line );
			},
		) );
		if ( isset( $one['body'] ) || isset( $one['raw'] ) ) {
			curl_setopt( $handle, CURLOPT_POSTFIELDS, $one['raw'] ?? (string) wp_json_encode( $one['body'] ) );
		}
		curl_multi_add_handle( $multi, $handle );
		$handles[ $i ] = $handle;
	}
	do {
		curl_multi_exec( $multi, $running );
		if ( $running ) {
			curl_multi_select( $multi, 1 );
		}
	} while ( $running );
	$answers = array();
	foreach ( $handles as $i => $handle ) {
		$body          = (string) curl_multi_getcontent( $handle );
		$answers[ $i ] = array( 'status' => (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ), 'body' => $body, 'json' => json_decode( $body, true ), 'headers' => $headers[ $i ] );
		curl_multi_remove_handle( $multi, $handle );
	}
	curl_multi_close( $multi );
	return $answers;
}

/** One message to the endpoint. */
function t200_message( ?string $key, string $method, array $params = array() ): array {
	$message = array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method ) + ( $params ? array( 'params' => $params ) : array() );
	return array( 'url' => rest_url( 'mizzey/v1/assistant' ), 'body' => $message ) + ( null === $key ? array() : array( 'key' => $key ) );
}

run(
	new Scenario( 't200-assistant-door', 'D-30, specs/065 slice 1 (AC-2): the assistant connection is off until switched on, opens to its own key only, and records every call' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		if ( ! is_local_test_site() ) {
			$s->note( 'FAIL  this scenario runs on a local test site only' );
			return false;
		}
		if ( Endpoint::heldOff() ) {
			$s->note( 'FAIL  MIZZEY_ASSISTANT_OFF is set on this site, so nothing here can be opened' );
			return false;
		}
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$ask   = static fn ( array $request ): array => t200_send( array( $request ) )[0];
		$users = array();
		$was   = get_option( Endpoint::SWITCH, null );
		$s->on_finish(
			static function () use ( $was, &$users ): void {
				global $wpdb;
				null === $was ? delete_option( Endpoint::SWITCH ) : update_option( Endpoint::SWITCH, $was, true );
				foreach ( $users as $id ) {
					Keys::removeAll( $id );
					$wpdb->delete( Tables::calls(), array( 'user_id' => $id ) );
				}
			}
		);
		two_factor_baseline( $s );
		$check( Tables::ready(), 'the tables of the connection are made' );
		$manager = static function ( bool $allowed, bool $enrolled ) use ( $s, &$users ): \WP_User {
			list( $user ) = two_factor_user( $s, 'shop_manager' );
			$users[]      = $user->ID;
			if ( $allowed ) {
				AssistantCapability::allow( $user );
			}
			if ( $enrolled ) {
				two_factor_enrol( $user );
			}
			return $user;
		};
		$rows = static fn ( int $user ): array => (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Tables::calls() . ' WHERE user_id = %d ORDER BY id', $user ), ARRAY_A );

		$user = $manager( true, true );
		$made = Keys::test( $user );
		$key  = (string) ( $made['key'] ?? '' );
		$check( 64 === strlen( $key ), 'a test key is made for an allowed account' );
		$url  = rest_url( 'mizzey/v1/assistant' );

		// ---- Off --------------------------------------------------------------------------------------------------
		update_option( Endpoint::SWITCH, 'no', true );
		foreach ( array( 'GET', 'POST', 'DELETE' ) as $method ) {
			$none = $ask( array( 'url' => rest_url( 'mizzey/v1/no-such-address' ), 'method' => $method, 'key' => $key ) );
			$off  = $ask( array( 'url' => $url, 'method' => $method, 'key' => $key ) );
			$check( 404 === $off['status'] && $none['body'] === $off['body'], "off: {$method} answers exactly as an address that does not exist (status {$off['status']})" );
		}

		// ---- On, the door -----------------------------------------------------------------------------------------
		update_option( Endpoint::SWITCH, 'yes', true );
		$answer = $ask( t200_message( null, 'tools/list' ) );
		$check( 401 === $answer['status'] && false !== strpos( $answer['headers']['www-authenticate'] ?? '', '/.well-known/oauth-protected-resource/wp-json/mizzey/v1/assistant' ), "on: no key answers 401 with the metadata address (status {$answer['status']})" );
		$answer = $ask( t200_message( str_repeat( 'a', 64 ), 'tools/list' ) );
		$check( 401 === $answer['status'], "a key that was never made answers 401 (status {$answer['status']})" );
		$answer = $ask( array( 'url' => $url, 'raw' => '{"jsonrpc":' ) );
		$check( 401 === $answer['status'] && false === strpos( $answer['body'], 'rest_invalid_json' ), "broken JSON with no key answers the same, and nothing of the JSON (status {$answer['status']})" );
		$answer = $ask( t200_message( $key, 'initialize', array( 'protocolVersion' => '2025-11-25', 'capabilities' => array(), 'clientInfo' => array( 'name' => 't200', 'version' => '1' ) ) ) );
		$check( '2025-11-25' === ( $answer['json']['result']['protocolVersion'] ?? '' ), 'a test key opens it' );
		$index = $ask( array( 'url' => rest_url( 'mizzey/v1' ), 'method' => 'GET' ) );
		$check( 200 === $index['status'] && false === strpos( $index['body'], 'assistant' ), 'the public list of routes does not name it' );

		// ---- The tasks --------------------------------------------------------------------------------------------
		$answer = $ask( t200_message( $key, 'tools/list' ) );
		$listed = array_column( $answer['json']['result']['tools'] ?? array(), 'name' );
		$built  = array_map( static fn ( $task ) => $task->name(), Tasks::all() );
		$check( $built === $listed, 'the key lists exactly the tasks built: ' . implode( ', ', $listed ) );
		$answer = $ask( t200_message( $key, 'tools/call', array( 'name' => 'what_can_you_do', 'arguments' => array( 'language' => 'ar' ) ) ) );
		$text   = (string) ( $answer['json']['result']['content'][0]['text'] ?? '' );
		$check( false === ( $answer['json']['result']['isError'] ?? true ) && false !== strpos( $text, Words::say( 'can', 'ar' ) ) && false !== strpos( $text, Words::say( 'never_stock', 'ar' ) ), '"what can you do" answers in Arabic' );
		$row    = $rows( $user->ID )[0] ?? array();
		$check( 'done' === ( $row['outcome'] ?? '' ) && 'read' === $row['kind'] && 1 === preg_match( '/^A-\d{8}-\d{4,}$/', $row['reference'] ) && false !== strpos( $text, $row['reference'] ), 'the call has its row, done, and the answer ends with its reference' );
		$check( array() !== $row && false === strpos( implode( ' ', $row ), $key ) && false === strpos( implode( ' ', $row ), Words::say( 'can', 'ar' ) ), 'the row holds neither the key nor the answer' );

		// ---- The key opens nothing else ---------------------------------------------------------------------------
		$answer = $ask( array( 'url' => rest_url( 'wp/v2/users/me' ), 'method' => 'GET', 'key' => $key ) );
		$check( 401 === $answer['status'], "the same key on /wp/v2/users/me is not signed in (status {$answer['status']})" );
		$answer = $ask( array( 'url' => rest_url( 'wc/v3/orders' ), 'method' => 'GET', 'key' => $key ) );
		$check( 401 === $answer['status'], "nor on WooCommerce's orders (status {$answer['status']})" );

		// ---- The record cannot be changed -------------------------------------------------------------------------
		$before = $rows( $user->ID );
		$id     = (int) ( $row['id'] ?? 0 );
		$tries  = array();
		foreach ( array( '', '/calls', "/calls/{$id}", '/record', "/{$id}" ) as $path ) {
			foreach ( array( 'PUT', 'PATCH', 'DELETE' ) as $method ) {
				$tries[] = array( 'url' => $url . $path, 'method' => $method, 'key' => $key );
			}
		}
		$statuses = array_unique( array_column( t200_send( $tries ), 'status' ) );
		$check( array() === array_diff( $statuses, array( 404, 405 ) ), 'no address changes or deletes a row (statuses ' . implode( ', ', $statuses ) . ')' );
		// Built again: this process may have made its list of routes while the switch was still off.
		$GLOBALS['wp_rest_server'] = null;
		$routes = preg_grep( '~assistant~i', array_keys( rest_get_server()->get_routes() ) );
		$check( array( '/mizzey/v1/assistant' ) === array_values( $routes ), 'the endpoint is the only route that names it (' . implode( ', ', $routes ) . ')' );
		// A signed-in customer reads WordPress's own lists of abilities, and must not learn of these tasks there.
		list( $customer ) = two_factor_user( $s, 'customer' );
		$until            = time() + HOUR_IN_SECONDS;
		$cookie           = new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $customer->ID, $until, 'logged_in', \WP_Session_Tokens::get_instance( $customer->ID )->create( $until ) ) ) );
		$signed           = array( 'Cookie: ' . $cookie->name . '=' . rawurlencode( $cookie->value ), 'X-WP-Nonce: ' . two_factor_nonce( $customer, array( $cookie ), 'wp_rest' ) );
		foreach ( array( 'categories', 'abilities' ) as $list ) {
			$answer = $ask( array( 'url' => rest_url( 'wp-abilities/v1/' . $list . '?per_page=100' ), 'method' => 'GET', 'headers' => $signed ) );
			$check( 200 === $answer['status'] && is_array( $answer['json'] ) && array() !== $answer['json'], "a customer reads WordPress's list of {$list}, with something in it (status {$answer['status']})" );
			$check( 200 === $answer['status'] && false === strpos( $answer['body'], Tasks::CATEGORY ), "and the assistant is not in the list of {$list}" );
		}
		$check( $before === $rows( $user->ID ), 'and the rows are what they were' );

		// ---- Calls at one moment ----------------------------------------------------------------------------------
		$calls   = array_fill( 0, 8, t200_message( $key, 'tools/call', array( 'name' => 'what_can_you_do', 'arguments' => new \stdClass() ) ) );
		$answers = t200_send( $calls );
		$given   = array();
		foreach ( $answers as $answer ) {
			if ( 1 === preg_match( '/A-\d{8}-\d+/', (string) ( $answer['json']['result']['content'][0]['text'] ?? '' ), $match ) ) {
				$given[] = $match[0];
			}
		}
		$check( 8 === count( $given ) && 8 === count( array_unique( $given ) ), 'eight calls at one moment get eight references (' . count( array_unique( $given ) ) . ')' );

		// ---- Who may ----------------------------------------------------------------------------------------------
		foreach ( array( 'permission' => $manager( true, true ), 'second_step' => $manager( true, false ) ) as $reason => $other ) {
			$its = (string) ( Keys::test( $other )['key'] ?? '' );
			if ( 'permission' === $reason ) {
				// Taken away alone: remove() would end the key too, and the answer would be 401.
				$other->remove_cap( AssistantCapability::CAP );
			}
			$list = $ask( t200_message( $its, 'tools/list' ) );
			$call = $ask( t200_message( $its, 'tools/call', array( 'name' => 'what_can_you_do' ) ) );
			$last = $rows( $other->ID )[0] ?? array();
			$check( 403 === $list['status'] && true === ( $call['json']['result']['isError'] ?? false ), "refused for {$reason}: no list (status {$list['status']}) and no answer" );
			$check( 'refused_permission' === ( $last['outcome'] ?? '' ) && $reason === $last['reason'], "refused for {$reason}: the refusal has its row" );
			$check( 1 === count( $rows( $other->ID ) ), "refused for {$reason}: one row for both refusals" );
		}

		// ---- A changed role ---------------------------------------------------------------------------------------
		$moved = $manager( true, true );
		$its   = (string) ( Keys::test( $moved )['key'] ?? '' );
		$first = $ask( t200_message( $its, 'ping' ) );
		$moved->set_role( 'customer' );
		$moved->set_role( 'shop_manager' );
		$then = $ask( t200_message( $its, 'ping' ) );
		$check( 200 === $first['status'] && 401 === $then['status'] && ! user_can( $moved->ID, AssistantCapability::CAP ), "a changed role ends the key and the permission, and changing it back gives neither again (status {$first['status']}, then {$then['status']})" );

		// ---- WooCommerce's own connection -------------------------------------------------------------------------
		$check( ! \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'mcp_integration' ), "WooCommerce's own connection is off" );
		$answer = $ask( array( 'url' => rest_url( 'woocommerce/mcp' ), 'body' => array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping' ) ) );
		$check( 404 === $answer['status'], "and its address answers 404 (status {$answer['status']})" );

		// ---- The calls of a minute, ten at a time (one by one may take longer than the minute), on an account of its own
		$busy   = $manager( true, true );
		$its    = (string) ( Keys::test( $busy )['key'] ?? '' );
		$limit  = LimitSettings::get( RequestLimits::ASSISTANT );
		$most   = $limit->number;
		$opened = 0;
		$past   = null;
		$other  = array();
		$start  = microtime( true );
		for ( $sent = 0; null === $past && $sent < 3 * $most; $sent += 10 ) {
			foreach ( t200_send( array_fill( 0, 10, t200_message( $its, 'ping' ) ) ) as $answer ) {
				if ( 200 === $answer['status'] ) {
					++$opened;
				} elseif ( 429 === $answer['status'] ) {
					$past = $answer;
				} else {
					$other[] = $answer['status'];
				}
			}
		}
		$took = microtime( true ) - $start;
		$check( $took < $limit->window, sprintf( 'the run took %.1f seconds, less than the window of %d, so its count did not begin again', $took, $limit->window ) );
		$check( null !== $past && $most === $opened && array() === $other, "{$opened} calls were answered and the next was refused; the limit is {$most} a minute" );
		$check( array( RequestLimits::ASSISTANT ) === array_column( $rows( $busy->ID ), 'reason' ), 'all the refusals past the limit have one row' );
		$check( (int) ( $past['headers']['retry-after'] ?? 0 ) > 0, 'and the refusal says when to try again' );

		return $ok;
	}
);
