/**
 * Several items removed from the cart one after another, on a slow connection (CART-01, CART-12):
 * the mini cart and the cart page, database free, in WebKit and Chromium with touch at 390 wide, English and Arabic,
 * and with reduced motion. Every answer of the server takes 1.5 seconds. The scripts, styles and words are the
 * store's own; the mini cart runs on WordPress's own Interactivity runtime.
 *
 * - Each tap acts at once, whatever is still with the server: the line goes, the totals wait, no line comes back.
 * - A refusal puts back its own line only, and says so there.
 * - Each removal on the cart page keeps its own notice, and its Undo brings back its own line.
 * - A finger still down while the lines move, or while an answer is drawn, removes the line it was put on; a finger that
 *   only stops the page while it scrolls removes nothing.
 * - Checkout and View cart wait for what is still with the server, and a page left another way sends the rest at once.
 * - One write at a time, whatever is read or added in between.
 *
 * Run: node mizzey-site/tests/browser/cart-quick-removals-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const http = require( 'node:http' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SLOW = 1500;
const SRC = path.join( __dirname, '..', '..', 'src', 'Cart' );
const read = ( ...file ) => fs.readFileSync( path.join( THEME, 'assets', ...file ), 'utf8' );
const css = ( ...names ) => names.map( ( name ) => read( 'css', name + '.css' ) ).join( '\n' );
const php = ( code, ...args ) => JSON.parse( execFileSync( 'php', [ '-r', code, '--', ...args ], { encoding: 'utf8' } ) );
const sleep = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
const RUNTIME = ( () => {
	const file = [ 'wp-includes', 'js', 'dist', 'script-modules', 'interactivity', 'index.min.js' ];
	const roots = process.env.MIZZEY_WP_PATH ? [ process.env.MIZZEY_WP_PATH ] : [];
	for ( let dir = path.resolve( THEME, '..' ); dir !== path.dirname( dir ); dir = path.dirname( dir ) ) roots.push( path.join( dir, 'app', 'wp' ) );
	return roots.map( ( root ) => path.join( root, ...file ) ).find( ( one ) => fs.existsSync( one ) );
} )();

const NAMES = { a: 'Lamp', b: 'Kettle', c: 'Mirror', d: 'Basket', e: 'Clock' };
const ALL = Object.keys( NAMES );

/* ---- The mini cart, as inc/mini-cart.php prints it ------------------------------------------------------------- */

const MINI = `namespace MizzeySite\\Theme\\AccountHub { function saved_items(): int { return 0; } }
namespace MizzeySite\\Theme\\Header { function classes(string ...$n): string { return implode(' ', $n); } }
namespace MizzeySite\\Theme\\CartPage { function saved_logo(): string { return ''; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[1]; $theme = $argv[2]; require $theme . '/tests/wp-shim.php';
function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function _x($t, $c, $d = 'default') { return __($t, $d); }
function _nx($s, $p, $n, $c, $d = 'default') { return _n($s, $p, $n, $d); } function esc_url_raw($u) { return $u; }
function rest_url($p = '') { return 'http://store.test/api/' . $p; } function wp_create_nonce($a) { return 'rest-nonce'; }
function is_user_logged_in() { return false; } function wc_get_cart_url() { return 'http://store.test/cart/'; }
function wc_get_checkout_url() { return 'http://store.test/checkout/'; } function wc_get_page_permalink($p) { return 'http://store.test/shop/'; }
function home_url($p = '') { return 'http://store.test' . $p; } function get_theme_file_uri($p) { return '/' . $p; }
function get_theme_file_path($p) { return '/none/' . $p; } function add_action(...$a) {} function add_filter(...$a) {} function wp_enqueue_style(...$a) {}
function wp_interactivity_state($s, $st) { $GLOBALS['mini_state'] = $st; } function get_option($o) { return 'excl'; } function is_admin() { return false; }
function WC() { return null; } require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/mini-cart.php';
echo json_encode(['html' => \\MizzeySite\\Theme\\MiniCart\\render(), 'state' => $GLOBALS['mini_state']]); }`;
const miniPage = ( lang, dir, { html, state } ) => `<!doctype html><html lang="${ lang }" dir="${ dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ css( 'tokens', 'base', 'components', 'mini-cart' ) }</style><script>${ read( 'js', 'early-taps.js' ) }</script>
<script type="importmap">{"imports":{"@wordpress/interactivity":"/runtime.js","mizzey-theme/stepper":"/stepper.js","mizzey-theme/mini-cart-leave":"/mini-cart-leave.js"}}</script>
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/mini-cart': state } } ) }</script></head><body style="margin:0">${ html }
<script type="module">import '/runtime.js'; import { openMiniCart } from '/mini-cart.js'; window.told = []; document.addEventListener( 'mizzey-cart-changed', ( e ) => window.told.push( e.detail.count ) );
window.openMini = openMiniCart; document.documentElement.setAttribute( 'data-mizzey-ready', '' ); document.dispatchEvent( new Event( 'mizzey:ready' ) ); window.ready = openMiniCart();</script></body></html>`;
const PRICES = { currency_minor_unit: 2, currency_thousand_separator: ',', currency_decimal_separator: '.', currency_prefix: 'EGP ', currency_suffix: '' };
const miniCart = ( keys, qty = {}, saved = 0 ) => ( {
	items: keys.map( ( key ) => ( { key, name: NAMES[ key ], permalink: '#' + key, images: [], variation: [], prices: { price: '10000', ...PRICES }, quantity: qty[ key ] || 1, quantity_limits: { minimum: 1, maximum: 9, multiple_of: 1, editable: true } } ) ),
	items_count: keys.length, totals: { total_items: String( keys.length * 10000 ), ...PRICES }, extensions: saved ? { 'mizzey-saved': { count: saved } } : {},
} );

