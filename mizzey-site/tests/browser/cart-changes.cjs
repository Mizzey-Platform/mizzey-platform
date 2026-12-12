/** Spec 072, driven by t160. Use actual Store API writes except the two refused responses and a delayed answer. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { pw, launch } = loadPlaywright();
const path = require( 'node:path' );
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

async function fallbacks( browser ) {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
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
	await context.route( /^https?:\/\/(?!mizzey\.local\/)/, ( route ) => route.abort() );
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
		await page.evaluate( () => {
			const observer = new MutationObserver( () => {
				if ( document.querySelector( '.mizzey-cart__bones' ) ) {
					window.delay = performance.now() - window.started;
					observer.disconnect();
				}
			} );
			const root = document.querySelector( '.mizzey-cart' );
			root.addEventListener( 'submit', () => { window.started = performance.now(); }, { once: true } );
			observer.observe( root, { childList: true, subtree: true } );
		} );
		await tap( first.locator( '.mizzey-cart__more' ) );
		assert.equal( loads, 0, 'Quantity requested a new document' );
		await until( '.mizzey-cart__stepper .mizzey-loader:visible' );
		await until( '.mizzey-cart__summary .mizzey-skeleton:visible' );
		const elapsed = await page.evaluate( () => window.delay );
		// WebKit rounds performance.now() in this context. Check the exact delay and the elapsed time separately.
		assert.equal( await page.evaluate( () => getComputedStyle( document.documentElement ).getPropertyValue( '--mizzey-motion-delay-cart' ).trim() ), '300ms' );
		assert.ok( elapsed >= 280 && elapsed < 800, 'E6 delay ' + elapsed );
		assert.equal( await page.locator( '.mizzey-cart__bones > .mizzey-skeleton' ).evaluate( ( el ) => el.offsetWidth ), phone ? 72 : 96 );
		assert.deepEqual( [ await price(), await sum() ], old, 'A10 holds the amounts' );
		release();
		await until( '.mizzey-cart__price:has-text("600")' );
		assert.match( await sum(), /800/ );
		assert.match( await page.locator( '.mizzey-cart__sum--total dd' ).textContent(), /800/ );
		await until( '.mizzey-header__cart:visible .mizzey-count:has-text("3")' );
		assert.equal( await first.locator( '.mizzey-cart__qty' ).textContent(), '2' );
		assert.match( await page.locator( '[data-cart-status]' ).textContent(), /800/, 'The change and the new total are announced' );
		assert.equal( loads, 0 );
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
		await tap( lines.last().locator( '.mizzey-cart__move' ) );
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
					passed++;
				}
			}
		} finally {
			await browser.close();
		}
	}
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
