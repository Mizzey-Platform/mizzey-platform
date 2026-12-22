/**
 * Database-free checks of the free delivery box on the cart page (specs/072-cart-screens slice 5, C1-Cart-Desktop and
 * C1-Cart-Phone B1 to B4, C1-Cart-Arabic), measured against the boards' numbers with the theme's own CSS and the cart's
 * script. The markup is the shape mizzey-theme/inc/cart-page.php renders (the mini cart's box, its classes and its
 * stylesheet); t159 checks the server's markup and words. Served by Playwright's request routing on a made-up address,
 * so no site is touched.
 * Run: node mizzey-site/tests/browser/cart-free-delivery-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const JS = ( name ) => fs.readFileSync( path.join( THEME, 'assets', 'js', name ), 'utf8' );
const CSS = [ 'tokens', 'base', 'components', 'mini-cart', 'cart-page', 'cart-only' ].map( ( file ) => fs.readFileSync( path.join( THEME, 'assets', 'css', file + '.css' ), 'utf8' ) ).join( '\n' );
const PICTURE = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="#263b73"/></svg>' );
const VAN = 'data:image/svg+xml,' + encodeURIComponent( '<svg xmlns="http://www.w3.org/2000/svg" width="56" height="27"><rect width="56" height="27" fill="#ff6a4a"/></svg>' );
const TICK = '<svg class="mizzey-icon" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7" fill="none" stroke="currentColor"/></svg>';

const WORDS = {
	amount: [ 'Add ', ' more for free delivery' ],
	items: [ 'Add ', ' more item for free delivery' ],
	itemsMany: [ 'Add ', ' more items for free delivery' ],
};
/** The box as cart-page.php renders it: `form` is amount, items or reached; `where` top (phone) or summary. */
const box = ( where, form, need, percent ) => {
	if ( ! form ) return '';
	const reached = 'reached' === form;
	const [ before, after ] = reached ? [ 'You have free delivery', '' ] : WORDS[ 'items' === form && need > 1 ? 'itemsMany' : form ];
	const amount = reached ? '' : `<strong class="mizzey-minicart__delivery-amount">${ 'amount' === form ? 'EGP ' + need : need }</strong>`;
	const label = reached ? 'Free delivery reached' : percent + ' percent of the way to free delivery';
	return `<div class="mizzey-minicart__delivery mizzey-cart__delivery mizzey-cart__delivery--${ where }${ reached ? ' is-reached' : '' }" style="--mizzey-minicart-fill:${ percent / 100 }">
<span class="mizzey-minicart__delivery-text"><span class="mizzey-minicart__delivery-tick">${ TICK }</span><span>${ before }</span>${ amount }<span>${ after }</span></span>
<span class="mizzey-minicart__track" role="img" aria-label="${ label }"><span class="mizzey-minicart__rail"></span><span class="mizzey-minicart__fill"></span>
<img class="mizzey-minicart__van mizzey-minicart__van--ltr" src="${ VAN }" alt="" width="56" height="27"><img class="mizzey-minicart__van mizzey-minicart__van--rtl" src="${ VAN }" alt="" width="56" height="27">
<span class="mizzey-minicart__free">Free</span><span class="mizzey-minicart__tick">${ TICK }</span></span></div>`;
};

const line = `<li class="mizzey-cart__line" data-key="a1"><span class="mizzey-cart__tile" aria-hidden="true"><img class="mizzey-cart__image" src="${ PICTURE }" alt=""></span>
<div class="mizzey-cart__main"><a class="mizzey-cart__name" href="#">Line a1</a><div class="mizzey-cart__row"><div class="mizzey-cart__prices"><span class="mizzey-cart__price">EGP 470</span></div></div></div></li>`;

