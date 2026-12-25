/**
 * Database-free checks that a signed-in shopper's My Account sections open in place (specs/071 FR-025), in a real
 * browser with the theme's own page layer, scripts, styles and settings. PHP prints the settings (inc/navigation.php)
 * and the sections (inc/account-hub.php, account-addresses.php, account-profile.php), and Playwright's request routing
 * serves them on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/account-in-place-unit.cjs (--measure: only the placeholders' places)
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const read = ( file ) => fs.readFileSync( path.join( THEME, 'assets', file ), 'utf8' );

// The member card as account.php prints it, cut from the file: the rest of account.php needs the whole shop.
const member = [ 'member_name', 'member_card' ].map( ( name ) => fs.readFileSync( path.join( THEME, 'inc/account.php' ), 'utf8' ).match( new RegExp( `^function ${ name }\\([\\s\\S]*?^}`, 'm' ) )[ 0 ] ).join( '\n' );

const RENDER = `namespace MizzeySite\\Account { class AddressBook { const LENGTHS = ['first_name' => 60, 'last_name' => 60, 'state' => 60, 'city' => 60, 'district' => 60, 'place' => 60, 'address_1' => 60, 'building' => 60, 'floor' => 60, 'apartment' => 60, 'landmark' => 60]; public static function all($id) { $one = ['id' => 'a1', 'default' => true, 'first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '+20 100 000 0000', 'state' => 'C', 'city' => 'nasr', 'district' => 'd7', 'place' => 'apartment', 'address_1' => '12 Abbas El Akkad Street, beside the bank and over the pharmacy, the entrance on the side road', 'building' => '4', 'floor' => '3', 'apartment' => '9', 'landmark' => '']; return [$one, ['id' => 'a2', 'default' => false] + $one]; } }
	class AddressForm { public static function locations($v) { return ['city' => ['nasr' => 'Nasr City'], 'district' => ['d7' => 'District 7']]; } public static function district($a) { return 'District 7'; } } }
namespace MizzeySite\\Address { class AddressDirectory { const UNLISTED = '__unlisted'; public static function names($v) { return ['state' => [], 'city' => [], 'district' => []]; } public static function stateName($v) { return (string) $v; } public static function stateNames() { return ['C' => 'Cairo']; } } }
namespace MizzeySite\\Checkout { class EgyptianAddress { public static function line(...$a) { return implode(', ', array_filter($a)); } } class CheckoutAddress { public static function grouped($p) { return $p; } } }
namespace MizzeySite\\Accounts { class CustomerKey { public static function national($v) { return $v; } }
	class CodeStep { public static function __callStatic($n, $a) { return null; } } class CompleteProfile { public static function refused() { return null; } }
	class MarketingConsent { public static function given($id) { return false; } }
	class Profile { const CARD = 'mizzey_profile_card'; const NEWS = 'mizzey_news'; const CARDS = ['password' => ['password_current', 'password_1', 'password_2']];
		public static function __callStatic($name, $a) { return ['errors' => [], 'notice' => '', 'place' => '', 'card' => '', 'takeSuccess' => ''][$name] ?? ('kept' === $name ? null : false); } } }
// Saved for later is always in the row (specs/076 FR-011). With 'six' one item is saved, so its link carries the number.
namespace MizzeySite\\Cart { class SavedForLater { public static function count() { return empty($GLOBALS['argv'][3]) ? 0 : 1; } } }
namespace MizzeySite\\Theme\\CartPage { const SAVED_FOLD = 12; function saved_logo() { return ''; } }
namespace MizzeySite\\Theme\\AccountOrders { function order_query($a) { return []; } }
namespace MizzeySite\\Theme\\Account { use function MizzeySite\\Theme\\Components\\{element, field, zz};
	${ member }
	function code_card(...$a) { return ''; } function messages() { return '{}'; } function strength($f) { return ''; } function password_field($a, $f = false) { return field(['type' => 'password'] + $a); } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; $ar = 'ar' === $argv[1]; $GLOBALS['on'] = 'dashboard'; $GLOBALS['hooks'] = [];
require $theme . '/tests/wp-shim.php';
define('ACCOUNT', 'http://store.test' . ($ar ? '/ar/' . strtolower(rawurlencode('حسابي')) . '/' : '/my-account/'));
define('SLUGS', $ar ? ['view-order' => 'عرض-طلب', 'orders' => 'الطلبات', 'edit-address' => 'العناوين', 'edit-account' => 'الملف', 'wishlist' => 'المفضلة'] : ['view-order' => 'view-order', 'orders' => 'orders', 'edit-address' => 'edit-address', 'edit-account' => 'edit-account', 'wishlist' => 'wishlist']);
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function esc_attr__($t, $d = 'default') { return esc_attr(__($t, $d)); }
function _x($t, $c, $d = 'default') { return __($t, $d); } function esc_html_x($t, $c, $d = 'default') { return esc_html(__($t, $d)); }
function add_action(...$a) {} function add_filter($hook, $does, ...$a) { $GLOBALS['hooks'][$hook][] = $does; }
function apply_filters($hook, $value, ...$a) { if ('wpml_active_languages' === $hook) { return ['en' => 1, 'ar' => 1]; } if ('wpml_default_language' === $hook) { return 'en'; } if ('wpml_object_id' === $hook) { return $value; }
	if (str_starts_with($hook, 'in_place_navigation')) { foreach ($GLOBALS['hooks'][$hook] ?? [] as $does) { $value = $does($value, ...$a); } } return $value; }
function admin_url() { return 'http://store.test/wp-admin/'; } function wp_login_url() { return 'http://store.test/wp-login.php'; } function site_url($p) { return 'http://store.test/' . $p; } function home_url($p = '') { return 'http://store.test' . $p; }
function wp_parse_url(...$a) { return parse_url(...$a); } function trailingslashit($p) { return rtrim($p, '/') . '/'; } function taxonomy_exists($t) { return false; } function get_page_by_path($p) { return null; }
function is_admin_bar_showing() { return $GLOBALS['bar'] ?? false; } function is_user_logged_in() { return true; } function is_admin() { return false; } function is_customize_preview() { return false; } function is_embed() { return false; } function is_feed() { return false; }
function is_checkout() { return false; } function is_cart() { return false; } function is_wc_endpoint_url($e) { return $e === $GLOBALS['on']; } function is_account_page() { return $GLOBALS['in'] ?? true; } function wc_get_orders($a) { return (object) ['total' => 3]; } function get_option($n, $d = '') { return $d; }
function get_theme_file_path($f) { return $GLOBALS['theme'] . '/' . $f; } function get_theme_file_uri($f) { return 'http://store.test/' . $f; } function add_query_arg($k, $v, $u = null) { return is_array($k) ? $v . '?' . http_build_query($k) : $u . '?' . $k . '=' . $v; }
function wc_get_page_permalink($p) { return 'myaccount' === $p ? ACCOUNT : 'http://store.test/' . $p . '/'; } function wc_get_account_endpoint_url($e) { return 'dashboard' === $e ? ACCOUNT : ACCOUNT . rawurlencode(SLUGS[$e] ?? $e) . '/'; }
function wc_get_permalink_structure() { return ['product_rewrite_slug' => 'product']; } function get_current_user_id() { return 7; } function wp_get_current_user() { return new WP_User(); } function get_user_meta($id, $key = '', $one = false) { return $GLOBALS['meta'][$key] ?? '1001234567'; } function wp_create_nonce($a) { return 'nonce'; } function wp_nonce_field(...$a) { return ''; } function wp_date($f, $t = 0) { return date($f, $t); }
class WP_User { public $ID = 7; public $first_name = 'Mona | M'; public $last_name = 'Adel'; public $display_name = 'Mona'; public $user_email = 'mona@example.com'; public $user_registered = '2026-01-01 00:00:00'; }
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function get_all_registered() { return []; } }
class MizzeyQuery { public function get_query_vars() { return SLUGS; } public function get_current_endpoint() { return 'dashboard' === $GLOBALS['on'] ? '' : $GLOBALS['on']; } }
class MizzeyCountries { public function get_states($c) { return ['C' => 'Cairo']; } }
function wc_get_cart_url() { return 'http://store.test/cart/'; } class WC_Order { public function get_order_number() { return '412'; } } if (! function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($v) { return trim(strip_tags($v)); } } if (! function_exists('wp_interactivity_state')) { function wp_interactivity_state(...$a) { return []; } }
function WC() { return (object) ['query' => new MizzeyQuery(), 'countries' => new MizzeyCountries()]; }
foreach (['icons', 'components', 'navigation', 'account-hub', 'account-addresses', 'account-profile'] as $file) { eval(substr(str_replace('__DIR__', chr(39) . $theme . '/inc' . chr(39), file_get_contents($theme . '/inc/' . $file . '.php')), 5)); }
$hub = 'MizzeySite\\\\Theme\\\\AccountHub\\\\'; $element = 'MizzeySite\\\\Theme\\\\Components\\\\element';
$pages = [];
foreach (['dashboard', 'edit-address', 'edit-account'] as $on) {
	$GLOBALS['on'] = $on; $user = wp_get_current_user();
	if ('dashboard' === $on) {
		$tile = fn($class, $title, $to) => $element('section', ['class' => 'mizzey-hub__tile ' . $class], ('' === $to ? $element('h2', [], $title) : ($hub . 'tile_heading')($to, $title)) . '<p>One line of it.</p>');
		$inner = $element('div', ['class' => 'mizzey-hub'], $element('div', ['class' => 'mizzey-hub__head'], MizzeySite\\Theme\\Account\\member_card($user) . '<div class="mizzey-hub__greeting"><h1 class="mizzey-hub__title" tabindex="-1" data-mizzey-focus>' . ($hub . 'greeting')($user) . '</h1><p>No orders yet.</p></div>')
			. ($hub . 'section_links')('dashboard') . $element('div', ['class' => 'mizzey-hub__grid'], $tile('mizzey-hub__latest', 'Latest', '') . $tile('', 'Addresses', 'edit-address') . $tile('', 'Profile', 'edit-account')));
		$body = $element('div', ['class' => 'woocommerce-MyAccount-content'], $inner);
	} else {
		$inner = 'edit-account' === $on ? MizzeySite\\Theme\\AccountProfile\\page() : $element('div', ['class' => 'mizzey-addresses', 'data-view' => 'book', 'data-book-url' => wc_get_account_endpoint_url('edit-address'), 'data-title' => 'Addresses', 'data-document-title' => 'Addresses'], MizzeySite\\Theme\\AccountAddresses\\book());
		$body = ($hub . 'inner_head')() . ($hub . 'navigation')() . $element('div', ['class' => 'woocommerce-MyAccount-content'], $inner);
	}
	$pages[$on] = ['path' => parse_url(wc_get_account_endpoint_url($on), PHP_URL_PATH), 'body' => '<div class="mizzey-account">' . $body . '</div>'];
}
// For the measuring pass: the sections this file cannot print whole, their frames real and what stands in them written
// as account-order.php, account-orders.php and the Wishlist print it, its cards at the heights measured on the site.
$content = fn($html) => $element('div', ['class' => 'woocommerce-MyAccount-content'], $html);
$framed = fn($on, $html) => ($hub . 'inner_head')() . ($hub . 'navigation')() . $content($html);
$panel = fn($name) => $element('section', ['class' => 'mizzey-order__panel mizzey-order__' . $name], '<h2>One</h2><p>Line</p>');
$back = fn($width) => $element('a', ['class' => 'mizzey-order__back mizzey-order__back--' . $width, 'href' => '#'], MizzeySite\\Theme\\Icons\\icon('back', ['size' => 20]) . 'All orders');
$card = '<li class="mizzey-wishlist__item"><article class="mizzey-card is-wished" data-wp-interactive="mizzey/product-card"><p>Card</p><span class="x-foot"><i></i></span></article></li>';
foreach (['orders' => '<div class="mizzey-orders"><ul class="mizzey-orders__list" role="list">' . str_repeat('<li><a class="mizzey-orders__card" href="#">One order<span class="x-pictures"></span></a></li>', 3) . '</ul></div>',
	'wishlist' => '<div class="mizzey-wishlist"><div class="mizzey-wishlist__banner"><div class="mizzey-wishlist__intro"><div class="mizzey-wishlist__heading"><h1 class="mizzey-wishlist__title">' . __('Wishlist', 'mizzey-site') . '</h1><span class="mizzey-wishlist__count">3 items</span></div><p class="mizzey-wishlist__lead">' . __('Things worth coming back for. They wait here until you’re ready.', 'mizzey-site') . '</p></div><span class="mizzey-wishlist__heart"></span></div><ul class="mizzey-wishlist__list" role="list">' . str_repeat($card, 5) . '</ul></div>',
	'empty' => '<div class="mizzey-wishlist mizzey-wishlist--empty"><div class="mizzey-wishlist__empty"><h1 class="mizzey-wishlist__empty-title">Your wishlist is empty</h1></div></div>'] as $key => $html) {
	$GLOBALS['on'] = 'empty' === $key ? 'wishlist' : $key;
	$pages[$key] = ['path' => 'empty' === $key ? '/empty/' : parse_url(wc_get_account_endpoint_url($key), PHP_URL_PATH), 'body' => '<div class="mizzey-account">' . $framed($key, $html) . '</div>'];
}
$GLOBALS['on'] = 'view-order';
$pages['view-order'] = ['path' => parse_url(wc_get_account_endpoint_url('view-order'), PHP_URL_PATH) . '412/', 'body' => '<div class="mizzey-account mizzey-account--order">' . $back('phone') . ($hub . 'navigation')()
	. '<nav class="mizzey-account__crumbs mizzey-order__crumbs"><a href="#">Home</a></nav>' . $back('desktop')
	. '<header class="mizzey-order__head"><div class="mizzey-order__heading"><h1 class="mizzey-account__title">' . ($hub . 'order_title')(new WC_Order()) . '</h1></div><p class="mizzey-order__placed">Placed on 3 December 2026</p></header><div class="mizzey-order"><div class="mizzey-order__main">'
	. $panel('status') . $panel('tracking') . $panel('address') . $panel('invoice') . '</div><div class="mizzey-order__summary mizzey-order__panel"><h2>Summary</h2></div></div></div>'];
$GLOBALS['on'] = 'edit-address';
$filled = fn($errors) => $element('div', ['class' => 'mizzey-addresses', 'data-view' => 'add', 'data-book-url' => wc_get_account_endpoint_url('edit-address'), 'data-title' => 'form', 'data-document-title' => 'form', 'data-failure' => 'Failed'], MizzeySite\\Theme\\AccountAddresses\\address_form(['view' => 'add', 'id' => '', 'values' => ['phone' => '+20 100 000 0000'] + ['state' => 'C', 'city' => 'nasr'] + array_fill_keys(['first_name', 'last_name', 'district', 'place', 'address_1', 'building', 'floor', 'apartment', 'landmark'], ''), 'address' => [], 'errors' => $errors, 'error' => '', 'notice' => '', 'saved_id' => '']));
$pages['form'] = ['path' => '/form/', 'body' => '<div class="mizzey-account">' . $framed('form', $filled([])) . '</div>', 'refused' => $filled(['first_name' => 'Enter your first name.', 'phone' => 'Enter a mobile number.'])];
// An Overview with an order, and a shop page, for the measuring pass (their heights are in TYPICAL).
$one = fn($class) => $element('section', ['class' => 'mizzey-hub__tile ' . $class], ('mizzey-hub__wishlist' === $class ? ($hub . 'tile_heading')('wishlist', 'Wishlist') : '') . '<p>One</p>');
$pages['typical'] = ['path' => '/typical/', 'body' => preg_replace('~<div class="mizzey-hub__grid">.*~s', '<div class="mizzey-hub__grid">' . $one('mizzey-hub__latest') . $one('mizzey-hub__wishlist') . str_repeat($one(''), 3) . '<div class="mizzey-hub__sign-out"><p>Out</p></div></div></div></div></div>', $pages['dashboard']['body'])];
$pages['shop'] = ['path' => ($ar ? '/ar' : '') . '/shop/', 'body' => ''];
$pages['product'] = ['path' => ($ar ? '/ar' : '') . '/product/mug/', 'body' => ''];
$pages['home'] = ['path' => $ar ? '/ar/' : '/', 'body' => ''];
// The prompt for a name and the greeting read the same name (account-hub.php).
$GLOBALS['on'] = 'edit-account'; $crumbs = ($hub . 'inner_head')();
$who = wp_get_current_user(); $who->first_name = ''; $asked = [];
foreach ([['', ''], ['Mona', ''], ['', 'Mona']] as [$own, $billing]) { $who->first_name = $own; $GLOBALS['meta'] = ['billing_first_name' => $billing, 'billing_phone' => '1']; $asked[] = [($hub . 'greeting_name')($who), str_contains(($hub . 'profile_notice')($who), 'account_first_name')]; }
$GLOBALS['meta']['billing_phone'] = ''; $pages['form']['notice'] = ($hub . 'profile_notice')($who);
// What the layer is told on an account page, on one of a customer whose phone is missing, and outside the account.
$who->first_name = 'Mona | M'; $pages['noted'] = ['path' => ($ar ? '/ar' : '') . '/noted/', 'body' => str_replace('<div class="mizzey-hub__grid">', ($hub . 'profile_notice')($who) . '<div class="mizzey-hub__grid">', $pages['typical']['body'])];
$noted = InPlaceNavigation\\config(); $GLOBALS['meta']['billing_phone'] = '1'; $config = InPlaceNavigation\\config();
$GLOBALS['in'] = false; $away = InPlaceNavigation\\config(); $GLOBALS['in'] = true; $GLOBALS['bar'] = true;
echo json_encode(['asked' => $asked, 'order' => ($hub . 'order_title')(new WC_Order()), 'crumbs' => $crumbs, 'pages' => $pages, 'config' => $config, 'noted' => $noted, 'away' => $away, 'staff' => InPlaceNavigation\\config()]); }`;
/** Each section's own word, as its link has it, and its page's own title (the Wishlist's is its name). */
const word = ( html, from ) => ( html.match( from ) || [] )[ 1 ]?.trim();
const named = ( site ) => {
	const each = ( does ) => Object.fromEntries( [ 'orders', 'edit-address', 'edit-account', 'wishlist' ].map( ( name ) => [ name, does( site.pages[ name ].body ) ] ) );
	const names = each( ( body ) => word( body, /aria-current="page"[^>]*>(?:<svg.*?<\/svg>)?\s*(?:<span[^>]*>)?([^<]+)/ ) );
	return { ...site, names, titles: { ...names, ...JSON.parse( JSON.stringify( each( ( body ) => word( body, /<h1 class="mizzey-account__title"[^>]*>([^<]+)/ ) ) ) ) } };
};
const rendered = ( lang, six = '' ) => named( JSON.parse( execFileSync( 'php', [ '-d', 'error_reporting=E_ALL&~E_DEPRECATED', '-r', RENDER, '--', lang, THEME, six ], { encoding: 'utf8', maxBuffer: 8e6 } ) ) );

// As WordPress's own runtime keeps the history: an entry that is not its own loads the page in full. An island answers a
// press only once the runtime has started it: as the page loads, or when the layer asks (render); window.woke has them.
// Rendered empty (render( null )) its element goes from the page, as the real one takes it.
const WP = `history.replaceState( { ...history.state, wpInteractivityId: 's' }, '' ); addEventListener( 'popstate', ( event ) => null !== event.state && 's' !== event.state.wpInteractivityId && location.reload() );
const run = ( f ) => f; const h = { sessionId: 's', getRegionRootFragment: ( el ) => el, toVdom: ( el ) => el, render: ( on, el ) => { el.stop?.(); el.stop = null; if ( ! on ) return el.remove(); const hear = () => ( window.woke = [ ...( window.woke || [] ), el.id || el.className ] ); el.addEventListener( 'click', hear ); el.stop = () => el.removeEventListener( 'click', hear ); }, batch: run, populateServerData() {}, parseServerData: () => ( {} ), h() {}, cloneElement() {} };
export const store = ( n, d = {} ) => ( { state: {}, actions: {}, ...d } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = run; export const getConfig = () => ( {} ); export const privateApis = () => h;
document.querySelectorAll( '[data-wp-interactive]' ).forEach( ( el ) => el.parentElement.closest( '[data-wp-interactive]' ) || h.render( el, el ) );`;
const LAYER = 'in-place-navigation';
const IMPORTS = { '@wordpress/interactivity': '/wp.js', [ LAYER ]: '/assets/js/navigation/index.js', 'mizzey-theme/going': '/assets/js/going.js', 'mizzey-theme/account-morph': '/assets/js/account-morph.js', 'mizzey-theme/account-hub': '/assets/js/account-hub.js', 'mizzey-theme/account': '/assets/js/account.js', 'mizzey-theme/phone': '/assets/js/phone.js', 'mizzey-theme/password-meter': '/assets/js/password-meter.js', 'mizzey-theme/policies': '/assets/js/policies.js' };
for ( const part of [ 'lifecycle', 'events', 'progress', 'swap', 'cache', 'prefetch', 'router' ] ) {
	IMPORTS[ `${ LAYER }/${ part }` ] = `/assets/js/navigation/${ part }.js`;
}
// What each section loads of its own, as its assets() does.
const OWN = { dashboard: {}, 'edit-address': { css: [ 'account-addresses' ], js: [ 'account-addresses' ] }, 'edit-account': { css: [ 'account-profile', 'password-meter' ], modules: [ 'phone', 'account' ] },
	orders: { css: [ 'account-orders' ] }, 'view-order': { css: [ 'account-order' ] }, wishlist: {}, empty: {}, home: {}, shop: {}, product: {}, typical: {}, noted: {}, form: { css: [ 'address-picker', 'account-addresses' ], js: [ 'address-picker' ] } };
// The pages that are not the account's: their region's class.
const PLAIN = { home: 'mizzey-home-page', shop: 'mizzey-listing-page', product: 'mizzey-product-page' };
// The room the site's own rules keep above and beside each region (theme.json's block gap, and the product page's, whose
// region stands in a wrapper of WooCommerce's), and the heights the site's own cards were measured at.
const ROOM = `body{margin:0}.wp-site-blocks{display:flex;flex-direction:column}.mizzey-header__bar{display:flow-root}:where(.wp-site-blocks)>*{margin-block:24px 0}:where(.wp-site-blocks)>:first-child{margin-block-start:0}:root :where(.is-layout-flow)>*{margin-block:24px 0}:root :where(.is-layout-flow)>:first-child{margin-block-start:0}
.mizzey-product-page{margin-block:0;padding-inline:16px}.woocommerce.product:has(>.mizzey-product-page){margin-block:0}.mizzey-product-page.mizzey-product-page>*{max-inline-size:1272px;margin:0 auto}.x-room{height:44px}.x-gallery{height:358px}
.mizzey-tabbar:not([hidden]){display:block;position:fixed;inset-inline:0;bottom:0;height:64px}@media(min-width:1024px){.mizzey-tabbar.mizzey-tabbar{display:none}.mizzey-product-page{padding-inline:84px}.x-gallery{width:732px;height:560px}}`;
// What a customer with an order, an address and saved items sees, at the heights measured on the built site (1440 and 390,
// English, then Arabic): the pass below holds the placeholders to them.
const TYPICAL = `.mizzey-addresses__card,.mizzey-hub__tile,.mizzey-order__panel,.mizzey-orders__card,.mizzey-wishlist .mizzey-card{box-sizing:border-box}
.mizzey-orders__card{position:relative;display:block;min-height:196px}.x-pictures{position:absolute;inset-inline:16px;top:88px;height:56px}.x-pictures:lang(ar){top:92px}
.mizzey-wishlist .mizzey-card{display:block;position:relative;height:328px}[data-mizzey-profile-card="news"]:lang(ar){box-sizing:border-box;min-height:230px}.x-foot{position:absolute;inset-inline:12px;bottom:12px;height:56px}.x-foot>i{position:absolute;inset-inline:0;bottom:0;height:44px}
.mizzey-hub__tile{height:377px}.mizzey-hub__tile:nth-child(2){height:136px}.mizzey-hub__tile:nth-child(3){height:116px}.mizzey-hub__tile:nth-child(4){height:204px}.mizzey-hub__tile:nth-child(5){height:236px}.mizzey-hub__sign-out{height:52px}
.mizzey-order__status{height:461px}.mizzey-order__tracking{height:117px}.mizzey-order__address{height:191px}.mizzey-order__invoice{height:121px}.mizzey-order__summary{height:308px}
${ [ [ '.mizzey-hub__tile:nth-child(4)', 205 ], [ '.mizzey-hub__tile:nth-child(5)', 216 ], [ '.mizzey-addresses__card', 276 ], [ '.mizzey-order__status', 468 ], [ '.mizzey-order__tracking', 124 ], [ '.mizzey-order__address', 204 ], [ '.mizzey-order__invoice', 124 ], [ '.mizzey-order__summary', 317 ], [ '.mizzey-orders__card', 203 ], [ '.mizzey-wishlist .mizzey-card', 330 ] ].map( ( [ part, height ] ) => `${ part }:lang(ar){height:${ height }px}` ).join( '' ) }
@media(min-width:600px){[data-mizzey-profile-card="news"]:lang(ar){min-height:0}}
@media(min-width:1024px){.mizzey-wishlist .mizzey-card{height:438px}.mizzey-wishlist .mizzey-card:lang(ar){height:440px}.x-foot{inset-inline:16px;bottom:16px;height:60px}.mizzey-hub__greeting{box-sizing:border-box;min-height:75px}.mizzey-hub__tile:nth-child(-n+2){height:345px}.mizzey-hub__tile:nth-child(n+3){height:252px}
.mizzey-order__status{height:241px}.mizzey-order__tracking{height:109px}.mizzey-order__address{height:183px}.mizzey-order__invoice{height:137px}.mizzey-order__summary{height:324px}
.mizzey-hub__tile:nth-child(n+3):lang(ar){height:232px}.mizzey-hub__tile:nth-child(-n+2):lang(ar){height:345px}
.mizzey-addresses__card:lang(ar){height:214px}.mizzey-order__status:lang(ar){height:248px}.mizzey-order__tracking:lang(ar){height:114px}.mizzey-order__address:lang(ar){height:194px}.mizzey-order__invoice:lang(ar){height:140px}.mizzey-order__summary:lang(ar){height:333px}}`;
let extra = '';
// Counts the listeners on the page and the window that are still there: one taken off, or whose signal ended, is not.
const COUNT = `window.held = new Map(); for ( const on of [ window, document ] ) { const add = on.addEventListener.bind( on ), drop = on.removeEventListener.bind( on );
on.addEventListener = ( type, does, how ) => { const key = [ on === window ? 'w' : 'd', type, !! ( how === true || how?.capture ) ].join( ' ' ); const one = { key, does }; if ( ! ( how && how.once ) ) { held.set( one, key ); how?.signal?.addEventListener( 'abort', () => held.delete( one ) ); } return add( type, does, how ); };
on.removeEventListener = ( type, does, how ) => { for ( const one of held.keys() ) if ( one.does === does && one.key.startsWith( ( on === window ? 'w ' : 'd ' ) + type ) ) { held.delete( one ); break; } return drop( type, does, how ); }; }
window.booted = Math.random();`;

