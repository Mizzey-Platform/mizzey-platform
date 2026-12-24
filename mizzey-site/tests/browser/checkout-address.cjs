/**
 * Spec 074 slice 1, driven by t161: the Address step in a real browser. Chromium and WebKit with touch, 390 and 1440,
 * English and Arabic. The step answers in place, the district search box works with the keyboard, the server keeps the
 * address (the Shipping step follows), Back returns to the step, an order is placed (once, slice 3's steps), and Sign in comes back
 * to the checkout.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { say, fail } = require( './_answer.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { localSite } = require( './_local.cjs' );
const site = localSite( plan.en.checkout );
const { pw, launch } = loadPlaywright();
const cache = path.join( require( 'node:os' ).homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
const axe = process.env.AXE_PATH || ( fs.existsSync( cache ) ? fs.readdirSync( cache ) : [] )
	.map( ( dir ) => path.join( cache, dir, 'node_modules', 'axe-core', 'axe.min.js' ) ).find( ( file ) => fs.existsSync( file ) );

async function seed( context, lang ) {
	const read = await context.request.get( plan.rest );
	const answer = await context.request.post( plan.rest + '/add-item', { headers: { Nonce: read.headers().nonce }, data: { id: plan[ lang ].product, quantity: 1 } } );
	assert.ok( answer.ok(), 'Seed cart ' + answer.status() + ' ' + ( await answer.text() ).slice( 0, 160 ) );
}

async function open( browser, width ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone } );
	await context.route( site.outside, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	return { context, page, phone };
}

async function consent( page, tap ) {
	const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
	if ( await decline.isVisible() ) await tap( decline );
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

async function exercise( browser, lang, width, place ) {
	const { context, page, phone } = await open( browser, width );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	// A phone and an email of their own for each language, width and run: more than three open cash orders are refused.
	const run = Date.now();
	const number = '010' + ( lang === 'ar' ? 1 : 2 ) + ( phone ? 1 : 2 ) + String( run ).slice( -6 );
	const email = 'checkout-' + run + '-' + lang + width + '@example.com';
	let loads = 0;
	try {
		await seed( context, lang );
		await page.goto( plan[ lang ].checkout );
		await consent( page, tap );
		page.on( 'request', ( request ) => { if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) loads++; } );
		assert.equal( await page.locator( 'html' ).getAttribute( 'dir' ) === 'rtl', lang === 'ar' );
		// The short secure header, and Help from the main header's own setting.
		assert.match( await page.locator( '.mizzey-checkout__secure' ).innerText(), lang === 'ar' ? /.+/ : /Secure checkout/ );
		if ( plan[ lang ].help ) assert.equal( await page.locator( '.mizzey-checkout__help' ).getAttribute( 'href' ), plan[ lang ].help );
		// Every fillable field carries its autofill purpose.
		for ( const [ id, purpose ] of [ [ 'full-name', 'name' ], [ 'state', 'address-level1' ], [ 'city', 'address-level2' ], [ 'district', 'address-level3' ], [ 'address-1', 'address-line1' ], [ 'building', 'address-line2' ], [ 'phone', 'tel-national' ], [ 'email', 'email' ] ] ) {
			assert.equal( await page.getAttribute( '#mizzey-checkout-' + id, 'autocomplete' ), purpose, id );
		}
		if ( browser.browserType().name() === 'chromium' && axe ) {
			await page.addScriptTag( { path: axe } );
			const issues = await page.evaluate( async () => ( await window.axe.run( '.mizzey-checkout-page', { resultTypes: [ 'violations' ] } ) ).violations
				.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => [ v.id, v.nodes[ 0 ].target ] ) );
			assert.deepEqual( issues, [], 'axe ' + JSON.stringify( issues ) );
		}

		// An empty Continue answers in place and marks the fields. No error summary box (owner ruling, 7 December
		// 2026): one sentence under each field, and the first field in error takes the focus, so a screen reader
		// hears its name and, through aria-describedby, its sentence.
		await tap( page.locator( '[data-checkout-continue]' ) );
		await page.waitForFunction( () => document.querySelectorAll( '[data-checkout-form] [aria-invalid="true"]' ).length > 3 );
		// Finding 4: the attribute says true.
		assert.equal( await page.getAttribute( '#mizzey-checkout-full-name', 'aria-invalid' ), 'true' );
		assert.equal( await page.locator( '[data-checkout-alert]' ).isVisible(), false, 'no summary box over the form' );
		assert.equal( await page.evaluate( () => document.activeElement?.id ), 'mizzey-checkout-full-name', 'the first field in error takes the focus' );
		const described = await page.getAttribute( '#mizzey-checkout-full-name', 'aria-describedby' );
		assert.ok( described && ( await page.locator( '#' + described.split( ' ' ).pop() ).innerText() ).trim().length > 0, 'the focused field names its sentence' );
		if ( phone ) await noRing( page );

		// The governorate leads the cities, the city leads the districts.
		await page.fill( '#mizzey-checkout-full-name', 'Mona' );
		await page.locator( '#mizzey-checkout-full-name' ).blur();
		assert.equal( await page.getAttribute( '#mizzey-checkout-full-name', 'aria-invalid' ), null, 'A fixed field drops aria-invalid' );
		// The governorate and the city are the district's drawn picker (owner ruling, 14 December 2026): chosen in the
		// text box and its list, the list 44 high a line (52 in the phone's sheet) and the choice marked.
		const state = page.locator( '#mizzey-checkout-state-search' );
		assert.equal( await state.getAttribute( 'role' ), 'combobox' );
		assert.equal( await page.locator( '#mizzey-checkout-state' ).isVisible(), false, 'the select is the hidden field behind the picker' );
		await state.click();
		await page.locator( `#mizzey-checkout-state-list [data-value="${ plan.state }"]` ).click();
		assert.equal( await page.locator( '#mizzey-checkout-state' ).inputValue(), plan.state );
		await page.waitForFunction( () => document.querySelector( '#mizzey-checkout-city' ).options.length > 1 && ! document.querySelector( '#mizzey-checkout-city-search' ).disabled );
		const city = page.locator( '#mizzey-checkout-city-search' );
		await city.focus();
		await page.keyboard.press( 'ArrowDown' );
		assert.equal( await city.getAttribute( 'aria-expanded' ), 'true' );
		const option = page.locator( `#mizzey-checkout-city-list [data-value="${ plan.city }"]` );
		assert.equal( await option.evaluate( ( node ) => Math.round( node.getBoundingClientRect().height ) ), page.viewportSize().width < 1024 ? 52 : 44, 'options as high as the district list' );
		await option.click();
		assert.equal( await page.locator( '#mizzey-checkout-city' ).inputValue(), plan.city );
		await city.click();
		assert.equal( await page.locator( '#mizzey-checkout-city-list .is-chosen' ).getAttribute( 'data-value' ), plan.city, 'the chosen city is marked' );
		await page.keyboard.press( 'Escape' );
		// On a phone the sheet leaves for a moment, and holds the keyboard until it has gone.
		await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-city-popup' ).open );
		await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district' ).disabled );
		// UI 9: the parent hints go once their parent is chosen.
		for ( const id of [ 'city', 'district' ] ) {
			const words = await page.locator( `#mizzey-checkout-${ id }-message` ).innerText();
			assert.doesNotMatch( words, /first\.|أولاً/, `${ id } still asks for its parent` );
		}

		// The district's field opens its list; the search in it is the combobox: listbox, arrows, Escape and Enter.
		const box = page.locator( '#mizzey-checkout-district' );
		const search = page.locator( '#mizzey-checkout-district-popup [role="combobox"]' );
		assert.equal( await box.getAttribute( 'role' ), 'combobox' );
		await box.focus();
		await page.keyboard.press( 'ArrowDown' );
		assert.equal( await box.getAttribute( 'aria-expanded' ), 'true' );
		const listbox = page.locator( '#' + await search.getAttribute( 'aria-controls' ) );
		assert.equal( await listbox.getAttribute( 'role' ), 'listbox' );
		const options = await listbox.locator( '[role=option]' ).count();
		assert.ok( options > 0 );
		await page.keyboard.press( 'ArrowDown' );
		const first = await search.getAttribute( 'aria-activedescendant' );
		assert.ok( first, 'ArrowDown makes an option active' );
		if ( options > 1 ) {
			await page.keyboard.press( 'ArrowDown' );
			assert.notEqual( await search.getAttribute( 'aria-activedescendant' ), first );
			await page.keyboard.press( 'ArrowUp' );
		}
		assert.equal( await search.getAttribute( 'aria-activedescendant' ), first );
		await page.keyboard.press( 'Escape' );
		assert.equal( await box.getAttribute( 'aria-expanded' ), 'false' );
		// A phone's sheet is still leaving, and a press on the field then would close it, not open it again.
		await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district-popup' ).open );
		// "My area is not listed": the list closes, the field keeps the focus and is typed under its own helper, and
		// "Choose from the list" goes back to the whole list (074 FR-021).
		await box.click();
		await listbox.locator( '[data-unlisted]' ).click();
		await page.waitForFunction( () => ! document.querySelector( '#mizzey-checkout-district-popup' ).open && document.querySelector( 'input[name="district_unlisted"]' ).checked );
		assert.deepEqual( await page.evaluate( () => {
			const input = document.querySelector( '#mizzey-checkout-district' );
			const line = document.querySelector( '#mizzey-checkout-district-message' );
			return [ input.hasAttribute( 'aria-invalid' ), input.closest( '.mizzey-field' ).classList.contains( 'is-error' ), line.className, line.textContent === line.dataset.unlistedHint ];
		} ), [ false, false, 'mizzey-field__helper', true ], 'not listed leaves no district error' );
		const listed = page.locator( '.mizzey-checkout__district .mizzey-picker__back' );
		// A typed district is a plain text field, no combobox, so it has no list to call open or closed; the button that
		// opens the list says it is closed.
		const plain = () => box.evaluate( ( node ) => [ 'role', 'aria-haspopup', 'aria-controls', 'aria-expanded' ].filter( ( name ) => node.hasAttribute( name ) ) );
		assert.deepEqual( await plain(), [], 'the typed field is a plain text field' );
		assert.deepEqual( [ await listed.getAttribute( 'aria-expanded' ), await listed.getAttribute( 'aria-controls' ) ], [ 'false', 'mizzey-checkout-district-popup' ], 'the way back says its list is closed' );
		assert.ok( await listed.isVisible() && await page.locator( 'input[name="district_unlisted"]' ).isChecked(), 'the typed field offers the list again' );
		assert.equal( await box.evaluate( ( node ) => document.activeElement === node ), true, 'the field keeps the focus' );
		await box.pressSequentially( 'ewfwef' );
		assert.deepEqual( [ await plain(), await page.evaluate( () => document.querySelector( '#mizzey-checkout-district-popup' ).open ) ], [ [], false ], 'a typed district opens no list' );
		assert.equal( await box.inputValue(), 'ewfwef' );
		await page.waitForFunction( () => document.querySelector( '[data-checkout-district-status]' ).textContent.trim() !== '' );
		await tap( listed );
		assert.equal( await page.locator( 'input[name="district_unlisted"]' ).isChecked(), false );
		assert.equal( await box.getAttribute( 'aria-expanded' ), 'true', 'Choose from the list opens it' );
		assert.equal( await listed.isVisible(), false );
		// Nothing found: the sentence over the not-listed row.
		await search.fill( 'ewfwef' );
		assert.equal( await listbox.locator( '[role=option]:visible' ).count(), 1 );
		assert.ok( await listbox.locator( '[data-unlisted]' ).isVisible() );
		assert.equal( ( await page.locator( '#mizzey-checkout-district-popup .mizzey-picker__none' ).innerText() ).trim(), await page.locator( '#mizzey-checkout-district-popup .mizzey-picker__none' ).getAttribute( 'data-none' ) );
		await search.fill( plan[ lang ].district.slice( 0, 4 ) );
		assert.equal( await box.getAttribute( 'aria-expanded' ), 'true' );
		await page.keyboard.press( 'ArrowDown' );
		await page.keyboard.press( 'Enter' );
		assert.equal( await box.inputValue(), plan[ lang ].district );
		assert.equal( await box.getAttribute( 'aria-expanded' ), 'false' );

		// A villa swaps the number group only; the street or compound stays.
		await tap( page.locator( 'label.mizzey-checkout__chip:has(input[value="villa"])' ) );
		assert.ok( await page.locator( '#mizzey-checkout-villa' ).isVisible() && await page.locator( '#mizzey-checkout-address-1' ).isVisible() );
		assert.ok( await page.locator( '#mizzey-checkout-floor' ).isHidden() );
		if ( phone ) await noRing( page );
		await tap( page.locator( 'label.mizzey-checkout__chip:has(input[value="apartment"])' ) );
		await page.fill( '#mizzey-checkout-address-1', '14 Al Nakheel Street' );
		await page.fill( '#mizzey-checkout-building', '14' );
		await page.fill( '#mizzey-checkout-floor', '3' );
		await page.fill( '#mizzey-checkout-apartment', '8' );
		// Finding 5: eleven digits with the leading 0 pass in the browser as on the server.
		await page.fill( '#mizzey-checkout-phone', number );
		await page.fill( '#mizzey-checkout-email', email );
		if ( ! phone ) {
			// The keyboard shows where it is: Tab from the last field reaches Continue with a visible ring.
			await page.focus( '#mizzey-checkout-email' );
			await page.keyboard.press( 'Tab' );
			const ring = await page.evaluate( () => {
				const el = document.activeElement;
				const css = getComputedStyle( el );
				return [ el.matches( '[data-checkout-continue]' ), el.matches( ':focus-visible' ), css.outlineStyle !== 'none' || css.boxShadow !== 'none' ];
			} );
			assert.deepEqual( ring, [ true, true, true ], 'Keyboard focus is visible on Continue' );
		}

		// FR-018: the language link keeps what is typed and picked, there and back; each place shows in the page's own
		// language, nothing is marked wrong and the kept copy is gone.
		for ( const to of [ lang === 'ar' ? 'en' : 'ar', lang ] ) {
			await tap( page.locator( '.mizzey-checkout__link[hreflang]' ) );
			await page.waitForFunction( ( [ code, district ] ) => document.documentElement.lang.startsWith( code ) && document.querySelector( '#mizzey-checkout-district' )?.value === district, [ to, plan[ to ].district ] );
			assert.deepEqual( await page.evaluate( () => [ ...[ 'full-name', 'state', 'city', 'address-1', 'building', 'floor', 'apartment', 'phone', 'email' ].map( ( id ) => document.querySelector( '#mizzey-checkout-' + id ).value.replace( id === 'phone' ? /\s/g : '', '' ) ),
				document.querySelectorAll( '[data-checkout-form] [aria-invalid="true"]' ).length, sessionStorage.getItem( 'mizzeyCheckoutLanguage' ) ] ),
			[ 'Mona', plan.state, plan.city, '14 Al Nakheel Street', '14', '3', '8', number.slice( 1 ), email, 0, null ], 'FR-018: the language link keeps the address step in ' + to );
			await page.waitForLoadState( 'load' );
		}

		// Fix 3 (FR-016): with the network gone Continue stays on the step, keeps what was typed and says the drawn line
		// (the crossed-out signal and the sentence) 12 under the button; nothing is posted and the page is not left.
		await context.setOffline( true );
		const away = loads;
		await tap( page.locator( '[data-checkout-continue]' ) );
		const cut = page.locator( '[data-checkout-form] .mizzey-offline' );
		await cut.waitFor( { state: 'visible' } );
		const under = await page.evaluate( () => {
			// The layout boxes, not the drawn ones: after a tap the button is still springing back from its press.
			const button = document.querySelector( '[data-checkout-continue]' );
			const line = document.querySelector( '[data-checkout-form] .mizzey-offline' );
			const css = getComputedStyle( line );
			return [ line.offsetTop - button.offsetTop - button.offsetHeight, css.fontSize, Math.round( parseFloat( css.lineHeight ) ) + 'px', line.getAttribute( 'role' ), getComputedStyle( line.querySelector( 'svg' ) ).stroke ];
		} );
		const kept = await page.inputValue( '#mizzey-checkout-apartment' );
		await context.setOffline( false );
		assert.deepEqual( [ loads - away, page.url().startsWith( 'chrome-error' ), kept ], [ 0, false, '8' ], 'Fix 3: offline Continue stays on the step and keeps what was typed' );
		// The board's 13/20 is the label type; Arabic takes the Arabic label type (14/24), as every label on the page does.
		assert.deepEqual( under, [ 12, ...( lang === 'ar' ? [ '14px', '24px' ] : [ '13px', '20px' ] ), 'alert', 'rgb(205, 41, 73)' ], 'Fix 3: the drawn offline line 12 under Continue' );
		if ( lang === 'en' ) assert.equal( ( await cut.innerText() ).trim(), 'We could not reach Mizzey. Check your connection and try again.' );

		// Continue answers in place, moves to Shipping and saves the address the order will take.
		const before = loads;
		await tap( page.locator( '[data-checkout-continue]' ) );
		await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
		assert.equal( loads - before, 0, 'Continue loaded a new document' );
		assert.equal( await page.locator( '.mizzey-offline' ).count(), 0, 'Fix 3: the offline line goes once the step answers' );
		assert.match( page.url(), /step=shipping/ );
		if ( phone ) await noRing( page );
		// Finding 9: the stepper and the done Address step are what a reload of ?step=shipping draws.
		const drawn = await page.evaluate( async () => {
			const state = ( doc ) => [ ...doc.querySelectorAll( '[data-checkout-steps]' ) ].map( ( d ) => d.hidden )
				.concat( doc.querySelector( '[data-checkout-done]' ).hidden, doc.querySelector( '[data-checkout-open]' ).hidden, doc.querySelector( '[data-checkout-done-line]' ).textContent.trim() );
			const fresh = new DOMParser().parseFromString( await ( await fetch( location.href, { credentials: 'same-origin' } ) ).text(), 'text/html' );
			return [ state( document ), state( fresh ) ];
		} );
		assert.deepEqual( drawn[ 0 ], drawn[ 1 ], 'In place matches the reload' );
		// Slice 3: four step lines (Address, Shipping, Payment, Review), then the done step and the open step.
		assert.deepEqual( drawn[ 0 ].slice( 0, 6 ), [ true, false, true, true, false, true ] );
		assert.match( drawn[ 0 ][ 6 ], /14 Al Nakheel Street/ );
		// The order takes the address the server holds: the Store API cart reads it back.
		const customer = await page.evaluate( async ( rest ) => {
			const cart = await ( await fetch( rest, { credentials: 'same-origin' } ) ).json();
			return { shippingAddress: cart.shipping_address, billingAddress: cart.billing_address };
		}, plan.rest );
		assert.equal( customer.shippingAddress.address_1, '14 Al Nakheel Street' );
		assert.equal( customer.shippingAddress.city, plan.city );
		assert.equal( customer.billingAddress.email, email );

		// Back returns to the step without a new document or a resubmission; Forward returns to Shipping.
		let posts = 0;
		page.on( 'request', ( request ) => { if ( request.method() === 'POST' && request.url().includes( '/checkout/' ) && ! request.url().includes( 'wc/store' ) ) posts++; } );
		const back = loads;
		await page.goBack();
		await page.locator( '[data-checkout-form]' ).waitFor( { state: 'visible' } );
		assert.deepEqual( [ loads - back, posts ], [ 0, 0 ], 'Back' );
		assert.equal( await page.inputValue( '#mizzey-checkout-full-name' ), 'Mona' );
		assert.ok( await page.locator( '[data-checkout-done]' ).isHidden() && await page.locator( '[data-checkout-steps="address"]' ).isVisible(), 'Back restores the open step' );
		await page.goForward();
		await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
		// Change on the done step opens the Address step in place; Back returns to the done step.
		await page.waitForLoadState( 'load' );
		await tap( page.locator( '[data-checkout-change]' ) );
		await page.locator( '[data-checkout-form]' ).waitFor( { state: 'visible' } );
		assert.match( page.url(), /step=address/ );
		assert.ok( await page.locator( '[data-checkout-done]' ).isHidden() && await page.locator( '[data-checkout-steps="address"]' ).isVisible(), 'Change opens the Address step' );
		await page.goBack();
		await page.locator( '[data-checkout-shipping]' ).waitFor( { state: 'visible' } );
		assert.ok( await page.locator( '[data-checkout-done]' ).isVisible(), 'Back returns to the done step' );

		if ( place ) {
			// Slice 3: Continue to payment, cash on delivery, Continue to review, the terms box, then Place order.
			await tap( page.locator( '[data-checkout-to-payment]' ) );
			await page.locator( '[data-checkout-payment]' ).waitFor( { state: 'visible' } );
			await tap( page.locator( 'label.mizzey-checkout__method:has(input[name="method"][value="cod"])' ) );
			await tap( page.locator( '[data-checkout-to-review]' ) );
			await page.locator( '[data-checkout-review]' ).waitFor( { state: 'visible' } );
			// The box opens the terms popup (C1-Terms-Popup at checkout); both texts read to the end, I agree ticks it.
			await tap( page.locator( '[data-checkout-terms] input[type="checkbox"]' ) );
			await page.waitForFunction( () => document.getElementById( 'mizzey-policies' )?.open === true );
			for ( const kind of [ 'terms', 'privacy' ] ) {
				if ( kind === 'privacy' ) await tap( page.locator( '[data-mizzey-policy-tab="privacy"]' ) );
				await page.waitForFunction( ( k ) => ! document.querySelector( `[data-mizzey-policy-text="${ k }"]` ).hidden, kind );
				await page.evaluate( ( k ) => { const text = document.querySelector( `[data-mizzey-policy-text="${ k }"]` ); text.scrollTop = text.scrollHeight; }, kind );
				await page.waitForFunction( ( k ) => document.querySelector( `[data-mizzey-policy-tab="${ k }"]` ).classList.contains( 'is-read' ), kind );
			}
			await tap( page.locator( '#mizzey-policies [data-mizzey-policy-agree]' ) );
			await page.waitForFunction( () => ! document.getElementById( 'mizzey-policies' ).open );
			assert.ok( await page.locator( '[data-checkout-terms] input[type="checkbox"]' ).isChecked(), 'I agree ticks the terms box' );
			await tap( page.locator( '[data-checkout-place]:visible' ).first() );
			await page.waitForURL( /order-received\/(\d+)/, { timeout: 30000 } ).catch( async ( error ) => {
				const said = await page.locator( '[data-checkout-problem], [data-checkout-terms-message], .mizzey-checkout__said' ).allInnerTexts();
				throw new Error( 'Place order: ' + JSON.stringify( said ) + ' ' + error.message.split( '\n' )[ 0 ] );
			} );
			console.log( 'order ' + page.url().match( /order-received\/(\d+)/ )[ 1 ] );
		}
		assert.deepEqual( errors, [] );
	} catch ( error ) {
		console.log( lang, width, errors, page.url() );
		throw error;
	} finally {
		await context.close();
	}
}

// Sign in from the checkout comes back to the checkout, and only to this site.
async function signIn( browser ) {
	const { context, page } = await open( browser, 1440 );
	try {
		await seed( context, 'en' );
		await page.goto( plan.en.checkout );
		await consent( page, ( l ) => l.click() );
		await page.click( 'a.mizzey-checkout__pill[href*="redirect_to"]' );
		await page.fill( 'form.login input[name="username"]', plan.user.login );
		await page.fill( 'form.login input[name="password"]', plan.user.password );
		await Promise.all( [ page.waitForURL( ( url ) => url.pathname === new URL( plan.en.checkout ).pathname, { timeout: 20000 } ), page.click( 'form.login [name="login"]' ) ] );
		assert.equal( await page.locator( '.mizzey-checkout__saved.is-selected input[name="address_id"]:checked' ).count(), 1, 'Signed in, the default address is chosen' );
		// The saved cart joined this one: one quiet note names the item added (C1-Checkout, 19 December 2026), once.
		const joined = page.locator( '.mizzey-checkout__joined' );
		assert.equal( ( await joined.innerText() ).trim(), plan.joined, 'The joined cart names the item added' );
		assert.equal( await joined.getAttribute( 'role' ), 'status', 'The joined note is a quiet status' );
		// Fix 11 (C1-Checkout, the joined note): 12 under the step's heading row, 12 above the first saved address, its
		// mark drawn at 2.25.
		const spaced = await page.evaluate( () => {
			const note = document.querySelector( '.mizzey-checkout__joined' ).getBoundingClientRect();
			const head = document.querySelector( '[data-checkout-address] .mizzey-checkout__section-head' ).getBoundingClientRect();
			const next = [ ...document.querySelectorAll( '[data-checkout-form] > *' ) ].find( ( e ) => e.getClientRects().length ).getBoundingClientRect();
			return [ Math.round( note.top - head.bottom ), Math.round( next.top - note.bottom ), getComputedStyle( document.querySelector( '.mizzey-checkout__joined svg' ) ).strokeWidth ];
		} );
		assert.deepEqual( spaced, [ 12, 12, '2.25px' ], 'Fix 11: the joined note 12 under the heading and 12 above the addresses ' + spaced );
		await page.reload();
		assert.equal( await page.locator( '.mizzey-checkout__joined' ).count(), 0, 'The joined note is said once' );
		await context.clearCookies();
		await page.goto( plan.signin + '?redirect_to=' + encodeURIComponent( 'https://example.com/' ) );
		assert.ok( ! /example\.com/.test( await page.locator( 'form.login input[name="redirect"]' ).inputValue().catch( () => '' ) ), 'Another site is never a return address' );
		console.log( 'Sign in returned to the checkout' );
	} finally {
		await context.close();
	}
}

// Slice 5 widths (spec 074): the journey at 360, 768 and 1024 as well as the drawn 390 and 1440. Nothing scrolls
// sideways; below 1024 the phone layout (one column, the 16 margin); at 1024 the board's frame (C1-Checkout-Desktop):
// the 32 margin, the form 600 and the 336 summary, 24 apart, mirrored in Arabic. From 1280 the 12-column grid, as the
// cart; at 1440 the board's 732 and 516.
async function widths( browser, lang ) {
	for ( const width of [ 360, 768, 1024, 1440 ] ) {
		const phone = width < 768;
		const context = await browser.newContext( { viewport: { width, height: 900 }, hasTouch: phone, isMobile: phone } );
		await context.route( site.outside, ( route ) => route.abort() );
		const page = await context.newPage();
		page.setDefaultTimeout( 15000 );
		const label = lang + ' ' + width;
		try {
			await seed( context, lang );
			await page.goto( plan[ lang ].checkout );
			const m = await page.evaluate( () => {
				const box = ( s ) => { const r = document.querySelector( s ).getBoundingClientRect(); return { start: Math.round( 'rtl' === document.dir ? innerWidth - r.right : r.left ), width: Math.round( r.width ), top: Math.round( r.top ) }; };
				return { scroll: document.documentElement.scrollWidth, vw: document.documentElement.clientWidth, main: box( '.mizzey-checkout__main' ), summary: box( '.mizzey-checkout__summary' ) };
			} );
			assert.equal( m.scroll, m.vw, label + ' nothing scrolls sideways ' + JSON.stringify( m ) );
			if ( width < 1024 ) {
				assert.deepEqual( [ m.main.start, m.main.width ], [ 16, width - 32 ], label + ' one column on the 16 margin ' + JSON.stringify( m ) );
			} else if ( 1440 === width ) {
				assert.deepEqual( [ m.main.start, m.main.width, m.summary.width ], [ 84, 732, 516 ], label + ' the board\'s 732 and 516 ' + JSON.stringify( m ) );
			} else {
				assert.deepEqual( [ m.main.start, m.main.width, m.summary.width ], [ 32, 600, 336 ], label + ' the form 600 and the summary 336 on the 32 margin, as drawn ' + JSON.stringify( m ) );
				assert.equal( m.summary.start - ( m.main.start + m.main.width ), 24, label + ' the form and the summary 24 apart ' + JSON.stringify( m ) );
			}
			console.log( label + ' widths ok' );
		} finally {
			await context.close();
		}
	}
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			if ( engine === 'chromium' ) await signIn( browser );
			if ( engine === 'chromium' ) for ( const lang of [ 'en', 'ar' ] ) await widths( browser, lang );
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 390, 1440 ] ) {
					console.log( engine, lang, width );
					await exercise( browser, lang, width, engine === 'chromium' && lang === 'en' && width === 1440 );
					passed++;
				}
			}
		} finally {
			await browser.close();
		}
	}
	say( passed + ' combinations passed' );
} )().catch( fail );
