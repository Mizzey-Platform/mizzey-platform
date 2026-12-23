/** Spec 076 slice 2, driven by t187: the saved list on the cart page, its actions in place, and the mini cart link. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const { localSite } = require( './_local.cjs' );
const site = localSite( plan.en.cart );
const { pw, launch } = loadPlaywright();
const cache = path.join( require( 'node:os' ).homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
const axe = process.env.AXE_PATH || ( fs.existsSync( cache ) ? fs.readdirSync( cache ) : [] )
	.map( ( dir ) => path.join( cache, dir, 'node_modules', 'axe-core', 'axe.min.js' ) ).find( ( file ) => fs.existsSync( file ) );

const line = '.mizzey-cart__line:not(.mizzey-saved__row)';
const row = '.mizzey-saved__row';
const toast = '.mizzey-cart-toasts .mizzey-notice';
const oil = row + ':has(.mizzey-saved__was)';
const vase = row + '.mizzey-saved__row--off';
const lamp = row + ':not(.mizzey-saved__row--off):not(:has(.mizzey-saved__was))';

async function context( browser, who, options = {} ) {
	const made = await browser.newContext( options );
	await made.route( site.outside, ( route ) => route.abort() );
	const cookie = plan.users?.[ who ] || { name: 'mizzey_saved', value: plan.guests[ who ] };
	await made.addCookies( [ { ...cookie, domain: site.hostname, path: '/' } ] );
	return made;
}

async function seed( made, { rest, first, next } ) {
	const read = await made.request.get( rest );
	const headers = { Nonce: read.headers().nonce };
	for ( const id of [ first, next ] ) {
		const answer = await made.request.post( rest + '/add-item', { headers, data: { id, quantity: 1 } } );
		assert.ok( answer.ok(), 'Seed cart ' + answer.status() + ' ' + ( await answer.text() ).slice( 0, 160 ) );
		headers.Nonce = answer.headers().nonce || headers.Nonce;
	}
}

async function finish( made ) {
	for ( const cookie of await made.cookies() ) {
		if ( cookie.name.startsWith( 'wp_woocommerce_session_' ) ) console.log( 'session ' + decodeURIComponent( cookie.value ).split( '|' )[ 0 ] );
	}
	await made.close();
}

async function open( page, url, tap ) {
	await page.goto( url );
	const decline = page.locator( '.mizzey-consent [data-mizzey-consent="denied"]' );
	if ( await decline.isVisible() ) await tap( decline );
}

/**
 * AC-9: without scripts, Save for later and Move to cart post, redirect and land on the cart again.
 * AC-10: the same form posted with a bad nonce or from another site changes nothing, and a retried post adds nothing.
 */
async function fallbacks( browser ) {
	const made = await context( browser, 'nojs', { javaScriptEnabled: false } );
	const page = await made.newPage();
	page.setDefaultTimeout( 15000 );
	try {
		await seed( made, plan.en );
		await page.goto( plan.en.cart );
		const press = async ( selector ) => Promise.all( [ page.waitForEvent( 'load' ), page.locator( selector ).first().click() ] );
		assert.equal( await page.locator( row ).count(), 3, 'The list is open without scripts' );
		await press( line + ':nth-child(2) .mizzey-cart__save' );
		assert.equal( await page.locator( line ).count(), 1 );
		assert.equal( await page.locator( row ).count(), 4 );
		const form = {};
		for ( const field of await page.locator( lamp ).first().locator( 'form input[type="hidden"]' ).all() ) form[ await field.getAttribute( 'name' ) ] = await field.getAttribute( 'value' );
		form.mizzey_saved = 'cart';
		const state = async () => {
			await page.reload();
			return [ await page.locator( line ).count(), await page.locator( row ).count(), await page.locator( '.mizzey-cart__sum--total dd' ).textContent() ];
		};
		const post = ( data, headers = {} ) => made.request.post( plan.en.cart, { form: data, headers: { Origin: site.origin, ...headers }, maxRedirects: 0 } );
		const before = await state();
		await post( { ...form, 'woocommerce-cart-nonce': 'bad' } );
		assert.deepEqual( await state(), before, 'AC-10 a bad nonce changes nothing' );
		await post( form, { Origin: 'https://elsewhere.example', 'Sec-Fetch-Site': 'cross-site' } );
		assert.deepEqual( await state(), before, 'AC-10 a cross-site post changes nothing' );
		await press( lamp + ' .mizzey-saved__cart' );
		assert.equal( await page.locator( line ).count(), 2 );
		assert.equal( await page.locator( row ).count(), 3 );
		const moved = await state();
		await post( form );
		assert.deepEqual( await state(), moved, 'AC-10 the retried move adds nothing' );
		console.log( 'No-script save and move passed' );
	} finally {
		await finish( made );
	}
}

