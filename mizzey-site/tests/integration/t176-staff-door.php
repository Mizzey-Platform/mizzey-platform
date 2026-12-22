<?php
/**
 * t176, specs/078 slice 1 (AC-3, AC-4, AC-7; K-5, K-6): the staff door at the sign-in address.
 *
 * Every request is a real one, as a browser makes it: the page at the custom sign-in address (wp_login_url(), and its
 * Arabic twin), the form's own action, and the answers. The door is dressed in both languages and WordPress's form keeps
 * its fields and hidden values, its action being the custom address and never wp-login.php. CoreX's own sign-in
 * branding (its sheet, script, body classes and "Sign in to your workspace") is absent on the door and still present on
 * a screen the door does not dress. An unknown email and a wrong password get the one notice and name no account; the
 * password is never printed back. At the configured limit even the right password is refused with the minutes CoreX's
 * own assessment gives, and once the lock has ended the right password works. A staff password alone gives no session
 * for an administrator, a shop manager nor a customer who is also a shop manager (the second step stays, dressed by
 * slice 2), the check-your-email screen carries slice 3's reset look and the bare reset-key address is not dressed. A
 * shopper's right password at the door gets the wrong password's answer and no session (specs/070 FR-001). Settings are restored and only this scenario's attempt rows, accounts and counters are removed.
 *
 * @package MizzeySite\Tests\Integration
 */

namespace MizzeySite\Tests\Integration;

require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_sign_in.php';

/**
 * The custom sign-in address in a language: the slug with WordPress's own wp_lang (WPML cannot route /ar/ in front of
 * the slug: CoreX serves the door from the raw path, so /ar/<slug>/ is the theme's 404).
 */
function t176_door_url( string $lang ): string {
	$stored = (array) get_option( SIGN_IN_COREX_OPTION, array() );
	$slug   = '' !== (string) ( $stored['custom_slug'] ?? '' ) ? (string) $stored['custom_slug'] : 'corex-login';
	$url    = user_trailingslashit( home_url( '/' ) . $slug );
	return 'en' === $lang ? $url : add_query_arg( 'wp_lang', $lang, $url );
}

/** The attribute class of the body tag. */
function t176_body_class( string $html ): string {
	return 1 === preg_match( '/<body[^>]*\sclass="([^"]*)"/', $html, $m ) ? $m[1] : '';
}

/** The words of the door's notice, or an empty string. */
function t176_notice( string $html ): string {
	return 1 === preg_match( '#mizzey-staff-notice__text">(.*?)</p>#s', $html, $m ) ? trim( html_entity_decode( $m[1] ) ) : '';
}

/** The action of WordPress's form, as the browser would post it. */
function t176_action( string $html ): string {
	return 1 === preg_match( '/<form name="loginform" id="loginform" action="([^"]*)"/', $html, $m ) ? html_entity_decode( $m[1] ) : '';
}

/** Open the door and press Sign in, as a browser does: read the page, then post to the form's own action. */
function t176_press( string $lang, string $login, string $password ): array {
	$page   = two_factor_http( 'GET', t176_door_url( $lang ) );
	$action = t176_action( $page['body'] );
	$test   = new \WP_Http_Cookie( array( 'name' => 'wordpress_test_cookie', 'value' => 'WP Cookie check' ) );
	$sent   = two_factor_http( 'POST', '' !== $action ? $action : t176_door_url( $lang ), array( 'log' => $login, 'pwd' => $password, 'testcookie' => 1, 'redirect_to' => admin_url( 'profile.php' ) ), array_merge( $page['cookies'], array( $test ) ) );
	$sent['action'] = $action;
	return $sent;
}

/** CoreX's sign-in protection settings as they are stored now, not as they were when this process started. */
function t176_protection(): ?\Corex\Config\Security\LoginProtection\LoginProtectionSettings {
	return class_exists( \Corex\Config\Security\LoginProtection\LoginProtectionSettingsStore::class ) ? ( new \Corex\Config\Security\LoginProtection\LoginProtectionSettingsStore() )->current() : null;
}

