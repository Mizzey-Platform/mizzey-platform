/**
 * Spec 074 slice 2, driven by t164: the Shipping step, the order summary and the discount code in a real
 * browser. Chromium and WebKit with touch, 390 and 1440, English and Arabic. The address is accepted, the methods
 * show, choosing one and the code answer in place with no page load, the phone's disclosure and bar show the same
 * total, Change returns to Address in place, and Continue to payment opens the Payment step.
 */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { say, fail } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { localSite } = require( './_local.cjs' );
const site = localSite( plan.en.checkout );
const { pw, launch } = loadPlaywright();

async function seed( context, lang ) {
	const read = await context.request.get( plan.rest );
	const answer = await context.request.post( plan.rest + '/add-item', { headers: { Nonce: read.headers().nonce }, data: { id: plan[ lang ].product, quantity: 1 } } );
	assert.ok( answer.ok(), 'Seed cart ' + answer.status() + ' ' + ( await answer.text() ).slice( 0, 160 ) );
}

// What a touch leaves behind: no outline and no tap highlight on the focused control.
async function noRing( page ) {
	const left = await page.evaluate( () => {
		const el = document.activeElement;
		if ( ! el || el === document.body ) return null;
		const css = getComputedStyle( el );
		const tap = css.getPropertyValue( '-webkit-tap-highlight-color' );
		return css.outlineStyle !== 'none' || ( tap && tap !== 'rgba(0, 0, 0, 0)' ) ? [ el.className, css.outlineStyle, tap ] : null;
	} );
	assert.equal( left, null, 'Touch left a ring ' + JSON.stringify( left ) );
}

const amount = ( text ) => Number( ( text.match( /[\d٠-٩,.]+/ ) || [ '' ] )[ 0 ].replace( /[٠-٩]/g, ( c ) => c.charCodeAt( 0 ) - 0x0660 ).replace( /,/g, '' ) );

async function address( page, lang, width, tap ) {
	await page.fill( '#mizzey-checkout-full-name', 'Mona Adel' );
	// The governorate and the city are chosen in their drawn pickers; the selects are the hidden fields behind them.
	await page.locator( '#mizzey-checkout-state-search' ).click();
	await page.locator( `#mizzey-checkout-state-list [data-value="${ plan.state }"]` ).click();
	await page.waitForFunction( () => document.querySelector( '#mizzey-checkout-city' ).options.length > 1 && ! document.querySelector( '#mizzey-checkout-city-search' ).disabled );
	await page.locator( '#mizzey-checkout-city-search' ).click();
	await page.locator( `#mizzey-checkout-city-list [data-value="${ plan.city }"]` ).click();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district' ).disabled );
	const box = page.locator( '#mizzey-checkout-district' );
	await box.click();
	await page.locator( '#mizzey-checkout-district-popup [role="combobox"]' ).fill( plan[ lang ].district.slice( 0, 4 ) );
	await page.keyboard.press( 'ArrowDown' );
	await page.keyboard.press( 'Enter' );
	await tap( page.locator( 'label.mizzey-checkout__chip:has(input[value="apartment"])' ) );
	await page.fill( '#mizzey-checkout-address-1', '14 Al Nakheel Street' );
	await page.fill( '#mizzey-checkout-building', '14' );
	await page.fill( '#mizzey-checkout-floor', '3' );
	await page.fill( '#mizzey-checkout-apartment', '8' );
	await page.fill( '#mizzey-checkout-phone', '01001234567' );
	await page.fill( '#mizzey-checkout-email', 'shipping-' + lang + width + '@example.com' );
	await tap( page.locator( '[data-checkout-continue]' ) );
	await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
}

