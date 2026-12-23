/** Spec 072, driven by t160. Use actual Store API writes except the two refused responses and a delayed answer. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { localSite } = require( './_local.cjs' );
const site = localSite( plan.en.cart );
const { pw, launch } = loadPlaywright();
const path = require( 'node:path' );
const { say, fail } = require( './_answer.cjs' );
const cache = path.join( require( 'node:os' ).homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
const axe = process.env.AXE_PATH || ( fs.existsSync( cache ) ? fs.readdirSync( cache ) : [] )
	.map( ( dir ) => path.join( cache, dir, 'node_modules', 'axe-core', 'axe.min.js' ) ).find( ( file ) => fs.existsSync( file ) );

async function accessibility( page ) {
	await page.addScriptTag( { path: axe } );
	const issues = await page.evaluate( async () => ( await window.axe.run( '.mizzey-cart-page', { resultTypes: [ 'violations' ] } ) ).violations
		.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => [ v.id, v.nodes[ 0 ].target ] ) );
	assert.deepEqual( issues, [], 'K-5 ' + JSON.stringify( issues ) );
}

const line = '.mizzey-cart__line';
const actions = '.mizzey-cart-toasts .mizzey-notice__action';

async function seed( context, { rest, first, next } ) {
	const read = await context.request.get( rest );
	const headers = { Nonce: read.headers().nonce };
	for ( const id of [ first, next ] ) {
		const answer = await context.request.post( rest + '/add-item', { headers, data: { id, quantity: 1 } } );
		assert.ok( answer.ok(), 'Seed cart ' + answer.status() + ' ' + ( await answer.text() ).slice( 0, 160 ) );
		headers.Nonce = answer.headers().nonce || headers.Nonce;
	}
}

/**
 * Presses, and returns the answer. WebKit for Windows can drop a POST on a kept connection as the server closes it
 * ("rewinding of the data stream failed", its curl, never Safari's): that one is pressed again, as a shopper would.
 * Any other failure fails here, and so does a press that sends nothing. A request on its way gets 40 s: the local server
 * has taken 22 s over one while other work kept it busy, and that is not a press the page lost.
 */
async function sent( page, action, press ) {
	const ours = ( request ) => request.url().includes( action );
	for ( let left = 2; ; left-- ) {
		const out = page.waitForRequest( ours ).catch( () => null );
		const answered = Promise.race( [ page.waitForResponse( ours, { timeout: 40000 } ),
			page.waitForEvent( 'requestfailed', { predicate: ( request ) => ours( request ) && /rewinding/.test( request.failure()?.errorText ), timeout: 40000 } ) ] );
		answered.catch( () => null );
		await press();
		assert.ok( await out, 'The press sent no ' + action );
		const answer = await answered;
		if ( answer.ok ) return answer;
		assert.ok( left, action + ' was dropped three times' );
		await page.waitForTimeout( 500 );
	}
}

async function fallbacks( browser ) {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	await context.route( site.outside, ( route ) => route.abort() );
	const page = await context.newPage();
	page.setDefaultTimeout( 15000 );
	try {
		await seed( context, plan.en );
		await page.goto( plan.en.cart );
		const press = async ( selector ) => Promise.all( [
			page.waitForEvent( 'load' ), page.locator( selector ).first().click(),
		] );
		await press( '[data-cart-rail="suggestions"] [name=add-to-cart]' );
		assert.equal( await page.locator( line ).count(), 3 );
		await press( '.mizzey-cart__more' );
		assert.equal( await page.locator( '.mizzey-cart__qty' ).first().textContent(), '2' );
		await press( 'a.mizzey-cart__link' );
		assert.equal( await page.locator( line ).count(), 2 );
		// SF8: WooCommerce's notice in the notice component, its Undo kept as the notice's action.
		assert.equal( await page.locator( '.mizzey-cart__notices .mizzey-notice--success .mizzey-notice__action' ).count(), 1 );
		await press( 'a.mizzey-cart__link' );
		assert.equal( await page.locator( line ).count(), 1 );
		await press( '.mizzey-cart__clear' );
		await press( '[name=mizzey_restore]' );
		assert.equal( await page.locator( line ).count(), 1 );
		await press( '.mizzey-cart__move' );
		assert.equal( await page.locator( line ).count(), 0 );
		console.log( 'No-script POST, remove link, clear, restore and move passed' );
	} finally {
		await finish( context );
	}
}

