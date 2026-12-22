<?php
/**
 * The sign-up's whole cycle, used by t119 (spec 066, slice 5; HOME-09, AC-3): signing up in English and in Arabic, the
 * queue run through Action Scheduler, the message captured as it would leave, the record, the staff column, leaving in
 * one click and coming back; a refused send, its retries and its end; the email switched off and on; the personal data
 * tools. Every address starts with the run's tag and the caller's finisher removes it.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Security\SignupCheck;
use MizzeySite\Signups\SignupPrivacy;
use MizzeySite\Signups\SignupRoutes;
use MizzeySite\Signups\SignupScreen;
use MizzeySite\Signups\SignupService;
use MizzeySite\Signups\SignupStore;
use MizzeySite\Signups\Welcome;

/** A record's pending welcome actions: id => due time. @return array<int,int> */
function t119_pending( int $id ): array {
	$out = array();
	foreach ( as_get_scheduled_actions( array( 'hook' => Welcome::HOOK, 'args' => array( $id ), 'group' => Welcome::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 10 ) ) as $key => $action ) {
		$date        = $action->get_schedule()->get_date();
		$out[ $key ] = $date ? $date->getTimestamp() : time();
	}
	return $out;
}

/**
 * Keeps the site's own queue runner (WP-Cron, started by any request) from taking an action between its queueing and
 * t119_run: a claim of our own is held, and Action Scheduler runs one batch at a time. A batch already running is
 * waited for, up to 30 seconds. The answer releases the claim.
 */
function t119_hold_queue(): callable {
	$store = \ActionScheduler::store();
	for ( $i = 0; $i < 60 && $store->get_claim_count() > 0; $i++ ) {
		usleep( 500000 );
	}
	$hook = 'mizzey_t119_hold';
	as_enqueue_async_action( $hook );
	$claim = $store->stake_claim( 1, null, array( $hook ) );
	return static function () use ( $store, $claim, $hook ): void {
		$store->release_claim( $claim );
		as_unschedule_all_actions( $hook );
	};
}

/** Runs a record's pending action as the queue does; the action's status afterwards. */
function t119_run( int $id ): string {
	$key = (int) array_key_first( t119_pending( $id ) );
	if ( ! $key ) {
		return 'none';
	}
	\ActionScheduler::runner()->process_action( $key, 'tests' );
	return (string) \ActionScheduler::store()->get_status( $key );
}

/** The staff list's cells for one address, with the queries it made. @return array{cells:list<string>,queries:int,html:string} */
function t119_list( string $words ): array {
	global $wpdb;
	$was = get_current_user_id();
	wp_set_current_user( (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 ) );
	$get  = $_GET;
	$_GET = array( 'page' => SignupScreen::SLUG, 's' => $words );
	$n    = $wpdb->num_queries;
	ob_start();
	SignupScreen::render();
	$html = (string) ob_get_clean();
	$n    = $wpdb->num_queries - $n;
	$_GET = $get;
	wp_set_current_user( $was );
	preg_match_all( '/<td>(.*?)<\/td>/', $html, $cells );
	return array( 'cells' => array_map( static fn ( $c ) => html_entity_decode( $c ), $cells[1] ), 'queries' => $n, 'html' => $html );
}