/* ---- The cart page: its notices as inc/cart-page.php prints them, its lines in their shape ---------------------- */

const CART = `namespace {
$GLOBALS['mizzey_preview_locale'] = $argv[1]; [, , $theme, $src] = $argv; function is_rtl() { return 'ar' === $GLOBALS['mizzey_preview_locale']; }
require $theme . '/tests/wp-shim.php'; function esc_html__($t, $d = 'default') { return esc_html(__($t, $d)); } function add_action(...$a) {} function add_filter(...$a) {}
function wc_get_account_endpoint_url($e) { return '/wishlist/'; } function wp_json_encode($v) { return json_encode($v); }
if (! function_exists('wp_strip_all_tags')) { function wp_strip_all_tags($v) { return strip_tags($v); } }
foreach (['icons', 'components', 'cart-page'] as $file) { require_once $theme . '/inc/' . $file . '.php'; } require $src . '/CartAttention.php'; require $src . '/SavedForLater.php'; }
namespace MizzeySite\\Theme\\CartPage { echo json_encode(messages(['site' => '/api/', 'store' => '/api/', 'failed' => 'Failed', 'removed' => str_replace('%s', isolated('%s'), __('%s removed.', 'mizzey-site')), 'cleared' => 'Cleared', 'changed' => 'Changed', 'restNonce' => 'n', 'cartNonce' => 'n'])); }`;
const line = ( key ) => `<li class="mizzey-cart__line" data-key="${ key }"><span class="mizzey-cart__tile" aria-hidden="true"></span><div class="mizzey-cart__main"><a class="mizzey-cart__name" id="mizzey-cart-${ key }" href="#">${ NAMES[ key ] }</a>
<div class="mizzey-cart__row"><span class="mizzey-stepper mizzey-cart__stepper" role="group"><button type="submit" class="mizzey-stepper__button mizzey-cart__less" aria-label="less">-</button><span class="mizzey-stepper__value"><span class="mizzey-cart__qty">2</span></span><button type="submit" class="mizzey-stepper__button mizzey-cart__more" aria-label="more">+</button></span></div>
<div class="mizzey-cart__links"><a class="mizzey-cart__link" href="#remove">Remove</a></div></div></li>`;
const cart = ( keys ) => keys.length ? `<div class="mizzey-cart__head"><h1 class="mizzey-cart__title" tabindex="-1">Your cart</h1></div><div class="mizzey-cart__grid"><section class="mizzey-cart__lines"><form class="mizzey-cart__form" id="mizzey-cart-form"><ul class="mizzey-cart__list" role="list">${ keys.map( line ).join( '' ) }</ul></form><div class="mizzey-cart__toasts-spot"></div></section>
<aside class="mizzey-cart__summary"><h2 class="mizzey-cart__summary-title">Order summary</h2><p class="total">${ keys.length * 100 }</p></aside></div>` : '<h1 class="mizzey-cart__empty-title" tabindex="-1">Your cart is empty</h1><div class="mizzey-cart__toasts-spot"></div>';
const MODULES = [ 'stepper', 'toast', 'saved-moves', 'saved-refusal', 'saved-flight', 'saved-room' ];
const cartPage = ( lang, dir, messages ) => `<!doctype html><html lang="${ lang }" dir="${ dir }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ css( 'tokens', 'base', 'components', 'cart-page', 'cart-only' ) } body { margin: 0; }</style><script>${ read( 'js', 'early-taps.js' ) }</script>
<script type="importmap">${ JSON.stringify( { imports: Object.fromEntries( MODULES.map( ( m ) => [ 'mizzey-theme/' + m, `/${ m }.js` ] ) ) } ) }</script></head>
<body class="mizzey-cart-page"><div class="mizzey-cart">${ cart( ALL ) }</div>${ messages }<script type="module">import '/cart-page.js'; import '/haptics.js'; document.documentElement.setAttribute( 'data-mizzey-ready', '' ); window.ready = true;</script></body></html>`;

/* ---- The two carts, one way to look at them -------------------------------------------------------------------- */