const contents = ( form, need, percent ) => `<div class="mizzey-cart__head"><h1 class="mizzey-cart__title" tabindex="-1">Your cart</h1><span class="mizzey-cart__count">1 item</span></div>
<div class="mizzey-cart__grid">${ box( 'top', form, need, percent ) }<section class="mizzey-cart__lines"><form class="mizzey-cart__form"><ul class="mizzey-cart__list" role="list">${ line }</ul></form></section>
<aside class="mizzey-cart__summary"><h2 class="mizzey-cart__summary-title">Order summary</h2>${ box( 'summary', form, need, percent ) }<dl class="mizzey-cart__sums"><div class="mizzey-cart__sum mizzey-cart__sum--total"><dt>Total</dt><dd>EGP 470</dd></div></dl>
<a href="#" class="mizzey-button mizzey-button--primary mizzey-button--large mizzey-button--block mizzey-cart__checkout"><span class="mizzey-button__label">Checkout</span></a></aside></div>
<div class="mizzey-cart-bar"><span class="mizzey-cart-bar__sum"><span class="mizzey-cart-bar__label">Total</span><span class="mizzey-cart-bar__amount">EGP 470</span></span><a href="#" class="mizzey-button mizzey-button--primary mizzey-button--regular mizzey-cart-bar__checkout"><span class="mizzey-button__label">Checkout</span></a></div>`;

