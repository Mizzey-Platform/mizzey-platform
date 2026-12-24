/**
 * Database-free check of the header's cart count after "Move to cart" on the Wishlist page (WISH-04, the
 * C1-Motion-Moments board, 4.8 frame 4): the real wishlist-page.js, header.js, header.css and page.css together. As the picture
 * lands the count changes once and the badge swells to 1.35 with a 4 px Persimmon ring at .3, from a filled cart
 * (3 to 4) and from an empty one (the badge appears). The count is the move's own answer, with no second request, and a
 * header read asked before it does not overwrite it. A product card's add keeps its own bump (1.25, no ring). With
 * reduced motion there is no bump and no ring. Moves pressed close together leave the header on the last count, whatever
 * order their answers and their pictures arrive in; leaving the page before the answer still tells it.
 *
 * Chromium and WebKit, a phone with touch (390 by 844) and 1440 wide, English and Arabic. Served by Playwright's request
 * routing on a made-up address, so no site is touched. Run: node mizzey-site/tests/browser/wishlist-count-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const asset = ( ...parts ) => fs.readFileSync( path.join( THEME, 'assets', ...parts ), 'utf8' );
const CSS = [ 'tokens', 'base', 'components', 'header', 'page' ].map( ( file ) => asset( 'css', file + '.css' ) ).join( '\n' );
// The Interactivity API as far as header.js uses it.
const API = `const stores = window.stores = {};
export const store = ( name, def = {} ) => ( stores[ name ] = { state: {}, actions: {}, callbacks: {}, ...stores[ name ], ...def } );
export const getElement = () => ( { ref: document.querySelector( '.mizzey-header' ) } );
export const getContext = () => ( { rest: '${ ORIGIN }/wp-json/mizzey/v1/header', nonce: 'n', cartEmpty: 'Cart, empty', cartLabels: { other: 'Cart, %d items' } } );
export const withSyncEvent = ( fn ) => fn;`;
const FILES = {
	'/wishlist-page.js': asset( 'js', 'wishlist-page.js' ),
	'/move-moment.js': asset( 'js', 'move-moment.js' ),
	'/header.js': asset( 'js', 'header.js' ),
	'/api.js': API,
	'/lazy.js': 'export const tuck = () => {}; export const reached = () => () => {};',
};
const PICTURE = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const countsOf = ( items ) => JSON.stringify( [ 0, ...items ].map( ( item, at ) => `${ at } saved` ) ).replace( /"/g, '&quot;' );
const itemOf = ( { id, picture = true } ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card is-wished" data-product-id="${ id }">
<div class="mizzey-card__well" style="inline-size:160px;block-size:160px">${ picture ? `<img class="mizzey-card__image" src="${ PICTURE }" alt="">` : '' }</div>
<h3 class="mizzey-card__name"><a href="#">Green powder</a></h3>
<button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="${ id }">Move to cart</button></article></li>`;
const pageOf = ( lang, count, items ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>${ CSS }</style>
<script type="importmap">{"imports":{"@wordpress/interactivity":"/api.js","mizzey-theme/header-lazy":"/lazy.js","mizzey-theme/move-moment":"/move-moment.js"}}</script>
<script>window.inPlaceNavigation = { push( fn ) { fn( { register( name, script ) { window.leavePage = script.mount( document.body ); } } ); } };</script></head><body>
<header class="mizzey-header"><a class="mizzey-header__cart" href="/cart/" style="display:inline-flex;position:relative;inline-size:44px;block-size:44px">
<span class="mizzey-count" aria-hidden="true"${ count ? '' : ' hidden' }>${ count }</span><span class="mizzey-header__cart-label"></span></a></header>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ countsOf( items ) }" data-failed="Couldn't move it.">
<span data-mizzey-wishlist-count></span>
<ul class="mizzey-wishlist__list" role="list">${ items.map( itemOf ).join( '' ) }</ul>
<template data-mizzey-wishlist-empty><div><h1 class="mizzey-wishlist__empty-title" tabindex="-1">Your wishlist is empty</h1></div></template>
<template data-mizzey-wishlist-moved><div class="mizzey-wishlist__moved" role="status" tabindex="-1"><span class="mizzey-wishlist__moved-name"></span></div></template>
</div><script type="module">import '/header.js'; import '/wishlist-page.js'; window.stores[ 'mizzey/header' ].callbacks.init(); window.ready = true;</script></body></html>`;

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
	const failures = [];
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : {} ).catch( () => null );
		if ( ! browser ) {
			console.log( `SKIP: ${ engine } was not found.` );
			continue;
		}
		const check = async ( name, body ) => {
			try {
				await body();
				console.log( `ok - ${ engine }: ${ name }` );
			} catch ( error ) {
				failures.push( name );
				console.log( `not ok - ${ engine }: ${ name }\n${ error.message }` );
			}
		};
		const open = async ( { phone, lang = 'en', count, reduced = false, headerDelay = 0, answer = count + 1, items = [ { id: 11 } ] } ) => {
			const context = await browser.newContext( {
				...( phone ? { hasTouch: true, isMobile: true, viewport: { width: 390, height: 844 } } : { viewport: { width: 1440, height: 900 } } ),
				reducedMotion: reduced ? 'reduce' : 'no-preference',
			} );
			const page = await context.newPage();
			const reads = [];
			// The server's cart: it counts the moves in the order they reach it; an item's `delay` holds only its answer.
			let inCart = answer - 1;
			await page.route( ORIGIN + '/**', async ( route ) => {
				const { pathname } = new URL( route.request().url() );
				const json = ( body ) => route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( body ) } );
				if ( FILES[ pathname ] ) {
					return route.fulfill( { status: 200, contentType: 'text/javascript', body: FILES[ pathname ] } );
				}
				if ( pathname.endsWith( '/header' ) ) {
					reads.push( pathname );
					// An answer from before the move.
					await new Promise( ( done ) => setTimeout( done, headerDelay ) );
					return json( { cart: { count } } ).catch( () => {} );
				}
				if ( route.request().method() === 'POST' ) {
					const counted = ++inCart;
					await new Promise( ( done ) => setTimeout( done, items.find( ( item ) => pathname.endsWith( `/${ item.id }/cart` ) ).delay || 0 ) );
					return json( { items: [], count: counted } );
				}
				return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: pageOf( lang, count, items ) } );
			} );
			await page.goto( ORIGIN + '/my-account/wishlist/' );
			await page.waitForFunction( () => window.ready );
			await page.evaluate( () => {
				const badge = document.querySelector( '.mizzey-count' );
				window.seen = [];
				let last = badge.hidden + badge.textContent;
				new MutationObserver( () => {
					if ( badge.hidden + badge.textContent !== last ) {
						last = badge.hidden + badge.textContent;
						window.seen.push( { text: badge.textContent, hidden: badge.hidden, landed: ! document.querySelector( '.mizzey-wishlist__flight' ), at: performance.now() } );
					}
				} ).observe( badge, { childList: true, attributes: true, characterData: true, subtree: true } );
			} );
			return { page, reads, close: () => context.close() };
		};
		const press = ( page, phone ) => page.locator( '[data-mizzey-wishlist-move]' )[ phone ? 'tap' : 'click' ]();
		/** The badge at the top of its bump, held there: the scale and the ring as they are drawn. */
		const top = ( page ) => page.waitForFunction( () => {
			// The ring's colour in sRGB, whatever space the engine names it in.
			const srgb = ( shadow ) => {
				const colour = ( shadow.match( /^[a-z]+\([^)]*\)/ ) || [ '' ] )[ 0 ].replace( /\s*\/[^)]*/, '' );
				const canvas = document.createElement( 'canvas' ).getContext( '2d' );
				canvas.fillStyle = colour || 'transparent';
				canvas.fillRect( 0, 0, 1, 1 );
				return [ ...canvas.getImageData( 0, 0, 1, 1 ).data ].slice( 0, 3 );
			};
			const badge = document.querySelector( '.mizzey-count' );
			const bump = badge.getAnimations().find( ( a ) => a.animationName && a.animationName.startsWith( 'mizzey-count' ) && ! a.effect.pseudoElement );
			if ( ! bump ) {
				return null;
			}
			bump.pause();
			const { duration } = bump.effect.getTiming();
			bump.currentTime = duration * 0.4;
			const style = getComputedStyle( badge );
			const drawn = { duration, scale: new DOMMatrix( style.transform ).a, ring: style.boxShadow, colour: srgb( style.boxShadow ), text: badge.textContent, hidden: badge.hidden };
			bump.play();
			return drawn;
		}, null, { timeout: 3000 } ).then( ( handle ) => handle.jsonValue() );

		for ( const phone of [ true, false ] ) {
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const count of [ 3, 0 ] ) {
					await check( `WISH-04, 4.8 frame 4, ${ phone ? 390 : 1440 } ${ lang }: the count goes ${ count } to ${ count + 1 } once as the picture lands, at 1.35 with the 4 px ring, from the move's own answer`, async () => {
						const { page, reads, close } = await open( { phone, lang, count } );
						await press( page, phone );
						const drawn = await top( page );
						assert.ok( Math.abs( drawn.scale - 1.35 ) < 0.001, 'scale: ' + drawn.scale );
						[ 255, 106, 74 ].forEach( ( part, at ) => assert.ok( Math.abs( drawn.colour[ at ] - part ) <= 1, 'Persimmon: ' + drawn.colour ) );
						assert.match( drawn.ring, /\/ 0?\.3\) 0px 0px 0px 4px$|, 0?\.3\) 0px 0px 0px 4px$/ );
						assert.equal( drawn.text, String( count + 1 ) );
						assert.equal( drawn.hidden, false );
						await page.waitForTimeout( 700 );
						const after = await page.evaluate( () => ( { seen: window.seen, classes: document.querySelector( '.mizzey-count' ).className, label: document.querySelector( '.mizzey-header__cart-label' ).textContent } ) );
						assert.deepEqual( after.seen.map( ( s ) => [ s.text, s.hidden ] ), [ [ String( count + 1 ), false ] ], 'it changes once' );
						assert.equal( after.classes, 'mizzey-count', 'nothing of the bump is left' );
						assert.equal( after.label, `Cart, ${ count + 1 } items` );
						assert.equal( reads.length, 0, 'no second request' );
						await close();
					} );
				}
			}
		}
		await check( 'WISH-04: a header read asked before the move, answered during the flight or after it, does not bring the old count back', async () => {
			for ( const headerDelay of [ 300, 900 ] ) {
				const { page, close } = await open( { phone: true, count: 3, headerDelay } );
				await page.evaluate( () => document.body.dispatchEvent( new CustomEvent( 'wc-blocks_added_to_cart' ) ) );
				await press( page, true );
				await page.waitForTimeout( 1500 );
				assert.deepEqual( await page.evaluate( () => window.seen.map( ( s ) => s.text ) ), [ '4' ], `an answer after ${ headerDelay } ms` );
				await close();
			}
		} );
		for ( const phone of [ true, false ] ) {
			for ( const [ what, items ] of [
				[ 'the first flies, the second has no picture', [ { id: 11 }, { id: 12, picture: false } ] ],
				[ 'the first answer is the slower one, the second has no picture', [ { id: 11, delay: 500 }, { id: 12, picture: false } ] ],
				[ 'the first answer is the slower one, both fly', [ { id: 11, delay: 500 }, { id: 12 } ] ],
				[ 'both fly', [ { id: 11 }, { id: 12 } ] ],
			] ) {
				await check( `WISH-04, ${ phone ? 390 : 1440 }: two moves close together (${ what }): the count goes 3, 4, 5 and stays`, async () => {
					const { page, reads, close } = await open( { phone, count: 3, items } );
					// Both within one frame, as two quick presses.
					await page.evaluate( () => document.querySelectorAll( '[data-mizzey-wishlist-move]' ).forEach( ( button ) => button.click() ) );
					await page.waitForFunction( () => document.querySelectorAll( '.mizzey-wishlist__moved' ).length === 2, null, { timeout: 5000 } );
					await page.waitForTimeout( 1200 );
					const after = await page.evaluate( () => ( { seen: window.seen.map( ( s ) => s.text ), shown: document.querySelector( '.mizzey-count' ).textContent, classes: document.querySelector( '.mizzey-count' ).className } ) );
					assert.deepEqual( after, { seen: [ '4', '5' ], shown: '5', classes: 'mizzey-count' } );
					assert.equal( reads.length, 0 );
					await close();
				} );
			}
		}
		await check( 'WISH-04: leaving the Wishlist in place before the answer still brings the header to the new count, and leaves no picture behind', async () => {
			for ( const picture of [ true, false ] ) {
				const { page, close } = await open( { phone: true, count: 3, items: [ { id: 11, picture, delay: 400 } ] } );
				await press( page, true );
				await page.evaluate( () => {
					window.leavePage();
					document.querySelector( '.mizzey-wishlist' ).remove();
				} );
				await page.waitForTimeout( 1500 );
				assert.deepEqual( await page.evaluate( () => [ window.seen.map( ( s ) => s.text ), document.querySelectorAll( '.mizzey-wishlist__flight' ).length, document.querySelector( '.mizzey-count' ).className ] ), [ [ '4' ], 0, 'mizzey-count' ] );
				await close();
			}
		} );
		await check( 'a product card\'s add keeps its own bump: 1.25, no ring, also after a move', async () => {
			const { page, close } = await open( { phone: false, count: 3, answer: 5 } );
			const add = ( count ) => page.evaluate( ( n ) => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { count: n, cart: { items_count: n, items: [] }, landing: 0 } } ) ), count );
			await add( 4 );
			let drawn = await top( page );
			assert.ok( Math.abs( drawn.scale - 1.25 ) < 0.001, 'scale: ' + drawn.scale );
			assert.equal( drawn.ring, 'none' );
			await press( page, false );
			await page.waitForFunction( () => window.seen.length === 2 && ! document.querySelector( '.is-landed, .is-bumping' ) );
			await add( 6 );
			drawn = await top( page );
			assert.ok( Math.abs( drawn.scale - 1.25 ) < 0.001, 'scale after a move: ' + drawn.scale );
			assert.equal( drawn.ring, 'none' );
			await close();
		} );
		await check( 'WISH-04, 4.8 reduced motion: the count changes at once, with no bump and no ring, from a filled and an empty cart', async () => {
			for ( const count of [ 3, 0 ] ) {
				const { page, reads, close } = await open( { phone: true, count, reduced: true } );
				await press( page, true );
				await page.waitForFunction( ( n ) => document.querySelector( '.mizzey-count' ).textContent === String( n ) && ! document.querySelector( '.mizzey-count' ).hidden, count + 1 );
				const state = await page.evaluate( () => {
					const badge = document.querySelector( '.mizzey-count' );
					const style = getComputedStyle( badge );
					return { animations: badge.getAnimations( { subtree: true } ).length, transform: style.transform, ring: style.boxShadow, classes: badge.className };
				} );
				assert.deepEqual( state, { animations: 0, transform: 'none', ring: 'none', classes: 'mizzey-count' } );
				assert.equal( reads.length, 0 );
				await close();
			}
		} );
		await browser.close();
	}
	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	} else {
		console.log( '\nall passed' );
	}
} )();
