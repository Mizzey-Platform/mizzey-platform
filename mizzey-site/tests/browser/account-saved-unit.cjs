/**
 * Database-free checks of Saved for later's page inside My Account (specs/076 slice 5, FR-011 to FR-017; the
 * C1-Account-Saved board and C1-Motion-Moments 4.8) in a real browser: the page's own markup, printed by the theme's PHP
 * through _account-saved-server.php, with the theme's stylesheets, account-saved.js and the real header.js and
 * header-lazy.js on a made-up address. The server's answers are played here, each carrying the list the theme prints for
 * what is left, so no site and no database are touched. Every request off the page is refused.
 * Run: node mizzey-site/tests/browser/account-saved-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const read = ( ...parts ) => fs.readFileSync( path.join( THEME, 'assets', ...parts ) );
const CSS = [ 'tokens', 'base', 'components', 'header', 'account-hub', 'page', 'cart-page', 'cart-only', 'account-saved', 'navigation' ].map( ( name ) => read( 'css', name + '.css' ) ).join( '\n' );
// The Interactivity API as far as header.js and header-lazy.js use it.
const API = `const stores = window.stores = {};
export const store = ( name, def = {} ) => { const had = stores[ name ] || { state: {}, actions: {}, callbacks: {} }; stores[ name ] = { ...had, ...def, state: Object.assign( had.state, def.state || {} ) }; return stores[ name ]; };
export const getElement = () => ( { ref: document.querySelector( '.mizzey-header' ) } );
export const getContext = () => ( { rest: '${ ORIGIN }/wp-json/mizzey/v1/header', nonce: 'n', cartEmpty: 'Cart, empty', cartLabels: { other: 'Cart, %d items' } } );
export const withSyncEvent = ( fn ) => fn;
export const privateApis = () => new Proxy( {}, { get: () => () => {} } );`;
const FILES = { '/api.js': [ 'text/javascript', API ], '/picture.webp': [ 'image/webp', read( 'images', 'coming-soon-112.webp' ) ], '/assets/images/coming-soon-112.webp': [ 'image/webp', read( 'images', 'coming-soon-112.webp' ) ] };
const MODULES = { '@wordpress/interactivity': '/api.js' };
for ( const name of [ 'going', 'header', 'header-lazy', 'move-moment', 'toast', 'saved-refusal', 'account-saved' ] ) {
	FILES[ `/${ name }.js` ] = [ 'text/javascript', read( 'js', name + '.js' ) ];
	MODULES[ 'mizzey-theme/' + name ] = `/${ name }.js`;
}

for ( const [ name, code ] of [ [ 'in-place-navigation', 'export const config = window.placed ??= {}, read = ( v ) => v, router = {};' ], [ 'in-place-navigation/lifecycle', 'export const mountAll = () => {}, unmountAll = () => {};' ], [ 'in-place-navigation/events', 'export const emit = () => {};' ] ] ) {
	FILES[ `/${ name }.js` ] = [ 'text/javascript', code ];
	MODULES[ name ] = `/${ name }.js`;
}
FILES[ '/swap.js' ] = [ 'text/javascript', read( 'js', 'navigation', 'swap.js' ) ];

const printed = new Map();
/** What the theme prints (kept: each is one run of PHP). */
function server( what, lang, given ) {
	const key = JSON.stringify( [ what, lang, given ] );
	if ( ! printed.has( key ) ) {
		printed.set( key, JSON.parse( execFileSync( 'php', [ path.join( __dirname, '_account-saved-server.php' ), what, lang, JSON.stringify( given ) ], { encoding: 'utf8' } ) ).html );
	}
	return printed.get( key );
}
const listOf = ( lang, ids, kinds ) => server( 'page', lang, { count: ids.length, ids, kinds } );
const inside = ( html ) => html.slice( html.indexOf( '__page">' ) + 8, html.indexOf( '</div><div class="mizzey-cart__toasts-spot"' ) );

