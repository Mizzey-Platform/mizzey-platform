/**
 * Spec 074 slice 3, driven by t165: the Payment and Review steps and Place order's frames in a real browser. Chromium
 * and WebKit with touch, 390 and 1440, English and Arabic. Payment and Review open in place; Place order without the
 * terms says why and sends nothing; a refused Place order shows its frame with the way on; a card order shows the
 * handoff frame; a double press sends one request. Those Place order answers are drawn by this script (route). On
 * the phone runs one cash order is made for real with its answers lost on the way (SF1); no payment page is called.
 * A phone with three open cash orders (070 FR-007): Continue on Address brings the Payment step with cash dimmed.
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

// Which element holds the focus: its id, else its class.
const focused = ( page ) => page.evaluate( () => document.activeElement?.id || document.activeElement?.className || '' );
const live = ( page ) => page.locator( '[data-checkout-live]' ).innerText();

// The terms popup at checkout (the owner's ruling of 20 December 2026, C1-Terms-Popup as at sign-up). Its files load on
// the first press only. A link opens it and closing gives the focus back to the link, the box as it was; the box opens
// it unticked; I agree shows only once both tabs were read to the end, then ticks the box and gives it the focus. A
// tap leaves no ring. `still` runs it under reduced motion, `keys` opens it from the keyboard.
async function agree( page, tap, phone, still, keys ) {
	const dialog = page.locator( '#mizzey-policies' );
	const box = page.locator( '[data-checkout-terms] input[type="checkbox"]' );
	const shown = ( open ) => page.waitForFunction( ( want ) => document.getElementById( 'mizzey-policies' )?.open === want, open );
	// The dialog's close event, a task after it closes, gives the focus back; the native close has already put it there, so
	// the wait is for the event itself, or a press that follows at once would lose its focus to it. Called before closing.
	const watchClose = () => page.evaluate( () => { window.mizzeyPoliciesClosed = new Promise( ( done ) => document.getElementById( 'mizzey-policies' ).addEventListener( 'close', () => setTimeout( done ), { once: true } ) ); } );
	const closed = async () => {
		await shown( false );
		await page.evaluate( () => window.mizzeyPoliciesClosed );
	};
	if ( still ) await page.emulateMedia( { reducedMotion: 'reduce' } );
	assert.equal( await dialog.count(), 1, 'The page carries the popup' );
	assert.equal( await page.locator( 'link[href*="/assets/css/policies.css"]' ).count(), 0, 'The popup\'s stylesheet waits for the first press' );
	const link = page.locator( '[data-checkout-review] a[data-mizzey-policies]' ).last();
	await tap( link );
	await shown( true );
	assert.equal( await page.locator( 'link[href*="/assets/css/policies.css"]' ).count(), 1, 'The first press brings the stylesheet' );
	assert.equal( await box.isChecked(), false, 'A link opens the popup and ticks nothing' );
	await watchClose();
	if ( phone ) await tap( dialog.locator( '.mizzey-overlay__header button' ) ); else await page.keyboard.press( 'Escape' );
	await closed();
	await page.waitForFunction( () => document.activeElement?.matches( '[data-checkout-review] a[data-mizzey-policies]' ), null, { timeout: 2000 } ).catch( () => assert.fail( 'Closed, the focus is back on the link' ) );
	assert.equal( await box.isChecked(), false, 'Closed without agreeing, the box stays unticked' );
	if ( phone ) await noRing( page );
	if ( keys ) {
		await box.focus();
		await page.keyboard.press( 'Space' );
	} else {
		await tap( box );
	}
	await shown( true );
	assert.equal( await box.isChecked(), false, 'Pressing the box opens the popup, the box unticked' );
	const yes = dialog.locator( '[data-mizzey-policy-agree]' );
	assert.ok( await yes.isHidden(), 'I agree waits until both are read' );
	// As at sign-up, the box opens the popup on the tab last shown (here the privacy tab the link opened); the other is read next.
	const first = await page.evaluate( () => [ ...document.querySelectorAll( '[data-mizzey-policy-text]' ) ].find( ( text ) => ! text.hidden )?.dataset.mizzeyPolicyText );
	assert.equal( first, 'privacy', 'The box opens the popup on the tab last shown' );
	for ( const [ i, kind ] of [ 'privacy', 'terms' ].entries() ) {
		if ( i === 1 ) await tap( dialog.locator( `[data-mizzey-policy-tab="${ kind }"]` ) );
		await page.waitForFunction( ( k ) => ! document.querySelector( `[data-mizzey-policy-text="${ k }"]` ).hidden, kind );
		await page.evaluate( ( k ) => { const text = document.querySelector( `[data-mizzey-policy-text="${ k }"]` ); text.scrollTop = text.scrollHeight; }, kind );
		await page.waitForFunction( ( k ) => document.querySelector( `[data-mizzey-policy-tab="${ k }"]` ).classList.contains( 'is-read' ), kind );
		if ( i === 0 ) assert.ok( await yes.isHidden(), 'One tab read, I agree still waits' );
	}
	await yes.waitFor( { state: 'visible' } );
	assert.ok( await yes.isEnabled(), 'Both read, I agree can be pressed' );
	await watchClose();
	if ( keys ) {
		await yes.focus();
		await page.keyboard.press( 'Enter' );
	} else {
		await tap( yes );
	}
	await closed();
	assert.equal( await box.isChecked(), true, 'I agree ticks the box' );
	await page.waitForFunction( () => document.activeElement?.matches( '[data-checkout-terms] input[type="checkbox"]' ), null, { timeout: 2000 } ).catch( () => assert.fail( 'I agree gives the focus to the box' ) );
	if ( phone ) await noRing( page );
	if ( still ) await page.emulateMedia( { reducedMotion: null } );
}

async function address( page, lang, width, tap, number = '' ) {
	await page.fill( '#mizzey-checkout-full-name', 'Mona Adel' );
	// The governorate and the city are chosen in their drawn pickers; the selects are the hidden fields behind them.
	await page.locator( '#mizzey-checkout-state-search' ).click();
	await page.locator( `#mizzey-checkout-state-list [data-value="${ plan.state }"]` ).click();
	await page.waitForFunction( () => document.querySelector( '#mizzey-checkout-city' ).options.length > 1 && ! document.querySelector( '#mizzey-checkout-city-search' ).disabled );
	await page.locator( '#mizzey-checkout-city-search' ).click();
	await page.locator( `#mizzey-checkout-city-list [data-value="${ plan.city }"]` ).click();
	await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district' ).disabled );
	await page.locator( '#mizzey-checkout-district' ).click();
	await page.locator( '#mizzey-checkout-district-popup [role="combobox"]' ).fill( plan[ lang ].district.slice( 0, 4 ) );
	await page.keyboard.press( 'ArrowDown' );
	await page.keyboard.press( 'Enter' );
	await tap( page.locator( 'label.mizzey-checkout__chip:has(input[value="apartment"])' ) );
	await page.fill( '#mizzey-checkout-address-1', '14 Al Nakheel Street' );
	await page.fill( '#mizzey-checkout-building', '14' );
	await page.fill( '#mizzey-checkout-floor', '3' );
	await page.fill( '#mizzey-checkout-apartment', '8' );
	// A phone and an email of their own for each language, width and run: more than three open cash orders are refused.
	await page.fill( '#mizzey-checkout-phone', number || '010' + ( lang === 'ar' ? 1 : 2 ) + ( width === 390 ? 1 : 2 ) + String( Date.now() ).slice( -6 ) );
	await page.fill( '#mizzey-checkout-email', plan.run + '-' + lang + width + ( number && '-open' ) + '@example.com' );
	await tap( page.locator( '[data-checkout-continue]' ) );
	await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
}

// A refused Place order as the server draws it: an item no longer available.
const refused = {
	code: 'woocommerce_rest_product_out_of_stock',
	message: 'One item is no longer available.',
	mizzey_checkout: { state: 'item_unavailable', title: 'Your order hasn’t been placed.', text: 'One item is no longer available.', lines: {}, role: 'status', way: 'cart' },
};

async function exercise( browser, lang, width ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( site.outside, ( route ) => route.abort() );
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
		// S8: each Continue gives the focus to the new step's heading, which reads it out.
		assert.equal( await focused( page ), 'mizzey-checkout-shipping-title', 'Continue gives the focus to the Shipping heading' );

		// S8: a method chosen with the keyboard keeps the focus on the radio; the group is not drawn again.
		if ( ! phone ) {
			const rates = page.locator( '[data-checkout-shipping] input[name="rate"]' );
			const group = await page.evaluate( () => { window.mizzeyGroup = document.querySelector( '[data-checkout-shipping] [role="radiogroup"]' ); return Boolean( window.mizzeyGroup ); } );
			await page.locator( '[data-checkout-shipping] input[name="rate"]:checked' ).focus();
			const wrote = page.waitForResponse( ( r ) => r.url().includes( 'select-shipping-rate' ), { timeout: 5000 } ).catch( () => null );
			await page.keyboard.press( 'ArrowDown' );
			if ( await rates.count() > 1 ) assert.ok( await wrote, 'Choosing another method writes it' );
			await page.waitForTimeout( 200 );
			assert.ok( await page.evaluate( () => document.activeElement?.name === 'rate' && document.activeElement.isConnected ), 'The chosen method keeps the focus' );
			assert.ok( ! group || await page.evaluate( () => window.mizzeyGroup.isConnected ), 'The method group is kept, not drawn again' );
		}

		// Payment in place: radio cards, one chosen, Continue to review.
		await tap( page.locator( '[data-checkout-to-payment]' ) );
		await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
		assert.match( page.url(), /step=payment/ );
		assert.equal( await focused( page ), 'mizzey-checkout-payment-title', 'Continue gives the focus to the Payment heading' );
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
		assert.equal( await focused( page ), 'mizzey-checkout-review-title', 'Continue gives the focus to the Review heading' );
		if ( phone ) await noRing( page );
		// S8: on Review Place order is described by nothing hidden ("Finish the steps" is gone).
		const described = await page.evaluate( () => [ ...document.querySelectorAll( '[data-checkout-place]' ) ].map( ( b ) => {
			const id = b.getAttribute( 'aria-describedby' );
			const target = id ? document.getElementById( id ) : null;
			return ! id || ( target && ! target.closest( '[hidden]' ) ) ? '' : id;
		} ) );
		assert.deepEqual( described.filter( Boolean ), [], 'Place order points to no hidden text on Review' );
		assert.ok( await page.locator( '[data-checkout-done-step="payment"]' ).isVisible(), 'The Payment step is done above Review' );
		const place = page.locator( '[data-checkout-place]:visible' ).first();
		assert.ok( await place.isEnabled(), 'Place order can be pressed on Review' );

		// The order note (the owner's ruling of 14 December 2026), as drawn: the label and the field, before the terms box.
		assert.ok( await page.locator( '[data-checkout-review] label[for="mizzey-checkout-note"]' ).isVisible(), 'The note label shows on Review' );
		assert.equal( await page.locator( '#mizzey-checkout-note' ).inputValue(), '', 'The note starts empty' );
		const box = await page.locator( '#mizzey-checkout-note' ).boundingBox();
		assert.ok( box.height >= 103 && box.height <= 107, 'The field is three rows, about 104 high: ' + box.height );
		assert.ok( box.y + box.height < ( await page.locator( '[data-checkout-terms]' ).boundingBox() ).y, 'The note sits above the terms box' );
		// Fix round C3 (C1-Checkout-Phone ck-review-place-order): on the phone the Review card holds the lines, the code
		// button and the sums with the Total, in the board's order: lines, code, note, sums, terms; no intro above them.
		if ( phone ) {
			const card = await page.evaluate( () => {
				const review = document.querySelector( '[data-checkout-review]' );
				const top = ( sel ) => {
					const el = review.querySelector( sel );
					return el && el.getClientRects().length ? Math.round( el.getBoundingClientRect().top ) : null;
				};
				return { lines: top( '.mizzey-checkout__lines' ), code: top( '.mizzey-cart__code-toggle' ), note: top( '.mizzey-checkout__order-note' ), sums: top( '.mizzey-cart__sums' ), total: top( '.mizzey-cart__sum--total' ), terms: top( '[data-checkout-terms]' ), intro: top( '.mizzey-checkout__review-intro' ), title: top( '.mizzey-checkout__summary-title' ) };
			} );
			for ( const part of [ 'lines', 'code', 'note', 'sums', 'total', 'terms' ] ) assert.ok( card[ part ] !== null, 'Phone Review shows its ' + part + ': ' + JSON.stringify( card ) );
			assert.ok( card.lines < card.code && card.code < card.note && card.note < card.sums && card.total < card.terms, 'Phone Review keeps the board order: ' + JSON.stringify( card ) );
			assert.equal( card.intro, null, 'Phone Review draws no intro sentence' );
			assert.equal( card.title, null, 'Phone Review draws no second Order summary title' );
		}
		// The note grows as it is typed (US3.2).
		await page.fill( '#mizzey-checkout-note', 'One\nTwo\nThree\nFour\nFive\nSix' );
		const grown = ( await page.locator( '#mizzey-checkout-note' ).boundingBox() ).height;
		assert.ok( grown > box.height + 20, 'The note grows with its text: ' + box.height + ' to ' + grown );
		await page.fill( '#mizzey-checkout-note', 'Ring twice' );
		assert.equal( await page.locator( '[data-checkout-shipping] textarea' ).count(), 0, 'Shipping carries no note' );
		assert.equal( await page.getByText( 'Add a note to your order' ).count(), 0, 'WooCommerce\'s own note never shows' );

		// S8: a code applied in place keeps the focus in the summary (on its chip) and says so; removed, on "Have a code?".
		if ( ! phone && plan.coupon ) {
			await page.locator( '[data-checkout-part="summary"] .mizzey-cart__code-toggle' ).click();
			await page.locator( '[data-checkout-part="summary"] input[name="coupon_code"]' ).fill( plan.coupon );
			await page.keyboard.press( 'Enter' );
			await page.locator( '[data-checkout-part="summary"] .mizzey-cart__code-chip' ).waitFor();
			assert.equal( await page.evaluate( () => document.activeElement?.classList.contains( 'mizzey-cart__code-chip' ) ), true, 'The applied code takes the focus' );
			assert.ok( ( await live( page ) ).trim().length > 0, 'The applied code is said' );
			const said = await live( page );
			await page.locator( '[data-checkout-part="summary"] .mizzey-cart__code-remove' ).click();
			await page.locator( '[data-checkout-part="summary"] .mizzey-cart__code-toggle' ).waitFor();
			assert.equal( await page.evaluate( () => document.activeElement?.classList.contains( 'mizzey-cart__code-toggle' ) ), true, 'A removed code gives the focus to Have a code?' );
			assert.notEqual( await live( page ), said, 'The removed code is said' );
		}

		// Without the terms: the reason under the box, and nothing sent.
		let sent = 0;
		let answer = null;
		let note = null;
		let method = null;
		await page.route( /\/wc\/store(\/v1)?\/checkout(\?|$)/, async ( route ) => {
			sent++;
			note = route.request().postDataJSON()?.customer_note ?? null;
			method = route.request().postDataJSON()?.payment_method ?? null;
			await new Promise( ( done ) => setTimeout( done, 400 ) );
			await route.fulfill( answer );
		} );
		await tap( place );
		const said = page.locator( '[data-checkout-terms-message]' );
		assert.ok( ( await said.innerText() ).trim().length > 0, 'The terms box says why' );
		assert.equal( sent, 0, 'Nothing is sent without the terms' );
		await agree( page, tap, phone, lang === 'ar' && ! phone, lang === 'en' && ! phone );
		assert.equal( ( await said.innerText() ).trim(), '', 'Ticking the box clears the reason' );

		// A refused Place order: the frame with the way to the cart; a double press sends one request.
		answer = { status: 409, contentType: 'application/json', body: JSON.stringify( refused ) };
		// S4: the method sent is the one kept at Continue to review, even with another radio checked in the hidden Payment form.
		const chosen = await page.locator( '[data-checkout-payment-form] input[name="method"]:checked' ).getAttribute( 'value' );
		await page.evaluate( () => { const other = document.querySelector( '[data-checkout-payment-form] input[name="method"]:not(:checked):not(:disabled)' ); if ( other ) other.checked = true; } );
		const flight = page.waitForRequest( /\/wc\/store(\/v1)?\/checkout(\?|$)/ );
		await page.evaluate( () => { const button = [ ...document.querySelectorAll( '[data-checkout-place]' ) ].find( ( b ) => b.offsetParent ); window.mizzeyPlace = button; button.focus(); button.click(); button.click(); } );
		// S3: while the order is being placed, the button stays the same element, busy, with the drawn label, focused.
		await flight;
		const during = await page.evaluate( () => {
			const b = window.mizzeyPlace;
			const drawn = document.querySelector( '[data-checkout-busy]' ).content.querySelector( '.mizzey-button' ).textContent.trim();
			return { kept: b.isConnected, busy: b.getAttribute( 'aria-busy' ), label: b.textContent.trim() === drawn, focus: document.activeElement === b };
		} );
		assert.deepEqual( during, { kept: true, busy: 'true', label: true, focus: true }, 'Place order stays busy while the order is placed' );
		if ( lang === 'en' ) assert.match( await page.evaluate( () => window.mizzeyPlace.textContent ), /Placing your order/ );
		const problem = page.locator( '[data-checkout-problem]' );
		await problem.waitFor( { state: 'visible' } );
		assert.equal( sent, 1, 'A double press sends one Place order' );
		assert.equal( note, 'Ring twice', 'Place order sends the note' );
		assert.equal( method, chosen, 'Place order sends the method kept at Continue to review, not a radio checked since' );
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
		assert.equal( await focused( page ), 'mizzey-checkout-handoff', 'The handoff frame takes the focus' );
		assert.equal( loads, 0, 'Every answer came in place' );
		assert.deepEqual( errors, [] );

		// N4: drawn ready on Review, each Place order is described by its "finish the steps" sentence again once the page
		// leaves Review.
		await page.unroute( /\/wc\/store(\/v1)?\/checkout(\?|$)/ );
		await page.goto( page.url().split( '#' )[ 0 ] );
		await page.locator( '[data-checkout-review]' ).waitFor( { state: 'visible' } );
		await tap( page.locator( '[data-checkout-change-step="payment"]:visible' ).first() );
		await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
		const waiting = await page.evaluate( () => [ ...document.querySelectorAll( '[data-checkout-place]' ) ].map( ( b ) => {
			const target = document.getElementById( b.getAttribute( 'aria-describedby' ) || '' );
			return Boolean( target && target.textContent.trim() );
		} ) );
		assert.ok( waiting.length > 0 && waiting.every( Boolean ), 'Away from Review, each Place order is described by its waiting sentence ' + JSON.stringify( waiting ) );

		if ( phone ) {
			// SF1: Place order's answer lost on the way. Cash on delivery, so the order is real and no payment page is asked for.
			await tap( page.locator( `[data-checkout-payment-form] label.mizzey-checkout__method:has(input[value="${ plan.cod }"])` ) );
			await tap( page.locator( '[data-checkout-to-review]' ) );
			await page.locator( '[data-checkout-review]' ).waitFor( { state: 'visible' } );
			await agree( page, tap, phone, false, false );
			let asked = 0;
			page.on( 'request', ( request ) => { if ( request.url().includes( 'mizzey_placed=' ) ) asked++; } );
			let reach = false;
			await page.route( /\/wc\/store(\/v1)?\/checkout(\?|$)/, async ( route ) => {
				if ( route.request().method() !== 'POST' ) return route.continue();
				// The store gets the request (the second press) or not (the first); the browser never gets the answer.
				if ( reach ) await route.fetch().catch( () => null );
				return route.abort();
			} );
			const button = page.locator( '[data-checkout-place]:visible' ).first();
			await tap( button );
			// Fix 3: the drawn offline line 12 under Place order, not the red frame above the steps.
			const cut = page.locator( '.mizzey-offline:visible' );
			await cut.waitFor( { state: 'visible' } );
			if ( lang === 'en' ) assert.equal( ( await cut.innerText() ).trim(), 'We could not reach Mizzey. Check your connection and try again.' );
			assert.ok( await page.locator( '[data-checkout-problem]' ).isHidden(), 'Fix 3: no red frame for a lost connection' );
			assert.equal( await page.evaluate( () => {
				const line = [ ...document.querySelectorAll( '.mizzey-offline' ) ].find( ( el ) => el.getClientRects().length );
				return Math.round( line.getBoundingClientRect().top - line.previousElementSibling.getBoundingClientRect().bottom );
			} ), 12, 'Fix 3: the line sits 12 under the visible Place order' );
			assert.equal( asked, 1, 'A lost answer asks once whether the order was made' );
			assert.ok( await button.isEnabled() && /step=review/.test( page.url() ), 'The page stays on Review, Place order can be pressed again' );
			// The next press asks first (none was made), sends, and the store makes the order but its answer is lost: the
			// page goes to that order, never to "We couldn't place your order".
			reach = true;
			await tap( button );
			await page.waitForURL( /key=wc_order_/, { timeout: 30000 } );
			assert.ok( asked >= 3, 'The lookup ran before the press and after the lost answer (' + asked + ')' );
		}
		if ( lang === 'en' && ! phone ) await noScript( browser, context, lang );
	} catch ( error ) {
		console.log( lang, width, errors, page.url() );
		throw error;
	} finally {
		await context.close();
	}
}

// S2: without a script a refused post comes back on the step it came from, its sentence shown there. The session is
// the one the script run brought to Review.
let quiet = 0;
async function noScript( browser, context, lang ) {
	const ns = await browser.newContext( { javaScriptEnabled: false, storageState: await context.storageState(), viewport: { width: 1440, height: 900 } } );
	const page = await ns.newPage();
	page.setDefaultTimeout( 15000 );
	// The posts as the form sends them, one field changed where a refusal is wanted.
	let change = null;
	await page.route( /^https?:\/\//, async ( route ) => {
		const request = route.request();
		if ( site.outside.test( request.url() ) ) return route.abort();
		if ( change && request.method() === 'POST' && ( request.postData() || '' ).includes( change[ 0 ] ) ) {
			return route.continue( { postData: request.postData().replace( change[ 1 ], change[ 2 ] ) } );
		}
		return route.continue();
	} );
	const base = plan[ lang ].checkout;
	const at = ( step ) => base + ( base.includes( '?' ) ? '&' : '?' ) + 'step=' + step;
	const post = async ( locator ) => { await Promise.all( [ page.waitForNavigation(), locator.click() ] ); };
	try {
		// Terms not ticked: Place order comes back on Review, the reason under the box.
		await page.goto( at( 'review' ) );
		assert.ok( await page.locator( '[data-checkout-review]' ).isVisible(), 'No script: Review opens' );
		await post( page.locator( '[data-checkout-place]:visible' ).first() );
		assert.ok( await page.locator( '[data-checkout-review]' ).isVisible(), 'No script: a refused Place order comes back on Review' );
		assert.ok( await page.locator( '[data-checkout-terms-message]' ).isVisible() && ( await page.locator( '[data-checkout-terms-message]' ).innerText() ).trim().length > 0, 'No script: the terms box says why' );
		assert.equal( await page.locator( '[data-checkout-terms] input[type="checkbox"]' ).getAttribute( 'aria-invalid' ), 'true' );

		// An expired form: Place order comes back on Review with the sentence shown.
		change = [ '_mizzey_place', /_mizzey_place=[^&]*/, '_mizzey_place=expired' ];
		await page.locator( '[data-checkout-terms] input[type="checkbox"]' ).check();
		await post( page.locator( '[data-checkout-place]:visible' ).first() );
		assert.ok( await page.locator( '[data-checkout-review]' ).isVisible() && await page.locator( '[data-checkout-problem]' ).isVisible(), 'No script: an expired Place order comes back on Review with its sentence' );

		// A refused Continue to payment (no method sent): back on Shipping, the sentence in the step.
		change = [ '_mizzey_shipping', /(^|&)rate=[^&]*/, '$1rate=' ];
		await page.goto( at( 'shipping' ) );
		await post( page.locator( '[data-checkout-to-payment]' ) );
		const said = page.locator( '[data-checkout-shipping] .mizzey-checkout__said' );
		assert.ok( await page.locator( '[data-checkout-shipping]' ).isVisible() && await said.isVisible() && ( await said.innerText() ).trim().length > 0, 'No script: a refused Continue comes back on Shipping with its sentence' );

		// A refused Continue to review (an expired form): back on Payment, the sentence in the step.
		change = [ '_mizzey_payment', /_mizzey_payment=[^&]*/, '_mizzey_payment=expired' ];
		await page.goto( at( 'payment' ) );
		await post( page.locator( '[data-checkout-to-review]' ) );
		const paid = page.locator( '[data-checkout-payment] .mizzey-checkout__said' );
		assert.ok( await page.locator( '[data-checkout-payment]' ).isVisible() && await paid.isVisible(), 'No script: a refused Continue to review comes back on Payment with its sentence' );

		// The code form names its step; a refused code comes back on that step, the sentence under the field.
		change = null;
		await page.goto( at( 'review' ) );
		assert.equal( await page.locator( '.mizzey-cart__code-form input[name="step"]' ).getAttribute( 'value' ), 'review', 'No script: the code form names its step' );
		const nonce = await page.locator( '.mizzey-cart__code-form input[name="woocommerce-cart-nonce"]' ).getAttribute( 'value' );
		const answer = await ns.request.post( base, { form: { 'woocommerce-cart-nonce': nonce, coupon_code: 'NOPE-T165', apply_coupon: '1', step: 'review' } } );
		await page.setContent( await answer.text() );
		assert.ok( await page.locator( '[data-checkout-review]' ).isVisible(), 'No script: a refused code comes back on Review' );
		const field = page.locator( '.mizzey-cart__code-form input[name="coupon_code"]' );
		assert.ok( await field.isVisible() && 'true' === await field.getAttribute( 'aria-invalid' ), 'No script: the code field shows its error' );

		// N5: Continue to review refused for want of a delivery option (the address changed after it was chosen) comes back
		// on Shipping, the sentence there.
		await page.goto( at( 'review' ) );
		const payment = await page.locator( '[data-checkout-payment-form] input[name="_mizzey_payment"]' ).getAttribute( 'value' );
		const usable = await page.locator( '[data-checkout-payment-form] input[name="method"]:not([disabled])' ).first().getAttribute( 'value' );
		await page.goto( at( 'address' ) );
		change = [ '_mizzey_checkout', /address_1=[^&]*/, 'address_1=9+Changed+Street' ];
		await post( page.locator( '[data-checkout-continue]' ) );
		change = null;
		const back = await ns.request.post( base, { form: { _mizzey_payment: payment, method: usable } } );
		await page.setContent( await back.text() );
		const ship = page.locator( '[data-checkout-shipping] .mizzey-checkout__said' );
		assert.ok( await page.locator( '[data-checkout-shipping]' ).isVisible() && /Choose a delivery option/.test( await ship.innerText() ), 'No script: Continue to review without a delivery option comes back on Shipping, said there' );
		quiet++;
	} finally {
		await ns.close();
	}
}

