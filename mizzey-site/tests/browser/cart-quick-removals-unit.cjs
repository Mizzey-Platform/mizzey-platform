/**
 * Several items removed from the cart one after another, on a slow connection (specs/088, fault A3; CART-01, CART-12):
 * the mini cart and the cart page, database free, in WebKit and Chromium with touch at 390 wide, English and Arabic,
 * and with reduced motion. Every answer of the server takes 1.5 seconds. The scripts, styles and words are the
 * store's own; the mini cart runs on WordPress's own Interactivity runtime.
 *
 * - Each tap acts at once, whatever is still with the server: the line goes, the totals wait, no line comes back.
 * - A refusal puts back its own line only, and says so there.
 * - Each removal on the cart page keeps its own notice, and its Undo brings back its own line.
 * - A finger still down while the lines move, or while an answer is drawn, removes the line it was put on.
 *
 * Run: node mizzey-site/tests/browser/cart-quick-removals-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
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
<script type="importmap">{"imports":{"@wordpress/interactivity":"/runtime.js","mizzey-theme/stepper":"/stepper.js"}}</script>
<script type="application/json" id="wp-script-module-data-@wordpress/interactivity">${ JSON.stringify( { state: { 'mizzey/mini-cart': state } } ) }</script></head><body style="margin:0">${ html }
<script type="module">import '/runtime.js'; import { openMiniCart } from '/mini-cart.js'; window.told = []; document.addEventListener( 'mizzey-cart-changed', ( e ) => window.told.push( e.detail.count ) );
window.openMini = openMiniCart; document.documentElement.setAttribute( 'data-mizzey-ready', '' ); document.dispatchEvent( new Event( 'mizzey:ready' ) ); window.ready = openMiniCart();</script></body></html>`;
const PRICES = { currency_minor_unit: 2, currency_thousand_separator: ',', currency_decimal_separator: '.', currency_prefix: 'EGP ', currency_suffix: '' };
const miniCart = ( keys ) => ( {
	items: keys.map( ( key ) => ( { key, name: NAMES[ key ], permalink: '#' + key, images: [], variation: [], prices: { price: '10000', ...PRICES }, quantity: 1, quantity_limits: { minimum: 1, maximum: 9, multiple_of: 1, editable: true } } ) ),
	items_count: keys.length, totals: { total_items: String( keys.length * 10000 ), ...PRICES }, extensions: {},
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
			const open = async ( kind, refused = '' ) => {
				const context = await browser.newContext( { viewport: { width: 390, height: 1200 }, hasTouch: true, isMobile: true, reducedMotion } );
				const view = VIEWS[ kind ];
				const errors = [];
				const asked = [];
				let keys = ALL.slice();
				let slow = 0;
				await context.route( '**/*', async ( route ) => {
					const url = new URL( route.request().url() );
					if ( ! url.pathname.startsWith( '/api/' ) ) {
						if ( '/runtime.js' === url.pathname ) return route.fulfill( { contentType: 'text/javascript', body: fs.readFileSync( RUNTIME, 'utf8' ) } );
						if ( url.pathname.endsWith( '.js' ) ) return route.fulfill( { contentType: 'text/javascript', body: read( 'js', url.pathname.slice( 1 ) ) } );
						if ( /\.\w+$/.test( url.pathname ) ) return route.fulfill( { status: 204, body: '' } );
						return route.fulfill( { contentType: 'text/html; charset=utf-8', body: 'mini' === kind ? miniPage( lang, dir, drawn[ lang ].mini ) : cartPage( lang, dir, drawn[ lang ].cart ) } );
					}
					const body = JSON.parse( route.request().postData() || '{}' );
					// A read is the cart as it was when the server took it; a write lands with its answer.
					const before = keys;
					const act = url.pathname.split( '/' ).pop();
					body.key && asked.push( body.key );
					await sleep( slow );
					if ( 'remove-item' === act && body.key === refused ) return route.fulfill( { status: 400, json: { code: 'no', message: 'Not removed.' } } );
					if ( 'remove-item' === act ) keys = keys.filter( ( key ) => key !== body.key );
					if ( 'undo' === act ) keys = ALL.filter( ( key ) => keys.includes( key ) || body.keys.includes( key ) );
					const now = 'POST' === route.request().method() ? keys : before;
					return route.fulfill( { json: { ...miniCart( now ), ...( 'cart' === kind && { keys: [ body.key ], mizzey_page: { html: cart( now ), count: now.length, saved: 0, nonce: 'n', items: [] } } ) } } );
				} );
				const tab = await context.newPage();
				tab.setDefaultTimeout( 5000 );
				tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
				await tab.goto( ORIGIN + '/' );
				await tab.waitForFunction( () => window.ready );
				await tab.waitForFunction( ( [ lines ] ) => 5 === [ ...document.querySelectorAll( lines ) ].filter( ( el ) => el.offsetParent ).length, [ view.lines ] );
				await tab.evaluate( ( [ lines, key, remove ] ) => {
					const keyOf = new Function( 'return ' + key )();
					window.shown = () => [ ...document.querySelectorAll( lines ) ].filter( ( el ) => el.offsetParent ).map( keyOf ).join( '' );
					window.diary = [];
					addEventListener( 'pointerdown', ( { target } ) => ( window.pressed = !! target.closest( remove ) ), true );
					const look = () => {
						const now = window.shown();
						now !== window.diary.at( -1 ) && window.diary.push( now );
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
				return {
					tab, asked, errors, spot,
					shown: () => tab.evaluate( () => window.shown() ),
					diary: () => tab.evaluate( () => window.diary ),
					total: () => tab.locator( view.total ).first().innerText(),
					/** The lines slide between the look and the tap here: a finger that came down beside Remove, on no control, comes again. */
					tap: async ( key ) => {
						for ( let i = 0, hit; i < 5 && ! hit; i++ ) {
							const { x, y } = await spot( key );
							await tab.touchscreen.tap( x, y );
							hit = await tab.evaluate( () => window.pressed );
						}
					},
					/** Nothing is with the server any more. */
					settled: async ( writes ) => {
						for ( let i = 0; i < 150 && ( asked.length < writes || await tab.evaluate( () => !! document.querySelector( '.mizzey-cart[aria-busy], #mizzey-mini-cart [aria-busy="true"]' ) ) ); i++ ) await sleep( 100 );
						await sleep( 500 );
					},
					rings: () => tab.evaluate( () => [ ...document.querySelectorAll( ':focus' ) ].filter( ( el ) => 'none' !== getComputedStyle( el ).outlineStyle && parseFloat( getComputedStyle( el ).outlineWidth ) ).map( ( el ) => el.className ) ),
					close: () => context.close(),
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
					const it = await open( kind, 'c' );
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
					const it = await open( kind );
					await it.tap( 'a' );
					await sleep( 60 );
					await press( it, await it.spot( 'd' ), () => sleep( 140 ) );
					await sleep( 120 );
					assert.equal( await it.shown(), 'bce' );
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
