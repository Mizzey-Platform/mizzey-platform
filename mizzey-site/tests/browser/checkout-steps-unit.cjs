/**
 * Database-free checks of the checkout steps' spacing against the C1 Checkout boards (C1-Checkout-Desktop and -Phone:
 * ck-address, ck-shipping-method, ck-payment-method, ck-review-place-order and the Checkout steps rows), the order
 * note, and the Kind of place label. The steps are written here as checkout-page.php prints them and served with the
 * theme's own stylesheets and script on a made-up address, so no site and no database are touched.
 * Run: node mizzey-site/tests/browser/checkout-steps-unit.cjs [landing]
 * MIZZEY_CHECKOUT_PAGE_JS=<file> serves another checkout-page.js to the landing checks, to see them fail before a fix.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { loadPlaywright, THEME } = require( './_theme-preview.cjs' );

const ORIGIN = 'http://store.test';
const STYLES = [ 'tokens', 'fonts', 'base', 'components', 'cart-page', 'checkout-page', 'policies' ];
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
	review: `${ doneAddress }<div class="mizzey-checkout__shipping-host">${ done( 'shipping', 'Shipping', 'Flat, EGP 50' ) }</div>${ done( 'payment', 'Payment', 'Cash on delivery' ) }<section class="mizzey-checkout__section mizzey-checkout__review">${ head( 4, 'Review' ) }<div class="mizzey-checkout__order-note"><label class="mizzey-checkout__order-note-label" for="mizzey-checkout-note">Order notes <span class="mizzey-checkout__optional">(optional)</span></label><textarea class="mizzey-checkout__order-note-field" id="mizzey-checkout-note" name="note" rows="3" maxlength="1000"></textarea></div></section>`,
};

// The summary as summary() prints it beside a step, with the guest pills over the step and the free delivery note in it.
const sum = ( name, value, after = '' ) => `<div class="mizzey-cart__sum${ after ? ' mizzey-checkout__sum-delivery' : '' }"><dt>${ name }</dt><dd>${ value }</dd>${ after }</div>`;
const buying = ( step ) => `<main class="mizzey-checkout" data-step="${ step }"><div class="mizzey-checkout__page"><div class="mizzey-checkout__main"><h1 class="mizzey-checkout__title">Checkout</h1><div class="mizzey-checkout__who"><p>No account needed</p></div>${ 'address' === step ? STEPS.address : doneAddress }<p class="mizzey-checkout__free">Free delivery on orders over EGP 1,000</p><div class="mizzey-policies__text"><a href="#">Returns</a></div></div>
<div class="mizzey-checkout__summary-host"><aside class="mizzey-checkout__summary"><h2 class="mizzey-checkout__summary-title">Order summary</h2><ul class="mizzey-checkout__lines"><li class="mizzey-checkout__line"><span class="mizzey-checkout__line-tile"></span><span class="mizzey-checkout__line-text"><span class="mizzey-checkout__line-name">Kettle</span></span></li></ul>
<div class="mizzey-cart__code"><button type="button" class="mizzey-cart__code-toggle">Have a code?</button></div><dl class="mizzey-cart__sums">${ sum( 'Subtotal', 'EGP 1,750' ) }${ sum( 'Delivery', 'Free', '<dd class="mizzey-checkout__later">Free delivery on orders over EGP 1,000</dd>' ) }<div class="mizzey-cart__sum mizzey-cart__sum--total"><dt>Total</dt><dd>EGP 1,750</dd></div></dl></aside></div></div></main>`;

const page = ( step, lang ) => `<!doctype html><html lang="${ lang }" dir="${ lang === 'ar' ? 'rtl' : 'ltr' }"><head><meta name="viewport" content="width=device-width, initial-scale=1">
${ STYLES.map( ( name ) => `<link rel="stylesheet" href="/theme/assets/css/${ name }.css">` ).join( '' ) }
<script src="/theme/assets/js/checkout-history.js"></script><script type="importmap">{"imports":{"mizzey-theme/phone":"/theme/assets/js/phone.js"}}</script></head>
<body>${ step === 'journey' ? JOURNEY : step.startsWith( 'buying-' ) ? buying( step.slice( 7 ) ) : `<main class="mizzey-checkout"><div class="mizzey-checkout__page"><div class="mizzey-checkout__main">${ STEPS[ step ] }</div></div></main>` }
<script type="module" src="/theme/assets/js/checkout-page.js"></script></body></html>`;

// The four steps with the parts checkout-page.js reads, long enough to press Continue from low in the Address form.
const section = ( step, title, body ) => `<section class="mizzey-checkout__section" data-checkout-${ step } hidden><div class="mizzey-checkout__section-head"><h2 class="mizzey-checkout__section-title" id="mizzey-checkout-${ step }-title" tabindex="-1">${ title }</h2></div>${ body }</section>`;
const change = ( step ) => `<div class="mizzey-checkout__done" data-checkout-done-step="${ step }" hidden><span data-checkout-done-line="${ step }"></span><a href="/?step=${ step }" data-checkout-change-step="${ step }">Change</a></div>`;
const JOURNEY = `<main class="mizzey-checkout" data-checkout data-step="address" data-cart="/cart" data-store-nonce="n" data-messages="{}"><div class="mizzey-checkout__page"><div class="mizzey-checkout__main"><h1 class="mizzey-checkout__title">Checkout</h1>
<section class="mizzey-checkout__section" data-checkout-address><div class="mizzey-checkout__section-head"><h2 class="mizzey-checkout__section-title" id="mizzey-checkout-address" tabindex="-1">Address</h2></div>
<div data-checkout-done hidden><span data-checkout-done-line></span><a href="/" data-checkout-change data-checkout-change-step="address">Change</a></div>
<div data-checkout-open><form data-checkout-form action="/address" method="post" novalidate><div data-checkout-alert hidden tabindex="-1"><span data-checkout-alert-text></span></div>
${ Array.from( { length: 14 }, ( _, at ) => field( `low-${ at }`, `Field ${ at }` ) ).join( '' ) }<button class="mizzey-button" data-checkout-continue data-mizzey-busy="Checking">Continue to shipping</button></form></div></section>
${ change( 'shipping' ) }${ section( 'shipping', 'Shipping', `<form data-checkout-shipping-form action="/shipping" method="post">${ method( 'Flat', '', true ) }<button class="mizzey-button" data-checkout-to-payment data-mizzey-busy="Checking">Continue to payment</button></form>` ) }
${ change( 'payment' ) }${ section( 'payment', 'Payment', `<form data-checkout-payment-form action="/payment" method="post">${ method( 'Card', '', true ) }${ method( 'Cash', '', false ) }<button class="mizzey-button" data-checkout-to-review data-mizzey-busy="Checking">Continue to review</button></form>` ) }
${ section( 'review', 'Review', '<div data-checkout-terms></div>' ) }</div>
<div data-checkout-part="summary" style="block-size: 500px"></div></div></main><footer style="block-size: 1300px">Footer</footer>`;

// A phone's keyboard, as far as a desktop engine can stand in for it: it opens with a field's focus, takes what is
// seen down to 390 and pans it down to a field that stands under it, and goes within a quarter of a second once the
// field has lost the focus.
const KEYBOARD = `{ let open = false, pan = 0;
	const real = Object.getOwnPropertyDescriptor(VisualViewport.prototype, 'height').get;
	Object.defineProperty(visualViewport, 'height', { get: () => open ? 390 : real.call(visualViewport) });
	Object.defineProperty(visualViewport, 'offsetTop', { get: () => open ? pan : 0 });
	const turn = () => { const now = Boolean(document.activeElement?.matches('input[type="text"]')); if (now !== open) { open = now; pan = now ? Math.min(454, Math.max(0, document.activeElement.getBoundingClientRect().bottom - 370)) : 0; visualViewport.dispatchEvent(new Event('resize')); } };
	setInterval(turn, 250); }`;

/** Every step opens at its title, at the top of what is seen: going on, by Change, and by the browser's Back. */
const landing = async ( browser, engine, lang, { keyboard = false, reduced = false } = {} ) => {
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, reducedMotion: reduced ? 'reduce' : 'no-preference' } );
	const tab = await context.newPage();
	const errors = [];
	tab.on( 'pageerror', ( error ) => errors.push( error.message ) );
	if ( keyboard ) { await tab.addInitScript( KEYBOARD ); }
	await tab.route( ORIGIN + '/**', async ( route ) => {
		const url = new URL( route.request().url() );
		const answer = ( body ) => route.fulfill( { contentType: 'application/json', body: JSON.stringify( body ) } ).catch( () => {} );
		const wait = ( ms ) => new Promise( ( next ) => { setTimeout( next, ms ); } );
		const next = { '/address': 'shipping', '/shipping': 'payment', '/payment': 'review' }[ url.pathname ];
		if ( next ) { await wait( 1500 ); return answer( { ok: true, url: `${ ORIGIN }/?step=${ next }`, line: 'Mona, Cairo', method: 'cod' } ); }
		if ( url.pathname.startsWith( '/cart' ) ) { await wait( 300 ); return answer( {} ); }
		if ( url.pathname === '/' ) { return route.fulfill( { contentType: 'text/html; charset=utf-8', body: page( 'journey', lang ) } ); }
		const old = url.pathname.endsWith( 'checkout-page.js' ) && process.env.MIZZEY_CHECKOUT_PAGE_JS;
		const file = old || path.join( THEME, url.pathname.replace( /^\/theme\//, '' ) );
		return fs.existsSync( file ) ? route.fulfill( { contentType: TYPES[ path.extname( file ) ] || 'application/octet-stream', body: fs.readFileSync( file ) } ) : route.fulfill( { status: 404, body: '' } );
	} );
	await tab.goto( ORIGIN + '/' );
	await tab.evaluate( () => document.fonts.ready );
	const wrong = [];
	/** Where the open step's title stands under the top of what is seen, once the page has settled. */
	const at = async ( step, how ) => {
		await tab.locator( `[data-checkout][data-step="${ step }"]` ).waitFor();
		await tab.waitForTimeout( 700 );
		const seen = await tab.evaluate( ( id ) => {
			const title = document.getElementById( id );
			const style = getComputedStyle( document.activeElement );
			return { top: Math.round( title.getBoundingClientRect().top - visualViewport.offsetTop ), ring: style.outlineStyle, left: Math.round( document.documentElement.scrollHeight - innerHeight - scrollY ) };
		}, step === 'address' ? 'mizzey-checkout-address' : `mizzey-checkout-${ step }-title` );
		// The section's own padding stands over the title.
		if ( seen.top < 0 || seen.top > 40 || seen.ring !== 'none' ) { wrong.push( `${ how }: ${ JSON.stringify( seen ) }` ); }
	};
	const press = ( selector ) => tab.locator( selector ).tap();
	const low = async () => { await tab.locator( '#low-13' ).tap(); await tab.waitForTimeout( 400 ); };
	await low();
	await press( '[data-checkout-continue]' );
	await at( 'shipping', 'Continue to shipping' );
	await press( '[data-checkout-to-payment]' );
	await at( 'payment', 'Continue to payment' );
	await press( '[data-checkout-to-review]' );
	await at( 'review', 'Continue to review' );
	await tab.goBack();
	await at( 'payment', 'Back to payment' );
	await press( '[data-checkout-change-step="shipping"]' );
	await at( 'shipping', 'Change shipping' );
	await tab.evaluate( () => scrollTo( 0, 0 ) );
	await press( '[data-checkout-change]' );
	await at( 'address', 'Change address' );
	await low();
	await press( '[data-checkout-continue]' );
	await at( 'shipping', 'Continue again' );
	await tab.goBack();
	await at( 'address', 'Back to address' );
	await context.close();
	assert.deepEqual( errors, [] );
	assert.deepEqual( wrong, [], `${ engine } ${ lang }: ` + wrong.join( '\n' ) );
};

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

	// A step opens at its title, not where the form before it was left (the owner landed in the footer), a slow server
	// and the phone's keyboard included.
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await loaded.pw[ engine ].launch( engine === 'chromium' ? loaded.launch : { headless: true } );
		for ( const [ name, lang, options ] of [ [ '', 'en', {} ], [ ', keyboard open', 'en', { keyboard: true } ], [ ', keyboard open, reduced motion', 'ar', { keyboard: true, reduced: true } ] ] ) {
			await check( `[${ engine } ${ lang } 390 touch${ name }] every step opens at its title: going on, by Change, by Back`, () => landing( browser, engine, lang, options ) );
		}
		await browser.close();
	}
	if ( process.argv[ 2 ] === 'landing' ) { process.exitCode = failures.length ? 1 : 0; return; }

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
					await check( `${ tag } review: the note is 106 high in ink with no grip, and no count under it (the board draws none, fix round C5)`, async () => {
						await tab.locator( '#mizzey-checkout-note' ).fill( 'abc' );
						const now = await tab.evaluate( () => {
							const note = document.getElementById( 'mizzey-checkout-note' );
							const look = getComputedStyle( note );
							return [ Math.round( note.getBoundingClientRect().height ), look.color, look.resize, document.querySelector( '[data-checkout-note-count]' ), note.getAttribute( 'aria-describedby' ) ];
						} );
						assert.deepEqual( now, [ 'ar' === lang ? now[ 0 ] : 106, 'rgb(30, 30, 30)', 'none', null, null ] );
					} );
				}
				await tab.close();
			}
			// The guest pills are the Address step's only, and the summary's own lines (C1 ck-address, ck-shipping-method).
			for ( const step of [ 'address', 'shipping' ] ) {
				const tab = await serve( chromium, `buying-${ step }`, lang, options );
				await check( `${ tag } ${ step }: the guest pills, the summary's hairline and delivery note, the note's and the link's colour`, async () => {
					const seen = await tab.evaluate( () => {
						const at = ( selector ) => document.querySelector( selector ).getBoundingClientRect();
						const look = ( selector ) => getComputedStyle( document.querySelector( selector ) );
						const lines = at( '.mizzey-checkout__lines' );
						const delivery = document.querySelector( '.mizzey-checkout__sum-delivery' );
						const later = at( '.mizzey-checkout__later' );
						const total = at( '.mizzey-cart__sum--total' );
						return {
							who: at( '.mizzey-checkout__who' ).height > 0,
							rule: look( '.mizzey-checkout__lines' ).borderBottomWidth,
							over: Math.round( lines.bottom - at( '.mizzey-checkout__line' ).bottom ),
							under: Math.round( at( '.mizzey-cart__code' ).top - lines.bottom ),
							note: Math.round( later.top - delivery.querySelector( 'dt' ).getBoundingClientRect().bottom ),
							aboveTotal: later.height === 0 || later.bottom <= total.top,
							shown: later.height > 0,
							free: [ look( '.mizzey-checkout__free' ).color, look( '.mizzey-checkout__free' ).fontSize, Math.round( parseFloat( look( '.mizzey-checkout__free' ).lineHeight ) ) ],
							link: look( '.mizzey-policies__text a' ).color,
						};
					} );
					console.log( `  ${ tag } ${ step }`, JSON.stringify( seen ) );
					assert.equal( seen.who, 'address' === step );
					if ( 1440 === width ) {
						assert.equal( seen.rule, '1px' );
						assert.deepEqual( [ seen.over, seen.under ], [ 17, 16 ], '16 and the hairline over, 16 under' );
						assert.equal( seen.shown, true );
						assert.ok( Math.abs( seen.note - 8 ) <= 1, 'the note 8 under its row' );
						assert.equal( seen.aboveTotal, true );
					}
					assert.equal( seen.free[ 0 ], 'rgb(30, 30, 30)' );
					if ( 'en' === lang ) { assert.deepEqual( seen.free.slice( 1 ), [ '13px', 20 ] ); }
					assert.equal( seen.link, 'rgb(38, 59, 115)' );
				} );
				await tab.close();
			}
			if ( 390 === width ) {
				const tab = await serve( chromium, 'buying-shipping', lang, options );
				await check( `${ tag } review: what delivery costs stays under its row, 8 below it, as on the desktop (FR-020)`, async () => {
					// The summary inside the Review card, as checkout-page.js puts it there on the phone.
					const seen = await tab.evaluate( () => {
						document.querySelector( '.mizzey-checkout' ).dataset.step = 'review';
						document.querySelector( '.mizzey-checkout__main' ).insertAdjacentHTML( 'beforeend', '<section class="mizzey-checkout__section mizzey-checkout__review is-summary-in"></section>' );
						document.querySelector( '.mizzey-checkout__review' ).append( document.querySelector( '.mizzey-checkout__summary-host' ) );
						const later = document.querySelector( '.mizzey-checkout__later' );
						const look = getComputedStyle( later );
						const row = document.querySelector( '.mizzey-checkout__sum-delivery' );
						const at = later.getBoundingClientRect();
						return { high: Math.round( at.height ), under: Math.round( at.top - row.querySelector( 'dt' ).getBoundingClientRect().bottom ), type: [ look.fontSize, Math.round( parseFloat( look.lineHeight ) ), look.color ],
							starts: Math.round( 'rtl' === document.dir ? row.getBoundingClientRect().right - at.right : at.left - row.getBoundingClientRect().left ), over: at.bottom <= document.querySelector( '.mizzey-cart__sum--total' ).getBoundingClientRect().top };
					} );
					const line = 'ar' === lang ? 22 : 20;
					assert.ok( Math.abs( seen.under - 8 ) <= 1, `${ seen.under } under its row` );
					assert.deepEqual( { ...seen, under: 8 }, { high: line, under: 8, type: [ 'ar' === lang ? '14px' : '13px', line, 'rgb(91, 100, 128)' ], starts: 0, over: true } );
				} );
				await check( `${ tag } WooCommerce's own empty checkout stays inside the window`, async () => {
					// The frame WooCommerce draws when it shows no steps, with the two of its rules that size it.
					const wide = await tab.evaluate( () => {
						document.body.innerHTML = '<style>body{margin:0}.wc-block-checkout-empty{padding:48px;text-align:center;width:100%}</style><main class="mizzey-checkout-page"><div class="wc-block-checkout-empty">Your cart is currently empty!</div></main>';
						return [ document.documentElement.scrollWidth, document.querySelector( '.wc-block-checkout-empty' ).getBoundingClientRect().width ];
					} );
					assert.deepEqual( wide, [ 390, 390 ] );
				} );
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
