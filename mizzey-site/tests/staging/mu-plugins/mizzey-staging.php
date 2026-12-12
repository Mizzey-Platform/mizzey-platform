<?php
/**
 * Plugin Name: Mizzey staging environment
 * Description: Staging and demonstration only. Marks every screen, keeps a copy of all mail, and offers a test
 *              payment method that moves no money. Installed by
 *              mizzey-site/tests/staging/staging.py into the staging tree and nowhere else: it is not part of
 *              the site plugin and is never in a deployable build.
 *
 * @package MizzeySite\Tests\Staging
 */

defined( 'ABSPATH' ) || exit;

// Inert anywhere that is not staging, so a copy that strays does nothing.
if ( ! defined( 'MIZZEY_STAGING' ) || ! MIZZEY_STAGING || 'staging' !== wp_get_environment_type() ) {
	return;
}

const MIZZEY_STAGING_LABEL = 'STAGING: demonstration copy, invented data';

// ---- The environment marker -------------------------------------------------------------------------------

/**
 * One strip on every storefront and sign-in screen. Fixed markup, no user input.
 *
 * The admin carries the marker in its toolbar instead (below), in a colour of its own. A strip was tried there
 * first and sat on top of the commerce screens' own headers.
 *
 * The wording is English and is not translatable on purpose: it is a label for reviewers of a staging copy, not
 * part of the store, and it must read the same in both languages of the storefront.
 */
function mizzey_staging_banner(): void {
	static $printed = false;
	if ( $printed ) {
		return;
	}
	$printed = true;
	echo '<div id="mizzey-staging-banner" role="note" dir="ltr">' . esc_html( MIZZEY_STAGING_LABEL ) . '</div>';
}
add_action( 'wp_body_open', 'mizzey_staging_banner' );
add_action( 'wp_footer', 'mizzey_staging_banner' );
add_action( 'login_header', 'mizzey_staging_banner' );

/**
 * The marker's styles, and a different admin bar colour so staging is not mistaken for anything else. The strip scrolls
 * away with the page: stuck to the top it covered the store's own sticky header.
 */
function mizzey_staging_styles(): void {
	wp_register_style( 'mizzey-staging', false, array(), '1' );
	wp_enqueue_style( 'mizzey-staging' );
	wp_add_inline_style(
		'mizzey-staging',
		'#mizzey-staging-banner{position:relative;background:#b45309;color:#fff;'
		. 'font:600 13px/1.4 system-ui,sans-serif;text-align:center;padding:6px 12px}'
		. '#wpadminbar{background:#7c2d12}'
		. '#wp-admin-bar-mizzey-staging>.ab-item{background:#b45309;color:#fff;font-weight:700}'
	);
}
add_action( 'wp_enqueue_scripts', 'mizzey_staging_styles' );
add_action( 'admin_enqueue_scripts', 'mizzey_staging_styles' );
add_action( 'login_enqueue_scripts', 'mizzey_staging_styles' );

add_action(
	'admin_bar_menu',
	static function ( WP_Admin_Bar $bar ): void {
		$bar->add_node(
			array(
				'id'    => 'mizzey-staging',
				'title' => 'STAGING',
				'meta'  => array( 'title' => MIZZEY_STAGING_LABEL ),
			)
		);
	},
	1
);

add_filter(
	'admin_title',
	static fn ( string $title ): string => '[STAGING] ' . $title
);

// ---- Out of search engines ---------------------------------------------------------------------------------
//
// Done by the staging web server, not here: it sends "X-Robots-Tag: noindex" on every response and asks any
// request from outside to sign in. WordPress's own "discourage search engines" setting is deliberately left
// alone, because switching it on also switches off the sitemap and rewrites robots.txt, and both are things a
// staging check has to be able to look at (#242).

// ---- Mail: kept on the machine, and sent only when the server says so --------------------------------------

/**
 * Keep a copy of every message. By default the copy is all that happens: returning non-null from pre_wp_mail
 * short-circuits wp_mail(), so the mailer is never built and no transport is tried. When the server's
 * configuration defines MIZZEY_STAGING_SEND_MAIL as true (and an SMTP relay through MIZZEY_SMTP_*), the copy is
 * still kept and the message then goes out through that relay.
 */