// WooCommerce's own cap on the account page (woocommerce-blocktheme.css), which the page must not keep.
const WOO = '.woocommerce-account main .woocommerce{max-width:1000px}';
// WordPress's toolbar, over the pages of a signed-in member of staff, and the room it takes.
const BAR = '<style>html{margin-top:32px!important}#wpadminbar{position:fixed;top:0;inset-inline:0;height:32px}@media(max-width:782px){html{margin-top:46px!important}#wpadminbar{height:46px}}</style><div id="wpadminbar"><ul id="wp-admin-bar-root-default"><li id="wp-admin-bar-edit"><a class="ab-item" href="/wp-admin/post.php">Edit</a></li></ul><ul id="wp-admin-bar-top-secondary"></ul></div>';
/** The tab bar as header.php draws it: the Wishlist's place on its page, the Account's on the others of the account. */
const tabs = ( pages, name ) => `<a class="mizzey-tabbar__item" href="/">Home</a><a class="mizzey-tabbar__item mizzey-tabbar__wishlist" href="${ pages.wishlist.path }"${ 'wishlist' === name ? ' aria-current="page"' : '' }>Wishlist</a><a class="mizzey-tabbar__item mizzey-tabbar__account" href="${ pages.dashboard.path }"${ PLAIN[ name ] || 'wishlist' === name ? '' : ' aria-current="page"' }>Account</a>`;
const document_ = ( { pages, config, away, bar = false }, lang, name, signedIn = true, saved = 3, who = 'mona' ) => {
	const own = OWN[ name ];
	const sheet = ( file ) => `<link rel="stylesheet" id="mizzey-${ file }-css" href="/assets/css/${ file }.css">`;
	return `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${ name }</title><script>${ COUNT }</script><style>${ FACES }${ ROOM }${ WOO }${ extra }</style>
${ [ 'tokens', 'base', 'components', 'header', 'page', 'policies', 'account', 'account-hub', ...( own.css || [] ) ].map( sheet ).join( '' ) }
<script type="importmap">${ JSON.stringify( { imports: IMPORTS } ) }</script></head><body class="${ signedIn ? 'logged-in ' : '' }woocommerce-account woocommerce-page${ bar ? ' admin-bar' : '' }">${ bar ? BAR : '' }
<div class="wp-site-blocks"><header><div class="mizzey-header mizzey-header--form-${ { home: 'home', product: 'compact' }[ name ] || 'listing' }"><div class="mizzey-header__bar">${ 'product' === name ? '<button type="button" class="mizzey-button mizzey-button--icon mizzey-header__search-toggle" aria-label="Search"></button>' : '' }<div class="mizzey-header__search">Search</div></div><nav class="mizzey-header__nav"></nav>${ 'home' === name ? '<nav class="mizzey-header__chips"><ul><li><a class="mizzey-chip" href="/shop/">Shop</a></li></ul></nav>' : '' }<div class="mizzey-header__drawer"><button type="button" id="x-all" hidden data-wp-interactive="x">All categories</button></div></div><a href="/">Mizzey</a> <a id="menu-profile" href="${ pages[ 'edit-account' ].path }">Profile</a>
<nav hidden>${ signedIn ? `<span class="mizzey-header__account-who"><span class="mizzey-header__account-email" data-who="${ who }">${ who }@example.com</span></span><a class="mizzey-header__account-item" href="${ pages.orders.path }"><svg class="mizzey-icon mizzey-icon--bag"></svg><span class="mizzey-header__account-label">Orders</span>${ 'mona' === who ? '<span class="mizzey-header__account-hint">3 on the way</span>' : '' }</a>` : '' }<a class="mizzey-header__account-item" href="${ pages.wishlist.path }"><svg class="mizzey-icon mizzey-icon--heart"></svg><span class="mizzey-header__account-label">Wishlist</span><span class="mizzey-header__account-hint"><bdi aria-hidden="true">${ saved || '' }</bdi></span></a></nav>${ 'product' === name ? '' : '<nav class="mizzey-tabbar" data-wp-interactive="x">' + tabs( pages, name ) + '</nav><section class="mizzey-categories" id="mizzey-categories" hidden data-wp-interactive="x"></section>' }<dialog id="mizzey-mini-cart"></dialog></header>
${ 'product' === name ? `<div class="wp-block-group woocommerce product is-layout-flow"><main class="wp-block-group ${ PLAIN[ name ] } is-layout-flow"><div class="x-room"></div><div><div class="x-gallery"></div></div><h1>Home</h1></main></div>` : PLAIN[ name ] ? `<main class="wp-block-group ${ PLAIN[ name ] } is-layout-flow" style="margin-top:0"><h1>Home</h1></main>` : `<main class="entry-content mizzey-page wp-block-post-content is-layout-flow"><div class="woocommerce">${ signedIn ? pages[ name ].body : '<div class="mizzey-auth" id="sign-in-card"><h1>Sign in</h1></div>' }</div></main>` }<footer>Footer</footer></div>
<script type="application/json" id="wp-script-module-data-${ LAYER }">${ JSON.stringify( PLAIN[ name ] && ! bar && away || config ) }</script>
${ ( own.js || [] ).map( ( file ) => `<script src="/assets/js/${ file }.js" defer></script>` ).join( '' ) }
<script src="/assets/js/account-hub.js" defer></script>
<script type="module" src="/assets/js/navigation/index.js"></script><script type="module" src="/assets/js/navigation/router.js"></script><script type="module" src="/start.js"></script>
${ ( own.modules || [] ).map( ( id ) => `<script type="module" id="mizzey-theme/${ id }-js-module" src="${ IMPORTS[ 'mizzey-theme/' + id ] }"></script>` ).join( '' ) }</body></html>`;
};
// The store's own letters, so that a title takes the lines it takes on the site.
const FACES = JSON.parse( fs.readFileSync( path.join( THEME, 'theme.json' ), 'utf8' ) ).settings.typography.fontFamilies.flatMap( ( family ) => family.fontFace || [] ).map( ( face ) => `@font-face{font-family:"${ face.fontFamily }";font-weight:${ face.fontWeight };src:url("${ [].concat( face.src )[ 0 ].replace( 'file:.', '' ) }")${ face.unicodeRange ? ';unicode-range:' + face.unicodeRange : '' }}` ).join( '' );
const PILLS = '.mizzey-account-nav__links';
const CONTENT = { 'edit-address': '.mizzey-addresses__list', 'edit-account': '[data-mizzey-profile]', dashboard: '.mizzey-hub__grid' };

/** The page's own parts and its assets, for the checks below; `page( name, route )` answers a page of the store. */
const serve = ( context, page ) => context.route( '**/*', async ( route ) => {
	const { pathname } = new URL( route.request().url() );
	const script = { '/wp.js': WP, '/start.js': `import { start } from 'mizzey-theme/going'; start( () => {} );` }[ pathname ];
	const file = path.join( THEME, pathname );
	if ( script || pathname.startsWith( '/assets/' ) ) return route.fulfill( script || fs.existsSync( file ) ? { contentType: script || pathname.endsWith( '.js' ) ? 'text/javascript' : pathname.endsWith( '.css' ) ? 'text/css' : 'application/octet-stream', body: script || fs.readFileSync( file ) } : { status: 404, body: '' } );
	return page( pathname, route );
} );
const html_ = ( route, body ) => route.fulfill( { contentType: 'text/html; charset=utf-8', headers: { 'cache-control': 'no-store, private' }, body } ).catch( () => {} );

/** An address form keeps what is typed when only the part after # changes, and a field put right loses its error. */
async function forms( { pw, launch }, sites ) {
	const site = sites.en;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		let asked = 0;
		await serve( context, ( pathname, route ) => {
			if ( 'POST' === route.request().method() ) return route.fulfill( { contentType: 'application/json', body: JSON.stringify( { ok: false, missing: false, url: ORIGIN + site.pages[ 'edit-address' ].path, html: site.pages.form.refused, title: 'form', document_title: 'form' } ) } );
			asked++;
			return html_( route, document_( site, 'en', route.request().url().includes( 'address_view=' ) ? 'form' : 'edit-address' ) );
		} );
		const tab = await context.newPage();
		const said = [];
		tab.on( 'console', ( line ) => 'error' === line.type() && said.push( line.text() ) );
		tab.on( 'pageerror', ( error ) => said.push( error.message ) );
		await tab.goto( ORIGIN + site.pages[ 'edit-address' ].path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 400 );
		await tab.click( '.mizzey-addresses [data-address-nav]' );
		await tab.waitForSelector( '[data-address-form]' );
		await tab.fill( '#mizzey-address-first_name', 'Salma' );
		for ( const hash of [ '#main', 'back', 'forward', '#other', 'back', 'back', 'forward', 'forward' ] ) {
			const before = asked;
			await tab.focus( '#mizzey-address-first_name' );
			if ( hash.startsWith( '#' ) ) await tab.evaluate( ( to ) => { const skip = document.createElement( 'a' ); skip.href = to; document.querySelector( 'header' ).append( skip ); skip.click(); }, hash ); else await tab.evaluate( ( by ) => history.go( by ), 'back' === hash ? -1 : 1 );
			await tab.waitForTimeout( 500 );
			await tab.waitForLoadState();
			assert.deepEqual( await tab.evaluate( () => [ document.querySelector( '#mizzey-address-first_name' )?.value, document.activeElement.id ] ), [ 'Salma', 'mizzey-address-first_name' ], `${ engine }: the form stays as it was typed, and its focus (${ hash })` );
			assert.equal( asked, before, `${ engine }: nothing is asked for` );
		}
		console.log( `ok - ${ engine }: a change after # leaves an address form alone` );

		await tab.click( '[data-address-form] [type="submit"]' );
		await tab.waitForSelector( '#mizzey-address-phone[aria-invalid="true"]' );
		const state = ( key ) => tab.evaluate( ( name ) => { const field = document.querySelector( `[data-field="${ name }"]` ); return [ field.classList.contains( 'is-error' ), field.querySelector( '.mizzey-field__control' ).getAttribute( 'aria-invalid' ), !! field.querySelector( '.mizzey-field__status, [role="alert"]' ), field.querySelector( '[id$="-message"]' ).textContent ]; }, key );
		const helper = 'For the courier, on the day of delivery.';
		await tab.fill( '#mizzey-address-phone', '10 1699' );
		await tab.press( '#mizzey-address-phone', 'Tab' );
		assert.equal( ( await state( 'phone' ) )[ 1 ], 'true', `${ engine }: half a number is not put right yet` );
		await tab.fill( '#mizzey-address-phone', '10 1699 9700' );
		await tab.fill( '#mizzey-address-first_name', 'Salma' );
		await tab.press( '#mizzey-address-first_name', 'Tab' );
		assert.deepEqual( [ await state( 'phone' ), await state( 'first_name' ) ], [ [ false, null, false, helper ], [ false, null, false, '' ] ], `${ engine }: a field put right loses its error` );
		assert.deepEqual( said, [], `${ engine }: the console stays clean` );
		console.log( `ok - ${ engine }: a refused field put right loses its error, and the phone its helper back` );
		await browser.close();
	}
}

/** Every way into and across the account, both widths and languages: each part lands where its bone was drawn. */
async function measure( { pw, launch }, sites ) {
	const browser = await pw.chromium.launch( launch );
	const wrong = [];
	extra = TYPICAL;
	const BONE = '.mizzey-nav-skeleton__';
	const nav = [ [ 'member', BONE + 'member', '.mizzey-account-nav > :first-child' ], [ 'pills', BONE + 'pills', PILLS, 'top' ] ];
	nav.push( ...[ 1, 2, 3, 4, 5, 6 ].map( ( n ) => [ `pill ${ n }`, `${ BONE }pill:nth-child(${ n })`, `${ PILLS } li:nth-child(${ n } of :not([hidden]))`, 'wide' ] ) );
	const heading = [ 'title', BONE + 'account-title', '.mizzey-account__title', 'start' ];
	const list = [ [ 'banner', BONE + 'banner', '.mizzey-wishlist__banner' ], [ 'title', BONE + 'banner-title', '.mizzey-wishlist__title', 'text' ], [ 'first card', BONE + 'card', '.mizzey-wishlist__item > .mizzey-card', 'place' ], [ 'second card', BONE + 'card:nth-child(2)', '.mizzey-wishlist__item:nth-child(2) > .mizzey-card', 'place' ], [ 'foot', BONE + 'foot', '.x-foot', 'near' ], [ 'Move to cart', BONE + 'foot > ' + BONE + 'price', '.x-foot > i', 'near' ] ];
	const parts = {
		dashboard: [ [ 'member', BONE + 'hub-head ' + BONE + 'member', '.mizzey-hub__head > :first-child' ], [ 'pills', BONE + 'pills', PILLS, 'top' ], [ 'title', BONE + 'account-title', '.mizzey-hub__title', 'words' ], [ 'grid', BONE + 'hub', '.mizzey-hub__grid', 'near' ],
			[ 'greeting', BONE + 'greeting', '.mizzey-hub__greeting', 'near' ], ...[ 1, 2, 3, 4, 5, 6 ].map( ( n ) => [ `tile ${ n }`, `${ BONE }hub > :nth-child(${ n })`, `.mizzey-hub__grid > :nth-child(${ n })`, 'near' ] ) ],
		orders: [ heading, [ 'card', BONE + 'order-card', '.mizzey-orders__card', 'place' ], [ 'pictures', BONE + 'pictures', '.x-pictures', 'near' ] ],
		'edit-address': [ heading, [ 'card', BONE + 'address-card', '.mizzey-addresses__card', 'lines' ], [ 'Add', BONE + 'addresses > ' + BONE + 'action', '.mizzey-addresses [data-address-nav]', 'wide' ] ],
		'edit-account': [ heading, [ 'Personal', BONE + 'profile-card', '[data-mizzey-profile-card="details"]' ], [ 'Sign-in', BONE + 'profile-card--signin', '[data-mizzey-profile-card="signin"]' ], [ 'Emails', BONE + 'profile-card--news', '[data-mizzey-profile-card="news"]' ], [ 'Password', BONE + 'profile-card--short', '[data-mizzey-profile-card="password"]' ],
			[ 'pair', BONE + 'pair', '.mizzey-profile__names', 'near' ], ...[ 1, 2 ].map( ( n ) => [ `field ${ n }`, `${ BONE }pair > :nth-child(${ n })`, `.mizzey-profile__names > :nth-child(${ n }) .mizzey-field__box`, 'near' ] ) ],
		wishlist: list,
		empty: [ [ 'empty card', BONE + 'blank', '.mizzey-wishlist__empty', 'place' ] ],
		product: [ [ 'gallery', BONE + 'gallery', '.x-gallery' ] ],
		'view-order': [ heading, [ 'panel', BONE + 'order-panel', '.mizzey-order__panel', 'place' ], ...[ 'status', 'tracking', 'address', 'invoice', 'summary' ].map( ( one ) => [ one, `${ BONE }order-panel--${ 'summary' === one ? 'totals' : one }`, `.mizzey-order__${ one }`, 'near' ] ) ],
	};
	parts.noted = [ ...parts.dashboard, [ 'note', BONE + 'note', '.mizzey-hub__note-card .mizzey-notice', 'near' ] ];
	// `words`: where the words themselves are drawn, for a title whose own box is wider.
	const box = ( tab, query, words ) => tab.evaluate( ( [ q, inside ] ) => { const el = [ ...document.querySelectorAll( q ) ].find( ( one ) => one.getClientRects().length ); if ( ! el ) return null; const range = document.createRange(); range.selectNodeContents( el ); const b = ( inside ? range : el ).getBoundingClientRect(); return { top: Math.round( b.top + scrollY ), left: Math.round( b.left ), width: Math.round( b.width ), height: Math.round( b.height ), right: Math.round( b.right ) }; }, [ query, words ] );
	// `staff`: with WordPress's toolbar. `six`: one item saved for later, so its link, the fifth of the six, is wider by its number. The
	// settings of an account page are from before it was saved: the row on screen is what counts there, and outside the
	// account the settings that page was printed with (FR-026).
	const profile = [ 'home', 'orders', 'wishlist' ].map( ( from ) => [ from, 'edit-account' ] );
	const saved6 = [ [ 'home', 'dashboard' ], [ 'home', 'orders' ], [ 'orders', 'dashboard' ], [ 'dashboard', 'edit-account' ], [ 'orders', 'view-order' ] ];
	const six = {};
	for ( const lang of [ 'en', 'ar' ] ) six[ lang ] = { ...rendered( lang, 'six' ), config: sites[ lang ].config };
	await Promise.all( [ [ 'en', 1440 ], [ 'en', 390 ], [ 'ar', 1440 ], [ 'ar', 390 ], ...[ 'en', 'ar' ].flatMap( ( lang ) => [ [ lang, 768, 'staff', profile ], ...[ 390, 768, 1440 ].map( ( width ) => [ lang, width, 'six', saved6 ] ) ] ) ].map( async ( [ lang, width, kind = '', only ] ) => {
		const site = { staff: { ...sites[ lang ], config: sites[ lang ].staff, bar: true }, six: six[ lang ] }[ kind ] || sites[ lang ];
		const context = await browser.newContext( { viewport: { width, height: 900 } } );
		// The answer is held until the placeholder has been read, however busy the machine is.
		let saved = 3, noted = false, held = null, answer = () => {};
		await context.route( '**/*', async ( route ) => {
			const { pathname } = new URL( route.request().url() );
			const script = { '/wp.js': WP, '/start.js': `import { start } from 'mizzey-theme/going'; start( () => {} );` }[ pathname ];
			const file = path.join( THEME, pathname );
			if ( script || pathname.startsWith( '/assets/' ) ) return route.fulfill( script || fs.existsSync( file ) ? { contentType: script || pathname.endsWith( '.js' ) ? 'text/javascript' : pathname.endsWith( '.css' ) ? 'text/css' : 'application/octet-stream', body: script || fs.readFileSync( file ) } : { status: 404, body: '' } );
			let name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
			if ( ! name ) return route.fulfill( { status: 404, contentType: 'text/html', body: '' } );
			if ( 'wishlist' === name && ! saved ) name = 'empty';
			if ( 'dashboard' === name ) name = noted ? 'noted' : 'typical';
			'document' !== route.request().resourceType() && await held;
			return route.fulfill( { contentType: 'text/html; charset=utf-8', headers: { 'cache-control': 'no-store, private' }, body: document_( noted ? { ...site, config: site.noted } : site, lang, name, true, saved ) } ).catch( () => {} );
		} );
		for ( const [ from, to ] of only || [ ...[ 'home', 'dashboard', 'shop', 'product' ].flatMap( ( start ) => Object.keys( parts ).filter( ( end ) => ! [ start, 'noted' ].includes( end ) ).map( ( end ) => [ start, end ] ) ),
			[ 'orders', 'dashboard' ], [ 'orders', 'view-order' ], [ 'view-order', 'orders' ], [ 'orders', 'wishlist' ], [ 'orders', 'empty' ], [ 'orders', 'edit-account' ], [ 'orders', 'edit-address' ], [ 'wishlist', 'orders' ], [ 'wishlist', 'edit-account' ], [ 'wishlist', 'edit-address' ], [ 'empty', 'orders' ], [ 'orders', 'noted' ], [ 'edit-address', 'orders' ], [ 'edit-account', 'orders' ], [ 'edit-account', 'wishlist' ], [ 'dashboard', 'wishlist' ] ] ) {
			const label = `${ lang } ${ width }${ kind && ' ' + kind } ${ from } to ${ to }`;
			const page = { empty: 'wishlist', noted: 'dashboard' }[ to ] || to;
			noted = 'noted' === to;
			saved = 'empty' === to || 'empty' === from ? 0 : 3;
			answer();
			held = null;
			const tab = await context.newPage();
			await tab.goto( ORIGIN + ( 'empty' === from ? site.pages.wishlist.path : site.pages[ from ].path ) );
			await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			held = new Promise( ( done ) => { answer = done; } );
			await tab.evaluate( ( [ href, title ] ) => { const link = document.createElement( 'a' ); link.href = href; title && ( link.dataset.title = title ); link.id = 'go'; link.textContent = 'go'; link.style = 'position:fixed;top:0;left:0;z-index:99'; document.querySelector( 'header' ).append( link ); }, [ site.pages[ page ].path, 'view-order' === page ? site.order : '' ] );
			// Between two sections the head names the new one as the link is pressed, at the place it has (FR-025).
			const heads = () => tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-account__crumbs [aria-current], .mizzey-account__head h1' ) ].map( ( el ) => [ el.textContent.trim(), Math.round( el.getBoundingClientRect().top ), Math.round( el.getBoundingClientRect().height ), Math.round( 'rtl' === document.dir ? el.getBoundingClientRect().right : el.getBoundingClientRect().left ) ] ) );
			const before = await heads();
			// The head's words follow the pressed look by a frame (going.js).
			await tab.evaluate( () => new Promise( ( done ) => { document.querySelector( '#go' ).click(); requestAnimationFrame( () => setTimeout( () => requestAnimationFrame( () => setTimeout( done, 20 ) ) ) ); } ) );
			const [ pressed, inner ] = [ await heads(), ! PLAIN[ from ] && ! [ from, page ].includes( 'dashboard' ) && 'view-order' !== to && 'view-order' !== from ];
			// The Wishlist's title stands elsewhere, so there the H1 keeps its words until the placeholder is here.
			// The breadcrumb has the section's name and the H1 its page's title, which takes the lines it needs (Profile's has two on a phone in Arabic).
			const longer = 'ar' === lang && 390 === width && 'edit-account' === page;
			if ( inner && JSON.stringify( pressed ) !== JSON.stringify( before.map( ( [ old, top, height, start ], i ) => [ i ? ( 'wishlist' === page ? old : site.titles[ page ] ) : site.names[ page ], top, i && longer ? 2 * height : height, start ] ) ) ) wrong.push( `${ label }: the head at the press ${ JSON.stringify( pressed ) }, before it ${ JSON.stringify( before ) }` );
			if ( ! await tab.waitForSelector( '.mizzey-nav-skeleton', { timeout: 8000, state: 'attached' } ).catch( () => null ) ) { wrong.push( `${ label }: no placeholder` ); await tab.close(); continue; }
			await tab.waitForTimeout( 300 );
			const whole = ! await tab.locator( '.mizzey-nav-skeleton--panel' ).count();
			// Between two account pages the real card and links stay, so only what follows them has bones: all of it as far
			// from where it lands as its first part, which `kept` measures (FR-026, Known limits).
			const stays = !! await tab.locator( '.mizzey-nav-skeleton--kept' ).count();
			if ( stays !== ( whole && ! PLAIN[ from ] && ! PLAIN[ to ] ) ) wrong.push( `${ label }: the real card and links ${ stays ? '' : 'do not ' }stay` );
			// A whole page holds a bone's place for the Wishlist's title, and the panel its words.
			const links = await tab.evaluate( ( row ) => [ ...document.querySelectorAll( row + ', .mizzey-nav-skeleton__pills' ) ].filter( ( one ) => one.getClientRects().length ).map( ( one ) => [ ...one.querySelectorAll( 'a, i' ) ].filter( ( link ) => link.getClientRects().length ).length ), PILLS );
			if ( ( ! links.length && 'product' !== to ) || links.some( ( count ) => count !== 6 ) ) wrong.push( `${ label }: ${ links } links in the row` );
			const looked = [ ...( whole && ! [ 'dashboard', 'noted', 'product' ].includes( to ) ? nav : whole && 'dashboard' === to ? nav.slice( 2 ) : [] ), ...parts[ to ] ].filter( ( [ , , , how ] ) => ! whole || 'text' !== how ).filter( ( [ name ] ) => ! stays || ! /^(member|pill|title|greeting)/.test( name ) );
			const drawn = [];
			for ( const [ , bone, there, how ] of looked ) drawn.push( await box( tab, bone, 'text' === how ) || ( whole ? null : await box( tab, '.mizzey-account__head h1' ) && there === '.mizzey-account__title' && await box( tab, there ) ) );
			const cards = await tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-nav-skeleton__card, .mizzey-nav-skeleton__banner' ) ].filter( ( one ) => one.getClientRects().length ).length );
			const titles = await tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-account__head h1, .mizzey-nav-skeleton__account-title, .mizzey-nav-skeleton__banner-title' ) ].filter( ( one ) => one.getClientRects().length && 'hidden' !== getComputedStyle( one ).visibility ).map( ( one ) => one.textContent.trim() ) );
			// Real words are cut by nothing: not by their own bar's round corners, nor by a part around them. A grey bar is round.
			const cut = await tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-nav-skeleton__account-title, .mizzey-nav-skeleton__banner-title' ) ].filter( ( one ) => one.getClientRects().length && one.textContent.trim() ).map( ( one ) => {
				const [ look, grey ] = [ getComputedStyle( one ), 'rgba(0, 0, 0, 0)' === getComputedStyle( one ).color ];
				const clips = []; for ( let el = one; el && ! el.matches( '.mizzey-nav-skeleton' ); el = el.parentElement ) 'visible' !== getComputedStyle( el ).overflow && clips.push( el.className );
				return grey ? ( parseFloat( look.borderRadius ) > 0 ? '' : 'the grey bar has no round corners' ) : '0px' !== look.borderRadius || clips.length ? `"${ one.textContent.trim() }" is cut (radius ${ look.borderRadius }, ${ clips.length } clipping)` : '';
			} ).filter( Boolean ) );
			cut.length && wrong.push( `${ label }: ${ cut }` );
			const footer = await box( tab, 'footer' );
			// Between account pages the title is the words it lands as; from outside it is grey like the rest, as large as they are.
			const greets = ( PLAIN[ from ] ? 'wishlist' !== page && ! PLAIN[ to ] : [ 'dashboard', 'noted', 'view-order' ].includes( to ) ) && await tab.evaluate( () => { const el = document.querySelector( '.mizzey-nav-skeleton__account-title' ); return [ el.textContent, getComputedStyle( el ).color, getComputedStyle( el ).backgroundColor, getComputedStyle( el ).font ]; } );
			if ( 'empty' === to && cards ) wrong.push( `${ label }: ${ cards } cards drawn for a wishlist with nothing in it` );
			if ( inner && 'empty' !== to && ( 1 !== titles.length || titles[ 0 ] !== site.titles[ page ] ) ) wrong.push( `${ label }: the titles while it waits: ${ titles.join( ', ' ) || 'none' }` );
			// The head's title has the size it lands at from the press on: Profile's is its own on a phone.
			const type = () => tab.evaluate( () => { const { fontSize, fontWeight, letterSpacing } = getComputedStyle( document.querySelector( '.mizzey-account__head h1' ) ); return [ fontSize, fontWeight, letterSpacing ].join( ' ' ); } );
			const size = inner && 'wishlist' !== page && ! PLAIN[ to ] && ! [ 'wishlist', 'empty' ].includes( from ) && await type();
			answer();
			await tab.waitForFunction( () => ! document.querySelector( '.mizzey-nav-skeleton' ), null, { timeout: 8000 } );
			await tab.waitForTimeout( 350 );
			if ( size && size !== await type() ) wrong.push( `${ label }: the head's title is ${ size } while it waits and lands ${ await type() }` );
			if ( greets ) {
				const landed = await tab.evaluate( () => { const el = document.querySelector( '.mizzey-hub__title, .mizzey-account__title' ); return [ el.textContent, getComputedStyle( el ).color, 'rgba(0, 0, 0, 0)', getComputedStyle( el ).font ]; } );
				if ( PLAIN[ from ] ) [ landed[ 1 ], landed[ 2 ] ] = [ 'rgba(0, 0, 0, 0)', 'rgba(0, 0, 0, 0)' === greets[ 2 ] ? 'a grey bar' : greets[ 2 ] ];
				if ( greets.join() !== landed.join() ) wrong.push( `${ label }: the title while it waits ${ greets }, real ${ landed }` );
			}
			// The end of the page too, where its length is known: a list's cards are counted on the account's own pages.
			const end = await box( tab, 'footer' );
			const [ one, landed ] = [ stays && drawn[ 0 ], stays && await box( tab, looked[ 0 ][ 2 ] ) ];
			const shift = one && landed ? one.top - landed.top : 0;
			if ( ! ( PLAIN[ from ] && [ 'orders', 'edit-address' ].includes( to ) ) && ! [ 'wishlist', 'empty', 'product' ].includes( to ) && Math.abs( footer.top - end.top - shift ) > 4 ) wrong.push( `${ label }: the footer ${ footer.top }, real ${ end.top }` );
			for ( const [ at, [ name, , there, how = 'box' ] ] of looked.entries() ) {
				const real = await box( tab, there, 'text' === how );
				const bone = drawn[ at ];
				if ( ! bone || ! real ) { wrong.push( `${ label }: ${ name } ${ bone ? 'is not on the page' : 'has no bone' }` ); continue; }
				const near = 4;
				const start = 'ar' === lang ? 'right' : 'left';
				const sides = { lines: [ 'top', 'left', 'width', 'height' ], box: [ 'top', 'left', 'width', 'height' ], place: [ 'top', 'left', 'width' ], start: [ 'top', start ], top: [ 'top' ], height: [ 'height' ], near: [ 'top', 'left', 'width', 'height' ], wide: [ 'left', 'width', 'height' ], words: [ 'top', start, 'height' ], text: [ 'top', start, 'height' ] }[ how ];
				for ( const side of sides ) if ( Math.abs( bone[ side ] - real[ side ] - ( 'top' === side ? shift : 0 ) ) > ( 'wide' === how || [ 'top', 'height' ].includes( side ) ? near : 1 ) ) wrong.push( `${ label }: ${ name } ${ side } ${ bone[ side ] }, real ${ real[ side ] }` );
			}
			await tab.close();
		}
		await context.close();
	} ) );
	await browser.close();
	extra = '';
	assert.deepEqual( wrong, [], wrong.join( '\n' ) );
	console.log( 'ok - every part of the account lands where its placeholder was, 390, 768 and 1440, both directions, and with an item saved for later' );
}