const document_ = ( lang, ids, kinds, cart, wished ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ CSS }
body{margin:0;background:#fff}main{max-inline-size:1272px;margin-inline:auto;padding:16px}.top{position:sticky;top:0;display:flex;justify-content:flex-end;padding:8px;background:#fff}</style>
<script type="importmap">${ JSON.stringify( { imports: MODULES } ) }</script>
<script>window.told = []; document.addEventListener( 'mizzey-cart-changed', ( e ) => told.push( { ...e.detail, at: performance.now() } ) );
window.wished = 0; document.addEventListener( 'mizzey-wishlist-changed', () => wished++ );
window.inPlaceNavigation = { push( fn ) { fn( { register( name, script ) { window.leavePage = script.mount( document.body ); } } ); } };</script></head><body>
<header class="mizzey-header top"><a class="mizzey-header__cart" href="/cart/" style="display:inline-flex;position:relative;inline-size:44px;block-size:44px"><span class="mizzey-count" aria-hidden="true"${ cart ? '' : ' hidden' }>${ cart }</span><span class="mizzey-header__cart-label"></span></a></header>
<div id="menu" hidden>${ server( 'menu', lang, { count: ids.length, wished } ) }</div>
<main class="mizzey-account">${ server( 'head', lang, {} ) }${ server( 'links', lang, { count: ids.length } ) }<div class="woocommerce-MyAccount-content">${ listOf( lang, ids, kinds ) }</div></main>
<script type="module">import '/header.js'; import '/account-saved.js'; window.stores[ 'mizzey/header' ].callbacks.init(); dispatchEvent( new Event( 'scroll' ) );
await import( 'mizzey-theme/header-lazy' ); await import( 'mizzey-theme/move-moment' ); setTimeout( () => { window.ready = true; }, 150 );</script></body></html>`;

/** The page with `ids` saved. `on` answers an action another way: ( { action, id, body } ) => { status, body, hold }. */
async function open( browser, { lang = 'en', width = 1440, ids = [ 1, 2, 3, 4, 5 ], kinds = [ '' ], cart = 2, wished = 0, on = () => null, reduced = false, context = {} } = {} ) {
	const made = await browser.newContext( { viewport: { width, height: 900 }, reducedMotion: reduced ? 'reduce' : 'no-preference', ...context } );
	const at = { ids: [ ...ids ], cart, wished, loads: 0, seen: [], errors: [] };
	const state = () => ( { html: inside( listOf( lang, at.ids, kinds ) ), count: at.cart, items: [], nonce: 'fresh-nonce', wishlistNonce: 'w', saved: at.ids.length, wished: at.wished } );
	await made.route( '**/*', async ( route ) => {
		const request = route.request();
		const url = new URL( request.url() );
		if ( url.origin !== ORIGIN ) return route.abort();
		const json = ( body, status = 200 ) => route.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
		if ( url.pathname === '/wp-json/mizzey/v1/saved' ) {
			at.seen.push( { path: url.pathname, method: request.method(), headers: request.headers() } );
			return json( { items: [], mizzey_page: state() } );
		}
		const asked = /^\/wp-json\/mizzey\/v1\/saved\/(\d+)\/(\w+)$/.exec( url.pathname );
		if ( asked ) {
			const [ , number, action ] = asked;
			const id = Number( number );
			const body = request.postDataJSON();
			at.seen.push( { path: url.pathname, action, id, body, headers: request.headers() } );
			const other = on( { action, id, body, at } );
			if ( other?.hold ) await new Promise( ( done ) => setTimeout( done, other.hold ) );
			if ( other?.status ) return json( other.body, other.status );
			if ( action === 'undo' ) at.ids = ids.filter( ( one ) => one === id || at.ids.includes( one ) );
			else if ( ! other?.rest ) at.ids = at.ids.filter( ( one ) => one !== id );
			if ( action === 'cart' ) at.cart++;
			if ( action === 'wishlist' && ! other?.kept ) at.wished++;
			return json( { message: { cart: 'Moved to your cart', remove: 'Removed from Saved for later', undo: 'Back in Saved for later', wishlist: 'Moved to your wishlist' }[ action ], token: 'tok-' + id, note: '', ...other?.body, mizzey_page: state() } );
		}
		if ( url.pathname.startsWith( '/wp-json/' ) ) return json( {} );
		if ( FILES[ url.pathname ] ) return route.fulfill( { status: 200, contentType: FILES[ url.pathname ][ 0 ], body: FILES[ url.pathname ][ 1 ] } );
		if ( request.isNavigationRequest() ) {
			at.loads++;
			return route.fulfill( { status: 200, contentType: 'text/html', body: document_( lang, at.ids, kinds, at.cart, at.wished ) } );
		}
		return route.fulfill( { status: 404, body: '' } );
	} );
	const tab = await made.newPage();
	tab.on( 'pageerror', ( error ) => at.errors.push( String( error ) ) );
	tab.on( 'console', ( line ) => line.type() === 'error' && ! /status of 4\d\d/.test( line.text() ) && at.errors.push( line.text() ) );
	await tab.goto( ORIGIN + '/my-account/saved/' );
	await tab.waitForFunction( () => window.ready, null, { timeout: 15000 } ).catch( () => assert.fail( 'the page never got ready: ' + at.errors.join( '; ' ) ) );
	return { tab, at, close: () => made.close() };
}

const row = ( id ) => `[data-saved="${ id }"]`;
const ringOf = ( tab ) => tab.evaluate( () => ( document.activeElement === document.body ? 'none' : getComputedStyle( document.activeElement ).outlineStyle ) );
/** The four numbers: the lid, the pill, the menu and the cart's. */
const numbers = ( tab ) => tab.evaluate( () => [ '.mizzey-saved__count', '.mizzey-account-nav__links [data-saved-way] bdi', '#menu [data-saved-way] bdi', '.mizzey-header__cart .mizzey-count' ].map( ( at ) => document.querySelector( at )?.textContent.replace( /\D/g, '' ) ?? '' ) );
/** The Wishlist's line in the header's menu: the number seen, and the words heard. */
const heart = ( tab ) => tab.evaluate( () => { const hint = document.querySelector( '#menu .mizzey-icon--heart ~ .mizzey-header__account-hint' ); return [ '[aria-hidden="true"]', '.mizzey-visually-hidden' ].map( ( at ) => hint?.querySelector( at )?.textContent ?? '' ); } );
const order = ( tab ) => tab.evaluate( () => [ ...document.querySelectorAll( '.mizzey-saved__list > li' ) ].map( ( li ) => ( li.matches( '.is-moved' ) ? 'moved' : li.inert ? 'going' : Number( li.dataset.saved ) ) ) );
const settled = ( tab ) => tab.waitForFunction( () => ! document.querySelector( '.is-moving, .is-flown, .is-leaving, .mizzey-wishlist__flight' ) );
/** Each button of the list at rest: the colour it is filled with, once every press and its colours are over. */
const fills = async ( tab ) => {
	await tab.mouse.move( 1, 1 );
	await tab.waitForTimeout( 700 );
	return tab.evaluate( () => [ ...document.querySelectorAll( '[data-saved] button:not(.mizzey-cart__step)' ) ].map( ( el ) => el.closest( '[data-saved]' ).dataset.saved + ' ' + el.value + ' ' + getComputedStyle( el ).backgroundColor + ' ' + getComputedStyle( el ).scale + ' ' + getComputedStyle( el ).transform ) );
};
const near = ( got, want, label, by = 1 ) => assert.ok( Math.abs( got - want ) <= by, `${ label }: ${ got }, drawn ${ want }` );
const boxes = ( tab, at ) => tab.evaluate( ( one ) => [ ...document.querySelectorAll( one ) ].filter( ( el ) => el.getClientRects().length ).map( ( el ) => { const r = el.getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height }; } ), at );

( async () => {
	if ( process.env.MIZZEY_BROWSER_TESTS !== '1' ) {
		console.log( 'SKIP: set MIZZEY_BROWSER_TESTS=1' );
		return;
	}
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	const only = process.argv[ 2 ];
	const check = async ( name, run ) => {
		if ( only && ! name.includes( only ) ) return;
		try {
			await run();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n  ' + String( error.message ).split( '\n' ).slice( 0, 12 ).join( '\n  ' ) );
		}
	};
	const browser = await loaded.pw.chromium.launch( loaded.launch );

	// FR-013: the placeholder stands where the page will, so nothing jumps when it lands. The theme's own shape, built by
	// the page layer's own skeleton().
	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const width of [ 390, 768, 1100, 1440 ] ) {
			// Cards with a line of options, cards without one, and a list whose fifth card alone has it.
			for ( const [ count, kinds, how ] of [ [ 0, [ '' ], '' ], [ 5, [ '' ], ', with options' ], [ 5, [ 'plain' ], ', no options' ], [ 5, [ 'plain', 'plain', 'plain', 'plain', '' ], ', one with options' ], [ 12, [ '' ], '' ] ] ) {
				await check( `FR-013 ${ lang } ${ width }: the placeholder stands within 4 px of the page with ${ count } saved${ how }, from a section and from anywhere else`, async () => {
					const { tab, at, close } = await open( browser, { lang, width, kinds, ids: Array.from( { length: count }, ( _, i ) => i + 1 ) } );
					const look = server( 'look', lang, { count, kinds } );
					if ( count ) assert.equal( ( await boxes( tab, '.mizzey-saved__logo' ) ).length, 1, 'the page draws the logo over its cards' );
					const parts = ( ...names ) => names.map( ( name ) => '.mizzey-nav-skeleton__' + name ).join( ', ' );
					const real = await boxes( tab, count ? '.mizzey-saved__summary, .mizzey-saved__box, .mizzey-saved__row, .mizzey-saved__row .mizzey-saved__image' : '.mizzey-wishlist__empty' );
					const [ row ] = await boxes( tab, '.mizzey-account-nav__links' );
					const under = real[ 0 ].y - row.y - row.h;
					near( under, width < 1024 ? 16 : 76, 'the lid or the empty card under the links (the breadcrumb 16 from both, on a computer)' );
					const drawn = async () => {
						await tab.evaluate( async ( given ) => {
							Object.assign( window.placed ??= {}, { region: 'main', progress: { class: 'mizzey-nav', ...given } } );
							( await import( '/swap.js' ) ).skeleton( location.origin + '/my-account/saved/' );
						}, look );
						return boxes( tab, count ? parts( 'lid', 'saved-box', 'saved-card', 'saved-card > .mizzey-nav-skeleton__picture' ) : parts( 'blank' ) );
					};
					// From another section the head and the links stay, and only the panel under them is covered.
					const panel = await drawn();
					assert.equal( await tab.locator( '.mizzey-nav-skeleton--panel' ).count(), 1, 'the head and the links stay' );
					assert.equal( panel.length, real.length, 'as many cards as show' );
					real.forEach( ( one, i ) => [ 'x', 'y', 'w', 'h' ].forEach( ( side ) => near( panel[ i ][ side ], one[ side ], `part ${ i } ${ side }`, side === 'x' || side === 'w' ? 1.5 : 4 ) ) );
					// From a page that is not the account's, the whole of it is drawn.
					await tab.evaluate( () => { document.querySelector( 'main' ).innerHTML = '<p>Another page.</p>'; } );
					const whole = await drawn();
					// The links stand in the account's card on a computer: this page prints them without it.
					const [ links ] = await boxes( tab, parts( width < 1024 ? 'pills' : 'account-nav' ) );
					const column = await tab.locator( '.mizzey-nav-skeleton' ).evaluate( ( el ) => { const look = getComputedStyle( el ); return el.clientWidth - parseFloat( look.paddingInlineStart ) - parseFloat( look.paddingInlineEnd ); } );
					near( whole[ 0 ].y - links.y - links.h, under, 'the same place under the links on the whole page', 1.5 );
					near( whole[ 0 ].w, column, 'the whole column on the whole page', 1.5 );
					assert.deepEqual( at.errors, [] );
					await close();
				} );
			}
		}
	}

	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const [ width, columns, folded ] of [ [ 390, 1, 4 ], [ 768, 3, 3 ], [ 1100, 3, 3 ], [ 1440, 4, 4 ] ] ) {
			await check( `FR-012 ${ lang } ${ width }: the box always open, ${ columns } in a row, every card state, folded at 12 with Show all`, async () => {
				const twelve = Array.from( { length: 12 }, ( _, i ) => i + 1 );
				const { tab, at, close } = await open( browser, { lang, width, ids: twelve, kinds: [ '', 'dropped', 'rose', 'gone', 'sold', 'back' ] } );
				const cards = await boxes( tab, '.mizzey-saved__row' );
				assert.equal( cards.length, folded, 'cards shown while folded' );
				assert.equal( cards.filter( ( one ) => Math.abs( one.y - cards[ 0 ].y ) < 2 ).length, columns, 'cards in the first row' );
				assert.ok( cards.every( ( one ) => Math.abs( one.w - cards[ 0 ].w ) < 1 ), 'equal cards' );
				const [ lid ] = await boxes( tab, '.mizzey-saved__summary' );
				const [ main ] = await boxes( tab, '.mizzey-account-saved' );
				near( lid.w, main.w, 'the lid fills the column' );
				if ( width === 1440 ) near( lid.w, 1272, 'the column' );
				near( lid.h, width < 768 ? 62 : 72, 'the lid', 3 );
				const [ box ] = await boxes( tab, '.mizzey-saved__box' );
				near( box.y - lid.y - lid.h, 10, 'the box under the lid' );
				assert.equal( await tab.locator( '.mizzey-saved__chevron, .mizzey-saved__aside' ).count(), 0 );
				assert.equal( await tab.evaluate( () => getComputedStyle( document.querySelector( '.mizzey-saved' ), '::after' ).content ), 'none', 'no closed strip under the open lid' );
				await tab.click( '.mizzey-saved__more' );
				assert.equal( ( await boxes( tab, '.mizzey-saved__row' ) ).length, 12 );
				assert.equal( await tab.getAttribute( '.mizzey-saved__more', 'aria-expanded' ), 'true' );
				assert.ok( await tab.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'no sideways scroll' );
				await tab.click( '.mizzey-saved__more' );
				assert.equal( ( await boxes( tab, '.mizzey-saved__row' ) ).length, folded );
				assert.deepEqual( at.errors, [] );
				await close();
			} );
		}
		await check( `FR-012 ${ lang }: nothing saved is one card, its picture 96, the pill staying without a number`, async () => {
			const { tab, close } = await open( browser, { lang, ids: [] } );
			assert.equal( await tab.locator( '.mizzey-saved' ).count(), 0 );
			const [ picture ] = await boxes( tab, '.mizzey-account-saved__picture' );
			assert.deepEqual( [ picture.w, picture.h ], [ 96, 96 ] );
			assert.equal( await tab.locator( '.mizzey-account-nav__links [data-saved-way]' ).isVisible(), true );
			assert.equal( ( await numbers( tab ) )[ 1 ], '' );
			await close();
		} );
	}

	for ( const width of [ 390, 1440 ] ) {
		await check( `FR-012 ${ width }: Move to cart flies, the four numbers change at the landing, then the place says what moved and nothing closes up`, async () => {
			const { tab, at, close } = await open( browser, { width } );
			assert.deepEqual( await numbers( tab ), [ '5', '5', '5', '2' ] );
			await tab.evaluate( () => {
				window.steps = [];
				const start = performance.now();
				const look = () => {
					const now = JSON.stringify( [ document.querySelector( '.mizzey-saved__count' )?.textContent, document.querySelector( '.mizzey-account-nav__links [data-saved-way] bdi' ).textContent, document.querySelector( '#menu [data-saved-way] bdi' ).textContent, document.querySelector( '.mizzey-header__cart .mizzey-count' ).textContent, !! document.querySelector( '.is-moved' ) ] );
					if ( steps.at( -1 )?.now !== now ) steps.push( { now, at: performance.now() - start } );
					requestAnimationFrame( look );
				};
				look();
			} );
			const before = await boxes( tab, row( 3 ) );
			await tab.click( row( 2 ) + ' .mizzey-saved__cart' );
			await tab.waitForSelector( '.mizzey-wishlist__flight', { state: 'attached' } );
			await tab.waitForSelector( '.is-moved' );
			assert.deepEqual( await numbers( tab ), [ '4', '4', '4', '3' ] );
			// The place is there a frame before it is noted.
			await tab.waitForFunction( () => steps.some( ( one ) => JSON.parse( one.now )[ 4 ] ) );
			const steps = await tab.evaluate( () => steps );
			const both = steps.find( ( one ) => /4/.test( JSON.parse( one.now )[ 0 ] ) );
			const place = steps.find( ( one ) => JSON.parse( one.now )[ 4 ] );
			assert.deepEqual( JSON.parse( steps.filter( ( one ) => one.at < place.at ).at( -1 ).now ).slice( 1, 4 ), [ '4', '4', '3' ], 'the numbers are in before the place' );
			assert.ok( place.at - both.at > 120, 'the place comes after the landing: ' + JSON.stringify( steps ) );
			assert.deepEqual( await order( tab ), [ 1, 'moved', 3, 4, 5 ] );
			assert.match( await tab.textContent( '.is-moved' ), /Moved to your cart.*2.*View cart/s );
			const after = await boxes( tab, row( 3 ) );
			near( after[ 0 ].x, before[ 0 ].x, 'the next card stays' );
			width === 1440 && near( after[ 0 ].y, before[ 0 ].y, 'the next card stays' );
			assert.equal( await tab.locator( '.mizzey-cart-toasts > *' ).count(), 0, 'no notice' );
			assert.equal( await tab.evaluate( () => document.activeElement.className ), 'mizzey-wishlist__moved' );
			assert.equal( await ringOf( tab ), 'none' );
			const [ sent ] = at.seen;
			assert.match( sent.body.request, /^[0-9a-f]{36}$/ );
			assert.equal( sent.headers[ 'x-mizzey-cart' ], 'account' );
			assert.equal( sent.headers[ 'x-mizzey-nonce' ], 'nonce-woocommerce-cart' );
			assert.equal( ( await tab.evaluate( () => told ) ).length, 1, 'told once' );
			assert.equal( at.loads, 1, 'no page load' );
			assert.deepEqual( at.errors, [] );
			await close();
		} );
	}

	for ( const [ lang, width, gap ] of [ [ 'en', 390, 16 ], [ 'ar', 390, 16 ], [ 'en', 1440, 24 ] ] ) await check( `FR-012 ${ lang } ${ width }: two moves at once each keep their place, the numbers never go back, and the last leaves the empty card ${ gap } under them`, async () => {
		const { tab, at, close } = await open( browser, { lang, width, ids: [ 1, 2 ], on: ( { id } ) => ( { hold: id === 1 ? 300 : 0 } ) } );
		await tab.click( row( 1 ) + ' .mizzey-saved__cart' );
		await tab.click( row( 2 ) + ' .mizzey-saved__cart' );
		await tab.waitForFunction( () => document.querySelectorAll( '.is-moved' ).length === 2 );
		await tab.waitForSelector( '.mizzey-saved + .mizzey-wishlist .mizzey-wishlist__empty' );
		assert.deepEqual( await numbers( tab ), [ '', '', '', '4' ] );
		assert.equal( await tab.locator( 'h1' ).count(), 1, 'one title' );
		assert.equal( await tab.locator( '.mizzey-saved__kept' ).isVisible(), false );
		await settled( tab );
		const [ box ] = await boxes( tab, '.mizzey-saved__box' );
		const [ empty ] = await boxes( tab, '.mizzey-wishlist__empty' );
		near( empty.y - box.y - box.h, gap, 'the empty card under the box' );
		if ( width === 390 ) {
			const [ links ] = await boxes( tab, '.mizzey-account-nav__links' );
			const [ lid ] = await boxes( tab, '.mizzey-saved__summary' );
			near( empty.y - box.y - box.h, lid.y - links.y - links.h, 'the gap between the other blocks of this page' );
		}
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	await check( 'FR-012: part of it moved, the card stays with what is left and says so', async () => {
		const { tab, close } = await open( browser, { on: () => ( { rest: true, body: { message: '2 moved, 1 left' } } ) } );
		await tab.click( row( 1 ) + ' .mizzey-saved__cart' );
		await tab.waitForFunction( () => document.querySelector( '[data-cart-status]' ).textContent === '2 moved, 1 left' );
		await settled( tab );
		assert.deepEqual( await order( tab ), [ 1, 2, 3, 4, 5 ] );
		assert.equal( await tab.locator( row( 1 ) + ' .mizzey-saved__cart' ).getAttribute( 'aria-disabled' ), null );
		await close();
	} );

	for ( const keyboard of [ false, true ] ) {
		await check( `FR-012: Remove closes the place and Undo opens it where it was (${ keyboard ? 'keyboard' : 'pointer' })`, async () => {
			// Another tab saves to the Wishlist meanwhile: each answer carries the number of then.
			const { tab, at, close } = await open( browser, { wished: 3, on: ( { action, at: now } ) => { now.wished = action === 'undo' ? 4 : 2; } } );
			assert.deepEqual( await heart( tab ), [ '3', ', 3 saved items' ] );
			const press = async ( to ) => ( keyboard ? ( await tab.focus( to ), await tab.keyboard.press( 'Enter' ) ) : tab.click( to ) );
			await press( row( 2 ) + ' .mizzey-saved__remove' );
			const undo = '.mizzey-cart-toasts .mizzey-notice__action';
			await tab.waitForSelector( undo );
			await settled( tab );
			assert.deepEqual( await order( tab ), [ 1, 3, 4, 5 ] );
			assert.deepEqual( await numbers( tab ), [ '4', '4', '4', '2' ] );
			assert.deepEqual( await heart( tab ), [ '2', ', 2 saved items' ], 'the Wishlist number the server gave with Remove' );
			assert.equal( await tab.evaluate( ( to ) => document.activeElement === document.querySelector( to ), undo ), keyboard, 'focus on Undo from the keyboard only' );
			await press( undo );
			await tab.waitForSelector( row( 2 ) );
			await settled( tab );
			assert.deepEqual( await order( tab ), [ 1, 2, 3, 4, 5 ] );
			assert.deepEqual( await numbers( tab ), [ '5', '5', '5', '2' ] );
			assert.deepEqual( await heart( tab ), [ '4', ', 4 saved items' ], 'the Wishlist number the server gave with Undo' );
			assert.equal( at.seen[ 1 ].body.token, 'tok-2' );
			assert.equal( at.seen[ 1 ].headers[ 'x-mizzey-nonce' ], 'fresh-nonce', 'the nonce of now' );
			if ( keyboard ) assert.equal( await tab.evaluate( () => document.activeElement.closest( '[data-saved]' )?.dataset.saved ), '2' );
			assert.deepEqual( at.errors, [] );
			await close();
		} );
	}

	await check( 'FR-012: removing the last one leaves the empty card, and Undo brings the box back', async () => {
		const { tab, at, close } = await open( browser, { ids: [ 1 ] } );
		await tab.click( row( 1 ) + ' .mizzey-saved__remove' );
		await tab.waitForSelector( '.mizzey-wishlist__empty' );
		assert.equal( await tab.locator( '.mizzey-saved' ).count(), 0 );
		assert.equal( await ringOf( tab ), 'none' );
		await tab.click( '.mizzey-cart-toasts .mizzey-notice__action' );
		await tab.waitForSelector( row( 1 ) );
		assert.equal( await tab.locator( '.mizzey-wishlist__empty' ).count(), 0 );
		assert.deepEqual( await numbers( tab ), [ '1', '1', '1', '2' ] );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	await check( 'FR-012: Move to Wishlist closes the place, tells the heart and says so', async () => {
		const { tab, at, close } = await open( browser );
		await tab.focus( row( 2 ) + ' .mizzey-saved__wishlist' );
		await tab.keyboard.press( 'Enter' );
		await tab.waitForSelector( '.mizzey-cart-toasts .mizzey-notice' );
		await settled( tab );
		assert.deepEqual( await order( tab ), [ 1, 3, 4, 5 ] );
		assert.equal( await tab.evaluate( () => wished ), 1 );
		assert.equal( await tab.evaluate( () => document.activeElement.closest( '[data-saved]' )?.dataset.saved ), '3', 'the next card' );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	for ( const lang of [ 'en', 'ar' ] ) await check( `FR-011 ${ lang }: Move to Wishlist moves the Wishlist's number in the header's menu with Saved's, to what the server says`, async () => {
		const { tab, at, close } = await open( browser, { lang, on: ( { id } ) => ( id === 3 ? { kept: true, body: {} } : null ) } );
		const heard = ( n ) => /<span[^>]*visually-hidden[^>]*>([^<]*)</.exec( server( 'menu', lang, { count: 0, wished: n } ).split( 'mizzey-icon--heart' )[ 1 ] )[ 1 ];
		assert.deepEqual( await heart( tab ), [ '', '' ], 'nothing on the Wishlist, no number' );
		// Every number that is on screen together: Saved's in the menu never moves without the Wishlist's.
		await tab.evaluate( () => {
			window.pairs = [];
			const look = () => { const pair = [ '[data-saved-way] bdi', '.mizzey-icon--heart ~ .mizzey-header__account-hint [aria-hidden="true"]' ].map( ( one ) => document.querySelector( '#menu ' + one )?.textContent ?? '' ).join( '/' ); if ( pairs.at( -1 ) !== pair ) pairs.push( pair ); requestAnimationFrame( look ); };
			look();
		} );
		for ( const [ id, left, wished ] of [ [ 2, '4', 1 ], [ 3, '3', 1 ], [ 4, '2', 2 ] ] ) {
			await tab.click( row( id ) + ' .mizzey-saved__wishlist' );
			await tab.waitForFunction( ( one ) => ! document.querySelector( one ), row( id ) );
			await settled( tab );
			assert.equal( ( await numbers( tab ) )[ 2 ], left );
			assert.deepEqual( await heart( tab ), [ String( wished ), heard( wished ) ], id === 3 ? 'already on the Wishlist: the number stays' : 'one more' );
		}
		assert.deepEqual( await tab.evaluate( () => pairs ), [ '5/', '4/1', '3/1', '2/2' ] );
		assert.equal( at.loads, 1 );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	await check( 'FR-011: the state that goes with every answer of this page carries the number on the Wishlist, the cart page\'s does not', async () => {
		assert.equal( server( 'state', 'en', { wished: 3 } ).wished, 3 );
		assert.equal( server( 'state', 'en', { wished: 0 } ).wished, 0 );
		assert.equal( 'wished' in server( 'state', 'en', { wished: 3, place: 'cart' } ), false );
	} );

	for ( const width of [ 390, 1440 ] ) for ( const action of [ 'cart', 'remove', 'wishlist' ] ) await check( `FR-012 ${ width }: after a refused ${ action } every button is at rest again`, async () => {
		const { tab, at, close } = await open( browser, { width, on: () => ( { status: 409, body: { code: 'refused', message: 'Not now.' } } ) } );
		const rest = await fills( tab );
		await tab.click( row( 2 ) + ' .mizzey-saved__' + action );
		await tab.waitForSelector( row( 2 ) + ' .mizzey-cart__error' );
		assert.deepEqual( await fills( tab ), rest );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	for ( const [ lang, width ] of [ [ 'en', 390 ], [ 'ar', 390 ], [ 'en', 1440 ], [ 'ar', 1440 ] ] ) await check( `FR-012 ${ lang } ${ width }: the 180 days line stands 28 under the box here, 12 on the cart`, async () => {
		const { tab, close } = await open( browser, { lang, width } );
		// The words themselves, not the paragraph with its padding.
		const under = () => tab.evaluate( () => { const words = document.createRange(); words.selectNodeContents( document.querySelector( '.mizzey-saved__kept' ) ); const line = document.querySelector( '.mizzey-saved__kept' ); const high = parseFloat( getComputedStyle( line ).lineHeight ); const text = words.getBoundingClientRect(); return text.y + text.height / 2 - high / 2 - document.querySelector( '.mizzey-saved__box' ).getBoundingClientRect().bottom; } );
		near( await under(), 28, 'on this page' );
		await tab.evaluate( ( html ) => { document.querySelector( 'main' ).innerHTML = '<div class="mizzey-cart">' + html + '</div>'; document.querySelector( 'main details' )?.setAttribute( 'open', '' ); }, server( 'cart', lang, { count: 5 } ) );
		near( await under(), 12, 'on the cart' );
		await close();
	} );

	for ( const lang of [ 'en', 'ar' ] ) await check( `FR-011 ${ lang }: the breadcrumb's stroke leans as the board's "/" in both directions`, async () => {
		const { tab, close } = await open( browser, { lang } );
		const [ stroke ] = await boxes( tab, '.mizzey-account__crumbs > [aria-hidden="true"]' );
		assert.ok( stroke.w > 2 && stroke.h > 8, 'the stroke is drawn' );
		// Read from the pixels: the ink of the top third is right of the ink of the bottom third in "/", left of it in a backslash.
		const shot = ( await tab.screenshot( { clip: { x: stroke.x - 1, y: stroke.y, width: stroke.w + 2, height: stroke.h } } ) ).toString( 'base64' );
		const lean = await tab.evaluate( async ( data ) => {
			const picture = new Image();
			picture.src = 'data:image/png;base64,' + data;
			await picture.decode();
			const canvas = Object.assign( document.createElement( 'canvas' ), { width: picture.width, height: picture.height } );
			const ink = canvas.getContext( '2d' );
			ink.drawImage( picture, 0, 0 );
			const { data: px, width, height } = ink.getImageData( 0, 0, canvas.width, canvas.height );
			const rows = [];
			for ( let y = 0; y < height; y++ ) {
				let sum = 0, at = 0;
				for ( let x = 0; x < width; x++ ) { const dark = 255 - px[ ( y * width + x ) * 4 ]; if ( dark > 40 ) { sum += dark; at += dark * x; } }
				if ( sum ) rows.push( at / sum );
			}
			const third = Math.floor( rows.length / 3 );
			const mean = ( list ) => list.reduce( ( a, b ) => a + b, 0 ) / list.length;
			return mean( rows.slice( 0, third ) ) - mean( rows.slice( -third ) );
		}, shot );
		assert.ok( lean > 1, `the stroke leans ${ lean } px to the right at its top` );
		await close();
	} );

	await check( 'FR-012: a refused move settles, keeps the card, offers the stepper, and sends the quantity chosen', async () => {
		let first = true;
		const { tab, at, close } = await open( browser, { on: () => ( first ? ( first = false, { status: 409, body: { code: 'quantity', message: 'Only a smaller quantity is available.' } } ) : null ) } );
		await tab.click( row( 1 ) + ' .mizzey-saved__cart' );
		await tab.waitForSelector( row( 1 ) + ' .mizzey-saved__stepper' );
		assert.match( await tab.textContent( row( 1 ) + ' .mizzey-cart__error' ), /Only a smaller quantity/ );
		assert.deepEqual( await numbers( tab ), [ '5', '5', '5', '2' ] );
		assert.equal( ( await tab.evaluate( () => told ) ).length, 0 );
		await tab.click( row( 1 ) + ' .mizzey-cart__less' );
		await tab.click( row( 1 ) + ' .mizzey-saved__cart' );
		await tab.waitForSelector( '.is-moved' );
		assert.equal( at.seen[ 1 ].body.quantity, 2 );
		assert.notEqual( at.seen[ 1 ].body.request, at.seen[ 0 ].body.request );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	await check( 'FR-012: a save gone meanwhile leaves the list with the sentence over it', async () => {
		const { tab, at, close } = await open( browser, { on: ( { id, at: now } ) => ( now.ids = now.ids.filter( ( one ) => one !== id ), { status: 404, body: { code: 'gone', message: 'This item is no longer saved.' } } ) } );
		await tab.click( row( 2 ) + ' .mizzey-saved__cart' );
		await tab.waitForSelector( '.mizzey-cart__error' );
		await settled( tab );
		assert.deepEqual( await order( tab ), [ 1, 3, 4, 5 ] );
		assert.match( await tab.textContent( '.mizzey-saved > .mizzey-cart__error' ), /no longer saved/ );
		assert.deepEqual( at.errors, [] );
		await close();
	} );

	await check( 'FR-013: a stale nonce reloads the page once, never in a loop', async () => {
		const { tab, at, close } = await open( browser, { on: () => ( { status: 403, body: { code: 'mizzey_saved_refused', message: 'Please reload the page and try again.' } } ) } );
		await tab.click( row( 1 ) + ' .mizzey-saved__remove' );
		await tab.waitForTimeout( 800 );
		await tab.waitForFunction( () => window.ready );
		assert.equal( at.loads, 2 );
		await tab.click( row( 1 ) + ' .mizzey-saved__remove' );
		await tab.waitForSelector( row( 1 ) + ' .mizzey-cart__error' );
		assert.equal( at.loads, 2 );
		await close();
	} );

	await check( 'FR-016: a change in the mini cart over the page is read again, quietly, and the page left hears nothing more', async () => {
		const { tab, at, close } = await open( browser );
		at.ids = [ 1, 3, 4, 5, 6 ];
		await tab.evaluate( () => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: 3 } } ) ) );
		await tab.waitForSelector( row( 6 ) );
		await settled( tab );
		assert.deepEqual( await order( tab ), [ 1, 3, 4, 5, 6 ] );
		assert.equal( at.seen.length, 1 );
		assert.equal( at.seen[ 0 ].headers[ 'x-mizzey-mini' ], '1', 'a glance: it writes nothing' );
		await tab.evaluate( () => { leavePage(); document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: 4 } } ) ); } );
		await tab.waitForTimeout( 400 );
		assert.equal( at.seen.length, 1 );
		await close();
	} );

	await check( 'FR-012 reduced motion: nothing travels, the moved place and the numbers are there at once with a fade', async () => {
		const { tab, at, close } = await open( browser, { reduced: true } );
		await tab.evaluate( () => { window.moves = []; const was = Element.prototype.animate; Element.prototype.animate = function( frames, how ) { moves.push( [ JSON.stringify( frames ), how.duration ] ); return was.call( this, frames, how ); }; } );
		await tab.click( row( 2 ) + ' .mizzey-saved__cart' );
		await tab.waitForSelector( '.is-moved' );
		await tab.click( row( 3 ) + ' .mizzey-saved__remove' );
		await tab.waitForFunction( () => ! document.querySelector( '[data-saved="3"]' ) );
		const moves = await tab.evaluate( () => moves );
		assert.ok( moves.length >= 2 && moves.every( ( [ frames, time ] ) => /^\{"opacity"/.test( frames ) && time === 200 ), JSON.stringify( moves ) );
		assert.deepEqual( await numbers( tab ), [ '3', '3', '3', '3' ] );
		assert.deepEqual( at.errors, [] );
		await close();
	} );
	await browser.close();

	const safari = await loaded.pw.webkit.launch().catch( () => null );
	if ( ! safari ) {
		console.log( 'SKIP: WebKit was not found.' );
	} else {
		await check( 'WebKit with touch: no ring after a tap on Remove, Undo, Move to cart, Show all or Move to Wishlist', async () => {
			const { tab, at, close } = await open( safari, { width: 390, ids: Array.from( { length: 12 }, ( _, i ) => i + 1 ), context: { hasTouch: true, isMobile: true } } );
			const tap = async ( to, then ) => {
				await tab.locator( to ).first().scrollIntoViewIfNeeded();
				await tab.waitForTimeout( 100 );
				const r = await tab.locator( to ).first().boundingBox();
				await tab.touchscreen.tap( r.x + r.width / 2, r.y + r.height / 2 );
				await tab.waitForSelector( then );
				await settled( tab );
				assert.equal( await ringOf( tab ), 'none', to );
			};
			await tap( '.mizzey-saved__more', '.mizzey-saved__more[aria-expanded="true"]' );
			await tap( row( 1 ) + ' .mizzey-saved__remove', '.mizzey-cart-toasts .mizzey-notice__action' );
			await tap( '.mizzey-cart-toasts .mizzey-notice__action', row( 1 ) );
			await tap( row( 2 ) + ' .mizzey-saved__cart', '.is-moved' );
			await tap( row( 3 ) + ' .mizzey-saved__wishlist', '.mizzey-cart-toasts .mizzey-notice' );
			assert.deepEqual( await numbers( tab ), [ '10', '10', '10', '3' ] );
			assert.deepEqual( at.errors, [] );
			await close();
		} );
		await safari.close();
	}
	console.log( failures.length ? `\n${ failures.length } failed` : '\nall passed' );
	process.exitCode = failures.length ? 1 : 0;
} )();