// N8: a refused Try again on the card return page answers in place and is sent once. The session t165 hands over is at
// the shared checkout limit, so the press is refused before any payment page is asked for.
let retried = 0;
async function retry( browser ) {
	const context = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
	await context.route( site.outside, ( route ) => route.abort() );
	await context.addCookies( plan.retry.cookies );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	try {
		// The real order received address: the theme draws the card return page there, with its own script.
		await page.goto( plan.retry.url );
		await page.locator( '[data-return-retry] button' ).first().waitFor();
		let posts = 0;
		let loads = 0;
		const target = plan.retry.url.split( '?' )[ 0 ];
		page.on( 'request', ( request ) => {
			if ( request.method() === 'POST' && request.url().split( '?' )[ 0 ] === target ) posts++;
			if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) loads++;
		} );
		const button = page.locator( '[data-return-retry] button' ).first();
		await button.click();
		const said = page.locator( '[data-return-said]' );
		await said.waitFor( { state: 'visible' } );
		assert.ok( ( await said.innerText() ).trim().length > 0, 'A refused Try again says why, in place' );
		await page.waitForTimeout( 800 );
		assert.equal( posts, 1, 'A refused Try again is sent once' );
		assert.equal( loads, 0, 'A refused Try again loads no page' );
		assert.ok( await button.isEnabled(), 'Try again can be pressed again' );
		retried++;
	} finally {
		await context.close();
	}
}

