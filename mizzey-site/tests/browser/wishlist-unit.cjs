/**
 * Database-free checks of the Wishlist's Move to cart (mizzey-theme/assets/js/wishlist-page.js, the account fixes,
 * fix 8, C1-Wishlist) in a real browser: the page is served by Playwright's request routing on a made-up address, so no
 * site and no database are touched.
 * Run: node mizzey-site/tests/browser/wishlist-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const SCRIPT = fs.readFileSync( path.join( THEME, 'assets', 'js', 'wishlist-page.js' ), 'utf8' );
const COUNTS = JSON.stringify( [ '0 saved items', '1 saved item', '2 saved items' ] ).replace( /"/g, '&quot;' );

const card = ( id, name ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card" data-product-id="${ id }">
<h3 class="mizzey-card__name"><a href="#">${ name }</a></h3>
<div class="mizzey-wishlist__foot"><p class="mizzey-wishlist__error" role="alert" hidden><svg></svg><span></span></p>
<button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="${ id }">Move to cart</button></div></article></li>`;

// The list as WishlistPage.php prints it inside My Account.
const PAGE = `<!doctype html><html lang="en"><body>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="Couldn’t move it. Please try again.">
<div class="mizzey-wishlist__banner"><h1>Wishlist</h1><span class="mizzey-wishlist__count" data-mizzey-wishlist-count>2 saved items</span></div>
<ul class="mizzey-wishlist__list" role="list">${ card( 11, 'Green powder' ) }${ card( 12, 'Beard kit' ) }</ul>
<template data-mizzey-wishlist-moved><div class="mizzey-wishlist__moved" role="status" tabindex="-1"><span class="mizzey-wishlist__moved-title">Moved to your cart</span><span class="mizzey-wishlist__moved-name"></span><a class="mizzey-wishlist__moved-link" href="/cart/">View cart</a></div></template>
</div><script type="module" src="/wishlist-page.js"></script></body></html>`;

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
	const open = async ( status, body ) => {
		const page = await browser.newPage();
		const posts = [];
		await page.route( ORIGIN + '/**', ( route ) => {
			const request = route.request();
			const url = new URL( request.url() );
			if ( url.pathname === '/wishlist-page.js' ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } );
			}
			if ( request.method() === 'POST' ) {
				posts.push( { url: request.url(), nonce: request.headers()[ 'x-wp-nonce' ] } );
				return route.fulfill( { status, contentType: 'application/json', body: JSON.stringify( body ) } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: PAGE } );
		} );
		await page.goto( ORIGIN + '/my-account/wishlist/' );
		await page.evaluate( () => {
			window.changed = [];
			document.addEventListener( 'mizzey-cart-changed', ( event ) => window.changed.push( event.detail ) );
		} );
		return { page, posts };
	};
	try {
		await check( 'fix 8: Move to cart moves the item in place: the card\'s place says so, the count drops, the cart is told', async () => {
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
		await check( 'fix 8: a refused move (the limit, 429) says the server\'s reason above the card\'s button and changes nothing else', async () => {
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
		await check( 'fix 8: a failed move with no reason says the drawn "Couldn’t move it. Please try again."', async () => {
			const { page } = await open( 500, {} );
			await page.locator( '[data-mizzey-wishlist-move="11"]' ).click();
			await page.waitForSelector( '.mizzey-wishlist__error:not([hidden])' );
			assert.equal( await page.locator( '.mizzey-wishlist__error span' ).first().textContent(), 'Couldn’t move it. Please try again.' );
			await page.close();
		} );
		await check( 'fix 8: a card with options opens its sheet saying Move to cart, unavailable until every option is chosen (C1-Wishlist moved_to_cart step 1)', async () => {
			// The sheet as WishlistPage.php leaves it: nothing chosen, the button off and the hint for the first option.
			// The card's store is stood in for by a click handler on each option, as the store's own sets the marks.
			const group = ( key, label, values ) => `<div class="mizzey-card-picker__group" role="radiogroup" aria-label="${ label }">${ values
				.map( ( v ) => `<button type="button" role="radio" class="mizzey-option" aria-checked="false" aria-disabled="false" data-key="${ key }" data-value="${ v }">${ v }</button>` ).join( '' ) }</div>`;
			const html = `<!doctype html><html lang="en"><body>
<div class="mizzey-wishlist" data-mizzey-wishlist="${ ORIGIN }/wp-json/mizzey/v1/wishlist/items" data-nonce="n0nce" data-counts="${ COUNTS }" data-failed="x">
<ul class="mizzey-wishlist__list" role="list"><li class="mizzey-wishlist__item"><article class="mizzey-card is-variable">
<button class="mizzey-card__add" onclick="this.closest('article').querySelector('dialog').showModal()">+</button>
<dialog class="mizzey-card-picker">${ group( 'size', 'Size', [ '10 oz', '20 oz' ] ) }${ group( 'flavour', 'Flavour', [ 'Lemon' ] ) }
<p class="mizzey-card-picker__error" role="alert" hidden></p><p class="mizzey-wishlist__choose" data-choose="Choose a %s to move it to your cart.">Choose a size to move it to your cart.</p>
<div class="mizzey-card-picker__actions"><button type="button" class="mizzey-card-picker__add" disabled><span class="mizzey-card-picker__label">Move to cart</span></button></div></dialog>
<div class="mizzey-wishlist__foot"><button type="button" class="mizzey-wishlist__move" data-mizzey-wishlist-move="21" data-variable="1">Move to cart</button></div></article></li></ul>
</div><script>document.addEventListener( 'DOMContentLoaded', () => document.querySelectorAll( '[role=radio]' ).forEach( ( b ) => b.addEventListener( 'click', () => {
	b.parentElement.querySelectorAll( '[role=radio]' ).forEach( ( o ) => o.setAttribute( 'aria-checked', o === b ? 'true' : 'false' ) );
	document.querySelector( '.mizzey-card-picker__add' ).disabled = false;
} ) ) );</script><script type="module" src="/wishlist-page.js"></script></body></html>`;
			const page = await browser.newPage();
			await page.route( ORIGIN + '/**', ( route ) => new URL( route.request().url() ).pathname === '/wishlist-page.js'
				? route.fulfill( { status: 200, contentType: 'text/javascript', body: SCRIPT } )
				: route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: html } ) );
			await page.goto( ORIGIN + '/my-account/wishlist/' );
			const state = () => page.evaluate( () => {
				const hint = document.querySelector( '.mizzey-wishlist__choose' );
				const add = document.querySelector( '.mizzey-card-picker__add' );
				return { open: document.querySelector( 'dialog' ).open, label: add.textContent, off: add.disabled, hint: hint.hidden ? '' : hint.textContent };
			} );
			await page.locator( '[data-mizzey-wishlist-move="21"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: true, hint: 'Choose a size to move it to your cart.' } );
			await page.locator( '[data-value="20 oz"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: true, hint: 'Choose a flavour to move it to your cart.' } );
			await page.locator( '[data-value="Lemon"]' ).click();
			assert.deepEqual( await state(), { open: true, label: 'Move to cart', off: false, hint: '' } );
			await page.close();
		} );
		await check( 'fix 8: the C1-Wishlist layout, four to a row from 1024 and two on a phone, with the drawn sizes', async () => {
			const css = [ [ THEME, 'assets', 'css', 'tokens.css' ], [ THEME, 'assets', 'css', 'components.css' ], [ THEME, 'assets', 'css', 'page.css' ],
				[ THEME, '..', 'mizzey-site', 'src', 'Storefront', 'blocks', 'product-card', 'style.css' ] ]
				.map( ( parts ) => fs.readFileSync( path.join( ...parts ), 'utf8' ) ).join( '\n' );
			const item = ( id ) => `<li class="mizzey-wishlist__item"><article class="mizzey-card"><h3 class="mizzey-card__name">Item ${ id }</h3>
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
					return {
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
			assert.deepEqual( wide, { perRow: 4, gap: '24px', banner: '28px 40px', radius: '24px', title: '31px', heart: '96px', move: 48, quickAdd: 'none', empty: 640 } );
			const desk = await measure( 1024 );
			assert.equal( desk.perRow, 4 );
			assert.equal( desk.gap, '16px' );
			const phone = await measure( 390 );
			assert.deepEqual( phone, { perRow: 2, gap: '12px', banner: '16px', radius: '24px', title: '23px', heart: '64px', move: 44, quickAdd: 'none', empty: 390 } );
		} );
	} finally {
		await browser.close();
	}
	if ( failures.length ) {
		process.exitCode = 1;
	}
} )();