/** The header becomes the next page's: the chips row and the form of the bar go and come, and what a script did stays. */
async function header( { pw, launch }, sites ) {
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const [ lang, staff ] of [ [ 'en' ], [ 'ar' ], [ 'en', true ] ] ) {
			const site = staff ? { ...sites[ lang ], config: sites[ lang ].staff, bar: true } : sites[ lang ];
			const label = `${ engine } ${ lang }${ staff ? ' with the toolbar' : '' }`;
			const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true } );
			let held = null, answer = () => {};
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				'document' !== route.request().resourceType() && await held;
				return name ? html_( route, document_( site, lang, name ) ) : route.fulfill( { status: 404, body: '' } );
			} );
			const tab = await context.newPage();
			// The form, what of it is on screen, and where the header ends: what a shopper sees of it.
			const look = () => tab.evaluate( () => { const el = document.querySelector( '.mizzey-header' ); const seen = ( part ) => !! el.querySelector( part )?.getClientRects().length;
				return { form: [ ...el.classList ].find( ( one ) => one.includes( '--form-' ) ), seen: [ 'search', 'search-toggle', 'chips' ].filter( ( part ) => seen( '.mizzey-header__' + part ) ).join( ' ' ), height: Math.round( el.getBoundingClientRect().height ),
					main: Math.round( document.querySelector( 'main' ).getBoundingClientRect().top + scrollY ), tabs: !! document.querySelector( '.mizzey-tabbar' )?.getClientRects().length, panels: document.querySelectorAll( '#mizzey-categories' ).length }; } );
			const open = async ( name ) => { answer(); held = null; await tab.goto( ORIGIN + site.pages[ name ].path ); await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState ); await tab.waitForTimeout( 300 ); return look(); };
			/** To a page in place: the header while its placeholder shows, and once it has landed. */
			const go = async ( name ) => {
				held = new Promise( ( done ) => { answer = done; } );
				await tab.evaluate( ( href ) => { const link = document.createElement( 'a' ); link.href = href; document.querySelector( 'header' ).append( link ); link.click(); link.remove(); }, site.pages[ name ].path );
				await tab.waitForSelector( '.mizzey-nav-skeleton', { state: 'attached' } );
				const waiting = await look();
				answer();
				await tab.waitForFunction( ( title ) => document.title === title && ! document.querySelector( '.mizzey-nav-skeleton' ), name );
				await tab.waitForTimeout( 500 );
				return { waiting, landed: await look() };
			};
			/** The parts outside the region that answer a press: a control of the header, the tab bar, Categories. */
			const alive = () => tab.evaluate( () => { window.woke = []; document.querySelectorAll( '#x-all, .mizzey-tabbar, .mizzey-categories' ).forEach( ( el ) => el.dispatchEvent( new MouseEvent( 'click' ) ) ); return window.woke; } );
			const ALL = [ 'x-all', 'mizzey-tabbar', 'mizzey-categories' ];
			const seen = ( { seen: what, height } ) => ( { what, height } );
			const full = {};
			for ( const name of [ 'edit-account', 'home', 'product' ] ) full[ name ] = await open( name );
			assert.deepEqual( Object.values( full ).map( ( one ) => one.seen ), [ 'search', 'search chips', 'search-toggle' ], `${ label }: three forms` );

			// Home, then an account page, and Back.
			await open( 'home' );
			await tab.evaluate( () => { const el = document.querySelector( '.mizzey-header' ); el.classList.add( 'is-bound' ); window.kept = [ el, el.querySelector( '.mizzey-header__bar' ), document.querySelector( '.mizzey-tabbar' ), document.querySelector( '#wpadminbar' ) ]; } );
			assert.deepEqual( await alive(), ALL, `${ label }: they answer on a full load` );
			let trip = await go( 'edit-account' );
			assert.deepEqual( seen( trip.waiting ), seen( full[ 'edit-account' ] ), `${ label }: the header is the account's while the placeholder shows` );
			assert.deepEqual( trip.landed, full[ 'edit-account' ], `${ label }: the account has the header a full load draws` );
			assert.ok( await tab.evaluate( () => kept[ 0 ] === document.querySelector( '.mizzey-header' ) && kept[ 2 ] === document.querySelector( '.mizzey-tabbar' ) && kept[ 3 ] === document.querySelector( '#wpadminbar' ) ), `${ label }: the header, the tab bar and the toolbar are the same ones` );
			assert.deepEqual( await alive(), ALL, `${ label }: and still answer a press after the change` );
			held = null;
			await tab.goBack();
			await tab.waitForSelector( '.mizzey-home-page' );
			await tab.waitForTimeout( 300 );
			assert.deepEqual( await look(), full.home, `${ label }: Back brings the home page's header, chips and all` );
			assert.ok( await tab.evaluate( () => { const el = document.querySelector( '.mizzey-header' ); return el === window.kept[ 0 ] && el.firstElementChild === window.kept[ 1 ] && el.classList.contains( 'is-bound' ); } ), `${ label }: the header itself was kept` );

			// Home, then a product: this header has no search control to show, so it keeps the search row, without the chips.
			trip = await go( 'product' );
			assert.deepEqual( seen( trip.landed ), seen( full[ 'edit-account' ] ), `${ label }: a product after the home page has no chips` );
			assert.deepEqual( [ trip.landed.main - trip.landed.height, trip.landed.tabs ], [ full.product.main - full.product.height, false ], `${ label }: it starts right under the header, with no tab bar, as a full load draws it` );
			assert.deepEqual( seen( trip.waiting ), seen( trip.landed ), `${ label }: nor while its placeholder shows` );
			assert.deepEqual( ( await go( 'home' ) ).landed, full.home, `${ label }: the home page has its chips again` );

			// A product first: its header has the control, which goes and comes with the form.
			await open( 'product' );
			assert.deepEqual( await alive(), [ 'x-all' ], `${ label }: a product is printed with no tab bar` );
			assert.deepEqual( ( await go( 'home' ) ).landed, full.home, `${ label }: from a product, the home page's header` );
			assert.deepEqual( ( await alive() ).sort(), [ ...ALL ].sort(), `${ label }: the tab bar and Categories it brought answer a press` );
			trip = await go( 'product' );
			assert.deepEqual( trip.landed, { ...full.product, panels: 1 }, `${ label }: a product has its own header again` );
			assert.deepEqual( seen( trip.waiting ), seen( full.product ), `${ label }: also over its placeholder, from the home page` );
			trip = await go( 'edit-account' );
			assert.deepEqual( trip.landed, full[ 'edit-account' ], `${ label }: from a product, the account's header` );
			assert.deepEqual( seen( trip.waiting ), seen( full[ 'edit-account' ] ), `${ label }: also over its placeholder, from a product` );
			assert.deepEqual( seen( ( await go( 'product' ) ).waiting ), seen( full.product ), `${ label }: and a product's, from the account` );
			await go( 'home' );
			held = null;
			await tab.goBack();
			await tab.waitForSelector( '.mizzey-product-page' );
			await tab.waitForTimeout( 300 );
			assert.deepEqual( await look(), { ...full.product, panels: 1 }, `${ label }: Back to a product brings its search control` );
			await context.close();
			console.log( `ok - ${ label }: the header is the next page's, and is never replaced` );
		}
		await browser.close();
	}
}

/** Back with the answer still on its way, then a link to a part of the page: the page Back asked for is the one shown. */
async function parts( { pw, launch }, sites ) {
	const site = sites.en;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		let held = null, answer = () => {};
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			'document' !== route.request().resourceType() && await held;
			return name ? html_( route, document_( site, 'en', name ) ) : route.fulfill( { status: 404, body: '' } );
		} );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages.orders.path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 400 );
		await tab.click( '#menu-profile' );
		await tab.waitForSelector( '[data-mizzey-profile]' );
		await tab.waitForTimeout( 500 );
		held = new Promise( ( done ) => { answer = done; } );
		await tab.goBack();
		await tab.waitForTimeout( 100 );
		await tab.evaluate( () => { const skip = document.createElement( 'a' ); skip.href = '#skipto'; document.querySelector( 'header' ).append( skip ); skip.click(); } );
		await tab.waitForTimeout( 200 );
		answer();
		await tab.waitForTimeout( 1500 );
		assert.deepEqual( await tab.evaluate( () => [ location.pathname, document.title, !! document.querySelector( '.mizzey-orders' ), !! document.querySelector( '[data-mizzey-profile]' ) ] ), [ site.pages.orders.path, 'orders', true, false ], `${ engine }: the page at the address is the page on screen` );
		await browser.close();
		console.log( `ok - ${ engine }: a link to a part of the page never stops a Back on its way` );
	}
}

/**
 * A tap while the landing is still drawn (Chromium's view transition covers the page) reaches the link under the finger.
 * The landing is from outside the account: between two account pages no view transition is drawn (spec 086, FR-006).
 */
async function taps( { pw, launch }, sites ) {
	const browser = await pw.chromium.launch( launch );
	const site = sites.en;
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
	await serve( context, ( pathname, route ) => {
		const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
		return name ? html_( route, document_( site, 'en', name ) ) : route.fulfill( { status: 404, body: '' } );
	} );
	const tab = await context.newPage();
	const errors = [];
	tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
	// A link in the place of each page's own, and the clicks it gets; the time the page landed.
	const start = async () => {
		await tab.goto( ORIGIN + site.pages.home.path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 500 );
		await tab.evaluate( ( href ) => { const link = document.createElement( 'a' ); link.href = href; link.id = 'under'; link.style = 'position:fixed;inset:300px 0 auto 0;height:80px;z-index:99;background:#fff'; link.addEventListener( 'click', ( event ) => ( window.got = [ ...( window.got || [] ), [ event.pointerType, event.detail ] ] ) ); document.querySelector( 'header' ).append( link );
			window.drawn = () => document.getAnimations().some( ( one ) => one.effect?.pseudoElement?.includes( 'view-transition' ) && 'running' === one.playState ); }, site.pages.wishlist.path );
		await tab.evaluate( ( href ) => { const link = Object.assign( document.createElement( 'a' ), { href } ); document.querySelector( 'header' ).append( link ); link.click(); link.remove(); }, site.pages[ 'edit-account' ].path );
		await tab.waitForFunction( () => document.querySelector( '[data-mizzey-profile]' ) && drawn(), null, { polling: 'raf', timeout: 8000 } );
	};
	// The old page is off the screen: what the finger comes down on is the new one.
	const visible = () => tab.waitForFunction( () => ! document.getAnimations().some( ( one ) => '::view-transition-old(root)' === one.effect?.pseudoElement && 'running' === one.playState ), null, { polling: 'raf' } );
	await start();
	await visible();
	assert.equal( await tab.evaluate( () => drawn() ), true, 'the landing is still drawn when the finger comes down' );
	await tab.touchscreen.tap( 195, 340 );
	await tab.waitForFunction( () => 'wishlist' === document.title, null, { timeout: 4000 } ).catch( () => {} );
	assert.deepEqual( await tab.evaluate( () => [ document.title, window.got ] ), [ 'wishlist', [ [ 'touch', 1 ] ] ], 'the link tapped once the new page shows acts, once' );
	// After the landing a tap is the browser's own, and a tap on nothing does nothing.
	await tab.waitForTimeout( 800 );
	await tab.evaluate( () => { window.got = []; document.querySelector( '#under' ).href = '#here'; } );
	await tab.touchscreen.tap( 195, 340 );
	await tab.waitForTimeout( 200 );
	assert.equal( await tab.evaluate( () => got.length ), 1, 'a later tap acts once' );
	await start();
	await visible();
	await tab.touchscreen.tap( 4, 740 );
	await tab.waitForTimeout( 600 );
	assert.deepEqual( await tab.evaluate( () => [ document.title, window.got ] ), [ 'edit-account', undefined ], 'a tap on no link presses none' );
	// The mouse stays as it was: it does not cut the drawing short.
	await start();
	await tab.mouse.move( 4, 740 );
	await tab.mouse.down();
	await tab.mouse.up();
	assert.equal( await tab.evaluate( () => drawn() ), true, 'a mouse press leaves the landing drawn' );
	// A button under the finger is never pressed for it: what it does cannot be taken back.
	const buttoned = () => tab.evaluate( () => { const act = document.createElement( 'button' ); act.textContent = 'Remove'; act.style = 'position:fixed;inset:300px 0 auto 0;height:80px;z-index:100'; act.addEventListener( 'click', () => ( window.acted = ( window.acted || 0 ) + 1 ) ); document.querySelector( 'header' ).append( act ); } );
	await start();
	await buttoned();
	await visible();
	await tab.touchscreen.tap( 195, 340 );
	await tab.waitForTimeout( 600 );
	assert.deepEqual( await tab.evaluate( () => [ window.acted, drawn() ] ), [ undefined, false ], 'a tap during the landing presses no button' );
	await tab.touchscreen.tap( 195, 340 );
	await tab.waitForTimeout( 100 );
	assert.equal( await tab.evaluate( () => window.acted ), 1, 'after it, the button is pressed as always' );
	// A touch that gives no click (held, or drawn over a part that does not scroll): the next tap is a new one, and presses the button it is on.
	const finger = await context.newCDPSession( tab );
	const touch = ( type, x = 195, y = 340 ) => finger.send( 'Input.dispatchTouchEvent', { type, touchPoints: 'touchEnd' === type ? [] : [ { x, y } ] } );
	await start();
	await tab.evaluate( () => { document.documentElement.style.touchAction = 'none'; window.acted = 0; window.downs = []; addEventListener( 'pointerdown', ( event ) => window.downs.push( event.timeStamp ), true ); } );
	await buttoned();
	await visible();
	await touch( 'touchStart' );
	await touch( 'touchMove', 195, 400 );
	// Still before it lifts: after a throw the browser gives the next tap no click.
	await tab.waitForTimeout( 200 );
	await touch( 'touchMove', 195, 401 );
	await touch( 'touchEnd' );
	await tab.waitForTimeout( 300 );
	await touch( 'touchStart' );
	await touch( 'touchEnd' );
	await tab.waitForTimeout( 100 );
	const [ before, after ] = await tab.evaluate( () => window.downs );
	assert.ok( after - before < 1000, `the tap comes soon after the first touch (${ after - before } ms)` );
	assert.equal( await tab.evaluate( () => window.acted ), 1, 'a tap after a touch without a click during the landing presses the button' );
	assert.deepEqual( errors, [], 'no script error' );
	await browser.close();
	console.log( 'ok - chromium: a tap while the landing is drawn reaches the link under it, once, and no button' );

	// Two taps at one point, the first on a link: the second is the same press, whatever stands there by then. The
	// store's own buttons act on the finger's lift (early-taps.js) and, on an iPhone, through a switch (haptics.js).
	const FIX = 'style="position:fixed;margin:0;inset:300px 0 auto 0;height:80px;z-index:99;background:#fff"';
	const WISHLIST = site.pages.wishlist.path, ADDRESSES = site.pages[ 'edit-address' ].path;
	const UNDER = {
		button: `<button ${ FIX } onclick="acted++">Remove</button>`,
		a: `<a ${ FIX } href="${ WISHLIST }">Wishlist</a>`,
		early: `<button type="button" data-wp-on--click="x" ${ FIX } onclick="acted++">Buy now</button>`,
		iphone: `<button type="button" data-wp-on--click="x" class="mizzey-buy__wish" ${ FIX } onclick="acted++">Save</button>`,
	};
	// As inc/performance.php prints it: first in the head, its comment and whitespace taken out.
	const early = read( 'js/early-taps.js' ).replace( /^\s*\/\*\*[\s\S]*?\*\//, '' ).replace( /\s+/g, ' ' ).replace( /\s*([(){};,=:!&|<>?+\-])\s*/g, '$1' ).trim();
	const HEAD = `<script>${ early }</script><script>window.acted=0;document.documentElement.dataset.mizzeyReady='';let first=0;addEventListener('click',(event)=>{first||=event.timeStamp;},true);addEventListener('pointerdown',(event)=>{window.gap=first&&event.timeStamp-first;},true);</script>`;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const other = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		let slow = 0, late = 0, full = 0;
		const cases = [
			...[ 'button', 'a', 'early' ].flatMap( ( what ) => [ 80, 150, 250, 900 ].map( ( gap ) => ( { what, gap } ) ) ),
			...[ 80, 150, 250, 900 ].map( ( gap ) => ( { what: 'early', gap, reducedMotion: 'reduce' } ) ),
			...[ [ 'swap', 'haptics' ], [ 'haptics', 'swap' ] ].flatMap( ( order ) => [ 200, 270, 900 ].map( ( gap ) => ( { what: 'iphone', gap, order } ) ) ),
			...[ 'no-preference', 'reduce' ].flatMap( ( reducedMotion ) => [ { what: 'below', gap: 90, reducedMotion }, { what: 'key', gap: 0, reducedMotion } ] ),
		];
		while ( cases.length ) {
			const { what, gap, order = [], reducedMotion = 'no-preference' } = cases[ 0 ];
			const own = await other.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, reducedMotion } );
			await serve( own, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
				if ( ! name ) return route.fulfill( { status: 404, body: '' } );
				// The old page still shows when the finger comes down on its other link.
				if ( 'below' === what && 'edit-address' === name ) await new Promise( ( done ) => setTimeout( done, 700 ) );
				const under = 'orders' !== name ? UNDER[ what ] || UNDER.early : 'below' === what
					? `<a ${ FIX.replace( '80px', '50px' ) } href="${ ADDRESSES }">Addresses</a><a ${ FIX.replace( '300px', '350px' ) } href="${ WISHLIST }">Wishlist</a>`
					: `<a ${ FIX } href="${ ADDRESSES }">Go</a>`;
				return html_( route, document_( site, 'en', name ).replace( /<head[^>]*>/, ( open ) => open + HEAD ).replace( /<main[^>]*>/, ( open ) => open + under ) );
			} );
			const page = await own.newPage();
			await page.goto( ORIGIN + site.pages.orders.path );
			await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			await page.waitForTimeout( 600 );
			// Both come after the page, in either order: each hears the finger first in one of them.
			await page.evaluate( async ( names ) => { window.mizzeyHaptics = { vibrate: null, hasSwitch: true }; for ( const name of names ) await import( `/assets/js/${ 'swap' === name ? 'navigation/' : '' }${ name }.js` ); }, order );
			// Through the browser's own protocol in Chromium: Playwright's tap adds its own waits.
			const cdp = 'chromium' === engine && await own.newCDPSession( page );
			const tap = async ( y = 340 ) => { if ( ! cdp ) return page.touchscreen.tap( 195, y ); await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x: 195, y } ] } ); await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } ); };
			const landed = () => page.waitForFunction( () => 'orders' !== document.title && 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 10000 } );
			if ( 'key' === what ) {
				// A finger down on the new page that gives no click, then Enter on its button.
				const down = page.evaluate( () => new Promise( ( done ) => { const look = () => { const at = document.querySelector( 'button[data-wp-on--click="x"]' ); if ( ! at ) return requestAnimationFrame( look ); at.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, pointerType: 'touch', isPrimary: true, clientX: 195, clientY: 340 } ) ); setTimeout( () => { at.focus(); done(); }, 50 ); }; look(); } ) );
				await tap();
				// Ended by a full load of the page, which is counted below.
				await down.catch( () => {} );
				await page.keyboard.press( 'Enter' );
			} else {
				await tap();
				await page.waitForTimeout( 900 === gap ? gap : gap - 4 * late );
				// The later tap is one on the page that landed, however long this machine takes.
				900 === gap && await landed();
				await tap( 'below' === what ? 360 : 340 );
			}
			await landed();
			// Longer than the wait after which haptics.js presses for the finger itself.
			await page.waitForTimeout( 800 );
			// A busy machine sent the second tap too late to be a double tap: that pair again, a few times, each a little sooner.
			const [ real, carried ] = await page.evaluate( () => [ window.gap, !! document.querySelector( '.mizzey-buy__wish > .mizzey-touch-switch' ) ] );
			assert.equal( carried, order.length > 0, 'the iPhone button carries its switch' );
			// No first tap heard by this document: the change's request failed on that machine and the page loaded in full, before
			// the second tap (0) or after both (nothing). Neither says what a double tap does. That pair again too, by the same count.
			const anew = ! real;
			if ( ( gap < 300 && real >= 300 ) || anew ) {
				assert.ok( ++slow < 10, `${ engine }: the test's double taps come in time, on a page changed in place (${ anew ? 'loaded in full' : real + ' ms' })` );
				anew ? full++ : late++;
				await own.close();
				continue;
			}
			late = 0;
			cases.shift();
			const wanted = { below: [ 'wishlist', 0 ], key: [ 'edit-address', 1 ] }[ what ] || ( 900 === gap ? [ 'a' === what ? 'wishlist' : 'edit-address', 'a' === what ? 0 : 1 ] : [ 'edit-address', 0 ] );
			assert.deepEqual( await page.evaluate( () => [ document.title, window.acted ] ), wanted, `${ engine }, motion ${ reducedMotion }: ${ [ what, ...order ].join( ' ' ) } under the second tap, ${ gap } ms (${ Math.round( real ) }) after the first` );
			await own.close();
		}
		await other.close();
		console.log( `ok - ${ engine }: a double tap presses nothing on the page it opened, a later tap, a key and another link do (${ full } pairs met a full load and were made again)` );
	}
}

/** What a refused save answers (FR-027), from AddressForm.php itself: its own PHP process, its neighbours stood in for. */
async function refusals() {
	const php = `namespace MizzeySite\\Account { class AddressBook { const FIELDS = ['first_name']; public static function all($u) { return []; } public static function refresh(...$a) { return true; } public static function edit(...$a) { return true; } public static function delete(...$a) { return new \\WP_Error('mizzey_address_missing', 'Gone', ['status' => 404]); } public static function makeDefault(...$a) { return new \\WP_Error('odd', 'Odd'); }
		public static function add($u, $input) { return new \\WP_Error('fields', 'Check the fields', ['status' => 400] + ('' === $input['first_name'] ? ['fields' => ['first_name' => 'Enter your first name.']] : [])); } } }
	namespace { define('ABSPATH', '/'); class WP_Error { public function __construct(public $code, public $words, public $data = null) {} public function get_error_data() { return $this->data; } public function get_error_code() { return $this->code; } public function get_error_message() { return $this->words; } }
	class Answered extends \\Exception {} function is_wp_error($v) { return $v instanceof WP_Error; } function __($t) { return $t; } function is_account_page() { return true; } function is_wc_endpoint_url($e) { return true; } function nocache_headers() {} function is_user_logged_in() { return true; } function get_current_user_id() { return 7; }
	function wp_unslash($v) { return $v; } function sanitize_text_field($v) { return $v; } function wp_verify_nonce($n) { return 'good' === $n; } function apply_filters($h, $v) { return $v; } function wc_get_account_endpoint_url($e) { return '/' . $e . '/'; }
	function wp_send_json($data, $status) { $GLOBALS['answers'][] = [$status, $data['ok']]; throw new Answered(); }
	require $argv[1]; $_SERVER['HTTP_ACCEPT'] = 'application/json';
	foreach ([['add', '', 'good'], ['unknown', '', 'good'], ['', '', 'good'], ['add', 'Mona', 'good'], ['default', '', 'good'], ['delete', '', 'good'], ['add', '', 'old'], ['edit', 'Mona', 'good']] as [$action, $name, $nonce]) { $_POST = ['mizzey_address_action' => $action, 'first_name' => $name, '_wpnonce' => $nonce]; try { MizzeySite\\Account\\AddressForm::handle(); } catch (Answered) {} }
	echo json_encode($GLOBALS['answers']); }`;
	const [ fields, unknown, none, other, bare, missing, session, saved ] = JSON.parse( execFileSync( 'php', [ '-r', php, '--', path.resolve( THEME, '../mizzey-site/src/Account/AddressForm.php' ) ], { encoding: 'utf8' } ) );
	assert.deepEqual( fields, [ 200, false ], 'fields to put right are an answer' );
	assert.deepEqual( [ unknown, none ], [ [ 400, false ], [ 400, false ] ], 'an unknown action is still refused with 400' );
	assert.deepEqual( [ other, bare ], [ [ 400, false ], [ 400, false ] ], 'so is an error with no field to put right, with or without a status' );
	assert.deepEqual( [ missing, session, saved ], [ [ 404, false ], [ 403, false ], [ 200, true ] ], 'the others keep theirs' );
	console.log( 'ok - an address save refused for its fields answers 200, any other refusal its own status' );
}

/** WebKit draws the arrival on the region itself: from the first frame it shows, and nothing moves down after. */
async function arrival( { pw }, sites ) {
	const browser = await pw.webkit.launch();
	for ( const lang of [ 'en', 'ar' ] ) for ( const width of [ 390, 1440 ] ) for ( const [ from, wait ] of [ [ 'orders', 0 ], [ 'orders', 120 ], [ 'orders', 180 ], [ 'orders', 240 ], [ 'orders', 900 ], [ 'dashboard', 900 ], [ 'shop', 900 ] ] ) {
		const site = sites[ lang ];
		const context = await browser.newContext( { viewport: { width, height: 844 }, hasTouch: 390 === width, isMobile: 390 === width } );
		// A slow phone: the new page's own scripts take longer than a frame (below), and the page itself, the second time,
		// long enough for its placeholder.
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			if ( 'edit-account' === name ) await new Promise( ( done ) => setTimeout( done, wait ) );
			return name ? html_( route, document_( site, lang, name ) ) : route.fulfill( { status: 404, body: '' } );
		} );
		await context.route( /phone|password-meter/, async ( route ) => { await new Promise( ( done ) => setTimeout( done, 150 ) ); return route.fallback(); } );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages[ from ].path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 500 );
		await tab.evaluate( () => {
			window.frames_ = [];
			window.drawn = [];
			// How much of a part shows (0 when it is not there), with every box around it; and where the row of links stands.
			const ink = ( el ) => { let shows = el ? 1 : 0; for ( ; el; el = el.parentElement ) shows *= 'none' === getComputedStyle( el ).display ? 0 : getComputedStyle( el ).opacity; return shows; };
			const row = ( query ) => { const all = [ ...document.querySelectorAll( query ) ].filter( ( one ) => one.getClientRects().length ); return all.length ? all.map( ( el ) => Math.round( el.getBoundingClientRect().left ) ) : null; };
			const see = () => {
				const card = document.querySelector( '[data-mizzey-profile-card]' );
				const [ bones, page ] = [ ink( document.querySelector( '.mizzey-nav-skeleton' ) ), ink( card ) ];
				if ( bones || card ) drawn.push( { ink: Math.round( 100 * ( 1 - ( 1 - bones ) * ( 1 - page ) ) ) / 100, landed: !! card, bone: row( '.mizzey-nav-skeleton__pill' ), link: row( '.mizzey-account-nav__links li' ) } );
				window.stood ||= !! document.querySelector( '.mizzey-nav-skeleton' );
				// How much of it shows, and where: its own opacity and every one around it.
				if ( card ) { let shows = 1; for ( let el = card; el; el = el.parentElement ) shows *= getComputedStyle( el ).opacity; frames_.push( [ Math.round( card.getBoundingClientRect().top * 10 ) / 10, Math.round( shows * 100 ) / 100 ] ); }
				requestAnimationFrame( see );
			};
			see();
			document.querySelector( '#menu-profile' ).click();
		} );
		await tab.waitForFunction( () => frames_.length > 5 && 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 8000 } );
		await tab.waitForTimeout( 700 );
		const [ frames, stood, drawn ] = await tab.evaluate( () => [ frames_, !! window.stood, window.drawn ] );
		const label = `${ lang } ${ width } from ${ from }, answered after ${ wait } ms`;
		// FR-026: no frame without a placeholder or a page, and the row of links lands where it stays, and stood.
		// From the Overview too, where the links travel first: the placeholder stays until the page comes in (spec 086, FR-010).
		if ( stood ) assert.ok( drawn.every( ( one ) => one.ink >= 0.05 ), `${ label }: a frame shows neither: ${ JSON.stringify( drawn.map( ( one ) => one.ink ) ) }` );
		// Nor is it built in a page that is already fading, to go with it and then show again.
		assert.ok( drawn.every( ( one ) => one.landed || 1 === one.ink ), `${ label }: the placeholder fades with the page left: ${ JSON.stringify( drawn.map( ( one ) => one.ink ) ) }` );
		const pills = drawn.filter( ( one ) => one.landed ).map( ( one ) => one.link );
		const rows = pills.map( ( [ first ] ) => first );
		// From the Overview, and from a section where its current link is cut or out of view (spec 086, FR-016), it goes to
		// where that link shows whole: one way, never back.
		const back = rows.some( ( left, i ) => i && ( left - rows[ i - 1 ] ) * ( rows.at( -1 ) - rows[ 0 ] ) < 0 );
		assert.ok( 'shop' !== from ? ! back : rows.every( ( left ) => left === rows.at( -1 ) ), `${ label }: the row of links moves after the landing: ${ JSON.stringify( rows ) }` );
		// Every one of the placeholder's links stands where the page's own then stands (spec 086, FR-016).
		assert.ok( drawn.every( ( one ) => null === one.bone || ( one.bone.length === pills.at( -1 ).length && one.bone.every( ( left, i ) => Math.abs( left - pills.at( -1 )[ i ] ) <= 1 ) ) ), `${ label }: the placeholder's links stand off the real ones: ${ JSON.stringify( [ [ ...new Set( drawn.map( ( one ) => String( one.bone ) ) ) ], pills.at( -1 ) ] ) }` );
		assert.equal( drawn.some( ( one ) => null !== one.bone ), 'shop' === from, `${ label }: the placeholder has links only where the page left has none` );
		const [ rest ] = frames.at( -1 );
		assert.ok( stood || wait < 300, `${ label }: a slow page has its placeholder` );
		// Not lower than that: the first frame that is sampled can come late in it on a busy machine.
		assert.ok( frames[ 0 ][ 1 ] < 1, `${ label }: the page is drawn in from its first frame: ${ JSON.stringify( frames.slice( 0, 12 ) ) }` );
		assert.equal( frames.at( -1 )[ 1 ], 1, `${ label }: and shows in full` );
		// Standing still before the way starts it is drawn at a hundredth, so that the browser has its layer ready (spec 086, FR-007).
		assert.ok( frames.every( ( [ top, shows ], i ) => ! i || ( top <= frames[ i - 1 ][ 0 ] && shows >= frames[ i - 1 ][ 1 ] - 0.011 ) ), `${ label }: nothing moves down or fades after it shows: ${ JSON.stringify( frames ) }` );
		if ( stood ) assert.ok( frames.every( ( [ top ] ) => top === rest ), `${ label }: nothing moves at all: ${ JSON.stringify( frames ) }` );
		await context.close();
	}
	// The header has the landed page's form from its first frame, while the placeholder still goes over it (FR-026).
	for ( const lang of [ 'en', 'ar' ] ) for ( const from of [ 'orders', 'shop' ] ) {
		const site = sites[ lang ];
		const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			if ( 'home' === name ) await new Promise( ( done ) => setTimeout( done, 800 ) );
			return name ? html_( route, document_( site, lang, name ) ) : route.fulfill( { status: 404, body: '' } );
		} );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages[ from ].path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 500 );
		const [ frames, stood ] = await tab.evaluate( ( href ) => new Promise( ( done ) => {
			const frames = [];
			let stood = false, last = 0;
			const see = () => {
				stood ||= !! document.querySelector( '.mizzey-nav-skeleton' );
				if ( document.querySelector( '.mizzey-home-page' ) ) {
					last ||= performance.now();
					frames.push( [ '.mizzey-home-page h1', '.mizzey-header' ].map( ( query ) => { const box = document.querySelector( query ).getBoundingClientRect(); return Math.round( query.endsWith( 'h1' ) ? box.top : box.bottom ); } ) );
				}
				last && performance.now() - last > 900 ? done( [ frames, stood ] ) : requestAnimationFrame( see );
			};
			see();
			const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'go' } );
			document.querySelector( 'header' ).append( link );
			link.click();
			link.remove();
		} ), site.pages.home.path );
		assert.ok( stood, `${ lang } ${ from } to home: a slow page has its placeholder` );
		// The page rises by nothing where a placeholder stood, so every frame is the last one.
		assert.ok( frames.every( ( one ) => String( one ) === String( frames.at( -1 ) ) ), `${ lang } ${ from } to home: the title and the header stand still from the first frame: ${ [ ...new Set( frames.map( String ) ) ].join( ' then ' ) }` );
		await context.close();
	}
	await browser.close();
	console.log( 'ok - webkit: a page is drawn in from its first frame, and stands still where its placeholder stood' );
}

