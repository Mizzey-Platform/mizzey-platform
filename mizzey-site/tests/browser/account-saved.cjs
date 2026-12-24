/** Spec 076 slice 5, driven by t193: Saved for later inside My Account, opened and answered in place (FR-011 to FR-017). */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { localSite } = require( './_local.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const site = localSite( plan.languages.en.saved );
const { pw, launch } = loadPlaywright();

const card = '.mizzey-saved__row[data-saved]';
const lamp = card + ':not(.mizzey-saved__row--off):not(:has(.mizzey-saved__was)):not(.is-moved)';
const notice = '.mizzey-cart-toasts .mizzey-notice';

async function open( browser, who, options, url ) {
	const made = await browser.newContext( options );
	await made.route( site.outside, ( route ) => route.abort() );
	await made.addCookies( [ { name: who.name, value: who.value, domain: site.hostname, path: '/' } ] );
	const page = await made.newPage();
	page.setDefaultTimeout( 15000 );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.goto( url );
	const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
	if ( await decline.isVisible() ) await decline.click();
	return { made, page, errors };
}

/** One product in the cart, so the cart's number has something to grow from. */
async function seed( made, rest ) {
	const read = await made.request.get( rest );
	const answer = await made.request.post( rest + '/add-item', { headers: { Nonce: read.headers().nonce }, data: { id: plan.seed, quantity: 1 } } );
	assert.ok( answer.ok(), 'Seed cart ' + answer.status() );
}

/** The four numbers: the lid, the pill, the menu's line and the cart. */
const numbers = ( page ) => page.evaluate( () => [ '.mizzey-saved__count', '.mizzey-account-nav__links [data-saved-way] bdi', '#mizzey-header-account-menu [data-saved-way] bdi', '.mizzey-header__cart .mizzey-count' ]
	.map( ( one ) => ( document.querySelector( one )?.textContent || '' ).replace( /\D/g, '' ) ) );
const says = ( page, wanted ) => page.waitForFunction( ( wanted ) => JSON.stringify( [ '.mizzey-saved__count', '.mizzey-account-nav__links [data-saved-way] bdi', '#mizzey-header-account-menu [data-saved-way] bdi', '.mizzey-header__cart .mizzey-count' ]
	.map( ( one ) => ( document.querySelector( one )?.textContent || '' ).replace( /\D/g, '' ) ) ) === wanted, JSON.stringify( wanted ) )
	.catch( async () => assert.deepEqual( await numbers( page ), wanted, 'The four numbers' ) );
const box = ( page, one ) => page.locator( one ).first().evaluate( ( el ) => { const r = el.getBoundingClientRect(); return { x: r.x, y: r.y, w: r.width, h: r.height }; } );
const near = ( a, b, what, by = 1.5 ) => assert.ok( Math.abs( a - b ) <= by, `${ what }: ${ a }, wanted ${ b }` );
const ring = ( page ) => page.evaluate( () => {
	const el = document.activeElement;
	return el === document.body ? 'none' : getComputedStyle( el ).outlineStyle;
} );

async function exercise( browser, lang, width ) {
	const phone = width === 390;
	const still = lang === 'ar' && phone;
	const at = plan.languages[ lang ];
	const { made, page, errors } = await open( browser, plan.users[ `${ plan.engine }-${ lang }-${ width }` ],
		{ viewport: { width, height: 900 }, hasTouch: phone, isMobile: phone, reducedMotion: still ? 'reduce' : 'no-preference' }, at.account );
	const press = ( locator ) => phone ? locator.tap() : locator.click();
	const quiet = async ( what ) => phone && assert.equal( await ring( page ), 'none', 'No ring after a tap: ' + what );
	try {
		await seed( made, at.rest );
		await page.reload();
		// FR-015: the pill's address is never asked for before a press. FR-013: then it opens in place, its placeholder first.
		const asked = [];
		page.on( 'request', ( request ) => decodeURIComponent( request.url() ).startsWith( decodeURIComponent( at.saved ) ) && asked.push( request.url() ) );
		let loads = 0;
		page.on( 'load', () => loads++ );
		await page.waitForFunction( () => ! document.documentElement.dataset.navigationState || document.documentElement.dataset.navigationState === 'ready' );
		const pill = page.locator( '.mizzey-account-nav__links:visible [data-saved-way] a' ).first();
		await pill.scrollIntoViewIfNeeded();
		if ( ! phone ) await pill.hover();
		await page.waitForTimeout( 1200 );
		assert.deepEqual( asked, [], 'FR-015 no prefetch of the saved page' );
		await page.route( ( url ) => url.pathname === new URL( at.saved ).pathname, async ( route ) => {
			await new Promise( ( go ) => setTimeout( go, 1500 ) );
			await route.continue();
		} );
		await press( pill );
		await page.locator( '.mizzey-nav-skeleton[data-type="saved"]' ).waitFor();
		await page.locator( '[data-mizzey-saved-page] ' + card ).first().waitFor();
		await page.waitForFunction( () => ! document.querySelector( '.mizzey-nav-skeleton' ) );
		await page.waitForTimeout( 900 );
		assert.equal( loads, 0, 'FR-013 opened in place' );
		assert.equal( await page.locator( '.mizzey-account-nav__links [aria-current="page"]' ).first().getAttribute( 'href' ), at.saved, 'Its pill is current' );
		await quiet( 'the pill' );
		await says( page, [ '13', '13', '13', '1' ] );

		// C1-Account-Saved: the column, the cards in a row, no arrow and no fold of the box, folded at 12 with Show all.
		assert.equal( await page.locator( 'details.mizzey-saved, .mizzey-saved__chevron' ).count(), 0, 'The box does not fold' );
		near( ( await box( page, '.mizzey-saved' ) ).w, phone ? 358 : 1272, 'The box' );
		// WooCommerce's own rule for pictures on account pages must not draw the logo as wide as the box.
		const logo = page.locator( '.mizzey-saved__logo-image' );
		if ( await logo.count() ) near( ( await box( page, '.mizzey-saved__logo-image' ) ).h, phone ? 24 : 30, 'The logo inside the box' );
		const rows = await page.locator( card ).evaluateAll( ( all ) => all.filter( ( el ) => el.offsetParent ).map( ( el ) => Math.round( el.getBoundingClientRect().top ) ) );
		assert.equal( rows.length, 4, 'Folded: four cards' );
		assert.equal( new Set( rows ).size, phone ? 4 : 1, phone ? 'One in a row' : 'Four in a row' );
		assert.equal( await page.locator( card + ' .mizzey-saved__flag--dropped' ).count(), 1, 'The dropped price has its word' );
		assert.equal( await page.locator( card + '.mizzey-saved__row--off .mizzey-saved__cart' ).count(), 0, 'Not available now: no Move to cart' );
		assert.doesNotMatch( await page.locator( '.mizzey-saved' ).innerText(), /\d+\s*(left|in stock|متبق)/i, 'No stock figure' );
		const more = page.locator( '.mizzey-saved__more' );
		await press( more );
		assert.equal( await more.getAttribute( 'aria-expanded' ), 'true' );
		assert.equal( await page.locator( card ).evaluateAll( ( all ) => all.filter( ( el ) => el.offsetParent ).length ), 13, 'Show all' );
		await quiet( 'Show all' );

		// FR-012: Move to cart is the Wishlist's moment; the place says what moved, the list does not close up, no notice.
		await page.evaluate( () => {
			window.flew = false;
			new MutationObserver( () => { window.flew ||= !! document.querySelector( '.mizzey-wishlist__flight' ); } ).observe( document.documentElement, { childList: true, subtree: true } );
		} );
		const places = await page.locator( '.mizzey-saved__list > li' ).count();
		await press( page.locator( lamp + ' .mizzey-saved__cart' ).first() );
		await page.locator( '.is-moved .mizzey-wishlist__moved' ).waitFor();
		await says( page, [ '12', '12', '12', '2' ] );
		assert.equal( await page.evaluate( () => flew ), ! still, still ? 'Reduced motion: nothing travels' : 'The picture flies' );
		assert.equal( await page.locator( '.mizzey-saved__list > li' ).count(), places, 'The card keeps its place' );
		assert.equal( await page.locator( notice ).count(), 0, 'No notice' );
		assert.equal( await page.locator( '.is-moved a' ).getAttribute( 'href' ), at.cart, 'View cart' );
		await quiet( 'Move to cart' );

		// Remove with Undo, by pointer everywhere and by the keyboard on a desktop.
		for ( const keyboard of phone ? [ false ] : [ false, true ] ) {
			const gone = page.locator( lamp ).first();
			const id = await gone.getAttribute( 'data-saved' );
			const order = () => page.locator( card ).evaluateAll( ( all ) => all.map( ( el ) => el.dataset.saved ) );
			const was = await order();
			const remove = gone.locator( '.mizzey-saved__remove' );
			if ( keyboard ) await remove.press( 'Enter' );
			else await press( remove );
			await page.locator( `${ card }[data-saved="${ id }"]` ).waitFor( { state: 'detached' } );
			await says( page, [ '11', '11', '11', '2' ] );
			const undo = page.locator( notice ).last().locator( '.mizzey-notice__action' );
			await undo.waitFor();
			await quiet( 'Remove' );
			if ( keyboard ) {
				// Reached by its key: the focus is there, and it shows.
				await page.waitForFunction( () => document.activeElement?.matches( '.mizzey-cart-toasts .mizzey-notice__action' ) );
				assert.equal( await ring( page ), 'solid', 'The keyboard sees its ring' );
				await page.keyboard.press( 'Enter' );
			} else await press( undo );
			await page.locator( `${ card }[data-saved="${ id }"]` ).waitFor();
			await says( page, [ '12', '12', '12', '2' ] );
			assert.deepEqual( await order(), was, 'Back where it was' );
			await quiet( 'Undo' );
			await page.waitForTimeout( 500 );
		}

		// FR-008, FR-012: a refused move keeps the card with its sentence. The refusal is the server's own answer, held here.
		const refuse = ( url ) => /\/mizzey\/v1\/saved\/\d+\/cart/.test( decodeURIComponent( url.href ) );
		await page.route( refuse, ( route ) => route.fulfill( { status: 409, contentType: 'application/json', body: JSON.stringify( { code: 'full', message: 'Refused by the test', status: 409 } ) } ) );
		const held = page.locator( lamp ).first();
		const kept = await held.getAttribute( 'data-saved' );
		await press( held.locator( '.mizzey-saved__cart' ) );
		await page.locator( `${ card }[data-saved="${ kept }"] .mizzey-cart__error` ).waitFor();
		assert.deepEqual( await numbers( page ), [ '12', '12', '12', '2' ], 'A refusal changes no number' );
		await page.unroute( refuse );

		assert.equal( loads, 0, 'Not one page load' );

		// FR-016: the cart page keeps its own box, folding, and the menu's link now leads to the account's page.
		await page.goto( at.cart );
		assert.equal( await page.locator( 'details.mizzey-saved#saved .mizzey-saved__chevron' ).count(), 1, 'The cart page has its own box' );
		assert.equal( await page.locator( '.mizzey-saved--page' ).count(), 0 );
		assert.equal( await page.locator( '#mizzey-header-account-menu [data-saved-way] a' ).getAttribute( 'href' ), at.saved );
		assert.deepEqual( errors, [] );
	} catch ( error ) {
		console.log( page.url(), errors, await numbers( page ).catch( () => [] ) );
		throw error;
	} finally {
		await made.close();
	}
}

/** Nothing saved: one card across the column, the way in the pills without a number. */
async function empty( browser, lang, width ) {
	const at = plan.languages[ lang ];
	const { made, page, errors } = await open( browser, plan.bare, { viewport: { width, height: 900 } }, at.saved );
	try {
		const picture = await box( page, '.mizzey-account-saved__picture' );
		assert.deepEqual( [ picture.w, picture.h ], [ 96, 96 ] );
		near( ( await box( page, '.mizzey-account-saved .mizzey-wishlist__empty' ) ).w, width === 390 ? 358 : 1272, 'The card' );
		const way = page.locator( '.mizzey-account-nav__links:visible [data-saved-way]' ).first();
		assert.equal( await way.locator( 'bdi' ).textContent(), '' );
		assert.deepEqual( errors, [] );
	} finally {
		await made.close();
	}
}

/** FR-013: without script, the card's own forms come back to this page. */
async function plain( browser ) {
	const at = plan.languages.en;
	const { made, page } = await open( browser, plan.nojs, { viewport: { width: 1440, height: 900 }, javaScriptEnabled: false }, at.saved );
	try {
		for ( const [ button, left ] of [ [ '.mizzey-saved__cart', 1 ], [ '.mizzey-saved__remove', 0 ] ] ) {
			await Promise.all( [ page.waitForEvent( 'load' ), page.locator( button ).first().click() ] );
			assert.equal( new URL( page.url() ).pathname, new URL( at.saved ).pathname, 'Back on the account page' );
			assert.equal( await page.locator( card ).count(), left );
		}
		console.log( 'No-script move and remove passed' );
	} finally {
		await made.close();
	}
}

( async () => {
	const { engine } = plan;
	const own = process.env[ engine.toUpperCase() + '_PATH' ];
	const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ), ...( own && { executablePath: own } ) } );
	let passed = 0;
	try {
		if ( engine === 'chromium' ) await plain( browser );
		for ( const lang of [ 'en', 'ar' ] ) {
			for ( const width of [ 390, 1440 ] ) {
				console.log( lang, width );
				await empty( browser, lang, width );
				await exercise( browser, lang, width );
				passed++;
			}
		}
	} finally {
		await browser.close();
	}
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
