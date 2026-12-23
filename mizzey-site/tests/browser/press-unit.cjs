/**
 * The press of the store (specs/071 FR-018 and FR-020; the owner's word of 22 December 2026), database free: the
 * header's own script (mizzey-theme/assets/js/header.js) on a page of its own, in Chromium and WebKit, with a mouse
 * and with touch. A press shows at once; a quick tap's press stays long enough to be seen and then goes; a scroll or a
 * cancelled press ends it at once; nothing stays pressed or ringed after a tap; a disabled control takes no press;
 * the filled pill of the account's section links goes to the pressed place, left to right and right to left. A press
 * made while another change loads ends with that loading. The header's controls press on their ground (FR-019), the
 * mini cart's quantity buttons show a quick tap, the tab bar's pictures change with the place, and with reduced motion
 * a press changes the ground and moves nothing. A category link has the row's line and no ground; the header's heart
 * fills and moves as the product card's does, and its cart is filled while the mini cart is open. A press is never carried
 * into a motion that starts from it: the letter of the sign-in link and the page a sign-in opens (specs/068).
 *
 * Run: node mizzey-site/tests/browser/press-unit.cjs
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { pw, launch } = loadPlaywright();
const ASSETS = path.resolve( __dirname, '../../../mizzey-theme/assets' );
const read = ( file ) => fs.readFileSync( path.join( ASSETS, file ), 'utf8' );
const CSS = [ 'css/tokens.css', 'css/base.css', 'css/account-hub.css' ].map( read ).join( '\n' );
const ORIGIN = 'https://store.test/';

const page = ( dir ) => `<!doctype html><html dir="${ dir }"><head><meta name="viewport" content="width=device-width"><style>${ CSS }</style>
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js"}}</script></head><body style="min-height:3000px">
<p><a id="link" href="/help/">Help</a> <button id="button">Save</button> <button id="off" aria-disabled="true">Off</button></p>
<nav class="mizzey-account-nav__links"><ul><li><a id="one" href="/one/" aria-current="page">Overview</a></li><li><a id="two" href="/two/">Wishlist</a></li><li><a id="three" href="/three/">Addresses</a></li></ul></nav>
<script type="module">
import { init } from '/header.js'; import { start } from '/js/going.js'; start( init );
document.querySelector( 'nav' ).addEventListener( 'click', ( event ) => { if ( event.target.id === 'two' ) return; event.preventDefault(); document.documentElement.dataset.navigationState = 'loading'; } );
document.querySelector( '#link' ).addEventListener( 'click', ( event ) => event.preventDefault() );
window.seen = [];
new MutationObserver( () => { const on = document.querySelector( '.is-pressed' ); window.seen.push( [ on?.id || '', performance.now() ] ); } ).observe( document.body, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
addEventListener( 'pointerdown', () => { window.down = performance.now(); }, true );
window.ready = true;
</script></body></html>`;

// The header's script starts its press with its store; the rest of the store is not needed here.
const WP = 'export const store = () => ( { state: {}, actions: {} } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = ( f ) => f;';
const HEADER = `${ read( 'js/header.js' ) }\npressFeedback(); export const init = () => releasePress();`;

// The phone's tab bar on the home page as header.php prints it, for a visitor.
const RENDER = `namespace MizzeySite\\Catalogue { class Collections { const TAXONOMY = 'c'; } }
namespace { $theme = $argv[1]; require $theme . '/tests/wp-shim.php';
function add_action(...$a) {} function add_filter(...$a) {} function is_front_page() { return true; } function is_tax(...$a) { return false; } function is_page(...$a) { return false; }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/header.php';
echo \\MizzeySite\\Theme\\Header\\tabbar(['home' => '/', 'logo' => ['id' => 0, 'alt' => 'Mizzey'], 'wishlist' => ['url' => '/wishlist/'], 'account' => ['name' => '', 'nameless' => false, 'url' => '/my-account/']]); }`;
const TABBAR = execFileSync( 'php', [ '-r', RENDER, '--', path.resolve( ASSETS, '..' ) ], { encoding: 'utf8' } );

// The header's bar and the row under it from 1024, on another page and on the Wishlist itself.
const BAR = `namespace MizzeySite\\Theme\\MiniCart { function control_attributes() { return []; } }
namespace { $theme = $argv[1]; require $theme . '/tests/wp-shim.php';
function esc_html__($text, ...$a) { return $text; } function add_action(...$a) {} function add_filter(...$a) {} function apply_filters($name, $value, ...$a) { return $value; } function is_page(...$a) { return true; } function get_permalink() { return $GLOBALS['argv'][2]; }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/header.php';
echo \\MizzeySite\\Theme\\Header\\bar(['home' => '/', 'logo' => ['id' => 0, 'alt' => 'Mizzey'], 'form' => 'full', 'style' => 'white', 'help' => '', 'language' => null, 'search' => ['post_type' => 'product', 'url' => '/', 'parameter' => 's'], 'wishlist' => ['url' => 'https://store.test/wishlist/'], 'cart' => ['count' => 2, 'url' => 'https://store.test/cart/'], 'account' => ['name' => '', 'nameless' => false, 'url' => '/my-account/']]); }`;
const bar = ( here ) => execFileSync( 'php', [ '-r', BAR, '--', path.resolve( ASSETS, '..' ), here ], { encoding: 'utf8' } );
const BARS = { '/': bar( 'https://store.test/' ), '/wishlist/': bar( 'https://store.test/wishlist/' ) };

const PARTS = [ 'tokens', 'base', 'components', 'header', 'mini-cart', 'order-received' ].map( ( name ) => `<style>${ read( `css/${ name }.css` ) }</style>` ).join( '' );
const parts = `<!doctype html><html><head><meta name="viewport" content="width=device-width">${ PARTS }<style>${ read( 'css/cart-only.css' ) }</style>
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js"}}</script></head><body>
<header class="mizzey-header"><button class="mizzey-header__language" id="language">Arabic</button> <a class="mizzey-header__help" id="help" href="/help/">Help</a> <a class="mizzey-header__account--named" id="named" href="/a/">Mona</a></header>
<header class="mizzey-header mizzey-header--indigo"><div class="mizzey-header__bar" style="display:block"><button class="mizzey-header__language" id="on-indigo">Arabic</button></div></header>
<p><button class="mizzey-button mizzey-button--primary" id="save">Save</button> <button class="mizzey-received__copy" id="copy">C</button> <a class="mizzey-chip" id="chip" href="/c/">Bags</a></p>
<div class="mizzey-minicart" style="display:block;position:static;visibility:visible;opacity:1;transform:none"><button class="mizzey-stepper__button" id="more">+</button><button class="mizzey-stepper__button is-limit" id="limit">+</button></div>
<div class="mizzey-cart"><button type="button" class="mizzey-cart__link mizzey-cart__save" id="later">Save for later</button> <button type="button" class="mizzey-saved__cart" id="back">Move to cart</button></div>
<div class="mizzey-card" id="card"><a href="/p/" id="product">Lamp</a></div>
${ TABBAR }
<script type="module">
import { init } from '/header.js'; import { start } from '/js/going.js'; start( init );
addEventListener( 'click', ( event ) => { event.preventDefault(); if ( event.target.closest( '.mizzey-tabbar__account' ) ) document.documentElement.dataset.navigationState = 'loading'; }, true );
window.ready = true;
</script></body></html>`;

const header = ( at, dir ) => `<!doctype html><html dir="${ dir }"><head><meta name="viewport" content="width=device-width">${ PARTS }
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js","mizzey-theme/going":"/js/going.js"}}</script></head><body>
<header class="mizzey-header">${ BARS[ at ] }
<div class="mizzey-header__row"><div class="mizzey-header__row-inner"><ul class="mizzey-header__links">${ [ 'Bags', 'Shoes', 'Lamps' ].map( ( name, i ) => `<li class="mizzey-header__item"><a class="mizzey-header__link" id="${ name }" href="/${ name }/"${ i ? '' : ' aria-current="page"' }>${ name }</a></li>` ).join( '' ) }</ul><span class="mizzey-header__indicator"></span></div></div></header>
<dialog id="mizzey-mini-cart"><button>Close</button></dialog>
<script type="module">
import { init } from '/header.js'; import { start } from 'mizzey-theme/going'; import { reached } from '/js/header-lazy.js';
start( init ); reached( document.querySelector( '.mizzey-header__row' ) );
document.querySelector( '.mizzey-header' ).addEventListener( 'click', ( event ) => { event.preventDefault(); if ( ! event.target.closest( '.mizzey-header__cart' ) ) document.documentElement.dataset.navigationState = 'loading'; } );
window.ready = true;
</script></body></html>`;

// The sign-in card answered in place (specs/068), with the press, going.js and account.js together, as on the site.
const AUTH = [ 'tokens', 'base', 'components', 'account' ].map( ( name ) => `<style>${ read( `css/${ name }.css` ) }</style>` ).join( '' );
const authCard = ( body ) => `<div class="woocommerce"><div class="mizzey-auth" data-mizzey-auth data-messages="{}"><div class="mizzey-auth__card">${ body }</div></div></div>`;
const authForm = ( kind, field ) => authCard( `<form class="mizzey-auth__form" data-mizzey-auth-form="${ kind }" action="/send/" method="post"><input type="text" name="${ field }" value="nour@example.test" aria-label="Email"><button type="submit" class="mizzey-button mizzey-button--primary" id="send"><span class="mizzey-button__label">Send</span></button></form>` );
const SENT = authCard( '<svg class="mizzey-auth__envelope" viewBox="0 0 200 180"></svg><h1 class="mizzey-auth__title" tabindex="-1" data-mizzey-focus>Check your email</h1>' );

/** A press never goes into the motion it starts: the letter of "Email me a link" (board 4.3) and the page a sign-in opens (4.4c). */
async function signInMotions( browser, engine ) {
	let checks = 0;
	for ( const [ touch, dir ] of [ [ false, 'ltr' ], [ true, 'rtl' ] ] ) {
		for ( const reducedMotion of [ 'no-preference', 'reduce' ] ) {
			const still = 'reduce' === reducedMotion;
			const where = `${ engine } ${ touch ? 'touch' : 'mouse' } ${ dir }${ still ? ' reduced motion' : '' }, the sign-in card`;
			const context = await browser.newContext( { viewport: { width: touch ? 390 : 1440, height: 900 }, hasTouch: touch, reducedMotion } );
			await context.route( '**/*', ( route ) => {
				const url = new URL( route.request().url() ).pathname;
				const js = { '/wp.js': WP, '/header.js': HEADER, '/js/going.js': read( 'js/going.js' ), '/account.js': read( 'js/account.js' ), '/meter.js': read( 'js/password-meter.js' ), '/policies.js': read( 'js/policies.js' ) }[ url ];
				if ( js ) return route.fulfill( { contentType: 'text/javascript', body: js } );
				if ( url.endsWith( '.css' ) ) return route.fulfill( { contentType: 'text/css', body: read( 'css/going.css' ) } );
				if ( 'POST' === route.request().method() ) {
					const link = route.request().postData().includes( 'mizzey_link_email' );
					return route.fulfill( { contentType: 'application/json', body: JSON.stringify( link ? { kind: 'card', html: SENT, focus: '[data-mizzey-focus]', address: '' } : { kind: 'navigate', address: `${ ORIGIN }signed-in/`, member: { name: 'Nour', since: 'Member since 2026' } } ) } );
				}
				const body = '/signed-in/' === url ? 'Signed in' : authForm( ...( '/link/' === url ? [ 'link', 'mizzey_link_email' ] : [ 'sign-in', 'username' ] ) );
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: `<!doctype html><html dir="${ dir }"><head><meta name="viewport" content="width=device-width">${ AUTH }
<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js","mizzey-theme/password-meter":"/meter.js","mizzey-theme/policies":"/policies.js"}}</script></head><body>${ body }
<script type="module">import { init } from '/header.js'; import { start } from '/js/going.js'; import '/account.js'; start( init );
addEventListener( 'click', () => { window.pressedAtClick = !! document.querySelector( '#send.is-pressed' ); }, true );
new MutationObserver( () => {
	const [ letter, form ] = [ '.mizzey-letter', '.mizzey-letter__form' ].map( ( of ) => document.querySelector( of ) );
	if ( ! letter || ! form || window.letter ) return;
	// Each motion put at 400 ms: the letter is whole there and the form at a quarter, whatever the machine is doing.
	const at = ( el ) => { el.getAnimations().forEach( ( one ) => { one.pause(); one.currentTime = 400; } ); const s = getComputedStyle( el ); return [ new DOMMatrix( s.transform ).a, s.scale, Number( s.opacity ) ].map( ( value ) => 'number' === typeof value ? Math.round( value * 100 ) / 100 : value ); };
	window.letter = { pressed: form.querySelectorAll( '.is-pressed' ).length, letter: at( letter ), form: at( form ) };
} ).observe( document.body, { subtree: true, childList: true } );
window.ready = true;</script></body></html>` } );
			} );
			const tab = await context.newPage();
			const send = async ( at ) => {
				await tab.goto( ORIGIN + at );
				await tab.waitForFunction( () => window.ready && [ ...document.styleSheets ].some( ( sheet ) => sheet.href?.includes( 'going.css' ) ) );
				await ( touch ? tab.tap( '#send' ) : tab.click( '#send' ) );
			};
			await send( 'link/' );
			await tab.waitForSelector( '.mizzey-auth__title' );
			await tab.waitForTimeout( 100 );
			assert.ok( await tab.evaluate( () => window.pressedAtClick ), `${ where }: the button shows its press` );
			assert.deepEqual( await tab.evaluate( () => window.letter ), still ? undefined : { pressed: 0, letter: [ 1, 'none', 1 ], form: [ 1, 'none', 0.25 ] }, `${ where }: the letter folds as drawn, with nothing pressed in it` );
			await send( 'sign-in/' );
			await tab.waitForURL( '**/signed-in/', { timeout: 10000 } );
			checks += 3;
			await context.close();
		}
	}
	return checks;
}