async function finish( context ) {
	for ( const cookie of await context.cookies() ) {
		if ( cookie.name.startsWith( 'wp_woocommerce_session_' ) ) console.log( 'session ' + decodeURIComponent( cookie.value ).split( '|' )[ 0 ] );
	}
	await context.close();
}

async function exercise( browser, lang, width ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone, reducedMotion: phone ? 'reduce' : 'no-preference' } );
	const page = await context.newPage();
	page.setDefaultTimeout( 12000 );
	const errors = [];
	await context.route( site.outside, ( route ) => route.abort() );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	const lines = page.locator( line );
	const first = lines.first();
	const until = ( selector ) => page.locator( selector ).first().waitFor();
	const count = ( n ) => page.waitForFunction( ( n ) => document.querySelectorAll( '.mizzey-cart__line' ).length === n, n );
	try {
		await seed( context, plan[ lang ] );
		await page.goto( plan[ lang ].cart );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		assert.equal( await page.locator( '#wc-cart-js, #wc-country-select-js, #wc-address-i18n-js, #selectWoo-js, #wc-password-strength-meter-js, #woocommerce-general-css' ).count(), 0 );
		assert.equal( await page.locator( 'html' ).getAttribute( 'dir' ) === 'rtl', lang === 'ar' );
		assert.equal( await lines.count(), 2, page.url() );
		assert.match( await first.innerText(), lang === 'ar' ? /نقل إلى المفضلة/ : /Move to wishlist/ );
		if ( browser.browserType().name() === 'chromium' ) {
			await accessibility( page );
			for ( const w of phone ? [ 360, 768, 390 ] : [ 1024, 1920, 1440 ] ) {
				await page.setViewportSize( { width: w, height: phone ? 844 : 900 } );
				const geometry = await first.evaluate( ( el ) => {
					const stepper = el.querySelector( '.mizzey-stepper' );
					return [ stepper.offsetWidth, stepper.offsetHeight, el.querySelector( '.mizzey-cart__tile' ).offsetWidth, document.documentElement.scrollWidth ];
				} );
				assert.deepEqual( geometry, [ 140, 52, w < 768 ? 72 : 96, w ], 'A9 at ' + w );
			}
		}
		const original = await lines.locator( '.mizzey-cart__name' ).allTextContents();
		assert.ok( await first.locator( '.mizzey-cart__less' ).isDisabled(), 'A9' );
		let loads = 0;
		page.on( 'request', ( request ) => { if ( request.isNavigationRequest() && request.frame() === page.mainFrame() ) loads++; } );
		const price = () => first.locator( '.mizzey-cart__price' ).textContent();
		const sum = () => page.locator( '.mizzey-cart__sum--subtotal dd' ).textContent();
		const old = [ await price(), await sum() ];
		let release;
		const hold = new Promise( ( done ) => { release = done; } );
		await page.route( '**/cart/update-item*', async ( route ) => { await hold; await route.continue(); }, { times: 1 } );
		const others = () => page.evaluate( () => [ ...document.querySelectorAll( '.mizzey-cart__line' ) ].slice( 1 ).map( ( el ) => el.outerHTML ).join( '' ) + document.querySelector( '.mizzey-cart__summary' ).innerText );
		const untouched = await others();
		await tap( first.locator( '.mizzey-cart__more' ) );
		assert.equal( loads, 0, 'Quantity requested a new document' );
		await until( '.mizzey-cart__stepper .mizzey-loader:visible' );
		// Past the old 300 ms skeleton delay: only the changed line waits (its loader), nothing turns into placeholders.
		await page.waitForTimeout( 700 );
		assert.equal( await page.locator( '.mizzey-cart__form .mizzey-skeleton, .mizzey-cart__summary .mizzey-skeleton' ).count(), 0, 'fix 2: no placeholders while one line changes' );
		assert.equal( await others(), untouched, 'fix 2: the other lines and the summary stay as they were while one line changes' );
		assert.deepEqual( [ await price(), await sum() ], old, 'A10 holds the amounts' );
		release();
		await until( '.mizzey-cart__price:has-text("600")' );
		assert.match( await sum(), /800/ );
		assert.match( await page.locator( '.mizzey-cart__sum--total dd' ).textContent(), /800/ );
		await until( '.mizzey-header__cart:visible .mizzey-count:has-text("3")' );
		assert.equal( await first.locator( '.mizzey-cart__qty' ).textContent(), '2' );
		assert.match( await page.locator( '[data-cart-status]' ).textContent(), /800/, 'The change and the new total are announced' );
		assert.equal( loads, 0 );
		// Fix 3: on the cart page the header's cart goes to the top of the cart in place, the count kept.
		await page.evaluate( () => scrollTo( 0, document.documentElement.scrollHeight ) );
		const badge = await page.locator( '.mizzey-header__cart:visible .mizzey-count' ).textContent();
		await tap( page.locator( '.mizzey-header__cart:visible' ) );
		await page.waitForFunction( () => scrollY < 2, null, { timeout: 3000 } ).catch( () => {} );
		assert.equal( loads, 0, 'fix 3: the header cart on the cart page loads nothing' );
		assert.ok( await page.evaluate( () => scrollY < 2 ), 'fix 3: the header cart scrolls to the top of the cart' );
		assert.equal( await page.locator( '.mizzey-header__cart:visible .mizzey-count' ).textContent(), badge, 'fix 3: the count stays' );
		const ring = async () => {
			const visible = await page.evaluate( () => Array.from( document.querySelectorAll( '.mizzey-cart :focus, .mizzey-cart-toasts :focus' ) ).map( ( el ) => {
				const css = getComputedStyle( el );
				// An engine without the property (WebKit on Windows) draws no tap highlight.
				const tap = css.getPropertyValue( '-webkit-tap-highlight-color' );
				return css.outlineStyle !== 'none' || ( tap && tap !== 'rgba(0, 0, 0, 0)' )
					? [ el.className, css.outlineStyle, tap, el.matches( ':focus-visible' ) ] : null;
			} ).filter( Boolean ) );
			if ( phone ) assert.deepEqual( visible, [], 'Touch left a ring' );
		};
		await ring();
		// On the cart page the header cart stays a plain link (the drawer would cover the cart); its count follows the
		// change in place: it equals the quantities on the page.
		const counts = await page.evaluate( () => {
			const badge = Array.from( document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ).find( ( b ) => ! b.hidden && b.offsetParent );
			const sum = Array.from( document.querySelectorAll( '.mizzey-cart .mizzey-cart__qty' ) ).reduce( ( n, q ) => n + ( parseInt( q.textContent.replace( /[^0-9]/g, '' ), 10 ) || 0 ), 0 );
			return [ badge ? parseInt( badge.textContent.replace( /[^0-9]/g, '' ), 10 ) : -1, sum ];
		} );
		assert.equal( counts[ 0 ], counts[ 1 ], 'The header count follows the cart in place' );
		assert.equal( await page.locator( '#mizzey-mini-cart' ).count(), 0, 'No mini cart drawer on the cart page' );
		const refuse = ( action ) => page.route( '**/cart/' + action + '*', ( route ) => route.fulfill( { status: 409, json: { message: 'Do not print 789 units' } } ), { times: 1 } );
		await refuse( 'update-item' );
		await tap( first.locator( '.mizzey-cart__more' ) );
		await until( line + ' .mizzey-cart__error' );
		assert.match( await first.innerText(), lang === 'ar' ? /حدث خطأ في سلتك/ : /Something went wrong with your cart/ );
		assert.equal( await first.locator( '.mizzey-cart__qty' ).textContent(), '2' );
		const remove = () => tap( first.locator( 'a.mizzey-cart__link' ) );
		await remove();
		await count( 1 );
		await until( actions );
		assert.ok( await first.locator( '.mizzey-cart__more' ).evaluate( ( button ) => document.activeElement === button ), 'E1 next control receives focus' );
		await ring();
		assert.ok( ( await page.locator( '.mizzey-cart-toasts' ).innerText() ).includes( original[ 0 ] ) );
		if ( phone ) {
			const gap = await page.evaluate( () => document.querySelector( '.mizzey-cart-bar' ).getBoundingClientRect().top - document.querySelector( '.mizzey-cart-toasts' ).getBoundingClientRect().bottom );
			assert.ok( Math.abs( gap - 12 ) <= 1, 'E1 gap ' + gap );
		}
		// B1: another page view between the removal and its Undo (WooCommerce forgets its own copy on that view).
		assert.ok( ( await context.request.get( plan[ lang ].product ) ).ok() );
		await tap( page.locator( actions ).first() );
		await count( 2 );
		assert.deepEqual( await lines.locator( '.mizzey-cart__name' ).allTextContents(), original, 'B1 Undo after a page view' );
		assert.equal( await first.locator( '.mizzey-cart__qty' ).textContent(), '2' );
		await ring();
		const card = page.locator( '.mizzey-cart [data-cart-rail="suggestions"] .mizzey-card' ).first();
		const plus = card.locator( '.mizzey-card__add' );
		await refuse( 'add-item' );
		await tap( plus );
		await until( '.mizzey-products__item .mizzey-cart__error' );
		assert.match( await card.locator( '..' ).innerText(), lang === 'ar' ? /تعذّرت الإضافة/ : /This could not be added/ );
		assert.ok( await card.locator( '.mizzey-card__plus' ).isVisible() );
		// textContent: WebKit gives an empty innerText for a rail card it has not painted.
		const extra = ( await card.locator( '.mizzey-card__name' ).textContent() ).trim();
		await tap( plus );
		await until( '.mizzey-card.is-added .mizzey-card__tick' );
		await count( 3 );
		assert.equal( ( await lines.last().locator( '.mizzey-cart__name' ).textContent() ).trim(), extra );
		assert.equal( await page.locator( 'dialog[open]' ).count(), 0 );
		await ring();
		assert.ok( ( await sent( page, 'from-cart', () => tap( lines.last().locator( '.mizzey-cart__move' ) ) ) ).ok(), 'The move is answered' );
		await count( 2 );
		await until( actions + '[href*="/wishlist/"]' );
		assert.doesNotMatch( await page.locator( actions ).last().getAttribute( 'href' ), /my-account/ );
		assert.ok( ( await context.cookies() ).some( ( cookie ) => cookie.name === 'mizzey_wishlist' ) );
		await ring();
		await tap( page.locator( '.mizzey-cart__clear' ) );
		await until( '.mizzey-cart--empty' );
		const tabbar = () => page.locator( '.mizzey-tabbar' ).isVisible();
		assert.ok( await page.locator( '[data-cart-rail="popular"]' ).isVisible(), 'SF1 the empty cart shows Popular now' );
		assert.ok( await page.locator( '[data-cart-rail="suggestions"]' ).isHidden(), 'SF1 no suggestions for an empty cart' );
		if ( phone ) assert.ok( await tabbar(), 'SF1 an empty cart has the tab bar, as a fresh load does' );
		assert.ok( ( await context.request.get( plan[ lang ].product ) ).ok() );
		await tap( page.locator( actions + '[href="#undo"]' ).last() );
		await count( 2 );
		assert.deepEqual( await lines.locator( '.mizzey-cart__name' ).allTextContents(), original, 'B1 Undo of Remove all after a page view' );
		if ( phone ) assert.ok( ! await tabbar(), 'SF1 a cart with lines has the compact header' );
		assert.ok( await page.locator( '[data-cart-rail="popular"]' ).isHidden() );
		assert.ok( await page.locator( '[data-cart-rail="suggestions"]' ).isHidden(), 'SF1 no stale suggestions after the cart was empty' );
		if ( ! phone ) {
			await first.locator( '.mizzey-cart__less' ).focus();
			await page.keyboard.press( 'Tab' );
			const keyboard = await page.evaluate( () => [ document.activeElement.className, document.activeElement.matches( ':focus-visible' ), getComputedStyle( document.activeElement ).outlineStyle ] );
			assert.ok( keyboard[ 1 ] && keyboard[ 2 ] !== 'none', 'Keyboard focus: ' + JSON.stringify( keyboard ) );
		}
		if ( lang === 'en' && phone ) {
			await remove();
			await tap( lines.last().locator( 'a.mizzey-cart__link' ) );
			const undos = page.locator( actions + '[href="#undo"]' );
			await undos.nth( 1 ).waitFor();
			await tap( undos.last() );
			await count( 1 );
			await tap( undos.first() );
			await count( 2 );
			assert.deepEqual( await lines.locator( '.mizzey-cart__name' ).allTextContents(), original );
		}
		await page.route( '**/cart/update-item*', ( route ) => route.fulfill( { status: 429, headers: { 'Retry-After': '30' },
			json: { code: 'mizzey_cart_limit', message: 'Wait 30 seconds 4u', data: { status: 429 } } } ), { times: 1 } );
		await tap( first.locator( '.mizzey-cart__more' ) );
		await until( line + ' .mizzey-cart__error:has-text("Wait 30 seconds 4u")' );
		assert.equal( await first.locator( '.mizzey-cart__qty' ).textContent(), '2', 'SF2 the limiter sentence is shown' );
		if ( ! phone ) {
			// SF4: a removal from the keyboard keeps its toast until it has had focus; the toast comes next after the lines.
			await page.mouse.move( 1, 1 );
			await first.locator( 'a.mizzey-cart__link' ).focus();
			await page.keyboard.press( 'Enter' );
			await count( 1 );
			const toast = page.locator( '.mizzey-cart-toasts .mizzey-notice' ).last();
			await toast.waitFor();
			assert.ok( await toast.evaluate( ( el ) => el.classList.contains( 'is-held' ) ), 'SF4 kept until seen' );
			await page.evaluate( () => {
				const all = document.querySelectorAll( '.mizzey-cart__form a[href], .mizzey-cart__form button:not([disabled])' );
				all[ all.length - 1 ].focus();
			} );
			await page.keyboard.press( 'Tab' );
			assert.ok( await page.evaluate( () => !! document.activeElement.closest( '.mizzey-cart-toasts' ) ), 'SF4 the toast is the next stop' );
			await page.keyboard.press( 'Escape' ).catch( () => {} );
		}
		// SF3: a line removed elsewhere (another tab): the failed change reads the cart and shows no error for it.
		const gone = await lines.last().getAttribute( 'data-key' ) || await lines.last().locator( 'xpath=ancestor::*[@data-key][1]' ).getAttribute( 'data-key' );
		const nonce = ( await context.request.get( plan[ lang ].rest ) ).headers().nonce;
		assert.ok( ( await context.request.post( plan[ lang ].rest + '/remove-item', { headers: { Nonce: nonce }, data: { key: gone } } ) ).ok() );
		const before = await lines.count();
		await tap( page.locator( '[data-key="' + gone + '"] .mizzey-cart__more' ) );
		await count( before - 1 );
		assert.equal( await page.locator( '.mizzey-cart__error' ).count(), 0, 'SF3 no error for a line that is gone' );
		if ( before > 1 ) {
			await tap( page.locator( '.mizzey-cart__clear' ) );
			await until( '.mizzey-cart--empty' );
		}
		// SF1: "+" on a Popular now card fills the cart in place; the rail stays and focus does not fall to the page.
		const rail = page.locator( '[data-cart-rail="popular"]' );
		// From the keyboard on a wide screen (a tap in WebKit never focuses a button, so there is no focus to keep).
		const add = rail.locator( '.mizzey-card__add' ).first();
		if ( phone ) {
			await tap( add );
		} else {
			await add.focus();
			await page.keyboard.press( 'Enter' );
		}
		await count( 1 );
		await until( '[data-cart-rail="popular"] .mizzey-card.is-added' );
		assert.ok( await rail.isVisible(), 'SF1 the rail in use stays' );
		assert.ok( await page.locator( '[data-cart-rail="suggestions"]' ).isHidden(), 'SF1 no stale suggestions when filled again' );
		if ( ! phone ) assert.ok( await page.evaluate( () => document.activeElement !== document.body ), 'SF1 focus stays' );
		if ( phone ) assert.ok( ! await page.locator( '.mizzey-tabbar' ).isVisible(), 'SF1 compact again' );
		assert.equal( loads, 0, 'SC-001' );
		assert.deepEqual( errors, [] );
		// SF2: a stale nonce or session reloads the page once, and never twice in a row.
		const stale = () => page.route( '**/cart/update-item*', ( route ) => route.fulfill( { status: 403, json: { code: 'woocommerce_rest_invalid_nonce', message: 'x' } } ), { times: 1 } );
		await stale();
		await Promise.all( [ page.waitForEvent( 'load' ), tap( first.locator( '.mizzey-cart__more' ) ) ] );
		assert.equal( loads, 1, 'SF2 one reload' );
		await count( 1 );
		await stale();
		await tap( first.locator( '.mizzey-cart__more' ) );
		await until( line + ' .mizzey-cart__error' );
		assert.equal( loads, 1, 'SF2 no second reload' );
	} catch ( error ) {
		console.log( errors, await page.locator( '.mizzey-cart-page' ).innerText( { timeout: 1000 } ).catch( () => page.url() ) );
		throw error;
	} finally {
		await finish( context );
	}
}