/** A page that is in takes no placeholder over it, however long its own scripts take, and its heading gets the focus (FR-025). */
async function late( { pw, launch }, sites ) {
	const site = sites.en;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true } );
		await serve( context, ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			// The Overview here has a script of its own to wait for, as the site's has.
			const page = name && document_( site, 'en', name );
			return name ? html_( route, 'dashboard' === name ? page.replace( '</body>', '<script type="module" src="/assets/js/phone.js"></script></body>' ) : page ) : route.fulfill( { status: 404, body: '' } );
		} );
		// Its scripts, not its styles, held well past the wait before a placeholder (300 ms), which the answer is inside.
		await context.route( /(phone|password-meter)\.js$/, async ( route ) => { await new Promise( ( done ) => setTimeout( done, 500 ) ); return route.fallback(); } );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages.orders.path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 500 );
		for ( const name of [ 'dashboard', 'edit-account' ] ) {
			await tab.evaluate( ( content ) => {
				window.over = 0;
				new MutationObserver( () => { over += document.querySelector( content ) && document.querySelector( '.mizzey-nav-skeleton' ) ? 1 : 0; } ).observe( document.body, { childList: true, subtree: true } );
			}, CONTENT[ name ] );
			await tab.locator( `${ PILLS } a[href="${ ORIGIN + site.pages[ name ].path }"]` ).first().tap();
			await tab.waitForFunction( ( content ) => document.querySelector( content ) && 'ready' === document.documentElement.dataset.navigationState, CONTENT[ name ], { timeout: 8000 } );
			assert.deepEqual( await tab.evaluate( () => [ over, document.activeElement.matches( 'main h1' ) ] ), [ 0, true ], `${ engine } ${ name }: no placeholder over the page that is in, and the focus on its heading` );
		}
		await browser.close();
	}
	console.log( 'ok - a page whose scripts are slow keeps its place on screen, its heading focused' );
}

/**
 * A link that leaves the account in full keeps the store's page transition and says nothing in the console, for a shopper
 * and for staff with the toolbar (FR-025). The cart is served as the store prints it: the theme's opt-in first in the
 * head, a style printed inline, then base.css, which arrives late.
 */
const HEAD = `define('ABSPATH', 'x'); $hooks = [];
function add_action($name, $run, $at = 10) { if ('wp_head' === $name) { $GLOBALS['hooks'][$at][] = $run; } }
function add_filter() {} function has_action() { return false; } function get_theme_file_path($file) { return $GLOBALS['argv'][1] . '/' . $file; }
function wp_print_inline_script_tag($script, $with = []) { echo '<script id="' . $with['id'] . '">' . $script . '</script>'; }
require $argv[1] . '/inc/performance.php'; ksort($hooks);
foreach ($hooks as $at => $runs) { foreach ($at <= 0 ? $runs : [] as $run) { $run(); } }`;
async function leaving( { pw, launch }, sites ) {
	const site = sites.en;
	const browser = await pw.chromium.launch( launch );
	// What the theme prints first in the head, from its own wp_head callback: the opt-in, before any other style.
	const early = execFileSync( 'php', [ '-r', HEAD, '--', THEME ], { encoding: 'utf8' } );
	const [ style, other ] = [ '@view-transition', /<style|rel="?'?stylesheet/g ].map( ( what ) => ( 'string' === typeof what ? early.indexOf( what ) : [ ...early.matchAll( what ) ].map( ( { index } ) => index ) ) );
	assert.ok( style > 0 && 1 === other.filter( ( at ) => at < style ).length, `the head opens with the page transition's opt-in, before any other style: ${ early.slice( 0, 120 ) }` );
	const to = '/cart/';
	for ( const who of [ 'shopper', 'staff' ] ) for ( const first of [ 'orders', 'edit-address' ] ) for ( const wait of [ 0, 450 ] ) {
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		const said = [];
		context.on( 'console', ( line ) => 'error' === line.type() && said.push( line.text() ) );
		context.on( 'weberror', ( one ) => said.push( one.error().message ) );
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			const leaves = to === pathname;
			leaves && await new Promise( ( done ) => setTimeout( done, wait ) );
			return name ? html_( route, document_( 'staff' === who ? { ...site, config: site.staff, bar: true } : site, 'en', name ).replace( '<head>', '<head>' + early ) ) : html_( route, leaves ? `<!doctype html><title>left</title><head>${ early }<style>img{contain-intrinsic-size:auto}</style><link rel="stylesheet" href="/assets/css/tokens.css"><link rel="stylesheet" href="/assets/css/base.css"></head><body>${ 'staff' === who ? '<div id="wpadminbar">toolbar</div>' : '' }<main><h1>Cart</h1></main></body>` : '' );
		} );
		await context.route( '**/base.css', async ( route ) => {
			await new Promise( ( done ) => setTimeout( done, 150 ) );
			return route.fallback();
		} );
		await context.addInitScript( () => addEventListener( 'pagereveal', ( event ) => { window.__moved = !! event.viewTransition; } ) );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages[ first ].path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 400 );
		if ( 'orders' !== first ) {
			await tab.click( `${ PILLS } a[href="${ ORIGIN + site.pages.orders.path }"]` );
			await tab.waitForFunction( () => 'orders' === document.title && 'ready' === document.documentElement.dataset.navigationState );
			await tab.waitForTimeout( 500 );
		}
		await tab.evaluate( ( href ) => { const link = document.createElement( 'a' ); link.href = href; link.id = 'go'; link.textContent = 'go'; document.querySelector( 'header' ).append( link ); }, to );
		await tab.click( '#go' );
		await tab.waitForFunction( () => 'left' === document.title );
		await tab.waitForTimeout( 700 );
		assert.deepEqual( said, [], `${ who }, ${ first } to ${ to } after ${ wait } ms: the console stays clean` );
		assert.equal( await tab.evaluate( () => window.__moved ), true, `${ who }, ${ first } to ${ to } after ${ wait } ms: the page transition is kept` );
		await context.close();
	}
	await browser.close();
	console.log( 'ok - a link that leaves the account in full keeps the page transition and a clean console, for a shopper and for staff' );
}

/**
 * FR-025, the owner's comment of 23 December 2026: between account pages the member card and the links on screen stay
 * real, where they stand, in every frame until the landing; only what changes shows a placeholder. `kept` reads each frame.
 * From the landing on, between the Overview and a section they travel to their new place (spec 086, FR-006 to FR-010, held
 * by `morph`): the links stay real throughout, and the card is there or its copy is. Between two sections they stand still.
 */
/**
 * A service in front of the site that rewrites a page (Cloudflare hides each email address, and a script puts it back,
 * which a fetched page never runs): the same customer's sections still change in place. Without the header's mark of
 * whose page it is, a page may load in full once and then stays: it never loads itself again and again (seen on a
 * phone, 25 December 2026, on the Wishlist after a product and Back).
 */
async function rewritten( { pw, launch }, sites ) {
	const hidden = ( body ) => body.replace( />([\w.]+@example\.com)</g, ( all, email ) => `><span class="hidden-email" data-real="${ Buffer.from( email ).toString( 'base64' ) }">[email\u00a0protected]</span><` )
		.replace( '</body>', '<script defer src="/put-back.js"></script></body>' );
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of [ 'en', 'ar' ] ) for ( const marked of [ true, false ] ) {
			const site = sites[ lang ];
			const label = `${ engine } ${ lang }, ${ marked ? 'with' : 'without' } the mark`;
			const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
			let loads = 0;
			await serve( context, async ( pathname, route ) => {
				if ( '/put-back.js' === pathname ) return route.fulfill( { contentType: 'text/javascript', body: `document.querySelectorAll( '.hidden-email' ).forEach( ( el ) => el.replaceWith( atob( el.dataset.real ) ) );` } );
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				if ( ! name ) return html_( route, '<!doctype html><title>left</title><p>Left</p>' );
				loads += 'document' === route.request().resourceType();
				const body = hidden( document_( site, lang, name ) );
				return html_( route, marked ? body : body.replace( / data-who="\w+"/, '' ) );
			} );
			const tab = await context.newPage();
			const calm = async ( most, what ) => {
				await tab.waitForTimeout( 2500 );
				assert.ok( loads <= most, `${ label }: ${ what }, ${ loads } full loads, at most ${ most }` );
			};
			await tab.goto( ORIGIN + site.pages.wishlist.path );
			await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			await tab.waitForTimeout( 400 );
			if ( marked ) {
				loads = 0;
				await tab.locator( `${ PILLS } a[href="${ ORIGIN + site.pages.orders.path }"]` ).tap();
				await tab.waitForFunction( () => 'orders' === document.title );
				await tab.goBack();
				await tab.waitForFunction( () => 'wishlist' === document.title );
				await calm( 0, 'to a section and Back' );
			}
			loads = 0;
			await tab.reload();
			await calm( 1, 'loaded again' );
			await tab.goto( ORIGIN + '/left/' );
			loads = 0;
			await tab.goBack();
			await calm( marked ? 1 : 2, 'Back from a page that loaded in full' );
			await context.close();
		}
		await browser.close();
	}
	console.log( 'ok - behind a service that rewrites email addresses the account changes in place, and no page loads itself again and again' );
}

async function kept( { pw, launch }, sites ) {
	const wrong = [];
	const first = { dashboard: [ 'hub', '.mizzey-hub__grid' ], orders: [ 'order-card', '.mizzey-orders__card' ], 'edit-account': [ 'profile-card', '.mizzey-profile__card' ], 'view-order': [ 'order-panel', '.mizzey-order__panel' ], wishlist: [ 'banner', '.mizzey-wishlist__banner' ] };
	extra = TYPICAL;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const width of [ 390, 1440 ] ) {
			const site = sites[ lang ];
			const context = await browser.newContext( { viewport: { width, height: 900 } } );
			let held = null, answer = () => {};
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
				'document' !== route.request().resourceType() && await held;
				return name ? html_( route, document_( site, lang, 'dashboard' === name ? 'typical' : name ) ).catch( () => {} ) : route.fulfill( { status: 404, body: '' } );
			} );
			wrong.push( ...await filled( context, site, `${ engine } ${ lang } ${ width }`, 390 === width, () => { held = new Promise( ( done ) => { answer = done; } ); }, () => { held = null; answer(); } ) );
			for ( const [ from, to ] of [ [ 'dashboard', 'orders' ], [ 'orders', 'dashboard' ], [ 'dashboard', 'edit-account' ], [ 'edit-account', 'dashboard' ], [ 'dashboard', 'wishlist' ], [ 'orders', 'view-order' ], [ 'view-order', 'orders' ], [ 'dashboard', 'view-order' ] ] ) {
				const label = `${ engine } ${ lang } ${ width } ${ from } to ${ to }`;
				held = null;
				const tab = await context.newPage();
				// The loading state's own stylesheet comes late, long after the wait: the line and the word do not wait for it.
				const late = 'orders dashboard' === `${ from } ${ to }`;
				if ( late ) await tab.route( '**/navigation.css*', async ( route ) => { await new Promise( ( done ) => setTimeout( done, 2000 ) ); await route.fallback(); } );
				await tab.goto( ORIGIN + site.pages[ from ].path, late ? { waitUntil: 'commit' } : {} );
				await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
				await tab.waitForTimeout( 300 );
				held = new Promise( ( done ) => { answer = done; } );
				await tab.evaluate( ( [ href, title, there ] ) => {
					window.seen = [];
					const shown = ( query ) => [ ...document.querySelectorAll( query ) ].filter( ( one ) => one.getClientRects().length );
					const box = ( el ) => { const b = el.getBoundingClientRect(); return [ b.top + scrollY, b.left, b.width, b.height ].map( Math.round ).join(); };
					const ink = ( el ) => { let shows = 'hidden' === getComputedStyle( el ).visibility ? 0 : 1; for ( ; el; el = el.parentElement ) shows *= getComputedStyle( el ).opacity; return shows; };
					// The browser's own page change would fade the card and the links with the page.
					window.faded = 0;
					const { startViewTransition } = Document.prototype;
					startViewTransition && ( Document.prototype.startViewTransition = function ( ...how ) { window.faded++; return startViewTransition.apply( this, how ); } );
					const see = () => {
						const real = shown( '.mizzey-account:not( .mizzey-account-morph ) .mizzey-auth__member, .mizzey-account-nav__links' );
						seen.push( { landed: ! window.old.isConnected, bones: !! document.querySelector( '.mizzey-nav-skeleton' ), real: real.map( box ).join( ' ' ), ink: Math.min( ...real.map( ink ) ), links: Math.min( ...shown( '.mizzey-account-nav__links' ).map( ink ) ), copy: shown( '.mizzey-account-morph .mizzey-auth__member' ).length, count: real.length, fake: shown( '.mizzey-nav-skeleton__member, .mizzey-nav-skeleton__pills' ).length,
							parts: Object.fromEntries( [ ...document.querySelectorAll( '.mizzey-nav-skeleton *' ) ].map( ( el, i ) => [ i + ' ' + el.className.split( ' ' )[ 0 ].slice( 22 ), el.getClientRects().length && 'hidden' !== getComputedStyle( el ).visibility && box( el ) ] ).filter( ( [ , at ] ) => at ) ) } );
						requestAnimationFrame( see );
					};
					window.old = document.querySelector( '.mizzey-account' );
					see();
					const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'go' } );
					title && ( link.dataset.title = title );
					document.querySelector( 'header' ).append( link );
					link.click();
					link.remove();
				}, [ site.pages[ to ].path, 'view-order' === to ? site.order : '' ] );
				if ( late ) {
					await tab.waitForTimeout( 550 );
					const line = await tab.evaluate( () => [ document.documentElement.classList.contains( 'mizzey-nav' ), document.getElementById( 'navigation-status' )?.textContent, !! document.querySelector( '.mizzey-nav-skeleton' ) ] );
					if ( String( line ) !== String( [ true, site.config.progress.label, false ] ) ) wrong.push( `${ label }: without the stylesheet the line, the word and the placeholder are ${ JSON.stringify( line ) }` );
				}
				await tab.waitForSelector( '.mizzey-nav-skeleton', { timeout: 8000 } );
				await tab.waitForTimeout( 250 );
				const top = ( query ) => tab.evaluate( ( q ) => { const el = [ ...document.querySelectorAll( q ) ].find( ( one ) => one.getClientRects().length ); return el ? Math.round( el.getBoundingClientRect().top + scrollY ) : null; }, query );
				const bone = await top( `.mizzey-nav-skeleton__${ first[ to ][ 0 ] }` );
				const greets = await tab.evaluate( () => document.querySelector( '.mizzey-nav-skeleton__greeting > :first-child' )?.textContent );
				const under = await tab.evaluate( () => document.querySelector( '.mizzey-nav-skeleton' ).getBoundingClientRect().top - [ ...document.querySelectorAll( '.mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length )?.getBoundingClientRect().bottom );
				if ( process.env.SHOTS ) await tab.screenshot( { path: path.join( process.env.SHOTS, label.replaceAll( ' ', '-' ) + '.png' ) } );
				answer();
				await tab.waitForFunction( () => ! window.old.isConnected && ! document.querySelector( '.mizzey-nav-skeleton' ) && 'ready' === document.documentElement.dataset.navigationState, null, { timeout: 8000 } );
				await tab.waitForTimeout( 'dashboard' === from || 'dashboard' === to ? 900 : 500 );
				const real = await top( first[ to ][ 1 ] );
				const frames = await tab.evaluate( () => seen );
				if ( 'dashboard' === to && greets !== await tab.evaluate( () => document.querySelector( '.mizzey-hub__title' ).textContent ) ) wrong.push( `${ label }: the placeholder greets with "${ greets }"` );
				const [ before, after ] = [ frames.filter( ( one ) => ! one.landed ), frames.filter( ( one ) => one.landed ) ];
				if ( process.argv.includes( '--print' ) ) console.log( `# ${ label }: first part ${ bone }, lands at ${ real } (${ bone - real }); the card and links from ${ before[ 0 ].real } to ${ after.at( -1 ).real }` );
				if ( ! before.some( ( one ) => one.bones ) ) wrong.push( `${ label }: no placeholder` );
				if ( frames.some( ( one ) => one.fake ) ) wrong.push( `${ label }: a grey card or grey links are drawn` );
				if ( frames.some( ( one ) => 2 !== one.count ) ) wrong.push( `${ label }: the real card and links go: ${ [ ...new Set( frames.map( ( one ) => one.count ) ) ] }` );
				const travels = 'dashboard' === from || 'dashboard' === to;
				if ( frames.some( ( one ) => 1 !== one.links || ( 1 !== one.ink && ! ( travels && one.landed && one.copy ) ) ) || 1 !== frames.at( -1 ).ink || frames.at( -1 ).copy ) wrong.push( `${ label }: the real card and links fade` );
				if ( ! travels && frames.some( ( one ) => one.copy ) ) wrong.push( `${ label }: the card travels between two sections` );
				for ( const [ when, some ] of [ [ 'before', before ], [ 'after', travels ? [] : after ] ] ) if ( some.some( ( one ) => one.real !== some.at( -1 ).real ) ) wrong.push( `${ label }: they move ${ when } the landing: ${ [ ...new Set( some.map( ( one ) => one.real ) ) ].join( ' then ' ) }` );
				// While the placeholder goes, over the page that took its place (WebKit), nothing in it comes back or moves.
				const stood = before.filter( ( one ) => one.bones ).at( -1 )?.parts || {};
				const strays = [ ...new Set( after.flatMap( ( one ) => Object.entries( one.parts ).filter( ( [ name, at ] ) => at !== stood[ name ] ).map( ( [ name, at ] ) => `${ name } ${ stood[ name ] || 'hidden' } then ${ at }` ) ) ) ];
				if ( strays.length ) wrong.push( `${ label }: at the landing ${ strays.length } parts of the placeholder show or move: ${ strays.slice( 0, 4 ).join( '; ' ) }` );
				if ( await tab.evaluate( () => window.faded ) ) wrong.push( `${ label }: they fade with the page` );
				if ( ! ( under >= 0 ) ) wrong.push( `${ label }: the placeholder stands ${ under } under the links` );
				// Where the page left has its card and links lower or higher than the next one, what follows them does too (spec, Known limits).
				const most = LANDS[ `${ from } ${ to }` ]?.[ width ] ?? 4;
				if ( ! ( Math.abs( bone - real ) <= most ) ) wrong.push( `${ label }: the first part stands at ${ bone }, and lands at ${ real }` );
				await tab.close();
			}
			await context.close();
		}
		await browser.close();
	}
	extra = '';
	assert.deepEqual( wrong, [], wrong.join( '\n' ) );
	console.log( 'ok - between account pages the real member card and links stay where they are until the landing, in both engines' );
}
/** The links a press may stand on outside the row, and what each bar then shows as filled: the row, and on a phone the tab
 * bar when the press is on it. Both go back when the change is given up, in place and for a page that loads in full. */
async function filled( context, site, label, phone, hold, answer ) {
	const wrong = [];
	const to = ( name ) => `[href$="${ site.pages[ name ].path }"]`;
	for ( const [ from, selector, row, tab ] of [
		[ 'dashboard', `.mizzey-hub__wishlist a${ to( 'wishlist' ) }`, 'wishlist' ],
		[ 'orders', `.mizzey-header__account-item${ to( 'wishlist' ) }`, 'wishlist' ],
		[ 'orders', '#menu-profile', 'edit-account' ],
		...( phone ? [ [ 'dashboard', '.mizzey-tabbar__wishlist', 'wishlist', 'wishlist' ], [ 'wishlist', '.mizzey-tabbar__account', 'dashboard', 'account' ] ] : [] ),
	] ) for ( const full of [ false, true ] ) {
		const page = await context.newPage();
		await page.goto( ORIGIN + site.pages[ from ].path );
		await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await page.waitForTimeout( 300 );
		hold();
		const seen = await page.evaluate( async ( [ query, whole, rail ] ) => {
			const at = ( el ) => el && new URL( el.href ).pathname;
			const bars = () => [ rail, '.mizzey-tabbar' ].map( ( bar ) => [ '.is-chosen', '[aria-current]:not(.is-left)' ].flatMap( ( one ) => [ ...document.querySelectorAll( `${ bar } ${ one }` ) ].map( at ) ).join() );
			const link = document.querySelector( query );
			const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
			const rest = bars();
			whole && link.setAttribute( 'data-navigation', 'off' );
			link.click();
			// A page that loads in full may take this one at any moment: it is read at once.
			whole || await wait( 200 );
			const went = bars();
			whole ? dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) ) : document.querySelector( `${ rail } [aria-current]` ).click();
			whole || await wait( 50 );
			return { rest, went, back: bars() };
		}, [ selector, full, PILLS ] );
		answer();
		const what = `${ label }: ${ selector } on ${ from }${ full ? ', loaded in full' : '' }`;
		const want = [ site.pages[ row ].path, tab ? site.pages[ 'account' === tab ? 'dashboard' : tab ].path : seen.rest[ 1 ] ];
		if ( String( seen.went ) !== String( want ) ) wrong.push( `${ what }: the row and the tab bar show ${ seen.went.join( ' and ' ) }, not ${ want.join( ' and ' ) }` );
		if ( String( seen.back ) !== String( seen.rest ) ) wrong.push( `${ what }: given up, they show ${ seen.back.join( ' and ' ) }, not ${ seen.rest.join( ' and ' ) }` );
		await page.close();
	}
	// The placeholder's stylesheet never comes (Chromium gives its link a sheet all the same): the line and the word do.
	const page = await context.newPage();
	await page.route( '**/navigation.css*', ( route ) => route.fulfill( { status: 404, body: '' } ) );
	await page.goto( ORIGIN + site.pages.orders.path );
	await page.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
	await page.waitForTimeout( 300 );
	hold();
	await page.evaluate( () => document.querySelector( '#menu-profile' ).click() );
	await page.waitForTimeout( 700 );
	const line = await page.evaluate( () => [ document.documentElement.classList.contains( 'mizzey-nav' ), document.getElementById( 'navigation-status' )?.textContent, !! document.querySelector( '.mizzey-nav-skeleton' ) ] );
	if ( String( line ) !== String( [ true, site.config.progress.label, false ] ) ) wrong.push( `${ label }: with a stylesheet that failed the line, the word and the placeholder are ${ JSON.stringify( line ) }` );
	answer();
	await page.close();
	return wrong;
}
/**
 * FR-021 and FR-025: a change that cannot be made in place and loads in full keeps the look of the place it goes to until
 * that page is here, in both engines; Escape and a newer press end it. Read at every change of the page left.
 */
async function fallback( { pw, launch }, sites ) {
	const site = sites.en;
	const wrong = [];
	for ( const engine of [ 'chromium', 'webkit' ] ) for ( const how of [ '403', 'network' ] ) for ( const then of [ 'lands', 'escape', 'newer' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		const context = await browser.newContext( { viewport: { width: 390, height: 900 } } );
		let away = false;
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			const whole = 'document' === route.request().resourceType();
			if ( away && ! whole && 'edit-account' === name ) return '403' === how ? route.fulfill( { status: 403, contentType: 'text/html', body: '' } ) : route.abort();
			away && await new Promise( ( done ) => setTimeout( done, 900 ) );
			return name ? html_( route, document_( site, 'en', name ) ).catch( () => {} ) : route.fulfill( { status: 404, body: '' } );
		} );
		await context.addInitScript( () => {
			let last = '', over = false;
			const see = () => {
				const row = document.querySelector( '.mizzey-account-nav__links' );
				const title = document.querySelector( '.mizzey-account__head h1' )?.textContent.trim();
				const now = row && title && [ row.querySelector( '.is-chosen, [aria-current]:not(.is-left)' )?.textContent.trim(), title ].join( ': ' );
				if ( now && now !== last && ! over ) sessionStorage.seen = JSON.stringify( [ ...JSON.parse( sessionStorage.seen || '[]' ), last = now ] );
			};
			addEventListener( 'pagehide', () => { over = true; }, true );
			new MutationObserver( see ).observe( document, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: [ 'class' ] } );
		} );
		const label = `${ engine }, ${ how }, ${ then }`;
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages.orders.path );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 400 );
		const row = ( name ) => `${ PILLS } a[href="${ ORIGIN + site.pages[ name ].path }"]`;
		await tab.evaluate( () => { delete sessionStorage.seen; document.querySelector( '.mizzey-account-nav__links' ).classList.toggle( 'x' ); } );
		away = true;
		// The press, and what follows it, from inside the page: WebKit answers nothing from outside while a page loads.
		await tab.evaluate( ( [ query, next, other ] ) => {
			document.querySelector( query ).click();
			'lands' === next || setTimeout( () => {
				if ( 'newer' === next ) return document.querySelector( other ).click();
				// Escape as the browser does it: the key, and the load stopped.
				dispatchEvent( new KeyboardEvent( 'keydown', { key: 'Escape' } ) );
				window.stop();
			}, 450 );
		}, [ row( 'edit-account' ), then, row( 'edit-address' ) ] );
		await tab.waitForTimeout( 2600 );
		const seen = await tab.evaluate( () => JSON.parse( sessionStorage.seen ) );
		const [ old, next, other ] = [ 'orders', 'edit-account', 'edit-address' ].map( ( name ) => `${ site.names[ name ] }: ${ site.titles[ name ] }` );
		// The two bars change one after the other in the same moment, so only whole states count.
		const states = seen.filter( ( one ) => [ old, next, other ].includes( one ) );
		const want = { lands: [ next ], escape: [ next, old ], newer: [ next, other ] }[ then ];
		const got = states.filter( ( one, i ) => one !== states[ i - 1 ] );
		if ( String( got ) !== String( want ) ) wrong.push( `${ label }: the page shows ${ seen.join( ' > ' ) }` );
		await browser.close();
	}
	assert.deepEqual( wrong, [], wrong.join( '\n' ) );
	console.log( 'ok - a change that falls back to a full load keeps the look of the place it goes to until it lands, in both engines' );
}
/** The mini cart and the phone menu as the theme renders them (mini-cart.php render(), header.php drawer()). */
const WINDOWS = `namespace MizzeySite\\Storefront { class Listing { const SALE = 'on_sale'; } } namespace MizzeySite\\Catalogue { class Collections { const TAXONOMY = 'collection'; public static function __callStatic($n, $a) { return null; } } }
namespace MizzeySite\\Cart { class SavedForLater { static function count(): int { return 0; } } }
namespace { $GLOBALS['mizzey_preview_locale'] = 'en'; $theme = $argv[1]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function _x($t, $c, $d = 'default') { return __($t, $d); } function _nx($s, $p, $n, $c, $d = 'default') { return _n($s, $p, $n, $d); }
function add_action(...$a) {} function add_filter(...$a) {} function esc_url_raw($u) { return $u; } function rest_url($p = '') { return '${ ORIGIN }/wp-json/' . $p; } function wp_create_nonce($a) { return 'nonce'; }
function is_paged() { return false; } function wp_unslash($v) { return $v; } function wp_parse_url(...$a) { return parse_url(...$a); } function untrailingslashit($p) { return rtrim($p, '/'); } function get_theme_mod($n) { return 0; } function get_bloginfo($n) { return 'Mizzey'; } function is_product_category() { return false; } function is_tax(...$a) { return false; } function is_product() { return false; } function is_front_page() { return false; } function get_current_user_id() { return 7; } function is_user_logged_in() { return true; } function is_admin() { return false; } function home_url($p = '') { return '${ ORIGIN }' . $p; } function get_option($o, $d = '') { return $d; } function WC() { return null; }
function wc_get_cart_url() { return '${ ORIGIN }/cart/'; } function wc_get_checkout_url() { return '${ ORIGIN }/checkout/'; } function wc_get_page_permalink($p) { return '${ ORIGIN }/shop/'; }
function get_theme_file_uri($p = '') { return '/' . $p; } function get_theme_file_path($p = '') { return '/none/' . $p; } function wp_enqueue_style(...$a) {} function wp_interactivity_state(...$a) { return []; }
foreach (['icons', 'components', 'mini-cart', 'account-hub', 'header'] as $file) { require_once $theme . '/inc/' . $file . '.php'; }
$link = ['label' => 'Deals', 'description' => '', 'url' => '${ ORIGIN }/deals/', 'offer' => true];
echo \\MizzeySite\\Theme\\MiniCart\\render(), \\MizzeySite\\Theme\\Header\\drawer(['links' => [$link], 'tree' => [], 'language' => ['url' => '${ ORIGIN }/ar/my-account/', 'code' => 'ar', 'short' => 'AR', 'name' => 'Arabic'], 'account' => ['name' => 'Mona', 'url' => '${ ORIGIN }/my-account/'], 'wishlist' => ['url' => '${ ORIGIN }/wishlist/'], 'home' => '${ ORIGIN }/', 'name' => 'Mizzey']); }`;