/** The header's words, line, heart and cart, in one engine; the count of the checks made. */
async function headerChecks( browser, engine ) {
	let checks = 0;
	const ok = ( value, message ) => { assert.ok( value, message ); checks++; };
	for ( const [ touch, dir, reducedMotion ] of [ [ false, 'ltr' ], [ true, 'rtl' ], [ false, 'rtl', 'reduce' ], [ true, 'ltr', 'reduce' ] ] ) {
		const still = 'reduce' === reducedMotion;
		const where = `${ engine } ${ touch ? 'touch' : 'mouse' } ${ dir }${ still ? ' reduced motion' : '' }, the header`;
		const context = await browser.newContext( { viewport: { width: 1280, height: 800 }, hasTouch: touch, reducedMotion: reducedMotion || 'no-preference' } );
		await context.route( '**/*', ( route ) => {
			const url = new URL( route.request().url() ).pathname;
			const js = { '/wp.js': WP, '/header.js': HEADER, '/js/going.js': read( 'js/going.js' ), '/js/header-lazy.js': read( 'js/header-lazy.js' ) }[ url ];
			if ( js ) return route.fulfill( { contentType: 'text/javascript', body: js } );
			if ( url.endsWith( '.css' ) ) return route.fulfill( { contentType: 'text/css', body: read( 'css/going.css' ) } );
			return route.fulfill( { contentType: 'text/html; charset=utf-8', body: header( url, dir ) } );
		} );
		const tab = await context.newPage();
		const open = async ( at ) => {
			await tab.goto( ORIGIN + at );
			await tab.waitForFunction( () => window.ready && [ ...document.styleSheets ].some( ( sheet ) => sheet.href?.includes( 'going.css' ) ) );
		};
		const quick = ( of ) => ( touch ? tab.locator( of ).tap() : tab.locator( of ).click() );
		const state = ( name ) => tab.evaluate( ( to ) => { document.documentElement.dataset.navigationState = to; }, name );
		const down = ( of ) => tab.locator( of ).evaluate( ( el ) => el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, button: 0 } ) ) );
		const ended = ( of, how ) => tab.locator( of ).evaluate( ( el, type ) => el.dispatchEvent( new PointerEvent( type, { bubbles: true, button: 0 } ) ), how );
		/** The names of what moves in a part, and whether its picture is filled. */
		const look = ( of ) => tab.locator( of ).evaluate( ( el ) => {
			// With reduced motion by its style: the site's shortest duration (base.css) is over before it can be read here.
			const names = matchMedia( '(prefers-reduced-motion: reduce)' ).matches
				? [ getComputedStyle( el.querySelector( '.mizzey-icon' ) ), getComputedStyle( el, '::after' ) ].map( ( style ) => style.animationName ).filter( ( name ) => 'none' !== name ).join()
				: el.getAnimations( { subtree: true } ).map( ( a ) => a.animationName ).filter( Boolean ).sort().join();
			return [ 'none' === getComputedStyle( el.querySelector( '.mizzey-icon' ) ).fill ? 'outline' : 'filled', names ];
		} );
		const pop = still ? '' : 'mizzey-header-pop';
		const popRing = still ? '' : 'mizzey-header-pop,mizzey-header-ring';
		const same = ( a, b, message ) => { assert.deepEqual( a, b, `${ where }: ${ message }` ); checks++; };

		await open( '' );
		// A category: a quick tap's words and line, with no ground round them.
		const word = () => tab.evaluate( () => {
			const el = document.querySelector( '#Lamps' );
			const s = getComputedStyle( el );
			const line = document.querySelector( '.mizzey-header__indicator' );
			const [ a, b ] = [ line, el ].map( ( part ) => part.getBoundingClientRect() );
			return { color: s.color, opacity: s.opacity, scale: s.scale, ground: s.backgroundColor, before: getComputedStyle( el, '::before' ).content, line: Math.abs( ( a.left + a.right - b.left - b.right ) / 2 ) < 2 && Math.abs( a.width - b.width ) < 4, shown: getComputedStyle( line ).opacity };
		} );
		const rest = await word();
		await down( '#Lamps' );
		const on = await word();
		ok( on.color !== rest.color && 'rgb(38, 59, 115)' === on.color && '1' === on.opacity, `${ where }: the word turns indigo at once ${ JSON.stringify( on ) }` );
		ok( 'none' === on.before && 'rgba(0, 0, 0, 0)' === on.ground, `${ where }: a category has no ground ${ JSON.stringify( on ) }` );
		ok( '0.97' === on.scale || still, `${ where }: the word gives a little ${ JSON.stringify( on ) }` );
		await ended( '#Lamps', 'pointercancel' );
		await quick( '#Lamps' );
		await tab.mouse.move( 640, 700 ); // the pointer leaves; the line stays with the pressed place
		await tab.waitForTimeout( 600 );
		const going = await word();
		ok( going.line && '1' === going.shown && going.color === on.color, `${ where }: the line stands under the pressed category ${ JSON.stringify( going ) }` );
		await state( 'ready' );
		await tab.waitForTimeout( 600 );
		const back = await word();
		ok( ! back.line && back.color === rest.color && [ 'none', '1' ].includes( back.scale ), `${ where }: and goes back ${ JSON.stringify( back ) }` );

		// The heart: filled from the press, with the card's motion, empty again when the press comes to nothing.
		const HEART = '.mizzey-header__wishlist';
		same( await look( HEART ), [ 'outline', '' ], 'the heart at rest' );
		await down( HEART );
		same( await look( HEART ), [ 'filled', popRing ], 'the heart fills and moves at once' );
		await ended( HEART, 'pointercancel' );
		same( await look( HEART ), [ 'outline', '' ], 'a cancelled press empties it' );
		await tab.waitForTimeout( 1000 ); // not the last press's own change
		await quick( HEART );
		await tab.mouse.move( 640, 700 );
		await tab.waitForTimeout( 700 );
		same( await look( HEART ), [ 'filled', '' ], 'it stays filled while the Wishlist is on its way' );
		await state( 'ready' );
		await tab.waitForTimeout( 50 );
		same( await look( HEART ), [ 'outline', '' ], 'a change that came to nothing empties it' );
		const tell = ( saved ) => tab.evaluate( ( detail ) => { document.dispatchEvent( new CustomEvent( 'mizzey-wishlist-changed', { detail } ) ); }, saved );
		await tell( false );
		same( await look( HEART ), [ 'outline', '' ], 'a product taken off the list moves nothing' );
		await tell( true );
		same( await look( HEART ), [ 'outline', popRing ], 'a product saved gives it the motion once' );
		await tab.waitForTimeout( 600 );
		same( [ ...await look( HEART ), still || 0 === await tab.locator( `${ HEART }.is-popping` ).count() ], [ 'outline', '', true ], 'and nothing is left of it' );

		// The cart: the same motion on a press, filled while the mini cart is open and only then.
		const CART = '.mizzey-header__cart';
		await down( CART );
		same( await look( CART ), [ 'outline', pop ], 'the cart moves at once' );
		await ended( CART, 'pointercancel' );
		await tab.evaluate( () => document.querySelector( '#mizzey-mini-cart' ).showModal() );
		same( await look( CART ), [ 'filled', '' ], 'the cart is filled while the mini cart is open' );
		await tab.evaluate( () => document.querySelector( '#mizzey-mini-cart' ).close() );
		same( await look( CART ), [ 'outline', '' ], 'and not after it' );
		same( await tab.evaluate( () => document.querySelectorAll( '.is-pressed, .is-chosen, .is-left, .mizzey-header__actions :focus-visible' ).length ), 0, 'nothing is left lit or ringed' );

		await open( 'wishlist/' );
		same( await look( HEART ), [ 'filled', '' ], 'the heart is filled on the Wishlist' );
		await context.close();
	}
	return checks;
}

