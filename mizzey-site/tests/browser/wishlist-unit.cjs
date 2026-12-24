/**
 * Database-free checks of the Wishlist page's script (mizzey-theme/assets/js/wishlist-page.js; specs/015-wishlist, WISH-01
 * and WISH-04, the C1-Wishlist board) in a real browser: the page is served by Playwright's request routing on a made-up
 * address, so no site and no database are touched. The in-place navigation is stood in for by a registry that mounts at
 * once and can swap the region, as navigation/swap.js does.
 * Run: node mizzey-site/tests/browser/wishlist-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'wishlist-page.js' ), 'utf8' );
const TOAST = fs.readFileSync( path.join( THEME, 'assets', 'js', 'toast.js' ), 'utf8' );
const MOMENT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'move-moment.js' ), 'utf8' );
// The registry: mounts the script on the page, and swap() replaces the region with a fresh copy as an in-place visit does.
const NAV = `<script type="importmap">{"imports":{"mizzey-theme/toast":"/toast.js","mizzey-theme/move-moment":"/move-moment.js"}}</script><script>window.inPlaceNavigation = { push( fn ) { fn( { register( name, script ) {
	window.script = script;
	window.unmount = script.mount( document.body );
} } ); } };
window.swap = () => {
	window.unmount && window.unmount();
	const old = document.querySelector( '[data-mizzey-wishlist]' );
	const fresh = old.cloneNode( true );
	old.replaceWith( fresh );
	window.unmount = window.script.mount( fresh );
};</script>`;
const TOASTS = `<div class="mizzey-card-toasts" aria-live="polite"></div>
<template id="mizzey-card-toast-removed"><div class="mizzey-notice"><span class="mizzey-notice__text">Removed from your wishlist</span><a class="mizzey-notice__action" href="#undo">Undo</a></div></template>
<template id="mizzey-card-toast-error"><div class="mizzey-notice"><span class="mizzey-notice__text">Your wishlist could not be changed. Please try again.</span></div></template>`;
const COUNTS = JSON.stringify( [ '0 saved items', '1 saved item', '2 saved items' ] ).replace( /"/g, '&quot;' );

const card = ( id, name ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card is-wished" data-product-id="${ id }">
<button type="button" class="mizzey-card__heart" aria-pressed="true">heart</button>
<h3 class="mizzey-card__name"><a href="#">${ name }</a></h3>
<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden><svg></svg><span></span></p>
<button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="${ id }">Move to cart</button></div></article></li>`;

// The list as WishlistPage.php prints it inside My Account.
const PAGE = `<!doctype html><html lang="en"><body>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="Couldn’t move it. Please try again.">
<div class="mizzey-wishlist__banner"><h1>Wishlist</h1><span class="mizzey-wishlist__count" data-mizzey-wishlist-count>2 saved items</span></div>
<ul class="mizzey-wishlist__list" role="list">${ card( 11, 'Green powder' ) }${ card( 12, 'Beard kit' ) }</ul>
<template data-mizzey-wishlist-empty><div class="mizzey-wishlist mizzey-wishlist--empty"><div class="mizzey-wishlist__empty"><h1 class="mizzey-wishlist__empty-title" tabindex="-1">Your wishlist is empty</h1></div></div></template>
<template data-mizzey-wishlist-moved><div class="mizzey-wishlist__moved" role="status" tabindex="-1"><span class="mizzey-wishlist__moved-title">Moved to your cart</span><span class="mizzey-wishlist__moved-name"></span><a class="mizzey-wishlist__moved-link" href="/cart/">View cart</a></div></template>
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
	// A page whose move answers with the given status and body; the requests it saw are returned.
	const open = async ( status, body, html = PAGE, options = {}, headers = {} ) => {
		const page = await browser.newPage( options );
		const posts = [];
		const sent = [];
		let pages = 0;
		await page.route( ORIGIN + '/**', ( route ) => {
			const request = route.request();
			const url = new URL( request.url() );
			if ( [ '/wishlist-page.js', '/toast.js', '/move-moment.js' ].includes( url.pathname ) ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: { '/toast.js': TOAST, '/move-moment.js': MOMENT }[ url.pathname ] || SCRIPT } );
			}
			if ( request.method() !== 'GET' ) {
				sent.push( { method: request.method(), path: url.pathname, body: request.postData() ? JSON.parse( request.postData() ) : null } );
				if ( request.method() === 'POST' && url.pathname.endsWith( '/cart' ) ) {
					posts.push( { url: request.url(), nonce: request.headers()[ 'x-wp-nonce' ] } );
				}
				return route.fulfill( { status: typeof status === 'function' ? status( request ) : status, contentType: 'application/json', headers, body: JSON.stringify( body ) } );
			}
			pages++;
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: html } );
		} );
		await page.goto( ORIGIN + '/my-account/wishlist/' );
		await page.evaluate( () => {
			window.changed = [];
			document.addEventListener( 'mizzey-cart-changed', ( event ) => window.changed.push( event.detail ) );
		} );
		return { page, posts, sent, pages: () => pages };
	};
	try {
		await check( 'WISH-04: Move to cart moves the item in place: the card\'s place says so, the count drops, the cart is told', async () => {
			const { page, posts } = await open( 200, { items: [ { id: 12 } ] } );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			assert.deepEqual( posts, [ { url: ORIGIN + '/wp-json/mizzey/v1/wishlist/items/11/cart', nonce: 'n0nce' } ] );
			const state = await page.evaluate( () => ( {
				name: document.querySelector( '.mizzey-wishlist__moved-name' ).textContent,
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
				cards: document.querySelectorAll( '.mizzey-card' ).length,
				focused: document.activeElement.className,
				changed: window.changed.length,
				url: location.pathname,
			} ) );
			assert.deepEqual( state, { name: 'Green powder', count: '1 saved item', cards: 1, focused: 'mizzey-wishlist__moved', changed: 1, url: '/my-account/wishlist/' } );
			await page.close();
		} );
		await check( 'FR-011 (070): the wishlist nonce goes with each write, and a refusal that carries a fresh one is answered once with it', async () => {
			const seen = [];
			const { page } = await open( ( request ) => {
				seen.push( request.headers()[ 'x-mizzey-nonce' ] );
				return seen.length < 2 ? 403 : 200;
			}, { items: [ { id: 12 } ] }, PAGE.replace( 'data-nonce=', 'data-wishlist-nonce="old" data-nonce=' ), {}, { 'X-Mizzey-Nonce': 'fresh' } );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			assert.deepEqual( seen, [ 'old', 'fresh' ] );
			await page.close();
		} );
		await check( 'specs/070 FR-011: a move that began the visitor\'s session brings the nonce, so the next change is not refused', async () => {
			const { page } = await open( 200, { items: [ { id: 12 } ] }, PAGE.replace( 'data-nonce=', 'data-wishlist-nonce="old" data-nonce=' ), {}, { 'X-Mizzey-Nonce': 'begun' } );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			assert.equal( await page.evaluate( () => document.querySelector( '[data-mizzey-wishlist]' ).dataset.wishlistNonce ), 'begun' );
			await page.close();
		} );
		await check( 'WISH-04: a refused move (the limit, 429) says the server\'s reason above the card\'s button and changes nothing else', async () => {
			const { page } = await open( 429, { code: 'mizzey_cart_limit', message: 'Too many changes. Please wait a moment.' } );
			await page.locator( '[data-mizzey-wishlist-move="12"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__item:nth-child(2) .mizzey-wishlist__error:not([hidden])' );
			const state = await page.evaluate( () => ( {
				said: document.querySelector( '.mizzey-wishlist__item:nth-child(2) .mizzey-wishlist__error span' ).textContent,
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
				cards: document.querySelectorAll( '.mizzey-card' ).length,
				busy: document.querySelector( '[data-mizzey-wishlist-move="12"]' ).getAttribute( 'aria-busy' ),
				changed: window.changed.length,
			} ) );
			assert.deepEqual( state, { said: 'Too many changes. Please wait a moment.', count: '2 saved items', cards: 2, busy: null, changed: 0 } );
			await page.close();
		} );
		await check( 'WISH-04: a failed move with no reason says the drawn "Couldn’t move it. Please try again."', async () => {
			const { page } = await open( 500, {} );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__error:not([hidden])' );
			assert.equal( await page.locator( '.mizzey-wishlist__error span' ).first().textContent(), 'Couldn’t move it. Please try again.' );
			await page.close();
		} );
		await check( 'WISH-04: a card with options opens its sheet saying Move to cart, unavailable until every option is chosen (C1-Wishlist moved_to_cart step 1)', async () => {
			// The sheet as WishlistPage.php leaves it: nothing chosen, the button off and the hint for the first option.
			// The card's store is stood in for by a click handler on each option, as the store's own sets the marks.
			const group = ( key, label, values ) => `<div class="mizzey-card-picker__group" role="radiogroup" aria-label="${ label }">${ values
				.map( ( v ) => `<button type="button" role="radio" class="mizzey-option" aria-checked="false" aria-disabled="false" data-key="${ key }" data-value="${ v }">${ v }</button>` ).join( '' ) }</div>`;
			const html = `<!doctype html><html lang="en"><body>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="x">
<ul class="mizzey-wishlist__list" role="list"><li class="mizzey-wishlist__item"><article class="mizzey-card is-variable">
<button class="mizzey-card__add" onclick="this.closest('article').querySelector('dialog').showModal()">+</button>
<dialog class="mizzey-card-picker">${ group( 'size', 'Size', [ '10 oz', '20 oz' ] ) }${ group( 'flavour', 'Flavour', [ 'Lemon' ] ) }
<p class="mizzey-card-picker__error" role="alert" hidden></p><p class="mizzey-wishlist__choose" data-choose="Choose the %s to move it to your cart.">Choose the size to move it to your cart.</p>
<div class="mizzey-card-picker__actions"><button type="button" class="mizzey-card-picker__add" disabled><span class="mizzey-card-picker__label">Move to cart</span></button></div></dialog>
<div class="mizzey-wishlist__foot"><button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="21" data-variable="1">Move to cart</button></div></article></li></ul>
</div><script>document.addEventListener( 'DOMContentLoaded', () => document.querySelectorAll( '[role=radio]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
	b.parentElement.querySelectorAll( '[role=radio]' ).forEach( ( o ) => o.setAttribute( 'aria-checked', o === b ? 'true' : 'false' ) );
	document.querySelector( '.mizzey-card-picker__add' ).disabled = false;
} ) ) );</script>${ NAV }<script type="module" src="/wishlist-page.js"></script></body></html>`;
			const page = await browser.newPage();
			await page.route( ORIGIN + '/**', ( route ) => new URL( route.request().url() ).pathname === '/wishlist-page.js'
				? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
				: new URL( route.request().url() ).pathname === '/move-moment.js' ? route.fulfill( { status: 200, contentType: 'text/javascript', body: MOMENT } )
				: new URL( route.request().url() ).pathname === '/toast.js' ? route.fulfill( { status: 200, contentType: 'text/javascript', body: TOAST } )
				: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: html } ) );
			await page.goto( ORIGIN + '/my-account/wishlist/' );
			const state = () => page.evaluate( () => {
				const hint = document.querySelector( '.mizzey-wishlist__choose' );
				const add = document.querySelector( '.mizzey-card-picker__add' );
				return { open: document.querySelector( 'dialog' ).open, label: add.textContent, off: add.disabled, hint: hint.hidden ? '' : hint.textContent };
			} );
			await page.locator( '[data-mizzey-wishlist-move="21"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: true, hint: 'Choose the size to move it to your cart.' } );
			await page.locator( '[data-value="20 oz"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: true, hint: 'Choose the flavour to move it to your cart.' } );
			await page.locator( '[data-value="Lemon"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: false, hint: '' } );
			await page.close();
		} );
		// A saved product with options, its sheet as WishlistPage.php prints it; the card's store is stood in for by option
		// clicks that mark the choice, and by a "+" whose add would POST to the cart on its own (it must never run here).
		const VARIABLE = ( () => {
			const context = JSON.stringify( { picker: { attributes: [ { key: 'attribute_pa_size', name: 'pa_size', label: 'Size' } ], chosen: {},
				variations: [ { id: 31, attrs: { attribute_pa_size: '10-oz' }, in: true }, { id: 32, attrs: { attribute_pa_size: '20-oz' }, in: true } ] } } ).replace( /"/g, '&quot;' );
			return `<!doctype html><html lang="en"><body>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="x">
<div class="mizzey-wishlist__banner"><span data-mizzey-wishlist-count>2 saved items</span></div>
<ul class="mizzey-wishlist__list" role="list"><li class="mizzey-wishlist__item"><article class="mizzey-card is-variable is-wished" data-wp-context="${ context }">
<h3 class="mizzey-card__name">Shaker</h3>
<button class="mizzey-card__add" onclick="this.closest('article').querySelector('dialog').showModal()">+</button>
<dialog class="mizzey-card-picker"><div role="radiogroup" aria-label="Size">
<button type="button" role="radio" class="mizzey-option" aria-checked="false" data-key="attribute_pa_size" data-value="10-oz">10 oz</button>
<button type="button" role="radio" class="mizzey-option" aria-checked="false" data-key="attribute_pa_size" data-value="20-oz">20 oz</button></div>
<p class="mizzey-wishlist__choose" data-choose="Choose the %s to move it to your cart.">Choose the size to move it to your cart.</p>
<div class="mizzey-card-picker__actions"><button type="button" class="mizzey-card-picker__add" disabled onclick="window.cardAdd = ( window.cardAdd || 0 ) + 1">Move to cart</button></div></dialog>
<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden><span></span></p><button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="21" data-variable="1">Move to cart</button></div></article></li>${ card( 12, 'Beard kit' ) }</ul>
<template data-mizzey-wishlist-moved><div class="mizzey-wishlist__moved" role="status" tabindex="-1"><span class="mizzey-wishlist__moved-name"></span></div></template>
</div><script>document.addEventListener( 'click', ( e ) => {
	const b = e.target.closest( '[role=radio]' );
	if ( b ) {
		b.parentElement.querySelectorAll( '[role=radio]' ).forEach( ( o ) => o.setAttribute( 'aria-checked', o === b ? 'true' : 'false' ) );
		document.querySelector( '.mizzey-card-picker__add' ).disabled = false;
	}
} );</script>${ TOASTS }${ NAV }<script type="module" src="/wishlist-page.js"></script></body></html>`;
		} )();
		await check( 'WISH-04: a card with options moves the chosen variation in one request, and only the sheet\'s own Move to cart moves it', async () => {
			const { page, sent } = await open( 200, { items: [] }, VARIABLE );
			await page.locator( '[data-mizzey-wishlist-move="21"]' ).click();
			// Another part of the page changing the cart (the card store's own cart read) is not the move.
			await page.evaluate( () => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { items_count: 3 }, landing: null } } ) ) );
			await page.waitForTimeout( 100 );
			assert.equal( await page.locator( '.mizzey-wishlist__moved' ).count(), 0 );
			await page.locator( '[data-value="20-oz"]' ).click();
			await page.locator( '.mizzey-card-picker__add' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			const state = await page.evaluate( () => ( {
				open: !! document.querySelector( 'dialog' )?.open,
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
				cardAdd: window.cardAdd || 0,
				told: window.changed.filter( ( d ) => d && d.source ).length,
			} ) );
			assert.deepEqual( sent, [ { method: 'POST', path: '/wp-json/mizzey/v1/wishlist/items/21/cart', body: { variation: 32, attributes: { attribute_pa_size: '20-oz' } } } ] );
			assert.deepEqual( state, { open: false, count: '1 saved item', cardAdd: 0, told: 1 } );
			await page.close();
		} );
		await check( 'WISH-04: a refused variation move keeps the card and says why above its button', async () => {
			const { page } = await open( 409, { message: 'This item could not be added to your cart, so it stays in your wishlist.' }, VARIABLE );
			await page.locator( '[data-mizzey-wishlist-move="21"]' ).click();
			await page.locator( '[data-value="10-oz"]' ).click();
			await page.locator( '.mizzey-card-picker__add' ).click();
			await page.waitForSelector( '.mizzey-wishlist__error:not([hidden])' );
			assert.equal( await page.locator( '.mizzey-wishlist__error span' ).first().textContent(), 'This item could not be added to your cart, so it stays in your wishlist.' );
			assert.equal( await page.locator( '.mizzey-wishlist__moved' ).count(), 0 );
			await page.close();
		} );
		await check( 'WISH-04: a session that ended (401 or 403) reloads the page once for a fresh nonce, then says the move failed', async () => {
			for ( const code of [ 401, 403 ] ) {
				const { page, pages } = await open( code, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed' } );
				await Promise.all( [ page.waitForEvent( 'load' ), page.locator( '[data-mizzey-wishlist-move="11"]' ).click() ] );
				assert.equal( pages(), 2, `${ code }: one reload` );
				await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
				await page.waitForSelector( '.mizzey-wishlist__error:not([hidden])' );
				assert.equal( pages(), 2, `${ code }: no second reload` );
				await page.close();
			}
		} );
		await check( 'navigation (071 FR-005): Move to cart still works after the region is swapped in place, with one request', async () => {
			const { page, posts } = await open( 200, { items: [] } );
			await page.evaluate( () => window.swap() );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__moved' );
			assert.equal( posts.length, 1 );
			assert.equal( await page.locator( '[data-mizzey-wishlist-count]' ).textContent(), '1 saved item' );
			await page.close();
		} );
		await check( 'WISH-01 (C1-Wishlist 4.9): the heart removes the card, the count drops and the notice offers Undo, which puts it back where it was', async () => {
			const { page, sent } = await open( 200, {}, PAGE, { reducedMotion: 'reduce' } );
			await page.locator( '.mizzey-wishlist__item:first-child .mizzey-card__heart' ).click();
			await page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
			const gone = await page.evaluate( () => ( {
				hidden: document.querySelector( '.mizzey-wishlist__item' ).hidden,
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
				notice: document.querySelector( '.mizzey-card-toasts .mizzey-notice__text' ).textContent,
			} ) );
			assert.deepEqual( gone, { hidden: true, count: '1 saved item', notice: 'Removed from your wishlist' } );
			await page.locator( '.mizzey-notice__action' ).click();
			await page.waitForFunction( () => sessionStorage && document.querySelector( '.mizzey-wishlist__item' ).hidden === false );
			await page.waitForTimeout( 50 );
			const back = await page.evaluate( () => ( {
				first: document.querySelector( '.mizzey-wishlist__item .mizzey-card__name' ).textContent.trim(),
				wished: document.querySelector( '.mizzey-wishlist__item .mizzey-card' ).classList.contains( 'is-wished' ),
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
			} ) );
			assert.deepEqual( back, { first: 'Green powder', wished: true, count: '2 saved items' } );
			assert.deepEqual( sent.map( ( s ) => s.method + ' ' + s.path ), [ 'DELETE /wp-json/mizzey/v1/wishlist/items/11', 'POST /wp-json/mizzey/v1/wishlist/items' ] );
			assert.deepEqual( sent[ 1 ].body, { id: 11 } );
			await page.close();
		} );
		await check( 'WISH-01: removing the last card shows the empty card; a refused removal puts the card back', async () => {
			const { page } = await open( 200, {}, PAGE, { reducedMotion: 'reduce' } );
			await page.locator( '.mizzey-wishlist__item:nth-child(1) .mizzey-card__heart' ).click();
			await page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
			await page.locator( '.mizzey-wishlist__item:nth-child(2) .mizzey-card__heart' ).click();
			await page.waitForSelector( '[data-mizzey-wishlist] > .mizzey-wishlist__empty' );
			assert.equal( await page.evaluate( () => document.activeElement.className ), 'mizzey-wishlist__empty-title' );
			assert.equal( await page.locator( '[data-mizzey-wishlist-count]' ).textContent(), '0 saved items' );
			await page.close();
			const refused = await open( 500, {}, PAGE, { reducedMotion: 'reduce' } );
			await refused.page.locator( '.mizzey-wishlist__item:nth-child(1) .mizzey-card__heart' ).click();
			await refused.page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
			assert.deepEqual( await refused.page.evaluate( () => ( {
				hidden: document.querySelector( '.mizzey-wishlist__item' ).hidden,
				count: document.querySelector( '[data-mizzey-wishlist-count]' ).textContent,
				notice: document.querySelector( '.mizzey-card-toasts .mizzey-notice__text' ).textContent,
			} ) ), { hidden: false, count: '2 saved items', notice: 'Your wishlist could not be changed. Please try again.' } );
			await refused.page.close();
		} );
		await check( 'C1-Wishlist 4.9: with motion, the heart empties first, then the card folds (200 then 250 ms, the motion tokens)', async () => {
			const css = fs.readFileSync( path.join( THEME, 'assets', 'css', 'tokens.css' ), 'utf8' );
			const { page } = await open( 200, {}, PAGE.replace( '<body>', `<head><style>${ css }</style></head><body>` ) );
			await page.locator( '.mizzey-wishlist__item:first-child .mizzey-card__heart' ).click();
			const early = await page.evaluate( () => ( { wished: document.querySelector( '.mizzey-card' ).classList.contains( 'is-wished' ), hidden: document.querySelector( '.mizzey-wishlist__item' ).hidden } ) );
			assert.deepEqual( early, { wished: false, hidden: false } );
			await page.waitForTimeout( 300 );
			const folding = await page.evaluate( () => document.querySelector( '.mizzey-wishlist__item' ).getAnimations().map( ( a ) => a.effect.getTiming().duration ) );
			assert.deepEqual( folding, [ 250 ] );
			await page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
			await page.close();
		} );
		await check( 'C1-Wishlist: the layout, four to a row from 1024 and two on a phone, with the drawn sizes', async () => {
			const css = [ [ THEME, 'assets', 'css', 'tokens.css' ], [ THEME, 'assets', 'css', 'components.css' ], [ THEME, 'assets', 'css', 'page.css' ],
				[ THEME, '..', 'mizzey-site', 'src', 'Storefront', 'blocks', 'product-card', 'style.css' ] ]
				.map( ( parts ) => fs.readFileSync( path.join( ...parts ), 'utf8' ) ).join( '\n' );
			const item = ( id ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card"><div class="mizzey-card__well"><button type="button" class="mizzey-card__heart" aria-pressed="true"><svg viewBox="0 0 24 24"></svg></button></div><h3 class="mizzey-card__name">Item ${ id }</h3>
<div class="mizzey-card__action"><button class="mizzey-card__add">+</button></div>
<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden><span></span></p>
<button type="button" class="mizzey-button mizzey-button--primary mizzey-wishlist__move">Move to cart</button></div></article></li>`;
			const html = `<!doctype html><html lang="en"><head><meta charset="utf-8"><style>${ css }</style></head><body style="margin:0">
<div class="mizzey-wishlist"><div class="mizzey-wishlist__banner"><div class="mizzey-wishlist__intro"><div class="mizzey-wishlist__heading"><h1 class="mizzey-wishlist__title">Wishlist</h1><span class="mizzey-wishlist__count">5 saved items</span></div><p class="mizzey-wishlist__lead">Things worth coming back for.</p></div><svg class="mizzey-wishlist__heart" viewBox="6 22 88 74"></svg></div>
<ul class="mizzey-wishlist__list" role="list">${ [ 1, 2, 3, 4, 5 ].map( item ).join( '' ) }</ul></div>
<div class="mizzey-wishlist mizzey-wishlist--empty"><div class="mizzey-wishlist__empty"><h2 class="mizzey-wishlist__empty-title">Your wishlist is empty</h2></div></div></body></html>`;
			const measure = async ( width ) => {
				const page = await browser.newPage( { viewport: { width, height: 900 } } );
				await page.route( ORIGIN + '/**', ( route ) => route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: html } ) );
				await page.goto( ORIGIN + '/my-account/wishlist/' );
				const out = await page.evaluate( () => {
					const style = ( selector ) => getComputedStyle( document.querySelector( selector ) );
					const tops = [ ...document.querySelectorAll( '.mizzey-wishlist__item' ) ].map( ( el ) => Math.round( el.getBoundingClientRect().top ) );
					const [ box, button ] = [ '.mizzey-card', '.mizzey-card__heart' ].map( ( selector ) => document.querySelector( selector ).getBoundingClientRect() );
					return {
						press: [ button.top - box.top, box.right - button.right ].map( Math.round ),
						perRow: tops.filter( ( top ) => top === tops[ 0 ] ).length,
						gap: style( '.mizzey-wishlist__list' ).columnGap,
						banner: style( '.mizzey-wishlist__banner' ).padding,
						radius: style( '.mizzey-wishlist__banner' ).borderRadius,
						title: style( '.mizzey-wishlist__title' ).fontSize,
						heart: style( '.mizzey-wishlist__banner .mizzey-wishlist__heart' ).width,
						move: Math.round( document.querySelector( '.mizzey-wishlist__move' ).getBoundingClientRect().height ),
						quickAdd: style( '.mizzey-wishlist .mizzey-card__action' ).display,
						empty: Math.round( document.querySelector( '.mizzey-wishlist__empty' ).getBoundingClientRect().width ),
					};
				} );
				await page.close();
				return out;
			};
			const wide = await measure( 1440 );
			assert.deepEqual( wide, { press: [ 8, 8 ], perRow: 4, gap: '24px', banner: '28px 40px', radius: '24px', title: '31px', heart: '96px', move: 48, quickAdd: 'none', empty: 640 } );
			const desk = await measure( 1024 );
			assert.equal( desk.perRow, 4 );
			assert.equal( desk.gap, '16px' );
			const phone = await measure( 390 );
			assert.deepEqual( phone, { press: [ 5, 5 ], perRow: 2, gap: '12px', banner: '16px', radius: '24px', title: '23px', heart: '64px', move: 44, quickAdd: 'none', empty: 390 } );
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
