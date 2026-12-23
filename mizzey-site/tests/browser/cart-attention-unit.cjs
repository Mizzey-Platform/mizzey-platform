/**
 * Database-free checks of the cart lines that need attention and of who is shopping (specs/072-cart-screens slice 4,
 * C1-Cart-Desktop and C1-Cart-Phone D1 to D8, F1 to F3, and the closed grouped notice of the 14 December round),
 * measured against the boards' numbers with the theme's own CSS and the cart's script. The markup is the shape
 * mizzey-theme/inc/cart-page.php renders (the notices first in the grid, as contents() puts them); t159 checks the server's markup itself. Served by Playwright's request routing
 * on a made-up address, so no site is touched.
 * Run: node mizzey-site/tests/browser/cart-attention-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const JS = ( name ) => fs.readFileSync( path.join( THEME, 'assets', 'js', name ), 'utf8' );
const CSS = [ 'tokens', 'base', 'components', 'cart-page', 'cart-only' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) ).join( '\n' );
const PICTURE = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const ICON = '<svg class="mizzey-icon" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor"/></svg>';

const stepper = ( key, qty, plusOff ) => `<span class="mizzey-stepper mizzey-cart__stepper" role="group" aria-label="Quantity">
<button type="submit" class="mizzey-stepper__button mizzey-cart__less" aria-label="Decrease quantity"${ qty <= 1 ? ' disabled' : '' }>-</button>
<span class="mizzey-stepper__value" dir="ltr"><span class="mizzey-cart__qty">${ qty }</span></span>
<button type="submit" class="mizzey-stepper__button mizzey-cart__more" aria-label="Increase quantity"${ plusOff ? ' disabled' : '' }>+</button></span>`;
const says = ( kind, text, alert ) => `<p class="mizzey-cart__says mizzey-cart__says--${ kind }"${ alert ? ' role="alert"' : '' }>${ 'limit' === kind ? '' : ICON }<span>${ text }</span></p>`;
const line = ( key, state, row, sentence ) => `<li class="mizzey-cart__line${ state ? ' mizzey-cart__line--' + state : '' }" data-key="${ key }">
<span class="mizzey-cart__tile" aria-hidden="true"><img class="mizzey-cart__image" src="${ PICTURE }" alt=""></span>
<div class="mizzey-cart__main"><a class="mizzey-cart__name" id="mizzey-cart-${ key }" href="#">Line ${ key }</a>
<div class="mizzey-cart__row">${ row }</div>${ sentence }
<div class="mizzey-cart__links"><a class="mizzey-cart__link" href="#">Remove</a><button class="mizzey-cart__link mizzey-cart__move" type="submit">Move to wishlist</button></div></div></li>`;
const prices = ( amount ) => `<div class="mizzey-cart__prices"><span class="mizzey-cart__price">${ amount }</span></div>`;
const close = '<button type="button" class="mizzey-notice__close" aria-label="Close">x</button>';

const PAGE = ( guest, held ) => `<!doctype html><html lang="en"><head><style>${ CSS } body { margin: 0; }</style>
<script type="importmap">{"imports":{"mizzey-theme/stepper":"/stepper.js"}}</script></head><body class="mizzey-cart-page">
<span data-cart-status="{}" aria-live="polite" class="mizzey-visually-hidden"></span>
<div class="mizzey-cart"><div class="mizzey-cart__head"><h1 class="mizzey-cart__title" tabindex="-1">Your cart</h1><span class="mizzey-cart__count">4 items</span></div>
<div class="mizzey-cart__grid"><div class="mizzey-cart__notices">
<div class="mizzey-notice mizzey-notice--warning mizzey-cart__notice mizzey-cart__notice--grouped" role="status"><span class="mizzey-notice__icon" aria-hidden="true">${ ICON }</span>
<div class="mizzey-notice__text"><p class="mizzey-cart__attention-title">Some items in your cart need your attention.</p>
<ul class="mizzey-cart__attention" role="list"><li><span><a href="#mizzey-cart-a2">Line a2</a><span class="mizzey-cart__attention-why">: too many, lower the quantity</span></span></li>
<li><span><a href="#mizzey-cart-a3">Line a3</a><span class="mizzey-cart__attention-why">: out of stock</span></span></li><li><span><span class="mizzey-cart__attention-name">Gone item</span><span class="mizzey-cart__attention-why">: no longer sold, removed</span></span></li></ul></div></div>
<div class="mizzey-notice mizzey-notice--info mizzey-cart__notice" role="status" id="joined"><span class="mizzey-notice__icon" aria-hidden="true">${ ICON }</span><span class="mizzey-notice__text">Your saved cart and the items you just added are together here.</span>${ close }</div>
</div>
<section class="mizzey-cart__lines"><form class="mizzey-cart__form"><ul class="mizzey-cart__list" role="list">
${ line( 'a1', 'limit', prices( 'EGP 5,250' ) + stepper( 'a1', 3, true ), says( 'limit', 'You have reached the limit for this item' ) ) }
${ line( 'a2', 'over', prices( 'EGP 5,250' ) + stepper( 'a2', 3, true ), says( 'over', 'We do not have that many. Please lower the quantity.', true ) ) }
${ line( 'a3', 'out', prices( 'EGP 1,400' ) + '<span class="mizzey-cart__uncounted">Not counted in your total</span>', says( 'out', 'This item is out of stock. Remove it or move it to your wishlist.', true ) ) }
${ line( 'a4', 'unconfirmed', prices( 'EGP 900' ) + stepper( 'a4', 1, false ), says( 'unconfirmed', 'We could not confirm that this is in stock. Please try again in a few minutes.' ) ) }
${ line( 'a5', 'price', prices( 'EGP 3,500' ) + stepper( 'a5', 1, false ), says( 'price', 'The price changed from EGP 3,400 to EGP 3,500 since you added it.' ) ) }
</ul></form></section>
<aside class="mizzey-cart__summary"><h2 class="mizzey-cart__summary-title">Order summary</h2><dl class="mizzey-cart__sums"><div class="mizzey-cart__sum mizzey-cart__sum--total"><dt>Total</dt><dd>EGP 10,890</dd></div></dl>
${ held ? '<button type="button" class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block mizzey-cart__checkout" aria-disabled="true" aria-describedby="mizzey-cart-held"><span class="mizzey-button__label">Checkout</span></button><p class="mizzey-cart__note mizzey-cart__note--held" id="mizzey-cart-held">Check the marked items before you continue.</p>'
		: '<a href="#" class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block mizzey-cart__checkout"><span class="mizzey-button__label">Checkout</span></a>' + ( guest ? '<p class="mizzey-cart__note">No account needed. You can check out as a guest.</p>' : '' ) }
</aside></div>
<div class="mizzey-cart-bar${ held || guest ? ' mizzey-cart-bar--note' : '' }"><span class="mizzey-cart-bar__sum"><span class="mizzey-cart-bar__label">Total</span><span class="mizzey-cart-bar__amount">EGP 10,890</span></span>
${ held ? '<button type="button" class="mizzey-button mizzey-button--primary mizzey-button--regular mizzey-cart-bar__checkout" aria-disabled="true" aria-describedby="mizzey-cart-held-bar"><span class="mizzey-button__label">Checkout</span></button><p class="mizzey-cart-bar__note mizzey-cart__note--held" id="mizzey-cart-held-bar">Check the marked items before you continue.</p>'
		: '<a href="#" class="mizzey-button mizzey-button--primary mizzey-button--regular mizzey-cart-bar__checkout"><span class="mizzey-button__label">Checkout</span></a>' + ( guest ? '<p class="mizzey-cart-bar__note">No account needed. You can check out as a guest.</p>' : '' ) }</div>
</div><script type="module" src="/cart-page.js"></script></body></html>`;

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
	const open = async ( width, { guest = false, held = true, touch = false } = {} ) => {
		const page = await browser.newPage( { viewport: { width, height: 900 }, hasTouch: touch, isMobile: false } );
		await page.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname.endsWith( '.js' ) ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: JS( url.pathname.slice( 1 ) ) } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: PAGE( guest, held ) } );
		} );
		await page.goto( ORIGIN + '/cart/' );
		await page.waitForTimeout( 100 );
		return page;
	};
	const style = ( page, selector, props ) => page.$eval( selector, ( el, list ) => {
		const s = getComputedStyle( el );
		const box = el.getBoundingClientRect();
		// Chromium names flex-start "flow-start" in some builds, and 13 x 1.5385 is 20.0005.
		const value = ( p ) => s.getPropertyValue( p ).replace( /^flow-/, 'flex-' ).replace( /^(\d+\.\d+)px$/, ( all, n ) => Math.round( n ) + 'px' );
		return Object.fromEntries( list.map( ( p ) => [ p, 'width' === p ? box.width : 'height' === p ? box.height : value( p ) ] ) );
	}, props );
	const gap = ( page, upper, lower ) => page.evaluate( ( [ a, b ] ) => document.querySelector( b ).getBoundingClientRect().top - document.querySelector( a ).getBoundingClientRect().bottom, [ upper, lower ] );
	const SENTENCE = [ 'font-size', 'line-height', 'font-weight' ];
	const INK = 'rgb(30, 30, 30)';
	const MUTED = 'rgb(91, 100, 128)';
	const INDIGO = 'rgb(38, 59, 115)';
	const QUIET = 'rgb(238, 241, 250)';

	const desk = await open( 1440 );
	await check( 'D1 the "+" is off at its limit, minus works, and the quiet sentence sits at the end in Muted 13/20 500', async () => {
		assert.equal( await desk.$eval( '[data-key=a1] .mizzey-cart__more', ( b ) => b.disabled ), true );
		assert.equal( await desk.$eval( '[data-key=a1] .mizzey-cart__less', ( b ) => b.disabled ), false );
		const s = await style( desk, '[data-key=a1] .mizzey-cart__says', [ ...SENTENCE, 'color', 'text-align', 'align-self' ] );
		assert.deepEqual( s, { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: MUTED, 'text-align': 'end', 'align-self': 'flex-end' } );
	} );
	await check( 'D2 too many: the sentence is an alert in Ink 13/20 500, a Danger 20 icon 4 before it, "+" off', async () => {
		const s = await style( desk, '[data-key=a2] .mizzey-cart__says', [ ...SENTENCE, 'color', 'display', 'column-gap', 'align-items' ] );
		assert.deepEqual( s, { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: INK, display: 'flex', 'column-gap': '4px', 'align-items': 'flex-start' } );
		const icon = await style( desk, '[data-key=a2] .mizzey-cart__says svg', [ 'color', 'width', 'flex-shrink' ] );
		assert.deepEqual( icon, { color: 'rgb(205, 41, 73)', width: 20, 'flex-shrink': '0' } );
	} );
	await check( 'D3 out of stock: picture at .6, name and price in Muted (price 16/24 500), "Not counted in your total" 13/20, no stepper', async () => {
		assert.equal( ( await style( desk, '[data-key=a3] .mizzey-cart__image', [ 'opacity' ] ) ).opacity, '0.6' );
		assert.equal( ( await style( desk, '[data-key=a3] .mizzey-cart__name', [ 'color' ] ) ).color, MUTED );
		assert.deepEqual( await style( desk, '[data-key=a3] .mizzey-cart__price', [ 'color', 'font-size', 'line-height', 'font-weight' ] ), { color: MUTED, 'font-size': '16px', 'line-height': '24px', 'font-weight': '500' } );
		assert.deepEqual( await style( desk, '[data-key=a3] .mizzey-cart__uncounted', [ 'color', ...SENTENCE ] ), { color: MUTED, 'font-size': '13px', 'line-height': '20px', 'font-weight': '500' } );
		assert.equal( await desk.$( '[data-key=a3] .mizzey-stepper' ), null );
		assert.equal( ( await style( desk, '[data-key=a3] .mizzey-cart__says svg', [ 'color' ] ) ).color, 'rgb(205, 41, 73)' );
	} );
	await check( 'D5 not confirmed: a Warning icon, the sentence in Ink, the stepper as usual; D6 price changed: an Indigo icon, not a sale', async () => {
		assert.equal( ( await style( desk, '[data-key=a4] .mizzey-cart__says svg', [ 'color' ] ) ).color, 'rgb(145, 99, 0)' );
		assert.equal( await desk.$eval( '[data-key=a4] .mizzey-cart__more', ( b ) => b.disabled ), false );
		assert.equal( ( await style( desk, '[data-key=a5] .mizzey-cart__says svg', [ 'color' ] ) ).color, INDIGO );
		assert.equal( ( await style( desk, '[data-key=a5] .mizzey-cart__says', [ 'color' ] ) ).color, INK );
	} );
	await check( 'D7 one grouped notice on the lines column (as wide as the lines, 840 at 1440): Warning tile, heading 32 high, rows 28 high 8 apart with a 4x4 Muted dot, the name a 500 Indigo link', async () => {
		const n = await style( desk, '.mizzey-cart__notice--grouped', [ 'align-items', 'width', 'border-top-left-radius' ] );
		const lines = ( await style( desk, '.mizzey-cart__lines', [ 'width' ] ) ).width;
		assert.deepEqual( { ...n, width: Math.round( n.width ) }, { 'align-items': 'flex-start', width: Math.round( lines ), 'border-top-left-radius': '16px' } );
		assert.equal( Math.round( n.width ), 840 );
		assert.equal( ( await style( desk, '.mizzey-cart__notice--grouped .mizzey-notice__icon', [ 'background-color' ] ) )[ 'background-color' ], 'rgb(253, 239, 212)' );
		const title = await style( desk, '.mizzey-cart__attention-title', [ 'height', 'font-weight', 'margin-top' ] );
		assert.deepEqual( { ...title, height: Math.round( title.height ) }, { height: 32, 'font-weight': '500', 'margin-top': '0px' } );
		const row = await style( desk, '.mizzey-cart__attention > li', [ 'height', 'display', 'column-gap', 'align-items' ] );
		assert.deepEqual( { ...row, height: Math.round( row.height ) }, { height: 28, display: 'flex', 'column-gap': '8px', 'align-items': 'baseline' } );
		const dot = await desk.$eval( '.mizzey-cart__attention > li', ( li ) => {
			const s = getComputedStyle( li, '::before' );
			return [ s.width, s.height, s.backgroundColor, s.borderRadius ];
		} );
		assert.deepEqual( dot, [ '4px', '4px', MUTED, '999px' ] );
		assert.deepEqual( await style( desk, '.mizzey-cart__attention a', [ 'color', 'font-weight' ] ), { color: INDIGO, 'font-weight': '500' } );
		assert.equal( ( await style( desk, '.mizzey-cart__attention-why', [ 'color' ] ) ).color, MUTED );
		assert.equal( await gap( desk, '.mizzey-cart__attention-title', '.mizzey-cart__attention' ), 4 );
	} );
	await check( 'D8 Checkout held: 56 high, Quiet fill, Muted words, no shadow, default cursor; the sentence 12 under it in Ink 13/20 500, centred', async () => {
		const b = await style( desk, '.mizzey-cart__summary .mizzey-cart__checkout', [ 'height', 'background-color', 'color', 'box-shadow', 'cursor' ] );
		assert.deepEqual( b, { height: 56, 'background-color': QUIET, color: MUTED, 'box-shadow': 'none', cursor: 'default' } );
		const p = await style( desk, '#mizzey-cart-held', [ ...SENTENCE, 'color', 'text-align' ] );
		assert.deepEqual( p, { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: INK, 'text-align': 'center' } );
		assert.equal( await gap( desk, '.mizzey-cart__summary .mizzey-cart__checkout', '#mizzey-cart-held' ), 12 );
	} );
	await check( 'D4 F2 a notice of its own keeps its Close; Close takes it away in place and the heading takes the focus', async () => {
		await desk.focus( '#joined .mizzey-notice__close' );
		await desk.keyboard.press( 'Enter' );
		assert.equal( await desk.$( '#joined' ), null );
		assert.equal( await desk.evaluate( () => document.activeElement.className ), 'mizzey-cart__title' );
	} );
	await desk.close();

	const guest = await open( 1440, { guest: true, held: false } );
	await check( 'F1 the guest line 12 under Checkout in Muted 13/20 500, centred', async () => {
		const p = await style( guest, '.mizzey-cart__summary .mizzey-cart__note', [ ...SENTENCE, 'color', 'text-align' ] );
		assert.deepEqual( p, { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: MUTED, 'text-align': 'center' } );
		assert.equal( await gap( guest, '.mizzey-cart__summary .mizzey-cart__checkout', '.mizzey-cart__summary .mizzey-cart__note' ), 12 );
	} );
	await guest.close();

	const phone = await open( 390, { touch: true } );
	await check( 'D8 on the phone bar: the row 52 high, the held button Quiet, the sentence 8 under the row, centred in Ink; the page keeps room for it', async () => {
		assert.equal( ( await style( phone, '.mizzey-cart-bar__checkout', [ 'background-color' ] ) )[ 'background-color' ], QUIET );
		const p = await style( phone, '.mizzey-cart-bar__note', [ ...SENTENCE, 'color', 'text-align', 'width' ] );
		assert.deepEqual( { ...p, width: Math.round( p.width ) }, { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: INK, 'text-align': 'center', width: 358 } );
		assert.equal( await gap( phone, '.mizzey-cart-bar__checkout', '.mizzey-cart-bar__note' ), 8 );
		const room = await phone.evaluate( () => parseFloat( getComputedStyle( document.body ).getPropertyValue( '--mizzey-bottom-bar' ) ) || getComputedStyle( document.body ).getPropertyValue( '--mizzey-bottom-bar' ) );
		const bar = await phone.$eval( '.mizzey-cart-bar', ( el ) => el.getBoundingClientRect().height );
		assert.ok( String( room ).includes( 'calc' ) || room >= bar, 'room ' + room + ' for a bar of ' + bar );
	} );
	await check( 'D7 on the phone the grouped notice is the column wide (358); a tap on Close leaves no ring', async () => {
		assert.equal( ( await style( phone, '.mizzey-cart__notice--grouped', [ 'width' ] ) ).width, 358 );
		await phone.tap( '#joined .mizzey-notice__close' );
		const ring = await phone.evaluate( () => document.activeElement.matches( ':focus-visible' ) );
		assert.equal( ring, false );
	} );
	await phone.close();

	await browser.close();
	if ( failures.length ) {
		console.log( failures.length + ' failed' );
		process.exitCode = 1;
	}
} )();