/**
 * Seconds left on CoreX's lock for an identity, from CoreX's own assessment (the address resolves locally). The
 * container's service is a singleton with the settings read at the start; the scenario may have turned the protection
 * on since, so the service is built here from the stored settings.
 */
function t176_remaining( string $email ): ?int {
	$settings = t176_protection();
	if ( null === $settings || ! class_exists( \Corex\Boot::class ) || ! \Corex\Boot::booted() ) {
		return null;
	}
	$service = new \Corex\Config\Security\LoginProtection\LoginProtectionService(
		new \Corex\Config\Security\LoginProtection\LoginProtectionPolicy( $settings ),
		\Corex\Boot::app()->container()->make( \Corex\Config\Security\LoginProtection\LoginAttemptStore::class )
	);
	foreach ( array( '127.0.0.1', '::1' ) as $address ) {
		$decision = $service->assess( new \Corex\Config\Security\LoginProtection\LoginProtectionContext( identity: $email, clientIp: $address, userAgent: 'unknown' ), new \DateTimeImmutable( 'now' ) );
		if ( $decision->locked && null !== $decision->lockedUntil ) {
			return max( 0, $decision->lockedUntil->getTimestamp() - time() );
		}
	}
	return null;
}

run(
	new Scenario( 't176-staff-door', 'specs/078 slice 1: the staff door, one notice for every refusal, the lock, the wrong entrance' ),
	function ( Scenario $s ): bool {
		$ok    = true;
		$check = function ( bool $condition, string $line ) use ( &$ok, $s ): void {
			$s->note( ( $condition ? 'PASS  ' : 'FAIL  ' ) . $line );
			$ok = $ok && $condition;
		};
		$identities = array();
		$accounts   = array();
		$s->on_finish(
			static function () use ( &$identities, &$accounts ) {
				sign_in_forget( $identities );
				// The recovery limit's counters for these accounts, from this machine's two addresses.
				foreach ( $accounts as $id ) {
					foreach ( array( '127.0.0.1', '::1' ) as $address ) {
						\MizzeySite\Security\RecoveryLimiter::forget( (int) $id, $address );
					}
				}
			}
		);
		sign_in_baseline( $s );
		sign_in_corex_set( array( 'custom_slug' => 'corex-login', 'block_default_endpoints' => false ) );
		two_factor_baseline( $s );
		$wrong_en = 'Those details do not match. Customers sign in from %s.';
		$arabic   = (array) ( ( require dirname( __DIR__, 2 ) . '/languages/mizzey-site-ar.l10n.php' )['messages'] ?? array() );
		$wrong_ar = (string) ( $arabic[ $wrong_en ] ?? '' );
		/** My Account in a language, by WPML: the door's own address carries no language, so it must name it. */
		$account  = static fn ( string $lang ): string => (string) apply_filters( 'wpml_permalink', (string) get_permalink( (int) apply_filters( 'wpml_object_id', wc_get_page_id( 'myaccount' ), 'page', true, $lang ) ), $lang );
		$names    = array( 'en' => 'My Account', 'ar' => (string) ( $arabic['My Account'] ?? '' ) );
		$wrong_en = sprintf( $wrong_en, $names['en'] );
		$wrong_ar = '' === $wrong_ar ? '' : sprintf( $wrong_ar, $names['ar'] );

		/** A fixture account with its own display name, enrolled when asked, remembered for clean-up. */
		$make = function ( string $role, bool $enrol, string $also = '' ) use ( $s, &$identities, &$accounts ): array {
			list( $user, $pass ) = two_factor_user( $s, $role );
			wp_update_user( array( 'ID' => $user->ID, 'display_name' => 'Quill Marrow ' . wp_rand(), 'nickname' => 'quill' . wp_rand() ) );
			if ( '' !== $also ) {
				get_userdata( $user->ID )->add_role( $also );
			}
			$user         = get_userdata( $user->ID );
			$identities[] = $user->user_email;
			$identities[] = $user->user_login;
			$accounts[]   = $user->ID;
			if ( $enrol ) {
				two_factor_enrol( $user );
			}
			return array( $user, $pass );
		};

		// ---- K-5: the door is dressed at the custom address, WordPress's form is WordPress's ----------------------
		foreach ( array( 'en' => array( 'Staff entrance', '/corex-login/' ), 'ar' => array( 'مدخل الفريق', '/corex-login/' ) ) as $lang => $row ) {
			list( $eyebrow, $path ) = $row;
			$page   = two_factor_http( 'GET', t176_door_url( $lang ) );
			$body   = $page['body'];
			$action = t176_action( $body );
			$check( 200 === $page['status'] && false !== strpos( t176_body_class( $body ), 'mizzey-staff' ), "K-5 [$lang] the sign-in address carries the staff door (status {$page['status']})" );
			$check( false !== strpos( $body, $eyebrow ), "K-5 [$lang] the head is in the language asked for" );
			$tag = 1 === preg_match( '/<html[^>]*>/', $body, $html_tag ) ? $html_tag[0] : '';
			$check(
				'ar' === $lang ? ( false !== strpos( $tag, 'dir="rtl"' ) && false !== strpos( $tag, 'lang="ar"' ) ) : ( false === strpos( $tag, 'dir="rtl"' ) && false !== strpos( $tag, 'lang="en' ) ),
				"U1 [$lang] the page says the language it speaks ($tag)"
			);
			$check( str_ends_with( (string) wp_parse_url( $action, PHP_URL_PATH ), $path ) && false === strpos( $action, 'wp-login.php' ), "AC-3 [$lang] the form posts to the custom address (wp_login_url), not wp-login.php ($action)" );
			$check(
				false !== strpos( $body, 'id="user_login"' ) && false !== strpos( $body, 'id="user_pass"' ) && false !== strpos( $body, 'name="testcookie"' )
					&& false !== strpos( $body, 'name="redirect_to"' ) && false !== strpos( $body, 'id="wp-submit"' ),
				"K-5 [$lang] WordPress's own fields and hidden values stay"
			);
			$check( false === strpos( $body, 'shake' ), "K-5 [$lang] no shake" );
			// CoreX's own sign-in branding is set aside here.
			$check( 1 !== preg_match( '/\bcorex-(login|appearance)/', t176_body_class( $body ) ), "FR-001 [$lang] CoreX's body classes are absent on the door" );
			$check( false === strpos( $body, 'corex-admin-login' ) && false === strpos( $body, 'corex-login.js' ), "FR-001 [$lang] CoreX's sign-in stylesheet and script are absent on the door" );
			$check( false === strpos( $body, 'corex-login__subtitle' ) && false === stripos( $body, 'Sign in to your workspace' ), "FR-001 [$lang] CoreX's \"Sign in to your workspace\" is absent on the door" );
		}

		// ---- The reset screens are dressed by slice 3 (t178); the bare key address is not dressed by either -------
		$reset = two_factor_http( 'GET', add_query_arg( 'action', 'lostpassword', t176_door_url( 'en' ) ) );
		$check( 200 === $reset['status'] && false === strpos( t176_body_class( $reset['body'] ), 'corex-login' ) && false !== strpos( $reset['body'], 'staff-reset.css' ), 'FR-001 the lost password screen carries the staff reset look (slice 3), not CoreX\'s branding' );
		$sent = two_factor_http( 'GET', t176_door_url( 'en' ) . '?checkemail=confirm' );
		$check( 200 === $sent['status'] && false !== strpos( t176_body_class( $sent['body'] ), 'mizzey-staff--sent' ), "FR-001 the ?checkemail=confirm screen carries the staff reset look (status {$sent['status']})" );
		$plain = two_factor_http( 'GET', t176_door_url( 'en' ) . '?key=made-up-key&login=nobody' );
		$check( false === strpos( t176_body_class( $plain['body'] ), 'mizzey-staff' ) && false === strpos( $plain['body'], 'mizzey-staff-aside' ), "FR-001 the ?key screen is not dressed (status {$plain['status']})" );

		// ---- S6: a made-up key is followed through core's cookie hop to the dressed spent screen -----------------------
		// The link as core writes it in the letter (action=rp): without the action, core's hop lands on the plain sign-in
		// form, whatever the key, so only a link shaped like a real one reaches the key check.
		$hop = two_factor_http( 'GET', t176_door_url( 'en' ) . '?action=rp&key=made-up-key&login=nobody' );
		for ( $i = 0; $i < 3 && '' !== $hop['location']; $i++ ) {
			$next = str_starts_with( $hop['location'], '/' ) ? untrailingslashit( home_url( '/' ) ) . $hop['location'] : $hop['location'];
			$hop  = two_factor_http( 'GET', $next, array(), $hop['cookies'] );
		}
		$hop_class = ' ' . t176_body_class( $hop['body'] ) . ' ';
		$check( 200 === $hop['status'] && false !== strpos( $hop_class, ' mizzey-staff--spent ' ) && false !== strpos( $hop['body'], 'This link no longer works' ) && false !== strpos( $hop['body'], 'Send a new link' ), "S6 the made-up key, followed through the hop, shows the dressed spent screen (status {$hop['status']})" );
		$check( false === strpos( $hop['body'], 'id="resetpassform"' ) && ! sign_in_has_session( $hop ), 'S6 the spent screen has no set form and gives no session' );

		// ---- The door's language link reaches the Arabic door, and back --------------------------------------------
		$en_door = two_factor_http( 'GET', t176_door_url( 'en' ) );
		$to_ar   = 1 === preg_match( '/<a class="mizzey-staff-bar__language"[^>]*href="([^"]*)"/', $en_door['body'], $m_ar ) ? html_entity_decode( $m_ar[1] ) : '';
		$check( '' !== $to_ar && false !== strpos( $to_ar, 'wp_lang=ar' ) && false !== strpos( (string) wp_parse_url( $to_ar, PHP_URL_PATH ), '/corex-login/' ) && false === strpos( $to_ar, 'wp-login.php' ), "U1 the English door's language link stays on the sign-in address with wp_lang=ar ($to_ar)" );
		$ar_door = '' !== $to_ar ? two_factor_http( 'GET', $to_ar ) : array( 'status' => 0, 'body' => '', 'cookies' => array() );
		$ar_tag  = 1 === preg_match( '/<html[^>]*>/', $ar_door['body'], $m_tag ) ? $m_tag[0] : '';
		$check( 200 === $ar_door['status'] && false !== strpos( $ar_door['body'], 'مدخل الفريق' ) && false !== strpos( $ar_tag, 'dir="rtl"' ) && false !== strpos( $ar_tag, 'lang="ar"' ), "U1 following it reaches the Arabic door, right to left ($ar_tag)" );
		$to_en = 1 === preg_match( '/<a class="mizzey-staff-bar__language"[^>]*href="([^"]*)"/', $ar_door['body'], $m_en ) ? html_entity_decode( $m_en[1] ) : '';
		$back  = '' !== $to_en ? two_factor_http( 'GET', $to_en, array(), $ar_door['cookies'] ) : array( 'status' => 0, 'body' => '' );
		$check( 200 === $back['status'] && false !== strpos( $back['body'], 'Staff entrance' ) && false === strpos( $back['body'], 'dir="rtl"' ), "U1 the Arabic door's language link comes back to the English door ($to_en)" );

		// ---- The address is private: no shopper's page and no redirect gives it (specs/070, PrivateDoor) ------------
		list( $shopper ) = $make( 'customer', false );
		$signed          = array( new \WP_Http_Cookie( array( 'name' => LOGGED_IN_COOKIE, 'value' => wp_generate_auth_cookie( $shopper->ID, time() + HOUR_IN_SECONDS, 'logged_in' ) ) ) );
		foreach ( array( 'a guest' => array(), 'a customer' => $signed ) as $who => $cookies ) {
			foreach ( array( home_url( '/' ), $account( 'en' ), $account( 'ar' ) ) as $page ) {
				$seen = two_factor_http( 'GET', $page, array(), $cookies );
				$check( 200 === $seen['status'] && '' !== $seen['body'] && false === strpos( $seen['body'], 'corex-login' ), "FR-001 $who's page never carries the staff address ($page)" );
			}
			foreach ( array( '/wp-admin/', '/wp-admin/options.php', '/wp-admin/options.php?x=wp-login.php', '/shop?x=wp-login.php', '/index.php?x=wp-login.php' ) as $path ) {
				$sent = two_factor_http( 'GET', home_url( $path ), array(), $cookies );
				$check( $sent['status'] > 0 && false === strpos( $sent['location'] . $sent['body'], 'corex-login' ), "FR-001 $who who asks for $path is never sent to the staff address ({$sent['status']} {$sent['location']})" );
				$next = '' === $sent['location'] ? array( 'location' => '' ) : two_factor_http( 'GET', $sent['location'], array(), $cookies );
				$check( '' === $next['location'] || $next['location'] !== $sent['location'], "FR-001 $who who asks for $path is not sent round ({$next['location']})" );
			}
		}
		// Signing in with the staff page asked for in the address, as anyone with an account can.
		list( $asker, $asker_pass ) = $make( 'customer', false );
		$form   = two_factor_http( 'GET', add_query_arg( 'redirect_to', '/wp-login.php', $account( 'en' ) ) );
		$landed = two_factor_http( 'POST', $account( 'en' ), array( 'username' => $asker->user_email, 'password' => $asker_pass, 'login' => 'Log in', 'redirect' => '/wp-login.php', 'woocommerce-login-nonce' => two_factor_field( $form['body'], 'woocommerce-login-nonce' ) ), $form['cookies'] );
		$check( 302 === $landed['status'] && false === strpos( $landed['location'], 'corex-login' ) && false !== strpos( $landed['location'], 'my-account' ), "FR-001 a customer who signs in on the way to wp-login.php lands on My Account ({$landed['status']} {$landed['location']})" );
		// A reset letter's page in the reader's language, whatever the sender's.
		$letter = \MizzeySite\Security\PrivateDoor::letterLink( home_url( '/corex-login/?action=rp&key=K3y&login=x' ), $asker, 'ar' );
		$check( 0 === strpos( $letter, $account( 'ar' ) ) && false !== strpos( $letter, 'key=K3y&id=' . $asker->ID ) && 200 === two_factor_http( 'GET', two_factor_http( 'GET', $letter )['location'] ?: $letter )['status'], "FR-001 an Arabic customer's reset link is the Arabic My Account's ($letter)" );

		// ---- AC-3: one notice for every refusal, no account named ------------------------------------------------
		list( $manager, $manager_pass ) = $make( 'shop_manager', true );
		$unknown                        = 'nobody-' . wp_generate_password( 8, false ) . '@example.com';
		$identities[]                   = $unknown;
		foreach ( array( 'en', 'ar' ) as $lang ) {
			$known_wrong   = t176_press( $lang, $manager->user_email, $manager_pass . '-wrong' );
			$unknown_wrong = t176_press( $lang, $unknown, 'whatever-it-is-' . wp_rand() );
			$expected      = 'en' === $lang ? $wrong_en : $wrong_ar;
			$check( '' !== $expected && $expected === wp_strip_all_tags( t176_notice( $known_wrong['body'] ) ) && t176_notice( $known_wrong['body'] ) === t176_notice( $unknown_wrong['body'] ), "AC-3 [$lang] a wrong password and an unknown email get the same single notice (\"" . t176_notice( $known_wrong['body'] ) . '")' );
			// Nothing else of the account: take the typed email out, then no login, name or nickname is left.
			$left = str_replace( $manager->user_email, '', $known_wrong['body'] );
			$check( false === strpos( $left, $manager->user_login ) && false === strpos( $left, $manager->display_name ) && false === strpos( $left, (string) $manager->nickname ), "AC-3 [$lang] the answer names no account beyond the typed email" );
			$check( false === strpos( $known_wrong['body'], $manager_pass ), "AC-3 [$lang] the password is not printed back anywhere" );
			$check( 1 === preg_match( '/<input[^>]*id="user_pass"[^>]*value=""/', $known_wrong['body'] ) && 0 === preg_match( '/id="user_pass"[^>]*value="[^"]+"/', $known_wrong['body'] ), "AC-3 [$lang] the password field comes back empty" );
			$check( false !== strpos( $known_wrong['body'], 'value="' . esc_attr( $manager->user_email ) . '"' ), "AC-3 [$lang] the typed email is kept for the next try" );
			$check( ! sign_in_has_session( $known_wrong ) && ! sign_in_has_session( $unknown_wrong ), "AC-3 [$lang] neither refusal gives a session" );
			$check( false === strpos( t176_body_class( $known_wrong['body'] ), 'corex-login' ) && false === stripos( $known_wrong['body'], 'Sign in to your workspace' ), "FR-001 [$lang] CoreX's branding stays away from the refusal too" );
		}

		// ---- AC-4: at the limit the right password is refused with the minutes CoreX assesses; later it works --------
		list( $locked, $locked_pass ) = $make( 'shop_manager', true );
		for ( $i = 0; $i < 5; $i++ ) {
			t176_press( 'en', $locked->user_email, $locked_pass . '-wrong' );
		}
		$refused = t176_press( 'en', $locked->user_email, $locked_pass );
		$left    = t176_remaining( $locked->user_email );
		$check( ! sign_in_has_session( $refused ) && false === strpos( $refused['body'], 'validate_2fa_form' ), 'AC-4 at the limit the right password is refused: no session, not even the second step' );
		$check( null !== $left && $left > 0, 'AC-4 CoreX\'s own assessment reports the identity locked (' . var_export( $left, true ) . ' seconds)' );
		$said = 1 === preg_match( '/Too many attempts\. Try again in (\d+) minutes?\./', t176_notice( $refused['body'] ), $m ) ? (int) $m[1] : -1;
		$mins = null === $left ? -2 : (int) ceil( $left / 60 );
		$check( $said > 0 && ( $said === $mins || $said === $mins + 1 ), "AC-4 the notice names the minutes the assessment gives ($said against $left seconds)" );
		$check( $said > 0 && 1 === preg_match( '#mizzey-staff-reader__words">Try again in ' . $said . ' minutes?<#', $refused['body'] ), 'AC-4 and the reader names the same wait' );
		$check( false !== strpos( $refused['body'], 'mizzey-staff-notice--locked' ) && false !== strpos( t176_body_class( $refused['body'] ), 'mizzey-staff--locked' ), 'AC-4 the lock notice and the faded form' );

		list( $locked_ar, $locked_ar_pass ) = $make( 'shop_manager', true );
		for ( $i = 0; $i < 5; $i++ ) {
			t176_press( 'ar', $locked_ar->user_email, $locked_ar_pass . '-wrong' );
		}
		$refused_ar = t176_press( 'ar', $locked_ar->user_email, $locked_ar_pass );
		$words_ar   = t176_notice( $refused_ar['body'] );
		$check( ! sign_in_has_session( $refused_ar ) && 1 === preg_match( '/[\x{0600}-\x{06FF}]/u', $words_ar ) && false === strpos( $words_ar, 'Too many' ) && false !== strpos( $refused_ar['body'], 'mizzey-staff-notice--locked' ), "AC-4 [ar] the lock is refused in Arabic ($words_ar)" );

		// The lock ends: move its stored time into the past (this identity only), and the right password is let through.
		global $wpdb;
		$table = $wpdb->prefix . 'corex_login_attempts';
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET occurred_at = occurred_at - INTERVAL 1 HOUR, locked_until = IF(locked_until IS NULL, NULL, locked_until - INTERVAL 1 HOUR) WHERE identity_hash = %s", hash( 'sha256', mb_strtolower( trim( $locked->user_email ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL
		$check( true === t176_protection()?->enabled && null === t176_remaining( $locked->user_email ), 'AC-4 once the time has passed CoreX, with its protection on, no longer reports a lock' );
		$after = t176_press( 'en', $locked->user_email, $locked_pass );
		$check( false !== strpos( $after['body'], 'validate_2fa_form' ) && false === strpos( $after['body'], 'Too many attempts' ), 'AC-4 after the lock the right password works (the second step follows)' );

		// ---- AC-7: a staff password alone gives no session; the second step stays, dressed (slice 2) ------------------
		list( $admin, $admin_pass )   = $make( 'administrator', true );
		list( $mixed, $mixed_pass )   = $make( 'customer', true, 'shop_manager' );
		list( $member, $member_pass ) = $make( 'shop_manager', true );
		foreach ( array( 'an administrator' => array( $admin, $admin_pass ), 'a customer who is also a shop manager' => array( $mixed, $mixed_pass ), 'a shop manager' => array( $member, $member_pass ) ) as $who => $row ) {
			$step = t176_press( 'en', $row[0]->user_email, $row[1] );
			$check( ! sign_in_has_session( $step ) && false !== strpos( $step['body'], 'validate_2fa_form' ), "AC-7 $who: the password alone gives no session, the second step stays" );
			$check( false !== strpos( t176_body_class( $step['body'] ), 'mizzey-staff--challenge' ) && false !== strpos( $step['body'], 'staff-challenge.css' ), "AC-7 $who: the WP 2FA challenge is dressed as the staff door (slice 2)" );
		}

		// ---- AC-7 as spec 070 FR-001 amends it: a shopper's right password is answered as a wrong one, in all we can read --
		list( $shopper, $shopper_pass ) = $make( 'customer', false );
		$attempts                       = static function ( string $email ) use ( $wpdb, $table ): array {
			return (array) $wpdb->get_col( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE identity_hash = %s", hash( 'sha256', mb_strtolower( trim( $email ) ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};
		/** An answer with what changes on every request (nonces) taken out. */
		$plain = static fn ( string $html ): string => (string) preg_replace( '/(nonce"?\s*[:=]\s*")[^"]*/i', '$1', $html );
		foreach ( array( 'en' => $wrong_en, 'ar' => $wrong_ar ) as $lang => $expected ) {
			$start = (int) ( $attempts( $shopper->user_email )[0] ?? 0 );
			$wrong = t176_press( $lang, $shopper->user_email, $shopper_pass . '-wrong' );
			$mid   = (int) ( $attempts( $shopper->user_email )[0] ?? 0 );
			$right = t176_press( $lang, $shopper->user_email, $shopper_pass );
			$end   = (int) ( $attempts( $shopper->user_email )[0] ?? 0 );
			$check( ! sign_in_has_session( $right ) && ! sign_in_has_session( $wrong ), "AC-7 [$lang] a shopper's right password at the staff door gives no session" );
			$check( 200 === $right['status'] && $right['status'] === $wrong['status'] && $right['location'] === $wrong['location'], "AC-7 [$lang] and has the wrong password's status, with no move to another page ({$wrong['status']}, {$right['status']})" );
			$check( '' !== $expected && $expected === wp_strip_all_tags( t176_notice( $right['body'] ) ) && $plain( $right['body'] ) === $plain( $wrong['body'] ), "AC-7 [$lang] and the wrong password's page, word for word (\"" . wp_strip_all_tags( t176_notice( $right['body'] ) ) . '")' );
			$check( $mid > $start && $mid - $start === $end - $mid, "AC-7 [$lang] and counts towards CoreX's lock as the wrong one does (" . ( $mid - $start ) . ', ' . ( $end - $mid ) . ')' );
			$href = 1 === preg_match( '#<a href="([^"]+)">([^<]+)</a>#', t176_notice( $right['body'] ), $m ) ? $m[1] : '';
			$check( '' !== $href && esc_url( $account( $lang ) ) === $href && $names[ $lang ] === $m[2], "AC-7 [$lang] the door's own notice links to My Account in the door's language ($href)" );
			$landed = two_factor_http( 'GET', '' !== $href ? $href : home_url( '/' ) );
			$check( '' !== $href && 200 === $landed['status'] && 1 === preg_match( '/<html[^>]*\slang="' . $lang . '/', $landed['body'] ) && str_contains( $landed['body'], 'name="woocommerce-login-nonce"' ), "AC-7 [$lang] and the link opens the $lang sign-in form ({$landed['status']})" );
		}

		return $ok;
	}
);
