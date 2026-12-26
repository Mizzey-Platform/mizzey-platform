<?php
/**
 * t207, the store's look in the administration (specs/094-admin-look-and-orders, ADM-159): over HTTP as signed-in
 * staff, which screens carry the "Mizzey" scheme's sheet, who is moved to it once, and who is left alone. Every user
 * and order it makes is removed when it finishes.
 *
 * With MIZZEY_ADMIN_SWEEP set to "wordpress" (WordPress's own screens) or "all" (every page of the menu) it also runs
 * mizzey-site/tests/browser/admin-look-sweep.cjs over the rendered pages, which takes many minutes.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';

const T207_MOVED = 'mizzey_admin_look_moved';

/**
 * A signed-in administrator, enrolled in two-factor sign-in where it is enforced.
 *
 * @param string|null $scheme The colour scheme chosen before the first request, or null for WordPress's default.
 * @return array{id:int,cookies:array<int,\WP_Http_Cookie>}
 */
function t207_staff( Scenario $s, ?string $scheme ): array {
	$id = wp_insert_user( array( 'user_login' => 't207_staff_' . wp_rand(), 'user_pass' => wp_generate_password( 32 ), 'role' => 'administrator', 'user_email' => 't207-' . wp_rand() . '@example.invalid' ) );
	$s->track_user( $id );
	if ( null !== $scheme ) {
		update_user_meta( $id, 'admin_color', $scheme );
	}
	// The dashboard's welcome panel shows only to an account that carries this, as WordPress's own first administrator does.
	update_user_meta( $id, 'show_welcome_panel', 1 );
	if ( class_exists( '\WP2FA\Methods\TOTP' ) ) {
		require_once __DIR__ . '/_two_factor.php';
		two_factor_enrol( get_userdata( $id ) );
	}
	// The sweep over every page takes longer than an hour's sitting would allow for safely.
	$expiry  = time() + 6 * HOUR_IN_SECONDS;
	$token   = \WP_Session_Tokens::get_instance( $id )->create( $expiry );
	$cookies = array();
	foreach ( array( AUTH_COOKIE => 'auth', SECURE_AUTH_COOKIE => 'secure_auth', LOGGED_IN_COOKIE => 'logged_in' ) as $name => $kind ) {
		$cookies[] = new \WP_Http_Cookie( array( 'name' => $name, 'value' => wp_generate_auth_cookie( $id, $expiry, $kind, $token ) ) );
	}
	return array( 'id' => $id, 'cookies' => $cookies );
}

/** @return array{status:int,body:string} */
function t207_get( string $address, array $cookies ): array {
	$r = wp_remote_get( $address, array( 'cookies' => $cookies, 'timeout' => 120, 'redirection' => 0 ) ); // storefront-guard: exempt, an admin screen and not a storefront page.
	return is_wp_error( $r ) ? array( 'status' => 0, 'body' => $r->get_error_message() ) : array( 'status' => (int) wp_remote_retrieve_response_code( $r ), 'body' => (string) wp_remote_retrieve_body( $r ) );
}

/** How many times the page links the scheme's sheet. */
function t207_sheets( string $body ): int {
	return (int) preg_match_all( '#<link\b[^>]*\bhref=["\'][^"\']*/assets/admin-look\.css#', $body );
}

/** Whether the page's body wears the scheme. */
function t207_wears( string $body, string $scheme ): bool {
	return 1 === preg_match( '/<body\b[^>]*\badmin-color-' . preg_quote( $scheme, '/' ) . '\b/', $body );
}

/** What an account has stored, past this process's own cache: the request that wrote it was another one. */
function t207_meta( int $id, string $key ): string {
	wp_cache_delete( $id, 'user_meta' );
	return (string) get_user_meta( $id, $key, true );
}

/** @return array<int,array<int,string>> Every edit lock in the database, by post, read past this process's own cache. */
function t207_locks(): array {
	global $wpdb;
	$locks = array();
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_edit_lock'" ) as $row ) {
		$locks[ (int) $row->post_id ][] = (string) $row->meta_value;
	}
	return $locks;
}

/**
 * Opening a page's editor locks the page for whoever opened it, and the lock outlives that person. Puts back every
 * lock this scenario's accounts took: gone where there was none, the earlier one where there was.
 *
 * @param array<int,array<int,string>> $before What t207_locks() said at the start.
 * @param int[]                        $people The scenario's accounts.
 * @return int How many of their locks are still there.
 */
function t207_unlock( array $before, array $people ): int {
	$theirs = static fn ( array $values ): bool => array() !== array_filter( $values, static fn ( string $value ): bool => in_array( (int) ( explode( ':', $value )[1] ?? 0 ), $people, true ) );
	foreach ( array_filter( t207_locks(), $theirs ) as $post => $values ) {
		wp_cache_delete( $post, 'post_meta' );
		delete_post_meta( $post, '_edit_lock' );
		foreach ( $before[ $post ] ?? array() as $value ) {
			add_post_meta( $post, '_edit_lock', $value );
		}
	}
	return count( array_filter( t207_locks(), $theirs ) );
}

/**
 * Opening the page of a new product or post makes a draft, which stays when its author goes. Theirs are deleted.
 *
 * @param array<int> $people The accounts the scenario made.
 * @return int How many are left.
 */
function t207_drafts( array $people ): int {
	$theirs = static fn (): array => get_posts( array( 'post_type' => array_values( get_post_types() ), 'post_status' => 'auto-draft', 'author__in' => $people, 'numberposts' => -1, 'fields' => 'ids', 'suppress_filters' => true ) );
	foreach ( array() === $people ? array() : $theirs() as $draft ) {
		wp_delete_post( $draft, true );
	}
	return array() === $people ? 0 : count( $theirs() );
}

