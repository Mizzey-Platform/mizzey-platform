<?php
/**
 * t190, NFR-05 (spec 070 slice 6, FR-014, SC-003, K-1 to K-5): the daily summary of the store's limits and the burst alert.
 *
 * In the WordPress process, on the site's own database: the counters' single statements (raise, sum, claim); the refusal
 * record read by limit and minute; a lock kept once under its own name; 100 refusals in 10 minutes on one limit send one
 * email and one notification, and nothing more until the hour has passed; the link to the Limits screen reaches only those
 * who can open it, and a notification only those who can see CoreX's; the daily run sends a day once, sends nothing for a
 * day with nothing to report, sends a day with lockouts only, is tried again three times at most when it reached nobody,
 * and says which day it covers when days before it were left out; the event is scheduled once, at eight in the site's time zone,
 * and removed by the deactivation hook's function; `wp mizzey security summary` prints and sends nothing; the Limits screen
 * shows the same figures, and only the owner names the roles that are told. No message holds a network address.
 *
 * The daily run is tested on days in 2036, so no real refusal is counted; every email is held back by `pre_wp_mail`.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

use MizzeySite\Security\Limit;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\LimitsScreen;
use MizzeySite\Security\RefusalBurst;
use MizzeySite\Security\RefusalLog;
use MizzeySite\Security\SecurityAlerts;
use MizzeySite\Security\SecuritySummary;
use MizzeySite\Security\WindowCounter;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_two_factor.php';

run(
	new Scenario( 't190-launch-security-s6', 'NFR-05 FR-014: daily summary of the limits and the burst alert' ),
	function ( Scenario $s ): bool {
		global $wpdb;
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		RefusalLog::install();
		$tag     = 't190_' . wp_rand( 1000, 9999 );
		$address = '198.51.100.77';
		$now     = time();
		$eight   = ( new \DateTimeImmutable( '2036-05-14 08:00', wp_timezone() ) )->getTimestamp();
		$before  = ( new \DateTimeImmutable( '2036-05-13 08:00', wp_timezone() ) )->getTimestamp();
		$roles   = get_option( SecurityAlerts::OPTION, null );
		$limits  = get_option( LimitSettings::OPTION, null );
		$last    = get_option( SecuritySummary::LAST, null );
		$sink    = SecurityAlerts::$sink;
		$was     = get_current_user_id();
		$post    = $_POST;
		$request = $_REQUEST;
		$mails   = array();
		$told    = array();
		$works   = true;
		$hold    = static function ( $sent, $mail ) use ( &$mails, &$works ) {
			$mails[] = $mail;
			return $works;
		};
		add_filter( 'pre_wp_mail', $hold, PHP_INT_MAX, 2 );

		$s->on_finish(
			static function () use ( $tag, $roles, $limits, $last, $sink, $was, $post, $request, $hold, $before, $eight, $wpdb ): void {
				remove_filter( 'pre_wp_mail', $hold, PHP_INT_MAX );
				SecurityAlerts::$sink = $sink;
				wp_set_current_user( $was );
				$_POST    = $post;
				$_REQUEST = $request;
				null === $roles ? delete_option( SecurityAlerts::OPTION ) : update_option( SecurityAlerts::OPTION, $roles, false );
				null === $last ? delete_option( SecuritySummary::LAST ) : update_option( SecuritySummary::LAST, $last, false );
				null === $limits ? delete_option( LimitSettings::OPTION ) : update_option( LimitSettings::OPTION, $limits );
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( $tag ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				foreach ( array( '2036-05-12', '2036-05-13', '2036-05-14', '2036-05-15', '2036-05-16', '2036-05-17', '2036-05-18' ) as $day ) {
					WindowCounter::forget( SecuritySummary::sent( $day ) );
					WindowCounter::forget( SecuritySummary::tries( $day ) );
					wp_clear_scheduled_hook( SecuritySummary::RETRY_EVENT, array( ( new \DateTimeImmutable( $day . ' 08:00', wp_timezone() ) )->getTimestamp() ) );
				}
				$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . RefusalLog::table() . ' WHERE limit_name LIKE %s OR refused_at >= %s', $wpdb->esc_like( $tag ) . '%', '2036-01-01 00:00:00' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}corex_notifications WHERE source_type = 'mizzey_security' AND source_id LIKE %s", $wpdb->esc_like( $tag ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				SecuritySummary::schedule();
			}
		);
		$telling = static function ( array $entry, array $people ) use ( &$told ): bool {
			$told[] = $entry + array( 'people' => $people );
			return true;
		};
		SecurityAlerts::$sink = $telling;
		delete_option( SecurityAlerts::OPTION );
		list( $owner )   = two_factor_user( $s, 'administrator' );
		list( $manager ) = two_factor_user( $s, 'shop_manager' );
		// A minute's row, written straight to the record: RefusalLog::record would sweep by the time it is given.
		$row = static function ( string $limit, string $key, int $at, int $refusals ) use ( $wpdb ): void {
			$wpdb->insert( RefusalLog::table(), array( 'limit_name' => $limit, 'key_hash' => substr( wp_hash( $key ), 0, 38 ), 'refused_at' => gmdate( 'Y-m-d H:i:00', $at ), 'refusals' => $refusals ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};

		// What a person reads in the email, without its markup.
		$words = static fn ( string $mail ): string => trim( (string) preg_replace( '/\s+/u', ' ', html_entity_decode( (string) preg_replace( array( '#<style.*?</style>#s', '/<[^>]+>/' ), ' ', $mail ), ENT_QUOTES, 'UTF-8' ) ) );
		$facts = static fn (): array => array( 'limit' => "{$tag} figures", 'number' => 100, 'minutes' => 10 );

		// ---- The counters' single statements ---------------------------------------------------------------------
		WindowCounter::bump( "{$tag}_a", $now + 600 );
		WindowCounter::bump( "{$tag}_a", $now + 900 );
		WindowCounter::bump( "{$tag}_b", $now + 600 );
		$read = WindowCounter::read( "{$tag}_a", $now, 0 );
		$check( 2 === $read['count'] && $now + 600 === $read['until'], 'a counter is raised by one and keeps the end its first call set (' . wp_json_encode( $read ) . ')' );
		$check( 3 === WindowCounter::sum( array( "{$tag}_a", "{$tag}_b", "{$tag}_none" ) ), 'the counters are summed, a missing one as nothing' );
		$claims = array( WindowCounter::claim( "{$tag}_c", $now, $now + 60 ), WindowCounter::claim( "{$tag}_c", $now, $now + 90 ), WindowCounter::claim( "{$tag}_c", $now + 60, $now + 120 ) );
		$check( array( true, false, true ) === $claims, 'a claim is given once until its time passes, then again (' . wp_json_encode( $claims ) . ')' );

		// ---- The burst alert -------------------------------------------------------------------------------------
		$burst  = "{$tag}_burst";
		$hash   = 'limit_' . md5( $address );
		$refuse = static function ( int $times ) use ( $burst, $hash, $now ): void {
			for ( $i = 0; $i < $times; $i++ ) {
				RefusalLog::record( $burst, $hash, $now );
			}
			RefusalBurst::flush();
		};
		$refuse( 99 );
		$check( array() === $mails && array() === $told, '99 refusals in 10 minutes tell nobody' );
		$refuse( 1 );
		$check( 1 === count( $mails ) && 1 === count( $told ), 'the 100th sends one email and one notification (' . count( $mails ) . ', ' . count( $told ) . ')' );
		$refuse( 150 );
		$check( 1 === count( $mails ) && 1 === count( $told ), '150 more within the hour send nothing' );
		$check( 100 === WindowCounter::sum( array( RefusalBurst::minute( $burst, intdiv( $now, 60 ) ) ) ), 'once staff are told, the refusals are no longer counted for the burst' );
		$check( 250 === ( RefusalLog::counts( $now - 60 )[ $burst ] ?? 0 ), 'the refusal record still holds all 250' );
		WindowCounter::write( RefusalBurst::told( $burst ), 1, $now - 1 );
		$refuse( 1 );
		$check( 2 === count( $mails ), 'when the hour has passed and the limit bursts still, staff are told again' );
		$sent = $mails[0] ?? array();
		$check( false !== strpos( (string) ( $sent['subject'] ?? '' ), SecuritySummary::label( $burst ) ) && false !== strpos( (string) ( $sent['message'] ?? '' ), 'page=' . LimitsScreen::PAGE ), 'the email names the limit and links to the Limits screen' );
		$check( false === strpos( (string) wp_json_encode( array( $mails, $told ) ), $address ), 'SC-003 no message holds the network address' );

		// ---- A real CoreX notification ---------------------------------------------------------------------------
		SecurityAlerts::$sink = null;
		// Only this scenario's two people are looked among: a test site holds staff accounts of runs that were cut off, and an
		// alert goes to the 50 oldest at most.
		$ours = static function ( \WP_User_Query $query ) use ( $owner, $manager ): void {
			$query->set( 'include', array( $owner->ID, $manager->ID ) );
		};
		add_action( 'pre_get_users', $ours );
		$works                = false;
		update_option( SecurityAlerts::OPTION, array( 'administrator', 'shop_manager' ), false );
		$sees                 = user_can( $manager->ID, \Corex\Access\CorexAbility::MANAGE_NOTIFICATIONS );
		( new \WP_User( $manager->ID ) )->add_cap( \Corex\Access\CorexAbility::MANAGE_NOTIFICATIONS );
		$published            = SecurityAlerts::send( 'burst', "{$tag} title", array( "{$tag} body" ), "{$tag}|real", $facts );
		$rows                 = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}corex_notifications WHERE source_type = 'mizzey_security' AND source_id = %s", "{$tag}|real" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$check( $published && 1 === $rows, "with the email failing, the CoreX notification is still stored ({$rows})" );
		$notification = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}corex_notifications WHERE source_type = 'mizzey_security' AND source_id = %s", "{$tag}|real" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$service      = \Corex\Boot::app()->container()->make( \Corex\Notifications\NotificationService::class );
		wp_set_current_user( $owner->ID );
		$owners = $service->findForCurrentActor( $notification );
		wp_set_current_user( $manager->ID );
		$managers = $service->findForCurrentActor( $notification );
		wp_set_current_user( $was );
		$check( is_array( $owners ) && ! empty( $owners['action'] ), 'the owner\'s notification has the action that opens the Limits screen' );
		$check( is_array( $managers ) && empty( $managers['action'] ), 'a shop manager who sees CoreX\'s notifications gets the same one without the action' );
		( new \WP_User( $manager->ID ) )->remove_cap( \Corex\Access\CorexAbility::MANAGE_NOTIFICATIONS );
		$works                = true;
		SecurityAlerts::$sink = $telling;

		// ---- Who gets the link, and who is told ------------------------------------------------------------------
		$mails = array();
		$told  = array();
		$check( SecurityAlerts::send( 'burst', "{$tag} link", array( "{$tag} figures" ), "{$tag}|link", $facts ), 'a message to both roles is sent' );
		$mail_to = static function ( string $email ) use ( &$mails ): string {
			foreach ( $mails as $mail ) {
				if ( in_array( $email, (array) $mail['to'], true ) ) {
					return (string) $mail['message'];
				}
			}
			return '';
		};
		$page = 'page=' . LimitsScreen::PAGE;
		$check( false !== strpos( $mail_to( $owner->user_email ), $page ), 'the owner\'s email links to the Limits screen' );
		$check( false !== strpos( $mail_to( $manager->user_email ), "{$tag} figures" ) && false === strpos( $mail_to( $manager->user_email ), $page ), 'the shop manager\'s email has the same figures and no link' );
		$check( in_array( $owner->ID, $told[0]['people'] ?? array(), true ) && $sees === in_array( $manager->ID, $told[0]['people'] ?? array(), true ), 'the notification goes to those who can see CoreX\'s notifications' );
		$told = array();
		update_option( SecurityAlerts::OPTION, array( 'shop_manager' ), false );
		$works = false;
		$check( ( $sees || array() === $told ) && $sees === SecurityAlerts::send( 'burst', "{$tag} nobody", array( 'x' ), "{$tag}|nobody", $facts ), 'with the email failing and nobody who can see a notification, nobody was told' );
		$works = true;
		delete_option( SecurityAlerts::OPTION );
		remove_action( 'pre_get_users', $ours );

		// ---- A lock, kept once -----------------------------------------------------------------------------------
		$net     = "{$tag}_net";
		$declare = static function ( array $all ) use ( $net ): array {
			$all[ $net ] = new Limit( $net, Limit::STORE, 2, 600, $net );
			return $all;
		};
		add_filter( 'mizzey_limits', $declare );
		$locks = static fn (): int => (int) ( RefusalLog::counts( $now - 60 )[ $net . Limiter::LOCKED ] ?? 0 );
		Limiter::fail( $net, null, $now );
		$check( 0 === $locks(), 'a failure under the number sets no lock and keeps none' );
		Limiter::fail( $net, null, $now );
		$check( 1 === $locks(), 'the failure that sets the lock keeps it' );
		Limiter::fail( $net, null, $now );
		$check( 1 === $locks() && ! isset( RefusalLog::counts( $now - 60 )[ $net ] ), 'more failures keep no second lock, and none is a refusal' );
		$check( 0 === WindowCounter::sum( array( RefusalBurst::minute( $net . Limiter::LOCKED, intdiv( $now, 60 ) ) ) ), 'a lock does not feed the burst alert' );
		Limiter::forget( $net );
		remove_filter( 'mizzey_limits', $declare );

		// ---- The daily run ---------------------------------------------------------------------------------------
		$limit = "{$tag}_day";
		$row( $limit, 'one', $eight - 7200, 15 );
		$row( $limit, 'two', $eight - 6000, 10 );
		$row( 'sign_in_network', 'one', $eight - 7200, 6 );
		$row( 'sign_in_network' . Limiter::LOCKED, 'one', $eight - 7260, 1 );
		$row( 'sign_in_network' . Limiter::LOCKED, 'two', $eight - 7200, 1 );
		$row( $limit, 'one', $eight, 9 );
		$row( $limit, 'one', $before - 60, 4 );
		$minutes = RefusalLog::minutes( $before, $eight );
		$check( 25 === array_sum( $minutes[ $limit ] ?? array() ) && 6 === array_sum( $minutes['sign_in_network'] ?? array() ), 'a day holds the refusals from eight to eight, its last minute not included (' . wp_json_encode( $minutes ) . ')' );
		update_option( SecuritySummary::LAST, $before, false ); // The day before was sent: nothing is missing.
		$tries = static fn () => wp_next_scheduled( SecuritySummary::RETRY_EVENT, array( $eight ) );
		$mails = array();
		$told  = array();
		$works = false;
		SecurityAlerts::$sink = static fn (): bool => false;
		$check( false === SecuritySummary::run( $eight + 30 ) && 1 === count( $mails ), 'a summary that reaches nobody is not called sent' );
		$check( $eight + 30 + SecuritySummary::RETRY === $tries(), 'one more try is planned half an hour later' );
		SecuritySummary::run( $eight + 40 );
		$check( 1 === WindowCounter::read( SecuritySummary::tries( '2036-05-14' ), $eight, 0 )['count'], 'a second failed run plans no second try' );
		$planned = 1;
		for ( $i = 1; $i <= 4; $i++ ) { // As WordPress does it: the event is taken off, then its function runs.
			wp_clear_scheduled_hook( SecuritySummary::RETRY_EVENT, array( $eight ) );
			SecuritySummary::retry( $eight, $eight + 30 + $i * SecuritySummary::RETRY );
			$planned += false === $tries() ? 0 : 1;
		}
		$check( SecuritySummary::RETRIES === $planned && false === $tries(), "three tries are planned for a day, and no more ({$planned})" );
		SecurityAlerts::$sink = $telling;
		$told  = array();
		$works = true;
		$mails = array();
		$check( true === SecuritySummary::run( $eight + 60 ), 'and a run made again sends it' );
		$check( false === SecuritySummary::run( $eight + 61 ) && false === SecuritySummary::run( $eight + 7200 ), 'the same day is not sent twice' );
		$body = (string) ( $mails[0]['message'] ?? '' );
		$check( 1 === count( $mails ) && 1 === count( $told ), 'one email and one notification for the day' );
		$check( false !== strpos( $words( $body ), SecuritySummary::label( $limit ) . ' 25 25 ' ), 'the limit is listed with its sum and its busiest hour' );
		$check( false !== strpos( $words( $body ), 'Sign-in lockouts 2 by network address, 0 by account' ), 'lockouts by address and by account are counts, CoreX\'s own reader answering' );
		$check( false === strpos( $body, Limiter::LOCKED ) && false === strpos( $body, 'not in any summary' ), 'a lock is not listed as a refusal, and an ordinary day says nothing of missing days' );
		$count = count( $mails );
		$check( false === SecuritySummary::run( $before + 60 - DAY_IN_SECONDS ) && $count === count( $mails ), 'a day with nothing to report sends nothing' );
		// Two days on, with lockouts only: the day between was never run.
		$later = ( new \DateTimeImmutable( '2036-05-16 08:00', wp_timezone() ) )->getTimestamp();
		$row( 'sign_in_network' . Limiter::LOCKED, 'three', $later - 7200, 1 );
		$mails = array();
		$check( true === SecuritySummary::run( $later + 60 ), 'a day with lockouts only is not an empty day' );
		$body = (string) ( $mails[0]['message'] ?? '' );
		$check( false !== strpos( $words( $body ), 'Sign-in lockouts 1 by network address' ) && false !== strpos( $body, 'not in any summary' ), 'a run more than a day late says which period it covers' );

		// ---- The schedule ----------------------------------------------------------------------------------------
		$events = static function (): array {
			$found = array();
			foreach ( (array) _get_cron_array() as $time => $hooks ) {
				foreach ( $hooks[ SecuritySummary::EVENT ] ?? array() as $event ) {
					$found[] = array( $time, $event['schedule'] );
				}
			}
			return $found;
		};
		wp_schedule_single_event( $later + 600, SecuritySummary::RETRY_EVENT, array( $later ) );
		SecuritySummary::unschedule();
		$check( array() === $events() && false === wp_next_scheduled( SecuritySummary::RETRY_EVENT, array( $later ) ), 'the deactivation function removes the event and a try still waiting' );
		SecuritySummary::schedule();
		SecuritySummary::schedule();
		$due = $events();
		$check( 1 === count( $due ) && 'daily' === $due[0][1] && '08:00' === wp_date( 'H:i', $due[0][0] ) && $due[0][0] > time(), 'scheduled twice it is one daily event, at 08:00 in the site\'s time zone (' . wp_json_encode( $due ) . ')' );
		SecuritySummary::unschedule();
		wp_schedule_event( $due[0][0] + 1800, 'daily', SecuritySummary::EVENT );
		SecuritySummary::schedule();
		$check( $events() === $due, 'an event at another hour is moved back to 08:00' );
		$check( false !== has_action( SecuritySummary::EVENT, array( SecuritySummary::class, 'run' ) ), 'the event runs the summary' );
		$check( false !== has_action( 'deactivate_' . plugin_basename( dirname( __DIR__, 2 ) . '/mizzey-site.php' ), array( SecuritySummary::class, 'unschedule' ) ), 'the plugin\'s deactivation removes it' );

		// ---- The command and the screen --------------------------------------------------------------------------
		$count = count( $mails );
		if ( class_exists( '\WP_CLI' ) ) {
			$printed = (string) \WP_CLI::runcommand( 'mizzey security summary', array( 'return' => true, 'launch' => false, 'exit_error' => false ) );
			$check( false !== strpos( $printed, "- {$burst}: 251 (more than 20 within an hour: up to 251)" ) && $count === count( $mails ), 'wp mizzey security summary prints the last 24 hours and sends nothing' );
		}
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( $owner->ID );
		ob_start();
		LimitsScreen::render();
		$html = (string) ob_get_clean();
		$check( false !== strpos( $html, "<td>{$burst}</td><td>251</td>" ), 'the Limits screen shows the last 24 hours by limit' );
		$check( false !== strpos( $html, 'name="alert_roles[]" value="shop_manager"' ) && false === strpos( $html, 'name="alert_roles[]" value="customer"' ), 'the screen offers the roles that run the store, not a shopper\'s' );

		$saving = static function ( array $more, ?string $nonce = null ): string {
			$_POST    = array_merge( array( 'action' => LimitsScreen::ACTION, '_wpnonce' => $nonce ?? wp_create_nonce( LimitsScreen::ACTION ), 'limits' => array() ), $more );
			$_REQUEST = $_POST;
			$die      = static fn () => static function ( $message, $title = '', $args = array() ): void {
				throw new \RuntimeException( ( is_array( $args ) ? (int) ( $args['response'] ?? 0 ) : 0 ) . ' refused' );
			};
			$go       = static function ( $location ): void {
				throw new \RuntimeException( 'redirect ' . $location );
			};
			add_filter( 'wp_die_handler', $die );
			add_filter( 'wp_redirect', $go, PHP_INT_MAX );
			ob_start();
			try {
				LimitsScreen::save();
				return 'not ended';
			} catch ( \RuntimeException $e ) {
				return $e->getMessage();
			} finally {
				ob_end_clean();
				remove_filter( 'wp_redirect', $go, PHP_INT_MAX );
				remove_filter( 'wp_die_handler', $die );
			}
		};
		delete_option( SecurityAlerts::OPTION );
		$chosen = array( 'alert_roles_shown' => '1', 'alert_roles' => array( 'shop_manager', 'customer' ) );
		wp_set_current_user( $manager->ID );
		$went = $saving( $chosen );
		$check( 0 === strpos( $went, '403' ) && SecurityAlerts::DEFAULT === SecurityAlerts::roles(), "a shop manager cannot name who is told ({$went})" );
		wp_set_current_user( $owner->ID );
		$went = $saving( $chosen, 'not-a-nonce' );
		$check( 0 === strpos( $went, '403' ) && SecurityAlerts::DEFAULT === SecurityAlerts::roles(), "a bad nonce changes nothing ({$went})" );
		$went   = $saving( $chosen );
		$people = array_map( static fn ( object $user ): int => (int) $user->ID, SecurityAlerts::people() );
		$check( false !== strpos( $went, 'saved=1' ) && array( 'shop_manager' ) === SecurityAlerts::roles(), "the owner names the shop manager, and a shopper's role is dropped ({$went})" );
		$check( in_array( $manager->ID, $people, true ) && ! in_array( $owner->ID, $people, true ), 'the people told are those holding the named role' );
		$saving( array() );
		$check( array( 'shop_manager' ) === SecurityAlerts::roles(), 'a save without the role boxes on the form leaves the roles alone' );
		$saving( array( 'alert_roles_shown' => '1' ) );
		$check( SecurityAlerts::DEFAULT === SecurityAlerts::roles(), 'with none ticked, administrators are told again' );

		return $ok;
	}
);