// A signed-in shopper at Review (t165 brings two there): consent recorded for the current versions ticks the box
// directly and the links still open the popup; consent recorded for an older terms page needs the popup again.
// 070 FR-007: the phone t165 gave three open cash orders. The page was drawn before the phone was known, so the Payment
// step that says it can only come with the Address answer, in place.
let cashless = 0;
async function refusedCash( browser, lang ) {
	const context = await browser.newContext( { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } );
	await context.route( site.outside, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	const tap = ( locator ) => locator.tap();
	let loads = 0;
	try {
		await seed( context, lang );
		await page.goto( plan[ lang ].checkout );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		page.on( 'request', ( request ) => { if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) loads++; } );
		const cash = page.locator( `[data-checkout-payment] input[name="method"][value="${ plan.cod }"]` );
		assert.ok( await cash.isEnabled(), 'Cash on delivery can be chosen before the phone is known' );
		await address( page, lang, 390, tap, plan.open );
		await tap( page.locator( '[data-checkout-to-payment]' ) );
		await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
		const drawn = await cash.evaluate( ( input ) => {
			const card = input.closest( '.mizzey-checkout__method' );
			const line = card.querySelector( '.mizzey-checkout__method-estimate' );
			const group = input.closest( '[role="radiogroup"]' );
			return {
				off: input.disabled && card.classList.contains( 'is-unavailable' ),
				muted: getComputedStyle( card.querySelector( '.mizzey-checkout__method-name' ) ).color,
				strength: getComputedStyle( line ).opacity,
				line: line.textContent.trim(),
				// The group is described by the line; with no other method to use there is no group, and the notice says it.
				heard: group ? ( group.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ).includes( line.id )
					: ( document.querySelector( '[data-checkout-payment] [role="status"]' )?.textContent || '' ).includes( line.textContent.trim() ),
				another: Boolean( document.querySelector( '[data-checkout-payment] input[name="method"]:not(:disabled)' ) ),
			};
		} );
		assert.deepEqual( drawn, { off: true, muted: 'rgb(91, 100, 128)', strength: '1', line: plan[ lang ].refused[ drawn.another ? 'another' : 'alone' ], heard: true, another: drawn.another }, 'Three open cash orders: cash is dimmed and says why' );
		assert.equal( loads, 0, 'The Payment step came in place' );
		cashless++;
	} catch ( error ) {
		console.log( 'refused cash', lang, page.url() );
		throw error;
	} finally {
		await context.close();
	}
}