run(
	new Scenario( 't207-admin-look', 'ADM-159: the store\'s look in the administration, for the people on its colour scheme' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};

		$product = $s->simple_product( 't207 lamp', '100', null );
		$s->order_for( $product, 1 );
		$page_id = (int) ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true ) )[0] ?? 0 );

		$locks  = t207_locks();
		$people = array();
		try {
			$screens = array(
				'dashboard'    => 'index.php',
				'posts list'   => 'edit.php',
				'block editor' => 'post.php?post=' . $page_id . '&action=edit',
				'orders list'  => 'admin.php?page=wc-orders',
				'CoreX page'   => 'admin.php?page=corex-settings',
			);

			// OI-2: the default scheme is moved, on the account's first request, and that same page already wears it.
			$staff    = t207_staff( $s, null );
			$people[] = $staff['id'];
			foreach ( $screens as $name => $path ) {
				$got = t207_get( admin_url( $path ), $staff['cookies'] );
				$check( 200 === $got['status'] && 1 === t207_sheets( $got['body'] ) && t207_wears( $got['body'], 'mizzey' ), "AC-1 OI-1 the {$name} carries the sheet once and wears the scheme (answered {$got['status']}, sheets " . t207_sheets( $got['body'] ) . ')' );
				if ( 'dashboard' === $name ) {
					$check( 1 === preg_match( '/<div id="welcome-panel" class="welcome-panel"/', $got['body'] ), 'OI-1 the dashboard shows the welcome panel, so the sweep reads it too' );
				}
			}
			$check( 'mizzey' === t207_meta( $staff['id'], 'admin_color' ) && '' !== t207_meta( $staff['id'], T207_MOVED ), 'OI-2 an account on WordPress\'s default scheme was moved to the store\'s and marked as moved' );

			// OI-2: the look is a choice. Back on WordPress's own scheme, the next request leaves it there.
			update_user_meta( $staff['id'], 'admin_color', 'modern' );
			$again = t207_get( admin_url( 'index.php' ), $staff['cookies'] );
			$check( 200 === $again['status'] && 0 === t207_sheets( $again['body'] ) && t207_wears( $again['body'], 'modern' ) && 'modern' === t207_meta( $staff['id'], 'admin_color' ), 'OI-2 a later choice of another scheme is kept on the next request' );

			// AC-1, OI-2: a person who had chosen a scheme sees nothing of ours.
			$other    = t207_staff( $s, 'midnight' );
			$people[] = $other['id'];
			foreach ( $screens as $name => $path ) {
				$got = t207_get( admin_url( $path ), $other['cookies'] );
				$check( 200 === $got['status'] && 0 === t207_sheets( $got['body'] ) && ! t207_wears( $got['body'], 'mizzey' ), "AC-1 the {$name} is as it was for a person on another scheme (answered {$got['status']})" );
			}
			$check( 'midnight' === t207_meta( $other['id'], 'admin_color' ), 'OI-2 an account on another scheme was left alone' );

			$login = t207_get( wp_login_url(), array() );
			$check( 200 === $login['status'] && str_contains( $login['body'], 'loginform' ) && 0 === t207_sheets( $login['body'] ) && ! t207_wears( $login['body'], 'mizzey' ), "OI-2 the sign-in page does not carry the sheet (answered {$login['status']})" );

			$scope = (string) getenv( 'MIZZEY_ADMIN_SWEEP' );
			if ( ! in_array( $scope, array( 'wordpress', 'all' ), true ) ) {
				$s->note( 'NOT RUN  OI-1 the rendered sweep: set MIZZEY_ADMIN_SWEEP to "wordpress" or "all"' );
				return $ok;
			}
			update_user_meta( $staff['id'], 'admin_color', 'mizzey' );
			$plan = (string) wp_tempnam( 't207-sweep' );
			file_put_contents(
				$plan,
				(string) wp_json_encode(
					array(
						'admin'   => admin_url(),
						'cookies' => array_map( static fn ( \WP_Http_Cookie $c ): array => array( 'name' => $c->name, 'value' => $c->value ), $staff['cookies'] ),
						'scope'   => $scope,
						'more'    => array( 'post.php?post=' . $page_id . '&action=edit' ),
					)
				)
			);
			try {
				$out = array();
				exec( 'node ' . escapeshellarg( dirname( __DIR__ ) . '/browser/admin-look-sweep.cjs' ) . ' ' . escapeshellarg( $plan ) . ' 2>&1', $out, $code );
			} finally {
				// It holds a live session's cookies.
				wp_delete_file( $plan );
			}
			$answer = json_decode( (string) end( $out ), true );
			$check( 0 === $code && is_array( $answer ) && ! empty( $answer['checks'] ), 'OI-1 the sweep ran' . ( is_array( $answer ) && isset( $answer['skipped'] ) ? ': skipped, ' . $answer['skipped'] : ( is_array( $answer ) ? '' : ': ' . substr( implode( ' ', $out ), -300 ) ) ) );
			foreach ( (array) ( $answer['checks'] ?? array() ) as $one ) {
				$check( (bool) $one['ok'], 'OI-1 ' . $one['what'] );
			}
			foreach ( (array) ( $answer['exceptions'] ?? array() ) as $line ) {
				$s->note( 'EXCEPTION  ' . $line );
			}
		} finally {
			$left   = t207_unlock( $locks, $people );
			$drafts = t207_drafts( $people );
			$check( 0 === $left, "the pages opened in the editor are not left locked ({$left} left)" );
			$check( 0 === $drafts, "the drafts the editor made for them are deleted ({$drafts} left)" );
			if ( 0 !== $left || 0 !== $drafts ) {
				return false; // The answer above was taken before this check.
			}
		}
		return $ok;
	}
);
