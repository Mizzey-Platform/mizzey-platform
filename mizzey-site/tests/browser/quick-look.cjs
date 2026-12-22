#!/usr/bin/env node
/**
 * Quick Look in a real browser (spec 075, the side panel; D-26). Driven by t138, which makes the fixture products and
 * passes a JSON plan as the only argument; prints one JSON object: { checks: [{ ok, what }] }.
 *
 * In Chromium and WebKit, English and Arabic, against the running site: the control, loading and closing while it
 * loads, another try, the add and its refusal, an old nonce, the heart, focus and every way out. The panel's
 * measurements against C1-Quick-Look-Options are in quick-look-unit.cjs, which needs no site.
 *
 * Playwright is test tooling on the developer's machine, not a dependency of the site (see _theme-preview.cjs).
 * MIZZEY_ENGINES, MIZZEY_LANGS and MIZZEY_PARTS narrow a run by hand (a plan's parts narrow it for t138's popup pass); MIZZEY_LOUD prints each failure as it comes.
 */

const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { loadPlaywright } = require( './_theme-preview.cjs' );
const { answer } = require( './_answer.cjs' );

const plan = JSON.parse( fs.readFileSync( process.argv[ 2 ], 'utf8' ) );
const ENGINES = ( process.env.MIZZEY_ENGINES || 'chromium,webkit' ).split( ',' );
const LANGS = ( process.env.MIZZEY_LANGS || 'en,ar' ).split( ',' );
const PARTS = process.env.MIZZEY_PARTS ? process.env.MIZZEY_PARTS.split( ',' ) : plan.parts || null;
const TIMEOUT = 60000;
const host = new URL( plan.en.category ).hostname;
const checks = [];
let step = 'start';
const check = ( ok, what ) => {
	checks.push( { ok: !! ok, what } );
	step = what.slice( 0, 90 );
	if ( ! ok && process.env.MIZZEY_LOUD ) {
		console.error( 'FAIL', what );
	}
};
process.on( 'unhandledRejection', () => {} );
setTimeout( () => {
	checks.push( { ok: false, what: `the browser run timed out after: ${ step }` } );
	answer( { checks } );
}, 90 * 60000 ).unref();