const VIEWS = {
	mini: { lines: '.mizzey-minicart__line:not( .mizzey-minicart__line--loading )', key: ( el ) => el.querySelector( '.mizzey-minicart__name' ).getAttribute( 'href' ).slice( 1 ), remove: '.mizzey-minicart__remove', total: '.mizzey-minicart__subtotal' },
	cart: { lines: '.mizzey-cart__line', key: ( el ) => el.dataset.key, remove: '.mizzey-cart__link', total: '.total' },
};

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded || ! RUNTIME ) {
		console.log( 'SKIP: Playwright or the Interactivity runtime was not found.' );
		return;
	}
	let failed = 0;
	const only = process.env.ONLY && new RegExp( process.env.ONLY );
	const check = async ( name, body ) => {
		if ( only && ! only.test( name ) ) return;
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failed++;
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	const drawn = Object.fromEntries( [ 'en', 'ar' ].map( ( lang ) => [ lang, { mini: php( MINI, lang, THEME ), cart: php( CART, lang, THEME, SRC ) } ] ) );

	for ( const engine of [ 'webkit', 'chromium' ] ) {
		const browser = await loaded.pw[ engine ].launch( 'chromium' === engine ? loaded.launch : {} );
		for ( const [ lang, reducedMotion ] of [ [ 'en', 'no-preference' ], [ 'ar', 'no-preference' ], [ 'en', 'reduce' ] ] ) {
			const where = `[${ engine } 390 ${ lang }${ 'reduce' === reducedMotion ? ', reduced motion' : '' }]`;
			const dir = 'ar' === lang ? 'rtl' : 'ltr';

			/** One of the two carts with five lines, a server that takes 1.5 s, and a diary of the lines shown, frame by frame. */
			const open = async ( kind, { refused = '', saved = 0, reads = SLOW, wiped = '', missing = '', late = 0, wire = false } = {} ) => {
				const context = await browser.newContext( { viewport: { width: 390, height: 1200 }, hasTouch: true, isMobile: true, reducedMotion } );
				const view = VIEWS[ kind ];
				const errors = [];
				const asked = [];
				const visits = [];
				const qty = {};
				let keys = ALL.slice();
				let slow = 0;
				let writes = 0, most = 0, lost = false;
				const write = ( act, { key, quantity } ) => {
					if ( 'remove-item' === act ) keys = keys.filter( ( one ) => one !== key ), delete qty[ key ];
					if ( 'update-item' === act ) qty[ key ] = quantity;
					if ( 'add-item' === act ) keys.includes( key ) ? qty[ key ] = ( qty[ key ] || 1 ) + 1 : keys = [ ...keys, key ];
				};
				const answer = async ( route ) => {
					const url = new URL( route.request().url() );
					if ( ! url.pathname.startsWith( '/api/' ) ) {
						if ( '/runtime.js' === url.pathname ) return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( RUNTIME, 'utf8' ) } );
						if ( missing && url.pathname.includes( missing ) ) return route.fulfill( { status: 404, body: '' } );
						if ( url.pathname.endsWith( '.js' ) ) return route.fulfill( { contentType: 'text/javascript', body: read( 'js', url.pathname.slice( 1 ) ) } );
						if ( /\.\w+$/.test( url.pathname ) ) return route.fulfill( { status: 204, body: '' } );
						visits.push( url.pathname + ' ' + keys.join( '' ) );
						return route.fulfill( { contentType: 'text/html; charset=utf-8', body: 'mini' === kind ? miniPage( lang, dir, drawn[ lang ].mini ).replaceAll( ORIGIN, origin ) : cartPage( lang, dir, drawn[ lang ].cart ) } );
					}
					const body = JSON.parse( route.request().postData() || '{}' );
					// A read is the cart as it was when the server took it; a write lands with its answer.
					const before = keys;
					const act = url.pathname.split( '/' ).pop();
					const post = 'POST' === route.request().method();
					body.key && 'add-item' !== act && asked.push( body.key );
					if ( 'batch' === act ) {
						asked.push( ...body.requests.map( ( one ) => ( one.headers?.Nonce && one.path.startsWith( '/wc/store/v1/cart/' ) ? '+' + one.body.key : '?' ) ) );
						body.requests.forEach( ( one ) => write( one.path.split( '/' ).pop(), one.body ) );
						return route.fulfill( { json: {} } );
					}
					if ( lost ) return route.abort();
					// The add of a product card is another script's: it is not one of the cart's own writes.
					const own = post && 'add-item' !== act;
					own && ( most = Math.max( most, ++writes ) );
					await sleep( 'add-item' === act ? 100 : post ? slow : Math.min( slow, reads ) );
					own && writes--;
					if ( 'remove-item' === act && body.key === refused ) return route.fulfill( { status: 400, headers: { Nonce: 'n1' }, json: { code: 'no', message: 'Not removed.' } } );
					write( act, body );
					if ( wiped && body.key === wiped ) keys = [];
					if ( 'undo' === act ) keys = ALL.filter( ( key ) => keys.includes( key ) || body.keys.includes( key ) );
					const now = post ? keys : before;
					// The server is done; its answer is still on its way.
					if ( own ) await sleep( late );
					return route.fulfill( { headers: { Nonce: 'n1' }, json: { ...miniCart( now, qty, saved ), ...( 'cart' === kind && { keys: [ body.key ], mizzey_page: { html: cart( now ), count: now.length, saved: 0, nonce: 'n', items: [] } } ) } } );
				};
				// `wire`: a server of its own on this machine. What Chromium sends as a page goes does not pass through route().
				let origin = ORIGIN;
				const server = wire && http.createServer( async ( request, response ) => {
					let sent = '';
					for await ( const chunk of request ) sent += chunk;
					await answer( {
						request: () => ( { url: () => origin + request.url, method: () => request.method, postData: () => sent } ),
						abort: () => request.destroy(),
						fulfill: ( { status = 200, headers = {}, contentType = 'application/json', body, json } ) => response.writeHead( status, { 'Content-Type': contentType, ...headers } ).end( body ?? JSON.stringify( json ) ),
					} );
				} );
				if ( server ) {
					await new Promise( ( done ) => server.unref().listen( 0, '127.0.0.1', done ) );
					origin = 'http://127.0.0.1:' + server.address().port;
				} else await context.route( '**/*', answer );
				const tab = await context.newPage();
				tab.setDefaultTimeout( 5000 );
				tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
				await tab.goto( origin + '/' );
				await tab.waitForFunction( () => window.ready );
				await tab.waitForFunction( ( [ lines ] ) => 5 === [ ...document.querySelectorAll( lines ) ].filter( ( el ) => el.offsetParent ).length, [ view.lines ] );
				await tab.evaluate( ( [ lines, key, remove ] ) => {
					const keyOf = new Function( 'return ' + key )();
					window.shown = () => [ ...document.querySelectorAll( lines ) ].filter( ( el ) => el.offsetParent ).map( keyOf ).join( '' );
					window.diary = [];
					// Each time the totals begin or stop waiting.
					window.locks = [];
					addEventListener( 'pointerdown', ( { target } ) => ( window.pressed = !! target.closest( remove ) ), true );
					const look = () => {
						const now = window.shown();
						now !== window.diary.at( -1 ) && window.diary.push( now );
						const lock = !! document.querySelector( '.mizzey-cart[aria-busy], #mizzey-mini-cart .mizzey-minicart__body[aria-busy="true"]' );
						lock !== ( window.locks.at( -1 ) ?? false ) && window.locks.push( lock );
						requestAnimationFrame( look );
					};
					look();
				}, [ view.lines, view.key.toString(), view.remove ] );
				// A finger on the lines, so the page has its motion (saved-moves.js) as on a phone.
				if ( 'cart' === kind ) await tab.touchscreen.tap( 200, 5 );
				await sleep( 700 );
				slow = SLOW;
				const spot = ( key ) => tab.evaluate( ( [ lines, keyOf, remove, want ] ) => {
					const el = [ ...document.querySelectorAll( lines ) ].find( ( one ) => new Function( 'return ' + keyOf )()( one ) === want )?.querySelector( remove );
					const r = el.getBoundingClientRect();
					return { x: r.x + r.width / 2, y: r.y + r.height / 2 };
				}, [ view.lines, view.key.toString(), view.remove, key ] );
				/** The lines slide between the look and the tap here: a finger that came down beside Remove, on no control, comes again. */
				const tap = async ( key ) => {
					for ( let i = 0, hit; i < 5 && ! hit; i++ ) {
						const { x, y } = await spot( key );
						await tab.touchscreen.tap( x, y );
						hit = await tab.evaluate( () => window.pressed );
					}
				};
				return {
					tab, asked, errors, spot, tap, visits,
					lose: () => ( lost = true ),
					server: () => keys.map( ( key ) => key + ( qty[ key ] > 1 ? qty[ key ] : '' ) ).join( '' ),
					most: () => most,
					locks: () => tab.evaluate( () => window.locks.join() ),
					seen: ( selector ) => tab.locator( selector ).first().isVisible(),
					more: async ( key ) => {
						const r = await tab.locator( `.mizzey-minicart__line:has( a[href="#${ key }"] ) .mizzey-minicart__more` ).boundingBox();
						await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
						await sleep( 80 );
					},
					taps: async ( list ) => {
						for ( const key of list ) {
							await tap( key );
							await sleep( 80 );
						}
					},
					shown: () => tab.evaluate( () => window.shown() ),
					diary: () => tab.evaluate( () => window.diary ),
					total: () => tab.locator( view.total ).first().innerText(),
					/** Nothing is with the server any more. */
					settled: async ( writes ) => {
						for ( let i = 0; i < 150 && ( asked.length < writes || await tab.evaluate( () => !! document.querySelector( '.mizzey-cart[aria-busy], #mizzey-mini-cart [aria-busy="true"]' ) ) ); i++ ) await sleep( 100 );
						await sleep( 500 );
					},
					rings: () => tab.evaluate( () => [ ...document.querySelectorAll( ':focus' ) ].filter( ( el ) => 'none' !== getComputedStyle( el ).outlineStyle && parseFloat( getComputedStyle( el ).outlineWidth ) ).map( ( el ) => el.className ) ),
					close: () => context.close().then( () => server && ( server.close(), server.closeAllConnections() ) ),
				};
			};

			for ( const kind of [ 'mini', 'cart' ] ) {
				const place = 'mini' === kind ? 'the mini cart' : 'the cart page';
				await check( `${ where } A3 ${ place }: three quick taps take three lines away at once, none comes back`, async () => {
					const it = await open( kind );
					const total = await it.total();
					for ( const [ key, left ] of [ [ 'a', 'bcde' ], [ 'c', 'bde' ], [ 'd', 'be' ] ] ) {
						await it.tap( key );
						await sleep( 80 );
						assert.equal( await it.shown(), left, 'at once, after ' + key );
					}
					assert.equal( await it.total(), total, 'the totals wait for the server' );
					assert.deepEqual( await it.rings(), [], 'no ring after a tap' );
					await it.settled( 3 );
					assert.deepEqual( { diary: await it.diary(), asked: it.asked.join( '' ), errors: it.errors }, { diary: [ 'abcde', 'bcde', 'bde', 'be' ], asked: 'acd', errors: [] } );
					assert.notEqual( await it.total(), total, 'the totals are the server\'s' );
					assert.deepEqual( await it.rings(), [], 'no ring at the end' );
					if ( 'mini' === kind ) assert.equal( await it.tab.evaluate( () => window.told.join() ), '5,4,3,2', 'the header is told each count' );
					await it.close();
				} );
				await check( `${ where } A3 ${ place }: a refusal of one puts only that line back, and says so`, async () => {
					const it = await open( kind, { refused: 'c' } );
					for ( const key of [ 'a', 'c', 'd' ] ) {
						await it.tap( key );
						await sleep( 80 );
					}
					assert.equal( await it.shown(), 'be' );
					await it.settled( 3 );
					assert.deepEqual( { diary: await it.diary(), asked: it.asked.join( '' ), errors: it.errors }, { diary: [ 'abcde', 'bcde', 'bde', 'be', 'bce' ], asked: 'acd', errors: [] } );
					assert.match( await it.tab.locator( 'mini' === kind ? '.mizzey-minicart__error' : '[data-key="c"] .mizzey-cart__error' ).innerText(), 'mini' === kind ? /Not removed\./ : /Failed/ );
					await it.close();
				} );
			}
			await check( `${ where } A3 the mini cart: emptied by quick taps, it says so; read again meanwhile, no line comes back`, async () => {
				const it = await open( 'mini' );
				await it.tap( 'a' );
				await it.tab.evaluate( () => window.openMini() );
				await it.settled( 1 );
				await sleep( SLOW + 300 );
				assert.ok( ! ( await it.diary() ).slice( 1 ).some( ( seen ) => seen.includes( 'a' ) ), 'the line stays away: ' + await it.diary() );
				for ( const key of [ 'b', 'c', 'd', 'e' ] ) {
					await it.tap( key );
					await sleep( 80 );
				}
				assert.equal( await it.shown(), '' );
				await it.settled( 5 );
				assert.deepEqual( { left: await it.shown(), asked: it.asked.join( '' ), errors: it.errors }, { left: '', asked: 'abcde', errors: [] } );
				assert.equal( await it.tab.locator( '.mizzey-minicart__empty' ).isVisible(), true );
				await it.close();
			} );
			await check( `${ where } A3 the cart page: each removal has its own notice, and its Undo brings back its own line`, async () => {
				const it = await open( 'cart' );
				for ( const key of [ 'a', 'c', 'd' ] ) {
					await it.tap( key );
					await sleep( 80 );
				}
				await it.settled( 3 );
				const said = await it.tab.locator( '.mizzey-cart-toasts .mizzey-notice__text' ).allInnerTexts();
				assert.deepEqual( [ NAMES.a, NAMES.c, NAMES.d ].map( ( name, i ) => said[ i ]?.includes( name ) ), [ true, true, true ], said.join( ' | ' ) );
				await it.tab.locator( '.mizzey-cart-toasts .mizzey-notice', { hasText: NAMES.c } ).locator( '.mizzey-notice__action' ).tap();
				await it.settled( 3 );
				await sleep( SLOW );
				assert.deepEqual( { left: await it.shown(), errors: it.errors }, { left: 'bce', errors: [] } );
				await it.close();
			} );

			/* ---- What waits, and what is sent, when the shopper goes on ------------------------------------------- */

			const PAY = '.mizzey-minicart__checkout';
			const VIEW = '.mizzey-minicart__view';
			const gone = async ( it ) => {
				for ( let i = 0; i < 90 && it.visits.length < 2; i++ ) await sleep( 100 );
				return it.visits.slice( 1 );
			};
			for ( const [ name, selector, key, to, options ] of [
				[ 'Checkout', PAY, false, '/checkout/ be', {} ],
				[ 'View cart', VIEW, false, '/cart/ be', {} ],
				[ 'Checkout from the keyboard', PAY, true, '/checkout/ be', {} ],
				[ 'the saved list', '.mizzey-minicart__saved', false, '/cart/ be', { saved: 2 } ],
				[ 'Checkout without the late file', PAY, false, '/checkout/ be', { missing: 'mini-cart-leave' } ],
			] ) {
				await check( `${ where } A3 the mini cart: ${ name } waits for the removals, then goes on`, async () => {
					const it = await open( 'mini', options );
					const way = it.tab.locator( selector );
					const label = await way.innerText();
					await it.taps( 'acd' );
					if ( key ) {
						await way.focus();
						await it.tab.keyboard.press( 'Enter' );
					} else await way.tap();
					await sleep( 150 );
					assert.deepEqual( it.visits, [ '/ abcde' ], 'held' );
					if ( ! options.missing && ! options.saved ) {
						assert.deepEqual( await way.evaluate( ( el ) => [ el.ariaBusy, el.ariaDisabled, el.innerText.trim(), !! el.querySelector( '.mizzey-loader' )?.offsetWidth ] ), [ 'true', 'true', '', true ], 'it wears the waiting look, not ' + label );
						assert.equal( await it.seen( '.mizzey-minicart__actions [aria-busy="true"]' ), true );
						assert.equal( await it.tab.locator( '.mizzey-minicart__actions [aria-busy="true"]' ).count(), 1, 'the pressed one only' );
					}
					if ( ! key ) assert.deepEqual( await it.rings(), [], 'no ring after a tap' );
					assert.deepEqual( { visits: await gone( it ), asked: it.asked.join( '' ), most: it.most(), errors: it.errors }, { visits: [ to ], asked: 'acd', most: 1, errors: [] } );
					await it.close();
				} );
			}
			await check( `${ where } A3 the mini cart: Checkout held, and a removal refused: the shopper stays and sees why`, async () => {
				const it = await open( 'mini', { refused: 'c' } );
				const was = await it.tab.locator( PAY ).evaluate( ( el ) => el.outerHTML );
				await it.taps( 'acd' );
				await it.tab.locator( PAY ).tap();
				await it.settled( 3 );
				await sleep( 500 );
				assert.deepEqual( { visits: it.visits.length, shown: await it.shown(), server: it.server() }, { visits: 1, shown: 'bce', server: 'bce' } );
				assert.match( await it.tab.locator( '.mizzey-minicart__error' ).innerText(), /Not removed\./ );
				assert.equal( await it.tab.locator( PAY ).evaluate( ( el ) => el.outerHTML ), was, 'Checkout is itself again' );
				await it.tab.locator( PAY ).tap();
				assert.deepEqual( await gone( it ), [ '/checkout/ bce' ], 'and a new press goes on' );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: the drawer closed, the queue goes on, and a held Checkout is let go`, async () => {
				const it = await open( 'mini' );
				await it.taps( 'acd' );
				await it.tab.locator( PAY ).tap();
				await it.tab.keyboard.press( 'Escape' );
				await it.settled( 3 );
				await sleep( 500 );
				assert.deepEqual( { asked: it.asked.join( '' ), server: it.server(), visits: it.visits.length, held: await it.tab.locator( PAY ).getAttribute( 'aria-busy' ), errors: it.errors }, { asked: 'acd', server: 'be', visits: 1, held: null, errors: [] } );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: a page left another way sends all that is left in one request`, async () => {
				const it = await open( 'mini', { wire: true } );
				await it.taps( 'acd' );
				await it.tab.evaluate( () => void ( location.href = '/elsewhere/' ) );
				await gone( it );
				await sleep( 400 );
				assert.deepEqual( { asked: it.asked.join( '' ), server: it.server() }, { asked: 'a+a+c+d', server: 'be' } );
				await it.close();
			} );

			/* ---- One write at a time, and the lines the shopper means ------------------------------------------------ */

			await check( `${ where } A3 the mini cart: more of a line, then Remove before the answer: it goes once, and the totals wait to the end`, async () => {
				const it = await open( 'mini' );
				await it.more( 'a' );
				await it.taps( 'a' );
				await it.settled( 2 );
				assert.deepEqual( { diary: await it.diary(), locks: await it.locks(), asked: it.asked.join( '' ), server: it.server(), most: it.most(), errors: it.errors }, { diary: [ 'abcde', 'bcde' ], locks: 'true,false', asked: 'aa', server: 'bcde', most: 1, errors: [] } );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: read again while a number is with the server, two writes never run at once`, async () => {
				const it = await open( 'mini', { reads: 200 } );
				await it.more( 'b' );
				await it.tab.evaluate( () => window.openMini() );
				await sleep( 500 );
				if ( 'abcde' !== await it.shown() ) await it.settled( 1 );
				await it.taps( 'c' );
				await it.settled( 2 );
				assert.deepEqual( { most: it.most(), server: it.server(), shown: await it.shown(), number: await it.tab.locator( '.mizzey-minicart__line:has( a[href="#b"] ) .mizzey-minicart__qty' ).innerText() }, { most: 1, server: 'ab2de', shown: 'abde', number: '2' } );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: the network lost, it says so in the store's own words`, async () => {
				const it = await open( 'mini' );
				it.lose();
				await it.taps( 'c' );
				await it.settled( 1 );
				assert.deepEqual( { said: await it.tab.locator( '.mizzey-minicart__error' ).innerText(), shown: await it.shown() }, { said: drawn[ lang ].mini.state.words.error, shown: 'abcde' } );
				await it.close();
			} );
			for ( const saved of [ 0, 2 ] ) {
				await check( `${ where } A3 the mini cart: the last line removed${ saved ? ', with saved items' : '' }, the drawer is never blank`, async () => {
					const it = await open( 'mini', { saved } );
					await it.taps( 'abcde' );
					const look = async () => ( { empty: await it.seen( '.mizzey-minicart__empty' ), loading: await it.seen( '.mizzey-minicart__loading' ) } );
					assert.deepEqual( await look(), { empty: ! saved, loading: !! saved }, 'at once' );
					await it.settled( 5 );
					assert.deepEqual( { ...await look(), server: it.server(), errors: it.errors }, { empty: true, loading: false, server: '', errors: [] } );
					await it.close();
				} );
				await check( `${ where } A3 the mini cart: the last line refused${ saved ? ', with saved items' : '' }, it comes back with the reason`, async () => {
					const it = await open( 'mini', { saved, refused: 'e' } );
					await it.taps( 'abcde' );
					await it.settled( 5 );
					assert.deepEqual( { shown: await it.shown(), empty: await it.seen( '.mizzey-minicart__empty' ), loading: await it.seen( '.mizzey-minicart__loading' ), said: await it.seen( '.mizzey-minicart__error' ) }, { shown: 'e', empty: false, loading: false, said: true } );
					await it.close();
				} );
			}
			await check( `${ where } A3 the mini cart: a product added again while its removal waits stays, and shows`, async () => {
				const it = await open( 'mini' );
				await it.taps( 'ac' );
				await it.tab.evaluate( async () => {
					const cart = await ( await fetch( '/api/wc/store/v1/cart/add-item', { method: 'POST', body: JSON.stringify( { key: 'c' } ) } ) ).json();
					document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: cart.items_count, cart } } ) );
				} );
				await sleep( 60 );
				assert.equal( await it.shown(), 'bcde', 'it shows at once' );
				await it.settled( 2 );
				assert.deepEqual( { shown: await it.shown(), server: it.server(), most: it.most(), diary: await it.diary() }, { shown: 'bcde', server: 'bcde', most: 1, diary: [ 'abcde', 'bcde', 'bde', 'bcde' ] } );
				await it.close();
			} );
			// What was there before the removal goes, each add since stays, however often: a and - remove (- is c's own), + is a card's add of c, ^ its plus.
			for ( const [ name, presses, left, shown ] of [
				[ 'removed, then added twice', 'a-++', 'bc2de', 'bcde' ],
				[ 'removed, added, removed, added', 'a-+-+', 'bcde', 'bcde' ],
				[ 'removed, added, removed', 'a-+-', 'bde', 'bde' ],
				[ 'one more, removed, added', '^a-+', 'bcde', 'bcde' ],
			] ) {
				await check( `${ where } A3 the mini cart: a product ${ name } while the queue waits: the cart holds what was added last`, async () => {
					const it = await open( 'mini' );
					for ( const press of presses ) {
						if ( '^' === press ) await it.more( 'c' );
						else if ( '+' !== press ) await it.taps( '-' === press ? 'c' : press );
						else await it.tab.evaluate( async () => {
							const cart = await ( await fetch( '/api/wc/store/v1/cart/add-item', { method: 'POST', body: JSON.stringify( { key: 'c' } ) } ) ).json();
							document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: cart.items_count, cart } } ) );
						} );
						await sleep( 60 );
					}
					assert.equal( await it.shown(), shown, 'at once' );
					await it.settled( presses.replaceAll( '+', '' ).length );
					assert.deepEqual( { server: it.server(), shown: await it.shown(), most: it.most(), errors: it.errors }, { server: left, shown, most: 1, errors: [] } );
					await it.close();
				} );
			}
			await check( `${ where } A3 the mini cart: a product added again while its removal is with the server shows what the server has`, async () => {
				const it = await open( 'mini', { late: 400 } );
				await it.taps( 'c' );
				// The add lands after the removal, before the removal's answer is here.
				await it.tab.evaluate( async () => {
					await new Promise( ( done ) => setTimeout( done, 1550 ) );
					const cart = await ( await fetch( '/api/wc/store/v1/cart/add-item', { method: 'POST', body: JSON.stringify( { key: 'c' } ) } ) ).json();
					document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: cart.items_count, cart } } ) );
				} );
				await sleep( SLOW + 600 );
				assert.deepEqual( { shown: ( await it.shown() ).split( '' ).sort().join( '' ), server: it.server() }, { shown: 'abcde', server: 'abdec' } );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: Back to the page kept by the browser: the old queue does not go on beside the new read`, async () => {
				const it = await open( 'mini' );
				await it.taps( 'ac' );
				await it.tab.evaluate( () => window.dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
				await sleep( 3 * SLOW + 300 );
				assert.deepEqual( { asked: it.asked.join( '' ), told: await it.tab.evaluate( () => window.told.join() ), busy: await it.tab.locator( '#mizzey-mini-cart [aria-busy="true"]' ).count(), c: ( await it.shown() ).includes( 'c' ) }, { asked: 'a', told: '5,5', busy: 0, c: true } );
				await it.close();
			} );
			await check( `${ where } A3 the mini cart: a refusal, then an answer that empties the cart: it says it is empty`, async () => {
				const it = await open( 'mini', { refused: 'b', wiped: 'c' } );
				await it.taps( 'abc' );
				await it.settled( 3 );
				assert.deepEqual( { shown: await it.shown(), empty: await it.seen( '.mizzey-minicart__empty' ), said: await it.seen( '.mizzey-minicart__error' ) }, { shown: '', empty: true, said: false } );
				await it.close();
			} );
			await check( `${ where } A3 the cart page: the other language waits for the removals, then opens`, async () => {
				const it = await open( 'cart' );
				await it.tab.evaluate( () => document.body.insertAdjacentHTML( 'beforeend', '<a hreflang="ar" href="/ar/cart/" style="display:block;block-size:48px">Arabic</a>' ) );
				await it.taps( 'acd' );
				await it.tab.locator( '[hreflang]' ).tap();
				await sleep( 300 );
				const early = it.visits.length;
				assert.deepEqual( { early, went: await gone( it ), asked: it.asked.join( '' ), errors: it.errors }, { early: 1, went: [ '/ar/cart/ be' ], asked: 'acd', errors: [] } );
				await it.close();
			} );
			await check( `${ where } A3 the cart page: with nothing on its way the other language opens at once`, async () => {
				const it = await open( 'cart' );
				await it.tab.evaluate( () => document.body.insertAdjacentHTML( 'beforeend', '<a hreflang="ar" href="/ar/cart/" style="display:block;block-size:48px">Arabic</a>' ) );
				// The browser's own press, so the page's loading line shows as for any other link.
				await it.tab.evaluate( () => addEventListener( 'click', ( event ) => sessionStorage.setItem( 'taken', event.defaultPrevented ) ) );
				await it.tab.locator( '[hreflang]' ).tap();
				await sleep( 400 );
				assert.deepEqual( { went: it.visits.slice( 1 ), taken: await it.tab.evaluate( () => sessionStorage.getItem( 'taken' ) ), errors: it.errors }, { went: [ '/ar/cart/ abcde' ], taken: 'false', errors: [] } );
				await it.close();
			} );
			await check( `${ where } A3 the cart page: a finger that stops the page while it scrolls removes nothing; one put down after does`, async () => {
				const it = await open( 'cart' );
				await it.tab.addStyleTag( { content: 'body { min-block-size: 3000px; }' } );
				const touch = ( scrolls ) => it.tab.evaluate( async ( [ by ] ) => {
					const frame = () => new Promise( ( done ) => requestAnimationFrame( done ) );
					// Frame after frame, as a flicked page goes on; one scroll alone is the page's own doing.
					for ( let i = 0; i < by; i++ ) {
						scrollBy( 0, 8 );
						await frame();
						await frame();
					}
					const link = document.querySelector( '[data-key="c"] .mizzey-cart__link' );
					const r = link.getBoundingClientRect();
					const how = { bubbles: true, cancelable: true, composed: true, clientX: r.x + r.width / 2, clientY: r.y + r.height / 2, pointerId: 9, pointerType: 'touch', isPrimary: true };
					link.dispatchEvent( new PointerEvent( 'pointerdown', how ) );
					await frame();
					link.dispatchEvent( new PointerEvent( 'pointerup', how ) );
				}, [ scrolls ] );
				await touch( 5 );
				await sleep( 100 );
				assert.equal( await it.shown(), 'abcde', 'the page was moving' );
				await sleep( 400 );
				await touch( 1 );
				await sleep( 100 );
				assert.equal( await it.shown(), 'abde', 'it stood still' );
				await it.settled( 1 );
				assert.deepEqual( { asked: it.asked.join( '' ), errors: it.errors }, { asked: 'c', errors: [] } );
				await it.close();
			} );

			/** The line and the control that have the focus. */
			const focused = ( it ) => it.tab.evaluate( () => ( document.activeElement.closest( '[data-key]' )?.dataset.key || '-' ) + ' ' + [ ...document.activeElement.classList ].at( -1 ) );
			await check( `${ where } A3 the cart page: after a tapped Remove the next line's plus has the focus, with no ring; the next tap keeps its own`, async () => {
				const it = await open( 'cart' );
				await it.tab.evaluate( () => {
					window.log = [];
					const name = ( el ) => ( el.closest?.( '[data-key]' )?.dataset.key || '-' ) + ' ' + ( [ ...( el.classList || [] ) ].at( -1 ) || el.nodeName );
					for ( const type of [ 'pointerdown', 'pointerup', 'mousedown', 'click', 'focusin', 'focusout' ] ) addEventListener( type, ( e ) => window.log.push( type + ( e.isTrusted ? '' : ' (scripted)' ) + ': ' + name( e.target ) ), { capture: true, passive: true } );
				} );
				const log = () => it.tab.evaluate( () => window.log.splice( 0 ).join( ' | ' ) );
				const say = ( what ) => process.env.MZ_LOG && log().then( ( all ) => console.log( `#   ${ what }: ${ all }` ) );
				for ( const [ key, next ] of [ [ 'a', 'b' ], [ 'c', 'd' ] ] ) {
					await it.tap( key );
					await sleep( 200 );
					await say( 'Remove on ' + key );
					assert.equal( await focused( it ), next + ' mizzey-cart__more', 'at once, after ' + key );
					assert.deepEqual( await it.rings(), [], 'no ring after a tap' );
				}
				await it.settled( 2 );
				assert.equal( await focused( it ), 'd mizzey-cart__more', 'once answered' );
				// The shopper's next tap is a tap like any other: it moves the focus (Safari gives a tapped button none, so there it
				// only leaves the line it was on) and does what it says.
				const qty = async () => Number( await it.tab.locator( '[data-key="b"] .mizzey-cart__qty' ).innerText() );
				const before = await qty();
				await it.tab.locator( '[data-key="b"] .mizzey-cart__more' ).tap();
				await sleep( 200 );
				await say( 'plus on b' );
				assert.equal( await focused( it ), 'webkit' === engine ? '- mizzey-cart-page' : 'b mizzey-cart__more', 'the next tap' );
				assert.equal( await qty(), before + 1 );
				assert.deepEqual( await it.rings(), [], 'no ring after the next tap' );
				await it.settled( 3 );
				assert.deepEqual( it.errors, [] );
				await it.close();
			} );

			/*
			 * A finger stays down for a moment, and the page moves under it. Chromium makes its own touch of it; WebKit has no
			 * such call here, so what an iPhone does is played: the finger's events stay with what was pressed, and the click
			 * comes only if the same element is still under the finger at the lift.
			 */
			const press = async ( it, { x, y }, during ) => {
				if ( 'chromium' === engine ) {
					const cdp = await it.tab.context().newCDPSession( it.tab );
					await cdp.send( 'Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [ { x, y } ] } );
					await during();
					return cdp.send( 'Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] } );
				}
				await it.tab.evaluate( ( [ x, y ] ) => {
					const how = { bubbles: true, cancelable: true, composed: true, clientX: x, clientY: y, pointerId: 9, pointerType: 'touch', isPrimary: true };
					const el = document.elementFromPoint( x, y );
					el.dispatchEvent( new PointerEvent( 'pointerdown', how ) );
					window.lift = () => {
						( el.isConnected ? el : document ).dispatchEvent( new PointerEvent( 'pointerup', how ) );
						el.isConnected && document.elementFromPoint( x, y ) === el && el.dispatchEvent( new MouseEvent( 'click', { bubbles: true, cancelable: true, composed: true, view: window, detail: 1, clientX: x, clientY: y } ) );
					};
				}, [ x, y ] );
				await during();
				return it.tab.evaluate( () => window.lift() );
			};
			for ( const kind of [ 'mini', 'cart' ] ) {
				const place = 'mini' === kind ? 'the mini cart' : 'the cart page';
				await check( `${ where } A3 ${ place }: a finger put on a line while the lines move up removes that line`, async () => {
					// On a busy machine the lines move on between the look and the touch, and the finger lands beside: put down again.
					let it, on;
					for ( let tries = 0; 'd' !== on && tries < 6; tries++ ) {
						await it?.close();
						it = await open( kind );
						const view = VIEWS[ kind ];
						await it.tab.evaluate( ( [ lines, keyOf, remove ] ) => addEventListener( 'pointerdown', ( { target } ) => {
							const line = target.closest( remove )?.closest( lines );
							window.on = line && new Function( 'return ' + keyOf )()( line );
						}, true ), [ view.lines, view.key.toString(), view.remove ] );
						await it.tap( 'a' );
						await sleep( 60 );
						await press( it, await it.spot( 'd' ), () => sleep( 140 ) );
						on = await it.tab.evaluate( () => window.on );
					}
					assert.equal( on, 'd', 'the finger is on the line' );
					await sleep( 120 );
					assert.equal( await it.shown(), 'bce' );
					if ( 'cart' === kind ) assert.equal( await focused( it ), 'e mizzey-cart__more', 'the focus goes to the line after it' );
					assert.deepEqual( await it.rings(), [], 'no ring after a tap' );
					await it.settled( 2 );
					assert.deepEqual( { left: await it.shown(), asked: it.asked.join( '' ), errors: it.errors }, { left: 'bce', asked: 'ad', errors: [] } );
					await it.close();
				} );
				await check( `${ where } A3 ${ place }: a finger down while an answer is drawn removes the line it was put on`, async () => {
					const it = await open( kind );
					const answered = it.tab.waitForResponse( ( response ) => response.url().endsWith( 'remove-item' ) );
					await it.tap( 'a' );
					await sleep( SLOW - 150 );
					await press( it, await it.spot( 'd' ), async () => {
						await answered;
						await sleep( 100 );
					} );
					await sleep( 120 );
					assert.equal( await it.shown(), 'bce' );
					if ( 'cart' === kind ) assert.equal( await focused( it ), 'e mizzey-cart__more', 'the focus goes to the line after it' );
					assert.deepEqual( await it.rings(), [], 'no ring after a tap' );
					await it.settled( 2 );
					assert.deepEqual( { left: await it.shown(), asked: it.asked.join( '' ), errors: it.errors }, { left: 'bce', asked: 'ad', errors: [] } );
					await it.close();
				} );
			}
		}
		await browser.close();
	}
	process.exitCode = failed ? 1 : 0;
} )();
