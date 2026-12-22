/**
 * The press of the store (specs/071 FR-018 and FR-020; the owner's word of 22 December 2026), database free: the
 * header's own script (mizzey-theme/assets/js/header.js) on a page of its own, in Chromium and WebKit, with a mouse
 * and with touch. A press shows at once; a quick tap's press stays long enough to be seen and then goes; a scroll or a
 * cancelled press ends it at once; nothing stays pressed or ringed after a tap; a disabled control takes no press;
 * the filled pill of the account's section links goes to the pressed place, left to right and right to left.
 *
 * Run: node mizzey-site/tests/browser/press-unit.cjs
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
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
import { init } from '/header.js'; import { start } from '/js/going.js'; start( () => {} );
document.querySelector( 'nav' ).addEventListener( 'click', ( event ) => { if ( event.target.id === 'two' ) return; event.preventDefault(); document.documentElement.dataset.navigationState = 'loading'; } );
document.querySelector( '#link' ).addEventListener( 'click', ( event ) => event.preventDefault() );
window.seen = [];
new MutationObserver( () => { const on = document.querySelector( '.is-pressed' ); window.seen.push( [ on?.id || '', performance.now() ] ); } ).observe( document.body, { subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
addEventListener( 'pointerdown', () => { window.down = performance.now(); }, true );
window.ready = true;
</script></body></html>`;

// The header's script starts its press with its store; the rest of the store is not needed here.
const WP = 'export const store = () => ( { state: {}, actions: {} } ); export const getContext = () => ( {} ); export const getElement = () => ( {} ); export const withSyncEvent = ( f ) => f;';
const HEADER = `${ read( 'js/header.js' ) }\npressFeedback(); export const init = true;`;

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
					window.stop();
					return seen;
				} );
				assert.deepEqual( full, [ 'rgba(0, 0, 0, 0)', 'rgb(38, 59, 115)', 'rgb(38, 59, 115)', 'rgb(255, 255, 255)' ], `${ where }: a full load moves the look at once` );
				checks++;
				await context.close();
			}
		}
		// A form of the order received page says it waits as soon as it is sent, and has its words back when Mizzey
		// cannot be reached (FR-023).
		const tab = await browser.newPage();
		let answer;
		await tab.route( '**/*', async ( route ) => {
			const request = route.request();
			if ( request.method() === 'POST' ) {
				await new Promise( ( resolve ) => { answer = resolve; } );
				return route.abort();
			}
			const js = { '/received.js': read( 'js/order-received.js' ), '/meter.js': 'export const reveal = () => {}; export const strength = () => {};' }[ new URL( request.url() ).pathname ];
			return js ? route.fulfill( { contentType: 'text/javascript', body: js } ) : route.fulfill( { contentType: 'text/html; charset=utf-8', body: `<!doctype html><script type="importmap">{"imports":{"mizzey-theme/password-meter":"/meter.js"}}</script><div data-received><form data-received-form method="post" action="/order/"><button class="mizzey-button" id="show">Show order</button><template data-received-busy><span class="mizzey-loader" role="img" aria-label="Checking">...</span></template><div data-received-offline="Not reached" hidden><p class="mizzey-offline__text"></p></div></form></div><script type="module" src="/received.js"></script>` } );
		} );
		await tab.goto( ORIGIN );
		const told = () => tab.evaluate( () => { const b = document.querySelector( '#show' ); return [ b.getAttribute( 'aria-busy' ), b.querySelector( '.mizzey-loader' )?.getAttribute( 'aria-label' ) ?? b.textContent, Math.round( b.getBoundingClientRect().width ) ]; } );
		const [ , , wide ] = await told();
		assert.deepEqual( await tab.evaluate( () => { document.querySelector( '#show' ).click(); return [ document.querySelector( '#show' ).getAttribute( 'aria-busy' ), Math.round( document.querySelector( '#show' ).getBoundingClientRect().width ) ]; } ), [ 'true', wide ], `${ engine }: the button waits at once, its width kept` );
		assert.deepEqual( await told(), [ 'true', 'Checking', wide ], `${ engine }: the wait has its word` );
		while ( ! answer ) await tab.waitForTimeout( 10 );
		answer();
		await tab.waitForFunction( () => ! document.querySelector( '[data-received-offline]' ).hidden );
		assert.deepEqual( await told(), [ null, 'Show order', wide ], `${ engine }: the words are back` );
		checks += 3;
		await browser.close();
	}
	console.log( `press-unit: ${ checks } checks passed` );
}

run().catch( ( error ) => { console.error( error.message ); process.exit( 1 ); } );