/**
 * FR-021 and FR-022: the place asked for last is the one that opens, also while a page is on its way in full, and a form
 * or a save on its way is never cut. Pages load slowly here, the layer's own requests fast. Every press is made from
 * inside the page: WebKit answers nothing from outside while a page loads.
 */
async function overtaken( { pw, launch }, sites ) {
	const site = { ...sites.en, config: { ...sites.en.config, timeout: 700 } };
	const wrong = [];
	const at = ( name ) => ORIGIN + site.pages[ name ].path;
	// `x-saved` is the mini cart's own link to the saved items, which stays the cart's (specs/076 FR-016), a part of a page
	// that loads in full; the row's link leads to the account's page and changes in place like its neighbours.
	const EXTRA = `<p><a id="x-cart" href="/cart/">Cart</a> <a id="x-saved" href="/cart/#saved">Saved for later</a> <a id="x-out" href="${ at( 'dashboard' ) }customer-logout/?_wpnonce=1">Sign out</a> <button type="button" id="x-save">Save</button></p>
<form id="x-form" method="post" action="/sent/"><input name="a" value="1"></form><form id="x-search" action="/search/"><input name="s" value="tea"></form>
<script>document.querySelector( '#x-save' ).addEventListener( 'click', () => fetch( '/save/', { method: 'POST', body: 'a=1' } ).then( ( got ) => got.text() ).then( ( text ) => { sessionStorage.save = text; }, () => { sessionStorage.save = 'cut'; } ) );</script>`;
	const cases = [
		// [ what, the presses and when each comes, the page it ends on, whether that page is this one changed in place ]
		...[ 'cart', 'saved' ].flatMap( ( name ) => [ 100, 500 ].map( ( ms ) => [ `${ name }, then Addresses after ${ ms } ms`, [ [ 0, '#x-' + name ], [ ms, 'edit-address' ] ], 'edit-address', true ] ) ),
		[ 'cart, then the page shown', [ [ 0, '#x-cart' ], [ 500, 'orders' ] ], 'orders', true ],
		[ 'cart, then Back', [ [ 0, '#x-cart' ], [ 500, 'back' ] ], 'dashboard', true ],
		[ 'cart, Addresses, then the cart again', [ [ 0, '#x-cart' ], [ 200, 'edit-address' ], [ 250, '#x-cart' ] ], '/cart/', false ],
		[ 'a fallback, then the page shown', [ [ 0, 'edit-account' ], [ 500, 'orders' ] ], 'orders', true ],
		[ 'a fallback, then Back', [ [ 0, 'edit-account' ], [ 500, 'back' ] ], 'dashboard', true ],
		[ 'sign out, then Addresses', [ [ 0, '#x-out' ], [ 500, 'edit-address' ] ], 'edit-address', false, 'signed out' ],
		[ 'a form sent, then Addresses', [ [ 0, '#x-form' ], [ 300, 'edit-address' ] ], '/sent/', false ],
		[ 'cart, a form sent, then Addresses', [ [ 0, '#x-cart' ], [ 200, '#x-form' ], [ 500, 'edit-address' ] ], '/sent/', false ],
		[ 'a save, then Addresses', [ [ 0, '#x-save' ], [ 300, 'edit-address' ] ], 'edit-address', true, 'saved' ],
		// What the browser itself does to a save when a link is pressed after it: WebKit cuts every request of a page the
		// moment another page is asked for. The cases with a full load after a save are held to the same, no worse.
		[ 'a save, then the cart', [ [ 0, '#x-save' ], [ 100, '#x-cart' ] ], '/cart/', false, 'saved' ],
		[ 'a save, the cart, then Addresses', [ [ 0, '#x-save' ], [ 100, '#x-cart' ], [ 300, 'edit-address' ] ], 'edit-address', false, 'saved' ],
		[ 'a save, the cart, then the page shown', [ [ 0, '#x-save' ], [ 100, '#x-cart' ], [ 300, 'orders' ] ], 'orders', false, 'saved' ],
		[ 'a save, a fallback, then Addresses', [ [ 0, '#x-save' ], [ 100, 'edit-account' ], [ 500, 'edit-address' ] ], 'edit-address', false, 'saved' ],
		// The address form is the addresses page's own view, with an entry of its own: Back from it is the shopper's. In
		// full where the browser leaves the cart on its way (WebKit), as after any press a script answered; else in place.
		[ 'a new address, the cart, then Back', [ [ 0, 'edit-address' ], [ 700, '[data-address-nav]' ], [ 1300, '#x-cart' ], [ 1600, 'back' ] ], 'edit-address', null ],
		[ 'a search, then Addresses', [ [ 0, '#x-search' ], [ 400, 'edit-address' ] ], 'edit-address', false ],
		[ 'cart, a form sent, then a section whose request fails', [ [ 0, '#x-cart' ], [ 200, '#x-form' ], [ 500, 'edit-account' ] ], '/sent/', false ],
		[ 'sign out, then the page shown', [ [ 0, '#x-out' ], [ 500, 'orders' ] ], 'orders', false, 'signed out' ],
		[ 'a cart page of 20 s, then Addresses after 16 s', [ [ 0, '#x-cart' ], [ 16000, 'edit-address' ] ], 'edit-address', true, 'slow' ],
		// A window on a phone has an entry of its own, which it takes back before its page is asked for (overlay-motion.js):
		// no newer move. `+` opens one, `-` closes it; the real markup and scripts.
		...[ [ 'Checkout', '#mizzey-mini-cart .mizzey-minicart__checkout', '/checkout/' ], [ 'View cart', '#mizzey-mini-cart .mizzey-minicart__view', '/cart/' ], [ 'the other language in the menu', '#mizzey-menu .mizzey-menu__language', '/ar/my-account/' ] ].flatMap( ( [ name, link, end ] ) => [ false, true ].map( ( busy ) =>
			[ `window: ${ name }${ busy ? ' after a button' : '' }`, [ [ 0, '+' + link.split( ' ' )[ 0 ] ], ...( busy ? [ [ 600, '#x-any' ] ] : [] ), [ 900, link ] ], end, false, 'look' ] ) ),
		[ 'window: closed, then the cart at once', [ [ 0, '+#mizzey-mini-cart' ], [ 900, '-#mizzey-mini-cart #x-cart' ] ], '/cart/', false, 'look' ],
		[ 'window: closed after a button, then the cart at once', [ [ 0, '+#mizzey-mini-cart' ], [ 600, '#x-any' ], [ 900, '-#mizzey-mini-cart #x-cart' ] ], '/cart/', false, 'look' ],
		[ 'window: the cart, then a section in the menu', [ [ 0, '#x-cart' ], [ 200, '+#mizzey-menu' ], [ 700, '#mizzey-menu .mizzey-menu__account' ] ], 'dashboard', true ],
		[ 'a request that takes too long', [ [ 0, 'edit-account' ] ], 'edit-account', false, 'timeout' ],
	];
	const windows = execFileSync( 'php', [ '-r', WINDOWS, '--', THEME ], { encoding: 'utf8' } );
	const part = ( process.argv.find( ( one ) => one.startsWith( '--case=' ) ) || '' ).slice( 7 );
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const [ what, steps, end, inPlace, more ] of cases.filter( ( [ name ] ) => name.includes( part ) ) ) {
			const phone = what.startsWith( 'window' );
			const context = await browser.newContext( { viewport: { width: 390, height: 900 }, hasTouch: phone } );
			const label = `${ engine }: ${ what }`;
			let away = false, signedIn = true, posts = 0;
			const docs = [];
			const dress = ( page ) => ! phone ? page : page.replace( '"imports":{', '"imports":{"mizzey-theme/overlay-motion":"/assets/js/overlay-motion.js",' ).replace( '<dialog id="mizzey-mini-cart"></dialog>', windows + '<button type="button" id="x-any">Any</button>' ).replace( '</head>', '<link rel="stylesheet" href="/assets/css/mini-cart.css"></head>' ).replace( '</body>', '<script type="module" src="/assets/js/ui.js"></script></body>' );
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
				const whole = 'document' === route.request().resourceType();
				if ( 'POST' === route.request().method() ) posts++;
				away && whole && docs.push( pathname );
				if ( 'slow' === more && '/cart/' === pathname ) await new Promise( ( done ) => setTimeout( done, 20000 ) );
				// Signed out on the server the moment it is asked, long before its answer.
				if ( pathname.includes( 'customer-logout' ) ) signedIn = false;
				if ( '/save/' === pathname ) { await new Promise( ( done ) => setTimeout( done, 900 ) ); return route.fulfill( { contentType: 'text/plain', body: 'saved' } ).catch( () => {} ); }
				if ( away && ! whole && 'edit-account' === name ) return 'timeout' === more ? null : route.abort();
				away && await new Promise( ( done ) => setTimeout( done, whole ? ( 'timeout' === more ? 500 : 1300 ) : 150 ) );
				return name ? html_( route, dress( document_( site, 'en', name, signedIn ).replace( '<footer>', EXTRA + '<footer>' ) ) ) : html_( route, `<!doctype html><title>${ pathname }</title>` );
			} );
			const tab = await context.newPage();
			await tab.goto( at( 'dashboard' ) );
			const rest = () => tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState ).then( () => tab.waitForTimeout( 400 ) );
			await rest();
			await tab.evaluate( ( query ) => document.querySelector( query ).click(), `${ PILLS } a[href="${ at( 'orders' ) }"]` );
			await tab.waitForFunction( () => 'orders' === document.title );
			await rest();
			const booted = await tab.evaluate( () => window.booted );
			away = true;
			await tab.evaluate( ( [ all, late, look ] ) => {
				all.forEach( ( [ ms, query ], i ) => setTimeout( async () => {
					if ( 'back' === query ) return history.back();
					if ( '+' === query[ 0 ] ) return document.querySelector( query.slice( 1 ) ).showModal();
					if ( '-' === query[ 0 ] ) {
						const [ open, next ] = query.slice( 1 ).split( ' ' );
						document.querySelector( open ).close();
						await null; // its entry is on its way out, not gone yet
						query = next;
						sessionStorage.entry = history.state.mizzeyOverlay;
					}
					const el = document.querySelector( query );
					el.requestSubmit ? el.requestSubmit() : el.click();
					// The last press keeps its look, and the line once it shows, until this page is left.
					if ( ! look || i < all.length - 1 ) return;
					const from = performance.now();
					let over = false, samples = 0, line = false, lost = '';
					addEventListener( 'pagehide', () => { over = true; }, true );
					setInterval( () => {
						if ( over ) return;
						const now = document.documentElement.classList.contains( 'mizzey-nav' );
						lost ||= ! el.classList.contains( 'is-pressed' ) ? `the look after ${ Math.round( performance.now() - from ) } ms` : line && ! now ? `the line after ${ Math.round( performance.now() - from ) } ms` : '';
						line ||= now;
						sessionStorage.look = JSON.stringify( { samples: ++samples, line, lost } );
					}, 20 );
				}, ms ) );
				if ( ! late ) return;
				// From the moment the wait shows until this page is left, every part of it stays.
				let shown = false, over = false;
				addEventListener( 'pagehide', () => { over = true; }, true );
				setInterval( () => {
					const now = [ document.documentElement.matches( '.mizzey-nav:not(.mizzey-nav-done)' ), !! document.querySelector( '[aria-busy="true"]' ), !! document.querySelector( '[class*="mizzey-nav-skeleton"]' ) ];
					shown ||= now.every( Boolean );
					if ( shown && ! over ) sessionStorage.wait = JSON.stringify( { samples: 1 + ( JSON.parse( sessionStorage.wait || '{}' ).samples || 0 ), missing: sessionStorage.wait && JSON.parse( sessionStorage.wait ).missing || ( now.every( Boolean ) ? '' : `line ${ now[ 0 ] }, busy ${ now[ 1 ] }, placeholder ${ now[ 2 ] }` ) } );
				}, 20 );
			}, [ steps.map( ( [ ms, query ] ) => [ ms, site.pages[ query ] ? `${ PILLS } a[href="${ at( query ) }"]` : query ] ), 'timeout' === more, 'look' === more ] );
			await tab.waitForTimeout( 'slow' === more ? 22500 : 3600 );
			const got = await tab.evaluate( () => ( { path: location.pathname, booted: window.booted, signedOut: !! document.querySelector( '#sign-in-card' ), save: sessionStorage.save, entry: sessionStorage.entry, look: JSON.parse( sessionStorage.look || 'null' ), wait: JSON.parse( sessionStorage.wait || 'null' ), busy: document.querySelectorAll( '.is-pressed, .is-chosen, .is-left, [aria-busy="true"]' ).length, line: document.documentElement.classList.contains( 'mizzey-nav' ), state: document.documentElement.dataset.navigationState } ) );
			const want = site.pages[ end ]?.path || end;
			const say = ( text ) => wrong.push( `${ label }: ${ text }` );
			if ( got.path !== want ) say( `ends on ${ got.path }, not ${ want }` );
			else if ( null !== inPlace && ( got.booted === booted ) !== inPlace ) say( inPlace ? 'loaded in full' : 'changed in place' );
			if ( site.pages[ end ] && ( got.busy || got.line || 'ready' !== got.state ) ) say( `not at rest: ${ JSON.stringify( got ) }` );
			if ( ( 'signed out' === more ) !== got.signedOut ) say( `signed out: ${ got.signedOut }` );
			const cut = 'webkit' === engine && steps.length > 1 && 'a save, then Addresses' !== what;
			if ( 'saved' === more && ( cut ? 'cut' : 'saved' ) !== got.save ) say( `the save is ${ got.save }` );
			if ( 'saved' === more && 1 !== posts ) say( `the save was sent ${ posts } times` );
			if ( what.includes( 'form' ) && 1 !== posts ) say( `the form was sent ${ posts } times` );
			if ( 'look' === more && ( ! ( got.look?.samples > 10 ) || got.look.lost ) ) say( `the press lost ${ got.look?.lost } (${ JSON.stringify( got.look ) })` );
			if ( 'look' === more && docs.join() !== want ) say( `asked for ${ docs.join() }` );
			if ( what.includes( 'closed' ) && '1' !== got.entry ) say( `the window's entry was gone before the press: ${ got.entry }` );
			if ( 'timeout' === more && ( ! ( got.wait?.samples > 10 ) || got.wait.missing ) ) say( `the wait: ${ JSON.stringify( got.wait ) }` );
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], wrong.join( '\n' ) );
	console.log( 'ok - the place asked for last opens, also over a page on its way in full, and the layer never cuts a form that posts or a save, and a window keeps its press, in both engines' );
}
/** How far from its placeholder a page may land, where the cards and links that stay are in the way (FR-026, Known limits). */
const LANDS = {
	'dashboard orders': { 390: 19, 1440: 35 },
	'dashboard edit-account': { 390: 27, 1440: 43 },
	'dashboard wishlist': { 390: 65, 1440: 102 },
	'dashboard view-order': { 390: 27 },
};

/** The head names the page on its way, and only that one: after Back during a change, and after a change given up (FR-025). */
async function words( { pw, launch }, sites ) {
	const site = sites.en;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		const context = await browser.newContext( { viewport: { width: 1280, height: 900 } } );
		let held = null, answer = () => {};
		await serve( context, async ( pathname, route ) => {
			const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
			'document' !== route.request().resourceType() && await held;
			return name ? html_( route, document_( site, 'en', name ) ) : route.fulfill( { status: 404, body: '' } );
		} );
		const tab = await context.newPage();
		const hold = () => { held = new Promise( ( done ) => { answer = done; } ); };
		const pill = ( name ) => tab.click( `${ PILLS } a[href="${ ORIGIN + site.pages[ name ].path }"]` );
		const rest = async ( name ) => { await tab.waitForFunction( ( title ) => document.title === title && 'ready' === document.documentElement.dataset.navigationState, name ); await tab.waitForTimeout( 400 ); };
		// The breadcrumb, the H1 and the filled pill, and how many links still look pressed.
		const says = () => tab.evaluate( ( rail ) => [ ...[ '.mizzey-account__crumbs [aria-current]', '.mizzey-account__head h1', `${ rail } .is-chosen, ${ rail } [aria-current]:not(.is-left)` ].map( ( query ) => document.querySelector( query )?.textContent.trim() ), document.querySelectorAll( 'a.is-pressed' ).length ], PILLS );
		await tab.goto( ORIGIN + site.pages.orders.path );
		await rest( 'orders' );
		await pill( 'edit-address' );
		await rest( 'edit-address' );

		hold();
		await pill( 'wishlist' );
		assert.deepEqual( await says(), [ 'Wishlist', 'Addresses', 'Wishlist', 1 ], `${ engine }: the breadcrumb names the section pressed, and the H1 waits: the Wishlist's title stands elsewhere` );
		await pill( 'edit-address' );
		assert.deepEqual( await says(), [ 'Addresses', 'Addresses', 'Addresses', 0 ], `${ engine }: a change given up puts the old words back` );

		await pill( 'edit-account' );
		assert.deepEqual( await says(), [ 'Profile', 'Profile and password', 'Profile', 1 ], `${ engine }: the breadcrumb has the section's name and the H1 its page's title` );
		await tab.goBack();
		await tab.waitForTimeout( 100 );
		assert.deepEqual( await says(), [ 'Orders', 'Orders', 'Orders', 0 ], `${ engine }: Back during a change names the page it goes to` );
		answer();
		held = null;
		await rest( 'orders' );
		assert.deepEqual( await says(), [ 'Orders', 'Orders', 'Orders', 0 ], `${ engine }: and lands there` );
		await browser.close();
	}
	console.log( 'ok - the head names the page on its way, after Back during a change and after one given up' );
}

/** The built sections against their boards (C1-Account, C1-Profile-Reorganised, C1-Addresses, C1-Wishlist). */
async function boards( { pw, launch }, sites ) {
	// Point by point: one helper reads the name, and the Profile crumb is the pill's own word.
	for ( const lang of [ 'en', 'ar' ] ) {
		assert.deepEqual( sites[ lang ].asked, [ [ '', true ], [ 'Mona', false ], [ 'Mona', false ] ], `${ lang }: the prompt for a name stands only when the greeting has none` );
		const pill = sites[ lang ].pages[ 'edit-account' ].body.match( /aria-current="page"[^>]*>(?:<svg.*?<\/svg>)?\s*(?:<span[^>]*>)?([^<]+)/ )[ 1 ].trim();
		assert.equal( sites[ lang ].crumbs.match( /<span aria-current="page">([^<]+)/ )[ 1 ].trim(), pill, `${ lang }: the Profile breadcrumb ends with the pill's word` );
	}
	assert.match( fs.readFileSync( path.join( THEME, 'templates/index.html' ), 'utf8' ), /wp:post-content \{[^}]*"tagName":"main"/, 'the page template prints the one main' );
	assert.doesNotMatch( fs.readFileSync( path.join( THEME, 'woocommerce/myaccount/my-account.php' ), 'utf8' ), /<\/?main/, 'the account prints no second main' );
	// navigation.php by itself, as t147 loads it: a signed-in visitor's settings are still made, with the plain account shape.
	const alone = RENDER.split( "foreach (['icons'" )[ 0 ] + "require $theme . '/inc/navigation.php'; echo json_encode(array_keys(MizzeySite\\Theme\\Navigation\\loading_look()['types'])); }";
	assert.deepEqual( JSON.parse( execFileSync( 'php', [ '-d', 'error_reporting=E_ALL&~E_DEPRECATED', '-r', alone, '--', 'en', THEME ], { encoding: 'utf8' } ) ), [ 'listing', 'product', 'account' ] );
	const browser = await pw.chromium.launch( launch );
	for ( const lang of [ 'en', 'ar' ] ) for ( const width of [ 1440, 390 ] ) {
		const label = `${ lang } ${ width }`;
		const wide = width > 1023;
		const context = await browser.newContext( { viewport: { width, height: 900 } } );
		await context.route( '**/*', ( route ) => {
			const { pathname } = new URL( route.request().url() );
			const file = path.join( THEME, pathname );
			if ( [ '/wp.js', '/start.js' ].includes( pathname ) ) return route.fulfill( { contentType: 'text/javascript', body: '' } );
			if ( pathname.startsWith( '/assets/' ) ) return route.fulfill( fs.existsSync( file ) ? { contentType: pathname.endsWith( '.js' ) ? 'text/javascript' : pathname.endsWith( '.css' ) ? 'text/css' : 'application/octet-stream', body: fs.readFileSync( file ) } : { status: 404, body: '' } );
			const name = Object.keys( sites[ lang ].pages ).find( ( key ) => sites[ lang ].pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
			return route.fulfill( { contentType: 'text/html; charset=utf-8', body: document_( sites[ lang ], lang, name ) } );
		} );
		const tab = await context.newPage();
		const open = ( name ) => tab.goto( ORIGIN + sites[ lang ].pages[ name ].path );
		// Each box from the inline start, so that both directions read the same.
		const at = ( query ) => tab.evaluate( ( q ) => { const el = document.querySelector( q ); const b = el.getBoundingClientRect(); const rtl = 'rtl' === document.dir; return { start: Math.round( rtl ? innerWidth - b.right : b.left ), end: Math.round( rtl ? innerWidth - b.left : b.right ), top: Math.round( b.top + scrollY ), bottom: Math.round( b.bottom + scrollY ), width: Math.round( b.width ), height: Math.round( b.height ) }; }, query );
		const is = ( real, board, what, near = 1 ) => assert.ok( Math.abs( real - board ) <= near, `${ label }: ${ what } ${ real }, the board ${ board }` );

		await open( 'dashboard' );
		is( ( await at( '.mizzey-hub__head > :first-child' ) ).top - ( await at( 'header' ) ).bottom, wide ? 32 : 16, 'the Overview starts under the header' );
		if ( wide ) {
			// A wider screen: the account's column keeps the store's content width, in the middle.
			await tab.setViewportSize( { width: 1920, height: 900 } );
			for ( const name of [ 'edit-account', 'dashboard' ] ) {
				await open( name );
				const column = await at( '.mizzey-account' );
				assert.deepEqual( [ column.start, column.end, column.width ], [ 324, 1596, 1272 ], `${ label }: ${ name } at 1920, its column` );
			}
			await tab.setViewportSize( { width, height: 900 } );
		}
		await tab.evaluate( ( html ) => document.querySelector( '.mizzey-hub__grid' ).insertAdjacentHTML( 'beforebegin', html ), sites[ lang ].pages.form.notice );
		const [ note, icon, words, action ] = await Promise.all( [ '.mizzey-hub__note-card .mizzey-notice', '.mizzey-hub__note-card .mizzey-notice__icon', '.mizzey-hub__note-card .mizzey-notice__text', '.mizzey-hub__note-card .mizzey-notice__action' ].map( at ) );
		assert.equal( await tab.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-hub__note-card' ) ).backgroundColor ), 'rgba(0, 0, 0, 0)', `${ label }: the prompt stands on the page's own ground` );
		is( note.width, wide ? 1272 : 358, 'the prompt is wide' );
		if ( ! wide ) {
			is( action.start, icon.start, 'the prompt\'s action is in line with the icon' );
			is( action.top - Math.max( icon.bottom, words.bottom ), 12, 'the action stands under the words' );
		}

		await open( 'edit-account' );
		const signin = '[data-mizzey-profile-card="signin"]';
		const phone = await at( signin + ' #billing_phone' ), save = await at( signin + ' [data-mizzey-profile-save]' ), card = await at( signin );
		is( save.top - phone.bottom, 20, 'Save stands under the phone' );
		'en' === lang && is( card.height, wide ? 390 : 394, 'Sign-in details is high' );
		await tab.evaluate( ( q ) => { const field = document.querySelector( q + ' .mizzey-profile-step__phone' ); field.classList.add( 'is-error' ); field.querySelector( '.mizzey-field__message' ).textContent = 'Enter a phone number'; }, signin );
		const said = await at( signin + ' .mizzey-profile-step__phone .mizzey-field__message' ), under = await at( signin + ' [data-mizzey-profile-save]' );
		assert.ok( said.height > 0 && said.top >= phone.bottom && said.bottom <= under.top && under.top - save.top <= said.height + 4, `${ label }: a real error takes one line of its own between the phone and Save` );

		await open( 'form' );
		if ( wide ) {
			const [ form, title, crumbs, first, city, district, state, send, cancel ] = await Promise.all( [ '.mizzey-account > .woocommerce-MyAccount-content', '.mizzey-account__title', '.mizzey-account__crumbs', '#mizzey-address-first_name', '[data-field="city"]', '[data-field="district"]', '[data-field="state"]', '.mizzey-addresses__form-actions [type="submit"]', '.mizzey-addresses__form-actions [data-address-nav]' ].map( at ) );
			is( form.width, 640, 'the address card is wide' );
			is( title.start - form.start, 40, 'its title stands in from the side' );
			is( title.top - form.top, 40, 'its title stands in from the top' );
			assert.ok( crumbs.bottom < form.top && title.bottom < first.top, `${ label }: the breadcrumb is above the card and the title above the fields` );
			is( state.width, 560, 'the governorate is wide' );
			is( city.width, 272, 'the city is wide' );
			is( district.width, 272, 'the district is wide' );
			is( district.top, city.top, 'the district is beside the city' );
			is( cancel.start - send.end, 8, 'Cancel stands after Save' );
			'en' === lang && is( cancel.width, 77, 'Cancel is wide' );
			assert.deepEqual( await tab.evaluate( () => { const look = getComputedStyle( document.querySelector( '.mizzey-addresses__form-actions [data-address-nav]' ) ); return [ look.backgroundColor, look.boxShadow ]; } ), [ 'rgba(0, 0, 0, 0)', 'none' ], `${ label }: Cancel has no ground` );
		}
		// The searched list opens under its own field and stays in the card from 1024; under that it is a sheet at the foot of
		// the screen (specs/074 FR-021, address-picker.css), its room and rows as the stylesheet gives them.
		await tab.click( '[data-field="district"] .mizzey-picker__control' );
		const [ popup, input, holds ] = await Promise.all( [ '[data-field="district"] .mizzey-picker__popup', '[data-field="district"] .mizzey-picker__control', '.mizzey-account > .woocommerce-MyAccount-content' ].map( at ) );
		if ( width > 1023 ) {
			assert.ok( popup.height > 40 && Math.abs( popup.width - input.width ) <= 2 && popup.start >= holds.start && popup.end <= holds.end && popup.top >= input.bottom, `${ label }: the district's list opens under its field: ${ JSON.stringify( [ popup, input, holds ] ) }` );
		} else {
			await tab.waitForFunction( () => ! document.getAnimations().some( ( one ) => 'running' === one.playState && one.effect.target?.closest?.( '.mizzey-picker__popup' ) ) );
			const sheet = await tab.evaluate( () => {
				const panel = document.querySelector( '[data-field="district"] .mizzey-picker__popup .mizzey-overlay__panel' );
				const [ { top, bottom, left, right }, look ] = [ panel.getBoundingClientRect(), getComputedStyle( panel ) ];
				return { left, right: innerWidth - right, foot: innerHeight - bottom, room: top >= 96, padding: look.padding, gap: look.rowGap, row: panel.querySelector( '.mizzey-picker__option' ).getBoundingClientRect().height >= 52, search: !! panel.querySelector( 'input' )?.getClientRects().length };
			} );
			assert.deepEqual( sheet, { left: 0, right: 0, foot: 0, room: true, padding: '24px 16px', gap: '12px', row: true, search: true }, `${ label }: the district's list is a sheet at the foot of the screen` );
		}
		assert.equal( await tab.locator( '[data-field="district"] .mizzey-picker__option' ).first().isVisible(), true, `${ label }: the district's list shows its choices` );
		assert.equal( await tab.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), true, `${ label }: nothing makes the page wider` );
		for ( const name of [ 'dashboard', 'edit-account', 'form', 'wishlist', 'view-order' ] ) {
			await open( name );
			assert.equal( await tab.locator( 'main' ).count(), 1, `${ label } ${ name }: one main` );
		}
		await context.close();
	}
	await browser.close();
	console.log( 'ok - the Overview, Profile and the address form stand as their boards draw them' );
}

