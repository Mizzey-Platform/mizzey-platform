/**
 * Database-free checks that a signed-in shopper's My Account sections open in place (specs/071 FR-025), in a real
 * browser with the theme's own page layer, scripts, styles and settings. PHP prints the settings (inc/navigation.php)
 * and the sections (inc/account-hub.php, account-addresses.php, account-profile.php), and Playwright's request routing
 * serves them on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/account-in-place-unit.cjs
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

const RENDER = `namespace MizzeySite\\Account { class AddressBook { const LENGTHS = []; public static function all($id) { $one = ['id' => 'a1', 'default' => true, 'first_name' => 'Mona', 'last_name' => 'Adel', 'phone' => '+20 100 000 0000', 'state' => 'C', 'city' => 'nasr', 'district' => 'd7', 'place' => 'apartment', 'address_1' => '12 Abbas El Akkad', 'building' => '4', 'floor' => '3', 'apartment' => '9', 'landmark' => '']; return [$one, ['id' => 'a2', 'default' => false] + $one]; } }
	class AddressForm { public static function locations($v) { return ['city' => ['nasr' => 'Nasr City'], 'district' => ['d7' => 'District 7']]; } public static function district($a) { return 'District 7'; } } }
namespace MizzeySite\\Checkout { class EgyptianAddress { public static function line(...$a) { return implode(', ', array_filter($a)); } } class CheckoutAddress { public static function grouped($p) { return $p; } } }
namespace MizzeySite\\Accounts { class CustomerKey { public static function national($v) { return $v; } }
	class CodeStep { public static function __callStatic($n, $a) { return null; } } class CompleteProfile { public static function refused() { return null; } }
	class MarketingConsent { public static function given($id) { return false; } }
	class Profile { const CARD = 'mizzey_profile_card'; const NEWS = 'mizzey_news'; const CARDS = ['password' => ['password_current', 'password_1', 'password_2']];
		public static function __callStatic($name, $a) { return ['errors' => [], 'notice' => '', 'place' => '', 'card' => '', 'takeSuccess' => ''][$name] ?? ('kept' === $name ? null : false); } } }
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
function is_admin_bar_showing() { return false; } function is_user_logged_in() { return true; } function is_admin() { return false; } function is_customize_preview() { return false; } function is_embed() { return false; } function is_feed() { return false; }
function is_checkout() { return false; } function is_cart() { return false; } function is_account_page() { return true; } function is_wc_endpoint_url($e) { return $e === $GLOBALS['on']; } function get_option($n, $d = '') { return $d; }
function get_theme_file_path($f) { return $GLOBALS['theme'] . '/' . $f; } function get_theme_file_uri($f) { return 'http://store.test/' . $f; } function add_query_arg($k, $v, $u = null) { return is_array($k) ? $v . '?' . http_build_query($k) : $u . '?' . $k . '=' . $v; }
function wc_get_page_permalink($p) { return 'myaccount' === $p ? ACCOUNT : 'http://store.test/' . $p . '/'; } function wc_get_account_endpoint_url($e) { return 'dashboard' === $e ? ACCOUNT : ACCOUNT . rawurlencode(SLUGS[$e] ?? $e) . '/'; }
function get_current_user_id() { return 7; } function wp_get_current_user() { return new WP_User(); } function get_user_meta(...$a) { return '1001234567'; } function wp_create_nonce($a) { return 'nonce'; } function wp_nonce_field(...$a) { return ''; } function wp_date($f, $t = 0) { return date($f, $t); }
class WP_User { public $ID = 7; public $first_name = 'Mona'; public $last_name = 'Adel'; public $display_name = 'Mona'; public $user_email = 'mona@example.com'; public $user_registered = '2026-01-01 00:00:00'; }
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function get_all_registered() { return []; } }
class MizzeyQuery { public function get_query_vars() { return SLUGS; } public function get_current_endpoint() { return 'dashboard' === $GLOBALS['on'] ? '' : $GLOBALS['on']; } }
class MizzeyCountries { public function get_states($c) { return ['C' => 'Cairo']; } }
function WC() { return (object) ['query' => new MizzeyQuery(), 'countries' => new MizzeyCountries()]; }
foreach (['icons', 'components', 'navigation', 'account-hub', 'account-addresses', 'account-profile'] as $file) { require $theme . '/inc/' . $file . '.php'; }
$hub = 'MizzeySite\\\\Theme\\\\AccountHub\\\\'; $element = 'MizzeySite\\\\Theme\\\\Components\\\\element';
$pages = [];
foreach (['dashboard', 'edit-address', 'edit-account'] as $on) {
	$GLOBALS['on'] = $on; $user = wp_get_current_user();
	if ('dashboard' === $on) {
		$tile = fn($class, $title, $to) => $element('section', ['class' => 'mizzey-hub__tile ' . $class], ('' === $to ? $element('h2', [], $title) : ($hub . 'tile_heading')($to, $title)) . '<p>One line of it.</p>');
		$inner = $element('div', ['class' => 'mizzey-hub'], $element('div', ['class' => 'mizzey-hub__head'], MizzeySite\\Theme\\Account\\member_card($user) . '<div class="mizzey-hub__greeting"><h1 class="mizzey-hub__title" tabindex="-1" data-mizzey-focus>Hello, Mona</h1><p>No orders yet.</p></div>')
			. ($hub . 'section_links')('dashboard') . $element('div', ['class' => 'mizzey-hub__grid'], $tile('mizzey-hub__latest', 'Latest', '') . $tile('', 'Addresses', 'edit-address') . $tile('', 'Profile', 'edit-account')));
		$body = $element('div', ['class' => 'woocommerce-MyAccount-content'], $inner);
	} else {
		$inner = 'edit-account' === $on ? MizzeySite\\Theme\\AccountProfile\\page() : $element('div', ['class' => 'mizzey-addresses', 'data-view' => 'book', 'data-book-url' => wc_get_account_endpoint_url('edit-address'), 'data-title' => 'Addresses', 'data-document-title' => 'Addresses'], MizzeySite\\Theme\\AccountAddresses\\book());
		$body = ($hub . 'inner_head')() . ($hub . 'navigation')() . $element('div', ['class' => 'woocommerce-MyAccount-content'], $inner);
	}
	$pages[$on] = ['path' => parse_url(wc_get_account_endpoint_url($on), PHP_URL_PATH), 'body' => '<main class="mizzey-account">' . $body . '</main>'];
}
echo json_encode(['pages' => $pages, 'config' => InPlaceNavigation\\config()]); }`;
const rendered = ( lang ) => JSON.parse( execFileSync( 'php', [ '-d', 'error_reporting=E_ALL&~E_DEPRECATED', '-r', RENDER, '--', lang, THEME ], { encoding: 'utf8', maxBuffer: 8e6 } ) );

const WP = `const run = ( f ) => f; const h = { sessionId: 's', getRegionRootFragment: () => ( {} ), toVdom: () => ( {} ), render() {}, batch: run, populateServerData() {}, parseServerData: () => ( {} ), h() {}, cloneElement() {} };
export const store = ( n, d = {} ) => ( { state: {}, actions: {}, ...d } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = run; export const getConfig = () => ( {} ); export const privateApis = () => h;`;
const LAYER = 'in-place-navigation';
const IMPORTS = { '@wordpress/interactivity': '/wp.js', [ LAYER ]: '/assets/js/navigation/index.js', 'mizzey-theme/going': '/assets/js/going.js', 'mizzey-theme/account': '/assets/js/account.js', 'mizzey-theme/phone': '/assets/js/phone.js', 'mizzey-theme/password-meter': '/assets/js/password-meter.js', 'mizzey-theme/policies': '/assets/js/policies.js' };
for ( const part of [ 'lifecycle', 'events', 'progress', 'swap', 'cache', 'prefetch', 'router' ] ) {
	IMPORTS[ `${ LAYER }/${ part }` ] = `/assets/js/navigation/${ part }.js`;
}
// What each section loads of its own, as its assets() does.
const OWN = { dashboard: {}, 'edit-address': { css: [ 'account-addresses' ], js: [ 'account-addresses' ] }, 'edit-account': { css: [ 'account-profile', 'password-meter' ], modules: [ 'phone', 'account' ] } };
// Counts the listeners on the page and the window that are still there: one taken off, or whose signal ended, is not.
const COUNT = `window.held = new Map(); for ( const on of [ window, document ] ) { const add = on.addEventListener.bind( on ), drop = on.removeEventListener.bind( on );
on.addEventListener = ( type, does, how ) => { const key = [ on === window ? 'w' : 'd', type, !! ( how === true || how?.capture ) ].join( ' ' ); const one = { key, does }; if ( ! ( how && how.once ) ) { held.set( one, key ); how?.signal?.addEventListener( 'abort', () => held.delete( one ) ); } return add( type, does, how ); };
on.removeEventListener = ( type, does, how ) => { for ( const one of held.keys() ) if ( one.does === does && one.key.startsWith( ( on === window ? 'w ' : 'd ' ) + type ) ) { held.delete( one ); break; } return drop( type, does, how ); }; }
window.booted = Math.random();`;

const document_ = ( { pages, config }, lang, name, signedIn = true ) => {
	const own = OWN[ name ];
	const sheet = ( file ) => `<link rel="stylesheet" id="mizzey-${ file }-css" href="/assets/css/${ file }.css">`;
	return `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${ name }</title><script>${ COUNT }</script><style>${ FACES }</style>
${ [ 'tokens', 'base', 'components', 'page', 'policies', 'account', 'account-hub', ...( own.css || [] ) ].map( sheet ).join( '' ) }
<script type="importmap">${ JSON.stringify( { imports: IMPORTS } ) }</script></head><body class="${ signedIn ? 'logged-in ' : '' }woocommerce-account woocommerce-page">
<div class="wp-site-blocks"><header><a href="/">Mizzey</a> <a id="menu-profile" href="${ pages[ 'edit-account' ].path }">Profile</a></header>
<main class="mizzey-text-page"><div class="mizzey-page mizzey-page--text"><div class="woocommerce">${ signedIn ? pages[ name ].body : '<div class="mizzey-auth" id="sign-in-card"><h1>Sign in</h1></div>' }</div></div></main><footer>Footer</footer></div>
<script type="application/json" id="wp-script-module-data-${ LAYER }">${ JSON.stringify( config ) }</script>
${ ( own.js || [] ).map( ( file ) => `<script src="/assets/js/${ file }.js" defer></script>` ).join( '' ) }
<script src="/assets/js/account-hub.js" defer></script>
<script type="module" src="/assets/js/navigation/index.js"></script><script type="module" src="/assets/js/navigation/router.js"></script><script type="module" src="/start.js"></script>
${ ( own.modules || [] ).map( ( id ) => `<script type="module" id="mizzey-theme/${ id }-js-module" src="${ IMPORTS[ 'mizzey-theme/' + id ] }"></script>` ).join( '' ) }</body></html>`;
};
// The store's own letters, so that a title takes the lines it takes on the site.
const FACES = JSON.parse( fs.readFileSync( path.join( THEME, 'theme.json' ), 'utf8' ) ).settings.typography.fontFamilies.flatMap( ( family ) => family.fontFace || [] ).map( ( face ) => `@font-face{font-family:"${ face.fontFamily }";font-weight:${ face.fontWeight };src:url("${ [].concat( face.src )[ 0 ].replace( 'file:.', '' ) }")${ face.unicodeRange ? ';unicode-range:' + face.unicodeRange : '' }}` ).join( '' );
const PILLS = '.mizzey-account-nav__links';
const CONTENT = { 'edit-address': '.mizzey-addresses__list', 'edit-account': '[data-mizzey-profile]', dashboard: '.mizzey-hub__grid' };

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const sites = { en: rendered( 'en' ), ar: rendered( 'ar' ) };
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
		let slow = 0, ended = false;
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
			return route.fulfill( { contentType: 'text/html; charset=utf-8', headers: { 'cache-control': 'no-store, private' }, body: document_( site, lang, name, ! ended ) } ).catch( () => {} );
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
			assert.equal( await tab.locator( `${ PILLS } [aria-current="page"]` ).getAttribute( 'href' ), hrefOf( 'edit-address' ), `${ label }: the Addresses pill is the current one` );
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
		if ( ! touch ) {
			// The Overview too, from another section: it holds the name, the last order and the address.
			await go( 'edit-account' );
			const before = served.length;
			await tab.hover( pill( 'dashboard' ) );
			await tab.waitForTimeout( 500 );
			assert.equal( served.length, before, `${ label }: nor does a hover on the Overview` );
			await go( 'dashboard' );
		} else {
			assert.equal( served.length, quiet, `${ label }: nothing is asked for ahead` );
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
		slow = 1500;
		const boxes = () => tab.evaluate( () => Object.fromEntries( Object.entries( { title: '.mizzey-account__title', pills: '.mizzey-account-nav__links', member: '.mizzey-account-nav > :first-child' } ).map( ( [ key, query ] ) => {
			const box = document.querySelector( query ).getBoundingClientRect();
			return [ key, [ box.top + scrollY, box.height ].map( Math.round ) ];
		} ) ) );
		const top = ( query ) => tab.evaluate( ( q ) => { const box = document.querySelector( q ).getBoundingClientRect(); return { top: Math.round( box.top + scrollY ), left: Math.round( box.left ), width: Math.round( box.width ), height: Math.round( box.height ) }; }, query );
		const still = await boxes();
		await press( pill( 'edit-account' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton--panel', { timeout: 1400 } );
		await tab.waitForTimeout( 300 );
		assert.deepEqual( await boxes(), still, `${ label }: the head, the card and the pills stay where they are` );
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

		const two = ( await boxes() ).title[ 1 ];
		await press( pill( 'edit-address' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton--panel', { timeout: 1400 } );
		const card = await top( '.mizzey-nav-skeleton__address-card' );
		await settle( 'edit-address' );
		const landed = await top( '.mizzey-addresses__card' );
		// The Arabic title of Profile has two lines on a phone: its second line goes with it on the landing (a known limit).
		if ( touch && 'ar' === lang ) card.top -= two - ( await boxes() ).title[ 1 ];
		console.log( `# ${ label } address card, skeleton ${ JSON.stringify( card ) } real ${ JSON.stringify( landed ) }` );
		for ( const side of [ 'top', 'left', 'width' ] ) assert.ok( Math.abs( card[ side ] - landed[ side ] ) <= 1, `${ label }: the first address card lands where its skeleton was (${ side } ${ card[ side ] } and ${ landed[ side ] })` );
		assert.deepEqual( ( await boxes() ).pills, still.pills, `${ label }: the pills did not move` );

		// To the Overview the whole page shows its own shape.
		await press( pill( 'dashboard' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton .mizzey-nav-skeleton__hub', { timeout: 1400 } );
		const bones = { member: await top( '.mizzey-nav-skeleton__hub-head .mizzey-nav-skeleton__member' ), pills: await top( '.mizzey-nav-skeleton__pills' ), grid: await top( '.mizzey-nav-skeleton__hub' ) };
		await settle( 'dashboard' );
		const now = { member: await top( '.mizzey-hub__head > :first-child' ), pills: await top( PILLS ), grid: await top( '.mizzey-hub__grid' ) };
		console.log( `# ${ label } overview, skeleton ${ JSON.stringify( bones ) } real ${ JSON.stringify( now ) }` );
		for ( const key of Object.keys( now ) ) assert.ok( Math.abs( bones[ key ].top - now[ key ].top ) <= 2, `${ label }: the Overview's ${ key } lands where its skeleton was (${ bones[ key ].top } and ${ now[ key ].top })` );

		// Back to a section from there: its head, its links and its first card.
		await press( pill( 'edit-address' ) );
		await tab.waitForSelector( '.mizzey-nav-skeleton .mizzey-nav-skeleton__address-card', { timeout: 1400 } );
		const frame = { member: await top( '.mizzey-nav-skeleton__member' ), pills: await top( '.mizzey-nav-skeleton__pills' ), card: await top( '.mizzey-nav-skeleton__address-card' ) };
		await settle( 'edit-address' );
		const section = { member: await top( '.mizzey-account-nav > :first-child' ), pills: await top( '.mizzey-account-nav__links' ), card: await top( '.mizzey-addresses__card' ) };
		console.log( `# ${ label } section from overview, skeleton ${ JSON.stringify( frame ) } real ${ JSON.stringify( section ) }` );
		for ( const key of Object.keys( section ) ) assert.ok( Math.abs( frame[ key ].top - section[ key ].top ) <= 2, `${ label }: a section's ${ key } lands where its skeleton was (${ frame[ key ].top } and ${ section[ key ].top })` );
		await press( pill( 'dashboard' ) );
		await settle( 'dashboard' );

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
		await tab.waitForSelector( '#sign-in-card', { timeout: 8000 } );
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
			await tab.waitForSelector( '#sign-in-card', { timeout: 8000 } );
			assert.equal( await tab.locator( '[data-mizzey-profile]' ).count(), 0, `${ label }: ${ name } does not keep a private page on screen after the sign-in ended` );
		}
		console.log( `ok - ${ label }: skeletons, one pill, two presses and an ended session` );
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