const PAGE = ( dir, args ) => `<!doctype html><html lang="${ 'rtl' === dir ? 'ar' : 'en' }" dir="${ dir }"><head><style>${ CSS } body { margin: 0; }</style>
<script type="importmap">{"imports":{"mizzey-theme/stepper":"/stepper.js"}}</script></head><body class="mizzey-cart-page">
<span data-cart-status="{}" aria-live="polite" class="mizzey-visually-hidden"></span>
<div class="mizzey-cart">${ contents( ...args ) }</div><script type="module" src="/cart-page.js"></script></body></html>`;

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
	const open = async ( width, args, { dir = 'ltr', reduced = false } = {} ) => {
		const page = await browser.newPage( { viewport: { width, height: 900 }, reducedMotion: reduced ? 'reduce' : 'no-preference' } );
		await page.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname.endsWith( '.js' ) ) {
				return route.fulfill( { status: 200, contentType: 'text/javascript', body: JS( url.pathname.slice( 1 ) ) } );
			}
			return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: PAGE( dir, args ) } );
		} );
		await page.goto( ORIGIN + '/cart/' );
		await page.waitForTimeout( 100 );
		return page;
	};
	const rect = ( page, selector ) => page.$eval( selector, ( el ) => {
		const r = el.getBoundingClientRect();
		return { top: r.top, bottom: r.bottom, left: r.left, right: r.right, width: r.width, height: r.height };
	} );
	const style = ( page, selector, props ) => page.$eval( selector, ( el, list ) => {
		const s = getComputedStyle( el );
		return Object.fromEntries( list.map( ( p ) => [ p, s.getPropertyValue( p ).replace( /^(\d+\.\d+)px$/, ( all, n ) => Math.round( n ) + 'px' ) ] ) );
	}, props );
	const near = ( got, want, what ) => assert.ok( Math.abs( got - want ) <= 0.6, what + ': ' + got + ' not ' + want );
	const INK = 'rgb(30, 30, 30)';
	const INDIGO = 'rgb(38, 59, 115)';
	const S = '.mizzey-cart__delivery--summary';

	/** The track's drawn geometry for a share p of the way: the fill p wide, the van's start at max(0, p - 50). */
	const geometry = async ( page, scope, p, rtl ) => {
		const track = await rect( page, scope + ' .mizzey-minicart__track' );
		const fill = await rect( page, scope + ' .mizzey-minicart__fill' );
		const rail = await rect( page, scope + ' .mizzey-minicart__rail' );
		const van = await rect( page, scope + ( rtl ? ' .mizzey-minicart__van--rtl' : ' .mizzey-minicart__van--ltr' ) );
		near( fill.width, track.width * p, 'fill width' );
		near( rail.width, track.width, 'rail width' );
		near( track.bottom - rail.bottom, 4, 'rail from the track foot' );
		assert.equal( rail.height, 6 );
		assert.deepEqual( [ van.width, van.height ], [ 56, 27 ] );
		near( track.bottom - van.bottom, 9, 'van from the track foot' );
		const start = rtl ? track.right - van.right : van.left - track.left;
		near( start, 1 === p ? track.width - 52 : Math.max( 0, track.width * p - 50 ), 'van start' );
		return { track, fill, van };
	};

	const desk = await open( 1440, [ 'amount', 530, 47 ] );
	await check( 'B1 far: the box in the summary 16 under "Order summary" and 16 over what follows; padded 16 16 12, corners 20, Tint', async () => {
		assert.equal( await desk.$eval( '.mizzey-cart__delivery--top', ( el ) => getComputedStyle( el ).display ), 'none' );
		near( ( await rect( desk, S ) ).top - ( await rect( desk, '.mizzey-cart__summary-title' ) ).bottom, 16, 'under the title' );
		near( ( await rect( desk, '.mizzey-cart__sums' ) ).top - ( await rect( desk, S ) ).bottom, 16, 'over the sums' );
		const s = await style( desk, S, [ 'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'border-top-left-radius', 'background-color', 'margin-top' ] );
		assert.deepEqual( s, { 'padding-top': '16px', 'padding-right': '16px', 'padding-bottom': '12px', 'padding-left': '16px', 'border-top-left-radius': '20px', 'background-color': 'rgb(238, 241, 250)', 'margin-top': '0px' } );
	} );
	await check( 'B1 the message 13/20 500 in Ink, the amount 700 Indigo on one line; the track 37 high, 4 under it, 40 short of the box end', async () => {
		assert.deepEqual( await style( desk, S + ' .mizzey-minicart__delivery-text', [ 'font-size', 'line-height', 'font-weight', 'color' ] ), { 'font-size': '13px', 'line-height': '20px', 'font-weight': '500', color: INK } );
		assert.deepEqual( await style( desk, S + ' .mizzey-minicart__delivery-amount', [ 'font-weight', 'color', 'white-space' ] ), { 'font-weight': '700', color: INDIGO, 'white-space': 'nowrap' } );
		const text = await rect( desk, S + ' .mizzey-minicart__delivery-text' );
		const track = await rect( desk, S + ' .mizzey-minicart__track' );
		const inner = await desk.$eval( S, ( el ) => el.getBoundingClientRect().right - parseFloat( getComputedStyle( el ).paddingRight ) );
		assert.equal( track.height, 37 );
		near( track.top - text.bottom, 4, 'track under the message' );
		near( inner - track.right, 40, 'room for the Free mark' );
	} );
	await check( 'B1 far at 47%: Rail 6 high 4 from the foot in Rail grey, the fill 47% in Indigo, the van 56x27 9 up at max(0, 47% - 50), the Free mark 36x24 after the track', async () => {
		await geometry( desk, S, 0.47, false );
		assert.equal( ( await style( desk, S + ' .mizzey-minicart__rail', [ 'background-color' ] ) )[ 'background-color' ], 'rgb(220, 224, 233)' );
		assert.equal( ( await style( desk, S + ' .mizzey-minicart__fill', [ 'background-color' ] ) )[ 'background-color' ], INDIGO );
		const mark = await rect( desk, S + ' .mizzey-minicart__free' );
		const track = await rect( desk, S + ' .mizzey-minicart__track' );
		assert.deepEqual( [ mark.width, mark.height ], [ 36, 24 ] );
		near( mark.right - track.right, 40, 'Free mark end' );
		near( mark.bottom - track.bottom, 5, 'Free mark foot' );
	} );
	await check( 'In place: a change moves the fill and the van from where they were to the new share (C1-Motion-Moments), and ends there', async () => {
		await desk.evaluate( ( html ) => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { mizzey_page: { html, count: 1 } } } } ) ), contents( 'amount', 60, 94 ) );
		await desk.waitForTimeout( 120 );
		const track = await rect( desk, S + ' .mizzey-minicart__track' );
		const mid = ( await rect( desk, S + ' .mizzey-minicart__fill' ) ).width / track.width;
		assert.ok( mid > 0.47 && mid < 0.93, 'mid-way share ' + mid );
		await desk.waitForTimeout( 1400 );
		await geometry( desk, S, 0.94, false );
	} );
	await check( 'In place, the change that reaches free delivery: the van drives on from where it was, never there in one frame', async () => {
		const van = () => desk.$eval( S + ' .mizzey-minicart__van--ltr', ( el ) => el.getBoundingClientRect().left );
		const from = await van();
		const first = await desk.evaluate( ( [ html, van ] ) => new Promise( ( done ) => {
			document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { mizzey_page: { html, count: 1 } } } } ) );
			requestAnimationFrame( () => done( document.querySelector( van ).getBoundingClientRect().left ) );
		} ), [ contents( 'reached', null, 100 ), S + ' .mizzey-minicart__van--ltr' ] );
		await desk.waitForTimeout( 1500 );
		const to = await van();
		assert.ok( to - from > 8, `It has a way to go (${ from } to ${ to })` );
		assert.ok( first - from < ( to - from ) / 3, `The first frame: ${ first } on the way from ${ from } to ${ to }` );
		await geometry( desk, S, 1, false );
	} );
	await desk.close();

	const reached = await open( 1440, [ 'reached', null, 100 ] );
	await check( 'B3 reached: a tick 4 before "You have free delivery", the bar full, the van at 100% - 52, the 20 Indigo tick disc 28 past the track end, no Free mark', async () => {
		const tick = await rect( reached, S + ' .mizzey-minicart__delivery-tick' );
		const words = await rect( reached, S + ' .mizzey-minicart__delivery-text > span:nth-child(2)' );
		near( words.left - tick.right, 4, 'tick to words' );
		const { track } = await geometry( reached, S, 1, false );
		const inner = await reached.$eval( S, ( el ) => el.getBoundingClientRect().right - parseFloat( getComputedStyle( el ).paddingRight ) );
		near( inner - track.right, 24, 'room for the tick disc' );
		const disc = await rect( reached, S + ' .mizzey-minicart__tick' );
		assert.deepEqual( [ disc.width, disc.height ], [ 20, 20 ] );
		near( disc.right - track.right, 28, 'disc end' );
		near( disc.bottom - track.bottom, 3, 'disc foot' );
		assert.equal( ( await style( reached, S + ' .mizzey-minicart__tick', [ 'background-color' ] ) )[ 'background-color' ], INDIGO );
		assert.equal( await reached.$eval( S + ' .mizzey-minicart__free', ( el ) => getComputedStyle( el ).display ), 'none' );
	} );
	await reached.close();

	const phone = await open( 390, [ 'items', 1, 67 ] );
	await check( 'B2 on the phone: the box over the lines, 8 under the title row, 358 wide, the first line straight after it; none in the summary', async () => {
		assert.equal( await phone.$eval( S, ( el ) => getComputedStyle( el ).display ), 'none' );
		const top = await rect( phone, '.mizzey-cart__delivery--top' );
		near( top.top - ( await rect( phone, '.mizzey-cart__head' ) ).bottom, 8, 'under the title row' );
		near( top.width, 358, 'box width' );
		near( ( await rect( phone, '.mizzey-cart__line' ) ).top - top.bottom, 0, 'first line after the box' );
		await geometry( phone, '.mizzey-cart__delivery--top', 0.67, false );
	} );
	await phone.close();

	const none = await open( 390, [ '', null, 0 ] );
	await check( 'B4 no rule: no box, and the first line sits 8 under the title row', async () => {
		assert.equal( await none.$( '.mizzey-minicart__delivery' ), null );
		near( ( await rect( none, '.mizzey-cart__line' ) ).top - ( await rect( none, '.mizzey-cart__head' ) ).bottom, 8, 'first line under the title row' );
	} );
	await none.close();

	const arabic = await open( 1440, [ 'amount', 530, 47 ], { dir: 'rtl' } );
	await check( 'Arabic: the van faces left and drives from the right edge, the Free mark at the left end', async () => {
		assert.equal( await arabic.$eval( S + ' .mizzey-minicart__van--ltr', ( el ) => getComputedStyle( el ).display ), 'none' );
		await geometry( arabic, S, 0.47, true );
		const mark = await rect( arabic, S + ' .mizzey-minicart__free' );
		near( ( await rect( arabic, S + ' .mizzey-minicart__track' ) ).left - mark.left, 40, 'Free mark at the left' );
	} );
	await arabic.close();

	const still = await open( 1440, [ 'amount', 530, 47 ], { reduced: true } );
	await check( 'Reduced motion: a change lands at the new share at once', async () => {
		await still.evaluate( ( html ) => document.dispatchEvent( new CustomEvent( 'mizzey-cart-changed', { detail: { cart: { mizzey_page: { html, count: 1 } } } } ) ), contents( 'amount', 60, 94 ) );
		await still.waitForTimeout( 60 );
		await geometry( still, S, 0.94, false );
	} );
	await still.close();

	await browser.close();
	if ( failures.length ) {
		console.log( failures.length + ' failed' );
		process.exitCode = 1;
	}
} )();