let shortcut = 0;
async function recordedConsent( browser ) {
	for ( const kind of [ 'recorded', 'stale' ] ) {
		const context = await browser.newContext( { viewport: { width: 1440, height: 900 } } );
		await context.addCookies( plan.signed[ kind ] );
		const page = await context.newPage();
		page.setDefaultTimeout( 15000 );
		try {
			await page.goto( plan.signed.review );
			const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
			if ( await decline.isVisible() ) await decline.click();
			await page.locator( '[data-checkout-review]' ).waitFor( { state: 'visible' } );
			const box = page.locator( '[data-checkout-terms] input[type="checkbox"]' );
			const open = () => page.evaluate( () => document.getElementById( 'mizzey-policies' )?.open === true );
			await box.click();
			await page.waitForTimeout( 400 );
			if ( kind === 'recorded' ) {
				assert.ok( await box.isChecked() && ! await open(), 'Recorded consent: the box ticks directly' );
				await page.locator( '[data-checkout-review] a[data-mizzey-policies]' ).first().click();
				await page.waitForFunction( () => document.getElementById( 'mizzey-policies' )?.open === true );
				await page.keyboard.press( 'Escape' );
				await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
				assert.ok( await box.isChecked(), 'Recorded consent: the link opened the popup, the box kept' );
			} else {
				assert.ok( ! await box.isChecked() && await open(), 'Consent for an older terms page: the box opens the popup' );
			}
		} catch ( error ) {
			console.log( 'recorded consent', kind, page.url() );
			throw error;
		} finally {
			await context.close();
		}
	}
	shortcut++;
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			await retry( browser );
			await recordedConsent( browser );
			for ( const lang of [ 'en', 'ar' ] ) {
				await refusedCash( browser, lang );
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
	say( [
		passed + ' combinations passed',
		quiet + ' no-script checks passed',
		retried + ' refused retries said in place',
		shortcut + ' recorded-consent checks passed',
		cashless + ' refused-cash checks passed',
	].join( '\n' ) );
} )().catch( fail );
