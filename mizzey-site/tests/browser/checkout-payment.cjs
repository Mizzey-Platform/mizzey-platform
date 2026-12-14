/**
 * Spec 074 slice 3, driven by t165: the Payment and Review steps and Place order's frames in a real browser. Chromium
 * and WebKit with touch, 390 and 1440, English and Arabic. Payment and Review open in place; Place order without the
 * terms says why and sends nothing; a refused Place order shows its frame with the way on; a card order shows the
 * handoff frame; a double press sends one request. The Place order answers are drawn by this script (route), so no
 * order is made and no payment page is called.
 */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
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

async function address( page, lang, width, tap ) {
	await page.fill( '#mizzey-checkout-full-name', 'Mona Adel' );
	// The governorate and the city are chosen in their drawn pickers; the selects are the hidden fields behind them.
	await page.locator( '#mizzey-checkout-state-search' ).click();
	await page.locator( `#mizzey-checkout-state-list [data-value="${ plan.state }"]` ).click();
	await page.waitForFunction( () => document.querySelector( '#mizzey-checkout-city' ).options.length > 1 && ! document.querySelector( '#mizzey-checkout-city-search' ).disabled );
	await page.locator( '#mizzey-checkout-city-search' ).click();
	await page.locator( `#mizzey-checkout-city-list [data-value="${ plan.city }"]` ).click();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district' ).disabled );
	await page.locator( '#mizzey-checkout-district' ).fill( plan[ lang ].district.slice( 0, 4 ) );
	await page.keyboard.press( 'ArrowDown' );
	await page.keyboard.press( 'Enter' );
	await tap( page.locator( 'label.mizzey-checkout__chip:has(input[value="apartment"])' ) );
	await page.fill( '#mizzey-checkout-address-1', '14 Al Nakheel Street' );
	await page.fill( '#mizzey-checkout-building', '14' );
	await page.fill( '#mizzey-checkout-floor', '3' );
	await page.fill( '#mizzey-checkout-apartment', '8' );
	await page.fill( '#mizzey-checkout-phone', '01001234567' );
	await page.fill( '#mizzey-checkout-email', 'payment-' + lang + width + '@example.com' );
	await tap( page.locator( '[data-checkout-continue]' ) );
	await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
}

// A refused Place order as the server draws it: an item no longer available.
const refused = {
	code: 'woocommerce_rest_product_out_of_stock',
	message: 'One item is no longer available.',
	mizzey_checkout: { state: 'item_unavailable', title: 'Your order hasn’t been placed.', text: 'One item is no longer available.', lines: {} },
};