const refusals = {
	missing: [ /We could not find this code\. Check it and try again\. Your total has not changed\./, /لم نجد هذا الكود/ ],
	expired: [ /This code has expired\. Your total has not changed\./, /انتهت صلاحية هذا الكود/ ],
	items: [ /This code does not apply to the items in your cart\. Your total has not changed\./, /هذا الكود لا ينطبق على منتجات سلتك\./ ],
	used: [ /This code has been used the maximum number of times\. Your total has not changed\./, /تم استخدام هذا الكود لأقصى عدد من المرات\./ ],
	minimum: [ /Your order needs to reach/, /يجب أن يصل طلبك إلى/ ],
};

/** Slice 3 (C1 to C5): codes answer in place. Two refusals a combination keep the run under the failed-code limit. */
async function codes( browser, lang, width, n ) {
	const phone = width === 390;
	const context = await browser.newContext( { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone, reducedMotion: phone ? 'reduce' : 'no-preference' } );
	const page = await context.newPage();
	page.setDefaultTimeout( 12000 );
	const errors = [];
	await context.route( site.outside, ( route ) => route.abort() );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	const total = () => page.locator( '.mizzey-cart__summary .mizzey-cart__sum--total' ).first().innerText();
	const ring = () => page.evaluate( () => getComputedStyle( document.activeElement ).outlineStyle !== 'none' );
	const active = ( selector ) => page.evaluate( ( selector ) => document.activeElement.matches( selector ), selector );
	const field = page.locator( '#mizzey-cart-code-field' );
	const apply = page.locator( '.mizzey-cart__code-apply' );
	try {
		await seed( context, plan[ lang ] );
		await page.goto( plan[ lang ].cart );
		const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
		if ( await decline.isVisible() ) await tap( decline );
		let loads = 0;
		page.on( 'load', () => loads++ );
		const toggle = page.locator( '.mizzey-cart__code-toggle' );
		assert.equal( await toggle.getAttribute( 'aria-expanded' ), 'false', 'C1 closed' );
		assert.ok( await page.locator( '.mizzey-cart__code-form' ).isHidden(), 'C1 the form waits behind the toggle' );
		const before = await total();
		if ( phone ) {
			await tap( toggle );
		} else {
			await toggle.focus();
			await page.keyboard.press( 'Enter' );
		}
		assert.ok( await field.isVisible() && await active( '#mizzey-cart-code-field' ), 'C1 open, the field has the focus' );
		const names = Object.keys( refusals );
		for ( const name of [ names[ ( 2 * n ) % 5 ], names[ ( 2 * n + 1 ) % 5 ] ] ) {
			await field.fill( plan.codes[ name ] );
			await sent( page, 'apply-coupon', () => tap( apply ) );
			// The queue is done when Apply is back.
			await page.waitForFunction( () => ! document.querySelector( '.mizzey-cart__code-apply[aria-busy]' ) && document.querySelector( '.mizzey-cart__code-field.is-error' ) );
			const said = await page.locator( '.mizzey-cart__code-field .mizzey-field__message-text' ).innerText();
			assert.match( said, refusals[ name ][ lang === 'ar' ? 1 : 0 ], 'C3 ' + name );
			assert.equal( await field.inputValue(), plan.codes[ name ], 'C3 the typed code stays' );
			assert.ok( await active( '#mizzey-cart-code-field' ), 'C3 focus on the field' );
			assert.equal( await total(), before, 'C3 the total has not changed' );
		}
		await field.fill( plan.codes.ok );
		await sent( page, 'apply-coupon', async () => {
			if ( phone ) return tap( apply );
			await field.focus();
			await page.keyboard.press( 'Enter' );
		} );
		const chip = page.locator( '.mizzey-cart__code-chip' );
		await chip.waitFor();
		assert.notEqual( await total(), before, 'C2 the total changed' );
		assert.ok( await active( '.mizzey-cart__code-chip' ), 'C2 focus on the code row' );
		assert.equal( await ring(), ! phone, phone ? 'K-5 no ring after a tap' : 'K-5 keyboard focus is visible' );
		assert.equal( await chip.locator( 'bdi[dir="ltr"]' ).first().innerText(), plan.codes.ok, 'C2 the code stays left to right' );
		// The row opens from no height (sums(), saved-room.js) and WebKit reads no words in a box with none: once it stands.
		await page.waitForFunction( () => document.querySelector( '.mizzey-cart__sum--code' )?.getAnimations().length === 0 );
		assert.equal( await page.locator( '.mizzey-cart__sum--code bdi[dir="ltr"]' ).first().innerText(), plan.codes.ok, 'C2 the sum row names the code left to right' );
		if ( ! phone ) {
			// WebKit, as Safari, leaves links out of Tab by default; after keyboard input a moved focus still shows the ring there.
			if ( browser.browserType().name() === 'webkit' ) {
				await page.locator( '.mizzey-cart__code-remove' ).focus();
			} else {
				await page.keyboard.press( 'Tab' );
			}
			assert.ok( await active( '.mizzey-cart__code-remove' ) && await ring(), 'K-5 the remove control shows the keyboard ring' );
			await page.keyboard.press( 'Enter' );
		} else {
			await tap( chip.locator( '.mizzey-cart__code-remove' ) );
		}
		await toggle.waitFor();
		assert.equal( await total(), before, 'C2 removed, the total is back' );
		assert.equal( await page.locator( '.mizzey-cart__code-chip' ).count(), 0 );
		assert.equal( loads, 0, 'SC-001 codes answer in place' );
		// C5: the automatic offer has its own row and the code toggle stays.
		const read = await context.request.get( plan[ lang ].rest );
		const added = await context.request.post( plan[ lang ].rest + '/add-item', { headers: { Nonce: read.headers().nonce }, data: { id: plan[ lang ].gift, quantity: 1 } } );
		assert.ok( added.ok(), 'C5 gift ' + added.status() );
		await page.reload();
		assert.match( await page.locator( '.mizzey-cart__summary .mizzey-cart__sum--offer' ).innerText(), 'ar' === lang ? /عرض/ : /Offer/, 'C5 the offer row says "Offer" in the shopper\'s language' );
		assert.ok( await page.locator( '.mizzey-cart__code-toggle' ).isVisible(), 'C5 Have a code? stays' );
		assert.deepEqual( errors, [] );
	} catch ( error ) {
		console.log( lang, width, errors, await page.locator( '.mizzey-cart__summary' ).first().innerText( { timeout: 1000 } ).catch( () => page.url() ) );
		throw error;
	} finally {
		await finish( context );
	}
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			if ( engine === 'chromium' ) await fallbacks( browser );
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 390, 1440 ] ) {
					console.log( engine, lang, width );
					await exercise( browser, lang, width );
					await codes( browser, lang, width, passed );
					passed++;
				}
			}
		} finally {
			await browser.close();
		}
	}
	say( passed + ' combinations passed' );
} )().catch( fail );