add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, array $mail ) {
		$dir = MIZZEY_STAGING_ROOT . '/mail';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$record = array(
			'captured'    => gmdate( 'c' ),
			'to'          => $mail['to'] ?? null,
			'subject'     => $mail['subject'] ?? null,
			'headers'     => $mail['headers'] ?? null,
			'message'     => $mail['message'] ?? null,
			'attachments' => array_map( 'basename', (array) ( $mail['attachments'] ?? array() ) ),
		);
		$name = gmdate( 'Ymd-His' ) . '-' . substr( md5( wp_json_encode( $record ) . wp_rand() ), 0, 8 ) . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- staging log
		file_put_contents( $dir . '/' . $name, wp_json_encode( $record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
		return ( defined( 'MIZZEY_STAGING_SEND_MAIL' ) && true === MIZZEY_STAGING_SEND_MAIL ) ? $short_circuit : true;
	},
	10,
	2
);

// ---- Bosta's governorates and districts ------------------------------------------------------------------
//
// The carrier plugin builds Egypt's governorate list from Bosta's public district list, fetched over the web.
// Staging refuses outside requests, so without this the list is empty and every Egyptian address is refused. When
// the server's build carried development's copy (`staging.py parity-export`), that request is answered from it.

add_filter(
	'pre_http_request',
	static function ( $answer, $args, $url ) {
		$carried = dirname( __DIR__, 2 ) . '/parity/bosta-districts.json';
		if ( false !== $answer || false === strpos( (string) $url, '/cities/getAllDistricts' ) || ! is_readable( $carried ) ) {
			return $answer;
		}
		return array(
			'headers'  => array( 'content-type' => 'application/json' ),
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local staging file
			'body'     => (string) file_get_contents( $carried ),
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

// ---- The site's requests to itself -----------------------------------------------------------------------
//
// On the server, staging's public address is behind Cloudflare Access, so a request the site makes to its own
// address leaves the machine and is answered with Access's sign-in redirect. Code that checks its own address
// (the review photos' folder check, for one) then sees the wrong answer. Such requests are sent to the hosting
// stack's web server inside Docker instead, as plain HTTP marked as having arrived over HTTPS, which is what
// Cloudflare's tunnel delivers. Where that web server's name does not resolve (the Windows copy) nothing changes.

const MIZZEY_STAGING_WEB_SERVER = 'caddy';

/** Whether the request goes to this site's own address and the hosting stack's web server can be reached. */
function mizzey_staging_to_self( string $url ): bool {
	static $reachable = null;
	$host = wp_parse_url( $url, PHP_URL_HOST );
	if ( ! $host || wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
		return false;
	}
	$reachable ??= gethostbyname( MIZZEY_STAGING_WEB_SERVER ) !== MIZZEY_STAGING_WEB_SERVER;
	return $reachable;
}

add_filter(
	'http_request_args',
	static function ( $args, $url ) {
		if ( mizzey_staging_to_self( (string) $url ) && is_array( $args['headers'] ?? array() ) ) {
			$args['headers']['X-Forwarded-Proto'] = 'https';
		}
		return $args;
	},
	10,
	2
);

add_action(
	'http_api_curl',
	static function ( $handle, $args, $url ) {
		// The address this request is for is the one Requests has set on the handle: encoded, and the redirect's
		// target on a followed redirect. WordPress passes $url, the first address as the caller wrote it, on every
		// hop, so setting that back loops on any redirect and fails on a space (curl refuses one).
		$current = (string) curl_getinfo( $handle, CURLINFO_EFFECTIVE_URL );
		if ( '' === $current ) {
			$current = preg_replace_callback( '/[^\x21-\x7E]/', static fn ( $m ) => rawurlencode( $m[0] ), (string) $url );
		}
		if ( ! mizzey_staging_to_self( $current ) ) {
			return;
		}
		$host = (string) wp_parse_url( $current, PHP_URL_HOST );
		// Plain HTTP on port 80 inside the network, so an explicit :443 goes with the https.
		curl_setopt( $handle, CURLOPT_URL, preg_replace( '#^https://((?:[^/?\#@]*@)?[^/?\#:@]+)(?::443)?(?=[/?\#]|$)#i', 'http://$1', $current ) );
		curl_setopt( $handle, CURLOPT_CONNECT_TO, array( $host . ':80:' . MIZZEY_STAGING_WEB_SERVER . ':80' ) );
	},
	10,
	3
);

// ---- A test payment method that moves no money -------------------------------------------------------------

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			return;
		}

		/**
		 * Approves every order, except one whose billing email starts with "decline", which it refuses. That gives
		 * a reviewer both outcomes without a provider account. It contacts nothing.
		 */
		final class Mizzey_Staging_Test_Gateway extends WC_Payment_Gateway {

			public function __construct() {
				$this->id                 = 'mizzey_staging_test';
				$this->method_title       = 'Staging test payment';
				$this->method_description = 'Staging only. No provider is contacted and no money moves.';
				$this->title              = 'Test payment (staging, no money moves)';
				$this->description        = 'Use an email beginning with "decline" to see a refused payment.';
				$this->has_fields         = false;
				$this->enabled            = 'yes';
				$this->supports           = array( 'products' );
			}

			public function process_payment( $order_id ) {
				$order = wc_get_order( $order_id );
				if ( 0 === stripos( (string) $order->get_billing_email(), 'decline' ) ) {
					$order->update_status( 'failed', 'Staging test payment: declined on request.' );
					wc_add_notice( 'Staging test payment: this payment was declined on request.', 'error' );
					return array( 'result' => 'failure' );
				}
				$order->payment_complete( 'STAGING-' . wp_generate_uuid4() );
				WC()->cart?->empty_cart();
				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}
		}

		add_filter(
			'woocommerce_payment_gateways',
			static function ( array $gateways ): array {
				$gateways[] = 'Mizzey_Staging_Test_Gateway';
				return $gateways;
			}
		);
	}
);

/** Make the test method selectable in the block checkout, which lists only methods registered with it. */
add_action(
	'woocommerce_blocks_loaded',
	static function (): void {
		if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			return;
		}

		final class Mizzey_Staging_Test_Blocks extends \Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType {

			protected $name = 'mizzey_staging_test';

			public function initialize() {}

			public function is_active() {
				return true;
			}

			public function get_payment_method_script_handles() {
				wp_register_script( 'mizzey-staging-test-payment', false, array( 'wc-blocks-registry', 'wp-element' ), '1', true );
				wp_add_inline_script(
					'mizzey-staging-test-payment',
					'(function(){var el=window.wp.element.createElement;var label="Test payment (staging, no money moves)";'
					. 'var body=function(){return el("p",null,"Use an email beginning with \"decline\" to see a refused payment.");};'
					. 'window.wc.wcBlocksRegistry.registerPaymentMethod({name:"mizzey_staging_test",label:label,ariaLabel:label,'
					. 'content:el(body),edit:el(body),canMakePayment:function(){return true;},supports:{features:["products"]}});})();'
				);
				return array( 'mizzey-staging-test-payment' );
			}

			public function get_payment_method_data() {
				return array();
			}
		}

		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( $registry ): void {
				$registry->register( new Mizzey_Staging_Test_Blocks() );
			}
		);
	}
);