async function exercise( browser, lang, width ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	let loads = 0;
	try {
		await seed( context, lang );
		await page.goto( plan[ lang ].checkout );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		page.on( 'request', ( request ) => { if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) loads++; } );
		await address( page, lang, width, tap );

		// Payment in place: radio cards, one chosen, Continue to review.
		await tap( page.locator( '[data-checkout-to-payment]' ) );
		await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
		assert.match( page.url(), /step=payment/ );
		assert.ok( await page.locator( '[data-checkout-steps="payment"]' ).isVisible() );
		const usable = page.locator( '[data-checkout-payment] input[name="method"]:not(:disabled)' );
		assert.ok( await usable.count() >= 1, 'At least one method can take a payment (t165 switches cash on delivery on)' );
		assert.equal( await page.locator( '[data-checkout-payment] input[name="method"]:checked' ).count(), 1 );
		await tap( page.locator( 'label.mizzey-checkout__method:has(input[name="method"]:not(:disabled))' ).last() );
		if ( phone ) await noRing( page );

		// Review in place: the done Payment line, the terms box, Place order.
		await tap( page.locator( '[data-checkout-to-review]' ) );
		await page.locator( '[data-checkout-review]' ).waitFor( { state: 'visible' } );
		assert.match( page.url(), /step=review/ );
		assert.ok( await page.locator( '[data-checkout-done-step="payment"]' ).isVisible(), 'The Payment step is done above Review' );
		const place = page.locator( '[data-checkout-place]:visible' ).first();
		assert.ok( await place.isEnabled(), 'Place order can be pressed on Review' );

		// The order note (the owner's ruling of 14 December 2026), as drawn: the label and the field, before the terms box.
		assert.ok( await page.locator( '[data-checkout-review] label[for="mizzey-checkout-note"]' ).isVisible(), 'The note label shows on Review' );
		assert.equal( await page.locator( '#mizzey-checkout-note' ).inputValue(), '', 'The note starts empty' );
		const box = await page.locator( '#mizzey-checkout-note' ).boundingBox();
		assert.ok( box.height >= 103 && box.height <= 107, 'The field is three rows, about 104 high: ' + box.height );
		assert.ok( box.y + box.height < ( await page.locator( '[data-checkout-terms]' ).boundingBox() ).y, 'The note sits above the terms box' );
		await page.fill( '#mizzey-checkout-note', 'Ring twice' );
		assert.equal( await page.locator( '[data-checkout-shipping] textarea' ).count(), 0, 'Shipping carries no note' );
		assert.equal( await page.getByText( 'Add a note to your order' ).count(), 0, 'WooCommerce\'s own note never shows' );

		// Without the terms: the reason under the box, and nothing sent.
		let sent = 0;
		let answer = null;
		let note = null;
		await page.route( /\/wc\/store(\/v1)?\/checkout(\?|$)/, async ( route ) => {
			sent++;
			note = route.request().postDataJSON()?.customer_note ?? null;
			await new Promise( ( done ) => setTimeout( done, 400 ) );
			await route.fulfill( answer );
		} );
		await tap( place );
		const said = page.locator( '[data-checkout-terms-message]' );
		assert.ok( ( await said.innerText() ).trim().length > 0, 'The terms box says why' );
		assert.equal( sent, 0, 'Nothing is sent without the terms' );
		await page.locator( '[data-checkout-terms] input[type="checkbox"]' ).check();
		assert.equal( ( await said.innerText() ).trim(), '', 'Ticking the box clears the reason' );

		// A refused Place order: the frame with the way to the cart; a double press sends one request.
		answer = { status: 409, contentType: 'application/json', body: JSON.stringify( refused ) };
		await page.evaluate( () => { const button = [ ...document.querySelectorAll( '[data-checkout-place]' ) ].find( ( b ) => b.offsetParent ); button.click(); button.click(); } );
		const problem = page.locator( '[data-checkout-problem]' );
		await problem.waitFor( { state: 'visible' } );
		assert.equal( sent, 1, 'A double press sends one Place order' );
		assert.equal( note, 'Ring twice', 'Place order sends the note' );
		assert.ok( await page.locator( '[data-checkout-problem-cart]' ).isVisible() && await page.locator( '[data-checkout-problem-method]' ).isHidden(), 'The stock frame leads to the cart' );
		assert.ok( ( await page.locator( '[data-checkout-problem-title]' ).innerText() ).trim().length > 0 );
		assert.ok( await place.isEnabled(), 'Place order can be pressed again after a refusal' );

		// A card order: the handoff frame replaces the page until the browser leaves (here, to a mark on this page).
		const stay = page.url().split( '#' )[ 0 ] + '#payment-page';
		answer = { status: 200, contentType: 'application/json', body: JSON.stringify( { order_id: 1, payment_method: 'mizzey_paytabs', payment_result: { payment_status: 'success', redirect_url: stay }, mizzey_checkout: { state: 'handoff', order: '10482', url: stay } } ) };
		await tap( place );
		await page.locator( '[data-checkout-handoff]' ).waitFor( { state: 'visible' } );
		assert.ok( await page.locator( '.mizzey-checkout__page' ).isHidden(), 'The page gives way to the handoff frame' );
		assert.match( await page.locator( '[data-checkout-handoff-order]' ).innerText(), /10482/ );
		assert.equal( loads, 0, 'Every answer came in place' );
		assert.deepEqual( errors, [] );
	} catch ( error ) {
		console.log( lang, width, errors, page.url() );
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
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