function t119_cycle( callable $check, string $tag, string $address ): void {
	$mail   = static fn ( string $name ): string => "{$tag}-{$name}@example.com";
	$submit = static function ( string $email, string $lang = 'en', bool $consent = false ) use ( $address ): array {
		SignupService::forget( $address, $email );
		return SignupService::submit( array( 'email' => $email, 'lang' => $lang, 'consent' => $consent, 'trap' => '', 'token' => SignupCheck::issue( SignupService::ROUTE, time() - 10 ) ), $address );
	};
	$sent   = array();
	$refuse = false;
	$trap   = static function ( $pre, $atts ) use ( &$sent, &$refuse ) {
		if ( $refuse ) {
			return false;
		}
		$sent[] = $atts;
		return true;
	};
	// First of all, so nothing leaves and nothing else answers for it.
	add_filter( 'pre_wp_mail', $trap, 1, 2 );
	$logged = array();
	$listen = static function ( $message, $level = '', $context = array(), $handler = null ) use ( &$logged ) {
		// Once per line, whatever number of handlers the store has.
		$logged[ $level . ' ' . $message ] = array( (string) $level, (string) $message );
		return $message;
	};
	add_filter( 'woocommerce_logger_log_message', $listen, 10, 4 );
	$row    = static fn ( string $name ): array => (array) SignupStore::find( $mail( $name ) );
	$column = static fn ( string $name ): string => (string) ( t119_list( $mail( $name ) )['cells'][5] ?? '' );
	$status = static fn ( string $name ): string => (string) ( t119_list( $mail( $name ) )['cells'][4] ?? '' );
	$date   = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
	$at     = static fn ( ?string $utc ): string => (string) wp_date( $date, (int) strtotime( $utc . ' UTC' ) );

	try {
		// ---- Signed up, welcomed, left, back ---------------------------------------------------------------------
		foreach ( array( 'en' => 'You are on the Mizzey list', 'ar' => null ) as $lang => $subject ) {
			$name = "cycle{$lang}";
			$sent = array();
			$submit( $mail( $name ), $lang, true );
			$before = $column( $name );
			$ran    = t119_run( (int) $row( $name )['id'] );
			$rec    = $row( $name );
			$m      = $sent[0] ?? array( 'subject' => '', 'message' => '', 'headers' => '', 'to' => '' );
			$html   = (string) $m['message'];
			$text   = wp_strip_all_tags( $html );
			$leave  = SignupService::leaveUrl( $rec );
			$heads  = implode( "\n", (array) $m['headers'] );
			$check( 'Waiting' === $before && 'complete' === $ran && 1 === count( $sent ) && in_array( $mail( $name ), (array) $m['to'], true ), "cycle {$lang}: the sign-up waits ({$before}), the queue sends one welcome to it ({$ran})" );
			$check( null !== $subject ? $subject === $m['subject'] && ! preg_match( '/\p{Arabic}/u', $text ) : 1 === preg_match( '/\p{Arabic}/u', (string) $m['subject'] ) && 1 === preg_match( '/\p{Arabic}/u', $text ), "cycle {$lang}: the subject and the words are in the sign-up's language: {$m['subject']}" );
			$check( str_contains( $html, 'ar' === $lang ? 'dir="rtl"' : 'dir="ltr"' ), "cycle {$lang}: the message reads in its language's direction" );
			$check( str_contains( $html, esc_url( $leave ) ) && str_contains( $leave, (string) $rec['token'] ) && str_contains( $heads, 'List-Unsubscribe: <' . $leave . '>' ) && str_contains( $heads, 'List-Unsubscribe-Post: List-Unsubscribe=One-Click' ), "cycle {$lang}: the leave link and the List-Unsubscribe headers are in it" );
			$check( null !== $rec['welcomed_at'] && null === $rec['welcome_due'] && 1 === (int) $rec['consent'] && array() === t119_pending( (int) $rec['id'] ) && 'Sent ' . $at( $rec['welcomed_at'] ) === $column( $name ), "cycle {$lang}: the record is marked welcomed, with its consent, and the staff column says " . $column( $name ) );

			$click = wp_remote_post( $leave, array( 'timeout' => 60, 'body' => 'List-Unsubscribe=One-Click', 'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ) ) );
			$check( 200 === wp_remote_retrieve_response_code( $click ) && 'Left' === $status( $name ) && 0 === (int) $row( $name )['consent'], "cycle {$lang}: one click leaves, and the list says Left" );
			$submit( $mail( $name ), $lang, true );
			$waiting = $column( $name );
			t119_run( (int) $rec['id'] );
			$check( 'Waiting' === $waiting && 2 === count( $sent ) && null !== $row( $name )['welcomed_at'] && 'Subscribed' === $status( $name ) && str_starts_with( $column( $name ), 'Sent ' ), "cycle {$lang}: a second sign-up after leaving is welcomed again" );
		}

		// ---- Refused, then tried again by itself -------------------------------------------------------------------
		$sent   = array();
		$refuse = true;
		$submit( $mail( 'again' ) );
		$id  = (int) $row( 'again' )['id'];
		$ran = t119_run( $id );
		$due = t119_pending( $id );
		$rec = $row( 'again' );
		$check( 'failed' === $ran && 1 === count( $due ) && abs( (int) reset( $due ) - time() - 600 ) < 30 && 'Will be tried again at ' . $at( $rec['welcome_due'] ) === $column( 'again' ) && abs( (int) strtotime( $rec['welcome_due'] . ' UTC' ) - (int) reset( $due ) ) < 2, 'a refused send fails its action and is queued again in 10 minutes, once; staff read: ' . $column( 'again' ) );
		$known = $submit( $mail( 'again' ) );
		$check( 'ok' === $known['state'] && 1 === count( t119_pending( $id ) ), 'a repeat sign-up while the retry waits gets the usual answer and adds no second action' );
		$refuse = false;
		$ran    = t119_run( $id );
		do_action( Welcome::HOOK, $id );
		$check( 'complete' === $ran && 1 === count( $sent ) && str_starts_with( $column( 'again' ), 'Sent ' ) && array() === t119_pending( $id ), 'the retry sends it, once, and staff read: ' . $column( 'again' ) );

		$refuse = true;
		$logged = array();
		$submit( $mail( 'never' ) );
		$id    = (int) $row( 'never' )['id'];
		$waits = array();
		for ( $i = 0; $i < 5; $i++ ) {
			t119_run( $id );
			$due     = t119_pending( $id );
			$waits[] = array() === $due ? 0 : (int) round( ( (int) reset( $due ) - time() ) / 60 );
		}
		$errors = array_values( array_filter( $logged, static fn ( $l ) => str_contains( $l[1], 'sign-up ' . $id ) && 'error' === $l[0] && str_contains( $l[1], 'not tried again' ) ) );
		$check( array( 10, 60, 360, 1440, 0 ) === $waits && 'Not sent' === $column( 'never' ), 'the tries wait 10 minutes, 1 hour, 6 hours and 24 hours, then stop: ' . implode( ', ', $waits ) . ', ' . $column( 'never' ) );
		$check( 1 === count( $errors ) && ! preg_grep( '/@|sg-|' . preg_quote( $tag, '/' ) . '/', array_column( $logged, 1 ) ), 'the last failure is one error line, without the address: ' . ( $errors[0][1] ?? 'none' ) );
		$submit( $mail( 'never' ) );
		$check( 1 === count( t119_pending( $id ) ) && 'Waiting' === $column( 'never' ), 'a sign-up after the last try starts the tries again' );

		$submit( $mail( 'leaves' ) );
		$id = (int) $row( 'leaves' )['id'];
		t119_run( $id );
		SignupService::leave( (string) $row( 'leaves' )['token'] );
		$check( array() === t119_pending( $id ) && 'No longer sent (left)' === $column( 'leaves' ), 'leaving takes the retry off the queue; staff read: ' . $column( 'leaves' ) );

		// A send is running (its lock is held by another connection): a repeat sign-up neither waits nor queues a second.
		$submit( $mail( 'held' ) );
		$id = (int) $row( 'held' )['id'];
		Welcome::drop( $id );
		global $wpdb;
		$other = mysqli_connect( strtok( DB_HOST, ':' ), DB_USER, DB_PASSWORD, DB_NAME, (int) ( strtok( '' ) ?: 3306 ) );
		$name  = substr( 'mz_' . $wpdb->prefix . 'signup_welcome_' . $id, 0, 64 );
		mysqli_query( $other, "SELECT GET_LOCK('{$name}', 0)" );
		$from = microtime( true );
		$submit( $mail( 'held' ) );
		$took = microtime( true ) - $from;
		$kept = SignupPrivacy::KEY && $took < 5 && array() === t119_pending( $id );
		mysqli_close( $other );
		$check( $kept, 'while its welcome is being sent a repeat sign-up neither waits for it nor queues another (' . round( $took, 2 ) . ' s)' );

		// ---- Switched off, then on --------------------------------------------------------------------------------
		$refuse = false;
		$option = 'woocommerce_' . Welcome::ID . '_settings';
		$was    = get_option( $option, null );
		$on     = static function ( string $enabled ) use ( $option ): void {
			update_option( $option, array( 'enabled' => $enabled ) + (array) get_option( $option, array() ) );
			WC()->mailer()->init(); // The emails read their settings when they are made: the next request's.
		};
		try {
			$sent = array();
			update_option( $option, array( 'enabled' => 'yes' ) + (array) $was );
			$on( 'no' );
			$submit( $mail( 'off' ) );
			$submit( $mail( 'old' ) );
			$offs = array( t119_run( (int) $row( 'off' )['id'] ), t119_run( (int) $row( 'old' )['id'] ) );
			SignupStore::update( (int) $row( 'old' )['id'], array( 'welcome_owed_at' => gmdate( 'Y-m-d H:i:s', time() - 8 * DAY_IN_SECONDS ) ) );
			$check( array( 'complete', 'complete' ) === $offs && array() === $sent && 'Switched off' === $column( 'off' ) && array() === t119_pending( (int) $row( 'off' )['id'] ), 'switched off: nothing is sent or retried, and staff read: ' . $column( 'off' ) );
			as_unschedule_all_actions( Welcome::OWED, array(), Welcome::GROUP );
			$on( 'no' );
			$still = as_has_scheduled_action( Welcome::OWED, array(), Welcome::GROUP );
			$on( 'yes' );
			$check( ! $still && as_has_scheduled_action( Welcome::OWED, array(), Welcome::GROUP ), 'switching the email on, and only that, starts queueing what is owed' );
			as_unschedule_all_actions( Welcome::OWED, array(), Welcome::GROUP );
			$mine = static fn ( string $sql ): string => str_contains( $sql, 'COALESCE(welcome_owed_at' ) ? str_replace( 'ORDER BY id', "AND email LIKE '{$tag}-%' ORDER BY id", $sql ) : $sql;
			add_filter( 'query', $mine );
			Welcome::queueOwed();
			remove_filter( 'query', $mine );
			$check( 1 === count( t119_pending( (int) $row( 'off' )['id'] ) ) && array() === t119_pending( (int) $row( 'old' )['id'] ) && 'Not sent' === $column( 'old' ), 'the welcomes owed from the last 7 days are queued, an older one is not' );
			t119_run( (int) $row( 'off' )['id'] );
			$check( 1 === count( $sent ) && str_starts_with( $column( 'off' ), 'Sent ' ), 'and then sent: ' . $column( 'off' ) );
		} finally {
			null === $was ? delete_option( $option ) : update_option( $option, $was );
			as_unschedule_all_actions( Welcome::OWED, array(), Welcome::GROUP );
			WC()->mailer()->init();
		}

		// ---- The staff list ---------------------------------------------------------------------------------------
		$many = t119_list( "{$tag}-" );
		$one  = t119_list( $mail( 'off' ) );
		$check( $many['queries'] === $one['queries'] && count( $many['cells'] ) > 30, 'the list reads every row at once: ' . $one['queries'] . ' queries for one row, ' . $many['queries'] . ' for ' . ( count( $many['cells'] ) / 6 ) );

		// ---- CoreX's Data screen -----------------------------------------------------------------------------------
		$as   = get_current_user_id();
		$made = array();
		try {
			$data  = \Corex\Boot::app()->container()->make( \Corex\Config\Data\DataSourceService::class );
			$query = \Corex\Boot::app()->container()->make( \Corex\Config\Data\DataQueryService::class );
			$admin = (int) ( get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] ?? 0 );
			wp_set_current_user( $admin );
			$shown  = $data->describe( $admin, 'mizzey-signups' );
			$can    = array_keys( array_filter( $shown['actions'], static fn ( $a ) => $a['allowed'] ) );
			$fields = array_column( $shown['fields'], 'key' );
			$page   = $query->query( $admin, 'mizzey-signups', \Corex\Config\Data\DataQuery::from( array( 'search' => $mail( 'cycleen' ), 'filters' => array( 'language' => 'en' ) ) ) );
			$detail = (array) $query->detail( $admin, 'mizzey-signups', (int) $row( 'cycleen' )['id'] );
			sort( $can );
			$check( array( 'detail', 'query', 'read' ) === $can && array( 'read' ) === array_values( array_intersect( array( 'read', 'export_csv', 'export_xlsx', 'delete', 'update', 'create', 'import_commit' ), $can ) ), 'CoreX lists the sign-ups to read only: ' . implode( ', ', $can ) . '; no export, import, change or deletion' );
			$check( ! in_array( 'token', $fields, true ) && ! str_contains( (string) wp_json_encode( array( $page, $detail ) ), (string) $row( 'cycleen' )['token'] ) && 1 === $page['total'] && $mail( 'cycleen' ) === $page['rows'][0]['email'] && $mail( 'cycleen' ) === $detail['email'], 'the list searches, filters and opens a record, and the leave token is in none of it' );
			$class = array_column( array_map( static fn ( $f ) => array( $f->key, $f->personalDataClass ), ( new \MizzeySite\Signups\SignupSource() )->fields() ), 1, 0 );
			$check( 'contact' === $class['email'] && ! in_array( 'undeclared', $class, true ), 'every column is classed, the address as contact data' );
			$stopped = array();
			foreach ( array( 'export_csv', 'export_xlsx', 'delete' ) as $operation ) {
				try {
					$data->authorize( $admin, 'mizzey-signups', $operation );
				} catch ( \DomainException ) {
					$stopped[] = $operation;
				}
			}
			try {
				\Corex\Boot::app()->container()->make( \Corex\Config\DataModels\DataExportService::class )->previewSeveral( $admin, array( 'mizzey-signups' ) );
			} catch ( \DomainException ) {
				$stopped[] = 'several';
			}
			$check( 4 === count( $stopped ), 'asked for directly, an export or a deletion is refused, also in an export of several' );
			// In a real request, signed in as an administrator made for it.
			$boss   = (int) wp_insert_user( array( 'user_login' => "{$tag}-data-admin", 'user_email' => "{$tag}-data-admin@staff.example", 'user_pass' => wp_generate_password( 24 ), 'role' => 'administrator' ) );
			$made[] = $boss;
			$until  = time() + HOUR_IN_SECONDS;
			$token  = \WP_Session_Tokens::get_instance( $boss )->create( $until );
			$cookie = sprintf( '%s=%s; %s=%s', LOGGED_IN_COOKIE, rawurlencode( wp_generate_auth_cookie( $boss, $until, 'logged_in', $token ) ), AUTH_COOKIE, rawurlencode( wp_generate_auth_cookie( $boss, $until, 'auth', $token ) ) );
			$old    = wp_remote_get( admin_url( 'admin-post.php?action=corex_data_export&source=mizzey-signups' ), array( 'timeout' => 60, 'redirection' => 0, 'headers' => array( 'Cookie' => $cookie ) ) ); // storefront-guard: exempt, an admin address
			$check( 403 === wp_remote_retrieve_response_code( $old ) && str_contains( (string) wp_remote_retrieve_body( $old ), 'The sign-up list is not exported.' ), 'the older export address of CoreX is refused for the sign-ups, also to an administrator' );
			$reads = array();
			foreach ( array( 'shop_manager', 'mizzey_marketing', 'editor' ) as $role ) {
				$user   = (int) wp_insert_user( array( 'user_login' => "{$tag}-data-{$role}", 'user_email' => "{$tag}-data-{$role}@staff.example", 'user_pass' => wp_generate_password( 24 ), 'role' => $role ) );
				$made[] = $user;
				wp_set_current_user( $user );
				$reads[ $role ] = $data->describe( $user, 'mizzey-signups' )['access'];
			}
			$check( array( 'shop_manager' => 'denied', 'mizzey_marketing' => 'denied', 'editor' => 'denied' ) === $reads, 'CoreX shows it to administrators only: ' . wp_json_encode( $reads ) );
		} finally {
			wp_set_current_user( $as );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			foreach ( $made as $user ) {
				$user > 1 && wp_delete_user( $user );
			}
		}

		// ---- The personal data tools ------------------------------------------------------------------------------
		$exporters = (array) apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = (array) apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$submit( $mail( 'data' ), 'ar', true );
		$rec    = $row( 'data' );
		$export = call_user_func( $exporters[ SignupPrivacy::KEY ]['callback'], strtoupper( $mail( 'data' ) ), 1 );
		$values = array_column( $export['data'][0]['data'] ?? array(), 'value', 'name' );
		$check( true === $export['done'] && $mail( 'data' ) === ( $values['Email address'] ?? '' ) && 'AR' === ( $values['Language'] ?? '' ) && 'Subscribed' === ( $values['Status'] ?? '' ) && 'Yes' === ( $values['News and offers'] ?? '' ) && SignupService::CONSENT_VERSION === ( $values['Version of the words agreed to'] ?? '' ) && $at( $rec['consent_at'] ) === ( $values['Agreed'] ?? '' ) && ! in_array( $rec['token'], $values, true ), 'the personal data export gives the record, its consent with version and date, and its status, never the token: ' . wp_json_encode( $values ) );
		$check( array( 'data' => array(), 'done' => true ) === call_user_func( $exporters[ SignupPrivacy::KEY ]['callback'], $mail( 'nobody' ), 1 ), 'an address that never signed up exports nothing' );

		$refuse = true;
		t119_run( (int) $rec['id'] );
		$counter = static fn (): int => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", 'mizzey_counter_mizzey_signup_' . substr( wp_hash( 'email|' . $mail( 'data' ) ), 0, 32 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$had     = array( count( t119_pending( (int) $rec['id'] ) ), $counter() );
		$erased  = call_user_func( $erasers[ SignupPrivacy::KEY ]['callback'], strtoupper( $mail( 'data' ) ), 1 );
		$check( array( 1, 1 ) === $had && true === $erased['items_removed'] && false === $erased['items_retained'] && true === $erased['done'] && null === SignupStore::find( $mail( 'data' ) ) && array() === t119_pending( (int) $rec['id'] ) && 0 === $counter(), 'the erasure removes the row, its queued retry and the counter kept for the address' );
		$refuse = false;
		$sent   = array();
		do_action( Welcome::HOOK, (int) $rec['id'] );
		$gone    = wp_remote_get( SignupService::leaveUrl( $rec ), array( 'timeout' => 60, 'redirection' => 0 ) ); // storefront-guard: exempt, a 404 page of its own
		$unknown = wp_remote_post( SignupService::leaveUrl( $rec ), array( 'timeout' => 60, 'redirection' => 0, 'body' => 'List-Unsubscribe=One-Click' ) );
		$check( array() === $sent && 404 === wp_remote_retrieve_response_code( $gone ) && str_contains( (string) wp_remote_retrieve_body( $gone ), 'data-mizzey-leave="unknown"' ) && 404 === wp_remote_retrieve_response_code( $unknown ), 'after it nothing is sent, and the leave link answers as an unknown one' );
		$again = call_user_func( $erasers[ SignupPrivacy::KEY ]['callback'], $mail( 'data' ), 1 );
		$check( false === $again['items_removed'] && true === $again['done'], 'erasing an address that is not there removes nothing' );
	} finally {
		remove_filter( 'pre_wp_mail', $trap, 1 );
		remove_filter( 'woocommerce_logger_log_message', $listen, 10 );
		foreach ( array( 'cycleen', 'cyclear', 'again', 'never', 'leaves', 'held', 'off', 'old', 'data' ) as $name ) {
			SignupService::forget( $address, $mail( $name ) );
		}
	}
}
