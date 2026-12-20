/**
 * Database-free checks of the Wishlist page's motion (mizzey-theme/assets/js/wishlist-page.js, the C1-Motion-Moments
 * board): 4.8 "Moved to the cart from the wishlist" (the picture lifts off the card for 200 ms, flies straight to the
 * cart getting smaller until 600 ms, and the cart's count changes once as it lands) and 4.9 "Removed from the
 * wishlist" (the heart empties for 200 ms, then the card folds down from its top edge until 450 ms). With reduced
 * motion, simply the final state. Served by Playwright's request routing on a made-up address, so no site is touched.
 * Run: node mizzey-site/tests/browser/wishlist-motion-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'wishlist-page.js' ), 'utf8' );
const TOAST = fs.readFileSync( path.join( THEME, 'assets', 'js', 'toast.js' ), 'utf8' );
const CSS = [ 'tokens', 'base', 'components', 'page' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) ).join( '\n' );
const PICTURE = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const NAV = `<script type="importmap">{"imports":{"mizzey-theme/toast":"/toast.js"}}</script><script>window.inPlaceNavigation = { push( fn ) { fn( { register( name, script ) {
	window.unmount = script.mount( document.body );
} } ); } };</script>`;
const TOASTS = `<div class="mizzey-card-toasts" aria-live="polite"></div>
<template id="mizzey-card-toast-removed"><div class="mizzey-notice"><span class="mizzey-notice__text">Removed from your wishlist</span><a class="mizzey-notice__action" href="#undo">Undo</a></div></template>`;
const COUNTS = JSON.stringify( [ '0 saved items', '1 saved item', '2 saved items' ] ).replace( /"/g, '&quot;' );

const card = ( id, name ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card is-wished" data-product-id="${ id }">
<div class="mizzey-card__well"><img class="mizzey-card__image" src="${ PICTURE }" alt=""></div>
<button type="button" class="mizzey-card__heart" aria-pressed="true">heart</button>
<h3 class="mizzey-card__name"><a href="#">${ name }</a></h3>
<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden><svg></svg><span></span></p>
<button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="${ id }">Move to cart</button></div></article></li>`;

const PAGE = `<!doctype html><html lang="en"><head><style>${ CSS }</style></head><body>
<header class="mizzey-header"><a class="mizzey-header__cart" href="/cart/" style="display:inline-flex;position:relative;inline-size:44px;block-size:44px;margin-inline-start:300px">Cart<span class="mizzey-count">3</span></a></header>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="Couldn't move it.">
<span data-mizzey-wishlist-count>2 saved items</span>
<ul class="mizzey-wishlist__list" role="list" style="display:grid;grid-template-columns:repeat(2,160px);gap:16px">${ card( 11, 'Green powder' ) }${ card( 12, 'Beard kit' ) }</ul>
<template data-mizzey-wishlist-empty><div class="mizzey-wishlist__empty"><h1 class="mizzey-wishlist__empty-title" tabindex="-1">Your wishlist is empty</h1></div></template>
<template data-mizzey-wishlist-moved><div class="mizzey-wishlist__moved" role="status" tabindex="-1"><span class="mizzey-wishlist__moved-title">Moved to your cart</span><span class="mizzey-wishlist__moved-name"></span><a href="/cart/">View cart</a></div></template>
</div>${ TOASTS }${ NAV }<script type="module" src="/wishlist-page.js"></script></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const browser = await loaded.pw.chromium.launch( loaded.launch );
	const failures = [];
	const check = async ( name, body ) => {
		try {
			await body();
			console.log( 'ok - ' + name );
		} catch ( error ) {
			failures.push( name );
			console.log( 'not ok - ' + name + '\n' + error.message );
		}
	};
	const open = async ( reduced ) => {
		const page = await browser.newPage( { viewport: { width: 390, height: 844 }, reducedMotion: reduced ? 'reduce' : 'no-preference' } );
		await page.route( ORIGIN + '/**', ( route ) => {
			const request = route.request();
			const url = new URL( request.url() );
			if ( url.pathname === '/wishlist-page.js' || url.pathname === '/toast.js' ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: url.pathname === '/toast.js' ? TOAST : SCRIPT } );
			}
			if ( request.method() !== 'GET' ) {
				return route.fulfill( { status: 200, contentType: 'application/json', body: '{"items":[]}' } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: PAGE } );
		} );
		await page.goto( ORIGIN + '/my-account/wishlist/' );
		await page.evaluate( () => {
			window.changed = [];
			window.flights = [];
			document.addEventListener( 'mizzey-cart-changed', ( event ) => window.changed.push( { at: performance.now(), detail: event.detail } ) );
			new MutationObserver( ( records ) => records.forEach( ( r ) => r.addedNodes.forEach( ( node ) => {
				if ( node.classList && node.classList.contains( 'mizzey-wishlist__flight' ) ) {
					const style = getComputedStyle( node );
					const animation = node.getAnimations()[ 0 ];
					window.flights.push( {
						at: performance.now(),
						image: !! node.querySelector( 'img' ),
						radius: style.borderTopLeftRadius,
						shadow: style.boxShadow,
						size: node.getBoundingClientRect().width,
						duration: animation ? animation.effect.getTiming().duration : 0,
						frames: animation ? animation.effect.getKeyframes().map( ( f ) => ( { offset: f.computedOffset, transform: f.transform, easing: f.easing } ) ) : [],
					} );
				}
			} ) ) ).observe( document.body, { childList: true } );
		} );
		return page;
	};
	try {
		await check( 'C1-Motion-Moments 4.8: the picture lifts (1.06, the board\'s shadow, radius 20) for 200 ms, then flies to the cart getting smaller to 56, landing at 600 ms', async () => {
			const page = await open( false );
			const pressed = await page.evaluate( () => {
				const at = performance.now();
				document.querySelector( '[data-mizzey-wishlist-move="11"]' ).click();
				return at;
			} );
			await page.waitForFunction( () => window.flights.length === 1 );
			const flight = await page.evaluate( () => window.flights[ 0 ] );
			assert.equal( flight.image, true, 'the copy of the card\'s picture flies' );
			assert.equal( flight.radius, '20px' );
			assert.match( flight.shadow, /rgba\(38, 59, 115, 0\.22\) 0px 12px 22px 0px, rgba\(38, 59, 115, 0\.08\) 0px 0px 0px 1px/ );
			assert.equal( flight.duration, 600 );
			assert.equal( flight.frames.length, 3 );
			assert.ok( Math.abs( flight.frames[ 1 ].offset - 200 / 600 ) < 0.001, 'the lift ends at 200 ms' );
			assert.match( flight.frames[ 1 ].transform, /scale\(1\.06\)/ );
			const end = flight.frames[ 2 ].transform.match( /translate\(([-\d.]+)px, ([-\d.]+)px\) scale\(([\d.]+)\)/ );
			assert.ok( end, 'it ends translated and smaller: ' + flight.frames[ 2 ].transform );
			assert.ok( Math.abs( Number( end[ 3 ] ) * flight.size - 56 ) < 0.5, 'lands 56 wide: ' + Number( end[ 3 ] ) * flight.size );
			// The cart's centre is where it lands.
			const aim = await page.evaluate( () => {
				const c = document.querySelector( '.mizzey-header__cart' ).getBoundingClientRect();
				const w = document.querySelector( '.mizzey-wishlist__item' ).getBoundingClientRect();
				return { x: c.left + c.width / 2, y: c.top + c.height / 2, w };
			} );
			assert.ok( Number( end[ 2 ] ) < 0, 'flies up to the header' );
			assert.match( flight.frames[ 0 ].transform, /translate\(0px, 0px\) scale\(1\)/, 'starts in place, over the picture' );
			assert.ok( aim.x > 0 );
			await page.waitForFunction( () => window.changed.length === 1, null, { timeout: 3000 } );
			await page.waitForTimeout( 300 );
			const told = await page.evaluate( () => ( { changed: window.changed, left: document.querySelectorAll( '.mizzey-wishlist__flight' ).length } ) );
			assert.equal( told.changed.length, 1, 'the count changes once' );
			assert.ok( told.changed[ 0 ].at - flight.at >= 590, 'the cart is told as the picture lands: ' + ( told.changed[ 0 ].at - flight.at ) );
			assert.ok( told.changed[ 0 ].at - pressed < 1500 );
			assert.equal( told.left, 0, 'the copy is gone once it has landed' );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.8 frame 5: the card stays while the picture flies and lands (0 to 800 ms); its place then shows the confirmation, the grid does not close up and no notice comes', async () => {
			const page = await open( false );
			const cards = await page.locator( '.mizzey-wishlist__item' ).count();
			await page.evaluate( () => {
				window.shown = null;
				new MutationObserver( () => {
					if ( ! window.shown && document.querySelector( '.mizzey-wishlist__moved' ) ) {
						window.shown = performance.now();
					}
				} ).observe( document.body, { childList: true, subtree: true } );
				document.querySelector( '[data-mizzey-wishlist-move="11"]' ).click();
			} );
			await page.waitForFunction( () => window.flights.length === 1 );
			await page.waitForTimeout( 300 );
			const flying = await page.evaluate( () => ( {
				moved: document.querySelectorAll( '.mizzey-wishlist__moved' ).length,
				card: !! document.querySelector( '.mizzey-wishlist__item:first-child .mizzey-card__name' ),
			} ) );
			assert.deepEqual( flying, { moved: 0, card: true }, 'frames 2 to 4: the card is still in its place' );
			await page.waitForSelector( '.mizzey-wishlist__moved', { timeout: 3000 } );
			const after = await page.evaluate( () => ( {
				at: window.shown - window.flights[ 0 ].at,
				told: window.changed[ 0 ] && window.shown - window.changed[ 0 ].at,
				focus: document.activeElement.classList.contains( 'mizzey-wishlist__moved' ),
				toasts: document.querySelectorAll( '.mizzey-card-toasts > *' ).length,
			} ) );
			assert.ok( after.at >= 790 && after.at < 1000, 'the confirmation comes at 800 ms: ' + after.at );
			assert.ok( after.told >= 190, 'the count changed first, as the picture landed: ' + after.told );
			assert.equal( after.focus, true, 'focus moves to the confirmation' );
			assert.equal( after.toasts, 0, 'no notice comes' );
			assert.equal( await page.locator( '.mizzey-wishlist__item' ).count(), cards, 'the grid does not close up' );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.8 frame 5: focus that has moved on during the flight (to another card) stays where the shopper put it', async () => {
			const page = await open( false );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).focus();
			await page.keyboard.press( 'Enter' );
			await page.waitForFunction( () => window.flights.length === 1 );
			await page.evaluate( () => document.querySelector( '[data-mizzey-wishlist-move="12"]' ).focus() );
			await page.waitForSelector( '.mizzey-wishlist__moved', { timeout: 3000 } );
			await page.waitForTimeout( 50 );
			assert.equal( await page.evaluate( () => document.activeElement.dataset.mizzeyWishlistMove ), '12' );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.8 with a failed picture (the no-picture tile, data-failed): nothing flies, the confirmation and the count come at once', async () => {
			const page = await open( false );
			await page.evaluate( () => {
				const well = document.querySelector( '.mizzey-card__well' );
				well.setAttribute( 'data-failed', '' );
				well.querySelector( 'img' ).setAttribute( 'data-failed', '' );
			} );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved', { timeout: 3000 } );
			await page.waitForTimeout( 100 );
			const state = await page.evaluate( () => ( { flights: window.flights.length, changed: window.changed.length, focus: document.activeElement.classList.contains( 'mizzey-wishlist__moved' ) } ) );
			assert.deepEqual( state, { flights: 0, changed: 1, focus: true } );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.8, reduced motion: no flight, the count changes at once', async () => {
			const page = await open( true );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			await page.waitForTimeout( 100 );
			const state = await page.evaluate( () => ( { flights: window.flights.length, changed: window.changed.length } ) );
			assert.deepEqual( state, { flights: 0, changed: 1 } );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.9: after the heart empties (200 ms) the card folds down from its top edge (scaleY to 0, origin top) until 450 ms', async () => {
			const page = await open( false );
			await page.locator( '.mizzey-wishlist__item:first-child .mizzey-card__heart' ).click();
			const fold = await page.waitForFunction( () => {
				const item = document.querySelector( '.mizzey-wishlist__item' );
				const animation = item.getAnimations()[ 0 ];
				return animation && {
					duration: animation.effect.getTiming().duration,
					frames: animation.effect.getKeyframes().map( ( f ) => ( { transform: f.transform, origin: f.transformOrigin, opacity: String( f.opacity ) } ) ),
				};
			}, null, { timeout: 5000 } ).then( ( handle ) => handle.jsonValue() );
			assert.equal( fold.duration, 250 );
			assert.deepEqual( fold.frames.map( ( f ) => f.transform ), [ 'none', 'scaleY(0)' ] );
			assert.deepEqual( fold.frames.map( ( f ) => f.origin ), [ 'center top', 'center top' ] );
			assert.deepEqual( fold.frames.map( ( f ) => f.opacity ), [ '1', '0' ] );
			await page.close();
		} );
		await check( 'C1-Motion-Moments 4.9, reduced motion: the card goes at once, with no fold', async () => {
			const page = await open( true );
			await page.locator( '.mizzey-wishlist__item:first-child .mizzey-card__heart' ).click();
			await page.waitForFunction( () => document.querySelector( '.mizzey-wishlist__item' ).hidden );
			const animations = await page.evaluate( () => document.querySelector( '.mizzey-wishlist__item' ).getAnimations().length );
			assert.equal( animations, 0 );
			await page.close();
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