/**
 * specs/086 FR-015 and FR-016: on a phone the edge of the row of links cuts a pill's words when the row rests at its
 * start, or the row fits. Only the side padding of the pills changes, to one of five values, and never under a finger.
 */
async function rail( { pw, launch } ) {
	const PADS = [ '16px', '14px', '18px', '12px', '20px' ];
	// What the row shows where it rests: the words showing and hidden of the pill at an edge, and its looks.
	const read = ( tab ) => tab.evaluate( () => {
		const row = [ ...document.querySelectorAll( '.mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length );
		const box = row.getBoundingClientRect();
		const pills = [ ...row.querySelectorAll( 'a' ) ].filter( ( one ) => one.getClientRects().length );
		const cuts = pills.map( ( pill ) => {
			const words = document.createRange();
			words.selectNodeContents( pill );
			const its = words.getBoundingClientRect();
			const hides = Math.max( box.left - its.left, its.right - box.right );
			return { name: pill.textContent.trim(), shows: Math.round( 10 * ( its.width - hides ) ) / 10, hides: Math.round( 10 * hides ) / 10 };
		} ).filter( ( one ) => one.hides >= 7.9 && one.shows >= 19.9 );
		const looks = getComputedStyle( pills[ 0 ] );
		return { cuts, fits: row.scrollWidth <= row.clientWidth, scrolled: Math.abs( row.scrollLeft ),
			pads: [ ...new Set( pills.flatMap( ( one ) => [ getComputedStyle( one ).paddingInlineStart, getComputedStyle( one ).paddingInlineEnd ] ) ) ],
			set: document.documentElement.style.getPropertyValue( '--mizzey-nav-pad' ), heights: [ ...new Set( pills.map( ( one ) => one.offsetHeight ) ) ].join(), gap: getComputedStyle( row.firstElementChild ).columnGap,
			fade: getComputedStyle( row ).webkitMaskImage, type: looks.fontSize + ' ' + looks.lineHeight, whole: pills.filter( ( one ) => one.matches( '[aria-current]' ) ).every( ( one ) => { const its = one.getBoundingClientRect(); return its.left >= box.left - 1 && its.right <= box.right + 1; } ) };
	} );
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const kind of [ '', 'six' ] ) {
			const site = rendered( lang, kind );
			for ( const width of [ 360, 390, 430, 768, 1440 ] ) {
				const context = await browser.newContext( { viewport: { width, height: 800 }, hasTouch: width < 768 } );
				await serve( context, ( pathname, route ) => {
					const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
					return html_( route, name ? document_( site, lang, name ) : '' );
				} );
				const tab = await context.newPage();
				let plain = null;
				const uncut = [];
				for ( const name of [ 'dashboard', 'orders', 'edit-address', 'edit-account', 'wishlist' ] ) {
					await tab.goto( ORIGIN + site.pages[ name ].path );
					await tab.evaluate( () => document.fonts.ready );
					await tab.waitForTimeout( 350 );
					const label = `${ engine } ${ lang } ${ width } ${ kind || 'five' } ${ name }`;
					const is = await read( tab );
					process.argv.includes( '--print' ) && console.log( label, JSON.stringify( is ) );
					plain ||= is;
					if ( 1 !== is.pads.length || ! PADS.includes( is.pads[ 0 ] ) ) wrong.push( `${ label }: the pills' padding is ${ is.pads }` );
					if ( width < 768 && ! is.fits && ! is.cuts.length ) uncut.push( name );
					if ( is.set !== is.pads[ 0 ] || ( ( width >= 768 || is.fits ) && '16px' !== is.set ) ) wrong.push( `${ label }: the padding is ${ is.set } on the page and ${ is.pads } on the links` );
					if ( ! is.whole ) wrong.push( `${ label }: the current pill does not show whole` );
					if ( '44' !== is.heights || '4px' !== is.gap || is.fade !== plain.fade || is.type !== plain.type ) wrong.push( `${ label }: ${ is.heights } high, gap ${ is.gap }, ${ is.type }` );
				}
				process.argv.includes( '--print' ) && console.log( `${ engine } ${ lang } ${ width } ${ kind || 'five' }: ${ plain.pads }, no words cut in ${ uncut.join( ', ' ) || 'none' }` );
				// Profile's pill is the last: no one padding cuts a word there too, and the links do not move for it (FR-016).
				if ( uncut.some( ( name ) => 'edit-account' !== name ) ) wrong.push( `${ engine } ${ lang } ${ width } ${ kind || 'five' }: no words are cut in ${ uncut }` );
				await context.close();
			}
		}
		// Letters that arrive late leave the row as letters that were there: the same padding, a cut, and
		// resting in the same place but for a step of the padding (4 px).
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const [ width, kind, name ] of [ [ 360, '', 'wishlist' ], [ 360, 'six', 'dashboard' ], [ 430, 'six', 'dashboard' ] ] ) {
			const site = rendered( lang, kind );
			const rests = [];
			for ( const late of [ 0, 0, 60, 150, 400 ] ) {
				const context = await browser.newContext( { viewport: { width, height: 800 }, hasTouch: true } );
				await serve( context, ( pathname, route ) => html_( route, document_( site, lang, name ) ) );
				await context.route( /\.woff2/, async ( route ) => { await new Promise( ( done ) => setTimeout( done, late ) ); await route.fallback(); } );
				const tab = await context.newPage();
				await tab.goto( ORIGIN + site.pages[ name ].path );
				await tab.evaluate( () => document.fonts.ready );
				await tab.waitForTimeout( 450 );
				const is = await read( tab );
				rests.push( { pad: is.set, at: Math.round( is.scrolled ), cut: is.cuts.length > 0 } );
				await context.close();
			}
			if ( rests.some( ( one ) => ! one.cut || one.pad !== rests[ 0 ].pad || Math.abs( one.at - rests[ 0 ].at ) > 4 ) ) wrong.push( `${ engine } ${ lang } ${ width } ${ kind || 'five' } ${ name }, letters 0, 0, 60, 150 and 400 ms late: ${ JSON.stringify( rests ) }` );
		}
		// A count that comes or goes chooses again, but not under a finger, nor while the row runs on after it; a page put
		// in place, and Profile's own answer, have the padding before they are drawn.
		const site = rendered( 'en', 'six' );
		const context = await browser.newContext( { viewport: { width: 390, height: 800 }, hasTouch: true } );
		await serve( context, ( pathname, route ) => html_( route, document_( site, 'en', Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname ) || 'dashboard' ) ) );
		const tab = await context.newPage();
		await tab.goto( ORIGIN + site.pages.dashboard.path );
		await tab.waitForTimeout( 500 );
		const pad = () => tab.evaluate( () => document.documentElement.style.getPropertyValue( '--mizzey-nav-pad' ) );
		const words = ( text ) => tab.evaluate( ( to ) => { const row = [ ...document.querySelectorAll( '.mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length ); row.querySelector( 'li:nth-child(2) a' ).firstChild.data = to; }, text );
		const touch = ( type ) => tab.evaluate( ( name ) => [ ...document.querySelectorAll( '.mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length ).dispatchEvent( new Event( name, { bubbles: true } ) ), type );
		const first = await pad();
		if ( ! first ) wrong.push( `${ engine }: no padding is set at 390 in English` );
		await touch( 'touchstart' );
		await words( 'Orders and all of them' );
		await tab.waitForTimeout( 400 );
		if ( first !== await pad() ) wrong.push( `${ engine }: the padding changed under a finger` );
		await touch( 'touchend' );
		await tab.waitForTimeout( 500 );
		const then = await read( tab );
		if ( ! then.cuts.length && ! then.fits ) wrong.push( `${ engine }: the row did not choose again when its words changed: ${ JSON.stringify( then ) }` );
		await words( 'Orders' );
		await tab.waitForTimeout( 400 );
		if ( first !== await pad() ) wrong.push( `${ engine }: the row did not go back: ${ await pad() }` );
		await tab.evaluate( () => document.addEventListener( 'navigation:swapped', () => requestAnimationFrame( () => { window.firstFrame = document.documentElement.style.getPropertyValue( '--mizzey-nav-pad' ); } ) ) );
		await tab.locator( '.mizzey-account-nav__links a:visible' ).nth( 3 ).click();
		await tab.waitForFunction( () => undefined !== window.firstFrame );
		await tab.waitForTimeout( 700 );
		if ( await tab.evaluate( () => window.firstFrame ) !== await pad() ) wrong.push( `${ engine }: a page put in place is drawn at another padding first` );
		const kept = await tab.evaluate( () => { const old = document.querySelector( '.mizzey-account' ); const next = old.cloneNode( true ); old.replaceWith( next ); return new Promise( ( done ) => requestAnimationFrame( () => done( getComputedStyle( next.querySelector( '.mizzey-account-nav__links a' ) ).paddingInlineStart ) ) ); } );
		if ( kept !== await pad() || ! kept ) wrong.push( `${ engine }: a row put on the page by Profile's answer has the padding "${ kept }"` );
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'the row of links on a phone\n' + wrong.join( '\n' ) );
	console.log( 'ok - the edge of the row of links cuts a pill\'s words at rest, or the row fits: 360, 390, 430, 768 and 1440, both languages, with and without the sixth link' );
}

/**
 * specs/086 FR-016: one side padding for every section, so the pills stand still from one to the next and on the first way
 * in from a page outside the account, the placeholder's and the real ones alike. Every frame: only the bold letters of the
 * current link push the links after it, and the row's own scrolling, which is taken off here.
 */
async function pills( { pw, launch }, sites ) {
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const width of [ 360, 390, 430, 1440 ] ) {
			const site = sites[ lang ];
			const context = await browser.newContext( { viewport: { width, height: 800 }, hasTouch: width < 768 } );
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path === pathname );
				'document' !== route.request().resourceType() && await new Promise( ( done ) => setTimeout( done, 450 ) );
				return name ? html_( route, document_( site, lang, name ) ).catch( () => {} ) : route.fulfill( { status: 404, body: '' } );
			} );
			const tab = await context.newPage();
			await tab.goto( ORIGIN + site.pages.home.path );
			await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			// A shopper reads the page first: the account's script and its letters come meanwhile, at 450 ms a file.
			await tab.waitForTimeout( 1600 );
			await tab.evaluate( () => {
				window.seen = [];
				const see = () => {
					const row = [ ...document.querySelectorAll( '.mizzey-nav-skeleton__pills, .mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length );
					if ( row ) {
						const rtl = 'rtl' === document.dir;
						const box = row.getBoundingClientRect();
						const all = [ ...row.matches( '.mizzey-nav-skeleton__pills' ) ? row.children : row.querySelectorAll( 'li' ) ].filter( ( one ) => one.getClientRects().length );
						const now = { bones: row.matches( '.mizzey-nav-skeleton__pills' ), links: all.map( ( one ) => { const b = one.getBoundingClientRect(); return { from: ( rtl ? box.right - b.right : b.left - box.left ) + Math.abs( row.scrollLeft ), width: b.width, current: 700 <= getComputedStyle( one.querySelector( 'a' ) || one ).fontWeight }; } ) };
						// The words an edge cuts, 20 px of them or more showing.
						now.cut = row.scrollWidth <= row.clientWidth || all.some( ( one ) => { const words = document.createRange(); words.selectNodeContents( one.querySelector( 'a' ) || one ); const b = words.getBoundingClientRect(); const hides = Math.max( box.left - b.left, b.right - box.right ); return hides >= 7.9 && b.width - hides >= 19.9; } );
						JSON.stringify( now ) === JSON.stringify( seen.at( -1 ) ) || seen.push( now );
					}
					requestAnimationFrame( see );
				};
				see();
			} );
			let boned = false, most = 0, first = null;
			const uncut = [];
			for ( const to of [ 'orders', 'edit-address', 'edit-account', 'wishlist', 'orders', 'home', 'edit-account' ] ) {
				await tab.evaluate( ( href ) => { const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'go' } ); document.querySelector( 'header' ).append( link ); link.click(); link.remove(); }, site.pages[ to ].path );
				await tab.waitForFunction( ( path ) => location.pathname === path && 'ready' === document.documentElement.dataset.navigationState && ! document.querySelector( '.mizzey-nav-skeleton' ), site.pages[ to ].path );
				await tab.waitForTimeout( 250 );
				const seen = await tab.evaluate( () => window.seen.splice( 0 ) );
				boned ||= seen.some( ( one ) => one.bones );
				if ( 'home' === to ) continue;
				const rest = seen.at( -1 ).links;
				first ??= rest;
				seen.at( -1 ).cut || uncut.push( to );
				for ( const { links, bones } of seen ) {
					let bold = 0;
					const off = links.length !== first.length ? 99 : Math.max( ...links.map( ( one, i ) => {
						const by = Math.abs( one.from - first[ i ].from - bold );
						// A link that starts or stops being the current one has wider or narrower words.
						one.current !== first[ i ].current && ( bold += one.width - first[ i ].width );
						most = Math.max( most, Math.abs( bold ) );
						return Math.max( by, one.current === first[ i ].current ? Math.abs( one.width - first[ i ].width ) : 0 );
					} ) );
					if ( off > 1 ) { wrong.push( `${ engine } ${ lang } ${ width } to ${ to }: ${ bones ? 'the placeholder\'s links' : 'the links' } stand off by ${ Math.round( off ) } px: ${ JSON.stringify( [ links, first ] ) }` ); break; }
				}
			}
			if ( ! boned ) wrong.push( `${ engine } ${ lang } ${ width }: no placeholder with links on the way in` );
			// The heavier letters of the current link, and no more: 12 px of padding would show here.
			if ( most > 14 ) wrong.push( `${ engine } ${ lang } ${ width }: the current link's letters move the others by ${ Math.round( most ) } px` );
			// The letters that the placeholder waits for come only after it has gone: the padding is still that of the row that shows.
			const pad = () => tab.evaluate( () => document.documentElement.style.getPropertyValue( '--mizzey-nav-pad' ) );
			await tab.evaluate( () => { window.rows = 0; const ready = new Promise( ( done ) => { window.arrive = done; } ); Object.defineProperty( document.fonts, 'ready', { configurable: true, get: () => ready } ); document.addEventListener( 'navigation:row', () => window.rows++ ); } );
			// From outside the account: only there has the placeholder a row of links.
			for ( const to of [ 'home', 'orders' ] ) {
				await tab.evaluate( ( href ) => { const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'go' } ); document.querySelector( 'header' ).append( link ); link.click(); link.remove(); }, site.pages[ to ].path );
				await tab.waitForFunction( ( path ) => location.pathname === path && 'ready' === document.documentElement.dataset.navigationState && ! document.querySelector( '.mizzey-nav-skeleton' ), site.pages[ to ].path );
				await tab.waitForTimeout( 250 );
			}
			const before = await pad();
			const waits = await tab.evaluate( () => { arrive(); return window.rows; } );
			await tab.waitForTimeout( 50 );
			if ( ! waits ) wrong.push( `${ engine } ${ lang } ${ width }: no placeholder with links waited for its letters` );
			if ( before !== await pad() ) wrong.push( `${ engine } ${ lang } ${ width }: letters that come after the placeholder has gone turn the padding from ${ before } to ${ await pad() }` );
			process.argv.includes( '--print' ) && console.log( `${ engine } ${ lang } ${ width }: ${ await pad() }, the current link's letters account for ${ Math.round( 10 * most ) / 10 } px, no words cut in ${ uncut.join( ', ' ) || 'none' }` );
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], wrong.join( '\n' ) );
	console.log( 'ok - the links stand still from one section to the next and on the way in from outside: 360, 390, 430 and 1440, both engines and languages' );
}

/**
 * From 1024 on every link stands on one line, the Saved for later link too (specs/086 FR-015): on the Overview, in every
 * section and in the placeholder, with the same type and press height as where there is more room.
 */
async function line( { pw, launch } ) {
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) {
			const site = rendered( lang, 'six' );
			const context = await browser.newContext( { viewport: { width: 1024, height: 900 } } );
			let wait = null, answer = () => {};
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				'document' !== route.request().resourceType() && await wait;
				return html_( route, name ? document_( site, lang, name ) : '' );
			} );
			const tab = await context.newPage();
			const read = ( count ) => tab.evaluate( ( words ) => {
				const row = [ ...document.querySelectorAll( '.mizzey-account-nav__links, .mizzey-nav-skeleton__pills' ) ].find( ( one ) => one.getClientRects().length );
				const all = [ ...row.querySelectorAll( 'a, .mizzey-nav-skeleton__pill' ) ];
				words && row.querySelectorAll( 'bdi' ).forEach( ( one ) => { one.textContent = words; } );
				const box = row.getBoundingClientRect();
				const its = all.map( ( one ) => one.getBoundingClientRect() );
				return { links: all.length, lines: new Set( its.map( ( one ) => Math.round( one.top ) ) ).size, over: Math.round( Math.max( ...its.map( ( one ) => Math.max( one.right - box.right, box.left - one.left ) ) ) ), tall: Math.min( ...its.map( ( one ) => one.height ) ), type: getComputedStyle( all[ 0 ] ).fontSize, pad: getComputedStyle( all[ 0 ] ).paddingInlineStart, room: Math.round( box.width ), widths: its.map( ( one ) => Math.round( one.width ) ) };
			}, count );
			const type = {};
			for ( const width of [ 1440, 1024, 1064, 1100, 1140, 1199, 1200 ] ) {
				await tab.setViewportSize( { width, height: 900 } );
				for ( const name of [ 'dashboard', 'orders', 'edit-address', 'edit-account', 'wishlist' ] ) {
					await tab.goto( ORIGIN + site.pages[ name ].path );
					await tab.evaluate( () => document.fonts.ready );
					for ( const count of [ '', '12', '99' ] ) {
						const it = await read( count );
						type.is ??= it.type;
						process.argv.includes( '--print' ) && console.log( engine, lang, width, name, count, JSON.stringify( it ) );
						if ( 6 !== it.links || 1 !== it.lines || it.over > 0 || it.tall < 44 || it.type !== type.is ) wrong.push( `${ engine } ${ lang } ${ width } ${ name }${ count && ', ' + count + ' saved' }: ${ JSON.stringify( it ) }` );
					}
				}
			}
			// The placeholder's row, on the way in from outside the account.
			await tab.setViewportSize( { width: 1024, height: 900 } );
			await tab.goto( ORIGIN + site.pages.orders.path );
			const real = await read();
			await tab.goto( ORIGIN + site.pages.home.path );
			await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			wait = new Promise( ( done ) => { answer = done; } );
			await tab.evaluate( ( href ) => { const link = Object.assign( document.createElement( 'a' ), { href, textContent: 'go' } ); document.querySelector( 'header' ).append( link ); link.click(); link.remove(); }, site.pages.orders.path );
			await tab.waitForSelector( '.mizzey-nav-skeleton__pills' );
			const bones = await read();
			if ( bones.pad !== real.pad || 1 !== bones.lines || bones.over > 0 || bones.tall !== real.tall ) wrong.push( `${ engine } ${ lang } 1024, the placeholder: ${ JSON.stringify( bones ) }, not ${ JSON.stringify( real ) }` );
			answer();
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'the links on one line\n' + wrong.join( '\n' ) );
	console.log( 'ok - the six links stand on one line from 1024 on, the placeholder\'s too, both engines, both languages' );
}

/**
 * A quick answer never leaves a bare page (specs/086 FR-010): from the press to rest, at every frame, what stood under the
 * card and the row or what takes its place is there, the old where it was, and the page is never shorter than the shorter
 * of the two. Nothing moves before the browser is at rest (FR-007).
 */
async function quick( { pw, launch } ) {
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const width of [ 390, 1440 ] ) {
			const site = rendered( lang );
			const context = await browser.newContext( { viewport: { width, height: 900 } } );
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				'document' === route.request().resourceType() || await new Promise( ( done ) => setTimeout( done, 160 ) );
				return html_( route, name ? document_( site, lang, name ) : '' );
			} );
			for ( const [ from, to ] of [ [ 'dashboard', 'orders' ], [ 'orders', 'dashboard' ], [ 'dashboard', 'wishlist' ], [ 'wishlist', 'dashboard' ], [ 'noted', 'orders' ], [ 'wishlist', 'view-order' ], [ 'orders', 'view-order' ], [ 'view-order', 'orders' ] ] ) {
				// A landing on a busy machine may come too late to be a quick answer, and says nothing then: once more.
				let seen;
				for ( let round = 0; round < 5 && ! ( seen?.landing <= 290 ); round++ ) {
					const tab = await context.newPage();
					await tab.goto( ORIGIN + site.pages[ from ].path );
					await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState && performance.getEntriesByName( location.origin + '/assets/js/account-morph.js' ).length );
					await tab.waitForTimeout( 400 );
					seen = await tab.evaluate( ( path ) => new Promise( ( done ) => {
						const parts = '.mizzey-hub__tile, .woocommerce-MyAccount-content > :not(.mizzey-hub), .mizzey-wishlist > *, .mizzey-order > *, .mizzey-order__head, .mizzey-card, .mizzey-notice';
						const part = ( root ) => [ ...root?.querySelectorAll( parts ) || [] ].find( ( one ) => one.getClientRects().length );
						const ink = ( el ) => { let all = el && 'visible' === getComputedStyle( el ).visibility ? 1 : 0; for ( ; all && el; el = el.parentElement ) all *= getComputedStyle( el ).opacity; return all; };
						const box = ( el ) => { const b = el.getBoundingClientRect(); return [ b.left, b.top, b.width, b.height ].map( Math.round ).join(); };
						const foot = () => document.querySelector( 'footer' ).getBoundingClientRect().top;
						// Every part, what the store's runtime draws too (a product card, the notice): all of it stays.
						const boxes = ( root ) => [ ...root.querySelectorAll( parts ) ].filter( ( one ) => one.getClientRects().length ).map( box ).join( ' ' );
						const old = boxes( document.querySelector( 'main' ) );
						// Between two sections nothing travels: what is left of the old page stands under the card and the links.
						const stays = ! document.querySelector( 'main .mizzey-hub' );
						let lies = 0;
						const frames = [], begins = foot(), pressed = performance.now();
						let landed = 0, ready = 0, moved = 0, copy = null;
						document.addEventListener( 'navigation:swapped', () => { landed = performance.now(); } );
						document.addEventListener( 'navigation:ready', () => { ready = performance.now(); } );
						const frame = () => {
							const over = document.querySelector( 'body > [data-navigation-left]' );
							const row = [ ...document.querySelectorAll( 'main .mizzey-account-nav__links' ) ].find( ( one ) => one.getClientRects().length );
							over && ( copy ??= boxes( over ) );
							const nav = stays && ! document.querySelector( 'main .mizzey-hub' ) && row.closest( '.mizzey-account-nav' ).getBoundingClientRect();
							if ( over && nav ) {
								const top = over.getBoundingClientRect().top + ( parseFloat( getComputedStyle( over ).clipPath.slice( 6 ) ) || 0 );
								for ( const one of over.querySelectorAll( '.mizzey-account > :not(.mizzey-account-nav)' ) ) {
									const b = one.getBoundingClientRect();
									b.height && b.left < nav.right - 1 && b.right > nav.left + 1 && Math.max( b.top, top ) < nav.bottom && ( lies = Math.max( lies, Math.min( b.bottom, nav.bottom ) - Math.max( b.top, top, nav.top ) ) );
								}
							}
							landed && ! moved && row.getAnimations().some( ( one ) => 'running' === one.playState ) && ( moved = performance.now() );
							frames.push( { shows: 1 - ( 1 - ink( part( over ) ) ) * ( 1 - ink( part( document.querySelector( 'main' ) ) ) ), foot: foot() } );
							if ( ! landed || performance.now() - landed < 1300 ) return requestAnimationFrame( frame );
							const ends = foot();
							done( { landing: Math.round( landed - pressed ), least: Math.min( ...frames.map( ( one ) => one.shows ) ), short: Math.round( Math.min( begins, ends ) - Math.min( ...frames.map( ( one ) => one.foot ) ) ), old, copy, waits: Math.round( moved - landed ), early: ! nav && ( ! moved || moved < ready ), lies: Math.round( lies ), left: !! over || document.querySelector( 'main' ).style.minHeight } );
						};
						requestAnimationFrame( frame );
						const link = [ ...document.querySelectorAll( '.mizzey-account-nav__links a' ) ].find( ( one ) => one.getClientRects().length && one.pathname === path ) || document.querySelector( 'main a[href]' ).cloneNode();
						// One order has no link in the row: one from the header's menu.
						link.isConnected || document.querySelector( 'header nav' ).append( Object.assign( link, { href: path } ) );
						link.click();
					} ), site.pages[ to ].path );
					await tab.close();
				}
				const label = `${ engine } ${ lang } ${ width } ${ from } to ${ to }`;
				process.argv.includes( '--print' ) && console.log( label, JSON.stringify( seen ) );
				if ( seen.landing > 290 ) wrong.push( `${ label }: landed after ${ seen.landing } ms the fifth time too, too late to be a quick answer` );
				if ( seen.least < 0.8 ) wrong.push( `${ label }: only ${ seen.least.toFixed( 2 ) } of the old or the new shows at one moment` );
				if ( seen.short > 1 ) wrong.push( `${ label }: the footer jumps up ${ seen.short } px past where it stands on either page` );
				if ( seen.copy !== seen.old ) wrong.push( `${ label }: what stood there is at ${ seen.copy }, not at ${ seen.old }` );
				if ( seen.early || seen.waits > 450 ) wrong.push( `${ label }: the movement starts ${ seen.waits } ms after the landing${ seen.early ? ', before the page is ready' : '' }` );
				if ( seen.lies > 0 ) wrong.push( `${ label }: what stood there lies ${ seen.lies } px over the card and the links` );
				if ( seen.left ) wrong.push( `${ label }: the page left is still held at rest` );
			}
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'a quick answer\n' + wrong.join( '\n' ) );
	console.log( 'ok - with a quick answer the old content stays until the new one shows, both engines, both languages, 390 and 1440' );
}

/**
 * What is not seen yet is not pressed (specs/086 FR-010): while the page left stands over the new one, a tap there meets no
 * card and no button of the new page, and from the moment they come in it does; the links and the header answer all the way.
 * A width changed or another section pressed in the middle leaves nothing behind, and reduced motion never holds a page.
 */
