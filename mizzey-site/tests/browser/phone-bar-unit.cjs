/**
 * The phone's bottom bar on an iPhone (specs/088, faults A1 and A2; specs/071 FR-018): database free, in WebKit and
 * Chromium with touch at 390 wide, English and Arabic, and with reduced motion. The bar is the one inc/header.php
 * prints; the header's script, the phone's feel (haptics.js) and the store's own page layer run as on the site. An
 * iPhone's bar buttons carry a switch that gives the tick (haptics.js); window.mizzeyHaptics stands in for it.
 *
 * - After Categories, a tap on Wishlist leaves no ring on Categories; Escape from a keyboard does.
 * - Each page opened in place marks its own place in the bar, and only that one: there, back home, and with Back.
 *
 * Run: node mizzey-site/tests/browser/phone-bar-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const read = ( file ) => fs.readFileSync( path.join( THEME, 'assets', file ), 'utf8' );

const RENDER = `namespace MizzeySite\\Catalogue { class Collections { const TAXONOMY = 'c'; } }
namespace { $GLOBALS['mizzey_preview_locale'] = $argv[2]; $theme = $argv[1]; $at = $argv[3]; require $theme . '/tests/wp-shim.php';
function add_action(...$a) {} function add_filter(...$a) {} function is_front_page() { return 'home' === $GLOBALS['at']; } function is_tax(...$a) { return false; } function is_page(...$a) { return 'wishlist' === $GLOBALS['at']; } function get_permalink() { return '/wishlist/'; }
require $theme . '/inc/icons.php'; require $theme . '/inc/components.php'; require $theme . '/inc/header.php';
echo \\MizzeySite\\Theme\\Header\\tabbar(['home' => '/', 'logo' => ['id' => 0, 'alt' => 'Mizzey'], 'wishlist' => ['url' => '/wishlist/'], 'account' => ['name' => '', 'nameless' => false, 'url' => '/my-account/']]); }`;
const bar = ( lang, at ) => execFileSync( 'php', [ '-r', RENDER, '--', THEME, lang, at ], { encoding: 'utf8' } );

// The Interactivity API as far as the header and the page layer use it; a press on the bar runs its action.
const WP = `const stores = window.stores = {};
export const store = ( name, def = {} ) => ( stores[ name ] = { state: {}, actions: {}, callbacks: {}, ...def } );
export const getElement = () => ( { ref: document.querySelector( '.mizzey-header' ) } ); export const getContext = () => ( { cartLabels: {} } );
export const withSyncEvent = ( fn ) => fn; export const getConfig = () => ( {} );
export const privateApis = () => ( { getRegionRootFragment: ( el ) => el, toVdom: ( el ) => el, render() {}, batch: ( fn ) => fn(), populateServerData() {}, parseServerData: () => ( {} ), h() {}, cloneElement() {} } );`;
const LAYER = 'in-place-navigation';
const IMPORTS = { '@wordpress/interactivity': '/wp.js', [ LAYER ]: '/js/navigation/index.js' };
for ( const part of [ 'lifecycle', 'events', 'progress', 'swap', 'cache', 'prefetch', 'router' ] ) {
	IMPORTS[ `${ LAYER }/${ part }` ] = `/js/navigation/${ part }.js`;
}
for ( const name of [ 'going', 'header-lazy' ] ) {
	IMPORTS[ 'mizzey-theme/' + name ] = `/js/${ name }.js`;
}
// As inc/navigation.php prints it, as far as the header goes: it stays, and the tapped link has a class while its page loads.
const CONFIG = { region: 'main', persist: '.wp-site-blocks>header', pressed: 'is-pressed', wait: 300, progress: { class: 'navigation-loading' } };

const page = ( lang, at ) => `<!doctype html><html lang="${ lang }" dir="${ 'ar' === lang ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>${ at }</title>
${ [ 'tokens', 'base', 'components', 'header' ].map( ( name ) => `<link rel="stylesheet" href="/css/${ name }.css">` ).join( '' ) }<style>body{margin:0}main{min-height:900px}</style>
<script>window.mizzeyHaptics = { vibrate: null, hasSwitch: true };</script>
<script type="importmap">${ JSON.stringify( { imports: IMPORTS } ) }</script></head><body>
<div class="wp-site-blocks"><header><div class="mizzey-header"><p>Mizzey</p></div>${ bar( lang, at ) }
<section class="mizzey-categories" id="mizzey-categories" hidden tabindex="-1"><h2 class="mizzey-categories__title" tabindex="-1">Categories</h2><ul class="mizzey-categories__grid"><li><a class="mizzey-categories__item" href="/bags/">Bags</a></li></ul></section></header>
<main><h1 tabindex="-1">${ at }</h1></main></div>
<script type="application/json" id="wp-script-module-data-${ LAYER }">${ JSON.stringify( CONFIG ) }</script>
<script type="module" src="/js/navigation/index.js"></script><script type="module" src="/js/navigation/router.js"></script>
<script type="module">import '/js/header.js'; import '/js/haptics.js';
const { actions, callbacks } = window.stores[ 'mizzey/header' ]; callbacks.init();
document.querySelector( '.mizzey-tabbar__categories' ).addEventListener( 'click', () => actions.categoriesToggle() );
document.querySelector( '#mizzey-categories' ).addEventListener( 'keydown', ( event ) => actions.key( event ) );
window.ready = true;</script></body></html>`;

/** The places the bar shows as the current one, by their marks and by their colour; and who has a ring. */
const look = ( tab ) => tab.evaluate( () => {
	const name = ( el ) => [ ...el.classList ].find( ( c ) => c.startsWith( 'mizzey-tabbar__' ) && ! c.endsWith( '__item' ) )?.slice( 15 );
	const items = [ ...document.querySelectorAll( '.mizzey-tabbar__item' ) ];
	return {
		marked: items.filter( ( el ) => el.hasAttribute( 'aria-current' ) ).map( name ),
		dotted: items.filter( ( el ) => 'visible' === getComputedStyle( el.querySelector( '.mizzey-tabbar__dot' ) ).visibility ).map( name ),
		ringed: items.filter( ( el ) => 'none' !== getComputedStyle( el ).outlineStyle ).map( name ),
		switches: document.querySelectorAll( '.mizzey-tabbar .mizzey-touch-switch' ).length,
	};
} );

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	let failed = 0;
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failed++;
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	for ( const engine of [ 'webkit', 'chromium' ] ) {
		const browser = await loaded.pw[ engine ].launch( 'chromium' === engine ? loaded.launch : {} );
		for ( const [ lang, reducedMotion ] of [ [ 'en', 'no-preference' ], [ 'ar', 'no-preference' ], [ 'en', 'reduce' ] ] ) {
			const where = `[${ engine } 390 ${ lang }${ 'reduce' === reducedMotion ? ', reduced motion' : '' }]`;
			const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, reducedMotion } );
			const errors = [];
			let documents = 0;
			await context.route( '**/*', async ( route ) => {
				const { pathname } = new URL( route.request().url() );
				if ( '/wp.js' === pathname ) return route.fulfill( { contentType: 'text/javascript', body: WP } );
				if ( /^\/(js|css)\//.test( pathname ) ) return route.fulfill( { contentType: pathname.endsWith( '.css' ) ? 'text/css' : 'text/javascript', body: read( pathname ) } );
				const at = { '/': 'home', '/wishlist/': 'wishlist' }[ pathname ];
				if ( ! at ) return route.fulfill( { status: 404, body: '' } );
				'document' === route.request().resourceType() && documents++;
				// Long enough for the ring to be seen while the page is on its way.
				'wishlist' === at && await new Promise( ( done ) => setTimeout( done, 500 ) );
				return route.fulfill( { contentType: 'text/html; charset=utf-8', body: page( lang, at ) } );
			} );
			const tab = await context.newPage();
			tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await tab.goto( ORIGIN + '/' );
			await tab.waitForFunction( () => window.ready && 'ready' === document.documentElement.dataset.navigationState );
			const arrive = async ( at ) => {
				await tab.waitForFunction( ( title ) => title === document.title && 'ready' === document.documentElement.dataset.navigationState, at );
				await tab.waitForTimeout( 400 );
			};

			await check( `${ where } an iPhone's bar carries its switches and marks Home`, async () => {
				const { marked, dotted, switches } = await look( tab );
				assert.deepEqual( { marked, dotted, switches }, { marked: [ 'home' ], dotted: [ 'home' ], switches: 'reduce' === reducedMotion ? 0 : 4 } );
			} );
			await check( `${ where } A1: Categories opened, then Wishlist tapped: no ring on Categories`, async () => {
				await tab.tap( '.mizzey-tabbar__categories' );
				await tab.waitForTimeout( 100 );
				assert.equal( await tab.evaluate( () => document.activeElement.className ), 'mizzey-categories__title' );
				await tab.tap( '.mizzey-tabbar__wishlist' );
				await tab.waitForTimeout( 60 );
				assert.deepEqual( ( await look( tab ) ).ringed, [] );
				assert.equal( await tab.evaluate( () => document.getElementById( 'mizzey-categories' ).hidden ), true );
			} );
			await check( `${ where } A2: the Wishlist, opened in place, is the marked place`, async () => {
				await arrive( 'wishlist' );
				const { marked, dotted, ringed } = await look( tab );
				assert.deepEqual( { marked, dotted, ringed }, { marked: [ 'wishlist' ], dotted: [ 'wishlist' ], ringed: [] } );
			} );
			await check( `${ where } A2: Home, opened in place, is the marked place`, async () => {
				await tab.tap( '.mizzey-tabbar__home' );
				await arrive( 'home' );
				const { marked, dotted, ringed } = await look( tab );
				assert.deepEqual( { marked, dotted, ringed }, { marked: [ 'home' ], dotted: [ 'home' ], ringed: [] } );
			} );
			await check( `${ where } A2: Back marks the Wishlist again`, async () => {
				await tab.goBack();
				await arrive( 'wishlist' );
				const { marked, dotted } = await look( tab );
				assert.deepEqual( { marked, dotted }, { marked: [ 'wishlist' ], dotted: [ 'wishlist' ] } );
			} );
			await check( `${ where } A1: from a keyboard, Escape in Categories leaves the ring on its tab`, async () => {
				await tab.focus( '.mizzey-tabbar__categories' );
				await tab.keyboard.press( 'Enter' );
				await tab.waitForTimeout( 100 );
				await tab.keyboard.press( 'Escape' );
				assert.deepEqual( ( await look( tab ) ).ringed, [ 'categories' ] );
			} );
			await check( `${ where } every page came in place, with no error`, async () => {
				assert.deepEqual( { documents, errors }, { documents: 1, errors: [] } );
			} );
			await context.close();
		}
		await browser.close();
	}
	if ( failed ) {
		console.log( failed + ' failed' );
		process.exitCode = 1;
	}
} )();