async function run() {
	let checks = 0;
	const ok = ( value, message ) => { assert.ok( value, message ); checks++; };
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( engine === 'chromium' ? launch : { headless: true } );
		for ( const touch of [ false, true ] ) {
			for ( const dir of [ 'ltr', 'rtl' ] ) {
				const where = `${ engine } ${ touch ? 'touch' : 'mouse' } ${ dir }`;
				const context = await browser.newContext( { viewport: { width: touch ? 390 : 1280, height: 800 }, hasTouch: touch, isMobile: touch } );
				await context.route( '**/*', ( route ) => {
					const url = new URL( route.request().url() ).pathname;
					const js = { '/wp.js': WP, '/header.js': HEADER, '/js/going.js': read( 'js/going.js' ) }[ url ];
					if ( js ) return route.fulfill( { contentType: 'text/javascript', body: js } );
					if ( url.endsWith( '.css' ) ) return route.fulfill( { contentType: 'text/css', body: read( 'css/going.css' ) } );
					return route.fulfill( { contentType: 'text/html; charset=utf-8', body: page( dir ) } );
				} );
				const tab = await context.newPage();
				await tab.goto( ORIGIN );
				await tab.waitForFunction( () => window.ready );
				const press = ( id ) => ( touch ? tab.locator( id ).tap( { force: true } ) : tab.locator( id ).click( { force: true } ) );

				for ( const id of [ '#link', '#button' ] ) {
					await tab.evaluate( () => { window.seen = []; } );
					await press( id );
					await tab.waitForTimeout( 450 );
					const { seen, down } = await tab.evaluate( () => ( { seen: window.seen, down: window.down } ) );
					const on = seen.find( ( [ was ] ) => was );
					const off = seen.find( ( [ was ], i ) => ! was && i > seen.indexOf( on ) );
					ok( on && on[ 1 ] - down < 50, `${ where } ${ id }: pressed at once` );
					ok( off && off[ 1 ] - down >= 120 && off[ 1 ] - down < 300, `${ where } ${ id }: pressed for ${ Math.round( off?.[ 1 ] - down ) } ms` );
					const left = await tab.locator( id ).evaluate( ( el ) => ( { pressed: el.classList.contains( 'is-pressed' ), opacity: getComputedStyle( el ).opacity, ring: el.matches( ':focus-visible' ) } ) );
					assert.deepEqual( left, { pressed: false, opacity: '1', ring: false }, `${ where } ${ id }: nothing left after it` );
					checks++;
				}

				// Another change is loading and the tapped link opens a panel instead: its press ends with that loading, one
				// that has only just begun is still seen, and one under the finger stays.
				const pressed = () => tab.locator( '#link.is-pressed' ).count();
				const state = ( name ) => tab.evaluate( ( to ) => { document.documentElement.dataset.navigationState = to; }, name );
				const another = async () => { await tab.waitForTimeout( 1000 ); await state( 'loading' ); }; // not the last press's own
				await state( 'loading' );
				await press( '#link' );
				await tab.waitForTimeout( 300 );
				await state( 'ready' );
				await tab.waitForTimeout( 30 );
				ok( ! await pressed(), `${ where }: a press made while another change loaded ends with it` );
				await another();
				await press( '#link' );
				const young = await tab.evaluate( async () => {
					const el = document.querySelector( '#link' );
					el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, button: 0 } ) );
					el.dispatchEvent( new PointerEvent( 'pointerup', { bubbles: true, button: 0 } ) );
					document.documentElement.dataset.navigationState = 'ready';
					await new Promise( ( done ) => setTimeout( done, 20 ) );
					const was = el.classList.contains( 'is-pressed' );
					await new Promise( ( done ) => setTimeout( done, 280 ) );
					return [ was, el.classList.contains( 'is-pressed' ) ];
				} );
				assert.deepEqual( young, [ true, false ], `${ where }: a press that has just begun is seen, then goes` );
				await another();
				await tab.evaluate( () => document.querySelector( '#link' ).dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, button: 0 } ) ) );
				await tab.waitForTimeout( 250 );
				await state( 'ready' );
				await tab.waitForTimeout( 30 );
				ok( await pressed(), `${ where }: a press still held stays` );
				await tab.evaluate( () => document.querySelector( '#link' ).dispatchEvent( new PointerEvent( 'pointerup', { bubbles: true, button: 0 } ) ) );
				await tab.waitForTimeout( 50 );
				ok( ! await pressed(), `${ where }: and goes with the finger` );
				checks++;

				await press( '#off' );
				ok( ! await tab.locator( '.is-pressed' ).count(), `${ where }: no press on a disabled control` );

				for ( const name of [ 'pointercancel', 'scroll' ] ) {
					const kept = await tab.evaluate( ( end ) => {
						const el = document.querySelector( '#button' );
						el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, button: 0 } ) );
						const was = el.classList.contains( 'is-pressed' );
						el.dispatchEvent( new Event( end, { bubbles: true } ) );
						return [ was, el.classList.contains( 'is-pressed' ) ];
					}, name );
					assert.deepEqual( kept, [ true, false ], `${ where }: ${ name } ends the press at once` );
					checks++;
				}

				await press( '#three' );
				await tab.waitForTimeout( 700 );
				const pill = await tab.evaluate( () => {
					const ul = document.querySelector( 'nav ul' );
					const style = getComputedStyle( ul, '::before' );
					const all = ul.getBoundingClientRect();
					const to = document.querySelector( '#three' ).getBoundingClientRect();
					return { off: Math.abs( all.left + parseFloat( style.left ) - to.left ) + Math.abs( all.top + parseFloat( style.top ) - to.top ), wide: Math.abs( parseFloat( style.width ) - to.width ), current: document.querySelector( '[aria-current]' ).id, chosen: document.querySelector( '.is-chosen' ).id, pressed: document.querySelector( '.is-pressed' )?.id };
				} );
				ok( pill.off < 1.5 && pill.wide < 1, `${ where }: the pill stands on the pressed place ${ JSON.stringify( pill ) }` );
				ok( pill.current === 'one' && pill.chosen === 'three' && pill.pressed === 'three', `${ where }: only the look moved, and the press is kept while it loads` );
				await tab.evaluate( () => { document.documentElement.dataset.navigationState = 'ready'; } );
				await tab.waitForTimeout( 50 );
				ok( ! await tab.locator( '.is-chosen, .is-left, .is-moving, .is-pressed' ).count(), `${ where }: the look is back` );
				// A page that loads in full: the look moves at once and whole, with no motion (WebKit holds a page's motion
				// while the next one loads, which left the words unreadable).
				const full = await tab.evaluate( () => {
					document.querySelector( '#two' ).click();
					const seen = [ '#one', '#two' ].flatMap( ( id ) => { const s = getComputedStyle( document.querySelector( id ) ); return [ s.backgroundColor, s.color ]; } );
					window.drawn = 0;
					const count = () => { window.drawn++; requestAnimationFrame( count ); };
					requestAnimationFrame( count );
					addEventListener( 'beforeunload', () => sessionStorage.setItem( 'drawn', window.drawn ) );
					return seen;
				} );
				await tab.waitForURL( '**/two/' );
				ok( 'webkit' !== engine || await tab.evaluate( () => Number( sessionStorage.getItem( 'drawn' ) ) ) > 0, `${ where }: Safari draws the press before the next page starts to load` );
				assert.deepEqual( full, [ 'rgba(0, 0, 0, 0)', 'rgb(38, 59, 115)', 'rgb(38, 59, 115)', 'rgb(255, 255, 255)' ], `${ where }: a full load moves the look at once` );
				checks++;
				await context.close();
			}
		}
		// A link in an open window that leads to a page loaded in full (Checkout in the mini cart): the window's own step in
		// the browser's history is taken back first, whichever script listens first, so one Back is this page, closed.
		for ( const first of [ 'going', 'overlay' ] ) {
			const context = await browser.newContext( { viewport: { width: 390, height: 800 }, hasTouch: true } );
			await context.route( '**/*', ( route ) => {
				const url = new URL( route.request().url() ).pathname;
				const js = { '/wp.js': WP, '/header.js': HEADER, '/js/going.js': read( 'js/going.js' ), '/overlay.js': read( 'js/overlay-motion.js' ) }[ url ];
				if ( js ) return route.fulfill( { contentType: 'text/javascript', body: js } );
				if ( url.endsWith( '.css' ) ) return route.fulfill( { contentType: 'text/css', body: '' } );
				const load = first === 'going' ? "await going(); await overlay();" : "await overlay(); await going();";
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: `<!doctype html><script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js"}}</script><h1>${ url }</h1><dialog data-back><a id="out" href="/checkout/">Checkout</a></dialog><script type="module">
const going = async () => ( await import( '/js/going.js' ) ).start( ( await import( '/header.js' ) ).init );
const overlay = async () => { const m = await import( '/overlay.js' ); window.open_ = () => { const d = document.querySelector( 'dialog' ); d.showModal(); m.shown( d ); }; };
${ load } window.ready = true;</script>` } );
			} );
			const tab = await context.newPage();
			await tab.goto( ORIGIN + 'before/' );
			await tab.goto( ORIGIN + 'shop/' );
			await tab.waitForFunction( () => window.ready );
			await tab.evaluate( () => window.open_() );
			await tab.waitForFunction( () => history.state?.mizzeyOverlay );
			await tab.tap( '#out' );
			await tab.waitForURL( '**/checkout/' );
			await tab.waitForFunction( () => window.ready );
			await tab.goBack();
			await tab.waitForURL( '**/shop/' );
			ok( ! ( await tab.evaluate( () => history.state?.mizzeyOverlay ) ), `${ engine }, ${ first } first: Back from a window's link is the page, closed` );
			await tab.goBack();
			await tab.waitForURL( '**/before/' );
			ok( true, `${ engine }, ${ first } first: and one more Back is the page before it` );
			await context.close();
		}
		// The parts of the store, a quick tap on a phone, with and without reduced motion.
		for ( const reducedMotion of [ 'no-preference', 'reduce' ] ) {
			const still = 'reduce' === reducedMotion;
			const where = `${ engine } touch, ${ still ? 'reduced motion' : 'motion' }`;
			const context = await browser.newContext( { viewport: { width: 390, height: 1400 }, hasTouch: true, isMobile: true, reducedMotion } );
			await context.route( '**/*', ( route ) => {
				const url = new URL( route.request().url() ).pathname;
				const js = { '/wp.js': WP, '/header.js': HEADER, '/js/going.js': read( 'js/going.js' ) }[ url ];
				if ( js ) return route.fulfill( { contentType: 'text/javascript', body: js } );
				if ( url.endsWith( '.css' ) ) return route.fulfill( { contentType: 'text/css', body: read( 'css/going.css' ) } );
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: parts } );
			} );
			const tab = await context.newPage();
			await tab.goto( ORIGIN );
			await tab.waitForFunction( () => window.ready && [ ...document.styleSheets ].some( ( sheet ) => sheet.href?.includes( 'going.css' ) ) );
			// 100 ms after a quick tap, the finger already up, and once it is over.
			const tapped = ( id, box = id ) => tab.evaluate( async ( [ of, at ] ) => {
				const el = document.querySelector( of );
				const look = () => { const s = getComputedStyle( document.querySelector( at ) ); return { ground: s.backgroundColor, moved: ! [ 'none', 'matrix(1, 0, 0, 1, 0, 0)' ].includes( s.transform ) || ! [ 'none', '1' ].includes( s.scale ) }; };
				const wait = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );
				const rest = look();
				el.dispatchEvent( new PointerEvent( 'pointerdown', { bubbles: true, button: 0 } ) );
				el.dispatchEvent( new PointerEvent( 'pointerup', { bubbles: true, button: 0 } ) );
				// Read as each frame comes, up to 100 ms: a machine busy with other work may be late for one look at 100.
				const on = { ...look(), grounds: [] };
				for ( const from = performance.now(); performance.now() - from < 100; ) {
					await wait( 10 );
					const now = look();
					on.grounds.push( now.ground );
					on.ground = now.ground === rest.ground ? on.ground : now.ground;
					on.moved ||= now.moved;
				}
				await wait( 700 );
				return { rest, on, after: look() };
			}, [ id, box ] );
			const token = ( name ) => tab.evaluate( ( of ) => { const el = document.body.appendChild( document.createElement( 'i' ) ); el.style.backgroundColor = `var(${ of })`; const seen = getComputedStyle( el ).backgroundColor; el.remove(); return seen; }, name );
			const [ indigo100, onBrand ] = [ await token( '--mizzey-color-indigo-100' ), await token( '--mizzey-color-neutral-on-brand-hover' ) ];
			for ( const [ id, ground ] of [ [ '#language', indigo100 ], [ '#help', indigo100 ], [ '#named', indigo100 ], [ '#chip', indigo100 ], [ '#on-indigo', onBrand ] ] ) {
				const seen = await tapped( id );
				ok( seen.on.grounds.includes( ground ) && seen.rest.ground !== ground && seen.after.ground === seen.rest.ground, `${ where } ${ id }: the press ground ${ JSON.stringify( seen ) }` );
				ok( ! ( still && seen.on.moved ), `${ where } ${ id }: moves nothing with reduced motion` );
			}
			for ( const [ id, box ] of [ [ '#save' ], [ '#copy' ], [ '#more' ], [ '#later' ], [ '#back' ], [ '#product', '#card' ] ] ) {
				const seen = await tapped( id, box );
				ok( seen.on.moved === ! still && ! seen.after.moved, `${ where } ${ id }: ${ still ? 'does not move' : 'moves' } ${ JSON.stringify( seen ) }` );
				ok( ! still || '#more' === id || seen.on.ground !== seen.rest.ground, `${ where } ${ id }: the ground says it is pressed ${ JSON.stringify( seen ) }` );
			}
			ok( ! ( await tapped( '#limit' ) ).on.moved, `${ where }: a quantity button at its limit does not press` );

			const pictures = () => tab.evaluate( () => [ 'home', 'account' ].map( ( name ) => [ ...document.querySelectorAll( `.mizzey-tabbar__${ name } .mizzey-tabbar__icon svg` ) ].filter( ( svg ) => svg.getClientRects().length ).map( ( svg ) => svg.classList.contains( 'mizzey-tabbar__on' ) ? 'filled' : 'outline' ).join() ) );
			assert.deepEqual( await pictures(), [ 'filled', 'outline' ], `${ where }: the tab bar on the home page` );
			await tab.locator( '.mizzey-tabbar__account' ).tap();
			assert.deepEqual( await pictures(), [ 'outline', 'filled' ], `${ where }: the pressed tab fills at once, the one left does not stay filled` );
			await tab.evaluate( () => { document.documentElement.dataset.navigationState = 'ready'; } );
			await tab.waitForTimeout( 30 );
			assert.deepEqual( await pictures(), [ 'filled', 'outline' ], `${ where }: the tab bar's look is back` );
			checks += 3;
			await context.close();
		}

		checks += await headerChecks( browser, engine );
		checks += await signInMotions( browser, engine );

		// A form of the order received page says it waits as soon as it is sent, and has its words back when Mizzey
		// cannot be reached (FR-023).
		const tab = await browser.newPage();
		let answer;
		let elsewhere = false;
		await tab.route( '**/*', async ( route ) => {
			const request = route.request();
			if ( request.method() === 'POST' ) {
				if ( elsewhere ) return route.fulfill( { contentType: 'text/html', body: '<p>Pay for your order</p>' } );
				await new Promise( ( resolve ) => { answer = resolve; } );
				return route.abort();
			}
			// Leaving for the answer's address: the page stays, as the browser keeps one it may show again.
			if ( request.url().endsWith( '/order/' ) ) return route.fulfill( { status: 204 } );
			const js = { '/wp.js': WP, '/header.js': HEADER, '/received.js': read( 'js/order-received.js' ), '/meter.js': 'export const reveal = () => {}; export const strength = () => {};' }[ new URL( request.url() ).pathname ];
			return js ? route.fulfill( { contentType: 'text/javascript', body: js } ) : route.fulfill( { contentType: 'text/html; charset=utf-8', body: `<!doctype html>${ PARTS }<script type="importmap">{"imports":{"@wordpress/interactivity":"/wp.js","mizzey-theme/password-meter":"/meter.js"}}</script><div data-received><form data-received-form method="post" action="/order/"><button class="mizzey-button" id="show">Show order</button><template data-received-busy><span class="mizzey-loader" role="img" aria-label="Checking">...</span></template><div data-received-offline="Not reached" hidden><p class="mizzey-offline__text"></p></div></form></div><script type="module" src="/header.js"></script><script type="module" src="/received.js"></script>` } );
		} );
		await tab.goto( ORIGIN );
		const told = () => tab.evaluate( () => { const b = document.querySelector( '#show' ); return [ b.getAttribute( 'aria-busy' ), b.querySelector( '.mizzey-loader' )?.getAttribute( 'aria-label' ) ?? b.textContent, b.offsetWidth ]; } );
		const [ , , wide ] = await told();
		// Pressed for real: the button is drawn smaller under the press while its width is read.
		await tab.evaluate( () => document.addEventListener( 'click', () => { const b = document.querySelector( '#show' ); window.drawn = b.getBoundingClientRect().width / b.offsetWidth; }, true ) );
		const middle = await tab.locator( '#show' ).boundingBox();
		await tab.mouse.move( middle.x + middle.width / 2, middle.y + middle.height / 2 );
		await tab.mouse.down();
		await tab.waitForTimeout( 200 );
		await tab.mouse.up();
		assert.ok( await tab.evaluate( () => window.drawn < 0.99 ), `${ engine }: it was drawn pressed` );
		assert.deepEqual( await told(), [ 'true', 'Checking', wide ], `${ engine }: the wait has its word` );
		while ( ! answer ) await tab.waitForTimeout( 10 );
		answer();
		await tab.waitForFunction( () => ! document.querySelector( '[data-received-offline]' ).hidden );
		assert.deepEqual( await told(), [ null, 'Show order', wide ], `${ engine }: the words are back` );
		// Answered by another page: the button keeps its loader while that page comes, and has its words back when the
		// browser shows this one again.
		elsewhere = true;
		const left = tab.waitForResponse( ( response ) => 204 === response.status() );
		await tab.locator( '#show' ).click();
		await left;
		assert.deepEqual( await told(), [ 'true', 'Checking', wide ], `${ engine }: it waits while the other page comes` );
		await tab.evaluate( () => dispatchEvent( new PageTransitionEvent( 'pageshow', { persisted: true } ) ) );
		assert.deepEqual( await told(), [ null, 'Show order', wide ], `${ engine }: back from the browser's cache, the words are back` );
		assert.equal( await tab.locator( 'form' ).getAttribute( 'aria-busy' ), null, `${ engine }: and the form can be sent again` );
		checks += 6;
		await browser.close();
	}
	console.log( `press-unit: ${ checks } checks passed` );
}

run().catch( ( error ) => { console.error( error.message ); process.exit( 1 ); } );