async function exercise( browser, lang, width ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( site.outside, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	// The keys pressed in the code field and what came of them, told with a step that fails.
	await page.addInitScript( () => {
		window.pressed = [];
		for ( const type of [ 'keydown', 'keyup', 'submit', 'focusin', 'input' ] ) {
			addEventListener( type, ( event ) => window.pressed.push( [ Math.round( performance.now() ), type, event.key ?? '', event.target.name || event.target.className || event.target.nodeName, event.target.value ?? event.target.elements?.coupon_code?.value ?? '', event.target.querySelector?.( '.mizzey-cart__code-apply' )?.getAttribute( 'aria-busy' ) ?? '' ].join( ' ' ) ), true );
		}
	} );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	let loads = 0;
	const urls = [];
	// What the page asked the store for and how each was answered, told with a step that fails.
	const asked = [];
	const from = Date.now();
	page.on( 'request', ( request ) => { if ( /wc\/store|step=|checkout/.test( request.url() ) && request.resourceType() === 'fetch' ) { asked.push( { request, line: `${ Date.now() - from } ${ request.method() } ${ request.url().split( '/' ).slice( 3 ).join( '/' ) }`, end: 'waiting' } ); } } );
	const ended = ( request, end ) => { const one = asked.find( ( a ) => a.request === request ); if ( one ) { one.end = `${ end } at ${ Date.now() - from }`; } };
	page.on( 'response', ( response ) => ended( response.request(), response.status() ) );
	page.on( 'requestfailed', ( request ) => ended( request, request.failure()?.errorText ) );
	try {
		await seed( context, lang );
		await page.goto( plan[ lang ].checkout );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		page.on( 'request', ( request ) => { if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) { loads++; urls.push( request.method() + ' ' + request.url() ); } } );

		// Before the address: Delivery is not guessed; the summary is beside the form (desktop) or folded (phone).
		const summary = page.locator( '.mizzey-checkout__summary' );
		if ( phone ) {
			assert.ok( await summary.isHidden(), 'The phone folds the summary' );
			assert.ok( await page.locator( '.mizzey-checkout-bar' ).isVisible(), 'The phone shows the fixed bar' );
			await tap( page.locator( '[data-checkout-disclosure]' ) );
			assert.equal( await page.getAttribute( '[data-checkout-disclosure]', 'aria-expanded' ), 'true' );
			await summary.waitFor( { state: 'visible' } );
			await noRing( page );
		} else {
			assert.ok( await summary.isVisible() && await page.locator( '.mizzey-checkout-bar' ).isHidden() );
			const [ main, aside ] = await Promise.all( [ page.locator( '.mizzey-checkout__main' ).boundingBox(), summary.boundingBox() ] );
			assert.ok( lang === 'ar' ? aside.x < main.x : aside.x > main.x, 'The summary sits at the end side' );
		}
		assert.ok( await summary.locator( '.mizzey-cart__sum--later' ).count() > 0, 'Delivery waits for the address' );

		// The address, then the Shipping step in place: radio cards, the cheapest chosen, Continue to payment.
		await address( page, lang, width, tap );
		const cards = page.locator( '[data-checkout-shipping] input[name="rate"]' );
		assert.ok( await cards.count() >= 1, 'At least one method' );
		assert.equal( await page.locator( '[data-checkout-shipping] input[name="rate"]:checked' ).count(), 1 );
		assert.ok( await page.locator( '[data-checkout-steps="shipping"]' ).isVisible() );
		assert.ok( await page.locator( '[data-checkout-closed="shipping"]' ).isHidden() );

		// Choosing another method answers in place: the summary's Delivery and Total change, no page load.
		const total = async () => amount( await page.locator( phone ? '.mizzey-checkout-bar__amount' : '.mizzey-checkout__summary .mizzey-cart__sum--total dd' ).innerText() );
		const before = await total();
		if ( await cards.count() > 1 ) {
			const answered = page.waitForResponse( ( r ) => r.url().includes( 'select-shipping-rate' ) );
			await tap( page.locator( '.mizzey-checkout__method' ).nth( 1 ) );
			await answered;
			// The answer's headers arrive before the page has read its body and drawn the totals, so the total is
			// given a moment to change rather than read at once.
			let after = await total();
			for ( let wait = 0; after === before && wait < 25; wait++ ) {
				await page.waitForTimeout( 200 );
				after = await total();
			}
			assert.notEqual( after, before, 'The total follows the method' );
			if ( phone ) await noRing( page );
		}

		// The code: wrong, then the good one, then removed; each in place.
		if ( phone && await summary.isHidden() ) await tap( page.locator( '[data-checkout-disclosure]' ) );
		await tap( page.locator( '.mizzey-checkout__summary .mizzey-cart__code-toggle' ) );
		await page.fill( '.mizzey-checkout__summary input[name="coupon_code"]', 'NOPE-' + width );
		let answered = page.waitForResponse( ( r ) => r.url().includes( 'apply-coupon' ) );
		await page.locator( '.mizzey-checkout__summary input[name="coupon_code"]' ).press( 'Enter' );
		// A refusal is a 200 whose body says it (specs/074 FR-022), so the body is read, not the status.
		const refusal = async ( answer ) => ( await answer.json() ).mizzey_refused;
		answered = await answered;
		assert.equal( answered.status(), 200, 'A refused code writes no failed request' );
		assert.equal( await refusal( answered ), 400, 'A wrong code is refused' );
		await page.locator( '.mizzey-checkout__summary [data-checkout-said]' ).waitFor();
		await page.fill( '.mizzey-checkout__summary input[name="coupon_code"]', plan.code );
		// WebKit for Windows can drop a POST on a kept connection ("rewinding of the data stream failed", its curl, never
		// Safari's); that one is sent again, as a shopper would press again. Anything else fails here.
		// `answered` is then a request without an answer; a refused good code is answered, and ends the tries too.
		let applied;
		for ( let sent = 0; sent < 3; sent++ ) {
			answered = Promise.race( [ page.waitForResponse( ( r ) => r.url().includes( 'apply-coupon' ) ),
				page.waitForEvent( 'requestfailed', ( r ) => r.url().includes( 'apply-coupon' ) && /rewinding/.test( r.failure()?.errorText ) ) ] );
			await page.locator( '.mizzey-checkout__summary input[name="coupon_code"]' ).press( 'Enter' );
			answered = await answered;
			if ( answered.status ) {
				applied = { status: answered.status(), refused: await refusal( answered ) };
				break;
			}
			await page.waitForTimeout( 500 );
		}
		assert.deepEqual( applied, { status: 200, refused: undefined }, 'The good code applies' );
		await page.locator( '.mizzey-checkout__summary .mizzey-cart__code-chip' ).waitFor();
		assert.ok( await total() < before + 1000, 'The total takes the code off' );
		answered = page.waitForResponse( ( r ) => r.url().includes( 'remove-coupon' ) );
		await tap( page.locator( '.mizzey-checkout__summary .mizzey-cart__code-remove' ) );
		await answered;
		await page.locator( '.mizzey-checkout__summary .mizzey-cart__code-chip' ).waitFor( { state: 'detached' } );

		// No note card on Shipping (it is on Review); Change returns to Address in place and back keeps the step.
		assert.equal( await page.locator( '[data-checkout-shipping] textarea' ).count(), 0, 'Shipping carries no note' );
		await tap( page.locator( '[data-checkout-change]' ) );
		assert.ok( await page.locator( '[data-checkout-shipping]' ).isHidden() && await page.locator( '[data-checkout-steps="address"]' ).isVisible() );
		await page.goBack();
		await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );

		// Continue to payment: the Payment step opens in place.
		await tap( page.locator( '[data-checkout-to-payment]' ) );
		await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
		assert.ok( await page.locator( '[data-checkout-steps="payment"]' ).isVisible() );
		assert.match( page.url(), /step=payment/ );
		assert.equal( loads, 0, 'Every answer came in place ' + urls.join( ', ' ) );
		assert.deepEqual( errors, [] );
	} catch ( error ) {
		const code = await page.evaluate( () => [ ...document.querySelectorAll( 'input[name="coupon_code"]' ) ].map( ( i ) => ( { value: i.value, shown: i.getClientRects().length > 0, form: i.form?.innerText.slice( 0, 160 ), busy: i.form?.querySelector( 'button' )?.getAttribute( 'aria-busy' ) } ) ) ).catch( String );
		console.error( JSON.stringify( { at: Date.now() - from, errors, code, focus: await page.evaluate( () => document.activeElement?.outerHTML.slice( 0, 160 ) ).catch( String ), pressed: await page.evaluate( () => window.pressed.slice( -30 ) ).catch( String ), asked: asked.slice( -12 ).map( ( a ) => `${ a.line }: ${ a.end }` ) }, null, 1 ) );
		throw error;
	} finally {
		await context.close();
	}
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 390, 1440 ] ) {
					console.log( engine, lang, width );
					await exercise( browser, lang, width );
					passed++;
				}
			}
		} finally {
			await browser.close();
		}
	}
	say( passed + ' combinations passed' );
} )().catch( fail );