async function unseen( { pw, launch } ) {
	const wrong = [];
	const watch = () => {
		window.pressed = [];
		window.copied = 0;
		new MutationObserver( ( all ) => all.forEach( ( { addedNodes } ) => addedNodes.forEach( ( one ) => { copied += one.dataset?.navigationLeft === '' ? 1 : 0; } ) ) ).observe( document, { childList: true, subtree: true } );
		// Five times as long, so that a real tap falls where it is meant to.
		window.slow = () => { for ( let step = 1; step < 11; step++ ) { const name = `--mizzey-motion-duration-${ step }`; document.documentElement.style.setProperty( name, 5 * parseFloat( getComputedStyle( document.documentElement ).getPropertyValue( name ) ) + 'ms' ); } };
		const middle = ( el ) => { const b = el.getBoundingClientRect(); return [ b.left + b.width / 2, b.top + b.height / 2 ]; };
		const inside = ( [ x, y ] ) => x > 0 && x < innerWidth && y > 0 && y < innerHeight;
		const answers = ( el ) => !! document.elementFromPoint( ...middle( el ) )?.closest( 'a, .mizzey-card' )?.isSameNode( el );
		window.look = () => {
			const page = document.querySelector( 'main:not([data-navigation-left])' );
			const card = [ ...page.querySelectorAll( '.mizzey-card, .mizzey-orders__card' ) ].find( ( one ) => inside( middle( one ) ) );
			let ink = card ? 1 : 0;
			for ( let el = card; el; el = el.parentElement ) ink *= getComputedStyle( el ).opacity;
			const links = [ ...page.querySelectorAll( '.mizzey-account-nav__links a' ) ].filter( ( one ) => one.getClientRects().length && inside( middle( one ) ) );
			return { ink, at: card && middle( card ), hit: !! card && answers( card ), links: links.length > 1 && links.every( answers ), header: [ ...document.querySelectorAll( 'header a[href]' ) ].filter( ( one ) => ! one.closest( 'main' ) && one.getClientRects().length && inside( middle( one ) ) ).every( answers ),
				heading: document.activeElement.matches( 'main h1' ), over: document.querySelectorAll( 'body > [data-navigation-left]' ).length, tall: page.style.minHeight };
		};
		// Every frame from the landing on.
		document.addEventListener( 'navigation:swapped', () => {
			window.frames = [];
			window.landings = ( window.landings || 0 ) + 1;
			const mine = landings;
			const frame = () => { if ( mine !== landings ) return; frames.push( look() ); requestAnimationFrame( frame ); };
			requestAnimationFrame( frame );
		} );
		addEventListener( 'click', ( { target } ) => pressed.push( !! target.closest( 'main .mizzey-card, main .mizzey-orders__card' ) ) );
	};
	const press = ( tab, href ) => tab.evaluate( ( path ) => [ ...document.querySelectorAll( 'main .mizzey-account-nav__links a' ) ].find( ( one ) => one.getClientRects().length && one.pathname === path ).click(), href );
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const [ lang, width ] of [ [ 'en', 390 ], [ 'ar', 390 ], [ 'en', 1440 ] ] ) {
			const site = rendered( lang );
			const path_ = ( name ) => site.pages[ name ].path;
			const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: true } );
			await context.addInitScript( watch );
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => path_( key ).toLowerCase() === pathname.toLowerCase() );
				return html_( route, name ? document_( site, lang, name ) : '' );
			} );
			for ( const [ from, to, how ] of [ [ 'dashboard', 'wishlist' ], [ 'view-order', 'orders' ], [ 'dashboard', 'orders', 'width' ], [ 'dashboard', 'wishlist', 'orders' ], [ 'view-order', 'wishlist', 'orders' ], [ 'dashboard', 'wishlist', 'still' ], [ 'view-order', 'orders', 'still' ] ] ) {
				const label = `${ engine } ${ lang } ${ width } ${ from } to ${ to }${ how ? ', ' + how : '' }`;
				const tab = await context.newPage();
				'still' === how && await tab.emulateMedia( { reducedMotion: 'reduce' } );
				await tab.goto( ORIGIN + path_( from ) );
				await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState && performance.getEntriesByName( location.origin + '/assets/js/account-morph.js' ).length );
				await tab.waitForTimeout( 300 );
				'still' === how || await tab.evaluate( () => slow() );
				await press( tab, path_( to ) );
				await tab.waitForFunction( () => window.frames?.length > 2 );
				const first = await tab.evaluate( () => look() );
				if ( 'still' === how ) {
					await tab.waitForTimeout( 300 );
					const held = await tab.evaluate( () => copied );
					if ( held || ! first.hit || 1 !== first.ink ) wrong.push( `${ label }: with reduced motion ${ held } copies, ${ JSON.stringify( first ) }` );
					await tab.close();
					continue;
				}
				if ( first.ink > 0.01 || ! first.over || ! first.tall ) wrong.push( `${ label }: no hold to press in: ${ JSON.stringify( first ) }` );
				if ( ! first.heading ) wrong.push( `${ label }: the heading does not have the focus in the hold` );
				if ( ! how ) {
					await tab.touchscreen.tap( ...first.at );
					const early = await tab.evaluate( () => ( { ink: look().ink, pressed } ) );
					if ( early.ink > 0.01 ) wrong.push( `${ label }: the tap came too late to say anything` );
					if ( early.pressed.includes( true ) ) wrong.push( `${ label }: a tap in the hold presses what is not seen yet` );
					if ( 'dashboard' === from ) {
						// The title waits longer than what is under it, also once the hold is over: a browser's play() starts a part
						// that was set back from its beginning.
						const back = await tab.waitForFunction( () => {
							const parts = [ ...document.querySelectorAll( 'main:not([data-navigation-left]) .mizzey-account-nav' ) ].flatMap( ( nav ) => [ ...nav.parentElement.children ].filter( ( one ) => one !== nav ) );
							const fades = parts.map( ( part ) => part.getAnimations().find( ( one ) => ! one.pending && 'running' === one.playState && 'opacity' in one.effect.getKeyframes()[ 0 ] ) );
							return fades[ 0 ] && fades[ 1 ] && { by: fades[ 1 ].currentTime - fades[ 0 ].currentTime, wait: fades[ 1 ].effect.getTiming().delay };
						} ).then( ( one ) => one.jsonValue() );
						// 10% of the way, where what is under it waits 15%.
						if ( Math.abs( back.by - back.wait / 1.5 ) > 1 ) wrong.push( `${ label }: the title comes in ${ Math.round( back.by ) } ms after the rest, drawn ${ Math.round( back.wait / 1.5 ) }` );
					}
					await tab.waitForFunction( () => look().ink > 0.1 );
					await tab.touchscreen.tap( ...first.at );
					const after = await tab.evaluate( () => ( { ink: look().ink, pressed } ) );
					if ( ! after.pressed.at( -1 ) ) wrong.push( `${ label }: a tap on what came in presses nothing: ${ JSON.stringify( after ) }` );
				} else if ( 'width' === how ) {
					await tab.setViewportSize( { width: width + 40, height: 900 } );
				} else {
					await press( tab, path_( how ) );
					await tab.waitForFunction( () => 2 === window.landings && window.frames.length > 2 );
				}
				await tab.waitForFunction( () => ! document.getAnimations().some( ( one ) => 'running' === one.playState || 'paused' === one.playState ), null, { timeout: 12000 } );
				const { frames, rest } = await tab.evaluate( () => ( { frames, rest: look() } ) );
				process.argv.includes( '--print' ) && console.log( label, frames.length, frames.filter( ( one ) => one.ink < 0.01 ).length, JSON.stringify( rest ) );
				if ( frames.some( ( one ) => one.tall && one.ink < 0.01 && one.hit ) ) wrong.push( `${ label }: at some frame what is not seen can be pressed` );
				const deaf = frames.find( ( one ) => one.ink > 0.2 && ! one.hit );
				if ( deaf ) wrong.push( `${ label }: at some frame what is seen cannot be pressed: ${ JSON.stringify( deaf ) }` );
				const lost = frames.find( ( one ) => ! one.links || ! one.header );
				if ( lost ) wrong.push( `${ label }: at some frame a link or the header does not answer: ${ JSON.stringify( lost ) }` );
				if ( ! rest.hit || 1 !== rest.ink || rest.over || rest.tall ) wrong.push( `${ label }: at rest ${ JSON.stringify( rest ) }` );
				await tab.close();
			}
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'what is not seen is not pressed\n' + wrong.join( '\n' ) );
	console.log( 'ok - what is not seen yet is not pressed, and nothing is left of the page before, both engines, 390 and 1440' );
}

/**
 * On the phone a press on the visible part of a cut link moves the row sideways to show that link whole: it glides there,
 * and only with reduced motion does it stand there at once (specs/086 FR-016).
 */
async function glide( { pw, launch } ) {
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const still of [ false, true ] ) {
			// A busy machine draws too few frames to tell a glide from a snap; a snap is one in every round.
			let mine;
			for ( let round = 0; round < 4 && ( ! mine || ( mine.length && mine.every( ( one ) => one.includes( 'places between' ) ) ) ); round++ ) {
				mine = [];
				const site = rendered( lang, 'six' );
				const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, reducedMotion: still ? 'reduce' : 'no-preference' } );
				await serve( context, async ( pathname, route ) => {
					const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
					return html_( route, name ? document_( site, lang, name ) : '' );
				} );
				const tab = await context.newPage();
				await tab.goto( ORIGIN + site.pages.orders.path );
				await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
				await tab.evaluate( () => document.fonts.ready );
				await tab.waitForTimeout( 600 );
				for ( const [ way, to ] of [ [ 'on', 'ar' === lang ? 'edit-account' : 'wishlist' ], [ 'back', 'edit-address' ] ] ) {
					const spot = await tab.evaluate( ( [ path, end ] ) => {
						const row = document.querySelector( '.mizzey-account-nav__links' );
						const one = [ ...row.querySelectorAll( 'a' ) ].find( ( link ) => link.pathname.toLowerCase() === path.toLowerCase() );
						// Swiped to where only the start of the link shows at the row's end, or only its end at the row's start.
						const rtl = 'rtl' === getComputedStyle( row ).direction;
						const right = end !== rtl;
						const its = () => one.getBoundingClientRect();
						row.scrollLeft += right ? its().left - row.getBoundingClientRect().right + 12 : its().right - row.getBoundingClientRect().left - 12;
						const box = row.getBoundingClientRect(), b = its();
						window.log = [];
						const frame = () => { const its = document.querySelector( '.mizzey-account-nav__links' ); log.push( Math.abs( its.scrollLeft ) ); window.stop || requestAnimationFrame( frame ); };
						window.stop = false;
						requestAnimationFrame( frame );
						return { x: right ? box.right - 6 : box.left + 6, y: b.top + b.height / 2, shows: Math.round( right ? box.right - b.left : b.right - box.left ) };
					}, [ site.pages[ to ].path, 'on' === way ] );
					const label = `${ engine } ${ lang } ${ still ? 'reduced motion ' : '' }${ way }`;
					if ( spot.shows < 8 || spot.shows > 70 ) mine.push( `${ label }: ${ spot.shows } px of the link show, so it is not cut` );
					await tab.touchscreen.tap( spot.x, spot.y );
					await tab.waitForFunction( ( path ) => path.toLowerCase() === location.pathname.toLowerCase() && 'ready' === document.documentElement.dataset.navigationState, site.pages[ to ].path, { timeout: 4000 } ).catch( () => mine.push( `${ label }: the press is lost` ) );
					await tab.waitForTimeout( 1100 );
					const seen = await tab.evaluate( () => { window.stop = true; const row = document.querySelector( '.mizzey-account-nav__links' ); const box = row.getBoundingClientRect(); const its = row.querySelector( '[aria-current]' ).getBoundingClientRect(); return { log, whole: its.left >= box.left - 1 && its.right <= box.right + 1 }; } );
					const [ first, last ] = [ seen.log[ 0 ], seen.log.at( -1 ) ];
					const between = new Set( seen.log.filter( ( one ) => one > Math.min( first, last ) + 1 && one < Math.max( first, last ) - 1 ) ).size;
					const step = Math.max( ...seen.log.slice( 1 ).map( ( one, i ) => Math.abs( one - seen.log[ i ] ) ) );
					process.argv.includes( '--print' ) && console.log( `${ label }: ${ first } to ${ last }, ${ between } places between, ${ step.toFixed( 0 ) } px at once at most` );
					if ( ! seen.whole ) mine.push( `${ label }: the pressed link does not show whole` );
					if ( Math.abs( last - first ) < 20 ) mine.push( `${ label }: the row moves only ${ last - first } px, so this shows nothing` );
					if ( still ? between : between < 2 || step > 0.75 * Math.abs( last - first ) ) mine.push( `${ label }: from ${ first } to ${ last } px with ${ between } places between, ${ step.toFixed( 0 ) } px at once` );
				}
				await context.close();
			}
			wrong.push( ...mine );
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'the phone\'s row after a press on a cut link\n' + wrong.join( '\n' ) );
	console.log( 'ok - the phone\'s row glides to the link that was cut, at once with reduced motion, both engines, both languages' );
}

/** The movement stands still from the landing until the browser is at rest (FR-007): then, or when nothing is to move. */
const BEGUN = `window.begun = ( then ) => { const from = performance.now(); const look = () => document.getAnimations().some( ( one ) => 'paused' === one.playState ) && performance.now() - from < 600 ? requestAnimationFrame( look ) : then(); setTimeout( look ); };`;

/**
 * The page never gets wider than the window while the card and the links travel (specs/086 FR-008): read at every 16 ms of
 * the movement, held still, with the header where it stands and the first tile's shadow uncut.
 */
async function clipped( { pw, launch } ) {
	const wrong = [];
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) {
			const site = rendered( lang );
			const context = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
			await context.addInitScript( BEGUN );
			await serve( context, ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				return html_( route, name ? document_( site, lang, name ) : '' );
			} );
			for ( const width of [ 390, 1100, 1440, 1920 ] ) for ( const [ from, to ] of [ [ 'dashboard', 'orders' ], [ 'orders', 'dashboard' ] ] ) {
				const tab = await context.newPage();
				await tab.setViewportSize( { width, height: 900 } );
				await tab.goto( ORIGIN + site.pages[ from ].path );
				await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState && performance.getEntriesByName( location.origin + '/assets/js/account-morph.js' ).length );
				await tab.waitForTimeout( 300 );
				const seen = await tab.evaluate( ( path ) => new Promise( ( done ) => {
					document.addEventListener( 'navigation:swapped', () => begun( () => {
						const all = document.getAnimations();
						all.forEach( ( one ) => one.pause() );
						const page = document.scrollingElement;
						const frames = [];
						for ( let time = 0; time < 600; time += 16 ) {
							all.forEach( ( one ) => { one.currentTime = time; } );
							let cuts = 0;
							for ( let el = document.querySelector( '.mizzey-hub__tile' ); el && el !== document.body; el = el.parentElement ) { const { left, right } = el.getBoundingClientRect(); if ( 'visible' !== getComputedStyle( el ).overflowX && ( left > 0 || right < page.clientWidth ) ) cuts++; }
							frames.push( { over: page.scrollWidth - page.clientWidth, head: document.querySelector( 'header' ).getBoundingClientRect().top, cuts } );
						}
						done( { frames, moves: !! document.querySelector( '.mizzey-account-morph' ) } );
					} ) );
					[ ...document.querySelectorAll( '.mizzey-account-nav__links a' ) ].find( ( one ) => one.getClientRects().length && one.pathname === path ).click();
				} ), site.pages[ to ].path );
				const label = `${ engine } ${ lang } ${ width } ${ from } to ${ to }`;
				const over = Math.max( ...seen.frames.map( ( one ) => one.over ) );
				process.argv.includes( '--print' ) && console.log( `${ label }: ${ over } px too wide at most` );
				if ( ! seen.moves ) wrong.push( `${ label }: nothing travels` );
				if ( over > 0 ) wrong.push( `${ label }: the page is ${ over } px wider than the window on the way` );
				if ( new Set( seen.frames.map( ( one ) => one.head ) ).size > 1 || seen.frames[ 0 ].head ) wrong.push( `${ label }: the header moves` );
				if ( seen.frames.some( ( one ) => one.cuts ) ) wrong.push( `${ label }: a tile's shadow is cut` );
				await tab.close();
			}
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'the page is as wide as the window\n' + wrong.join( '\n' ) );
	console.log( 'ok - the page is never wider than the window while the card and the links travel: 390, 1100, 1440 and 1920, both engines, both languages' );
}

/**
 * Between the Overview and a section the member card and the row of links travel together from the places they had to the
 * places they have (specs/086 slice 2), in every browser the same way. `--print` says the boxes and times measured.
 */