async function exercise( browser, engine, lang, width ) {
	const phone = width === 390;
	const who = `${ engine }-${ lang }-${ width }`;
	const made = await context( browser, who, { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone, reducedMotion: phone ? 'reduce' : 'no-preference' } );
	const page = await made.newPage();
	page.setDefaultTimeout( 12000 );
	const errors = [];
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	const tap = ( locator ) => phone ? locator.tap() : locator.click();
	const rows = ( n ) => page.waitForFunction( ( n ) => document.querySelectorAll( '.mizzey-saved__row' ).length === n, n );
	const lines = ( n ) => page.waitForFunction( ( n ) => document.querySelectorAll( '.mizzey-cart__line:not(.mizzey-saved__row)' ).length === n, n );
	try {
		await seed( made, plan[ lang ] );
		await open( page, plan[ lang ].cart, tap );
		let loads = 0;
		page.on( 'load', () => loads++ );
		const section = page.locator( '.mizzey-saved' );
		assert.equal( await page.locator( row ).count(), 3 );
		assert.match( await page.locator( '.mizzey-saved__title' ).textContent(), /\(3\)/ );
		// AC-1: folded at first on a phone and opened by a tap; open on a desktop.
		assert.equal( await section.evaluate( ( el ) => el.open ), ! phone, 'Folded on a phone, open on a desktop' );
		if ( phone ) {
			await tap( page.locator( '.mizzey-saved__summary' ) );
			assert.ok( await section.evaluate( ( el ) => el.open ), 'The phone list opens' );
			const motion = await page.locator( '.mizzey-saved__chevron' ).evaluate( ( el ) => getComputedStyle( el ).transitionDuration );
			assert.match( motion, /^0s/, 'Reduced motion: the chevron turns at once' );
		}
		// AC-5: the dropped price struck through with its word, the product not available now; no stock figure anywhere.
		assert.equal( await page.locator( oil + ' .mizzey-saved__flag--dropped' ).count(), 1, 'The dropped price has its word' );
		assert.equal( ( await page.locator( vase + ' .mizzey-saved__note' ).textContent() ).trim(), lang === 'ar' ? 'غير متوفر حاليًا' : 'Not available now', 'Not available now is noted' );
		assert.doesNotMatch( await page.locator( '.mizzey-cart-page' ).innerText(), /\d+\s*(left|in stock|متبق)/i, 'No stock figure' );
		await page.addScriptTag( { path: axe } );
		const issues = await page.evaluate( async () => ( await window.axe.run( '.mizzey-cart-page', { resultTypes: [ 'violations' ] } ) ).violations
			.filter( ( v ) => [ 'critical', 'serious' ].includes( v.impact ) ).map( ( v ) => [ v.id, v.nodes[ 0 ].target ] ) );
		assert.deepEqual( issues, [], 'K-5 ' + JSON.stringify( issues ) );

		// Owner review: the saved heading in the Order summary heading's type wherever that heading shows.
		const type = ( selector ) => page.locator( selector ).evaluate( ( el ) => {
			const css = getComputedStyle( el );
			return [ css.fontFamily, css.fontSize, css.fontWeight, css.lineHeight, css.letterSpacing ].join( '|' );
		} );
		// Where that heading is hidden (a phone), the board's body type in Black (C1-Save-For-Later at 390).
		if ( await page.locator( '.mizzey-cart__summary-title' ).isVisible() && lang === 'ar' ) {
			// The Arabic board draws the saved heading one step under the Order summary's 22/32: 21/30 Black.
			assert.match( await type( '.mizzey-saved__title' ), /\|21px\|900\|30(\.\d+)?px\|/, 'The Arabic saved heading as C1-Save-For-Later draws it' );
		} else if ( await page.locator( '.mizzey-cart__summary-title' ).isVisible() ) {
			assert.equal( await type( '.mizzey-saved__title' ), await type( '.mizzey-cart__summary-title' ), 'The saved heading in the Order summary type' );
		} else {
			const body = await page.locator( '.mizzey-saved__title' ).evaluate( ( el ) => {
				const probe = el.appendChild( document.createElement( 'span' ) );
				probe.style.cssText = 'font-size:var(--mizzey-type-body-font-size);line-height:var(--mizzey-type-body-line-height)';
				const css = getComputedStyle( probe );
				const out = [ css.fontSize, '900', css.lineHeight ].join( '|' );
				probe.remove();
				return out;
			} );
			assert.ok( ( await type( '.mizzey-saved__title' ) ).includes( '|' + body + '|' ), 'The phone saved heading in the body type, Black (16/24 in Latin) ' + body );
		}
		// Owner review: on a phone the lines, the order summary, then the saved list, in the reading order too; on a
		// desktop the list stays straight under the lines, in their column.
		const [ list, sums, kept ] = await page.evaluate( () => [ '.mizzey-cart__form .mizzey-cart__list', '.mizzey-cart__summary', '.mizzey-saved' ]
			.map( ( selector ) => document.querySelector( selector ).getBoundingClientRect().toJSON() ) );
		const after = await page.evaluate( () => !! ( document.querySelector( '.mizzey-cart__summary' ).compareDocumentPosition( document.querySelector( '.mizzey-saved' ) ) & Node.DOCUMENT_POSITION_FOLLOWING ) );
		assert.ok( after, 'The saved list follows the order summary in the reading order' );
		if ( phone ) {
			assert.ok( list.bottom <= sums.top + 1 && sums.bottom <= kept.top + 1, 'Phone order: lines, summary, saved ' + JSON.stringify( [ list, sums, kept ] ) );
		} else {
			assert.ok( Math.abs( kept.left - list.left ) < 1 && Math.abs( kept.right - list.right ) < 1, 'Desktop: the saved list in the lines column' );
			assert.ok( kept.top >= list.bottom && kept.top - list.bottom < 80, 'Desktop: the saved list straight under the lines ' + JSON.stringify( [ list, kept ] ) );
		}
		// Owner review: the Save for later Undo toasts live 5 seconds (board answer 14 Dec), the server's Undo too, as the cart's own Remove.
		const life = ( locator ) => locator.evaluate( ( el ) => getComputedStyle( el ).getPropertyValue( '--mizzey-motion-life-toast' ).trim() );
		assert.equal( await page.evaluate( () => document.getElementById( 'mizzey-cart-toast-removed' ).content.firstElementChild.style.getPropertyValue( '--mizzey-motion-life-toast' ) ), '', 'A cart line Remove keeps the toast life' );

		// AC-1: Save for later, in place: the line leaves, the list grows, the total follows; Undo brings it back.
		const total = await page.locator( '.mizzey-cart__sum--total dd' ).textContent();
		const keys = () => page.locator( line ).evaluateAll( ( all ) => all.map( ( el ) => el.dataset.key ) );
		// Fix round of 22 December: one row of links at every phone width, from the line's edge under the picture.
		for ( const narrow of phone ? [ 320, 360, 390 ] : [] ) {
			await page.setViewportSize( { width: narrow, height: 844 } );
			const tops = await page.locator( line ).first().locator( '.mizzey-cart__links button, .mizzey-cart__links a' ).evaluateAll( ( all ) => all.filter( ( el ) => el.offsetParent ).map( ( el ) => Math.round( el.getBoundingClientRect().top ) ) );
			assert.equal( new Set( tops ).size, 1, `The links on one row at ${ narrow }: ${ tops }` );
		}
		await tap( page.locator( line ).nth( 1 ).locator( '.mizzey-cart__save' ) );
		await lines( 1 );
		await rows( 4 );
		await page.locator( '.mizzey-saved__title:has-text("(4)")' ).waitFor();
		await page.waitForFunction( ( was ) => document.querySelector( '.mizzey-cart__sum--total dd' )?.textContent !== was, total );
		await page.locator( toast ).last().waitFor();
		assert.equal( await life( page.locator( toast ).last() ), '5000ms', 'The saved toast lives 5 seconds' );
		if ( engine === 'chromium' && ! phone && lang === 'en' ) {
			await page.mouse.move( 1, 1 );
			// The 10-second life of 13 December became 5 on 14 December (FR-006): still there and undoable after 3.5 seconds.
			await page.waitForTimeout( 3500 );
			assert.ok( await page.locator( toast ).last().isVisible(), 'The saved toast is still there after 3.5 seconds' );
		}
		await tap( page.locator( toast ).last().locator( '.mizzey-notice__action' ) );
		await lines( 2 );
		await rows( 3 );
		// Fix round of 22 December: Undo of a save returns the line to its old place, from the first line too.
		const order = await keys();
		await tap( page.locator( line ).first().locator( '.mizzey-cart__save' ) );
		await lines( 1 );
		await rows( 4 );
		const said = page.locator( toast ).last();
		await said.locator( '.mizzey-icon--bookmark' ).waitFor();
		await page.waitForTimeout( 500 );
		assert.ok( ( await said.boundingBox() ).height <= ( lang === 'ar' ? 68.5 : 64.5 ), 'The notice keeps two lines at most' );
		await tap( said.locator( '.mizzey-notice__action' ) );
		await lines( 2 );
		await rows( 3 );
		assert.deepEqual( await keys(), order, 'Back in its old place' );

		// AC-6: Move to cart in place.
		await tap( page.locator( lamp + ' .mizzey-saved__cart' ) );
		await lines( 3 );
		await rows( 2 );
		// Owner review: no Move to cart on a row not available now, as on one no longer sold; Remove stays.
		assert.equal( await page.locator( vase + ' .mizzey-saved__cart' ).count(), 0, 'No Move to cart when not available now' );
		assert.equal( await page.locator( vase + ' .mizzey-saved__remove' ).count(), 1, 'Remove stays' );

		// AC-7: Remove with an Undo toast.
		await tap( page.locator( oil + ' .mizzey-saved__remove' ) );
		await rows( 1 );
		const undo = page.locator( toast ).last().locator( '.mizzey-notice__action' );
		await undo.waitFor();
		assert.equal( await life( page.locator( toast ).last() ), '5000ms', 'The saved row removal toast lives 5 seconds (C1-Save-For-Later 6)' );
		assert.equal( await page.locator( toast ).last().locator( '.mizzey-icon--trash' ).count(), 1, 'Its own icon, the bin' );
		await tap( undo );
		await rows( 2 );

		// AC-8: Move to Wishlist only when signed in.
		assert.equal( await page.locator( '.mizzey-saved__wishlist' ).count() > 0, ! phone, 'Wishlist only when signed in' );
		if ( ! phone ) {
			await tap( page.locator( oil + ' .mizzey-saved__wishlist' ) );
			await rows( 1 );
			await page.locator( toast + ' a.mizzey-notice__action' ).last().waitFor();
		}

		// K-5: a tap leaves no ring; a key shows it.
		const ringed = await page.evaluate( () => Array.from( document.querySelectorAll( '.mizzey-cart :focus, .mizzey-cart-toasts :focus' ) ).filter( ( el ) => {
			const css = getComputedStyle( el );
			const tap = css.getPropertyValue( '-webkit-tap-highlight-color' );
			return css.outlineStyle !== 'none' || ( tap && tap !== 'rgba(0, 0, 0, 0)' );
		} ).map( ( el ) => el.className ) );
		if ( phone ) assert.deepEqual( ringed, [], 'Touch left a ring' );
		if ( ! phone && engine === 'chromium' ) {
			await page.locator( '.mizzey-saved__summary' ).focus();
			await page.keyboard.press( 'Tab' );
			const keyboard = await page.evaluate( () => [ document.activeElement.matches( ':focus-visible' ), getComputedStyle( document.activeElement ).outlineStyle ] );
			assert.deepEqual( keyboard, [ true, 'solid' ], 'Keyboard focus shows' );
		}
		assert.equal( loads, 0, 'No page load' );
		assert.deepEqual( errors, [] );

		// AC-1: the mini cart counts only the active lines and links to the saved list with its count.
		const saved = await page.locator( row ).count();
		await open( page, plan[ lang ].product, tap );
		await tap( page.locator( '.mizzey-header__cart:visible' ).first() );
		const link = page.locator( '.mizzey-minicart__saved' );
		await link.waitFor();
		assert.match( await link.textContent(), new RegExp( '\\(' + saved + '\\)' ) );
		assert.match( await link.getAttribute( 'href' ), /#saved$/ );
	} catch ( error ) {
		console.log( errors, await page.locator( '.mizzey-cart-page' ).innerText( { timeout: 1000 } ).catch( () => page.url() ) );
		throw error;
	} finally {
		await finish( made );
	}
}

/** The screenshots for the ruling: two lines and three saves, at 390 folded and open and at 1440, and the empty cart. */
async function shots( browser ) {
	for ( const lang of [ 'en', 'ar' ] ) {
		for ( const [ width, name ] of [ [ 390, 'phone' ], [ 1440, 'desktop' ] ] ) {
			const phone = width === 390;
			const made = await context( browser, 'shot-' + lang, { viewport: { width, height: phone ? 844 : 900 }, hasTouch: phone, isMobile: phone, reducedMotion: 'reduce' } );
			const page = await made.newPage();
			const tap = ( locator ) => phone ? locator.tap() : locator.click();
			try {
				await open( page, plan[ lang ].cart, tap );
				await page.waitForTimeout( 400 );
				await page.screenshot( { path: plan.shots + `sfl-empty-${ name }-${ lang }.png`, fullPage: true } );
				await seed( made, plan[ lang ] );
				await open( page, plan[ lang ].cart, tap );
				await page.waitForTimeout( 400 );
				if ( phone ) {
					await page.screenshot( { path: plan.shots + `sfl-phone-folded-${ lang }.png`, fullPage: true } );
					await tap( page.locator( '.mizzey-saved__summary' ) );
					await page.evaluate( () => window.scrollTo( 0, 0 ) );
					await page.waitForTimeout( 300 );
				}
				await page.screenshot( { path: plan.shots + `sfl-${ phone ? 'phone-open' : 'desktop' }-${ lang }.png`, fullPage: true } );
			} finally {
				await finish( made );
			}
		}
	}
	console.log( 'Screenshots written' );
}

( async () => {
	let passed = 0;
	for ( const engine of [ 'chromium', 'webkit' ] ) {
		const browser = await pw[ engine ].launch( { ...( engine === 'chromium' ? launch : { headless: true } ),
			...( process.env[ engine.toUpperCase() + '_PATH' ] && { executablePath: process.env[ engine.toUpperCase() + '_PATH' ] } ) } );
		try {
			if ( engine === 'chromium' ) {
				await fallbacks( browser );
				await shots( browser );
			}
			for ( const lang of [ 'en', 'ar' ] ) {
				for ( const width of [ 390, 1440 ] ) {
					console.log( engine, lang, width );
					await exercise( browser, engine, lang, width );
					passed++;
				}
			}
		} finally {
			await browser.close();
		}
	}
	console.log( passed + ' combinations passed' );
} )().catch( ( e ) => { console.error( e ); process.exitCode = 1; } );
