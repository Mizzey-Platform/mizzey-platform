/**
 * Database-free checks of the checkout steps' spacing against the C1 Checkout boards (C1-Checkout-Desktop and -Phone:
 * ck-address, ck-shipping-method, ck-payment-method, ck-review-place-order and the Checkout steps rows), the order note's
 * count, and the Kind of place label. The steps are written here as checkout-page.php prints them and served with the
 * theme's own stylesheets and script on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/checkout-steps-unit.cjs
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'fonts', 'base', 'components', 'cart-page', 'checkout-page' ];
const TYPES = { '.css': 'text/css', '.js': 'text/javascript', '.woff2': 'font/woff2' };

const head = ( n, title ) => `<div class="mizzey-checkout__section-head"><span class="mizzey-checkout__number is-current" aria-hidden="true">${ n }</span><h2 class="mizzey-checkout__section-title">${ title }</h2></div>`;
const closed = ( n, title ) => `<section class="mizzey-checkout__closed"><span class="mizzey-checkout__number" aria-hidden="true">${ n }</span><h2 class="mizzey-checkout__closed-title">${ title }</h2></section>`;
const done = ( step, title, line ) => `<div class="mizzey-checkout__done mizzey-checkout__done--${ step }"><span class="mizzey-checkout__number is-done" aria-hidden="true"><svg width="16" height="16"></svg></span><div class="mizzey-checkout__done-text"><h2 class="mizzey-checkout__done-title">${ title }</h2><p class="mizzey-checkout__done-line">${ line }</p></div><a class="mizzey-checkout__change" href="#">Change</a></div>`;
const method = ( name, note, checked ) => `<label class="mizzey-checkout__method"><input type="radio" name="method" class="mizzey-checkout__method-input"${ checked ? ' checked' : '' }><span class="mizzey-checkout__method-dot" aria-hidden="true"></span><span class="mizzey-checkout__method-text"><span class="mizzey-checkout__method-name">${ name }</span><span class="mizzey-checkout__method-estimate">${ note }</span></span></label>`;
const field = ( id, label ) => `<div class="mizzey-field"><label class="mizzey-field__label" for="${ id }">${ label }</label><span class="mizzey-field__box"><input type="text" class="mizzey-field__control" id="${ id }"><span class="mizzey-field__line" aria-hidden="true"></span></span><span class="mizzey-field__message"></span></div>`;
const chip = ( label ) => `<label class="mizzey-checkout__chip"><input type="radio" name="place"><span>${ label }</span></label>`;
const doneAddress = `<section class="mizzey-checkout__section is-done">${ done( 'address', 'Address', 'Mina, 12 Nile Street, Cairo' ) }</section>`;

const STEPS = {
	address: `<section class="mizzey-checkout__section">${ head( 1, 'Address' ) }<form class="mizzey-checkout__form"><div class="mizzey-checkout__fields">${ field( 'district', 'District or neighbourhood' ) }<fieldset class="mizzey-checkout__kind" role="radiogroup"><legend class="mizzey-field__label">Kind of place</legend><div class="mizzey-checkout__chips">${ chip( 'Apartment' ) }${ chip( 'Villa or house' ) }${ chip( 'Office' ) }</div><span class="mizzey-field__message"></span></fieldset>${ field( 'street', 'Street or compound' ) }</div></form></section><div class="mizzey-checkout__shipping-host"></div>${ closed( 2, 'Shipping' ) }${ closed( 3, 'Payment' ) }${ closed( 4, 'Review' ) }`,
	payment: `${ doneAddress }<div class="mizzey-checkout__shipping-host">${ done( 'shipping', 'Shipping', 'Flat, EGP 50' ) }</div><section class="mizzey-checkout__section mizzey-checkout__payment">${ head( 3, 'Payment' ) }<form class="mizzey-checkout__payment-form"><div class="mizzey-checkout__methods" role="radiogroup" aria-label="Payment method">${ method( 'Card', 'Visa, Mastercard or Meeza', true ) }${ method( 'Cash on delivery', 'Pay in cash when your order arrives', false ) }</div><button type="submit" class="mizzey-button mizzey-checkout__continue mizzey-button--primary mizzey-button--large mizzey-button--block"><span class="mizzey-button__label">Continue to review</span></button></form></section>${ closed( 4, 'Review' ) }`,
	review: `${ doneAddress }<div class="mizzey-checkout__shipping-host">${ done( 'shipping', 'Shipping', 'Flat, EGP 50' ) }</div>${ done( 'payment', 'Payment', 'Cash on delivery' ) }<section class="mizzey-checkout__section mizzey-checkout__review">${ head( 4, 'Review' ) }<div class="mizzey-checkout__order-note"><label class="mizzey-checkout__order-note-label" for="mizzey-checkout-note">Order notes <span class="mizzey-checkout__optional">(optional)</span></label><textarea class="mizzey-checkout__order-note-field" id="mizzey-checkout-note" name="note" rows="3" maxlength="1000"></textarea><span class="mizzey-checkout__note-count" id="mizzey-checkout-note-count" dir="ltr" hidden data-checkout-note-count data-near-at="900" data-near="100 characters left." data-limit="You have reached the limit of 1,000 characters.">0/1,000</span><span class="mizzey-visually-hidden" role="status" data-checkout-note-said></span></div></section>`,
};

const page = ( step, lang ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js"}}</script></head>
<body><main class="mizzey-checkout"><div class="mizzey-checkout__page"><div class="mizzey-checkout__main">${ STEPS[ step ] }</div></div></main>
<script type="module" src="/theme/assets/js/checkout-page.js"></script></body></html>`;

// The board's measures, desktop and phone (C1 Checkout boards, read with numbers).
const BOARD = {
	gap: 12, toFirst: 16, option: 72, between: 8, toButton: 16, button: 52, done: 64, closed: 56, radius: 20,
	title: { en: { 1440: [ 20, 28 ], 390: [ 19, 25 ] }, ar: { 1440: [ 21, 30 ], 390: [ 20, 28 ] } },
};

( async () => {
	const loaded = loadPlaywright();
	if ( ! loaded ) {
		console.log( 'SKIP: Playwright was not found.' );
		return;
	}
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
	const serve = async ( browser, step, lang, options ) => {
		const tab = await browser.newPage( options );
		await tab.route( ORIGIN + '/**', ( route ) => {
			const url = new URL( route.request().url() );
			if ( url.pathname === '/' ) {
				return route.fulfill( { status: 200, contentType: 'text/html; charset=utf-8', body: page( step, lang ) } );
			}
			const file = path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
			if ( url.pathname.startsWith( '/theme/' ) && fs.existsSync( file ) ) {
				return route.fulfill( { status: 200, contentType: TYPES[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } );
			}
			return route.fulfill( { status: 404, body: '' } );
		} );
		await tab.goto( ORIGIN + '/' );
		await tab.evaluate( () => document.fonts.ready );
		return tab;
	};
	// Every rectangle the checks need, rounded to whole pixels.
	const measure = ( tab ) => tab.evaluate( () => {
		const box = ( el ) => {
			const r = el.getBoundingClientRect();
			return { top: Math.round( r.top ), bottom: Math.round( r.bottom ), left: Math.round( r.left ), right: Math.round( r.right ), height: Math.round( r.height ) };
		};
		const all = ( selector ) => [ ...document.querySelectorAll( selector ) ].filter( ( el ) => el.getBoundingClientRect().height > 0 );
		const one = ( selector ) => all( selector )[ 0 ];
		const cards = all( '.mizzey-checkout__section, .mizzey-checkout__done--shipping, .mizzey-checkout__done--payment, .mizzey-checkout__closed' )
			.filter( ( el ) => ! el.closest( '.mizzey-checkout__section' ) || el.matches( '.mizzey-checkout__section' ) ).map( box );
		const title = one( '.mizzey-checkout__section-title' );
		const style = title ? getComputedStyle( title ) : null;
		const shaped = ( selector ) => all( selector ).map( ( el ) => ( { ...box( el ), radius: getComputedStyle( el ).borderStartStartRadius, shadow: getComputedStyle( el ).boxShadow } ) );
		return {
			cards,
			head: one( '.mizzey-checkout__section-head' ) && box( one( '.mizzey-checkout__section:not(.is-done) .mizzey-checkout__section-head' ) ),
			title: style && { size: parseFloat( style.fontSize ), line: Math.round( parseFloat( style.lineHeight ) ), weight: style.fontWeight },
			methods: all( '.mizzey-checkout__method' ).map( box ),
			button: one( '.mizzey-checkout__continue' ) && box( one( '.mizzey-checkout__continue' ) ),
			done: shaped( '.mizzey-checkout__section.is-done, .mizzey-checkout__done--shipping, .mizzey-checkout__done--payment' ),
			closed: shaped( '.mizzey-checkout__closed' ),
			labels: all( '.mizzey-field__label' ).map( ( el ) => ( { ...box( el ), legend: el.tagName === 'LEGEND', font: getComputedStyle( el ).font, color: getComputedStyle( el ).color } ) ),
			firstField: one( '.mizzey-field' ) && box( one( '.mizzey-field' ) ),
			note: one( '.mizzey-checkout__order-note-label' ) && box( one( '.mizzey-checkout__order-note-label' ) ),
		};
	} );

	const chromium = await loaded.pw.chromium.launch( loaded.launch );
	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const width of [ 1440, 390 ] ) {
			const tag = `[${ lang } ${ width }]`;
			const options = { viewport: { width, height: 1200 } };
			for ( const step of [ 'address', 'payment', 'review' ] ) {
				const tab = await serve( chromium, step, lang, options );
				const m = await measure( tab );
				await check( `${ tag } ${ step }: the step cards sit ${ BOARD.gap } apart`, () => {
					m.cards.slice( 1 ).forEach( ( card, i ) => assert.equal( card.top - m.cards[ i ].bottom, BOARD.gap, `after card ${ i + 1 }` ) );
				} );
				await check( `${ tag } ${ step }: the step title is the board's black title type`, () => {
					assert.deepEqual( [ m.title.size, m.title.line, m.title.weight ], [ ...BOARD.title[ lang ][ width ], '900' ] );
				} );
				if ( 'address' === step ) {
					await check( `${ tag } address: Kind of place starts where every other label starts, in the same type and colour`, () => {
						const legend = m.labels.find( ( l ) => l.legend );
						const others = m.labels.filter( ( l ) => ! l.legend );
						others.forEach( ( l ) => {
							assert.equal( 'ar' === lang ? legend.right : legend.left, 'ar' === lang ? l.right : l.left );
							assert.equal( legend.font, l.font );
							assert.equal( legend.color, l.color );
						} );
					} );
					await check( `${ tag } address: the first field sits ${ BOARD.toFirst } under the title`, () => assert.equal( m.firstField.top - m.head.bottom, BOARD.toFirst ) );
					await check( `${ tag } address: an upcoming step is a ${ BOARD.closed } high row, radius ${ BOARD.radius }`, () => {
						m.closed.forEach( ( row ) => assert.deepEqual( [ row.height, row.radius ], [ BOARD.closed, BOARD.radius + 'px' ] ) );
					} );
				}
				if ( 'payment' === step ) {
					await check( `${ tag } payment: the options sit ${ BOARD.toFirst } under the title, ${ BOARD.option } high and ${ BOARD.between } apart`, () => {
						assert.equal( m.methods[ 0 ].top - m.head.bottom, BOARD.toFirst );
						m.methods.forEach( ( o ) => assert.equal( o.height, BOARD.option ) );
						assert.equal( m.methods[ 1 ].top - m.methods[ 0 ].bottom, BOARD.between );
					} );
					await check( `${ tag } payment: Continue to review is ${ BOARD.button } high, ${ BOARD.toButton } under the options`, () => {
						assert.equal( m.button.height, BOARD.button );
						assert.equal( m.button.top - m.methods.at( -1 ).bottom, BOARD.toButton );
					} );
				}
				if ( 'review' === step ) {
					await check( `${ tag } review: every done step is a ${ BOARD.done } high card, radius ${ BOARD.radius }, a hairline and no lift`, () => {
						assert.equal( m.done.length, 3 );
						m.done.forEach( ( row ) => {
							assert.deepEqual( [ row.height, row.radius ], [ BOARD.done, BOARD.radius + 'px' ] );
							assert.match( row.shadow, /inset/ );
						} );
					} );
					await check( `${ tag } review: the note's label sits ${ BOARD.toFirst } under the title`, () => assert.equal( m.note.top - m.head.bottom, BOARD.toFirst ) );
					await check( `${ tag } review: the note counts as typed at the end edge, says only near and at the limit, and has no grip`, async () => {
						const field = tab.locator( '#mizzey-checkout-note' );
						await field.fill( 'abc' );
						const read = () => tab.evaluate( () => {
							const count = document.querySelector( '[data-checkout-note-count]' );
							const note = document.getElementById( 'mizzey-checkout-note' );
							const a = count.getBoundingClientRect();
							const b = note.getBoundingClientRect();
							return { text: count.textContent, hidden: count.hidden, said: document.querySelector( '[data-checkout-note-said]' ).textContent,
								described: note.getAttribute( 'aria-describedby' ), resize: getComputedStyle( note ).resize,
								end: Math.round( document.dir === 'rtl' ? a.left - b.left : b.right - a.right ), under: Math.round( a.top - b.bottom ) };
						} );
						let now = await read();
						assert.deepEqual( [ now.text, now.hidden, now.said, now.described, now.resize, now.end, now.under ], [ '3/1,000', false, '', 'mizzey-checkout-note-count', 'none', 0, 4 ] );
						await field.fill( 'a'.repeat( 899 ) );
						assert.equal( ( await read() ).said, '' );
						await field.fill( 'a'.repeat( 900 ) );
						now = await read();
						assert.deepEqual( [ now.text, now.said ], [ '900/1,000', '100 characters left.' ] );
						await field.fill( 'a'.repeat( 1000 ) );
						now = await read();
						assert.deepEqual( [ now.text, now.said ], [ '1,000/1,000', 'You have reached the limit of 1,000 characters.' ] );
					} );
				}
				await tab.close();
			}
		}
	}
	await chromium.close();

	// WebKit with touch: tapping an option leaves no ring and no tap highlight on it.
	const webkit = await loaded.pw.webkit.launch( { headless: true } );
	for ( const lang of [ 'en', 'ar' ] ) {
		const tab = await serve( webkit, 'payment', lang, { viewport: { width: 390, height: 900 }, hasTouch: true, isMobile: true } );
		await tab.locator( '.mizzey-checkout__method' ).nth( 1 ).tap();
		await check( `[webkit ${ lang } 390 touch] payment: no ring after tapping an option`, async () => {
			const seen = await tab.evaluate( () => {
				const option = document.querySelectorAll( '.mizzey-checkout__method' )[ 1 ];
				const input = option.querySelector( 'input' );
				const a = getComputedStyle( option );
				const b = getComputedStyle( input );
				const focus = document.activeElement && document.activeElement !== document.body ? getComputedStyle( document.activeElement ) : null;
				return { checked: input.checked, outline: [ a.outlineStyle, b.outlineStyle, focus ? focus.outlineStyle : 'none' ], tap: a.getPropertyValue( '-webkit-tap-highlight-color' ) };
			} );
			assert.equal( seen.checked, true );
			assert.deepEqual( seen.outline, [ 'none', 'none', 'none' ] );
			assert.ok( ! seen.tap || seen.tap === 'rgba(0, 0, 0, 0)', 'tap highlight ' + seen.tap );
		} );
		await tab.close();
	}
	await webkit.close();

	if ( failures.length ) {
		console.log( `\n${ failures.length } failed` );
		process.exitCode = 1;
	}
} )();