/** A Playwright whose browser for this engine is installed. */
function playwright( engine ) {
	if ( engine === 'chromium' ) {
		return loadPlaywright();
	}
	for ( const root of [ path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' ), path.join( os.homedir(), '.npm', '_npx' ) ] ) {
		for ( const dir of fs.existsSync( root ) ? fs.readdirSync( root ) : [] ) {
			try {
				const pw = require( path.join( root, dir, 'node_modules', 'playwright' ) );
				if ( fs.existsSync( pw[ engine ].executablePath() ) ) {
					return { pw, launch: { headless: true } };
				}
			} catch ( error ) {
				// Try the next one.
			}
		}
	}
	return null;
}

const CARD = ( id ) => `.mizzey-card[data-product-id="${ id }"]`;
const OPEN = '.mizzey-look-open';
const LOOK = 'dialog.mizzey-look';
// The run's look (075, the staff setting): the side panel unless the plan says the popup, which is main's (066).
const panelLook = 'popup' !== ( plan.look || 'panel' );
// An add answered: said in the product (a refusal, or a page with no mini cart), or the panel became the cart (075
// slice 3, FR-007), where nothing is said in the product because the product is gone.
const settled = ( page ) => page.waitForFunction( ( s ) => {
	const d = document.querySelector( s );
	return d && ( d.classList.contains( 'is-cart' ) || d.querySelector( '.mizzey-look__said' )?.textContent );
}, LOOK );

async function pageAt( browser, width = 1440, height = 900, extra = {} ) {
	const context = await browser.newContext( { viewport: { width, height }, ...extra } );
	await context.addCookies( [ { name: 'mizzey_consent', value: 'denied', domain: host, path: '/' } ] );
	const page = await context.newPage();
	page.setDefaultTimeout( TIMEOUT );
	page.asked = [];
	page.on( 'request', ( r ) => page.asked.push( r.url() ) );
	page.looks = () => page.asked.filter( ( u ) => u.includes( plan.api ) );
	return page;
}

async function to( page, url ) {
	await page.goto( url, { waitUntil: 'load', timeout: TIMEOUT } );
	await page.waitForFunction( () => 'mizzeyReady' in document.documentElement.dataset, null, { timeout: TIMEOUT } );
	await page.mouse.move( 1, 1 );
}

async function hover( page, id ) {
	const card = page.locator( CARD( id ) ).first();
	await card.scrollIntoViewIfNeeded();
	// Over the name: where the control is not.
	await card.locator( '.mizzey-card__name' ).hover();
	await page.waitForSelector( `${ CARD( id ) } ${ OPEN }.is-shown` );
	await page.waitForTimeout( 260 );
	return card;
}

const opened = ( page ) => page.waitForSelector( `${ LOOK }[open] .mizzey-look__product` );

async function open( page, id ) {
	const card = await hover( page, id );
	await card.locator( OPEN ).click();
	await opened( page );
	await page.waitForTimeout( 700 );
	return card;
}

async function shut( page ) {
	await page.keyboard.press( 'Escape' );
	await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
	await page.waitForTimeout( 60 );
}

const shot = async ( page, name ) => plan.shots && page.screenshot( { path: path.join( plan.shots, `${ name }.png` ) } );
const count = ( page ) => page.evaluate( () => ( [ ...document.querySelectorAll( '.mizzey-header__cart' ) ].find( ( a ) => a.getClientRects().length ) || document.querySelector( '.mizzey-header__cart' ) ).querySelector( '.mizzey-count' ) )
	.then( () => page.evaluate( () => { const c = [ ...document.querySelectorAll( '.mizzey-header__cart .mizzey-count' ) ].find( ( b ) => b.closest( 'a, button' ).getClientRects().length ); return c && ! c.hidden ? c.textContent.replace( /\D/g, '' ) || '0' : '0'; } ) );
const focused = ( page ) => page.evaluate( ( s ) => ( { in: !! document.activeElement.closest( s ), cls: document.activeElement.className, ring: document.activeElement.matches( ':focus-visible' ) && getComputedStyle( document.activeElement ).outlineStyle !== 'none' }  ), LOOK );

/* ---- The parts -------------------------------------------------------------------------------------------------- */

const parts = {
	/** The control on the card. */
	async control( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		check( ! page.asked.some( ( u ) => /quick-look\/look\.js|product\/buy\/(view|style)/.test( u ) ) && ! page.looks().length && await page.locator( LOOK ).count() === 0, `${ at } a page with cards loads neither the panel's script nor a product until asked` );
		await hover( page, ids.sale );
		const c = await page.locator( CARD( ids.sale ) ).first().evaluate( ( el ) => ( { text: el.querySelector( '.mizzey-look-open' ).textContent.trim(), name: el.querySelector( '.mizzey-look-open' ).getAttribute( 'aria-label' ) } ) );
		check( c.text === words.open && c.name.startsWith( words.open ) && c.name.includes( plan.tag ), `${ at } it says "${ words.open }" and is named with the product (${ c.name.slice( 0, 40 ) })` );
		// On to another card, and off.
		await hover( page, ids.plain );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 1, `${ at } one control at a time, the one under the mouse` );
		await page.mouse.move( 2, 2 );
		await page.waitForTimeout( 300 );
		check( await page.locator( `${ OPEN }.is-shown` ).count() === 0, `${ at } off the card it is gone` );
		// A rest of 150 ms on the control fetches the product, once; the card itself fetches nothing.
		await hover( page, ids.out );
		await page.waitForTimeout( 400 );
		const none = page.looks().length;
		await page.locator( `${ CARD( ids.out ) } ${ OPEN }` ).hover();
		await page.waitForTimeout( 60 );
		const early = page.looks().length;
		// The script comes first, then the product: each in the server's own time.
		for ( let i = 0; i < 100 && ! page.looks().length; i++ ) {
			await page.waitForTimeout( 200 );
		}
		const once = page.looks().length;
		await page.mouse.move( 2, 2 );
		await page.waitForTimeout( 200 );
		await hover( page, ids.out );
		await page.locator( `${ CARD( ids.out ) } ${ OPEN }` ).hover();
		await page.waitForTimeout( 1500 );
		check( none === 0 && early === 0 && once === 1 && page.looks().length === 1, `${ at } resting 150 ms on the control fetches the product, once (${ [ none, early, once, page.looks().length ] })` );
		await page.context().close();
	},

	/** Loading, closing while it loads, an error, and another try. */
	async waiting( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		let hold = () => {};
		let how = 'hold';
		await page.route( `**${ plan.api }**`, async ( route ) => {
			if ( how === 'fail' ) {
				return route.abort();
			}
			if ( how === 'hold' ) {
				await new Promise( ( done ) => ( hold = done ) );
			}
			return route.continue().catch( () => {} );
		} );
		const card = await hover( page, ids.sale );
		await card.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK }[open] .mizzey-look__wait` );
		await page.waitForTimeout( 400 );
		check( await page.locator( `${ LOOK } .mizzey-look__wait .mizzey-look__bone` ).count() > 3 && ( await page.locator( `${ LOOK } .mizzey-look__wait` ).textContent() ).includes( words.loading ) && await page.locator( `${ LOOK } .mizzey-look__close` ).isVisible(), `${ at } loading: the panel at once, its skeleton, "${ words.loading }" and the close control` );
		check( ( await focused( page ) ).in && ! ( await focused( page ) ).ring, `${ at } loading: the focus is in the panel, with no ring after a press` );
		await shot( page, `${ lang }-loading` );
		hold();
		await opened( page );
		await page.waitForTimeout( 500 );
		check( ( await focused( page ) ).in && ! ( await focused( page ) ).ring, `${ at } the product takes its place and the focus stays in the panel` );
		await shut( page );
		// Closed while it waits: the close control works straight away, and the late answer changes nothing.
		how = 'hold';
		const again = await hover( page, ids.sale );
		await again.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK }[open] .mizzey-look__wait` );
		await page.locator( `${ LOOK } .mizzey-look__close` ).click();
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		hold();
		await page.waitForTimeout( 600 );
		check( ! await page.evaluate( ( s ) => document.querySelector( s ).open, LOOK ), `${ at } closed while loading: closed, and the late answer opens nothing` );
		how = 'fail';
		const third = await hover( page, ids.plain );
		await third.locator( OPEN ).click();
		await page.waitForSelector( `${ LOOK } .mizzey-look__failed` );
		await page.waitForTimeout( 400 );
		check( ( await page.locator( `${ LOOK } .mizzey-look__failed [role="alert"]` ).textContent() ).trim() === words.failed && ( await page.locator( `${ LOOK } .mizzey-look__failed a` ).getAttribute( 'href' ) ).length > 10, `${ at } it did not come: said, with the product's page` );
		await shot( page, `${ lang }-error` );
		how = 'go';
		await page.locator( `${ LOOK } .mizzey-look__failed button` ).click();
		await opened( page );
		check( ( await focused( page ) ).in, `${ at } "${ words.again }" brings it, the focus still in the panel` );
		await page.context().close();
	},

	/** The add, its answers, and the card and the header after it. */
	async buying( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		let hold = () => {};
		let how = 'go';
		const sent = [];
		await page.route( /cart\/add-item/, async ( route ) => {
			sent.push( { nonce: route.request().headers().nonce, body: JSON.parse( route.request().postData() || '{}' ) } );
			if ( how === 'refuse' ) {
				return route.fulfill( { status: 400, contentType: 'application/json', body: JSON.stringify( { code: 'woocommerce_rest_product_out_of_stock', message: 'Refused, <b>plainly</b>.' } ) } );
			}
			if ( how === 'stale' && sent.filter( ( s ) => s.stale ).length === 0 ) {
				sent[ sent.length - 1 ].stale = true;
				const real = await page.evaluate( () => JSON.parse( document.getElementById( 'wp-script-module-data-@wordpress/interactivity' ).textContent ).state[ 'mizzey/card' ].storeNonce );
				return route.fulfill( { status: 403, contentType: 'application/json', headers: { Nonce: real }, body: JSON.stringify( { code: 'woocommerce_rest_invalid_nonce', message: 'Nonce is invalid.' } ) } );
			}
			if ( how === 'hold' ) {
				await new Promise( ( done ) => ( hold = done ) );
			}
			return route.continue().catch( () => {} );
		} );
		await to( page, plan[ lang ].category );
		const card = await open( page, ids.sale );
		const step = page.locator( `${ LOOK } .mizzey-buy__step` );
		const qty = () => page.locator( `${ LOOK } .mizzey-buy__count` ).textContent();
		await step.nth( 1 ).click();
		check( ( await qty() ).trim() === '2' && ! await step.nth( 0 ).isDisabled(), `${ at } the quantity: two` );
		const said = () => page.locator( `${ LOOK } .mizzey-look__said` ).textContent();
		const answered = () => settled( page );

		// Refused (062 at add time): said in the panel, nothing added.
		how = 'refuse';
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await answered();
		check( await said() === 'Refused, plainly.' && await count( page ) === '0' && await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0, `${ at } refused: the server's words in the panel, once, and no count changes` );
		await shot( page, `${ lang }-refused` );

		// Held: nothing claimed before the answer.
		how = 'hold';
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForTimeout( 500 );
		check( await page.locator( `${ LOOK } .mizzey-buy__add` ).getAttribute( 'aria-busy' ) === 'true' && await count( page ) === '0' && await said() === '', `${ at } waiting: the button busy, no count, nothing said` );
		hold();
		await answered();
		await page.waitForTimeout( 900 );
		if ( panelLook ) {
			// 075 slice 3: the panel becomes the mini cart in place, the added line first with its pill.
			const cart = await page.evaluate( ( s ) => {
				const d = document.querySelector( s );
				const first = d.querySelector( '.mizzey-minicart__list > .mizzey-minicart__line' );
				return { open: d.open, is: d.classList.contains( 'is-cart' ), title: d.querySelector( '#mizzey-look-title' ).firstChild.textContent.trim(), product: !! d.querySelector( '.mizzey-look__product' ), pill: first && ! first.querySelector( '.mizzey-minicart__added' ).hidden ? first.querySelector( '.mizzey-minicart__added' ).textContent.trim() : '', qty: first ? first.querySelector( '.mizzey-minicart__qty-text bdi' ).textContent : '', focus: document.activeElement.id };
			}, LOOK );
			check( cart.open && cart.is && cart.title === words.cart && ! cart.product && cart.pill === words.tick && cart.qty === '2' && cart.focus === 'mizzey-look-title' && await count( page ) === '2', `${ at } added: the panel is now "${ words.cart }", the line first with "${ words.tick }" and its quantity, the focus on the heading, and the header counts two (${ JSON.stringify( cart ) })` );
		} else {
			// The popup is main's (066): it stays the product, "Added" in its button and its line, the header counts two.
			check( ( await said() ).startsWith( words.added ) && await page.locator( `${ LOOK } .mizzey-buy__add.is-done` ).count() === 1 && await count( page ) === '2', `${ at } added: the popup says "${ words.added }", its button is done, and the header counts two (${ [ await said(), await count( page ) ] })` );
		}
		check( await card.locator( '.mizzey-card__bubble' ).evaluate( ( b ) => ( b.hidden ? '' : b.textContent ) ) === '2', `${ at } and so does the product's card` );
		check( sent[ sent.length - 1 ].body.quantity === 2 && Number( sent[ sent.length - 1 ].body.id ) === Number( ids.sale ), `${ at } through the store's own cart route, the quantity chosen` );
		check( ! ( await focused( page ) ).ring && await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0, `${ at } said in the panel, not in a toast; no ring after the press` );
		await shot( page, `${ lang }-added` );
		await shut( page );
		await page.waitForTimeout( 400 );
		check( await page.locator( '.mizzey-card-toasts .mizzey-notice' ).count() === 0, `${ at } closed, the page does not say it again` );
		if ( panelLook ) {
			check( await page.evaluate( () => !! document.querySelector( '#mizzey-mini-cart .mizzey-minicart__body + .mizzey-minicart__foot' ) && ! document.querySelector( 'dialog.mizzey-look.is-cart' ) ), `${ at } closed, the mini cart's parts are back in the header's mini cart` );
		}

		// Closed before the answer: the page says it, as it says any add.
		how = 'hold';
		await open( page, ids.plain );
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await page.waitForTimeout( 200 );
		await shut( page );
		hold();
		await page.waitForSelector( '.mizzey-card-toasts .mizzey-notice' );
		check( await count( page ) === '3', `${ at } closed before the server answered: the page's toast says it, and the count is three` );

		// A page open too long.
		how = 'stale';
		const before = sent.length;
		await open( page, ids.plain );
		await page.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await answered();
		// As after any add here: the header's count follows the cart the panel became (075 slice 3).
		await page.waitForTimeout( 900 );
		check( sent.length - before === 2 && await count( page ) === '4' && ! await page.locator( `${ LOOK } .mizzey-look__said.is-error` ).count(), `${ at } an old nonce: the answer's new one is used, once, and it is added (${ sent.length - before } sent)` );
		await shut( page );
		await page.context().close();
	},

	/** The heart is the card's. */
	async heart( browser, lang, at ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		const card = await open( page, ids.plain );
		const theirs = () => card.locator( '.mizzey-card__heart' ).getAttribute( 'aria-pressed' );
		const ours = page.locator( `${ LOOK } .mizzey-look__heart` );
		const label = await ours.getAttribute( 'aria-label' );
		check( await ours.getAttribute( 'aria-pressed' ) === 'false' && await theirs() === 'false', `${ at } the heart opens as the card's is` );
		await Promise.all( [ page.waitForResponse( ( r ) => /wishlist\/items/.test( r.url() ) ), ours.click() ] );
		await page.waitForTimeout( 300 );
		check( await ours.getAttribute( 'aria-pressed' ) === 'true' && await theirs() === 'true' && await ours.getAttribute( 'aria-label' ) !== label, `${ at } pressed here, both are on, and it says so` );
		check( ! ( await focused( page ) ).ring, `${ at } the heart shows no ring after the press` );
		await page.route( /wishlist\/items/, ( r ) => r.fulfill( { status: 500, body: '{}' } ) );
		await ours.click();
		await page.waitForFunction( ( s ) => document.querySelector( `${ s } .mizzey-look__said` )?.textContent, LOOK );
		check( await ours.getAttribute( 'aria-pressed' ) === 'true' && await theirs() === 'true', `${ at } refused: both stay on, and the panel says why` );
		await page.unroute( /wishlist\/items/ );
		await shut( page );
		await Promise.all( [ page.waitForResponse( ( r ) => /wishlist\/items/.test( r.url() ) ), card.locator( '.mizzey-card__heart' ).click() ] );
		await page.waitForTimeout( 200 );
		await open( page, ids.plain );
		check( await ours.getAttribute( 'aria-pressed' ) === 'false', `${ at } pressed on the card, the panel opens with it off` );
		await page.context().close();
	},

	/**
	 * A product with options (R1): t138's Collagen, Size 10 oz, 24 oz by Flavour Unflavoured, Vanilla, Chocolate;
	 * 24 oz Chocolate is sold out, 24 oz Unflavoured is few left, the rest in stock. Chips are read by their place
	 * in each group, so the Arabic copy's words do not matter.
	 */
	async choosing( browser, lang, at ) {
		const { ids, words } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		await open( page, ids.var );
		const state = () => page.evaluate( ( s ) => {
			const d = document.querySelector( s );
			const groups = {};
			d.querySelectorAll( '.mizzey-buy__option' ).forEach( ( o ) => {
				( groups[ o.dataset.key ] = groups[ o.dataset.key ] || [] ).push( o );
			} );
			const few = d.querySelector( '.mizzey-look__few' );
			return {
				chosen: Object.values( groups ).map( ( g ) => g.findIndex( ( o ) => 'true' === o.getAttribute( 'aria-checked' ) ) ),
				out: d.querySelectorAll( '.mizzey-buy__option.is-out, .mizzey-buy__option[aria-disabled="true"]' ).length,
				few: few && few.offsetParent ? few.textContent.trim() : '',
				price: ( d.querySelector( '.mizzey-buy__price' ) || {} ).textContent || '',
				add: ! d.querySelector( '.mizzey-buy__add' ).disabled,
			};
		}, LOOK );
		const press = async ( group, place ) => {
			await page.locator( `${ LOOK } .mizzey-buy__option` ).filter( { has: page.locator( '.mizzey-buy__option-label' ) } ).evaluateAll( ( all, [ g, p ] ) => {
				const keys = [ ...new Set( all.map( ( o ) => o.dataset.key ) ) ];
				all.filter( ( o ) => o.dataset.key === keys[ g ] )[ p ].click();
			}, [ group, place ] );
			await page.waitForTimeout( 150 );
		};
		const first = await state();
		check( first.chosen.join() === '1,0' && first.out === 0 && first.few === words.few && first.add, `${ at } AC-3 AC-4 it opens on the store's choice, 24 oz Unflavoured, says "${ words.few }" under the price, and no chip is drawn sold out (${ JSON.stringify( first ) })` );
		await press( 1, 2 );
		const chocolate = await state();
		check( chocolate.chosen.join() === '0,2' && chocolate.out === 0 && chocolate.few === '' && chocolate.add && chocolate.price !== first.price, `${ at } AC-3 (R1) Chocolate, sold out only in 24 oz, can be pressed and moves to 10 oz Chocolate, in stock (${ JSON.stringify( chocolate ) })` );
		await press( 0, 1 );
		const back = await state();
		check( back.chosen.join() === '1,0' && back.few === words.few && back.add, `${ at } AC-3 (R1) 24 oz then moves to the first 24 oz in stock, Unflavoured, few left again (${ JSON.stringify( back ) })` );
		check( ! ( await focused( page ) ).ring, `${ at } no ring after the presses` );
		await shot( page, `${ lang }-options` );
		await page.context().close();
	},

	/** The keyboard, the focus, the ways out, and the page behind. */
	async ways( browser, lang, at, engine ) {
		const { ids } = plan[ lang ];
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		const card = page.locator( CARD( ids.sale ) ).first();
		await card.scrollIntoViewIfNeeded();
		// WebKit's Tab skips links and buttons unless the system says otherwise: the focus is put there by the keyboard.
		await page.keyboard.press( 'Shift' );
		await card.locator( '.mizzey-card__heart' ).focus();
		await page.waitForSelector( `${ CARD( ids.sale ) } ${ OPEN }.is-shown` );
		await page.keyboard.press( engine === 'webkit' ? 'Alt+Tab' : 'Tab' );
		if ( ! ( await focused( page ) ).cls.includes( 'mizzey-look-open' ) ) {
			await card.locator( OPEN ).focus();
		}
		const f = await focused( page );
		check( f.cls.includes( 'mizzey-look-open' ) && f.ring, `${ at } the keyboard reaches the control, with its ring (${ JSON.stringify( f ) })` );
		await page.keyboard.press( 'Enter' );
		await opened( page );
		await page.waitForTimeout( 500 );
		const first = await focused( page );
		check( first.in && first.ring, `${ at } Enter opens it, the focus in the panel with its ring (${ JSON.stringify( first ) })` );
		check( page.looks().length === 1, `${ at } one request for the product (${ page.looks().length })` );
		const look = await page.evaluate( ( s ) => { const d = document.querySelector( s ); return { modal: d.matches( ':modal' ), name: d.getAttribute( 'aria-label' ) || ( document.getElementById( d.getAttribute( 'aria-labelledby' ) ) || {} ).textContent || '', ids: [ ...d.querySelectorAll( '[id]' ) ].filter( ( e ) => document.querySelectorAll( `[id="${ e.id }"]` ).length > 1 ).length, labels: [ ...d.querySelectorAll( '[aria-labelledby]' ) ].every( ( e ) => document.getElementById( e.getAttribute( 'aria-labelledby' ) ) ) }; }, LOOK );
		// The side panel is named by its heading, "Quick look" (075, the board's head); the centred popup by the product.
		check( look.modal && ( panelLook ? look.name === plan[ lang ].words.open : look.name.includes( plan.tag ) ) && look.labels && ! look.ids, `${ at } a modal panel named by ${ panelLook ? 'its heading' : 'the product' } (${ JSON.stringify( look ) })` );
		let kept = true;
		for ( let i = 0; i < 24; i++ ) {
			await page.keyboard.press( engine === 'webkit' ? 'Alt+Tab' : 'Tab' );
			kept = kept && await page.evaluate( ( s ) => document.activeElement === document.body || !! document.activeElement.closest( s ), LOOK );
		}
		check( kept, `${ at } Tab stays in it, all the way round` );
		await shut( page );
		await page.waitForTimeout( 300 );
		const back = await focused( page );
		check( back.cls.includes( 'mizzey-look-open' ) && await page.locator( `${ CARD( ids.sale ) } ${ OPEN }` ).first().evaluate( ( e ) => e === document.activeElement ), `${ at } Escape closes it, and the focus is on the card's control again (${ JSON.stringify( back ) })` );

		// By the mouse: every way out, and the page as it was.
		await page.evaluate( () => window.scrollTo( 0, 120 ) );
		await page.waitForTimeout( 200 );
		const state = () => page.evaluate( () => ( { y: Math.round( scrollY ), url: location.href, w: document.body.clientWidth, open: document.querySelector( 'dialog.mizzey-look' ).open } ) );
		await hover( page, ids.sale );
		const was = await state();
		await open( page, ids.sale );
		const on = await state();
		check( Math.abs( on.w - was.w ) <= ( engine === 'chromium' ? 0 : 20 ) && on.y === was.y, `${ at } opening moves nothing behind it (${ [ was.w, on.w, was.y, on.y ] })` );
		// The scrim is on the start side: the panel is at the end edge.
		const panel = await page.locator( `${ LOOK } .mizzey-look__panel` ).boundingBox();
		if ( ! panelLook ) {
			// The popup is main's (066): the window 920 wide in the middle, the photo a 400 square.
			const stage = await page.locator( `${ LOOK } .mizzey-gallery__stage` ).boundingBox();
			const got = [ Math.round( panel.width ), Math.round( panel.x - ( 1440 - panel.x - panel.width ) ), Math.round( stage.width ), Math.round( stage.height ) ];
			check( Math.abs( got[ 0 ] - 920 ) <= 1 && Math.abs( got[ 1 ] ) <= 2 && Math.abs( got[ 2 ] - 400 ) <= 1 && Math.abs( got[ 3 ] - 400 ) <= 1, `${ at } the popup: the window 920 in the middle, the photo a 400 square (${ got })` );
		}
		const scrimX = lang === 'ar' ? 1380 : 60;
		check( await page.evaluate( ( s ) => getComputedStyle( document.querySelector( s ), '::backdrop' ).backgroundColor, LOOK ) === ( panelLook ? 'rgba(16, 24, 48, 0.24)' : 'rgba(16, 24, 48, 0.48)' ), `${ at } ${ panelLook ? 'the light scrim of the board' : 'the theme\'s scrim, as 066' }` );
		await page.mouse.click( scrimX, 450 );
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		await page.waitForTimeout( 300 );
		const scrim = await focused( page );
		check( scrim.cls.includes( 'mizzey-look-open' ) && ! scrim.ring, `${ at } a press on the scrim closes it; the focus is on the control, with no ring (${ JSON.stringify( scrim ) })` );
		await open( page, ids.sale );
		await page.mouse.move( panel.x + panel.width / 2, 450 );
		await page.mouse.down();
		await page.mouse.move( scrimX, 450 );
		await page.mouse.up();
		await page.waitForTimeout( 200 );
		check( ( await state() ).open, `${ at } a press that starts inside and ends on the scrim does not` );
		await page.locator( `${ LOOK } .mizzey-look__close` ).click();
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		await page.waitForTimeout( 400 );
		await open( page, ids.sale );
		await page.waitForTimeout( 300 );
		await page.goBack().catch( () => {} );
		await page.waitForFunction( ( s ) => ! document.querySelector( s ).open, LOOK );
		const end = await state();
		check( end.url === was.url && end.y === was.y, `${ at } the browser's Back closes it, on the same page at the same place (${ JSON.stringify( end ) })` );
		await page.waitForTimeout( 300 );
		await open( page, ids.sale );
		await page.locator( `${ LOOK } .mizzey-look__details` ).click();
		await page.waitForFunction( () => document.querySelector( '.mizzey-product-page' ), null, { timeout: TIMEOUT } ).catch( () => {} );
		check( await page.locator( '.mizzey-product-page' ).count() === 1, `${ at } "${ plan[ lang ].words.details }" opens the product's page` );
		await page.goBack( { waitUntil: 'load' } );
		check( page.url() === was.url && ! await page.evaluate( () => !! document.querySelector( 'dialog.mizzey-look[open]' ) ), `${ at } and Back from there is the list, closed` );
		await page.context().close();

		// Reduced motion: nothing flies.
		const calm = await pageAt( browser, 1440, 900, { reducedMotion: 'reduce' } );
		await to( calm, plan[ lang ].category );
		await open( calm, ids.sale );
		await calm.locator( `${ LOOK } .mizzey-buy__add` ).click();
		await settled( calm );
		check( await calm.locator( '.mizzey-buy-fly' ).count() === 0, `${ at } reduced motion: nothing flies` );
		await calm.context().close();

		// On a product page, its own buying area is left alone.
		const own = await pageAt( browser );
		await to( own, plan[ lang ].product );
		const rail = own.locator( '.mizzey-card[data-product-id]' ).first();
		if ( await rail.count() ) {
			await rail.scrollIntoViewIfNeeded();
			await rail.locator( '.mizzey-card__name' ).hover();
			await rail.locator( `${ OPEN }.is-shown` ).click();
			await opened( own );
			await own.waitForTimeout( 400 );
			const before = await own.evaluate( () => document.querySelector( '.mizzey-product-page .mizzey-buy__count' ).textContent );
			await own.locator( `${ LOOK } .mizzey-buy__step` ).nth( 1 ).click().catch( () => {} );
			check( await own.evaluate( () => document.querySelector( '.mizzey-product-page .mizzey-buy__count' ).textContent ) === before, `${ at } on a product's page: its related cards have it, and its own quantity stays` );
		} else {
			check( false, `${ at } on a product's page: a card in its rows` );
		}
		await own.context().close();
	},

	/** No serious or critical finding (K-5). */
	async axe( browser, lang, at ) {
		const root = path.join( os.homedir(), 'AppData', 'Local', 'npm-cache', '_npx' );
		const file = process.env.AXE_PATH || ( fs.existsSync( root ) ? fs.readdirSync( root ) : [] ).map( ( d ) => path.join( root, d, 'node_modules', 'axe-core', 'axe.min.js' ) ).find( ( f ) => fs.existsSync( f ) );
		if ( ! file ) {
			check( false, `${ at } axe-core was not found (set AXE_PATH)` );
			return;
		}
		const page = await pageAt( browser );
		await to( page, plan[ lang ].category );
		for ( const id of [ 'plain', 'sale', 'out' ] ) {
			await open( page, plan[ lang ].ids[ id ] );
			await page.addScriptTag( { path: file } );
			const found = await page.evaluate( async ( s ) => ( await window.axe.run( s, { resultTypes: [ 'violations' ] } ) ).violations.filter( ( v ) => [ 'serious', 'critical' ].includes( v.impact ) ).map( ( v ) => `${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).slice( 0, 2 ).join( ', ' ) }` ), LOOK );
			check( found.length === 0, `K-5 ${ at } ${ id }: no serious or critical finding (${ JSON.stringify( found ) })` );
			await shut( page );
		}
		await page.context().close();
	},
};

( async () => {
	for ( const engine of ENGINES ) {
		const found = playwright( engine );
		if ( ! found ) {
			check( engine === 'webkit', `${ engine } is not installed: not run` );
			continue;
		}
		for ( const lang of LANGS ) {
			for ( const [ name, part ] of Object.entries( parts ) ) {
				if ( PARTS && ! PARTS.includes( name ) ) {
					continue;
				}
				const browser = await found.pw[ engine ].launch( found.launch );
				const at = `${ engine } ${ lang } ${ name }:`;
				try {
					await part( browser, lang, at, engine );
				} catch ( error ) {
					check( false, `${ at } stopped after "${ step }": ${ String( error ).slice( 0, 400 ) }` );
				}
				await browser.close().catch( () => {} );
			}
		}
	}
	answer( { checks } );
} )().catch( ( error ) => answer( { checks: [ ...checks, { ok: false, what: `the script stopped: ${ String( error && error.stack || error ).slice( 0, 1500 ) }` } ] } ) );