async function morph( { pw, launch } ) {
	const wrong = [];
	const near = ( a, b, by = 1 ) => a && b && a.length === b.length && a.every( ( value, i ) => Math.abs( value - b[ i ] ) <= by );
	// Said before any script of the page: what the customer last saw, and a landing held still at its first moment.
	const watch = () => {
		const shown = ( query ) => [ ...document.querySelectorAll( query ) ].find( ( one ) => one.getClientRects().length );
		const box = ( el ) => { const b = el?.getBoundingClientRect(); return b && [ b.left, b.top, b.width, b.height ]; };
		// The first link's start edge: its look as the current one is 2 px wider.
		const edge = ( el ) => { const b = el?.getBoundingClientRect(); return b && [ 'rtl' === getComputedStyle( el ).direction ? b.right : b.left, b.top ]; };
		const ink = ( el ) => { let all = 1; for ( ; el; el = el.parentElement ) all *= getComputedStyle( el ).opacity; return all; };
		const part = ( query ) => { const el = shown( query ); return el ? ink( el ) : null; };
		window.at = () => {
			const copy = document.querySelector( '.mizzey-account-morph' );
			const card = shown( '.mizzey-hub__head > .mizzey-auth__member, .mizzey-account-nav > .mizzey-auth__member' );
			const first = shown( '.mizzey-account-nav__links' )?.querySelector( 'a' );
			return { card: box( copy || card ), links: edge( first ), copies: document.querySelectorAll( '.mizzey-account-morph' ).length, real: card && getComputedStyle( card ).visibility,
				clip: copy && getComputedStyle( copy ).overflowX, faces: copy && [ ...copy.children ].map( ( one ) => +getComputedStyle( one.firstElementChild ).opacity ), title: part( '.mizzey-account__title, .mizzey-wishlist__title' ), content: part( '.woocommerce-MyAccount-content > *' ), greeting: part( '.mizzey-hub__greeting' ), tiles: part( '.mizzey-hub__grid' ),
				ground: +getComputedStyle( shown( '.mizzey-account-nav' ) || document.body, '::before' ).opacity };
		};
		window.way = () => { const row = shown( '.mizzey-account-nav__links' ); return row?.getAnimations().find( ( one ) => one.effect.getKeyframes().some( ( { transform } ) => transform ) ); };
		window.timing = () => { const one = way(); return one && { ...one.effect.getComputedTiming(), now: one.currentTime, curve: one.effect.getTiming().easing }; };
		window.to = ( time ) => { stopped.forEach( ( one ) => { one.currentTime = time; } ); return { ...at(), share: way()?.effect.getComputedTiming().progress ?? null }; };
		window.go = () => stopped.forEach( ( one ) => one.play() );
		window.transitions = 0;
		const { startViewTransition } = Document.prototype;
		startViewTransition && ( Document.prototype.startViewTransition = function ( ...how ) { window.transitions++; return startViewTransition.apply( this, how ); } );
		window.scrolls = 0;
		document.addEventListener( 'navigation:before-leave', () => { window.before = at(); }, true );
		document.addEventListener( 'navigation:swapped', () => {
			window.stopped = null;
			if ( ! window.hold ) return;
			setTimeout( () => { window.held_ = at(); } );
			begun( () => { window.stopped = document.getAnimations(); stopped.forEach( ( one ) => one.pause() ); } );
		}, true );
	};
	const press = ( tab, href ) => tab.evaluate( ( path ) => [ ...document.querySelectorAll( '.mizzey-account-nav__links a' ) ].find( ( one ) => one.getClientRects().length && one.pathname === path ).click(), href );
	const ready = ( tab ) => tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
	const landedOn = ( tab, name ) => tab.waitForFunction( ( title ) => title === document.title && ( ! window.hold || window.stopped ), name );
	const settled = ( tab ) => tab.waitForFunction( () => ! document.getAnimations().some( ( one ) => 'running' === one.playState ) && ! document.querySelector( '.mizzey-account-morph' ) );
	for ( const engine of process.env.ENGINES?.split( ',' ) || [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( 'chromium' === engine ? launch : {} );
		for ( const lang of process.env.LANGS?.split( ',' ) || [ 'en', 'ar' ] ) for ( const width of [ 390, 1440 ] ) {
			const phone = 390 === width;
			const site = rendered( lang );
			const path_ = ( name ) => site.pages[ name ].path;
			let wait = null, answer = () => {}, refuse = false;
			const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: phone } );
			await context.addInitScript( BEGUN );
			await context.addInitScript( watch );
			await serve( context, async ( pathname, route ) => {
				const name = Object.keys( site.pages ).find( ( key ) => site.pages[ key ].path.toLowerCase() === pathname.toLowerCase() );
				if ( 'document' !== route.request().resourceType() ) { await wait; if ( refuse ) return route.abort().catch( () => {} ); }
				return html_( route, name ? document_( site, lang, name ).replace( `<title>${ name }`, `<title>${ 'typical' === name ? 'dashboard' : name }` ) : '' );
			} );
			const say = ( ...words ) => wrong.push( [ engine, lang, width, ...words ].join( ' ' ) );
			const errors = [];
			const open = async ( name, options = {} ) => {
				const tab = await context.newPage();
				options.still && await tab.emulateMedia( { reducedMotion: 'reduce' } );
				tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
				await tab.goto( ORIGIN + path_( name ) );
				await ready( tab );
				await tab.evaluate( () => document.fonts.ready );
				await tab.waitForFunction( () => performance.getEntriesByName( location.origin + '/assets/js/account-morph.js' ).length, null, { timeout: 3000 } ).catch( () => say( 'the module did not come after the page' ) );
				await tab.waitForTimeout( 400 );
				return tab;
			};
			const line = await ( async () => { const tab = await open( 'dashboard' ); const it = await tab.evaluate( () => document.querySelector( 'header' ).getBoundingClientRect().bottom ); await tab.close(); return it; } )();
			const full = phone ? 450 : 600;
			for ( const [ from, to ] of [ [ 'dashboard', 'orders' ], [ 'orders', 'dashboard' ] ] ) {
				const way = `${ from } to ${ to }`;
				const rest = await ( async () => { const tab = await open( to ); const it = await tab.evaluate( () => at() ); it.shot = await tab.screenshot( { animations: 'allow' } ); await tab.close(); return it; } )();
				const tab = await open( from );
				const old = await tab.evaluate( () => at() );
				await tab.evaluate( () => { window.hold = true; } );
				await press( tab, path_( to ) );
				await landedOn( tab, to );
				const timing = await tab.evaluate( () => timing() );
				if ( ! timing ) { say( way, 'nothing moves' ); await tab.close(); continue; }
				const start = await tab.evaluate( () => to( 0 ) );
				const middle = [];
				for ( const share of [ 0.15, 0.3, 0.5, 0.75 ] ) middle.push( await tab.evaluate( ( time ) => to( time ), share * full ) );
				const end = await tab.evaluate( ( time ) => to( time ), full - 0.01 );
				if ( process.argv.includes( '--print' ) ) {
					const from_ = ( [ x, y, w, h ] ) => [ x, y - line, w, h ].map( ( value ) => Math.round( value * 10 ) / 10 ).join( ', ' );
					console.log( `${ engine } ${ lang } ${ width } ${ way }: ${ timing.duration } ms ${ timing.curve }; card ${ [ start, ...middle, end ].map( ( one ) => from_( one.card ) ).join( ' | ' ) }; links ${ [ start, ...middle, end ].map( ( one ) => from_( one.links ) ).join( ' | ' ) }` );
				}
				if ( process.env.SHOTS ) for ( const [ i, share ] of [ 0, 0.33, 0.67, 0.999 ].entries() ) { await tab.evaluate( ( time ) => to( time ), share * full ); await tab.screenshot( { path: path.join( process.env.SHOTS, `${ engine }-${ lang }-${ width }-${ from }-${ i }.png` ) } ); }
				if ( timing.duration !== full || ! /cubic-bezier\(0?\.3, 0?\.1, 0?\.2, 1\)/.test( timing.curve ) ) say( way, `takes ${ timing.duration } ms on ${ timing.curve }` );
				if ( ! near( start.card, old.card ) || ! near( start.links, old.links ) ) say( way, `starts at ${ start.card } and ${ start.links }, not at ${ old.card } and ${ old.links }` );
				if ( ! near( end.card, rest.card ) || ! near( end.links, rest.links ) ) say( way, `ends at ${ end.card } and ${ end.links }, not at ${ rest.card } and ${ rest.links }` );
				if ( near( old.links, rest.links, 20 ) || ( ! phone && near( old.card.slice( 2 ), rest.card.slice( 2 ), 20 ) ) ) say( way, 'the two places are the same' );
				// Together and in straight lines: every part has gone the same share of its way.
				for ( const [ i, one ] of middle.entries() ) {
					const there = ( a, b ) => a.map( ( value, n ) => value + ( b[ n ] - value ) * one.share );
					if ( ! ( one.share > 0.02 && one.share < 0.999 ) || ! near( one.card, there( old.card, rest.card ) ) || ! near( one.links, there( old.links, rest.links ) ) ) say( way, `step ${ i }: at ${ one.share } the card is at ${ one.card } and the links at ${ one.links }` );
				}
				for ( const one of [ start, ...middle ] ) if ( 1 !== one.copies || 'hidden' !== one.real ) say( way, `${ one.copies } copies, the real card ${ one.real }` );
				if ( ! near( start.faces, [ 1, 1 ], 0.01 ) ) say( way, `the faces start at ${ start.faces }` );
				const crossed = await tab.evaluate( () => [ to( 100 ), to( 200 ) ].map( ( one ) => one.faces ) );
				if ( ! near( crossed[ 0 ], [ 1, 0.5 ], 0.02 ) || ! near( crossed[ 1 ], [ 1, 0 ], 0.01 ) ) say( way, `the faces cross as ${ JSON.stringify( crossed ) }` );
				// What the links pass over comes in after them.
				const lies = await tab.evaluate( ( times ) => times.map( ( time ) => to( time ) ), 'orders' === to ? [ full * 0.15 - 5, full * 0.15 + 160, full * 0.15 + 320, 160, 320 ] : [ full - 205, full - 100, full, 160, 320 ] );
				const inks = lies.map( ( one ) => 'orders' === to ? [ one.title, one.content ] : [ one.greeting ] );
				if ( inks[ 0 ].some( ( value ) => value > 0.01 ) || inks[ 1 ].some( ( value ) => ! ( value > 0.1 && value < 1 ) ) || inks[ 2 ].some( ( value ) => value < 0.99 ) ) say( way, `what lies under comes in as ${ JSON.stringify( inks ) }` );
				if ( 'dashboard' === to && ! ( start.tiles < 0.01 && lies[ 3 ].tiles > 0.1 && lies[ 3 ].tiles < 1 && lies[ 4 ].tiles > 0.99 ) ) say( way, `the tiles come in as ${ [ start, lies[ 3 ], lies[ 4 ] ].map( ( one ) => one.tiles ) }` );
				if ( 'orders' === to && ! phone && ! ( 0 === start.ground && lies[ 3 ].ground > 0.1 && lies[ 3 ].ground < 1 && lies[ 4 ].ground > 0.99 ) ) say( way, `the ground comes in as ${ [ start, lies[ 3 ], lies[ 4 ] ].map( ( one ) => one.ground ) }` );
				// The link that is pressed halfway is the one under the pointer.
				const under = await tab.evaluate( ( time ) => { to( time ); return [ ...document.querySelectorAll( '.mizzey-account-nav__links a' ) ].filter( ( one ) => one.getClientRects().length ).slice( 0, 3 ).map( ( one ) => { const b = one.getBoundingClientRect(); return one === document.elementFromPoint( Math.min( b.right, innerWidth ) - 6, b.top + b.height / 2 )?.closest( 'a' ); } ); }, full / 2 );
				if ( ! under.every( Boolean ) ) say( way, `halfway something lies over the links: ${ under }` );
				await tab.evaluate( () => { to( 0 ); window.hold = false; go(); } );
				await settled( tab );
				const after = await tab.evaluate( () => ( { ...at(), focus: document.activeElement?.tagName, scroll: scrollY, transitions: window.transitions } ) );
				if ( after.copies || 'visible' !== after.real || ! near( after.card, rest.card, 0.1 ) || ! near( after.links, rest.links, 0.1 ) ) say( way, `at rest ${ JSON.stringify( after ) }, not ${ JSON.stringify( { ...rest, shot: 0 } ) }` );
				if ( 'H1' !== after.focus || after.scroll ) say( way, `the focus is on ${ after.focus }, the page at ${ after.scroll }` );
				if ( after.transitions ) say( way, `the browser's own page change ran ${ after.transitions } times` );
				await tab.close();
			}
			// A second press halfway: from where the eye is, in the share of the time that is left.
			{
				const tab = await open( 'dashboard' );
				const home = await tab.evaluate( () => at() );
				await tab.evaluate( () => { window.hold = true; } );
				await press( tab, path_( 'orders' ) );
				await landedOn( tab, 'orders' );
				const section = await tab.evaluate( ( time ) => to( time ), full - 0.01 );
				for ( const share of [ 0.12, 0.35 ] ) {
					const seen = await tab.evaluate( ( time ) => to( time ), share * full );
					await tab.evaluate( () => { window.held_ = window.stopped = null; } );
					await press( tab, path_( 'dashboard' ) );
					await landedOn( tab, 'dashboard' );
					const [ start, timing, before ] = await tab.evaluate( () => [ to( 0 ), timing(), window.before ] );
					const left = Math.abs( seen.links[ 1 ] - home.links[ 1 ] ) / Math.abs( section.links[ 1 ] - home.links[ 1 ] );
					const long = Math.max( 240, full * left );
					if ( ! timing || ! near( before.card, seen.card ) || ! near( start.card, seen.card ) || ! near( start.links, seen.links ) ) say( `a press at ${ share }: starts at ${ start.card } and ${ start.links }, not at ${ seen.card } and ${ seen.links }` );
					else if ( Math.abs( timing.duration - long ) > 12 ) say( `a press at ${ share }: ${ timing.duration } ms for ${ left } of the way, not ${ long }` );
					if ( process.argv.includes( '--print' ) ) console.log( `${ engine } ${ lang } ${ width } a press at ${ share }: ${ left.toFixed( 2 ) } of the way left, ${ timing?.duration.toFixed( 0 ) } ms` );
					if ( start.copies !== 1 || Math.abs( start.faces?.[ 1 ] - seen.faces[ 0 ] + seen.faces[ 1 ] ) > 0.02 ) say( `a press at ${ share }: ${ start.copies } copies, faces ${ start.faces } after ${ seen.faces }` );
					// A rounded clip on this layer stops the browser's frames the first time it is drawn.
					if ( start.clip !== 'visible' ) say( `the card's copy clips what is in it (${ start.clip })` );
					await tab.evaluate( () => { window.hold = false; go(); } );
					await settled( tab );
					await tab.evaluate( () => { window.hold = true; } );
					await press( tab, path_( 'orders' ) );
					await landedOn( tab, 'orders' );
				}
				// From here on to another section: the same movement goes on.
				const seen = await tab.evaluate( ( time ) => to( time ), full / 2 );
				await tab.evaluate( () => { window.stopped = null; } );
				await press( tab, path_( 'edit-address' ) );
				await landedOn( tab, 'edit-address' );
				const on = await tab.evaluate( () => ( { ...at(), now: timing()?.now } ) );
				if ( ! near( on.card, seen.card, 2 ) || ! near( on.links, seen.links, 2 ) ) say( `on to another section: the card and links jump from ${ seen.card } and ${ seen.links } to ${ on.card } and ${ on.links }` );
				await tab.evaluate( () => { window.hold = false; go(); } );
				await settled( tab );
				// Section to section, at rest: nothing travels.
				await tab.evaluate( () => { window.hold = true; } );
				await press( tab, path_( 'orders' ) );
				await landedOn( tab, 'orders' );
				const still = await tab.evaluate( () => ( { ...at(), moves: !! way() } ) );
				if ( still.moves || still.copies ) say( 'from section to section the card or the links travel' );
				await tab.evaluate( () => { window.hold = false; go(); } );
				await settled( tab );
				// A real press on a moving link.
				await press( tab, path_( 'dashboard' ) );
				await landedOn( tab, 'dashboard' );
				await tab.waitForTimeout( 60 );
				const spot = await tab.evaluate( ( path ) => { const b = [ ...document.querySelectorAll( '.mizzey-account-nav__links a' ) ].find( ( one ) => one.getClientRects().length && one.pathname === path ).getBoundingClientRect(); return [ b.left + b.width / 2, b.top + b.height / 2 ]; }, path_( 'orders' ) );
				await tab.mouse.click( ...spot );
				await landedOn( tab, 'orders' ).catch( () => say( 'a link pressed on its way did not take the press' ) );
				// Resized on its way: the page at rest.
				await press( tab, path_( 'dashboard' ) );
				await landedOn( tab, 'dashboard' );
				await tab.setViewportSize( { width: width - 20, height: 900 } );
				// The browser says so with its next frame, which on a busy machine is late: still well inside the movement.
				await tab.waitForFunction( () => ! at().copies, null, { timeout: 300 } ).catch( () => {} );
				const sized = await tab.evaluate( () => ( { ...at(), moves: !! way() } ) );
				if ( sized.copies || sized.moves || 'visible' !== sized.real ) say( `resized on its way: ${ JSON.stringify( sized ) }` );
				await tab.close();
			}
			// The browser's Back and Forward: the same movement, from where the card and the links stood to where they stand.
			{
				const tab = await open( 'dashboard' );
				const places = { dashboard: await tab.evaluate( () => at() ) };
				await press( tab, path_( 'orders' ) );
				await landedOn( tab, 'orders' );
				await settled( tab );
				places.orders = await tab.evaluate( () => at() );
				for ( const [ how, from, to ] of [ [ 'goBack', 'orders', 'dashboard' ], [ 'goForward', 'dashboard', 'orders' ] ] ) {
					await tab.evaluate( () => { window.stopped = null; window.hold = true; } );
					await tab.evaluate( ( back ) => back ? history.back() : history.forward(), 'goBack' === how );
					await landedOn( tab, to );
					const start = await tab.evaluate( () => ( { ...to( 0 ), moves: !! way() } ) );
					if ( ! start.moves || 1 !== start.copies || ! near( start.card, places[ from ].card ) || ! near( start.links, places[ from ].links ) ) say( `${ how }: starts at ${ start.card } and ${ start.links }, ${ start.copies } copies, not at ${ places[ from ].card } and ${ places[ from ].links }` );
					await tab.evaluate( () => { window.hold = false; go(); } );
					await settled( tab );
					const rest = await tab.evaluate( () => at() );
					if ( rest.copies || 'visible' !== rest.real || ! near( rest.card, places[ to ].card ) || ! near( rest.links, places[ to ].links ) ) say( `${ how }: at rest ${ JSON.stringify( rest ) }, not ${ JSON.stringify( places[ to ] ) }` );
				}
				await tab.close();
			}
			// The answer is slow: the placeholder first, the card and links where they were, then the movement.
			{
				const tab = await open( 'dashboard' );
				const old = await tab.evaluate( () => at() );
				await tab.evaluate( () => { window.hold = true; } );
				wait = new Promise( ( done ) => { answer = done; } );
				await press( tab, path_( 'orders' ) );
				await tab.waitForSelector( '.mizzey-nav-skeleton' );
				await tab.waitForTimeout( 200 );
				const during = await tab.evaluate( () => ( { ...at(), moves: !! way() } ) );
				if ( during.copies || during.moves || ! near( during.card, old.card ) || ! near( during.links, old.links ) ) say( `while the answer is awaited: ${ JSON.stringify( during ) }` );
				answer();
				wait = null;
				await landedOn( tab, 'orders' );
				const start = await tab.evaluate( () => ( { ...to( 0 ), moves: !! way() } ) );
				if ( ! start.moves || ! near( start.card, old.card ) || ! near( start.links, old.links ) ) say( `after the placeholder: ${ JSON.stringify( start ) }` );
				// It goes as the page comes in: at every moment the two together show 0.85 of one of them (FR-010). The least measured
				// is 0.87; the 0.03 under the promise is for measuring, at every 10 ms and with the engine's own rounding.
				const least = 0.82;
				const both = await tab.evaluate( ( times ) => times.map( ( time ) => { const { content } = to( time ); const bones = document.querySelector( 'body > .mizzey-nav-skeleton' ); return 1 - ( 1 - ( bones ? +getComputedStyle( bones ).opacity : 0 ) ) * ( 1 - content ); } ), Array.from( { length: full / 10 }, ( one, i ) => 10 * i ) );
				if ( process.argv.includes( '--print' ) ) console.log( `${ engine } ${ lang } ${ width } after a slow answer: at least ${ Math.min( ...both ).toFixed( 2 ) } shows, under ${ least } for ${ 10 * both.filter( ( one ) => one < least ).length } ms` );
				if ( both.some( ( one ) => one < least ) ) say( `after the placeholder only ${ Math.min( ...both ).toFixed( 2 ) } shows, under ${ least } for ${ 10 * both.filter( ( one ) => one < least ).length } ms` );
				await tab.close();
			}
			// Out of the window, reduced motion, and an answer that never comes.
			{
				const tab = await open( 'typical' );
				await tab.evaluate( () => { document.body.style.minHeight = '3000px'; scrollTo( 0, 1200 ); window.hold = true; } );
				await press( tab, path_( 'orders' ) );
				await landedOn( tab, 'orders' );
				if ( await tab.evaluate( () => !! way() || document.querySelectorAll( '.mizzey-account-morph' ).length ) ) say( 'a card and links that were out of the window travel' );
				await tab.close();
				const quiet = await open( 'dashboard', { still: true } );
				await quiet.evaluate( () => { window.hold = true; } );
				await press( quiet, path_( 'orders' ) );
				await landedOn( quiet, 'orders' );
				const calm = await quiet.evaluate( () => ( { ...at(), moves: stopped.length } ) );
				if ( calm.moves || calm.copies || 1 !== calm.content || 1 !== calm.title ) say( `with reduced motion: ${ JSON.stringify( calm ) }` );
				await quiet.close();
				const lost = await open( 'dashboard' );
				refuse = true;
				await press( lost, path_( 'orders' ) );
				await lost.waitForFunction( () => 'orders' === document.title );
				refuse = false;
				if ( await lost.evaluate( () => document.querySelectorAll( '.mizzey-account-morph' ).length ) ) say( 'an answer that did not come leaves a copy' );
				await lost.close();
			}
			errors.length && say( errors.join( '; ' ) );
			await context.close();
		}
		await browser.close();
	}
	assert.deepEqual( wrong, [], 'the card and the links between the Overview and a section\n' + wrong.join( '\n' ) );
	console.log( 'ok - the card and the links travel between the Overview and a section, both engines, both languages, 390 and 1440' );
}

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const sites = { en: rendered( 'en' ), ar: rendered( 'ar' ) };
	// `--only=forms` (or refusals, header, parts, taps, arrival, late, words, kept, fallback, overtaken, leaving, rewritten, boards, rail, pills, line, quick, unseen, glide, clipped, morph, measure) runs that check alone; `--measure` is the measuring pass, as it always was.
	const checks = { forms, refusals, header, parts, taps, arrival, late, words, kept, fallback, overtaken, leaving, rewritten, boards, rail, pills, line, quick, unseen, glide, clipped, morph, measure };
	const only = process.argv.includes( '--measure' ) ? 'measure' : ( process.argv.find( ( one ) => one.startsWith( '--only=' ) ) || '' ).slice( 7 );
	if ( only ) return checks[ only ]( loaded, sites );
	for ( const check of Object.values( checks ) ) await check( loaded, sites );
	for ( const [ engine, lang, width, touch ] of [ [ 'chromium', 'en', 1280, false ], [ 'chromium', 'ar', 390, true ], [ 'webkit', 'en', 390, true ], [ 'webkit', 'ar', 1280, false ] ] ) {
		let browser;
		try {
			browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} );
		} catch ( error ) {
			console.log( `SKIP ${ engine }: ${ String( error ).split( '\n' )[ 0 ] }` );
			continue;
		}
		const site = sites[ lang ];
		const at = ( name ) => site.pages[ name ].path;
		const hrefOf = ( name ) => ORIGIN + at( name );
		const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: touch, isMobile: touch, ignoreHTTPSErrors: true } );
		const served = [];
		let slow = 0, ended = false, who = 'mona';
		await context.route( '**/*', async ( route ) => {
			const { pathname } = new URL( route.request().url() );
			const script = { '/wp.js': WP, '/start.js': `import { start } from 'mizzey-theme/going'; start( () => {} );` }[ pathname ];
			if ( script || pathname.startsWith( '/assets/' ) ) {
				const file = path.join( THEME, pathname );
				if ( ! script && ! fs.existsSync( file ) ) return route.fulfill( { status: 404, body: '' } );
				return route.fulfill( { contentType: script || pathname.endsWith( '.js' ) ? 'text/javascript' : pathname.endsWith( '.css' ) ? 'text/css' : 'application/octet-stream', body: script || fs.readFileSync( file ) } );
			}
			const name = Object.keys( site.pages ).find( ( key ) => at( key ).toLowerCase() === pathname.toLowerCase() );
			if ( ! name ) return route.fulfill( { status: 404, contentType: 'text/html', body: '' } );
			const inPlace = 'document' !== route.request().resourceType();
			served.push( { name, inPlace } );
			slow && inPlace && await new Promise( ( resolve ) => setTimeout( resolve, slow ) );
			return route.fulfill( { contentType: 'text/html; charset=utf-8', headers: { 'cache-control': 'no-store, private' }, body: document_( site, lang, name, ! ended, 3, who ) } ).catch( () => {} );
		} );
		const tab = await context.newPage();
		const errors = [];
		tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await tab.goto( hrefOf( 'dashboard' ) );
		const label = `${ engine } ${ lang } ${ width }`;
		const booted = await tab.evaluate( () => booted );
		const press = async ( selector ) => { const link = tab.locator( selector ).first(); await link.scrollIntoViewIfNeeded(); return touch ? link.tap() : link.click(); };
		const pill = ( name ) => `${ PILLS } a[href="${ hrefOf( name ) }"]`;
		const settle = async ( name ) => {
			await tab.waitForFunction( ( [ content, title ] ) => document.querySelector( content ) && document.title === title && ! document.querySelector( '.mizzey-nav-skeleton' ), [ CONTENT[ name ], name ], { timeout: 8000 } );
			await tab.waitForTimeout( 700 ); // The pill's slide and the crossfade end.
		};
		const same = async ( why ) => assert.equal( await tab.evaluate( () => booted ), booted, `${ label }: ${ why } is not a page load` );
		const held = () => tab.evaluate( () => [ ...held.values() ].sort() );
		const go = async ( name, selector = pill( name ) ) => { await press( selector ); await settle( name ); await same( name ); };

		// Overview, Addresses, Profile and Back, then all again: in place, titled, marked, and nothing left behind.
		await tab.waitForTimeout( 300 );
		const trips = [];
		for ( let trip = 0; trip < 3; trip++ ) {
			await go( 'edit-address' );
			assert.equal( await tab.locator( `${ PILLS } [aria-current="page"]` ).first().getAttribute( 'href' ), hrefOf( 'edit-address' ), `${ label }: the Addresses pill is the current one` );
			assert.equal( new URL( tab.url() ).pathname.toLowerCase(), at( 'edit-address' ).toLowerCase(), `${ label }: the address follows` );
			assert.equal( await tab.evaluate( () => document.activeElement.matches( 'h1' ) && document.activeElement.textContent === document.querySelector( 'main h1' ).textContent ), true, `${ label }: the heading has the focus` );
			assert.equal( await tab.evaluate( () => document.activeElement.matches( ':focus-visible' ) && getComputedStyle( document.activeElement ).outlineStyle !== 'none' ), false, `${ label }: no ring after a press` );
			// Its script works on this visit, and once: the Delete dialog opens and Escape closes it.
			await press( '[data-address-delete="a1"]' );
			await tab.waitForSelector( '#mizzey-delete-a1[open]', { timeout: 3000 } );
			await tab.keyboard.press( 'Escape' );
			await tab.waitForFunction( () => ! document.querySelector( 'dialog[open]' ), null, { timeout: 3000 } );
			await go( 'edit-account' );
			assert.equal( await tab.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-profile__card' ) ).borderStyle !== 'none' || getComputedStyle( document.querySelector( '.mizzey-profile__card' ) ).paddingTop !== '0px' ), true, `${ label }: Profile's own styles are there` );
			// Its scripts work on this visit: the password card opens in place, and the phone is grouped as it is typed.
			await press( '[data-mizzey-profile-open]' );
			assert.equal( await tab.locator( '[data-mizzey-profile-opened]' ).isVisible(), true, `${ label }: the password card opens on visit ${ trip + 1 }` );
			await tab.fill( '#billing_phone', '' );
			await tab.type( '#billing_phone', '1016999700' );
			assert.equal( await tab.inputValue( '#billing_phone' ), '10 1699 9700', `${ label }: the phone field groups the number on visit ${ trip + 1 }` );
			assert.equal( await tab.locator( '[data-mizzey-profile-card="signin"] [data-mizzey-profile-save]' ).getAttribute( 'aria-disabled' ) !== 'true', true, `${ label }: a change wakes Save` );
			const before = served.length;
			await tab.goBack();
			await settle( 'edit-address' );
			await same( 'Back' );
			assert.deepEqual( served.slice( before ).map( ( one ) => one.name ), [ 'edit-address' ], `${ label }: Back asks the server again` );
			await go( 'dashboard' );
			trips.push( await held() );
		}
		assert.deepEqual( trips[ 2 ], trips[ 1 ], `${ label }: a visit leaves no listener behind` );
		console.log( `ok - ${ label }: the sections open in place, their scripts work on every visit and leave nothing` );

		// Back from an address book with nothing in it (no dialog to hide a line in): one request, and no word of a failure.
		await go( 'edit-account' );
		await go( 'edit-address' );
		await tab.evaluate( () => { document.querySelectorAll( '.mizzey-addresses dialog' ).forEach( ( dialog ) => dialog.remove() ); window.said = 0;
			new MutationObserver( () => { said += [ ...document.querySelectorAll( '.mizzey-addresses__request-error' ) ].filter( ( line ) => line.textContent ).length; } ).observe( document.body, { childList: true, subtree: true, characterData: true } ); } );
		const asked = served.length;
		slow = 120;
		await tab.goBack();
		await settle( 'edit-account' );
		slow = 0;
		assert.deepEqual( [ served.slice( asked ).map( ( one ) => one.name ), await tab.evaluate( () => said ) ], [ [ 'edit-account' ], 0 ], `${ label }: Back from Addresses asks once and says no failure` );

		// A page the browser kept whole, with a form half typed: the quiet refresh leaves it alone.
		await tab.fill( '#account_first_name', 'Salma' );
		await tab.evaluate( () => { document.activeElement.blur(); window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ); } );
		await tab.waitForTimeout( 900 );
		assert.equal( await tab.inputValue( '#account_first_name' ), 'Salma', `${ label }: what was typed stays after the browser brings the page back` );
		await go( 'dashboard' );
		console.log( `ok - ${ label }: Back from Addresses, and a kept page with a form half typed` );

		// Nothing of the account is kept in the browser, nor asked for before it is pressed.
		assert.equal( await tab.evaluate( () => /Abbas|mona@example|mizzey-(hub|addresses|profile)/.test( JSON.stringify( sessionStorage ) + JSON.stringify( localStorage ) ) ), false, `${ label }: nothing of the account in the browser's storage` );
		const quiet = served.length;
		touch || await tab.hover( pill( 'edit-address' ) );
		await tab.waitForTimeout( 500 );
		assert.equal( served.length, quiet, `${ label }: nothing is asked for ahead` );
		if ( ! touch ) {
			// The Overview too, from another section: it holds the name, the last order and the address.
			await go( 'edit-account' );
			const before = served.length;
			await tab.hover( pill( 'dashboard' ) );
			await tab.waitForTimeout( 500 );
			assert.equal( served.length, before, `${ label }: nor does a hover on the Overview` );
			await go( 'dashboard' );
		}
		assert.equal( await tab.locator( 'script[type="speculationrules"]' ).count(), 0, `${ label }: no speculation rules` );

		// A fast answer never shows the skeleton; a slow one does, and nothing the pages share moves.
		await tab.evaluate( () => { window.bones = 0; new MutationObserver( () => { bones += document.querySelectorAll( '.mizzey-nav-skeleton' ).length; } ).observe( document.body, { childList: true, subtree: true } ); } );
		// On a busy machine an answer may not be fast: three goes, and one without a skeleton is enough.
		for ( let i = 0; i < 3; i++ ) {
			await tab.evaluate( () => ( bones = 0 ) );
			await go( 'edit-address' );
			if ( ! await tab.evaluate( () => bones ) || 2 === i ) break;
			await go( 'dashboard' );
		}
		assert.equal( await tab.evaluate( () => bones ), 0, `${ label }: no skeleton for a fast answer` );
		slow = 3000;
		const boxes = () => tab.evaluate( () => Object.fromEntries( Object.entries( { title: '.mizzey-account__title', pills: '.mizzey-account-nav__links', member: '.mizzey-account-nav > :first-child' } ).map( ( [ key, query ] ) => {
			const box = document.querySelector( query ).getBoundingClientRect();
			return [ key, [ box.top + scrollY, box.height ].map( Math.round ) ];
		} ) ) );
		const top = ( query ) => tab.evaluate( ( q ) => { const box = document.querySelector( q ).getBoundingClientRect(); return { top: Math.round( box.top + scrollY ), left: Math.round( box.left ), width: Math.round( box.width ), height: Math.round( box.height ) }; }, query );
		const still = await boxes();
		await press( pill( 'edit-account' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton--panel', { timeout: 8000 } );
		await tab.waitForTimeout( 300 );
		// On a phone, from the press on: Profile's Arabic title has two lines, and its English one is drawn 25/33
		// (C1-Profile-Reorganised) where the other sections' is 28/34 (C1-Account).
		const title = 390 !== width ? still.title[ 1 ] : 'ar' === lang ? 2 * still.title[ 1 ] : 33;
		if ( 'en' === lang && 390 === width ) assert.equal( still.title[ 1 ], 34, `${ label }: a section's title is 34 tall` );
		assert.deepEqual( await boxes(), { ...still, title: [ still.title[ 0 ], title ] }, `${ label }: the head, the card and the pills stay where they are` );
		assert.equal( await tab.locator( '.woocommerce-MyAccount-content' ).getAttribute( 'aria-busy' ), 'true', `${ label }: the panel is busy` );
		const drawn = await top( '.mizzey-nav-skeleton__profile-card' );
		// One filled pill in every frame, pressed or landed.
		await tab.evaluate( ( rail ) => { window.most = 0; window.watch = true; const look = () => {
			const indigo = getComputedStyle( document.querySelector( rail + ' [aria-current="page"]' ) || document.body ).backgroundColor;
			most = Math.max( most, [ ...document.querySelectorAll( rail + ' a' ) ].filter( ( a ) => indigo !== 'rgba(0, 0, 0, 0)' && getComputedStyle( a ).backgroundColor === indigo ).length ); watch && requestAnimationFrame( look ); }; look(); }, PILLS );
		await settle( 'edit-account' );
		assert.ok( await tab.evaluate( () => { watch = false; return most; } ) <= 1, `${ label }: one filled pill at a time` );
		const real = await top( '.mizzey-profile__card' );
		console.log( `# ${ label } profile card, skeleton ${ JSON.stringify( drawn ) } real ${ JSON.stringify( real ) }` );
		for ( const side of [ 'top', 'left', 'width' ] ) assert.ok( Math.abs( drawn[ side ] - real[ side ] ) <= 1, `${ label }: the first Profile card lands where its skeleton was (${ side } ${ drawn[ side ] } and ${ real[ side ] })` );

		await press( pill( 'edit-address' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton--panel', { timeout: 8000 } );
		const card = await top( '.mizzey-nav-skeleton__address-card' );
		await settle( 'edit-address' );
		const landed = await top( '.mizzey-addresses__card' );
		console.log( `# ${ label } address card, skeleton ${ JSON.stringify( card ) } real ${ JSON.stringify( landed ) }` );
		for ( const side of [ 'top', 'left', 'width' ] ) assert.ok( Math.abs( card[ side ] - landed[ side ] ) <= 1, `${ label }: the first address card lands where its skeleton was (${ side } ${ card[ side ] } and ${ landed[ side ] })` );
		assert.deepEqual( ( await boxes() ).pills, still.pills, `${ label }: the pills did not move` );

		// To the Overview the real card and links stay where they are, and the rest shows its own shape.
		const row = async () => [ await top( '.mizzey-auth__member' ), await top( '.mizzey-account-nav__links' ) ];
		let there = await row();
		await press( pill( 'dashboard' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton .mizzey-nav-skeleton__hub', { timeout: 8000 } );
		assert.deepEqual( await row(), there, `${ label }: the card and the pills stay while the Overview waits` );
		const bones = { grid: await top( '.mizzey-nav-skeleton__hub' ) };
		await settle( 'dashboard' );
		const now = { grid: await top( '.mizzey-hub__grid' ) };
		console.log( `# ${ label } overview, skeleton ${ JSON.stringify( bones ) } real ${ JSON.stringify( now ) }` );
		for ( const key of Object.keys( now ) ) assert.ok( Math.abs( bones[ key ].top - now[ key ].top ) <= 2, `${ label }: the Overview's ${ key } lands where its skeleton was (${ bones[ key ].top } and ${ now[ key ].top })` );

		// Back to a section from there: the card and the links stay again. Its first card waits under them, lower than it lands (LANDS).
		there = await row();
		await press( pill( 'edit-address' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton .mizzey-nav-skeleton__address-card', { timeout: 8000 } );
		assert.deepEqual( await row(), there, `${ label }: the card and the pills stay while a section waits` );
		assert.ok( ( await top( '.mizzey-nav-skeleton__address-card' ) ).top >= there[ 1 ].top + there[ 1 ].height, `${ label }: its first card waits under the pills` );
		await settle( 'edit-address' );
		await press( pill( 'dashboard' ) );
		await settle( 'dashboard' );

		// The sign-in card's page, loaded and at rest: Chromium drops an address opened within milliseconds of a load.
		const signedOut = async () => {
			await tab.waitForSelector( '#sign-in-card', { timeout: 20000 } );
			await tab.waitForLoadState();
			await tab.waitForTimeout( 300 );
		};

		// Two quick presses: the last one wins.
		slow = 400;
		await press( pill( 'edit-address' ) );
		await press( '#menu-profile' );
		await settle( 'edit-account' );
		await same( 'the second press' );

		// The session ended: the sign-in card comes with a page load, never under a signed-in header.
		slow = 0;
		ended = true;
		await press( pill( 'edit-address' ) );
		await signedOut();
		assert.notEqual( await tab.evaluate( () => window.booted ), booted, `${ label }: an ended session loads the page in full` );
		// Chromium's own word about a cross-page transition cut short: early-taps.js answers it on the site (search.cjs).
		assert.deepEqual( errors.filter( ( error ) => ! /Transition was aborted because of invalid state/.test( error ) ), [], `${ label }: no script error` );
		// The same when the browser brings a kept page back after the sign-in ended: never kept for what was typed in it, or
		// for a dialog that is open.
		for ( const [ name, make ] of [ [ 'a form half typed', () => { const el = document.querySelector( '#account_first_name' ); el.value = 'Salma'; el.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } ], [ 'a dialog open', () => document.body.appendChild( document.createElement( 'dialog' ) ).showModal() ] ] ) {
			ended = false;
			await tab.goto( hrefOf( 'edit-account' ) );
			await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
			await tab.waitForTimeout( 400 );
			await tab.evaluate( make );
			ended = true;
			await tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
			await signedOut();
			assert.equal( await tab.locator( '[data-mizzey-profile]' ).count(), 0, `${ label }: ${ name } does not keep a private page on screen after the sign-in ended` );
		}
		// And from an address form, whose own script reads the book for the section's link.
		ended = false;
		await tab.goto( hrefOf( 'edit-address' ) );
		await tab.waitForSelector( '.mizzey-addresses [data-address-nav]', { timeout: 20000 } );
		await tab.waitForFunction( () => 'ready' === document.documentElement.dataset.navigationState );
		await tab.waitForTimeout( 400 );
		await press( '.mizzey-addresses [data-address-nav]' );
		await tab.waitForURL( /address_view=/ );
		ended = true;
		await press( pill( 'edit-address' ) );
		await signedOut();
		assert.equal( await tab.locator( '.mizzey-addresses' ).count(), 0, `${ label }: an address form does not keep the book on screen after the sign-in ended` );
		// Another customer signed in, in another tab: their page loads in full, and nothing of the first one's stays.
		ended = false;
		await tab.goto( hrefOf( 'dashboard' ) );
		await tab.waitForTimeout( 400 );
		const first = await tab.evaluate( () => booted );
		assert.equal( await tab.locator( '.mizzey-icon--bag ~ .mizzey-header__account-hint' ).textContent(), '3 on the way' );
		who = 'salma';
		await press( pill( 'edit-account' ) );
		await tab.waitForFunction( () => 'salma@example.com' === document.querySelector( '.mizzey-header__account-email' )?.textContent, null, { timeout: 8000 } );
		await tab.waitForFunction( () => window.booted );
		assert.notEqual( await tab.evaluate( () => window.booted ), first, `${ label }: another customer's page is a page load` );
		assert.equal( await tab.locator( '.mizzey-icon--bag ~ .mizzey-header__account-hint' ).count(), 0, `${ label }: the first customer's orders are not beside the second's address` );
		console.log( `ok - ${ label }: skeletons, one pill, two presses, an ended session and another customer's` );
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
